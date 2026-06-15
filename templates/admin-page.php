<?php
/**
 * Admin page template.
 *
 * @package BlingWcfm
 *
 * @var array<string,mixed> $settings Settings.
 * @var array<int,object>   $logs Logs.
 * @var array<string,int>   $counts Counts.
 * @var string              $callback OAuth callback.
 * @var bool                $has_credentials Credentials configured.
 * @var bool                $has_webhook_secret Webhook secret configured.
 */

defined( 'ABSPATH' ) || exit;

$intervals = array(
	'manual'                => __( 'Manual', 'bling-erp-woocommerce-wcfm' ),
	'bling_wcfm_5_minutes' => __( 'A cada 5 minutos', 'bling-erp-woocommerce-wcfm' ),
	'bling_wcfm_15_minutes' => __( 'A cada 15 minutos', 'bling-erp-woocommerce-wcfm' ),
	'bling_wcfm_30_minutes' => __( 'A cada 30 minutos', 'bling-erp-woocommerce-wcfm' ),
	'hourly'                => __( 'A cada 1 hora', 'bling-erp-woocommerce-wcfm' ),
	'bling_wcfm_6_hours'   => __( 'A cada 6 horas', 'bling-erp-woocommerce-wcfm' ),
	'bling_wcfm_12_hours'  => __( 'A cada 12 horas', 'bling-erp-woocommerce-wcfm' ),
	'bling_wcfm_24_hours'  => __( 'A cada 24 horas', 'bling-erp-woocommerce-wcfm' ),
);

$directions = array(
	'bling_to_woo'  => __( 'Bling para WooCommerce', 'bling-erp-woocommerce-wcfm' ),
	'woo_to_bling'  => __( 'WooCommerce para Bling', 'bling-erp-woocommerce-wcfm' ),
	'bidirectional' => __( 'Bidirecional', 'bling-erp-woocommerce-wcfm' ),
);

$order_statuses = array( 'processing', 'completed', 'on-hold' );
?>

<div class="wrap bling-wcfm-admin">
	<h1><?php esc_html_e( 'Bling ERP + WooCommerce + WCFM', 'bling-erp-woocommerce-wcfm' ); ?></h1>

	<?php if ( isset( $_GET['settings-updated'] ) ) : ?>
		<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Configuracoes salvas.', 'bling-erp-woocommerce-wcfm' ); ?></p></div>
	<?php endif; ?>

	<?php if ( isset( $_GET['bling_wcfm_sync'] ) ) : ?>
		<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Sincronizacao enviada para a fila.', 'bling-erp-woocommerce-wcfm' ); ?></p></div>
	<?php endif; ?>

	<section class="bling-wcfm-cards" aria-label="<?php esc_attr_e( 'Resumo', 'bling-erp-woocommerce-wcfm' ); ?>">
		<div class="bling-wcfm-card"><span><?php esc_html_e( 'Vendedores conectados', 'bling-erp-woocommerce-wcfm' ); ?></span><strong><?php echo esc_html( (string) $counts['connected'] ); ?></strong></div>
		<div class="bling-wcfm-card"><span><?php esc_html_e( 'Produtos vinculados', 'bling-erp-woocommerce-wcfm' ); ?></span><strong><?php echo esc_html( (string) $counts['products'] ); ?></strong></div>
		<div class="bling-wcfm-card"><span><?php esc_html_e( 'Chamadas API 24h', 'bling-erp-woocommerce-wcfm' ); ?></span><strong><?php echo esc_html( (string) $counts['api_calls'] ); ?></strong></div>
		<div class="bling-wcfm-card"><span><?php esc_html_e( 'Jobs pendentes', 'bling-erp-woocommerce-wcfm' ); ?></span><strong><?php echo esc_html( (string) $counts['jobs'] ); ?></strong></div>
		<div class="bling-wcfm-card is-alert"><span><?php esc_html_e( 'Erros', 'bling-erp-woocommerce-wcfm' ); ?></span><strong><?php echo esc_html( (string) $counts['errors'] ); ?></strong></div>
	</section>

	<div class="bling-wcfm-layout">
		<form class="bling-wcfm-panel" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="bling_wcfm_save_settings" />
			<?php wp_nonce_field( 'bling_wcfm_save_settings' ); ?>

			<h2><?php esc_html_e( 'Configuracoes globais', 'bling-erp-woocommerce-wcfm' ); ?></h2>

			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Integracao ativa', 'bling-erp-woocommerce-wcfm' ); ?></th>
					<td><label><input type="checkbox" name="bling_wcfm[enabled]" value="1" <?php checked( 'yes', $settings['enabled'] ); ?> /> <?php esc_html_e( 'Ativar sincronizacoes', 'bling-erp-woocommerce-wcfm' ); ?></label></td>
				</tr>
				<tr>
					<th scope="row"><label for="bling_wcfm_client_id"><?php esc_html_e( 'Client ID', 'bling-erp-woocommerce-wcfm' ); ?></label></th>
					<td>
						<input id="bling_wcfm_client_id" class="regular-text" type="text" name="bling_wcfm[client_id]" value="" placeholder="<?php echo esc_attr( $has_credentials ? __( 'Configurado. Preencha para trocar.', 'bling-erp-woocommerce-wcfm' ) : '' ); ?>" autocomplete="off" />
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="bling_wcfm_client_secret"><?php esc_html_e( 'Client Secret', 'bling-erp-woocommerce-wcfm' ); ?></label></th>
					<td>
						<input id="bling_wcfm_client_secret" class="regular-text" type="password" name="bling_wcfm[client_secret]" value="" placeholder="<?php echo esc_attr( $has_credentials ? __( 'Configurado. Preencha para trocar.', 'bling-erp-woocommerce-wcfm' ) : '' ); ?>" autocomplete="new-password" />
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="bling_wcfm_callback"><?php esc_html_e( 'URL de callback OAuth', 'bling-erp-woocommerce-wcfm' ); ?></label></th>
					<td>
						<input id="bling_wcfm_callback" class="large-text code" type="text" readonly value="<?php echo esc_attr( $callback ); ?>" />
						<p class="description"><?php esc_html_e( 'Cadastre esta URL no aplicativo Bling.', 'bling-erp-woocommerce-wcfm' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'JWT Bling', 'bling-erp-woocommerce-wcfm' ); ?></th>
					<td><label><input type="checkbox" name="bling_wcfm[use_jwt]" value="1" <?php checked( 'yes', $settings['use_jwt'] ); ?> /> <?php esc_html_e( 'Enviar header enable-jwt: 1', 'bling-erp-woocommerce-wcfm' ); ?></label></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Automacoes', 'bling-erp-woocommerce-wcfm' ); ?></th>
					<td class="bling-wcfm-checks">
						<label><input type="checkbox" name="bling_wcfm[auto_export_orders]" value="1" <?php checked( 'yes', $settings['auto_export_orders'] ); ?> /> <?php esc_html_e( 'Exportar pedidos pagos', 'bling-erp-woocommerce-wcfm' ); ?></label>
						<label><input type="checkbox" name="bling_wcfm[auto_export_products]" value="1" <?php checked( 'yes', $settings['auto_export_products'] ); ?> /> <?php esc_html_e( 'Exportar produtos alterados', 'bling-erp-woocommerce-wcfm' ); ?></label>
						<label><input type="checkbox" name="bling_wcfm[auto_import_orders]" value="1" <?php checked( 'yes', $settings['auto_import_orders'] ); ?> /> <?php esc_html_e( 'Importar pedidos do Bling no cron', 'bling-erp-woocommerce-wcfm' ); ?></label>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="bling_wcfm_sync_interval"><?php esc_html_e( 'Intervalo automatico', 'bling-erp-woocommerce-wcfm' ); ?></label></th>
					<td>
						<select id="bling_wcfm_sync_interval" name="bling_wcfm[sync_interval]">
							<?php foreach ( $intervals as $value => $label ) : ?>
								<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $settings['sync_interval'], $value ); ?>><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="bling_wcfm_stock_direction"><?php esc_html_e( 'Direcao de estoque', 'bling-erp-woocommerce-wcfm' ); ?></label></th>
					<td>
						<select id="bling_wcfm_stock_direction" name="bling_wcfm[stock_direction]">
							<?php foreach ( $directions as $value => $label ) : ?>
								<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $settings['stock_direction'], $value ); ?>><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="bling_wcfm_price_direction"><?php esc_html_e( 'Direcao de precos', 'bling-erp-woocommerce-wcfm' ); ?></label></th>
					<td>
						<select id="bling_wcfm_price_direction" name="bling_wcfm[price_direction]">
							<?php foreach ( $directions as $value => $label ) : ?>
								<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $settings['price_direction'], $value ); ?>><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Status de pedido', 'bling-erp-woocommerce-wcfm' ); ?></th>
					<td class="bling-wcfm-checks">
						<?php foreach ( $order_statuses as $status ) : ?>
							<label><input type="checkbox" name="bling_wcfm[order_export_statuses][]" value="<?php echo esc_attr( $status ); ?>" <?php checked( in_array( $status, (array) $settings['order_export_statuses'], true ) ); ?> /> <?php echo esc_html( wc_get_order_status_name( 'wc-' . $status ) ); ?></label>
						<?php endforeach; ?>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="bling_wcfm_rate_limit"><?php esc_html_e( 'Limite API/minuto por vendedor', 'bling-erp-woocommerce-wcfm' ); ?></label></th>
					<td><input id="bling_wcfm_rate_limit" type="number" min="10" name="bling_wcfm[rate_limit_per_minute]" value="<?php echo esc_attr( (string) $settings['rate_limit_per_minute'] ); ?>" /></td>
				</tr>
				<tr>
					<th scope="row"><label for="bling_wcfm_batch"><?php esc_html_e( 'Lote de produtos', 'bling-erp-woocommerce-wcfm' ); ?></label></th>
					<td><input id="bling_wcfm_batch" type="number" min="1" max="100" name="bling_wcfm[product_import_batch_size]" value="<?php echo esc_attr( (string) $settings['product_import_batch_size'] ); ?>" /></td>
				</tr>
				<tr>
					<th scope="row"><label for="bling_wcfm_webhook_secret"><?php esc_html_e( 'Segredo do webhook', 'bling-erp-woocommerce-wcfm' ); ?></label></th>
					<td>
						<input id="bling_wcfm_webhook_secret" class="regular-text" type="password" name="bling_wcfm[webhook_secret]" value="" placeholder="<?php echo esc_attr( $has_webhook_secret ? __( 'Configurado. Preencha para trocar.', 'bling-erp-woocommerce-wcfm' ) : '' ); ?>" autocomplete="new-password" />
						<p class="description"><?php echo esc_html( rest_url( 'bling-wcfm/v1/webhooks/bling?vendor_id=ID_DO_VENDEDOR&secret=SEU_SEGREDO' ) ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Logs e alertas', 'bling-erp-woocommerce-wcfm' ); ?></th>
					<td class="bling-wcfm-checks">
						<label><input type="checkbox" name="bling_wcfm[debug_logging]" value="1" <?php checked( 'yes', $settings['debug_logging'] ); ?> /> <?php esc_html_e( 'Ativar debug', 'bling-erp-woocommerce-wcfm' ); ?></label>
						<label><input type="checkbox" name="bling_wcfm[email_alerts]" value="1" <?php checked( 'yes', $settings['email_alerts'] ); ?> /> <?php esc_html_e( 'Alertas por e-mail', 'bling-erp-woocommerce-wcfm' ); ?></label>
						<input type="email" name="bling_wcfm[alert_email]" value="<?php echo esc_attr( (string) $settings['alert_email'] ); ?>" />
					</td>
				</tr>
			</table>

			<?php submit_button( __( 'Salvar configuracoes', 'bling-erp-woocommerce-wcfm' ) ); ?>
		</form>

		<aside class="bling-wcfm-panel">
			<h2><?php esc_html_e( 'Sincronizacao manual', 'bling-erp-woocommerce-wcfm' ); ?></h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="bling_wcfm_run_sync" />
				<?php wp_nonce_field( 'bling_wcfm_run_sync' ); ?>
				<p><label><?php esc_html_e( 'Vendor ID opcional', 'bling-erp-woocommerce-wcfm' ); ?><br><input type="number" name="vendor_id" min="1" /></label></p>
				<p>
					<select name="task">
						<option value="stock"><?php esc_html_e( 'Sincronizar estoque', 'bling-erp-woocommerce-wcfm' ); ?></option>
						<option value="orders"><?php esc_html_e( 'Importar pedidos', 'bling-erp-woocommerce-wcfm' ); ?></option>
						<option value="products"><?php esc_html_e( 'Importar produtos', 'bling-erp-woocommerce-wcfm' ); ?></option>
					</select>
					<button class="button button-primary" type="submit"><?php esc_html_e( 'Enviar para fila', 'bling-erp-woocommerce-wcfm' ); ?></button>
				</p>
			</form>

			<h2><?php esc_html_e( 'Exportacao', 'bling-erp-woocommerce-wcfm' ); ?></h2>
			<form method="get" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="bling_wcfm_export_logs" />
				<?php wp_nonce_field( 'bling_wcfm_export_logs' ); ?>
				<button class="button" type="submit"><?php esc_html_e( 'Exportar logs CSV', 'bling-erp-woocommerce-wcfm' ); ?></button>
			</form>
			<form class="bling-wcfm-inline-form" method="get" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="bling_wcfm_export_logs_excel" />
				<?php wp_nonce_field( 'bling_wcfm_export_logs_excel' ); ?>
				<button class="button" type="submit"><?php esc_html_e( 'Exportar logs Excel', 'bling-erp-woocommerce-wcfm' ); ?></button>
			</form>
		</aside>
	</div>

	<section class="bling-wcfm-panel">
		<h2><?php esc_html_e( 'Logs recentes', 'bling-erp-woocommerce-wcfm' ); ?></h2>
		<table class="widefat striped">
			<thead><tr><th>ID</th><th><?php esc_html_e( 'Data', 'bling-erp-woocommerce-wcfm' ); ?></th><th><?php esc_html_e( 'Vendedor', 'bling-erp-woocommerce-wcfm' ); ?></th><th><?php esc_html_e( 'Nivel', 'bling-erp-woocommerce-wcfm' ); ?></th><th><?php esc_html_e( 'Tipo', 'bling-erp-woocommerce-wcfm' ); ?></th><th><?php esc_html_e( 'Mensagem', 'bling-erp-woocommerce-wcfm' ); ?></th></tr></thead>
			<tbody>
				<?php foreach ( $logs as $row ) : ?>
					<tr>
						<td><?php echo esc_html( (string) $row->id ); ?></td>
						<td><?php echo esc_html( (string) $row->created_at ); ?></td>
						<td><?php echo esc_html( (string) $row->vendor_id ); ?></td>
						<td><code><?php echo esc_html( (string) $row->level ); ?></code></td>
						<td><?php echo esc_html( (string) $row->type ); ?></td>
						<td><?php echo esc_html( (string) $row->message ); ?></td>
					</tr>
				<?php endforeach; ?>
				<?php if ( ! $logs ) : ?>
					<tr><td colspan="6"><?php esc_html_e( 'Nenhum log registrado.', 'bling-erp-woocommerce-wcfm' ); ?></td></tr>
				<?php endif; ?>
			</tbody>
		</table>
	</section>
</div>
