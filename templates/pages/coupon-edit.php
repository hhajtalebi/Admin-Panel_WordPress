<?php
/**
 * Coupon add/edit page.
 *
 * @package BagheriAdminPanel
 *
 * @var string $slug
 * @var array  $page
 * @var object $admin
 */

defined( 'ABSPATH' ) || exit;

// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- routing param.
$coupon_id = isset( $_GET['id'] ) ? absint( wp_unslash( $_GET['id'] ) ) : 0;
$coupon    = $coupon_id ? new WC_Coupon( $coupon_id ) : null;
$is_new    = ! $coupon || ! $coupon->get_id();

if ( ! $is_new && ! $coupon_id ) {
	$is_new = true;
}

$code        = $is_new ? '' : $coupon->get_code();
$description = $is_new ? '' : $coupon->get_description();
$discount_type = $is_new ? 'percent' : $coupon->get_discount_type();
$amount      = $is_new ? '' : $coupon->get_amount( 'edit' );
$status      = $is_new ? 'publish' : $coupon->get_status();
$expires     = ( ! $is_new && $coupon->get_date_expires() ) ? $coupon->get_date_expires()->date( 'Y-m-d' ) : '';
$usage_limit = $is_new ? '' : ( $coupon->get_usage_limit() ? $coupon->get_usage_limit() : '' );
$per_user    = $is_new ? '' : ( $coupon->get_usage_limit_per_user() ? $coupon->get_usage_limit_per_user() : '' );
$limit_items = $is_new ? '' : ( $coupon->get_limit_usage_to_x_items() ? $coupon->get_limit_usage_to_x_items() : '' );
$min_amount  = $is_new ? '' : $coupon->get_minimum_amount();
$max_amount  = $is_new ? '' : $coupon->get_maximum_amount();
$product_ids = $is_new ? array() : $coupon->get_product_ids();
$excluded_product_ids = $is_new ? array() : $coupon->get_excluded_product_ids();
$product_categories   = $is_new ? array() : $coupon->get_product_categories();
$excluded_categories  = $is_new ? array() : $coupon->get_excluded_product_categories();
$email_restrictions   = $is_new ? array() : $coupon->get_email_restrictions();
$individual_use       = $is_new ? false : $coupon->get_individual_use();
$exclude_sale_items   = $is_new ? false : $coupon->get_exclude_sale_items();
$free_shipping        = $is_new ? false : $coupon->get_free_shipping();

$all_cats = get_terms(
	array(
		'taxonomy'   => 'product_cat',
		'hide_empty' => false,
		'number'     => 500,
	)
);
$all_cats = is_wp_error( $all_cats ) ? array() : $all_cats;

$currency = html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' );
?>

<div class="bap-guide">
	<?php echo bap_icon( 'info', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
	<span><?php echo $is_new ? 'برای ساخت کوپن جدید، کد یکتا و مقدار تخفیف را وارد کنید. نوع «درصدی» مقدار ۱ تا ۱۰۰ می‌پذیرد؛ نوع‌های «مبلغ ثابت سبد» و «مبلغ ثابت محصول» مقدار پولی می‌گیرند.' : 'در حال ویرایش کوپن «' . esc_html( $code ) . '» — تاکنون ' . esc_html( bap_fa_digits( $coupon->get_usage_count() ) ) . ' بار استفاده شده است.'; ?></span>
</div>

<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="bap-coupon-form">
	<input type="hidden" name="action" value="bap_action">
	<input type="hidden" name="do" value="coupon_save">
	<input type="hidden" name="coupon_id" value="<?php echo esc_attr( $coupon_id ); ?>">
	<?php echo bap_nonce_field( 'bap_admin_post' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>

	<div class="bap-grid cols-12">
		<div class="bap-col-8 bap-stack">
			<div class="bap-form-section">
				<div class="bap-form-section-head"><span class="bap-form-section-title">اطلاعات تخفیف</span></div>
				<div class="bap-form-section-body">
					<div class="bap-form-grid">
						<div class="bap-field span-6">
							<label class="bap-label" for="code">کد کوپن <span class="req">*</span></label>
							<input type="text" id="code" name="code" class="bap-input" dir="ltr" value="<?php echo esc_attr( $code ); ?>" required placeholder="مثلاً NOWRUZ1404">
							<div class="bap-help">کد یکتا (حروف انگلیسی، عدد، خط تیره؛ حروف فارسی هم مجاز است). مشتری آن را در سبد خرید وارد می‌کند.</div>
						</div>
						<div class="bap-field span-3">
							<label class="bap-label" for="discount_type">نوع تخفیف</label>
							<select id="discount_type" name="discount_type" class="bap-select">
								<option value="percent" <?php selected( $discount_type, 'percent' ); ?>>درصدی</option>
								<option value="fixed_cart" <?php selected( $discount_type, 'fixed_cart' ); ?>>مبلغ ثابت روی کل سبد</option>
								<option value="fixed_product" <?php selected( $discount_type, 'fixed_product' ); ?>>مبلغ ثابت روی هر محصول</option>
							</select>
						</div>
						<div class="bap-field span-3">
							<label class="bap-label" for="amount">مقدار تخفیف <span class="req">*</span></label>
							<input type="text" id="amount" name="amount" class="bap-input" value="<?php echo esc_attr( $amount ); ?>" inputmode="decimal" required>
							<div class="bap-field-error" id="bap-amount-hint" style="color:var(--bap-text-3)">مقدار درصد از ۱۰۰</div>
						</div>
						<div class="bap-field">
							<label class="bap-label" for="description">توضیح (اختیاری)</label>
							<textarea id="description" name="description" class="bap-textarea" rows="2"><?php echo esc_textarea( $description ); ?></textarea>
						</div>
					</div>
				</div>
			</div>

			<div class="bap-form-section">
				<div class="bap-form-section-head"><span class="bap-form-section-title">محدودیت‌ها و شرایط استفاده</span></div>
				<div class="bap-form-section-body">
					<div class="bap-form-grid">
						<div class="bap-field span-3">
							<label class="bap-label" for="usage_limit">سقف کل استفاده</label>
							<input type="number" id="usage_limit" name="usage_limit" class="bap-input" min="0" step="1" value="<?php echo esc_attr( $usage_limit ); ?>" placeholder="خالی = نامحدود">
							<div class="bap-help">۰ یا خالی یعنی نامحدود.</div>
						</div>
						<div class="bap-field span-3">
							<label class="bap-label" for="usage_limit_per_user">سقف هر مشتری</label>
							<input type="number" id="usage_limit_per_user" name="usage_limit_per_user" class="bap-input" min="0" step="1" value="<?php echo esc_attr( $per_user ); ?>" placeholder="خالی = نامحدود">
						</div>
						<div class="bap-field span-3">
							<label class="bap-label" for="limit_usage_to_x_items">حداکثر تعداد محصول تخفیف‌دار</label>
							<input type="number" id="limit_usage_to_x_items" name="limit_usage_to_x_items" class="bap-input" min="0" step="1" value="<?php echo esc_attr( $limit_items ); ?>" placeholder="خالی = بدون محدودیت">
						</div>
						<div class="bap-field span-3">
							<label class="bap-label" for="date_expires">تاریخ انقضا</label>
							<input type="date" id="date_expires" name="date_expires" class="bap-input" value="<?php echo esc_attr( $expires ); ?>">
							<div class="bap-help">تا پایان روز انتخاب‌شده معتبر است.</div>
						</div>
						<div class="bap-field span-3">
							<label class="bap-label" for="minimum_amount">حداقل مبلغ خرید (<?php echo esc_html( $currency ); ?>)</label>
							<input type="text" id="minimum_amount" name="minimum_amount" class="bap-input" value="<?php echo esc_attr( $min_amount ); ?>" inputmode="decimal" placeholder="اختیاری">
						</div>
						<div class="bap-field span-3">
							<label class="bap-label" for="maximum_amount">حداکثر مبلغ خرید (<?php echo esc_html( $currency ); ?>)</label>
							<input type="text" id="maximum_amount" name="maximum_amount" class="bap-input" value="<?php echo esc_attr( $max_amount ); ?>" inputmode="decimal" placeholder="اختیاری">
						</div>
						<div class="bap-field span-6">
							<label class="bap-label" for="email_restrictions">محدود به ایمیل‌های خاص</label>
							<textarea id="email_restrictions" name="email_restrictions" class="bap-textarea" rows="2" dir="ltr" placeholder="user@example.com, user2@example.com"><?php echo esc_textarea( implode( ', ', (array) $email_restrictions ) ); ?></textarea>
							<div class="bap-help">با کاما جدا کنید. خالی = برای همه مشتریان.</div>
						</div>
					</div>
				</div>
			</div>

			<div class="bap-form-section">
				<div class="bap-form-section-head"><span class="bap-form-section-title">محصولات و دسته‌های شامل / مستثنی</span></div>
				<div class="bap-form-section-body">
					<div class="bap-form-grid">
						<div class="bap-field span-6">
							<label class="bap-label" for="product_ids">شناسه محصولات شامل تخفیف</label>
							<input type="text" id="product_ids" name="product_ids" class="bap-input" dir="ltr" value="<?php echo esc_attr( implode( ',', array_map( 'absint', (array) $product_ids ) ) ); ?>" placeholder="مثلاً 11, 14">
							<div class="bap-help">خالی = همه محصولات. شناسه‌ها را از فهرست محصولات بردارید.</div>
						</div>
						<div class="bap-field span-6">
							<label class="bap-label" for="excluded_product_ids">شناسه محصولات مستثنی</label>
							<input type="text" id="excluded_product_ids" name="excluded_product_ids" class="bap-input" dir="ltr" value="<?php echo esc_attr( implode( ',', array_map( 'absint', (array) $excluded_product_ids ) ) ); ?>" placeholder="مثلاً 17">
						</div>
						<div class="bap-field span-6">
							<label class="bap-label">دسته‌های شامل تخفیف</label>
							<div style="max-height:200px;overflow:auto;border:1px solid var(--bap-border);border-radius:9px;padding:8px;display:flex;flex-direction:column;gap:3px">
								<?php if ( empty( $all_cats ) ) : ?>
									<span class="bap-help">دسته‌بندی محصولی وجود ندارد.</span>
								<?php endif; ?>
								<?php foreach ( $all_cats as $term ) : ?>
									<label class="bap-check">
										<input type="checkbox" class="bap-coupon-cat" value="<?php echo esc_attr( $term->term_id ); ?>" <?php checked( in_array( (int) $term->term_id, array_map( 'intval', (array) $product_categories ), true ) ); ?>>
										<?php echo esc_html( $term->name ); ?>
									</label>
								<?php endforeach; ?>
							</div>
							<input type="hidden" name="product_categories" id="bap-coupon-cats-incl" value="<?php echo esc_attr( implode( ',', array_map( 'absint', (array) $product_categories ) ) ); ?>">
						</div>
						<div class="bap-field span-6">
							<label class="bap-label">دسته‌های مستثنی</label>
							<div style="max-height:200px;overflow:auto;border:1px solid var(--bap-border);border-radius:9px;padding:8px;display:flex;flex-direction:column;gap:3px">
								<?php foreach ( $all_cats as $term ) : ?>
									<label class="bap-check">
										<input type="checkbox" class="bap-coupon-cat-ex" value="<?php echo esc_attr( $term->term_id ); ?>" <?php checked( in_array( (int) $term->term_id, array_map( 'intval', (array) $excluded_categories ), true ) ); ?>>
										<?php echo esc_html( $term->name ); ?>
									</label>
								<?php endforeach; ?>
							</div>
							<input type="hidden" name="excluded_product_categories" id="bap-coupon-cats-excl" value="<?php echo esc_attr( implode( ',', array_map( 'absint', (array) $excluded_categories ) ) ); ?>">
						</div>
					</div>
				</div>
			</div>
		</div>

		<div class="bap-col-4 bap-stack">
			<div class="bap-form-section">
				<div class="bap-form-section-head"><span class="bap-form-section-title">انتشار و گزینه‌ها</span></div>
				<div class="bap-form-section-body">
					<div class="bap-field">
						<label class="bap-label" for="status">وضعیت کوپن</label>
						<select id="status" name="status" class="bap-select">
							<option value="publish" <?php selected( $status, 'publish' ); ?>>فعال</option>
							<option value="draft" <?php selected( $status, 'draft' ); ?>>غیرفعال (پیش‌نویس)</option>
						</select>
					</div>
					<div class="bap-field" style="margin-top:12px;display:flex;flex-direction:column;gap:8px">
						<label class="bap-check"><input type="checkbox" name="individual_use" value="1" <?php checked( $individual_use ); ?>> استفاده انفرادی (با کوپن‌های دیگر ترکیب نشود)</label>
						<label class="bap-check"><input type="checkbox" name="exclude_sale_items" value="1" <?php checked( $exclude_sale_items ); ?>> اعمال نشود روی محصولات فروش ویژه</label>
						<label class="bap-check"><input type="checkbox" name="free_shipping" value="1" <?php checked( $free_shipping ); ?>> ارسال رایگان همراه این کوپن</label>
					</div>
					<?php if ( ! $is_new ) : ?>
						<div class="bap-kv" style="margin-top:14px">
							<dt>تعداد استفاده</dt>
							<dd><?php echo esc_html( bap_fa_digits( $coupon->get_usage_count() ) ); ?></dd>
							<dt>شناسه</dt>
							<dd><?php echo esc_html( bap_fa_digits( $coupon_id ) ); ?></dd>
						</div>
					<?php endif; ?>
					<div style="margin-top:16px">
						<button type="submit" class="bap-btn bap-btn-accent bap-btn-block"><?php echo bap_icon( 'check', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> <?php echo $is_new ? 'ساخت کوپن' : 'ذخیره تغییرات'; ?></button>
					</div>
					<?php if ( ! $is_new ) : ?>
						<div style="margin-top:10px">
							<a class="bap-btn bap-btn-danger bap-btn-sm bap-btn-block" href="<?php echo esc_url( bap_action_url( 'coupon_delete', array( 'id' => $coupon_id ) ) ); ?>" data-bap-confirm="<?php echo esc_attr( sprintf( 'کوپن «%s» برای همیشه حذف می‌شود. ادامه می‌دهید؟', $code ) ); ?>" data-bap-danger><?php echo bap_icon( 'trash', 14 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> حذف کوپن</a>
						</div>
					<?php endif; ?>
				</div>
			</div>
			<div class="bap-card" style="padding:13px 15px">
				<div class="bap-help">
					<strong>راهنمای سریع:</strong> برای تخفیف ۱۰ درصدی روی همه خریدها، نوع «درصدی» و مقدار ۱۰ را وارد کنید. برای «۵۰ هزار تومان تخفیف با حداقل خرید ۵۰۰ هزار تومان»، نوع «مبلغ ثابت روی کل سبد»، مقدار 50000 و حداقل خرید 500000 را بگذارید.
				</div>
			</div>
		</div>
	</div>

	<div class="bap-form-actions">
		<button type="submit" class="bap-btn bap-btn-accent"><?php echo bap_icon( 'check', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> <?php echo $is_new ? 'ساخت کوپن' : 'ذخیره تغییرات'; ?></button>
		<a class="bap-btn bap-btn-outline" href="<?php echo esc_url( bap_url( 'coupons' ) ); ?>">انصراف</a>
	</div>
</form>

<script>
(function () {
  var incl = document.getElementById('bap-coupon-cats-incl');
  var excl = document.getElementById('bap-coupon-cats-excl');
  function sync(boxClass, input) {
    if (!input) { return; }
    var boxes = document.querySelectorAll('.' + boxClass);
    var upd = function () {
      input.value = Array.prototype.slice.call(boxes).filter(function (b) { return b.checked; }).map(function (b) { return b.value; }).join(',');
    };
    boxes.forEach(function (b) { b.addEventListener('change', upd); });
    upd();
  }
  sync('bap-coupon-cat', incl);
  sync('bap-coupon-cat-ex', excl);
})();
</script>
