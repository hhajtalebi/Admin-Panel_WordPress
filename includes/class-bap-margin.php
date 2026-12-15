<?php
/** Bounded product margin estimate. Not financial accounting or net profit. */
defined( 'ABSPATH' ) || exit;
final class BAP_Margin_Estimate {
	private static function number( $value ) {
		if ( ! is_scalar( $value ) ) { return false; }
		$value = (string) $value;
		return preg_match( '/\A[0-9]{1,14}(?:\.[0-9]{1,4})?\z/', $value ) ? $value : false;
	}
	/** WooCommerce refund lines should be non-positive; return their absolute value. */
	private static function refunded_amount( $value ) {
		if ( ! is_scalar( $value ) ) { return false; }
		$value = (string) $value;
		if ( isset( $value[0] ) && '-' === $value[0] ) { return self::number( substr( $value, 1 ) ); }
		$number = self::number( $value );
		return false !== $number && 0 === bccomp( $number, '0', 4 ) ? $number : false;
	}
	private static function display( $value ) {
		if ( false === strpos( $value, '.' ) ) { return $value; }
		return rtrim( rtrim( $value, '0' ), '.' );
	}
	public static function calculate( $period, $now = null ) {
		if ( ! in_array( $period, array( 'day', 'month' ), true ) ) { return array( 'error' => 'بازه معتبر نیست.' ); }
		if ( ! function_exists( 'bcadd' ) || ! function_exists( 'bcmul' ) || ! function_exists( 'bcsub' ) ) { return array( 'error' => 'برای محاسبه دقیق، افزونه BCMath در PHP سرور باید فعال باشد.' ); }
		$now = null === $now ? time() : (int) $now;
		$today = ( new DateTimeImmutable( '@' . $now ) )->setTimezone( wp_timezone() )->setTime( 0, 0 );
		$jalali = bap_g2j( (int) $today->format( 'Y' ), (int) $today->format( 'm' ), (int) $today->format( 'd' ) );
		$start = 'month' === $period ? $today->modify( '-' . ( $jalali[2] - 1 ) . ' days' ) : $today;
		$end = $today->setTime( 23, 59, 59 );
		$base = array( 'from' => $start->format( 'Y-m-d' ), 'to' => $end->format( 'Y-m-d' ), 'currency' => get_woocommerce_currency() );
		$span = $start->getTimestamp() . '...' . $end->getTimestamp();
		$orders = wc_get_orders( array( 'type' => 'shop_order', 'status' => array_keys( wc_get_order_statuses() ), 'date_paid' => $span, 'limit' => 501, 'return' => 'objects' ) );
		$refunds = wc_get_orders( array( 'type' => 'shop_order_refund', 'status' => array_keys( wc_get_order_statuses() ), 'date_created' => $span, 'limit' => 51, 'return' => 'objects' ) );
		if ( count( $orders ) > 500 ) { return $base + array( 'error' => 'تعداد سفارش‌ها بیش از سقف ۵۰۰ است؛ محاسبه ناقص نمایش داده نمی‌شود.' ); }
		if ( count( $refunds ) > 50 ) { return $base + array( 'error' => 'بیش از ۵۰ مرجوعی در بازه وجود دارد؛ نتیجه ناقص نمایش داده نمی‌شود.' ); }
		$sales = '0'; $shipping_income = '0'; $cost = '0'; $missing = 0; $items_seen = 0;
		foreach ( $orders as $order ) {
			$paid = $order instanceof WC_Order ? $order->get_date_paid() : null;
			if ( ! $paid || $paid->getTimestamp() < $start->getTimestamp() || $paid->getTimestamp() > $end->getTimestamp() ) { return $base + array( 'error' => 'داده تاریخ پرداخت ناسازگار است؛ محاسبه متوقف شد.' ); }
			if ( $order->get_currency() !== $base['currency'] ) { return $base + array( 'error' => 'واحد بعضی سفارش‌ها با واحد فعلی فروشگاه متفاوت است؛ تبدیل ارز پیاده نشده است.' ); }
			if ( 'pending' === $order->get_meta( '_bap_checkout_cost_capture', true ) ) { return $base + array( 'error' => 'ثبت بهای تسویه یکی از سفارش‌ها ناتمام است؛ نتیجه مسدود شد.' ); }
			$shipping = self::number( $order->get_shipping_total() );
			if ( false === $shipping ) { return $base + array( 'error' => 'درآمد ارسال یک سفارش نامعتبر یا خارج از محدوده است.' ); }
			$shipping_income = bcadd( $shipping_income, $shipping, 8 );
			foreach ( $order->get_items( 'line_item' ) as $item ) {
				if ( ++$items_seen > 5000 ) { return $base + array( 'error' => 'تعداد اقلام بیش از سقف ۵۰۰۰ است؛ محاسبه ناقص نمایش داده نمی‌شود.' ); }
				if ( ! $item instanceof WC_Order_Item_Product ) { return $base + array( 'error' => 'نوع قلم سفارش پشتیبانی نمی‌شود.' ); }
				$line = self::number( $item->get_total() ); $qty = self::number( $item->get_quantity() );
				if ( false === $line || false === $qty ) { return $base + array( 'error' => 'مبلغ یا تعداد یک قلم منفی، نامعتبر یا دارای بیش از چهار رقم اعشار است.' ); }
				$sales = bcadd( $sales, $line, 8 );
				$unit = self::number( $item->get_meta( '_bap_unit_cost_snapshot', true ) );
				if ( false === $unit || ! class_exists( 'BAP_Cost_Snapshot' ) || ! BAP_Cost_Snapshot::reportable( $item, $order->get_currency(), (string) $order->get_meta( '_bap_checkout_cost_capture', true ) ) ) { ++$missing; continue; }
				$cost = bcadd( $cost, bcmul( $unit, $qty, 8 ), 8 );
			}
		}
		if ( $missing ) { return $base + array( 'error' => 'بهای خرید تاریخی ' . $missing . ' قلم نامشخص است؛ حاشیه کل محاسبه نمی‌شود.', 'missing' => $missing ); }
		$refund_sales = '0'; $refund_shipping = '0'; $recovered_cost = '0';
		$refund_parents = array();
		foreach ( $refunds as $refund ) {
			if ( ! $refund instanceof WC_Order_Refund || ! $refund->get_date_created() || $refund->get_date_created()->getTimestamp() < $start->getTimestamp() || $refund->get_date_created()->getTimestamp() > $end->getTimestamp() ) { return $base + array( 'error' => 'تاریخ مرجوعی ناسازگار است.' ); }
			$pid = (int) $refund->get_parent_id();
			if ( ! isset( $refund_parents[ $pid ] ) ) { $refund_parents[ $pid ] = array(); }
			$refund_parents[ $pid ][] = (int) $refund->get_id();
		}
		foreach ( $refund_parents as $parent_id => $selected_ids ) {
			$parent = wc_get_order( $parent_id );
			if ( ! $parent || $parent instanceof WC_Order_Refund || ! $parent->get_date_paid() || $parent->get_currency() !== $base['currency'] ) { return $base + array( 'error' => 'سفارش اصلی مرجوعی فاقد تاریخ پرداخت معتبر یا دارای ارز متفاوت است.' ); }
			if ( 'pending' === $parent->get_meta( '_bap_checkout_cost_capture', true ) ) { return $base + array( 'error' => 'ثبت بهای تسویه سفارش اصلی مرجوعی ناتمام است.' ); }
			// Validate the full order history, not only refunds in this reporting period.
			$related = wc_get_orders( array( 'type' => 'shop_order_refund', 'parent' => $parent_id, 'status' => array_keys( wc_get_order_statuses() ), 'limit' => 51, 'return' => 'objects' ) );
			if ( count( $related ) > 50 ) { return $base + array( 'error' => 'یک سفارش بیش از سقف ۵۰ مرجوعی دارد؛ محاسبه ناقص نمایش داده نمی‌شود.' ); }
			$related_ids = array(); $qty_by_original = array(); $amount_by_original = array(); $shipping_all = '0';
			$parent_shipping = self::number( $parent->get_shipping_total() );
			if ( false === $parent_shipping ) { return $base + array( 'error' => 'مبلغ ارسال سفارش اصلی مرجوعی نامعتبر است.' ); }
			foreach ( $related as $refund ) {
				if ( ! $refund instanceof WC_Order_Refund || (int) $refund->get_parent_id() !== $parent_id || ! $refund->get_date_created() || $parent->get_date_paid()->getTimestamp() > $refund->get_date_created()->getTimestamp() ) { return $base + array( 'error' => 'تاریخ پرداخت یا رابطه مرجوعی با سفارش ناسازگار است.' ); }
				$rid = (int) $refund->get_id(); $related_ids[] = $rid;
				$selected = in_array( $rid, $selected_ids, true );
				$amount = self::number( $refund->get_amount() ); $grand = self::refunded_amount( $refund->get_total() );
				if ( false === $amount || false === $grand || 0 !== bccomp( $amount, $grand, 4 ) ) { return $base + array( 'error' => 'مبلغ مرجوعی با اقلام آن تطبیق ندارد؛ مبلغ دستی یا داده ناقص نیاز به بررسی دارد.' ); }
				foreach ( $refund->get_items( 'fee' ) as $fee ) {
					$value = self::refunded_amount( $fee->get_total() );
					if ( false === $value || 0 !== bccomp( $value, '0', 4 ) ) { return $base + array( 'error' => 'مرجوعی دارای کارمزد پشتیبانی‌نشده است؛ نتیجه مسدود شد.' ); }
				}
				$allocated = '0';
				foreach ( $refund->get_items( 'line_item' ) as $ri ) {
					if ( ++$items_seen > 5000 ) { return $base + array( 'error' => 'تعداد اقلام فروش و سابقه مرجوعی بیش از سقف ۵۰۰۰ است.' ); }
					if ( ! $ri instanceof WC_Order_Item_Product ) { return $base + array( 'error' => 'نوع قلم مرجوعی پشتیبانی نمی‌شود.' ); }
					$refund_line = self::refunded_amount( $ri->get_total() ); $ref_qty = self::refunded_amount( $ri->get_quantity() );
					$original_id = absint( $ri->get_meta( '_refunded_item_id', true ) );
					$original = $original_id ? $parent->get_item( $original_id, false ) : false;
					if ( false === $refund_line || false === $ref_qty || ! $original instanceof WC_Order_Item_Product || (int) $original->get_order_id() !== $parent_id ) { return $base + array( 'error' => 'مبلغ، تعداد یا ارتباط قلم مرجوعی با قلم اصلی نامعتبر است.' ); }
					$original_qty = self::number( $original->get_quantity() ); $original_total = self::number( $original->get_total() );
					if ( false === $original_qty || false === $original_total ) { return $base + array( 'error' => 'تعداد یا مبلغ قلم اصلی مرجوعی نامعتبر است.' ); }
					$qty_by_original[ $original_id ] = bcadd( $qty_by_original[ $original_id ] ?? '0', $ref_qty, 4 );
					$amount_by_original[ $original_id ] = bcadd( $amount_by_original[ $original_id ] ?? '0', $refund_line, 4 );
					if ( bccomp( $qty_by_original[ $original_id ], $original_qty, 4 ) > 0 || bccomp( $amount_by_original[ $original_id ], $original_total, 4 ) > 0 ) { return $base + array( 'error' => 'مجموع تعداد یا مبلغ مرجوعی‌های قلم از مقدار اصلی بیشتر است.' ); }
					$allocated = bcadd( $allocated, $refund_line, 8 );
					if ( $selected ) { $refund_sales = bcadd( $refund_sales, $refund_line, 8 ); }
					if ( 0 === bccomp( $ref_qty, '0', 4 ) ) { continue; }
					$returned = self::number( $ri->get_meta( '_bap_refund_stock_qty', true ) );
					if ( 'reviewed' !== $ri->get_meta( '_bap_refund_stock_state', true ) || false === $returned || bccomp( $returned, $ref_qty, 4 ) > 0 ) { return $base + array( 'error' => 'بازگشت فیزیکی یکی از اقلام سابقه مرجوعی ارزیابی نشده یا نامعتبر است؛ سفارش را بررسی کنید.' ); }
					if ( ! $selected || 0 === bccomp( $returned, '0', 4 ) ) { continue; }
					$unit = self::number( $original->get_meta( '_bap_unit_cost_snapshot', true ) );
					if ( false === $unit || ! class_exists( 'BAP_Cost_Snapshot' ) || ! BAP_Cost_Snapshot::reportable( $original, $parent->get_currency(), (string) $parent->get_meta( '_bap_checkout_cost_capture', true ) ) ) { return $base + array( 'error' => 'بهای تاریخی قلم اصلی مرجوعی نامشخص است.' ); }
					$recovered_cost = bcadd( $recovered_cost, bcmul( $unit, $returned, 8 ), 8 );
				}
				foreach ( $refund->get_items( 'shipping' ) as $shipping_line ) {
					$value = self::refunded_amount( $shipping_line->get_total() );
					if ( false === $value ) { return $base + array( 'error' => 'مبلغ ارسال مرجوعی نامعتبر است.' ); }
					$shipping_all = bcadd( $shipping_all, $value, 8 ); $allocated = bcadd( $allocated, $value, 8 );
					if ( $selected ) { $refund_shipping = bcadd( $refund_shipping, $value, 8 ); }
				}
				if ( bccomp( $shipping_all, $parent_shipping, 4 ) > 0 ) { return $base + array( 'error' => 'مجموع بازپرداخت ارسال از مبلغ ارسال سفارش بیشتر است.' ); }
				$refunded_tax = self::refunded_amount( $refund->get_total_tax() );
				if ( false === $refunded_tax || 0 !== bccomp( bcadd( $allocated, $refunded_tax, 8 ), $amount, 4 ) ) { return $base + array( 'error' => 'مبلغ مرجوعی به اقلام و مالیات قابل تطبیق نیست؛ نتیجه مسدود شد.' ); }
			}
			foreach ( $selected_ids as $id ) { if ( ! in_array( $id, $related_ids, true ) ) { return $base + array( 'error' => 'مرجوعی بازه در سابقه سفارش پیدا نشد.' ); } }
		}

		global $wpdb; BAP_Expenses::maybe_install();
		$exp = $wpdb->get_results( $wpdb->prepare( 'SELECT currency, SUM(amount) AS total FROM ' . BAP_Expenses::table() . ' WHERE voided_gmt IS NULL AND expense_date BETWEEN %s AND %s GROUP BY currency', $base['from'], $base['to'] ), ARRAY_A );
		if ( ! empty( $wpdb->last_error ) || ! is_array( $exp ) ) { return $base + array( 'error' => 'دریافت هزینه‌های ثبت‌شده ناموفق بود؛ نتیجه نمایش داده نمی‌شود.' ); }
		$expense = '0';
		foreach ( $exp as $row ) {
			if ( $row['currency'] !== $base['currency'] ) { return $base + array( 'error' => 'واحد بعضی هزینه‌ها متفاوت است؛ تبدیل ارز پیاده نشده است.' ); }
			$value = self::number( $row['total'] );
			if ( false === $value ) { return $base + array( 'error' => 'جمع هزینه خارج از محدوده پشتیبانی است.' ); }
			$expense = bcadd( $expense, $value, 8 );
		}
		$margin = bcsub( bcadd( bcsub( bcsub( bcsub( bcadd( $sales, $shipping_income, 8 ), $refund_sales, 8 ), $refund_shipping, 8 ), $cost, 8 ), $recovered_cost, 8 ), $expense, 8 );
		return $base + array( 'orders' => count( $orders ), 'items' => $items_seen, 'sales' => self::display( $sales ), 'shipping_income' => self::display( $shipping_income ), 'cost' => self::display( $cost ), 'refunds' => count( $refunds ), 'refund_sales' => self::display( $refund_sales ), 'refund_shipping' => self::display( $refund_shipping ), 'recovered_cost' => self::display( $recovered_cost ), 'expense' => self::display( $expense ), 'margin' => self::display( $margin ) );
	}
}
