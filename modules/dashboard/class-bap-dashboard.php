<?php
/**
 * Dashboard screen module: page action bar + cache-refresh endpoint.
 *
 * The dashboard data itself is computed by BAP_Dashboard (includes/class-bap-dashboard.php).
 * This module only wires the screen-level actions so the module map stays uniform
 * (every panel page maps to exactly one module file).
 *
 * @package BagheriAdminPanel
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class BAP_Module_Dashboard
 */
class BAP_Module_Dashboard {

	/**
	 * Register admin-post handlers.
	 *
	 * @return void
	 */
	public static function register() {
		BAP_Modules::register_post_handler( 'dashboard_refresh', array( __CLASS__, 'handle_refresh' ), 'bap_view_dashboard' );
	}

	/**
	 * Page action bar: "refresh data" + export shortcut.
	 *
	 * @return void
	 */
	public static function page_actions() {
		$refresh_url = bap_action_url( 'dashboard_refresh' );
		echo '<a class="bap-btn bap-btn-outline bap-btn-sm bap-dashboard-action" aria-label="به‌روزرسانی آمار" title="به‌روزرسانی آمار" href="' . esc_url( $refresh_url ) . '">' . bap_icon( 'refresh', 15 ) . ' <span>به‌روزرسانی آمار</span></a>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<a class="bap-btn bap-btn-accent bap-btn-sm bap-dashboard-action" aria-label="سفارش‌ها" title="سفارش‌ها" href="' . esc_url( bap_url( 'orders' ) ) . '">' . bap_icon( 'orders', 15 ) . ' <span>سفارش‌ها</span></a>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * Clear the dashboard/report caches and bounce back.
	 *
	 * @return void
	 */
	public static function handle_refresh() {
		BAP_Dashboard::clear_cache();
		$back = wp_get_referer() ? remove_query_arg( array( 'bap_notice', 'bap_notice_detail' ), wp_get_referer() ) : bap_url( 'dashboard' );
		bap_redirect_detail( $back, 'settings_saved', 'آمار داشبورد از نو محاسبه شد.' );
	}
}

BAP_Module_Dashboard::register();

add_action( 'bap_page_actions_bagheri-panel', array( 'BAP_Module_Dashboard', 'page_actions' ) );
