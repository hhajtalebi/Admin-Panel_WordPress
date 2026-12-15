<?php
/**
 * Activity (audit) log module.
 *
 * The log table is written by BAP_Database::log_activity() across all modules.
 * This module provides the screen-level actions: CSV/XLSX export of the
 * filtered log and the page action bar. The page itself is rendered by
 * templates/pages/activity.php from BAP_Database::query_activity().
 *
 * @package BagheriAdminPanel
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class BAP_Module_Activity
 */
class BAP_Module_Activity {

	/**
	 * Register module hooks. Export is served by the central BAP_Export endpoint
	 * (admin-post.php?action=bap_export&type=activity) so no separate hook is needed.
	 *
	 * @return void
	 */
	public static function register() {
	}

	/**
	 * Page action bar: export current log.
	 *
	 * @return void
	 */
	public static function page_actions() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- building export link with same filters.
		$args = array(
			'action_type' => isset( $_GET['action_type'] ) ? sanitize_key( wp_unslash( $_GET['action_type'] ) ) : '',
			'user'        => isset( $_GET['user'] ) ? absint( wp_unslash( $_GET['user'] ) ) : 0,
			's'           => isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '',
			'from'        => isset( $_GET['from'] ) ? bap_sanitize_date( wp_unslash( $_GET['from'] ) ) : '',
			'to'          => isset( $_GET['to'] ) ? bap_sanitize_date( wp_unslash( $_GET['to'] ) ) : '',
		);
		// phpcs:enable
		$base = array(
			'action'  => 'bap_export',
			'type'    => 'activity',
			'_wpnonce' => wp_create_nonce( 'bap_export_activity' ),
		);
		foreach ( $args as $k => $v ) {
			if ( '' !== $v && 0 !== $v ) {
				$base[ $k ] = $v;
			}
		}
		$csv  = admin_url( 'admin-post.php?action=bap_export&type=activity&format=csv' );
		$xlsx = admin_url( 'admin-post.php?action=bap_export&type=activity&format=xlsx' );

		echo '<a class="bap-btn bap-btn-outline bap-btn-sm" href="' . esc_url( add_query_arg( $base, $csv ) ) . '">' . bap_icon( 'download', 15 ) . ' خروجی CSV</a>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<a class="bap-btn bap-btn-outline bap-btn-sm" href="' . esc_url( add_query_arg( $base, $xlsx ) ) . '">' . bap_icon( 'download', 15 ) . ' خروجی Excel</a>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

}

BAP_Module_Activity::register();

add_action( 'bap_page_actions_bagheri-activity', array( 'BAP_Module_Activity', 'page_actions' ) );
