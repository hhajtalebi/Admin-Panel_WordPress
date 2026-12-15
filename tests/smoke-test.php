<?php
/**
 * Smoke test for Bagheri Admin Panel — run inside WordPress with WP-CLI:
 *
 *   wp eval-file wp-content/plugins/bagheri-admin-panel/tests/smoke-test.php
 *
 * It performs read-mostly checks against real WordPress/WooCommerce data and
 * prints PASS/FAIL per check. Exit code is non-zero when any check fails.
 * It creates nothing except a temporary option which it deletes.
 *
 * @package BagheriAdminPanel
 */

if ( ! defined( 'ABSPATH' ) ) {
	fwrite( STDERR, "Run this file through WP-CLI (wp eval-file) inside a WordPress install.\n" );
	exit( 1 );
}

$GLOBALS['bap_fail'] = 0;
$GLOBALS['bap_pass'] = 0;

/**
 * Assert helper.
 *
 * @param bool   $cond Condition.
 * @param string $msg  Message.
 * @return void
 */
function bap_test_assert( $cond, $msg ) {
	if ( $cond ) {
		$GLOBALS['bap_pass']++;
		echo "PASS  {$msg}\n";
	} else {
		$GLOBALS['bap_fail']++;
		echo "FAIL  {$msg}\n";
	}
}

// 1. Bootstrap.
bap_test_assert( defined( 'BAP_VERSION' ), 'Plugin constant BAP_VERSION defined' );
bap_test_assert( class_exists( 'BAP_Database' ), 'BAP_Database class loaded' );
bap_test_assert( class_exists( 'BAP_Capabilities' ), 'BAP_Capabilities class loaded' );
bap_test_assert( function_exists( 'bap_price' ) && function_exists( 'bap_format_date' ), 'Helpers available' );

// 2. Custom tables.
global $wpdb;
$tables = array(
	$wpdb->prefix . 'stock_changes_bap',
	$wpdb->prefix . 'activity_log_bap',
	$wpdb->prefix . 'notifications_bap',
	$wpdb->prefix . 'bap_otp_tokens',
	$wpdb->prefix . 'bap_suppliers',
	$wpdb->prefix . 'bap_purchase_orders',
	$wpdb->prefix . 'bap_purchase_items',
);
foreach ( $tables as $t ) {
	// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	$exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t ) );
	bap_test_assert( $exists === $t, "Table {$t} exists" );
}

// 3. Capabilities.
bap_test_assert( get_role( 'administrator' ) && get_role( 'administrator' )->has_cap( 'bap_access_panel' ), 'Administrator has bap_access_panel' );
bap_test_assert( count( BAP_Capabilities::all() ) >= 12, 'At least 12 panel capabilities registered' );
bap_test_assert( class_exists( 'BAP_Auth_OTP' ), 'BAP_Auth_OTP class loaded' );
bap_test_assert( class_exists( 'BAP_Suppliers' ), 'BAP_Suppliers class loaded' );

// 4. Settings round-trip.
$saved = get_option( 'bap_settings', array() );
update_option( 'bap_settings', array_merge( is_array( $saved ) ? $saved : array(), array( 'bap_smoke' => 'ok' ) ) );
$check = bap_get_option( 'bap_smoke' );
bap_test_assert( 'ok' === $check, 'bap_settings option round-trip' );
update_option( 'bap_settings', is_array( $saved ) ? $saved : array() );

// 5. WooCommerce presence & HPOS.
if ( class_exists( 'WooCommerce' ) ) {
	bap_test_assert( function_exists( 'wc_get_orders' ), 'WooCommerce order API available' );
	$hpos = get_option( 'woocommerce_custom_orders_table_enabled' );
	bap_test_assert( in_array( (string) $hpos, array( 'yes', 'no', '' ), true ), 'HPOS option readable: ' . var_export( $hpos, true ) );

	// 6. Order query through wc_get_orders (HPOS-safe path used by the panel).
	$orders = wc_get_orders( array( 'limit' => 1, 'return' => 'objects' ) );
	bap_test_assert( is_array( $orders ), 'wc_get_orders returns array' );

	// 7. Dashboard data calculation (range array from bap_resolve_range()).
	if ( class_exists( 'BAP_Dashboard' ) && method_exists( 'BAP_Dashboard', 'dashboard_data' ) && function_exists( 'bap_resolve_range' ) ) {
		$data = BAP_Dashboard::dashboard_data( bap_resolve_range( 'today' ) );
		bap_test_assert(
			is_array( $data ) && isset( $data['today_sales'], $data['status_counts'], $data['series'] ),
			'BAP_Dashboard::dashboard_data returns today_sales/status_counts/series'
		);
	} else {
		bap_test_assert( false, 'BAP_Dashboard::dashboard_data not callable' );
	}

	// 8. Reports calculation.
	if ( class_exists( 'BAP_Reports' ) && method_exists( 'BAP_Reports', 'sales_overview' ) ) {
		$now = time();
		$ov  = BAP_Reports::sales_overview( $now - 30 * DAY_IN_SECONDS, $now );
		bap_test_assert( is_array( $ov ) && array_key_exists( 'gross', $ov ) && array_key_exists( 'net', $ov ), 'BAP_Reports::sales_overview returns gross/net' );
	} else {
		bap_test_assert( false, 'BAP_Reports::sales_overview not callable' );
	}

	// 9. XLSX builder produces ZIP/OOXML bytes.
	if ( class_exists( 'BAP_Xlsx' ) && method_exists( 'BAP_Xlsx', 'build' ) ) {
		$xlsx = BAP_Xlsx::build( 'تست', array( array( 'الف', 'ب' ), array( 1, 2 ) ) );
		bap_test_assert( is_string( $xlsx ) && 0 === strpos( $xlsx, "PK\x03\x04" ), 'BAP_Xlsx::build returns ZIP/OOXML bytes' );
	} else {
		bap_test_assert( false, 'BAP_Xlsx::build not callable' );
	}
} else {
	echo "SKIP  WooCommerce not active — store modules skipped\n";
}

// 10. Activity log write/read round-trip.
if ( class_exists( 'BAP_Database' ) ) {
	$log_id = BAP_Database::log_activity(
		array(
			'action'      => 'product_update',
			'object_type' => 'product',
			'object_id'   => 0,
			'title'       => 'bap smoke test entry',
		)
	);
	bap_test_assert( $log_id > 0, 'log_activity inserts row #' . (int) $log_id );
	if ( $log_id > 0 ) {
		$res = BAP_Database::query_activity( array( 'search' => 'bap smoke test entry', 'limit' => 1 ) );
		bap_test_assert( ! empty( $res['rows'] ), 'query_activity finds the smoke entry' );
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$wpdb->delete( BAP_Database::activity_table(), array( 'id' => $log_id ), array( '%d' ) );
	}
}

echo "\nRESULT: {$GLOBALS['bap_pass']} passed, {$GLOBALS['bap_fail']} failed\n";
exit( $GLOBALS['bap_fail'] > 0 ? 1 : 0 );
