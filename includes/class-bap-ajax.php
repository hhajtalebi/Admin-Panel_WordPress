<?php
/**
 * AJAX endpoints for the panel.
 *
 * Every handler:
 *  - verifies the `bap_ajax` nonce (BAP_Security::verify_ajax)
 *  - checks a panel capability matching the operation
 *  - validates and sanitizes all input
 *  - returns JSON via wp_send_json_success / wp_send_json_error
 *
 * @package BagheriAdminPanel
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class BAP_Ajax
 */
class BAP_Ajax {

	/**
	 * Singleton instance.
	 *
	 * @var BAP_Ajax|null
	 */
	protected static $instance = null;

	/**
	 * Singleton accessor.
	 *
	 * @return BAP_Ajax
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function init() {
		$handlers = array(
			'get_notifications'    => array( 'bap_view_dashboard', 'get_notifications' ),
			'read_notifications'   => array( 'bap_view_dashboard', 'read_notifications' ),
			'global_search'        => array( 'bap_access_panel', 'global_search' ),
			'check_sku'            => array( 'bap_manage_products', 'check_sku' ),
			'search_products'      => array( 'bap_manage_orders', 'search_products' ),
			'add_order_item'       => array( 'bap_manage_orders', 'add_order_item' ),
			'remove_order_item'    => array( 'bap_manage_orders', 'remove_order_item' ),
			'update_order_qty'     => array( 'bap_manage_orders', 'update_order_qty' ),
			'delete_variation'     => array( 'bap_manage_products', 'delete_variation' ),
			'toggle_variation'     => array( 'bap_manage_products', 'toggle_variation' ),
			'update_stock'         => array( 'bap_manage_inventory', 'update_stock' ),
			'create_variations'    => array( 'bap_manage_products', 'create_variations' ),
			'quick_save_product'   => array( 'bap_manage_products', 'quick_save_product' ),
		);

		foreach ( $handlers as $action => $conf ) {
			add_action(
				'wp_ajax_bap_' . $action,
				function () use ( $conf ) {
					BAP_Security::verify_ajax( $conf[0] );
					$this->{$conf[1]}();
				}
			);
		}
	}

	/**
	 * Error helper: sends JSON error and exits.
	 *
	 * @param string $message Message (Persian).
	 * @param int    $status  HTTP status.
	 * @return void
	 */
	protected function fail( $message, $status = 400 ) {
		wp_send_json_error( array( 'message' => $message ), $status );
	}

	/* ---------------------------------------------------------------------
	 * Notifications
	 * ------------------------------------------------------------------ */

	/**
	 * Return the latest notifications.
	 *
	 * @return void
	 */
	public function get_notifications() {
		$limit = isset( $_POST['limit'] ) ? min( 30, max( 1, absint( wp_unslash( $_POST['limit'] ) ) ) ) : 8;
		$rows  = BAP_Database::get_notifications(
			array(
				'limit'  => $limit,
				'offset' => 0,
			)
		);
		$items = array_map( array( 'BAP_Notifications', 'format_row' ), $rows );
		wp_send_json_success(
			array(
				'items'  => $items,
				'unread' => BAP_Database::count_unread_notifications(),
			)
		);
	}

	/**
	 * Mark notifications read.
	 *
	 * @return void
	 */
	public function read_notifications() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified in init().
		$ids = isset( $_POST['ids'] ) ? sanitize_text_field( wp_unslash( $_POST['ids'] ) ) : 'all';
		if ( 'all' === $ids ) {
			$count = BAP_Database::mark_notifications_read( 'all' );
			BAP_Database::log_activity(
				array(
					'action'      => 'notification_read',
					'object_type' => 'notification',
					'title'       => 'همه اعلان‌ها خوانده شدند',
				)
			);
			wp_send_json_success( array( 'updated' => $count ) );
		}
		$id_list = BAP_Security::id_list( $ids );
		$count   = BAP_Database::mark_notifications_read( $id_list );
		wp_send_json_success( array( 'updated' => $count ) );
	}

	/* ---------------------------------------------------------------------
	 * Global search
	 * ------------------------------------------------------------------ */

	/**
	 * Global quick search: products, orders, customers, posts/pages.
	 *
	 * @return void
	 */
	public function global_search() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified in init().
		$q = isset( $_POST['q'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['q'] ) ) ) : '';
		$q = bap_normalize_digits( $q );
		if ( mb_strlen( $q ) < 2 ) {
			$this->fail( 'عبارت جستجو باید حداقل ۲ حرف باشد.' );
		}

		$out = array(
			'orders'    => array(),
			'products'  => array(),
			'customers' => array(),
			'posts'     => array(),
			'more'      => array(),
		);

		// --- Orders: order number, customer name, phone, email ---
		if ( bap_wc_active() && BAP_Capabilities::user_can( 'bap_manage_orders' ) ) {
			$orders = array();
			// Numeric query: treat as order ID.
			if ( ctype_digit( $q ) ) {
				$found = wc_get_orders(
					array(
						'limit'   => 5,
						'type'    => 'shop_order',
						'status'  => BAP_Dashboard::all_statuses(),
						'include' => array( (int) $q ),
						'return'  => 'objects',
					)
				);
				foreach ( $found as $o ) {
					$orders[ $o->get_id() ] = $o;
				}
			}
			// Text query via WooCommerce's own order search (covers billing name/email/phone and items).
			$found = wc_get_orders(
				array(
					'limit'  => 5,
					'type'   => 'shop_order',
					'status' => BAP_Dashboard::all_statuses(),
					's'      => $q,
					'return' => 'objects',
				)
			);
			foreach ( $found as $o ) {
				$orders[ $o->get_id() ] = $o;
			}
			foreach ( array_slice( $orders, 0, 5 ) as $o ) {
				$out['orders'][] = array(
					'title' => '#' . $o->get_order_number() . ' — ' . bap_order_customer_name( $o ),
					'sub'   => bap_order_status_label( $o->get_status() ) . ' • ' . bap_price_plain( $o->get_total() ) . ' • ' . bap_format_date( $o->get_date_created() ? $o->get_date_created()->getTimestamp() : 0 ),
					'url'   => bap_url( 'order', array( 'id' => $o->get_id() ) ),
				);
			}
			$out['more']['orders'] = bap_url( 'orders', array( 's' => $q ) );
		}

		// --- Products: name + SKU ---
		if ( bap_wc_active() && BAP_Capabilities::user_can( 'bap_manage_products' ) ) {
			$by_id = array();
			$search = wc_get_products(
				array(
					'limit'  => 5,
					'status' => array( 'publish', 'draft', 'pending', 'private' ),
					's'      => $q,
					'return' => 'objects',
				)
			);
			foreach ( $search as $p ) {
				$by_id[ $p->get_id() ] = $p;
			}
			// Exact SKU match.
			$sku_q = wc_get_products(
				array(
					'limit'  => 3,
					'sku'    => $q,
					'status' => array( 'publish', 'draft', 'pending', 'private' ),
					'return' => 'objects',
				)
			);
			foreach ( $sku_q as $p ) {
				$by_id[ $p->get_id() ] = $p;
			}

			// Barcode, brand, or model meta search
			$meta_prods = wc_get_products(
				array(
					'limit'      => 5,
					'status'     => array( 'publish', 'draft', 'pending', 'private' ),
					'meta_query' => array(
						'relation' => 'OR',
						array( 'key' => '_bap_barcode', 'value' => $q, 'compare' => 'LIKE' ),
						array( 'key' => '_bap_brand', 'value' => $q, 'compare' => 'LIKE' ),
						array( 'key' => '_bap_model', 'value' => $q, 'compare' => 'LIKE' ),
					),
					'return'     => 'objects',
				)
			);
			foreach ( $meta_prods as $p ) {
				$by_id[ $p->get_id() ] = $p;
			}
			foreach ( array_slice( $by_id, 0, 5 ) as $p ) {
				$thumb = $p->get_image_id() ? wp_get_attachment_image_url( $p->get_image_id(), 'thumbnail' ) : '';
				$out['products'][] = array(
					'title' => $p->get_name(),
					'sub'   => '# ' . $p->get_id() . ( $p->get_sku() ? ' • SKU: ' . $p->get_sku() : '' ) . ' • ' . bap_price_plain( $p->get_price() ),
					'url'   => bap_url( 'product-edit', array( 'id' => $p->get_id() ) ),
					'thumb' => $thumb ? $thumb : '',
				);
			}
			$out['more']['products'] = bap_url( 'products', array( 's' => $q ) );
		}

		// --- Customers: name, email, phone ---
		if ( BAP_Capabilities::user_can( 'bap_manage_customers' ) ) {
			$users = new WP_User_Query(
				array(
					'number'     => 5,
					'search'     => '*' . $q . '*',
					'search_columns' => array( 'user_login', 'user_email', 'display_name' ),
					'role__in'   => array( 'customer', 'subscriber' ),
				)
			);
			$found_users = array();
			foreach ( $users->get_results() as $u ) {
				$found_users[ $u->ID ] = $u;
			}
			// Phone / billing name search on user meta.
			$meta_users = new WP_User_Query(
				array(
					'number'     => 5,
					'meta_query' => array(
						'relation' => 'OR',
						array( 'key' => 'billing_phone', 'value' => $q, 'compare' => 'LIKE' ),
						array( 'key' => 'billing_first_name', 'value' => $q, 'compare' => 'LIKE' ),
						array( 'key' => 'billing_last_name', 'value' => $q, 'compare' => 'LIKE' ),
					),
				)
			);
			foreach ( $meta_users->get_results() as $u ) {
				$found_users[ $u->ID ] = $u;
			}
			foreach ( array_slice( $found_users, 0, 5 ) as $u ) {
				$phone = get_user_meta( $u->ID, 'billing_phone', true );
				$out['customers'][] = array(
					'title' => $u->display_name ? $u->display_name : $u->user_login,
					'sub'   => ( $u->user_email ? $u->user_email : '' ) . ( $phone ? ' • ' . $phone : '' ),
					'url'   => bap_url( 'customer', array( 'user' => $u->ID ) ),
				);
			}
			$out['more']['customers'] = bap_url( 'customers', array( 's' => $q ) );
		}

		// --- Posts & pages ---
		if ( BAP_Capabilities::user_can( 'bap_manage_content' ) ) {
			$posts = get_posts(
				array(
					'post_type'      => array( 'post', 'page' ),
					'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
					's'              => $q,
					'posts_per_page' => 5,
					'no_found_rows'  => true,
				)
			);
			foreach ( $posts as $post ) {
				$out['posts'][] = array(
					'title' => $post->post_title ? $post->post_title : '(بدون عنوان)',
					'sub'   => ( 'page' === $post->post_type ? 'برگه' : 'نوشته' ) . ' • ' . ( 'publish' === $post->post_status ? 'منتشرشده' : 'پیش‌نویس' ),
					'url'   => bap_url( 'content-edit', array( 'id' => $post->ID ) ),
				);
			}
			$out['more']['posts'] = bap_url( 'content', array( 's' => $q ) );
		}

		wp_send_json_success( $out );
	}

	/* ---------------------------------------------------------------------
	 * Products
	 * ------------------------------------------------------------------ */

	/**
	 * Check whether an SKU is already used by another product/variation.
	 *
	 * @return void
	 */
	public function check_sku() {
		if ( ! bap_wc_active() ) {
			$this->fail( 'ووکامرس فعال نیست.', 503 );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified in init().
		$sku = isset( $_POST['sku'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['sku'] ) ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$product_id = isset( $_POST['product_id'] ) ? absint( wp_unslash( $_POST['product_id'] ) ) : 0;
		if ( '' === $sku ) {
			wp_send_json_success( array( 'exists' => false ) );
		}
		$found_id = wc_get_product_id_by_sku( $sku );
		if ( ! $found_id || (int) $found_id === $product_id ) {
			wp_send_json_success( array( 'exists' => false ) );
		}
		$found = wc_get_product( $found_id );
		wp_send_json_success(
			array(
				'exists' => true,
				'name'   => $found ? $found->get_name() : '',
			)
		);
	}

	/**
	 * Search products for the order editor.
	 *
	 * @return void
	 */
	public function search_products() {
		if ( ! bap_wc_active() ) {
			$this->fail( 'ووکامرس فعال نیست.', 503 );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified in init().
		$q     = isset( $_POST['q'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['q'] ) ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$limit = isset( $_POST['limit'] ) ? min( 20, max( 1, absint( wp_unslash( $_POST['limit'] ) ) ) ) : 8;
		if ( '' === $q ) {
			$this->fail( 'عبارت جستجو را وارد کنید.' );
		}
		$products = wc_get_products(
			array(
				'limit'  => $limit * 2,
				'status' => array( 'publish', 'private' ),
				's'      => $q,
				'return' => 'objects',
			)
		);
		// Also direct SKU lookup.
		$by_sku = wc_get_products(
			array(
				'limit'  => 3,
				'sku'    => $q,
				'status' => array( 'publish', 'private' ),
				'return' => 'objects',
			)
		);
		$seen = array();
		$items = array();
		foreach ( array_merge( $by_sku, $products ) as $p ) {
			if ( ! $p instanceof WC_Product || isset( $seen[ $p->get_id() ] ) ) {
				continue;
			}
			if ( $p->is_type( 'variable' ) ) {
				// Variables need a variation id; skip the parent and list children instead.
				foreach ( $p->get_children() as $child_id ) {
					$child = wc_get_product( $child_id );
					if ( ! $child || isset( $seen[ $child_id ] ) || ! $child->is_purchasable() ) {
						continue;
					}
					$seen[ $child_id ] = true;
					$items[] = array(
						'id'    => $child_id,
						'title' => $child->get_name(),
						'sub'   => ( $child->get_sku() ? $child->get_sku() . ' • ' : '' ) . bap_price_plain( $child->get_price() ) . ' • موجودی: ' . ( $child->managing_stock() ? (int) $child->get_stock_quantity() : '—' ),
						'thumb' => $child->get_image_id() ? wp_get_attachment_image_url( $child->get_image_id(), 'thumbnail' ) : '',
					);
					if ( count( $items ) >= $limit ) {
						break 2;
					}
				}
				continue;
			}
			$seen[ $p->get_id() ] = true;
			$items[] = array(
				'id'    => $p->get_id(),
				'title' => $p->get_name(),
				'sub'   => ( $p->get_sku() ? $p->get_sku() . ' • ' : '' ) . bap_price_plain( $p->get_price() ) . ' • موجودی: ' . ( $p->managing_stock() ? (int) $p->get_stock_quantity() : '—' ),
				'thumb' => $p->get_image_id() ? wp_get_attachment_image_url( $p->get_image_id(), 'thumbnail' ) : '',
			);
			if ( count( $items ) >= $limit ) {
				break;
			}
		}
		wp_send_json_success( array( 'items' => $items ) );
	}

	/**
	 * Quick-save a single product field from the product list (e.g. toggle publish).
	 *
	 * @return void
	 */
	public function quick_save_product() {
		if ( ! bap_wc_active() ) {
			$this->fail( 'ووکامرس فعال نیست.', 503 );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified in init().
		$product_id = isset( $_POST['product_id'] ) ? absint( wp_unslash( $_POST['product_id'] ) ) : 0;
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$field = isset( $_POST['field'] ) ? sanitize_key( wp_unslash( $_POST['field'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$value = isset( $_POST['value'] ) ? sanitize_text_field( wp_unslash( $_POST['value'] ) ) : '';

		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			$this->fail( 'محصول یافت نشد.', 404 );
		}

		if ( 'sku' === $field ) {
			if ( ! current_user_can( 'edit_post', $product_id ) || ! $product->is_type( 'simple' ) || 'trash' === $product->get_status() ) {
				$this->fail( 'ویرایش سریع شناسه برای این محصول مجاز نیست.', 403 );
			}
			$expected = isset( $_POST['expected'] ) ? sanitize_text_field( wp_unslash( $_POST['expected'] ) ) : null; // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$old = (string) $product->get_sku( 'edit' );
			if ( null === $expected || $old !== $expected ) {
				$this->fail( 'شناسه از زمان باز شدن صفحه تغییر کرده است؛ صفحه را تازه‌سازی کنید.', 409 );
			}
			if ( strlen( $value ) > 100 ) { $this->fail( 'شناسه کالا بیش از حد طولانی است.' ); }
			try {
				$product->set_sku( $value );
				$product->save();
			} catch ( WC_Data_Exception $e ) {
				$this->fail( 'شناسه کالا نامعتبر یا تکراری است.' );
			}
			BAP_Database::log_activity( array( 'action' => 'product_update', 'object_type' => 'product', 'object_id' => $product_id, 'title' => 'ویرایش سریع شناسه کالا: ' . $product->get_name(), 'details' => array( 'before' => array( 'sku' => $old ), 'after' => array( 'sku' => $product->get_sku( 'edit' ) ) ) ) );
			wp_send_json_success( array( 'sku' => (string) $product->get_sku( 'edit' ) ) );
		}

		if ( 'regular_price' === $field ) {
			if ( ! current_user_can( 'edit_post', $product_id ) || ! $product->is_type( 'simple' ) || 'trash' === $product->get_status() ) {
				$this->fail( 'ویرایش سریع قیمت برای این محصول مجاز نیست.', 403 );
			}
			$expected = isset( $_POST['expected'] ) ? sanitize_text_field( wp_unslash( $_POST['expected'] ) ) : null; // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$old = (string) $product->get_regular_price( 'edit' );
			if ( null === $expected || $expected !== $old ) {
				$this->fail( 'قیمت از زمان باز شدن صفحه تغییر کرده است؛ صفحه را تازه‌سازی کنید.', 409 );
			}
			$raw = str_replace( array( ',', '٬', ' ' ), '', bap_normalize_digits( $value ) );
			$raw = str_replace( '٫', '.', $raw );
			if ( ! preg_match( '/\A\d{1,12}(?:\.\d{1,4})?\z/', $raw ) ) {
				$this->fail( 'قیمت باید یک عدد نامنفی معتبر باشد.' );
			}
			$price = wc_format_decimal( $raw );
			$sale = $product->get_sale_price( 'edit' );
			if ( '' !== $sale && (float) $sale >= (float) $price ) {
				$this->fail( 'قیمت اصلی باید بیشتر از قیمت فروش ویژه موجود باشد؛ ابتدا قیمت ویژه را ویرایش کنید.' );
			}
			$product->set_regular_price( $price );
			$product->save();
			BAP_Database::log_activity( array( 'action' => 'product_update', 'object_type' => 'product', 'object_id' => $product_id, 'title' => 'ویرایش سریع قیمت محصول: ' . $product->get_name(), 'details' => array( 'before' => array( 'regular_price' => $old ), 'after' => array( 'regular_price' => $product->get_regular_price( 'edit' ) ) ) ) );
			wp_send_json_success( array( 'regular_price' => (string) $product->get_regular_price( 'edit' ), 'price_html' => wp_kses_post( $product->get_price_html() ) ) );
		}

		if ( 'status' === $field ) {
			$allowed = array( 'publish' => 'publish', 'draft' => 'draft', 'pending' => 'pending', 'private' => 'private' );
			if ( ! isset( $allowed[ $value ] ) ) {
				$this->fail( 'وضعیت نامعتبر است.' );
			}
			$old = $product->get_status();
			$product->set_status( $allowed[ $value ] );
			$product->save();
			BAP_Database::log_activity(
				array(
					'action'      => 'product_update',
					'object_type' => 'product',
					'object_id'   => $product_id,
					'title'       => 'تغییر وضعیت انتشار محصول: ' . $product->get_name(),
					'details'     => array(
						'before' => array( 'status' => $old ),
						'after'  => array( 'status' => $product->get_status() ),
					),
				)
			);
			wp_send_json_success( array( 'status' => $product->get_status() ) );
		}

		$this->fail( 'فیلد پشتیبانی نمی‌شود.' );
	}

	/**
	 * Delete (force) a variation.
	 *
	 * @return void
	 */
	public function delete_variation() {
		if ( ! bap_wc_active() ) {
			$this->fail( 'ووکامرس فعال نیست.', 503 );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified in init().
		$variation_id = isset( $_POST['variation_id'] ) ? absint( wp_unslash( $_POST['variation_id'] ) ) : 0;
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$product_id = isset( $_POST['product_id'] ) ? absint( wp_unslash( $_POST['product_id'] ) ) : 0;

		$variation = wc_get_product( $variation_id );
		if ( ! $variation || ! $variation->is_type( 'variation' ) || ( $product_id && (int) $variation->get_parent_id() !== $product_id ) ) {
			$this->fail( 'متغیر یافت نشد.', 404 );
		}
		$name = $variation->get_name();
		$variation->delete( true );

		BAP_Database::log_activity(
			array(
				'action'      => 'variation_update',
				'object_type' => 'product',
				'object_id'   => $product_id,
				'title'       => 'حذف متغیر محصول: ' . $name,
			)
		);
		wp_send_json_success( array( 'deleted' => true ) );
	}

	/**
	 * Enable/disable a variation (private = disabled).
	 *
	 * @return void
	 */
	public function toggle_variation() {
		if ( ! bap_wc_active() ) {
			$this->fail( 'ووکامرس فعال نیست.', 503 );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified in init().
		$variation_id = isset( $_POST['variation_id'] ) ? absint( wp_unslash( $_POST['variation_id'] ) ) : 0;
		$variation    = wc_get_product( $variation_id );
		if ( ! $variation || ! $variation->is_type( 'variation' ) ) {
			$this->fail( 'متغیر یافت نشد.', 404 );
		}
		$enabled = 'publish' === $variation->get_status( 'edit' );
		$variation->set_status( $enabled ? 'private' : 'publish' );
		$variation->save();
		wp_send_json_success( array( 'enabled' => ! $enabled ) );
	}

	/* ---------------------------------------------------------------------
	 * Orders
	 * ------------------------------------------------------------------ */

	/**
	 * Add a product to an order.
	 *
	 * @return void
	 */
	public function add_order_item() {
		if ( ! bap_wc_active() ) {
			$this->fail( 'ووکامرس فعال نیست.', 503 );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified in init().
		$order_id   = isset( $_POST['order_id'] ) ? absint( wp_unslash( $_POST['order_id'] ) ) : 0;
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$product_id = isset( $_POST['product_id'] ) ? absint( wp_unslash( $_POST['product_id'] ) ) : 0;
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$qty        = isset( $_POST['qty'] ) ? (float) bap_sanitize_amount( wp_unslash( $_POST['qty'] ) ) : 0;

		$order = wc_get_order( $order_id );
		if ( ! $order || $order instanceof WC_Order_Refund ) {
			$this->fail( 'سفارش یافت نشد.', 404 );
		}
		$product = wc_get_product( $product_id );
		if ( ! $product || $product->is_type( 'variable' ) ) {
			$this->fail( 'محصول قابل افزودن به سفارش یافت نشد.' );
		}
		if ( $qty <= 0 ) {
			$this->fail( 'تعداد باید بزرگ‌تر از صفر باشد.' );
		}
		if ( ! $product->is_purchasable() ) {
			$this->fail( 'این محصول قابل فروش نیست.' );
		}

		try {
			$item_id = $order->add_product( $product, $qty );
			if ( ! $item_id ) {
				$this->fail( 'افزودن محصول به سفارش ناموفق بود.' );
			}
			$order->calculate_totals();
			$order->add_order_note(
				sprintf(
					'محصول به سفارش اضافه شد: %s × %s (از طریق پنل باقری)',
					$product->get_name(),
					bap_fa_digits( wc_format_decimal( $qty, 0 ) )
				),
				false,
				false
			);
			$order->save();

			BAP_Database::log_activity(
				array(
					'action'      => 'order_item_add',
					'object_type' => 'order',
					'object_id'   => $order->get_id(),
					'title'       => sprintf( 'افزودن محصول به سفارش #%s: %s', $order->get_order_number(), $product->get_name() ),
					'details'     => array( 'product_id' => $product_id, 'qty' => $qty, 'item_id' => $item_id ),
				)
			);
			wp_send_json_success( array( 'item_id' => (int) $item_id ) );
		} catch ( Exception $e ) {
			$this->fail( 'خطا در افزودن محصول: ' . $e->getMessage(), 500 );
		}
	}

	/**
	 * Remove a line item from an order.
	 *
	 * @return void
	 */
	public function remove_order_item() {
		if ( ! bap_wc_active() ) {
			$this->fail( 'ووکامرس فعال نیست.', 503 );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified in init().
		$order_id = isset( $_POST['order_id'] ) ? absint( wp_unslash( $_POST['order_id'] ) ) : 0;
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$item_id  = isset( $_POST['item_id'] ) ? absint( wp_unslash( $_POST['item_id'] ) ) : 0;

		$order = wc_get_order( $order_id );
		if ( ! $order || $order instanceof WC_Order_Refund ) {
			$this->fail( 'سفارش یافت نشد.', 404 );
		}
		$item = $order->get_item( $item_id, false );
		if ( ! $item || ! $item instanceof WC_Order_Item_Product ) {
			$this->fail( 'محصول در این سفارش یافت نشد.', 404 );
		}
		$item_name = $item->get_name();
		$qty       = $item->get_quantity();

		// If stock was reduced for this order, restore the removed quantity.
		$reduced = $item->get_meta( '_reduced_stock' );
		if ( $reduced && $order->get_data_store()->get_stock_reduced( $order->get_id() ) ) {
			$product = $item->get_product();
			if ( $product && $product->managing_stock() ) {
				wc_update_product_stock( $product, (int) $reduced, 'increase' );
				BAP_Database::log_stock(
					array(
						'product_id'   => $item->get_product_id(),
						'variation_id' => $item->get_variation_id(),
						'old_qty'      => (float) $product->get_stock_quantity() - (float) $reduced,
						'new_qty'      => (float) $product->get_stock_quantity(),
						'reason'       => sprintf( 'حذف محصول از سفارش #%s', $order->get_order_number() ),
						'source'       => 'order',
						'order_id'     => $order->get_id(),
					)
				);
			}
		}

		$order->remove_item( $item_id );
		$order->calculate_totals();
		$order->add_order_note(
			sprintf( 'محصول از سفارش حذف شد: %s × %s (از طریق پنل باقری)', $item_name, bap_fa_digits( $qty ) ),
			false,
			false
		);
		$order->save();

		BAP_Database::log_activity(
			array(
				'action'      => 'order_item_remove',
				'object_type' => 'order',
				'object_id'   => $order->get_id(),
				'title'       => sprintf( 'حذف محصول از سفارش #%s: %s', $order->get_order_number(), $item_name ),
				'details'     => array( 'item_id' => $item_id, 'qty' => $qty ),
			)
		);
		wp_send_json_success( array( 'removed' => true ) );
	}

	/**
	 * Update a line item's quantity on an order (recalculating line totals).
	 *
	 * @return void
	 */
	public function update_order_qty() {
		if ( ! bap_wc_active() ) {
			$this->fail( 'ووکامرس فعال نیست.', 503 );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified in init().
		$order_id = isset( $_POST['order_id'] ) ? absint( wp_unslash( $_POST['order_id'] ) ) : 0;
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$item_id  = isset( $_POST['item_id'] ) ? absint( wp_unslash( $_POST['item_id'] ) ) : 0;
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$qty      = isset( $_POST['qty'] ) ? (float) bap_sanitize_amount( wp_unslash( $_POST['qty'] ) ) : 0;

		$order = wc_get_order( $order_id );
		if ( ! $order || $order instanceof WC_Order_Refund ) {
			$this->fail( 'سفارش یافت نشد.', 404 );
		}
		$item = $order->get_item( $item_id, false );
		if ( ! $item || ! $item instanceof WC_Order_Item_Product ) {
			$this->fail( 'محصول در این سفارش یافت نشد.', 404 );
		}
		if ( $qty <= 0 ) {
			$this->fail( 'تعداد باید بزرگ‌تر از صفر باشد.' );
		}
		$old_qty = $item->get_quantity();
		$unit    = $old_qty > 0 ? ( (float) $item->get_subtotal() / $old_qty ) : (float) $item->get_subtotal();
		$unit_t  = $old_qty > 0 ? ( (float) $item->get_total() / $old_qty ) : (float) $item->get_total();

		$item->set_quantity( $qty );
		$item->set_subtotal( $unit * $qty );
		$item->set_total( $unit_t * $qty );
		$item->save();

		$order->calculate_totals();
		$order->add_order_note(
			sprintf( 'تعداد «%s» از %s به %s تغییر یافت (از طریق پنل باقری)', $item->get_name(), bap_fa_digits( $old_qty ), bap_fa_digits( $qty ) ),
			false,
			false
		);
		$order->save();

		BAP_Database::log_activity(
			array(
				'action'      => 'order_item_qty',
				'object_type' => 'order',
				'object_id'   => $order->get_id(),
				'title'       => sprintf( 'تغییر تعداد سفارش #%s: %s', $order->get_order_number(), $item->get_name() ),
				'details'     => array( 'item_id' => $item_id, 'before' => $old_qty, 'after' => $qty ),
			)
		);
		wp_send_json_success(
			array(
				'qty'   => $qty,
				'total' => $order->get_total(),
			)
		);
	}

	/* ---------------------------------------------------------------------
	 * Inventory
	 * ------------------------------------------------------------------ */

	/**
	 * Update a product's or variation's stock level with a logged reason.
	 *
	 * @return void
	 */
	public function update_stock() {
		if ( ! bap_wc_active() ) {
			$this->fail( 'ووکامرس فعال نیست.', 503 );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified in init().
		$product_id   = isset( $_POST['product_id'] ) ? absint( wp_unslash( $_POST['product_id'] ) ) : 0;
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$variation_id = isset( $_POST['variation_id'] ) ? absint( wp_unslash( $_POST['variation_id'] ) ) : 0;
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$operation    = isset( $_POST['operation'] ) ? sanitize_key( wp_unslash( $_POST['operation'] ) ) : 'set';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$qty_raw      = isset( $_POST['qty'] ) ? bap_sanitize_amount( wp_unslash( $_POST['qty'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$reason       = isset( $_POST['reason'] ) ? sanitize_text_field( wp_unslash( $_POST['reason'] ) ) : '';

		if ( ! in_array( $operation, array( 'set', 'increase', 'decrease' ), true ) ) {
			$this->fail( 'عملیات نامعتبر است.' );
		}
		if ( '' === $qty_raw || ! is_numeric( $qty_raw ) ) {
			$this->fail( 'مقدار موجودی معتبر نیست.' );
		}
		$qty = (float) $qty_raw;
		if ( $qty < 0 ) {
			$this->fail( 'مقدار موجودی نمی‌تواند منفی باشد.' );
		}
		if ( '' === trim( $reason ) ) {
			$this->fail( 'ثبت دلیل تغییر موجودی الزامی است.' );
		}

		$target_id = $variation_id ? $variation_id : $product_id;
		$product   = wc_get_product( $target_id );
		if ( ! $product ) {
			$this->fail( 'محصول یافت نشد.', 404 );
		}
		if ( ! $product->managing_stock() ) {
			$this->fail( 'مدیریت موجودی برای این محصول فعال نیست. ابتدا از صفحه ویرایش محصول، «مدیریت موجودی» را فعال کنید.' );
		}
		$quick = isset( $_POST['quick_list'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['quick_list'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( $quick && ( $variation_id || ! $product->is_type( 'simple' ) || 'trash' === $product->get_status() || ! current_user_can( 'edit_post', $target_id ) || ! in_array( $operation, array( 'increase', 'decrease' ), true ) || 1.0 !== $qty ) ) {
			$this->fail( 'تغییر سریع موجودی برای این محصول مجاز نیست.', 403 );
		}

		$old = $product->get_stock_quantity();
		$old = null === $old ? null : (float) $old;

		if ( 'set' === $operation ) {
			$new = wc_update_product_stock( $product, $qty, 'set' );
		} elseif ( 'increase' === $operation ) {
			$new = wc_update_product_stock( $product, $qty, 'increase' );
		} else {
			$new = wc_update_product_stock( $product, $qty, 'decrease' );
		}

		if ( is_wp_error( $new ) ) {
			$this->fail( $new->get_error_message(), 500 );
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

		$updated_product = wc_get_product( $target_id );
		$stock_state = bap_product_stock_state( $updated_product );
		wp_send_json_success(
			array(
				'new_qty'      => null === $new ? null : (float) $new,
				'stock_status' => $updated_product->get_stock_status(),
				'stock_label'  => $stock_state['label'],
				'stock_tone'   => $stock_state['tone'],
			)
		);
	}

	/**
	 * Create variations for all attributes of a variable product (used from product editor).
	 *
	 * @return void
	 */
	public function create_variations() {
		if ( ! bap_wc_active() ) {
			$this->fail( 'ووکامرس فعال نیست.', 503 );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified in init().
		$product_id = isset( $_POST['product_id'] ) ? absint( wp_unslash( $_POST['product_id'] ) ) : 0;
		$product    = wc_get_product( $product_id );
		if ( ! $product || ! $product->is_type( 'variable' ) ) {
			$this->fail( 'محصول متغیر یافت نشد.', 404 );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$attrs = $product->get_attributes();
		$var_attrs = array_filter(
			$attrs,
			static function ( $a ) {
				return $a->get_variation();
			}
		);
		if ( empty( $var_attrs ) ) {
			$this->fail( 'ابتدا حداقل یک ویژگی با گزینه «استفاده برای تنوع» تعریف کنید.' );
		}

		$values = array();
		foreach ( $var_attrs as $attr ) {
			$options = $attr->is_taxonomy() ? wc_get_product_terms( $product_id, $attr->get_name(), array( 'fields' => 'slugs' ) ) : $attr->get_options();
			if ( empty( $options ) ) {
				$this->fail( sprintf( 'ویژگی «%s» گزینه‌ای ندارد.', $attr->get_name() ) );
			}
			$values[ $attr->get_name() ] = $options;
		}

		$existing = array();
		foreach ( $product->get_children() as $child_id ) {
			$child = wc_get_product( $child_id );
			if ( $child ) {
				$key = wp_json_encode( $child->get_attributes() );
				$existing[ $key ] = true;
			}
		}

		$created = 0;
		foreach ( self::cartesian( $values ) as $combo ) {
			$key = wp_json_encode( $combo );
			if ( isset( $existing[ $key ] ) ) {
				continue;
			}
			$variation = new WC_Product_Variation();
			$variation->set_parent_id( $product_id );
			$variation->set_attributes( $combo );
			$variation->set_status( 'publish' );
			$variation->set_manage_stock( false );
			$variation->save();
			$created++;
		}

		WC_Product_Variable::sync( $product_id );

		BAP_Database::log_activity(
			array(
				'action'      => 'variation_update',
				'object_type' => 'product',
				'object_id'   => $product_id,
				'title'       => sprintf( 'ساخت %d متغیر برای محصول: %s', $created, $product->get_name() ),
			)
		);

		wp_send_json_success( array( 'created' => $created ) );
	}

	/**
	 * Cartesian product of attribute value arrays.
	 *
	 * @param array $arrays name => values[].
	 * @param array $acc    Accumulator.
	 * @return array[] Each combo is name => value.
	 */
	protected static function cartesian( $arrays, $acc = array() ) {
		if ( empty( $arrays ) ) {
			return array( $acc );
		}
		$key    = array_key_first( $arrays );
		$values = $arrays[ $key ];
		unset( $arrays[ $key ] );
		$out = array();
		foreach ( $values as $value ) {
			$next      = $acc;
			$next[ $key ] = $value;
			foreach ( self::cartesian( $arrays, $next ) as $combo ) {
				$out[] = $combo;
			}
		}
		return $out;
	}
}
