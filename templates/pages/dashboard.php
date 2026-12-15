<?php
/**
 * Dashboard page.
 *
 * @package BagheriAdminPanel
 *
 * @var string $slug
 * @var array  $page
 * @var object $admin
 */

defined( 'ABSPATH' ) || exit;

$range = bap_request_range( '7days' );
$data  = BAP_Dashboard::dashboard_data( $range );

$decimals = wc_get_price_decimals();
$money    = static function ( $amount ) {
	return bap_price( $amount );
};

$series       = $data['series'];
$labels       = array_map( 'bap_format_short_date', $series['dates'] );
$line_config  = array(
	'labels'   => $labels,
	'datasets' => array(
		array(
			'label' => 'فروش',
			'data'  => $series['totals'],
			'color' => '#2369b0',
		),
	),
);
$order_config = array(
	'labels'   => $labels,
	'datasets' => array(
		array(
			'label' => 'تعداد سفارش',
			'data'  => $series['orders'],
			'color' => '#172D49',
		),
	),
);
$monthly_config = array(
	'labels' => $data['monthly']['labels'],
	'data'   => $data['monthly']['totals'],
);
$status_donut = array(
	'items' => array(
		array( 'label' => 'در حال انجام', 'value' => $data['status_counts']['processing'], 'color' => '#2a6fb8' ),
		array( 'label' => 'تکمیل‌شده', 'value' => $data['status_counts']['completed'], 'color' => '#17915c' ),
		array( 'label' => 'در انتظار پرداخت', 'value' => $data['status_counts']['pending'], 'color' => '#d99a25' ),
		array( 'label' => 'در انتظار بررسی', 'value' => $data['status_counts']['on-hold'], 'color' => '#8b98a9' ),
		array( 'label' => 'لغوشده', 'value' => $data['status_counts']['cancelled'], 'color' => '#c93a3a' ),
		array( 'label' => 'مستردشده', 'value' => $data['status_counts']['refunded'], 'color' => '#5b6b7f' ),
		array( 'label' => 'ناموفق', 'value' => $data['status_counts']['failed'], 'color' => '#a24646' ),
	),
);

$presets = array(
	'today'      => 'امروز',
	'yesterday'  => 'دیروز',
	'7days'      => '۷ روز',
	'30days'     => '۳۰ روز',
	'this_month' => 'ماه جاری',
	'last_month' => 'ماه گذشته',
);

$paid_statuses = BAP_Dashboard::paid_statuses();
$pending_count = $data['status_counts']['pending'];
$processing    = $data['status_counts']['processing'];
$completed     = $data['status_counts']['completed'];
$cancelled     = $data['status_counts']['cancelled'];
$refunded      = $data['status_counts']['refunded'];
$failed        = $data['status_counts']['failed'];

$delta       = $data['summary']['delta'];
$delta_class = $delta > 0 ? 'success' : ( $delta < 0 ? 'danger' : 'neutral' );
$delta_text  = ( $delta > 0 ? '+' : '' ) . bap_fa_digits( number_format_i18n( $delta, 1 ) ) . '٪';
?>

<section class="bap-welcome" aria-label="خوش‌آمدگویی به پنل">
 <div class="bap-welcome-copy"><span class="bap-welcome-kicker">پنل مدیریت فروشگاه</span><h2>به پنل مدیریت فروشگاه<br><em><?php echo esc_html( get_bloginfo( 'name' ) ); ?> خوش آمدید</em></h2><p>موفقیت شما، افتخار ماست.</p><a class="bap-btn bap-btn-accent" href="<?php echo esc_url( home_url( '/' ) ); ?>" target="_blank" rel="noopener">مشاهده فروشگاه ←</a></div>
</section>
<div class="bap-stats bap-primary-stats">
 <div class="bap-stat bap-stat-sales"><span class="bap-stat-icon tone-primary"><?php echo bap_icon( 'card', 24 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span><div class="bap-stat-body"><div class="bap-stat-label">فروش امروز</div><div class="bap-stat-value"><?php echo wp_kses_post( $money( $data['today_sales']['total'] ) ); ?></div><div class="bap-stat-hint"><?php echo esc_html( bap_fa_digits( $data['today_sales']['count'] ) ); ?> سفارش پرداخت‌شده</div></div></div>
 <a class="bap-stat bap-stat-orders is-link" href="<?php echo esc_url( bap_url( 'orders', array( 'date' => 'today' ) ) ); ?>"><span class="bap-stat-icon tone-success"><?php echo bap_icon( 'orders', 24 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span><div class="bap-stat-body"><div class="bap-stat-label">سفارش‌های امروز</div><div class="bap-stat-value"><?php echo esc_html( bap_fa_digits( $data['today_orders'] ) ); ?></div><div class="bap-stat-hint">مشاهده سفارش‌ها</div></div></a>
 <a class="bap-stat bap-stat-products is-link" href="<?php echo esc_url( bap_url( 'products' ) ); ?>"><span class="bap-stat-icon tone-accent"><?php echo bap_icon( 'products', 24 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span><div class="bap-stat-body"><div class="bap-stat-label">محصولات</div><div class="bap-stat-value"><?php echo esc_html( bap_fa_digits( $data['products']['counts']['total'] ) ); ?></div><div class="bap-stat-hint"><?php echo esc_html( bap_fa_digits( $data['products']['counts']['publish'] ) ); ?> محصول منتشرشده</div></div></a>
 <a class="bap-stat bap-stat-customers is-link" href="<?php echo esc_url( bap_url( 'customers' ) ); ?>"><span class="bap-stat-icon tone-info"><?php echo bap_icon( 'customers', 24 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span><div class="bap-stat-body"><div class="bap-stat-label">مشتریان</div><div class="bap-stat-value"><?php echo esc_html( bap_fa_digits( $data['customers']['total'] ) ); ?></div><div class="bap-stat-hint"><?php echo esc_html( bap_fa_digits( $data['customers']['registered'] ) ); ?> مشتری ثبت‌نام‌شده</div></div></a>
</div>
<details class="bap-dashboard-filters"><summary>بازه گزارش و راهنمای محاسبه</summary>
<!-- Range filter -->
<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="bap-card" style="margin-bottom:16px">
	<input type="hidden" name="page" value="bagheri-panel">
	<div class="bap-toolbar" style="border-bottom:0">
		<span class="bap-label" style="margin-left:4px">بازه زمانی:</span>
		<div class="bap-range-pills" role="group" aria-label="بازه زمانی">
			<?php foreach ( $presets as $key => $label ) : ?>
				<button type="submit" name="range" value="<?php echo esc_attr( $key ); ?>" class="bap-range-pill<?php echo $range['preset'] === $key ? ' is-active' : ''; ?>"><?php echo esc_html( $label ); ?></button>
			<?php endforeach; ?>
		</div>
		<span class="bap-text-muted" style="font-size:12px;color:var(--bap-text-3)">|</span>
		<input type="date" name="from" value="<?php echo esc_attr( $range['from'] ); ?>" class="bap-input" style="width:145px;height:36px;min-height:36px" aria-label="از تاریخ">
		<span style="color:var(--bap-text-3)">تا</span>
		<input type="date" name="to" value="<?php echo esc_attr( $range['to'] ); ?>" class="bap-input" style="width:145px;height:36px;min-height:36px" aria-label="تا تاریخ">
		<button type="submit" name="range" value="custom" class="bap-btn bap-btn-outline bap-btn-sm<?php echo 'custom' === $range['preset'] ? ' is-active' : ''; ?>">اعمال بازه دلخواه</button>
		<span class="bap-spacer"></span>
		<span class="bap-badge tone-primary"><?php echo esc_html( $range['label'] ); ?>: <?php echo esc_html( $range['from'] ? bap_format_date( $range['from'] ) . ' تا ' . bap_format_date( $range['to'] ) : 'همه' ); ?></span>
	</div>
</form>

<div class="bap-guide">
	<?php echo bap_icon( 'info', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
	<span>این داشبورد تمام آمار را به‌صورت زنده از سفارشات و محصولات واقعی ووکامرس محاسبه می‌کند. سفارش‌های لغوشده، ناموفق، مستردشده، در انتظار پرداخت و در انتظار بررسی در محاسبه «فروش» لحاظ نمی‌شوند.</span>
</div>


</details>
<!-- Charts -->
<div class="bap-grid cols-12 bap-dashboard-main" style="margin-bottom:16px">
	<div class="bap-card bap-chart-card bap-col-6">
		<div class="bap-card-head">
			<div class="bap-card-title"><?php echo bap_icon( 'trending', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> نمودار فروش روزانه <span class="bap-card-sub">(<?php echo esc_html( $range['label'] ); ?>)</span></div>
			<span class="bap-badge tone-accent">مجموع: <?php echo wp_kses_post( $money( array_sum( $series['totals'] ) ) ); ?></span>
		</div>
		<div class="bap-card-body">
			<div class="bap-chart-legend"><span><i style="background:#2369b0"></i> فروش (<?php echo esc_html( html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' ) ); ?>)</span></div>
			<div class="bap-chart-box"><canvas id="bap-chart-sales" data-chart="area" data-series="<?php echo esc_attr( wp_json_encode( $line_config ) ); ?>" role="img" aria-label="نمودار فروش روزانه"></canvas></div>
		</div>
	</div>
	<div class="bap-card bap-col-6 bap-recent-orders">
		<div class="bap-card-head">
			<div class="bap-card-title"><?php echo bap_icon( 'orders', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> آخرین سفارشات</div>
			<a class="bap-btn bap-btn-ghost bap-btn-sm" href="<?php echo esc_url( bap_url( 'orders' ) ); ?>">مشاهده همه</a>
		</div>
		<div class="bap-card-body" style="padding:0">
			<?php if ( empty( $data['recent_orders'] ) ) : ?>
				<div class="bap-empty">
					<div class="bap-empty-icon"><?php echo bap_icon( 'orders', 28 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
					<div class="bap-empty-title">هنوز سفارشی ثبت نشده است</div>
					<div class="bap-empty-text">به محض ثبت اولین سفارش در فروشگاه، اینجا نمایش داده می‌شود.</div>
				</div>
			<?php else : ?>
				<div class="bap-table-wrap">
					<table class="bap-table">
						<thead>
							<tr>
								<th>سفارش</th>
								<th>مشتری</th>
								<th>مبلغ</th>
								<th>وضعیت</th>
								<th>تاریخ</th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $data['recent_orders'] as $order ) : ?>
								<?php $pay = bap_order_payment_state( $order ); ?>
								<tr>
									<td><a class="row-title" href="<?php echo esc_url( bap_url( 'order', array( 'id' => $order->get_id() ) ) ); ?>">#<?php echo esc_html( bap_fa_digits( $order->get_order_number() ) ); ?></a></td>
									<td><?php echo esc_html( bap_order_customer_name( $order ) ); ?></td>
									<td class="num"><?php echo wp_kses_post( bap_price( $order->get_total() ) ); ?></td>
									<td><span class="bap-badge tone-<?php echo esc_attr( bap_order_status_tone( $order->get_status() ) ); ?> is-dot"><?php echo esc_html( bap_order_status_label( $order->get_status() ) ); ?></span></td>
									<td class="text-muted"><?php echo esc_html( bap_format_date( $order->get_date_created() ? $order->get_date_created()->getTimestamp() : 0, true ) ); ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			<?php endif; ?>
		</div>
	</div>

</div>

<div class="bap-grid cols-12" style="margin-bottom:16px">
	<div class="bap-card bap-chart-card bap-col-6">
		<div class="bap-card-head">
			<div class="bap-card-title"><?php echo bap_icon( 'reports', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> فروش ۶ ماه اخیر</div>
		</div>
		<div class="bap-card-body">
			<div class="bap-chart-box" style="height:220px"><canvas data-chart="bar" data-series="<?php echo esc_attr( wp_json_encode( $monthly_config ) ); ?>" role="img" aria-label="نمودار فروش ماهانه"></canvas></div>
		</div>
	</div>
	<div class="bap-card bap-chart-card bap-col-6">
		<div class="bap-card-head">
			<div class="bap-card-title"><?php echo bap_icon( 'orders', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> تعداد سفارشات روزانه</div>
		</div>
		<div class="bap-card-body">
			<div class="bap-chart-box" style="height:220px"><canvas data-chart="line" data-series="<?php echo esc_attr( wp_json_encode( $order_config ) ); ?>" role="img" aria-label="نمودار تعداد سفارشات"></canvas></div>
		</div>
	</div>
</div>

<div class="bap-grid cols-12">
	<div class="bap-card bap-chart-card bap-col-6">
		<div class="bap-card-head">
			<div class="bap-card-title"><?php echo bap_icon( 'orders', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> وضعیت سفارشات</div>
		</div>
		<div class="bap-card-body">
			<div class="bap-chart-box" style="height:200px"><canvas data-chart="donut" data-series="<?php echo esc_attr( wp_json_encode( $status_donut ) ); ?>" role="img" aria-label="نمودار وضعیت سفارشات"></canvas></div>
			<div style="margin-top:10px;display:flex;flex-direction:column;gap:5px">
				<?php foreach ( $status_donut['items'] as $st ) : ?>
					<div class="bap-row is-between" style="font-size:12px">
						<span><i style="display:inline-block;width:9px;height:9px;border-radius:3px;background:<?php echo esc_attr( $st['color'] ); ?>;margin-left:6px"></i><?php echo esc_html( $st['label'] ); ?></span>
						<strong><?php echo esc_html( bap_fa_digits( $st['value'] ) ); ?></strong>
					</div>
				<?php endforeach; ?>
			</div>
		</div>
	</div>
	<div class="bap-card bap-col-6">
		<div class="bap-card-head">
			<div class="bap-card-title"><?php echo bap_icon( 'star', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> محصولات پرفروش <span class="bap-card-sub">(<?php echo esc_html( $range['label'] ); ?>)</span></div>
		</div>
		<div class="bap-card-body">
			<?php if ( empty( $data['top_products'] ) ) : ?>
				<div class="bap-empty">
					<div class="bap-empty-icon"><?php echo bap_icon( 'products', 28 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
					<div class="bap-empty-title">فروشی در این بازه ثبت نشده</div>
					<div class="bap-empty-text">بازه زمانی دیگری را انتخاب کنید یا منتظر اولین فروش باشید.</div>
				</div>
			<?php else : ?>
				<?php
				$max_qty = max( array_map( static function ( $p ) { return $p['qty']; }, $data['top_products'] ) );
				$max_qty = $max_qty > 0 ? $max_qty : 1;
				?>
				<div class="bap-bar-list">
					<?php foreach ( $data['top_products'] as $tp ) : ?>
						<div style="display:grid;grid-template-columns:minmax(0,1fr) 90px auto;gap:9px;align-items:center;font-size:12.5px">
							<a href="<?php echo esc_url( bap_url( 'product-edit', array( 'id' => $tp['id'] ) ) ); ?>" class="bap-bar-name" title="<?php echo esc_attr( $tp['name'] ); ?>"><?php echo esc_html( $tp['name'] ); ?></a>
							<div class="bap-bar-track"><div class="bap-bar-fill" style="width:<?php echo esc_attr( round( ( $tp['qty'] / $max_qty ) * 100 ) ); ?>%"></div></div>
							<span class="bap-bar-value"><?php echo esc_html( bap_fa_digits( $tp['qty'] ) ); ?> عدد</span>
						</div>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
		</div>
	</div>
</div>

<details class="bap-dashboard-extra"><summary>مشاهده آمار تکمیلی فروش، سفارش و انبار</summary>
<!-- KPI row 1 -->
<div class="bap-stats">
	<div class="bap-stat">
		<span class="bap-stat-icon tone-accent"><?php echo bap_icon( 'trending', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
		<div class="bap-stat-body">
			<div class="bap-stat-label">فروش <?php echo esc_html( $range['label'] ); ?></div>
			<div class="bap-stat-value"><?php echo wp_kses_post( $money( $data['summary']['current']['total'] ) ); ?></div>
			<div class="bap-stat-hint"><span class="bap-badge tone-<?php echo esc_attr( $delta_class ); ?>"><?php echo esc_html( $delta_text ); ?></span> نسبت به دوره قبل</div>
		</div>
	</div>
	<div class="bap-stat">
		<span class="bap-stat-icon tone-primary"><?php echo bap_icon( 'shop', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
		<div class="bap-stat-body">
			<div class="bap-stat-label">فروش امروز</div>
			<div class="bap-stat-value"><?php echo wp_kses_post( $money( $data['today_sales']['total'] ) ); ?></div>
			<div class="bap-stat-hint"><?php echo esc_html( bap_fa_digits( $data['today_orders'] ) ); ?> سفارش امروز</div>
		</div>
	</div>
	<div class="bap-stat">
		<span class="bap-stat-icon tone-info"><?php echo bap_icon( 'reports', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
		<div class="bap-stat-body">
			<div class="bap-stat-label">فروش ماه جاری</div>
			<div class="bap-stat-value"><?php echo wp_kses_post( $money( $data['month_sales']['total'] ) ); ?></div>
			<div class="bap-stat-hint"><?php echo esc_html( bap_fa_digits( $data['month_sales']['count'] ) ); ?> سفارش موفق</div>
		</div>
	</div>
	<div class="bap-stat">
		<span class="bap-stat-icon tone-success"><?php echo bap_icon( 'check', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
		<div class="bap-stat-body">
			<div class="bap-stat-label">فروش کل</div>
			<div class="bap-stat-value"><?php echo wp_kses_post( $money( $data['all_time']['total'] ) ); ?></div>
			<div class="bap-stat-hint"><?php echo esc_html( bap_fa_digits( $data['all_time']['count'] ) ); ?> سفارش پرداخت‌شده</div>
		</div>
	</div>
</div>

<!-- KPI row 2: orders -->
<div class="bap-stats">
	<a class="bap-stat is-link" href="<?php echo esc_url( bap_url( 'orders', array( 'date' => 'today' ) ) ); ?>">
		<span class="bap-stat-icon tone-primary"><?php echo bap_icon( 'orders', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
		<div class="bap-stat-body">
			<div class="bap-stat-label">سفارشات امروز</div>
			<div class="bap-stat-value"><?php echo esc_html( bap_fa_digits( $data['today_orders'] ) ); ?></div>
		</div>
	</a>
	<a class="bap-stat is-link" href="<?php echo esc_url( bap_url( 'orders', array( 'status' => 'pending' ) ) ); ?>">
		<span class="bap-stat-icon tone-warning"><?php echo bap_icon( 'card', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
		<div class="bap-stat-body">
			<div class="bap-stat-label">در انتظار پرداخت</div>
			<div class="bap-stat-value"><?php echo esc_html( bap_fa_digits( $pending_count ) ); ?></div>
		</div>
	</a>
	<a class="bap-stat is-link" href="<?php echo esc_url( bap_url( 'orders', array( 'status' => 'processing' ) ) ); ?>">
		<span class="bap-stat-icon tone-info"><?php echo bap_icon( 'box', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
		<div class="bap-stat-body">
			<div class="bap-stat-label">در حال انجام</div>
			<div class="bap-stat-value"><?php echo esc_html( bap_fa_digits( $processing ) ); ?></div>
		</div>
	</a>
	<a class="bap-stat is-link" href="<?php echo esc_url( bap_url( 'orders', array( 'status' => 'completed' ) ) ); ?>">
		<span class="bap-stat-icon tone-success"><?php echo bap_icon( 'check', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
		<div class="bap-stat-body">
			<div class="bap-stat-label">تکمیل‌شده</div>
			<div class="bap-stat-value"><?php echo esc_html( bap_fa_digits( $completed ) ); ?></div>
		</div>
	</a>
	<a class="bap-stat is-link" href="<?php echo esc_url( bap_url( 'orders', array( 'status' => 'cancelled' ) ) ); ?>">
		<span class="bap-stat-icon tone-danger"><?php echo bap_icon( 'close', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
		<div class="bap-stat-body">
			<div class="bap-stat-label">لغوشده</div>
			<div class="bap-stat-value"><?php echo esc_html( bap_fa_digits( $cancelled ) ); ?></div>
		</div>
	</a>
</div>

<!-- KPI row 3: catalog + customers -->
<div class="bap-stats">
	<a class="bap-stat is-link" href="<?php echo esc_url( bap_url( 'products' ) ); ?>">
		<span class="bap-stat-icon tone-primary"><?php echo bap_icon( 'products', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
		<div class="bap-stat-body">
			<div class="bap-stat-label">تعداد محصولات</div>
			<div class="bap-stat-value"><?php echo esc_html( bap_fa_digits( $data['products']['counts']['total'] ) ); ?></div>
			<div class="bap-stat-hint"><?php echo esc_html( bap_fa_digits( $data['products']['counts']['publish'] ) ); ?> منتشرشده</div>
		</div>
	</a>
	<a class="bap-stat is-link" href="<?php echo esc_url( bap_url( 'inventory', array( 'filter' => 'outofstock' ) ) ); ?>">
		<span class="bap-stat-icon tone-danger"><?php echo bap_icon( 'warning', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
		<div class="bap-stat-body">
			<div class="bap-stat-label">محصولات ناموجود</div>
			<div class="bap-stat-value"><?php echo esc_html( bap_fa_digits( $data['products']['out_of_stock'] ) ); ?></div>
		</div>
	</a>
	<a class="bap-stat is-link" href="<?php echo esc_url( bap_url( 'inventory', array( 'filter' => 'lowstock' ) ) ); ?>">
		<span class="bap-stat-icon tone-warning"><?php echo bap_icon( 'inventory', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
		<div class="bap-stat-body">
			<div class="bap-stat-label">محصولات کم‌موجودی</div>
			<div class="bap-stat-value"><?php echo esc_html( bap_fa_digits( $data['products']['low_stock'] ) ); ?></div>
		</div>
	</a>
	<a class="bap-stat is-link" href="<?php echo esc_url( bap_url( 'customers' ) ); ?>">
		<span class="bap-stat-icon tone-info"><?php echo bap_icon( 'customers', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
		<div class="bap-stat-body">
			<div class="bap-stat-label">تعداد مشتریان</div>
			<div class="bap-stat-value"><?php echo esc_html( bap_fa_digits( $data['customers']['total'] ) ); ?></div>
			<div class="bap-stat-hint"><?php echo esc_html( bap_fa_digits( $data['customers']['registered'] ) ); ?> ثبت‌نام‌شده</div>
		</div>
	</a>
	<div class="bap-stat">
		<span class="bap-stat-icon tone-accent"><?php echo bap_icon( 'card', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
		<div class="bap-stat-body">
			<div class="bap-stat-label">میانگین ارزش سفارش</div>
			<div class="bap-stat-value"><?php echo wp_kses_post( $money( $data['summary']['current']['avg'] ) ); ?></div>
			<div class="bap-stat-hint">در بازه <?php echo esc_html( $range['label'] ); ?></div>
		</div>
	</div>
</div>


</details>
