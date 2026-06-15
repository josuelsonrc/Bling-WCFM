<?php
/**
 * Admin dashboard.
 *
 * @package BlingWcfm
 */

namespace BlingWcfm\Admin;

use BlingWcfm\Auth\AuthService;
use BlingWcfm\Auth\CredentialsRepository;
use BlingWcfm\Install;
use BlingWcfm\Support\Logger;
use BlingWcfm\Support\Queue;
use BlingWcfm\Support\Settings;

defined( 'ABSPATH' ) || exit;

final class AdminPage {
	private Settings $settings;
	private CredentialsRepository $credentials;
	private AuthService $auth;
	private Logger $logger;
	private Queue $queue;

	public function __construct( Settings $settings, CredentialsRepository $credentials, AuthService $auth, Logger $logger, Queue $queue ) {
		$this->settings    = $settings;
		$this->credentials = $credentials;
		$this->auth        = $auth;
		$this->logger      = $logger;
		$this->queue       = $queue;
	}

	/**
	 * Registers hooks.
	 */
	public function init(): void {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'admin_post_bling_wcfm_save_settings', array( $this, 'save_settings' ) );
		add_action( 'admin_post_bling_wcfm_export_logs', array( $this, 'export_logs' ) );
		add_action( 'admin_post_bling_wcfm_export_logs_excel', array( $this, 'export_logs_excel' ) );
		add_action( 'admin_post_bling_wcfm_run_sync', array( $this, 'run_sync' ) );
	}

	/**
	 * Adds admin menu.
	 */
	public function menu(): void {
		add_submenu_page(
			'woocommerce',
			__( 'Bling ERP', 'bling-erp-woocommerce-wcfm' ),
			__( 'Bling ERP', 'bling-erp-woocommerce-wcfm' ),
			'manage_woocommerce',
			'bling-wcfm',
			array( $this, 'render' )
		);
	}

	/**
	 * Enqueues admin assets.
	 */
	public function assets( string $hook ): void {
		if ( false === strpos( $hook, 'bling-wcfm' ) ) {
			return;
		}

		wp_enqueue_style( 'bling-wcfm-admin', BLING_WCFM_URL . 'assets/css/admin.css', array(), BLING_WCFM_VERSION );
	}

	/**
	 * Renders admin page.
	 */
	public function render(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		$settings = $this->settings->all();
		$logs     = $this->logger->query( array( 'limit' => 50 ) );
		$counts   = $this->dashboard_counts();
		$callback = $this->settings->callback_url();
		$has_credentials = $this->settings->has_app_credentials();
		$has_webhook_secret = '' !== $this->settings->webhook_secret();

		include BLING_WCFM_PATH . 'templates/admin-page.php';
	}

	/**
	 * Saves settings.
	 */
	public function save_settings(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Sem permissao.', 'bling-erp-woocommerce-wcfm' ) );
		}

		check_admin_referer( 'bling_wcfm_save_settings' );

		$raw = isset( $_POST['bling_wcfm'] ) && is_array( $_POST['bling_wcfm'] )
			? wp_unslash( $_POST['bling_wcfm'] )
			: array();

		$this->settings->update( $raw );
		Install::schedule_cron();

		wp_safe_redirect( add_query_arg( 'settings-updated', 'true', admin_url( 'admin.php?page=bling-wcfm' ) ) );
		exit;
	}

	/**
	 * Exports logs as CSV.
	 */
	public function export_logs(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Sem permissao.', 'bling-erp-woocommerce-wcfm' ) );
		}

		check_admin_referer( 'bling_wcfm_export_logs' );

		$this->logger->export_csv(
			array(
				'vendor_id' => absint( $_GET['vendor_id'] ?? 0 ),
				'level'     => sanitize_key( (string) ( $_GET['level'] ?? '' ) ),
				'type'      => sanitize_key( (string) ( $_GET['type'] ?? '' ) ),
			)
		);
	}

	/**
	 * Exports logs as Excel-compatible file.
	 */
	public function export_logs_excel(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Sem permissao.', 'bling-erp-woocommerce-wcfm' ) );
		}

		check_admin_referer( 'bling_wcfm_export_logs_excel' );

		$this->logger->export_excel(
			array(
				'vendor_id' => absint( $_GET['vendor_id'] ?? 0 ),
				'level'     => sanitize_key( (string) ( $_GET['level'] ?? '' ) ),
				'type'      => sanitize_key( (string) ( $_GET['type'] ?? '' ) ),
			)
		);
	}

	/**
	 * Queues manual sync.
	 */
	public function run_sync(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Sem permissao.', 'bling-erp-woocommerce-wcfm' ) );
		}

		check_admin_referer( 'bling_wcfm_run_sync' );

		$vendor_id = absint( $_POST['vendor_id'] ?? 0 );
		$task      = sanitize_key( (string) ( $_POST['task'] ?? 'stock' ) );
		$vendors   = $vendor_id ? array( $vendor_id ) : $this->credentials->connected_vendor_ids();

		foreach ( $vendors as $id ) {
			if ( 'orders' === $task ) {
				$this->queue->enqueue( 'bling_wcfm_import_vendor_orders', array( 'vendor_id' => (int) $id ), 0 );
			} elseif ( 'products' === $task ) {
				$this->queue->enqueue( 'bling_wcfm_import_products_page', array( 'vendor_id' => (int) $id, 'page' => 1 ), 0 );
			} else {
				$this->queue->enqueue( 'bling_wcfm_sync_vendor_stock', array( 'vendor_id' => (int) $id ), 0 );
			}
		}

		wp_safe_redirect( add_query_arg( 'bling_wcfm_sync', 'queued', admin_url( 'admin.php?page=bling-wcfm' ) ) );
		exit;
	}

	/**
	 * @return array<string,int>
	 */
	private function dashboard_counts(): array {
		global $wpdb;

		$connected = $this->credentials->counts()['connected'];
		$products  = (int) $wpdb->get_var( "SELECT COUNT(post_id) FROM {$wpdb->postmeta} WHERE meta_key = '_bling_wcfm_product_id'" );
		$logs      = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}bling_wcfm_logs WHERE level = 'error'" );
		$jobs      = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}bling_wcfm_sync_jobs WHERE status = 'pending'" );
		$api_calls = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}bling_wcfm_api_usage WHERE created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)" );

		return array(
			'connected' => $connected,
			'products'  => $products,
			'errors'    => $logs,
			'jobs'      => $jobs,
			'api_calls' => $api_calls,
		);
	}
}
