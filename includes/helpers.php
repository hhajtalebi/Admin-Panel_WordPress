<?php
/**
 * Global helper functions for Bagheri Admin Panel.
 *
 * All functions are prefixed with `bap_` (the lowercase form of the BAP_ prefix,
 * following WordPress coding standards for function names).
 *
 * @package BagheriAdminPanel
 */

defined( 'ABSPATH' ) || exit;

/**
 * Whether WooCommerce is loaded and usable in this request.
 *
 * The panel boots in a "lite" mode when WooCommerce is absent: store sections
 * (products, orders, customers, inventory, coupons, reports) are skipped and
 * only WordPress-native sections remain (content, media, comments, users,
 * activity log, notifications, plugin settings).
 *
 * @return bool
 */
function bap_wc_active() {
	$active = class_exists( 'WooCommerce' ) && defined( 'WC_VERSION' );
	return (bool) apply_filters( 'bap_wc_active', $active );
}

/**
 * Default plugin settings.
 *
 * @return array
 */
function bap_default_settings() {
	return array(
		'redirect_enabled'         => 'yes',
		'font_source'              => 'local',
		'font_url'                 => '',
		'jalali_dates'             => 'yes',
		'low_stock_threshold'      => '',
		'notify_new_order'         => 'yes',
		'notify_stock'             => 'yes',
		'notify_failed_payment'    => 'yes',
		'activity_retention_days'  => 365,
		'notifications_retention'  => 90,
		'delete_data_on_uninstall' => 'no',
		'default_per_page'         => 20,
	);
}

/**
 * Return all plugin settings merged with defaults.
 *
 * The option is stored as a single autoloaded option, so WordPress' object cache
 * already prevents repeated database queries within a request.
 *
 * @return array
 */
function bap_settings() {
	$saved = get_option( 'bap_settings', array() );
	if ( ! is_array( $saved ) ) {
		$saved = array();
	}
	return array_merge( bap_default_settings(), $saved );
}

/**
 * Get a single plugin setting.
 *
 * @param string $key     Setting key.
 * @param mixed  $default Fallback when key missing.
 * @return mixed
 */
function bap_get_option( $key, $default = null ) {
	if ( 'jalali_dates' === $key ) { return 'yes'; }
	$settings = bap_settings();
	if ( array_key_exists( $key, $settings ) && '' !== $settings[ $key ] && null !== $settings[ $key ] ) {
		return $settings[ $key ];
	}
	return $default;
}

/**
 * Update a single plugin setting and persist.
 *
 * @param string $key   Setting key.
 * @param mixed  $value Value.
 * @return void
 */
function bap_update_option( $key, $value ) {
	$settings         = bap_settings();
	$settings[ $key ] = $value;
	update_option( 'bap_settings', $settings, true );
}

/**
 * Whether the current request is an AJAX/REST/cron/CLI internal request.
 *
 * @return bool
 */
function bap_is_internal_request() {
	if ( ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) || wp_doing_cron() ) {
		return true;
	}
	if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
		return true;
	}
	if ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) {
		return true;
	}
	if ( defined( 'WP_CLI' ) && WP_CLI ) {
		return true;
	}
	if ( isset( $_SERVER['REQUEST_URI'] ) && false !== strpos( (string) $_SERVER['REQUEST_URI'], 'admin-ajax.php' ) ) {
		return true;
	}
	if ( isset( $_SERVER['PHP_SELF'] ) && false !== strpos( (string) $_SERVER['PHP_SELF'], 'admin-post.php' ) ) {
		return true;
	}
	return false;
}

/**
 * Whether WooCommerce HPOS (custom order tables) is the active data store.
 *
 * @return bool
 */
function bap_is_hpos() {
	if ( class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' ) ) {
		return \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
	}
	return 'yes' === get_option( 'woocommerce_custom_orders_table_enabled' );
}

/**
 * Site timezone offset in minutes (e.g. +210 for Tehran).
 *
 * @return int
 */
function bap_tz_offset_minutes() {
	try {
		$tz  = wp_timezone();
		$now = new DateTimeImmutable( 'now', $tz );
		return (int) round( $tz->getOffset( $now ) / 60 );
	} catch ( Exception $e ) {
		return (int) round( (float) get_option( 'gmt_offset', 0 ) * 60 );
	}
}

/**
 * Convert a "Y-m-d" (or "Y-m-d H:i[:s]") local date string to a unix timestamp in the site timezone.
 *
 * @param string $date Local date string.
 * @return int|false Timestamp or false on failure.
 */
function bap_local_to_ts( $date ) {
	$date = trim( (string) $date );
	if ( '' === $date ) {
		return false;
	}
	try {
		$dt = date_create_immutable( $date, wp_timezone() );
		if ( ! $dt ) {
			return false;
		}
		return $dt->getTimestamp();
	} catch ( Exception $e ) {
		return false;
	}
}

/**
 * Normalize Persian/Arabic digits and separators to a Latin numeric string.
 *
 * @param string $value Raw value.
 * @return string
 */
function bap_normalize_digits( $value ) {
	$value = (string) $value;
	$fa    = array( '۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹', '٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩' );
	$en    = array( '0', '1', '2', '3', '4', '5', '6', '7', '8', '9', '0', '1', '2', '3', '4', '5', '6', '7', '8', '9' );
	return str_replace( $fa, $en, $value );
}

/**
 * Parse a user-entered money amount into a clean decimal string ('' when empty/invalid).
 *
 * Accepts Persian digits, thousands separators (comma, Arabic comma, space).
 *
 * @param mixed $value Raw amount.
 * @return string Decimal string (e.g. "125000.50") or empty string.
 */
function bap_sanitize_amount( $value ) {
	if ( is_int( $value ) || is_float( $value ) ) {
		return (string) ( 0 + $value );
	}
	$value = bap_normalize_digits( wp_unslash( (string) $value ) );
	$value = str_replace( array( ',', '،', ' ', ' ', "\xc2\xa0" ), '', $value );
	$value = trim( $value );
	if ( '' === $value ) {
		return '';
	}
	if ( ! preg_match( '/^-?\d+(\.\d+)?$/', $value ) ) {
		return '';
	}
	return $value;
}

/**
 * Validate and normalize a date string to Y-m-d (Gregorian). Returns '' when invalid.
 *
 * @param string $value Raw date.
 * @return string
 */
function bap_sanitize_date( $value ) {
	$value = trim( bap_normalize_digits( (string) $value ) );
	if ( '' === $value ) {
		return '';
	}
	if ( preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m ) ) {
		if ( checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
			return $value;
		}
	}
	if ( preg_match( '/^(\d{4})\/(\d{1,2})\/(\d{1,2})$/', $value, $m ) ) {
		if ( checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
			return sprintf( '%04d-%02d-%02d', $m[1], $m[2], $m[3] );
		}
	}
	$ts = strtotime( $value );
	if ( $ts ) {
		return wp_date( 'Y-m-d', $ts );
	}
	return '';
}

/**
 * Persian-Jalali conversion from Gregorian.
 *
 * @param int $gy Gregorian year.
 * @param int $gm Gregorian month.
 * @param int $gd Gregorian day.
 * @return int[] [jy, jm, jd]
 */
function bap_g2j( $gy, $gm, $gd ) {
	$g_d_m = array( 0, 31, 59, 90, 120, 151, 181, 212, 243, 273, 304, 334 );
	$gy2   = ( $gm > 2 ) ? ( $gy + 1 ) : $gy;
	$days  = 355666 + ( 365 * $gy ) + (int) floor( ( $gy2 + 3 ) / 4 ) - (int) floor( ( $gy2 + 99 ) / 100 ) + (int) floor( ( $gy2 + 399 ) / 400 ) + $gd + $g_d_m[ $gm - 1 ];
	$jy    = -1595 + ( 33 * (int) floor( $days / 12053 ) );
	$days %= 12053;
	$jy   += 4 * (int) floor( $days / 1461 );
	$days %= 1461;
	if ( $days > 365 ) {
		$jy  += (int) floor( ( $days - 1 ) / 365 );
		$days = ( $days - 1 ) % 365;
	}
	if ( $days < 186 ) {
		$jm = 1 + (int) floor( $days / 31 );
		$jd = 1 + ( $days % 31 );
	} else {
		$jm = 7 + (int) floor( ( $days - 186 ) / 30 );
		$jd = 1 + ( ( $days - 186 ) % 30 );
	}
	return array( $jy, $jm, $jd );
}

/**
 * Persian month names.
 *
 * @return array
 */
function bap_jalali_months() {
	return array( 1 => 'فروردین', 'اردیبهشت', 'خرداد', 'تیر', 'مرداد', 'شهریور', 'مهر', 'آبان', 'آذر', 'دی', 'بهمن', 'اسفند' );
}

/**
 * Convert Latin digits in a string to Persian digits.
 *
 * @param string $text Text.
 * @return string
 */
function bap_fa_digits( $text ) {
	return str_replace( array( '0', '1', '2', '3', '4', '5', '6', '7', '8', '9' ), array( '۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹' ), (string) $text );
}

/**
 * Format a timestamp/date for display in the panel (Jalali by default, Gregorian if disabled).
 *
 * @param int|string|DateTimeInterface|null $value    Timestamp, WC_DateTime, or date string (site timezone when string).
 * @param bool                              $with_time Include time part.
 * @return string
 */
function bap_format_date( $value, $with_time = false ) {
	if ( null === $value || '' === $value ) {
		return '—';
	}
	if ( $value instanceof DateTimeInterface ) {
		$ts = $value->getTimestamp();
	} elseif ( is_numeric( $value ) ) {
		$ts = (int) $value;
	} else {
		$ts = bap_local_to_ts( (string) $value );
		if ( false === $ts ) {
			return (string) $value;
		}
	}

	// Convert to site timezone for display.
	try {
		$dt = ( new DateTimeImmutable( '@' . $ts ) )->setTimezone( wp_timezone() );
	} catch ( Exception $e ) {
		return '—';
	}

	if ( 'yes' === bap_get_option( 'jalali_dates', 'yes' ) ) {
		list( $jy, $jm, $jd ) = bap_g2j( (int) $dt->format( 'Y' ), (int) $dt->format( 'n' ), (int) $dt->format( 'j' ) );
		$months               = bap_jalali_months();
		$out                  = bap_fa_digits( $jd . ' ' . $months[ $jm ] . ' ' . $jy );
		if ( $with_time ) {
			$out .= '، ' . bap_fa_digits( $dt->format( 'H:i' ) );
		}
		return $out;
	}

	$format = get_option( 'date_format' ) ? get_option( 'date_format' ) : 'Y-m-d';
	if ( $with_time ) {
		$format .= ' ' . ( get_option( 'time_format' ) ? get_option( 'time_format' ) : 'H:i' );
	}
	return wp_date( $format, $ts );
}

/**
 * Short date for axis labels: "۱۴ آذر" style.
 *
 * @param string $ymd Local date Y-m-d.
 * @return string
 */
function bap_format_short_date( $ymd ) {
	if ( 'yes' === bap_get_option( 'jalali_dates', 'yes' ) ) {
		$parts = explode( '-', $ymd );
		if ( 3 === count( $parts ) ) {
			list( $jy, $jm, $jd ) = bap_g2j( (int) $parts[0], (int) $parts[1], (int) $parts[2] );
			$months               = bap_jalali_months();
			return bap_fa_digits( $jd . ' ' . mb_substr( $months[ $jm ], 0, 4 ) );
		}
	}
	return $ymd;
}

/**
 * Format a money amount using WooCommerce currency settings.
 *
 * @param float|string $amount  Amount.
 * @param array        $args    Optional wc_price args.
 * @return string HTML
 */
function bap_price( $amount, $args = array() ) {
	if ( function_exists( 'wc_price' ) ) {
		return wc_price( (float) $amount, $args );
	}
	return number_format_i18n( (float) $amount, 0 );
}

/**
 * Plain-text price (no HTML), suitable for attributes, exports and titles.
 *
 * @param float|string $amount Amount.
 * @return string
 */
function bap_price_plain( $amount ) {
	$html = bap_price( $amount );
	$text = html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' );
	return trim( preg_replace( '/\s+/u', ' ', str_replace( "\xc2\xa0", ' ', $text ) ) );
}

/**
 * WooCommerce order statuses translated to Persian, keyed by slug without the wc- prefix.
 *
 * @return array
 */
function bap_order_status_labels() {
	$labels = array(
		'pending'        => 'در انتظار پرداخت',
		'processing'     => 'در حال انجام',
		'on-hold'        => 'در انتظار بررسی',
		'completed'      => 'تکمیل‌شده',
		'cancelled'      => 'لغوشده',
		'refunded'       => 'مستردشده',
		'failed'         => 'ناموفق',
		'checkout-draft' => 'پیش‌نویس',
	);
	/**
	 * Filter Persian labels for WooCommerce order statuses.
	 *
	 * @param array $labels Status slug (without wc-) => label.
	 */
	return apply_filters( 'bap_order_status_labels', $labels );
}

/**
 * Persian label for an order status (accepts 'wc-processing' or 'processing').
 *
 * @param string $status Status slug.
 * @return string
 */
function bap_order_status_label( $status ) {
	$slug   = preg_replace( '/^wc-/', '', (string) $status );
	$labels = bap_order_status_labels();
	if ( isset( $labels[ $slug ] ) ) {
		return $labels[ $slug ];
	}
	if ( function_exists( 'wc_get_order_status_name' ) ) {
		$name = wc_get_order_status_name( $slug );
		if ( $name ) {
			return $name;
		}
	}
	return $slug;
}

/**
 * All known order statuses as slug => label (with wc- prefix in keys).
 *
 * @return array
 */
function bap_order_status_choices() {
	$out = array();
	foreach ( bap_order_status_labels() as $slug => $label ) {
		$out[ 'wc-' . $slug ] = $label;
	}
	return $out;
}

/**
 * Statuses counted as successful (paid) sales.
 *
 * @return string[] Slugs without wc- prefix.
 */
function bap_paid_statuses() {
	return array( 'processing', 'completed' );
}

/**
 * Statuses excluded from sales metrics explicitly (cancelled, failed, refunded, pending, on-hold are not "successful").
 *
 * @return string[]
 */
function bap_non_sales_statuses() {
	return array( 'pending', 'on-hold', 'cancelled', 'failed', 'refunded', 'checkout-draft' );
}

/**
 * Color tone for an order status badge.
 *
 * @param string $status Status slug.
 * @return string
 */
function bap_order_status_tone( $status ) {
	$slug = preg_replace( '/^wc-/', '', (string) $status );
	$map  = array(
		'pending'    => 'warning',
		'processing' => 'info',
		'on-hold'    => 'neutral',
		'completed'  => 'success',
		'cancelled'  => 'danger',
		'refunded'   => 'neutral',
		'failed'     => 'danger',
	);
	return isset( $map[ $slug ] ) ? $map[ $slug ] : 'neutral';
}

/**
 * Customer display name for an order.
 *
 * @param WC_Order $order Order.
 * @return string
 */
function bap_order_customer_name( $order ) {
	$name = trim( $order->get_formatted_billing_full_name() );
	if ( '' === $name ) {
		$name = trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() );
	}
	if ( '' === $name ) {
		$user_id = $order->get_customer_id();
		if ( $user_id ) {
			$user = get_userdata( $user_id );
			if ( $user ) {
				$name = $user->display_name;
			}
		}
	}
	if ( '' === $name ) {
		$name = __( 'مهمان', 'bagheri-admin-panel' );
	}
	return $name;
}

/**
 * Human payment status label for an order.
 *
 * @param WC_Order $order Order.
 * @return array{label:string,tone:string}
 */
function bap_order_payment_state( $order ) {
	if ( $order->is_paid() ) {
		return array( 'label' => 'پرداخت‌شده', 'tone' => 'success' );
	}
	$status = $order->get_status();
	if ( in_array( $status, array( 'pending', 'checkout-draft' ), true ) ) {
		return array( 'label' => 'پرداخت‌نشده', 'tone' => 'warning' );
	}
	if ( in_array( $status, array( 'failed', 'cancelled' ), true ) ) {
		return array( 'label' => 'ناموفق', 'tone' => 'danger' );
	}
	if ( 'refunded' === $status ) {
		return array( 'label' => 'مسترد‌شده', 'tone' => 'neutral' );
	}
	return array( 'label' => 'در انتظار تأیید', 'tone' => 'neutral' );
}

/**
 * Parse a range preset or custom dates from the request into local datetime bounds.
 *
 * Supported presets: today, yesterday, 7days, 30days, this_month, last_month, custom, all.
 *
 * @param string $preset Preset key.
 * @param string $from   Custom from date (Y-m-d).
 * @param string $to     Custom to date (Y-m-d).
 * @return array{from:string,to:string,preset:string,label:string,from_ts:int,to_ts:int}
 */
function bap_resolve_range( $preset, $from = '', $to = '' ) {
	$preset = (string) $preset;
	$now    = new DateTimeImmutable( 'now', wp_timezone() );
	$today  = $now->format( 'Y-m-d' );

	$valid = array( 'today', 'yesterday', '7days', '30days', 'this_month', 'last_month', 'custom', 'all' );
	if ( ! in_array( $preset, $valid, true ) ) {
		$preset = '7days';
	}

	$labels = array(
		'today'      => 'امروز',
		'yesterday'  => 'دیروز',
		'7days'      => '۷ روز گذشته',
		'30days'     => '۳۰ روز گذشته',
		'this_month' => 'ماه جاری',
		'last_month' => 'ماه گذشته',
		'custom'     => 'بازه دلخواه',
		'all'        => 'همه زمان‌ها',
	);

	switch ( $preset ) {
		case 'today':
			$start = $today;
			$end   = $today;
			break;
		case 'yesterday':
			$start = $now->modify( '-1 day' )->format( 'Y-m-d' );
			$end   = $start;
			break;
		case '30days':
			$start = $now->modify( '-29 days' )->format( 'Y-m-d' );
			$end   = $today;
			break;
		case 'this_month':
			$start = $now->format( 'Y-m-01' );
			$end   = $today;
			break;
		case 'last_month':
			$first = $now->modify( 'first day of last month' );
			$start = $first->format( 'Y-m-d' );
			$end   = $first->format( 'Y-m-t' );
			break;
		case 'custom':
			$c_start = bap_sanitize_date( $from );
			$c_end   = bap_sanitize_date( $to );
			if ( ! $c_start && ! $c_end ) {
				// No usable custom dates: fall back to 7 days.
				$preset = '7days';
				$start  = $now->modify( '-6 days' )->format( 'Y-m-d' );
				$end    = $today;
			} else {
				$start = $c_start ? $c_start : $c_end;
				$end   = $c_end ? $c_end : $c_start;
				if ( $start > $end ) {
					$tmp   = $start;
					$start = $end;
					$end   = $tmp;
				}
			}
			break;
		case 'all':
			$start = '';
			$end   = '';
			break;
		case '7days':
		default:
			$preset = '7days';
			$start  = $now->modify( '-6 days' )->format( 'Y-m-d' );
			$end    = $today;
			break;
	}

	$from_ts = $start ? bap_local_to_ts( $start . ' 00:00:00' ) : 0;
	$to_ts   = $end ? bap_local_to_ts( $end . ' 23:59:59' ) : (int) $now->getTimestamp();

	return array(
		'from'    => $start,
		'to'      => $end,
		'preset'  => $preset,
		'label'   => $labels[ $preset ],
		'from_ts' => (int) $from_ts,
		'to_ts'   => (int) $to_ts,
	);
}

/**
 * Read the range params from the current query string.
 *
 * @param string $default_preset Default preset when none provided.
 * @return array See bap_resolve_range().
 */
function bap_request_range( $default_preset = '7days' ) {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only filter params.
	$preset = isset( $_GET['range'] ) ? sanitize_key( wp_unslash( $_GET['range'] ) ) : $default_preset;
	$from   = isset( $_GET['from'] ) ? sanitize_text_field( wp_unslash( $_GET['from'] ) ) : '';
	$to     = isset( $_GET['to'] ) ? sanitize_text_field( wp_unslash( $_GET['to'] ) ) : '';
	// phpcs:enable
	return bap_resolve_range( $preset, $from, $to );
}

/**
 * Build a panel URL for a given page key.
 *
 * @param string $page Page key (see map below).
 * @param array  $args Optional query args.
 * @return string
 */
function bap_url( $page = 'dashboard', $args = array() ) {
	$map = array(
		'dashboard'    => 'bagheri-panel',
		'products'     => 'bagheri-products',
		'product-edit' => 'bagheri-product-edit',
		'categories'   => 'bagheri-categories',
		'orders'       => 'bagheri-orders',
		'order'        => 'bagheri-order',
		'customers'    => 'bagheri-customers',
		'customer'     => 'bagheri-customer',
		'inventory'    => 'bagheri-inventory',
		'coupons'      => 'bagheri-coupons',
		'coupon-edit'  => 'bagheri-coupon-edit',
		'reports'      => 'bagheri-reports',
		'content'      => 'bagheri-content',
		'content-edit' => 'bagheri-content-edit',
		'comments'     => 'bagheri-comments',
		'media'        => 'bagheri-media',
		'settings'     => 'bagheri-settings',
		'users'        => 'bagheri-users',
		'activity'     => 'bagheri-activity',
		'notifications'=> 'bagheri-notifications',
	);
	$slug = isset( $map[ $page ] ) ? $map[ $page ] : $page;
	$url  = admin_url( 'admin.php?page=' . $slug );
	if ( ! empty( $args ) ) {
		$url = add_query_arg( $args, $url );
	}
	return $url;
}

/**
 * Flash notice messages dictionary (code => [type, message]).
 *
 * @return array
 */
function bap_notice_codes() {
	return apply_filters(
		'bap_notice_codes',
		array(
			'product_saved'      => array( 'success', 'محصول با موفقیت ذخیره شد.' ),
			'product_trashed'    => array( 'success', 'محصول به زباله‌دان منتقل شد.' ),
			'product_deleted'    => array( 'success', 'محصول برای همیشه حذف شد.' ),
			'product_restored'   => array( 'success', 'محصول بازیابی شد.' ),
			'product_published'  => array( 'success', 'وضعیت انتشار محصول به‌روزرسانی شد.' ),
			'product_duplicated' => array( 'success', 'نسخه جدید محصول ساخته شد.' ),
			'products_bulk_done' => array( 'success', 'عملیات گروهی روی محصولات انجام شد.' ),
			'category_saved'     => array( 'success', 'دسته‌بندی ذخیره شد.' ),
			'category_deleted'   => array( 'success', 'دسته‌بندی حذف شد.' ),
			'order_updated'      => array( 'success', 'سفارش به‌روزرسانی شد.' ),
			'note_added'         => array( 'success', 'یادداشت سفارش ثبت شد.' ),
			'order_item_added'   => array( 'success', 'محصول به سفارش اضافه شد.' ),
			'order_item_removed' => array( 'success', 'محصول از سفارش حذف شد.' ),
			'order_email_sent'   => array( 'success', 'اعلان سفارش مجدداً برای مشتری ارسال شد.' ),
			'customer_saved'     => array( 'success', 'اطلاعات مشتری ذخیره شد.' ),
			'customer_created'   => array( 'success', 'مشتری جدید ایجاد شد.' ),
			'customer_deleted'   => array( 'success', 'مشتری حذف شد.' ),
			'coupon_saved'       => array( 'success', 'کوپن ذخیره شد.' ),
			'coupon_deleted'     => array( 'success', 'کوپن حذف شد.' ),
			'stock_updated'      => array( 'success', 'موجودی به‌روزرسانی شد.' ),
			'settings_saved'     => array( 'success', 'تنظیمات ذخیره شد.' ),
			'content_saved'      => array( 'success', 'محتوا ذخیره شد.' ),
			'content_deleted'    => array( 'success', 'محتوا حذف شد.' ),
			'comment_updated'    => array( 'success', 'وضعیت دیدگاه تغییر کرد.' ),
			'media_uploaded'     => array( 'success', 'فایل با موفقیت بارگذاری شد.' ),
			'media_deleted'      => array( 'success', 'فایل حذف شد.' ),
			'user_saved'         => array( 'success', 'تغییرات کاربر ذخیره شد.' ),
			'caps_saved'         => array( 'success', 'دسترسی‌های نقش ذخیره شد.' ),
			'notifications_clear' => array( 'success', 'اعلان‌ها خوانده‌شده علامت زده شدند.' ),
			'error_generic'      => array( 'error', 'خطایی رخ داد. لطفاً دوباره تلاش کنید.' ),
			'error_cap'          => array( 'error', 'شما مجوز انجام این عملیات را ندارید.' ),
			'error_validation'   => array( 'error', 'اطلاعات واردشده معتبر نیست. لطفاً ورودی‌ها را بررسی کنید.' ),
			'error_not_found'    => array( 'error', 'مورد درخواستی پیدا نشد.' ),
			'error_nonce'        => array( 'error', 'نشست شما منقضی شده است. صفحه را تازه کنید و دوباره تلاش کنید.' ),
		)
	);
}

/**
 * Redirect to a panel URL with a flash notice code.
 *
 * @param string $url  Target URL.
 * @param string $code Notice code.
 * @return void
 */
function bap_redirect_notice( $url, $code ) {
	$url = add_query_arg( 'bap_notice', sanitize_key( $code ), $url );
	wp_safe_redirect( $url );
	exit;
}

/**
 * Look up a flash notice by code.
 *
 * @param string $code Notice code.
 * @return array{0:string,1:string}|null [type, message]
 */
function bap_get_notice( $code ) {
	$codes = bap_notice_codes();
	$code  = sanitize_key( $code );
	return isset( $codes[ $code ] ) ? $codes[ $code ] : null;
}

/**
 * Current request URL inside wp-admin (for redirects back to list pages).
 *
 * @return string
 */
function bap_current_admin_url() {
	$uri = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '';
	return admin_url( preg_replace( '#^/wp-admin/#', '', (string) $uri ) );
}

/**
 * Whether the WooCommerce low stock threshold for a product (global fallback included).
 *
 * @param WC_Product|null $product Product.
 * @return float
 */
function bap_low_stock_threshold( $product = null ) {
	$global = get_option( 'woocommerce_notify_low_stock_amount', 2 );
	$setting = bap_get_option( 'low_stock_threshold', '' );
	if ( '' !== $setting && is_numeric( $setting ) ) {
		$global = $setting;
	}
	$global = (float) $global;
	if ( $product ) {
		$own = $product->get_low_stock_amount( 'edit' );
		if ( '' !== $own && null !== $own && false !== $own ) {
			return (float) $own;
		}
	}
	return $global;
}

/**
 * Product stock state for badges: instock, lowstock, outofstock, onbackorder, none (not managed).
 *
 * @param WC_Product $product Product.
 * @return array{key:string,label:string,tone:string}
 */
function bap_product_stock_state( $product ) {
	if ( ! $product ) {
		return array( 'key' => 'none', 'label' => '—', 'tone' => 'neutral' );
	}
	if ( $product->is_type( 'variable' ) ) {
		$status = $product->get_stock_status();
		if ( 'outofstock' === $status ) {
			return array( 'key' => 'outofstock', 'label' => 'ناموجود', 'tone' => 'danger' );
		}
		if ( 'onbackorder' === $status ) {
			return array( 'key' => 'onbackorder', 'label' => 'پیش‌سفارش', 'tone' => 'info' );
		}
		return array( 'key' => 'instock', 'label' => 'موجود', 'tone' => 'success' );
	}
	if ( 'outofstock' === $product->get_stock_status() ) {
		return array( 'key' => 'outofstock', 'label' => 'ناموجود', 'tone' => 'danger' );
	}
	if ( 'onbackorder' === $product->get_stock_status() ) {
		return array( 'key' => 'onbackorder', 'label' => 'پیش‌سفارش', 'tone' => 'info' );
	}
	if ( $product->managing_stock() && null !== $product->get_stock_quantity() ) {
		$qty = (float) $product->get_stock_quantity();
		if ( $qty <= 0 ) {
			return array( 'key' => 'outofstock', 'label' => 'ناموجود', 'tone' => 'danger' );
		}
		if ( $qty <= bap_low_stock_threshold( $product ) ) {
			return array( 'key' => 'lowstock', 'label' => 'کم‌موجودی', 'tone' => 'warning' );
		}
		return array( 'key' => 'instock', 'label' => 'موجود', 'tone' => 'success' );
	}
	return array( 'key' => 'instock', 'label' => 'موجود', 'tone' => 'success' );
}

/**
 * Pagination page number from the request.
 *
 * @param string $key Query key.
 * @return int
 */
function bap_paged( $key = 'paged' ) {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$page = isset( $_GET[ $key ] ) ? absint( wp_unslash( $_GET[ $key ] ) ) : 1;
	return $page > 0 ? $page : 1;
}

/**
 * Per page value from request with bounds.
 *
 * @param int $default Default.
 * @param int $max     Max.
 * @return int
 */
function bap_per_page( $default = 20, $max = 100 ) {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$per = isset( $_GET['per_page'] ) ? absint( wp_unslash( $_GET['per_page'] ) ) : (int) bap_get_option( 'default_per_page', $default );
	if ( $per < 1 ) {
		$per = $default;
	}
	return min( $per, $max );
}

/**
 * Trim text to a maximum length with ellipsis.
 *
 * @param string $text   Text.
 * @param int    $length Length.
 * @return string
 */
function bap_trim( $text, $length = 60 ) {
	$text = wp_strip_all_tags( (string) $text );
	$text = trim( preg_replace( '/\s+/u', ' ', $text ) );
	if ( mb_strlen( $text ) > $length ) {
		$text = mb_substr( $text, 0, $length - 1 ) . '…';
	}
	return $text;
}

/**
 * Human readable file size.
 *
 * @param int $bytes Bytes.
 * @return string
 */
function bap_format_bytes( $bytes ) {
	$bytes = (float) $bytes;
	$units = array( 'بایت', 'کیلوبایت', 'مگابایت', 'گیگابایت' );
	$i     = 0;
	while ( $bytes >= 1024 && $i < count( $units ) - 1 ) {
		$bytes /= 1024;
		$i++;
	}
	return bap_fa_digits( number_format_i18n( $bytes, $i ? 1 : 0 ) ) . ' ' . $units[ $i ];
}

/**
 * Normalize an Iranian mobile number to 09xxxxxxxxx when possible.
 *
 * @param string $phone Raw phone.
 * @return string
 */
function bap_normalize_phone( $phone ) {
	$phone = preg_replace( '/[^0-9+]/', '', bap_normalize_digits( (string) $phone ) );
	if ( 0 === strpos( $phone, '+98' ) ) {
		$phone = '0' . substr( $phone, 3 );
	} elseif ( 0 === strpos( $phone, '0098' ) ) {
		$phone = '0' . substr( $phone, 4 );
	} elseif ( 0 === strpos( $phone, '98' ) && strlen( $phone ) === 12 ) {
		$phone = '0' . substr( $phone, 2 );
	} elseif ( 0 === strpos( $phone, '9' ) && strlen( $phone ) === 10 ) {
		$phone = '0' . $phone;
	}
	return $phone;
}

/**
 * Inline SVG icon markup from the plugin's icon set (24px stroke, Lucide-style paths, MIT-licensed geometry, bundled).
 *
 * @param string $name  Icon name.
 * @param int    $size  Pixel size.
 * @param string $class Extra class.
 * @return string SVG HTML.
 */
function bap_icon( $name, $size = 20, $class = '' ) {
	$icons = bap_icon_paths();
	$path  = isset( $icons[ $name ] ) ? $icons[ $name ] : $icons['circle'];
	$cls   = trim( 'bap-icon ' . $class );
	return '<svg class="' . esc_attr( $cls ) . '" width="' . (int) $size . '" height="' . (int) $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $path . '</svg>';
}

/**
 * Icon path definitions. Geometry is original hand-drawn for this plugin.
 *
 * @return array<string,string>
 */
function bap_icon_paths() {
	return array(
		'dashboard'   => '<rect x="3" y="3" width="7.5" height="9" rx="1.5"/><rect x="13.5" y="3" width="7.5" height="5.5" rx="1.5"/><rect x="13.5" y="11.5" width="7.5" height="9.5" rx="1.5"/><rect x="3" y="15" width="7.5" height="6" rx="1.5"/>',
		'orders'      => '<path d="M6 2.5h12a1 1 0 0 1 1 1v17l-2.6-1.6-2.4 1.6-2.4-1.6L9.2 20.5 6.8 18.9 4 20.2V3.5a1 1 0 0 1 1-1z"/><path d="M8.5 8h7M8.5 12h7M8.5 16h4"/>',
		'products'    => '<path d="M21 8.2 12 3 3 8.2v7.6L12 21l9-5.2z"/><path d="M3.3 8.3 12 13.3l8.7-5"/><path d="M12 13.3V21"/>',
		'category'    => '<path d="M3.5 7.5V5a1.5 1.5 0 0 1 1.5-1.5h4L11 6h8a1.5 1.5 0 0 1 1.5 1.5v10A1.5 1.5 0 0 1 19 19H5a1.5 1.5 0 0 1-1.5-1.5z"/>',
		'customers'   => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c.6-3.4 3.2-5.5 6.5-5.5s5.9 2.1 6.5 5.5"/><path d="M16 4.7a3.4 3.4 0 0 1 0 6.6"/><path d="M18.4 14.9c1.7.8 2.8 2.4 3.1 4.6"/>',
		'inventory'   => '<path d="M3 9.5 12 4l9 5.5V19a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1z"/><path d="M7 12.5h10M7 16h6"/><path d="M12 4v5.5"/>',
		'coupons'     => '<path d="M3 8.5V6a1 1 0 0 1 1-1h16a1 1 0 0 1 1 1v2.5a2.5 2.5 0 0 0 0 5V19a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1v-5.5a2.5 2.5 0 0 0 0-5z"/><path d="M14 7.5v2M14 11v2M14 14.5v2"/>',
		'reports'     => '<path d="M4 20V4"/><path d="M4 20h16"/><path d="M7.5 16v-5M12 16V8M16.5 16v-3"/>',
		'content'     => '<path d="M6 3h9l4 4v13a1 1 0 0 1-1 1H6a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1z"/><path d="M14.5 3v4.5H19"/><path d="M8.5 12h7M8.5 16h7M8.5 8.5H11"/>',
		'comments'    => '<path d="M20.5 11.5c0 4-3.8 7-8.5 7-1 0-2-.1-2.9-.4L4.5 20l1.2-3.6C4.4 15.1 3.5 13.4 3.5 11.5c0-4 3.8-7 8.5-7s8.5 3 8.5 7z"/><path d="M8 10.5h.01M12 10.5h.01M16 10.5h.01"/>',
		'media'       => '<rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="8.5" cy="9.5" r="1.7"/><path d="m21 15-4.5-4.5L7 20"/>',
		'settings'    => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .34 1.87l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.7 1.7 0 0 0-1.87-.34 1.7 1.7 0 0 0-1 1.55V21a2 2 0 1 1-4 0v-.09a1.7 1.7 0 0 0-1.1-1.55 1.7 1.7 0 0 0-1.87.34l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06A1.7 1.7 0 0 0 4.6 15a1.7 1.7 0 0 0-1.55-1H3a2 2 0 1 1 0-4h.09A1.7 1.7 0 0 0 4.6 8.9a1.7 1.7 0 0 0-.34-1.87l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06A1.7 1.7 0 0 0 9 4.6a1.7 1.7 0 0 0 1-1.55V3a2 2 0 1 1 4 0v.09a1.7 1.7 0 0 0 1 1.55 1.7 1.7 0 0 0 1.87-.34l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06A1.7 1.7 0 0 0 19.4 9c.14.37.4.68.74.9.24.15.52.23.8.23H21a2 2 0 1 1 0 4h-.09a1.7 1.7 0 0 0-1.51 1z"/>',
		'users'       => '<circle cx="12" cy="8" r="3.5"/><path d="M5 20c.7-3.3 3.5-5.5 7-5.5s6.3 2.2 7 5.5"/><path d="M18.5 3.5 21 6l-2.5 2.5"/><path d="M21 6h-4"/>',
		'activity'    => '<path d="M3 12h4l2.5-7 5 14 2.5-7h4"/>',
		'bell'        => '<path d="M18 9a6 6 0 1 0-12 0c0 6-2.5 7-2.5 7h17S18 15 18 9z"/><path d="M10 20a2.2 2.2 0 0 0 4 0"/>',
		'search'      => '<circle cx="11" cy="11" r="7"/><path d="m20.5 20.5-4.6-4.6"/>',
		'plus'        => '<path d="M12 5v14M5 12h14"/>',
		'edit'        => '<path d="M4 20h4l10.5-10.5a2.1 2.1 0 0 0-3-3L5 17z"/><path d="m13.5 7.5 3 3"/>',
		'trash'       => '<path d="M4 7h16"/><path d="M9 7V4.5h6V7"/><path d="M6.5 7 7.4 20a1 1 0 0 0 1 .9h7.2a1 1 0 0 0 1-.9L17.5 7"/><path d="M10 11v6M14 11v6"/>',
		'eye'         => '<path d="M2.5 12S6 5.5 12 5.5 21.5 12 21.5 12 18 18.5 12 18.5 2.5 12 2.5 12z"/><circle cx="12" cy="12" r="3"/>',
		'print'       => '<path d="M6.5 8V3.5h11V8"/><rect x="3" y="8" width="18" height="9" rx="1.5"/><path d="M6.5 14h11v6.5h-11z"/>',
		'copy'        => '<rect x="8.5" y="8.5" width="12" height="12" rx="1.8"/><path d="M15.5 5.5v-1a1 1 0 0 0-1-1h-10a1 1 0 0 0-1 1v10a1 1 0 0 0 1 1h1"/>',
		'menu'        => '<path d="M4 6.5h16M4 12h16M4 17.5h16"/>',
		'close'       => '<path d="M6 6l12 12M18 6 6 18"/>',
		'chevron-down'=> '<path d="m6.5 9.5 5.5 5.5 5.5-5.5"/>',
		'chevron-left'=> '<path d="m14.5 6.5-5.5 5.5 5.5 5.5"/>',
		'chevron-right'=> '<path d="m9.5 6.5 5.5 5.5-5.5 5.5"/>',
		'external'    => '<path d="M14 4h6v6"/><path d="M20 4 11 13"/><path d="M9.5 5.5H6a1.5 1.5 0 0 0-1.5 1.5v11A1.5 1.5 0 0 0 6 19.5h11a1.5 1.5 0 0 0 1.5-1.5v-3.5"/>',
		'logout'      => '<path d="M9.5 20.5H5.5a1.5 1.5 0 0 1-1.5-1.5V5a1.5 1.5 0 0 1 1.5-1.5h4"/><path d="M15 16.5 19.5 12 15 7.5"/><path d="M19.5 12h-11"/>',
		'user'        => '<circle cx="12" cy="8" r="4"/><path d="M4.5 20.5c.8-3.8 3.8-6 7.5-6s6.7 2.2 7.5 6"/>',
		'filter'      => '<path d="M4 5.5h16l-6 7.5v5.5l-4 1.5V13z"/>',
		'download'    => '<path d="M12 3.5v11"/><path d="m7.5 10.5 4.5 4.5 4.5-4.5"/><path d="M4 17v2a1.5 1.5 0 0 0 1.5 1.5h13A1.5 1.5 0 0 0 20 19v-2"/>',
		'refresh'     => '<path d="M20 5.5v4.5h-4.5"/><path d="M4 18.5V14h4.5"/><path d="M5.3 9.2A7.5 7.5 0 0 1 19.5 10"/><path d="M18.7 14.8A7.5 7.5 0 0 1 4.5 14"/>',
		'check'       => '<path d="m4.5 12.5 4.5 4.5L19.5 6.5"/>',
		'warning'     => '<path d="M12 3.5 21.5 20h-19z"/><path d="M12 10v4.5M12 17.4v.1"/>',
		'info'        => '<circle cx="12" cy="12" r="8.5"/><path d="M12 11v5M12 7.8v.1"/>',
		'link'        => '<path d="M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1"/><path d="M14 10a4 4 0 0 0-5.7 0l-3 3a4 4 0 0 0 5.7 5.7l1-1"/>',
		'card'        => '<rect x="3" y="5.5" width="18" height="13" rx="2"/><path d="M3 10h18"/><path d="M7 15h4"/>',
		'truck'       => '<path d="M3 6h11v10H3z"/><path d="M14 9.5h3.6l3.4 3.5V16h-7z"/><circle cx="7" cy="17.5" r="1.8"/><circle cx="17" cy="17.5" r="1.8"/>',
		'box'         => '<path d="M4 7.5 12 3l8 4.5v9L12 21l-8-4.5z"/><path d="M4 7.5 12 12l8-4.5M12 12v9"/>',
		'upload'      => '<path d="M12 16.5v-12"/><path d="M7.5 8.5 12 4l4.5 4.5"/><path d="M4 17v2a1.5 1.5 0 0 0 1.5 1.5h13A1.5 1.5 0 0 0 20 19v-2"/>',
		'image'       => '<rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="8.5" cy="9.5" r="1.7"/><path d="m21 15-4.5-4.5L7 20"/>',
		'circle'      => '<circle cx="12" cy="12" r="8.5"/>',
		'shop'        => '<path d="M3.5 9 5 4h14l1.5 5"/><path d="M3.5 9a2.7 2.7 0 0 0 5.5 0 2.7 2.7 0 0 0 5.4 0 2.7 2.7 0 0 0 5.5 0"/><path d="M5 11.5V20h14v-8.5"/><path d="M9.5 20v-5h5v5"/>',
		'sort'        => '<path d="M8 5v14M8 19l-3-3M8 5l3 3"/><path d="M16 19V5M16 5l3 3M16 19l-3-3"/>',
		'mail'        => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3.5 7 8.5 6 8.5-6"/>',
		'phone'       => '<path d="M6.5 3.5h3l1.5 4-2 1.5a12 12 0 0 0 6 6l1.5-2 4 1.5v3a2 2 0 0 1-2.2 2C10.3 19 5 13.7 4.5 5.7a2 2 0 0 1 2-2.2z"/>',
		'history'     => '<path d="M4 12a8 8 0 1 0 2.3-5.6L4 8.5"/><path d="M4 4.5v4h4"/><path d="M12 8v4.5l3 1.8"/>',
		'undo'        => '<path d="M9 14 4.5 9.5 9 5"/><path d="M4.5 9.5H14a5.5 5.5 0 0 1 0 11h-3"/>',
		'star'        => '<path d="m12 3.5 2.6 5.4 5.9.8-4.3 4.2 1 5.9-5.2-2.8-5.2 2.8 1-5.9L3.5 9.7l5.9-.8z"/>',
		'trending'    => '<path d="m3.5 17 6-6 4 4 7-7.5"/><path d="M15 7.5h5.5V13"/>',
	);
}

/**
 * Build a nonce-protected admin-post URL.
 *
 * @param string $action Action name (without bap_ prefix handling; e.g. "bap_product_save").
 * @param array  $args   Extra query args.
 * @return string
 */
function bap_admin_post_url( $action, $args = array() ) {
	$args['action'] = $action;
	return add_query_arg( $args, admin_url( 'admin-post.php' ) );
}


/**
 * Build an admin-post URL for the panel dispatcher (GET-style action link).
 *
 * @param string $do   Handler key.
 * @param array  $args Extra query args.
 * @return string
 */
function bap_action_url( $do, $args = array() ) {
	$args = array_merge(
		array(
			'action'    => 'bap_action',
			'do'        => sanitize_key( $do ),
			'_bap_nonce' => wp_create_nonce( 'bap_admin_post' ),
		),
		$args
	);
	return add_query_arg( $args, admin_url( 'admin-post.php' ) );
}

/**
 * Whether the current request is a POST to the current panel page with a valid self-post nonce.
 *
 * @return bool
 */
function bap_is_self_post() {
	$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( (string) $_SERVER['REQUEST_METHOD'] ) : 'GET';
	if ( 'POST' !== $method ) {
		return false;
	}
	$nonce = isset( $_POST['_bap_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_bap_nonce'] ) ) : '';
	return $nonce && wp_verify_nonce( $nonce, 'bap_self_post' );
}

/**
 * Verify the nonce on the current self-post; aborts on failure.
 *
 * @return void
 */
function bap_verify_self_post_nonce() {
	if ( ! bap_is_self_post() ) {
		BAP_Security::die_invalid_nonce();
	}
}

/**
 * Print the hidden nonce field for self-posted panel forms.
 *
 * @return string
 */
function bap_self_nonce_field() {
	return wp_nonce_field( 'bap_self_post', '_bap_nonce', true, false );
}

/**
 * Queue a validation error message for display on the current screen.
 *
 * @param string $message Message.
 * @return void
 */
function bap_add_error( $message ) {
	if ( ! isset( $GLOBALS['bap_errors'] ) || ! is_array( $GLOBALS['bap_errors'] ) ) {
		$GLOBALS['bap_errors'] = array();
	}
	$GLOBALS['bap_errors'][] = (string) $message;
}

/**
 * Reset the queued errors (called when a self-post begins processing).
 *
 * @return void
 */
function bap_clear_errors() {
	$GLOBALS['bap_errors'] = array();
}

/**
 * Read a submitted value from the current self-post (unsanitized; sanitize at use).
 *
 * @param string $key     Field key (supports array[] keys via dotless bracket syntax in templates).
 * @param mixed  $default Default.
 * @return mixed
 */
function bap_posted( $key, $default = '' ) {
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified by caller (bap_is_self_post).
	return isset( $_POST[ $key ] ) ? wp_unslash( $_POST[ $key ] ) : $default;
}

/**
 * Submitted value or stored default for form fields (keeps user input on validation errors).
 *
 * @param string $key     Field key.
 * @param mixed  $default Default (usually the saved value).
 * @param bool   $force   Whether the request is a self-post (so posted values exist).
 * @return mixed
 */
function bap_field_value( $key, $default = '', $force = false ) {
	if ( $force && isset( $_POST[ $key ] ) ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified before rendering.
		return wp_unslash( $_POST[ $key ] );
	}
	return $default;
}

/**
 * Redirect back to a panel URL with a notice code and optional detail text.
 *
 * @param string $url    Target URL.
 * @param string $code   Notice code (see bap_notice_codes()).
 * @param string $detail Optional detail shown instead of the default message.
 * @return void
 */
function bap_redirect_detail( $url, $code, $detail = '' ) {
	$url = add_query_arg( 'bap_notice', sanitize_key( $code ), $url );
	if ( '' !== $detail ) {
		$url = add_query_arg( 'bap_notice_detail', $detail, $url );
	}
	wp_safe_redirect( $url );
	exit;
}

/**
 * Sortable table header link: keeps current filters, toggles order on the same column.
 *
 * @param string $orderby  Column key.
 * @param string $label    Header label.
 * @param string $current  Current orderby.
 * @param string $order    Current order (asc|desc).
 * @param string $base_url Base URL (without orderby/order/paged).
 * @param array  $args     Other query args to keep.
 * @return string HTML link.
 */
function bap_sort_header( $orderby, $label, $current, $order, $base_url, $args = array() ) {
	$is_current = ( $current === $orderby );
	$next_order = $is_current && 'asc' === strtolower( $order ) ? 'desc' : 'asc';
	$q          = array_merge( $args, array( 'orderby' => $orderby, 'order' => $next_order ) );
	$url        = add_query_arg( $q, $base_url );
	$ind        = '';
	if ( $is_current ) {
		$ind = ' <span class="sort-ind">' . ( 'asc' === strtolower( $order ) ? '▲' : '▼' ) . '</span>';
	}
	return '<a href="' . esc_url( $url ) . '">' . esc_html( $label ) . $ind . '</a>';
}

/**
 * Human-readable label for stock log sources.
 *
 * @return array
 */
function bap_stock_source_labels() {
	return array(
		'panel'  => 'پنل مدیریت',
		'system' => 'سیستم',
		'order'  => 'سفارش',
	);
}

/**
 * Create a nonce field for an admin-post form.
 *
 * @param string $action Nonce action.
 * @return string
 */
function bap_nonce_field( $action ) {
	return wp_nonce_field( $action, '_bap_nonce', true, false );
}

/**
 * Whether the given user can access the panel at all.
 *
 * @param int $user_id Optional user ID.
 * @return bool
 */
function bap_user_can_access( $user_id = 0 ) {
	$user = $user_id ? get_userdata( $user_id ) : wp_get_current_user();
	if ( ! $user || ! $user->exists() ) {
		return false;
	}
	return user_can( $user, 'bap_access_panel' ) || user_can( $user, 'manage_options' );
}

/** Format an instant as a Jalali date in the WordPress site timezone, irrespective of display settings. */
function bap_print_jalali_date( $value, $with_time = false ) {
	if ( ! $value ) { return '—'; }
	$timestamp = $value instanceof DateTimeInterface ? $value->getTimestamp() : ( is_numeric( $value ) ? (int) $value : bap_local_to_ts( (string) $value ) );
	if ( ! $timestamp ) { return '—'; }
	try { $dt = ( new DateTimeImmutable( '@' . $timestamp ) )->setTimezone( wp_timezone() ); } catch ( Exception $e ) { return '—'; }
	list( $year, $month, $day ) = bap_g2j( (int) $dt->format( 'Y' ), (int) $dt->format( 'n' ), (int) $dt->format( 'j' ) );
	$months = bap_jalali_months();
	return bap_fa_digits( $day . ' ' . $months[ $month ] . ' ' . $year ) . ( $with_time ? '، ' . bap_fa_digits( $dt->format( 'H:i' ) ) : '' );
}

/** Render the shared printable store letterhead, with a site-timezone Jalali date. */
function bap_print_store_letterhead() {
	$logo_id = (int) get_theme_mod( 'custom_logo' );
	$logo = $logo_id ? wp_get_attachment_image_url( $logo_id, 'medium' ) : '';
	if ( ! $logo ) { $logo = get_site_icon_url( 128 ); }
	$name = get_bloginfo( 'name' );
	$address = trim( implode( ' ', array_filter( array( get_option( 'woocommerce_store_address' ), get_option( 'woocommerce_store_address_2' ), get_option( 'woocommerce_store_city' ), get_option( 'woocommerce_store_postcode' ) ) ) ) );
	$phone = (string) get_option( 'woocommerce_store_phone' );
	$email = (string) get_option( 'woocommerce_store_email' );
	$date = bap_print_jalali_date( time() );
	?>
	<header class="bap-print-letterhead" aria-label="سربرگ فروشگاه">
		<div class="bap-letterhead-art" aria-hidden="true">
			<svg viewBox="0 0 180 100" fill="none" xmlns="http://www.w3.org/2000/svg"><g stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M22 13a25 25 0 0 0 27 34l43 43 11-11-43-43a25 25 0 0 0-31-28l13 13-5 11-11 4-13-13Z"/><path d="M114 14 91 37l8 8 23-23 10-3 9-9-11-5-9 9-7 0ZM86 50l-35 35 9 9 35-35"/><circle cx="97" cy="84" r="2"/></g></svg>
		</div>
		<div class="bap-print-identity">
			<?php if ( $logo ) : ?><span class="bap-print-logo-frame"><img class="bap-print-logo" src="<?php echo esc_url( $logo ); ?>" alt="" width="72" height="72"></span><?php endif; ?>
			<div class="bap-print-brand-text"><span class="bap-print-kicker">فروشگاه ابزار و یراق</span><strong class="bap-print-store-name"><?php echo esc_html( $name ); ?></strong><span class="bap-print-website" dir="ltr"><?php echo esc_html( home_url( '/' ) ); ?></span></div>
		</div>
		<div class="bap-print-contact">
			<div class="bap-print-date"><span>تاریخ تهیه سند</span><strong><?php echo esc_html( $date ); ?></strong></div>
			<?php if ( $phone ) : ?><div>تلفن: <span dir="ltr"><?php echo esc_html( bap_fa_digits( $phone ) ); ?></span></div><?php endif; ?>
			<?php if ( $email ) : ?><div dir="ltr"><?php echo esc_html( $email ); ?></div><?php endif; ?>
			<?php if ( $address ) : ?><div class="bap-print-address"><?php echo esc_html( $address ); ?></div><?php endif; ?>
		</div>
	</header>
	<?php
}
