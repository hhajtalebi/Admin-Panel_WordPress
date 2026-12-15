<?php
/**
 * Custom database tables for Bagheri Admin Panel.
 *
 * Only data that WordPress/WooCommerce has no native structure for is stored here:
 *  - stock change history
 *  - admin activity log (audit trail)
 *  - internal notifications
 *
 * @package BagheriAdminPanel
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class BAP_Database
 */
class BAP_Database {

	/**
	 * Table name for stock change history.
	 *
	 * @return string
	 */
	public static function stock_table() {
		global $wpdb;
		return $wpdb->prefix . 'stock_changes_bap';
	}

	/**
	 * Table name for activity log.
	 *
	 * @return string
	 */
	public static function activity_table() {
		global $wpdb;
		return $wpdb->prefix . 'activity_log_bap';
	}

	/**
	 * Table name for notifications.
	 *
	 * @return string
	 */
	public static function notifications_table() {
		global $wpdb;
		return $wpdb->prefix . 'notifications_bap';
	}

	/**
	 * Create or update the custom tables.
	 *
	 * @return void
	 */
	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset_collate = $wpdb->get_charset_collate();
		$stock           = self::stock_table();
		$activity        = self::activity_table();
		$notifications   = self::notifications_table();

		$sql_stock = "CREATE TABLE {$stock} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			product_id bigint(20) unsigned NOT NULL DEFAULT 0,
			variation_id bigint(20) unsigned NOT NULL DEFAULT 0,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			old_qty decimal(20,4) DEFAULT NULL,
			new_qty decimal(20,4) DEFAULT NULL,
			delta decimal(20,4) NOT NULL DEFAULT 0,
			reason varchar(255) NOT NULL DEFAULT '',
			source varchar(30) NOT NULL DEFAULT 'panel',
			order_id bigint(20) unsigned NOT NULL DEFAULT 0,
			created_gmt datetime NOT NULL,
			created_local datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY product_id (product_id),
			KEY variation_id (variation_id),
			KEY created_gmt (created_gmt)
		) {$charset_collate};";

		$sql_activity = "CREATE TABLE {$activity} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			action varchar(60) NOT NULL DEFAULT '',
			object_type varchar(40) NOT NULL DEFAULT '',
			object_id bigint(20) unsigned NOT NULL DEFAULT 0,
			title varchar(255) NOT NULL DEFAULT '',
			details longtext NULL,
			ip varchar(100) NOT NULL DEFAULT '',
			created_gmt datetime NOT NULL,
			created_local datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY user_id (user_id),
			KEY action (action),
			KEY object_type (object_type),
			KEY created_gmt (created_gmt)
		) {$charset_collate};";

		$sql_notifications = "CREATE TABLE {$notifications} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			type varchar(40) NOT NULL DEFAULT '',
			tone varchar(20) NOT NULL DEFAULT 'info',
			title varchar(255) NOT NULL DEFAULT '',
			message text NULL,
			link varchar(500) NOT NULL DEFAULT '',
			object_type varchar(40) NOT NULL DEFAULT '',
			object_id bigint(20) unsigned NOT NULL DEFAULT 0,
			dedupe_key varchar(191) NOT NULL DEFAULT '',
			is_read tinyint(1) NOT NULL DEFAULT 0,
			created_gmt datetime NOT NULL,
			created_local datetime NOT NULL,
			read_gmt datetime DEFAULT NULL,
			PRIMARY KEY  (id),
			KEY type (type),
			KEY is_read (is_read),
			KEY dedupe_key (dedupe_key),
			KEY created_gmt (created_gmt)
		) {$charset_collate};";

		dbDelta( $sql_stock );
		dbDelta( $sql_activity );
		dbDelta( $sql_notifications );

		if ( class_exists( 'BAP_Auth_OTP' ) ) {
			BAP_Auth_OTP::install_table();
		}
		if ( class_exists( 'BAP_Suppliers' ) ) {
			BAP_Suppliers::install_tables();
		}

		update_option( 'bap_db_version', BAP_DB_VERSION, false );
	}

	/**
	 * Drop the custom tables (used by uninstall only, after explicit opt-in).
	 *
	 * @return void
	 */
	public static function drop_tables() {
		global $wpdb;
		$tables = array( self::stock_table(), self::activity_table(), self::notifications_table() );
		foreach ( $tables as $table ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- table names are internal constants.
			$wpdb->query( "DROP TABLE IF EXISTS {$table}" );
		}
		delete_option( 'bap_db_version' );
	}

	/**
	 * Current GMT datetime string.
	 *
	 * @return string
	 */
	public static function now_gmt() {
		return current_time( 'mysql', true );
	}

	/**
	 * Current site-local datetime string.
	 *
	 * @return string
	 */
	public static function now_local() {
		return current_time( 'mysql' );
	}

	/**
	 * Record a stock change.
	 *
	 * @param array $args {
	 *     @type int    $product_id   Product ID.
	 *     @type int    $variation_id Variation ID (0 for simple).
	 *     @type float  $old_qty      Previous quantity (nullable).
	 *     @type float  $new_qty      New quantity (nullable).
	 *     @type string $reason       Reason text.
	 *     @type string $source       panel|system|order.
	 *     @type int    $order_id     Related order ID, if any.
	 *     @type int    $user_id      Acting user; defaults to current user.
	 * }
	 * @return int Inserted row ID (0 on failure).
	 */
	public static function log_stock( $args ) {
		global $wpdb;

		$args = wp_parse_args(
			$args,
			array(
				'product_id'   => 0,
				'variation_id' => 0,
				'old_qty'      => null,
				'new_qty'      => null,
				'reason'       => '',
				'source'       => 'panel',
				'order_id'     => 0,
				'user_id'      => get_current_user_id(),
			)
		);

		$old = null === $args['old_qty'] ? null : (float) $args['old_qty'];
		$new = null === $args['new_qty'] ? null : (float) $args['new_qty'];

		$delta = 0.0;
		if ( null !== $old && null !== $new ) {
			$delta = $new - $old;
		}

		$ok = $wpdb->insert(
			self::stock_table(),
			array(
				'product_id'    => absint( $args['product_id'] ),
				'variation_id'  => absint( $args['variation_id'] ),
				'user_id'       => absint( $args['user_id'] ),
				'old_qty'       => $old,
				'new_qty'       => $new,
				'delta'         => $delta,
				'reason'        => mb_substr( sanitize_text_field( (string) $args['reason'] ), 0, 250 ),
				'source'        => sanitize_key( $args['source'] ),
				'order_id'      => absint( $args['order_id'] ),
				'created_gmt'   => self::now_gmt(),
				'created_local' => self::now_local(),
			),
			array( '%d', '%d', '%d', '%f', '%f', '%f', '%s', '%s', '%d', '%s', '%s' )
		);

		return $ok ? (int) $wpdb->insert_id : 0;
	}

	/**
	 * Record an admin activity (audit log).
	 *
	 * @param array $args {
	 *     @type string $action      Machine action key, e.g. product_update.
	 *     @type string $object_type Object type, e.g. product.
	 *     @type int    $object_id   Object ID.
	 *     @type string $title       Human readable title.
	 *     @type array  $details     Before/after data (no secrets!).
	 * }
	 * @return int
	 */
	public static function log_activity( $args ) {
		global $wpdb;

		$args = wp_parse_args(
			$args,
			array(
				'action'      => '',
				'object_type' => '',
				'object_id'   => 0,
				'title'       => '',
				'details'     => array(),
			)
		);

		$details = '';
		if ( ! empty( $args['details'] ) ) {
			$details = wp_json_encode( $args['details'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		}

		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';

		$ok = $wpdb->insert(
			self::activity_table(),
			array(
				'user_id'       => get_current_user_id(),
				'action'        => sanitize_key( $args['action'] ),
				'object_type'   => sanitize_key( $args['object_type'] ),
				'object_id'     => absint( $args['object_id'] ),
				'title'         => mb_substr( sanitize_text_field( (string) $args['title'] ), 0, 250 ),
				'details'       => $details,
				'ip'            => $ip,
				'created_gmt'   => self::now_gmt(),
				'created_local' => self::now_local(),
			),
			array( '%d', '%s', '%s', '%d', '%s', '%s', '%s', '%s', '%s' )
		);

		return $ok ? (int) $wpdb->insert_id : 0;
	}

	/**
	 * Add an internal notification (deduplicated while an unread duplicate exists).
	 *
	 * @param array $args {
	 *     @type string $type        Notification type key.
	 *     @type string $tone        info|success|warning|danger.
	 *     @type string $title       Title.
	 *     @type string $message     Body text.
	 *     @type string $link        Panel link (URL built with bap_url or admin url).
	 *     @type string $object_type Related object type.
	 *     @type int    $object_id   Related object ID.
	 *     @type string $dedupe_key  Optional dedupe key.
	 * }
	 * @return int Notification ID (0 when deduplicated/failed).
	 */
	public static function add_notification( $args ) {
		global $wpdb;

		$args = wp_parse_args(
			$args,
			array(
				'type'        => 'system',
				'tone'        => 'info',
				'title'       => '',
				'message'     => '',
				'link'        => '',
				'object_type' => '',
				'object_id'   => 0,
				'dedupe_key'  => '',
			)
		);

		$table = self::notifications_table();

		if ( $args['dedupe_key'] ) {
			// Skip when an unread notification with the same key exists.
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is internal.
			$exists = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE dedupe_key = %s AND is_read = 0 LIMIT 1", $args['dedupe_key'] ) );
			if ( $exists ) {
				return 0;
			}
		}

		$ok = $wpdb->insert(
			$table,
			array(
				'type'          => sanitize_key( $args['type'] ),
				'tone'          => sanitize_key( $args['tone'] ),
				'title'         => mb_substr( sanitize_text_field( (string) $args['title'] ), 0, 250 ),
				'message'       => wp_kses_post( (string) $args['message'] ),
				'link'          => esc_url_raw( (string) $args['link'] ),
				'object_type'   => sanitize_key( $args['object_type'] ),
				'object_id'     => absint( $args['object_id'] ),
				'dedupe_key'    => mb_substr( (string) $args['dedupe_key'], 0, 190 ),
				'is_read'       => 0,
				'created_gmt'   => self::now_gmt(),
				'created_local' => self::now_local(),
			),
			array( '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%d', '%s', '%s' )
		);

		return $ok ? (int) $wpdb->insert_id : 0;
	}

	/**
	 * Count unread notifications.
	 *
	 * @return int
	 */
	public static function count_unread_notifications() {
		global $wpdb;
		$table = self::notifications_table();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is internal.
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE is_read = 0" );
	}

	/**
	 * Fetch notifications.
	 *
	 * @param array $args limit, offset, unread_only, type.
	 * @return array
	 */
	public static function get_notifications( $args = array() ) {
		global $wpdb;
		$args  = wp_parse_args(
			$args,
			array(
				'limit'       => 20,
				'offset'      => 0,
				'unread_only' => false,
				'type'        => '',
			)
		);
		$table = self::notifications_table();
		$where = '1=1';
		$prep  = array();
		if ( $args['unread_only'] ) {
			$where .= ' AND is_read = 0';
		}
		if ( $args['type'] ) {
			$where .= ' AND type = %s';
			$prep[] = $args['type'];
		}
		$prep[] = max( 1, (int) $args['limit'] );
		$prep[] = max( 0, (int) $args['offset'] );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- table internal, placeholders built dynamically.
		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE {$where} ORDER BY id DESC LIMIT %d OFFSET %d", $prep ) );
	}

	/**
	 * Total notifications count.
	 *
	 * @param bool $unread_only Count only unread.
	 * @return int
	 */
	public static function count_notifications( $unread_only = false ) {
		global $wpdb;
		$table = self::notifications_table();
		if ( $unread_only ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal table.
			return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE is_read = 0" );
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal table.
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );
	}

	/**
	 * Mark notifications read.
	 *
	 * @param array|string $ids  Array of IDs or 'all'.
	 * @return int Rows updated.
	 */
	public static function mark_notifications_read( $ids = 'all' ) {
		global $wpdb;
		$table = self::notifications_table();
		if ( 'all' === $ids ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal table.
			$updated = $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET is_read = 1, read_gmt = %s WHERE is_read = 0", self::now_gmt() ) );
			return (int) $updated;
		}
		$ids = array_filter( array_map( 'absint', (array) $ids ) );
		if ( empty( $ids ) ) {
			return 0;
		}
		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$params       = array_merge( array( self::now_gmt() ), $ids );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- placeholders built from count.
		$updated = $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET is_read = 1, read_gmt = %s WHERE id IN ({$placeholders})", $params ) );
		return (int) $updated;
	}

	/**
	 * Delete old notifications beyond retention days.
	 *
	 * @param int $days Days to keep.
	 * @return int Rows deleted.
	 */
	public static function prune_notifications( $days ) {
		global $wpdb;
		$days  = max( 1, (int) $days );
		$table = self::notifications_table();
		$cut   = gmdate( 'Y-m-d H:i:s', time() - ( $days * DAY_IN_SECONDS ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal table.
		return (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE created_gmt < %s", $cut ) );
	}

	/**
	 * Delete old activity rows beyond retention days.
	 *
	 * @param int $days Days to keep.
	 * @return int Rows deleted.
	 */
	public static function prune_activity( $days ) {
		global $wpdb;
		$days  = max( 1, (int) $days );
		$table = self::activity_table();
		$cut   = gmdate( 'Y-m-d H:i:s', time() - ( $days * DAY_IN_SECONDS ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal table.
		return (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE created_gmt < %s", $cut ) );
	}

	/**
	 * Query the stock change log with pagination.
	 *
	 * @param array $args Filters: product_id, search, source, from_gmt, to_gmt, user_id, limit, offset, orderby, order.
	 * @return array{rows:array,total:int}
	 */
	public static function query_stock_log( $args = array() ) {
		global $wpdb;
		$args  = wp_parse_args(
			$args,
			array(
				'product_id' => 0,
				'search'     => '',
				'source'     => '',
				'from_gmt'   => '',
				'to_gmt'     => '',
				'user_id'    => 0,
				'limit'      => 20,
				'offset'     => 0,
				'orderby'    => 'id',
				'order'      => 'DESC',
			)
		);
		$table = self::stock_table();
		$where = '1=1';
		$prep  = array();

		if ( $args['product_id'] ) {
			$where .= ' AND (product_id = %d OR variation_id = %d)';
			$prep[] = (int) $args['product_id'];
			$prep[] = (int) $args['product_id'];
		}
		if ( '' !== $args['source'] ) {
			$where .= ' AND source = %s';
			$prep[] = sanitize_key( $args['source'] );
		}
		if ( $args['user_id'] ) {
			$where .= ' AND user_id = %d';
			$prep[] = (int) $args['user_id'];
		}
		if ( $args['from_gmt'] ) {
			$where  .= ' AND created_gmt >= %s';
			$prep[]  = $args['from_gmt'];
		}
		if ( $args['to_gmt'] ) {
			$where  .= ' AND created_gmt <= %s';
			$prep[]  = $args['to_gmt'];
		}
		if ( '' !== $args['search'] ) {
			$like   = '%' . $wpdb->esc_like( $args['search'] ) . '%';
			$where .= ' AND (reason LIKE %s)';
			$prep[] = $like;
		}

		$allowed_orderby = array( 'id', 'product_id', 'created_gmt', 'delta' );
		$orderby         = in_array( $args['orderby'], $allowed_orderby, true ) ? $args['orderby'] : 'id';
		$order           = 'ASC' === strtoupper( $args['order'] ) ? 'ASC' : 'DESC';

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
		$total = (int) $wpdb->get_var( $prep ? $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE {$where}", $prep ) : "SELECT COUNT(*) FROM {$table} WHERE {$where}" );

		$prep[] = max( 1, (int) $args['limit'] );
		$prep[] = max( 0, (int) $args['offset'] );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE {$where} ORDER BY {$orderby} {$order} LIMIT %d OFFSET %d", $prep ) );

		return array( 'rows' => $rows ? $rows : array(), 'total' => $total );
	}

	/**
	 * Query the activity log with pagination.
	 *
	 * @param array $args Filters: user_id, action, object_type, search, from_gmt, to_gmt, limit, offset.
	 * @return array{rows:array,total:int}
	 */
	public static function query_activity( $args = array() ) {
		global $wpdb;
		$args  = wp_parse_args(
			$args,
			array(
				'user_id'     => 0,
				'action'      => '',
				'object_type' => '',
				'search'      => '',
				'from_gmt'    => '',
				'to_gmt'      => '',
				'limit'       => 20,
				'offset'      => 0,
			)
		);
		$table = self::activity_table();
		$where = '1=1';
		$prep  = array();

		if ( $args['user_id'] ) {
			$where .= ' AND user_id = %d';
			$prep[] = (int) $args['user_id'];
		}
		if ( '' !== $args['action'] ) {
			$where .= ' AND action = %s';
			$prep[] = sanitize_key( $args['action'] );
		}
		if ( '' !== $args['object_type'] ) {
			$where .= ' AND object_type = %s';
			$prep[] = sanitize_key( $args['object_type'] );
		}
		if ( $args['from_gmt'] ) {
			$where  .= ' AND created_gmt >= %s';
			$prep[]  = $args['from_gmt'];
		}
		if ( $args['to_gmt'] ) {
			$where  .= ' AND created_gmt <= %s';
			$prep[]  = $args['to_gmt'];
		}
		if ( '' !== $args['search'] ) {
			$like   = '%' . $wpdb->esc_like( $args['search'] ) . '%';
			$where .= ' AND (title LIKE %s OR details LIKE %s)';
			$prep[] = $like;
			$prep[] = $like;
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
		$total = (int) $wpdb->get_var( $prep ? $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE {$where}", $prep ) : "SELECT COUNT(*) FROM {$table} WHERE {$where}" );

		$prep[] = max( 1, (int) $args['limit'] );
		$prep[] = max( 0, (int) $args['offset'] );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE {$where} ORDER BY id DESC LIMIT %d OFFSET %d", $prep ) );

		return array( 'rows' => $rows ? $rows : array(), 'total' => $total );
	}

	/**
	 * Distinct actions available in the activity log (for filter dropdown).
	 *
	 * @return array
	 */
	public static function activity_action_options() {
		return array(
			'product_create'   => 'افزودن محصول',
			'product_update'   => 'ویرایش محصول',
			'product_delete'   => 'حذف محصول',
			'product_trash'    => 'انتقال محصول به زباله‌دان',
			'product_restore'  => 'بازیابی محصول',
			'product_duplicate'=> 'کپی محصول',
			'product_bulk'     => 'عملیات گروهی محصولات',
			'variation_update' => 'ویرایش متغیر محصول',
			'stock_change'     => 'تغییر موجودی',
			'category_create'  => 'افزودن دسته‌بندی',
			'category_update'  => 'ویرایش دسته‌بندی',
			'category_delete'  => 'حذف دسته‌بندی',
			'order_status'     => 'تغییر وضعیت سفارش',
			'order_note'       => 'یادداشت سفارش',
			'order_item_add'   => 'افزودن محصول به سفارش',
			'order_item_remove'=> 'حذف محصول از سفارش',
			'order_item_qty'   => 'تغییر تعداد محصول سفارش',
			'order_email'      => 'ارسال مجدد اعلان سفارش',
			'customer_create'  => 'ایجاد مشتری',
			'customer_update'  => 'ویرایش مشتری',
			'customer_delete'  => 'حذف مشتری',
			'coupon_create'    => 'ایجاد کوپن',
			'coupon_update'    => 'ویرایش کوپن',
			'coupon_delete'    => 'حذف کوپن',
			'settings_update'  => 'تغییر تنظیمات',
			'content_create'   => 'ایجاد محتوا',
			'content_update'   => 'ویرایش محتوا',
			'content_delete'   => 'حذف محتوا',
			'comment_moderate' => 'مدیریت دیدگاه',
			'media_upload'     => 'بارگذاری رسانه',
			'media_delete'     => 'حذف رسانه',
			'user_update'      => 'ویرایش کاربر',
			'caps_update'      => 'تغییر دسترسی نقش‌ها',
			'notification_read'=> 'خواندن اعلان‌ها',
		);
	}

	/**
	 * Delete all plugin transient caches.
	 *
	 * @return void
	 */
	public static function clear_report_cache() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- cache invalidation query.
		$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_bap_%' OR option_name LIKE '_transient_timeout_bap_%'" );
	}
}
