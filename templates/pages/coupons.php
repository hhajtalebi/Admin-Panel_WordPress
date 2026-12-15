<?php
/**
 * Coupons list page.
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
$status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : 'all';
$paged  = bap_paged();
$per    = bap_per_page( 20 );
// phpcs:enable

if ( ! in_array( $status, array( 'all', 'publish', 'draft' ), true ) ) {
	$status = 'all';
}

$result = BAP_Module_Coupons::query(
	array(
		's'      => $s,
		'status' => $status,
		'paged'  => $paged,
		'per'    => $per,
	)
);

$coupons = array();
foreach ( $result['ids'] as $cid ) {
	$c = new WC_Coupon( $cid );
	if ( $c->get_id() ) {
		$coupons[] = $c;
	}
}

$base_url  = bap_url( 'coupons' );
$base_args = array_filter(
	array(
		's'        => $s,
		'status'   => $status,
		'per_page' => $per,
	),
	static function ( $v ) {
		return '' !== $v && null !== $v;
	}
);

$status_tabs = array(
	'all'     => 'همه',
	'publish' => 'فعال',
	'draft'   => 'غیرفعال / پیش‌نویس',
);
?>

<div class="bap-guide">
	<?php echo bap_icon( 'info', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
	<span>کوپن‌های تخفیف ووکامرس: تخفیف درصدی یا مبلغ ثابت (روی کل سبد یا هر محصول)، حداقل/حداکثر خرید، محدودیت تعداد استفاده و هر مشتری، تاریخ انقضا، محصولات/دسته‌های شامل یا مستثنی و محدودیت ایمیل. برای ساخت کوپن جدید دکمه «افزودن کوپن» را بزنید.</span>
</div>

<div class="bap-card">
	<div class="bap-toolbar" style="border-bottom:0;padding-bottom:2px">
		<div class="bap-range-pills">
			<?php foreach ( $status_tabs as $sk => $sl ) : ?>
				<?php
				$tab_args = $base_args;
				unset( $tab_args['status'], $tab_args['per_page'] );
				$tab_args['status'] = $sk;
				?>
				<a href="<?php echo esc_url( add_query_arg( $tab_args, $base_url ) ); ?>" class="bap-range-pill<?php echo $status === $sk ? ' is-active' : ''; ?>"><?php echo esc_html( $sl ); ?></a>
			<?php endforeach; ?>
		</div>
	</div>

	<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="bap-toolbar">
		<input type="hidden" name="page" value="bagheri-coupons">
		<input type="hidden" name="status" value="<?php echo esc_attr( $status ); ?>">
		<div class="bap-toolbar-search">
			<?php echo bap_icon( 'search', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<input type="search" name="s" value="<?php echo esc_attr( $s ); ?>" class="bap-input" placeholder="جستجوی کد یا توضیح کوپن…">
		</div>
		<button type="submit" class="bap-btn bap-btn-primary bap-btn-sm"><?php echo bap_icon( 'search', 15 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> جستجو</button>
		<?php if ( $s ) : ?>
			<a href="<?php echo esc_url( add_query_arg( array( 'page' => 'bagheri-coupons' ), admin_url( 'admin.php' ) ) ); ?>" class="bap-btn bap-btn-ghost bap-btn-sm">حذف جستجو</a>
		<?php endif; ?>
		<span class="bap-spacer"></span>
		<span class="bap-badge tone-neutral"><?php echo esc_html( bap_fa_digits( $result['total'] ) ); ?> کوپن</span>
	</form>

	<div class="bap-table-wrap">
		<table class="bap-table">
			<thead>
				<tr>
					<th>کد کوپن</th>
					<th>نوع تخفیف</th>
					<th>مقدار</th>
					<th>حداقل خرید</th>
					<th>استفاده / سقف</th>
					<th>هر مشتری</th>
					<th>تاریخ انقضا</th>
					<th>وضعیت</th>
					<th class="col-actions">عملیات</th>
				</tr>
			</thead>
			<tbody>
				<?php if ( empty( $coupons ) ) : ?>
					<tr>
						<td colspan="9">
							<div class="bap-empty">
								<div class="bap-empty-icon"><?php echo bap_icon( 'coupons', 30 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
								<div class="bap-empty-title"><?php echo esc_html( $s ? 'کوپنی با این کد پیدا نشد' : 'هنوز کوپنی ساخته نشده است' ); ?></div>
								<div class="bap-empty-text">با دکمه «افزودن کوپن» اولین کد تخفیف را بسازید.</div>
							</div>
						</td>
					</tr>
				<?php endif; ?>
				<?php foreach ( $coupons as $coupon ) : ?>
					<?php
					$cid      = $coupon->get_id();
					$expires  = $coupon->get_date_expires();
					$expired  = $expires && $expires->getTimestamp() < time();
					$is_active = 'publish' === $coupon->get_status();
					$limit     = (int) $coupon->get_usage_limit();
					?>
					<tr>
						<td>
							<a class="row-title" href="<?php echo esc_url( bap_url( 'coupon-edit', array( 'id' => $cid ) ) ); ?>" dir="ltr"><?php echo esc_html( $coupon->get_code() ); ?></a>
							<?php if ( $coupon->get_description() ) : ?><div class="row-sub"><?php echo esc_html( bap_trim( $coupon->get_description(), 48 ) ); ?></div><?php endif; ?>
						</td>
						<td>
							<?php
							$types = wc_get_coupon_types();
							echo esc_html( isset( $types[ $coupon->get_discount_type() ] ) ? $types[ $coupon->get_discount_type() ] : $coupon->get_discount_type() );
							?>
						</td>
						<td class="num"><strong><?php echo 'percent' === $coupon->get_discount_type() ? esc_html( bap_fa_digits( wc_format_localized_decimal( $coupon->get_amount() ) ) . '٪' ) : wp_kses_post( bap_price( $coupon->get_amount() ) ); ?></strong></td>
						<td class="num text-muted"><?php echo $coupon->get_minimum_amount() ? wp_kses_post( bap_price( $coupon->get_minimum_amount() ) ) : '—'; ?></td>
						<td class="num"><?php echo esc_html( bap_fa_digits( $coupon->get_usage_count() ) ); ?> / <?php echo esc_html( $limit ? bap_fa_digits( $limit ) : '∞' ); ?></td>
						<td class="num"><?php echo esc_html( $coupon->get_usage_limit_per_user() ? bap_fa_digits( $coupon->get_usage_limit_per_user() ) : '∞' ); ?></td>
						<td class="text-muted">
							<?php if ( $expires ) : ?>
								<span style="<?php echo $expired ? 'color:var(--bap-danger)' : ''; ?>"><?php echo esc_html( bap_format_date( $expires->getTimestamp() ) ); ?></span>
								<?php if ( $expired ) : ?><div class="row-sub">منقضی شده</div><?php endif; ?>
							<?php else : ?>
								بدون انقضا
							<?php endif; ?>
						</td>
						<td><span class="bap-badge tone-<?php echo $is_active ? 'success' : 'neutral'; ?> is-dot"><?php echo $is_active ? 'فعال' : 'غیرفعال'; ?></span></td>
						<td class="col-actions">
							<a class="bap-icon-action" href="<?php echo esc_url( bap_url( 'coupon-edit', array( 'id' => $cid ) ) ); ?>" title="ویرایش" aria-label="ویرایش"><?php echo bap_icon( 'edit', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></a>
							<a class="bap-icon-action" href="<?php echo esc_url( bap_action_url( 'coupon_toggle', array( 'id' => $cid ) ) ); ?>" title="<?php echo $is_active ? 'غیرفعال کردن' : 'فعال کردن'; ?>" aria-label="تغییر وضعیت"><?php echo bap_icon( 'refresh', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></a>
							<a class="bap-icon-action danger" href="<?php echo esc_url( bap_action_url( 'coupon_delete', array( 'id' => $cid ) ) ); ?>" data-bap-confirm="<?php echo esc_attr( sprintf( 'کوپن «%s» برای همیشه حذف می‌شود. ادامه می‌دهید؟', $coupon->get_code() ) ); ?>" data-bap-danger title="حذف" aria-label="حذف"><?php echo bap_icon( 'trash', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></a>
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
