<?php
/**
 * Webhook handlers.
 *
 * @package BlingWcfm
 */

namespace BlingWcfm\Integration;

use BlingWcfm\Support\Logger;
use WP_REST_Request;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

final class WebhookController {
	private ProductSyncService $products;
	private OrderSyncService $orders;
	private StockSyncService $stock;
	private Logger $logger;

	public function __construct( ProductSyncService $products, OrderSyncService $orders, StockSyncService $stock, Logger $logger ) {
		$this->products = $products;
		$this->orders   = $orders;
		$this->stock    = $stock;
		$this->logger   = $logger;
	}

	/**
	 * Registers WooCommerce outbound hooks.
	 */
	public function init(): void {
		add_action( 'woocommerce_order_status_cancelled', array( $this, 'handle_woo_order_cancelled' ) );
	}

	/**
	 * Handles inbound Bling webhook.
	 */
	public function handle_bling_webhook( WP_REST_Request $request ): WP_REST_Response {
		$vendor_id = absint( $request->get_param( 'vendor_id' ) );
		$payload   = $request->get_json_params();
		$payload   = is_array( $payload ) ? $payload : array();
		$event     = sanitize_key( (string) ( $payload['event'] ?? $payload['evento'] ?? $request->get_param( 'event' ) ) );
		$object_id = absint( $payload['id'] ?? $payload['data']['id'] ?? 0 );

		$this->logger->info( 'Bling webhook received', array( 'type' => 'webhook', 'vendor_id' => $vendor_id, 'event' => $event, 'object_id' => $object_id ) );

		if ( ! $vendor_id ) {
			return new WP_REST_Response( array( 'ok' => true, 'queued' => false, 'reason' => 'missing_vendor_id' ), 202 );
		}

		if ( str_contains( $event, 'produto' ) && $object_id ) {
			\BlingWcfm\Plugin::instance()->settings();
			$queue = new \BlingWcfm\Support\Queue( \BlingWcfm\Plugin::instance()->logger() );
			$queue->enqueue( 'bling_wcfm_import_product', array( 'vendor_id' => $vendor_id, 'bling_product_id' => $object_id ), 0 );
		}

		if ( str_contains( $event, 'estoque' ) && $object_id ) {
			$this->logger->info( 'Stock webhook mapped for later product lookup', array( 'type' => 'stock', 'vendor_id' => $vendor_id, 'bling_object_id' => $object_id ) );
		}

		if ( str_contains( $event, 'pedido' ) ) {
			$queue = new \BlingWcfm\Support\Queue( \BlingWcfm\Plugin::instance()->logger() );
			$queue->enqueue( 'bling_wcfm_import_vendor_orders', array( 'vendor_id' => $vendor_id ), 0 );
		}

		return new WP_REST_Response( array( 'ok' => true, 'queued' => true ), 202 );
	}

	/**
	 * Logs a WooCommerce cancellation for future outbound webhook mapping.
	 */
	public function handle_woo_order_cancelled( int $order_id ): void {
		$this->logger->info( 'WooCommerce order cancellation observed', array( 'type' => 'webhook', 'order_id' => $order_id ) );
	}
}

