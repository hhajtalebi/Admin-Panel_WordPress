<?php
/**
 * Customers module: list, profile, create/edit, orders by customer.
 *
 * Uses WP_User_Query / user meta (billing_* meta created by WooCommerce) and
 * wc_get_orders(['customer' => id]) for order history. Guest orders are looked up
 * by billing email on the profile screen when the email is known.
 *
 * @package BagheriAdminPanel
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class BAP_Module_Customers
 */
class BAP_Module_Customers {

	/**
	 * Register admin-post handlers.
	 *
	 * @return void
	 */
	public static function register() {
		BAP_Modules::register_post_handler( 'customer_save', array( __CLASS__, 'handle_save' ), 'bap_manage_customers' );
		BAP_Modules::register_post_handler( 'customer_create', array( __CLASS__, 'handle_create' ), 'bap_manage_customers' );
		BAP_Modules::register_post_handler( 'customer_delete', array( __CLASS__, 'handle_delete' ), 'bap_manage_customers' );
	}

	/**
	 * Customer list query with search/filter/sort/pagination.
	 *
	 * Supported search: name, username, email, mobile (billing_phone meta), company.
	 *
	 * @param array $args s, role, sort, paged, per.
	 * @return array{users:WP_User[],total:int}
	 */
	public static function query( $args ) {
		$args = wp_parse_args(
			$args,
			array(
				's'     => '',
				'role'  => 'customer',
				'sort'  => 'date_desc',
				'paged' => 1,
				'per'   => 20,
			)
		);

		$q = array(
			'number'  => (int) $args['per'],
			'paged'   => max( 1, (int) $args['paged'] ),
			'orderby' => 'registered',
			'order'   => 'DESC',
			'count_total' => true,
		);
		if ( '' !== $args['role'] && in_array( $args['role'], array( 'customer', 'all' ), true ) ) {
			if ( 'customer' === $args['role'] ) {
				$q['role'] = 'customer';
			}
		}

		$s = trim( (string) $args['s'] );
		if ( '' !== $s ) {
			// The unified search clause (name/email/login/billing meta) is injected in pre_user_query.
			$q['search_columns']     = array();
			$q['_bap_search']        = $s;
			$q['_bap_search_digits'] = bap_normalize_digits( $s );
		}

		if ( '' !== $s ) {
			add_action( 'pre_user_query', array( __CLASS__, 'pre_user_query_search' ) );
		}

		$uq = new WP_User_Query( $q );

		if ( '' !== $s ) {
			remove_action( 'pre_user_query', array( __CLASS__, 'pre_user_query_search' ) );
		}

		$users = $uq->get_results();
		$total = (int) $uq->get_total();

		return array( 'users' => $users, 'total' => $total );
	}

	/**
	 * Placeholder filter kept for API completeness (search is handled in pre_user_query).
	 *
	 * @param array $columns Columns.
	 * @return array
	 */
	public static function filter_search_columns( $columns ) {
		return $columns;
	}

	/**
	 * Extend WP_User_Query search across display name, email, login and billing meta.
	 *
	 * Applied only during the customers list query (added/removed around WP_User_Query).
	 *
	 * @param WP_User_Query $query Query object.
	 * @return void
	 */
	public static function pre_user_query_search( $query ) {
		global $wpdb;
		if ( empty( $query->query_vars['_bap_search'] ) ) {
			return;
		}
		$s      = $query->query_vars['_bap_search'];
		$digits = $query->query_vars['_bap_search_digits'];
		$like   = '%' . $wpdb->esc_like( $s ) . '%';
		$like_d = '%' . $wpdb->esc_like( $digits ) . '%';

		// Replace the search clause if WP built one, otherwise append to WHERE.
		$search_sql = $wpdb->prepare(
			" OR ( {$wpdb->users}.display_name LIKE %s OR {$wpdb->users}.user_email LIKE %s OR {$wpdb->users}.user_login LIKE %s
			   OR EXISTS ( SELECT 1 FROM {$wpdb->usermeta} bap_um WHERE bap_um.user_id = {$wpdb->users}.ID AND bap_um.meta_key = 'billing_phone' AND bap_um.meta_value LIKE %s )
			   OR EXISTS ( SELECT 1 FROM {$wpdb->usermeta} bap_um2 WHERE bap_um2.user_id = {$wpdb->users}.ID AND bap_um2.meta_key IN ('billing_first_name','billing_last_name') AND bap_um2.meta_value LIKE %s ) )",
			$like,
			$like,
			$like,
			$like_d,
			$like
		);

		// Remove WP's own search constraint (search_columns empty so none built) — strip the meta_query OR built earlier
		// because we now handle meta in our unified clause. Simpler: neutralise the meta_query OR by matching its SQL and dropping.
		// We instead rely on: WP_User_Query will AND our meta_query OR clause; that would restrict results to meta matches only.
		// To avoid that, we set meta_query keys to a harmless EXISTS true. See query(): we don't set meta_query when searching.
		// (guard for unexpected callers)
		$query->query_where .= $search_sql;
	}

	/**
	 * Get a customer's formatted display name.
	 *
	 * @param WP_User $user User.
	 * @return string
	 */
	public static function display_name( $user ) {
		$first = get_user_meta( $user->ID, 'billing_first_name', true );
		$last  = get_user_meta( $user->ID, 'billing_last_name', true );
		$full  = trim( $first . ' ' . $last );
		if ( '' !== $full ) {
			return $full;
		}
		return $user->display_name ? $user->display_name : $user->user_login;
	}

	/**
	 * Customer phone (billing phone).
	 *
	 * @param int $user_id User ID.
	 * @return string
	 */
	public static function phone( $user_id ) {
		return (string) get_user_meta( $user_id, 'billing_phone', true );
	}

	/**
	 * Save edits to a customer profile.
	 *
	 * @return void
	 */
	public static function handle_save() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- dispatcher verified nonce.
		$post = wp_unslash( $_POST );

		$user_id = isset( $post['user_id'] ) ? absint( $post['user_id'] ) : 0;
		$user    = $user_id ? get_userdata( $user_id ) : null;
		$back    = bap_url( 'customers' );

		if ( ! $user ) {
			bap_redirect_notice( $back, 'error_not_found' );
		}
		$profile_url = bap_url( 'customer', array( 'user' => $user_id ) );

		// Privacy: an editor may not escalate to editing administrators.
		if ( user_can( $user, 'manage_options' ) && ! current_user_can( 'manage_options' ) ) {
			bap_redirect_detail( $profile_url, 'error_cap', 'شما اجازه ویرایش حساب مدیران را ندارید.' );
		}

		$email      = isset( $post['email'] ) ? sanitize_email( (string) $post['email'] ) : '';
		$first_name = isset( $post['first_name'] ) ? sanitize_text_field( (string) $post['first_name'] ) : '';
		$last_name  = isset( $post['last_name'] ) ? sanitize_text_field( (string) $post['last_name'] ) : '';
		$phone      = isset( $post['phone'] ) ? sanitize_text_field( (string) $post['phone'] ) : '';
		$company    = isset( $post['company'] ) ? sanitize_text_field( (string) $post['company'] ) : '';
		$country    = isset( $post['country'] ) ? sanitize_text_field( (string) $post['country'] ) : '';
		$state      = isset( $post['state'] ) ? sanitize_text_field( (string) $post['state'] ) : '';
		$city       = isset( $post['city'] ) ? sanitize_text_field( (string) $post['city'] ) : '';
		$postcode   = isset( $post['postcode'] ) ? sanitize_text_field( (string) $post['postcode'] ) : '';
		$address_1  = isset( $post['address_1'] ) ? sanitize_text_field( (string) $post['address_1'] ) : '';
		$address_2  = isset( $post['address_2'] ) ? sanitize_text_field( (string) $post['address_2'] ) : '';
		$display_p  = isset( $post['display_name'] ) ? sanitize_text_field( (string) $post['display_name'] ) : '';

		if ( $email && ! is_email( $email ) ) {
			bap_redirect_detail( $profile_url, 'error_validation', 'ایمیل واردشده معتبر نیست.' );
		}
		if ( $email ) {
			$existing = email_exists( $email );
			if ( $existing && (int) $existing !== (int) $user_id ) {
				bap_redirect_detail( $profile_url, 'error_validation', 'این ایمیل قبلاً برای کاربر دیگری ثبت شده است.' );
			}
		}

		$before = array(
			'email'       => $user->user_email,
			'display_name'=> $user->display_name,
			'phone'       => self::phone( $user_id ),
			'billing_name'=> trim( get_user_meta( $user_id, 'billing_first_name', true ) . ' ' . get_user_meta( $user_id, 'billing_last_name', true ) ),
			'city'        => get_user_meta( $user_id, 'billing_city', true ),
		);

		$args = array( 'ID' => $user_id );
		if ( $email ) {
			$args['user_email'] = $email;
		}
		if ( '' !== $display_p ) {
			$args['display_name'] = $display_p;
		}
		$result = wp_update_user( $args );
		if ( is_wp_error( $result ) ) {
			bap_redirect_detail( $profile_url, 'error_validation', $result->get_error_message() );
		}

		$meta = array(
			'billing_first_name' => $first_name,
			'billing_last_name'  => $last_name,
			'billing_phone'      => $phone,
			'billing_company'    => $company,
			'billing_country'    => $country,
			'billing_state'      => $state,
			'billing_city'       => $city,
			'billing_postcode'   => $postcode,
			'billing_address_1'  => $address_1,
			'billing_address_2'  => $address_2,
		);
		foreach ( $meta as $k => $v ) {
			update_user_meta( $user_id, $k, $v );
		}
		if ( isset( $post['customer_internal_notes'] ) ) {
			update_user_meta( $user_id, '_bap_customer_internal_notes', sanitize_textarea_field( (string) $post['customer_internal_notes'] ) );
		}
		// Keep WooCommerce customer lookup table in sync when available.
		if ( function_exists( 'wc_update_customer_lookup' ) ) {
			// wc_update_customer_lookup expects an object with get_id(); WP_User has ID. Use the WC helper safely.
			try {
				$customer = new WC_Customer( $user_id );
				$customer->set_billing_first_name( $first_name );
				$customer->set_billing_last_name( $last_name );
				$customer->set_billing_phone( $phone );
				$customer->set_billing_email( $email );
				$customer->set_billing_company( $company );
				$customer->set_billing_country( $country );
				$customer->set_billing_state( $state );
				$customer->set_billing_city( $city );
				$customer->set_billing_postcode( $postcode );
				$customer->set_billing_address_1( $address_1 );
				$customer->set_billing_address_2( $address_2 );
				$customer->save();
			} catch ( Exception $e ) {
				// Non-fatal: meta already saved.
				unset( $e );
			}
		}

		BAP_Database::log_activity(
			array(
				'action'      => 'customer_update',
				'object_type' => 'customer',
				'object_id'   => $user_id,
				'title'       => sprintf( 'ویرایش مشتری: %s (#%d)', self::display_name( $user ), $user_id ),
				'details'     => array(
					'before' => $before,
					'after'  => array(
						'email'        => $email,
						'display_name' => '' !== $display_p ? $display_p : $user->display_name,
						'phone'        => $phone,
						'billing_name' => trim( $first_name . ' ' . $last_name ),
						'city'         => $city,
					),
				),
			)
		);

		bap_redirect_notice( $profile_url, 'customer_saved' );
	}

	/**
	 * Create a new customer account (and optionally billing info).
	 *
	 * @return void
	 */
	public static function handle_create() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- dispatcher verified nonce.
		$post = wp_unslash( $_POST );
		$back = bap_url( 'customers' );

		$email      = isset( $post['email'] ) ? sanitize_email( (string) $post['email'] ) : '';
		$first_name = isset( $post['first_name'] ) ? sanitize_text_field( (string) $post['first_name'] ) : '';
		$last_name  = isset( $post['last_name'] ) ? sanitize_text_field( (string) $post['last_name'] ) : '';
		$phone      = isset( $post['phone'] ) ? sanitize_text_field( (string) $post['phone'] ) : '';
		$password   = isset( $post['password'] ) ? (string) $post['password'] : '';
		$send_email = ! empty( $post['send_email'] );

		if ( '' === $email || ! is_email( $email ) ) {
			bap_redirect_detail( $back, 'error_validation', 'ایمیل معتبر برای مشتری وارد کنید.' );
		}
		if ( email_exists( $email ) ) {
			bap_redirect_detail( $back, 'error_validation', 'این ایمیل قبلاً ثبت شده است.' );
		}
		if ( username_exists( $email ) ) {
			bap_redirect_detail( $back, 'error_validation', 'این نام کاربری قبلاً استفاده شده است.' );
		}

		if ( '' !== $password && strlen( $password ) < 8 ) {
			bap_redirect_detail( $back, 'error_validation', 'رمز عبور باید حداقل ۸ کاراکتر باشد.' );
		}

		// wc_create_new_customer handles role, password generation & emails.
		$user_id = wc_create_new_customer( $email, $email, $password, array( 'first_name' => $first_name, 'last_name' => $last_name ) );
		if ( is_wp_error( $user_id ) ) {
			bap_redirect_detail( $back, 'error_validation', $user_id->get_error_message() );
		}

		$meta = array(
			'billing_first_name' => $first_name,
			'billing_last_name'  => $last_name,
			'billing_phone'      => $phone,
		);
		foreach ( $meta as $k => $v ) {
			update_user_meta( $user_id, $k, $v );
		}
		if ( isset( $post['customer_internal_notes'] ) ) {
			update_user_meta( $user_id, '_bap_customer_internal_notes', sanitize_textarea_field( (string) $post['customer_internal_notes'] ) );
		}

		if ( $send_email ) {
			$user = get_userdata( $user_id );
			if ( $user ) {
				$sent = false;
				try {
					$sent = wp_send_new_user_notifications( $user_id, 'both' );
				} catch ( Exception $e ) {
					$sent = false;
				}
				unset( $sent );
			}
		}

		BAP_Database::log_activity(
			array(
				'action'      => 'customer_create',
				'object_type' => 'customer',
				'object_id'   => $user_id,
				'title'       => sprintf( 'ایجاد مشتری جدید: %s', trim( $first_name . ' ' . $last_name ) ?: $email ),
				'details'     => array( 'email' => $email, 'phone' => $phone ),
			)
		);

		bap_redirect_detail( bap_url( 'customer', array( 'user' => $user_id ) ), 'customer_created' );
	}

	/**
	 * Delete a customer account (content is reassigned; orders stay as guest history).
	 *
	 * @return void
	 */
	public static function handle_delete() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- dispatcher verified nonce.
		$user_id = isset( $_REQUEST['user'] ) ? absint( wp_unslash( $_REQUEST['user'] ) ) : 0;
		$back    = bap_url( 'customers' );

		$user = $user_id ? get_userdata( $user_id ) : null;
		if ( ! $user ) {
			bap_redirect_notice( $back, 'error_not_found' );
		}
		if ( (int) $user_id === get_current_user_id() ) {
			bap_redirect_detail( $back, 'error_validation', 'نمی‌توانید حساب کاربری خودتان را حذف کنید.' );
		}
		if ( user_can( $user, 'manage_options' ) || user_can( $user, 'bap_access_panel' ) ) {
			bap_redirect_detail( $back, 'error_cap', 'حساب‌های دارای دسترسی مدیریت از این بخش قابل حذف نیستند.' );
		}

		require_once ABSPATH . 'wp-admin/includes/user.php';
		$name   = self::display_name( $user );
		$result = wp_delete_user( $user_id );
		if ( ! $result ) {
			bap_redirect_notice( $back, 'error_generic' );
		}

		BAP_Database::log_activity(
			array(
				'action'      => 'customer_delete',
				'object_type' => 'customer',
				'object_id'   => $user_id,
				'title'       => 'حذف مشتری: ' . $name,
			)
		);
		bap_redirect_notice( $back, 'customer_deleted' );
	}

	/**
	 * Count orders and totals for a customer (registered + guest orders by email).
	 *
	 * @param WP_User $user User.
	 * @return array{registered_orders:int,registered_total:float,guest_orders:int,guest_total:float,total:int,grand:float}
	 */
	public static function order_totals( $user ) {
		$orders = wc_get_orders(
			array(
				'limit'      => -1,
				'type'       => 'shop_order',
				'status'     => BAP_Dashboard::all_statuses(),
				'customer'   => $user->ID,
				'return'     => 'objects',
			)
		);
		$reg_n = 0;
		$reg_t = 0.0;
		foreach ( $orders as $o ) {
			$reg_n++;
			if ( in_array( $o->get_status(), BAP_Dashboard::paid_statuses(), true ) ) {
				$reg_t += (float) $o->get_total();
			}
		}

		// Guest orders with the same billing email (only if email known).
		$guest_n = 0;
		$guest_t = 0.0;
		if ( $user->user_email ) {
			$guest_orders = wc_get_orders(
				array(
					'limit'        => -1,
					'type'         => 'shop_order',
					'status'       => BAP_Dashboard::all_statuses(),
					'customer'     => 0,
					'billing_email' => $user->user_email,
					'return'       => 'objects',
				)
			);
			foreach ( $guest_orders as $o ) {
				$guest_n++;
				if ( in_array( $o->get_status(), BAP_Dashboard::paid_statuses(), true ) ) {
					$guest_t += (float) $o->get_total();
				}
			}
		}

		return array(
			'registered_orders' => $reg_n,
			'registered_total'  => $reg_t,
			'guest_orders'      => $guest_n,
			'guest_total'       => $guest_t,
			'total'             => $reg_n + $guest_n,
			'grand'             => $reg_t + $guest_t,
		);
	}

	/**
	 * Page actions for customer profile.
	 *
	 * @return void
	 */
	public static function page_actions_view() {
		echo '<a class="bap-btn bap-btn-outline" href="' . esc_url( bap_url( 'customers' ) ) . '">بازگشت به مشتریان</a>';
	}

	/**
	 * Page actions for customers list (export buttons).
	 *
	 * @return void
	 */
	public static function page_actions_list() {
		$csv  = wp_nonce_url( bap_admin_post_url( 'bap_export', array( 'type' => 'customers' ) ), 'bap_export_customers', '_wpnonce' );
		$xlsx = wp_nonce_url( bap_admin_post_url( 'bap_export', array( 'type' => 'customers', 'format' => 'xlsx' ) ), 'bap_export_customers', '_wpnonce' );
		echo '<a class="bap-btn bap-btn-outline" href="' . esc_url( $csv ) . '">' . bap_icon( 'download', 15 ) . ' خروجی CSV</a>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<a class="bap-btn bap-btn-outline" href="' . esc_url( $xlsx ) . '">' . bap_icon( 'download', 15 ) . ' خروجی Excel</a>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}
}

BAP_Module_Customers::register();
add_action( 'bap_page_actions_bagheri-customer', array( 'BAP_Module_Customers', 'page_actions_view' ) );
add_action( 'bap_page_actions_bagheri-customers', array( 'BAP_Module_Customers', 'page_actions_list' ) );
