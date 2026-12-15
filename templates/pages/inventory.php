<?php
/**
 * Inventory management page: stock list + adjustment modal + stock change log.
 *
 * @package BagheriAdminPanel
 *
 * @var string $slug
 * @var array  $page
 * @var object $admin
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only filters.
$filter = isset( $_GET['filter'] ) ? sanitize_key( wp_unslash( $_GET['filter'] ) ) : 'all';
$s      = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
$cat    = isset( $_GET['cat'] ) ? absint( wp_unslash( $_GET['cat'] ) ) : 0;
$paged  = bap_paged();
$per    = bap_per_page( 20 );
// phpcs:enable

if ( ! in_array( $filter, array( 'all', 'lowstock', 'outofstock', 'instock' ), true ) ) {
	$filter = 'all';
}

$result = BAP_Module_Inventory::query(
	array(
		'filter' => $filter,
		's'      => $s,
		'cat'    => $cat,
		'paged'  => $paged,
		'per'    => $per,
	)
);
$rows   = $result['rows'];
$counts = BAP_Module_Inventory::counts();

$cats = get_terms(
	array(
		'taxonomy'   => 'product_cat',
		'hide_empty' => false,
		'number'     => 500,
	)
);
$cats = is_wp_error( $cats ) ? array() : $cats;

$base_url  = bap_url( 'inventory' );
$base_args = array_filter(
	array(
		'filter'   => $filter,
		's'        => $s,
		'cat'      => $cat ? $cat : '',
		'per_page' => $per,
	),
	static function ( $v ) {
		return '' !== $v && null !== $v;
	}
);

$filter_tabs = array(
	'all'        => 'همه کالاهای دارای مدیریت موجودی',
	'instock'    => 'موجود',
	'lowstock'   => 'کم‌موجودی',
	'outofstock' => 'ناموجود',
);

// Stock log (latest 30 rows) — filter by product when a product is searched via exact SKU? Keep simple: show recent log.
$log = BAP_Database::query_stock_log(
	array(
		'limit'  => 30,
		'offset' => 0,
	)
);
$log_rows  = $log['rows'];
$log_total = $log['total'];
// The sample is computed only by the explicit, nonce-protected POST action.
$estimate_id = isset( $_GET['bap_estimate'] ) ? absint( wp_unslash( $_GET['bap_estimate'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$estimate = $estimate_id ? get_transient( 'bap_buy_sample_' . $estimate_id ) : false;
$estimate_product = $estimate ? wc_get_product( $estimate_id ) : false;
if ( ! $estimate_product || ! $estimate_product->is_type( 'simple' ) || ! $estimate_product->managing_stock() || 'publish' !== $estimate_product->get_status() ) { $estimate = false; }

?>

<div id="bap-inventory-page">
	<?php if ( is_array( $estimate ) ) : ?>
	<?php $stock_now = $estimate_product->get_stock_quantity(); $suggestion = null === $stock_now || $estimate['sold'] <= 0 ? null : max( 0, (int) ceil( (float) $estimate['sold'] - (float) $stock_now ) ); ?>
	<section class="bap-card" style="margin-bottom:16px" aria-label="پیشنهاد تقریبی خرید">
		<div class="bap-card-head"><div class="bap-card-title"><?php echo bap_icon( 'inventory', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> پیشنهاد تقریبی خرید: <?php echo esc_html( $estimate_product->get_name() ); ?></div><a class="bap-btn bap-btn-ghost bap-btn-sm" href="<?php echo esc_url( bap_url( 'inventory' ) ); ?>">بستن</a></div>
		<div class="bap-card-body"><div class="bap-stats" style="margin-bottom:8px">
			<div class="bap-stat"><div><div class="bap-stat-label">فروش ناخالص ۳۰ روز گذشته</div><div class="bap-stat-value"><?php echo esc_html( bap_fa_digits( wc_format_localized_decimal( $estimate['sold'] ) ) ); ?></div></div></div>
			<div class="bap-stat"><div><div class="bap-stat-label">موجودی فعلی</div><div class="bap-stat-value"><?php echo null === $stock_now ? '—' : esc_html( bap_fa_digits( wc_format_localized_decimal( $stock_now ) ) ); ?></div></div></div>
			<div class="bap-stat"><div><div class="bap-stat-label">پیشنهاد تکمیل برای ۳۰ روز</div><div class="bap-stat-value"><?php echo null === $suggestion ? 'نامشخص' : esc_html( bap_fa_digits( $suggestion ) ); ?></div></div></div>
		</div><p class="bap-help">روش تقریبی: فروش ناخالص ۳۰ روز منهای موجودی فعلی، رو به بالا و حداقل صفر. سفارش‌های در حال انجام و تکمیل‌شده براساس تاریخ ثبت بررسی می‌شوند؛ مرجوعی، فروش ازدست‌رفته به‌علت ناموجودی، سفارش خرید در راه و تغییر روند تقاضا لحاظ نمی‌شوند. فروش صفر به معنی نبود نیاز نیست. پیش از خرید دستی بررسی کنید. نمونه فروش تا ۱۵ دقیقه ذخیره می‌شود؛ موجودی فعلی دوباره خوانده شده است. نمونه: <?php echo esc_html( bap_print_jalali_date( $estimate['start'], true ) . ' تا ' . bap_print_jalali_date( $estimate['end'], true ) ); ?>.</p></div>
	</section>
	<?php elseif ( $estimate_id ) : ?><div class="bap-guide">نمونه موجود نیست یا اعتبار آن پایان یافته است؛ دوباره دکمه محاسبه را بزنید.</div><?php endif; ?>

	<div class="bap-guide">
		<?php echo bap_icon( 'info', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		<span>فهرست کالاهایی که «مدیریت موجودی» آن‌ها فعال است (شامل متغیرهای محصولات متغیر). با دکمه «تنظیم موجودی» می‌توانید موجودی را افزایش، کاهش یا مقدار جدید تعیین کنید؛ ثبت «دلیل تغییر» الزامی است و هر تغییر همراه با کاربر، زمان و مقدار قبلی/جدید در «گزارش تغییرات موجودی» پایین صفحه ثبت می‌شود.</span>
	</div>

	<div class="bap-card">
		<!-- Filter tabs -->
		<div class="bap-toolbar" style="border-bottom:0;padding-bottom:2px">
			<div class="bap-range-pills">
				<?php foreach ( $filter_tabs as $fk => $fl ) : ?>
					<?php
					$tab_args = $base_args;
					unset( $tab_args['filter'], $tab_args['per_page'] );
					$tab_args['filter'] = $fk;
					$cnt = $fk === 'all' ? $counts['all'] : ( isset( $counts[ $fk ] ) ? $counts[ $fk ] : 0 );
					?>
					<a href="<?php echo esc_url( add_query_arg( $tab_args, $base_url ) ); ?>" class="bap-range-pill<?php echo $filter === $fk ? ' is-active' : ''; ?>">
						<?php echo esc_html( $fl ); ?> <span style="opacity:.65">(<?php echo esc_html( bap_fa_digits( $cnt ) ); ?>)</span>
					</a>
				<?php endforeach; ?>
			</div>
		</div>

		<!-- Search/filter -->
		<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="bap-toolbar">
			<input type="hidden" name="page" value="bagheri-inventory">
			<input type="hidden" name="filter" value="<?php echo esc_attr( $filter ); ?>">
			<div class="bap-toolbar-search">
				<?php echo bap_icon( 'search', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<input type="search" name="s" value="<?php echo esc_attr( $s ); ?>" class="bap-input" placeholder="جستجو بر اساس نام یا SKU…">
			</div>
			<select name="cat" class="bap-select" aria-label="دسته‌بندی">
				<option value="0">همه دسته‌ها</option>
				<?php foreach ( $cats as $term ) : ?>
					<option value="<?php echo esc_attr( $term->term_id ); ?>" <?php selected( $cat, $term->term_id ); ?>><?php echo esc_html( $term->name ); ?></option>
				<?php endforeach; ?>
			</select>
			<button type="submit" class="bap-btn bap-btn-primary bap-btn-sm"><?php echo bap_icon( 'filter', 15 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> اعمال</button>
			<?php if ( $s || $cat ) : ?>
				<a href="<?php echo esc_url( add_query_arg( array( 'page' => 'bagheri-inventory', 'filter' => $filter ), admin_url( 'admin.php' ) ) ); ?>" class="bap-btn bap-btn-ghost bap-btn-sm">حذف فیلترها</a>
			<?php endif; ?>
			<span class="bap-spacer"></span>
			<span class="bap-badge tone-neutral"><?php echo esc_html( bap_fa_digits( $result['total'] ) ); ?> کالا</span>
		</form>

		<div class="bap-table-wrap">
			<table class="bap-table">
				<thead>
					<tr>
						<th>کالا</th>
						<th>SKU</th>
						<th>دسته</th>
						<th>موجودی فعلی</th>
						<th>آستانه کم‌موجودی</th>
						<th>وضعیت</th>
						<th class="col-actions">عملیات</th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $rows ) ) : ?>
						<tr>
							<td colspan="7">
								<div class="bap-empty">
									<div class="bap-empty-icon"><?php echo bap_icon( 'inventory', 30 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
									<div class="bap-empty-title"><?php echo esc_html( ( $s || $cat || 'all' !== $filter ) ? 'کالایی با این شرایط پیدا نشد' : 'کالای دارای مدیریت موجودی وجود ندارد' ); ?></div>
									<div class="bap-empty-text"><?php echo esc_html( ( $s || $cat || 'all' !== $filter ) ? 'فیلتر یا جستجو را تغییر دهید.' : 'برای دیدن کالاها در این بخش، از صفحه ویرایش محصول گزینه «مدیریت موجودی» را فعال کنید.' ); ?></div>
								</div>
							</td>
						</tr>
					<?php endif; ?>
					<?php foreach ( $rows as $row ) : ?>
						<?php
						$pid   = (int) $row['id'];
						$cats_of = $row['is_var'] ? get_the_terms( $row['parent'], 'product_cat' ) : get_the_terms( $pid, 'product_cat' );
						$cats_of = is_wp_error( $cats_of ) || ! $cats_of ? array() : wp_list_pluck( $cats_of, 'name' );
						$qty_txt = null === $row['qty'] ? '—' : bap_fa_digits( wc_format_localized_decimal( $row['qty'] ) );
						?>
						<tr>
							<td>
								<a class="row-title" href="<?php echo esc_url( $row['edit_url'] ); ?>"><?php echo esc_html( $row['name'] ); ?></a>
								<div class="row-sub">
									شناسه: <?php echo esc_html( bap_fa_digits( $pid ) ); ?>
									<?php if ( $row['is_var'] ) : ?> • متغیر از محصول #<?php echo esc_html( bap_fa_digits( (int) $row['parent'] ) ); ?><?php endif; ?>
								</div>
							</td>
							<td class="num text-muted" dir="ltr"><?php echo $row['sku'] ? esc_html( $row['sku'] ) : '—'; ?></td>
							<td class="text-muted"><?php echo $cats_of ? esc_html( implode( '، ', $cats_of ) ) : '—'; ?></td>
							<td class="num"><strong><?php echo esc_html( $qty_txt ); ?></strong></td>
							<td class="num text-muted"><?php echo esc_html( bap_fa_digits( wc_format_localized_decimal( $row['threshold'] ) ) ); ?></td>
							<td><span class="bap-badge tone-<?php echo esc_attr( $row['state_key'] === 'lowstock' ? 'warning' : ( $row['state_key'] === 'outofstock' ? 'danger' : 'success' ) ); ?> is-dot"><?php echo esc_html( $row['state'] ); ?></span></td>
							<td class="col-actions">
								<button type="button" class="bap-btn bap-btn-outline bap-btn-sm" data-bap-stock-adjust="<?php echo esc_attr( $pid ); ?>" data-name="<?php echo esc_attr( $row['name'] ); ?>" data-qty="<?php echo esc_attr( null === $row['qty'] ? '' : $row['qty'] ); ?>" data-is-var="<?php echo $row['is_var'] ? '1' : '0'; ?>"><?php echo bap_icon( 'inventory', 14 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> تنظیم موجودی</button>
								<?php $buy_product = wc_get_product( $pid ); if ( $buy_product && $buy_product->is_type( 'simple' ) ) : ?>
								<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block"><input type="hidden" name="action" value="bap_action"><input type="hidden" name="do" value="inventory_estimate"><input type="hidden" name="product_id" value="<?php echo esc_attr( $pid ); ?>"><?php echo bap_nonce_field( 'bap_admin_post' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><button type="submit" class="bap-btn bap-btn-outline bap-btn-sm">پیشنهاد خرید</button></form>
								<?php endif; ?>
								<a class="bap-icon-action" href="<?php echo esc_url( $row['edit_url'] ); ?>" title="ویرایش محصول"><?php echo bap_icon( 'edit', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></a>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>

		<?php
		BAP_Template::load_template(
			'components/pagination.php',
			array(
				'total'   => $result['total'],
				'paged'   => $paged,
				'per'     => $per,
				'baseUrl' => $base_url,
				'args'    => $base_args,
			)
		);
		?>
	</div>

	<!-- Stock change log -->
	<div class="bap-card" style="margin-top:16px">
		<div class="bap-card-head">
			<div class="bap-card-title"><?php echo bap_icon( 'history', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> گزارش تغییرات موجودی <span class="bap-card-sub">(آخرین <?php echo esc_html( bap_fa_digits( count( $log_rows ) ) ); ?> مورد از <?php echo esc_html( bap_fa_digits( $log_total ) ); ?>)</span></div>
			<a class="bap-btn bap-btn-ghost bap-btn-sm" href="<?php echo esc_url( bap_url( 'activity', array( 'action' => 'stock_change' ) ) ); ?>">مشاهده کامل در گزارش فعالیت</a>
		</div>
		<div class="bap-card-body" style="padding:0">
			<?php if ( empty( $log_rows ) ) : ?>
				<div class="bap-empty" style="padding:22px">
					<div class="bap-empty-icon"><?php echo bap_icon( 'history', 28 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
					<div class="bap-empty-title">هنوز تغییری در موجودی ثبت نشده است</div>
					<div class="bap-empty-text">هر تغییر موجودی از پنل (افزایش، کاهش یا تعیین مقدار) به‌همراه دلیل، کاربر و زمان در این جدول ثبت می‌شود.</div>
				</div>
			<?php else : ?>
				<div class="bap-table-wrap">
					<table class="bap-table">
						<thead>
							<tr>
								<th>زمان</th>
								<th>کالا</th>
								<th>تغییر</th>
								<th>مقدار قبلی</th>
								<th>مقدار جدید</th>
								<th>دلتا</th>
								<th>دلیل</th>
								<th>کاربر</th>
								<th>منبع</th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $log_rows as $log_row ) : ?>
								<?php
								$lp = wc_get_product( (int) $log_row->variation_id ? (int) $log_row->variation_id : (int) $log_row->product_id );
								$lname = $lp ? $lp->get_name() : 'محصول #' . (int) $log_row->product_id;
								$luser = $log_row->user_id ? get_userdata( (int) $log_row->user_id ) : null;
								$delta = (float) $log_row->delta;
								$sources = bap_stock_source_labels();
								?>
								<tr>
									<td class="text-muted"><?php echo esc_html( bap_format_date( $log_row->created_local, true ) ); ?></td>
									<td>
										<?php if ( $lp ) : ?>
											<a class="row-title" href="<?php echo esc_url( $lp->get_parent_id() ? bap_url( 'product-edit', array( 'id' => $lp->get_parent_id() ) ) : bap_url( 'product-edit', array( 'id' => $lp->get_id() ) ) ); ?>"><?php echo esc_html( $lname ); ?></a>
										<?php else : ?>
											<?php echo esc_html( $lname ); ?>
										<?php endif; ?>
										<?php if ( (int) $log_row->variation_id ) : ?><div class="row-sub">متغیر #<?php echo esc_html( bap_fa_digits( (int) $log_row->variation_id ) ); ?></div><?php endif; ?>
									</td>
									<td class="num"><?php echo null === $log_row->old_qty ? '—' : esc_html( bap_fa_digits( wc_format_localized_decimal( $log_row->old_qty ) ) ); ?></td>
									<td class="num"><?php echo null === $log_row->new_qty ? '—' : esc_html( bap_fa_digits( wc_format_localized_decimal( $log_row->new_qty ) ) ); ?></td>
									<td class="num" style="font-weight:700;color:<?php echo $delta > 0 ? 'var(--bap-success)' : ( $delta < 0 ? 'var(--bap-danger)' : 'var(--bap-text-3)' ); ?>">
										<?php echo esc_html( ( $delta > 0 ? '+' : '' ) . bap_fa_digits( wc_format_localized_decimal( $delta ) ) ); ?>
									</td>
									<td class="text-muted"><?php echo $log_row->reason ? esc_html( $log_row->reason ) : '—'; ?></td>
									<td><?php echo $luser ? esc_html( $luser->display_name ) : 'سیستم'; ?></td>
									<td><span class="bap-badge tone-neutral"><?php echo esc_html( isset( $sources[ $log_row->source ] ) ? $sources[ $log_row->source ] : $log_row->source ); ?></span></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			<?php endif; ?>
		</div>
	</div>

	<!-- No-JS fallback: plain form for stock adjust (hidden unless JS disabled via <noscript>) -->
	<noscript>
		<div class="bap-card" style="margin-top:16px">
			<div class="bap-card-head"><div class="bap-card-title">تنظیم موجودی (فرم بدون جاوااسکریپت)</div></div>
			<div class="bap-card-body">
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="bap_action">
					<input type="hidden" name="do" value="stock_adjust">
					<?php echo bap_nonce_field( 'bap_admin_post' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					<div class="bap-form-grid">
						<div class="bap-field span-3"><label class="bap-label">شناسه محصول</label><input type="number" name="product_id" class="bap-input" required></div>
						<div class="bap-field span-3"><label class="bap-label">عملیات</label>
							<select name="operation" class="bap-select"><option value="set">تنظیم</option><option value="increase">افزایش</option><option value="decrease">کاهش</option></select>
						</div>
						<div class="bap-field span-3"><label class="bap-label">مقدار</label><input type="text" name="qty" class="bap-input" required inputmode="decimal"></div>
						<div class="bap-field span-3"><label class="bap-label">دلیل</label><input type="text" name="reason" class="bap-input" required></div>
					</div>
					<button type="submit" class="bap-btn bap-btn-primary" style="margin-top:12px">ثبت تغییر موجودی</button>
				</form>
			</div>
		</div>
	</noscript>
</div>
