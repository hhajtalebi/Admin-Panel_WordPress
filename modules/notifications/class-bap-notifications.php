<?php
/**
 * Notifications page module.
 *
 * Notifications are created by event listeners in includes/class-bap-notifications.php
 * (new order, status change, stock alerts, payment failures) from real store events.
 * This module only powers the full listing page and "mark as read" actions.
 *
 * @package BagheriAdminPanel
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class BAP_Module_Notifications
 */
class BAP_Module_Notifications {

	/**
	 * Register admin-post handlers.
	 *
	 * @return void
	 */
	public static function register() {
		BAP_Modules::register_post_handler( 'notifications_read_all', array( __CLASS__, 'handle_read_all' ), 'bap_view_dashboard' );
		BAP_Modules::register_post_handler( 'notifications_read', array( __CLASS__, 'handle_read_one' ), 'bap_view_dashboard' );
	}

	/**
	 * Page action bar: "mark all as read".
	 *
	 * @return void
	 */
	public static function page_actions() {
		$unread = BAP_Database::count_unread_notifications();
		if ( $unread < 1 ) {
			return;
		}
		echo '<a class="bap-btn bap-btn-outline bap-btn-sm" href="' . esc_url( bap_action_url( 'notifications_read_all' ) ) . '">' . bap_icon( 'check', 15 ) . ' خواندن همه (' . esc_html( bap_fa_digits( $unread ) ) . ')</a>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * Mark all notifications read.
	 *
	 * @return void
	 */
	public static function handle_read_all() {
		$count = BAP_Database::mark_notifications_read( 'all' );
		bap_redirect_detail( bap_url( 'notifications' ), 'notifications_clear', sprintf( '%s اعلان خوانده‌شده علامت زده شد.', bap_fa_digits( $count ) ) );
	}

	/**
	 * Mark one notification read.
	 *
	 * @return void
	 */
	public static function handle_read_one() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- dispatcher verified nonce.
		$id = isset( $_REQUEST['id'] ) ? absint( wp_unslash( $_REQUEST['id'] ) ) : 0;
		if ( $id > 0 ) {
			BAP_Database::mark_notifications_read( array( $id ) );
		}
		$back = wp_get_referer() ? remove_query_arg( array( 'bap_notice', 'bap_notice_detail' ), wp_get_referer() ) : bap_url( 'notifications' );
		wp_safe_redirect( $back );
		exit;
	}

	/**
	 * Notification type labels.
	 *
	 * @return array<string,array{0:string,1:string}> type => [label, tone]
	 */
	public static function type_labels() {
		return array(
			'new_order'       => array( 'سفارش جدید', 'info' ),
			'order_status'    => array( 'تغییر وضعیت سفارش', 'info' ),
			'payment_failed'  => array( 'پرداخت ناموفق', 'danger' ),
			'out_of_stock'    => array( 'ناموجود شد', 'danger' ),
			'low_stock'       => array( 'موجودی کم', 'warning' ),
			'store_error'     => array( 'خطای فروشگاه', 'danger' ),
			'gateway_error'   => array( 'خطای درگاه', 'danger' ),
			'system'          => array( 'سیستمی', 'neutral' ),
		);
	}
}

BAP_Module_Notifications::register();

add_action(
	'bap_page_actions_bagheri-notifications',
	static function () {
		BAP_Module_Notifications::page_actions();
	}
);
