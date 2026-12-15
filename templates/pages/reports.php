<?php
/**
 * Reports page: sales, orders, top products/customers, inventory, slow movers, coupons,
 * revenue by date range. Every table has CSV + Excel export links for the current range.
 *
 * @package BagheriAdminPanel
 *
 * @var string $slug
 * @var array  $page
 * @var object $admin
 */

defined( 'ABSPATH' ) || exit;

$range = bap_request_range( '30days' );
$data  = BAP_Module_Reports::build( $range );
$sales = $data['sales'];

$export_url = static function ( $report, $format = 'csv' ) use ( $range ) {
	$args = array(
		'type'   => 'report',
		'report' => $report,
		'range'  => $range['preset'],
		'from'   => $range['from'],
		'to'     => $range['to'],
	);
	if ( in_array( $format, array( 'xlsx', 'print' ), true ) ) {
		$args['format'] = $format;
	}
	return wp_nonce_url( bap_admin_post_url( 'bap_export', $args ), 'bap_export_report', '_wpnonce' );
};

$presets = array(
	'today'      => 'امروز',
	'yesterday'  => 'دیروز',
	'7days'      => '۷ روز',
	'30days'     => '۳۰ روز',
	'this_month' => 'ماه جاری',
	'last_month' => 'ماه گذشته',
);

$series  = $data['series'];
$labels  = array_map( 'bap_format_short_date', $series['dates'] );
$chart_sales = array(
	'labels'   => $labels,
	'datasets' => array(
		array(
			'label' => 'فروش',
			'data'  => $series['totals'],
			'color' => '#F28C28',
		),
	),
);
$chart_orders = array(
	'labels'   => $labels,
	'datasets' => array(
		array(
			'label' => 'تعداد سفارش',
			'data'  => $series['orders'],
			'color' => '#172D49',
		),
	),
);
$payment_items = array();
$payment_colors = array( '#F28C28', '#172D49', '#2a6fb8', '#17915c', '#d99a25', '#8b98a9', '#c93a3a' );
foreach ( $data['by_payment'] as $i => $pm ) {
	$payment_items[] = array(
		'label' => $pm['title'],
		'value' => (float) $pm['total'],
		'color' => $payment_colors[ $i % count( $payment_colors ) ],
	);
}
$payment_donut = array( 'items' => $payment_items );

$status_labels = bap_order_status_labels();
$max_qty = 1;
foreach ( $data['top_products'] as $tp ) {
	if ( $tp['qty'] > $max_qty ) {
		$max_qty = $tp['qty'];
	}
}
$all_statuses = BAP_Dashboard::status_counts();
?>

<div class="bap-guide">
	<?php echo bap_icon( 'info', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
	<span>گزارش‌های قدیمی این صفحه بر مبنای تاریخ ثبت سفارش و وضعیت در حال انجام و تکمیل‌شده هستند، نه تاریخ پرداخت یا تأیید بانکی؛ لغوشده، ناموفق، مستردشده، در انتظار پرداخت و در انتظار بررسی حساب نمی‌شوند. در بخش خروجی گزارش‌ها، پیش‌نمایش چاپ برای ذخیره PDF و فایل‌های CSV و Excel در دسترس است.</span>
</div>

<!-- Range filter -->
<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="bap-card" style="margin-bottom:16px">
	<input type="hidden" name="page" value="bagheri-reports">
	<div class="bap-toolbar" style="border-bottom:0">
		<span class="bap-label" style="margin-left:4px">بازه گزارش:</span>
		<div class="bap-range-pills">
			<?php foreach ( $presets as $key => $label ) : ?>
				<button type="submit" name="range" value="<?php echo esc_attr( $key ); ?>" class="bap-range-pill<?php echo $range['preset'] === $key ? ' is-active' : ''; ?>"><?php echo esc_html( $label ); ?></button>
			<?php endforeach; ?>
		</div>
		<span class="bap-text-muted">|</span>
		<input type="date" name="from" value="<?php echo esc_attr( $range['from'] ); ?>" class="bap-input" style="width:145px;height:36px;min-height:36px" aria-label="از تاریخ">
		<span style="color:var(--bap-text-3)">تا</span>
		<input type="date" name="to" value="<?php echo esc_attr( $range['to'] ); ?>" class="bap-input" style="width:145px;height:36px;min-height:36px" aria-label="تا تاریخ">
		<button type="submit" name="range" value="custom" class="bap-btn bap-btn-outline bap-btn-sm<?php echo 'custom' === $range['preset'] ? ' is-active' : ''; ?>">اعمال بازه دلخواه</button>
		<span class="bap-spacer"></span>
		<span class="bap-badge tone-primary"><?php echo esc_html( $range['label'] ); ?><?php echo $range['from'] ? ': ' . esc_html( bap_format_date( $range['from'] ) . ' تا ' . bap_format_date( $range['to'] ) ) : ''; ?></span>
	</div>
</form>

<?php
// This independent report only runs on explicit request, not on every reports page load.
$rank_days = isset( $_GET['paid_rank_days'] ) ? absint( wp_unslash( $_GET['paid_rank_days'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filter.
$paid_rank = $rank_days ? BAP_Module_Reports::paid_top_inventory( $rank_days ) : null;
?>
<section class="bap-card" style="margin-bottom:16px" aria-label="پرفروش‌ها بر اساس تاریخ پرداخت و موجودی">
	<div class="bap-card-head"><div class="bap-card-title">پرفروش‌ها و موجودی فعلی</div></div>
	<div class="bap-card-body">
		<p class="bap-help">رتبه‌بندی بر اساس تعداد ناخالص اقلام سفارش‌های دارای تاریخ پرداخت ووکامرس، به تفکیک تنوع کالا است؛ تاریخ پرداخت لزوماً اثبات بانکی پرداخت نیست. مرجوعی از تعداد کسر نشده و این جدول گزارش سود یا حسابداری نیست. موجودی متعلق به زمان مشاهده است.</p>
		<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="bap-toolbar" style="border:0;padding:0">
			<input type="hidden" name="page" value="bagheri-reports">
			<?php foreach ( array( 7 => 'هفته: ۷ روز', 30 => 'ماه: ۳۰ روز', 90 => 'سه ماه: ۹۰ روز', 180 => 'شش ماه: ۱۸۰ روز', 365 => 'سال: ۳۶۵ روز' ) as $days => $label ) : ?>
				<button class="bap-btn bap-btn-outline bap-btn-sm" type="submit" name="paid_rank_days" value="<?php echo esc_attr( $days ); ?>"><?php echo esc_html( $label ); ?></button>
			<?php endforeach; ?>
		</form>
		<?php if ( is_array( $paid_rank ) && isset( $paid_rank['error'] ) ) : ?>
			<p class="bap-alert tone-warning"><?php echo esc_html( $paid_rank['error'] ); ?></p>
		<?php elseif ( is_array( $paid_rank ) ) : ?>
			<p class="bap-help">بازه محلی: <?php echo esc_html( bap_format_date( $paid_rank['from'] ) . ' تا ' . bap_format_date( $paid_rank['to'] ) ); ?>؛ <?php echo esc_html( bap_fa_digits( $paid_rank['orders'] ) ); ?> سفارش. حداکثر ۱۵ کالا نمایش داده می‌شود.</p>
			<?php if ( empty( $paid_rank['rows'] ) ) : ?><p>فروش دارای تاریخ پرداخت در این بازه یافت نشد.</p>
			<?php else : ?><div style="overflow-x:auto"><table class="bap-table"><thead><tr><th>محصول / تنوع</th><th>تعداد ناخالص</th><th>موجودی فعلی</th></tr></thead><tbody>
			<?php foreach ( $paid_rank['rows'] as $row ) : ?><tr><td><?php echo esc_html( $row['name'] ); ?> <span class="bap-text-muted">#<?php echo esc_html( $row['id'] ); ?></span></td><td><?php echo esc_html( bap_fa_digits( $row['qty'] ) ); ?></td><td><?php echo esc_html( bap_fa_digits( $row['stock'] ) ); ?></td></tr><?php endforeach; ?>
			</tbody></table></div><?php endif; ?>
		<?php endif; ?>
	</div>
</section>

<?php
$net_rank_days = isset( $_GET['net_rank_days'] ) ? absint( wp_unslash( $_GET['net_rank_days'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only.
$net_rank = $net_rank_days ? BAP_Module_Reports::net_paid_movement( $net_rank_days ) : null;
?>
<section class="bap-card" id="bap-net-movement" style="margin-bottom:16px" aria-label="گردش تعدادی فروش و مرجوعی">
 <div class="bap-card-head"><div class="bap-card-title">گردش تعدادی فروش پس از مرجوعی ثبت‌شده</div></div>
 <div class="bap-card-body">
  <p class="bap-help">فروش بر اساس تاریخ پرداخت ووکامرس و مرجوعی بر اساس تاریخ ثبت مرجوعی است. رتبه، تفاضل تعداد فروش و تعداد مرجوعی در همین بازه است؛ مرجوعی سفارش قدیمی می‌تواند عدد را منفی کند. تعداد ثبت‌شده مرجوعی لزوماً اثبات بازپرداخت یا بازگشت فیزیکی نیست؛ موجودی مربوط به اکنون است. مرجوعی بدون تعداد از تعداد کم نمی‌شود. نتیجه سود یا حسابداری قطعی نیست.</p>
  <form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="bap-toolbar" style="border:0;padding:0"><input type="hidden" name="page" value="bagheri-reports">
   <?php foreach ( array( 7 => 'هفته: ۷ روز', 30 => 'ماه: ۳۰ روز', 90 => 'سه ماه: ۹۰ روز', 180 => 'شش ماه: ۱۸۰ روز', 365 => 'سال: ۳۶۵ روز' ) as $days => $label ) : ?><button class="bap-btn bap-btn-outline bap-btn-sm" name="net_rank_days" value="<?php echo esc_attr( $days ); ?>"><?php echo esc_html( $label ); ?></button><?php endforeach; ?>
  </form>
  <?php if ( is_array( $net_rank ) && isset( $net_rank['error'] ) ) : ?><p class="bap-alert tone-warning"><?php echo esc_html( $net_rank['error'] ); ?></p>
  <?php elseif ( is_array( $net_rank ) ) : ?><p class="bap-help">بازه: <?php echo esc_html( bap_format_date( $net_rank['from'] ) . ' تا ' . bap_format_date( $net_rank['to'] ) ); ?>؛ <?php echo esc_html( bap_fa_digits( $net_rank['orders'] ) ); ?> سفارش پرداخت‌شده و <?php echo esc_html( bap_fa_digits( $net_rank['refunds'] ) ); ?> مرجوعی. حداکثر ۱۵ ردیف.</p>
   <?php if ( ! $net_rank['rows'] ) : ?><p>گردشی یافت نشد.</p><?php else : ?><div style="overflow-x:auto"><table class="bap-table"><thead><tr><th>محصول / تنوع</th><th>فروش</th><th>مرجوعی</th><th>تفاضل</th><th>موجودی فعلی</th></tr></thead><tbody>
   <?php foreach ( $net_rank['rows'] as $row ) : ?><tr><td><?php echo esc_html( $row['name'] ); ?> #<?php echo esc_html( $row['id'] ); ?></td><td><?php echo esc_html( bap_fa_digits( $row['sold'] ) ); ?></td><td><?php echo esc_html( bap_fa_digits( $row['returned'] ) ); ?></td><td><?php echo esc_html( bap_fa_digits( $row['net'] ) ); ?></td><td><?php echo esc_html( bap_fa_digits( $row['stock'] ) ); ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
  <?php endif; ?>
 </div>
</section>

<?php if ( current_user_can( 'manage_options' ) && is_super_admin() ) : ?>
<section class="bap-card" id="bap-margin" style="margin-bottom:16px" aria-label="برآورد حاشیه فروش کالا">
	<div class="bap-card-head"><div class="bap-card-title">برآورد حاشیه فروش کالا پس از هزینه‌های دستی</div></div>
	<div class="bap-card-body">
		<p class="bap-help">این خروجی سود خالص یا حسابداری قطعی نیست: فقط مبلغ اقلام پس از تخفیف، درآمد ارسال ثبت‌شده، بهای ثبت‌شده و هزینه‌های دستی را در نظر می‌گیرد؛ مالیات، کارمزدهای ثبت‌نشده و سایر درآمدها و هزینه‌ها لحاظ نمی‌شوند. هزینه واقعی ارسال باید جداگانه ثبت شود. تاریخ پرداخت ثبت‌شده در ووکامرس به تنهایی تأیید بانکی نیست. مرجوعی ثبت‌شده صرفاً پس از ارزیابی تمام مرجوعی‌های مرتبط با سفارش و تطبیق مجموع آنها محاسبه می‌شود؛ داده نامشخص یا ناسازگار نتیجه را متوقف می‌کند. ثبت مرجوعی اثبات واریز وجه نیست.</p>
		<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="bap-toolbar" style="border:0;padding:0"><input type="hidden" name="page" value="bagheri-reports">
			<button class="bap-btn bap-btn-outline bap-btn-sm" name="bap_margin" value="day">محاسبه امروز</button><button class="bap-btn bap-btn-outline bap-btn-sm" name="bap_margin" value="month">محاسبه ماه شمسی جاری تا امروز</button>
		</form>
		<?php $margin_period = isset( $_GET['bap_margin'] ) && is_string( $_GET['bap_margin'] ) ? sanitize_key( wp_unslash( $_GET['bap_margin'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filter.
		if ( $margin_period ) : $margin_result = BAP_Margin_Estimate::calculate( $margin_period ); ?>
			<?php if ( isset( $margin_result['error'] ) ) : ?><p class="bap-alert tone-warning"><?php echo esc_html( $margin_result['error'] ); ?></p>
			<?php else : ?><div style="overflow-x:auto"><p class="bap-help">از <?php echo esc_html( bap_format_date( $margin_result['from'] ) . ' تا ' . bap_format_date( $margin_result['to'] ) ); ?>؛ <?php echo esc_html( bap_fa_digits( $margin_result['orders'] ) ); ?> سفارش دارای تاریخ پرداخت، <?php echo esc_html( bap_fa_digits( $margin_result['items'] ) ); ?> قلم. واحد: <?php echo esc_html( $margin_result['currency'] ); ?>.</p>
			<table class="bap-table"><tbody>
			<tr><th>مبلغ اقلام فروش پس از تخفیف، بدون مالیات</th><td dir="ltr"><?php echo esc_html( $margin_result['sales'] ); ?></td></tr>
			<tr><th>درآمد ارسال ثبت‌شده، بدون مالیات</th><td dir="ltr"><?php echo esc_html( $margin_result['shipping_income'] ); ?></td></tr>
			<tr><th>بهای ثبت‌شده اقلام</th><td dir="ltr"><?php echo esc_html( $margin_result['cost'] ); ?></td></tr>
			<tr><th>بازپرداخت اقلام مرجوعی ثبت‌شده، بدون مالیات</th><td dir="ltr"><?php echo esc_html( $margin_result['refund_sales'] ); ?></td></tr>
			<tr><th>بازپرداخت ارسال ثبت‌شده، بدون مالیات</th><td dir="ltr"><?php echo esc_html( $margin_result['refund_shipping'] ); ?></td></tr>
			<tr><th>بهای کالاهای تأییدشده برای بازگشت</th><td dir="ltr"><?php echo esc_html( $margin_result['recovered_cost'] ); ?></td></tr>
			<tr><th>هزینه‌های دستی معتبر در بازه</th><td dir="ltr"><?php echo esc_html( $margin_result['expense'] ); ?></td></tr>
			<tr><th>حاشیه برآوردی (نه سود خالص)</th><td dir="ltr"><?php echo esc_html( $margin_result['margin'] ); ?></td></tr>
			</tbody></table></div><?php endif; ?>
		<?php endif; ?>
	</div>
</section>
<?php endif; ?>

<?php if ( current_user_can( 'manage_options' ) && is_super_admin() ) : ?>
<section class="bap-card" id="bap-expenses" style="margin-bottom:16px" aria-label="دفتر هزینه‌های دستی">
	<div class="bap-card-head"><div class="bap-card-title">دفتر هزینه‌های دستی</div></div>
	<div class="bap-card-body">
		<p class="bap-help">ثبت هزینه، حسابداری دوبل یا محاسبه سود خالص نیست. هزینه خرید کالا را اینجا تکرار نکنید. هزینه‌های باطل‌شده در فهرست باقی می‌مانند و از جمع هزینه حذف می‌شوند. فقط مدیر کل به این بخش دسترسی دارد.</p>
		<?php $expense_summary = BAP_Expenses::summary(); ?>
		<div class="bap-guide"><div>
			<strong>جمع هزینه‌های معتبر امروز و ماه شمسی جاری تا امروز</strong>
			<?php if ( null === $expense_summary ) : ?><p>دریافت جمع هزینه ناموفق بود؛ پایگاه داده را بررسی کنید.</p>
			<?php elseif ( empty( $expense_summary['rows'] ) ) : ?><p>هزینه معتبری در این ماه تا امروز ثبت نشده است.</p>
			<?php else : ?><p class="bap-help">بازه ماه: <?php echo esc_html( bap_format_date( $expense_summary['from'] ) . ' تا ' . bap_format_date( $expense_summary['to'] ) ); ?>. واحدهای مختلف جداگانه نمایش داده می‌شوند.</p>
				<?php foreach ( $expense_summary['rows'] as $sum ) : ?><p dir="rtl">واحد <?php echo esc_html( $sum['currency'] ); ?> — امروز: <b dir="ltr"><?php echo esc_html( $sum['daily'] ); ?></b> — ماه: <b dir="ltr"><?php echo esc_html( $sum['monthly'] ); ?></b> (<?php echo esc_html( bap_fa_digits( $sum['entries'] ) ); ?> هزینه)</p><?php endforeach; ?>
			<?php endif; ?>
			<span class="bap-help">هزینه‌های آینده، هزینه‌های باطل‌شده و هزینه‌هایی که در این دفتر ثبت نشده‌اند در جمع نیستند. این مبالغ سود خالص نیستند.</span>
		</div></div>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="bap-expense-form">
			<input type="hidden" name="action" value="bap_action"><input type="hidden" name="do" value="expense_add"><input type="hidden" name="expense_request_id" value="<?php echo esc_attr( wp_generate_uuid4() ); ?>">
			<?php echo bap_nonce_field( 'bap_admin_post' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<div class="bap-form-grid">
				<div class="bap-field span-4"><label class="bap-label" for="expense_date">تاریخ هزینه</label><input required class="bap-input" id="expense_date" name="expense_date" type="date" value="<?php echo esc_attr( wp_date( 'Y-m-d' ) ); ?>"></div>
				<div class="bap-field span-4"><label class="bap-label" for="expense_category">گروه هزینه</label><select class="bap-select" id="expense_category" name="expense_category"><?php foreach ( BAP_Expenses::categories() as $id => $label ) : ?><option value="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></option><?php endforeach; ?></select></div>
				<div class="bap-field span-4"><label class="bap-label" for="expense_amount">مبلغ (<?php echo esc_html( get_woocommerce_currency() ); ?>)</label><input required class="bap-input" id="expense_amount" name="expense_amount" dir="ltr" inputmode="decimal" placeholder="مثلاً 250000"></div>
				<div class="bap-field span-12"><label class="bap-label" for="expense_note">توضیح اختیاری (حداکثر ۵۰۰ بایت)</label><input class="bap-input" id="expense_note" name="expense_note" maxlength="250"></div>
			</div>
			<button type="submit" class="bap-btn bap-btn-accent" style="margin-top:12px">ثبت هزینه</button>
		</form>
		<?php
		$expense_before = isset( $_GET['expense_before'] ) ? absint( wp_unslash( $_GET['expense_before'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only cursor.
		$expense_rows = BAP_Expenses::recent( $expense_before );
		$has_older = is_array( $expense_rows ) && count( $expense_rows ) > 20;
		if ( $has_older ) { array_pop( $expense_rows ); }
		?>
		<?php if ( null === $expense_rows ) : ?><p class="bap-alert tone-warning">دفتر هزینه در دسترس نیست؛ مجوز ایجاد جدول و پایگاه داده را بررسی کنید.</p>
		<?php elseif ( empty( $expense_rows ) ) : ?><p class="bap-help">هزینه‌ای در این صفحه یافت نشد.</p>
		<?php else : ?><div style="overflow-x:auto;margin-top:16px"><table class="bap-table"><thead><tr><th>تاریخ</th><th>گروه و توضیح</th><th>مبلغ و واحد</th><th>وضعیت / ابطال</th></tr></thead><tbody>
		<?php foreach ( $expense_rows as $expense ) : ?><tr>
			<td><?php echo esc_html( bap_format_date( $expense['expense_date'] ) ); ?></td>
			<td><?php $cats = BAP_Expenses::categories(); echo esc_html( $cats[ $expense['category'] ] ?? $expense['category'] ); ?><br><span class="bap-text-muted"><?php echo esc_html( $expense['note'] ); ?></span></td>
			<td dir="ltr"><?php echo esc_html( $expense['amount'] . ' ' . $expense['currency'] ); ?></td>
			<td><?php if ( $expense['voided_gmt'] ) : ?>باطل‌شده: <?php echo esc_html( $expense['void_reason'] ); ?><?php else : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"><input type="hidden" name="action" value="bap_action"><input type="hidden" name="do" value="expense_void"><input type="hidden" name="expense_id" value="<?php echo esc_attr( $expense['id'] ); ?>"><input type="hidden" name="expense_before" value="<?php echo esc_attr( $expense_before ); ?>"><?php echo bap_nonce_field( 'bap_admin_post' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<label>علت ابطال <input class="bap-input" required name="void_reason" maxlength="250"></label><label class="bap-check"><input type="checkbox" name="confirm_void" value="1" required> تأیید ابطال</label><button class="bap-btn bap-btn-outline bap-btn-sm" type="submit">ابطال هزینه</button></form>
			<?php endif; ?></td>
		</tr><?php endforeach; ?></tbody></table></div>
		<div class="bap-toolbar" style="border:0">
			<?php if ( $expense_before ) : ?><a class="bap-btn bap-btn-outline bap-btn-sm" href="<?php echo esc_url( bap_url( 'reports' ) . '#bap-expenses' ); ?>">بازگشت به تازه‌ترین هزینه‌ها</a><?php endif; ?>
			<?php if ( $has_older ) : $last_expense = end( $expense_rows ); ?><a class="bap-btn bap-btn-outline bap-btn-sm" href="<?php echo esc_url( bap_url( 'reports', array( 'expense_before' => $last_expense['id'] ) ) . '#bap-expenses' ); ?>">هزینه‌های قدیمی‌تر</a><?php endif; ?>
		</div><?php endif; ?>
	</div>
</section>
<?php endif; ?>

<!-- KPI -->
<div class="bap-stats">
	<div class="bap-stat">
		<span class="bap-stat-icon tone-accent"><?php echo bap_icon( 'trending', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
		<div class="bap-stat-body">
			<div class="bap-stat-label">فروش ناخالص (پرداخت‌شده)</div>
			<div class="bap-stat-value"><?php echo wp_kses_post( bap_price( $sales['gross'] ) ); ?></div>
			<div class="bap-stat-hint"><?php echo esc_html( bap_fa_digits( $sales['paid_orders'] ) ); ?> سفارش موفق</div>
		</div>
	</div>
	<div class="bap-stat">
		<span class="bap-stat-icon tone-danger"><?php echo bap_icon( 'undo', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
		<div class="bap-stat-body">
			<div class="bap-stat-label">بازگشت وجه (Refund)</div>
			<div class="bap-stat-value"><?php echo wp_kses_post( bap_price( $sales['refunds'] ) ); ?></div>
			<div class="bap-stat-hint"><?php echo esc_html( bap_fa_digits( $sales['refund_count'] ) ); ?> فقره</div>
		</div>
	</div>
	<div class="bap-stat">
		<span class="bap-stat-icon tone-success"><?php echo bap_icon( 'check', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
		<div class="bap-stat-body">
			<div class="bap-stat-label">فروش خالص</div>
			<div class="bap-stat-value"><?php echo wp_kses_post( bap_price( $sales['net'] ) ); ?></div>
			<div class="bap-stat-hint">پس از کسر بازگشت وجه</div>
		</div>
	</div>
	<div class="bap-stat">
		<span class="bap-stat-icon tone-info"><?php echo bap_icon( 'orders', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
		<div class="bap-stat-body">
			<div class="bap-stat-label">میانگین ارزش سفارش</div>
			<div class="bap-stat-value"><?php echo wp_kses_post( bap_price( $sales['average'] ) ); ?></div>
			<div class="bap-stat-hint"><?php echo esc_html( bap_fa_digits( $sales['items_sold'] ) ); ?> قلم فروش رفته</div>
		</div>
	</div>
</div>

<!-- Charts -->
<div class="bap-grid cols-12" style="margin-bottom:16px">
	<div class="bap-card bap-chart-card bap-col-8">
		<div class="bap-card-head">
			<div class="bap-card-title"><?php echo bap_icon( 'trending', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> نمودار فروش روزانه</div>
			<span class="bap-badge tone-accent">مجموع: <?php echo wp_kses_post( bap_price( array_sum( $series['totals'] ) ) ); ?></span>
		</div>
		<div class="bap-card-body">
			<div class="bap-chart-box"><canvas data-chart="area" data-series="<?php echo esc_attr( wp_json_encode( $chart_sales ) ); ?>" role="img" aria-label="نمودار فروش روزانه"></canvas></div>
		</div>
	</div>
	<div class="bap-card bap-chart-card bap-col-4">
		<div class="bap-card-head"><div class="bap-card-title"><?php echo bap_icon( 'card', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> سهم روش‌های پرداخت</div></div>
		<div class="bap-card-body">
			<?php if ( empty( $payment_items ) ) : ?>
				<div class="bap-empty"><div class="bap-empty-title">پرداختی در این بازه ثبت نشده</div></div>
			<?php else : ?>
				<div class="bap-chart-box" style="height:190px"><canvas data-chart="donut" data-series="<?php echo esc_attr( wp_json_encode( $payment_donut ) ); ?>" role="img" aria-label="سهم روش‌های پرداخت"></canvas></div>
				<div style="margin-top:10px;display:flex;flex-direction:column;gap:5px">
					<?php foreach ( $data['by_payment'] as $i => $pm ) : ?>
						<div class="bap-row is-between" style="font-size:12px">
							<span><i style="display:inline-block;width:9px;height:9px;border-radius:3px;background:<?php echo esc_attr( $payment_colors[ $i % count( $payment_colors ) ] ); ?>;margin-left:6px"></i><?php echo esc_html( $pm['title'] ); ?></span>
							<strong><?php echo wp_kses_post( bap_price( $pm['total'] ) ); ?> (<?php echo esc_html( bap_fa_digits( $pm['count'] ) ); ?>)</strong>
						</div>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
		</div>
	</div>
</div>

<div class="bap-grid cols-12" style="margin-bottom:16px">
	<div class="bap-card bap-chart-card bap-col-12">
		<div class="bap-card-head"><div class="bap-card-title"><?php echo bap_icon( 'orders', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> تعداد سفارش روزانه</div></div>
		<div class="bap-card-body">
			<div class="bap-chart-box" style="height:200px"><canvas data-chart="line" data-series="<?php echo esc_attr( wp_json_encode( $chart_orders ) ); ?>" role="img" aria-label="نمودار تعداد سفارش"></canvas></div>
		</div>
	</div>
</div>

<!-- Orders by status + revenue by status snapshot -->
<div class="bap-grid cols-12" style="margin-bottom:16px">
	<div class="bap-card bap-col-6">
		<div class="bap-card-head">
			<div class="bap-card-title"><?php echo bap_icon( 'orders', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> سفارش‌ها بر اساس وضعیت <span class="bap-card-sub">(کل دوره‌ها)</span></div>
		</div>
		<div class="bap-card-body" style="padding:0">
			<table class="bap-table">
				<thead><tr><th>وضعیت</th><th>تعداد</th></tr></thead>
				<tbody>
					<?php foreach ( $status_labels as $sk => $sl ) : ?>
						<tr>
							<td><span class="bap-badge tone-<?php echo esc_attr( bap_order_status_tone( $sk ) ); ?> is-dot"><?php echo esc_html( $sl ); ?></span></td>
							<td class="num"><?php echo esc_html( bap_fa_digits( isset( $all_statuses[ $sk ] ) ? $all_statuses[ $sk ] : 0 ) ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	</div>
	<div class="bap-card bap-col-6">
		<div class="bap-card-head">
			<div class="bap-card-title"><?php echo bap_icon( 'download', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> خروجی گزارش‌ها</div>
		</div>
		<div class="bap-card-body">
			<div class="bap-table-wrap">
				<table class="bap-table">
					<thead><tr><th>گزارش</th><th class="col-actions">CSV</th><th class="col-actions">Excel</th><th class="col-actions">چاپ / PDF</th></tr></thead>
					<tbody>
						<?php
						$reports = array(
							'sales'      => 'سفارش‌ها و فروش بازه',
							'daily'      => 'فروش روزانه',
							'products'   => 'پرفروش‌ترین محصولات',
							'customers'  => 'برترین مشتریان',
							'inventory'  => 'موجودی انبار',
							'coupons'    => 'استفاده از کوپن‌ها',
						);
						foreach ( $reports as $rk => $rl ) :
							?>
							<tr>
								<td><?php echo esc_html( $rl ); ?></td>
								<td class="col-actions"><a class="bap-btn bap-btn-outline bap-btn-sm" href="<?php echo esc_url( $export_url( $rk ) ); ?>">CSV</a></td>
								<td class="col-actions"><a class="bap-btn bap-btn-outline bap-btn-sm" href="<?php echo esc_url( $export_url( $rk, 'xlsx' ) ); ?>">Excel</a></td>
								<td class="col-actions"><a class="bap-btn bap-btn-outline bap-btn-sm" href="<?php echo esc_url( $export_url( $rk, 'print' ) ); ?>" target="_blank" rel="noopener">چاپ / PDF</a></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		</div>
	</div>
</div>

<!-- Top products & customers -->
<div class="bap-grid cols-12" style="margin-bottom:16px">
	<div class="bap-card bap-col-6">
		<div class="bap-card-head">
			<div class="bap-card-title"><?php echo bap_icon( 'star', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> پرفروش‌ترین محصولات</div>
			<a class="bap-btn bap-btn-ghost bap-btn-sm" href="<?php echo esc_url( $export_url( 'products', 'xlsx' ) ); ?>">Excel</a>
		</div>
		<div class="bap-card-body">
			<?php if ( empty( $data['top_products'] ) ) : ?>
				<div class="bap-empty"><div class="bap-empty-title">فروشی در این بازه ثبت نشده است</div><div class="bap-empty-text">بازه دیگری را انتخاب کنید.</div></div>
			<?php else : ?>
				<div class="bap-bar-list">
					<?php foreach ( $data['top_products'] as $tp ) : ?>
						<div style="display:grid;grid-template-columns:minmax(0,1fr) 80px auto;gap:9px;align-items:center;font-size:12.5px">
							<a href="<?php echo esc_url( bap_url( 'product-edit', array( 'id' => $tp['id'] ) ) ); ?>" class="bap-bar-name" title="<?php echo esc_attr( $tp['name'] ); ?>"><?php echo esc_html( $tp['name'] ); ?></a>
							<div class="bap-bar-track"><div class="bap-bar-fill" style="width:<?php echo esc_attr( round( ( $tp['qty'] / $max_qty ) * 100 ) ); ?>%"></div></div>
							<span class="bap-bar-value"><?php echo esc_html( bap_fa_digits( $tp['qty'] ) ); ?> عدد • <?php echo esc_html( bap_price_plain( $tp['total'] ) ); ?></span>
						</div>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
		</div>
	</div>

	<div class="bap-card bap-col-6">
		<div class="bap-card-head">
			<div class="bap-card-title"><?php echo bap_icon( 'customers', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> برترین مشتریان</div>
			<a class="bap-btn bap-btn-ghost bap-btn-sm" href="<?php echo esc_url( $export_url( 'customers', 'xlsx' ) ); ?>">Excel</a>
		</div>
		<div class="bap-card-body" style="padding:0">
			<?php if ( empty( $data['top_customers'] ) ) : ?>
				<div class="bap-empty"><div class="bap-empty-title">خریدی در این بازه ثبت نشده است</div></div>
			<?php else : ?>
				<table class="bap-table">
					<thead><tr><th>مشتری</th><th>سفارش</th><th>مجموع خرید</th></tr></thead>
					<tbody>
						<?php foreach ( $data['top_customers'] as $tc ) : ?>
							<tr>
								<td>
									<?php if ( $tc['url'] ) : ?>
										<a class="row-title" href="<?php echo esc_url( $tc['url'] ); ?>"><?php echo esc_html( $tc['name'] ); ?></a>
									<?php else : ?>
										<span class="row-title"><?php echo esc_html( $tc['name'] ); ?></span>
									<?php endif; ?>
									<div class="row-sub" dir="ltr"><?php echo $tc['email'] ? esc_html( $tc['email'] ) : '—'; ?></div>
								</td>
								<td class="num"><?php echo esc_html( bap_fa_digits( $tc['orders'] ) ); ?></td>
								<td class="num"><?php echo wp_kses_post( bap_price( $tc['total'] ) ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>
	</div>
</div>

<!-- Slow movers + coupons -->
<div class="bap-grid cols-12" style="margin-bottom:16px">
	<div class="bap-card bap-col-6">
		<div class="bap-card-head">
			<div class="bap-card-title"><?php echo bap_icon( 'products', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> کم‌فروش‌ترین محصولات (راکد)</div>
		</div>
		<div class="bap-card-body" style="padding:0">
			<?php if ( empty( $data['slow_products'] ) ) : ?>
				<div class="bap-empty"><div class="bap-empty-title">محصول منتشرشده‌ای برای بررسی وجود ندارد</div></div>
			<?php else : ?>
				<table class="bap-table">
					<thead><tr><th>محصول</th><th>SKU</th><th>فروش در بازه</th><th>موجودی</th></tr></thead>
					<tbody>
						<?php foreach ( $data['slow_products'] as $sp ) : ?>
							<tr>
								<td><a class="row-title" href="<?php echo esc_url( $sp['url'] ); ?>"><?php echo esc_html( $sp['name'] ); ?></a></td>
								<td class="num text-muted" dir="ltr"><?php echo $sp['sku'] ? esc_html( $sp['sku'] ) : '—'; ?></td>
								<td class="num"><?php echo esc_html( bap_fa_digits( $sp['qty'] ) ); ?></td>
								<td class="num"><?php echo null === $sp['stock'] ? '—' : esc_html( bap_fa_digits( wc_format_localized_decimal( $sp['stock'] ) ) ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>
	</div>

	<div class="bap-card bap-col-6">
		<div class="bap-card-head">
			<div class="bap-card-title"><?php echo bap_icon( 'coupons', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> استفاده از کوپن‌ها</div>
			<a class="bap-btn bap-btn-ghost bap-btn-sm" href="<?php echo esc_url( $export_url( 'coupons', 'xlsx' ) ); ?>">Excel</a>
		</div>
		<div class="bap-card-body" style="padding:0">
			<?php if ( empty( $data['coupon_usage'] ) ) : ?>
				<div class="bap-empty"><div class="bap-empty-title">کوپنی در این بازه استفاده نشده است</div></div>
			<?php else : ?>
				<table class="bap-table">
					<thead><tr><th>کد کوپن</th><th>تعداد استفاده</th><th>مجموع تخفیف</th></tr></thead>
					<tbody>
						<?php foreach ( $data['coupon_usage'] as $cu ) : ?>
							<?php $cid = wc_get_coupon_id_by_code( $cu['code'] ); ?>
							<tr>
								<td>
									<?php if ( $cid ) : ?>
										<a class="row-title" href="<?php echo esc_url( bap_url( 'coupon-edit', array( 'id' => $cid ) ) ); ?>" dir="ltr"><?php echo esc_html( $cu['code'] ); ?></a>
									<?php else : ?>
										<span class="row-title" dir="ltr"><?php echo esc_html( $cu['code'] ); ?></span>
									<?php endif; ?>
								</td>
								<td class="num"><?php echo esc_html( bap_fa_digits( $cu['uses'] ) ); ?></td>
								<td class="num"><?php echo wp_kses_post( bap_price( $cu['discount'] ) ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>
	</div>
</div>

<!-- Suppliers Purchase Orders Summary -->
<div class="bap-card" style="margin-bottom:20px;">
	<div class="bap-card-head">
		<div class="bap-card-title"><?php echo bap_icon( 'inventory', 18 ); ?> آخرین خریدهای ثبت‌شده از تأمین‌کنندگان</div>
		<div style="display:flex;gap:6px;">
			<a class="bap-btn bap-btn-ghost bap-btn-sm" href="<?php echo esc_url( bap_url( 'suppliers', array( 'tab' => 'purchases' ) ) ); ?>">مشاهده همه فاکتورها</a>
			<a class="bap-btn bap-btn-ghost bap-btn-sm" href="<?php echo esc_url( wp_nonce_url( bap_admin_post_url( 'bap_export', array( 'type' => 'purchases', 'format' => 'xlsx' ) ), 'bap_export_purchases', '_wpnonce' ) ); ?>">Excel</a>
		</div>
	</div>
	<div class="bap-card-body" style="padding:0">
		<?php
		$recent_po = class_exists( 'BAP_Suppliers' ) ? BAP_Suppliers::query_purchase_orders( array( 'limit' => 10 ) )['rows'] : array();
		if ( empty( $recent_po ) ) : ?>
			<div class="bap-empty" style="padding:20px;"><div class="bap-empty-title">هنوز فاکتور خریدی ثبت نشده است</div><div class="bap-empty-text">از صفحه «تأمین‌کنندگان و خرید» فاکتورهای ورودی کالا را ثبت کنید.</div></div>
		<?php else : ?>
			<div class="bap-table-wrap">
				<table class="bap-table">
					<thead><tr><th>شماره سفارش خرید</th><th>تأمین‌کننده</th><th>شماره فاکتور مبدأ</th><th>مبلغ خرید</th><th>وضعیت</th><th>تاریخ</th></tr></thead>
					<tbody>
						<?php foreach ( $recent_po as $rpo ) : ?>
							<tr>
								<td><strong><?php echo esc_html( $rpo['order_number'] ); ?></strong></td>
								<td><?php echo esc_html( $rpo['supplier_name'] ? $rpo['supplier_name'] : '—' ); ?></td>
								<td><?php echo esc_html( $rpo['invoice_ref'] ? $rpo['invoice_ref'] : '—' ); ?></td>
								<td class="num"><strong><?php echo wp_kses_post( bap_price( $rpo['total_cost'] ) ); ?></strong></td>
								<td><span class="bap-badge tone-success">تحویل و ثبت انبار</span></td>
								<td class="text-muted"><?php echo esc_html( bap_format_date( strtotime( $rpo['created_gmt'] . ' UTC' ) ) ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		<?php endif; ?>
	</div>
</div>

<!-- Inventory snapshot -->
<div class="bap-card">
	<div class="bap-card-head">
		<div class="bap-card-title"><?php echo bap_icon( 'inventory', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> وضعیت موجودی انبار <span class="bap-card-sub">(کالاهای دارای مدیریت موجودی)</span></div>
		<a class="bap-btn bap-btn-ghost bap-btn-sm" href="<?php echo esc_url( $export_url( 'inventory', 'xlsx' ) ); ?>">خروجی Excel</a>
	</div>
	<div class="bap-card-body" style="padding:0">
		<?php if ( empty( $data['inventory'] ) ) : ?>
			<div class="bap-empty"><div class="bap-empty-title">کالای دارای مدیریت موجودی ثبت نشده است</div><div class="bap-empty-text">برای دیدن کالاها در این گزارش، «مدیریت موجودی» محصولات را فعال کنید.</div></div>
		<?php else : ?>
			<div class="bap-table-wrap">
				<table class="bap-table">
					<thead><tr><th>کالا</th><th>SKU</th><th>موجودی</th><th>آستانه کمبود</th><th>وضعیت</th></tr></thead>
					<tbody>
						<?php foreach ( array_slice( $data['inventory'], 0, 60 ) as $inv ) : ?>
							<tr>
								<td><a class="row-title" href="<?php echo esc_url( $inv['edit_url'] ); ?>"><?php echo esc_html( $inv['name'] ); ?></a></td>
								<td class="num text-muted" dir="ltr"><?php echo $inv['sku'] ? esc_html( $inv['sku'] ) : '—'; ?></td>
								<td class="num"><strong><?php echo null === $inv['qty'] ? '—' : esc_html( bap_fa_digits( wc_format_localized_decimal( $inv['qty'] ) ) ); ?></strong></td>
								<td class="num text-muted"><?php echo esc_html( bap_fa_digits( wc_format_localized_decimal( $inv['threshold'] ) ) ); ?></td>
								<td><span class="bap-badge tone-<?php echo esc_attr( $inv['state_key'] === 'lowstock' ? 'warning' : ( $inv['state_key'] === 'outofstock' ? 'danger' : 'success' ) ); ?> is-dot"><?php echo esc_html( $inv['state'] ); ?></span></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
			<?php if ( count( $data['inventory'] ) > 60 ) : ?>
				<div class="bap-card-foot bap-help" style="padding:10px 16px">نمایش ۶۰ کالای اول از <?php echo esc_html( bap_fa_digits( count( $data['inventory'] ) ) ); ?> کالا — برای فهرست کامل از خروجی Excel یا صفحه «انبار» استفاده کنید.</div>
			<?php endif; ?>
		<?php endif; ?>
	</div>
</div>
