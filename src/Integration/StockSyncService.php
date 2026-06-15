<?php
/**
 * Stock synchronization.
 *
 * @package BlingWcfm
 */

namespace BlingWcfm\Integration;

use BlingWcfm\Api\BlingApiClient;
use BlingWcfm\Support\Logger;
use BlingWcfm\Support\Queue;
use WC_Product;
use WP_Error;

defined( 'ABSPATH' ) || exit;

final class StockSyncService {
	private BlingApiClient $api;
	private Logger $logger;

	public function __construct( BlingApiClient $api, Logger $logger ) {
		$this->api    = $api;
		$this->logger = $logger;
	}

	/**
	 * Registers hooks.
	 */
	public function init( Queue $queue ): void {
		add_action( 'woocommerce_product_set_stock', array( $this, 'queue_stock_export_from_product' ) );
		add_action( 'woocommerce_variation_set_stock', array( $this, 'queue_stock_export_from_product' ) );
		add_action( 'bling_wcfm_queue_sync_product_stock', array( $this, 'sync_product_stock' ), 10, 3 );
		add_action( 'bling_wcfm_queue_sync_vendor_stock', array( $this, 'sync_vendor_stock' ) );
	}

	/**
	 * Queues Woo -> Bling stock export for stock updates.
	 *
	 * @param WC_Product $product Product.
	 */
	public function queue_stock_export_from_product( WC_Product $product ): void {
		$settings = \BlingWcfm\Plugin::instance()->settings();
		$direction = (string) $settings->get( 'stock_direction', 'bling_to_woo' );

		if ( 'yes' !== $settings->get( 'enabled' ) || ! in_array( $direction, array( 'woo_to_bling', 'bidirectional' ), true ) ) {
			return;
		}

		$product_id = $product->get_id();
		$vendor_id  = $this->vendor_id_for_product( $product_id );

		if ( $vendor_id ) {
			$queue = new Queue( \BlingWcfm\Plugin::instance()->logger() );
			$queue->enqueue(
				'bling_wcfm_sync_product_stock',
				array(
					'vendor_id'  => $vendor_id,
					'product_id' => $product_id,
					'direction'  => 'woo_to_bling',
				),
				30
			);
		}
	}

	/**
	 * Syncs one product stock.
	 *
	 * @param int    $vendor_id Vendor ID.
	 * @param int    $product_id Product ID.
	 * @param string $direction Direction.
	 * @return true|WP_Error
	 */
	public function sync_product_stock( int $vendor_id, int $product_id, string $direction = 'bling_to_woo' ): true|WP_Error {
		$product = wc_get_product( $product_id );

		if ( ! $product instanceof WC_Product ) {
			return new WP_Error( 'bling_wcfm_invalid_product', __( 'Invalid product for stock sync.', 'bling-erp-woocommerce-wcfm' ) );
		}

		if ( 'woo_to_bling' === $direction ) {
			return $this->push_stock_to_bling( $vendor_id, $product );
		}

		if ( 'bling_to_woo' === $direction ) {
			return $this->pull_stock_from_bling( $vendor_id, $product );
		}

		$pull = $this->pull_stock_from_bling( $vendor_id, $product );

		if ( is_wp_error( $pull ) ) {
			return $pull;
		}

		return $this->push_stock_to_bling( $vendor_id, $product );
	}

	/**
	 * Syncs stock for all products owned by a vendor.
	 */
	public function sync_vendor_stock( int $vendor_id ): void {
		$products = get_posts(
			array(
				'post_type'      => array( 'product', 'product_variation' ),
				'post_status'    => array( 'publish', 'private' ),
				'author'         => $vendor_id,
				'fields'         => 'ids',
				'posts_per_page' => 100,
			)
		);

		$direction = (string) \BlingWcfm\Plugin::instance()->settings()->get( 'stock_direction', 'bling_to_woo' );

		foreach ( $products as $product_id ) {
			$this->sync_product_stock( $vendor_id, absint( $product_id ), $direction );
		}
	}

	/**
	 * Pushes local stock to Bling.
	 *
	 * @return true|WP_Error
	 */
	private function push_stock_to_bling( int $vendor_id, WC_Product $product ): true|WP_Error {
		$bling_id = (string) get_post_meta( $product->get_id(), '_bling_wcfm_product_id', true );

		if ( '' === $bling_id ) {
			return new WP_Error( 'bling_wcfm_missing_bling_product_id', __( 'Product is not linked to Bling.', 'bling-erp-woocommerce-wcfm' ) );
		}

		$payload = array(
			'estoque' => array(
				'saldoVirtualTotal' => (float) $product->get_stock_quantity(),
			),
		);

		$payload  = (array) apply_filters( 'bling_wcfm_stock_payload', $payload, $product, $vendor_id );
		$response = $this->api->patch( $vendor_id, '/produtos/' . rawurlencode( $bling_id ), $payload );

		if ( is_wp_error( $response ) ) {
			$this->logger->error( 'Stock export to Bling failed', array( 'type' => 'stock', 'vendor_id' => $vendor_id, 'product_id' => $product->get_id(), 'error' => $response->get_error_message() ) );
			return $response;
		}

		update_post_meta( $product->get_id(), '_bling_wcfm_stock_synced_at', current_time( 'mysql' ) );
		return true;
	}

	/**
	 * Pulls stock from Bling into WooCommerce.
	 *
	 * @return true|WP_Error
	 */
	private function pull_stock_from_bling( int $vendor_id, WC_Product $product ): true|WP_Error {
		$bling_id = (string) get_post_meta( $product->get_id(), '_bling_wcfm_product_id', true );

		if ( '' === $bling_id ) {
			return new WP_Error( 'bling_wcfm_missing_bling_product_id', __( 'Product is not linked to Bling.', 'bling-erp-woocommerce-wcfm' ) );
		}

		$response = $this->api->get( $vendor_id, '/produtos/' . rawurlencode( $bling_id ) );

		if ( is_wp_error( $response ) ) {
			$this->logger->error( 'Stock import from Bling failed', array( 'type' => 'stock', 'vendor_id' => $vendor_id, 'product_id' => $product->get_id(), 'error' => $response->get_error_message() ) );
			return $response;
		}

		$data  = is_array( $response['data'] ?? null ) ? $response['data'] : $response;
		$stock = $data['estoque']['saldoVirtualTotal'] ?? $data['estoque']['saldo'] ?? null;

		if ( null !== $stock && is_numeric( $stock ) ) {
			$product->set_manage_stock( true );
			$product->set_stock_quantity( (float) $stock );
			$product->set_stock_status( (float) $stock > 0 ? 'instock' : 'outofstock' );
			$product->save();
			update_post_meta( $product->get_id(), '_bling_wcfm_stock_synced_at', current_time( 'mysql' ) );
		}

		return true;
	}

	private function vendor_id_for_product( int $product_id ): int {
		$vendor_id = absint( get_post_meta( $product_id, '_bling_wcfm_vendor_id', true ) );

		if ( $vendor_id ) {
			return $vendor_id;
		}

		if ( function_exists( 'wcfm_get_vendor_id_by_post' ) ) {
			$vendor_id = absint( wcfm_get_vendor_id_by_post( $product_id ) );
		}

		if ( ! $vendor_id ) {
			$vendor_id = absint( get_post_field( 'post_author', $product_id ) );
		}

		return $vendor_id;
	}
}

