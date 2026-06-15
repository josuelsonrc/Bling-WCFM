<?php
/**
 * Activation routines.
 *
 * @package BlingWcfm
 */

namespace BlingWcfm;

defined( 'ABSPATH' ) || exit;

final class Install {
	/**
	 * Runs activation tasks.
	 */
	public static function activate(): void {
		self::create_tables();
		self::create_options();
		self::schedule_cron();
		flush_rewrite_rules();
	}

	/**
	 * Runs deactivation tasks.
	 */
	public static function deactivate(): void {
		wp_clear_scheduled_hook( 'bling_wcfm_scheduled_sync' );
		flush_rewrite_rules();
	}

	/**
	 * Adds custom cron schedules.
	 *
	 * @param array<string,array<string,mixed>> $schedules Schedules.
	 * @return array<string,array<string,mixed>>
	 */
	public static function cron_schedules( array $schedules ): array {
		$custom = array(
			'bling_wcfm_5_minutes'   => array( 'interval' => 5 * MINUTE_IN_SECONDS, 'display' => __( 'Every 5 minutes', 'bling-erp-woocommerce-wcfm' ) ),
			'bling_wcfm_15_minutes'  => array( 'interval' => 15 * MINUTE_IN_SECONDS, 'display' => __( 'Every 15 minutes', 'bling-erp-woocommerce-wcfm' ) ),
			'bling_wcfm_30_minutes'  => array( 'interval' => 30 * MINUTE_IN_SECONDS, 'display' => __( 'Every 30 minutes', 'bling-erp-woocommerce-wcfm' ) ),
			'bling_wcfm_6_hours'     => array( 'interval' => 6 * HOUR_IN_SECONDS, 'display' => __( 'Every 6 hours', 'bling-erp-woocommerce-wcfm' ) ),
			'bling_wcfm_12_hours'    => array( 'interval' => 12 * HOUR_IN_SECONDS, 'display' => __( 'Every 12 hours', 'bling-erp-woocommerce-wcfm' ) ),
			'bling_wcfm_24_hours'    => array( 'interval' => DAY_IN_SECONDS, 'display' => __( 'Every 24 hours', 'bling-erp-woocommerce-wcfm' ) ),
		);

		return array_merge( $schedules, $custom );
	}

	/**
	 * Creates persistence tables.
	 */
	private static function create_tables(): void {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset = $wpdb->get_charset_collate();
		$logs    = $wpdb->prefix . 'bling_wcfm_logs';
		$jobs    = $wpdb->prefix . 'bling_wcfm_sync_jobs';
		$usage   = $wpdb->prefix . 'bling_wcfm_api_usage';

		dbDelta(
			"CREATE TABLE {$logs} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				vendor_id bigint(20) unsigned NULL,
				level varchar(20) NOT NULL DEFAULT 'info',
				type varchar(80) NOT NULL DEFAULT 'general',
				message text NOT NULL,
				context longtext NULL,
				source varchar(80) NOT NULL DEFAULT 'plugin',
				created_at datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY vendor_id (vendor_id),
				KEY level (level),
				KEY type (type),
				KEY created_at (created_at)
			) {$charset};"
		);

		dbDelta(
			"CREATE TABLE {$jobs} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				vendor_id bigint(20) unsigned NULL,
				object_type varchar(50) NOT NULL,
				object_id bigint(20) unsigned NULL,
				direction varchar(30) NOT NULL DEFAULT 'outbound',
				status varchar(30) NOT NULL DEFAULT 'pending',
				attempts int unsigned NOT NULL DEFAULT 0,
				last_error text NULL,
				payload longtext NULL,
				scheduled_at datetime NOT NULL,
				started_at datetime NULL,
				completed_at datetime NULL,
				PRIMARY KEY  (id),
				KEY vendor_status (vendor_id,status),
				KEY object_lookup (object_type,object_id),
				KEY scheduled_at (scheduled_at)
			) {$charset};"
		);

		dbDelta(
			"CREATE TABLE {$usage} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				vendor_id bigint(20) unsigned NULL,
				route varchar(160) NOT NULL,
				method varchar(12) NOT NULL,
				status_code int unsigned NULL,
				duration_ms int unsigned NULL,
				created_at datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY vendor_id (vendor_id),
				KEY route (route),
				KEY created_at (created_at)
			) {$charset};"
		);
	}

	/**
	 * Stores defaults.
	 */
	private static function create_options(): void {
		$defaults = \BlingWcfm\Support\Settings::defaults();
		$current  = get_option( 'bling_wcfm_settings', array() );

		if ( ! is_array( $current ) ) {
			$current = array();
		}

		update_option( 'bling_wcfm_settings', array_merge( $defaults, $current ), false );
		update_option( 'bling_wcfm_version', BLING_WCFM_VERSION, false );
	}

	/**
	 * Schedules cron according to saved option.
	 */
	public static function schedule_cron(): void {
		wp_clear_scheduled_hook( 'bling_wcfm_scheduled_sync' );

		$settings = get_option( 'bling_wcfm_settings', array() );
		$interval = is_array( $settings ) ? ( $settings['sync_interval'] ?? 'hourly' ) : 'hourly';

		if ( 'manual' === $interval ) {
			return;
		}

		if ( ! wp_next_scheduled( 'bling_wcfm_scheduled_sync' ) ) {
			wp_schedule_event( time() + 120, sanitize_key( $interval ), 'bling_wcfm_scheduled_sync' );
		}
	}
}

