<?php
/**
 * Main plugin container.
 *
 * @package BlingWcfm
 */

namespace BlingWcfm;

use BlingWcfm\Admin\AdminPage;
use BlingWcfm\Api\BlingApiClient;
use BlingWcfm\Auth\AuthService;
use BlingWcfm\Auth\CredentialsRepository;
use BlingWcfm\Integration\CustomerSyncService;
use BlingWcfm\Integration\InvoiceService;
use BlingWcfm\Integration\OrderSyncService;
use BlingWcfm\Integration\ProductSyncService;
use BlingWcfm\Integration\StockSyncService;
use BlingWcfm\Integration\WebhookController;
use BlingWcfm\Rest\RestController;
use BlingWcfm\Support\Crypto;
use BlingWcfm\Support\Logger;
use BlingWcfm\Support\Queue;
use BlingWcfm\Support\Settings;
use BlingWcfm\Wcfm\VendorDashboard;

defined( 'ABSPATH' ) || exit;

final class Plugin {
	private static ?Plugin $instance = null;

	private Settings $settings;
	private Crypto $crypto;
	private Logger $logger;
	private CredentialsRepository $credentials;
	private AuthService $auth;
	private BlingApiClient $api;
	private Queue $queue;
	private ProductSyncService $products;
	private OrderSyncService $orders;
	private StockSyncService $stock;
	private CustomerSyncService $customers;
	private InvoiceService $invoices;
	private WebhookController $webhooks;
	private RestController $rest;
	private AdminPage $admin;
	private VendorDashboard $vendor_dashboard;

	/**
	 * Returns singleton instance.
	 */
	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	private function __construct() {
		$this->settings         = new Settings();
		$this->crypto           = new Crypto();
		$this->logger           = new Logger( $this->settings );
		$this->credentials      = new CredentialsRepository( $this->crypto );
		$this->auth             = new AuthService( $this->settings, $this->credentials, $this->logger );
		$this->api              = new BlingApiClient( $this->settings, $this->auth, $this->logger );
		$this->queue            = new Queue( $this->logger );
		$this->customers        = new CustomerSyncService( $this->api, $this->logger );
		$this->invoices         = new InvoiceService();
		$this->products         = new ProductSyncService( $this->api, $this->logger );
		$this->stock            = new StockSyncService( $this->api, $this->logger );
		$this->orders           = new OrderSyncService( $this->api, $this->customers, $this->logger );
		$this->webhooks         = new WebhookController( $this->products, $this->orders, $this->stock, $this->logger );
		$this->rest             = new RestController( $this->auth, $this->credentials, $this->products, $this->orders, $this->stock, $this->customers, $this->webhooks, $this->logger, $this->queue );
		$this->admin            = new AdminPage( $this->settings, $this->credentials, $this->auth, $this->logger, $this->queue );
		$this->vendor_dashboard = new VendorDashboard( $this->settings, $this->credentials, $this->auth, $this->logger, $this->queue );
	}

	/**
	 * Registers WordPress hooks.
	 */
	public function init(): void {
		add_filter( 'plugin_action_links_' . BLING_WCFM_BASENAME, array( $this, 'plugin_action_links' ) );
		add_filter( 'cron_schedules', array( Install::class, 'cron_schedules' ) );
		add_action( 'bling_wcfm_scheduled_sync', array( $this, 'run_scheduled_sync' ) );

		$this->queue->init();
		$this->products->init( $this->queue );
		$this->orders->init( $this->queue );
		$this->stock->init( $this->queue );
		$this->rest->init();
		$this->admin->init();
		$this->vendor_dashboard->init();
		$this->invoices->init();
		$this->webhooks->init();
	}

	/**
	 * Adds settings shortcut.
	 *
	 * @param array<int,string> $links Plugin links.
	 * @return array<int,string>
	 */
	public function plugin_action_links( array $links ): array {
		array_unshift(
			$links,
			'<a href="' . esc_url( admin_url( 'admin.php?page=bling-wcfm' ) ) . '">' . esc_html__( 'Configuracoes', 'bling-erp-woocommerce-wcfm' ) . '</a>'
		);

		return $links;
	}

	/**
	 * Runs the recurrent marketplace synchronization.
	 */
	public function run_scheduled_sync(): void {
		if ( 'yes' !== $this->settings->get( 'enabled' ) ) {
			return;
		}

		foreach ( $this->credentials->connected_vendor_ids() as $vendor_id ) {
			$this->queue->enqueue( 'bling_wcfm_sync_vendor_stock', array( 'vendor_id' => $vendor_id ), 0 );

			if ( 'yes' === $this->settings->get( 'auto_import_orders' ) ) {
				$this->queue->enqueue( 'bling_wcfm_import_vendor_orders', array( 'vendor_id' => $vendor_id ), 60 );
			}
		}
	}

	public function settings(): Settings {
		return $this->settings;
	}

	public function logger(): Logger {
		return $this->logger;
	}

	public function api(): BlingApiClient {
		return $this->api;
	}
}
