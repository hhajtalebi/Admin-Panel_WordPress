<?php
/**
 * Dashboard statistics engine.
 *
 * All figures come from real WooCommerce data through official APIs:
 *  - wc_get_orders() for order counts and sales totals (HPOS-safe)
 *  - the WooCommerce analytics lookup tables (wc_order_stats, wc_order_product_lookup)
 *    only as an index of order IDs and product quantities, filtered by the same
 *    paid-status rules used everywhere in the panel.
 *  - wc_get_products() / WP_Query for product counts
 *  - WP_User_Query for customer counts
 *
 * Sales totals exclude cancelled, failed, refunded, pending and on-hold orders.
 *
 * @package BagheriAdminPanel
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class BAP_Dashboard
 */
class BAP_Dashboard {

	/**
	 * Transient TTL for dashboard aggregates (seconds).
	 */
	const CACHE_TTL = 300;

	/**
	 * Cache key prefix.
	 */
	const CACHE_PREFIX = 'bap_dash_';

	/**
	 * Clear all dashboard/report transient caches.
	 *
	 * @return void
	 */
	public static function clear_cache() {
		BAP_Database::clear_report_cache();
	}

	/**
	 * Get a cached value or compute it.
	 *
	 * @param string   $key      Cache key suffix.
	 * @param callable $callback Compute callback.
	 * @param int      $ttl      TTL seconds.
	 * @return mixed
	 */
	protected static function cached( $key, $callback, $ttl = self::CACHE_TTL ) {
		$full = self::CACHE_PREFIX . $key;
		$val  = get_transient( $full );
		if ( false !== $val ) {
			return $val;
		}
		$val = call_user_func( $callback );
		set_transient( $full, $val, $ttl );
		return $val;
	}

	/**
	 * Paid statuses (with wc- prefix) accepted as successful sales.
	 *
	 * @return string[]
	 */
	public static function paid_statuses() {
		return array_map(
			static function ( $s ) {
				return 'wc-' . $s;
			},
			bap_paid_statuses()
		);
	}

	/**
	 * All order statuses we consider in queries (everything except checkout-draft).
	 *
	 * @return string[]
	 */
	public static function all_statuses() {
		return array( 'wc-pending', 'wc-processing', 'wc-on-hold', 'wc-completed', 'wc-cancelled', 'wc-refunded', 'wc-failed' );
	}

	/**
	 * Sum of paid order totals between two local timestamps (inclusive).
	 *
	 * Uses wc_get_orders with return => 'ids' and then totals fetched via WC_Order objects,
	 * cached per range. To stay fast on large stores we read the totals from the orders
	 * query with `return => 'objects'` limited to the paid statuses; WooCommerce itself
	 * caches the objects it loads.
	 *
	 * @param int $from_ts Local start timestamp (inclusive).
	 * @param int $to_ts   Local end timestamp (inclusive).
	 * @return array{total:float,count:int,items:int,avg:float}
	 */
	public static function sales_between( $from_ts, $to_ts ) {
		$key = 'sales_' . (int) $from_ts . '_' . (int) $to_ts;
		return self::cached(
			$key,
			static function () use ( $from_ts, $to_ts ) {
				return self::compute_sales( $from_ts, $to_ts );
			}
		);
	}

	/**
	 * Compute sales between timestamps from real orders.
	 *
	 * @param int $from_ts Start timestamp.
	 * @param int $to_ts   End timestamp.
	 * @return array{total:float,count:int,items:int,avg:float}
	 */
	public static function compute_sales( $from_ts, $to_ts ) {
		$args = array(
			'limit'        => -1,
			'status'       => self::paid_statuses(),
			'type'         => 'shop_order',
			'date_created' => (int) $from_ts . '...' . (int) $to_ts,
			'return'       => 'objects',
		);

		$orders = wc_get_orders( $args );
		$total  = 0.0;
		$count  = 0;
		$items  = 0;

		foreach ( $orders as $order ) {
			if ( ! $order instanceof WC_Order ) {
				continue;
			}
			$total += (float) $order->get_total();
			$count++;
			$items += (int) $order->get_item_count();
		}

		return array(
			'total' => round( $total, wc_get_price_decimals() ),
			'count' => $count,
			'items' => $items,
			'avg'   => $count > 0 ? round( $total / $count, wc_get_price_decimals() ) : 0.0,
		);
	}

	/**
	 * Sales summary for a range plus comparison numbers.
	 *
	 * @param array $range Resolved range (from bap_resolve_range).
	 * @return array
	 */
	public static function sales_summary( $range ) {
		$current = self::sales_between( $range['from_ts'], $range['to_ts'] );

		// Previous period of equal length for delta comparison.
		$length = max( 1, $range['to_ts'] - $range['from_ts'] );
		$prev_to   = $range['from_ts'] - 1;
		$prev_from = $prev_to - $length;
		$previous  = self::sales_between( $prev_from, $prev_to );

		$delta = 0.0;
		if ( $previous['total'] > 0 ) {
			$delta = round( ( ( $current['total'] - $previous['total'] ) / $previous['total'] ) * 100, 1 );
		} elseif ( $current['total'] > 0 ) {
			$delta = 100.0;
		}

		return array(
			'current'  => $current,
			'previous' => $previous,
			'delta'    => $delta,
		);
	}

	/**
	 * Count orders for the given statuses and optional range.
	 *
	 * @param string[] $statuses Status slugs with wc-.
	 * @param int      $from_ts  Optional start.
	 * @param int      $to_ts    Optional end.
	 * @return int
	 */
	public static function count_orders( $statuses, $from_ts = 0, $to_ts = 0 ) {
		$key = 'ocount_' . md5( wp_json_encode( array( $statuses, (int) $from_ts, (int) $to_ts ) ) );
		return self::cached(
			$key,
			static function () use ( $statuses, $from_ts, $to_ts ) {
				$args = array(
					'limit'  => 1,
					'type'   => 'shop_order',
					'status' => $statuses,
					'return' => 'ids',
				);
				if ( $from_ts && $to_ts ) {
					$args['date_created'] = (int) $from_ts . '...' . (int) $to_ts;
				}
				$query = wc_get_orders( array_merge( $args, array( 'paginate' => true ) ) );
				return isset( $query->total ) ? (int) $query->total : 0;
			}
		);
	}

	/**
	 * Count orders for each status (all time), including pending payment etc.
	 *
	 * @return array<string,int> slug without wc- => count
	 */
	public static function status_counts() {
		return self::cached(
			'status_counts',
			static function () {
				$out = array();
				foreach ( array_keys( bap_order_status_labels() ) as $slug ) {
					if ( 'checkout-draft' === $slug ) {
						continue;
					}
					$q = wc_get_orders(
						array(
							'limit'    => 1,
							'type'     => 'shop_order',
							'status'   => array( 'wc-' . $slug ),
							'paginate' => true,
						)
					);
					$out[ $slug ] = isset( $q->total ) ? (int) $q->total : 0;
				}
				return $out;
			}
		);
	}

	/**
	 * Product statistics: totals by status, stock states, counts.
	 *
	 * @return array
	 */
	public static function product_stats() {
		return self::cached(
			'product_stats',
			static function () {
				$counts = array(
					'publish' => 0,
					'draft'   => 0,
					'pending' => 0,
					'private' => 0,
					'trash'   => 0,
					'total'   => 0,
				);
				foreach ( array( 'publish', 'draft', 'pending', 'private', 'trash' ) as $status ) {
					$q = new WP_Query(
						array(
							'post_type'      => 'product',
							'post_status'    => $status,
							'fields'         => 'ids',
							'posts_per_page' => 1,
							'no_found_rows'  => false,
						)
					);
					$counts[ $status ] = (int) $q->found_posts;
				}
				$counts['total'] = $counts['publish'] + $counts['draft'] + $counts['pending'] + $counts['private'] + $counts['trash'];

				// Stock states from the product lookup table via WC query objects (HPOS-independent).
				$outofstock = wc_get_products(
					array(
						'limit'        => 1,
						'status'       => array( 'publish', 'draft', 'private', 'pending' ),
						'stock_status' => 'outofstock',
						'paginate'     => true,
					)
				);
				$out_of_stock = isset( $outofstock->total ) ? (int) $outofstock->total : 0;

				// Low stock: managed-stock products whose quantity <= threshold.
				$low_stock = self::count_low_stock_products();

				return array(
					'counts'        => $counts,
					'out_of_stock'  => $out_of_stock,
					'low_stock'     => $low_stock,
					'on_backorder'  => self::count_products_by_stock_status( 'onbackorder' ),
				);
			}
		);
	}

	/**
	 * Count products currently in low-stock state using the lookup table.
	 *
	 * @return int
	 */
	public static function count_low_stock_products() {
		$ids = self::low_stock_product_ids();
		return count( $ids );
	}

	/**
	 * Product IDs (and variations) that are low stock.
	 *
	 * Reads the wc_product_meta_lookup table (maintained by WooCommerce core),
	 * then validates each candidate against its threshold through the product object.
	 *
	 * @param int $limit Max results.
	 * @return int[]
	 */
	public static function low_stock_product_ids( $limit = 0 ) {
		global $wpdb;
		$lookup = $wpdb->prefix . 'wc_product_meta_lookup';
		$global = (float) bap_low_stock_threshold();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from $wpdb->prefix.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT l.product_id, l.stock_quantity
				 FROM {$lookup} l
				 INNER JOIN {$wpdb->posts} p ON p.ID = l.product_id
				 WHERE p.post_type IN ('product','product_variation')
				   AND p.post_status = 'publish'
				   AND l.stock_status = 'instock'
				   AND l.stock_quantity IS NOT NULL
				   AND l.stock_quantity > 0
				   AND l.stock_quantity <= %f
				 ORDER BY l.stock_quantity ASC",
				$global > 0 ? $global : 2
			)
		);

		$ids = array();
		foreach ( (array) $rows as $row ) {
			$product = wc_get_product( (int) $row->product_id );
			if ( ! $product ) {
				continue;
			}
			if ( ! $product->managing_stock() ) {
				continue;
			}
			$qty = $product->get_stock_quantity();
			if ( null === $qty ) {
				continue;
			}
			if ( (float) $qty <= bap_low_stock_threshold( $product ) ) {
				$ids[] = (int) $row->product_id;
			}
			if ( $limit && count( $ids ) >= $limit ) {
				break;
			}
		}
		return $ids;
	}

	/**
	 * Count products by stock status.
	 *
	 * @param string $status instock|outofstock|onbackorder.
	 * @return int
	 */
	public static function count_products_by_stock_status( $status ) {
		$q = wc_get_products(
			array(
				'limit'        => 1,
				'status'       => array( 'publish', 'draft', 'private', 'pending' ),
				'stock_status' => $status,
				'paginate'     => true,
			)
		);
		return isset( $q->total ) ? (int) $q->total : 0;
	}

	/**
	 * Customer statistics.
	 *
	 * @return array
	 */
	public static function customer_stats() {
		return self::cached(
			'customer_stats',
			static function () {
				$total = 0;
				$users = new WP_User_Query(
					array(
						'role'        => 'customer',
						'number'      => 1,
						'count_total' => true,
						'fields'      => 'ID',
					)
				);
				$total += (int) $users->get_total();

				// Guests who ordered (unique billing emails in the customer lookup table).
				global $wpdb;
				$lookup = $wpdb->prefix . 'wc_customer_lookup';
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal table name.
				$guests = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$lookup} WHERE user_id IS NULL OR user_id = 0" );

				return array(
					'registered' => $total,
					'guests'     => $guests,
					'total'      => $total + $guests,
				);
			}
		);
	}

	/**
	 * Daily sales series for a timestamp range (paid statuses only).
	 *
	 * Buckets are by site-local calendar day.
	 *
	 * @param int $from_ts Local start timestamp.
	 * @param int $to_ts   Local end timestamp.
	 * @return array{dates:string[],totals:float[],orders:int[]}
	 */
	public static function daily_series( $from_ts, $to_ts ) {
		$key = 'series_' . (int) $from_ts . '_' . (int) $to_ts;
		return self::cached(
			$key,
			static function () use ( $from_ts, $to_ts ) {
				return self::compute_daily_series( $from_ts, $to_ts );
			}
		);
	}

	/**
	 * Compute the daily series from real orders.
	 *
	 * @param int $from_ts Start.
	 * @param int $to_ts   End.
	 * @return array{dates:string[],totals:float[],orders:int[]}
	 */
	public static function compute_daily_series( $from_ts, $to_ts ) {
		$tz = wp_timezone();

		// Build day buckets.
		$dates  = array();
		$totals = array();
		$orders = array();
		$cursor = ( new DateTimeImmutable( '@' . $from_ts ) )->setTimezone( $tz )->setTime( 0, 0, 0 );
		$end    = ( new DateTimeImmutable( '@' . $to_ts ) )->setTimezone( $tz )->setTime( 0, 0, 0 );
		$guard  = 0;
		while ( $cursor <= $end && $guard < 400 ) {
			$d          = $cursor->format( 'Y-m-d' );
			$dates[]    = $d;
			$totals[ $d ] = 0.0;
			$orders[ $d ] = 0;
			$cursor     = $cursor->modify( '+1 day' );
			$guard++;
		}

		$query = wc_get_orders(
			array(
				'limit'        => -1,
				'status'       => self::paid_statuses(),
				'type'         => 'shop_order',
				'date_created' => (int) $from_ts . '...' . (int) $to_ts,
				'return'       => 'objects',
			)
		);

		foreach ( $query as $order ) {
			if ( ! $order instanceof WC_Order ) {
				continue;
			}
			$created = $order->get_date_created();
			if ( ! $created ) {
				continue;
			}
			$d = $created->date( 'Y-m-d' );
			if ( isset( $totals[ $d ] ) ) {
				$totals[ $d ] += (float) $order->get_total();
				$orders[ $d ]++;
			}
		}

		$out_totals = array();
		$out_orders = array();
		foreach ( $dates as $d ) {
			$out_totals[] = round( $totals[ $d ], wc_get_price_decimals() );
			$out_orders[] = $orders[ $d ];
		}

		return array(
			'dates'  => $dates,
			'totals' => $out_totals,
			'orders' => $out_orders,
		);
	}

	/**
	 * Monthly series for the last N months (paid statuses only).
	 *
	 * @param int $months Number of months (including current).
	 * @return array{labels:string[],totals:float[],orders:int[]}
	 */
	public static function monthly_series( $months = 6 ) {
		$months = max( 1, min( 24, (int) $months ) );
		return self::cached(
			'monthly_' . $months,
			static function () use ( $months ) {
				$tz    = wp_timezone();
				$now   = new DateTimeImmutable( 'now', $tz );
				$start = $now->modify( 'first day of ' . ( $months - 1 ) . ' months ago' )->setTime( 0, 0, 0 );

				$buckets = array();
				$labels  = array();
				$cursor  = $start;
				$jm      = bap_jalali_months();
				for ( $i = 0; $i < $months; $i++ ) {
					$key            = $cursor->format( 'Y-m' );
					$buckets[ $key ] = array( 'total' => 0.0, 'orders' => 0 );
					if ( 'yes' === bap_get_option( 'jalali_dates', 'yes' ) ) {
						list( $jy, $jmonth ) = bap_g2j( (int) $cursor->format( 'Y' ), (int) $cursor->format( 'n' ), 1 );
						$labels[] = mb_substr( $jm[ $jmonth ], 0, 5 ) . ' ' . bap_fa_digits( substr( (string) $jy, 2 ) );
					} else {
						$labels[] = $cursor->format( 'Y-m' );
					}
					$cursor = $cursor->modify( '+1 month' );
				}

				$orders = wc_get_orders(
					array(
						'limit'        => -1,
						'status'       => self::paid_statuses(),
						'type'         => 'shop_order',
						'date_created' => $start->getTimestamp() . '...' . $now->getTimestamp(),
						'return'       => 'objects',
					)
				);

				foreach ( $orders as $order ) {
					if ( ! $order instanceof WC_Order ) {
						continue;
					}
					$created = $order->get_date_created();
					if ( ! $created ) {
						continue;
					}
					$key = $created->date( 'Y-m' );
					if ( isset( $buckets[ $key ] ) ) {
						$buckets[ $key ]['total']  += (float) $order->get_total();
						$buckets[ $key ]['orders'] += 1;
					}
				}

				$totals = array();
				$counts = array();
				foreach ( $buckets as $b ) {
					$totals[] = round( $b['total'], wc_get_price_decimals() );
					$counts[] = $b['orders'];
				}

				return array(
					'labels' => $labels,
					'totals' => $totals,
					'orders' => $counts,
				);
			},
			600
		);
	}

	/**
	 * Top selling products in a range based on real order line items.
	 *
	 * Uses wc_get_orders (paid statuses) and aggregates line item quantities and totals.
	 *
	 * @param int $from_ts Start.
	 * @param int $to_ts   End.
	 * @param int $limit   Max products.
	 * @return array[] Each: id, name, qty, total, url.
	 */
	public static function top_products( $from_ts, $to_ts, $limit = 8 ) {
		$key = 'top_' . (int) $from_ts . '_' . (int) $to_ts . '_' . (int) $limit;
		return self::cached(
			$key,
			static function () use ( $from_ts, $to_ts, $limit ) {
				$orders = wc_get_orders(
					array(
						'limit'        => -1,
						'status'       => self::paid_statuses(),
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
					foreach ( $order->get_items() as $item ) {
						if ( ! $item instanceof WC_Order_Item_Product ) {
							continue;
						}
						$pid = $item->get_product_id();
						if ( ! $pid ) {
							continue;
						}
						if ( ! isset( $agg[ $pid ] ) ) {
							$agg[ $pid ] = array( 'qty' => 0, 'total' => 0.0, 'name' => $item->get_name() );
						}
						$agg[ $pid ]['qty']   += (int) $item->get_quantity();
						$agg[ $pid ]['total'] += (float) $item->get_total();
						$agg[ $pid ]['name']   = $item->get_name();
					}
				}

				uasort(
					$agg,
					static function ( $a, $b ) {
						if ( $a['qty'] === $b['qty'] ) {
							return $b['total'] <=> $a['total'];
						}
						return $b['qty'] <=> $a['qty'];
					}
				);

				$out = array();
				foreach ( array_slice( $agg, 0, $limit, true ) as $pid => $row ) {
					$out[] = array(
						'id'    => (int) $pid,
						'name'  => $row['name'],
						'qty'   => (int) $row['qty'],
						'total' => round( $row['total'], wc_get_price_decimals() ),
						'url'   => get_edit_post_link( $pid, 'raw' ),
					);
				}
				return $out;
			}
		);
	}

	/**
	 * Latest orders.
	 *
	 * @param int $limit Limit.
	 * @return WC_Order[]
	 */
	public static function recent_orders( $limit = 8 ) {
		return wc_get_orders(
			array(
				'limit'   => (int) $limit,
				'type'    => 'shop_order',
				'status'  => self::all_statuses(),
				'orderby' => 'date',
				'order'   => 'DESC',
				'return'  => 'objects',
			)
		);
	}

	/**
	 * Prepare everything the dashboard template needs for a range.
	 *
	 * @param array $range Resolved range.
	 * @return array
	 */
	public static function dashboard_data( $range ) {
		$tz   = wp_timezone();
		$now  = new DateTimeImmutable( 'now', $tz );
		$today_start = $now->setTime( 0, 0, 0 )->getTimestamp();
		$today_end   = $today_start + DAY_IN_SECONDS - 1;

		$month_start = $now->modify( 'first day of this month' )->setTime( 0, 0, 0 )->getTimestamp();
		$month_end   = $now->getTimestamp();

		// Overall sales (all time, paid).
		$all_time = self::cached(
			'all_time_sales',
			static function () {
				$orders = wc_get_orders(
					array(
						'limit'  => -1,
						'status' => BAP_Dashboard::paid_statuses(),
						'type'   => 'shop_order',
						'return' => 'objects',
					)
				);
				$total = 0.0;
				$count = 0;
				foreach ( $orders as $o ) {
					if ( $o instanceof WC_Order ) {
						$total += (float) $o->get_total();
						$count++;
					}
				}
				return array(
					'total' => round( $total, wc_get_price_decimals() ),
					'count' => $count,
					'avg'   => $count ? round( $total / $count, wc_get_price_decimals() ) : 0.0,
				);
			},
			900
		);

		$today_sales   = self::sales_between( $today_start, $today_end );
		$month_sales   = self::sales_between( $month_start, $month_end );
		$range_summary = self::sales_summary( $range );
		$series        = self::daily_series( $range['from_ts'], $range['to_ts'] );
		$monthly       = self::monthly_series( 6 );
		$status_counts = self::status_counts();
		$products      = self::product_stats();
		$customers     = self::customer_stats();
		$top_products  = self::top_products( $range['from_ts'], $range['to_ts'], 6 );

		$today_orders = self::cached(
			'today_orders_' . (int) $today_start,
			static function () use ( $today_start, $today_end ) {
				$q = wc_get_orders(
					array(
						'limit'        => 1,
						'type'         => 'shop_order',
						'status'       => BAP_Dashboard::all_statuses(),
						'date_created' => (int) $today_start . '...' . (int) $today_end,
						'paginate'     => true,
					)
				);
				return isset( $q->total ) ? (int) $q->total : 0;
			}
		);

		return array(
			'range'         => $range,
			'today_sales'   => $today_sales,
			'month_sales'   => $month_sales,
			'all_time'      => $all_time,
			'summary'       => $range_summary,
			'series'        => $series,
			'monthly'       => $monthly,
			'status_counts' => $status_counts,
			'products'      => $products,
			'customers'     => $customers,
			'top_products'  => $top_products,
			'recent_orders' => self::recent_orders( 7 ),
			'today_orders'  => $today_orders,
		);
	}
}
