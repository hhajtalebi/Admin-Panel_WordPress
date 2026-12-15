<?php
/**
 * Inventory module: stock list, adjustments (via AJAX + form), stock change log.
 *
 * Real stock updates go through wc_update_product_stock() so WooCommerce hooks
 * (low stock notifications, stock status changes) fire as usual. Each change is
 * recorded in the plugin's own `{prefix}stock_changes_bap` table with a required reason.
 *
 * @package BagheriAdminPanel
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class BAP_Module_Inventory
 */
class BAP_Module_Inventory {
	/** One snapshot per PHP request; never persisted across page loads. */
	private static $inventory_snapshot = null;

	private static function inventory_snapshot() {
		if ( null === self::$inventory_snapshot ) { self::$inventory_snapshot = BAP_Reports::inventory_rows( 'all', '' ); }
		return self::$inventory_snapshot;
	}

	public static function clear_inventory_snapshot() {
		self::$inventory_snapshot = null;
	}

	/**
	 * Register admin-post handlers.
	 *
	 * @return void
	 */
	public static function register() {
		BAP_Modules::register_post_handler( 'inventory_estimate', array( __CLASS__, 'handle_estimate' ), 'bap_manage_inventory' );
		BAP_Modules::register_post_handler( 'stock_adjust', array( __CLASS__, 'handle_adjust' ), 'bap_manage_inventory' );
		// Invalidate only the request-local snapshot after stock/product/threshold changes.
		foreach ( array( 'woocommerce_product_set_stock', 'woocommerce_variation_set_stock', 'woocommerce_product_set_stock_status', 'woocommerce_variation_set_stock_status', 'woocommerce_update_product', 'woocommerce_new_product', 'woocommerce_delete_product', 'save_post_product', 'updated_option' ) as $hook ) {
			add_action( $hook, array( __CLASS__, 'clear_inventory_snapshot' ), 10, 0 );
		}
	}

	/** Compute a bounded, opt-in 30-day sales sample for one simple stock-managed product. */
	public static function handle_estimate() {
		if ( 'POST' !== strtoupper( $_SERVER['REQUEST_METHOD'] ?? '' ) ) { wp_die( 'روش درخواست مجاز نیست.', '', array( 'response' => 405 ) ); }
		$id = isset( $_POST['product_id'] ) ? absint( wp_unslash( $_POST['product_id'] ) ) : 0;
		$product = $id ? wc_get_product( $id ) : false;
		$back = bap_url( 'inventory' );
		if ( ! $product || ! $product->is_type( 'simple' ) || ! $product->managing_stock() || 'publish' !== $product->get_status() ) { bap_redirect_detail( $back, 'error_validation', 'این پیشنهاد فقط برای محصول ساده منتشرشده با مدیریت موجودی فعال است.' ); }
		$key = 'bap_buy_sample_' . $id;
		$sample = get_transient( $key );
		if ( ! is_array( $sample ) ) {
			$end = time(); $start = $end - 30 * DAY_IN_SECONDS;
			$orders = wc_get_orders( array( 'limit' => 201, 'type' => 'shop_order', 'status' => BAP_Dashboard::paid_statuses(), 'date_created' => $start . '...' . $end, 'return' => 'objects', 'orderby' => 'date', 'order' => 'DESC' ) );
			if ( count( $orders ) > 200 ) { bap_redirect_detail( $back, 'error_validation', 'تعداد سفارش‌های این بازه بیش از سقف امن محاسبه است؛ پیشنهاد خرید محاسبه نشد.' ); }
			$total = 0.0; $items_checked = 0;
			foreach ( $orders as $order ) {
				foreach ( $order->get_items( 'line_item' ) as $item ) {
					if ( ++$items_checked > 5000 ) { bap_redirect_detail( $back, 'error_validation', 'تعداد اقلام این بازه بیش از سقف امن است؛ پیشنهاد خرید محاسبه نشد.' ); }
					if ( (int) $item->get_product_id() === $id && 0 === (int) $item->get_variation_id() ) { $total += max( 0, (float) $item->get_quantity() ); }
				}
			}
			$sample = array( 'product_id' => $id, 'sold' => $total, 'orders' => count( $orders ), 'start' => $start, 'end' => $end );
			set_transient( $key, $sample, 15 * MINUTE_IN_SECONDS );
		}
		wp_safe_redirect( add_query_arg( 'bap_estimate', $id, $back ) );
		exit;
	}

	/**
	 * Inventory list query (delegates to BAP_Reports::inventory_rows for consistency).
	 *
	 * @param array $args filter (all|lowstock|outofstock|instock), s, cat, paged, per.
	 * @return array{rows:array,total:int}
	 */
	public static function query( $args ) {
		$args = wp_parse_args(
			$args,
			array(
				'filter' => 'all',
				's'      => '',
				'cat'    => 0,
				'paged'  => 1,
				'per'    => 20,
			)
		);

		$all = self::inventory_snapshot();

		// Category filter.
		$allowed_ids = null;
		if ( (int) $args['cat'] > 0 ) {
			$term_products = get_posts(
				array(
					'post_type'      => array( 'product', 'product_variation' ),
					'post_status'    => 'publish',
					'posts_per_page' => -1,
					'fields'         => 'ids',
					'no_found_rows'  => true,
					'tax_query'      => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
						array(
							'taxonomy' => 'product_cat',
							'field'    => 'term_id',
							'terms'    => array( (int) $args['cat'] ),
						),
					),
				)
			);
			$cat_ids  = array_map( 'intval', $term_products );
			$parent_ids = array();
			foreach ( $cat_ids as $cid ) {
				$pp = wc_get_product( $cid );
				if ( $pp && $pp->get_parent_id() ) {
					$parent_ids[] = (int) $pp->get_parent_id();
				}
			}
			$allowed_ids = array_flip( array_merge( $cat_ids, $parent_ids ) );
		}

		$filter = $args['filter'];
		$search = trim( (string) $args['s'] );
		$rows   = array();

		foreach ( $all as $row ) {
			if ( $allowed_ids !== null && ! isset( $allowed_ids[ (int) $row['id'] ] ) ) {
				continue;
			}
			if ( 'lowstock' === $filter && 'lowstock' !== $row['state_key'] ) {
				continue;
			}
			if ( 'outofstock' === $filter && 'outofstock' !== $row['state_key'] ) {
				continue;
			}
			if ( 'instock' === $filter && 'instock' !== $row['state_key'] ) {
				continue;
			}
			if ( '' !== $search ) {
				$hay = $row['name'] . ' ' . $row['sku'];
				if ( false === mb_stripos( $hay, $search ) ) {
					continue;
				}
			}
			$rows[] = $row;
		}

		$total = count( $rows );
		$paged = max( 1, (int) $args['paged'] );
		$per   = max( 1, (int) $args['per'] );
		$slice = array_slice( $rows, ( $paged - 1 ) * $per, $per );

		return array( 'rows' => $slice, 'total' => $total );
	}

	/**
	 * Stock counts for header badges.
	 *
	 * @return array{all:int,lowstock:int,outofstock:int,instock:int}
	 */
	public static function counts() {
		$all   = self::inventory_snapshot();
		$count = array( 'all' => count( $all ), 'lowstock' => 0, 'outofstock' => 0, 'instock' => 0 );
		foreach ( $all as $row ) {
			if ( isset( $count[ $row['state_key'] ] ) ) {
				$count[ $row['state_key'] ]++;
			}
		}
		return $count;
	}

	/**
	 * Adjust stock via a regular form post (fallback when JS is unavailable).
	 *
	 * The AJAX endpoint `bap_update_stock` is the primary UI path; this form
	 * posts to the dispatcher with the same validation and logging.
	 *
	 * @return void
	 */
	public static function handle_adjust() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- dispatcher verified nonce.
		$post = wp_unslash( $_POST );

		$product_id   = isset( $post['product_id'] ) ? absint( $post['product_id'] ) : 0;
		$variation_id = isset( $post['variation_id'] ) ? absint( $post['variation_id'] ) : 0;
		$operation    = isset( $post['operation'] ) ? sanitize_key( $post['operation'] ) : 'set';
		$qty_raw      = isset( $post['qty'] ) ? bap_sanitize_amount( $post['qty'] ) : '';
		$reason       = isset( $post['reason'] ) ? sanitize_text_field( (string) $post['reason'] ) : '';

		$back = wp_get_referer() ? wp_get_referer() : bap_url( 'inventory' );
		$back = remove_query_arg( array( 'bap_notice', 'bap_notice_detail' ), $back );

		if ( ! in_array( $operation, array( 'set', 'increase', 'decrease' ), true ) ) {
			bap_redirect_detail( $back, 'error_validation', 'عملیات نامعتبر است.' );
		}
		if ( '' === $qty_raw || ! is_numeric( $qty_raw ) || (float) $qty_raw < 0 ) {
			bap_redirect_detail( $back, 'error_validation', 'مقدار موجودی معتبر نیست.' );
		}
		if ( '' === trim( $reason ) ) {
			bap_redirect_detail( $back, 'error_validation', 'ثبت دلیل تغییر موجودی الزامی است.' );
		}

		$target_id = $variation_id ? $variation_id : $product_id;
		$product   = wc_get_product( $target_id );
		if ( ! $product ) {
			bap_redirect_detail( $back, 'error_not_found', 'محصول پیدا نشد.' );
		}
		if ( ! $product->managing_stock() ) {
			bap_redirect_detail( $back, 'error_validation', 'مدیریت موجودی برای این محصول فعال نیست.' );
		}

		$qty = (float) $qty_raw;
		$old = $product->get_stock_quantity();
		$old = null === $old ? null : (float) $old;

		if ( 'decrease' === $operation && null !== $old && $qty > $old ) {
			bap_redirect_detail( $back, 'error_validation', 'مقدار کاهش از موجودی فعلی بیشتر است.' );
		}

		$new = wc_update_product_stock( $product, $qty, $operation );
		if ( is_wp_error( $new ) ) {
			bap_redirect_detail( $back, 'error_generic', $new->get_error_message() );
		}

		BAP_Database::log_stock(
			array(
				'product_id'   => $variation_id ? $product->get_parent_id() : $product->get_id(),
				'variation_id' => $variation_id ? $variation_id : 0,
				'old_qty'      => $old,
				'new_qty'      => null === $new ? null : (float) $new,
				'reason'       => $reason,
				'source'       => 'panel',
			)
		);
		BAP_Database::log_activity(
			array(
				'action'      => 'stock_change',
				'object_type' => 'product',
				'object_id'   => $target_id,
				'title'       => sprintf( 'تغییر موجودی %s: %s → %s', $product->get_name(), null === $old ? '—' : $old, null === $new ? '—' : $new ),
				'details'     => array(
					'operation' => $operation,
					'qty'       => $qty,
					'reason'    => $reason,
					'before'    => $old,
					'after'     => $new,
				),
			)
		);

		bap_redirect_notice( $back, 'stock_updated' );
	}

	/**
	 * Page actions for inventory list.
	 *
	 * @return void
	 */
	public static function page_actions() {
		$csv  = wp_nonce_url( bap_admin_post_url( 'bap_export', array( 'type' => 'inventory' ) ), 'bap_export_inventory', '_wpnonce' );
		$xlsx = wp_nonce_url( bap_admin_post_url( 'bap_export', array( 'type' => 'inventory', 'format' => 'xlsx' ) ), 'bap_export_inventory', '_wpnonce' );
		echo '<a class="bap-btn bap-btn-outline" href="' . esc_url( $csv ) . '">' . bap_icon( 'download', 15 ) . ' خروجی CSV انبار</a>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<a class="bap-btn bap-btn-outline" href="' . esc_url( $xlsx ) . '">' . bap_icon( 'download', 15 ) . ' خروجی Excel</a>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}
}

BAP_Module_Inventory::register();
add_action( 'bap_page_actions_bagheri-inventory', array( 'BAP_Module_Inventory', 'page_actions' ) );
