<?php
/**
 * Product synchronization.
 *
 * @package BlingWcfm
 */

namespace BlingWcfm\Integration;

use BlingWcfm\Api\BlingApiClient;
use BlingWcfm\Support\Logger;
use BlingWcfm\Support\Queue;
use WC_Product;
use WC_Product_Simple;
use WP_Error;

defined( 'ABSPATH' ) || exit;

final class ProductSyncService {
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
		add_action( 'save_post_product', array( $this, 'maybe_queue_product_export' ), 30, 3 );
		add_action( 'bling_wcfm_queue_export_product', array( $this, 'export_product' ), 10, 2 );
		add_action( 'bling_wcfm_queue_import_product', array( $this, 'import_product' ), 10, 2 );
		add_action( 'bling_wcfm_queue_import_products_page', array( $this, 'import_page' ), 10, 2 );
	}

	/**
	 * Queues product export when enabled.
	 */
	public function maybe_queue_product_export( int $post_id, \WP_Post $post, bool $update ): void {
		if ( wp_is_post_revision( $post_id ) || 'product' !== $post->post_type ) {
			return;
		}

		$settings = \BlingWcfm\Plugin::instance()->settings();

		if ( 'yes' !== $settings->get( 'enabled' ) || 'yes' !== $settings->get( 'auto_export_products' ) ) {
			return;
		}

		$vendor_id = $this->vendor_id_for_product( $post_id );

		if ( ! $vendor_id ) {
			return;
		}

		$queue = new Queue( \BlingWcfm\Plugin::instance()->logger() );
		$queue->enqueue( 'bling_wcfm_export_product', array( 'product_id' => $post_id, 'vendor_id' => $vendor_id ), 20 );
	}

	/**
	 * Imports one product from Bling.
	 *
	 * @param int $vendor_id Vendor ID.
	 * @param int $bling_product_id Bling product ID.
	 * @return int|WP_Error Product ID.
	 */
	public function import_product( int $vendor_id, int $bling_product_id ): int|WP_Error {
		$response = $this->api->get( $vendor_id, '/produtos/' . $bling_product_id );

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$data = is_array( $response['data'] ?? null ) ? $response['data'] : $response;
		$data = (array) apply_filters( 'bling_wcfm_import_product_data', $data, $vendor_id );

		$product_id = $this->find_product_id( (string) ( $data['codigo'] ?? '' ), (string) ( $data['id'] ?? $bling_product_id ) );
		$product    = $product_id ? wc_get_product( $product_id ) : new WC_Product_Simple();

		if ( ! $product instanceof WC_Product ) {
			$product = new WC_Product_Simple();
		}

		$product->set_name( sanitize_text_field( (string) ( $data['nome'] ?? 'Produto Bling' ) ) );
		$product->set_status( 'publish' );

		if ( ! empty( $data['codigo'] ) ) {
			$product->set_sku( wc_clean( (string) $data['codigo'] ) );
		}

		$product->set_description( wp_kses_post( (string) ( $data['descricaoComplementar'] ?? $data['descricao'] ?? '' ) ) );
		$product->set_short_description( wp_kses_post( (string) ( $data['descricaoCurta'] ?? '' ) ) );
		$product->set_regular_price( (string) ( $data['preco'] ?? $data['precoCusto'] ?? '' ) );

		if ( isset( $data['precoPromocional'] ) && '' !== (string) $data['precoPromocional'] ) {
			$product->set_sale_price( (string) $data['precoPromocional'] );
		}

		$stock = $data['estoque']['saldoVirtualTotal'] ?? $data['estoque']['saldo'] ?? $data['estoque'] ?? null;

		if ( null !== $stock && is_numeric( $stock ) ) {
			$product->set_manage_stock( true );
			$product->set_stock_quantity( (float) $stock );
			$product->set_stock_status( (float) $stock > 0 ? 'instock' : 'outofstock' );
		}

		$product->set_weight( (string) ( $data['pesoLiquido'] ?? $data['pesoBruto'] ?? '' ) );

		if ( isset( $data['dimensoes'] ) && is_array( $data['dimensoes'] ) ) {
			$product->set_length( (string) ( $data['dimensoes']['profundidade'] ?? '' ) );
			$product->set_width( (string) ( $data['dimensoes']['largura'] ?? '' ) );
			$product->set_height( (string) ( $data['dimensoes']['altura'] ?? '' ) );
		}

		$product_id = $product->save();
		update_post_meta( $product_id, '_bling_wcfm_product_id', sanitize_text_field( (string) ( $data['id'] ?? $bling_product_id ) ) );
		update_post_meta( $product_id, '_bling_wcfm_vendor_id', $vendor_id );

		$this->save_extra_meta( $product_id, $data );
		$this->assign_categories( $product_id, $data );
		$this->assign_vendor_author( $product_id, $vendor_id );

		$this->logger->info( 'Product imported from Bling', array( 'type' => 'product', 'vendor_id' => $vendor_id, 'product_id' => $product_id, 'bling_product_id' => $bling_product_id ) );

		return $product_id;
	}

	/**
	 * Exports a WooCommerce product to Bling.
	 *
	 * @param int $product_id Product ID.
	 * @param int $vendor_id Vendor ID.
	 * @return array<string,mixed>|WP_Error
	 */
	public function export_product( int $product_id, int $vendor_id = 0 ): array|WP_Error {
		$product = wc_get_product( $product_id );

		if ( ! $product instanceof WC_Product ) {
			return new WP_Error( 'bling_wcfm_invalid_product', __( 'Invalid WooCommerce product.', 'bling-erp-woocommerce-wcfm' ) );
		}

		$vendor_id = $vendor_id ?: $this->vendor_id_for_product( $product_id );

		if ( ! $vendor_id ) {
			return new WP_Error( 'bling_wcfm_missing_vendor', __( 'Could not identify product seller.', 'bling-erp-woocommerce-wcfm' ) );
		}

		$payload = $this->build_product_payload( $product );
		$payload = (array) apply_filters( 'bling_wcfm_export_product_payload', $payload, $product, $vendor_id );

		$bling_id = (string) get_post_meta( $product_id, '_bling_wcfm_product_id', true );
		$response = '' !== $bling_id
			? $this->api->put( $vendor_id, '/produtos/' . rawurlencode( $bling_id ), $payload )
			: $this->api->post( $vendor_id, '/produtos', $payload );

		if ( is_wp_error( $response ) ) {
			$this->logger->error( 'Product export to Bling failed', array( 'type' => 'product', 'vendor_id' => $vendor_id, 'product_id' => $product_id, 'error' => $response->get_error_message() ) );
			return $response;
		}

		$new_bling_id = $this->extract_bling_id( $response );

		if ( '' !== $new_bling_id ) {
			update_post_meta( $product_id, '_bling_wcfm_product_id', $new_bling_id );
		}

		update_post_meta( $product_id, '_bling_wcfm_last_exported_at', current_time( 'mysql' ) );
		$this->logger->info( 'Product exported to Bling', array( 'type' => 'product', 'vendor_id' => $vendor_id, 'product_id' => $product_id, 'bling_product_id' => $new_bling_id ) );

		return $response;
	}

	/**
	 * Imports one page of Bling products.
	 *
	 * @return array<int,int>
	 */
	public function import_page( int $vendor_id, int $page = 1 ): array {
		$response = $this->api->get(
			$vendor_id,
			'/produtos',
			array(
				'pagina' => max( 1, $page ),
				'limite' => absint( \BlingWcfm\Plugin::instance()->settings()->get( 'product_import_batch_size', 50 ) ),
			)
		);

		if ( is_wp_error( $response ) ) {
			$this->logger->error( 'Product import page failed', array( 'type' => 'product', 'vendor_id' => $vendor_id, 'error' => $response->get_error_message() ) );
			return array();
		}

		$records = is_array( $response['data'] ?? null ) ? $response['data'] : array();
		$ids     = array();

		foreach ( $records as $record ) {
			if ( ! is_array( $record ) || empty( $record['id'] ) ) {
				continue;
			}

			$imported = $this->import_product( $vendor_id, absint( $record['id'] ) );

			if ( ! is_wp_error( $imported ) ) {
				$ids[] = $imported;
			}
		}

		return $ids;
	}

	/**
	 * @return array<string,mixed>
	 */
	private function build_product_payload( WC_Product $product ): array {
		$payload = array(
			'nome'               => $product->get_name(),
			'codigo'             => $product->get_sku() ?: (string) $product->get_id(),
			'tipo'               => 'P',
			'situacao'           => 'A',
			'descricaoCurta'     => wp_strip_all_tags( $product->get_short_description() ),
			'descricaoComplementar' => wp_strip_all_tags( $product->get_description() ),
			'preco'              => (float) $product->get_regular_price(),
			'precoPromocional'   => (float) $product->get_sale_price(),
			'unidade'            => 'UN',
			'pesoLiquido'        => (float) $product->get_weight(),
			'dimensoes'          => array(
				'largura'      => (float) $product->get_width(),
				'altura'       => (float) $product->get_height(),
				'profundidade' => (float) $product->get_length(),
			),
		);

		if ( $product->managing_stock() ) {
			$payload['estoque'] = array( 'saldoVirtualTotal' => (float) $product->get_stock_quantity() );
		}

		$gtin = get_post_meta( $product->get_id(), '_global_unique_id', true ) ?: get_post_meta( $product->get_id(), '_bling_wcfm_gtin', true );

		if ( $gtin ) {
			$payload['gtin'] = sanitize_text_field( (string) $gtin );
		}

		return $payload;
	}

	/**
	 * @param array<string,mixed> $data Bling data.
	 */
	private function save_extra_meta( int $product_id, array $data ): void {
		$map = array(
			'_bling_wcfm_gtin'  => 'gtin',
			'_bling_wcfm_ncm'   => 'ncm',
			'_bling_wcfm_marca' => 'marca',
			'_bling_wcfm_codigo' => 'codigo',
		);

		foreach ( $map as $meta_key => $data_key ) {
			if ( isset( $data[ $data_key ] ) && is_scalar( $data[ $data_key ] ) ) {
				update_post_meta( $product_id, $meta_key, sanitize_text_field( (string) $data[ $data_key ] ) );
			}
		}
	}

	/**
	 * @param array<string,mixed> $data Bling data.
	 */
	private function assign_categories( int $product_id, array $data ): void {
		$names = array();

		if ( isset( $data['categoria']['descricao'] ) ) {
			$names[] = (string) $data['categoria']['descricao'];
		}

		if ( isset( $data['categorias'] ) && is_array( $data['categorias'] ) ) {
			foreach ( $data['categorias'] as $category ) {
				if ( is_array( $category ) && ! empty( $category['descricao'] ) ) {
					$names[] = (string) $category['descricao'];
				}
			}
		}

		$term_ids = array();

		foreach ( array_filter( array_unique( $names ) ) as $name ) {
			$term = term_exists( $name, 'product_cat' );

			if ( ! $term ) {
				$term = wp_insert_term( sanitize_text_field( $name ), 'product_cat' );
			}

			if ( ! is_wp_error( $term ) ) {
				$term_ids[] = absint( is_array( $term ) ? $term['term_id'] : $term );
			}
		}

		if ( $term_ids ) {
			wp_set_object_terms( $product_id, $term_ids, 'product_cat' );
		}
	}

	private function assign_vendor_author( int $product_id, int $vendor_id ): void {
		wp_update_post(
			array(
				'ID'          => $product_id,
				'post_author' => $vendor_id,
			)
		);
	}

	private function find_product_id( string $sku, string $bling_id ): int {
		if ( '' !== $bling_id ) {
			$found = get_posts(
				array(
					'post_type'      => 'product',
					'fields'         => 'ids',
					'posts_per_page' => 1,
					'meta_key'       => '_bling_wcfm_product_id',
					'meta_value'     => $bling_id,
				)
			);

			if ( $found ) {
				return absint( $found[0] );
			}
		}

		if ( '' !== $sku && function_exists( 'wc_get_product_id_by_sku' ) ) {
			return absint( wc_get_product_id_by_sku( $sku ) );
		}

		return 0;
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

	/**
	 * @param array<string,mixed> $response Response.
	 */
	private function extract_bling_id( array $response ): string {
		if ( isset( $response['data']['id'] ) && is_scalar( $response['data']['id'] ) ) {
			return sanitize_text_field( (string) $response['data']['id'] );
		}

		if ( isset( $response['id'] ) && is_scalar( $response['id'] ) ) {
			return sanitize_text_field( (string) $response['id'] );
		}

		return '';
	}
}
