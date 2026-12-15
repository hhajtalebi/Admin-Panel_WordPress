<?php
/**
 * CSV export handler for panel reports and lists.
 *
 * Security:
 *  - requires a valid nonce AND the matching capability (verified by caller via admin-post)
 *  - streams rows directly; never writes to disk
 *  - neutralizes spreadsheet formula injection (leading = + - @ are prefixed with ')
 *  - UTF-8 BOM so Excel opens Persian correctly
 *
 * @package BagheriAdminPanel
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class BAP_Export
 */
class BAP_Export {

	/**
	 * Buffered export rows.
	 *
	 * @var array
	 */
	protected static $rows = array();

	/**
	 * Requested output format: csv|xlsx.
	 *
	 * @var string
	 */
	protected static $format = 'csv';

	/**
	 * Export base filename (sanitized, no extension).
	 *
	 * @var string
	 */
	protected static $filename = 'bap-export';

	/**
	 * Worksheet title for XLSX output.
	 *
	 * @var string
	 */
	protected static $sheet = 'گزارش';

	/**
	 * Register admin-post endpoints.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_post_bap_export', array( __CLASS__, 'handle_export' ) );
	}

	/**
	 * Handle an export request.
	 *
	 * @return void
	 */
	public static function handle_export() {
		$type = isset( $_GET['type'] ) ? sanitize_key( wp_unslash( $_GET['type'] ) ) : '';
		$nonce = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';

		if ( ! $nonce || ! wp_verify_nonce( $nonce, 'bap_export_' . $type ) ) {
			wp_die( esc_html__( 'درخواست نامعتبر است.', 'bagheri-admin-panel' ), '', array( 'response' => 403 ) );
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- nonce verified above.
		$args = array(
			'range'       => isset( $_GET['range'] ) ? sanitize_key( wp_unslash( $_GET['range'] ) ) : '30days',
			'from'        => isset( $_GET['from'] ) ? bap_sanitize_date( wp_unslash( $_GET['from'] ) ) : '',
			'to'          => isset( $_GET['to'] ) ? bap_sanitize_date( wp_unslash( $_GET['to'] ) ) : '',
			'report'      => isset( $_GET['report'] ) ? sanitize_key( wp_unslash( $_GET['report'] ) ) : 'sales',
			's'           => isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '',
			'status'      => isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '',
			'sort'        => isset( $_GET['sort'] ) ? sanitize_key( wp_unslash( $_GET['sort'] ) ) : 'date_desc',
			'action_type' => isset( $_GET['action_type'] ) ? sanitize_key( wp_unslash( $_GET['action_type'] ) ) : '',
			'user'        => isset( $_GET['user'] ) ? absint( wp_unslash( $_GET['user'] ) ) : 0,
		);
		// phpcs:enable

		switch ( $type ) {
			case 'customers':
				if ( ! BAP_Capabilities::user_can( 'bap_manage_customers' ) ) {
					wp_die( esc_html__( 'دسترسی غیرمجاز.', 'bagheri-admin-panel' ), '', array( 'response' => 403 ) );
				}
				self::export_customers( $args );
				break;
			case 'orders':
				if ( ! BAP_Capabilities::user_can( 'bap_manage_orders' ) ) {
					wp_die( esc_html__( 'دسترسی غیرمجاز.', 'bagheri-admin-panel' ), '', array( 'response' => 403 ) );
				}
				self::export_orders( $args );
				break;
			case 'products':
			case 'inventory':
				if ( ! BAP_Capabilities::user_can( 'bap_manage_products' ) && ! BAP_Capabilities::user_can( 'bap_manage_inventory' ) ) {
					wp_die( esc_html__( 'دسترسی غیرمجاز.', 'bagheri-admin-panel' ), '', array( 'response' => 403 ) );
				}
				self::export_products( $args, $type );
				break;
			case 'report':
				if ( ! BAP_Capabilities::user_can( 'bap_view_reports' ) ) {
					wp_die( esc_html__( 'دسترسی غیرمجاز.', 'bagheri-admin-panel' ), '', array( 'response' => 403 ) );
				}
				self::export_report( $args );
				break;
			case 'suppliers':
			case 'purchases':
				if ( ! BAP_Capabilities::user_can( 'bap_manage_inventory' ) ) {
					wp_die( esc_html__( 'دسترسی غیرمجاز.', 'bagheri-admin-panel' ), '', array( 'response' => 403 ) );
				}
				self::export_suppliers( $args, $type );
				break;
			case 'coupons':
				if ( ! BAP_Capabilities::user_can( 'bap_manage_coupons' ) ) {
					wp_die( esc_html__( 'دسترسی غیرمجاز.', 'bagheri-admin-panel' ), '', array( 'response' => 403 ) );
				}
				self::export_coupons( $args );
				break;
			case 'activity':
				if ( ! BAP_Capabilities::user_can( 'bap_view_activity' ) ) {
					wp_die( esc_html__( 'دسترسی غیرمجاز.', 'bagheri-admin-panel' ), '', array( 'response' => 403 ) );
				}
				self::export_activity( $args );
				break;
			default:
				wp_die( esc_html__( 'نوع خروجی نامعتبر است.', 'bagheri-admin-panel' ), '', array( 'response' => 400 ) );
		}
		if ( 'print' === self::$format ) { self::print_preview( $args, $type ); } else { self::flush(); }
		exit;
	}

	/** Printable HTML lets the browser shape RTL text and save the result as PDF. */
	protected static function print_preview( $args, $type ) {
		$range = bap_resolve_range( $args['range'], $args['from'], $args['to'] );
		$header = array_shift( self::$rows );
		nocache_headers();
		header( 'Content-Type: text/html; charset=UTF-8' );
		header( 'X-Content-Type-Options: nosniff' );
		?>
<!doctype html><html lang="fa" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?php echo esc_html( self::$sheet . ' - ' . get_bloginfo( 'name' ) ); ?></title>
<link rel="stylesheet" href="<?php echo esc_url( BAP_PLUGIN_URL . 'assets/css/fonts.css?ver=' . BAP_VERSION ); ?>">
<link rel="stylesheet" href="<?php echo esc_url( BAP_PLUGIN_URL . 'assets/css/print-letterhead.css?ver=' . BAP_VERSION ); ?>">
<script defer src="<?php echo esc_url( BAP_PLUGIN_URL . 'assets/js/print-ready.js?ver=' . BAP_VERSION ); ?>"></script>
<style>
*{box-sizing:border-box}body{font:13px/1.8 Vazirmatn,Tahoma,sans-serif;color:#172d49;background:#f1f4f8;margin:0;padding:20px} .toolbar,.sheet{max-width:1200px;margin:0 auto} .toolbar{margin-bottom:12px;display:flex;gap:10px;align-items:center;flex-wrap:wrap}.toolbar button{font:inherit;background:#ed8b20;color:#fff;border:0;border-radius:8px;padding:9px 18px;cursor:pointer}.hint{font-size:12px;color:#52657c}.sheet{background:#fff;padding:24px;box-shadow:0 4px 24px #10294515;border-top:5px solid #ed8b20}.head{border-bottom:2px solid #172d49;margin-bottom:14px;padding-bottom:10px}.head h1{margin:0;font-size:21px}.head p{margin:3px 0;color:#52657c}.table-wrap{overflow-x:auto}table{width:100%;border-collapse:collapse;table-layout:auto;font-size:11px}th,td{padding:7px 8px;text-align:right;border-bottom:1px solid #dbe2eb;overflow-wrap:anywhere;vertical-align:top}th{background:#eaf0f7;color:#172d49}tr:nth-child(even){background:#f9fafc}.note{font-size:11px;color:#52657c;margin-top:15px}@media(max-width:600px){body{padding:8px}.sheet{padding:12px}table{min-width:620px}}@media print{@page{size:A4 landscape;margin:12mm}body{background:#fff;padding:0} .toolbar{display:none}.sheet{padding:0;border:0;box-shadow:none;max-width:none}.table-wrap{overflow:visible}table{min-width:0;width:100%;font-size:9px}th,td{padding:4px}thead{display:table-header-group}tr{break-inside:avoid} .head{break-after:avoid}th{background:#eaf0f7!important;print-color-adjust:exact;-webkit-print-color-adjust:exact}}
</style></head><body><div class="toolbar"><button type="button" data-bap-print-document>چاپ / ذخیره PDF</button><span class="hint">در پنجره چاپ، گزینه ذخیره به‌صورت PDF را انتخاب کنید.</span></div>
<main class="sheet"><?php if ( 'orders' === $type ) { bap_print_store_letterhead(); } ?><header class="head"><h1><?php echo esc_html( self::$sheet ); ?></h1><p><?php echo esc_html( get_bloginfo( 'name' ) ); ?> — <?php echo esc_html( $range['label'] ); ?><?php if ( $range['from'] ) : ?>: <?php echo esc_html( bap_print_jalali_date( $range['from'] ) . ' تا ' . bap_print_jalali_date( $range['to'] ) ); ?><?php endif; ?></p>
<?php if ( 'orders' === $type ) : ?><p>وضعیت: <?php echo esc_html( $args['status'] ? bap_order_status_label( $args['status'] ) : 'همه' ); ?> | جستجو: <?php echo esc_html( $args['s'] ? $args['s'] : 'همه' ); ?></p><?php endif; ?></header>
<div class="table-wrap"><table><thead><tr><?php foreach ( (array) $header as $cell ) : ?><th scope="col"><?php echo esc_html( (string) $cell ); ?></th><?php endforeach; ?></tr></thead><tbody>
<?php if ( empty( self::$rows ) ) : ?><tr><td colspan="<?php echo esc_attr( max( 1, count( (array) $header ) ) ); ?>">داده‌ای یافت نشد.</td></tr><?php else : foreach ( self::$rows as $row ) : ?><tr><?php foreach ( (array) $row as $cell ) : ?><td><?php echo esc_html( (string) $cell ); ?></td><?php endforeach; ?></tr><?php endforeach; endif; ?>
</tbody></table></div><p class="note">این خروجی بر اساس داده‌های فعلی ساخته شده است. محدودیت تعداد ردیف‌ها مانند خروجی Excel است؛ آمار موجودی مربوط به زمان تهیه گزارش است.</p></main></body></html>
		<?php
	}

	/**
	 * Stream an arbitrary table (header + rows) as CSV or XLSX.
	 *
	 * Used by modules that own their export endpoint (e.g. the activity log).
	 * Caller must have verified nonce + capability.
	 *
	 * @param string $filename Base filename (no extension).
	 * @param string $sheet    Worksheet title (XLSX).
	 * @param array  $header   Header cells.
	 * @param array  $rows     Row arrays.
	 * @param string $format   csv|xlsx.
	 * @return void
	 */
	public static function stream( $filename, $sheet, $header, $rows, $format = 'csv' ) {
		self::$filename = sanitize_file_name( $filename );
		self::$sheet    = '' !== (string) $sheet ? (string) $sheet : 'گزارش';
		self::$format   = in_array( $format, array( 'xlsx' ), true ) ? 'xlsx' : 'csv';
		self::$rows     = array();
		if ( ! empty( $header ) ) {
			self::$rows[] = array_values( (array) $header );
		}
		foreach ( (array) $rows as $row ) {
			self::$rows[] = array_values( (array) $row );
		}
		self::flush();
	}

	/**
	 * Send CSV headers.
	 *
	 * @param string $filename Base filename (no extension).
	 * @return void
	 */
	protected static function send_headers( $filename ) {
		self::$filename = sanitize_file_name( $filename );
		self::$rows     = array();

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nonce verified in handle_export().
		$format         = isset( $_GET['format'] ) ? sanitize_key( wp_unslash( $_GET['format'] ) ) : 'csv';
		self::$format   = in_array( $format, array( 'csv', 'xlsx', 'print' ), true ) ? $format : 'csv';

		$titles = array(
			'bap-customers'              => 'مشتریان',
			'bap-orders'                 => 'سفارشات',
			'bap-products'               => 'محصولات',
			'bap-inventory'              => 'انبار',
			'bap-coupons'                => 'کوپن‌ها',
			'bap-report-top-products'    => 'پرفروش‌ترین محصولات',
			'bap-report-daily-sales'     => 'فروش روزانه',
			'bap-report-top-customers'   => 'برترین مشتریان',
			'bap-report-inventory'       => 'موجودی انبار',
			'bap-report-coupons'         => 'استفاده از کوپن‌ها',
			'bap-report-sales-orders'    => 'گزارش فروش',
			'bap-activity'               => 'گزارش فعالیت',
		);
		self::$sheet = isset( $titles[ self::$filename ] ) ? $titles[ self::$filename ] : 'گزارش';
	}

	/**
	 * Flush the buffered rows in the requested format (CSV or XLSX).
	 *
	 * @return void
	 */
	protected static function flush() {
		if ( 'xlsx' === self::$format ) {
			BAP_Xlsx::output( self::$filename, self::$rows, self::$sheet );
			return;
		}

		$filename = self::$filename . '-' . wp_date( 'Y-m-d' ) . '.csv';
		nocache_headers();
		header( 'Content-Type: text/csv; charset=UTF-8' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
		header( 'X-Content-Type-Options: nosniff' );

		// UTF-8 BOM for Excel.
		echo "\xEF\xBB\xBF";

		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- direct output stream.
		foreach ( self::$rows as $row ) {
			$safe = array();
			foreach ( (array) $row as $cell ) {
				$cell = (string) $cell;
				// Neutralize spreadsheet formulas.
				if ( '' !== $cell && in_array( $cell[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ) {
					$cell = "'" . $cell;
				}
				$safe[] = $cell;
			}
			fputcsv( $out, $safe );
		}
		fclose( $out );
	}

	/**
	 * Output a CSV row with formula-injection protection.
	 *
	 * @param mixed $row Array of cells.
	 * @return void
	 */
	protected static function put_row( $row ) {
		self::$rows[] = (array) $row;
	}

	/**
	 * Export customers list (registered customers + guests who ordered).
	 *
	 * @param array $args Query args.
	 * @return void
	 */
	protected static function export_customers( $args ) {
		self::send_headers( 'bap-customers' );
		self::put_row( array( 'شناسه', 'نام', 'ایمیل', 'شماره موبایل', 'تاریخ عضویت', 'تعداد سفارشات', 'مجموع خرید', 'آخرین خرید' ) );

		$search = $args['s'];
		$paged  = 1;
		do {
			$query_args = array(
				'number'     => 200,
				'paged'      => $paged,
				'orderby'    => 'registered',
				'order'      => 'DESC',
				'count_total' => true,
			);
			$query_args['role__in'] = array( 'customer', 'subscriber' );
			if ( '' !== $search ) {
				$query_args['search']         = '*' . $search . '*';
				$query_args['search_columns'] = array( 'user_login', 'user_email', 'display_name' );
			}
			$q     = new WP_User_Query( $query_args );
			$users = $q->get_results();
			foreach ( $users as $user ) {
				$customer = new WC_Customer( $user->ID );
				$last     = wc_get_customer_last_order( $user->ID );
				self::put_row(
					array(
						$user->ID,
						$user->display_name,
						$user->user_email,
						$customer->get_billing_phone(),
						$user->user_registered,
						$customer->get_order_count(),
						$customer->get_total_spent(),
						$last ? $last->get_date_created()->date( 'Y-m-d H:i' ) : '',
					)
				);
			}
			$paged++;
		} while ( count( $users ) === 200 && $paged < 50 );
	}

	/**
	 * Export orders matching the current list filters.
	 *
	 * @param array $args Query args.
	 * @return void
	 */
	protected static function export_orders( $args ) {
		self::send_headers( 'bap-orders' );
		self::put_row( array( 'شماره سفارش', 'تاریخ ثبت سفارش', 'مشتری', 'موبایل', 'ایمیل', 'مبلغ کل', 'ارز', 'وضعیت سفارش', 'وضعیت پرداخت', 'روش پرداخت', 'روش ارسال' ) );

		$statuses = BAP_Dashboard::all_statuses();
		if ( $args['status'] && isset( bap_order_status_labels()[ $args['status'] ] ) ) {
			$statuses = array( 'wc-' . $args['status'] );
		}

		$range = bap_resolve_range( $args['range'], $args['from'], $args['to'] );
		$page  = 1;
		do {
			$q_args = array(
				'limit'  => 100,
				'page'   => $page,
				'type'   => 'shop_order',
				'status' => $statuses,
				'return' => 'objects',
			);
			if ( $range['from_ts'] && $range['to_ts'] && 'all' !== $range['preset'] ) {
				$q_args['date_created'] = $range['from_ts'] . '...' . $range['to_ts'];
			}
			if ( $args['s'] ) {
				$q_args['s'] = $args['s'];
			}
			if ( 'print' === self::$format ) {
				// Reuse list query for numeric ID/phone search and ordering.
				BAP_Modules::load_all();
				$list_args = array_merge( $args, array( 'paged' => $page, 'per' => 100 ) );
				$list = BAP_Module_Orders::query( $list_args );
				$orders = $list['orders'];
			} else {
				$orders = wc_get_orders( $q_args );
			}
			foreach ( $orders as $order ) {
				$created = $order->get_date_created();
				$payment = bap_order_payment_state( $order );
				self::put_row(
					array(
						$order->get_order_number(),
						$created ? ( 'print' === self::$format ? bap_print_jalali_date( $created, true ) : $created->date( 'Y-m-d H:i' ) ) : '',
						bap_order_customer_name( $order ),
						$order->get_billing_phone(),
						$order->get_billing_email(),
						$order->get_total(),
						$order->get_currency(),
						bap_order_status_label( $order->get_status() ),
						$payment['label'],
						$order->get_payment_method_title(),
						$order->get_shipping_method(),
					)
				);
			}
			$page++;
		} while ( count( $orders ) === 100 && $page < 100 );
	}

	/**
	 * Export products or inventory snapshot.
	 *
	 * @param array  $args Query args.
	 * @param string $type products|inventory.
	 * @return void
	 */
	protected static function export_products( $args, $type ) {
		self::send_headers( 'inventory' === $type ? 'bap-inventory' : 'bap-products' );
		self::put_row( array( 'شناسه', 'نام', 'SKU', 'نوع', 'قیمت اصلی', 'قیمت فروش ویژه', 'موجودی', 'وضعیت موجودی', 'وضعیت انتشار', 'دسته‌بندی' ) );

		$page = 1;
		do {
			$q_args = array(
				'limit'  => 100,
				'page'   => $page,
				'status' => array( 'publish', 'draft', 'pending', 'private' ),
				'return' => 'objects',
			);
			if ( $args['s'] ) {
				$q_args['s'] = $args['s'];
			}
			if ( 'inventory' === $type ) {
				$q_args['type'] = array( 'simple', 'variation' );
			}
			$products = wc_get_products( $q_args );
			foreach ( $products as $p ) {
				$state = bap_product_stock_state( $p );
				$cats  = wp_get_post_terms( $p->get_id(), 'product_cat', array( 'fields' => 'names' ) );
				self::put_row(
					array(
						$p->get_id(),
						$p->get_name(),
						$p->get_sku(),
						wc_get_product_type_options() && $p->get_type() ? $p->get_type() : '',
						$p->get_regular_price(),
						$p->get_sale_price(),
						$p->managing_stock() ? $p->get_stock_quantity() : '',
						$state['label'],
						$p->get_status(),
						is_wp_error( $cats ) ? '' : implode( '، ', $cats ),
					)
				);
			}
			$page++;
		} while ( count( $products ) === 100 && $page < 100 );
	}

	/**
	 * Export coupons.
	 *
	 * @param array $args Query args.
	 * @return void
	 */
	protected static function export_coupons( $args ) {
		self::send_headers( 'bap-coupons' );
		self::put_row( array( 'کد', 'نوع تخفیف', 'مقدار', 'حداقل خرید', 'حداکثر خرید', 'محدودیت استفاده', 'استفاده‌شده', 'محدودیت هر مشتری', 'تاریخ انقضا', 'وضعیت' ) );

		$types = wc_get_coupon_types();
		$page  = 1;
		do {
			$posts = get_posts(
				array(
					'post_type'      => 'shop_coupon',
					'post_status'    => 'publish',
					'posts_per_page' => 100,
					'paged'          => $page,
					'fields'         => 'ids',
				)
			);
			foreach ( $posts as $post_id ) {
				$coupon = new WC_Coupon( $post_id );
				$expires = $coupon->get_date_expires();
				self::put_row(
					array(
						$coupon->get_code(),
						isset( $types[ $coupon->get_discount_type() ] ) ? $types[ $coupon->get_discount_type() ] : $coupon->get_discount_type(),
						$coupon->get_amount(),
						$coupon->get_minimum_amount(),
						$coupon->get_maximum_amount(),
						$coupon->get_usage_limit(),
						$coupon->get_usage_count(),
						$coupon->get_usage_limit_per_user(),
						$expires ? $expires->date( 'Y-m-d' ) : '',
						'publish' === get_post_status( $post_id ) ? 'فعال' : 'غیرفعال',
					)
				);
			}
			$page++;
		} while ( count( $posts ) === 100 && $page < 50 );
	}

	/**
	 * Export the admin activity log with the same filters as the screen.
	 *
	 * @param array $args Query args (action_type, user, s, from, to).
	 * @return void
	 */
	protected static function export_activity( $args ) {
		self::send_headers( 'bap-activity' );
		self::put_row( array( 'شناسه', 'زمان', 'کاربر', 'عملیات', 'موضوع', 'جزئیات' ) );

		$from_gmt = '';
		$to_gmt   = '';
		if ( ! empty( $args['from'] ) ) {
			$ts       = bap_local_to_ts( $args['from'] . ' 00:00:00' );
			$from_gmt = $ts ? gmdate( 'Y-m-d H:i:s', $ts ) : '';
		}
		if ( ! empty( $args['to'] ) ) {
			$ts     = bap_local_to_ts( $args['to'] . ' 23:59:59' );
			$to_gmt = $ts ? gmdate( 'Y-m-d H:i:s', $ts ) : '';
		}

		$labels = BAP_Database::activity_action_options();
		$limit  = 1000;
		$offset = 0;
		$count  = 0;
		do {
			$batch = BAP_Database::query_activity(
				array(
					'action'   => isset( $args['action_type'] ) ? $args['action_type'] : '',
					'user_id'  => isset( $args['user'] ) ? (int) $args['user'] : 0,
					'search'   => isset( $args['s'] ) ? $args['s'] : '',
					'from_gmt' => $from_gmt,
					'to_gmt'   => $to_gmt,
					'limit'    => $limit,
					'offset'   => $offset,
				)
			);
			foreach ( $batch['rows'] as $row ) {
				$u = $row->user_id ? get_userdata( (int) $row->user_id ) : null;
				self::put_row(
					array(
						(int) $row->id,
						bap_format_date( strtotime( $row->created_gmt . ' UTC' ), true ),
						$u ? $u->display_name : ( $row->user_id ? 'کاربر #' . $row->user_id : 'سیستم' ),
						isset( $labels[ $row->action ] ) ? $labels[ $row->action ] : $row->action,
						$row->title,
						(string) $row->details,
					)
				);
				$count++;
				if ( $count >= 10000 ) {
					break 2;
				}
			}
			$offset += $limit;
		} while ( count( $batch['rows'] ) === $limit );
	}

	/**
	 * Export a sales/orders/products/customers/inventory report for the chosen range.
	 *
	 * @param array $args Query args.
	 * @return void
	 */
	protected static function export_report( $args ) {
		$range  = bap_resolve_range( $args['range'], $args['from'], $args['to'] );
		$report = $args['report'];

		switch ( $report ) {
			case 'products':
				self::send_headers( 'bap-report-top-products' );
				self::put_row( array( 'نام محصول', 'شناسه', 'تعداد فروش', 'مبلغ فروش' ) );
				foreach ( BAP_Dashboard::top_products( $range['from_ts'], $range['to_ts'], 200 ) as $row ) {
					self::put_row( array( $row['name'], $row['id'], $row['qty'], $row['total'] ) );
				}
				break;

			case 'daily':
				self::send_headers( 'bap-report-daily-sales' );
				self::put_row( array( 'تاریخ', 'تعداد سفارش', 'فروش' ) );
				$series = BAP_Dashboard::daily_series( $range['from_ts'], $range['to_ts'] );
				foreach ( $series['dates'] as $i => $d ) {
					self::put_row( array( $d, $series['orders'][ $i ], $series['totals'][ $i ] ) );
				}
				break;

			case 'customers':
				self::send_headers( 'bap-report-top-customers' );
				self::put_row( array( 'نام مشتری', 'ایمیل', 'تعداد سفارش', 'مجموع خرید' ) );
				foreach ( BAP_Reports::top_customers( $range['from_ts'], $range['to_ts'], 200 ) as $row ) {
					self::put_row( array( $row['name'], $row['email'], $row['orders'], $row['total'] ) );
				}
				break;

			case 'inventory':
				self::send_headers( 'bap-report-inventory' );
				self::put_row( array( 'نام محصول', 'SKU', 'موجودی', 'آستانه کمبود', 'وضعیت' ) );
				foreach ( BAP_Reports::inventory_rows() as $row ) {
					self::put_row( array( $row['name'], $row['sku'], $row['qty'], $row['threshold'], $row['state'] ) );
				}
				break;

			case 'suppliers':
			case 'purchases':
				if ( ! BAP_Capabilities::user_can( 'bap_manage_inventory' ) ) {
					wp_die( esc_html__( 'دسترسی غیرمجاز.', 'bagheri-admin-panel' ), '', array( 'response' => 403 ) );
				}
				self::export_suppliers( $args, $type );
				break;
			case 'coupons':
				self::send_headers( 'bap-report-coupons' );
				self::put_row( array( 'کد کوپن', 'تعداد استفاده', 'مجموع تخفیف' ) );
				foreach ( BAP_Reports::coupon_usage( $range['from_ts'], $range['to_ts'] ) as $row ) {
					self::put_row( array( $row['code'], $row['uses'], $row['discount'] ) );
				}
				break;

			case 'sales':
			default:
				self::send_headers( 'bap-report-sales-orders' );
				self::put_row( array( 'شماره سفارش', 'تاریخ', 'مشتری', 'مبلغ', 'ارز', 'وضعیت', 'روش پرداخت' ) );
				$page = 1;
				do {
					$orders = wc_get_orders(
						array(
							'limit'        => 100,
							'page'         => $page,
							'type'         => 'shop_order',
							'status'       => BAP_Dashboard::all_statuses(),
							'date_created' => $range['from_ts'] . '...' . $range['to_ts'],
							'return'       => 'objects',
						)
					);
					foreach ( $orders as $order ) {
						$created = $order->get_date_created();
						self::put_row(
							array(
								$order->get_order_number(),
								$created ? ( 'print' === self::$format ? bap_print_jalali_date( $created, true ) : $created->date( 'Y-m-d H:i' ) ) : '',
								bap_order_customer_name( $order ),
								$order->get_total(),
								$order->get_currency(),
								bap_order_status_label( $order->get_status() ),
								$order->get_payment_method_title(),
							)
						);
					}
					$page++;
				} while ( count( $orders ) === 100 && $page < 100 );
				break;
		}
	}

	/**
	 * Export suppliers or purchase orders to CSV or XLSX.
	 *
	 * @param array  $args Request arguments.
	 * @param string $type suppliers|purchases.
	 * @return void
	 */
	protected static function export_suppliers( $args, $type ) {
		$format = isset( $args['format'] ) && 'xlsx' === $args['format'] ? 'xlsx' : 'csv';

		if ( 'suppliers' === $type ) {
			$filename = 'bap-suppliers-' . gmdate( 'Y-m-d' );
			$headers  = array( 'شناسه', 'نام مسئول', 'شرکت / بازرگانی', 'تلفن', 'ایمیل', 'آدرس', 'یادداشت', 'تاریخ ثبت' );
			$rows     = array();
			$res      = BAP_Suppliers::query_suppliers( array( 'limit' => 1000 ) );
			foreach ( $res['rows'] as $s ) {
				$rows[] = array(
					$s['id'],
					$s['name'],
					$s['company'],
					$s['phone'],
					$s['email'],
					$s['address'],
					$s['notes'],
					$s['created_gmt'],
				);
			}
		} else {
			$filename = 'bap-purchase-orders-' . gmdate( 'Y-m-d' );
			$headers  = array( 'شناسه سفارش', 'شماره فاکتور خرید', 'تأمین‌کننده', 'شماره حواله / فاکتور مبدأ', 'مبلغ کل خرید', 'وضعیت', 'یادداشت', 'تاریخ ثبت' );
			$rows     = array();
			$res      = BAP_Suppliers::query_purchase_orders( array( 'limit' => 1000 ) );
			foreach ( $res['rows'] as $p ) {
				$rows[] = array(
					$p['id'],
					$p['order_number'],
					$p['supplier_name'],
					$p['invoice_ref'],
					$p['total_cost'],
					'تحویل و ثبت انبار',
					$p['notes'],
					$p['created_gmt'],
				);
			}
		}

		if ( 'xlsx' === $format && class_exists( 'BAP_Xlsx' ) ) {
			$data = array_merge( array( $headers ), $rows );
			$bytes = BAP_Xlsx::build( 'تأمین و خرید', $data );
			header( 'Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' );
			header( 'Content-Disposition: attachment; filename="' . $filename . '.xlsx"' );
			header( 'Content-Length: ' . strlen( $bytes ) );
			header( 'Cache-Control: max-age=0' );
			echo $bytes; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			exit;
		}

		self::send_headers( $filename );
		self::put_row( $headers );
		foreach ( $rows as $row ) {
			self::put_row( $row );
		}
		exit;
	}

}
