<?php
/**
 * Action Scheduler / WP-Cron queue abstraction.
 *
 * @package BlingWcfm
 */

namespace BlingWcfm\Support;

defined( 'ABSPATH' ) || exit;

final class Queue {
	private Logger $logger;

	public function __construct( Logger $logger ) {
		$this->logger = $logger;
	}

	/**
	 * Registers queue action handlers.
	 */
	public function init(): void {
		add_action( 'bling_wcfm_export_order', array( $this, 'handle_order_export' ), 10, 2 );
		add_action( 'bling_wcfm_export_product', array( $this, 'handle_product_export' ), 10, 2 );
		add_action( 'bling_wcfm_import_product', array( $this, 'handle_product_import' ), 10, 2 );
		add_action( 'bling_wcfm_import_products_page', array( $this, 'handle_products_page_import' ), 10, 2 );
		add_action( 'bling_wcfm_sync_product_stock', array( $this, 'handle_product_stock_sync' ), 10, 3 );
		add_action( 'bling_wcfm_sync_vendor_stock', array( $this, 'handle_vendor_stock_sync' ), 10, 1 );
		add_action( 'bling_wcfm_import_vendor_orders', array( $this, 'handle_vendor_order_import' ), 10, 1 );
	}

	/**
	 * Enqueues an action.
	 *
	 * @param string              $hook Hook name.
	 * @param array<string,mixed> $args Args.
	 * @param int                 $delay Delay in seconds.
	 */
	public function enqueue( string $hook, array $args = array(), int $delay = 0 ): void {
		$this->record_job( $hook, $args, $delay );

		if ( function_exists( 'as_enqueue_async_action' ) && 0 === $delay ) {
			as_enqueue_async_action( $hook, $args, 'bling-wcfm', true );
			return;
		}

		if ( function_exists( 'as_schedule_single_action' ) ) {
			as_schedule_single_action( time() + max( 0, $delay ), $hook, $args, 'bling-wcfm', true );
			return;
		}

		wp_schedule_single_event( time() + max( 0, $delay ), $hook, $args );
	}

	/**
	 * Delegates order export.
	 */
	public function handle_order_export( int $order_id, int $vendor_id = 0 ): void {
		do_action( 'bling_wcfm_queue_export_order', $order_id, $vendor_id );
	}

	/**
	 * Delegates product export.
	 */
	public function handle_product_export( int $product_id, int $vendor_id = 0 ): void {
		do_action( 'bling_wcfm_queue_export_product', $product_id, $vendor_id );
	}

	/**
	 * Delegates product import.
	 */
	public function handle_product_import( int $vendor_id, int $bling_product_id ): void {
		if ( $bling_product_id <= 0 ) {
			do_action( 'bling_wcfm_queue_import_products_page', $vendor_id, 1 );
			return;
		}

		do_action( 'bling_wcfm_queue_import_product', $vendor_id, $bling_product_id );
	}

	/**
	 * Delegates product page import.
	 */
	public function handle_products_page_import( int $vendor_id, int $page = 1 ): void {
		do_action( 'bling_wcfm_queue_import_products_page', $vendor_id, $page );
	}

	/**
	 * Delegates product stock synchronization.
	 */
	public function handle_product_stock_sync( int $vendor_id, int $product_id, string $direction = 'bling_to_woo'): void {
		do_action( 'bling_wcfm_queue_sync_product_stock', $vendor_id, $product_id, $direction );
	}

	/**
	 * Delegates vendor stock synchronization.
	 */
	public function handle_vendor_stock_sync( int $vendor_id ): void {
		do_action( 'bling_wcfm_queue_sync_vendor_stock', $vendor_id );
	}

	/**
	 * Delegates vendor order import.
	 */
	public function handle_vendor_order_import( int $vendor_id ): void {
		do_action( 'bling_wcfm_queue_import_vendor_orders', $vendor_id );
	}

	/**
	 * Records a queue job for monitoring.
	 *
	 * @param string              $hook Hook.
	 * @param array<string,mixed> $args Args.
	 * @param int                 $delay Delay.
	 */
	private function record_job( string $hook, array $args, int $delay ): void {
		global $wpdb;

		$object_type = str_replace( 'bling_wcfm_', '', $hook );
		$object_id   = absint( $args['order_id'] ?? $args['product_id'] ?? $args['bling_product_id'] ?? 0 );
		$vendor_id   = absint( $args['vendor_id'] ?? 0 );

		$wpdb->insert(
			$wpdb->prefix . 'bling_wcfm_sync_jobs',
			array(
				'vendor_id'    => $vendor_id ?: null,
				'object_type'  => sanitize_key( $object_type ),
				'object_id'    => $object_id ?: null,
				'direction'    => sanitize_key( (string) ( $args['direction'] ?? 'queued' ) ),
				'status'       => 'pending',
				'payload'      => wp_json_encode( $args ),
				'scheduled_at' => gmdate( 'Y-m-d H:i:s', time() + max( 0, $delay ) ),
			),
			array( '%d', '%s', '%d', '%s', '%s', '%s', '%s' )
		);

		$this->logger->debug(
			'Queue job scheduled',
			array(
				'type'      => 'queue',
				'hook'      => $hook,
				'vendor_id' => $vendor_id,
				'object_id' => $object_id,
			)
		);
	}
}
