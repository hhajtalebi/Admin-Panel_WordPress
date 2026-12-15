<?php
/**
 * Users & access module.
 *
 * - Lists admin users (all users with a role filter and search).
 * - Edit user identity fields (display name, first/last name, email) and role.
 * - Create users with a generated strong password.
 * - Role ⇄ panel capability matrix for all plugin capabilities.
 *
 * Security model (WordPress capability based only):
 *  - all operations go through WP user APIs (wp_insert_user / wp_update_user / WP_Role)
 *  - editing a user requires `edit_user` for that user (WP core check)
 *  - changing a role requires `promote_users`, the target role must be editable by
 *    the current user and the current user must already hold every capability the
 *    target role has (prevents privilege escalation)
 *  - editing role capability matrix requires `manage_options`; the administrator
 *    role is locked and can never be modified from this screen
 *
 * @package BagheriAdminPanel
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class BAP_Module_Users
 */
class BAP_Module_Users {

	/**
	 * Register admin-post handlers.
	 *
	 * @return void
	 */
	public static function register() {
		BAP_Modules::register_post_handler( 'user_save', array( __CLASS__, 'handle_user_save' ), 'bap_manage_users' );
		BAP_Modules::register_post_handler( 'user_create', array( __CLASS__, 'handle_user_create' ), 'bap_manage_users' );
		BAP_Modules::register_post_handler( 'caps_save', array( __CLASS__, 'handle_caps_save' ), 'bap_manage_users' );
	}

	/**
	 * Query users for the list.
	 *
	 * @param array $args s, role, paged, per.
	 * @return array{users:WP_User[],total:int}
	 */
	public static function query( $args ) {
		$args = wp_parse_args(
			$args,
			array(
				's'     => '',
				'role'  => '',
				'paged' => 1,
				'per'   => 20,
			)
		);

		$q_args = array(
			'number' => (int) $args['per'],
			'paged'  => max( 1, (int) $args['paged'] ),
			'fields' => 'all_with_meta',
			'orderby' => 'registered',
			'order'   => 'DESC',
		);
		if ( '' !== $args['role'] && 'all' !== $args['role'] ) {
			$q_args['role'] = $args['role'];
		}
		if ( '' !== trim( (string) $args['s'] ) ) {
			$q_args['search']         = '*' . trim( (string) $args['s'] ) . '*';
			$q_args['search_columns'] = array( 'user_login', 'user_email', 'display_name', 'user_nicename' );
		}

		$query = new WP_User_Query( $q_args );

		return array(
			'users' => $query->get_results(),
			'total' => (int) $query->get_total(),
		);
	}

	/**
	 * Roles shown in filters and the capability matrix (administrator excluded).
	 *
	 * @return array<string,string> role key => label.
	 */
	public static function editable_role_list() {
		$roles = wp_roles()->get_names();
		unset( $roles['administrator'] );
		return $roles;
	}

	/**
	 * Whether the current user may modify the given user's role/identity.
	 *
	 * @param WP_User $user Target user.
	 * @return true|WP_Error
	 */
	protected static function can_edit_user( $user ) {
		if ( ! current_user_can( 'edit_user', $user->ID ) ) {
			return new WP_Error( 'cap', 'شما مجوز ویرایش این کاربر را ندارید.' );
		}
		if ( user_can( $user, 'manage_options' ) && ! current_user_can( 'manage_options' ) ) {
			return new WP_Error( 'cap', 'ویرایش مدیران کل فقط توسط مدیر کل امکان‌پذیر است.' );
		}
		return true;
	}

	/**
	 * Save user identity fields and (optionally) role.
	 *
	 * @return void
	 */
	public static function handle_user_save() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- dispatcher verified nonce.
		$post    = wp_unslash( $_POST );
		$user_id = isset( $post['user_id'] ) ? absint( $post['user_id'] ) : 0;
		$user    = $user_id ? get_userdata( $user_id ) : false;
		$back    = bap_url( 'users', array( 'view' => 'edit', 'user' => $user_id ) );

		if ( ! $user ) {
			bap_redirect_notice( bap_url( 'users' ), 'error_not_found' );
		}
		$can = self::can_edit_user( $user );
		if ( is_wp_error( $can ) ) {
			bap_redirect_detail( bap_url( 'users' ), 'error_cap', $can->get_error_message() );
		}

		$display_name = isset( $post['display_name'] ) ? sanitize_text_field( (string) $post['display_name'] ) : $user->display_name;
		$first_name   = isset( $post['first_name'] ) ? sanitize_text_field( (string) $post['first_name'] ) : '';
		$last_name    = isset( $post['last_name'] ) ? sanitize_text_field( (string) $post['last_name'] ) : '';
		$email        = isset( $post['email'] ) ? sanitize_email( (string) $post['email'] ) : $user->user_email;

		if ( '' === $display_name ) {
			bap_redirect_detail( $back, 'error_validation', 'نام نمایشی نمی‌تواند خالی باشد.' );
		}
		if ( ! is_email( $email ) ) {
			bap_redirect_detail( $back, 'error_validation', 'ایمیل واردشده معتبر نیست.' );
		}
		$existing = email_exists( $email );
		if ( $existing && (int) $existing !== (int) $user_id ) {
			bap_redirect_detail( $back, 'error_validation', 'این ایمیل قبلاً برای کاربر دیگری ثبت شده است.' );
		}

		$before = array(
			'display_name' => $user->display_name,
			'first_name'   => (string) get_user_meta( $user_id, 'first_name', true ),
			'last_name'    => (string) get_user_meta( $user_id, 'last_name', true ),
			'email'        => $user->user_email,
			'role'         => $user->roles ? reset( $user->roles ) : '',
		);

		// Role change.
		$new_role = isset( $post['role'] ) ? sanitize_key( (string) $post['role'] ) : '';
		if ( '' !== $new_role && $new_role !== $before['role'] ) {
			$editable = get_editable_roles();
			if ( ! current_user_can( 'promote_users' ) ) {
				bap_redirect_detail( $back, 'error_cap', 'برای تغییر نقش کاربر به دسترسی «ارتقای کاربران» نیاز است.' );
			}
			if ( ! isset( $editable[ $new_role ] ) ) {
				bap_redirect_detail( $back, 'error_validation', 'نقش انتخاب‌شده قابل تخصیص نیست.' );
			}
			if ( (int) $user_id === get_current_user_id() && user_can( $user, 'manage_options' ) ) {
				bap_redirect_detail( $back, 'error_cap', 'نمی‌توانید نقش مدیر کل خودتان را تغییر دهید.' );
			}
			// Non-super-admins may only assign roles whose capabilities they hold themselves.
			// (Super admins are all-powerful in WordPress by definition, and WC primitive
			// caps like edit_product are not granted to administrator, so the subset check
			// is only meaningful for operators without manage_options.)
			$role_obj = get_role( $new_role );
			if ( $role_obj && ! current_user_can( 'manage_options' ) ) {
				foreach ( array_keys( $role_obj->capabilities ) as $cap ) {
					if ( ! current_user_can( $cap ) ) {
						bap_redirect_detail( $back, 'error_cap', 'این نقش قابلیت‌هایی دارد که شما خودتان ندارید؛ تخصیص آن مجاز نیست.' );
					}
				}
			}
			$user->set_role( $new_role );
		}

		$result = wp_update_user(
			array(
				'ID'           => $user_id,
				'display_name' => $display_name,
				'first_name'   => $first_name,
				'last_name'    => $last_name,
				'user_email'   => $email,
			)
		);
		if ( is_wp_error( $result ) ) {
			bap_redirect_detail( $back, 'error_generic', $result->get_error_message() );
		}

		$fresh  = get_userdata( $user_id );
		$after  = array(
			'display_name' => $fresh->display_name,
			'first_name'   => (string) get_user_meta( $user_id, 'first_name', true ),
			'last_name'    => (string) get_user_meta( $user_id, 'last_name', true ),
			'email'        => $fresh->user_email,
			'role'         => $fresh->roles ? reset( $fresh->roles ) : '',
		);
		$changes = array();
		foreach ( $after as $k => $v ) {
			if ( (string) $before[ $k ] !== (string) $v ) {
				$changes[ $k ] = array( 'before' => $before[ $k ], 'after' => $v );
			}
		}

		BAP_Database::log_activity(
			array(
				'action'      => 'user_update',
				'object_type' => 'user',
				'object_id'   => $user_id,
				'title'       => 'ویرایش کاربر: ' . $fresh->user_login,
				'details'     => array( 'changed' => $changes ),
			)
		);

		bap_redirect_detail( bap_url( 'users', array( 'view' => 'edit', 'user' => $user_id ) ), 'user_saved', 'اطلاعات کاربر ذخیره شد.' );
	}

	/**
	 * Create a new user. Password is generated server-side (strong) and shown once.
	 *
	 * @return void
	 */
	public static function handle_user_create() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- dispatcher verified nonce.
		$post = wp_unslash( $_POST );
		$back = bap_url( 'users', array( 'view' => 'new' ) );

		if ( ! current_user_can( 'create_users' ) ) {
			bap_redirect_detail( bap_url( 'users' ), 'error_cap', 'برای ایجاد کاربر جدید به دسترسی «ایجاد کاربران» نیاز است.' );
		}

		$username     = isset( $post['user_login'] ) ? sanitize_user( (string) $post['user_login'], true ) : '';
		$email        = isset( $post['email'] ) ? sanitize_email( (string) $post['email'] ) : '';
		$display_name = isset( $post['display_name'] ) ? sanitize_text_field( (string) $post['display_name'] ) : '';
		$first_name   = isset( $post['first_name'] ) ? sanitize_text_field( (string) $post['first_name'] ) : '';
		$last_name    = isset( $post['last_name'] ) ? sanitize_text_field( (string) $post['last_name'] ) : '';
		$role         = isset( $post['role'] ) ? sanitize_key( (string) $post['role'] ) : '';

		if ( '' === $username || '' === $email ) {
			bap_redirect_detail( $back, 'error_validation', 'نام کاربری و ایمیل الزامی هستند.' );
		}
		if ( ! validate_username( $username ) || username_exists( $username ) ) {
			bap_redirect_detail( $back, 'error_validation', 'نام کاربری نامعتبر است یا قبلاً استفاده شده است.' );
		}
		if ( ! is_email( $email ) || email_exists( $email ) ) {
			bap_redirect_detail( $back, 'error_validation', 'ایمیل نامعتبر است یا قبلاً ثبت شده است.' );
		}

		$editable = get_editable_roles();
		if ( '' === $role || ! isset( $editable[ $role ] ) ) {
			bap_redirect_detail( $back, 'error_validation', 'نقش انتخاب‌شده قابل تخصیص نیست.' );
		}
		$role_obj = get_role( $role );
		if ( $role_obj && ! current_user_can( 'manage_options' ) ) {
			foreach ( array_keys( $role_obj->capabilities ) as $cap ) {
				if ( ! current_user_can( $cap ) ) {
					bap_redirect_detail( $back, 'error_cap', 'این نقش قابلیت‌هایی دارد که شما خودتان ندارید؛ تخصیص آن مجاز نیست.' );
				}
			}
		}

		$password = wp_generate_password( 20, true, true );
		$user_id  = wp_insert_user(
			array(
				'user_login'   => $username,
				'user_email'   => $email,
				'user_pass'    => $password,
				'display_name' => '' !== $display_name ? $display_name : $username,
				'first_name'   => $first_name,
				'last_name'    => $last_name,
				'role'         => $role,
			)
		);
		if ( is_wp_error( $user_id ) ) {
			bap_redirect_detail( $back, 'error_generic', $user_id->get_error_message() );
		}

		BAP_Database::log_activity(
			array(
				'action'      => 'user_update',
				'object_type' => 'user',
				'object_id'   => (int) $user_id,
				'title'       => 'ایجاد کاربر جدید: ' . $username,
				'details'     => array( 'role' => $role, 'email' => $email ),
			)
		);

		bap_redirect_detail(
			bap_url( 'users', array( 'view' => 'edit', 'user' => (int) $user_id ) ),
			'customer_created',
			sprintf( 'کاربر ساخته شد. گذرواژه یک‌بارمصرف: %s — همین حالا آن را کپی و به کاربر تحویل دهید؛ دیگر نمایش داده نمی‌شود.', $password )
		);
	}

	/**
	 * Save the role ⇄ panel capability matrix. Requires manage_options.
	 *
	 * @return void
	 */
	public static function handle_caps_save() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- dispatcher verified nonce.
		$post = wp_unslash( $_POST );
		$back = bap_url( 'users', array( 'view' => 'caps' ) );

		if ( ! current_user_can( 'manage_options' ) ) {
			bap_redirect_detail( $back, 'error_cap', 'تغییر دسترسی نقش‌ها فقط برای مدیر کل امکان‌پذیر است.' );
		}

		$all_caps = BAP_Capabilities::all();
		$roles    = self::editable_role_list();
		$submitted = isset( $post['caps'] ) && is_array( $post['caps'] ) ? $post['caps'] : array();

		$changes = array();
		foreach ( array_keys( $roles ) as $role_key ) {
			$role = get_role( $role_key );
			if ( ! $role ) {
				continue;
			}
			$granted = isset( $submitted[ $role_key ] ) && is_array( $submitted[ $role_key ] ) ? array_map( 'sanitize_key', array_keys( $submitted[ $role_key ] ) ) : array();
			foreach ( array_keys( $all_caps ) as $cap ) {
				$had  = $role->has_cap( $cap );
				$want = in_array( $cap, $granted, true );
				if ( $want && ! $had ) {
					$role->add_cap( $cap );
					$changes[ $role_key ][ $cap ] = 'added';
				} elseif ( ! $want && $had ) {
					$role->remove_cap( $cap );
					$changes[ $role_key ][ $cap ] = 'removed';
				}
			}
		}

		BAP_Database::log_activity(
			array(
				'action'      => 'caps_update',
				'object_type' => 'role',
				'object_id'   => 0,
				'title'       => 'تغییر دسترسی نقش‌های کاربری',
				'details'     => array( 'changes' => $changes ),
			)
		);

		bap_redirect_detail( $back, 'caps_saved', empty( $changes ) ? 'تغییری در دسترسی‌ها اعمال نشد.' : sprintf( 'دسترسی‌های %s نقش به‌روزرسانی شد.', bap_fa_digits( count( $changes ) ) ) );
	}
}

BAP_Module_Users::register();
