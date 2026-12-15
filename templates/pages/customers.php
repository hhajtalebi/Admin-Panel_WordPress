<?php
/**
 * Customers list page.
 *
 * @package BagheriAdminPanel
 *
 * @var string $slug
 * @var array  $page
 * @var object $admin
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only filters.
$s     = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
$role  = isset( $_GET['role'] ) ? sanitize_key( wp_unslash( $_GET['role'] ) ) : 'customer';
$paged = bap_paged();
$per   = bap_per_page( 20 );
// phpcs:enable

if ( ! in_array( $role, array( 'customer', 'all' ), true ) ) {
	$role = 'customer';
}

$result = BAP_Module_Customers::query(
	array(
		's'     => $s,
		'role'  => $role,
		'paged' => $paged,
		'per'   => $per,
	)
);
$users = $result['users'];

$base_url  = bap_url( 'customers' );
$base_args = array_filter(
	array(
		's'        => $s,
		'role'     => $role,
		'per_page' => $per,
	),
	static function ( $v ) {
		return '' !== $v && null !== $v;
	}
);

$total_customers = count_users()['total_users'] ?? 0;
$customer_role_count = isset( count_users()['avail_roles']['customer'] ) ? count_users()['avail_roles']['customer'] : 0;
?>

<div id="bap-customers-page">
	<div class="bap-guide">
		<?php echo bap_icon( 'info', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		<span>فهرست مشتریان با اطلاعات سفارش‌های واقعی ووکامرس. جستجو بر اساس نام، ایمیل، نام کاربری یا شماره موبایل (فیلد صورتحساب) کار می‌کند. برای دیدن پروفایل کامل، سفارش‌ها و ویرایش اطلاعات روی نام مشتری کلیک کنید. اطلاعات فقط برای کاربران دارای دسترسی مجاز نمایش داده می‌شود.</span>
	</div>

	<div class="bap-card">
		<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="bap-toolbar">
			<input type="hidden" name="page" value="bagheri-customers">
			<div class="bap-toolbar-search">
				<?php echo bap_icon( 'search', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<input type="search" name="s" value="<?php echo esc_attr( $s ); ?>" class="bap-input" placeholder="نام، ایمیل، موبایل…">
			</div>
			<select name="role" class="bap-select" aria-label="نقش کاربر" onchange="this.form.submit()">
				<option value="customer" <?php selected( $role, 'customer' ); ?>>فقط مشتریان (نقش customer)</option>
				<option value="all" <?php selected( $role, 'all' ); ?>>همه کاربران</option>
			</select>
			<button type="submit" class="bap-btn bap-btn-primary bap-btn-sm"><?php echo bap_icon( 'search', 15 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> جستجو</button>
			<?php if ( $s || 'customer' !== $role ) : ?>
				<a href="<?php echo esc_url( bap_url( 'customers' ) ); ?>" class="bap-btn bap-btn-ghost bap-btn-sm">حذف فیلتر</a>
			<?php endif; ?>
			<span class="bap-spacer"></span>
			<span class="bap-badge tone-neutral"><?php echo esc_html( bap_fa_digits( $result['total'] ) ); ?> نتیجه</span>
		</form>

		<div class="bap-table-wrap">
			<table class="bap-table">
				<thead>
					<tr>
						<th>مشتری</th>
						<th>موبایل</th>
						<th>ایمیل</th>
						<th>تاریخ عضویت</th>
						<th>تعداد سفارش</th>
						<th>مجموع خرید</th>
						<th>آخرین خرید</th>
						<th class="col-actions">عملیات</th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $users ) ) : ?>
						<tr>
							<td colspan="8">
								<div class="bap-empty">
									<div class="bap-empty-icon"><?php echo bap_icon( 'customers', 30 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
									<div class="bap-empty-title"><?php echo esc_html( $s ? 'مشتری‌ای با این مشخصات پیدا نشد' : 'هنوز مشتری ثبت‌نام‌شده‌ای وجود ندارد' ); ?></div>
									<div class="bap-empty-text"><?php echo esc_html( $s ? 'عبارت جستجو را تغییر دهید.' : 'می‌توانید از دکمه «افزودن مشتری» مشتری جدید بسازید یا منتظر ثبت اولین سفارش مهمان باشید.' ); ?></div>
								</div>
							</td>
						</tr>
					<?php endif; ?>
					<?php foreach ( $users as $user ) : ?>
						<?php
						$uid    = (int) $user->ID;
						$name   = BAP_Module_Customers::display_name( $user );
						$phone  = BAP_Module_Customers::phone( $uid );
						$orders_count = wc_get_customer_order_count( $uid );
						$spent        = wc_get_customer_total_spent( $uid );
						$last_order   = wc_get_customer_last_order( $uid );
						$last_ts      = $last_order ? ( $last_order->get_date_created() ? $last_order->get_date_created()->getTimestamp() : 0 ) : 0;
						$registered   = $user->user_registered ? strtotime( $user->user_registered . ' UTC' ) : 0;
						?>
						<tr>
							<td>
								<div class="bap-row" style="flex-wrap:nowrap;gap:9px">
									<span class="bap-avatar" style="width:34px;height:34px;font-size:13px"><?php echo esc_html( mb_substr( $name, 0, 1 ) ); ?></span>
									<div>
										<a class="row-title" href="<?php echo esc_url( bap_url( 'customer', array( 'user' => $uid ) ) ); ?>"><?php echo esc_html( $name ); ?></a>
										<div class="row-sub">@<?php echo esc_html( $user->user_login ); ?> • شناسه <?php echo esc_html( bap_fa_digits( $uid ) ); ?></div>
									</div>
								</div>
							</td>
							<td class="num" dir="ltr"><?php echo $phone ? esc_html( bap_fa_digits( $phone ) ) : '—'; ?></td>
							<td class="text-muted" dir="ltr"><?php echo esc_html( $user->user_email ); ?></td>
							<td class="text-muted"><?php echo esc_html( bap_format_date( $registered ) ); ?></td>
							<td class="num"><?php echo esc_html( bap_fa_digits( $orders_count ) ); ?></td>
							<td class="num"><?php echo $spent > 0 ? wp_kses_post( bap_price( $spent ) ) : '<span class="text-muted">—</span>'; ?></td>
							<td class="text-muted"><?php echo $last_ts ? esc_html( bap_format_date( $last_ts ) ) : 'بدون خرید'; ?></td>
							<td class="col-actions">
								<a class="bap-icon-action" href="<?php echo esc_url( bap_url( 'customer', array( 'user' => $uid ) ) ); ?>" title="پروفایل مشتری" aria-label="پروفایل مشتری"><?php echo bap_icon( 'eye', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></a>
								<a class="bap-icon-action" href="<?php echo esc_url( bap_url( 'orders', array( 's' => (string) $uid ) ) ); ?>" title="سفارش‌های این مشتری" aria-label="سفارش‌ها"><?php echo bap_icon( 'orders', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></a>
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

	<!-- Add customer -->
	<div class="bap-card" style="margin-top:16px">
		<div class="bap-card-head">
			<div class="bap-card-title"><?php echo bap_icon( 'plus', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> افزودن مشتری جدید</div>
		</div>
		<div class="bap-card-body">
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="bap_action">
				<input type="hidden" name="do" value="customer_create">
				<?php echo bap_nonce_field( 'bap_admin_post' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<div class="bap-form-grid">
					<div class="bap-field span-3">
						<label class="bap-label" for="nc-first">نام</label>
						<input type="text" id="nc-first" name="first_name" class="bap-input" autocomplete="off">
					</div>
					<div class="bap-field span-3">
						<label class="bap-label" for="nc-last">نام خانوادگی</label>
						<input type="text" id="nc-last" name="last_name" class="bap-input" autocomplete="off">
					</div>
					<div class="bap-field span-3">
						<label class="bap-label" for="nc-email">ایمیل <span class="req">*</span></label>
						<input type="email" id="nc-email" name="email" class="bap-input" dir="ltr" required autocomplete="off">
					</div>
					<div class="bap-field span-3">
						<label class="bap-label" for="nc-phone">موبایل</label>
						<input type="text" id="nc-phone" name="phone" class="bap-input" dir="ltr" inputmode="tel" autocomplete="off">
					</div>
					<div class="bap-field span-4">
						<label class="bap-label" for="nc-pass">رمز عبور (اختیاری)</label>
						<input type="text" id="nc-pass" name="password" class="bap-input" dir="ltr" autocomplete="new-password" placeholder="حداقل ۸ کاراکتر؛ خالی = تولید خودکار">
						<div class="bap-help">اگر خالی بماند، وردپرس رمز تصادفی می‌سازد. رمز در گزارش فعالیت ثبت نمی‌شود.</div>
					</div>
					<div class="bap-field span-4" style="display:flex;align-items:flex-end">
						<label class="bap-check"><input type="checkbox" name="send_email" value="1"> ارسال ایمیل خوش‌آمد و اطلاعات حساب به مشتری</label>
					</div>
					<div class="bap-field span-4" style="display:flex;align-items:flex-end;justify-content:flex-end">
						<button type="submit" class="bap-btn bap-btn-accent"><?php echo bap_icon( 'plus', 15 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> ایجاد مشتری</button>
					</div>
				</div>
			</form>
		</div>
	</div>
</div>
