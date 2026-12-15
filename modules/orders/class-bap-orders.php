<?php
/**
 * Orders module: HPOS-safe list + detail operations.
 *
 * All reads use wc_get_orders() and all writes use the WC_Order CRUD / WC order item
 * objects — never direct queries against legacy order posts. HPOS compatibility is
 * declared in the main plugin file.
 *
 * @package BagheriAdminPanel
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class BAP_Module_Orders
 */
class BAP_Module_Orders {

	/**
	 * Register admin-post handlers.
	 *
	 * @return void
	 */
	public static function register() {
		BAP_Modules::register_post_handler( 'order_correct_refund_stock', array( __CLASS__, 'handle_correct_refund_stock' ), 'bap_manage_orders' );
		BAP_Modules::register_post_handler( 'order_resolve_checkout_cost', array( __CLASS__, 'handle_resolve_checkout_cost' ), 'bap_manage_orders' );
		BAP_Modules::register_post_handler( 'order_record_refund_stock', array( __CLASS__, 'handle_refund_stock' ), 'bap_manage_orders' );
		BAP_Modules::register_post_handler( 'order_correct_historical_cost', array( __CLASS__, 'handle_correct_historical_cost' ), 'bap_manage_orders' );
		BAP_Modules::register_post_handler( 'order_set_historical_cost', array( __CLASS__, 'handle_historical_cost' ), 'bap_manage_orders' );
		BAP_Modules::register_post_handler( 'order_shipment', array( __CLASS__, 'handle_shipment' ), 'bap_manage_orders' );
		BAP_Modules::register_post_handler( 'order_status', array( __CLASS__, 'handle_status' ), 'bap_manage_orders' );
		BAP_Modules::register_post_handler( 'order_note', array( __CLASS__, 'handle_note' ), 'bap_manage_orders' );
		BAP_Modules::register_post_handler( 'order_item_qty', array( __CLASS__, 'handle_item_qty' ), 'bap_manage_orders' );
		BAP_Modules::register_post_handler( 'order_add_product', array( __CLASS__, 'handle_add_product' ), 'bap_manage_orders' );
		BAP_Modules::register_post_handler( 'order_remove_item', array( __CLASS__, 'handle_remove_item' ), 'bap_manage_orders' );
		BAP_Modules::register_post_handler( 'order_resend_email', array( __CLASS__, 'handle_resend_email' ), 'bap_manage_orders' );
		BAP_Modules::register_post_handler( 'order_invoice', array( __CLASS__, 'handle_invoice' ), 'bap_manage_orders' );
		BAP_Modules::register_post_handler( 'order_create_refund', array( __CLASS__, 'handle_create_refund' ), 'bap_manage_orders' );
		BAP_Modules::register_post_handler( 'orders_bulk', array( __CLASS__, 'handle_bulk' ), 'bap_manage_orders' );
	}

	/**
	 * Build an order query for the list page.
	 *
	 * @param array $args Filters: s, status, range, from, to, paged, per, sort.
	 * @return array{orders:WC_Order[],total:int}
	 */
	public static function query( $args ) {
		$args = wp_parse_args(
			$args,
			array(
				's'      => '',
				'status' => '',
				'range'  => 'all',
				'from'   => '',
				'to'     => '',
				'paged'  => 1,
				'per'    => 20,
				'sort'   => 'date_desc',
			)
		);

		$statuses = BAP_Dashboard::all_statuses();
		if ( $args['status'] && isset( bap_order_status_labels()[ $args['status'] ] ) ) {
			$statuses = array( 'wc-' . $args['status'] );
		}

		$q_args = array(
			'limit'   => (int) $args['per'],
			'page'    => max( 1, (int) $args['paged'] ),
			'type'    => 'shop_order',
			'status'  => $statuses,
			'return'  => 'objects',
			'paginate' => true,
		);

		$range = bap_resolve_range( $args['range'], $args['from'], $args['to'] );
		if ( 'all' !== $range['preset'] && $range['from_ts'] && $range['to_ts'] ) {
			$q_args['date_created'] = (int) $range['from_ts'] . '...' . (int) $range['to_ts'];
		}

		$s = trim( (string) $args['s'] );
		if ( '' !== $s ) {
			$digits = bap_normalize_digits( $s );
			$digits = ltrim( $digits, '#' );
			// Auto-detect: pure number → order ID; contains @ → billing email; phone-ish → mobile.
			if ( preg_match( '/^\d+$/', $digits ) && (int) $digits > 0 ) {
				// Try ID OR phone search: wc_get_orders `s` doesn't search phones reliably, so do two queries.
				$by_id = wc_get_orders(
					array(
						'limit'   => -1,
						'type'    => 'shop_order',
						'status'  => $statuses,
						'include' => array( (int) $digits ),
						'return'  => 'ids',
					)
				);
				$phone = $digits;
				$by_phone = wc_get_orders(
					array(
						'limit'        => 100,
						'type'         => 'shop_order',
						'status'       => $statuses,
						'return'       => 'ids',
						'date_created' => ( 'all' !== $range['preset'] && $range['from_ts'] ) ? (int) $range['from_ts'] . '...' . (int) $range['to_ts'] : '',
						'meta_query'   => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
							'relation' => 'OR',
							array( 'key' => '_billing_phone', 'value' => $phone, 'compare' => 'LIKE' ),
							array( 'key' => '_billing_last_name', 'value' => $s, 'compare' => 'LIKE' ),
							array( 'key' => '_billing_first_name', 'value' => $s, 'compare' => 'LIKE' ),
						),
					)
				);
				$ids = array_values( array_unique( array_merge( array_map( 'intval', $by_id ), array_map( 'intval', $by_phone ) ) ) );
				if ( empty( $ids ) ) {
					return array( 'orders' => array(), 'total' => 0 );
				}
				// Apply range filter to by_id matches.
				if ( 'all' !== $range['preset'] && $range['from_ts'] && $range['to_ts'] ) {
					$ids = array_values(
						array_filter(
							$ids,
							static function ( $id ) use ( $range ) {
								$o = wc_get_order( $id );
								if ( ! $o ) {
									return false;
								}
								$ts = $o->get_date_created() ? $o->get_date_created()->getTimestamp() : 0;
								return $ts >= $range['from_ts'] && $ts <= $range['to_ts'];
							}
						)
					);
				}
				if ( empty( $ids ) ) {
					return array( 'orders' => array(), 'total' => 0 );
				}
				$total = count( $ids );
				$slice = array_slice( $ids, ( max( 1, (int) $args['paged'] ) - 1 ) * (int) $args['per'], (int) $args['per'] );
				$orders = array();
				foreach ( $slice as $id ) {
					$o = wc_get_order( $id );
					if ( $o ) {
						$orders[] = $o;
					}
				}
				return array( 'orders' => $orders, 'total' => $total );
			}

			$q_args['s'] = $s;
		}

		// Sorting.
		switch ( $args['sort'] ) {
			case 'date_asc':
				$q_args['orderby'] = 'date';
				$q_args['order']   = 'ASC';
				break;
			case 'total_desc':
				$q_args['orderby'] = 'total';
				$q_args['order']   = 'DESC';
				break;
			case 'total_asc':
				$q_args['orderby'] = 'total';
				$q_args['order']   = 'ASC';
				break;
			case 'date_desc':
			default:
				$q_args['orderby'] = 'date';
				$q_args['order']   = 'DESC';
				break;
		}

		$results = wc_get_orders( $q_args );

		return array(
			'orders' => isset( $results->orders ) ? $results->orders : array(),
			'total'  => isset( $results->total ) ? (int) $results->total : 0,
		);
	}

	/** Fill an unknown historical unit cost, never overwrite a known snapshot. */
	public static function handle_historical_cost() {
		if ( ! current_user_can( 'manage_options' ) || ! is_super_admin() ) { wp_die( 'دسترسی به بهای تاریخی مجاز نیست.', '', array( 'response' => 403 ) ); }
		if ( 'POST' !== strtoupper( $_SERVER['REQUEST_METHOD'] ?? '' ) ) { wp_die( 'روش درخواست نامعتبر است.', '', array( 'response' => 405 ) ); }
		$post = wp_unslash( $_POST ); // Dispatcher checked nonce and panel capability.
		$order_id = isset( $post['order_id'] ) ? absint( $post['order_id'] ) : 0;
		$item_id = isset( $post['item_id'] ) ? absint( $post['item_id'] ) : 0;
		$back = bap_url( 'order', array( 'id' => $order_id ) ) . '#bap-historical-cost';
		$raw = isset( $post['historical_cost'] ) && is_string( $post['historical_cost'] ) ? trim( bap_normalize_digits( $post['historical_cost'] ) ) : '';
		$raw = str_replace( array( ',', '،', ' ', "\xc2\xa0" ), '', $raw );
		$source = isset( $post['historical_source'] ) && is_string( $post['historical_source'] ) ? trim( sanitize_text_field( $post['historical_source'] ) ) : '';
		if ( ! $order_id || ! $item_id || ! preg_match( '/\A[0-9]{1,14}(?:\.[0-9]{1,4})?\z/', $raw ) || '' === $source || strlen( $source ) > 500 || empty( $post['confirm_historical_cost'] ) ) { bap_redirect_detail( $back, 'error_validation', 'بهای نامنفی، مدرک و تأیید ثبت لازم است.' ); }
		global $wpdb;
		$lock = 'bapcost_' . substr( hash( 'sha256', $wpdb->prefix . ':' . $item_id ), 0, 40 );
		$acquired = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $lock ) );
		if ( '1' !== (string) $acquired ) { bap_redirect_detail( $back, 'error_validation', 'قلم در حال ویرایش است یا قفل پایگاه داده در دسترس نیست؛ بعداً تلاش کنید.' ); }
		$outcome = 'error_generic'; $message = 'ثبت بهای تاریخی ناموفق بود.';
		try {
			$order = wc_get_order( $order_id );
			$item = $order && ! $order instanceof WC_Order_Refund ? $order->get_item( $item_id, false ) : false;
			if ( ! $item || ! $item instanceof WC_Order_Item_Product || (int) $item->get_order_id() !== $order_id ) {
				$outcome = 'error_not_found'; $message = 'قلم متعلق به این سفارش پیدا نشد.';
			} elseif ( $item->meta_exists( '_bap_unit_cost_snapshot' ) || ! in_array( (string) $item->get_meta( '_bap_cost_state', true ), array( '', 'unknown' ), true ) ) {
				$outcome = 'error_validation'; $message = 'بهای این قلم قبلاً ثبت شده یا وضعیت آن نامعتبر است؛ بازنویسی مجاز نیست.';
			} else {
				$item->update_meta_data( '_bap_unit_cost_snapshot', $raw );
				$item->update_meta_data( '_bap_cost_state', 'known' );
				$item->update_meta_data( '_bap_cost_source', 'manual' );
				$item->update_meta_data( '_bap_cost_capture_stage', 'manual_verified' );
				$item->update_meta_data( '_bap_cost_snapshot_currency', $order->get_currency() );
				$item->update_meta_data( '_bap_cost_manual_reference', $source );
				$item->update_meta_data( '_bap_cost_manual_user', get_current_user_id() );
				$item->update_meta_data( '_bap_cost_manual_gmt', current_time( 'mysql', true ) );
				$item->save();
				BAP_Database::log_activity( array( 'action' => 'order_historical_cost', 'object_type' => 'order', 'object_id' => $order_id, 'title' => 'ثبت بهای تاریخی قلم سفارش', 'details' => array( 'item_id' => $item_id, 'source' => 'manual' ) ) );
				$outcome = 'order_updated'; $message = 'بهای تاریخی ثبت شد؛ ارزش‌گذاری و مرجوعی همچنان به بررسی حسابدار نیاز دارند.';
			}
		} catch ( Throwable $error ) { $outcome = 'error_generic'; $message = 'ثبت بهای تاریخی ناموفق بود؛ وضعیت سفارش را بررسی کنید.'; }
		finally { $wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) ); }
		bap_redirect_detail( $back, $outcome, $message );
	}

	/** Correct a known historical cost, preserving the previous value and a reason. */
	public static function handle_correct_historical_cost() {
		if ( ! current_user_can( 'manage_options' ) || ! is_super_admin() ) { wp_die( 'دسترسی به اصلاح بهای تاریخی مجاز نیست.', '', array( 'response' => 403 ) ); }
		if ( 'POST' !== strtoupper( $_SERVER['REQUEST_METHOD'] ?? '' ) ) { wp_die( 'روش درخواست نامعتبر است.', '', array( 'response' => 405 ) ); }
		$post = wp_unslash( $_POST ); // Dispatcher checked nonce and panel capability.
		$order_id = isset( $post['order_id'] ) ? absint( $post['order_id'] ) : 0;
		$item_id = isset( $post['item_id'] ) ? absint( $post['item_id'] ) : 0;
		$back = bap_url( 'order', array( 'id' => $order_id ) ) . '#bap-historical-cost';
		$raw = isset( $post['corrected_cost'] ) && is_string( $post['corrected_cost'] ) ? trim( bap_normalize_digits( $post['corrected_cost'] ) ) : '';
		$raw = str_replace( array( ',', '،', ' ', "\xc2\xa0" ), '', $raw );
		$reference = isset( $post['correction_reference'] ) && is_string( $post['correction_reference'] ) ? trim( sanitize_text_field( $post['correction_reference'] ) ) : '';
		$reason = isset( $post['correction_reason'] ) && is_string( $post['correction_reason'] ) ? trim( sanitize_text_field( $post['correction_reason'] ) ) : '';
		$revision = isset( $post['cost_revision'] ) && is_string( $post['cost_revision'] ) ? $post['cost_revision'] : '';
		if ( ! $order_id || ! $item_id || ! preg_match( '/\A[0-9]{1,14}(?:\.[0-9]{1,4})?\z/', $raw ) || '' === $reference || strlen( $reference ) > 500 || '' === $reason || strlen( $reason ) > 500 || ! preg_match( '/\A[a-f0-9]{64}\z/', $revision ) || empty( $post['confirm_correction'] ) ) { bap_redirect_detail( $back, 'error_validation', 'بهای نامنفی، مدرک، علت اصلاح و تأیید لازم است.' ); }
		global $wpdb;
		$lock = 'bapcost_' . substr( hash( 'sha256', $wpdb->prefix . ':' . $item_id ), 0, 40 );
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $lock ) ) ) { bap_redirect_detail( $back, 'error_validation', 'قلم در حال ویرایش است یا قفل پایگاه داده در دسترس نیست.' ); }
		$outcome = 'error_generic'; $message = 'اصلاح بهای تاریخی ناموفق بود.';
		try {
			$order = wc_get_order( $order_id );
			$item = $order && ! $order instanceof WC_Order_Refund ? $order->get_item( $item_id, false ) : false;
			if ( ! $item || ! $item instanceof WC_Order_Item_Product || (int) $item->get_order_id() !== $order_id ) {
				$outcome = 'error_not_found'; $message = 'قلم متعلق به این سفارش پیدا نشد.';
			} else {
				$old = (string) $item->get_meta( '_bap_unit_cost_snapshot', true );
				$state = (string) $item->get_meta( '_bap_cost_state', true );
				$previous_source = (string) $item->get_meta( '_bap_cost_source', true );
				$previous_reference = (string) $item->get_meta( '_bap_cost_manual_reference', true );
				$previous_stage = (string) $item->get_meta( '_bap_cost_capture_stage', true );
				$previous_currency = (string) $item->get_meta( '_bap_cost_snapshot_currency', true );
				$revision_count = count( (array) $item->get_meta( '_bap_cost_revision', false ) );
				$current_revision = hash( 'sha256', wp_json_encode( array( $state, $old, $previous_source, $previous_reference, $previous_stage, $previous_currency, $revision_count ) ) );
				if ( 'known' !== $state || ! preg_match( '/\A[0-9]{1,14}(?:\.[0-9]{1,4})?\z/', $old ) || ! hash_equals( $current_revision, $revision ) ) {
					$outcome = 'error_validation'; $message = 'بها از زمان بازشدن فرم تغییر کرده یا داده معتبر نیست؛ صفحه را تازه کنید.';
				} elseif ( $old === $raw && BAP_Cost_Snapshot::reportable( $item, $order->get_currency(), (string) $order->get_meta( '_bap_checkout_cost_capture', true ) ) && 'pending' !== $order->get_meta( '_bap_checkout_cost_capture', true ) ) {
					$outcome = 'error_validation'; $message = 'بهای جدید با مقدار فعلی یکسان است.';
				} else {
					$now = current_time( 'mysql', true );
					$record = array( 'old' => $old, 'new' => $raw, 'currency' => $order->get_currency(), 'reason' => $reason, 'reference' => $reference, 'previous_source' => $previous_source, 'previous_reference' => $previous_reference, 'user_id' => get_current_user_id(), 'created_gmt' => $now );
					$item->add_meta_data( '_bap_cost_revision', wp_json_encode( $record ), false );
					$item->update_meta_data( '_bap_unit_cost_snapshot', $raw );
					$item->update_meta_data( '_bap_cost_source', 'manual_correction' );
					$item->update_meta_data( '_bap_cost_capture_stage', 'manual_verified' );
					$item->update_meta_data( '_bap_cost_snapshot_currency', $order->get_currency() );
					$item->update_meta_data( '_bap_cost_manual_reference', $reference );
					$item->update_meta_data( '_bap_cost_manual_user', get_current_user_id() );
					$item->update_meta_data( '_bap_cost_manual_gmt', $now );
					$item->save();
					BAP_Database::log_activity( array( 'action' => 'order_cost_correct', 'object_type' => 'order', 'object_id' => $order_id, 'title' => 'اصلاح بهای تاریخی قلم سفارش', 'details' => array( 'item_id' => $item_id ) ) );
					$outcome = 'order_updated'; $message = 'اصلاح ثبت شد و ممکن است گزارش‌های دوره گذشته را تغییر دهد.';
				}
			}
		} catch ( Throwable $error ) { $outcome = 'error_generic'; $message = 'اصلاح بهای تاریخی ناموفق بود؛ داده قلم را بررسی کنید.'; }
		finally { $wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) ); }
		bap_redirect_detail( $back, $outcome, $message );
	}

	/** Record physical return evidence; this does not change WooCommerce stock. */
	public static function handle_refund_stock() {
		if ( ! current_user_can( 'manage_options' ) || ! is_super_admin() ) { wp_die( 'دسترسی به ارزیابی مرجوعی مجاز نیست.', '', array( 'response' => 403 ) ); }
		if ( 'POST' !== strtoupper( $_SERVER['REQUEST_METHOD'] ?? '' ) ) { wp_die( 'روش درخواست نامعتبر است.', '', array( 'response' => 405 ) ); }
		$post = wp_unslash( $_POST ); // Dispatcher checked nonce and capability.
		$order_id = isset( $post['order_id'] ) ? absint( $post['order_id'] ) : 0;
		$refund_id = isset( $post['refund_id'] ) ? absint( $post['refund_id'] ) : 0;
		$item_id = isset( $post['refund_item_id'] ) ? absint( $post['refund_item_id'] ) : 0;
		$back = bap_url( 'order', array( 'id' => $order_id ) ) . '#bap-refund-review';
		$qty = isset( $post['returned_qty'] ) && is_string( $post['returned_qty'] ) ? trim( bap_normalize_digits( $post['returned_qty'] ) ) : '';
		$qty = str_replace( array( ',', '،', ' ', "\xc2\xa0" ), '', $qty );
		$reference = isset( $post['refund_reference'] ) && is_string( $post['refund_reference'] ) ? trim( sanitize_text_field( $post['refund_reference'] ) ) : '';
		if ( ! $order_id || ! $refund_id || ! $item_id || ! function_exists( 'bccomp' ) || ! preg_match( '/\A[0-9]{1,10}(?:\.[0-9]{1,4})?\z/', $qty ) || '' === $reference || strlen( $reference ) > 500 || empty( $post['confirm_refund_stock'] ) ) { bap_redirect_detail( $back, 'error_validation', 'تعداد نامنفی، مدرک، تأیید و افزونه BCMath لازم است.' ); }
		global $wpdb;
		$lock = 'bapref_' . substr( hash( 'sha256', $wpdb->prefix . ':' . $item_id ), 0, 40 );
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $lock ) ) ) { bap_redirect_detail( $back, 'error_validation', 'قلم در حال ارزیابی است یا قفل پایگاه داده در دسترس نیست.' ); }
		$outcome = 'error_generic'; $message = 'ثبت وضعیت مرجوعی ناموفق بود.';
		try {
			$order = wc_get_order( $order_id ); $refund = wc_get_order( $refund_id );
			$item = $refund instanceof WC_Order_Refund && (int) $refund->get_parent_id() === $order_id ? $refund->get_item( $item_id, false ) : false;
			$original_id = $item instanceof WC_Order_Item_Product ? absint( $item->get_meta( '_refunded_item_id', true ) ) : 0;
			$original = $order && ! $order instanceof WC_Order_Refund && $original_id ? $order->get_item( $original_id, false ) : false;
			$max = $item instanceof WC_Order_Item_Product ? ltrim( (string) $item->get_quantity(), '-' ) : '';
			if ( ! $item || ! $item instanceof WC_Order_Item_Product || (int) $item->get_order_id() !== $refund_id || ! $original || ! $original instanceof WC_Order_Item_Product || (int) $original->get_order_id() !== $order_id ) {
				$outcome = 'error_not_found'; $message = 'قلم مرجوعی یا قلم اصلی متعلق به سفارش یافت نشد.';
			} elseif ( ! preg_match( '/\A[0-9]{1,10}(?:\.[0-9]{1,4})?\z/', $max ) || bccomp( $qty, $max, 4 ) > 0 ) {
				$outcome = 'error_validation'; $message = 'تعداد برگشتی نباید از تعداد قلم مرجوعی بیشتر باشد.';
			} elseif ( $item->meta_exists( '_bap_refund_stock_state' ) || $item->meta_exists( '_bap_refund_stock_qty' ) ) {
				$outcome = 'error_validation'; $message = 'ارزیابی این قلم قبلاً ثبت شده یا ناسازگار است؛ بازنویسی مجاز نیست.';
			} else {
				$item->update_meta_data( '_bap_refund_stock_state', 'reviewed' );
				$item->update_meta_data( '_bap_refund_stock_qty', $qty );
				$item->update_meta_data( '_bap_refund_stock_reference', $reference );
				$item->update_meta_data( '_bap_refund_stock_user', get_current_user_id() );
				$item->update_meta_data( '_bap_refund_stock_gmt', current_time( 'mysql', true ) );
				$item->save();
				BAP_Database::log_activity( array( 'action' => 'refund_stock_review', 'object_type' => 'order', 'object_id' => $order_id, 'title' => 'ثبت ارزیابی مرجوعی', 'details' => array( 'refund_id' => $refund_id, 'item_id' => $item_id ) ) );
				$outcome = 'order_updated'; $message = 'ارزیابی مرجوعی ثبت شد؛ موجودی کالا به‌طور خودکار تغییر نکرد.';
			}
		} catch ( Throwable $error ) { $outcome = 'error_generic'; $message = 'ثبت وضعیت مرجوعی ناموفق بود؛ اطلاعات را بررسی کنید.'; }
		finally { $wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) ); }
		bap_redirect_detail( $back, $outcome, $message );
	}

	/** Correct a physical-return review without altering inventory. */
	public static function handle_correct_refund_stock() {
		if ( ! current_user_can( 'manage_options' ) || ! is_super_admin() ) { wp_die( 'دسترسی به اصلاح ارزیابی مرجوعی مجاز نیست.', '', array( 'response' => 403 ) ); }
		if ( 'POST' !== strtoupper( $_SERVER['REQUEST_METHOD'] ?? '' ) ) { wp_die( 'روش درخواست نامعتبر است.', '', array( 'response' => 405 ) ); }
		$post = wp_unslash( $_POST ); // Dispatcher checked nonce and panel capability.
		$order_id = isset( $post['order_id'] ) ? absint( $post['order_id'] ) : 0;
		$refund_id = isset( $post['refund_id'] ) ? absint( $post['refund_id'] ) : 0;
		$item_id = isset( $post['refund_item_id'] ) ? absint( $post['refund_item_id'] ) : 0;
		$back = bap_url( 'order', array( 'id' => $order_id ) ) . '#bap-refund-review';
		$qty = isset( $post['corrected_returned_qty'] ) && is_string( $post['corrected_returned_qty'] ) ? trim( bap_normalize_digits( $post['corrected_returned_qty'] ) ) : '';
		$qty = str_replace( array( ',', '،', ' ', "\xc2\xa0" ), '', $qty );
		$ref = isset( $post['correction_reference'] ) && is_string( $post['correction_reference'] ) ? trim( sanitize_text_field( $post['correction_reference'] ) ) : '';
		$reason = isset( $post['correction_reason'] ) && is_string( $post['correction_reason'] ) ? trim( sanitize_text_field( $post['correction_reason'] ) ) : '';
		$revision = isset( $post['refund_revision'] ) && is_string( $post['refund_revision'] ) ? $post['refund_revision'] : '';
		if ( ! $order_id || ! $refund_id || ! $item_id || ! function_exists( 'bccomp' ) || ! preg_match( '/\A[0-9]{1,10}(?:\.[0-9]{1,4})?\z/', $qty ) || '' === $ref || strlen( $ref ) > 500 || '' === $reason || strlen( $reason ) > 500 || ! preg_match( '/\A[a-f0-9]{64}\z/', $revision ) || empty( $post['confirm_refund_correction'] ) ) { bap_redirect_detail( $back, 'error_validation', 'تعداد نامنفی، مدرک، علت، تأیید و افزونه BCMath لازم است.' ); }
		global $wpdb;
		$lock = 'bapref_' . substr( hash( 'sha256', $wpdb->prefix . ':' . $item_id ), 0, 40 );
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $lock ) ) ) { bap_redirect_detail( $back, 'error_validation', 'قلم در حال ارزیابی است یا قفل پایگاه داده در دسترس نیست.' ); }
		$outcome = 'error_generic'; $message = 'اصلاح ارزیابی مرجوعی ناموفق بود.';
		try {
			$order = wc_get_order( $order_id ); $refund = wc_get_order( $refund_id );
			$item = $refund instanceof WC_Order_Refund && (int) $refund->get_parent_id() === $order_id ? $refund->get_item( $item_id, false ) : false;
			$original_id = $item instanceof WC_Order_Item_Product ? absint( $item->get_meta( '_refunded_item_id', true ) ) : 0;
			$original = $order && ! $order instanceof WC_Order_Refund && $original_id ? $order->get_item( $original_id, false ) : false;
			if ( ! $item || ! $item instanceof WC_Order_Item_Product || (int) $item->get_order_id() !== $refund_id || ! $original || ! $original instanceof WC_Order_Item_Product || (int) $original->get_order_id() !== $order_id ) {
				$outcome = 'error_not_found'; $message = 'قلم مرجوعی یا قلم اصلی متعلق به سفارش یافت نشد.';
			} else {
				$max = ltrim( (string) $item->get_quantity(), '-' );
				$old = (string) $item->get_meta( '_bap_refund_stock_qty', true );
				$state = (string) $item->get_meta( '_bap_refund_stock_state', true );
				$old_ref = (string) $item->get_meta( '_bap_refund_stock_reference', true );
				$old_user = (int) $item->get_meta( '_bap_refund_stock_user', true );
				$old_date = (string) $item->get_meta( '_bap_refund_stock_gmt', true );
				$history_count = count( (array) $item->get_meta( '_bap_refund_stock_revision', false ) );
				$current_revision = hash( 'sha256', wp_json_encode( array( $state, $old, $old_ref, $max, $history_count ) ) );
				if ( 'reviewed' !== $state || ! preg_match( '/\A[0-9]{1,10}(?:\.[0-9]{1,4})?\z/', $old ) || ! preg_match( '/\A[0-9]{1,10}(?:\.[0-9]{1,4})?\z/', $max ) || bccomp( $old, $max, 4 ) > 0 || ! hash_equals( $current_revision, $revision ) ) {
					$outcome = 'error_validation'; $message = 'ارزیابی یا تعداد مرجوعی تغییر کرده یا نامعتبر است؛ صفحه را تازه و بررسی کنید.';
				} elseif ( bccomp( $qty, $max, 4 ) > 0 ) {
					$outcome = 'error_validation'; $message = 'تعداد برگشتی نمی‌تواند بیش از تعداد مرجوعی باشد.';
				} elseif ( 0 === bccomp( $qty, $old, 4 ) ) {
					$outcome = 'error_validation'; $message = 'تعداد جدید با مقدار فعلی یکسان است.';
				} else {
					$now = current_time( 'mysql', true );
					$record = array( 'old' => $old, 'new' => $qty, 'reason' => $reason, 'reference' => $ref, 'previous_reference' => $old_ref, 'previous_user' => $old_user, 'previous_gmt' => $old_date, 'user_id' => get_current_user_id(), 'created_gmt' => $now );
					$item->add_meta_data( '_bap_refund_stock_revision', wp_json_encode( $record ), false );
					$item->update_meta_data( '_bap_refund_stock_qty', $qty );
					$item->update_meta_data( '_bap_refund_stock_reference', $ref );
					$item->update_meta_data( '_bap_refund_stock_user', get_current_user_id() );
					$item->update_meta_data( '_bap_refund_stock_gmt', $now );
					$item->save();
					BAP_Database::log_activity( array( 'action' => 'refund_stock_correct', 'object_type' => 'order', 'object_id' => $order_id, 'title' => 'اصلاح ارزیابی مرجوعی', 'details' => array( 'refund_id' => $refund_id, 'item_id' => $item_id ) ) );
					$outcome = 'order_updated'; $message = 'اصلاح ثبت شد؛ موجودی تغییر نکرد و گزارش گذشته ممکن است تغییر کند.';
				}
			}
		} catch ( Throwable $error ) { $outcome = 'error_generic'; $message = 'اصلاح ارزیابی ناموفق بود؛ اطلاعات قلم را بررسی کنید.'; }
		finally { $wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) ); }
		bap_redirect_detail( $back, $outcome, $message );
	}

	/** Resolve an interrupted checkout snapshot only after manual evidence for every line. */
	public static function handle_resolve_checkout_cost() {
		if ( ! current_user_can( 'manage_options' ) || ! is_super_admin() ) { wp_die( 'دسترسی مجاز نیست.', '', array( 'response' => 403 ) ); }
		if ( 'POST' !== strtoupper( $_SERVER['REQUEST_METHOD'] ?? '' ) ) { wp_die( 'روش درخواست نامعتبر است.', '', array( 'response' => 405 ) ); }
		$post = wp_unslash( $_POST );
		$order_id = isset( $post['order_id'] ) ? absint( $post['order_id'] ) : 0;
		$ref = isset( $post['resolution_reference'] ) && is_string( $post['resolution_reference'] ) ? trim( sanitize_text_field( $post['resolution_reference'] ) ) : '';
		$back = bap_url( 'order', array( 'id' => $order_id ) ) . '#bap-historical-cost';
		if ( ! $order_id || '' === $ref || strlen( $ref ) > 500 || empty( $post['confirm_cost_resolution'] ) ) { bap_redirect_detail( $back, 'error_validation', 'مدرک و تأیید تکمیل دستی لازم است.' ); }
		global $wpdb;
		$lock = 'bapcheckout_' . substr( hash( 'sha256', $wpdb->prefix . ':' . $order_id ), 0, 36 );
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $lock ) ) ) { bap_redirect_detail( $back, 'error_validation', 'ثبت بهای تسویه در حال اجراست یا قفل در دسترس نیست.' ); }
		$outcome = 'error_generic'; $message = 'تکمیل دستی ناموفق بود.';
		try {
			$order = wc_get_order( $order_id );
			if ( ! $order || $order instanceof WC_Order_Refund ) { $outcome = 'error_not_found'; $message = 'سفارش پیدا نشد.'; }
			elseif ( 'pending' !== $order->get_meta( '_bap_checkout_cost_capture', true ) ) { $outcome = 'error_validation'; $message = 'این سفارش ثبت ناتمام ندارد.'; }
			else {
				$lines = $order->get_items( 'line_item' ); $valid = ! empty( $lines );
				foreach ( $lines as $item ) {
					$stage = (string) $item->get_meta( '_bap_cost_capture_stage', true );
					$source = (string) $item->get_meta( '_bap_cost_source', true );
					$manual = 'manual_verified' === $stage || ( '' === $stage && in_array( $source, array( 'manual', 'manual_correction' ), true ) );
					if ( ! $manual || ! BAP_Cost_Snapshot::reportable( $item, $order->get_currency(), (string) $order->get_meta( '_bap_checkout_cost_capture', true ) ) ) { $valid = false; break; }
				}
				if ( ! $valid ) { $outcome = 'error_validation'; $message = 'ابتدا بهای همه اقلام را با مدرک به‌طور دستی تأیید کنید.'; }
				else {
					$order->update_meta_data( '_bap_checkout_cost_capture', 'manual_resolved' );
					$order->update_meta_data( '_bap_checkout_resolution_reference', $ref );
					$order->update_meta_data( '_bap_checkout_resolution_user', get_current_user_id() );
					$order->update_meta_data( '_bap_checkout_resolution_gmt', current_time( 'mysql', true ) );
					$order->save_meta_data();
					BAP_Database::log_activity( array( 'action' => 'order_cost_capture_resolve', 'object_type' => 'order', 'object_id' => $order_id, 'title' => 'رفع دستی ثبت ناتمام بهای تسویه' ) );
					$outcome = 'order_updated'; $message = 'ثبت ناتمام با تأیید دستی اقلام رفع شد.';
				}
			}
		} catch ( Throwable $error ) { $outcome = 'error_generic'; $message = 'تکمیل دستی ناموفق بود؛ سفارش را بررسی کنید.'; }
		finally { $wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) ); }
		bap_redirect_detail( $back, $outcome, $message );
	}

	/** Save shipment details without changing payment or order status. */
	public static function handle_shipment() {
		if ( 'POST' !== strtoupper( $_SERVER['REQUEST_METHOD'] ?? '' ) ) { wp_die( 'روش درخواست نامعتبر است.', '', array( 'response' => 405 ) ); }
		$order_id = isset( $_POST['order_id'] ) ? absint( wp_unslash( $_POST['order_id'] ) ) : 0;
		$order = wc_get_order( $order_id );
		if ( ! $order || $order instanceof WC_Order_Refund ) { bap_redirect_notice( bap_url( 'orders' ), 'error_not_found' ); }
		$back = bap_url( 'order', array( 'id' => $order_id ) );
		$carrier = isset( $_POST['shipping_carrier'] ) && is_string( $_POST['shipping_carrier'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['shipping_carrier'] ) ) ) : '';
		$tracking = isset( $_POST['shipping_tracking'] ) && is_string( $_POST['shipping_tracking'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['shipping_tracking'] ) ) ) : '';
		$revision = isset( $_POST['shipment_revision'] ) && is_string( $_POST['shipment_revision'] ) ? sanitize_text_field( wp_unslash( $_POST['shipment_revision'] ) ) : '';
		$old_carrier = (string) $order->get_meta( '_bap_shipping_carrier', true );
		$old_tracking = (string) $order->get_meta( '_bap_shipping_tracking', true );
		$old_hash = hash( 'sha256', wp_json_encode( array( $old_carrier, $old_tracking ) ) );
		if ( ! hash_equals( $old_hash, $revision ) ) { bap_redirect_detail( $back, 'error_validation', 'اطلاعات رهگیری هم‌زمان تغییر کرده است؛ صفحه را تازه کنید.' ); }
		if ( ( '' === $carrier ) !== ( '' === $tracking ) || strlen( $carrier ) > 240 || strlen( $tracking ) > 240 ) { bap_redirect_detail( $back, 'error_validation', 'نام شرکت و کد رهگیری را هر دو وارد کنید؛ برای حذف، هر دو را خالی بگذارید.' ); }
		if ( $old_carrier === $carrier && $old_tracking === $tracking ) { bap_redirect_detail( $back, 'order_updated', 'اطلاعات رهگیری تغییری نکرد.' ); }
		if ( '' === $carrier ) { $order->delete_meta_data( '_bap_shipping_carrier' ); $order->delete_meta_data( '_bap_shipping_tracking' ); }
		else { $order->update_meta_data( '_bap_shipping_carrier', $carrier ); $order->update_meta_data( '_bap_shipping_tracking', $tracking ); }
		$order->save();
		if ( '' !== $carrier && class_exists( 'BAP_SMS_Order_Notices' ) ) { BAP_SMS_Order_Notices::shipment_changed( $order_id, $carrier, $tracking ); }
		$order->add_order_note( '' === $carrier ? 'اطلاعات رهگیری ارسال توسط مدیر حذف شد.' : 'اطلاعات رهگیری ارسال توسط مدیر ثبت یا ویرایش شد.', false, true );
		BAP_Database::log_activity( array( 'action' => 'shipment_update', 'object_type' => 'order', 'object_id' => $order_id, 'title' => 'ویرایش رهگیری ارسال سفارش #' . $order->get_order_number(), 'details' => array( 'operation' => '' === $carrier ? 'clear' : 'save' ) ) );
		bap_redirect_detail( $back, 'order_updated', '' === $carrier ? 'اطلاعات رهگیری حذف شد.' : 'اطلاعات رهگیری ذخیره شد؛ در صورت فعال بودن قالب رهگیری، پیامک در صف قرار می‌گیرد. ایمیل خودکار ارسال نمی‌شود.' );
	}

	/**
	 * Change an order's status (with optional note to customer).
	 *
	 * @return void
	 */
	public static function handle_status() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- dispatcher verified nonce.
		$order_id = isset( $_POST['order_id'] ) ? absint( wp_unslash( $_POST['order_id'] ) ) : 0;
		$status   = isset( $_POST['new_status'] ) ? sanitize_key( wp_unslash( $_POST['new_status'] ) ) : '';
		$note     = isset( $_POST['status_note'] ) ? sanitize_textarea_field( wp_unslash( $_POST['status_note'] ) ) : '';
		$notify   = ! empty( $_POST['notify_customer'] );
		// phpcs:enable

		$order = wc_get_order( $order_id );
		if ( ! $order || $order instanceof WC_Order_Refund ) {
			bap_redirect_notice( bap_url( 'orders' ), 'error_not_found' );
		}
		$back = bap_url( 'order', array( 'id' => $order_id ) );

		$valid = array_keys( bap_order_status_labels() );
		if ( ! in_array( $status, $valid, true ) ) {
			bap_redirect_detail( $back, 'error_validation', 'وضعیت انتخاب‌شده معتبر نیست.' );
		}

		$old_status = $order->get_status();
		if ( $old_status === $status ) {
			bap_redirect_detail( $back, 'order_updated', 'وضعیت سفارش تغییری نکرد.' );
		}

		// Use WooCommerce's own status transition (fires emails, stock reduction, hooks).
		$order->update_status( $status, $note ? $note : '', true );

		// Customer note flag: update_status adds a private note; add customer note separately if requested.
		if ( $note && $notify ) {
			$order->add_order_note( $note, true, false ); // true → customer note.
		}

		BAP_Database::log_activity(
			array(
				'action'      => 'order_status',
				'object_type' => 'order',
				'object_id'   => $order_id,
				'title'       => sprintf( 'تغییر وضعیت سفارش #%s: %s ← %s', $order->get_order_number(), bap_order_status_label( $old_status ), bap_order_status_label( $status ) ),
				'details'     => array(
					'before' => array( 'status' => $old_status ),
					'after'  => array( 'status' => $status, 'notified_customer' => (bool) $notify ),
				),
			)
		);

		bap_redirect_notice( $back, 'order_updated' );
	}

	/**
	 * Add a private or customer note.
	 *
	 * @return void
	 */
	public static function handle_note() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- dispatcher verified nonce.
		$order_id       = isset( $_POST['order_id'] ) ? absint( wp_unslash( $_POST['order_id'] ) ) : 0;
		$note           = isset( $_POST['note'] ) ? sanitize_textarea_field( wp_unslash( $_POST['note'] ) ) : '';
		$customer_note  = ! empty( $_POST['customer_note'] );
		// phpcs:enable

		$order = wc_get_order( $order_id );
		if ( ! $order || $order instanceof WC_Order_Refund ) {
			bap_redirect_notice( bap_url( 'orders' ), 'error_not_found' );
		}
		$back = bap_url( 'order', array( 'id' => $order_id ) );

		if ( '' === trim( $note ) ) {
			bap_redirect_detail( $back, 'error_validation', 'متن یادداشت نمی‌تواند خالی باشد.' );
		}

		$order->add_order_note( $note, $customer_note, true );

		BAP_Database::log_activity(
			array(
				'action'      => 'order_note',
				'object_type' => 'order',
				'object_id'   => $order_id,
				'title'       => sprintf( 'یادداشت %s روی سفارش #%s', $customer_note ? 'مشتری' : 'داخلی', $order->get_order_number() ),
				'details'     => array( 'type' => $customer_note ? 'customer' : 'private' ),
			)
		);
		bap_redirect_notice( $back, 'note_added' );
	}

	/**
	 * Change the quantity of an existing line item and recalculate totals.
	 *
	 * @return void
	 */
	public static function handle_item_qty() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- dispatcher verified nonce.
		$order_id = isset( $_POST['order_id'] ) ? absint( wp_unslash( $_POST['order_id'] ) ) : 0;
		$item_id  = isset( $_POST['item_id'] ) ? absint( wp_unslash( $_POST['item_id'] ) ) : 0;
		$qty_raw  = isset( $_POST['qty'] ) ? bap_sanitize_amount( wp_unslash( $_POST['qty'] ) ) : '';
		// phpcs:enable

		$order = wc_get_order( $order_id );
		if ( ! $order || $order instanceof WC_Order_Refund ) {
			bap_redirect_notice( bap_url( 'orders' ), 'error_not_found' );
		}
		$back = bap_url( 'order', array( 'id' => $order_id ) );

		$item = $order->get_item( $item_id, false );
		if ( ! $item || ! $item instanceof WC_Order_Item_Product ) {
			bap_redirect_detail( $back, 'error_not_found', 'قلم سفارش پیدا نشد.' );
		}

		if ( '' === $qty_raw || ! is_numeric( $qty_raw ) || (float) $qty_raw <= 0 ) {
			bap_redirect_detail( $back, 'error_validation', 'تعداد باید عددی بزرگ‌تر از صفر باشد. برای حذف قلم از دکمه حذف استفاده کنید.' );
		}
		$qty     = (float) $qty_raw;
		$old_qty = (float) $item->get_quantity();

		// Keep the unit price constant; rescale line subtotal/total.
		$unit_subtotal = $old_qty > 0 ? (float) $item->get_subtotal() / $old_qty : (float) $item->get_subtotal();
		$unit_total    = $old_qty > 0 ? (float) $item->get_total() / $old_qty : (float) $item->get_total();

		$item->set_quantity( $qty );
		$item->set_subtotal( $unit_subtotal * $qty );
		$item->set_total( $unit_total * $qty );
		$item->save();

		self::recalculate( $order );

		$order->add_order_note(
			sprintf( 'تعداد «%s» از %s به %s تغییر یافت (پنل باقری).', $item->get_name(), bap_fa_digits( $old_qty ), bap_fa_digits( $qty ) ),
			false,
			true
		);

		BAP_Database::log_activity(
			array(
				'action'      => 'order_item_qty',
				'object_type' => 'order',
				'object_id'   => $order_id,
				'title'       => sprintf( 'تغییر تعداد سفارش #%s: %s', $order->get_order_number(), $item->get_name() ),
				'details'     => array( 'item_id' => $item_id, 'before' => $old_qty, 'after' => $qty ),
			)
		);

		bap_redirect_notice( $back, 'order_updated' );
	}

	/**
	 * Add a product (or variation) to an order.
	 *
	 * @return void
	 */
	public static function handle_add_product() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- dispatcher verified nonce.
		$order_id   = isset( $_POST['order_id'] ) ? absint( wp_unslash( $_POST['order_id'] ) ) : 0;
		$product_id = isset( $_POST['product_id'] ) ? absint( wp_unslash( $_POST['product_id'] ) ) : 0;
		$qty_raw    = isset( $_POST['qty'] ) ? bap_sanitize_amount( wp_unslash( $_POST['qty'] ) ) : '1';
		// phpcs:enable

		$order = wc_get_order( $order_id );
		if ( ! $order || $order instanceof WC_Order_Refund ) {
			bap_redirect_notice( bap_url( 'orders' ), 'error_not_found' );
		}
		$back = bap_url( 'order', array( 'id' => $order_id ) );

		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			bap_redirect_detail( $back, 'error_not_found', 'محصول انتخاب‌شده پیدا نشد.' );
		}
		if ( $product->is_type( 'variable' ) || $product->is_type( 'grouped' ) ) {
			bap_redirect_detail( $back, 'error_validation', 'برای محصول متغیر یا گروهی، ابتدا یکی از متغیرها/محصولات ساده را جستجو و انتخاب کنید.' );
		}
		if ( ! $product->is_purchasable() && ! $product->is_type( 'variation' ) ) {
			bap_redirect_detail( $back, 'error_validation', 'این محصول قابل فروش نیست (قیمت ندارد).' );
		}

		$qty = ( '' !== $qty_raw && is_numeric( $qty_raw ) && (float) $qty_raw > 0 ) ? (float) $qty_raw : 1.0;

		$item_id = $order->add_product( $product, $qty );
		if ( ! $item_id ) {
			bap_redirect_detail( $back, 'error_generic', 'افزودن محصول به سفارش ناموفق بود.' );
		}

		self::recalculate( $order );

		$order->add_order_note(
			sprintf( 'محصول «%s» × %s به سفارش اضافه شد (پنل باقری).', $product->get_name(), bap_fa_digits( $qty ) ),
			false,
			true
		);

		BAP_Database::log_activity(
			array(
				'action'      => 'order_item_add',
				'object_type' => 'order',
				'object_id'   => $order_id,
				'title'       => sprintf( 'افزودن «%s» به سفارش #%s', $product->get_name(), $order->get_order_number() ),
				'details'     => array( 'product_id' => $product_id, 'qty' => $qty ),
			)
		);
		bap_redirect_notice( $back, 'order_item_added' );
	}

	/**
	 * Remove a line item from an order.
	 *
	 * @return void
	 */
	public static function handle_remove_item() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- dispatcher verified nonce.
		$order_id = isset( $_POST['order_id'] ) ? absint( wp_unslash( $_POST['order_id'] ) ) : 0;
		$item_id  = isset( $_POST['item_id'] ) ? absint( wp_unslash( $_POST['item_id'] ) ) : 0;
		// phpcs:enable

		$order = wc_get_order( $order_id );
		if ( ! $order || $order instanceof WC_Order_Refund ) {
			bap_redirect_notice( bap_url( 'orders' ), 'error_not_found' );
		}
		$back = bap_url( 'order', array( 'id' => $order_id ) );

		$item = $order->get_item( $item_id, false );
		if ( ! $item || ! $item instanceof WC_Order_Item_Product ) {
			bap_redirect_detail( $back, 'error_not_found', 'قلم سفارش پیدا نشد.' );
		}

		$name = $item->get_name();
		$order->remove_item( $item_id );
		self::recalculate( $order );

		$order->add_order_note( sprintf( 'محصول «%s» از سفارش حذف شد (پنل باقری).', $name ), false, true );

		BAP_Database::log_activity(
			array(
				'action'      => 'order_item_remove',
				'object_type' => 'order',
				'object_id'   => $order_id,
				'title'       => sprintf( 'حذف «%s» از سفارش #%s', $name, $order->get_order_number() ),
				'details'     => array( 'item_id' => $item_id ),
			)
		);
		bap_redirect_notice( $back, 'order_item_removed' );
	}

	/**
	 * Resend the order notification email(s) through WooCommerce's standard mailer.
	 *
	 * @return void
	 */
	public static function handle_resend_email() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- dispatcher verified nonce.
		$order_id = isset( $_REQUEST['id'] ) ? absint( wp_unslash( $_REQUEST['id'] ) ) : 0;
		$type     = isset( $_REQUEST['type'] ) ? sanitize_key( wp_unslash( $_REQUEST['type'] ) ) : 'processing';
		// phpcs:enable

		$order = wc_get_order( $order_id );
		if ( ! $order || $order instanceof WC_Order_Refund ) {
			bap_redirect_notice( bap_url( 'orders' ), 'error_not_found' );
		}
		$back = bap_url( 'order', array( 'id' => $order_id ) );

		$emails = WC()->mailer()->get_emails();
		$key_map = array(
			'new_order'            => 'WC_Email_New_Order',
			'processing'           => 'WC_Email_Customer_Processing_Order',
			'completed'            => 'WC_Email_Customer_Completed_Order',
			'on-hold'              => 'WC_Email_Customer_On_Hold_Order',
			'cancelled'            => 'WC_Email_Cancelled_Order',
			'refunded'             => 'WC_Email_Customer_Refunded_Order',
			'customer_invoice'     => 'WC_Email_Customer_Invoice',
			'customer_note'        => 'WC_Email_Customer_Note',
			'failed'               => 'WC_Email_Customer_Failed_Order',
			'reset_password'       => 'WC_Email_Customer_Reset_Password',
		);

		if ( 'new_order' === $type ) {
			$class = 'WC_Email_New_Order';
		} else {
			$class = isset( $key_map[ $type ] ) ? $key_map[ $type ] : 'WC_Email_Customer_Invoice';
		}

		if ( ! isset( $emails[ $class ] ) ) {
			bap_redirect_detail( $back, 'error_generic', 'قالب ایمیل درخواستی در ووکامرس فعال نیست.' );
		}

		try {
			$emails[ $class ]->trigger( $order_id, $order );
		} catch ( Exception $e ) {
			bap_redirect_detail( $back, 'error_generic', 'ارسال ایمیل با خطا مواجه شد: ' . $e->getMessage() );
		}

		$order->add_order_note( sprintf( 'اعلان «%s» مجدداً ارسال شد (پنل باقری).', $class ), false, true );

		BAP_Database::log_activity(
			array(
				'action'      => 'order_email',
				'object_type' => 'order',
				'object_id'   => $order_id,
				'title'       => sprintf( 'ارسال مجدد اعلان سفارش #%s (%s)', $order->get_order_number(), $type ),
			)
		);
		bap_redirect_notice( $back, 'order_email_sent' );
	}

	/**
	 * Recalculate order totals and persist.
	 *
	 * @param WC_Order $order Order.
	 * @return void
	 */
	protected static function recalculate( $order ) {
		$order->calculate_totals( true );
		$order->save();
	}


	/**
	 * Output a standalone printable invoice (HTML/CSS only; browser print → PDF).
	 *
	 * @return void
	 */
	public static function handle_invoice() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- dispatcher verified nonce.
		$order_id = isset( $_GET['id'] ) ? absint( wp_unslash( $_GET['id'] ) ) : 0;
		$order    = wc_get_order( $order_id );
		if ( ! $order || $order instanceof WC_Order_Refund ) {
			wp_die( esc_html__( 'سفارش یافت نشد.', 'bagheri-admin-panel' ), '', array( 'response' => 404 ) );
		}

		$store = array(
			'name'    => get_bloginfo( 'name' ),
			'address' => trim( (string) get_option( 'woocommerce_store_address' ) . ' ' . (string) get_option( 'woocommerce_store_address_2' ) ),
			'city'    => trim( (string) get_option( 'woocommerce_store_city' ) . ' ' . (string) get_option( 'woocommerce_store_postcode' ) ),
			'phone'   => (string) get_option( 'woocommerce_store_phone' ),
			'email'   => (string) get_option( 'woocommerce_store_email' ),
		);
		$created  = $order->get_date_created();
		$paid     = $order->get_date_paid();
		$currency = $order->get_currency();

		nocache_headers();
		header( 'Content-Type: text/html; charset=UTF-8' );
		?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="stylesheet" href="<?php echo esc_url( BAP_PLUGIN_URL . 'assets/css/fonts.css?ver=' . BAP_VERSION ); ?>">
<link rel="stylesheet" href="<?php echo esc_url( BAP_PLUGIN_URL . 'assets/css/print-letterhead.css?ver=' . BAP_VERSION ); ?>">
<script defer src="<?php echo esc_url( BAP_PLUGIN_URL . 'assets/js/print-ready.js?ver=' . BAP_VERSION ); ?>"></script>
<title><?php echo esc_html( 'فاکتور سفارش #' . $order->get_order_number() ); ?></title>
<style>
	* { box-sizing: border-box; }
	body { font-family: Vazirmatn, Tahoma, "Segoe UI", sans-serif; background: #f4f6f9; color: #263445; margin: 0; padding: 24px 12px; font-size: 13px; line-height: 1.8; }
	.invoice { max-width: 820px; margin: 0 auto; background: #fff; border: 1px solid #e5e9ef; border-radius: 10px; padding: 28px 30px; }
	.head { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; border-bottom: 2px solid #172d49; padding-bottom: 14px; margin-bottom: 18px; }
	.head h1 { margin: 0 0 4px; font-size: 20px; color: #172d49; }
	.head .meta { font-size: 12px; color: #5b6b7f; }
	.head .brand { text-align: left; }
	.head .brand strong { font-size: 16px; color: #f28c28; display: block; }
	.cols { display: flex; gap: 18px; margin-bottom: 18px; }
	.cols > div { flex: 1; background: #f8fafc; border: 1px solid #e5e9ef; border-radius: 8px; padding: 10px 14px; }
	.cols h2 { font-size: 12px; color: #5b6b7f; margin: 0 0 6px; font-weight: 600; }
	table.items { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
	table.items th { background: #172d49; color: #fff; padding: 8px 10px; font-size: 12px; text-align: right; }
	table.items td { border-bottom: 1px solid #e5e9ef; padding: 9px 10px; vertical-align: top; }
	table.items td.num, table.items th.num { text-align: left; white-space: nowrap; }
	table.items small { color: #8b98a9; display: block; font-size: 11px; }
	.totals { width: 320px; margin-inline-start: auto; border-collapse: collapse; }
	.totals td { padding: 5px 4px; }
	.totals td:last-child { text-align: left; white-space: nowrap; }
	.totals tr.grand td { border-top: 2px solid #172d49; font-weight: bold; font-size: 15px; color: #172d49; padding-top: 9px; }
	.foot { margin-top: 22px; padding-top: 12px; border-top: 1px dashed #e5e9ef; font-size: 11.5px; color: #5b6b7f; text-align: center; }
	.toolbar { max-width: 820px; margin: 0 auto 14px; display: flex; gap: 8px; }
	.toolbar button, .toolbar a { font: inherit; cursor: pointer; border-radius: 8px; padding: 8px 18px; text-decoration: none; border: 1px solid #e5e9ef; background: #fff; color: #263445; }
	.toolbar button.primary { background: #f28c28; border-color: #f28c28; color: #fff; font-weight: bold; }
	.invoice { border-top: 6px solid #ed902e; box-shadow: 0 18px 60px rgba(23,45,73,.10); }
	.head h1 { font-size: 25px; letter-spacing: -.4px; }
	.head .brand strong { background: #172d49; color: #fff; border-radius: 10px; padding: 7px 13px; margin-bottom: 8px; }
	.items tbody tr:nth-child(even) { background: #f8fafc; }
	.totals { max-width: 100%; }
	@media screen and (max-width: 600px) {
		body { padding: 12px 8px; }
		.invoice { padding: 18px 12px; }
		.head, .cols { flex-direction: column; }
		.head .brand { text-align: right; }
		.cols > div { width: 100%; }
		table.items { font-size: 11px; }
		table.items th, table.items td { padding: 6px 3px; }
	}
	@media print {
		body { background: #fff; padding: 0; }
		.toolbar { display: none; }
		.invoice { border: 0; border-radius: 0; padding: 10px 6px; max-width: none; }
	}
</style>
</head>
<body>
	<div class="toolbar">
		<button type="button" class="primary" data-bap-print-document>چاپ / ذخیره به‌صورت PDF</button>
		<a href="<?php echo esc_url( bap_url( 'order', array( 'id' => $order->get_id() ) ) ); ?>">بازگشت به سفارش</a>
	</div>
	<div class="invoice">
		<?php bap_print_store_letterhead(); ?>
		<div class="head">
			<div>
				<h1>فاکتور فروش</h1>
				<div class="meta">
					سفارش شماره <strong>#<?php echo esc_html( bap_fa_digits( $order->get_order_number() ) ); ?></strong> در تاریخ <?php echo esc_html( bap_print_jalali_date( $created, true ) ); ?> ثبت شده است.<br>
					وضعیت: <?php echo esc_html( bap_order_status_label( $order->get_status() ) ); ?>
					<?php if ( $paid ) : ?><br>تاریخ پرداخت: <?php echo esc_html( bap_print_jalali_date( $paid, true ) ); ?><?php endif; ?>
				</div>
			</div>
		</div>

		<div class="cols">
			<div>
				<h2>مشتری</h2>
				<strong><?php echo esc_html( bap_order_customer_name( $order ) ); ?></strong><br>
				<?php if ( $order->get_billing_phone() ) : ?><span dir="ltr"><?php echo esc_html( bap_fa_digits( $order->get_billing_phone() ) ); ?></span><br><?php endif; ?>
				<?php if ( $order->get_billing_email() ) : ?><span dir="ltr"><?php echo esc_html( $order->get_billing_email() ); ?></span><?php endif; ?>
			</div>
			<div>
				<h2>نشانی صورتحساب</h2>
				<?php echo wp_kses_post( $order->get_formatted_billing_address() ? $order->get_formatted_billing_address() : '—' ); ?>
			</div>
			<div>
				<h2>نشانی ارسال</h2>
				<?php echo wp_kses_post( $order->get_formatted_shipping_address() ? $order->get_formatted_shipping_address() : '—' ); ?>
				<?php if ( $order->get_shipping_method() ) : ?><br><small>روش ارسال: <?php echo esc_html( $order->get_shipping_method() ); ?></small><?php endif; ?>
			</div>
		</div>

		<table class="items">
			<thead>
				<tr>
					<th>#</th>
					<th>شرح کالا / خدمات</th>
					<th class="num">تعداد</th>
					<th class="num">قیمت واحد</th>
					<th class="num">جمع</th>
				</tr>
			</thead>
			<tbody>
				<?php $i = 1; ?>
				<?php foreach ( $order->get_items() as $item ) : ?>
					<?php
					if ( ! $item instanceof WC_Order_Item_Product ) {
						continue;
					}
					$qty      = (int) $item->get_quantity();
					$subtotal = (float) $item->get_subtotal();
					$unit     = $qty > 0 ? $subtotal / $qty : $subtotal;
					$product  = $item->get_product();
					?>
					<tr>
						<td><?php echo esc_html( bap_fa_digits( $i ) ); ?></td>
						<td>
							<?php echo esc_html( $item->get_name() ); ?>
							<?php if ( $product && $product->get_sku() ) : ?><small>SKU: <span dir="ltr"><?php echo esc_html( $product->get_sku() ); ?></span></small><?php endif; ?>
						</td>
						<td class="num"><?php echo esc_html( bap_fa_digits( $qty ) ); ?></td>
						<td class="num"><?php echo wp_kses_post( wc_price( $unit, array( 'currency' => $currency ) ) ); ?></td>
						<td class="num"><?php echo wp_kses_post( wc_price( $subtotal, array( 'currency' => $currency ) ) ); ?></td>
					</tr>
					<?php $i++; ?>
				<?php endforeach; ?>
			</tbody>
		</table>

		<table class="totals" aria-label="خلاصه مبالغ سفارش">
			<?php foreach ( $order->get_order_item_totals() as $key => $total_row ) : ?>
				<tr<?php echo 'order_total' === $key ? ' class="grand"' : ''; ?>><td><?php echo esc_html( $total_row['label'] ); ?></td><td><?php echo wp_kses_post( $total_row['value'] ); ?></td></tr>
			<?php endforeach; ?>
		</table>

		<?php if ( $order->get_customer_note() ) : ?>
			<div class="cols" style="margin-top:18px">
				<div><h2>یادداشت مشتری</h2><?php echo esc_html( $order->get_customer_note() ); ?></div>
			</div>
		<?php endif; ?>

		<div class="foot">
			روش پرداخت: <?php echo $order->get_payment_method_title() ? esc_html( $order->get_payment_method_title() ) : '—'; ?>
			<?php if ( $order->get_transaction_id() ) : ?> • کد پیگیری: <span dir="ltr"><?php echo esc_html( $order->get_transaction_id() ); ?></span><?php endif; ?>
			<br>این فاکتور به‌صورت خودکار توسط پنل مدیریت <?php echo esc_html( $store['name'] ); ?> تولید شده است.
		</div>
	</div>
</body>
</html>
		<?php
		exit;
	}

	/**
	 * Page actions for the order detail screen.
	 *
	 * @return void
	 */
	public static function page_actions_view() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		$id = isset( $_GET['id'] ) ? absint( wp_unslash( $_GET['id'] ) ) : 0;
		$order = wc_get_order( $id );
		if ( ! $order ) {
			return;
		}
		echo '<a class="bap-btn bap-btn-outline" href="' . esc_url( bap_url( 'orders' ) ) . '">بازگشت به سفارشات</a>';
		echo '<a class="bap-btn bap-btn-ghost" target="_blank" rel="noopener" href="' . esc_url( $order->get_view_order_url() ) . '">' . bap_icon( 'external', 15 ) . ' مشاهده در سایت</a>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * Page actions for orders list.
	 *
	 * @return void
	 */
	public static function page_actions_list() {
		$csv  = wp_nonce_url( bap_admin_post_url( 'bap_export', array( 'type' => 'orders' ) ), 'bap_export_orders', '_wpnonce' );
		$xlsx = wp_nonce_url( bap_admin_post_url( 'bap_export', array( 'type' => 'orders', 'format' => 'xlsx' ) ), 'bap_export_orders', '_wpnonce' );
		// Read-only list filters: keep the PDF preview in sync with the current view.
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$date = isset( $_GET['date'] ) && is_string( $_GET['date'] ) ? sanitize_key( wp_unslash( $_GET['date'] ) ) : 'all';
		$status = isset( $_GET['status'] ) && is_string( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
		$sort = isset( $_GET['sort'] ) && is_string( $_GET['sort'] ) ? sanitize_key( wp_unslash( $_GET['sort'] ) ) : 'date_desc';
		$search = isset( $_GET['s'] ) && is_string( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$from = isset( $_GET['from'] ) && is_string( $_GET['from'] ) ? bap_sanitize_date( wp_unslash( $_GET['from'] ) ) : '';
		$to = isset( $_GET['to'] ) && is_string( $_GET['to'] ) ? bap_sanitize_date( wp_unslash( $_GET['to'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( ! in_array( $date, array( 'all', 'today', 'yesterday', '7days', '30days', 'this_month', 'last_month', 'custom' ), true ) ) { $date = 'all'; }
		if ( ! in_array( $status, array_keys( bap_order_status_labels() ), true ) ) { $status = ''; }
		if ( ! in_array( $sort, array( 'date_desc', 'date_asc', 'total_desc', 'total_asc' ), true ) ) { $sort = 'date_desc'; }
		$pdf = wp_nonce_url( bap_admin_post_url( 'bap_export', array( 'type' => 'orders', 'format' => 'print', 'range' => $date, 'from' => $from, 'to' => $to, 'status' => $status, 's' => $search, 'sort' => $sort ) ), 'bap_export_orders', '_wpnonce' );
		echo '<a class="bap-btn bap-btn-outline" href="' . esc_url( $csv ) . '">' . bap_icon( 'download', 15 ) . ' خروجی CSV</a>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<a class="bap-btn bap-btn-outline" href="' . esc_url( $xlsx ) . '">' . bap_icon( 'download', 15 ) . ' خروجی Excel</a>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<a class="bap-btn bap-btn-outline" target="_blank" rel="noopener" href="' . esc_url( $pdf ) . '">' . bap_icon( 'print', 15 ) . ' خروجی PDF</a>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * Create official WooCommerce order refund directly from Bagheri Admin Panel.
	 * Restocks inventory if requested and records activity.
	 *
	 * @return void
	 */
	public static function handle_create_refund() {
		$post = wp_unslash( $_POST );
		$order_id = isset( $post['order_id'] ) ? absint( $post['order_id'] ) : 0;
		$back = bap_url( 'order', array( 'id' => $order_id ) );

		if ( ! $order_id ) {
			bap_redirect_detail( $back, 'error_not_found', 'شناسه سفارش نامعتبر است.' );
		}

		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			bap_redirect_detail( $back, 'error_not_found', 'سفارش یافت نشد.' );
		}

		$amount = isset( $post['refund_amount'] ) ? (float) bap_normalize_digits( (string) $post['refund_amount'] ) : 0.0;
		$reason = isset( $post['refund_reason'] ) ? sanitize_text_field( (string) $post['refund_reason'] ) : '';
		$restock = ! empty( $post['restock_refunded_items'] );

		if ( $amount <= 0 ) {
			bap_redirect_detail( $back, 'error_validation', 'مبلغ مرجوعی باید بیشتر از صفر باشد.' );
		}

		$max_refund = (float) $order->get_total() - (float) $order->get_total_refunded();
		if ( $amount > $max_refund ) {
			bap_redirect_detail( $back, 'error_validation', 'مبلغ مرجوعی نمی‌تواند بیشتر از مانده سفارش (' . bap_price_plain( $max_refund ) . ') باشد.' );
		}

		// Create refund using standard WooCommerce API.
		$refund = wc_create_refund(
			array(
				'amount'         => $amount,
				'reason'         => $reason,
				'order_id'       => $order_id,
				'restock_items'  => $restock,
			)
		);

		if ( is_wp_error( $refund ) ) {
			bap_redirect_detail( $back, 'error_validation', $refund->get_error_message() );
		}

		BAP_Database::log_activity(
			array(
				'action'      => 'order_refund_created',
				'object_type' => 'order',
				'object_id'   => $order_id,
				'title'       => sprintf( 'ثبت استرداد وجه برای سفارش #%s به مبلغ %s', $order->get_order_number(), bap_price_plain( $amount ) ),
				'details'     => array(
					'refund_id' => $refund->get_id(),
					'amount'    => $amount,
					'reason'    => $reason,
					'restock'   => $restock,
				),
			)
		);

		bap_redirect_detail( $back, 'saved', 'استرداد وجه با موفقیت در ووکامرس ثبت شد.' );
	}


	/**
	 * Handle bulk operations on orders (status change, trash).
	 *
	 * @return void
	 */
	public static function handle_bulk() {
		$post = wp_unslash( $_POST );
		$back = isset( $post['back_url'] ) ? esc_url_raw( $post['back_url'] ) : bap_url( 'orders' );
		$action = isset( $post['bulk_action'] ) ? sanitize_key( $post['bulk_action'] ) : '';
		$ids = isset( $post['ids'] ) ? array_filter( array_map( 'absint', (array) $post['ids'] ) ) : array();

		if ( empty( $ids ) ) {
			bap_redirect_detail( $back, 'error_validation', 'هیچ سفارشی انتخاب نشده است.' );
		}

		if ( empty( $action ) ) {
			bap_redirect_detail( $back, 'error_validation', 'عملیات گروهی انتخاب نشده است.' );
		}

		$count = 0;
		if ( 0 === strpos( $action, 'status_' ) ) {
			$new_status = substr( $action, 7 );
			$allowed = array_keys( wc_get_order_statuses() );
			if ( ! in_array( 'wc-' . $new_status, $allowed, true ) && ! in_array( $new_status, $allowed, true ) ) {
				bap_redirect_detail( $back, 'error_validation', 'وضعیت درخواستی معتبر نیست.' );
			}
			foreach ( $ids as $order_id ) {
				$order = wc_get_order( $order_id );
				if ( $order && $order->get_status() !== $new_status ) {
					$order->update_status( $new_status, 'تغییر وضعیت گروهی از طریق پنل مدیریت باقری' );
					$count++;
				}
			}
			BAP_Database::log_activity(
				array(
					'action'      => 'order_bulk_status',
					'object_type' => 'order',
					'object_id'   => 0,
					'title'       => sprintf( 'تغییر وضعیت گروهی %d سفارش به %s', $count, bap_order_status_label( $new_status ) ),
					'details'     => array( 'ids' => $ids, 'new_status' => $new_status ),
				)
			);
			bap_redirect_detail( $back, 'saved', sprintf( 'وضعیت %d سفارش با موفقیت به‌روزرسانی شد.', $count ) );
		} elseif ( 'trash' === $action ) {
			foreach ( $ids as $order_id ) {
				$order = wc_get_order( $order_id );
				if ( $order ) {
					$order->delete( false );
					$count++;
				}
			}
			BAP_Database::log_activity(
				array(
					'action'      => 'order_bulk_trash',
					'object_type' => 'order',
					'object_id'   => 0,
					'title'       => sprintf( 'انتقال گروهی %d سفارش به زباله‌دان', $count ),
					'details'     => array( 'ids' => $ids ),
				)
			);
			bap_redirect_detail( $back, 'saved', sprintf( '%d سفارش به زباله‌دان منتقل شد.', $count ) );
		}

		bap_redirect_detail( $back, 'error_validation', 'عملیات درخواستی پشتیبانی نمی‌شود.' );
	}

}
