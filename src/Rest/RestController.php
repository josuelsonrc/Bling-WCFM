<?php
/**
 * Plugin REST API.
 *
 * @package BlingWcfm
 */

namespace BlingWcfm\Rest;

use BlingWcfm\Auth\AuthService;
use BlingWcfm\Auth\CredentialsRepository;
use BlingWcfm\Integration\CustomerSyncService;
use BlingWcfm\Integration\OrderSyncService;
use BlingWcfm\Integration\ProductSyncService;
use BlingWcfm\Integration\StockSyncService;
use BlingWcfm\Integration\WebhookController;
use BlingWcfm\Support\Logger;
use BlingWcfm\Support\Queue;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

final class RestController {
	private const NAMESPACE = 'bling-wcfm/v1';

	private AuthService $auth;
	private CredentialsRepository $credentials;
	private ProductSyncService $products;
	private OrderSyncService $orders;
	private StockSyncService $stock;
	private CustomerSyncService $customers;
	private WebhookController $webhooks;
	private Logger $logger;
	private Queue $queue;

	public function __construct(
		AuthService $auth,
		CredentialsRepository $credentials,
		ProductSyncService $products,
		OrderSyncService $orders,
		StockSyncService $stock,
		CustomerSyncService $customers,
		WebhookController $webhooks,
		Logger $logger,
		Queue $queue
	) {
		$this->auth        = $auth;
		$this->credentials = $credentials;
		$this->products    = $products;
		$this->orders      = $orders;
		$this->stock       = $stock;
		$this->customers   = $customers;
		$this->webhooks    = $webhooks;
		$this->logger      = $logger;
		$this->queue       = $queue;
	}

	/**
	 * Registers routes.
	 */
	public function init(): void {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Registers REST API endpoints.
	 */
	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/oauth/callback',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'oauth_callback' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/oauth/connect',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'oauth_connect' ),
				'permission_callback' => array( $this, 'can_manage_vendor' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/oauth/revoke',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'oauth_revoke' ),
				'permission_callback' => array( $this, 'can_manage_vendor' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/status',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'status' ),
				'permission_callback' => array( $this, 'can_manage_vendor' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/logs',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'logs' ),
				'permission_callback' => array( $this, 'can_manage_vendor' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/products/import',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'import_product' ),
				'permission_callback' => array( $this, 'can_manage_vendor' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/products/export',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'export_product' ),
				'permission_callback' => array( $this, 'can_manage_vendor' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/orders/export',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'export_order' ),
				'permission_callback' => array( $this, 'can_manage_vendor' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/stock/sync',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'sync_stock' ),
				'permission_callback' => array( $this, 'can_manage_vendor' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/customers/sync',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'sync_customer' ),
				'permission_callback' => array( $this, 'can_manage_vendor' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/sync/jobs',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'sync_jobs' ),
				'permission_callback' => array( $this, 'can_manage_vendor' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/webhooks/bling',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this->webhooks, 'handle_bling_webhook' ),
				'permission_callback' => array( $this, 'webhook_permission' ),
			)
		);
	}

	/**
	 * OAuth callback from Bling.
	 */
	public function oauth_callback( WP_REST_Request $request ): WP_REST_Response {
		$code  = sanitize_text_field( (string) $request->get_param( 'code' ) );
		$state = sanitize_text_field( (string) $request->get_param( 'state' ) );

		$result = $this->auth->handle_callback( $code, $state );

		if ( is_wp_error( $result ) ) {
			$this->logger->error( 'Bling OAuth callback failed', array( 'type' => 'auth', 'error' => $result->get_error_message() ) );
			wp_safe_redirect( add_query_arg( 'bling_wcfm_oauth', 'error', admin_url( 'admin.php?page=bling-wcfm' ) ) );
			exit;
		}

		wp_safe_redirect( add_query_arg( 'bling_wcfm_oauth', 'success', $this->vendor_return_url( (int) $result ) ) );
		exit;
	}

	/**
	 * Returns authorization URL.
	 */
	public function oauth_connect( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$vendor_id = $this->request_vendor_id( $request );
		$url       = $this->auth->authorization_url( $vendor_id );

		if ( is_wp_error( $url ) ) {
			return $url;
		}

		return new WP_REST_Response( array( 'authorization_url' => $url ) );
	}

	/**
	 * Revokes connection.
	 */
	public function oauth_revoke( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$vendor_id = $this->request_vendor_id( $request );
		$result    = $this->auth->revoke( $vendor_id );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return new WP_REST_Response( array( 'ok' => true ) );
	}

	/**
	 * Returns connection status.
	 */
	public function status( WP_REST_Request $request ): WP_REST_Response {
		$vendor_id = $this->request_vendor_id( $request );
		$data      = $this->credentials->get( $vendor_id );

		unset( $data['access_token'], $data['refresh_token'] );

		return new WP_REST_Response( $data );
	}

	/**
	 * Returns logs.
	 */
	public function logs( WP_REST_Request $request ): WP_REST_Response {
		$vendor_id = $this->request_vendor_id( $request );
		$filters   = array(
			'vendor_id' => current_user_can( 'manage_woocommerce' ) ? absint( $request->get_param( 'vendor_id' ) ) : $vendor_id,
			'level'     => sanitize_key( (string) $request->get_param( 'level' ) ),
			'type'      => sanitize_key( (string) $request->get_param( 'type' ) ),
			'limit'     => absint( $request->get_param( 'limit' ) ?: 100 ),
		);

		return new WP_REST_Response( $this->logger->query( $filters ) );
	}

	/**
	 * Imports product now.
	 */
	public function import_product( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$vendor_id        = $this->request_vendor_id( $request );
		$bling_product_id = absint( $request->get_param( 'bling_product_id' ) );
		$page             = absint( $request->get_param( 'page' ) );

		if ( $bling_product_id ) {
			$product_id = $this->products->import_product( $vendor_id, $bling_product_id );

			if ( is_wp_error( $product_id ) ) {
				return $product_id;
			}

			return new WP_REST_Response( array( 'product_id' => $product_id ) );
		}

		$ids = $this->products->import_page( $vendor_id, max( 1, $page ) );

		return new WP_REST_Response( array( 'product_ids' => $ids ) );
	}

	/**
	 * Exports product now or queues it.
	 */
	public function export_product( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$vendor_id  = $this->request_vendor_id( $request );
		$product_id = absint( $request->get_param( 'product_id' ) );
		$async      = rest_sanitize_boolean( $request->get_param( 'async' ) );

		if ( ! $product_id ) {
			return new WP_Error( 'bling_wcfm_missing_product_id', __( 'product_id is required.', 'bling-erp-woocommerce-wcfm' ), array( 'status' => 400 ) );
		}

		if ( $async ) {
			$this->queue->enqueue( 'bling_wcfm_export_product', array( 'product_id' => $product_id, 'vendor_id' => $vendor_id ), 0 );
			return new WP_REST_Response( array( 'queued' => true ) );
		}

		$response = $this->products->export_product( $product_id, $vendor_id );

		return is_wp_error( $response ) ? $response : new WP_REST_Response( $response );
	}

	/**
	 * Exports order now or queues it.
	 */
	public function export_order( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$vendor_id = $this->request_vendor_id( $request );
		$order_id  = absint( $request->get_param( 'order_id' ) );
		$async     = rest_sanitize_boolean( $request->get_param( 'async' ) );

		if ( ! $order_id ) {
			return new WP_Error( 'bling_wcfm_missing_order_id', __( 'order_id is required.', 'bling-erp-woocommerce-wcfm' ), array( 'status' => 400 ) );
		}

		if ( $async ) {
			$this->queue->enqueue( 'bling_wcfm_export_order', array( 'order_id' => $order_id, 'vendor_id' => $vendor_id ), 0 );
			return new WP_REST_Response( array( 'queued' => true ) );
		}

		return new WP_REST_Response( $this->orders->export_order( $order_id, $vendor_id ) );
	}

	/**
	 * Syncs stock.
	 */
	public function sync_stock( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$vendor_id  = $this->request_vendor_id( $request );
		$product_id = absint( $request->get_param( 'product_id' ) );
		$direction  = sanitize_key( (string) ( $request->get_param( 'direction' ) ?: 'bling_to_woo' ) );

		if ( ! $product_id ) {
			$this->queue->enqueue( 'bling_wcfm_sync_vendor_stock', array( 'vendor_id' => $vendor_id, 'direction' => $direction ), 0 );
			return new WP_REST_Response( array( 'queued' => true ) );
		}

		$response = $this->stock->sync_product_stock( $vendor_id, $product_id, $direction );

		return is_wp_error( $response ) ? $response : new WP_REST_Response( array( 'ok' => true ) );
	}

	/**
	 * Syncs an order customer to Bling contacts.
	 */
	public function sync_customer( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$vendor_id = $this->request_vendor_id( $request );
		$order_id  = absint( $request->get_param( 'order_id' ) );
		$order     = $order_id ? wc_get_order( $order_id ) : false;

		if ( ! $order instanceof \WC_Order ) {
			return new WP_Error( 'bling_wcfm_missing_order', __( 'A valid order_id is required.', 'bling-erp-woocommerce-wcfm' ), array( 'status' => 400 ) );
		}

		$response = $this->customers->sync_order_customer( $vendor_id, $order );

		return is_wp_error( $response ) ? $response : new WP_REST_Response( $response );
	}

	/**
	 * Returns synchronization jobs.
	 */
	public function sync_jobs( WP_REST_Request $request ): WP_REST_Response {
		global $wpdb;

		$vendor_id = $this->request_vendor_id( $request );
		$limit     = min( 200, max( 1, absint( $request->get_param( 'limit' ) ?: 100 ) ) );

		if ( current_user_can( 'manage_woocommerce' ) && $request->get_param( 'vendor_id' ) ) {
			$vendor_id = absint( $request->get_param( 'vendor_id' ) );
		}

		if ( current_user_can( 'manage_woocommerce' ) && ! $vendor_id ) {
			$sql = $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}bling_wcfm_sync_jobs ORDER BY id DESC LIMIT %d", $limit );
		} else {
			$sql = $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}bling_wcfm_sync_jobs WHERE vendor_id = %d ORDER BY id DESC LIMIT %d", $vendor_id, $limit );
		}

		return new WP_REST_Response( $wpdb->get_results( $sql ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	/**
	 * Checks user permission for seller-scoped routes.
	 */
	public function can_manage_vendor( WP_REST_Request $request ): bool {
		if ( current_user_can( 'manage_woocommerce' ) ) {
			return true;
		}

		if ( ! is_user_logged_in() ) {
			return false;
		}

		$vendor_id = absint( $request->get_param( 'vendor_id' ) );

		return ! $vendor_id || $vendor_id === get_current_user_id();
	}

	/**
	 * Checks webhook secret when configured.
	 */
	public function webhook_permission( WP_REST_Request $request ): bool {
		$secret = \BlingWcfm\Plugin::instance()->settings()->webhook_secret();

		if ( '' === $secret ) {
			return true;
		}

		$provided = (string) ( $request->get_header( 'x-bling-wcfm-secret' ) ?: $request->get_param( 'secret' ) );

		return hash_equals( $secret, $provided );
	}

	private function request_vendor_id( WP_REST_Request $request ): int {
		if ( current_user_can( 'manage_woocommerce' ) && $request->get_param( 'vendor_id' ) ) {
			return absint( $request->get_param( 'vendor_id' ) );
		}

		return get_current_user_id();
	}

	private function vendor_return_url( int $vendor_id ): string {
		if ( function_exists( 'wcfm_get_endpoint_url' ) && function_exists( 'get_wcfm_page' ) ) {
			return wcfm_get_endpoint_url( 'wcfm-bling-integracao', '', get_wcfm_page() );
		}

		if ( current_user_can( 'manage_woocommerce' ) ) {
			return admin_url( 'admin.php?page=bling-wcfm' );
		}

		return get_edit_user_link( $vendor_id );
	}
}
