<?php
/**
 * Plugin loader: wires hooks for the admin shell, modules, cron and maintenance.
 *
 * Modules are loaded only when their owning screen is being handled (see BAP_Admin),
 * so admin requests that do not touch the panel stay light.
 *
 * @package BagheriAdminPanel
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class BAP_Loader
 */
class BAP_Loader {

	/**
	 * Singleton instance.
	 *
	 * @var BAP_Loader|null
	 */
	protected static $instance = null;

	/**
	 * Get the singleton instance.
	 *
	 * @return BAP_Loader
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Hook everything up.
	 *
	 * @return void
	 */
	public function run() {
		// Text domain loading (wordpress.org compatible).
		add_action( 'init', array( $this, 'load_textdomain' ) );

		// Core admin behaviour: redirects, page registration, shell rendering.
		require_once BAP_PLUGIN_DIR . 'includes/class-bap-admin.php';
		require_once BAP_PLUGIN_DIR . 'includes/class-bap-security.php';
		require_once BAP_PLUGIN_DIR . 'includes/class-bap-modules.php';
		require_once BAP_PLUGIN_DIR . 'includes/class-bap-assets.php';
		require_once BAP_PLUGIN_DIR . 'includes/class-bap-dashboard.php';
		require_once BAP_PLUGIN_DIR . 'includes/class-bap-ajax.php';
		require_once BAP_PLUGIN_DIR . 'includes/class-bap-rest-api.php';
		require_once BAP_PLUGIN_DIR . 'includes/class-bap-notifications.php';
		require_once BAP_PLUGIN_DIR . 'includes/class-bap-reports.php';
		require_once BAP_PLUGIN_DIR . 'includes/class-bap-expenses.php';
		require_once BAP_PLUGIN_DIR . 'includes/class-bap-margin.php';
		require_once BAP_PLUGIN_DIR . 'includes/class-bap-export.php';
		require_once BAP_PLUGIN_DIR . 'includes/class-bap-xlsx.php';

		BAP_Admin::instance()->init();
		BAP_Assets::instance()->init();
		BAP_Ajax::instance()->init();
		BAP_Rest_Api::instance()->init();
		BAP_Notifications::instance()->init();
		BAP_Export::init();

		// Central admin-post dispatcher for panel forms (modules self-register their handlers).
		add_action( 'admin_post_bap_action', array( $this, 'dispatch_admin_post' ) );

		// Event listeners that keep notifications/logs in sync (lightweight, no module templates).
		BAP_Notifications::instance()->register_events();

		// Daily maintenance cron.
		add_action( 'bap_daily_maintenance', array( $this, 'daily_maintenance' ) );

		// Keep various transient caches coherent when store data changes.
		add_action( 'woocommerce_update_order', array( $this, 'invalidate_caches' ) );
		add_action( 'woocommerce_order_status_changed', array( $this, 'invalidate_caches' ) );
		add_action( 'woocommerce_new_order', array( $this, 'invalidate_caches' ) );
		add_action( 'woocommerce_delete_order', array( $this, 'invalidate_caches' ) );
		add_action( 'woocommerce_trash_order', array( $this, 'invalidate_caches' ) );
		add_action( 'woocommerce_refund_created', array( $this, 'invalidate_caches' ) );
		add_action( 'woocommerce_product_set_stock', array( $this, 'invalidate_caches' ) );
		add_action( 'woocommerce_variation_set_stock', array( $this, 'invalidate_caches' ) );
		add_action( 'woocommerce_product_set_stock_status', array( $this, 'invalidate_caches' ) );
		add_action( 'woocommerce_variation_set_stock_status', array( $this, 'invalidate_caches' ) );
		add_action( 'save_post_product', array( $this, 'invalidate_caches' ) );
		add_action( 'woocommerce_update_product', array( $this, 'invalidate_caches' ) );
		add_action( 'woocommerce_new_product', array( $this, 'invalidate_caches' ) );
		add_action( 'woocommerce_delete_product', array( $this, 'invalidate_caches' ) );
		add_action( 'deleted_user', array( $this, 'invalidate_caches' ) );
		add_action( 'profile_update', array( $this, 'invalidate_caches' ) );
		add_action( 'user_register', array( $this, 'invalidate_caches' ) );
		add_action( 'edit_comment', array( $this, 'invalidate_caches' ) );
		add_action( 'wp_update_comment_count', array( $this, 'invalidate_caches' ) );
		add_action( 'transition_post_status', array( $this, 'invalidate_caches' ) );
	}

	/**
	 * Registered admin-post action handlers: key => callable.
	 *
	 * @var array<string,callable>
	 */
	protected $post_handlers = array();

	/**
	 * Register a handler for admin-post.php?action=bap_action&do={$key}.
	 *
	 * The nonce + capability check happens here; the handler only runs valid requests.
	 *
	 * @param string   $key      Handler key (sanitize_key).
	 * @param callable $callback Handler; receives no arguments.
	 * @param string   $cap      Panel capability required.
	 * @return void
	 */
	public function register_post_handler( $key, $callback, $cap ) {
		$this->post_handlers[ sanitize_key( $key ) ] = array(
			'callback' => $callback,
			'cap'      => $cap,
		);
	}

	/**
	 * Dispatch admin-post.php?action=bap_action&do=... requests.
	 *
	 * @return void
	 */
	public function dispatch_admin_post() {
		$do = isset( $_REQUEST['do'] ) ? sanitize_key( wp_unslash( $_REQUEST['do'] ) ) : '';

		// Module files self-register their post handlers at load time.
		BAP_Modules::load_all();
		foreach ( BAP_Modules::post_handlers() as $key => $conf ) {
			$this->post_handlers[ $key ] = $conf;
		}

		if ( '' === $do || ! isset( $this->post_handlers[ $do ] ) ) {
			wp_die( esc_html__( 'عملیات درخواستی شناخته نشد.', 'bagheri-admin-panel' ), '', array( 'response' => 400, 'back_link' => true ) );
		}

		$handler = $this->post_handlers[ $do ];

		// Capability first: do not leak whether the action exists to unauthorised users.
		if ( ! BAP_Security::current_user_can_panel( $handler['cap'] ) ) {
			wp_die( esc_html__( 'شما مجوز انجام این عملیات را ندارید.', 'bagheri-admin-panel' ), esc_html__( 'دسترسی غیرمجاز', 'bagheri-admin-panel' ), array( 'response' => 403, 'back_link' => true ) );
		}

		// Every panel form carries the shared nonce field `_bap_nonce`.
		$nonce = isset( $_POST['_bap_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_bap_nonce'] ) ) : ( isset( $_GET['_bap_nonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_bap_nonce'] ) ) : '' );
		if ( ! $nonce || ! wp_verify_nonce( $nonce, BAP_Security::POST_NONCE_ACTION ) ) {
			BAP_Security::die_invalid_nonce();
		}

		call_user_func( $handler['callback'] );
	}

	/**
	 * Load translations.
	 *
	 * @return void
	 */
	public function load_textdomain() {
		load_plugin_textdomain( 'bagheri-admin-panel', false, dirname( BAP_PLUGIN_BASENAME ) . '/languages' );
	}

	/**
	 * Invalidate all report/dashboard caches.
	 *
	 * @return void
	 */
	public function invalidate_caches() {
		BAP_Dashboard::clear_cache();
	}

	/**
	 * Daily maintenance: prune old logs, evaluate stock alerts, refresh caches.
	 *
	 * @return void
	 */
	public function daily_maintenance() {
		$settings = bap_settings();

		BAP_Database::prune_notifications( (int) $settings['notifications_retention'] );
		BAP_Database::prune_activity( (int) $settings['activity_retention_days'] );

		if ( class_exists( 'BAP_Notifications' ) ) {
			BAP_Notifications::instance()->evaluate_stock_alerts();
		}

		BAP_Dashboard::clear_cache();
	}
}
