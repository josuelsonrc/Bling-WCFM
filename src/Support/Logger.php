<?php
/**
 * Structured logging.
 *
 * @package BlingWcfm
 */

namespace BlingWcfm\Support;

defined( 'ABSPATH' ) || exit;

final class Logger {
	private Settings $settings;

	public function __construct( Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Stores an info entry.
	 *
	 * @param string              $message Message.
	 * @param array<string,mixed> $context Context.
	 */
	public function info( string $message, array $context = array() ): void {
		$this->log( 'info', $message, $context );
	}

	/**
	 * Stores a warning entry.
	 *
	 * @param string              $message Message.
	 * @param array<string,mixed> $context Context.
	 */
	public function warning( string $message, array $context = array() ): void {
		$this->log( 'warning', $message, $context );
	}

	/**
	 * Stores an error entry.
	 *
	 * @param string              $message Message.
	 * @param array<string,mixed> $context Context.
	 */
	public function error( string $message, array $context = array() ): void {
		$this->log( 'error', $message, $context );
	}

	/**
	 * Stores a debug entry when enabled.
	 *
	 * @param string              $message Message.
	 * @param array<string,mixed> $context Context.
	 */
	public function debug( string $message, array $context = array() ): void {
		if ( 'yes' !== $this->settings->get( 'debug_logging' ) ) {
			return;
		}

		$this->log( 'debug', $message, $context );
	}

	/**
	 * Stores an entry.
	 *
	 * @param string              $level Level.
	 * @param string              $message Message.
	 * @param array<string,mixed> $context Context.
	 */
	public function log( string $level, string $message, array $context = array() ): void {
		global $wpdb;

		$context = $this->redact( $context );
		$type    = isset( $context['type'] ) ? sanitize_key( (string) $context['type'] ) : 'general';
		$vendor  = isset( $context['vendor_id'] ) ? absint( $context['vendor_id'] ) : null;

		$wpdb->insert(
			$wpdb->prefix . 'bling_wcfm_logs',
			array(
				'vendor_id'  => $vendor ?: null,
				'level'      => sanitize_key( $level ),
				'type'       => $type,
				'message'    => sanitize_text_field( $message ),
				'context'    => wp_json_encode( $context ),
				'source'     => 'plugin',
				'created_at' => current_time( 'mysql' ),
			),
			array( '%d', '%s', '%s', '%s', '%s', '%s', '%s' )
		);

		if ( function_exists( 'wc_get_logger' ) ) {
			wc_get_logger()->log( $level, $message . ' ' . wp_json_encode( $context ), array( 'source' => 'bling-wcfm' ) );
		}

		if ( 'error' === $level && 'yes' === $this->settings->get( 'email_alerts' ) ) {
			$this->maybe_send_alert( $message, $context );
		}
	}

	/**
	 * Returns log rows.
	 *
	 * @param array<string,mixed> $filters Filters.
	 * @return array<int,object>
	 */
	public function query( array $filters = array() ): array {
		global $wpdb;

		$where  = array( '1=1' );
		$params = array();

		if ( ! empty( $filters['vendor_id'] ) ) {
			$where[]  = 'vendor_id = %d';
			$params[] = absint( $filters['vendor_id'] );
		}

		if ( ! empty( $filters['level'] ) ) {
			$where[]  = 'level = %s';
			$params[] = sanitize_key( (string) $filters['level'] );
		}

		if ( ! empty( $filters['type'] ) ) {
			$where[]  = 'type = %s';
			$params[] = sanitize_key( (string) $filters['type'] );
		}

		$limit    = min( 500, max( 1, absint( $filters['limit'] ?? 100 ) ) );
		$params[] = $limit;

		$sql = "SELECT * FROM {$wpdb->prefix}bling_wcfm_logs WHERE " . implode( ' AND ', $where ) . ' ORDER BY id DESC LIMIT %d';

		if ( $params ) {
			$sql = $wpdb->prepare( $sql, $params ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		}

		return $wpdb->get_results( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	/**
	 * Exports logs to CSV output.
	 *
	 * @param array<string,mixed> $filters Filters.
	 */
	public function export_csv( array $filters = array() ): void {
		$rows = $this->query( array_merge( $filters, array( 'limit' => 500 ) ) );

		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=bling-wcfm-logs.csv' );

		$out = fopen( 'php://output', 'w' );

		if ( false === $out ) {
			return;
		}

		fputcsv( $out, array( 'id', 'vendor_id', 'level', 'type', 'message', 'context', 'created_at' ) );

		foreach ( $rows as $row ) {
			fputcsv(
				$out,
				array(
					$row->id,
					$row->vendor_id,
					$row->level,
					$row->type,
					$row->message,
					$row->context,
					$row->created_at,
				)
			);
		}

		fclose( $out );
		exit;
	}

	/**
	 * Exports logs to an Excel-compatible HTML table.
	 *
	 * @param array<string,mixed> $filters Filters.
	 */
	public function export_excel( array $filters = array() ): void {
		$rows = $this->query( array_merge( $filters, array( 'limit' => 500 ) ) );

		header( 'Content-Type: application/vnd.ms-excel; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=bling-wcfm-logs.xls' );

		echo '<table border="1">';
		echo '<thead><tr><th>id</th><th>vendor_id</th><th>level</th><th>type</th><th>message</th><th>context</th><th>created_at</th></tr></thead><tbody>';

		foreach ( $rows as $row ) {
			echo '<tr>';
			echo '<td>' . esc_html( (string) $row->id ) . '</td>';
			echo '<td>' . esc_html( (string) $row->vendor_id ) . '</td>';
			echo '<td>' . esc_html( (string) $row->level ) . '</td>';
			echo '<td>' . esc_html( (string) $row->type ) . '</td>';
			echo '<td>' . esc_html( (string) $row->message ) . '</td>';
			echo '<td>' . esc_html( (string) $row->context ) . '</td>';
			echo '<td>' . esc_html( (string) $row->created_at ) . '</td>';
			echo '</tr>';
		}

		echo '</tbody></table>';
		exit;
	}

	/**
	 * @param array<string,mixed> $context Context.
	 * @return array<string,mixed>
	 */
	private function redact( array $context ): array {
		foreach ( $context as $key => $value ) {
			$lower = strtolower( (string) $key );

			if ( str_contains( $lower, 'token' ) || str_contains( $lower, 'secret' ) || str_contains( $lower, 'authorization' ) ) {
				$context[ $key ] = '[redacted]';
				continue;
			}

			if ( is_array( $value ) ) {
				$context[ $key ] = $this->redact( $value );
			}
		}

		return $context;
	}

	/**
	 * @param array<string,mixed> $context Context.
	 */
	private function maybe_send_alert( string $message, array $context ): void {
		$email = sanitize_email( (string) $this->settings->get( 'alert_email' ) );

		if ( ! is_email( $email ) ) {
			return;
		}

		wp_mail(
			$email,
			__( 'Bling WCFM integration error', 'bling-erp-woocommerce-wcfm' ),
			$message . "\n\n" . wp_json_encode( $context, JSON_PRETTY_PRINT )
		);
	}
}
