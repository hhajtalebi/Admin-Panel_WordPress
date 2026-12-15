<?php
/**
 * Plugin Name:       Bagheri Admin Panel
 * Plugin URI:        https://bagheri-tools.example/bagheri-admin-panel
 * Description:       پنل مدیریت اختصاصی فروشگاه ابزار و یراق باقری؛ داشبورد، محصولات، سفارشات، مشتریان، انبار، کوپن‌ها، گزارش‌ها، محتوا و تنظیمات، همه در یک محیط واحد و فارسی.
 * Version:           1.5.0
 * Author:            Bagheri Dev Team
 * Author URI:        https://bagheri-tools.example
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       bagheri-admin-panel
 * Domain Path:       /languages
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * WC requires at least: 8.2
 * WC tested up to:   11.3
 *
 * @package BagheriAdminPanel
 */

defined( 'ABSPATH' ) || exit;

define( 'BAP_VERSION', '1.5.0' );
define( 'BAP_PLUGIN_FILE', __FILE__ );
define( 'BAP_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'BAP_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'BAP_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );
define( 'BAP_MIN_PHP', '7.4' );
define( 'BAP_MIN_WP', '6.5' );
define( 'BAP_MIN_WC', '8.2' );
define( 'BAP_DB_VERSION', '1.0.0' );

require_once BAP_PLUGIN_DIR . 'includes/helpers.php';
require_once BAP_PLUGIN_DIR . 'includes/class-bap-database.php';
require_once BAP_PLUGIN_DIR . 'includes/class-bap-capabilities.php';
require_once BAP_PLUGIN_DIR . 'includes/class-bap-activator.php';
require_once BAP_PLUGIN_DIR . 'includes/class-bap-deactivator.php';
require_once BAP_PLUGIN_DIR . 'includes/class-bap-template.php';
require_once BAP_PLUGIN_DIR . 'includes/class-bap-loader.php';
require_once BAP_PLUGIN_DIR . 'includes/class-bap-transfer-reference.php';
require_once BAP_PLUGIN_DIR . 'includes/class-bap-shipment.php';
require_once BAP_PLUGIN_DIR . 'includes/class-bap-auth-otp.php';
require_once BAP_PLUGIN_DIR . 'includes/class-bap-suppliers.php';
BAP_Auth_OTP::init();
BAP_Transfer_Reference::init();

// Hide download options in the classic WooCommerce editor; retain existing files.
add_filter( 'product_type_options', static function ( $options ) {
	unset( $options['downloadable'] );
	return $options;
} );
add_action( 'woocommerce_admin_process_product_object', static function ( $product ) {
	if ( $product instanceof WC_Product ) { $product->set_downloadable( false ); }
}, 99 );
add_action( 'woocommerce_admin_process_variation_object', static function ( $product ) {
	if ( $product instanceof WC_Product ) { $product->set_downloadable( false ); }
}, 99 );

/**
 * Declare compatibility with WooCommerce HPOS (High-Performance Order Storage)
 * and cart/checkout blocks. Must run on before_woocommerce_init.
 */
add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', BAP_PLUGIN_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', BAP_PLUGIN_FILE, true );
		}
	}
);

register_activation_hook( __FILE__, array( 'BAP_Activator', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'BAP_Deactivator', 'deactivate' ) );

/**
 * Print an admin notice when the server does not meet minimum requirements.
 *
 * @param string $message Notice message.
 * @return void
 */
function bap_requirement_notice( $message ) {
	add_action(
		'admin_notices',
		static function () use ( $message ) {
			if ( ! current_user_can( 'activate_plugins' ) ) {
				return;
			}
			echo '<div class="notice notice-error"><p>' . esc_html( $message ) . '</p></div>';
		}
	);
}

/**
 * Bootstrap the plugin once all plugins are loaded, so WooCommerce is detectable.
 *
 * @return void
 */
function bap_bootstrap() {
	// PHP version check.
	if ( version_compare( PHP_VERSION, BAP_MIN_PHP, '<' ) ) {
		bap_requirement_notice(
			sprintf(
				/* translators: 1: required PHP version, 2: current PHP version */
				__( 'افزونه پنل مدیریت باقری به PHP نسخه %1$s یا بالاتر نیاز دارد. نسخه فعلی سرور: %2$s', 'bagheri-admin-panel' ),
				BAP_MIN_PHP,
				PHP_VERSION
			)
		);
		return;
	}

	// WordPress version check.
	global $wp_version;
	if ( version_compare( $wp_version, BAP_MIN_WP, '<' ) ) {
		bap_requirement_notice(
			sprintf(
				/* translators: 1: required WP version, 2: current WP version */
				__( 'افزونه پنل مدیریت باقری به وردپرس نسخه %1$s یا بالاتر نیاز دارد. نسخه فعلی: %2$s', 'bagheri-admin-panel' ),
				BAP_MIN_WP,
				$wp_version
			)
		);
		return;
	}

	// WooCommerce missing: the plugin still activates and runs in "lite" mode —
	// store sections (products, orders, customers, inventory, coupons, reports)
	// are skipped, while content/media/comments, users, activity and plugin
	// settings keep working. An admin notice explains what is disabled.
	if ( ! class_exists( 'WooCommerce' ) || ! defined( 'WC_VERSION' ) ) {
		bap_requirement_notice(
			__( 'افزونه «پنل مدیریت باقری»: ووکامرس نصب یا فعال نیست. بخش‌های فروشگاهی پنل (محصولات، سفارش‌ها، مشتریان، انبار، کوپن‌ها و گزارش‌ها) غیرفعال‌اند؛ بخش‌های محتوا، رسانه، دیدگاه‌ها، کاربران، گزارش فعالیت و تنظیمات پنل کار می‌کنند. برای فعال شدن همه امکانات، ووکامرس را نصب و فعال کنید.', 'bagheri-admin-panel' )
		);
		BAP_Loader::instance()->run();
		return;
	}

	if ( version_compare( WC_VERSION, BAP_MIN_WC, '<' ) ) {
		bap_requirement_notice(
			sprintf(
				/* translators: 1: required WC version, 2: current WC version */
				__( 'افزونه پنل مدیریت باقری به ووکامرس نسخه %1$s یا بالاتر نیاز دارد. نسخه فعلی: %2$s', 'bagheri-admin-panel' ),
				BAP_MIN_WC,
				WC_VERSION
			)
		);
		return;
	}

	BAP_Loader::instance()->run();
}
add_action( 'plugins_loaded', 'bap_bootstrap', 20 );

/** Register the optional offline card transfer with WooCommerce. */
add_action( 'plugins_loaded', static function () {
	if ( ! class_exists( 'WC_Integration' ) ) { return; }
	require_once BAP_PLUGIN_DIR . 'includes/class-bap-sms.php';
	BAP_SMS_Order_Notices::init();
	require_once BAP_PLUGIN_DIR . 'includes/class-bap-cost.php';
	BAP_Cost_Snapshot::init();
	// Configuration is managed inside the Bagheri panel, not the classic integration UI.
}, 25 );

add_filter( 'woocommerce_payment_gateways', static function ( $gateways ) {
	if ( class_exists( 'WC_Payment_Gateway' ) ) {
		require_once BAP_PLUGIN_DIR . 'includes/class-bap-card-transfer.php';
		$gateways[] = 'BAP_Card_Transfer';
	}
	return $gateways;
} );
