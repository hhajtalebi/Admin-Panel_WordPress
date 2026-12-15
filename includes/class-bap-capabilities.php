<?php
/**
 * Capability management for the panel.
 *
 * All panel permissions are WordPress capabilities. Only users with the
 * `bap_access_panel` capability (or `manage_options`) may enter the panel.
 * Administrators receive all capabilities on activation; access for other
 * roles (e.g. shop_manager) can be granted explicitly from the panel's
 * Users & Access screen.
 *
 * @package BagheriAdminPanel
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class BAP_Capabilities
 */
class BAP_Capabilities {

	/**
	 * All capabilities introduced by the plugin.
	 *
	 * @return array<string,string> capability => Persian label
	 */
	public static function all() {
		return array(
			'bap_access_panel'    => 'ورود به پنل مدیریت باقری',
			'bap_view_dashboard'  => 'مشاهده داشبورد',
			'bap_manage_products' => 'مدیریت محصولات',
			'bap_manage_orders'   => 'مدیریت سفارشات',
			'bap_manage_customers'=> 'مدیریت مشتریان',
			'bap_manage_inventory'=> 'مدیریت انبار',
			'bap_manage_suppliers'=> 'مدیریت تأمین‌کنندگان و سفارش خرید',
			'bap_manage_coupons'  => 'مدیریت کوپن‌ها و تخفیف‌ها',
			'bap_view_reports'    => 'مشاهده گزارش‌ها',
			'bap_manage_content'  => 'مدیریت محتوا و رسانه',
			'bap_manage_settings' => 'تغییر تنظیمات فروشگاه و افزونه',
			'bap_manage_users'    => 'مدیریت کاربران و دسترسی‌ها',
			'bap_view_activity'   => 'مشاهده گزارش فعالیت',
		);
	}

	/**
	 * Roles that can be granted panel access from the UI.
	 *
	 * @return string[]
	 */
	public static function assignable_roles() {
		return (array) apply_filters( 'bap_assignable_roles', array( 'shop_manager', 'editor' ) );
	}

	/**
	 * Grant all capabilities to administrators and set the initial config.
	 *
	 * @return void
	 */
	public static function install() {
		$admin = get_role( 'administrator' );
		if ( $admin ) {
			foreach ( array_keys( self::all() ) as $cap ) {
				$admin->add_cap( $cap );
			}
		}

		// Persist the list of caps an administrator always keeps in the access UI.
		if ( false === get_option( 'bap_caps_installed', false ) ) {
			add_option( 'bap_caps_installed', BAP_VERSION, '', false );
		}
	}

	/**
	 * Remove plugin capabilities from every role (used only on explicit uninstall).
	 *
	 * @return void
	 */
	public static function remove_all() {
		$caps  = array_keys( self::all() );
		$roles = wp_roles()->roles;
		foreach ( array_keys( $roles ) as $role_key ) {
			$role = get_role( $role_key );
			if ( ! $role ) {
				continue;
			}
			foreach ( $caps as $cap ) {
				if ( $role->has_cap( $cap ) ) {
					$role->remove_cap( $cap );
				}
			}
		}
	}

	/**
	 * Whether a user can perform a panel action.
	 *
	 * Administrators (manage_options) always pass so the site cannot be locked out.
	 *
	 * @param string $cap     Panel capability, e.g. bap_manage_orders.
	 * @param int    $user_id Optional user ID.
	 * @return bool
	 */
	public static function user_can( $cap, $user_id = 0 ) {
		$user = $user_id ? get_userdata( $user_id ) : wp_get_current_user();
		if ( ! $user || ! $user->exists() ) {
			return false;
		}
		if ( user_can( $user, 'manage_options' ) ) {
			return true;
		}
		if ( 'bap_access_panel' === $cap ) {
			return user_can( $user, 'bap_access_panel' );
		}
		return user_can( $user, 'bap_access_panel' ) && user_can( $user, $cap );
	}

	/**
	 * Abort the request unless the user has the required panel capability.
	 * Works for admin-post handlers: redirects back with an error notice.
	 *
	 * @param string $cap Panel capability.
	 * @return void
	 */
	public static function require_cap_or_die( $cap ) {
		if ( ! self::user_can( $cap ) ) {
			wp_die(
				esc_html__( 'شما مجوز دسترسی به این بخش را ندارید.', 'bagheri-admin-panel' ),
				esc_html__( 'دسترسی غیرمجاز', 'bagheri-admin-panel' ),
				array( 'response' => 403, 'back_link' => true )
			);
		}
	}
}
