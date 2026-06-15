<?php
/**
 * Order synchronization.
 *
 * @package BlingWcfm
 */

namespace BlingWcfm\Integration;

use BlingWcfm\Api\BlingApiClient;
use BlingWcfm\Support\Logger;
use BlingWcfm\Support\Queue;
use WC_Order;
use WC_Order_Item_Product;
use WP_Error;

defined( 'ABSPATH' ) || exit;

final class OrderSyncService {
	private BlingApiClient $api;
	private CustomerSyncService $customers;
	private Logger $logger;

	public function __construct( BlingApiClient $api, CustomerSyncService $customers, Logger $logger ) {
		$this->api       = $api;
		$this->customers = $customers;
		$this->logger    = $logger;
	}

	/**
	 * Registers hooks.
	 */
	public function init( Queue $queue ): void {
		add_action( 'woocommerce_payment_complete', array( $this, 'enqueue_auto_export' ) );
		add_action( 'woocommerce_order_status_processing', array( $this, 'enqueue_auto_export' ) );
		add_action( 'woocommerce_order_status_completed', array( $this, 'enqueue_auto_export' ) );
		add_action( 'bling_wcfm_queue_export_order', array( $this, 'export_order' ), 10, 2 );
		add_action( 'bling_wcfm_queue_import_vendor_orders', array( $this, 'import_vendor_orders' ) );
	}

	/**
	 * Queues automatic order export.
	 *
	 * @param int $order_id Order ID.
	 */
	public function enqueue_auto_export( int $order_id ): void {
		$settings = \BlingWcfm\Plugin::instance()->settings();

		if ( 'yes' !== $settings->get( 'enabled' ) || 'yes' !== $settings->get( 'auto_export_orders' ) ) {
			return;
		}

		$order = wc_get_order( $order_id );

		if ( ! $order instanceof WC_Order ) {
			return;
		}

		$status = $order->get_status();
		$allowed = (array) $settings->get( 'order_export_statuses', array( 'processing', 'completed' ) );

		if ( ! in_array( $status, $allowed, true ) ) {
			return;
		}

		\BlingWcfm\Plugin::instance()->logger()->debug( 'Order queued for Bling export', array( 'type' => 'order', 'order_id' => $order_id ) );

		do_action( 'bling_wcfm_enqueue_order_export', $order_id );
		$queue = new Queue( \BlingWcfm\Plugin::instance()->logger() );
		$queue->enqueue( 'bling_wcfm_export_order', array( 'order_id' => $order_id ), 0 );
	}

	/**
	 * Exports one WooCommerce order, split by seller.
	 *
	 * @param int $order_id Order ID.
	 * @param int $only_vendor_id Optional vendor ID.
	 * @return array<int,array<string,mixed>>
	 */
	public function export_order( int $order_id, int $only_vendor_id = 0 ): array {
		$order = wc_get_order( $order_id );

		if ( ! $order instanceof WC_Order ) {
			return array();
		}

		$groups  = $this->items_by_vendor( $order );
		$results = array();

		foreach ( $groups as $vendor_id => $items ) {
			if ( $only_vendor_id && (int) $vendor_id !== $only_vendor_id ) {
				continue;
			}

			if ( empty( $items ) ) {
				continue;
			}

			$payload = $this->build_order_payload( $order, (int) $vendor_id, $items );
			$payload = (array) apply_filters( 'bling_wcfm_order_payload', $payload, $order, (int) $vendor_id, $items );

			$this->customers->sync_order_customer( (int) $vendor_id, $order );
			$response = $this->api->post( (int) $vendor_id, '/pedidos/vendas', $payload );

			if ( is_wp_error( $response ) ) {
				$this->logger->error(
					'Bling order export failed',
					array(
						'type'      => 'order',
						'vendor_id' => (int) $vendor_id,
						'order_id'  => $order_id,
						'error'     => $response->get_error_message(),
					)
				);
				$results[ (int) $vendor_id ] = array( 'status' => 'error', 'message' => $response->get_error_message() );
				continue;
			}

			$external_id = $this->extract_bling_id( $response );
			$this->save_export_meta( $order, (int) $vendor_id, $external_id, $response );

			$this->logger->info(
				'Bling order exported',
				array(
					'type'            => 'order',
					'vendor_id'       => (int) $vendor_id,
					'order_id'        => $order_id,
					'bling_order_id'  => $external_id,
				)
			);

			$results[ (int) $vendor_id ] = array( 'status' => 'success', 'bling_id' => $external_id, 'response' => $response );
		}

		return $results;
	}

	/**
	 * Imports recent Bling sales orders for a vendor.
	 */
	public function import_vendor_orders( int $vendor_id ): void {
		$response = $this->api->get(
			$vendor_id,
			'/pedidos/vendas',
			array(
				'pagina' => 1,
				'limite' => 50,
			)
		);

		if ( is_wp_error( $response ) ) {
			$this->logger->error( 'Bling order import failed', array( 'type' => 'order', 'vendor_id' => $vendor_id, 'error' => $response->get_error_message() ) );
			return;
		}

		$orders = $response['data'] ?? array();
		$orders = is_array( $orders ) ? $orders : array();

		foreach ( $orders as $record ) {
			if ( is_array( $record ) ) {
				$this->maybe_create_woo_order( $vendor_id, $record );
			}
		}
	}

	/**
	 * Groups product line items by WCFM seller.
	 *
	 * @return array<int,array<int,WC_Order_Item_Product>>
	 */
	private function items_by_vendor( WC_Order $order ): array {
		$groups = array();

		foreach ( $order->get_items( 'line_item' ) as $item ) {
			if ( ! $item instanceof WC_Order_Item_Product ) {
				continue;
			}

			$product_id = $item->get_variation_id() ?: $item->get_product_id();
			$vendor_id  = $this->vendor_id_for_product( (int) $product_id, $item );

			if ( ! $vendor_id ) {
				continue;
			}

			if ( ! isset( $groups[ $vendor_id ] ) ) {
				$groups[ $vendor_id ] = array();
			}

			$groups[ $vendor_id ][] = $item;
		}

		return $groups;
	}

	private function vendor_id_for_product( int $product_id, WC_Order_Item_Product $item ): int {
		$vendor_id = absint( $item->get_meta( '_vendor_id' ) );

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

	/**
	 * @param array<int,WC_Order_Item_Product> $items Items.
	 * @return array<string,mixed>
	 */
	private function build_order_payload( WC_Order $order, int $vendor_id, array $items ): array {
		$item_total = array_sum(
			array_map(
				static fn( WC_Order_Item_Product $item ): float => (float) $item->get_total(),
				$items
			)
		);

		$order_subtotal = max( 0.01, (float) $order->get_subtotal() );
		$freight        = ( (float) $order->get_shipping_total() ) * ( $item_total / $order_subtotal );

		$payload_items = array();

		foreach ( $items as $item ) {
			$product = $item->get_product();
			$sku     = $product ? $product->get_sku() : '';

			$payload_items[] = array(
				'codigo'     => $sku ?: (string) $item->get_product_id(),
				'descricao'  => $item->get_name(),
				'unidade'    => 'UN',
				'quantidade' => (float) $item->get_quantity(),
				'valor'      => (float) $order->get_item_subtotal( $item, false, false ),
			);
		}

		$document = $this->order_document( $order );
		$payload  = array(
			'numero'      => $order->get_order_number() . '-' . $vendor_id,
			'data'        => $order->get_date_created() ? $order->get_date_created()->date( 'Y-m-d' ) : current_time( 'Y-m-d' ),
			'contato'     => array(
				'nome'            => trim( $order->get_formatted_billing_full_name() ) ?: $order->get_billing_email(),
				'tipoPessoa'      => strlen( $document ) > 11 ? 'J' : 'F',
				'numeroDocumento' => $document,
				'email'           => $order->get_billing_email(),
				'telefone'        => $this->digits_only( $order->get_billing_phone() ),
			),
			'itens'       => $payload_items,
			'transporte'  => array(
				'frete' => round( $freight, 2 ),
			),
			'observacoes' => sprintf( 'WooCommerce order #%s | Vendor #%d', $order->get_order_number(), $vendor_id ),
		);

		if ( $order->get_discount_total() > 0 ) {
			$payload['desconto'] = array( 'valor' => (float) $order->get_discount_total() );
		}

		return $payload;
	}

	private function save_export_meta( WC_Order $order, int $vendor_id, string $external_id, array $response ): void {
		$exports = $order->get_meta( '_bling_wcfm_order_exports' );
		$exports = is_array( $exports ) ? $exports : array();

		$exports[ $vendor_id ] = array(
			'bling_id'    => $external_id,
			'exported_at' => current_time( 'mysql' ),
			'response'    => $response,
		);

		$order->update_meta_data( '_bling_wcfm_order_exports', $exports );
		$order->save();
	}

	/**
	 * @param array<string,mixed> $response API response.
	 */
	private function extract_bling_id( array $response ): string {
		foreach ( array( 'id', 'numero' ) as $key ) {
			if ( isset( $response[ $key ] ) && is_scalar( $response[ $key ] ) ) {
				return sanitize_text_field( (string) $response[ $key ] );
			}
		}

		if ( isset( $response['data']['id'] ) && is_scalar( $response['data']['id'] ) ) {
			return sanitize_text_field( (string) $response['data']['id'] );
		}

		return '';
	}

	/**
	 * Creates a minimal Woo order for a Bling order if not already imported.
	 *
	 * @param array<string,mixed> $record Bling order.
	 */
	private function maybe_create_woo_order( int $vendor_id, array $record ): void {
		$bling_id = sanitize_text_field( (string) ( $record['id'] ?? $record['numero'] ?? '' ) );

		if ( '' === $bling_id ) {
			return;
		}

		$existing = wc_get_orders(
			array(
				'limit'      => 1,
				'meta_key'   => '_bling_wcfm_import_id',
				'meta_value' => $bling_id,
				'return'     => 'ids',
			)
		);

		if ( $existing ) {
			return;
		}

		$order = wc_create_order();

		if ( is_wp_error( $order ) || ! $order instanceof WC_Order ) {
			return;
		}

		$contact = is_array( $record['contato'] ?? null ) ? $record['contato'] : array();
		$order->set_billing_first_name( sanitize_text_field( (string) ( $contact['nome'] ?? 'Cliente Bling' ) ) );
		$order->set_billing_email( sanitize_email( (string) ( $contact['email'] ?? '' ) ) );
		$order->update_meta_data( '_bling_wcfm_import_id', $bling_id );
		$order->update_meta_data( '_bling_wcfm_vendor_id', $vendor_id );
		$order->set_status( 'pending' );
		$order->save();

		$this->logger->info( 'WooCommerce order imported from Bling', array( 'type' => 'order', 'vendor_id' => $vendor_id, 'bling_order_id' => $bling_id, 'order_id' => $order->get_id() ) );
	}

	private function order_document( WC_Order $order ): string {
		foreach ( array( '_billing_cpf', '_billing_cnpj', 'billing_cpf', 'billing_cnpj' ) as $key ) {
			$value = $this->digits_only( (string) $order->get_meta( $key ) );

			if ( '' !== $value ) {
				return $value;
			}
		}

		return '';
	}

	private function digits_only( string $value ): string {
		return (string) preg_replace( '/\D+/', '', $value );
	}
}
