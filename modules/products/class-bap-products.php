<?php
/**
 * Products module: list query, add/edit form handling, variations, bulk actions.
 *
 * All writes go through the WooCommerce CRUD (WC_Product*) — never raw post/meta writes.
 * Every handler is registered with the central dispatcher (BAP_Modules) and protected
 * by a capability check + shared nonce in BAP_Loader::dispatch_admin_post().
 *
 * @package BagheriAdminPanel
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class BAP_Module_Products
 */
class BAP_Module_Products {

	/**
	 * Register admin-post handlers.
	 *
	 * @return void
	 */
	public static function register() {
		BAP_Modules::register_post_handler( 'product_save', array( __CLASS__, 'handle_save' ), 'bap_manage_products' );
		BAP_Modules::register_post_handler( 'product_trash', array( __CLASS__, 'handle_trash' ), 'bap_manage_products' );
		BAP_Modules::register_post_handler( 'product_restore', array( __CLASS__, 'handle_restore' ), 'bap_manage_products' );
		BAP_Modules::register_post_handler( 'product_delete', array( __CLASS__, 'handle_delete' ), 'bap_manage_products' );
		BAP_Modules::register_post_handler( 'product_duplicate', array( __CLASS__, 'handle_duplicate' ), 'bap_manage_products' );
		BAP_Modules::register_post_handler( 'products_bulk', array( __CLASS__, 'handle_bulk' ), 'bap_manage_products' );
		BAP_Modules::register_post_handler( 'product_quick_status', array( __CLASS__, 'handle_quick_status' ), 'bap_manage_products' );
	}

	/**
	 * Whether the current screen is the product editor.
	 *
	 * @return bool
	 */
	public static function is_editor_screen() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- routing check.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		return 'bagheri-product-edit' === $page;
	}

	/**
	 * Enqueue media + editor assets on the product editor.
	 *
	 * @return void
	 */
	public static function enqueue_editor_assets() {
		if ( ! self::is_editor_screen() ) {
			return;
		}
		wp_enqueue_media();
		if ( function_exists( 'wp_enqueue_editor' ) ) {
			wp_enqueue_editor();
		}
	}

	/**
	 * Build the product list query using WP_Query (filters + sort + pagination).
	 *
	 * @param array $args Filters: s, cat, stock, min_price, max_price, status, orderby, order, paged, per.
	 * @return array{ids:int[],total:int}
	 */
	public static function query( $args ) {
		$args = wp_parse_args(
			$args,
			array(
				's'         => '',
				'cat'       => 0,
				'stock'     => '',
				'min_price' => '',
				'max_price' => '',
				'status'    => 'active',
				'orderby'   => 'date',
				'order'     => 'desc',
				'paged'     => 1,
				'per'       => 20,
			)
		);

		$statuses = array(
			'active'  => array( 'publish', 'draft', 'pending', 'private' ),
			'trash'   => array( 'trash' ),
			'publish' => array( 'publish' ),
			'draft'   => array( 'draft' ),
			'pending' => array( 'pending' ),
			'private' => array( 'private' ),
		);
		$post_status = isset( $statuses[ $args['status'] ] ) ? $statuses[ $args['status'] ] : $statuses['active'];

		$q_args = array(
			'post_type'      => 'product',
			'post_status'    => $post_status,
			'posts_per_page' => (int) $args['per'],
			'paged'          => max( 1, (int) $args['paged'] ),
			'fields'         => 'ids',
			'no_found_rows'  => false,
		);

		// ---- Sorting ----
		$order = 'asc' === strtolower( $args['order'] ) ? 'ASC' : 'DESC';
		switch ( $args['orderby'] ) {
			case 'title':
				$q_args['orderby'] = 'title';
				$q_args['order']   = $order;
				break;
			case 'price':
				$q_args['meta_key'] = '_price'; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				$q_args['orderby']  = 'meta_value_num';
				$q_args['order']    = $order;
				break;
			case 'stock':
				$q_args['meta_key'] = '_stock'; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				$q_args['orderby']  = 'meta_value_num';
				$q_args['order']    = $order;
				break;
			case 'sku':
				$q_args['meta_key'] = '_sku'; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				$q_args['orderby']  = 'meta_value';
				$q_args['order']    = $order;
				break;
			case 'popularity':
				$q_args['meta_key'] = 'total_sales'; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				$q_args['orderby']  = 'meta_value_num';
				$q_args['order']    = $order;
				break;
			case 'date':
			default:
				$q_args['orderby'] = 'date';
				$q_args['order']   = $order;
				break;
		}

		// ---- Meta filters ----
		$meta_query = array();

		if ( '' !== $args['stock'] ) {
			if ( 'lowstock' === $args['stock'] ) {
				$low_ids = BAP_Dashboard::low_stock_product_ids( 300 );
				if ( empty( $low_ids ) ) {
					return array( 'ids' => array(), 'total' => 0 );
				}
				$q_args['post__in'] = $low_ids;
			} else {
				$meta_query[] = array(
					'key'   => '_stock_status',
					'value' => sanitize_key( $args['stock'] ),
				);
			}
		}

		if ( '' !== $args['min_price'] || '' !== $args['max_price'] ) {
			$min = '' !== $args['min_price'] ? (float) $args['min_price'] : 0;
			$max = '' !== $args['max_price'] ? (float) $args['max_price'] : 999999999999;
			$meta_query[] = array(
				'key'     => '_price',
				'value'   => array( $min, $max ),
				'compare' => 'BETWEEN',
				'type'    => 'NUMERIC',
			);
		}

		if ( $meta_query ) {
			$q_args['meta_query'] = $meta_query; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
		}

		// ---- Category ----
		if ( (int) $args['cat'] > 0 ) {
			$q_args['tax_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
				array(
					'taxonomy' => 'product_cat',
					'field'    => 'term_id',
					'terms'    => array( (int) $args['cat'] ),
				),
			);
		}

		// ---- Search: title OR SKU (or exact ID) ----
		$search = trim( (string) $args['s'] );
		$where_filter = null;
		if ( '' !== $search ) {
			global $wpdb;
			$like = '%' . $wpdb->esc_like( $search ) . '%';
			$where_filter = static function ( $where ) use ( $wpdb, $like ) {
				if ( is_numeric( $like ) || false === strpos( $where, 'post_type' ) ) {
					// still allow search by ID below.
				}
				$where .= $wpdb->prepare(
					" AND ( {$wpdb->posts}.post_title LIKE %s OR {$wpdb->posts}.post_excerpt LIKE %s OR EXISTS ( SELECT 1 FROM {$wpdb->postmeta} bap_pm WHERE bap_pm.post_id = {$wpdb->posts}.ID AND bap_pm.meta_key = '_sku' AND bap_pm.meta_value LIKE %s ) )",
					$like,
					$like,
					$like
				);
				return $where;
			};
			add_filter( 'posts_where', $where_filter );
		}

		$query = new WP_Query( $q_args );

		if ( $where_filter ) {
			remove_filter( 'posts_where', $where_filter );
		}

		return array(
			'ids'   => array_map( 'intval', (array) $query->posts ),
			'total' => (int) $query->found_posts,
		);
	}

	/**
	 * Load WC product objects for a list of IDs, preserving order.
	 *
	 * @param int[] $ids Product IDs.
	 * @return WC_Product[]
	 */
	public static function load_products( $ids ) {
		$out = array();
		foreach ( $ids as $id ) {
			$p = wc_get_product( $id );
			if ( $p ) {
				$out[] = $p;
			}
		}
		return $out;
	}

	/**
	 * Parse product-category multi-select into term IDs.
	 *
	 * @param mixed $raw Posted value (array of ids or comma list).
	 * @return int[]
	 */
	protected static function parse_term_ids( $raw ) {
		if ( is_string( $raw ) ) {
			$raw = explode( ',', $raw );
		}
		return array_values( array_filter( array_map( 'absint', (array) $raw ) ) );
	}

	/**
	 * Resolve attribute rows from the editor form.
	 *
	 * Each row: attr_id (existing attribute index or ''), attr_name (label or pa_*),
	 * attr_values (comma separated), attr_visible, attr_variation.
	 *
	 * @param array $post Posted data.
	 * @return WC_Product_Attribute[]
	 */
	protected static function build_attributes_from_post( $post ) {
		$names    = isset( $post['attr_name'] ) ? (array) $post['attr_name'] : array();
		$values   = isset( $post['attr_values'] ) ? (array) $post['attr_values'] : array();
		$visible  = isset( $post['attr_visible'] ) ? (array) $post['attr_visible'] : array();
		$variation = isset( $post['attr_variation'] ) ? (array) $post['attr_variation'] : array();
		$taxonomy_in = isset( $post['attr_taxonomy'] ) ? (array) $post['attr_taxonomy'] : array();

		$attrs = array();
		$position = 0;

		foreach ( $names as $i => $raw_name ) {
			$raw_name = trim( sanitize_text_field( (string) $raw_name ) );
			if ( '' === $raw_name ) {
				continue;
			}
			$is_visible   = ! empty( $visible[ $i ] );
			$is_variation = ! empty( $variation[ $i ] );
			$values_raw   = isset( $values[ $i ] ) ? (string) $values[ $i ] : '';
			$value_list   = array_values( array_filter( array_map( 'trim', explode( ',', str_replace( array( '،', "\n" ), ',', $values_raw ) ) ) ) );
			$tax_hint     = isset( $taxonomy_in[ $i ] ) ? sanitize_text_field( (string) $taxonomy_in[ $i ] ) : '';

			$taxonomy = '';
			if ( $tax_hint && taxonomy_exists( $tax_hint ) ) {
				$taxonomy = $tax_hint;
			} elseif ( taxonomy_exists( $raw_name ) ) {
				$taxonomy = $raw_name;
			} else {
				// Match by global attribute label (e.g. "اندازه" → pa_size).
				$attr_id = wc_attribute_taxonomy_id_by_name( $raw_name );
				if ( ! $attr_id ) {
					foreach ( wc_get_attribute_taxonomies() as $tax ) {
						if ( $tax->attribute_label === $raw_name || $tax->attribute_name === $raw_name ) {
							$attr_id = (int) $tax->attribute_id;
							break;
						}
					}
				}
				if ( $attr_id ) {
					$taxonomy = wc_attribute_taxonomy_name_by_id( $attr_id );
				}
			}

			$attribute = new WC_Product_Attribute();
			$attribute->set_position( $position );
			$attribute->set_visible( $is_visible );
			$attribute->set_variation( $is_variation );
			$position++;

			if ( $taxonomy ) {
				$tax_obj = get_taxonomy( $taxonomy );
				$term_ids = array();
				foreach ( $value_list as $value_name ) {
					$term = term_exists( $value_name, $taxonomy );
					if ( ! $term ) {
						$term = wp_insert_term( $value_name, $taxonomy );
					}
					if ( is_array( $term ) && isset( $term['term_id'] ) ) {
						$term_ids[] = (int) $term['term_id'];
					} elseif ( is_int( $term ) ) {
						$term_ids[] = $term;
					}
				}
				if ( empty( $term_ids ) ) {
					// Existing values were posted as ids (select box) for taxonomy attributes.
					$term_ids = array_values( array_filter( array_map( 'absint', explode( ',', $values_raw ) ) ) );
				}
				$attribute->set_id( wc_attribute_taxonomy_id_by_name( $taxonomy ) );
				$attribute->set_name( $taxonomy );
				$attribute->set_options( $term_ids );
				$attribute->set_taxonomy( true );
			} else {
				$attribute->set_id( 0 );
				$attribute->set_name( $raw_name );
				$attribute->set_options( $value_list );
			}
			$attrs[] = $attribute;
		}

		return $attrs;
	}

	/**
	 * Handle product save (create or update), including attributes and variations.
	 *
	 * @return void
	 */
	/** Normalize a unit cost without silently converting invalid input to an empty cost. */
	private static function normalize_unit_cost( $raw ) {
		if ( ! is_string( $raw ) && ! is_numeric( $raw ) ) { return false; }
		$raw = trim( bap_normalize_digits( (string) $raw ) );
		$raw = str_replace( array( ',', '،', ' ', "\xc2\xa0" ), '', $raw );
		if ( '' === $raw ) { return ''; }
		if ( ! preg_match( '/\A[0-9]{1,14}(?:\.[0-9]{1,4})?\z/', $raw ) ) { return false; }
		return $raw;
	}

	public static function handle_save() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified by dispatcher.
		$post = wp_unslash( $_POST );

		$product_id = isset( $post['product_id'] ) ? absint( $post['product_id'] ) : 0;
		$name       = isset( $post['product_name'] ) ? sanitize_text_field( (string) $post['product_name'] ) : '';
		$type       = isset( $post['product_type'] ) ? sanitize_key( $post['product_type'] ) : 'simple';
		$type       = in_array( $type, array( 'simple', 'variable', 'grouped', 'external' ), true ) ? $type : 'simple';

		$back = bap_url( 'product-edit', array( 'id' => $product_id ) );

		if ( '' === $name ) {
			bap_add_error( 'نام محصول نمی‌تواند خالی باشد.' );
			// Keep the user on the form with their input: render happens via redirect with errors is complex,
			// so redirect back with detail.
			bap_redirect_detail( $back, 'error_validation', 'نام محصول را وارد کنید.' );
		}

		// Validate every submitted cost before saving the product or its variations.
		$cost = null;
		if ( in_array( $type, array( 'simple', 'external' ), true ) && array_key_exists( 'bap_unit_cost', $post ) ) {
			$cost = self::normalize_unit_cost( $post['bap_unit_cost'] );
			if ( false === $cost ) { bap_redirect_detail( $back, 'error_validation', 'بهای خرید باید عدد نامنفی با حداکثر چهار رقم اعشار باشد.' ); }
		}
		if ( isset( $post['var_bap_unit_cost'] ) ) {
			if ( ! is_array( $post['var_bap_unit_cost'] ) ) { bap_redirect_detail( $back, 'error_validation', 'بهای خرید متغیرها نامعتبر است.' ); }
			foreach ( $post['var_bap_unit_cost'] as $raw_cost ) {
				if ( false === self::normalize_unit_cost( $raw_cost ) ) { bap_redirect_detail( $back, 'error_validation', 'بهای خرید متغیرها باید عدد نامنفی با حداکثر چهار رقم اعشار باشد.' ); }
			}
		}

		$existing = $product_id ? wc_get_product( $product_id ) : null;
		if ( $product_id && ! $existing ) {
			bap_redirect_detail( bap_url( 'products' ), 'error_not_found' );
		}

		$before = array();

		if ( ! $existing ) {
			switch ( $type ) {
				case 'variable':
					$product = new WC_Product_Variable();
					break;
				case 'grouped':
					$product = new WC_Product_Grouped();
					break;
				case 'external':
					$product = new WC_Product_External();
					break;
				default:
					$product = new WC_Product_Simple();
			}
		} else {
			$product = $existing;
			$before  = array(
				'name'         => $product->get_name(),
				'status'       => $product->get_status(),
				'regular_price'=> $product->get_regular_price(),
				'sale_price'   => $product->get_sale_price(),
				'sku'          => $product->get_sku(),
				'stock'        => $product->get_stock_quantity(),
			);
			// Switching type on an existing product: only allow simple <-> variable safely.
			$current_type = $product->get_type();
			if ( $type !== $current_type ) {
				$classmap = array(
					'simple'   => 'WC_Product_Simple',
					'variable' => 'WC_Product_Variable',
					'grouped'  => 'WC_Product_Grouped',
					'external' => 'WC_Product_External',
				);
				$new_class = $classmap[ $type ];
				$new_product = new $new_class( $product_id );
				// Preserve the ID.
				$product = $new_product;
			}
		}

		$product->set_name( $name );

		$description = isset( $post['product_description'] ) ? wp_kses_post( (string) $post['product_description'] ) : '';
		$short_desc  = isset( $post['product_short_description'] ) ? wp_kses_post( (string) $post['product_short_description'] ) : '';
		$product->set_description( $description );
		$product->set_short_description( $short_desc );

		$status = isset( $post['product_status'] ) ? sanitize_key( $post['product_status'] ) : 'publish';
		$status = in_array( $status, array( 'publish', 'draft', 'pending', 'private' ), true ) ? $status : 'draft';
		$product->set_status( $status );

		$product->set_featured( ! empty( $post['featured'] ) );
		$product->set_catalog_visibility( isset( $post['catalog_visibility'] ) ? sanitize_key( $post['catalog_visibility'] ) : 'visible' );

		$sku = isset( $post['sku'] ) ? trim( sanitize_text_field( (string) $post['sku'] ) ) : '';
		if ( '' !== $sku ) {
			// Ensure SKU uniqueness (ignore self).
			$dup_id = wc_get_product_id_by_sku( $sku );
			if ( $dup_id && (int) $dup_id !== (int) $product->get_id() ) {
				bap_redirect_detail( $back, 'error_validation', sprintf( 'این SKU قبلاً برای محصول «%s» ثبت شده است.', get_the_title( $dup_id ) ) );
			}
		}
		$product->set_sku( $sku );

		// Pricing (simple-only fields; variation/grouped/external handled below).
		if ( in_array( $type, array( 'simple', 'external' ), true ) ) {
			$regular = isset( $post['regular_price'] ) ? bap_sanitize_amount( $post['regular_price'] ) : '';
			$sale    = isset( $post['sale_price'] ) ? bap_sanitize_amount( $post['sale_price'] ) : '';
			if ( '' !== $sale && '' !== $regular && ( (float) $sale >= (float) $regular ) ) {
				bap_redirect_detail( $back, 'error_validation', 'قیمت فروش ویژه باید کمتر از قیمت اصلی باشد.' );
			}
			if ( '' !== $sale && '' === $regular ) {
				$regular = $sale;
			}
			if ( null !== $cost ) { if ( '' === $cost ) { $product->delete_meta_data( '_bap_unit_cost' ); } else { $product->update_meta_data( '_bap_unit_cost', $cost ); } }
			if ( isset( $post['bap_supplier_id'] ) ) {
				$sup_id = absint( $post['bap_supplier_id'] );
				if ( 0 === $sup_id ) { $product->delete_meta_data( '_bap_supplier_id' ); } else { $product->update_meta_data( '_bap_supplier_id', $sup_id ); }
			}
			if ( isset( $post['bap_barcode'] ) ) {
				$barcode = sanitize_text_field( (string) $post['bap_barcode'] );
				if ( '' === $barcode ) { $product->delete_meta_data( '_bap_barcode' ); } else { $product->update_meta_data( '_bap_barcode', $barcode ); }
			}
			if ( isset( $post['bap_brand'] ) ) {
				$brand = sanitize_text_field( (string) $post['bap_brand'] );
				if ( '' === $brand ) { $product->delete_meta_data( '_bap_brand' ); } else { $product->update_meta_data( '_bap_brand', $brand ); }
			}
			if ( isset( $post['bap_model'] ) ) {
				$model = sanitize_text_field( (string) $post['bap_model'] );
				if ( '' === $model ) { $product->delete_meta_data( '_bap_model' ); } else { $product->update_meta_data( '_bap_model', $model ); }
			}
			$product->set_regular_price( $regular );
			$product->set_sale_price( $sale );

			$sale_from = isset( $post['sale_date_from'] ) ? bap_sanitize_date( $post['sale_date_from'] ) : '';
			$sale_to   = isset( $post['sale_date_to'] ) ? bap_sanitize_date( $post['sale_date_to'] ) : '';
			// Datetime strings are interpreted by WC_Data::set_date_prop() in the site's
			// WP timezone; passing numeric timestamps would be treated as UTC and shift
			// the sale window in Tehran (UTC+3:30).
			if ( $sale_to ) {
				$product->set_date_on_sale_to( $sale_to . ' 23:59:59' );
			} else {
				$product->set_date_on_sale_to( null );
			}
			if ( $sale_from ) {
				$product->set_date_on_sale_from( $sale_from . ' 00:00:00' );
			} else {
				$product->set_date_on_sale_from( null );
			}
		}

		// External product fields.
		if ( $type === 'external' ) {
			$product->set_product_url( isset( $post['product_url'] ) ? esc_url_raw( trim( (string) $post['product_url'] ) ) : '' );
			$product->set_button_text( isset( $post['button_text'] ) ? sanitize_text_field( (string) $post['button_text'] ) : '' );
		}

		// Grouped product children.
		if ( $type === 'grouped' ) {
			$children_raw = isset( $post['grouped_products'] ) ? (string) $post['grouped_products'] : '';
			$children     = array_values( array_filter( array_map( 'absint', preg_split( '/[\s,]+/', $children_raw ) ) ) );
			$product->set_children( $children );
		}

		// Inventory.
		$manage_stock = ! empty( $post['manage_stock'] );
		$product->set_manage_stock( $manage_stock );
		if ( $manage_stock ) {
			$qty_raw = isset( $post['stock_quantity'] ) ? bap_sanitize_amount( $post['stock_quantity'] ) : '';
			if ( '' !== $qty_raw && is_numeric( $qty_raw ) ) {
				$qty = (float) $qty_raw;
				if ( $qty < 0 ) {
					$qty = 0;
				}
				$product->set_stock_quantity( $qty );
			}
		}
		$low = isset( $post['low_stock_amount'] ) ? bap_sanitize_amount( $post['low_stock_amount'] ) : '';
		$product->set_low_stock_amount( '' !== $low && is_numeric( $low ) ? (int) $low : '' );

		$stock_status = isset( $post['stock_status'] ) ? sanitize_key( $post['stock_status'] ) : 'instock';
		$product->set_stock_status( in_array( $stock_status, array( 'instock', 'outofstock', 'onbackorder' ), true ) ? $stock_status : 'instock' );

		$backorders = isset( $post['backorders'] ) ? sanitize_key( $post['backorders'] ) : 'no';
		if ( in_array( $backorders, array( 'no', 'notify', 'yes' ), true ) ) {
			$product->set_backorders( $backorders );
		}
		$product->set_sold_individually( ! empty( $post['sold_individually'] ) );

		// Shipping.
		$product->set_virtual( ! empty( $post['virtual'] ) );
		// This store does not sell downloadable products; ignore forged form input.
		$product->set_downloadable( false );
		$weight = isset( $post['weight'] ) ? bap_sanitize_amount( $post['weight'] ) : '';
		$product->set_weight( '' !== $weight ? $weight : '' );
		foreach ( array( 'length', 'width', 'height' ) as $dim ) {
			$val = isset( $post[ $dim ] ) ? bap_sanitize_amount( $post[ $dim ] ) : '';
			$setter = 'set_' . $dim;
			$product->$setter( '' !== $val ? $val : '' );
		}

		// Taxonomy + meta.
		$cats = self::parse_term_ids( isset( $post['product_cats'] ) ? $post['product_cats'] : array() );
		$product->set_category_ids( $cats );

		$tag_string = isset( $post['product_tags'] ) ? sanitize_text_field( (string) $post['product_tags'] ) : '';
		$tags       = array_values( array_filter( array_map( 'trim', explode( ',', str_replace( '،', ',', $tag_string ) ) ) ) );
		$product->set_tag_ids( array() ); // replaced below using term names.
		$product->set_upsell_ids( array_values( array_filter( array_map( 'absint', explode( ',', (string) ( $post['upsell_ids'] ?? '' ) ) ) ) ) );
		$product->set_cross_sell_ids( array_values( array_filter( array_map( 'absint', explode( ',', (string) ( $post['cross_sell_ids'] ?? '' ) ) ) ) ) );

		// Attributes (for variable products).
		if ( $type === 'variable' ) {
			$attrs = self::build_attributes_from_post( $post );
			$product->set_attributes( $attrs );
		}

		// Featured image + gallery.
		$image_id = isset( $post['image_id'] ) ? absint( $post['image_id'] ) : 0;
		$product->set_image_id( $image_id ? $image_id : '' );
		$gallery_raw = isset( $post['gallery_ids'] ) ? (string) $post['gallery_ids'] : '';
		$gallery     = array_values( array_filter( array_map( 'absint', explode( ',', $gallery_raw ) ) ) );
		$product->set_gallery_image_ids( $gallery );

		$product_id = $product->save();

		// Tags: attach by name (creates missing terms) via WP API on the product taxonomy.
		if ( $tags ) {
			wp_set_object_terms( $product_id, $tags, 'product_tag', false );
		} else {
			wp_set_object_terms( $product_id, array(), 'product_tag', false );
		}

		$log_details = array(
			'name' => $name,
			'sku'  => $sku,
			'type' => $type,
		);
		if ( $before ) {
			$log_details = array(
				'before' => $before,
				'after'  => array(
					'name'          => $product->get_name(),
					'status'        => $product->get_status(),
					'regular_price' => $product->get_regular_price(),
					'sale_price'    => $product->get_sale_price(),
					'sku'           => $product->get_sku(),
					'stock'         => $product->get_stock_quantity(),
				),
			);
		}

		BAP_Database::log_activity(
			array(
				'action'      => $before ? 'product_update' : 'product_create',
				'object_type' => 'product',
				'object_id'   => $product_id,
				'title'       => ( $before ? 'ویرایش محصول: ' : 'افزودن محصول: ' ) . $name,
				'details'     => $log_details,
			)
		);

		// Record stock change when stock quantity was changed directly on the form.
		if ( $manage_stock && $before && isset( $before['stock'] ) && null !== $product->get_stock_quantity() ) {
			$old_qty = null === $before['stock'] ? null : (float) $before['stock'];
			$new_qty = (float) $product->get_stock_quantity();
			if ( null !== $old_qty && abs( $new_qty - $old_qty ) > 0.0001 ) {
				BAP_Database::log_stock(
					array(
						'product_id' => $product_id,
						'old_qty'    => $old_qty,
						'new_qty'    => $new_qty,
						'reason'     => 'ویرایش موجودی از فرم محصول',
						'source'     => 'panel',
					)
				);
			}
		}

		// ---- Variations handling ----
		if ( $type === 'variable' && $product instanceof WC_Product_Variable ) {
			self::save_variations( $product, $post );

			if ( ! empty( $post['create_variations'] ) ) {
				$created = self::create_all_variations( $product );
				if ( $created > 0 ) {
					BAP_Database::log_activity(
						array(
							'action'      => 'variation_update',
							'object_type' => 'product',
							'object_id'   => $product_id,
							'title'       => sprintf( 'ساخت %d متغیر برای محصول: %s', $created, $name ),
						)
					);
				}
			}
			WC_Product_Variable::sync( $product_id );
		}

		bap_redirect_detail( bap_url( 'product-edit', array( 'id' => $product_id ) ), 'product_saved' );
	}

	/**
	 * Save per-variation fields posted from the editor.
	 *
	 * @param WC_Product_Variable $product Parent product.
	 * @param array               $post    Posted data.
	 * @return void
	 */
	protected static function save_variations( $product, $post ) {
		$children = $product->get_children();
		if ( empty( $children ) ) {
			return;
		}
		$child_ids = array_map( 'intval', $children );

		foreach ( $child_ids as $vid ) {
			$variation = wc_get_product( $vid );
			if ( ! $variation || ! $variation instanceof WC_Product_Variation ) {
				continue;
			}
			$changed = false;

			if ( isset( $post['var_regular_price'][ $vid ] ) ) {
				$regular = bap_sanitize_amount( $post['var_regular_price'][ $vid ] );
				$sale    = isset( $post['var_sale_price'][ $vid ] ) ? bap_sanitize_amount( $post['var_sale_price'][ $vid ] ) : '';
				if ( '' !== $sale && '' !== $regular && (float) $sale >= (float) $regular ) {
					continue; // skip invalid pair for this variation.
				}
				$variation->set_regular_price( $regular );
				$variation->set_sale_price( $sale );
				$changed = true;
			}

			if ( isset( $post['var_bap_unit_cost'] ) && is_array( $post['var_bap_unit_cost'] ) && array_key_exists( $vid, $post['var_bap_unit_cost'] ) ) {
				$cost = self::normalize_unit_cost( $post['var_bap_unit_cost'][ $vid ] );
				if ( '' === $cost ) { $variation->delete_meta_data( '_bap_unit_cost' ); } else { $variation->update_meta_data( '_bap_unit_cost', $cost ); }
				$changed = true;
			}

			if ( isset( $post['var_sku'][ $vid ] ) ) {
				$sku = trim( sanitize_text_field( (string) $post['var_sku'][ $vid ] ) );
				if ( '' !== $sku ) {
					$dup = wc_get_product_id_by_sku( $sku );
					if ( $dup && (int) $dup !== (int) $vid ) {
						continue;
					}
				}
				$variation->set_sku( $sku );
				$changed = true;
			}

			if ( isset( $post['var_manage_stock'][ $vid ] ) ) {
				$variation->set_manage_stock( true );
				$qty_raw = isset( $post['var_stock'][ $vid ] ) ? bap_sanitize_amount( $post['var_stock'][ $vid ] ) : '';
				if ( '' !== $qty_raw && is_numeric( $qty_raw ) ) {
					$new_qty = max( 0, (float) $qty_raw );
					$old_qty = $variation->get_stock_quantity();
					if ( null !== $old_qty && abs( (float) $old_qty - $new_qty ) > 0.0001 ) {
						BAP_Database::log_stock(
							array(
								'product_id'   => $product->get_id(),
								'variation_id' => $vid,
								'old_qty'      => (float) $old_qty,
								'new_qty'      => $new_qty,
								'reason'       => 'ویرایش موجودی متغیر از فرم محصول',
								'source'       => 'panel',
							)
						);
					}
					$variation->set_stock_quantity( $new_qty );
				}
				$changed = true;
			} elseif ( array_key_exists( 'var_manage_stock_present', $post ) ) {
				// Checkbox lists only post checked values; the hidden marker tells us the list was rendered.
				if ( $variation->managing_stock() ) {
					$variation->set_manage_stock( false );
					$changed = true;
				}
			}

			if ( isset( $post['var_status'][ $vid ] ) ) {
				$st = sanitize_key( $post['var_status'][ $vid ] );
				$variation->set_status( 'publish' === $st ? 'publish' : 'private' );
				$changed = true;
			}
			if ( isset( $post['var_image'][ $vid ] ) ) {
				$img = absint( $post['var_image'][ $vid ] );
				$variation->set_image_id( $img ? $img : '' );
				$changed = true;
			}
			if ( isset( $post['var_description'][ $vid ] ) ) {
				$variation->set_description( wp_kses_post( (string) $post['var_description'][ $vid ] ) );
				$changed = true;
			}

			if ( $changed ) {
				$variation->save();
			}
		}
	}

	/**
	 * Create variations for every combination of variation attributes.
	 *
	 * @param WC_Product_Variable $product Parent.
	 * @return int Number created.
	 */
	public static function create_all_variations( $product ) {
		$attrs = $product->get_attributes();
		$var_attrs = array_filter(
			$attrs,
			static function ( $a ) {
				return $a->get_variation();
			}
		);
		if ( empty( $var_attrs ) ) {
			return 0;
		}
		$values = array();
		foreach ( $var_attrs as $attr ) {
			$options = $attr->is_taxonomy()
				? wc_get_product_terms( $product->get_id(), $attr->get_name(), array( 'fields' => 'slugs' ) )
				: $attr->get_options();
			if ( empty( $options ) ) {
				return 0;
			}
			$values[ $attr->get_name() ] = $options;
		}

		$existing = array();
		foreach ( $product->get_children() as $child_id ) {
			$child = wc_get_product( $child_id );
			if ( $child ) {
				$existing[ wp_json_encode( $child->get_attributes() ) ] = true;
			}
		}

		$combos = array( array() );
		foreach ( $values as $attr_name => $options ) {
			$next = array();
			foreach ( $combos as $combo ) {
				foreach ( $options as $opt ) {
					$c = $combo;
					$c[ $attr_name ] = $opt;
					$next[] = $c;
				}
			}
			$combos = $next;
			if ( count( $combos ) > 200 ) {
				break; // safety cap.
			}
		}

		$created = 0;
		foreach ( $combos as $combo ) {
			if ( isset( $existing[ wp_json_encode( $combo ) ] ) ) {
				continue;
			}
			$variation = new WC_Product_Variation();
			$variation->set_parent_id( $product->get_id() );
			$variation->set_attributes( $combo );
			$variation->set_status( 'publish' );
			$variation->save();
			$created++;
		}
		return $created;
	}

	/**
	 * Trash a product.
	 *
	 * @return void
	 */
	public static function handle_trash() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- dispatcher verified nonce.
		$id = isset( $_REQUEST['id'] ) ? absint( wp_unslash( $_REQUEST['id'] ) ) : 0;
		$product = wc_get_product( $id );
		if ( ! $product ) {
			bap_redirect_notice( bap_url( 'products' ), 'error_not_found' );
		}
		$name = $product->get_name();
		$product->delete( false );
		BAP_Database::log_activity(
			array(
				'action'      => 'product_trash',
				'object_type' => 'product',
				'object_id'   => $id,
				'title'       => 'انتقال محصول به زباله‌دان: ' . $name,
			)
		);
		bap_redirect_notice( bap_url( 'products' ), 'product_trashed' );
	}

	/**
	 * Restore a product from trash (back to draft).
	 *
	 * @return void
	 */
	public static function handle_restore() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- dispatcher verified nonce.
		$id = isset( $_REQUEST['id'] ) ? absint( wp_unslash( $_REQUEST['id'] ) ) : 0;
		$product = wc_get_product( $id, array( 'status' => 'trash' ) );
		if ( ! $product ) {
			// Fallback: some WC versions don't load trashed products by default.
			global $wpdb;
			$exists = $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE ID = %d AND post_type = 'product'", $id ) );
			if ( $exists ) {
				wp_untrash_post( $id );
				wc_delete_product_transients( $id );
				$product = wc_get_product( $id );
			}
		} else {
			$product->set_status( 'draft' );
			$product->save();
		}
		if ( ! $product ) {
			bap_redirect_notice( bap_url( 'products', array( 'status' => 'trash' ) ), 'error_not_found' );
		}
		BAP_Database::log_activity(
			array(
				'action'      => 'product_restore',
				'object_type' => 'product',
				'object_id'   => $id,
				'title'       => 'بازیابی محصول: ' . $product->get_name(),
			)
		);
		bap_redirect_notice( bap_url( 'products' ), 'product_restored' );
	}

	/**
	 * Permanently delete a product (from trash).
	 *
	 * @return void
	 */
	public static function handle_delete() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- dispatcher verified nonce.
		$id = isset( $_REQUEST['id'] ) ? absint( wp_unslash( $_REQUEST['id'] ) ) : 0;
		$product = wc_get_product( $id, array( 'status' => 'trash' ) );
		$name = $product ? $product->get_name() : '#' . $id;
		if ( $product ) {
			$product->delete( true );
		} else {
			// Try direct delete for trashed items not loaded by wc_get_product.
			global $wpdb;
			$post_type = $wpdb->get_var( $wpdb->prepare( "SELECT post_type FROM {$wpdb->posts} WHERE ID = %d", $id ) );
			if ( 'product' === $post_type ) {
				wp_delete_post( $id, true );
			} else {
				bap_redirect_notice( bap_url( 'products', array( 'status' => 'trash' ) ), 'error_not_found' );
			}
		}
		BAP_Database::log_activity(
			array(
				'action'      => 'product_delete',
				'object_type' => 'product',
				'object_id'   => $id,
				'title'       => 'حذف کامل محصول: ' . $name,
			)
		);
		bap_redirect_notice( bap_url( 'products', array( 'status' => 'trash' ) ), 'product_deleted' );
	}

	/**
	 * Duplicate a product using WooCommerce's own duplicate engine.
	 *
	 * @return void
	 */
	public static function handle_duplicate() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- dispatcher verified nonce.
		$id = isset( $_REQUEST['id'] ) ? absint( wp_unslash( $_REQUEST['id'] ) ) : 0;
		$product = wc_get_product( $id );
		if ( ! $product ) {
			bap_redirect_notice( bap_url( 'products' ), 'error_not_found' );
		}

		if ( ! class_exists( 'WC_Admin_Duplicate_Product' ) ) {
			require_once WC()->plugin_path() . '/includes/admin/class-wc-admin-duplicate-product.php';
		}
		$duper     = new WC_Admin_Duplicate_Product();
		$duplicate = $duper->product_duplicate( $product );
		if ( ! $duplicate || ! $duplicate->get_id() ) {
			bap_redirect_notice( bap_url( 'products' ), 'error_generic' );
		}

		BAP_Database::log_activity(
			array(
				'action'      => 'product_duplicate',
				'object_type' => 'product',
				'object_id'   => $duplicate->get_id(),
				'title'       => sprintf( 'کپی محصول «%s» → «%s»', $product->get_name(), $duplicate->get_name() ),
				'details'     => array( 'source' => $id, 'new' => $duplicate->get_id() ),
			)
		);
		bap_redirect_detail( bap_url( 'product-edit', array( 'id' => $duplicate->get_id() ) ), 'product_duplicated' );
	}

	/**
	 * Bulk operations on selected products.
	 *
	 * @return void
	 */
	public static function handle_bulk() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- dispatcher verified nonce.
		$ids    = isset( $_POST['ids'] ) ? array_values( array_filter( array_map( 'absint', (array) wp_unslash( $_POST['ids'] ) ) ) ) : array();
		$action = isset( $_POST['bulk_action'] ) ? sanitize_key( wp_unslash( $_POST['bulk_action'] ) ) : '';
		$percent = isset( $_POST['bulk_price_percent'] ) ? bap_sanitize_amount( wp_unslash( $_POST['bulk_price_percent'] ) ) : '';
		$back_url = isset( $_POST['back_url'] ) ? esc_url_raw( wp_unslash( $_POST['back_url'] ) ) : bap_url( 'products' );
		// phpcs:enable

		if ( empty( $ids ) || '' === $action ) {
			bap_redirect_detail( $back_url, 'error_validation', 'حداقل یک محصول را انتخاب کرده و یک عملیات انتخاب کنید.' );
		}

		$done = 0;
		switch ( $action ) {
			case 'trash':
				foreach ( $ids as $id ) {
					$p = wc_get_product( $id );
					if ( $p && 'trash' !== $p->get_status() ) {
						$p->delete( false );
						$done++;
					}
				}
				break;
			case 'restore':
				foreach ( $ids as $id ) {
					$p = wc_get_product( $id, array( 'status' => 'trash' ) );
					if ( $p ) {
						$p->set_status( 'draft' );
						$p->save();
						$done++;
					} else {
						global $wpdb;
						if ( $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE ID = %d AND post_type='product'", $id ) ) ) {
							wp_untrash_post( $id );
							$done++;
						}
					}
				}
				break;
			case 'delete':
				foreach ( $ids as $id ) {
					$p = wc_get_product( $id, array( 'status' => 'trash' ) );
					if ( $p ) {
						$p->delete( true );
						$done++;
					} else {
						global $wpdb;
						if ( 'product' === $wpdb->get_var( $wpdb->prepare( "SELECT post_type FROM {$wpdb->posts} WHERE ID = %d", $id ) ) ) {
							wp_delete_post( $id, true );
							$done++;
						}
					}
				}
				break;
			case 'publish':
			case 'draft':
			case 'pending':
			case 'private':
				foreach ( $ids as $id ) {
					$p = wc_get_product( $id, array( 'status' => 'trash' ) );
					if ( $p ) {
						$p->set_status( $action );
						$p->save();
						$done++;
					}
				}
				break;
			case 'price_percent':
				if ( '' === $percent || ! is_numeric( $percent ) ) {
					bap_redirect_detail( $back_url, 'error_validation', 'درصد تغییر قیمت را وارد کنید (مثلاً ۱۰ یا ۱۰-).' );
				}
				$factor = 1 + ( (float) $percent / 100 );
				if ( $factor <= 0 ) {
					bap_redirect_detail( $back_url, 'error_validation', 'درصد واردشده نامعتبر است.' );
				}
				foreach ( $ids as $id ) {
					$p = wc_get_product( $id );
					if ( ! $p || $p->is_type( 'variable' ) || $p->is_type( 'grouped' ) ) {
						continue;
					}
					$regular = $p->get_regular_price();
					if ( '' === $regular || ! is_numeric( $regular ) ) {
						continue;
					}
					$new_regular = round( (float) $regular * $factor, wc_get_price_decimals() );
					if ( $new_regular < 0 ) {
						$new_regular = 0;
					}
					$p->set_regular_price( (string) $new_regular );
					$sale = $p->get_sale_price();
					if ( '' !== $sale && is_numeric( $sale ) ) {
						$new_sale = round( (float) $sale * $factor, wc_get_price_decimals() );
						if ( $new_sale < $new_regular ) {
							$p->set_sale_price( (string) $new_sale );
						} else {
							$p->set_sale_price( '' );
						}
					}
					$p->save();
					$done++;
				}
				break;
			default:
				bap_redirect_detail( $back_url, 'error_validation', 'عملیات گروهی نامعتبر است.' );
		}

		BAP_Database::log_activity(
			array(
				'action'      => 'product_bulk',
				'object_type' => 'product',
				'object_id'   => 0,
				'title'       => sprintf( 'عملیات گروهی «%s» روی %d محصول', $action, $done ),
				'details'     => array( 'action' => $action, 'ids' => $ids, 'done' => $done ),
			)
		);

		bap_redirect_detail( $back_url, 'products_bulk_done', sprintf( 'عملیات گروهی روی %s محصول انجام شد.', bap_fa_digits( $done ) ) );
	}

	/**
	 * Quick publish/draft toggle from the list (also used by title row action).
	 *
	 * @return void
	 */
	public static function handle_quick_status() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- dispatcher verified nonce.
		$id = isset( $_REQUEST['id'] ) ? absint( wp_unslash( $_REQUEST['id'] ) ) : 0;
		$to = isset( $_REQUEST['to'] ) ? sanitize_key( wp_unslash( $_REQUEST['to'] ) ) : 'publish';
		$back = bap_url( 'products' );

		$p = wc_get_product( $id );
		if ( ! $p ) {
			bap_redirect_notice( $back, 'error_not_found' );
		}
		if ( ! in_array( $to, array( 'publish', 'draft' ), true ) ) {
			$to = 'publish' === $p->get_status() ? 'draft' : 'publish';
		}
		$old = $p->get_status();
		$p->set_status( $to );
		$p->save();

		BAP_Database::log_activity(
			array(
				'action'      => 'product_update',
				'object_type' => 'product',
				'object_id'   => $id,
				'title'       => sprintf( 'تغییر وضعیت انتشار «%s» از %s به %s', $p->get_name(), $old, $to ),
				'details'     => array( 'before' => array( 'status' => $old ), 'after' => array( 'status' => $to ) ),
			)
		);
		bap_redirect_notice( $back, 'product_published' );
	}

	/**
	 * Page actions for products list (header buttons).
	 *
	 * @return void
	 */
	public static function page_actions_list() {
		echo '<a class="bap-btn bap-btn-accent" href="' . esc_url( bap_url( 'product-edit' ) ) . '">' . bap_icon( 'plus', 16 ) . ' افزودن محصول</a>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * Page actions for product editor.
	 *
	 * @return void
	 */
	public static function page_actions_edit() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		$id = isset( $_GET['id'] ) ? absint( wp_unslash( $_GET['id'] ) ) : 0;
		echo '<a class="bap-btn bap-btn-outline" href="' . esc_url( bap_url( 'products' ) ) . '">بازگشت به فهرست</a>';
		if ( $id ) {
			echo '<a class="bap-btn bap-btn-ghost" target="_blank" rel="noopener" href="' . esc_url( get_permalink( $id ) ) . '">' . bap_icon( 'external', 15 ) . ' مشاهده در سایت</a>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
	}
}

BAP_Module_Products::register();

add_action( 'bap_enqueue_bagheri-product-edit', array( 'BAP_Module_Products', 'enqueue_editor_assets' ) );
add_action( 'bap_page_actions_bagheri-products', array( 'BAP_Module_Products', 'page_actions_list' ) );
add_action( 'bap_page_actions_bagheri-product-edit', array( 'BAP_Module_Products', 'page_actions_edit' ) );
