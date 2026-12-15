<?php
/**
 * Uninstall routine for Bagheri Admin Panel.
 *
 * Guarantees:
 *  - Core WordPress / WooCommerce data (products, orders, customers, posts,
 *    coupons, options owned by other plugins, uploads) is NEVER touched.
 *  - By default the plugin's own tables (stock history, activity log,
 *    notifications), options and capabilities are also preserved, so a
 *    reinstall keeps history. Removing them requires an explicit opt-in,
 *    provided in one of two ways:
 *      1. Panel setting: تنظیمات پنل ← «جداول اختصاصی افزونه هنگام حذف افزونه پاک شوند»
 *         (requires an additional confirmation checkbox).
 *      2. Constant in wp-config.php: define( 'BAP_DELETE_DATA', true );
 *  - Only the plugin's own custom tables (prefixed `..._bap`), its own options
 *    (`bap_settings`, `bap_db_version`, `bap_caps_installed`), its own
 *    transients and its own `bap_*` capabilities are ever deleted.
 *
 * @package BagheriAdminPanel
 */

// Exit if uninstall is not called through WordPress.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Whether the site owner explicitly opted into removing plugin data.
 *
 * @return bool
 */
$bap_uninstall_opt_in = false;

if ( defined( 'BAP_DELETE_DATA' ) && true === BAP_DELETE_DATA ) {
	$bap_uninstall_opt_in = true;
} else {
	$bap_uninstall_settings = get_option( 'bap_settings', array() );
	if ( is_array( $bap_uninstall_settings ) && isset( $bap_uninstall_settings['delete_data_on_uninstall'] ) && 'yes' === $bap_uninstall_settings['delete_data_on_uninstall'] ) {
		$bap_uninstall_opt_in = true;
	}
}

/**
 * Always removed on uninstall (plugin-owned bookkeeping only, no user data):
 * scheduled events and transient caches.
 */
wp_clear_scheduled_hook( 'bap_daily_maintenance' );

/**
 * Delete plugin transients for the current site.
 *
 * @return void
 */
function bap_uninstall_clear_transients() {
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- uninstall cleanup.
	$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_bap_%' OR option_name LIKE '_transient_timeout_bap_%'" );
}

bap_uninstall_clear_transients();

if ( ! $bap_uninstall_opt_in ) {
	// Preserve everything: tables, options, capabilities. Nothing else to do.
	return;
}

/**
 * Explicit opt-in path: remove ONLY plugin-owned data.
 */
global $wpdb;

// 1. Custom tables (prefixed `_bap` tables created by BAP_Database::create_tables()).
$bap_tables = array(
	$wpdb->prefix . 'stock_changes_bap',
	$wpdb->prefix . 'activity_log_bap',
	$wpdb->prefix . 'notifications_bap',
	$wpdb->prefix . 'expenses_bap',
);
foreach ( $bap_tables as $bap_table ) {
	// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- table names are derived from $wpdb->prefix.
	$wpdb->query( "DROP TABLE IF EXISTS {$bap_table}" );
}

// 2. Plugin options.
delete_option( 'bap_settings' );
delete_option( 'bap_db_version' );
delete_option( 'bap_expense_schema_version' );
delete_option( 'bap_caps_installed' );
if ( is_multisite() ) {
	delete_site_option( 'bap_network_activated' );
}

// 3. Plugin transients (sweep again after options may have been recreated by caches).
bap_uninstall_clear_transients();

// 4. Plugin capabilities from every role. Core roles themselves stay intact.
$bap_caps = array(
	'bap_access_panel',
	'bap_view_dashboard',
	'bap_manage_products',
	'bap_manage_orders',
	'bap_manage_customers',
	'bap_manage_inventory',
	'bap_manage_coupons',
	'bap_view_reports',
	'bap_manage_content',
	'bap_manage_settings',
	'bap_manage_users',
	'bap_view_activity',
);
$bap_roles = wp_roles();
if ( $bap_roles && ! empty( $bap_roles->roles ) ) {
	foreach ( array_keys( $bap_roles->roles ) as $bap_role_key ) {
		$bap_role = get_role( $bap_role_key );
		if ( ! $bap_role ) {
			continue;
		}
		foreach ( $bap_caps as $bap_cap ) {
			if ( $bap_role->has_cap( $bap_cap ) ) {
				$bap_role->remove_cap( $bap_cap );
			}
		}
	}
}

// 5. Order meta written by the plugin's notification de-duplication flag (HPOS-safe + legacy).
//    Only this single plugin-owned meta key is removed; no other order data is touched.
if ( function_exists( 'wc_get_orders' ) ) {
	$bap_order_ids = wc_get_orders(
		array(
			'meta_key' => '_bap_notified_new',
			'limit'    => -1,
			'return'   => 'ids',
			'status'   => array_keys( wc_get_order_statuses() ),
		)
	);
	foreach ( (array) $bap_order_ids as $bap_order_id ) {
		$bap_order = wc_get_order( $bap_order_id );
		if ( $bap_order && $bap_order->meta_exists( '_bap_notified_new' ) ) {
			$bap_order->delete_meta_data( '_bap_notified_new' );
			$bap_order->save_meta_data();
		}
	}
}
