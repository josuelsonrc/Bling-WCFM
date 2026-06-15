<?php
/**
 * WCFM seller dashboard.
 *
 * @package BlingWcfm
 */

namespace BlingWcfm\Wcfm;

use BlingWcfm\Auth\AuthService;
use BlingWcfm\Auth\CredentialsRepository;
use BlingWcfm\Support\Logger;
use BlingWcfm\Support\Queue;
use BlingWcfm\Support\Settings;

defined( 'ABSPATH' ) || exit;

final class VendorDashboard {
	public const ENDPOINT = 'wcfm-bling-integracao';
	public const SLUG = 'bling-integracao';
	private const LEGACY_ENDPOINT = 'wcfm-bling-integracao-legacy';
	private const LEGACY_SLUG = 'minha-integracao-bling';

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
	 * Registers WCFM hooks.
	 */
	public function init(): void {
		add_filter( 'wcfm_query_vars', array( $this, 'query_vars' ), 30 );
		add_filter( 'wcfm_endpoint_title', array( $this, 'endpoint_title' ), 30, 2 );
		add_filter( 'wcfm_endpoints_slug', array( $this, 'endpoint_slug' ), 30 );
		add_filter( 'wcfm_menus', array( $this, 'menus' ), 60 );
		add_action( 'init', array( $this, 'register_endpoint' ), 130 );
		add_action( 'wcfm_load_views', array( $this, 'load_views' ), 60 );
		add_action( 'wp_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'admin_post_bling_wcfm_vendor_connect', array( $this, 'connect' ) );
		add_action( 'admin_post_bling_wcfm_vendor_revoke', array( $this, 'revoke' ) );
		add_action( 'admin_post_bling_wcfm_vendor_sync', array( $this, 'manual_sync' ) );
	}

	/**
	 * Adds WCFM query var.
	 *
	 * @param array<string,string> $query_vars Query vars.
	 * @return array<string,string>
	 */
	public function query_vars( array $query_vars ): array {
		$modified = function_exists( 'wcfm_get_option' ) ? wcfm_get_option( 'wcfm_endpoints', array() ) : array();
		$query_vars[ self::ENDPOINT ] = ! empty( $modified[ self::ENDPOINT ] ) ? $modified[ self::ENDPOINT ] : self::SLUG;
		$query_vars[ self::LEGACY_ENDPOINT ] = self::LEGACY_SLUG;

		return $query_vars;
	}

	/**
	 * Adds endpoint title.
	 */
	public function endpoint_title( string $title, string $endpoint ): string {
		return in_array( $endpoint, array( self::ENDPOINT, self::LEGACY_ENDPOINT ), true ) ? __( 'Minha Integracao Bling', 'bling-erp-woocommerce-wcfm' ) : $title;
	}

	/**
	 * Adds endpoint slug.
	 *
	 * @param array<string,string> $endpoints Endpoints.
	 * @return array<string,string>
	 */
	public function endpoint_slug( array $endpoints ): array {
		$endpoints[ self::ENDPOINT ] = self::SLUG;

		return $endpoints;
	}

	/**
	 * Registers WCFM endpoints.
	 */
	public function register_endpoint(): void {
		global $WCFM_Query;

		if ( is_object( $WCFM_Query ) && method_exists( $WCFM_Query, 'init_query_vars' ) && method_exists( $WCFM_Query, 'add_endpoints' ) ) {
			$WCFM_Query->init_query_vars();
			$WCFM_Query->add_endpoints();
		}

		if ( ! get_option( 'bling_wcfm_endpoint_flushed_v2' ) ) {
			flush_rewrite_rules();
			update_option( 'bling_wcfm_endpoint_flushed_v2', 'yes' );
		}
	}

	/**
	 * Adds WCFM menu.
	 *
	 * @param array<string,array<string,mixed>> $menus Menus.
	 * @return array<string,array<string,mixed>>
	 */
	public function menus( array $menus ): array {
		if ( ! $this->is_allowed_user() ) {
			return $menus;
		}

		$menus[ self::ENDPOINT ] = array(
			'label'    => __( 'Minha Integracao Bling', 'bling-erp-woocommerce-wcfm' ),
			'url'      => $this->page_url(),
			'icon'     => 'exchange-alt',
			'priority' => 57,
		);

		return $menus;
	}

	/**
	 * Loads WCFM view.
	 */
	public function load_views( string $end_point ): void {
		if ( ! in_array( $end_point, array( self::ENDPOINT, self::LEGACY_ENDPOINT ), true ) ) {
			return;
		}

		if ( ! $this->is_allowed_user() ) {
			if ( function_exists( 'wcfm_restriction_message_show' ) ) {
				wcfm_restriction_message_show( __( 'Minha Integracao Bling', 'bling-erp-woocommerce-wcfm' ) );
			}
			return;
		}

		$vendor_id  = get_current_user_id();
		$connection = $this->credentials->get( $vendor_id );
		$logs       = $this->logger->query( array( 'vendor_id' => $vendor_id, 'limit' => 25 ) );
		$stats      = $this->stats( $vendor_id );
		$page_url   = $this->page_url();

		include BLING_WCFM_PATH . 'templates/vendor-dashboard.php';
	}

	/**
	 * Enqueues WCFM assets.
	 */
	public function assets(): void {
		if ( ! function_exists( 'is_wcfm_endpoint_url' ) || ( ! is_wcfm_endpoint_url( self::ENDPOINT ) && ! is_wcfm_endpoint_url( self::LEGACY_ENDPOINT ) ) ) {
			return;
		}

		wp_enqueue_style( 'bling-wcfm-vendor', BLING_WCFM_URL . 'assets/css/vendor.css', array(), BLING_WCFM_VERSION );
	}

	/**
	 * Starts OAuth connect flow.
	 */
	public function connect(): void {
		if ( ! $this->is_allowed_user() ) {
			wp_die( esc_html__( 'Sem permissao.', 'bling-erp-woocommerce-wcfm' ) );
		}

		check_admin_referer( 'bling_wcfm_vendor_connect' );

		$url = $this->auth->authorization_url( get_current_user_id() );

		if ( is_wp_error( $url ) ) {
			wp_safe_redirect( add_query_arg( 'bling_wcfm_error', rawurlencode( $url->get_error_message() ), $this->page_url() ) );
			exit;
		}

		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * Revokes OAuth connection.
	 */
	public function revoke(): void {
		if ( ! $this->is_allowed_user() ) {
			wp_die( esc_html__( 'Sem permissao.', 'bling-erp-woocommerce-wcfm' ) );
		}

		check_admin_referer( 'bling_wcfm_vendor_revoke' );
		$this->auth->revoke( get_current_user_id() );

		wp_safe_redirect( add_query_arg( 'bling_wcfm_revoked', '1', $this->page_url() ) );
		exit;
	}

	/**
	 * Queues manual seller sync.
	 */
	public function manual_sync(): void {
		if ( ! $this->is_allowed_user() ) {
			wp_die( esc_html__( 'Sem permissao.', 'bling-erp-woocommerce-wcfm' ) );
		}

		check_admin_referer( 'bling_wcfm_vendor_sync' );

		$task      = sanitize_key( (string) ( $_POST['task'] ?? 'stock' ) );
		$vendor_id = get_current_user_id();

		if ( 'orders' === $task ) {
			$this->queue->enqueue( 'bling_wcfm_import_vendor_orders', array( 'vendor_id' => $vendor_id ), 0 );
		} elseif ( 'products' === $task ) {
			$this->queue->enqueue( 'bling_wcfm_import_products_page', array( 'vendor_id' => $vendor_id, 'page' => 1 ), 0 );
		} else {
			$this->queue->enqueue( 'bling_wcfm_sync_vendor_stock', array( 'vendor_id' => $vendor_id ), 0 );
		}

		wp_safe_redirect( add_query_arg( 'bling_wcfm_sync', 'queued', $this->page_url() ) );
		exit;
	}

	/**
	 * Returns WCFM endpoint URL.
	 */
	private function page_url(): string {
		if ( function_exists( 'wcfm_get_endpoint_url' ) && function_exists( 'get_wcfm_page' ) ) {
			return wcfm_get_endpoint_url( self::ENDPOINT, '', get_wcfm_page() );
		}

		return add_query_arg( self::SLUG, '', home_url( '/' ) );
	}

	/**
	 * Checks seller access.
	 */
	private function is_allowed_user(): bool {
		if ( current_user_can( 'manage_woocommerce' ) ) {
			return true;
		}

		if ( function_exists( 'wcfm_is_vendor' ) && wcfm_is_vendor() ) {
			return true;
		}

		$user = wp_get_current_user();

		return (bool) array_intersect( array( 'wcfm_vendor', 'seller', 'vendor', 'shop_staff' ), (array) $user->roles );
	}

	/**
	 * @return array<string,int|string>
	 */
	private function stats( int $vendor_id ): array {
		global $wpdb;

		$products = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(post_id) FROM {$wpdb->postmeta} WHERE meta_key = '_bling_wcfm_vendor_id' AND meta_value = %d",
				$vendor_id
			)
		);

		$errors = count( $this->logger->query( array( 'vendor_id' => $vendor_id, 'level' => 'error', 'limit' => 100 ) ) );

		return array(
			'products'       => $products,
			'errors'         => $errors,
			'last_sync'      => get_user_meta( $vendor_id, '_bling_wcfm_last_sync', true ) ?: __( 'Ainda nao executada', 'bling-erp-woocommerce-wcfm' ),
			'orders_exported' => (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(*) FROM {$wpdb->prefix}bling_wcfm_logs WHERE vendor_id = %d AND type = 'order' AND message LIKE %s",
					$vendor_id,
					'%exported%'
				)
			),
		);
	}
}
