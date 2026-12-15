<?php
/**
 * Coupons module: CRUD on WooCommerce coupons via the WC_Coupon CRUD API.
 *
 * @package BagheriAdminPanel
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class BAP_Module_Coupons
 */
class BAP_Module_Coupons {

	/**
	 * Register admin-post handlers.
	 *
	 * @return void
	 */
	public static function register() {
		BAP_Modules::register_post_handler( 'coupon_save', array( __CLASS__, 'handle_save' ), 'bap_manage_coupons' );
		BAP_Modules::register_post_handler( 'coupon_delete', array( __CLASS__, 'handle_delete' ), 'bap_manage_coupons' );
		BAP_Modules::register_post_handler( 'coupon_toggle', array( __CLASS__, 'handle_toggle' ), 'bap_manage_coupons' );
	}

	/**
	 * Coupon list query.
	 *
	 * @param array $args s, status (publish|draft|all), paged, per.
	 * @return array{ids:int[],total:int}
	 */
	public static function query( $args ) {
		$args = wp_parse_args(
			$args,
			array(
				's'     => '',
				'status'=> 'all',
				'paged' => 1,
				'per'   => 20,
			)
		);

		$status = 'all' === $args['status'] ? array( 'publish', 'draft', 'pending', 'private' ) : array( $args['status'] );
		if ( ! in_array( $args['status'], array( 'all', 'publish', 'draft' ), true ) ) {
			$status = array( 'publish', 'draft', 'pending', 'private' );
		}

		$q = new WP_Query(
			array(
				'post_type'      => 'shop_coupon',
				'post_status'    => $status,
				'posts_per_page' => (int) $args['per'],
				'paged'          => max( 1, (int) $args['paged'] ),
				'fields'         => 'ids',
				's'              => trim( (string) $args['s'] ),
				'orderby'        => 'date',
				'order'          => 'DESC',
			)
		);

		return array(
			'ids'   => array_map( 'intval', (array) $q->posts ),
			'total' => (int) $q->found_posts,
		);
	}

	/**
	 * Parse a comma-separated ID/name list into clean strings.
	 *
	 * @param mixed $raw Raw value.
	 * @return array
	 */
	protected static function parse_ids( $raw ) {
		if ( is_array( $raw ) ) {
			$raw = implode( ',', $raw );
		}
		return array_values( array_filter( array_map( 'absint', preg_split( '/[\s,،]+/', (string) $raw ) ) ) );
	}

	/**
	 * Parse email list.
	 *
	 * @param mixed $raw Raw value.
	 * @return array
	 */
	protected static function parse_emails( $raw ) {
		$out = array();
		foreach ( preg_split( '/[\s,;،]+/', (string) $raw ) as $email ) {
			$email = sanitize_email( trim( $email ) );
			if ( $email && is_email( $email ) ) {
				$out[] = $email;
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Save (create or update) a coupon.
	 *
	 * @return void
	 */
	public static function handle_save() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- dispatcher verified nonce.
		$post = wp_unslash( $_POST );

		$coupon_id = isset( $post['coupon_id'] ) ? absint( $post['coupon_id'] ) : 0;
		$code      = isset( $post['code'] ) ? sanitize_text_field( (string) $post['code'] ) : '';
		$back      = $coupon_id ? bap_url( 'coupon-edit', array( 'id' => $coupon_id ) ) : bap_url( 'coupon-edit' );

		if ( '' === $code ) {
			bap_redirect_detail( $back, 'error_validation', 'کد کوپن را وارد کنید.' );
		}
		if ( ! preg_match( '/^[A-Za-z0-9_\-\x{0600}-\x{06FF}]+$/u', $code ) ) {
			bap_redirect_detail( $back, 'error_validation', 'کد کوپن فقط می‌تواند شامل حروف، اعداد، خط تیره و زیرخط باشد.' );
		}

		// Uniqueness against other coupons.
		$existing_id = wc_get_coupon_id_by_code( $code );
		if ( $existing_id && (int) $existing_id !== (int) $coupon_id ) {
			bap_redirect_detail( $back, 'error_validation', 'این کد کوپن قبلاً برای کوپن دیگری ثبت شده است.' );
		}

		$coupon = $coupon_id ? new WC_Coupon( $coupon_id ) : new WC_Coupon();
		if ( $coupon_id && ! $coupon->get_id() ) {
			bap_redirect_notice( bap_url( 'coupons' ), 'error_not_found' );
		}
		$is_new = ! $coupon_id;

		$before = array();
		if ( ! $is_new ) {
			$before = array(
				'code'          => $coupon->get_code(),
				'discount_type' => $coupon->get_discount_type(),
				'amount'        => $coupon->get_amount(),
				'status'        => $coupon->get_status(),
			);
		}

		$discount_type = isset( $post['discount_type'] ) ? sanitize_key( $post['discount_type'] ) : 'percent';
		if ( ! in_array( $discount_type, array( 'percent', 'fixed_cart', 'fixed_product' ), true ) ) {
			$discount_type = 'percent';
		}
		$amount = isset( $post['amount'] ) ? bap_sanitize_amount( $post['amount'] ) : '';
		if ( '' === $amount || ! is_numeric( $amount ) || (float) $amount <= 0 ) {
			bap_redirect_detail( $back, 'error_validation', 'مقدار تخفیف باید عددی بزرگ‌تر از صفر باشد.' );
		}
		if ( 'percent' === $discount_type && (float) $amount > 100 ) {
			bap_redirect_detail( $back, 'error_validation', 'درصد تخفیف نمی‌تواند بیشتر از ۱۰۰ باشد.' );
		}

		$coupon->set_code( $code );
		$coupon->set_discount_type( $discount_type );
		$coupon->set_amount( (float) $amount );
		$coupon->set_description( isset( $post['description'] ) ? sanitize_textarea_field( (string) $post['description'] ) : '' );

		// Status.
		$status = isset( $post['status'] ) ? sanitize_key( $post['status'] ) : 'publish';
		$coupon->set_status( in_array( $status, array( 'publish', 'draft', 'pending', 'private' ), true ) ? $status : 'draft' );

		// Expiry date. Pass a plain string: WC_Data::set_date_prop() interprets
		// datetime strings in the site's WP timezone (local end-of-day), whereas a
		// numeric timestamp would be treated as UTC and shift the date in Tehran.
		$expires = isset( $post['date_expires'] ) ? bap_sanitize_date( $post['date_expires'] ) : '';
		if ( $expires ) {
			$coupon->set_date_expires( $expires . ' 23:59:59' );
		} else {
			$coupon->set_date_expires( null );
		}

		// Limits.
		$usage_limit = isset( $post['usage_limit'] ) ? (int) bap_normalize_digits( (string) $post['usage_limit'] ) : 0;
		$coupon->set_usage_limit( $usage_limit > 0 ? $usage_limit : 0 );
		$per_user = isset( $post['usage_limit_per_user'] ) ? (int) bap_normalize_digits( (string) $post['usage_limit_per_user'] ) : 0;
		$coupon->set_usage_limit_per_user( $per_user > 0 ? $per_user : 0 );
		$items_limit = isset( $post['limit_usage_to_x_items'] ) ? (int) bap_normalize_digits( (string) $post['limit_usage_to_x_items'] ) : 0;
		$coupon->set_limit_usage_to_x_items( $items_limit > 0 ? $items_limit : null );

		// Spend thresholds.
		$min = isset( $post['minimum_amount'] ) ? bap_sanitize_amount( $post['minimum_amount'] ) : '';
		$coupon->set_minimum_amount( '' !== $min && is_numeric( $min ) ? (float) $min : '' );
		$max = isset( $post['maximum_amount'] ) ? bap_sanitize_amount( $post['maximum_amount'] ) : '';
		$coupon->set_maximum_amount( '' !== $max && is_numeric( $max ) ? (float) $max : '' );

		// Products / categories.
		$coupon->set_product_ids( self::parse_ids( isset( $post['product_ids'] ) ? $post['product_ids'] : '' ) );
		$coupon->set_excluded_product_ids( self::parse_ids( isset( $post['excluded_product_ids'] ) ? $post['excluded_product_ids'] : '' ) );
		$coupon->set_product_categories( self::parse_ids( isset( $post['product_categories'] ) ? $post['product_categories'] : '' ) );
		$coupon->set_excluded_product_categories( self::parse_ids( isset( $post['excluded_product_categories'] ) ? $post['excluded_product_categories'] : '' ) );
		$coupon->set_email_restrictions( self::parse_emails( isset( $post['email_restrictions'] ) ? $post['email_restrictions'] : '' ) );

		// Flags.
		$coupon->set_individual_use( ! empty( $post['individual_use'] ) );
		$coupon->set_exclude_sale_items( ! empty( $post['exclude_sale_items'] ) );
		$coupon->set_free_shipping( ! empty( $post['free_shipping'] ) );

		$saved_id = $coupon->save();
		if ( ! $saved_id ) {
			bap_redirect_detail( $back, 'error_generic', 'ذخیره کوپن ناموفق بود.' );
		}

		BAP_Database::log_activity(
			array(
				'action'      => $is_new ? 'coupon_create' : 'coupon_update',
				'object_type' => 'coupon',
				'object_id'   => $saved_id,
				'title'       => ( $is_new ? 'ایجاد کوپن: ' : 'ویرایش کوپن: ' ) . $code,
				'details'     => $is_new
					? array( 'code' => $code, 'type' => $discount_type, 'amount' => $amount )
					: array(
						'before' => $before,
						'after'  => array(
							'code'          => $coupon->get_code(),
							'discount_type' => $discount_type,
							'amount'        => $amount,
							'status'        => $coupon->get_status(),
						),
					),
			)
		);

		bap_redirect_detail( bap_url( 'coupon-edit', array( 'id' => $saved_id ) ), 'coupon_saved' );
	}

	/**
	 * Delete a coupon.
	 *
	 * @return void
	 */
	public static function handle_delete() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- dispatcher verified nonce.
		$id = isset( $_REQUEST['id'] ) ? absint( wp_unslash( $_REQUEST['id'] ) ) : 0;
		$coupon = $id ? new WC_Coupon( $id ) : null;
		if ( ! $coupon || ! $coupon->get_id() ) {
			bap_redirect_notice( bap_url( 'coupons' ), 'error_not_found' );
		}
		$code = $coupon->get_code();
		$coupon->delete( true );

		BAP_Database::log_activity(
			array(
				'action'      => 'coupon_delete',
				'object_type' => 'coupon',
				'object_id'   => $id,
				'title'       => 'حذف کوپن: ' . $code,
			)
		);
		bap_redirect_notice( bap_url( 'coupons' ), 'coupon_deleted' );
	}

	/**
	 * Toggle coupon publish/draft.
	 *
	 * @return void
	 */
	public static function handle_toggle() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- dispatcher verified nonce.
		$id = isset( $_REQUEST['id'] ) ? absint( wp_unslash( $_REQUEST['id'] ) ) : 0;
		$coupon = $id ? new WC_Coupon( $id ) : null;
		if ( ! $coupon || ! $coupon->get_id() ) {
			bap_redirect_notice( bap_url( 'coupons' ), 'error_not_found' );
		}
		$new_status = 'publish' === $coupon->get_status() ? 'draft' : 'publish';
		$coupon->set_status( $new_status );
		$coupon->save();

		BAP_Database::log_activity(
			array(
				'action'      => 'coupon_update',
				'object_type' => 'coupon',
				'object_id'   => $id,
				'title'       => sprintf( 'تغییر وضعیت کوپن «%s» به %s', $coupon->get_code(), $new_status ),
			)
		);
		bap_redirect_notice( bap_url( 'coupons' ), 'coupon_saved' );
	}

	/**
	 * Human description of a coupon's discount.
	 *
	 * @param WC_Coupon $coupon Coupon.
	 * @return string
	 */
	public static function describe_discount( $coupon ) {
		$types = wc_get_coupon_types();
		$label = isset( $types[ $coupon->get_discount_type() ] ) ? $types[ $coupon->get_discount_type() ] : $coupon->get_discount_type();
		if ( 'percent' === $coupon->get_discount_type() ) {
			return sprintf( '%s %% %s', bap_fa_digits( wc_format_localized_decimal( $coupon->get_amount() ) ), $label );
		}
		return sprintf( '%s — %s', bap_price_plain( $coupon->get_amount() ), $label );
	}

	/**
	 * Page actions for coupons list.
	 *
	 * @return void
	 */
	public static function page_actions_list() {
		echo '<a class="bap-btn bap-btn-accent" href="' . esc_url( bap_url( 'coupon-edit' ) ) . '">' . bap_icon( 'plus', 15 ) . ' افزودن کوپن</a>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		$csv  = wp_nonce_url( bap_admin_post_url( 'bap_export', array( 'type' => 'coupons' ) ), 'bap_export_coupons', '_wpnonce' );
		echo '<a class="bap-btn bap-btn-outline" href="' . esc_url( $csv ) . '">' . bap_icon( 'download', 15 ) . ' خروجی CSV</a>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * Page actions for coupon editor.
	 *
	 * @return void
	 */
	public static function page_actions_edit() {
		echo '<a class="bap-btn bap-btn-outline" href="' . esc_url( bap_url( 'coupons' ) ) . '">بازگشت به کوپن‌ها</a>';
	}
}

BAP_Module_Coupons::register();
add_action( 'bap_page_actions_bagheri-coupons', array( 'BAP_Module_Coupons', 'page_actions_list' ) );
add_action( 'bap_page_actions_bagheri-coupon-edit', array( 'BAP_Module_Coupons', 'page_actions_edit' ) );
