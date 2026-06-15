<?php
/**
 * Vendor credential storage.
 *
 * @package BlingWcfm
 */

namespace BlingWcfm\Auth;

use BlingWcfm\Support\Crypto;

defined( 'ABSPATH' ) || exit;

final class CredentialsRepository {
	public const META_KEY = '_bling_wcfm_connection';

	private Crypto $crypto;

	public function __construct( Crypto $crypto ) {
		$this->crypto = $crypto;
	}

	/**
	 * Returns a vendor connection with decrypted tokens.
	 *
	 * @param int $vendor_id Vendor ID.
	 * @return array<string,mixed>
	 */
	public function get( int $vendor_id ): array {
		$data = get_user_meta( $vendor_id, self::META_KEY, true );
		$data = is_array( $data ) ? $data : array();

		$defaults = array(
			'status'          => 'disconnected',
			'access_token'    => '',
			'refresh_token'   => '',
			'expires_at'      => 0,
			'token_type'      => 'Bearer',
			'scope'           => '',
			'account_id'      => '',
			'connected_at'    => '',
			'last_refresh_at' => '',
			'last_error'      => '',
		);

		$data = array_merge( $defaults, $data );

		$data['access_token']  = $this->crypto->decrypt( (string) $data['access_token'] );
		$data['refresh_token'] = $this->crypto->decrypt( (string) $data['refresh_token'] );

		return $data;
	}

	/**
	 * Saves OAuth token response.
	 *
	 * @param int                 $vendor_id Vendor ID.
	 * @param array<string,mixed> $token Token response.
	 */
	public function save_tokens( int $vendor_id, array $token ): void {
		$expires_in = absint( $token['expires_in'] ?? 21600 );
		$expires_at = time() + max( 60, $expires_in - 120 );

		$current = get_user_meta( $vendor_id, self::META_KEY, true );
		$current = is_array( $current ) ? $current : array();

		$data = array_merge(
			$current,
			array(
				'status'          => 'connected',
				'access_token'    => $this->crypto->encrypt( sanitize_text_field( (string) ( $token['access_token'] ?? '' ) ) ),
				'refresh_token'   => $this->crypto->encrypt( sanitize_text_field( (string) ( $token['refresh_token'] ?? '' ) ) ),
				'expires_at'      => $expires_at,
				'token_type'      => sanitize_text_field( (string) ( $token['token_type'] ?? 'Bearer' ) ),
				'scope'           => sanitize_text_field( (string) ( $token['scope'] ?? '' ) ),
				'account_id'      => sanitize_text_field( (string) ( $token['account_id'] ?? $current['account_id'] ?? '' ) ),
				'connected_at'    => $current['connected_at'] ?? current_time( 'mysql' ),
				'last_refresh_at' => current_time( 'mysql' ),
				'last_error'      => '',
			)
		);

		update_user_meta( $vendor_id, self::META_KEY, $data );
	}

	/**
	 * Marks a connection as disconnected.
	 *
	 * @param int    $vendor_id Vendor ID.
	 * @param string $message Optional message.
	 */
	public function disconnect( int $vendor_id, string $message = '' ): void {
		$data = get_user_meta( $vendor_id, self::META_KEY, true );
		$data = is_array( $data ) ? $data : array();

		$data['status']        = 'disconnected';
		$data['access_token']  = '';
		$data['refresh_token'] = '';
		$data['expires_at']    = 0;
		$data['last_error']    = sanitize_text_field( $message );

		update_user_meta( $vendor_id, self::META_KEY, $data );
	}

	/**
	 * Saves last connection error.
	 */
	public function save_error( int $vendor_id, string $message ): void {
		$data = get_user_meta( $vendor_id, self::META_KEY, true );
		$data = is_array( $data ) ? $data : array();

		$data['last_error'] = sanitize_text_field( $message );
		$data['status']     = 'error';

		update_user_meta( $vendor_id, self::META_KEY, $data );
	}

	/**
	 * Checks if vendor has usable credentials.
	 */
	public function is_connected( int $vendor_id ): bool {
		$data = $this->get( $vendor_id );

		return 'connected' === $data['status'] && '' !== $data['access_token'] && '' !== $data['refresh_token'];
	}

	/**
	 * Returns connected vendors.
	 *
	 * @return array<int,int>
	 */
	public function connected_vendor_ids(): array {
		$users = get_users(
			array(
				'fields'     => 'ID',
				'meta_key'   => self::META_KEY,
				'meta_value' => 'connected',
				'meta_compare' => 'LIKE',
				'number'     => 500,
			)
		);

		return array_map( 'absint', $users );
	}

	/**
	 * Returns aggregate counts.
	 *
	 * @return array<string,int>
	 */
	public function counts(): array {
		return array(
			'connected' => count( $this->connected_vendor_ids() ),
		);
	}
}

