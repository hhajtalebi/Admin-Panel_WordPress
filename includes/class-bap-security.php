<?php
/**
 * Security helpers: nonce verification, capability checks, sanitization.
 *
 * @package BagheriAdminPanel
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class BAP_Security
 */
class BAP_Security {

	/**
	 * Nonce action for admin-post forms.
	 */
	const POST_NONCE_ACTION = 'bap_admin_post';

	/**
	 * Verify an admin-post request: nonce + capability.
	 *
	 * On failure it stops the request (403), so callers may proceed safely.
	 *
	 * @param string $cap Capability required (panel capability or WP capability).
	 * @return void
	 */
	public static function verify_admin_post( $cap ) {
		$nonce = isset( $_POST['_bap_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_bap_nonce'] ) ) : ( isset( $_GET['_bap_nonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_bap_nonce'] ) ) : '' );

		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( (string) $_SERVER['REQUEST_METHOD'] ) : 'GET';

		if ( 'GET' !== $method ) {
			// POST requests must carry a valid nonce in the body.
			if ( ! $nonce || ! wp_verify_nonce( $nonce, self::POST_NONCE_ACTION ) ) {
				self::die_invalid_nonce();
			}
		} else {
			// State-changing GET endpoints must pass `_wpnonce` generated with wp_create_nonce( $action ).
			$action = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';
			$act    = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : '';
			if ( ! $action || ! wp_verify_nonce( $action, $act ) ) {
				self::die_invalid_nonce();
			}
		}

		if ( ! self::current_user_can_panel( $cap ) ) {
			wp_die(
				esc_html__( 'شما مجوز انجام این عملیات را ندارید.', 'bagheri-admin-panel' ),
				esc_html__( 'دسترسی غیرمجاز', 'bagheri-admin-panel' ),
				array( 'response' => 403, 'back_link' => true )
			);
		}
	}

	/**
	 * Check whether current user has a panel capability (or WP capability).
	 *
	 * @param string $cap Capability.
	 * @return bool
	 */
	public static function current_user_can_panel( $cap ) {
		if ( 0 === strpos( $cap, 'bap_' ) ) {
			return BAP_Capabilities::user_can( $cap );
		}
		return current_user_can( $cap );
	}

	/**
	 * Terminate on invalid nonce.
	 *
	 * @return void
	 */
	public static function die_invalid_nonce() {
		wp_die(
			esc_html__( 'نشست شما منقضی شده یا درخواست نامعتبر است. لطفاً صفحه را تازه کنید و دوباره تلاش کنید.', 'bagheri-admin-panel' ),
			esc_html__( 'درخواست نامعتبر', 'bagheri-admin-panel' ),
			array( 'response' => 403, 'back_link' => true )
		);
	}

	/**
	 * Verify an AJAX nonce; sends JSON error and exits on failure.
	 *
	 * @param string $cap Capability.
	 * @return void
	 */
	public static function verify_ajax( $cap ) {
		$nonce = isset( $_REQUEST['nonce'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['nonce'] ) ) : '';
		if ( ! $nonce || ! wp_verify_nonce( $nonce, 'bap_ajax' ) ) {
			wp_send_json_error(
				array(
					'message' => 'نشست شما منقضی شده است. صفحه را تازه کنید.',
					'code'    => 'bap_nonce',
				),
				403
			);
		}
		if ( ! self::current_user_can_panel( $cap ) ) {
			wp_send_json_error(
				array(
					'message' => 'شما مجوز دسترسی به این بخش را ندارید.',
					'code'    => 'bap_cap',
				),
				403
			);
		}
	}

	/**
	 * REST permission callback factory.
	 *
	 * @param string $cap Panel capability.
	 * @return callable
	 */
	public static function rest_permission( $cap ) {
		return static function () use ( $cap ) {
			if ( ! is_user_logged_in() || ! self::current_user_can_panel( $cap ) ) {
				return new WP_Error( 'bap_forbidden', 'دسترسی غیرمجاز.', array( 'status' => rest_authorization_required_code() ) );
			}
			return true;
		};
	}

	/**
	 * Sanitize a multi-line text field.
	 *
	 * @param string $value Raw value.
	 * @return string
	 */
	public static function textarea( $value ) {
		return sanitize_textarea_field( wp_unslash( (string) $value ) );
	}

	/**
	 * Sanitize HTML allowed in descriptions (same set WordPress allows for posts).
	 *
	 * @param string $value Raw HTML.
	 * @return string
	 */
	public static function html( $value ) {
		return wp_kses_post( wp_unslash( (string) $value ) );
	}

	/**
	 * Sanitize a comma separated list of integer IDs into a clean int array.
	 *
	 * @param mixed $value Raw value (array or comma-separated string).
	 * @return int[]
	 */
	public static function id_list( $value ) {
		if ( is_string( $value ) ) {
			$value = bap_normalize_digits( wp_unslash( $value ) );
			$value = preg_split( '/[\s,،]+/u', $value );
		}
		$out = array();
		foreach ( (array) $value as $id ) {
			$id = absint( $id );
			if ( $id > 0 ) {
				$out[] = $id;
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Sanitize a checkbox/boolean POST value to 'yes'/'no'.
	 *
	 * @param mixed $value Raw.
	 * @return string
	 */
	public static function yes_no( $value ) {
		return ! empty( $value ) && ! in_array( $value, array( 'no', '0', 'false', 'off' ), true ) ? 'yes' : 'no';
	}

	/**
	 * Recursively sanitize an array of strings for logs (no passwords/secrets).
	 *
	 * @param mixed $data  Data.
	 * @param int   $depth Depth guard.
	 * @return mixed
	 */
	public static function scrub_log_value( $data, $depth = 0 ) {
		if ( $depth > 4 ) {
			return null;
		}
		if ( is_array( $data ) ) {
			$out = array();
			foreach ( $data as $k => $v ) {
				$key_l = strtolower( (string) $k );
				if ( false !== strpos( $key_l, 'pass' ) || false !== strpos( $key_l, 'secret' ) || false !== strpos( $key_l, 'token' ) || false !== strpos( $key_l, 'key' ) && false === strpos( $key_l, 'order_key' ) ) {
					$out[ $k ] = '***';
					continue;
				}
				$out[ $k ] = self::scrub_log_value( $v, $depth + 1 );
			}
			return $out;
		}
		if ( is_string( $data ) ) {
			return mb_substr( sanitize_text_field( $data ), 0, 300 );
		}
		if ( is_numeric( $data ) || is_bool( $data ) || null === $data ) {
			return $data;
		}
		return null;
	}

	/**
	 * Validate an uploaded file for the media module.
	 *
	 * @param array $file $_FILES entry.
	 * @return true|WP_Error
	 */
	public static function validate_upload( $file ) {
		if ( empty( $file ) || ! isset( $file['error'] ) || is_array( $file['error'] ) ) {
			return new WP_Error( 'bap_upload', 'فایلی انتخاب نشده است.' );
		}
		if ( UPLOAD_ERR_OK !== (int) $file['error'] ) {
			return new WP_Error( 'bap_upload', 'خطا در بارگذاری فایل. لطفاً دوباره تلاش کنید.' );
		}
		if ( empty( $file['size'] ) || (int) $file['size'] <= 0 ) {
			return new WP_Error( 'bap_upload', 'فایل خالی است.' );
		}
		$check = wp_check_filetype_and_ext( $file['tmp_name'], $file['name'] );
		if ( empty( $check['ext'] ) || empty( $check['type'] ) ) {
			return new WP_Error( 'bap_upload', 'نوع فایل مجاز نیست.' );
		}
		return true;
	}
}
