<?php
/**
 * Product categories module: CRUD on the `product_cat` taxonomy.
 *
 * Uses the standard WordPress taxonomy API (wp_insert_term / wp_update_term / wp_delete_term).
 * Category images are stored in the standard WooCommerce term meta `thumbnail_id`.
 * Display order is stored in a `bap_cat_order` term meta and honoured by the tree listing.
 *
 * @package BagheriAdminPanel
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class BAP_Module_Categories
 */
class BAP_Module_Categories {

	/**
	 * Register admin-post handlers.
	 *
	 * @return void
	 */
	public static function register() {
		BAP_Modules::register_post_handler( 'category_save', array( __CLASS__, 'handle_save' ), 'bap_manage_products' );
		BAP_Modules::register_post_handler( 'category_delete', array( __CLASS__, 'handle_delete' ), 'bap_manage_products' );
		BAP_Modules::register_post_handler( 'category_reorder', array( __CLASS__, 'handle_reorder' ), 'bap_manage_products' );
	}

	/**
	 * Build the full category tree ordered by custom order then name.
	 *
	 * @return array{tree:array,flat:array,count:int}
	 */
	public static function get_tree() {
		$terms = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => false,
				'number'     => 1000,
			)
		);
		if ( is_wp_error( $terms ) ) {
			return array( 'tree' => array(), 'flat' => array(), 'count' => 0 );
		}

		$by_parent = array();
		foreach ( $terms as $term ) {
			$by_parent[ (int) $term->parent ][] = $term;
		}

		$sorter = static function ( $a, $b ) {
			$oa = (int) get_term_meta( $a->term_id, 'bap_cat_order', true );
			$ob = (int) get_term_meta( $b->term_id, 'bap_cat_order', true );
			if ( $oa !== $ob ) {
				return $oa <=> $ob;
			}
			return strcmp( $a->name, $b->name );
		};

		$flat = array();
		$tree = array();
		$walk = static function ( $parent, $depth ) use ( &$walk, &$tree, &$flat, $by_parent, $sorter ) {
			if ( empty( $by_parent[ $parent ] ) ) {
				return;
			}
			$children = $by_parent[ $parent ];
			usort( $children, $sorter );
			foreach ( $children as $term ) {
				$node = array(
					'term'     => $term,
					'depth'    => $depth,
					'image_id' => (int) get_term_meta( $term->term_id, 'thumbnail_id', true ),
					'order'    => (int) get_term_meta( $term->term_id, 'bap_cat_order', true ),
					'children' => array(),
				);
				$flat[] = $node;
				$tree[] = $node; // flat list with depth is easier to render consistently; children filled below.
				$walk( (int) $term->term_id, $depth + 1 );
			}
		};
		$walk( 0, 0 );

		// Orphans (parent deleted but term still pointing to missing parent).
		if ( count( $flat ) < count( $terms ) ) {
			$seen = array();
			foreach ( $flat as $node ) {
				$seen[ (int) $node['term']->term_id ] = true;
			}
			foreach ( $terms as $term ) {
				if ( isset( $seen[ (int) $term->term_id ] ) ) {
					continue;
				}
				$flat[] = array(
					'term'     => $term,
					'depth'    => 0,
					'image_id' => (int) get_term_meta( $term->term_id, 'thumbnail_id', true ),
					'order'    => (int) get_term_meta( $term->term_id, 'bap_cat_order', true ),
					'children' => array(),
				);
			}
		}

		return array( 'tree' => $tree, 'flat' => $flat, 'count' => count( $flat ) );
	}

	/**
	 * Save (create or update) a category.
	 *
	 * @return void
	 */
	public static function handle_save() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- dispatcher verified nonce.
		$post = wp_unslash( $_POST );

		$term_id  = isset( $post['term_id'] ) ? absint( $post['term_id'] ) : 0;
		$name     = isset( $post['name'] ) ? sanitize_text_field( (string) $post['name'] ) : '';
		$slug     = isset( $post['slug'] ) ? sanitize_title( (string) $post['slug'] ) : '';
		$parent   = isset( $post['parent'] ) ? absint( $post['parent'] ) : 0;
		$desc     = isset( $post['description'] ) ? wp_kses_post( (string) $post['description'] ) : '';
		$image_id = isset( $post['image_id'] ) ? absint( $post['image_id'] ) : 0;
		$order    = isset( $post['cat_order'] ) ? (int) bap_normalize_digits( (string) $post['cat_order'] ) : 0;

		$back = bap_url( 'categories' );

		if ( '' === $name ) {
			bap_redirect_detail( $back, 'error_validation', 'نام دسته‌بندی را وارد کنید.' );
		}

		// Parent validation: must exist, not self, and cannot create a loop.
		if ( $parent ) {
			if ( $parent === $term_id ) {
				bap_redirect_detail( $back, 'error_validation', 'دسته‌بندی نمی‌تواند والد خودش باشد.' );
			}
			$parent_term = get_term( $parent, 'product_cat' );
			if ( ! $parent_term || is_wp_error( $parent_term ) ) {
				$parent = 0;
			} elseif ( $term_id ) {
				// Ensure the chosen parent is not a descendant of this term.
				$children = get_term_children( $term_id, 'product_cat' );
				if ( ! is_wp_error( $children ) && in_array( $parent, array_map( 'intval', $children ), true ) ) {
					bap_redirect_detail( $back, 'error_validation', 'نمی‌توان یک زیرمجموعه را به‌عنوان والد انتخاب کرد.' );
				}
			}
		}

		$args = array(
			'name'        => $name,
			'description' => $desc,
			'parent'      => $parent,
		);
		if ( '' !== $slug ) {
			$args['slug'] = $slug;
		}

		if ( $term_id ) {
			$before_term = get_term( $term_id, 'product_cat' );
			if ( ! $before_term || is_wp_error( $before_term ) ) {
				bap_redirect_notice( $back, 'error_not_found' );
			}
			$before = array(
				'name'   => $before_term->name,
				'parent' => (int) $before_term->parent,
				'slug'   => $before_term->slug,
			);
			$result = wp_update_term( $term_id, 'product_cat', $args );
			if ( is_wp_error( $result ) ) {
				bap_redirect_detail( $back, 'error_validation', $result->get_error_message() );
			}
			BAP_Database::log_activity(
				array(
					'action'      => 'category_update',
					'object_type' => 'category',
					'object_id'   => $term_id,
					'title'       => 'ویرایش دسته‌بندی: ' . $name,
					'details'     => array(
						'before' => $before,
						'after'  => array( 'name' => $name, 'parent' => $parent ),
					),
				)
			);
		} else {
			$result = wp_insert_term( $name, 'product_cat', $args );
			if ( is_wp_error( $result ) ) {
				bap_redirect_detail( $back, 'error_validation', $result->get_error_message() );
			}
			$term_id = (int) $result['term_id'];
			BAP_Database::log_activity(
				array(
					'action'      => 'category_create',
					'object_type' => 'category',
					'object_id'   => $term_id,
					'title'       => 'افزودن دسته‌بندی: ' . $name,
				)
			);
		}

		if ( $image_id ) {
			update_term_meta( $term_id, 'thumbnail_id', $image_id );
		} else {
			delete_term_meta( $term_id, 'thumbnail_id' );
		}
		update_term_meta( $term_id, 'bap_cat_order', $order );

		bap_redirect_notice( $back, 'category_saved' );
	}

	/**
	 * Delete a category, optionally moving children to the parent.
	 *
	 * @return void
	 */
	public static function handle_delete() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- dispatcher verified nonce.
		$term_id = isset( $_REQUEST['id'] ) ? absint( wp_unslash( $_REQUEST['id'] ) ) : 0;
		$back    = bap_url( 'categories' );

		$term = get_term( $term_id, 'product_cat' );
		if ( ! $term || is_wp_error( $term ) ) {
			bap_redirect_notice( $back, 'error_not_found' );
		}

		// Delete all descendants first? No — WooCommerce's default deletes only the term; we reparent children to the deleted term's parent.
		$parent   = (int) $term->parent;
		$children = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => false,
				'parent'     => $term_id,
				'fields'     => 'ids',
			)
		);
		if ( ! is_wp_error( $children ) ) {
			foreach ( $children as $child_id ) {
				wp_update_term( (int) $child_id, 'product_cat', array( 'parent' => $parent ) );
			}
		}

		$name   = $term->name;
		$result = wp_delete_term( $term_id, 'product_cat' );
		if ( is_wp_error( $result ) || ! $result ) {
			bap_redirect_notice( $back, 'error_generic' );
		}

		BAP_Database::log_activity(
			array(
				'action'      => 'category_delete',
				'object_type' => 'category',
				'object_id'   => $term_id,
				'title'       => 'حذف دسته‌بندی: ' . $name,
			)
		);
		bap_redirect_notice( $back, 'category_deleted' );
	}

	/**
	 * Move a category up/down among its siblings by rewriting `bap_cat_order`.
	 *
	 * @return void
	 */
	public static function handle_reorder() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- dispatcher verified nonce.
		$term_id = isset( $_REQUEST['id'] ) ? absint( wp_unslash( $_REQUEST['id'] ) ) : 0;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$dir = isset( $_REQUEST['dir'] ) && 'down' === sanitize_key( wp_unslash( $_REQUEST['dir'] ) ) ? 'down' : 'up';
		$back = bap_url( 'categories' );

		$term = get_term( $term_id, 'product_cat' );
		if ( ! $term || is_wp_error( $term ) ) {
			bap_redirect_notice( $back, 'error_not_found' );
		}

		$siblings = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => false,
				'parent'     => (int) $term->parent,
				'number'     => 1000,
			)
		);
		if ( is_wp_error( $siblings ) || count( $siblings ) < 2 ) {
			bap_redirect_notice( $back, 'category_saved' );
		}

		// Normalize current order values to a dense sequence 0..n-1 in current display order.
		usort(
			$siblings,
			static function ( $a, $b ) {
				$oa = (int) get_term_meta( $a->term_id, 'bap_cat_order', true );
				$ob = (int) get_term_meta( $b->term_id, 'bap_cat_order', true );
				if ( $oa !== $ob ) {
					return $oa <=> $ob;
				}
				return strcmp( $a->name, $b->name );
			}
		);

		$ids = array_map(
			static function ( $t ) {
				return (int) $t->term_id;
			},
			$siblings
		);
		$pos = array_search( $term_id, $ids, true );
		if ( false === $pos ) {
			bap_redirect_notice( $back, 'category_saved' );
		}
		$swap = 'up' === $dir ? $pos - 1 : $pos + 1;
		if ( $swap < 0 || $swap >= count( $ids ) ) {
			bap_redirect_notice( $back, 'category_saved' );
		}
		$tmp        = $ids[ $pos ];
		$ids[ $pos ] = $ids[ $swap ];
		$ids[ $swap ] = $tmp;

		foreach ( $ids as $i => $tid ) {
			update_term_meta( $tid, 'bap_cat_order', $i );
		}
		bap_redirect_notice( $back, 'category_saved' );
	}
}

BAP_Module_Categories::register();
