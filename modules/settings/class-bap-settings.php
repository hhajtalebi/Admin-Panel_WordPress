<?php
/**
 * Settings module: store info, currency/price display, inventory, tax, shipping,
 * payment gateways overview and the plugin's own settings (panel behaviour, fonts,
 * notifications, retention).
 *
 * Payment/tax sensitive changes require a second explicit confirmation checkbox
 * before they are persisted (`confirm_sensitive=1`).
 *
 * @package BagheriAdminPanel
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class BAP_Module_Settings
 */
class BAP_Module_Settings {

	/**
	 * Register admin-post handlers.
	 *
	 * @return void
	 */
	public static function register() {
		BAP_Modules::register_post_handler( 'settings_save_store', array( __CLASS__, 'handle_save_store' ), 'bap_manage_settings' );
		BAP_Modules::register_post_handler( 'settings_save_commerce', array( __CLASS__, 'handle_save_commerce' ), 'bap_manage_settings' );
		BAP_Modules::register_post_handler( 'settings_save_panel', array( __CLASS__, 'handle_save_panel' ), 'bap_manage_settings' );
		BAP_Modules::register_post_handler( 'settings_toggle_gateway', array( __CLASS__, 'handle_toggle_gateway' ), 'bap_manage_settings' );
		BAP_Modules::register_post_handler( 'settings_check_smsir', array( __CLASS__, 'handle_check_smsir' ), 'bap_manage_settings' );
		BAP_Modules::register_post_handler( 'settings_save_smsir', array( __CLASS__, 'handle_smsir' ), 'bap_manage_settings' );
		BAP_Modules::register_post_handler( 'settings_card_transfer', array( __CLASS__, 'handle_card_transfer' ), 'bap_manage_settings' );
	}

	/**
	 * Whether the current user may edit tax/payment sensitive options.
	 *
	 * WooCommerce keeps these behind `manage_woocommerce`; panel admins have manage_options.
	 *
	 * @return bool
	 */
	protected static function can_sensitive() {
		return current_user_can( 'manage_woocommerce' ) || current_user_can( 'manage_options' );
	}

	/** Explicit administrator-only credential check; no SMS is sent. */
	public static function handle_check_smsir() {
		$back = bap_url( 'settings', array( 'tab' => 'sms' ) );
		if ( ! current_user_can( 'manage_options' ) || ! is_super_admin() || ! bap_wc_active() ) { wp_die( 'دسترسی به تنظیمات پیامک مجاز نیست.', '', array( 'response' => 403 ) ); }
		if ( 'POST' !== strtoupper( $_SERVER['REQUEST_METHOD'] ?? '' ) ) { wp_die( 'روش درخواست نامعتبر است.', '', array( 'response' => 405 ) ); }
		$settings = get_option( 'woocommerce_bap_smsir_settings', array() );
		$key = is_array( $settings ) && isset( $settings['api_key'] ) && is_string( $settings['api_key'] ) ? $settings['api_key'] : '';
		if ( '' === $key || strlen( $key ) > 256 || preg_match( '/[\x00-\x1f\x7f]/', $key ) ) { bap_redirect_detail( $back, 'error_validation', 'ابتدا کلید وب‌سرویس معتبر را ذخیره کنید.' ); }
		$limit = 'bap_smsir_check_' . get_current_user_id();
		if ( get_transient( $limit ) ) { bap_redirect_detail( $back, 'error_validation', 'برای بررسی دوباره ۳۰ ثانیه صبر کنید.' ); }
		set_transient( $limit, 1, 30 );
		$response = wp_safe_remote_get( 'https://api.sms.ir/v1/credit', array(
			'timeout' => 10, 'redirection' => 0, 'limit_response_size' => 4096,
			'headers' => array( 'Accept' => 'application/json', 'X-API-KEY' => $key ),
		) );
		$body = is_wp_error( $response ) ? null : json_decode( wp_remote_retrieve_body( $response ), true );
		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) || ! is_array( $body ) || ! isset( $body['status'], $body['data'] ) || ! is_numeric( $body['status'] ) || 1.0 !== (float) $body['status'] || ! is_numeric( $body['data'] ) ) {
			bap_redirect_detail( $back, 'error_validation', 'بررسی اتصال ناموفق بود. کلید، شبکه سرور و دسترسی حساب را بررسی کنید؛ این نتیجه به معنی نامعتبر بودن قطعی کلید نیست.' );
		}
		bap_redirect_detail( $back, 'settings_saved', 'درخواست اعتبار حساب پذیرفته شد. ارسال، تأیید قالب و تحویل پیامک آزمایش نشده است.' );
	}

	/** Save the existing SMS.ir integration settings without exposing the key. */
	public static function handle_smsir() {
		$back = bap_url( 'settings', array( 'tab' => 'sms' ) );
		if ( ! current_user_can( 'manage_options' ) || ! is_super_admin() || ! bap_wc_active() ) { wp_die( 'دسترسی به تنظیمات پیامک مجاز نیست.', '', array( 'response' => 403 ) ); }
		if ( 'POST' !== strtoupper( $_SERVER['REQUEST_METHOD'] ?? '' ) ) { wp_die( 'روش درخواست نامعتبر است.', '', array( 'response' => 405 ) ); }
		$post = wp_unslash( $_POST ); // Dispatcher verified nonce and panel capability.
		if ( empty( $post['confirm_sms'] ) ) { bap_redirect_detail( $back, 'error_validation', 'برای ذخیره، تأیید تغییر تنظیمات پیامک الزامی است.' ); }
		$settings = get_option( 'woocommerce_bap_smsir_settings', array() );
		if ( ! is_array( $settings ) ) { $settings = array(); }
		$key = isset( $post['sms_api_key'] ) && is_string( $post['sms_api_key'] ) ? trim( $post['sms_api_key'] ) : '';
		$remove_key = ! empty( $post['sms_remove_key'] );
		$enabled = ! empty( $post['sms_enabled'] );
		if ( $remove_key && '' !== $key ) { bap_redirect_detail( $back, 'error_validation', 'هم‌زمان حذف و ثبت کلید جدید ممکن نیست.' ); }
		if ( $remove_key && $enabled ) { bap_redirect_detail( $back, 'error_validation', 'برای حذف کلید ابتدا ارسال پیامک را غیرفعال کنید.' ); }
		if ( '' !== $key && ( strlen( $key ) > 256 || preg_match( '/[\x00-\x1f\x7f]/', $key ) ) ) { bap_redirect_detail( $back, 'error_validation', 'کلید وب‌سرویس معتبر نیست.' ); }
		if ( $remove_key ) { $settings['api_key'] = ''; }
		elseif ( '' !== $key ) { $settings['api_key'] = $key; }
		$events = array( 'customer_new', 'customer_status', 'customer_completed', 'customer_cancelled', 'admin_new', 'customer_shipment', 'customer_otp' );
		$has_template = false;
		foreach ( $events as $event ) {
			$raw = isset( $post[ $event ] ) && is_string( $post[ $event ] ) ? trim( bap_normalize_digits( $post[ $event ] ) ) : '';
			if ( '' !== $raw && ( ! preg_match( '/\A[0-9]{1,10}\z/', $raw ) || (float) $raw < 1 || (float) $raw > 2147483647 ) ) { bap_redirect_detail( $back, 'error_validation', 'شناسه قالب باید عدد صحیح مثبت و معتبر باشد.' ); }
			$settings[ $event ] = '' === $raw ? '' : (string) (int) $raw;
			$has_template = $has_template || '' !== $raw;
		}
		$mobile = isset( $post['admin_mobile'] ) && is_string( $post['admin_mobile'] ) ? bap_normalize_digits( trim( $post['admin_mobile'] ) ) : '';
		$mobile = preg_replace( '/[\s\-()]/', '', $mobile );
		if ( preg_match( '/\A\+989[0-9]{9}\z/', $mobile ) ) { $mobile = '0' . substr( $mobile, 3 ); }
		if ( '' !== $mobile && ! preg_match( '/\A09[0-9]{9}\z/', $mobile ) ) { bap_redirect_detail( $back, 'error_validation', 'شماره موبایل مدیر باید شماره معتبر ایرانی باشد.' ); }
		if ( $enabled && ( empty( $settings['api_key'] ) || ! $has_template || ( ! empty( $settings['admin_new'] ) && '' === $mobile ) ) ) { bap_redirect_detail( $back, 'error_validation', 'برای فعال‌سازی، کلید و دست‌کم یک شناسه قالب لازم است؛ قالب مدیر به شماره موبایل مدیر نیز نیاز دارد.' ); }
		$settings['admin_mobile'] = $mobile;
		$settings['enabled'] = $enabled ? 'yes' : 'no';
		update_option( 'woocommerce_bap_smsir_settings', $settings, false );
		BAP_Database::log_activity( array( 'action' => 'settings_update', 'object_type' => 'settings', 'title' => 'تغییر تنظیمات پیامک SMS.ir', 'details' => array( 'enabled' => $settings['enabled'], 'key_changed' => $remove_key || '' !== $key ) ) );
		bap_redirect_detail( $back, 'settings_saved', 'تنظیمات پیامک ذخیره شد. اتصال و تحویل پیامک به‌صورت خودکار آزمایش نشده است.' );
	}

	/**
	 * Save store identity fields (name/address/phone/email).
	 *
	 * @return void
	 */
	public static function handle_save_store() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- dispatcher verified nonce.
		$post = wp_unslash( $_POST );
		$back = bap_url( 'settings' );

		if ( ! self::can_sensitive() ) {
			bap_redirect_detail( $back, 'error_cap', 'برای تغییر تنظیمات فروشگاه به دسترسی مدیریت ووکامرس نیاز است.' );
		}

		$before = array(
			'woocommerce_store_name'    => get_option( 'woocommerce_store_name' ),
			'woocommerce_store_address' => get_option( 'woocommerce_store_address' ),
			'woocommerce_store_address_2' => get_option( 'woocommerce_store_address_2' ),
			'woocommerce_store_city'    => get_option( 'woocommerce_store_city' ),
			'woocommerce_store_postcode'=> get_option( 'woocommerce_store_postcode' ),
			'woocommerce_store_phone'   => get_option( 'woocommerce_store_phone' ),
			'woocommerce_store_email'   => get_option( 'woocommerce_store_email' ),
			'woocommerce_currency'      => get_option( 'woocommerce_currency' ),
			'woocommerce_currency_pos'  => get_option( 'woocommerce_currency_pos' ),
		);

		$store_email = isset( $post['store_email'] ) ? sanitize_email( (string) $post['store_email'] ) : '';
		if ( $store_email && ! is_email( $store_email ) ) {
			bap_redirect_detail( $back, 'error_validation', 'ایمیل فروشگاه معتبر نیست.' );
		}
		$currency = isset( $post['currency'] ) ? strtoupper( sanitize_text_field( (string) $post['currency'] ) ) : get_option( 'woocommerce_currency' );
		$currencies = function_exists( 'get_woocommerce_currencies' ) ? get_woocommerce_currencies() : array();
		if ( ! isset( $currencies[ $currency ] ) ) {
			$currency = get_option( 'woocommerce_currency' );
		}
		$pos = isset( $post['currency_pos'] ) ? sanitize_key( $post['currency_pos'] ) : 'right_space';
		if ( ! in_array( $pos, array( 'left', 'left_space', 'right', 'right_space' ), true ) ) {
			$pos = 'right_space';
		}
		$decimals = isset( $post['price_decimals'] ) ? (int) bap_normalize_digits( (string) $post['price_decimals'] ) : (int) get_option( 'woocommerce_price_num_decimals' );
		$decimals = max( 0, min( 6, $decimals ) );

		$map = array(
			'woocommerce_store_name'     => isset( $post['store_name'] ) ? sanitize_text_field( (string) $post['store_name'] ) : '',
			'woocommerce_store_address'  => isset( $post['store_address'] ) ? sanitize_text_field( (string) $post['store_address'] ) : '',
			'woocommerce_store_address_2'=> isset( $post['store_address_2'] ) ? sanitize_text_field( (string) $post['store_address_2'] ) : '',
			'woocommerce_store_city'     => isset( $post['store_city'] ) ? sanitize_text_field( (string) $post['store_city'] ) : '',
			'woocommerce_store_postcode' => isset( $post['store_postcode'] ) ? sanitize_text_field( (string) $post['store_postcode'] ) : '',
			'woocommerce_store_phone'    => isset( $post['store_phone'] ) ? sanitize_text_field( (string) $post['store_phone'] ) : '',
			'woocommerce_store_email'    => $store_email,
			'woocommerce_currency'       => $currency,
			'woocommerce_currency_pos'   => $pos,
			'woocommerce_price_num_decimals' => $decimals,
		);
		foreach ( $map as $option => $value ) {
			update_option( $option, $value );
		}

		// Keep the WP site title in line with the store name when explicitly requested.
		if ( ! empty( $post['sync_site_title'] ) && isset( $map['woocommerce_store_name'] ) && '' !== $map['woocommerce_store_name'] ) {
			update_option( 'blogname', $map['woocommerce_store_name'] );
		}

		$after = array(
			'woocommerce_store_name'    => get_option( 'woocommerce_store_name' ),
			'woocommerce_store_address' => get_option( 'woocommerce_store_address' ),
			'woocommerce_store_city'    => get_option( 'woocommerce_store_city' ),
			'woocommerce_store_phone'   => get_option( 'woocommerce_store_phone' ),
			'woocommerce_store_email'   => get_option( 'woocommerce_store_email' ),
			'woocommerce_currency'      => get_option( 'woocommerce_currency' ),
			'woocommerce_currency_pos'  => get_option( 'woocommerce_currency_pos' ),
		);

		$changed = array();
		foreach ( $after as $k => $v ) {
			if ( (string) $before[ $k ] !== (string) $v ) {
				$changed[ $k ] = array( 'before' => $before[ $k ], 'after' => $v );
			}
		}

		BAP_Database::log_activity(
			array(
				'action'      => 'settings_update',
				'object_type' => 'settings',
				'object_id'   => 0,
				'title'       => 'تغییر تنظیمات فروشگاه (اطلاعات و واحد پول)',
				'details'     => array( 'changed' => $changed ),
			)
		);

		bap_redirect_notice( $back, 'settings_saved' );
	}

	/**
	 * Save tax/shipping/inventory sensitive options. Requires explicit confirmation.
	 *
	 * @return void
	 */
	public static function handle_save_commerce() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- dispatcher verified nonce.
		$post = wp_unslash( $_POST );
		$back = bap_url( 'settings', array( 'tab' => 'commerce' ) );

		if ( ! self::can_sensitive() ) {
			bap_redirect_detail( $back, 'error_cap', 'برای تغییر تنظیمات مالی و مالیاتی به دسترسی مدیریت ووکامرس نیاز است.' );
		}
		if ( empty( $post['confirm_sensitive'] ) ) {
			bap_redirect_detail( $back, 'error_validation', 'برای ذخیره تغییرات مالیاتی/مالی باید کادر تأیید «از اثر تغییرات مالی آگاهم» را علامت بزنید.' );
		}

		$options_before = array(
			'woocommerce_calc_taxes'                => get_option( 'woocommerce_calc_taxes' ),
			'woocommerce_prices_include_tax'        => get_option( 'woocommerce_prices_include_tax' ),
			'woocommerce_tax_based_on'              => get_option( 'woocommerce_tax_based_on' ),
			'woocommerce_tax_display_shop'          => get_option( 'woocommerce_tax_display_shop' ),
			'woocommerce_tax_display_cart'          => get_option( 'woocommerce_tax_display_cart' ),
			'woocommerce_manage_stock'              => get_option( 'woocommerce_manage_stock' ),
			'woocommerce_hold_stock_minutes'        => get_option( 'woocommerce_hold_stock_minutes' ),
			'woocommerce_notify_low_stock'          => get_option( 'woocommerce_notify_low_stock' ),
			'woocommerce_notify_low_stock_amount'   => get_option( 'woocommerce_notify_low_stock_amount' ),
			'woocommerce_notify_no_stock'           => get_option( 'woocommerce_notify_no_stock' ),
			'woocommerce_notify_no_stock_amount'    => get_option( 'woocommerce_notify_no_stock_amount' ),
			'woocommerce_stock_format'              => get_option( 'woocommerce_stock_format' ),
			'woocommerce_enable_shipping_calc'      => get_option( 'woocommerce_enable_shipping_calc' ),
			'woocommerce_ship_to_countries'         => get_option( 'woocommerce_ship_to_countries' ),
			'woocommerce_shipping_cost_requires_address' => get_option( 'woocommerce_shipping_cost_requires_address' ),
			'woocommerce_default_country'           => get_option( 'woocommerce_default_country' ),
			'woocommerce_default_customer_address'  => get_option( 'woocommerce_default_customer_address' ),
		);

		$yesno = static function ( $value ) {
			return $value ? 'yes' : 'no';
		};

		$map = array(
			'woocommerce_calc_taxes'                => $yesno( ! empty( $post['calc_taxes'] ) ),
			'woocommerce_prices_include_tax'        => $yesno( ! empty( $post['prices_include_tax'] ) ),
			'woocommerce_tax_based_on'              => isset( $post['tax_based_on'] ) && in_array( $post['tax_based_on'], array( 'shipping', 'billing', 'base' ), true ) ? $post['tax_based_on'] : 'base',
			'woocommerce_tax_display_shop'          => isset( $post['tax_display_shop'] ) && in_array( $post['tax_display_shop'], array( 'incl', 'excl' ), true ) ? $post['tax_display_shop'] : 'excl',
			'woocommerce_tax_display_cart'          => isset( $post['tax_display_cart'] ) && in_array( $post['tax_display_cart'], array( 'incl', 'excl' ), true ) ? $post['tax_display_cart'] : 'excl',
			'woocommerce_manage_stock'              => $yesno( ! empty( $post['manage_stock'] ) ),
			'woocommerce_hold_stock_minutes'        => isset( $post['hold_stock_minutes'] ) ? max( 0, (int) bap_normalize_digits( (string) $post['hold_stock_minutes'] ) ) : 60,
			'woocommerce_notify_low_stock'          => $yesno( ! empty( $post['notify_low_stock'] ) ),
			'woocommerce_notify_low_stock_amount'   => isset( $post['notify_low_stock_amount'] ) ? max( 0, (int) bap_normalize_digits( (string) $post['notify_low_stock_amount'] ) ) : 2,
			'woocommerce_notify_no_stock'           => $yesno( ! empty( $post['notify_no_stock'] ) ),
			'woocommerce_notify_no_stock_amount'    => isset( $post['notify_no_stock_amount'] ) ? max( 0, (int) bap_normalize_digits( (string) $post['notify_no_stock_amount'] ) ) : 0,
			'woocommerce_stock_format'              => isset( $post['stock_format'] ) && in_array( $post['stock_format'], array( '', 'no_amount', 'low_amount' ), true ) ? $post['stock_format'] : '',
			'woocommerce_enable_shipping_calc'      => $yesno( ! empty( $post['enable_shipping_calc'] ) ),
			'woocommerce_ship_to_countries'         => isset( $post['ship_to_countries'] ) && in_array( $post['ship_to_countries'], array( '', 'specific', 'disabled' ), true ) ? $post['ship_to_countries'] : '',
			'woocommerce_shipping_cost_requires_address' => $yesno( ! empty( $post['shipping_cost_requires_address'] ) ),
			'woocommerce_default_country'           => isset( $post['default_country'] ) ? sanitize_text_field( (string) $post['default_country'] ) : '',
			'woocommerce_default_customer_address'  => isset( $post['default_customer_address'] ) && in_array( $post['default_customer_address'], array( 'base', 'geolocation', 'geolocation_ajax' ), true ) ? $post['default_customer_address'] : 'base',
		);
		foreach ( $map as $option => $value ) {
			update_option( $option, $value );
		}

		$changed = array();
		foreach ( $map as $option => $value ) {
			if ( (string) $options_before[ $option ] !== (string) $value ) {
				$changed[ $option ] = array( 'before' => $options_before[ $option ], 'after' => $value );
			}
		}

		BAP_Database::log_activity(
			array(
				'action'      => 'settings_update',
				'object_type' => 'settings',
				'object_id'   => 0,
				'title'       => 'تغییر تنظیمات مالیاتی/انبار/ارسال فروشگاه',
				'details'     => array( 'changed' => $changed ),
			)
		);

		bap_redirect_notice( $back, 'settings_saved' );
	}

	/**
	 * Save the plugin's own settings (bap_settings option).
	 *
	 * @return void
	 */
	public static function handle_save_panel() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- dispatcher verified nonce.
		$post = wp_unslash( $_POST );
		$back = bap_url( 'settings', array( 'tab' => 'panel' ) );

		$before = bap_settings();

		$new = array(
			'redirect_enabled'         => ! empty( $post['redirect_enabled'] ) ? 'yes' : 'no',
			'font_source'              => isset( $post['font_source'] ) && in_array( $post['font_source'], array( 'local', 'url' ), true ) ? $post['font_source'] : 'local',
			'font_url'                 => isset( $post['font_url'] ) ? esc_url_raw( trim( (string) $post['font_url'] ) ) : '',
			'jalali_dates'             => ! empty( $post['jalali_dates'] ) ? 'yes' : 'no',
			'low_stock_threshold'      => isset( $post['low_stock_threshold'] ) ? bap_sanitize_amount( $post['low_stock_threshold'] ) : '',
			'notify_new_order'         => ! empty( $post['notify_new_order'] ) ? 'yes' : 'no',
			'notify_stock'             => ! empty( $post['notify_stock'] ) ? 'yes' : 'no',
			'notify_failed_payment'    => ! empty( $post['notify_failed_payment'] ) ? 'yes' : 'no',
			'activity_retention_days'  => isset( $post['activity_retention_days'] ) ? max( 1, (int) bap_normalize_digits( (string) $post['activity_retention_days'] ) ) : 365,
			'notifications_retention'  => isset( $post['notifications_retention'] ) ? max( 1, (int) bap_normalize_digits( (string) $post['notifications_retention'] ) ) : 90,
			'default_per_page'         => isset( $post['default_per_page'] ) ? max( 5, min( 100, (int) bap_normalize_digits( (string) $post['default_per_page'] ) ) ) : 20,
		);

		// Data deletion on uninstall requires an explicit, separate confirmation checkbox.
		$want_delete = ! empty( $post['delete_data_on_uninstall'] );
		$confirm_del = ! empty( $post['confirm_delete_data'] );
		if ( $want_delete && ! $confirm_del ) {
			bap_redirect_detail( $back, 'error_validation', 'برای فعال کردن حذف داده‌های افزونه هنگام حذف، کادر تأیید مربوط به آن را نیز علامت بزنید.' );
		}
		$new['delete_data_on_uninstall'] = ( $want_delete && $confirm_del ) ? 'yes' : 'no';

		if ( 'url' === $new['font_source'] && '' === $new['font_url'] ) {
			bap_redirect_detail( $back, 'error_validation', 'برای منبع فونت «نشانی اینترنتی»، آدرس CSS فونت را وارد کنید.' );
		}
		if ( '' !== $new['low_stock_threshold'] && ! is_numeric( $new['low_stock_threshold'] ) ) {
			$new['low_stock_threshold'] = '';
		}

		update_option( 'bap_settings', $new );

		$changed_keys = array();
		foreach ( $new as $k => $v ) {
			$old = isset( $before[ $k ] ) ? $before[ $k ] : null;
			if ( (string) $old !== (string) $v ) {
				$changed_keys[ $k ] = array( 'before' => $old, 'after' => $v );
			}
		}

		BAP_Database::log_activity(
			array(
				'action'      => 'settings_update',
				'object_type' => 'settings',
				'object_id'   => 0,
				'title'       => 'تغییر تنظیمات پنل باقری',
				'details'     => array( 'changed' => $changed_keys ),
			)
		);

		bap_redirect_notice( $back, 'settings_saved' );
	}

	/** Save the panel's own offline card-transfer gateway settings. */
	public static function handle_card_transfer() {
		$back = bap_url( 'settings', array( 'tab' => 'payments' ) );
		if ( ! self::can_sensitive() || ! bap_wc_active() ) { bap_redirect_detail( $back, 'error_cap', 'دسترسی به تنظیمات پرداخت مجاز نیست.' ); }
		if ( 'POST' !== strtoupper( $_SERVER['REQUEST_METHOD'] ?? '' ) ) { bap_redirect_detail( $back, 'error_validation', 'روش درخواست نامعتبر است.' ); }
		$post = wp_unslash( $_POST ); // Nonce and capability verified by dispatcher.
		if ( empty( $post['confirm_sensitive'] ) ) { bap_redirect_detail( $back, 'error_validation', 'تأیید تغییرات پرداخت الزامی است.' ); }
		$card = isset( $post['card_number'] ) ? trim( bap_normalize_digits( sanitize_text_field( $post['card_number'] ) ) ) : '';
		$card = preg_replace( '/[\s\-]/', '', $card );
		$enabled = ! empty( $post['enabled'] );
		if ( ( '' !== $card && ! preg_match( '/\A[0-9]{16}\z/', $card ) ) || ( $enabled && '' === $card ) ) {
			bap_redirect_detail( $back, 'error_validation', 'شماره کارت مقصد باید ۱۶ رقم باشد؛ برای فعال‌سازی وارد کردن آن الزامی است.' );
		}
		$settings = (array) get_option( 'woocommerce_bap_card_transfer_settings', array() );
		$settings['enabled'] = $enabled ? 'yes' : 'no';
		$settings['card_number'] = $card;
		foreach ( array( 'title', 'card_holder', 'bank_name' ) as $field ) { $settings[ $field ] = isset( $post[ $field ] ) ? sanitize_text_field( $post[ $field ] ) : ''; }
		foreach ( array( 'description', 'instructions' ) as $field ) { $settings[ $field ] = isset( $post[ $field ] ) ? sanitize_textarea_field( $post[ $field ] ) : ''; }
		if ( '' === $settings['title'] ) { $settings['title'] = 'کارت‌به‌کارت'; }
		update_option( 'woocommerce_bap_card_transfer_settings', $settings );
		BAP_Database::log_activity( array( 'action' => 'settings_update', 'object_type' => 'settings', 'title' => 'تغییر تنظیمات کارت‌به‌کارت', 'details' => array( 'enabled' => $settings['enabled'] ) ) );
		bap_redirect_detail( $back, 'settings_saved', 'تنظیمات کارت‌به‌کارت ذخیره شد.' );
	}

	/**
	 * Enable/disable a WooCommerce payment gateway.
	 *
	 * Sensitive: requires the confirmation flag and manage_woocommerce.
	 *
	 * @return void
	 */
	public static function handle_toggle_gateway() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- dispatcher verified nonce.
		$gateway_id = isset( $_REQUEST['gateway'] ) ? sanitize_key( wp_unslash( $_REQUEST['gateway'] ) ) : '';
		$enable     = isset( $_REQUEST['enable'] ) && '1' === (string) $_REQUEST['enable'];
		$confirm    = isset( $_REQUEST['confirm'] ) && '1' === (string) $_REQUEST['confirm'];
		// phpcs:enable
		$back = bap_url( 'settings', array( 'tab' => 'payments' ) );

		if ( ! self::can_sensitive() ) {
			bap_redirect_detail( $back, 'error_cap', 'تغییر وضعیت درگاه پرداخت فقط برای مدیر فروشگاه مجاز است.' );
		}
		if ( ! $confirm ) {
			bap_redirect_detail( $back, 'error_validation', 'تغییر وضعیت درگاه پرداخت نیاز به تأیید دارد.' );
		}

		if ( ! function_exists( 'WC' ) || ! WC() || ! WC()->payment_gateways() ) {
			bap_redirect_detail( $back, 'error_generic', 'ووکامرس در دسترس نیست.' );
		}
		$gateways = WC()->payment_gateways()->payment_gateways();
		if ( ! isset( $gateways[ $gateway_id ] ) ) {
			bap_redirect_detail( $back, 'error_not_found', 'درگاه پرداخت پیدا نشد.' );
		}
		$gateway = $gateways[ $gateway_id ];
		$before  = $gateway->enabled;

		$settings = (array) get_option( $gateway->get_option_key(), array() );
		$settings['enabled'] = $enable ? 'yes' : 'no';
		update_option( $gateway->get_option_key(), $settings );

		BAP_Database::log_activity(
			array(
				'action'      => 'settings_update',
				'object_type' => 'settings',
				'object_id'   => 0,
				'title'       => sprintf( 'تغییر وضعیت درگاه «%s» به %s', $gateway->get_title(), $enable ? 'فعال' : 'غیرفعال' ),
				'details'     => array( 'gateway' => $gateway_id, 'before' => $before, 'after' => $enable ? 'yes' : 'no' ),
			)
		);

		bap_redirect_detail( $back, 'settings_saved', sprintf( 'درگاه «%s» %s شد.', $gateway->get_title(), $enable ? 'فعال' : 'غیرفعال' ) );
	}

	/**
	 * Payment gateway overview rows: status, title, description and admin link.
	 *
	 * @return array[]
	 */
	public static function gateway_rows() {
		$rows = array();
		if ( ! function_exists( 'WC' ) || ! WC() || ! WC()->payment_gateways() ) {
			return $rows;
		}
		$gateways = WC()->payment_gateways()->payment_gateways();
		foreach ( $gateways as $id => $gw ) {
			$rows[] = array(
				'id'          => $id,
				'title'       => $gw->get_method_title() ? $gw->get_method_title() : $gw->get_title(),
				'description' => $gw->get_method_description() ? $gw->get_method_description() : $gw->get_description(),
				'enabled'     => 'yes' === $gw->enabled,
				'needs_setup' => $gw->needs_setup(),
				'settings_url'=> 'bap_card_transfer' === $id ? bap_url( 'settings', array( 'tab' => 'payments' ) ) . '#bap-card-number' : ( method_exists( $gw, 'get_admin_url' ) ? $gw->get_admin_url() : admin_url( 'admin.php?page=wc-settings&tab=checkout&section=' . $id ) ),
				'icon'        => $gw->get_icon(),
			);
		}
		return $rows;
	}
}

BAP_Module_Settings::register();
