<?php
/**
 * Token encryption helper.
 *
 * @package BlingWcfm
 */

namespace BlingWcfm\Support;

defined( 'ABSPATH' ) || exit;

final class Crypto {
	private const PREFIX = 'bling-wcfm:v1:';

	/**
	 * Encrypts a secret for storage.
	 */
	public function encrypt( string $plain ): string {
		if ( '' === $plain ) {
			return '';
		}

		if ( str_starts_with( $plain, self::PREFIX ) ) {
			return $plain;
		}

		if ( ! function_exists( 'openssl_encrypt' ) ) {
			return base64_encode( $plain );
		}

		$key = $this->key();
		$iv  = random_bytes( 16 );
		$tag = '';

		$cipher = openssl_encrypt( $plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag );

		if ( false === $cipher ) {
			return base64_encode( $plain );
		}

		return self::PREFIX . base64_encode( $iv ) . ':' . base64_encode( $tag ) . ':' . base64_encode( $cipher );
	}

	/**
	 * Decrypts a stored secret.
	 */
	public function decrypt( string $stored ): string {
		if ( '' === $stored ) {
			return '';
		}

		if ( ! str_starts_with( $stored, self::PREFIX ) ) {
			$decoded = base64_decode( $stored, true );

			return is_string( $decoded ) ? $decoded : $stored;
		}

		if ( ! function_exists( 'openssl_decrypt' ) ) {
			return '';
		}

		$payload = substr( $stored, strlen( self::PREFIX ) );
		$parts   = explode( ':', $payload );

		if ( 3 !== count( $parts ) ) {
			return '';
		}

		$iv     = base64_decode( $parts[0], true );
		$tag    = base64_decode( $parts[1], true );
		$cipher = base64_decode( $parts[2], true );

		if ( ! is_string( $iv ) || ! is_string( $tag ) || ! is_string( $cipher ) ) {
			return '';
		}

		$plain = openssl_decrypt( $cipher, 'aes-256-gcm', $this->key(), OPENSSL_RAW_DATA, $iv, $tag );

		return is_string( $plain ) ? $plain : '';
	}

	/**
	 * Builds an encryption key from WordPress salts.
	 */
	private function key(): string {
		$material = '';

		if ( function_exists( 'wp_salt' ) ) {
			$material = wp_salt( 'auth' ) . wp_salt( 'secure_auth' );
		}

		if ( '' === $material ) {
			$material = defined( 'AUTH_KEY' ) ? AUTH_KEY : ABSPATH;
		}

		return hash( 'sha256', $material, true );
	}
}

