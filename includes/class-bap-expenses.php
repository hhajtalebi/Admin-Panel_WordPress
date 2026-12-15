<?php
/** Manual non-product expense ledger. Not double-entry accounting. */
defined( 'ABSPATH' ) || exit;
final class BAP_Expenses {
	const VERSION = '1';
	public static function table() { global $wpdb; return $wpdb->prefix . 'expenses_bap'; }
	public static function maybe_install() {
		if ( get_option( 'bap_expense_schema_version' ) === self::VERSION ) { return; }
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table = self::table(); $collate = $wpdb->get_charset_collate();
		$sql = "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			request_id char(36) NOT NULL,
			expense_date date NOT NULL,
			category varchar(32) NOT NULL,
			amount decimal(18,4) NOT NULL,
			currency varchar(12) NOT NULL,
			note varchar(500) NOT NULL DEFAULT '',
			created_by bigint(20) unsigned NOT NULL,
			created_gmt datetime NOT NULL,
			voided_by bigint(20) unsigned DEFAULT NULL,
			voided_gmt datetime DEFAULT NULL,
			void_reason varchar(500) NOT NULL DEFAULT '',
			PRIMARY KEY  (id),
			UNIQUE KEY request_id (request_id),
			KEY expense_date (expense_date),
			KEY voided_gmt (voided_gmt)
		) {$collate};";
		dbDelta( $sql );
		$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
		if ( $found === $table ) { update_option( 'bap_expense_schema_version', self::VERSION, false ); }
	}
	public static function categories() { return array( 'shipping' => 'هزینه ارسال', 'fee' => 'کارمزد', 'rent' => 'اجاره', 'wage' => 'حقوق و دستمزد', 'utilities' => 'قبوض و خدمات', 'other' => 'سایر' ); }
	public static function authorize() {
		if ( ! current_user_can( 'manage_options' ) || ! is_super_admin() || ! function_exists( 'wc_get_orders' ) ) { wp_die( 'دسترسی به هزینه‌ها مجاز نیست.', '', array( 'response' => 403 ) ); }
		if ( 'POST' !== strtoupper( $_SERVER['REQUEST_METHOD'] ?? '' ) ) { wp_die( 'روش درخواست نامعتبر است.', '', array( 'response' => 405 ) ); }
	}
	public static function add() {
		self::authorize(); self::maybe_install(); global $wpdb;
		$back = bap_url( 'reports', array( 'expense_view' => '1' ) ); $post = wp_unslash( $_POST );
		$date = isset( $post['expense_date'] ) && is_string( $post['expense_date'] ) ? $post['expense_date'] : '';
		$d = DateTimeImmutable::createFromFormat( '!Y-m-d', $date, wp_timezone() );
		$category = isset( $post['expense_category'] ) && is_string( $post['expense_category'] ) ? sanitize_key( $post['expense_category'] ) : '';
		$amount = isset( $post['expense_amount'] ) && is_string( $post['expense_amount'] ) ? bap_normalize_digits( trim( $post['expense_amount'] ) ) : '';
		$amount = str_replace( array( ',', '،', ' ', "\xc2\xa0" ), '', $amount );
		$note = isset( $post['expense_note'] ) && is_string( $post['expense_note'] ) ? sanitize_textarea_field( $post['expense_note'] ) : '';
		$idempotency = isset( $post['expense_request_id'] ) && is_string( $post['expense_request_id'] ) ? strtolower( $post['expense_request_id'] ) : '';
		if ( ! $d || $d->format( 'Y-m-d' ) !== $date || (int) $d->format( 'Y' ) < 1900 || (int) $d->format( 'Y' ) > 2100 || ! isset( self::categories()[ $category ] ) || ! preg_match( '/\A[0-9]{1,14}(?:\.[0-9]{1,4})?\z/', $amount ) || ! preg_match( '/[1-9]/', $amount ) || strlen( $note ) > 500 || ! preg_match( '/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/', $idempotency ) ) {
			bap_redirect_detail( $back, 'error_validation', 'تاریخ، گروه، مبلغ مثبت یا توضیح هزینه معتبر نیست.' );
		}
		$currency = get_woocommerce_currency();
		if ( ! is_string( $currency ) || ! preg_match( '/\A[A-Z0-9]{1,12}\z/', $currency ) ) { bap_redirect_detail( $back, 'error_validation', 'واحد پول فروشگاه معتبر نیست.' ); }
		$ok = $wpdb->insert( self::table(), array( 'request_id' => $idempotency, 'expense_date' => $date, 'category' => $category, 'amount' => $amount, 'currency' => $currency, 'note' => $note, 'created_by' => get_current_user_id(), 'created_gmt' => current_time( 'mysql', true ) ), array( '%s','%s','%s','%s','%s','%s','%d','%s' ) );
		if ( false === $ok ) {
			$existing = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . self::table() . ' WHERE request_id = %s AND created_by = %d', $idempotency, get_current_user_id() ) );
			if ( $existing ) { bap_redirect_detail( $back, 'settings_saved', 'این درخواست قبلاً ثبت شده است و هزینه تکراری ساخته نشد.' ); }
			bap_redirect_detail( $back, 'error_generic', 'ثبت هزینه ناموفق بود؛ وضعیت پایگاه داده را بررسی کنید.' );
		}
		BAP_Database::log_activity( array( 'action' => 'expense_create', 'object_type' => 'expense', 'object_id' => (int) $wpdb->insert_id, 'title' => 'ثبت هزینه دستی' ) );
		bap_redirect_detail( $back, 'settings_saved', 'هزینه ثبت شد؛ هنوز در سود خالص محاسبه نمی‌شود.' );
	}
	public static function void() {
		self::authorize(); self::maybe_install(); global $wpdb;
		$post = wp_unslash( $_POST );
		$before = isset( $post['expense_before'] ) ? absint( $post['expense_before'] ) : 0;
		$back = bap_url( 'reports', array( 'expense_view' => '1', 'expense_before' => $before ) ) . '#bap-expenses';
		$id = isset( $post['expense_id'] ) ? absint( $post['expense_id'] ) : 0;
		$reason = isset( $post['void_reason'] ) && is_string( $post['void_reason'] ) ? trim( sanitize_textarea_field( $post['void_reason'] ) ) : '';
		if ( ! $id || '' === $reason || strlen( $reason ) > 500 || empty( $post['confirm_void'] ) ) { bap_redirect_detail( $back, 'error_validation', 'شناسه، علت و تأیید ابطال لازم است.' ); }
		$count = $wpdb->query( $wpdb->prepare( 'UPDATE ' . self::table() . ' SET voided_by = %d, voided_gmt = %s, void_reason = %s WHERE id = %d AND voided_gmt IS NULL', get_current_user_id(), current_time( 'mysql', true ), $reason, $id ) );
		if ( false === $count ) { bap_redirect_detail( $back, 'error_generic', 'ابطال هزینه ناموفق بود.' ); }
		if ( 0 === $count ) { bap_redirect_detail( $back, 'error_validation', 'هزینه یافت نشد یا قبلاً باطل شده است.' ); }
		BAP_Database::log_activity( array( 'action' => 'expense_void', 'object_type' => 'expense', 'object_id' => $id, 'title' => 'ابطال هزینه دستی' ) );
		bap_redirect_detail( $back, 'settings_saved', 'هزینه با حفظ سوابق باطل شد.' );
	}
	/** Keyset paging prevents unbounded OFFSET queries. */
	public static function recent( $before = 0 ) {
		global $wpdb; self::maybe_install();
		$sql = 'SELECT id,expense_date,category,amount,currency,note,created_by,created_gmt,voided_by,voided_gmt,void_reason FROM ' . self::table();
		if ( $before > 0 ) { $sql .= $wpdb->prepare( ' WHERE id < %d', $before ); }
		return $wpdb->get_results( $sql . ' ORDER BY id DESC LIMIT 21', ARRAY_A );
	}
	/** Exact decimal aggregates for today and current Jalali month through today, grouped by currency. */
	public static function summary( $now = null ) {
		global $wpdb; self::maybe_install();
		$now = null === $now ? time() : (int) $now;
		$today = ( new DateTimeImmutable( '@' . $now ) )->setTimezone( wp_timezone() )->setTime( 0, 0 );
		$jalali = bap_g2j( (int) $today->format( 'Y' ), (int) $today->format( 'm' ), (int) $today->format( 'd' ) );
		$start = $today->modify( '-' . ( $jalali[2] - 1 ) . ' days' )->format( 'Y-m-d' );
		$date = $today->format( 'Y-m-d' );
		$sql = $wpdb->prepare( 'SELECT currency, SUM(CASE WHEN expense_date = %s THEN amount ELSE 0 END) AS daily, SUM(amount) AS monthly, COUNT(*) AS entries FROM ' . self::table() . ' WHERE voided_gmt IS NULL AND expense_date BETWEEN %s AND %s GROUP BY currency ORDER BY currency', $date, $start, $date );
		$rows = $wpdb->get_results( $sql, ARRAY_A );
		if ( null === $rows ) { return null; }
		return array( 'from' => $start, 'to' => $date, 'rows' => $rows );
	}
}
