<?php
/**
 * Reports module: sales overview, orders, top products/customers, inventory,
 * slow-moving products, coupon usage and revenue by date range — with CSV/XLSX export.
 *
 * Heavy lifting lives in BAP_Reports and BAP_Dashboard; this module provides the page
 * actions and any report-specific helpers.
 *
 * @package BagheriAdminPanel
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class BAP_Module_Reports
 */
class BAP_Module_Reports {

	/**
	 * Register admin-post handlers.
	 *
	 * @return void
	 */
	public static function register() {
		BAP_Modules::register_post_handler( 'expense_add', array( 'BAP_Expenses', 'add' ), 'bap_view_reports' );
		BAP_Modules::register_post_handler( 'expense_void', array( 'BAP_Expenses', 'void' ), 'bap_view_reports' );
	}

	/**
	 * Build summary payload for the reports page for a given range.
	 *
	 * @param array $range Range array from bap_request_range().
	 * @return array
	 */
	public static function build( $range ) {
		$sales = BAP_Reports::sales_overview( $range['from_ts'], $range['to_ts'] );

		return array(
			'sales'          => $sales,
			'top_products'   => BAP_Dashboard::top_products( $range['from_ts'], $range['to_ts'], 15 ),
			'top_customers'  => BAP_Reports::top_customers( $range['from_ts'], $range['to_ts'], 15 ),
			'slow_products'  => BAP_Reports::slow_products( $range['from_ts'], $range['to_ts'], 15 ),
			'coupon_usage'   => BAP_Reports::coupon_usage( $range['from_ts'], $range['to_ts'] ),
			'inventory'      => BAP_Reports::inventory_rows( 'all', '', 200 ),
			'by_payment'     => BAP_Reports::revenue_by_payment_method( $range['from_ts'], $range['to_ts'] ),
			'series'         => BAP_Dashboard::daily_series( $range['from_ts'], $range['to_ts'] ),
		);
	}

	/** On-demand, bounded gross units sold by payment date, with current stock. */
	public static function paid_top_inventory( $days, $now = null ) {
		$allowed = array( 7, 30, 90, 180, 365 );
		$days = (int) $days;
		if ( ! in_array( $days, $allowed, true ) ) { return array( 'error' => 'بازه نامعتبر است.' ); }
		$now = null === $now ? time() : (int) $now;
		$timezone = wp_timezone();
		$end = ( new DateTimeImmutable( '@' . $now ) )->setTimezone( $timezone )->setTime( 23, 59, 59 );
		$start = $end->setTime( 0, 0, 0 )->modify( '-' . ( $days - 1 ) . ' days' );
		$orders = wc_get_orders( array(
			'type' => 'shop_order', 'status' => array_keys( wc_get_order_statuses() ),
			'date_paid' => $start->getTimestamp() . '...' . $end->getTimestamp(),
			'limit' => 501, 'return' => 'objects', 'orderby' => 'date', 'order' => 'DESC',
		) );
		if ( count( $orders ) > 500 ) { return array( 'error' => 'بیش از ۵۰۰ سفارش پرداخت‌شده در این بازه است؛ برای جلوگیری از گزارش ناقص، رتبه‌بندی نمایش داده نمی‌شود.' ); }
		$agg = array(); $items_seen = 0;
		foreach ( $orders as $order ) {
			if ( ! $order instanceof WC_Order || ! $order->get_date_paid() || $order->get_date_paid()->getTimestamp() < $start->getTimestamp() || $order->get_date_paid()->getTimestamp() > $end->getTimestamp() ) { continue; }
			foreach ( $order->get_items( 'line_item' ) as $item ) {
				if ( ++$items_seen > 5000 ) { return array( 'error' => 'تعداد اقلام این بازه بیش از سقف ۵۰۰۰ است؛ برای جلوگیری از گزارش ناقص، رتبه‌بندی نمایش داده نمی‌شود.' ); }
				if ( ! $item instanceof WC_Order_Item_Product ) { continue; }
				$id = $item->get_variation_id() ?: $item->get_product_id();
				if ( ! $id ) { continue; }
				if ( ! isset( $agg[ $id ] ) ) { $agg[ $id ] = array( 'id' => $id, 'parent_id' => $item->get_product_id(), 'name' => $item->get_name(), 'qty' => 0 ); }
				$agg[ $id ]['qty'] += (float) $item->get_quantity();
			}
		}
		uasort( $agg, static function ( $a, $b ) { $c = $b['qty'] <=> $a['qty']; return $c ?: ( $a['id'] <=> $b['id'] ); } );
		$rows = array();
		foreach ( array_slice( $agg, 0, 15, true ) as $row ) {
			$product = wc_get_product( $row['id'] );
			$row['stock'] = 'محصول حذف شده یا در دسترس نیست';
			if ( $product ) {
				$stock_id = $product->get_stock_managed_by_id();
				$owner = $stock_id ? wc_get_product( $stock_id ) : null;
				if ( $owner && $owner->managing_stock() ) { $row['stock'] = (string) $owner->get_stock_quantity() . ( $stock_id !== $product->get_id() ? ' (مشترک با محصول اصلی)' : '' ); }
				else { $row['stock'] = $product->is_in_stock() ? 'موجود؛ تعداد مدیریت نمی‌شود' : 'ناموجود؛ تعداد مدیریت نمی‌شود'; }
			}
			$rows[] = $row;
		}
		return array( 'rows' => $rows, 'orders' => count( $orders ), 'days' => $days, 'from' => $start->format( 'Y-m-d' ), 'to' => $end->format( 'Y-m-d' ) );
	}

	/** Quantity movement, not a restock or a financial refund verification. Fail closed. */
	public static function net_paid_movement( $days, $now = null ) {
		$days = (int) $days;
		if ( ! in_array( $days, array( 7, 30, 90, 180, 365 ), true ) ) { return array( 'error' => 'بازه نامعتبر است.' ); }
		if ( ! function_exists( 'bcadd' ) || ! function_exists( 'bccomp' ) || ! function_exists( 'bcsub' ) ) { return array( 'error' => 'افزونه BCMath برای شمارش دقیق لازم است.' ); }
		$end = ( new DateTimeImmutable( '@' . ( null === $now ? time() : (int) $now ) ) )->setTimezone( wp_timezone() )->setTime( 23, 59, 59 );
		$start = $end->setTime( 0, 0 )->modify( '-' . ( $days - 1 ) . ' days' );
		$span = $start->getTimestamp() . '...' . $end->getTimestamp();
		$orders = wc_get_orders( array( 'type' => 'shop_order', 'status' => array_keys( wc_get_order_statuses() ), 'date_paid' => $span, 'limit' => 501, 'return' => 'objects' ) );
		$refunds = wc_get_orders( array( 'type' => 'shop_order_refund', 'status' => array_keys( wc_get_order_statuses() ), 'date_created' => $span, 'limit' => 51, 'return' => 'objects' ) );
		if ( count( $orders ) > 500 || count( $refunds ) > 50 ) { return array( 'error' => 'سقف ۵۰۰ سفارش یا ۵۰ مرجوعی بازه عبور کرده است؛ نتیجه ناقص نمایش داده نمی‌شود.' ); }
		$valid = static function ( $n ) { return is_scalar( $n ) && preg_match( '/\A[0-9]{1,14}(?:\.[0-9]{1,4})?\z/', (string) $n ); };
		$agg = array(); $seen = 0; $parents = array();
		$add = static function ( $item, $field, $qty ) use ( &$agg ) {
			$id = (int) ( $item->get_variation_id() ?: $item->get_product_id() );
			if ( ! $id ) { return false; }
			if ( ! isset( $agg[$id] ) ) { $agg[$id] = array( 'id' => $id, 'name' => $item->get_name(), 'sold' => '0', 'returned' => '0' ); }
			$agg[$id][$field] = bcadd( $agg[$id][$field], $qty, 4 ); return true;
		};
		foreach ( $orders as $order ) {
			$date = $order instanceof WC_Order ? $order->get_date_paid() : null;
			if ( ! $date || $date->getTimestamp() < $start->getTimestamp() || $date->getTimestamp() > $end->getTimestamp() ) { return array( 'error' => 'تاریخ پرداخت ناسازگار است.' ); }
			foreach ( $order->get_items( 'line_item' ) as $item ) {
				if ( ++$seen > 5000 || ! $item instanceof WC_Order_Item_Product || ! $valid( $item->get_quantity() ) || ! $add( $item, 'sold', (string) $item->get_quantity() ) ) { return array( 'error' => 'تعداد یا شناسه قلم فروش نامعتبر است یا سقف ۵۰۰۰ قلم عبور کرده است.' ); }
			}
		}
		foreach ( $refunds as $refund ) {
			$date = $refund instanceof WC_Order_Refund ? $refund->get_date_created() : null;
			if ( ! $date || $date->getTimestamp() < $start->getTimestamp() || $date->getTimestamp() > $end->getTimestamp() || ! $refund->get_parent_id() ) { return array( 'error' => 'تاریخ یا سفارش مرجوعی نامعتبر است.' ); }
			$parents[(int) $refund->get_parent_id()][] = (int) $refund->get_id();
		}
		foreach ( $parents as $parent_id => $selected ) {
			$parent = wc_get_order( $parent_id );
			if ( ! $parent instanceof WC_Order || $parent instanceof WC_Order_Refund || ! $parent->get_date_paid() ) { return array( 'error' => 'سفارش اصلی مرجوعی یا تاریخ پرداخت آن نامعتبر است.' ); }
			$history = wc_get_orders( array( 'type' => 'shop_order_refund', 'parent' => $parent_id, 'status' => array_keys( wc_get_order_statuses() ), 'limit' => 51, 'return' => 'objects' ) );
			if ( count( $history ) > 50 ) { return array( 'error' => 'سابقه مرجوعی یک سفارش بیش از ۵۰ مورد است.' ); }
			$ids = array(); $totals = array();
			foreach ( $history as $refund ) {
				if ( ! $refund instanceof WC_Order_Refund || (int) $refund->get_parent_id() !== $parent_id || ! $refund->get_date_created() || $refund->get_date_created()->getTimestamp() < $parent->get_date_paid()->getTimestamp() ) { return array( 'error' => 'تاریخ یا ارتباط سابقه مرجوعی نامعتبر است.' ); }
				$rid = (int) $refund->get_id(); $ids[] = $rid;
				if ( ! $refund->get_items( 'line_item' ) && ! $refund->get_items( 'shipping' ) ) { return array( 'error' => 'مرجوعی بدون قلم کالا یا ارسال قابل تفسیر نیست.' ); }
				foreach ( $refund->get_items( 'line_item' ) as $item ) {
					if ( ++$seen > 5000 || ! $item instanceof WC_Order_Item_Product ) { return array( 'error' => 'سقف اقلام عبور کرده یا نوع قلم مرجوعی نامعتبر است.' ); }
					$raw = (string) $item->get_quantity(); $qty = isset( $raw[0] ) && '-' === $raw[0] ? substr( $raw, 1 ) : ( $valid( $raw ) && 0 === bccomp( $raw, '0', 4 ) ? $raw : '' );
					$oid = absint( $item->get_meta( '_refunded_item_id', true ) ); $original = $oid ? $parent->get_item( $oid, false ) : false;
					if ( ! $valid( $qty ) || ! $original instanceof WC_Order_Item_Product || (int) $original->get_order_id() !== $parent_id || ! $valid( $original->get_quantity() ) ) { return array( 'error' => 'تعداد یا ارتباط قلم مرجوعی با قلم اصلی نامعتبر است.' ); }
					$totals[$oid] = bcadd( $totals[$oid] ?? '0', $qty, 4 );
					if ( bccomp( $totals[$oid], (string) $original->get_quantity(), 4 ) > 0 ) { return array( 'error' => 'مجموع تعداد مرجوعی‌های یک قلم از تعداد سفارش بیشتر است.' ); }
					if ( in_array( $rid, $selected, true ) && ! $add( $original, 'returned', $qty ) ) { return array( 'error' => 'شناسه محصول قلم اصلی مرجوعی نامعتبر است.' ); }
				}
			}
			foreach ( $selected as $rid ) { if ( ! in_array( $rid, $ids, true ) ) { return array( 'error' => 'مرجوعی در سابقه سفارش پیدا نشد.' ); } }
		}
		foreach ( $agg as &$row ) { $row['net'] = bcsub( $row['sold'], $row['returned'], 4 ); } unset( $row );
		uasort( $agg, static function ( $a, $b ) { $c = bccomp( $b['net'], $a['net'], 4 ); return $c ?: ( $a['id'] <=> $b['id'] ); } );
		$rows = array();
		foreach ( array_slice( $agg, 0, 15, true ) as $row ) {
			$product = wc_get_product( $row['id'] ); $row['stock'] = 'محصول حذف شده یا در دسترس نیست';
			if ( $product ) { $stock_id = $product->get_stock_managed_by_id(); $owner = $stock_id ? wc_get_product( $stock_id ) : null; $row['stock'] = $owner && $owner->managing_stock() ? (string) $owner->get_stock_quantity() . ( $stock_id !== $product->get_id() ? ' (مشترک با محصول اصلی)' : '' ) : ( $product->is_in_stock() ? 'موجود؛ تعداد مدیریت نمی‌شود' : 'ناموجود؛ تعداد مدیریت نمی‌شود' ); }
			foreach ( array( 'sold', 'returned', 'net' ) as $k ) { $row[$k] = rtrim( rtrim( $row[$k], '0' ), '.' ); if ( '' === $row[$k] || '-0' === $row[$k] ) { $row[$k] = '0'; } }
			$rows[] = $row;
		}
		return array( 'rows' => $rows, 'orders' => count( $orders ), 'refunds' => count( $refunds ), 'from' => $start->format( 'Y-m-d' ), 'to' => $end->format( 'Y-m-d' ) );
	}

	/**
	 * Page actions for the reports page.
	 *
	 * @return void
	 */
	public static function page_actions() {
		echo '<a class="bap-btn bap-btn-outline" href="' . esc_url( bap_url( 'activity' ) ) . '">' . bap_icon( 'history', 15 ) . ' گزارش فعالیت</a>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}
}

BAP_Module_Reports::register();
add_action( 'bap_page_actions_bagheri-reports', array( 'BAP_Module_Reports', 'page_actions' ) );
