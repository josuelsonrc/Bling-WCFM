<?php
/**
 * Plugin Name: Bling ERP for WooCommerce + WCFM Marketplace
 * Plugin URI: https://developer.bling.com.br/
 * Description: Integracao profissional entre Bling ERP, WooCommerce e WCFM Marketplace com OAuth 2.0 por vendedor, filas, logs e REST API propria.
 * Version: 1.0.0
 * Author: Codex
 * Text Domain: bling-erp-woocommerce-wcfm
 * Domain Path: /languages
 * Requires at least: 6.4
 * Requires PHP: 8.2
 * WC requires at least: 8.0
 * WC tested up to: 9.0
 *
 * @package BlingWcfm
 */

defined( 'ABSPATH' ) || exit;

define( 'BLING_WCFM_VERSION', '1.0.0' );
define( 'BLING_WCFM_FILE', __FILE__ );
define( 'BLING_WCFM_PATH', plugin_dir_path( __FILE__ ) );
define( 'BLING_WCFM_URL', plugin_dir_url( __FILE__ ) );
define( 'BLING_WCFM_BASENAME', plugin_basename( __FILE__ ) );

add_action(
	'before_woocommerce_init',
	static function (): void {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
				'custom_order_tables',
				__FILE__,
				true
			);
		}
	}
);

require_once BLING_WCFM_PATH . 'src/Autoloader.php';
\BlingWcfm\Autoloader::register();

register_activation_hook(
	__FILE__,
	static function (): void {
		\BlingWcfm\Install::activate();
	}
);

register_deactivation_hook(
	__FILE__,
	static function (): void {
		\BlingWcfm\Install::deactivate();
	}
);

add_action(
	'plugins_loaded',
	static function (): void {
		load_plugin_textdomain(
			'bling-erp-woocommerce-wcfm',
			false,
			dirname( BLING_WCFM_BASENAME ) . '/languages'
		);

		if ( version_compare( PHP_VERSION, '8.2', '<' ) ) {
			add_action(
				'admin_notices',
				static function (): void {
					echo '<div class="notice notice-error"><p>';
					esc_html_e( 'Bling ERP for WooCommerce + WCFM Marketplace requires PHP 8.2 or newer.', 'bling-erp-woocommerce-wcfm' );
					echo '</p></div>';
				}
			);
			return;
		}

		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action(
				'admin_notices',
				static function (): void {
					echo '<div class="notice notice-error"><p>';
					esc_html_e( 'Bling ERP for WooCommerce + WCFM Marketplace requires WooCommerce to be active.', 'bling-erp-woocommerce-wcfm' );
					echo '</p></div>';
				}
			);
			return;
		}

		\BlingWcfm\Plugin::instance()->init();
	},
	20
);

