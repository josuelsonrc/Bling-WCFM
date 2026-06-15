<?php
/**
 * Bling OAuth service.
 *
 * @package BlingWcfm
 */

namespace BlingWcfm\Auth;

use BlingWcfm\Support\Logger;
use BlingWcfm\Support\Settings;
use WP_Error;

defined( 'ABSPATH' ) || exit;

final class AuthService {
	private Settings $settings;
	private CredentialsRepository $credentials;
	private Logger $logger;

	public function __construct( Settings $settings, CredentialsRepository $credentials, Logger $logger ) {
		$this->settings    = $settings;
		$this->credentials = $credentials;
		$this->logger      = $logger;
	}

	/**
	 * Builds the seller authorization URL.
	 *
	 * @param int $vendor_id Vendor ID.
	 * @return string|WP_Error
	 */
	public function authorization_url( int $vendor_id ): string|WP_Error {
		if ( ! $this->settings->has_app_credentials() ) {
			return new WP_Error( 'bling_wcfm_missing_credentials', __( 'Configure Client ID and Client Secret before connecting sellers.', 'bling-erp-woocommerce-wcfm' ) );
		}

		$state = wp_generate_password( 40, false, false );
		set_transient(
			'bling_wcfm_oauth_state_' . hash( 'sha256', $state ),
			array(
				'vendor_id'  => $vendor_id,
				'created_at' => time(),
			),
			10 * MINUTE_IN_SECONDS
		);

		$url = trailingslashit( (string) $this->settings->get( 'oauth_base_url' ) ) . 'authorize';

		return add_query_arg(
			array(
				'response_type' => 'code',
				'client_id'     => $this->settings->client_id(),
				'state'         => $state,
			),
			$url
		);
	}

	/**
	 * Handles OAuth callback.
	 *
	 * @param string $code Authorization code.
	 * @param string $state OAuth state.
	 * @return int|WP_Error Vendor ID on success.
	 */
	public function handle_callback( string $code, string $state ): int|WP_Error {
		$record = get_transient( 'bling_wcfm_oauth_state_' . hash( 'sha256', $state ) );

		if ( ! is_array( $record ) || empty( $record['vendor_id'] ) ) {
			return new WP_Error( 'bling_wcfm_invalid_state', __( 'Invalid or expired OAuth state.', 'bling-erp-woocommerce-wcfm' ) );
		}

		delete_transient( 'bling_wcfm_oauth_state_' . hash( 'sha256', $state ) );

		$vendor_id = absint( $record['vendor_id'] );
		$response  = $this->token_request(
			array(
				'grant_type' => 'authorization_code',
				'code'       => $code,
			)
		);

		if ( is_wp_error( $response ) ) {
			$this->credentials->save_error( $vendor_id, $response->get_error_message() );
			return $response;
		}

		$this->credentials->save_tokens( $vendor_id, $response );
		$this->logger->info( 'Bling account connected', array( 'type' => 'auth', 'vendor_id' => $vendor_id ) );

		return $vendor_id;
	}

	/**
	 * Returns a valid access token and refreshes when needed.
	 *
	 * @param int $vendor_id Vendor ID.
	 * @return string|WP_Error
	 */
	public function access_token( int $vendor_id ): string|WP_Error {
		$connection = $this->credentials->get( $vendor_id );

		if ( empty( $connection['refresh_token'] ) ) {
			return new WP_Error( 'bling_wcfm_not_connected', __( 'Seller is not connected to Bling.', 'bling-erp-woocommerce-wcfm' ) );
		}

		if ( ! empty( $connection['access_token'] ) && (int) $connection['expires_at'] > time() + 120 ) {
			return (string) $connection['access_token'];
		}

		$refreshed = $this->refresh( $vendor_id );

		if ( is_wp_error( $refreshed ) ) {
			return $refreshed;
		}

		$connection = $this->credentials->get( $vendor_id );

		return (string) $connection['access_token'];
	}

	/**
	 * Refreshes a vendor token.
	 *
	 * @param int $vendor_id Vendor ID.
	 * @return true|WP_Error
	 */
	public function refresh( int $vendor_id ): true|WP_Error {
		$connection = $this->credentials->get( $vendor_id );

		if ( empty( $connection['refresh_token'] ) ) {
			return new WP_Error( 'bling_wcfm_missing_refresh_token', __( 'Refresh token not found.', 'bling-erp-woocommerce-wcfm' ) );
		}

		$response = $this->token_request(
			array(
				'grant_type'    => 'refresh_token',
				'refresh_token' => (string) $connection['refresh_token'],
			)
		);

		if ( is_wp_error( $response ) ) {
			$this->credentials->save_error( $vendor_id, $response->get_error_message() );
			$this->logger->error( 'Bling token refresh failed', array( 'type' => 'auth', 'vendor_id' => $vendor_id, 'error' => $response->get_error_message() ) );
			return $response;
		}

		$this->credentials->save_tokens( $vendor_id, $response );
		$this->logger->info( 'Bling token refreshed', array( 'type' => 'auth', 'vendor_id' => $vendor_id ) );

		return true;
	}

	/**
	 * Revokes a vendor token when possible and clears local storage.
	 *
	 * @param int $vendor_id Vendor ID.
	 * @return true|WP_Error
	 */
	public function revoke( int $vendor_id ): true|WP_Error {
		$connection = $this->credentials->get( $vendor_id );
		$token      = (string) ( $connection['refresh_token'] ?: $connection['access_token'] );

		if ( '' !== $token && $this->settings->has_app_credentials() ) {
			$url      = trailingslashit( (string) $this->settings->get( 'oauth_base_url' ) ) . 'revoke';
			$response = wp_remote_post(
				$url,
				array(
					'timeout' => 20,
					'headers' => $this->oauth_headers(),
					'body'    => array( 'token' => $token ),
				)
			);

			if ( is_wp_error( $response ) ) {
				return $response;
			}
		}

		$this->credentials->disconnect( $vendor_id );
		$this->logger->info( 'Bling account revoked', array( 'type' => 'auth', 'vendor_id' => $vendor_id ) );

		return true;
	}

	/**
	 * Requests a token from Bling.
	 *
	 * @param array<string,string> $body Form body.
	 * @return array<string,mixed>|WP_Error
	 */
	private function token_request( array $body ): array|WP_Error {
		if ( ! $this->settings->has_app_credentials() ) {
			return new WP_Error( 'bling_wcfm_missing_credentials', __( 'Bling OAuth credentials are not configured.', 'bling-erp-woocommerce-wcfm' ) );
		}

		$url      = trailingslashit( (string) $this->settings->get( 'oauth_base_url' ) ) . 'token';
		$response = wp_remote_post(
			$url,
			array(
				'timeout' => 30,
				'headers' => $this->oauth_headers(),
				'body'    => $body,
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$status = wp_remote_retrieve_response_code( $response );
		$json   = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		$json   = is_array( $json ) ? $json : array();

		if ( $status < 200 || $status >= 300 ) {
			return new WP_Error(
				'bling_wcfm_token_error',
				$this->extract_error_message( $json, __( 'Bling rejected the OAuth request.', 'bling-erp-woocommerce-wcfm' ) ),
				array( 'status' => $status, 'response' => $json )
			);
		}

		if ( empty( $json['access_token'] ) || empty( $json['refresh_token'] ) ) {
			return new WP_Error( 'bling_wcfm_invalid_token_response', __( 'Bling returned an invalid token response.', 'bling-erp-woocommerce-wcfm' ), $json );
		}

		return $json;
	}

	/**
	 * OAuth request headers.
	 *
	 * @return array<string,string>
	 */
	private function oauth_headers(): array {
		$headers = array(
			'Accept'        => 'application/json',
			'Content-Type'  => 'application/x-www-form-urlencoded',
			'Authorization' => 'Basic ' . base64_encode( $this->settings->client_id() . ':' . $this->settings->client_secret() ),
		);

		if ( 'yes' === $this->settings->get( 'use_jwt' ) ) {
			$headers['enable-jwt'] = '1';
		}

		return $headers;
	}

	/**
	 * @param array<string,mixed> $json Response.
	 */
	private function extract_error_message( array $json, string $fallback ): string {
		foreach ( array( 'error_description', 'message', 'error' ) as $key ) {
			if ( ! empty( $json[ $key ] ) && is_scalar( $json[ $key ] ) ) {
				return sanitize_text_field( (string) $json[ $key ] );
			}
		}

		return $fallback;
	}
}

