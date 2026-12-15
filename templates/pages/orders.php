<?php
/**
 * Orders list page.
 *
 * @package BagheriAdminPanel
 *
 * @var string $slug
 * @var array  $page
 * @var object $admin
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only filters.
$s      = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
$status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
$date   = isset( $_GET['date'] ) ? sanitize_key( wp_unslash( $_GET['date'] ) ) : 'all';
$from   = isset( $_GET['from'] ) ? sanitize_text_field( wp_unslash( $_GET['from'] ) ) : '';
$to     = isset( $_GET['to'] ) ? sanitize_text_field( wp_unslash( $_GET['to'] ) ) : '';
$sort   = isset( $_GET['sort'] ) ? sanitize_key( wp_unslash( $_GET['sort'] ) ) : 'date_desc';
$paged  = bap_paged();
$per    = bap_per_page( 20 );
// phpcs:enable

$valid_statuses = array_keys( bap_order_status_labels() );
if ( $status && ! in_array( $status, $valid_statuses, true ) ) {
	$status = '';
}
$valid_ranges = array( 'all', 'today', 'yesterday', '7days', '30days', 'this_month', 'last_month', 'custom' );
if ( ! in_array( $date, $valid_ranges, true ) ) {
	$date = 'all';
}
if ( ! in_array( $sort, array( 'date_desc', 'date_asc', 'total_desc', 'total_asc' ), true ) ) {
	$sort = 'date_desc';
}

$result = BAP_Module_Orders::query(
	array(
		's'      => $s,
		'status' => $status,
		'range'  => $date,
		'from'   => $from,
		'to'     => $to,
		'paged'  => $paged,
		'per'    => $per,
		'sort'   => $sort,
	)
);
$orders = $result['orders'];

$base_url  = bap_url( 'orders' );
$base_args = array_filter(
	array(
		's'       => $s,
		'status'  => $status,
		'date'    => $date,
		'from'    => $from,
		'to'      => $to,
		'sort'    => $sort,
		'per_page'=> $per,
	),
	static function ( $v ) {
		return '' !== $v && null !== $v;
	}
);

$status_tabs = array(
	''           => 'همه',
	'pending'    => 'در انتظار پرداخت',
	'processing' => 'در حال انجام',
	'on-hold'    => 'در انتظار بررسی',
	'completed'  => 'تکمیل‌شده',
	'cancelled'  => 'لغوشده',
	'refunded'   => 'مستردشده',
	'failed'     => 'ناموفق',
);
$counts = BAP_Dashboard::status_counts();
$sum_count = isset( $counts['pending'] ) ? $counts['pending'] + $counts['processing'] + $counts['on-hold'] + $counts['completed'] + $counts['cancelled'] + $counts['refunded'] + $counts['failed'] : 0;

$range_pills = array(
	'all'        => 'همه زمان‌ها',
	'today'      => 'امروز',
	'yesterday'  => 'دیروز',
	'7days'      => '۷ روز',
	'30days'     => '۳۰ روز',
	'this_month' => 'ماه جاری',
	'last_month' => 'ماه گذشته',
);
$range_info = bap_resolve_range( $date, $from, $to );
?>

<div id="bap-orders-page">
	<div class="bap-guide">
		<?php echo bap_icon( 'info', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		<span><strong>مدیریت فاکتورهای سفارش:</strong> از فیلتر وضعیت، تاریخ و جستجو برای یافتن سفارش استفاده کنید؛ آیکون چاپ هر ردیف پیش‌نمایش فاکتور و امکان چاپ یا ذخیره PDF را باز می‌کند. فاکتور بر اساس اطلاعات فعلی سفارش ساخته می‌شود و سند مستقلِ بایگانی‌شده نیست.</span>
	</div>

	<div class="bap-card">
		<!-- Status tabs -->
		<div class="bap-toolbar" style="border-bottom:0;padding-bottom:2px">
			<div class="bap-range-pills">
				<?php foreach ( $status_tabs as $sk => $sl ) : ?>
					<?php
					$tab_args = $base_args;
					unset( $tab_args['status'], $tab_args['per_page'] );
					if ( '' !== $sk ) {
						$tab_args['status'] = $sk;
					}
					$cnt = '' === $sk ? $sum_count : ( isset( $counts[ $sk ] ) ? $counts[ $sk ] : 0 );
					?>
					<a href="<?php echo esc_url( add_query_arg( $tab_args, $base_url ) ); ?>" class="bap-range-pill<?php echo $status === $sk ? ' is-active' : ''; ?>">
						<?php echo esc_html( $sl ); ?> <span style="opacity:.65">(<?php echo esc_html( bap_fa_digits( $cnt ) ); ?>)</span>
					</a>
				<?php endforeach; ?>
			</div>
		</div>

		<!-- Filters -->
		<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="bap-toolbar">
			<input type="hidden" name="page" value="bagheri-orders">
			<?php if ( $status ) : ?><input type="hidden" name="status" value="<?php echo esc_attr( $status ); ?>"><?php endif; ?>
			<div class="bap-toolbar-search">
				<?php echo bap_icon( 'search', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<input type="search" name="s" value="<?php echo esc_attr( $s ); ?>" class="bap-input" placeholder="شماره سفارش، نام مشتری یا موبایل…">
			</div>
			<select name="date" class="bap-select" aria-label="بازه تاریخ" onchange="this.form.submit()">
				<?php foreach ( $range_pills as $rk => $rl ) : ?>
					<option value="<?php echo esc_attr( $rk ); ?>" <?php selected( $date, $rk ); ?>><?php echo esc_html( $rl ); ?></option>
				<?php endforeach; ?>
				<option value="custom" <?php selected( $date, 'custom' ); ?>>بازه دلخواه</option>
			</select>
			<input type="date" name="from" value="<?php echo esc_attr( $from ); ?>" class="bap-input" style="width:140px" aria-label="از تاریخ">
			<input type="date" name="to" value="<?php echo esc_attr( $to ); ?>" class="bap-input" style="width:140px" aria-label="تا تاریخ">
			<select name="sort" class="bap-select" aria-label="مرتب‌سازی" onchange="this.form.submit()">
				<option value="date_desc" <?php selected( $sort, 'date_desc' ); ?>>جدیدترین</option>
				<option value="date_asc" <?php selected( $sort, 'date_asc' ); ?>>قدیمی‌ترین</option>
				<option value="total_desc" <?php selected( $sort, 'total_desc' ); ?>>بیشترین مبلغ</option>
				<option value="total_asc" <?php selected( $sort, 'total_asc' ); ?>>کمترین مبلغ</option>
			</select>
			<button type="submit" class="bap-btn bap-btn-primary bap-btn-sm"><?php echo bap_icon( 'filter', 15 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> اعمال</button>
			<?php if ( $s || $status || 'all' !== $date ) : ?>
				<a href="<?php echo esc_url( add_query_arg( array( 'page' => 'bagheri-orders' ), admin_url( 'admin.php' ) ) ); ?>" class="bap-btn bap-btn-ghost bap-btn-sm">حذف فیلترها</a>
			<?php endif; ?>
			<span class="bap-spacer"></span>
			<span class="bap-badge tone-neutral"><?php echo esc_html( bap_fa_digits( $result['total'] ) ); ?> سفارش</span>
		</form>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="bap-orders-bulk-form">
			<input type="hidden" name="action" value="bap_action">
			<input type="hidden" name="do" value="orders_bulk">
			<input type="hidden" name="back_url" value="<?php echo esc_url( add_query_arg( $base_args, $base_url ) ); ?>">
			<?php echo bap_nonce_field( 'bap_admin_post' ); ?>

			<div class="bap-toolbar" style="border-top:1px solid #e4e7eb;padding:8px 12px;display:flex;align-items:center;gap:10px;background:#f8fafc;">
				<select name="bulk_action" class="bap-select" style="max-width:200px;">
					<option value="">عملیات گروهی...</option>
					<optgroup label="تغییر وضعیت به:">
						<option value="status_processing">در حال انجام</option>
						<option value="status_completed">تکمیل‌شده</option>
						<option value="status_on-hold">در انتظار بررسی</option>
						<option value="status_cancelled">لغوشده</option>
					</optgroup>
					<option value="trash">انتقال به زباله‌دان</option>
				</select>
				<button type="submit" class="bap-btn bap-btn-outline bap-btn-sm">اجرا</button>
			</div>

			<div class="bap-table-wrap">
			<table class="bap-table">
				<thead>
					<tr>
						<th class="col-check" style="width:36px;"><input type="checkbox" data-bap-check-all aria-label="انتخاب همه"></th>
						<th>شماره سفارش</th>
						<th>مشتری</th>
						<th>موبایل</th>
						<th>تاریخ</th>
						<th>مبلغ کل</th>
						<th>روش پرداخت</th>
						<th>وضعیت پرداخت</th>
						<th>وضعیت سفارش</th>
						<th class="col-actions">عملیات</th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $orders ) ) : ?>
						<tr>
							<td colspan="9">
								<div class="bap-empty">
									<div class="bap-empty-icon"><?php echo bap_icon( 'orders', 30 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
									<div class="bap-empty-title"><?php echo esc_html( ( $s || $status || 'all' !== $date ) ? 'سفارشی با این شرایط پیدا نشد' : 'هنوز سفارشی ثبت نشده است' ); ?></div>
									<div class="bap-empty-text"><?php echo esc_html( ( $s || $status || 'all' !== $date ) ? 'فیلترها یا بازه تاریخ را تغییر دهید.' : 'به محض ثبت اولین سفارش در فروشگاه، اینجا نمایش داده می‌شود.' ); ?></div>
								</div>
							</td>
						</tr>
					<?php endif; ?>
					<?php foreach ( $orders as $order ) : ?>
						<?php
						$oid   = $order->get_id();
						$pay   = bap_order_payment_state( $order );
						$created = $order->get_date_created();
						$phone = $order->get_billing_phone();
						?>
						<tr>
							<td class="col-check"><input type="checkbox" name="ids[]" value="<?php echo esc_attr( $oid ); ?>" aria-label="انتخاب سفارش"></td>
							<td>
								<a class="row-title" href="<?php echo esc_url( bap_url( 'order', array( 'id' => $oid ) ) ); ?>">#<?php echo esc_html( bap_fa_digits( $order->get_order_number() ) ); ?></a>
								<div class="row-sub">شناسه: <?php echo esc_html( bap_fa_digits( $oid ) ); ?></div>
							</td>
							<td>
								<?php echo esc_html( bap_order_customer_name( $order ) ); ?>
								<?php if ( $order->get_customer_id() ) : ?>
									<div class="row-sub">کاربر ثبت‌شده</div>
								<?php else : ?>
									<div class="row-sub">مهمان</div>
								<?php endif; ?>
							</td>
							<td class="num" dir="ltr"><?php echo $phone ? esc_html( bap_fa_digits( $phone ) ) : '—'; ?></td>
							<td class="text-muted"><?php echo esc_html( bap_print_jalali_date( $created ? $created->getTimestamp() : 0, true ) ); ?></td>
							<td class="num"><strong><?php echo wp_kses_post( bap_price( $order->get_total() ) ); ?></strong></td>
							<td class="text-muted"><?php echo $order->get_payment_method_title() ? esc_html( $order->get_payment_method_title() ) : '—'; ?></td>
							<td><span class="bap-badge tone-<?php echo esc_attr( $pay['tone'] ); ?>"><?php echo esc_html( $pay['label'] ); ?></span></td>
							<td><span class="bap-badge tone-<?php echo esc_attr( bap_order_status_tone( $order->get_status() ) ); ?> is-dot"><?php echo esc_html( bap_order_status_label( $order->get_status() ) ); ?></span></td>
							<td class="col-actions">
								<a class="bap-icon-action" href="<?php echo esc_url( bap_url( 'order', array( 'id' => $oid ) ) ); ?>" title="مشاهده جزئیات" aria-label="مشاهده جزئیات"><?php echo bap_icon( 'eye', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></a>
								<a class="bap-icon-action" href="<?php echo esc_url( bap_action_url( 'order_invoice', array( 'id' => $oid ) ) ); ?>" target="_blank" rel="noopener" title="چاپ فاکتور" aria-label="چاپ فاکتور"><?php echo bap_icon( 'print', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></a>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		</form>

		<?php
		BAP_Template::load_template(
			'components/pagination.php',
			array(
				'total'   => $result['total'],
				'paged'   => $paged,
				'per'     => $per,
				'baseUrl' => $base_url,
				'args'    => array_filter(
					array(
						's'      => $s,
						'status' => $status,
						'date'   => $date,
						'from'   => $from,
						'to'     => $to,
						'sort'   => $sort,
						'per_page' => $per,
					),
					static function ( $v ) {
						return '' !== $v && null !== $v;
					}
				),
			)
		);
		?>
	</div>
</div>
