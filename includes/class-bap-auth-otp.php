<?php
/**
 * Mobile Number Authentication & SMS.ir OTP System.
 *
 * Implements:
 * - SMS.ir UltraFastSend / Verify API integration for OTP delivery
 * - Cooldown, TTL expiration, max attempts, and HMAC-SHA256 hashed code storage
 * - Customer registration / login by mobile number
 * - Password login and setting password for mobile accounts
 * - Front-end [bagheri_login] shortcode and REST API endpoints
 * - Native WordPress user session management
 *
 * @package BagheriAdminPanel
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class BAP_Auth_OTP
 */
class BAP_Auth_OTP {

	/**
	 * Meta key storing the verified mobile number for a user.
	 */
	const MOBILE_META_KEY = '_bap_verified_mobile';

	/**
	 * OTP Code TTL in seconds (3 minutes).
	 */
	const OTP_TTL = 180;

	/**
	 * Minimum seconds between consecutive OTP requests for the same number (60s).
	 */
	const OTP_COOLDOWN = 60;

	/**
	 * Maximum verification attempts before token is permanently invalidated.
	 */
	const MAX_ATTEMPTS = 5;

	/**
	 * Initialize hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_rest_routes' ) );
		add_shortcode( 'bagheri_login', array( __CLASS__, 'render_shortcode' ) );
		add_shortcode( 'bap_mobile_login', array( __CLASS__, 'render_shortcode' ) );

		// Hook into standard WooCommerce login form when enabled
		add_action( 'woocommerce_login_form_end', array( __CLASS__, 'render_wc_login_button' ) );

		// Clean up expired tokens periodically on daily maintenance.
		add_action( 'bap_daily_maintenance', array( __CLASS__, 'cleanup_expired_tokens' ) );
	}

	/**
	 * Get table name for OTP tokens.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'bap_otp_tokens';
	}

	/**
	 * Install DB table for OTP tokens.
	 *
	 * @return void
	 */
	public static function install_table() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table           = self::table();
		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			mobile varchar(20) NOT NULL DEFAULT '',
			token_hash varchar(64) NOT NULL DEFAULT '',
			code_hash varchar(64) NOT NULL DEFAULT '',
			attempts tinyint(3) unsigned NOT NULL DEFAULT 0,
			status varchar(20) NOT NULL DEFAULT 'pending',
			ip_address varchar(100) NOT NULL DEFAULT '',
			expires_gmt datetime NOT NULL,
			created_gmt datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY mobile (mobile),
			KEY token_hash (token_hash),
			KEY expires_gmt (expires_gmt)
		) {$charset_collate};";

		dbDelta( $sql );
	}

	/**
	 * Register REST routes under namespace bap/v1/auth.
	 *
	 * @return void
	 */
	public static function register_rest_routes() {
		register_rest_route(
			'bap/v1',
			'/auth/send-otp',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'rest_send_otp' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			'bap/v1',
			'/auth/verify-otp',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'rest_verify_otp' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			'bap/v1',
			'/auth/login-password',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'rest_login_password' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			'bap/v1',
			'/auth/set-password',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'rest_set_password' ),
				'permission_callback' => 'is_user_logged_in',
			)
		);
	}

	/**
	 * Normalize Iranian mobile number to standard 11-digit 09xxxxxxxxx.
	 *
	 * @param string $mobile Raw input.
	 * @return string|false Standardized mobile or false on invalid.
	 */
	public static function normalize_mobile( $mobile ) {
		$mobile = bap_normalize_digits( (string) $mobile );
		$mobile = preg_replace( '/[\s\-+()]/', '', $mobile );

		if ( preg_match( '/^989\d{9}$/', $mobile ) ) {
			$mobile = '0' . substr( $mobile, 2 );
		} elseif ( preg_match( '/^9\d{9}$/', $mobile ) ) {
			$mobile = '0' . $mobile;
		}

		if ( preg_match( '/^09\d{9}$/', $mobile ) ) {
			return $mobile;
		}

		return false;
	}

	/**
	 * Get SMS.ir settings array.
	 *
	 * @return array
	 */
	public static function get_sms_settings() {
		return (array) get_option( 'woocommerce_bap_smsir_settings', array() );
	}

	/**
	 * Check if mobile login feature is enabled in panel settings.
	 *
	 * @return bool
	 */
	public static function is_enabled() {
		$s = self::get_sms_settings();
		return ( 'yes' === ( $s['enabled'] ?? 'no' ) && ! empty( $s['api_key'] ) );
	}

	/**
	 * Generate HMAC hash of an OTP code with the site's secret salt.
	 *
	 * @param string $code Raw code.
	 * @param string $mobile Phone number.
	 * @return string 64-char hex hash.
	 */
	public static function hash_code( $code, $mobile ) {
		$salt = wp_salt( 'auth' );
		return hash_hmac( 'sha256', $mobile . '|' . $code, $salt );
	}

	/**
	 * Generate a cryptographic challenge token.
	 *
	 * @return string
	 */
	public static function generate_token() {
		return wp_generate_password( 32, false, false );
	}

	/**
	 * Send OTP request handler (REST API).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function rest_send_otp( $request ) {
		$params = $request->get_json_params();
		if ( empty( $params ) ) {
			$params = $request->get_params();
		}

		$raw_mobile = isset( $params['mobile'] ) ? sanitize_text_field( $params['mobile'] ) : '';
		$mobile     = self::normalize_mobile( $raw_mobile );

		if ( ! $mobile ) {
			return new WP_REST_Response(
				array(
					'success' => false,
					'message' => 'شماره موبایل واردشده نامعتبر است. لطفاً شماره ۱۱ رقمی با ۰۹ وارد کنید.',
				),
				400
			);
		}

		global $wpdb;
		$table = self::table();
		$now   = current_time( 'mysql', true );

		// Cooldown check: has an active OTP been generated within OTP_COOLDOWN?
		$cooldown_limit = gmdate( 'Y-m-d H:i:s', time() - self::OTP_COOLDOWN );
		$recent = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT id FROM {$table} WHERE mobile = %s AND created_gmt > %s LIMIT 1",
				$mobile,
				$cooldown_limit
			)
		);

		if ( $recent ) {
			return new WP_REST_Response(
				array(
					'success'  => false,
					'message'  => 'لطفاً پیش از ارسال مجدد کد، یک دقیقه منتظر بمانید.',
					'cooldown' => self::OTP_COOLDOWN,
				),
				429
			);
		}

		// Invalidate any older pending tokens for this mobile.
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$table} SET status = 'cancelled' WHERE mobile = %s AND status = 'pending'",
				$mobile
			)
		);

		// Generate 5-digit cryptographic random OTP code.
		$code       = (string) wp_rand( 10000, 99999 );
		$code_hash  = self::hash_code( $code, $mobile );
		$token      = self::generate_token();
		$token_hash = hash( 'sha256', $token );
		$expires    = gmdate( 'Y-m-d H:i:s', time() + self::OTP_TTL );
		$ip         = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';

		// Insert new token record.
		$inserted = $wpdb->insert(
			$table,
			array(
				'mobile'      => $mobile,
				'token_hash'  => $token_hash,
				'code_hash'   => $code_hash,
				'attempts'    => 0,
				'status'      => 'pending',
				'ip_address'  => $ip,
				'expires_gmt' => $expires,
				'created_gmt' => $now,
			),
			array( '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%s' )
		);

		if ( ! $inserted ) {
			return new WP_REST_Response(
				array(
					'success' => false,
					'message' => 'خطایی در ثبت درخواست رخ داد. لطفاً دوباره تلاش کنید.',
				),
				500
			);
		}

		// Send SMS via SMS.ir API.
		$sms_result = self::send_sms_otp( $mobile, $code );

		// Check if user exists.
		$existing_user = self::get_user_by_mobile( $mobile );
		$has_password  = false;
		if ( $existing_user ) {
			$has_password = ! empty( $existing_user->user_pass );
		}

		return new WP_REST_Response(
			array(
				'success'      => true,
				'message'      => 'کد تأیید برای شماره شما ارسال شد.',
				'token'        => $token,
				'expires_in'   => self::OTP_TTL,
				'is_new_user'  => empty( $existing_user ),
				'has_password' => $has_password,
				'sms_sent'     => $sms_result['success'],
			),
			200
		);
	}

	/**
	 * Verify OTP handler (REST API).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function rest_verify_otp( $request ) {
		$params = $request->get_json_params();
		if ( empty( $params ) ) {
			$params = $request->get_params();
		}

		$raw_mobile = isset( $params['mobile'] ) ? sanitize_text_field( $params['mobile'] ) : '';
		$token      = isset( $params['token'] ) ? sanitize_text_field( $params['token'] ) : '';
		$raw_code   = isset( $params['code'] ) ? sanitize_text_field( $params['code'] ) : '';
		$code       = bap_normalize_digits( trim( $raw_code ) );
		$mobile     = self::normalize_mobile( $raw_mobile );

		if ( ! $mobile || empty( $token ) || empty( $code ) ) {
			return new WP_REST_Response(
				array(
					'success' => false,
					'message' => 'اطلاعات ارسالی ناقص است.',
				),
				400
			);
		}

		global $wpdb;
		$table      = self::table();
		$token_hash = hash( 'sha256', $token );
		$now        = current_time( 'mysql', true );

		$record = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE token_hash = %s AND mobile = %s AND status = 'pending' LIMIT 1",
				$token_hash,
				$mobile
			)
		);

		if ( ! $record ) {
			return new WP_REST_Response(
				array(
					'success' => false,
					'message' => 'درخواست نامعتبر یا منقضی شده است. لطفاً کد جدید دریافت کنید.',
				),
				400
			);
		}

		// Check expiration.
		if ( strtotime( $record->expires_gmt . ' UTC' ) < time() ) {
			$wpdb->update( $table, array( 'status' => 'expired' ), array( 'id' => $record->id ) );
			return new WP_REST_Response(
				array(
					'success' => false,
					'message' => 'کد تأیید منقضی شده است. لطفاً مجدداً درخواست کد دهید.',
				),
				400
			);
		}

		// Check attempt limit.
		if ( (int) $record->attempts >= self::MAX_ATTEMPTS ) {
			$wpdb->update( $table, array( 'status' => 'locked' ), array( 'id' => $record->id ) );
			return new WP_REST_Response(
				array(
					'success' => false,
					'message' => 'تعداد تلاش‌های ناموفق بیش از حد مجاز بود. لطفاً کد جدید دریافت کنید.',
				),
				429
			);
		}

		// Compare HMAC code hash safely.
		$input_hash = self::hash_code( $code, $mobile );
		if ( ! hash_equals( (string) $record->code_hash, $input_hash ) ) {
			$wpdb->query(
				$wpdb->prepare(
					"UPDATE {$table} SET attempts = attempts + 1 WHERE id = %d",
					$record->id
				)
			);
			$rem = self::MAX_ATTEMPTS - ( (int) $record->attempts + 1 );
			return new WP_REST_Response(
				array(
					'success'            => false,
					'message'            => sprintf( 'کد واردشده اشتباه است. (فرصت باقی‌مانده: %d بار)', max( 0, $rem ) ),
					'remaining_attempts' => max( 0, $rem ),
				),
				400
			);
		}

		// Success! Mark token consumed.
		$wpdb->update( $table, array( 'status' => 'verified' ), array( 'id' => $record->id ) );

		// Find or create customer account.
		$user = self::get_or_create_user( $mobile );
		if ( is_wp_error( $user ) ) {
			return new WP_REST_Response(
				array(
					'success' => false,
					'message' => $user->get_error_message(),
				),
				500
			);
		}

		// Authenticate and set session cookie.
		self::login_user( $user );

		return new WP_REST_Response(
			array(
				'success'  => true,
				'message'  => 'ورود با موفقیت انجام شد.',
				'user'     => array(
					'id'           => $user->ID,
					'display_name' => $user->display_name,
					'mobile'       => $mobile,
				),
				'redirect' => apply_filters( 'bap_auth_redirect_url', wc_get_page_permalink( 'myaccount' ), $user ),
			),
			200
		);
	}

	/**
	 * Password login for mobile user (REST API).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function rest_login_password( $request ) {
		$params = $request->get_json_params();
		if ( empty( $params ) ) {
			$params = $request->get_params();
		}

		$raw_mobile = isset( $params['mobile'] ) ? sanitize_text_field( $params['mobile'] ) : '';
		$password   = isset( $params['password'] ) ? (string) $params['password'] : '';
		$mobile     = self::normalize_mobile( $raw_mobile );

		if ( ! $mobile || empty( $password ) ) {
			return new WP_REST_Response(
				array(
					'success' => false,
					'message' => 'شماره موبایل و رمز عبور الزامی است.',
				),
				400
			);
		}

		$user = self::get_user_by_mobile( $mobile );
		if ( ! $user ) {
			return new WP_REST_Response(
				array(
					'success' => false,
					'message' => 'حساب کاربری با این شماره موبایل یافت نشد.',
				),
				404
			);
		}

		// Check credentials.
		if ( ! wp_check_password( $password, $user->user_pass, $user->ID ) ) {
			return new WP_REST_Response(
				array(
					'success' => false,
					'message' => 'رمز عبور واردشده اشتباه است.',
				),
				401
			);
		}

		// Log user in.
		self::login_user( $user );

		return new WP_REST_Response(
			array(
				'success'  => true,
				'message'  => 'ورود با موفقیت انجام شد.',
				'user'     => array(
					'id'           => $user->ID,
					'display_name' => $user->display_name,
					'mobile'       => $mobile,
				),
				'redirect' => apply_filters( 'bap_auth_redirect_url', wc_get_page_permalink( 'myaccount' ), $user ),
			),
			200
		);
	}

	/**
	 * Set or change password for logged-in user.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function rest_set_password( $request ) {
		$params   = $request->get_json_params();
		$password = isset( $params['password'] ) ? (string) $params['password'] : '';

		if ( strlen( $password ) < 6 ) {
			return new WP_REST_Response(
				array(
					'success' => false,
					'message' => 'رمز عبور باید حداقل ۶ کاراکتر باشد.',
				),
				400
			);
		}

		$user_id = get_current_user_id();
		wp_set_password( $password, $user_id );
		wp_set_auth_cookie( $user_id, true );

		return new WP_REST_Response(
			array(
				'success' => true,
				'message' => 'رمز عبور شما با موفقیت ذخیره شد.',
			),
			200
		);
	}

	/**
	 * Send SMS.ir Verify OTP message.
	 *
	 * @param string $mobile Standard mobile number.
	 * @param string $code 5-digit verification code.
	 * @return array{success:bool,message:string}
	 */
	public static function send_sms_otp( $mobile, $code ) {
		$s = self::get_sms_settings();

		// Check if SMS.ir is enabled and key exists.
		if ( 'yes' !== ( $s['enabled'] ?? 'no' ) || empty( $s['api_key'] ) ) {
			return array(
				'success' => false,
				'message' => 'سرویس پیامک در پنل مدیریت پیکربندی نشده است.',
			);
		}

		// Template ID for OTP verification.
		// Uses customer_otp if set, else falls back to customer_status or custom template.
		$template_id = ! empty( $s['customer_otp'] ) ? (int) $s['customer_otp'] : 0;
		if ( ! $template_id && ! empty( $s['otp_template'] ) ) {
			$template_id = (int) $s['otp_template'];
		}

		// Parameter name for the code (standard SMS.ir parameter is CODE).
		$payload = array(
			'mobile'     => $mobile,
			'templateId' => $template_id ? $template_id : 100000,
			'parameters' => array(
				array(
					'name'  => 'CODE',
					'value' => (string) $code,
				),
			),
		);

		$response = wp_safe_remote_post(
			'https://api.sms.ir/v1/send/verify',
			array(
				'timeout'     => 10,
				'redirection' => 0,
				'headers'     => array(
					'Content-Type' => 'application/json',
					'Accept'       => 'application/json',
					'X-API-KEY'    => $s['api_key'],
				),
				'body'        => wp_json_encode( $payload ),
			)
		);

		if ( is_wp_error( $response ) ) {
			if ( function_exists( 'wc_get_logger' ) ) {
				wc_get_logger()->warning( 'SMS.ir OTP send error: ' . $response->get_error_message(), array( 'source' => 'bap-smsir-otp' ) );
			}
			return array(
				'success' => false,
				'message' => 'خطا در برقراری ارتباط با وب‌سرویس پیامک.',
			);
		}

		$status_code = wp_remote_retrieve_response_code( $response );
		$body        = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( 200 === $status_code && is_array( $body ) && 1 === (int) ( $body['status'] ?? 0 ) ) {
			return array(
				'success' => true,
				'message' => 'پیامک با موفقیت ارسال شد.',
			);
		}

		if ( function_exists( 'wc_get_logger' ) ) {
			wc_get_logger()->warning( 'SMS.ir OTP response rejected: ' . wp_remote_retrieve_body( $response ), array( 'source' => 'bap-smsir-otp' ) );
		}

		return array(
			'success' => false,
			'message' => 'ارسال پیامک از سوی درگاه پذیرفته نشد.',
		);
	}

	/**
	 * Find user by verified mobile number (or fallback to billing_phone meta).
	 *
	 * @param string $mobile Standard 09xxxxxxxxx number.
	 * @return WP_User|false
	 */
	public static function get_user_by_mobile( $mobile ) {
		global $wpdb;

		// 1. Direct verified mobile meta match.
		$user_id = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT user_id FROM {$wpdb->usermeta} WHERE meta_key = %s AND meta_value = %s LIMIT 1",
				self::MOBILE_META_KEY,
				$mobile
			)
		);

		if ( $user_id ) {
			$user = get_userdata( $user_id );
			if ( $user && $user->exists() ) {
				return $user;
			}
		}

		// 2. Check billing_phone meta (only if not claimed by another verified user).
		$user_ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT user_id FROM {$wpdb->usermeta} WHERE meta_key = 'billing_phone' AND (meta_value = %s OR meta_value = %s)",
				$mobile,
				'+98' . substr( $mobile, 1 )
			)
		);

		if ( ! empty( $user_ids ) ) {
			// If unique, verify it hasn't been claimed with a different verified mobile.
			foreach ( $user_ids as $uid ) {
				$verified = get_user_meta( $uid, self::MOBILE_META_KEY, true );
				if ( ! $verified || $verified === $mobile ) {
					// Bind verified mobile to this user now.
					update_user_meta( $uid, self::MOBILE_META_KEY, $mobile );
					return get_userdata( $uid );
				}
			}
		}

		// 3. Username match (in case user_login is the mobile number).
		$user = get_user_by( 'login', $mobile );
		if ( $user && $user->exists() ) {
			update_user_meta( $user->ID, self::MOBILE_META_KEY, $mobile );
			return $user;
		}

		return false;
	}

	/**
	 * Get existing user or create a new WooCommerce customer.
	 *
	 * @param string $mobile Standard mobile number.
	 * @return WP_User|WP_Error
	 */
	public static function get_or_create_user( $mobile ) {
		$user = self::get_user_by_mobile( $mobile );
		if ( $user ) {
			return $user;
		}

		// Create new customer account.
		$username = $mobile;
		// Ensure unique username.
		if ( username_exists( $username ) ) {
			$username = $mobile . '_' . wp_rand( 100, 999 );
		}

		$email = $mobile . '@bagheri-tools.local';
		if ( email_exists( $email ) ) {
			$email = $mobile . '_' . wp_rand( 100, 999 ) . '@bagheri-tools.local';
		}

		$password = wp_generate_password( 16, true, true );

		if ( function_exists( 'wc_create_new_customer' ) ) {
			$user_id = wc_create_new_customer( $email, $username, $password );
		} else {
			$user_id = wp_create_user( $username, $password, $email );
			if ( ! is_wp_error( $user_id ) ) {
				$u = new WP_User( $user_id );
				$u->set_role( 'customer' );
			}
		}

		if ( is_wp_error( $user_id ) ) {
			return $user_id;
		}

		// Store verified mobile and billing phone.
		update_user_meta( $user_id, self::MOBILE_META_KEY, $mobile );
		update_user_meta( $user_id, 'billing_phone', $mobile );
		update_user_meta( $user_id, 'first_name', 'مشتری' );
		wp_update_user( array( 'ID' => $user_id, 'display_name' => $mobile ) );

		BAP_Database::log_activity(
			array(
				'action'      => 'customer_create',
				'object_type' => 'customer',
				'object_id'   => $user_id,
				'title'       => 'ثبت‌نام خودکار مشتری با شماره موبایل ' . $mobile,
				'details'     => array( 'source' => 'otp_registration', 'mobile' => $mobile ),
			)
		);

		return get_userdata( $user_id );
	}

	/**
	 * Log in a user and set standard WordPress auth cookies.
	 *
	 * @param WP_User $user User object.
	 * @return void
	 */
	public static function login_user( $user ) {
		wp_clear_auth_cookie();
		wp_set_current_user( $user->ID );
		wp_set_auth_cookie( $user->ID, true, is_ssl() );
		do_action( 'wp_login', $user->user_login, $user );
	}

	/**
	 * Daily cleanup for expired or cancelled OTP tokens.
	 *
	 * @return void
	 */
	public static function cleanup_expired_tokens() {
		global $wpdb;
		$table = self::table();
		$cut   = gmdate( 'Y-m-d H:i:s', time() - ( 7 * DAY_IN_SECONDS ) );
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE created_gmt < %s", $cut ) );
	}

	/**
	 * Render [bagheri_login] frontend shortcode.
	 *
	 * @return string HTML output.
	 */
	public static function render_shortcode() {
		if ( is_user_logged_in() ) {
			$current = wp_get_current_user();
			$account_url = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'myaccount' ) : home_url();
			$logout_url  = wp_logout_url( home_url() );
			ob_start();
			?>
			<div class="bap-frontend-login bap-logged-in" style="direction:rtl;text-align:right;font-family:Vazirmatn,system-ui,sans-serif;padding:20px;border:1px solid #e2e8f0;border-radius:10px;background:#f8fafc;max-width:440px;margin:20px auto;">
				<p>شما با حساب <strong><?php echo esc_html( $current->display_name ); ?></strong> وارد شده‌اید.</p>
				<div style="display:flex;gap:10px;margin-top:15px;">
					<a href="<?php echo esc_url( $account_url ); ?>" style="display:inline-block;padding:8px 16px;background:#0ea5e9;color:#fff;border-radius:6px;text-decoration:none;">حساب کاربری</a>
					<a href="<?php echo esc_url( $logout_url ); ?>" style="display:inline-block;padding:8px 16px;background:#ef4444;color:#fff;border-radius:6px;text-decoration:none;">خروج از حساب</a>
				</div>
			</div>
			<?php
			return ob_get_clean();
		}

		ob_start();
		$api_url = esc_url_raw( rest_url( 'bap/v1/auth/' ) );
		?>
		<div id="bap-login-root" class="bap-frontend-login" style="direction:rtl;text-align:right;font-family:Vazirmatn,system-ui,sans-serif;padding:24px;border:1px solid #e2e8f0;border-radius:12px;background:#fff;box-shadow:0 4px 12px rgba(0,0,0,0.05);max-width:420px;margin:30px auto;">
			<h3 style="margin-top:0;margin-bottom:15px;font-size:18px;color:#0f172a;text-align:center;">ورود یا ثبت‌نام در ابزار باقری</h3>
			
			<div id="bap-login-alert" style="display:none;padding:10px 14px;border-radius:6px;margin-bottom:15px;font-size:13px;"></div>

			<!-- Step 1: Enter mobile -->
			<div id="bap-step-mobile">
				<label style="display:block;margin-bottom:6px;font-size:13px;color:#334155;font-weight:600;">شماره موبایل</label>
				<input type="tel" id="bap-input-mobile" placeholder="۰۹۱۲۳۴۵۶۷۸۹" style="width:100%;box-sizing:border-box;padding:10px 12px;border:1px solid #cbd5e1;border-radius:6px;font-size:15px;direction:ltr;text-align:left;font-family:inherit;margin-bottom:12px;" maxlength="11" autocomplete="tel">
				<button type="button" id="bap-btn-send-otp" style="width:100%;padding:11px;background:#0ea5e9;color:#fff;border:none;border-radius:6px;font-size:15px;font-weight:600;cursor:pointer;font-family:inherit;">دریافت کد تأیید</button>
				<div style="text-align:center;margin-top:14px;">
					<button type="button" id="bap-toggle-password-mode" style="background:none;border:none;color:#64748b;font-size:13px;cursor:pointer;text-decoration:underline;font-family:inherit;">ورود با رمز عبور</button>
				</div>
			</div>

			<!-- Step 2: Enter OTP -->
			<div id="bap-step-otp" style="display:none;">
				<p style="font-size:13px;color:#64748b;margin-bottom:12px;">کد ۵ رقمی ارسال‌شده به شماره <span id="bap-display-mobile" dir="ltr" style="font-weight:bold;color:#0f172a;"></span> را وارد کنید:</p>
				<input type="text" id="bap-input-otp" placeholder="۱۲۳۴۵" maxlength="5" style="width:100%;box-sizing:border-box;padding:10px 12px;border:1px solid #cbd5e1;border-radius:6px;font-size:20px;letter-spacing:6px;text-align:center;font-family:inherit;margin-bottom:12px;" autocomplete="one-time-code">
				<button type="button" id="bap-btn-verify-otp" style="width:100%;padding:11px;background:#10b981;color:#fff;border:none;border-radius:6px;font-size:15px;font-weight:600;cursor:pointer;font-family:inherit;">تأیید و ورود</button>
				<div style="display:flex;justify-content:space-between;align-items:center;margin-top:14px;font-size:13px;">
					<button type="button" id="bap-btn-change-mobile" style="background:none;border:none;color:#64748b;cursor:pointer;text-decoration:underline;font-family:inherit;">ویرایش شماره</button>
					<span id="bap-timer-container" style="color:#64748b;">ارسال مجدد در: <span id="bap-timer">60</span>s</span>
					<button type="button" id="bap-btn-resend" style="display:none;background:none;border:none;color:#0ea5e9;font-weight:bold;cursor:pointer;font-family:inherit;">ارسال مجدد کد</button>
				</div>
			</div>

			<!-- Step 3: Password mode -->
			<div id="bap-step-password" style="display:none;">
				<label style="display:block;margin-bottom:6px;font-size:13px;color:#334155;font-weight:600;">رمز عبور</label>
				<input type="password" id="bap-input-password" placeholder="••••••••" style="width:100%;box-sizing:border-box;padding:10px 12px;border:1px solid #cbd5e1;border-radius:6px;font-size:15px;direction:ltr;text-align:left;font-family:inherit;margin-bottom:12px;">
				<button type="button" id="bap-btn-login-password" style="width:100%;padding:11px;background:#0ea5e9;color:#fff;border:none;border-radius:6px;font-size:15px;font-weight:600;cursor:pointer;font-family:inherit;">ورود با رمز عبور</button>
				<div style="text-align:center;margin-top:14px;">
					<button type="button" id="bap-toggle-otp-mode" style="background:none;border:none;color:#64748b;font-size:13px;cursor:pointer;text-decoration:underline;font-family:inherit;">ورود با کد پیامکی یک‌بارمصرف</button>
				</div>
			</div>
		</div>

		<script>
		(function(){
			var baseUrl = <?php echo wp_json_encode( $api_url ); ?>;
			var currentToken = '';
			var timerInterval = null;
			var alertBox = document.getElementById('bap-login-alert');
			var stepMobile = document.getElementById('bap-step-mobile');
			var stepOtp = document.getElementById('bap-step-otp');
			var stepPassword = document.getElementById('bap-step-password');
			var inputMobile = document.getElementById('bap-input-mobile');
			var inputOtp = document.getElementById('bap-input-otp');
			var inputPass = document.getElementById('bap-input-password');

			function showAlert(msg, tone) {
				alertBox.style.display = 'block';
				alertBox.style.background = tone === 'error' ? '#fef2f2' : '#f0fdf4';
				alertBox.style.color = tone === 'error' ? '#991b1b' : '#166534';
				alertBox.style.border = '1px solid ' + (tone === 'error' ? '#fecaca' : '#bbf7d0');
				alertBox.textContent = msg;
			}
			function hideAlert() { alertBox.style.display = 'none'; }

			function startCountdown(sec) {
				clearInterval(timerInterval);
				var count = sec;
				var timerSpan = document.getElementById('bap-timer');
				var container = document.getElementById('bap-timer-container');
				var resendBtn = document.getElementById('bap-btn-resend');
				container.style.display = 'inline';
				resendBtn.style.display = 'none';
				timerSpan.textContent = count;
				timerInterval = setInterval(function(){
					count--;
					timerSpan.textContent = count;
					if(count <= 0) {
						clearInterval(timerInterval);
						container.style.display = 'none';
						resendBtn.style.display = 'inline';
					}
				}, 1000);
			}

			// Send OTP
			document.getElementById('bap-btn-send-otp').addEventListener('click', function(){
				hideAlert();
				var mob = inputMobile.value.trim();
				if(!mob) { showAlert('لطفاً شماره موبایل خود را وارد کنید.', 'error'); return; }
				var btn = this;
				btn.disabled = true;
				btn.textContent = 'در حال ارسال...';

				fetch(baseUrl + 'send-otp', {
					method: 'POST',
					headers: { 'Content-Type': 'application/json' },
					body: JSON.stringify({ mobile: mob })
				}).then(function(r){ return r.json(); }).then(function(res){
					btn.disabled = false;
					btn.textContent = 'دریافت کد تأیید';
					if(res.success) {
						currentToken = res.token;
						document.getElementById('bap-display-mobile').textContent = mob;
						stepMobile.style.display = 'none';
						stepPassword.style.display = 'none';
						stepOtp.style.display = 'block';
						inputOtp.focus();
						startCountdown(60);
						showAlert(res.message, 'success');
					} else {
						showAlert(res.message || 'خطا در ارسال کد.', 'error');
					}
				}).catch(function(){
					btn.disabled = false;
					btn.textContent = 'دریافت کد تأیید';
					showAlert('خطای ارتباط با سرور. لطفاً دوباره تلاش کنید.', 'error');
				});
			});

			// Verify OTP
			document.getElementById('bap-btn-verify-otp').addEventListener('click', function(){
				hideAlert();
				var code = inputOtp.value.trim();
				var mob = inputMobile.value.trim();
				if(!code || code.length < 5) { showAlert('لطفاً کد ۵ رقمی را کامل وارد کنید.', 'error'); return; }
				var btn = this;
				btn.disabled = true;
				btn.textContent = 'در حال بررسی...';

				fetch(baseUrl + 'verify-otp', {
					method: 'POST',
					headers: { 'Content-Type': 'application/json' },
					body: JSON.stringify({ mobile: mob, token: currentToken, code: code })
				}).then(function(r){ return r.json(); }).then(function(res){
					btn.disabled = false;
					btn.textContent = 'تأیید و ورود';
					if(res.success) {
						showAlert(res.message, 'success');
						setTimeout(function(){
							window.location.href = res.redirect || window.location.href;
						}, 600);
					} else {
						showAlert(res.message || 'کد واردشده اشتباه است.', 'error');
					}
				}).catch(function(){
					btn.disabled = false;
					btn.textContent = 'تأیید و ورود';
					showAlert('خطای ارتباط با سرور.', 'error');
				});
			});

			// Password Login
			document.getElementById('bap-btn-login-password').addEventListener('click', function(){
				hideAlert();
				var mob = inputMobile.value.trim();
				var pass = inputPass.value;
				if(!mob || !pass) { showAlert('شماره موبایل و رمز عبور الزامی است.', 'error'); return; }
				var btn = this;
				btn.disabled = true;
				btn.textContent = 'در حال ورود...';

				fetch(baseUrl + 'login-password', {
					method: 'POST',
					headers: { 'Content-Type': 'application/json' },
					body: JSON.stringify({ mobile: mob, password: pass })
				}).then(function(r){ return r.json(); }).then(function(res){
					btn.disabled = false;
					btn.textContent = 'ورود با رمز عبور';
					if(res.success) {
						showAlert(res.message, 'success');
						setTimeout(function(){
							window.location.href = res.redirect || window.location.href;
						}, 600);
					} else {
						showAlert(res.message || 'رمز عبور اشتباه است.', 'error');
					}
				}).catch(function(){
					btn.disabled = false;
					btn.textContent = 'ورود با رمز عبور';
					showAlert('خطای سرور.', 'error');
				});
			});

			document.getElementById('bap-btn-change-mobile').addEventListener('click', function(){
				stepOtp.style.display = 'none';
				stepMobile.style.display = 'block';
				hideAlert();
			});

			document.getElementById('bap-btn-resend').addEventListener('click', function(){
				document.getElementById('bap-btn-send-otp').click();
			});

			document.getElementById('bap-toggle-password-mode').addEventListener('click', function(){
				stepMobile.style.display = 'none';
				stepPassword.style.display = 'block';
				hideAlert();
			});

			document.getElementById('bap-toggle-otp-mode').addEventListener('click', function(){
				stepPassword.style.display = 'none';
				stepMobile.style.display = 'block';
				hideAlert();
			});
		})();
		</script>
		<?php
		return ob_get_clean();
	}

	/**
	 * Render OTP login button in standard WooCommerce login form.
	 *
	 * @return void
	 */
	public static function render_wc_login_button() {
		$login_page_url = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'myaccount' ) : home_url();
		$otp_modal_url  = add_query_arg( 'bap_otp_login', '1', $login_page_url );
		?>
		<div class="bap-wc-otp-login-wrap" style="margin-top:15px;text-align:center;border-top:1px dashed #cbd5e1;padding-top:12px;">
			<a href="<?php echo esc_url( $otp_modal_url ); ?>" class="button bap-btn-otp" style="display:block;width:100%;text-align:center;background:#0ea5e9;color:#fff;border-radius:6px;padding:10px;text-decoration:none;font-weight:600;">
				ورود سریع با شماره موبایل و کد یک‌بارمصرف (OTP)
			</a>
		</div>
		<?php
		if ( isset( $_GET['bap_otp_login'] ) ) {
			echo '<div style="margin-top:20px;">' . self::render_shortcode() . '</div>';
		}
	}

}
