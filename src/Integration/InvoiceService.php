<?php
/**
 * Fiscal document status scaffold.
 *
 * @package BlingWcfm
 */

namespace BlingWcfm\Integration;

use WC_Order;

defined( 'ABSPATH' ) || exit;

final class InvoiceService {
	/**
	 * Registers hooks.
	 */
	public function init(): void {
		add_action( 'add_meta_boxes', array( $this, 'add_meta_boxes' ) );
	}

	/**
	 * Adds invoice status boxes for classic orders and HPOS screen.
	 */
	public function add_meta_boxes(): void {
		add_meta_box(
			'bling_wcfm_invoice_status',
			__( 'Bling fiscal documents', 'bling-erp-woocommerce-wcfm' ),
			array( $this, 'render_meta_box' ),
			'shop_order',
			'side',
			'default'
		);

		add_meta_box(
			'bling_wcfm_invoice_status',
			__( 'Bling fiscal documents', 'bling-erp-woocommerce-wcfm' ),
			array( $this, 'render_meta_box' ),
			'woocommerce_page_wc-orders',
			'side',
			'default'
		);
	}

	/**
	 * Renders fiscal document status.
	 *
	 * @param mixed $object Post or WC_Order.
	 */
	public function render_meta_box( mixed $object ): void {
		$order = $object instanceof WC_Order ? $object : wc_get_order( $object->ID ?? 0 );

		if ( ! $order instanceof WC_Order ) {
			return;
		}

		$status = (string) $order->get_meta( '_bling_wcfm_invoice_status' );
		$number = (string) $order->get_meta( '_bling_wcfm_invoice_number' );
		$key    = (string) $order->get_meta( '_bling_wcfm_invoice_key' );

		echo '<p><strong>' . esc_html__( 'Status:', 'bling-erp-woocommerce-wcfm' ) . '</strong> ' . esc_html( $status ?: __( 'Aguardando integracao fiscal', 'bling-erp-woocommerce-wcfm' ) ) . '</p>';

		if ( $number ) {
			echo '<p><strong>' . esc_html__( 'Numero:', 'bling-erp-woocommerce-wcfm' ) . '</strong> ' . esc_html( $number ) . '</p>';
		}

		if ( $key ) {
			echo '<p><strong>' . esc_html__( 'Chave:', 'bling-erp-woocommerce-wcfm' ) . '</strong><br><code>' . esc_html( $key ) . '</code></p>';
		}

		do_action( 'bling_wcfm_invoice_status_meta_box', $order );
	}
}

