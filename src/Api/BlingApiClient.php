<?php
/**
 * Bling REST API client.
 *
 * @package BlingWcfm
 */

namespace BlingWcfm\Api;

use BlingWcfm\Auth\AuthService;
use BlingWcfm\Support\Logger;
use BlingWcfm\Support\Settings;
use WP_Error;

defined( 'ABSPATH' ) || exit;

final class BlingApiClient {
	private Settings $settings;
	private AuthService $auth;
	private Logger $logger;

	public function __construct( Settings $settings, AuthService $auth, Logger $logger ) {
		$this->settings = $settings;
		$this->auth     = $auth;
		$this->logger   = $logger;
	}

	/**
	 * Performs an authenticated API request.
	 *
	 * @param int                 $vendor_id Vendor ID.
	 * @param string              $method HTTP method.
	 * @param string              $path API path.
	 * @param array<string,mixed> $body JSON body.
	 * @param array<string,mixed> $query Query args.
	 * @param bool                $retry Retry once after 401.
	 * @return array<string,mixed>|WP_Error
	 */
	public function request( int $vendor_id, string $method, string $path, array $body = array(), array $query = array(), bool $retry = true ): array|WP_Error {
		$token = $this->auth->access_token( $vendor_id );

		if ( is_wp_error( $token ) ) {
			return $token;
		}

		$limited = $this->rate_limited( $vendor_id );
		if ( is_wp_error( $limited ) ) {
			return $limited;
		}

		$path = '/' . ltrim( $path, '/' );
		$path = (string) apply_filters( 'bling_wcfm_api_endpoint', $path, $method, $body, $query, $vendor_id );
		$url  = trailingslashit( (string) $this->settings->get( 'api_base_url' ) ) . ltrim( $path, '/' );

		if ( $query ) {
			$url = add_query_arg( $query, $url );
		}

		$headers = array(
			'Accept'        => 'application/json',
			'Content-Type'  => 'application/json',
			'Authorization' => 'Bearer ' . $token,
		);

		if ( 'yes' === $this->settings->get( 'use_jwt' ) ) {
			$headers['enable-jwt'] = '1';
		}

		$started  = microtime( true );
		$response = wp_remote_request(
			$url,
			array(
				'method'  => strtoupper( $method ),
				'timeout' => 45,
				'headers' => $headers,
				'body'    => $body ? wp_json_encode( $body ) : null,
			)
		);

		$duration = (int) round( ( microtime( true ) - $started ) * 1000 );

		if ( is_wp_error( $response ) ) {
			$this->logger->error( 'Bling API transport error', array( 'type' => 'api', 'vendor_id' => $vendor_id, 'path' => $path, 'error' => $response->get_error_message() ) );
			return $response;
		}

		$status = wp_remote_retrieve_response_code( $response );
		$json   = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		$json   = is_array( $json ) ? $json : array();

		$this->record_usage( $vendor_id, strtoupper( $method ), $path, $status, $duration );

		if ( 401 === $status && $retry ) {
			$refresh = $this->auth->refresh( $vendor_id );

			if ( is_wp_error( $refresh ) ) {
				return $refresh;
			}

			return $this->request( $vendor_id, $method, $path, $body, $query, false );
		}

		if ( $status < 200 || $status >= 300 ) {
			$error = new WP_Error(
				'bling_wcfm_api_error',
				$this->extract_error_message( $json, __( 'Bling API request failed.', 'bling-erp-woocommerce-wcfm' ) ),
				array( 'status' => $status, 'response' => $json, 'path' => $path )
			);

			$this->logger->error( 'Bling API request failed', array( 'type' => 'api', 'vendor_id' => $vendor_id, 'path' => $path, 'status' => $status, 'response' => $json ) );
			return $error;
		}

		$this->logger->debug( 'Bling API request completed', array( 'type' => 'api', 'vendor_id' => $vendor_id, 'path' => $path, 'status' => $status, 'duration_ms' => $duration ) );

		return $json;
	}

	/**
	 * Convenience GET wrapper.
	 *
	 * @param array<string,mixed> $query Query args.
	 * @return array<string,mixed>|WP_Error
	 */
	public function get( int $vendor_id, string $path, array $query = array() ): array|WP_Error {
		return $this->request( $vendor_id, 'GET', $path, array(), $query );
	}

	/**
	 * Convenience POST wrapper.
	 *
	 * @param array<string,mixed> $body Body.
	 * @return array<string,mixed>|WP_Error
	 */
	public function post( int $vendor_id, string $path, array $body = array() ): array|WP_Error {
		return $this->request( $vendor_id, 'POST', $path, $body );
	}

	/**
	 * Convenience PUT wrapper.
	 *
	 * @param array<string,mixed> $body Body.
	 * @return array<string,mixed>|WP_Error
	 */
	public function put( int $vendor_id, string $path, array $body = array() ): array|WP_Error {
		return $this->request( $vendor_id, 'PUT', $path, $body );
	}

	/**
	 * Convenience PATCH wrapper.
	 *
	 * @param array<string,mixed> $body Body.
	 * @return array<string,mixed>|WP_Error
	 */
	public function patch( int $vendor_id, string $path, array $body = array() ): array|WP_Error {
		return $this->request( $vendor_id, 'PATCH', $path, $body );
	}

	/**
	 * @return true|WP_Error
	 */
	private function rate_limited( int $vendor_id ): true|WP_Error {
		$limit = max( 10, absint( $this->settings->get( 'rate_limit_per_minute', 90 ) ) );
		$key   = 'bling_wcfm_rate_' . $vendor_id . '_' . gmdate( 'YmdHi' );
		$count = absint( get_transient( $key ) );

		if ( $count >= $limit ) {
			return new WP_Error( 'bling_wcfm_rate_limited', __( 'Bling API rate limit reached for this seller.', 'bling-erp-woocommerce-wcfm' ) );
		}

		set_transient( $key, $count + 1, MINUTE_IN_SECONDS + 30 );

		return true;
	}

	private function record_usage( int $vendor_id, string $method, string $route, int $status, int $duration ): void {
		global $wpdb;

		$wpdb->insert(
			$wpdb->prefix . 'bling_wcfm_api_usage',
			array(
				'vendor_id'    => $vendor_id,
				'route'        => sanitize_text_field( $route ),
				'method'       => sanitize_key( $method ),
				'status_code'  => $status,
				'duration_ms'  => $duration,
				'created_at'   => current_time( 'mysql' ),
			),
			array( '%d', '%s', '%s', '%d', '%d', '%s' )
		);
	}

	/**
	 * @param array<string,mixed> $json Response.
	 */
	private function extract_error_message( array $json, string $fallback ): string {
		if ( isset( $json['error']['message'] ) && is_scalar( $json['error']['message'] ) ) {
			return sanitize_text_field( (string) $json['error']['message'] );
		}

		foreach ( array( 'message', 'error_description', 'error' ) as $key ) {
			if ( isset( $json[ $key ] ) && is_scalar( $json[ $key ] ) ) {
				return sanitize_text_field( (string) $json[ $key ] );
			}
		}

		return $fallback;
	}
}

