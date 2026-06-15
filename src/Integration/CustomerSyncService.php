<?php
/**
 * Customer/contact synchronization.
 *
 * @package BlingWcfm
 */

namespace BlingWcfm\Integration;

use BlingWcfm\Api\BlingApiClient;
use BlingWcfm\Support\Logger;
use WC_Order;
use WP_Error;

defined( 'ABSPATH' ) || exit;

final class CustomerSyncService {
	private BlingApiClient $api;
	private Logger $logger;

	public function __construct( BlingApiClient $api, Logger $logger ) {
		$this->api    = $api;
		$this->logger = $logger;
	}

	/**
	 * Creates or updates a Bling contact from a WooCommerce order.
	 *
	 * @param int      $vendor_id Vendor ID.
	 * @param WC_Order $order Order.
	 * @return array<string,mixed>|WP_Error
	 */
	public function sync_order_customer( int $vendor_id, WC_Order $order ): array|WP_Error {
		$payload = $this->build_contact_payload( $order );
		$payload = (array) apply_filters( 'bling_wcfm_contact_payload', $payload, $order, $vendor_id );

		$response = $this->api->post( $vendor_id, '/contatos', $payload );

		if ( is_wp_error( $response ) ) {
			$this->logger->warning(
				'Bling contact sync failed',
				array(
					'type'      => 'customer',
					'vendor_id' => $vendor_id,
					'order_id'  => $order->get_id(),
					'error'     => $response->get_error_message(),
				)
			);
		}

		return $response;
	}

	/**
	 * Builds Bling contact payload.
	 *
	 * @return array<string,mixed>
	 */
	private function build_contact_payload( WC_Order $order ): array {
		$document = $this->order_document( $order );
		$phone    = $this->digits_only( $order->get_billing_phone() );
		$name     = trim( $order->get_formatted_billing_full_name() );

		if ( '' === $name ) {
			$name = $order->get_billing_company() ?: $order->get_billing_email();
		}

		return array(
			'nome'          => $name,
			'tipo'          => 'F',
			'tipoPessoa'    => strlen( $document ) > 11 ? 'J' : 'F',
			'numeroDocumento' => $document,
			'email'         => $order->get_billing_email(),
			'telefone'      => $phone,
			'endereco'      => array(
				'geral' => array(
					'endereco'    => $order->get_billing_address_1(),
					'numero'      => $order->get_meta( '_billing_number' ) ?: 'S/N',
					'complemento' => $order->get_billing_address_2(),
					'bairro'      => $order->get_meta( '_billing_neighborhood' ),
					'municipio'   => $order->get_billing_city(),
					'uf'          => $order->get_billing_state(),
					'cep'         => $this->digits_only( $order->get_billing_postcode() ),
				),
			),
		);
	}

	private function order_document( WC_Order $order ): string {
		$candidates = array(
			'_billing_cpf',
			'_billing_cnpj',
			'billing_cpf',
			'billing_cnpj',
			'_billing_persontype',
		);

		foreach ( $candidates as $key ) {
			$value = $this->digits_only( (string) $order->get_meta( $key ) );

			if ( '' !== $value && strlen( $value ) >= 11 ) {
				return $value;
			}
		}

		return '';
	}

	private function digits_only( string $value ): string {
		return (string) preg_replace( '/\D+/', '', $value );
	}
}

