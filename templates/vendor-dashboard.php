<?php
/**
 * Vendor dashboard template.
 *
 * @package BlingWcfm
 *
 * @var int                 $vendor_id Vendor ID.
 * @var array<string,mixed> $connection Connection.
 * @var array<int,object>   $logs Logs.
 * @var array<string,mixed> $stats Stats.
 * @var string              $page_url Page URL.
 */

defined( 'ABSPATH' ) || exit;

$connected = 'connected' === ( $connection['status'] ?? '' );
?>

<div class="collapse wcfm-collapse bling-wcfm-vendor">
	<div class="wcfm-page-headig">
		<span class="wcfmfa fa-exchange-alt"></span>
		<span class="wcfm-page-heading-text"><?php esc_html_e( 'Minha Integracao Bling', 'bling-erp-woocommerce-wcfm' ); ?></span>
		<?php do_action( 'wcfm_page_heading' ); ?>
	</div>
	<div class="wcfm-collapse-content">
		<div id="wcfm_page_load"></div>

		<?php if ( isset( $_GET['bling_wcfm_oauth'] ) && 'success' === $_GET['bling_wcfm_oauth'] ) : ?>
			<div class="wcfm-message wcfm-success"><?php esc_html_e( 'Conta Bling conectada com sucesso.', 'bling-erp-woocommerce-wcfm' ); ?></div>
		<?php endif; ?>

		<?php if ( isset( $_GET['bling_wcfm_error'] ) ) : ?>
			<div class="wcfm-message wcfm-error"><?php echo esc_html( wp_unslash( (string) $_GET['bling_wcfm_error'] ) ); ?></div>
		<?php endif; ?>

		<?php if ( isset( $_GET['bling_wcfm_sync'] ) ) : ?>
			<div class="wcfm-message wcfm-success"><?php esc_html_e( 'Sincronizacao enviada para fila.', 'bling-erp-woocommerce-wcfm' ); ?></div>
		<?php endif; ?>

		<section class="bling-wcfm-vendor-hero">
			<div>
				<h2><?php esc_html_e( 'Bling ERP', 'bling-erp-woocommerce-wcfm' ); ?></h2>
				<p><?php esc_html_e( 'Conecte sua conta para sincronizar produtos, pedidos, estoque, precos e clientes desta loja.', 'bling-erp-woocommerce-wcfm' ); ?></p>
			</div>
			<div class="bling-wcfm-status <?php echo $connected ? 'is-connected' : 'is-pending'; ?>">
				<span><?php esc_html_e( 'Status', 'bling-erp-woocommerce-wcfm' ); ?></span>
				<strong><?php echo esc_html( $connected ? __( 'Conectado', 'bling-erp-woocommerce-wcfm' ) : __( 'Pendente', 'bling-erp-woocommerce-wcfm' ) ); ?></strong>
			</div>
		</section>

		<section class="bling-wcfm-vendor-grid">
			<div class="bling-wcfm-vendor-card"><span><?php esc_html_e( 'Ultima sincronizacao', 'bling-erp-woocommerce-wcfm' ); ?></span><strong><?php echo esc_html( (string) $stats['last_sync'] ); ?></strong></div>
			<div class="bling-wcfm-vendor-card"><span><?php esc_html_e( 'Produtos sincronizados', 'bling-erp-woocommerce-wcfm' ); ?></span><strong><?php echo esc_html( (string) $stats['products'] ); ?></strong></div>
			<div class="bling-wcfm-vendor-card"><span><?php esc_html_e( 'Pedidos exportados', 'bling-erp-woocommerce-wcfm' ); ?></span><strong><?php echo esc_html( (string) $stats['orders_exported'] ); ?></strong></div>
			<div class="bling-wcfm-vendor-card is-alert"><span><?php esc_html_e( 'Erros pendentes', 'bling-erp-woocommerce-wcfm' ); ?></span><strong><?php echo esc_html( (string) $stats['errors'] ); ?></strong></div>
		</section>

		<div class="bling-wcfm-vendor-layout">
			<section class="bling-wcfm-vendor-panel">
				<h3><?php esc_html_e( 'Conexao', 'bling-erp-woocommerce-wcfm' ); ?></h3>
				<p><strong><?php esc_html_e( 'Expira em:', 'bling-erp-woocommerce-wcfm' ); ?></strong> <?php echo esc_html( ! empty( $connection['expires_at'] ) ? wp_date( 'd/m/Y H:i', (int) $connection['expires_at'] ) : '-' ); ?></p>
				<p><strong><?php esc_html_e( 'Escopos:', 'bling-erp-woocommerce-wcfm' ); ?></strong> <?php echo esc_html( (string) ( $connection['scope'] ?? '-' ) ); ?></p>

				<?php if ( ! empty( $connection['last_error'] ) ) : ?>
					<p class="bling-wcfm-error-text"><?php echo esc_html( (string) $connection['last_error'] ); ?></p>
				<?php endif; ?>

				<?php if ( $connected ) : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="bling_wcfm_vendor_revoke" />
						<?php wp_nonce_field( 'bling_wcfm_vendor_revoke' ); ?>
						<button class="wcfm_submit_button" type="submit"><?php esc_html_e( 'Revogar acesso', 'bling-erp-woocommerce-wcfm' ); ?></button>
					</form>
				<?php else : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="bling_wcfm_vendor_connect" />
						<?php wp_nonce_field( 'bling_wcfm_vendor_connect' ); ?>
						<button class="wcfm_submit_button" type="submit"><?php esc_html_e( 'Conectar conta Bling', 'bling-erp-woocommerce-wcfm' ); ?></button>
					</form>
				<?php endif; ?>
			</section>

			<section class="bling-wcfm-vendor-panel">
				<h3><?php esc_html_e( 'Acoes manuais', 'bling-erp-woocommerce-wcfm' ); ?></h3>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="bling_wcfm_vendor_sync" />
					<?php wp_nonce_field( 'bling_wcfm_vendor_sync' ); ?>
					<p>
						<select class="wcfm-select" name="task">
							<option value="products"><?php esc_html_e( 'Produtos', 'bling-erp-woocommerce-wcfm' ); ?></option>
							<option value="orders"><?php esc_html_e( 'Pedidos', 'bling-erp-woocommerce-wcfm' ); ?></option>
							<option value="stock"><?php esc_html_e( 'Estoque', 'bling-erp-woocommerce-wcfm' ); ?></option>
						</select>
						<button class="wcfm_submit_button" type="submit" <?php disabled( ! $connected ); ?>><?php esc_html_e( 'Sincronizar agora', 'bling-erp-woocommerce-wcfm' ); ?></button>
					</p>
				</form>
			</section>
		</div>

		<section class="bling-wcfm-vendor-panel">
			<h3><?php esc_html_e( 'Logs', 'bling-erp-woocommerce-wcfm' ); ?></h3>
			<table class="bling-wcfm-vendor-table">
				<thead><tr><th><?php esc_html_e( 'Data', 'bling-erp-woocommerce-wcfm' ); ?></th><th><?php esc_html_e( 'Nivel', 'bling-erp-woocommerce-wcfm' ); ?></th><th><?php esc_html_e( 'Tipo', 'bling-erp-woocommerce-wcfm' ); ?></th><th><?php esc_html_e( 'Mensagem', 'bling-erp-woocommerce-wcfm' ); ?></th></tr></thead>
				<tbody>
					<?php foreach ( $logs as $row ) : ?>
						<tr><td><?php echo esc_html( (string) $row->created_at ); ?></td><td><code><?php echo esc_html( (string) $row->level ); ?></code></td><td><?php echo esc_html( (string) $row->type ); ?></td><td><?php echo esc_html( (string) $row->message ); ?></td></tr>
					<?php endforeach; ?>
					<?php if ( ! $logs ) : ?>
						<tr><td colspan="4"><?php esc_html_e( 'Nenhum log para sua conta.', 'bling-erp-woocommerce-wcfm' ); ?></td></tr>
					<?php endif; ?>
				</tbody>
			</table>
		</section>
	</div>
</div>

