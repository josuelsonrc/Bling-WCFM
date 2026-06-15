<?php
/**
 * Global settings access.
 *
 * @package BlingWcfm
 */

namespace BlingWcfm\Support;

defined( 'ABSPATH' ) || exit;

final class Settings {
	public const OPTION = 'bling_wcfm_settings';

	private Crypto $crypto;

	public function __construct() {
		$this->crypto = new Crypto();
	}

	/**
	 * Default settings.
	 *
	 * @return array<string,mixed>
	 */
	public static function defaults(): array {
		return array(
			'enabled'                   => 'yes',
			'client_id'                 => '',
			'client_secret'             => '',
			'use_jwt'                   => 'yes',
			'auto_export_orders'        => 'yes',
			'auto_export_products'      => 'no',
			'auto_import_orders'        => 'no',
			'sync_interval'             => 'hourly',
			'stock_direction'           => 'bling_to_woo',
			'price_direction'           => 'bling_to_woo',
			'rate_limit_per_minute'     => 90,
			'product_import_batch_size' => 50,
			'debug_logging'             => 'no',
			'email_alerts'              => 'no',
			'alert_email'               => get_option( 'admin_email' ),
			'webhook_secret'            => '',
			'order_export_statuses'     => array( 'processing', 'completed' ),
			'api_base_url'              => 'https://api.bling.com.br/Api/v3',
			'oauth_base_url'            => 'https://www.bling.com.br/Api/v3/oauth',
		);
	}

	/**
	 * Returns all settings merged with defaults.
	 *
	 * @return array<string,mixed>
	 */
	public function all(): array {
		$settings = get_option( self::OPTION, array() );
		$settings = is_array( $settings ) ? $settings : array();

		return array_merge( self::defaults(), $settings );
	}

	/**
	 * Gets one setting.
	 *
	 * @param string $key Setting key.
	 * @param mixed  $default Default value.
	 * @return mixed
	 */
	public function get( string $key, mixed $default = null ): mixed {
		$settings = $this->all();

		return array_key_exists( $key, $settings ) ? $settings[ $key ] : $default;
	}

	/**
	 * Updates settings after sanitizing.
	 *
	 * @param array<string,mixed> $raw Raw settings.
	 */
	public function update( array $raw ): void {
		$current = $this->all();

		$settings = array(
			'enabled'                   => ! empty( $raw['enabled'] ) ? 'yes' : 'no',
			'use_jwt'                   => ! empty( $raw['use_jwt'] ) ? 'yes' : 'no',
			'auto_export_orders'        => ! empty( $raw['auto_export_orders'] ) ? 'yes' : 'no',
			'auto_export_products'      => ! empty( $raw['auto_export_products'] ) ? 'yes' : 'no',
			'auto_import_orders'        => ! empty( $raw['auto_import_orders'] ) ? 'yes' : 'no',
			'sync_interval'             => $this->sanitize_sync_interval( (string) ( $raw['sync_interval'] ?? $current['sync_interval'] ) ),
			'stock_direction'           => $this->sanitize_direction( (string) ( $raw['stock_direction'] ?? $current['stock_direction'] ) ),
			'price_direction'           => $this->sanitize_direction( (string) ( $raw['price_direction'] ?? $current['price_direction'] ) ),
			'rate_limit_per_minute'     => max( 10, absint( $raw['rate_limit_per_minute'] ?? $current['rate_limit_per_minute'] ) ),
			'product_import_batch_size' => min( 100, max( 1, absint( $raw['product_import_batch_size'] ?? $current['product_import_batch_size'] ) ) ),
			'debug_logging'             => ! empty( $raw['debug_logging'] ) ? 'yes' : 'no',
			'email_alerts'              => ! empty( $raw['email_alerts'] ) ? 'yes' : 'no',
			'alert_email'               => sanitize_email( (string) ( $raw['alert_email'] ?? $current['alert_email'] ) ),
			'api_base_url'              => esc_url_raw( (string) ( $raw['api_base_url'] ?? $current['api_base_url'] ) ),
			'oauth_base_url'            => esc_url_raw( (string) ( $raw['oauth_base_url'] ?? $current['oauth_base_url'] ) ),
			'order_export_statuses'     => $this->sanitize_statuses( $raw['order_export_statuses'] ?? $current['order_export_statuses'] ),
		);

		$settings['client_id'] = isset( $raw['client_id'] ) && '' !== trim( (string) $raw['client_id'] )
			? $this->crypto->encrypt( sanitize_text_field( (string) $raw['client_id'] ) )
			: (string) $current['client_id'];

		$settings['client_secret'] = isset( $raw['client_secret'] ) && '' !== trim( (string) $raw['client_secret'] )
			? $this->crypto->encrypt( sanitize_text_field( (string) $raw['client_secret'] ) )
			: (string) $current['client_secret'];

		$settings['webhook_secret'] = isset( $raw['webhook_secret'] ) && '' !== trim( (string) $raw['webhook_secret'] )
			? $this->crypto->encrypt( sanitize_text_field( (string) $raw['webhook_secret'] ) )
			: (string) $current['webhook_secret'];

		update_option( self::OPTION, array_merge( $current, $settings ), false );
	}

	/**
	 * Returns decrypted Client ID.
	 */
	public function client_id(): string {
		return $this->crypto->decrypt( (string) $this->get( 'client_id', '' ) );
	}

	/**
	 * Returns decrypted Client Secret.
	 */
	public function client_secret(): string {
		return $this->crypto->decrypt( (string) $this->get( 'client_secret', '' ) );
	}

	/**
	 * Returns decrypted webhook secret.
	 */
	public function webhook_secret(): string {
		return $this->crypto->decrypt( (string) $this->get( 'webhook_secret', '' ) );
	}

	/**
	 * OAuth callback URL to register in Bling.
	 */
	public function callback_url(): string {
		return rest_url( 'bling-wcfm/v1/oauth/callback' );
	}

	/**
	 * Whether app credentials are configured.
	 */
	public function has_app_credentials(): bool {
		return '' !== $this->client_id() && '' !== $this->client_secret();
	}

	private function sanitize_sync_interval( string $interval ): string {
		$allowed = array(
			'manual',
			'bling_wcfm_5_minutes',
			'bling_wcfm_15_minutes',
			'bling_wcfm_30_minutes',
			'hourly',
			'bling_wcfm_6_hours',
			'bling_wcfm_12_hours',
			'bling_wcfm_24_hours',
		);

		return in_array( $interval, $allowed, true ) ? $interval : 'hourly';
	}

	private function sanitize_direction( string $direction ): string {
		$allowed = array( 'woo_to_bling', 'bling_to_woo', 'bidirectional' );

		return in_array( $direction, $allowed, true ) ? $direction : 'bling_to_woo';
	}

	/**
	 * @param mixed $statuses Raw statuses.
	 * @return array<int,string>
	 */
	private function sanitize_statuses( mixed $statuses ): array {
		$statuses = is_array( $statuses ) ? $statuses : array( $statuses );
		$clean    = array();

		foreach ( $statuses as $status ) {
			$status = sanitize_key( (string) $status );

			if ( '' !== $status ) {
				$clean[] = $status;
			}
		}

		return array_values( array_unique( $clean ) );
	}
}

