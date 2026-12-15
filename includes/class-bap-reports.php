<?php
/**
 * Report computations shared between the reports module and the exporter.
 *
 * Every method works on real WooCommerce data (orders/items/products) and accepts
 * a local timestamp range. Only paid statuses count as sales.
 *
 * @package BagheriAdminPanel
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class BAP_Reports
 */
class BAP_Reports {

	/**
	 * Cumulative sales summary for the range: gross (paid), refunds, net, order counts by status.
	 *
	 * @param int $from_ts Start timestamp.
	 * @param int $to_ts   End timestamp.
	 * @return array
	 */
	public static function sales_overview( $from_ts, $to_ts ) {
		$paid = wc_get_orders(
			array(
				'limit'        => -1,
				'status'       => BAP_Dashboard::paid_statuses(),
				'type'         => 'shop_order',
				'date_created' => (int) $from_ts . '...' . (int) $to_ts,
				'return'       => 'objects',
			)
		);
		$gross   = 0.0;
		$paid_n  = 0;
		$items_n = 0;
		foreach ( $paid as $o ) {
			if ( $o instanceof WC_Order ) {
				$gross   += (float) $o->get_total();
				$paid_n  ++;
				$items_n += (int) $o->get_item_count();
			}
		}

		// Refunds inside the range (stored as negative-total refund objects).
		$refunds = wc_get_orders(
			array(
				'limit'        => -1,
				'type'         => 'shop_order_refund',
				'status'       => array( 'wc-completed' ),
				'date_created' => (int) $from_ts . '...' . (int) $to_ts,
				'return'       => 'objects',
			)
		);
		$refund_total = 0.0;
		$refund_n     = 0;
		foreach ( $refunds as $r ) {
			if ( $r instanceof WC_Order_Refund ) {
				$refund_total += abs( (float) $r->get_amount() );
				$refund_n++;
			}
		}

		$all_statuses = BAP_Dashboard::status_counts();

		$average = $paid_n > 0 ? $gross / $paid_n : 0.0;

		return array(
			'gross'        => round( $gross, wc_get_price_decimals() ),
			'refunds'      => round( $refund_total, wc_get_price_decimals() ),
			'refund_count' => $refund_n,
			'net'          => round( $gross - $refund_total, wc_get_price_decimals() ),
			'paid_orders'  => $paid_n,
			'items_sold'   => $items_n,
			'average'      => round( $average, wc_get_price_decimals() ),
			'status_counts'=> $all_statuses,
		);
	}

	/**
	 * Orders in the range with filters, paginated.
	 *
	 * @param array $args range, status, s, paged, per.
	 * @return array{orders:WC_Order[],total:int}
	 */
	public static function orders_report( $args ) {
		$range = bap_resolve_range( $args['range'], $args['from'] ?? '', $args['to'] ?? '' );
		$status = isset( $args['status'] ) && $args['status'] && isset( bap_order_status_labels()[ $args['status'] ] )
			? array( 'wc-' . $args['status'] )
			: BAP_Dashboard::all_statuses();

		$q = wc_get_orders(
			array(
				'limit'        => (int) $args['per'],
				'page'         => (int) $args['paged'],
				'type'         => 'shop_order',
				'status'       => $status,
				'date_created' => $range['from_ts'] . '...' . $range['to_ts'],
				's'            => isset( $args['s'] ) ? $args['s'] : '',
				'return'       => 'objects',
				'paginate'     => true,
			)
		);

		return array(
			'orders' => isset( $q->orders ) ? $q->orders : array(),
			'total'  => isset( $q->total ) ? (int) $q->total : 0,
		);
	}

	/**
	 * Top customers by spend in the range (registered customers only).
	 *
	 * @param int $from_ts Start.
	 * @param int $to_ts   End.
	 * @param int $limit   Max rows.
	 * @return array[]
	 */
	public static function top_customers( $from_ts, $to_ts, $limit = 15 ) {
		$key = 'rpt_top_customers_' . (int) $from_ts . '_' . (int) $to_ts . '_' . (int) $limit;
		$val = get_transient( 'bap_' . $key );
		if ( false !== $val ) {
			return $val;
		}

		$orders = wc_get_orders(
			array(
				'limit'        => -1,
				'status'       => BAP_Dashboard::paid_statuses(),
				'type'         => 'shop_order',
				'date_created' => (int) $from_ts . '...' . (int) $to_ts,
				'return'       => 'objects',
			)
		);

		$agg = array();
		foreach ( $orders as $order ) {
			if ( ! $order instanceof WC_Order ) {
				continue;
			}
			$uid = (int) $order->get_customer_id();
			$eid = $order->get_billing_email();
			// Use user ID when present, otherwise group by email (guests included).
			$k = $uid ? 'u' . $uid : ( $eid ? 'e' . strtolower( $eid ) : '' );
			if ( '' === $k ) {
				continue;
			}
			if ( ! isset( $agg[ $k ] ) ) {
				$agg[ $k ] = array(
					'user_id' => $uid,
					'name'    => bap_order_customer_name( $order ),
					'email'   => $eid,
					'orders'  => 0,
					'total'   => 0.0,
				);
			}
			$agg[ $k ]['orders']++;
			$agg[ $k ]['total'] += (float) $order->get_total();
		}

		uasort(
			$agg,
			static function ( $a, $b ) {
				return $b['total'] <=> $a['total'];
			}
		);

		$out = array();
		foreach ( array_slice( $agg, 0, (int) $limit, true ) as $row ) {
			$row['total'] = round( $row['total'], wc_get_price_decimals() );
			$row['url']   = $row['user_id'] ? bap_url( 'customer', array( 'user' => $row['user_id'] ) ) : '';
			unset( $row['user_id'] );
			$out[] = $row;
		}

		set_transient( 'bap_' . $key, $out, 300 );
		return $out;
	}

	/**
	 * Inventory snapshot rows: managed-stock products/variations with qty, threshold, state.
	 *
	 * @param string $filter all|lowstock|outofstock|instock
	 * @param string $search SKU/name search.
	 * @param int    $limit  Max rows (0 = no limit).
	 * @return array[]
	 */
	public static function inventory_rows( $filter = 'all', $search = '', $limit = 0 ) {
		global $wpdb;
		$lookup = $wpdb->prefix . 'wc_product_meta_lookup';

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- prefix table.
		$rows = $wpdb->get_results(
			"SELECT l.product_id, l.sku, l.stock_quantity, l.stock_status, p.post_type, p.post_title
			 FROM {$lookup} l
			 INNER JOIN {$wpdb->posts} p ON p.ID = l.product_id
			 WHERE p.post_type IN ('product','product_variation')
			   AND p.post_status = 'publish'
			 ORDER BY l.stock_quantity ASC, l.product_id ASC"
		);

		$out = array();
		foreach ( (array) $rows as $row ) {
			$product = wc_get_product( (int) $row->product_id );
			if ( ! $product || ! $product->managing_stock() ) {
				continue;
			}
			$qty   = $product->get_stock_quantity();
			$state = bap_product_stock_state( $product );
			$name  = $product->get_name();

			if ( '' !== $search ) {
				$hay = $name . ' ' . $product->get_sku();
				if ( false === mb_stripos( $hay, $search ) ) {
					continue;
				}
			}
			if ( 'lowstock' === $filter && 'lowstock' !== $state['key'] ) {
				continue;
			}
			if ( 'outofstock' === $filter && 'outofstock' !== $state['key'] ) {
				continue;
			}
			if ( 'instock' === $filter && 'instock' !== $state['key'] ) {
				continue;
			}

			$out[] = array(
				'id'         => $product->get_id(),
				'name'       => $name,
				'sku'        => $product->get_sku(),
				'qty'        => null === $qty ? null : (float) $qty,
				'threshold'  => bap_low_stock_threshold( $product ),
				'state_key'  => $state['key'],
				'state'      => $state['label'],
				'status'     => $product->get_stock_status(),
				'is_var'     => $product->is_type( 'variation' ),
				'parent'     => $product->get_parent_id(),
				'edit_url'   => $product->get_parent_id() ? bap_url( 'product-edit', array( 'id' => $product->get_parent_id() ) ) : bap_url( 'product-edit', array( 'id' => $product->get_id() ) ),
			);
			if ( $limit && count( $out ) >= $limit ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * Coupon usage in the range: per coupon, uses and total discount.
	 *
	 * Aggregated from real orders' coupon line items (HPOS-safe).
	 *
	 * @param int $from_ts Start.
	 * @param int $to_ts   End.
	 * @return array[]
	 */
	public static function coupon_usage( $from_ts, $to_ts ) {
		$key = 'rpt_coupons_' . (int) $from_ts . '_' . (int) $to_ts;
		$val = get_transient( 'bap_' . $key );
		if ( false !== $val ) {
			return $val;
		}

		$orders = wc_get_orders(
			array(
				'limit'        => -1,
				'status'       => BAP_Dashboard::paid_statuses(),
				'type'         => 'shop_order',
				'date_created' => (int) $from_ts . '...' . (int) $to_ts,
				'return'       => 'objects',
			)
		);

		$agg = array();
		foreach ( $orders as $order ) {
			if ( ! $order instanceof WC_Order ) {
				continue;
			}
			foreach ( $order->get_items( 'coupon' ) as $item ) {
				if ( ! $item instanceof WC_Order_Item_Coupon ) {
					continue;
				}
				$code = $item->get_code();
				if ( ! isset( $agg[ $code ] ) ) {
					$agg[ $code ] = array( 'code' => $code, 'uses' => 0, 'discount' => 0.0 );
				}
				$agg[ $code ]['uses']++;
				$agg[ $code ]['discount'] += (float) $item->get_discount();
			}
		}

		uasort(
			$agg,
			static function ( $a, $b ) {
				return $b['discount'] <=> $a['discount'];
			}
		);

		$out = array();
		foreach ( $agg as $row ) {
			$row['discount'] = round( $row['discount'], wc_get_price_decimals() );
			$out[] = $row;
		}

		set_transient( 'bap_' . $key, $out, 300 );
		return $out;
	}

	/**
	 * Slow-moving products: published products with the fewest sales in the range.
	 *
	 * @param int $from_ts Start.
	 * @param int $to_ts   End.
	 * @param int $limit   Max rows.
	 * @return array[]
	 */
	public static function slow_products( $from_ts, $to_ts, $limit = 15 ) {
		$key = 'rpt_slow_' . (int) $from_ts . '_' . (int) $to_ts . '_' . (int) $limit;
		$val = get_transient( 'bap_' . $key );
		if ( false !== $val ) {
			return $val;
		}

		// Quantities sold per product in the range (paid orders).
		$sold = array();
		$orders = wc_get_orders(
			array(
				'limit'        => -1,
				'status'       => BAP_Dashboard::paid_statuses(),
				'type'         => 'shop_order',
				'date_created' => (int) $from_ts . '...' . (int) $to_ts,
				'return'       => 'objects',
			)
		);
		foreach ( $orders as $order ) {
			if ( ! $order instanceof WC_Order ) {
				continue;
			}
			foreach ( $order->get_items() as $item ) {
				if ( $item instanceof WC_Order_Item_Product ) {
					$pid = $item->get_product_id();
					$sold[ $pid ] = ( isset( $sold[ $pid ] ) ? $sold[ $pid ] : 0 ) + (int) $item->get_quantity();
				}
			}
		}

		// Published products list (limit scan to 200 by oldest).
		$products = wc_get_products(
			array(
				'limit'   => 200,
				'status'  => array( 'publish' ),
				'orderby' => 'date',
				'order'   => 'ASC',
				'return'  => 'objects',
			)
		);

		$rows = array();
		foreach ( $products as $p ) {
			if ( ! $p instanceof WC_Product || $p->is_type( 'variable' ) ) {
				continue;
			}
			$qty = isset( $sold[ $p->get_id() ] ) ? (int) $sold[ $p->get_id() ] : 0;
			$rows[] = array(
				'id'    => $p->get_id(),
				'name'  => $p->get_name(),
				'sku'   => $p->get_sku(),
				'qty'   => $qty,
				'stock' => $p->managing_stock() ? $p->get_stock_quantity() : null,
				'url'   => bap_url( 'product-edit', array( 'id' => $p->get_id() ) ),
			);
		}
		usort(
			$rows,
			static function ( $a, $b ) {
				if ( $a['qty'] === $b['qty'] ) {
					return strcmp( (string) $a['name'], (string) $b['name'] );
				}
				return $a['qty'] <=> $b['qty'];
			}
		);

		$out = array_slice( $rows, 0, (int) $limit );
		set_transient( 'bap_' . $key, $out, 300 );
		return $out;
	}

	/**
	 * Revenue per payment method in the range.
	 *
	 * @param int $from_ts Start.
	 * @param int $to_ts   End.
	 * @return array[]
	 */
	public static function revenue_by_payment_method( $from_ts, $to_ts ) {
		$orders = wc_get_orders(
			array(
				'limit'        => -1,
				'status'       => BAP_Dashboard::paid_statuses(),
				'type'         => 'shop_order',
				'date_created' => (int) $from_ts . '...' . (int) $to_ts,
				'return'       => 'objects',
			)
		);
		$agg = array();
		foreach ( $orders as $order ) {
			if ( ! $order instanceof WC_Order ) {
				continue;
			}
			$key   = $order->get_payment_method() ? $order->get_payment_method() : 'other';
			$title = $order->get_payment_method_title() ? $order->get_payment_method_title() : 'سایر / نامشخص';
			if ( ! isset( $agg[ $key ] ) ) {
				$agg[ $key ] = array( 'key' => $key, 'title' => $title, 'total' => 0.0, 'count' => 0 );
			}
			$agg[ $key ]['total'] += (float) $order->get_total();
			$agg[ $key ]['count']++;
		}
		usort(
			$agg,
			static function ( $a, $b ) {
				return $b['total'] <=> $a['total'];
			}
		);
		foreach ( $agg as &$row ) {
			$row['total'] = round( $row['total'], wc_get_price_decimals() );
		}
		unset( $row );
		return $agg;
	}
}
