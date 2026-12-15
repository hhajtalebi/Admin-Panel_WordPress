<?php
/**
 * Suppliers & Purchase Orders management.
 *
 * Implements:
 * - Suppliers directory (name, company, phone, email, address, notes)
 * - Purchase orders (invoices) tracking incoming goods from suppliers
 * - Increases stock levels in WooCommerce via wc_update_product_stock()
 * - Updates product historical unit cost (_bap_unit_cost)
 * - Logs all inventory changes to {$wpdb->prefix}stock_changes_bap
 *
 * @package BagheriAdminPanel
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class BAP_Suppliers
 */
class BAP_Suppliers {

	/**
	 * Table name for suppliers.
	 *
	 * @return string
	 */
	public static function suppliers_table() {
		global $wpdb;
		return $wpdb->prefix . 'bap_suppliers';
	}

	/**
	 * Table name for purchase orders.
	 *
	 * @return string
	 */
	public static function purchase_orders_table() {
		global $wpdb;
		return $wpdb->prefix . 'bap_purchase_orders';
	}

	/**
	 * Table name for purchase order items.
	 *
	 * @return string
	 */
	public static function purchase_items_table() {
		global $wpdb;
		return $wpdb->prefix . 'bap_purchase_items';
	}

	/**
	 * Install database tables.
	 *
	 * @return void
	 */
	public static function install_tables() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset_collate = $wpdb->get_charset_collate();
		$t_suppliers     = self::suppliers_table();
		$t_orders        = self::purchase_orders_table();
		$t_items         = self::purchase_items_table();

		$sql_suppliers = "CREATE TABLE {$t_suppliers} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			name varchar(150) NOT NULL DEFAULT '',
			company varchar(150) NOT NULL DEFAULT '',
			phone varchar(50) NOT NULL DEFAULT '',
			email varchar(100) NOT NULL DEFAULT '',
			address text NULL,
			notes text NULL,
			created_gmt datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY name (name),
			KEY phone (phone)
		) {$charset_collate};";

		$sql_orders = "CREATE TABLE {$t_orders} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			supplier_id bigint(20) unsigned NOT NULL DEFAULT 0,
			order_number varchar(60) NOT NULL DEFAULT '',
			status varchar(30) NOT NULL DEFAULT 'received',
			total_cost decimal(20,4) NOT NULL DEFAULT 0,
			invoice_ref varchar(100) NOT NULL DEFAULT '',
			notes text NULL,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			created_gmt datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY supplier_id (supplier_id),
			KEY order_number (order_number),
			KEY created_gmt (created_gmt)
		) {$charset_collate};";

		$sql_items = "CREATE TABLE {$t_items} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			purchase_order_id bigint(20) unsigned NOT NULL DEFAULT 0,
			product_id bigint(20) unsigned NOT NULL DEFAULT 0,
			variation_id bigint(20) unsigned NOT NULL DEFAULT 0,
			product_name varchar(255) NOT NULL DEFAULT '',
			quantity decimal(20,4) NOT NULL DEFAULT 0,
			unit_cost decimal(20,4) NOT NULL DEFAULT 0,
			total_cost decimal(20,4) NOT NULL DEFAULT 0,
			created_gmt datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY purchase_order_id (purchase_order_id),
			KEY product_id (product_id)
		) {$charset_collate};";

		dbDelta( $sql_suppliers );
		dbDelta( $sql_orders );
		dbDelta( $sql_items );
	}

	/**
	 * Query suppliers.
	 *
	 * @param array $args
	 * @return array{rows:array,total:int}
	 */
	public static function query_suppliers( $args = array() ) {
		global $wpdb;
		$args = wp_parse_args(
			$args,
			array(
				'search' => '',
				'limit'  => 20,
				'offset' => 0,
			)
		);

		$table = self::suppliers_table();
		$where = '1=1';
		$prep  = array();

		if ( '' !== $args['search'] ) {
			$like   = '%' . $wpdb->esc_like( $args['search'] ) . '%';
			$where .= ' AND (name LIKE %s OR company LIKE %s OR phone LIKE %s)';
			$prep[] = $like;
			$prep[] = $like;
			$prep[] = $like;
		}

		$total = (int) $wpdb->get_var( $prep ? $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE {$where}", $prep ) : "SELECT COUNT(*) FROM {$table} WHERE {$where}" );

		$prep[] = max( 1, (int) $args['limit'] );
		$prep[] = max( 0, (int) $args['offset'] );
		$rows   = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE {$where} ORDER BY id DESC LIMIT %d OFFSET %d", $prep ), ARRAY_A );

		return array(
			'rows'  => $rows ? $rows : array(),
			'total' => $total,
		);
	}

	/**
	 * Get single supplier by ID.
	 *
	 * @param int $id Supplier ID.
	 * @return array|null
	 */
	public static function get_supplier( $id ) {
		global $wpdb;
		$table = self::suppliers_table();
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d LIMIT 1", $id ), ARRAY_A );
	}

	/**
	 * Query purchase orders with pagination.
	 *
	 * @param array $args
	 * @return array{rows:array,total:int}
	 */
	public static function query_purchase_orders( $args = array() ) {
		global $wpdb;
		$args = wp_parse_args(
			$args,
			array(
				'supplier_id' => 0,
				'search'      => '',
				'limit'       => 20,
				'offset'      => 0,
			)
		);

		$table_po = self::purchase_orders_table();
		$table_s  = self::suppliers_table();
		$where    = '1=1';
		$prep     = array();

		if ( $args['supplier_id'] ) {
			$where .= ' AND po.supplier_id = %d';
			$prep[] = (int) $args['supplier_id'];
		}

		if ( '' !== $args['search'] ) {
			$like   = '%' . $wpdb->esc_like( $args['search'] ) . '%';
			$where .= ' AND (po.order_number LIKE %s OR po.invoice_ref LIKE %s OR s.name LIKE %s)';
			$prep[] = $like;
			$prep[] = $like;
			$prep[] = $like;
		}

		$sql_base = "FROM {$table_po} po LEFT JOIN {$table_s} s ON po.supplier_id = s.id WHERE {$where}";
		$total    = (int) $wpdb->get_var( $prep ? $wpdb->prepare( "SELECT COUNT(*) {$sql_base}", $prep ) : "SELECT COUNT(*) {$sql_base}" );

		$prep[] = max( 1, (int) $args['limit'] );
		$prep[] = max( 0, (int) $args['offset'] );
		$sql    = "SELECT po.*, s.name as supplier_name, s.company as supplier_company {$sql_base} ORDER BY po.id DESC LIMIT %d OFFSET %d";
		$rows   = $wpdb->get_results( $wpdb->prepare( $sql, $prep ), ARRAY_A );

		return array(
			'rows'  => $rows ? $rows : array(),
			'total' => $total,
		);
	}

	/**
	 * Get single purchase order with items.
	 *
	 * @param int $id Purchase order ID.
	 * @return array|null
	 */
	public static function get_purchase_order( $id ) {
		global $wpdb;
		$table_po = self::purchase_orders_table();
		$table_s  = self::suppliers_table();
		$table_i  = self::purchase_items_table();

		$po = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT po.*, s.name as supplier_name, s.company as supplier_company, s.phone as supplier_phone
				 FROM {$table_po} po LEFT JOIN {$table_s} s ON po.supplier_id = s.id
				 WHERE po.id = %d LIMIT 1",
				$id
			),
			ARRAY_A
		);

		if ( ! $po ) {
			return null;
		}

		$po['items'] = $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM {$table_i} WHERE purchase_order_id = %d ORDER BY id ASC", $id ),
			ARRAY_A
		);

		return $po;
	}

	/**
	 * Save or update a supplier.
	 *
	 * @param array $data
	 * @return int Supplier ID or 0 on failure.
	 */
	public static function save_supplier( $data ) {
		global $wpdb;
		$table = self::suppliers_table();
		$id    = isset( $data['id'] ) ? absint( $data['id'] ) : 0;

		$fields = array(
			'name'    => sanitize_text_field( $data['name'] ?? '' ),
			'company' => sanitize_text_field( $data['company'] ?? '' ),
			'phone'   => sanitize_text_field( $data['phone'] ?? '' ),
			'email'   => sanitize_email( $data['email'] ?? '' ),
			'address' => sanitize_textarea_field( $data['address'] ?? '' ),
			'notes'   => sanitize_textarea_field( $data['notes'] ?? '' ),
		);

		if ( empty( $fields['name'] ) ) {
			return 0;
		}

		if ( $id ) {
			$wpdb->update( $table, $fields, array( 'id' => $id ) );
			BAP_Database::log_activity(
				array(
					'action'      => 'supplier_update',
					'object_type' => 'supplier',
					'object_id'   => $id,
					'title'       => 'ویرایش مشخصات تأمین‌کننده: ' . $fields['name'],
					'details'     => $fields,
				)
			);
			return $id;
		}

		$fields['created_gmt'] = current_time( 'mysql', true );
		$wpdb->insert( $table, $fields );
		$new_id = (int) $wpdb->insert_id;

		BAP_Database::log_activity(
			array(
				'action'      => 'supplier_create',
				'object_type' => 'supplier',
				'object_id'   => $new_id,
				'title'       => 'افزودن تأمین‌کننده جدید: ' . $fields['name'],
				'details'     => $fields,
			)
		);

		return $new_id;
	}

	/**
	 * Create a purchase order, receive goods into inventory, and update unit costs.
	 *
	 * @param array $data {
	 *     @type int    $supplier_id
	 *     @type string $invoice_ref
	 *     @type string $notes
	 *     @type array  $items [ [ 'product_id' => int, 'variation_id' => int, 'quantity' => float, 'unit_cost' => float ] ]
	 * }
	 * @return int Purchase Order ID (0 on error).
	 */
	public static function create_purchase_order( $data ) {
		global $wpdb;

		$supplier_id = absint( $data['supplier_id'] ?? 0 );
		$invoice_ref = sanitize_text_field( $data['invoice_ref'] ?? '' );
		$notes       = sanitize_textarea_field( $data['notes'] ?? '' );
		$raw_items   = (array) ( $data['items'] ?? array() );

		if ( empty( $raw_items ) ) {
			return 0;
		}

		$total_order_cost = 0.0;
		$valid_items      = array();

		foreach ( $raw_items as $item ) {
			$pid = absint( $item['product_id'] ?? 0 );
			$vid = absint( $item['variation_id'] ?? 0 );
			$qty = (float) bap_normalize_digits( (string) ( $item['quantity'] ?? 0 ) );
			$cost = (float) bap_normalize_digits( (string) ( $item['unit_cost'] ?? 0 ) );

			if ( $pid <= 0 || $qty <= 0 ) {
				continue;
			}

			$target_id = $vid > 0 ? $vid : $pid;
			$product   = wc_get_product( $target_id );
			if ( ! $product ) {
				continue;
			}

			$line_total = $qty * $cost;
			$total_order_cost += $line_total;

			$valid_items[] = array(
				'product_id'   => $pid,
				'variation_id' => $vid,
				'product_name' => $product->get_name(),
				'quantity'     => $qty,
				'unit_cost'    => $cost,
				'total_cost'   => $line_total,
				'product_obj'  => $product,
			);
		}

		if ( empty( $valid_items ) ) {
			return 0;
		}

		$now          = current_time( 'mysql', true );
		$order_number = 'PO-' . gmdate( 'Ymd' ) . '-' . wp_rand( 1000, 9999 );

		// 1. Insert Purchase Order.
		$wpdb->insert(
			self::purchase_orders_table(),
			array(
				'supplier_id'  => $supplier_id,
				'order_number' => $order_number,
				'status'       => 'received',
				'total_cost'   => $total_order_cost,
				'invoice_ref'  => $invoice_ref,
				'notes'        => $notes,
				'user_id'      => get_current_user_id(),
				'created_gmt'  => $now,
			),
			array( '%d', '%s', '%s', '%f', '%s', '%s', '%d', '%s' )
		);

		$po_id = (int) $wpdb->insert_id;
		if ( ! $po_id ) {
			return 0;
		}

		// 2. Insert items and update WooCommerce inventory & unit costs.
		foreach ( $valid_items as $vitem ) {
			$wpdb->insert(
				self::purchase_items_table(),
				array(
					'purchase_order_id' => $po_id,
					'product_id'        => $vitem['product_id'],
					'variation_id'      => $vitem['variation_id'],
					'product_name'      => $vitem['product_name'],
					'quantity'          => $vitem['quantity'],
					'unit_cost'         => $vitem['unit_cost'],
					'total_cost'        => $vitem['total_cost'],
					'created_gmt'       => $now,
				),
				array( '%d', '%d', '%d', '%s', '%f', '%f', '%f', '%s' )
			);

			/** @var WC_Product $prod */
			$prod = $vitem['product_obj'];
			$old_stock = $prod->managing_stock() ? (float) $prod->get_stock_quantity() : null;

			// Increase stock in WooCommerce.
			if ( function_exists( 'wc_update_product_stock' ) ) {
				wc_update_product_stock( $prod, $vitem['quantity'], 'increase' );
			}

			$new_stock = $prod->managing_stock() ? (float) $prod->get_stock_quantity() : null;

			// Update historical/current unit purchase cost on product if provided.
			if ( $vitem['unit_cost'] > 0 ) {
				$prod->update_meta_data( '_bap_unit_cost', (string) $vitem['unit_cost'] );
				$prod->save();
			}

			// Log to custom stock change table.
			BAP_Database::log_stock(
				array(
					'product_id'   => $vitem['product_id'],
					'variation_id' => $vitem['variation_id'],
					'old_qty'      => $old_stock,
					'new_qty'      => $new_stock,
					'reason'       => sprintf( 'ورود کالا از سفارش خرید #%s (سند: %s)', $order_number, $invoice_ref ? $invoice_ref : '—' ),
					'source'       => 'purchase_order',
					'order_id'     => $po_id,
				)
			);
		}

		BAP_Database::log_activity(
			array(
				'action'      => 'purchase_order_create',
				'object_type' => 'purchase_order',
				'object_id'   => $po_id,
				'title'       => sprintf( 'ثبت ورود کالا و فاکتور خرید %s (مبلغ: %s)', $order_number, bap_price_plain( $total_order_cost ) ),
				'details'     => array(
					'order_number' => $order_number,
					'supplier_id'  => $supplier_id,
					'items_count'  => count( $valid_items ),
					'total_cost'   => $total_order_cost,
				),
			)
		);

		return $po_id;
	}
}
