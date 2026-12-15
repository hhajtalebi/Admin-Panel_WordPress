<?php
/**
 * Customer profile page: edit form, order history, addresses.
 *
 * @package BagheriAdminPanel
 *
 * @var string $slug
 * @var array  $page
 * @var object $admin
 */

defined( 'ABSPATH' ) || exit;

// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- routing param.
$user_id = isset( $_GET['user'] ) ? absint( wp_unslash( $_GET['user'] ) ) : 0;
$user    = $user_id ? get_userdata( $user_id ) : null;

if ( ! $user ) {
	echo '<div class="bap-card"><div class="bap-empty"><div class="bap-empty-icon">' . bap_icon( 'warning', 30 ) . '</div><div class="bap-empty-title">مشتری یافت نشد</div><div class="bap-empty-text">کاربر درخواستی وجود ندارد.</div><div style="margin-top:14px"><a class="bap-btn bap-btn-primary" href="' . esc_url( bap_url( 'customers' ) ) . '">بازگشت به مشتریان</a></div></div></div>';
	return;
}

// Privacy: prevent non-admin staff from viewing administrator profiles.
$is_admin_profile = user_can( $user, 'manage_options' );
if ( $is_admin_profile && ! current_user_can( 'manage_options' ) ) {
	echo '<div class="bap-card"><div class="bap-empty"><div class="bap-empty-icon">' . bap_icon( 'warning', 30 ) . '</div><div class="bap-empty-title">دسترسی محدود</div><div class="bap-empty-text">مشاهده یا ویرایش پروفایل مدیران تنها برای مدیر کل امکان‌پذیر است.</div></div></div>';
	return;
}

$name   = BAP_Module_Customers::display_name( $user );
$first  = get_user_meta( $user_id, 'billing_first_name', true );
$last   = get_user_meta( $user_id, 'billing_last_name', true );
$phone  = get_user_meta( $user_id, 'billing_phone', true );
$company = get_user_meta( $user_id, 'billing_company', true );
$country = get_user_meta( $user_id, 'billing_country', true );
$state   = get_user_meta( $user_id, 'billing_state', true );
$city    = get_user_meta( $user_id, 'billing_city', true );
$postcode = get_user_meta( $user_id, 'billing_postcode', true );
$addr1   = get_user_meta( $user_id, 'billing_address_1', true );
$addr2   = get_user_meta( $user_id, 'billing_address_2', true );

$ship_first = get_user_meta( $user_id, 'shipping_first_name', true );
$ship_last  = get_user_meta( $user_id, 'shipping_last_name', true );
$ship_addr1 = get_user_meta( $user_id, 'shipping_address_1', true );
$ship_addr2 = get_user_meta( $user_id, 'shipping_address_2', true );
$ship_city  = get_user_meta( $user_id, 'shipping_city', true );
$ship_state = get_user_meta( $user_id, 'shipping_state', true );
$ship_post  = get_user_meta( $user_id, 'shipping_postcode', true );
$ship_country = get_user_meta( $user_id, 'shipping_country', true );
$has_shipping = trim( $ship_addr1 . $ship_city . $ship_state . $ship_post . $ship_first . $ship_last );
$ship_phone = get_user_meta( $user_id, 'shipping_phone', true );

$totals = BAP_Module_Customers::order_totals( $user );

// Recent orders (registered + guest by email).
$reg_orders = wc_get_orders(
	array(
		'limit'    => 20,
		'type'     => 'shop_order',
		'status'   => BAP_Dashboard::all_statuses(),
		'customer' => $user_id,
		'return'   => 'objects',
		'orderby'  => 'date',
		'order'    => 'DESC',
	)
);
$guest_orders = array();
if ( $user->user_email ) {
	$guest_orders = wc_get_orders(
		array(
			'limit'         => 20,
			'type'          => 'shop_order',
			'status'        => BAP_Dashboard::all_statuses(),
			'customer'      => 0,
			'billing_email' => $user->user_email,
			'return'        => 'objects',
			'orderby'       => 'date',
			'order'         => 'DESC',
		)
	);
}
$all_orders = array_merge( $reg_orders, $guest_orders );
usort(
	$all_orders,
	static function ( $a, $b ) {
		$ta = $a->get_date_created() ? $a->get_date_created()->getTimestamp() : 0;
		$tb = $b->get_date_created() ? $b->get_date_created()->getTimestamp() : 0;
		return $tb <=> $ta;
	}
);
$all_orders = array_slice( $all_orders, 0, 25 );

$registered_ts = $user->user_registered ? strtotime( $user->user_registered . ' UTC' ) : 0;
$roles = (array) $user->roles;
?>

<div class="bap-guide">
	<?php echo bap_icon( 'info', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
	<span>پروفایل مشتری «<?php echo esc_html( $name ); ?>». اطلاعات صورتحساب و ارسال از فیلدهای استاندارد ووکامرس خوانده و ذخیره می‌شود. مجموع خرید فقط سفارش‌های پرداخت‌شده (در حال انجام و تکمیل‌شده) را شامل می‌شود.</span>
</div>

<div class="bap-grid cols-12">
	<!-- Profile info + orders -->
	<div class="bap-col-8 bap-stack">
		<div class="bap-stats" style="margin-bottom:0">
			<div class="bap-stat">
				<span class="bap-stat-icon tone-primary"><?php echo bap_icon( 'orders', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
				<div class="bap-stat-body">
					<div class="bap-stat-label">کل سفارش‌ها</div>
					<div class="bap-stat-value"><?php echo esc_html( bap_fa_digits( $totals['total'] ) ); ?></div>
					<div class="bap-stat-hint"><?php echo esc_html( bap_fa_digits( $totals['registered_orders'] ) ); ?> ثبت‌شده با حساب • <?php echo esc_html( bap_fa_digits( $totals['guest_orders'] ) ); ?> مهمان</div>
				</div>
			</div>
			<div class="bap-stat">
				<span class="bap-stat-icon tone-accent"><?php echo bap_icon( 'card', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
				<div class="bap-stat-body">
					<div class="bap-stat-label">مجموع خرید (پرداخت‌شده)</div>
					<div class="bap-stat-value"><?php echo wp_kses_post( bap_price( $totals['grand'] ) ); ?></div>
				</div>
			</div>
			<div class="bap-stat">
				<span class="bap-stat-icon tone-info"><?php echo bap_icon( 'user', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
				<div class="bap-stat-body">
					<div class="bap-stat-label">تاریخ عضویت</div>
					<div class="bap-stat-value" style="font-size:15px"><?php echo esc_html( bap_format_date( $registered_ts ) ); ?></div>
					<div class="bap-stat-hint">نقش: <?php echo esc_html( implode( '، ', array_map( static function ( $r ) { $role = get_role( $r ); return $role ? translate_user_role( $role->name ) : $r; }, $roles ) ) ); ?></div>
				</div>
			</div>
		</div>

		<div class="bap-card">
			<div class="bap-card-head">
				<div class="bap-card-title"><?php echo bap_icon( 'orders', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> سفارش‌های مشتری</div>
				<a class="bap-btn bap-btn-ghost bap-btn-sm" href="<?php echo esc_url( bap_url( 'orders', array( 's' => (string) $user_id ) ) ); ?>">مشاهده در فهرست سفارشات</a>
			</div>
			<div class="bap-card-body" style="padding:0">
				<?php if ( empty( $all_orders ) ) : ?>
					<div class="bap-empty" style="padding:22px">
						<div class="bap-empty-icon"><?php echo bap_icon( 'orders', 28 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
						<div class="bap-empty-title">این مشتری هنوز سفارشی ثبت نکرده است</div>
						<div class="bap-empty-text">سفارش‌های ثبت‌شده با این حساب یا ایمیل این مشتری در اینجا نمایش داده می‌شوند.</div>
					</div>
				<?php else : ?>
					<div class="bap-table-wrap">
						<table class="bap-table">
							<thead>
								<tr><th>شماره</th><th>تاریخ</th><th>مبلغ</th><th>وضعیت</th><th>نوع</th><th class="col-actions">عملیات</th></tr>
							</thead>
							<tbody>
								<?php foreach ( $all_orders as $order ) : ?>
									<?php $created = $order->get_date_created(); ?>
									<tr>
										<td><a class="row-title" href="<?php echo esc_url( bap_url( 'order', array( 'id' => $order->get_id() ) ) ); ?>">#<?php echo esc_html( bap_fa_digits( $order->get_order_number() ) ); ?></a></td>
										<td class="text-muted"><?php echo esc_html( bap_format_date( $created ? $created->getTimestamp() : 0, true ) ); ?></td>
										<td class="num"><?php echo wp_kses_post( bap_price( $order->get_total() ) ); ?></td>
										<td><span class="bap-badge tone-<?php echo esc_attr( bap_order_status_tone( $order->get_status() ) ); ?> is-dot"><?php echo esc_html( bap_order_status_label( $order->get_status() ) ); ?></span></td>
										<td class="text-muted"><?php echo $order->get_customer_id() ? 'با حساب کاربری' : 'مهمان'; ?></td>
										<td class="col-actions"><a class="bap-icon-action" href="<?php echo esc_url( bap_url( 'order', array( 'id' => $order->get_id() ) ) ); ?>" title="مشاهده سفارش"><?php echo bap_icon( 'eye', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></a></td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
				<?php endif; ?>
			</div>
		</div>

		<!-- Addresses -->
		<div class="bap-card">
			<div class="bap-card-head"><div class="bap-card-title"><?php echo bap_icon( 'truck', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> نشانی‌های ثبت‌شده</div></div>
			<div class="bap-card-body">
				<div class="bap-grid cols-12">
					<div class="bap-col-6">
						<h4 style="margin:0 0 8px;font-size:13px;color:var(--bap-primary)">نشانی صورتحساب</h4>
						<div style="font-size:13px;line-height:2">
							<?php echo esc_html( trim( $first . ' ' . $last ) ); ?><br>
							<?php if ( $company ) : ?><?php echo esc_html( $company ); ?><br><?php endif; ?>
							<?php echo esc_html( trim( $addr1 . ' ' . $addr2 ) ); ?><br>
							<?php echo esc_html( trim( $city . ' ' . $state . ' ' . $postcode ) ); ?><br>
							<?php echo esc_html( $country ); ?><br>
							<?php if ( $phone ) : ?><span dir="ltr"><?php echo esc_html( bap_fa_digits( $phone ) ); ?></span><?php endif; ?>
						</div>
					</div>
					<div class="bap-col-6">
						<h4 style="margin:0 0 8px;font-size:13px;color:var(--bap-primary)">نشانی ارسال</h4>
						<?php if ( $has_shipping ) : ?>
							<div style="font-size:13px;line-height:2">
								<?php echo esc_html( trim( $ship_first . ' ' . $ship_last ) ); ?><br>
								<?php echo esc_html( trim( $ship_addr1 . ' ' . $ship_addr2 ) ); ?><br>
								<?php echo esc_html( trim( $ship_city . ' ' . $ship_state . ' ' . $ship_post ) ); ?><br>
								<?php echo esc_html( $ship_country ); ?><br>
								<?php if ( $ship_phone ) : ?><span dir="ltr"><?php echo esc_html( bap_fa_digits( $ship_phone ) ); ?></span><?php endif; ?>
							</div>
						<?php else : ?>
							<div class="bap-help">نشانی ارسال جداگانه‌ای ثبت نشده است.</div>
						<?php endif; ?>
					</div>
				</div>
			</div>
		</div>
	</div>

	<!-- Edit form -->
	<div class="bap-col-4 bap-stack">
		<div class="bap-card">
			<div class="bap-card-head"><div class="bap-card-title"><?php echo bap_icon( 'edit', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> ویرایش اطلاعات مشتری</div></div>
			<div class="bap-card-body">
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="bap_action">
					<input type="hidden" name="do" value="customer_save">
					<input type="hidden" name="user_id" value="<?php echo esc_attr( $user_id ); ?>">
					<?php echo bap_nonce_field( 'bap_admin_post' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>

					<div class="bap-form-grid">
						<div class="bap-field span-6">
							<label class="bap-label" for="cv-first">نام</label>
							<input type="text" id="cv-first" name="first_name" class="bap-input" value="<?php echo esc_attr( $first ); ?>">
						</div>
						<div class="bap-field span-6">
							<label class="bap-label" for="cv-last">نام خانوادگی</label>
							<input type="text" id="cv-last" name="last_name" class="bap-input" value="<?php echo esc_attr( $last ); ?>">
						</div>
						<div class="bap-field">
							<label class="bap-label" for="cv-display">نام نمایشی</label>
							<input type="text" id="cv-display" name="display_name" class="bap-input" value="<?php echo esc_attr( $user->display_name ); ?>">
						</div>
						<div class="bap-field">
							<label class="bap-label" for="cv-email">ایمیل</label>
							<input type="email" id="cv-email" name="email" class="bap-input" dir="ltr" value="<?php echo esc_attr( $user->user_email ); ?>">
						</div>
						<div class="bap-field span-6">
							<label class="bap-label" for="cv-phone">موبایل
								<?php if ( get_user_meta( $user_id, '_bap_verified_mobile', true ) ) : ?>
									<span class="bap-badge tone-success" style="font-size:11px;margin-right:6px;">احرازشده با OTP</span>
								<?php endif; ?>
							</label>
							<input type="text" id="cv-phone" name="phone" class="bap-input" dir="ltr" inputmode="tel" value="<?php echo esc_attr( $phone ); ?>">
						</div>
						<div class="bap-field">
							<label class="bap-label" for="cv-notes">یادداشت داخلی مدیریت درباره مشتری</label>
							<textarea id="cv-notes" name="customer_internal_notes" class="bap-input" rows="2" placeholder="اطلاعات اعتباری، یادداشت تماس، تخفیف‌های ویژه..."><?php echo esc_textarea( (string) get_user_meta( $user_id, '_bap_customer_internal_notes', true ) ); ?></textarea>
						</div>
						<div class="bap-field span-6">
							<label class="bap-label" for="cv-company">شرکت</label>
							<input type="text" id="cv-company" name="company" class="bap-input" value="<?php echo esc_attr( $company ); ?>">
						</div>
						<div class="bap-field span-6">
							<label class="bap-label" for="cv-country">کشور</label>
							<input type="text" id="cv-country" name="country" class="bap-input" value="<?php echo esc_attr( $country ); ?>">
						</div>
						<div class="bap-field span-6">
							<label class="bap-label" for="cv-state">استان</label>
							<input type="text" id="cv-state" name="state" class="bap-input" value="<?php echo esc_attr( $state ); ?>">
						</div>
						<div class="bap-field span-6">
							<label class="bap-label" for="cv-city">شهر</label>
							<input type="text" id="cv-city" name="city" class="bap-input" value="<?php echo esc_attr( $city ); ?>">
						</div>
						<div class="bap-field span-6">
							<label class="bap-label" for="cv-postcode">کد پستی</label>
							<input type="text" id="cv-postcode" name="postcode" class="bap-input" dir="ltr" value="<?php echo esc_attr( $postcode ); ?>">
						</div>
						<div class="bap-field">
							<label class="bap-label" for="cv-addr1">نشانی (خط ۱)</label>
							<input type="text" id="cv-addr1" name="address_1" class="bap-input" value="<?php echo esc_attr( $addr1 ); ?>">
						</div>
						<div class="bap-field">
							<label class="bap-label" for="cv-addr2">نشانی (خط ۲)</label>
							<input type="text" id="cv-addr2" name="address_2" class="bap-input" value="<?php echo esc_attr( $addr2 ); ?>">
						</div>
					</div>
					<div class="bap-row" style="margin-top:14px">
						<button type="submit" class="bap-btn bap-btn-accent bap-btn-block"><?php echo bap_icon( 'check', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> ذخیره تغییرات</button>
					</div>
				</form>
				<hr style="border:0;border-top:1px dashed var(--bap-border);margin:14px 0">
				<a class="bap-btn bap-btn-danger bap-btn-sm bap-btn-block" href="<?php echo esc_url( bap_action_url( 'customer_delete', array( 'user' => $user_id ) ) ); ?>" data-bap-confirm="<?php echo esc_attr( sprintf( 'حساب کاربری «%s» حذف می‌شود. سفارش‌های ثبت‌شده حذف نمی‌شوند اما به‌عنوان مهمان باقی می‌مانند. ادامه می‌دهید؟', $name ) ); ?>" data-bap-danger><?php echo bap_icon( 'trash', 14 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> حذف حساب مشتری</a>
				<div class="bap-help" style="margin-top:8px">حساب‌های دارای دسترسی مدیریت از این بخش حذف نمی‌شوند. برای تغییر رمز عبور، کاربر باید از مسیر بازیابی رمز وردپرس استفاده کند.</div>
			</div>
		</div>
	</div>
</div>
