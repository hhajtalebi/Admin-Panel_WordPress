<?php
/**
 * Settings page: store identity, commerce (tax/inventory/shipping), payment
 * gateways overview and plugin settings. Commerce and gateway changes require
 * explicit confirmation.
 *
 * @package BagheriAdminPanel
 *
 * @var string $slug
 * @var array  $page
 * @var object $admin
 */

defined( 'ABSPATH' ) || exit;

// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- tab switch only.
$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'store';
if ( ! in_array( $tab, array( 'store', 'commerce', 'payments', 'sms', 'panel' ), true ) ) {
	$tab = 'store';
}

$s        = bap_settings();
$settings = $s;

$store_name     = (string) get_option( 'woocommerce_store_name', get_bloginfo( 'name' ) );
$store_address  = (string) get_option( 'woocommerce_store_address', '' );
$store_address2 = (string) get_option( 'woocommerce_store_address_2', '' );
$store_city     = (string) get_option( 'woocommerce_store_city', '' );
$store_postcode = (string) get_option( 'woocommerce_store_postcode', '' );
$store_phone    = (string) get_option( 'woocommerce_store_phone', '' );
$store_email    = (string) get_option( 'woocommerce_store_email', get_option( 'admin_email' ) );
$currency       = (string) get_option( 'woocommerce_currency', 'IRR' );
$currency_pos   = (string) get_option( 'woocommerce_currency_pos', 'right_space' );
$decimals       = (int) get_option( 'woocommerce_price_num_decimals', 0 );
$currencies     = function_exists( 'get_woocommerce_currencies' ) ? get_woocommerce_currencies() : array( $currency => $currency );

$gateways = BAP_Module_Settings::gateway_rows();
$enabled_gateways = 0;
foreach ( $gateways as $gw ) {
	if ( $gw['enabled'] ) {
		$enabled_gateways++;
	}
}

$wc_active = bap_wc_active();
if ( ! $wc_active && in_array( $tab, array( 'store', 'commerce', 'payments', 'sms' ), true ) ) {
	$tab = 'panel';
}

$tab_urls = array(
	'store'    => bap_url( 'settings' ),
	'commerce' => bap_url( 'settings', array( 'tab' => 'commerce' ) ),
	'payments' => bap_url( 'settings', array( 'tab' => 'payments' ) ),
	'sms'      => bap_url( 'settings', array( 'tab' => 'sms' ) ),
	'panel'    => bap_url( 'settings', array( 'tab' => 'panel' ) ),
);

$tax_based_on_options = array(
	'base'     => 'نشانی فروشگاه',
	'billing'  => 'نشانی صورتحساب مشتری',
	'shipping' => 'نشانی ارسال مشتری',
);
?>

<div class="bap-guide">
	<?php echo bap_icon( 'info', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
	<span>این صفحه همان تنظیمات ووکامرس و وردپرس را ویرایش می‌کند (همان گزینه‌هایی که در پیشخوان ووکامرس دیده می‌شوند). تغییرات مالیاتی، انبار و درگاه‌های پرداخت حساس هستند و فقط با علامت‌زدن کادر تأیید ذخیره می‌شوند؛ همه تغییرات در گزارش فعالیت ثبت می‌گردد.</span>
</div>

<?php if ( ! $wc_active ) : ?>
	<div class="bap-alert tone-warning" style="margin-bottom:14px">
		<?php echo bap_icon( 'warning', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		<div class="bap-alert-text">ووکامرس نصب یا فعال نیست؛ تنظیمات فروشگاه، مالیات/انبار/ارسال و درگاه‌های پرداخت در دسترس نیستند. فقط تنظیمات خود پنل قابل ویرایش است.</div>
	</div>
<?php endif; ?>
<div class="bap-tabs">
	<?php if ( $wc_active ) : ?>
		<a class="bap-tab<?php echo 'store' === $tab ? ' is-active' : ''; ?>" href="<?php echo esc_url( $tab_urls['store'] ); ?>"><?php echo bap_icon( 'shop', 15 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> فروشگاه و واحد پول</a>
		<a class="bap-tab<?php echo 'commerce' === $tab ? ' is-active' : ''; ?>" href="<?php echo esc_url( $tab_urls['commerce'] ); ?>"><?php echo bap_icon( 'card', 15 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> مالیات، انبار و ارسال</a>
		<a class="bap-tab<?php echo 'payments' === $tab ? ' is-active' : ''; ?>" href="<?php echo esc_url( $tab_urls['payments'] ); ?>"><?php echo bap_icon( 'card', 15 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> درگاه‌های پرداخت <span class="bap-badge tone-neutral" style="margin-inline-start:4px"><?php echo esc_html( bap_fa_digits( $enabled_gateways ) ); ?>/<?php echo esc_html( bap_fa_digits( count( $gateways ) ) ); ?></span></a>
		<?php if ( current_user_can( 'manage_options' ) && is_super_admin() ) : ?>
		<a class="bap-tab<?php echo 'sms' === $tab ? ' is-active' : ''; ?>" href="<?php echo esc_url( $tab_urls['sms'] ); ?>"><?php echo bap_icon( 'bell', 15 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> پیامک SMS.ir</a>
		<?php endif; ?>
	<?php endif; ?>
	<a class="bap-tab<?php echo 'panel' === $tab ? ' is-active' : ''; ?>" href="<?php echo esc_url( $tab_urls['panel'] ); ?>"><?php echo bap_icon( 'settings', 15 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> تنظیمات پنل</a>
</div>

<?php if ( 'store' === $tab ) : ?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="bap-settings-form">
		<input type="hidden" name="action" value="bap_action">
		<input type="hidden" name="do" value="settings_save_store">
		<?php echo bap_nonce_field( 'bap_admin_post' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>

		<div class="bap-grid cols-12">
			<div class="bap-col-8 bap-stack">
				<div class="bap-form-section">
					<div class="bap-form-section-head"><span class="bap-form-section-title">اطلاعات فروشگاه</span></div>
					<div class="bap-form-section-body">
						<div class="bap-form-grid">
							<div class="bap-field span-12">
								<label class="bap-label" for="store_name">نام فروشگاه</label>
								<input type="text" id="store_name" name="store_name" class="bap-input" value="<?php echo esc_attr( $store_name ); ?>">
							</div>
							<div class="bap-field span-12">
								<label class="bap-label" for="store_address">نشانی</label>
								<input type="text" id="store_address" name="store_address" class="bap-input" value="<?php echo esc_attr( $store_address ); ?>" placeholder="خیابان، کوچه، پلاک">
							</div>
							<div class="bap-field span-6">
								<label class="bap-label" for="store_address_2">تکمیل نشانی</label>
								<input type="text" id="store_address_2" name="store_address_2" class="bap-input" value="<?php echo esc_attr( $store_address2 ); ?>" placeholder="واحد، طبقه">
							</div>
							<div class="bap-field span-6">
								<label class="bap-label" for="store_city">شهر</label>
								<input type="text" id="store_city" name="store_city" class="bap-input" value="<?php echo esc_attr( $store_city ); ?>">
							</div>
							<div class="bap-field span-6">
								<label class="bap-label" for="store_postcode">کد پستی</label>
								<input type="text" id="store_postcode" name="store_postcode" class="bap-input" dir="ltr" value="<?php echo esc_attr( $store_postcode ); ?>">
							</div>
							<div class="bap-field span-6">
								<label class="bap-label" for="store_phone">تلفن فروشگاه</label>
								<input type="text" id="store_phone" name="store_phone" class="bap-input" dir="ltr" value="<?php echo esc_attr( $store_phone ); ?>">
							</div>
							<div class="bap-field span-12">
								<label class="bap-label" for="store_email">ایمیل فروشگاه</label>
								<input type="email" id="store_email" name="store_email" class="bap-input" dir="ltr" value="<?php echo esc_attr( $store_email ); ?>">
								<div class="bap-help">ایمیل‌های ووکامرس (سفارش جدید و…) به این نشانی ارسال می‌شوند.</div>
							</div>
							<div class="bap-field span-12">
								<label class="bap-check">
									<input type="checkbox" name="sync_site_title" value="1">
									<span>عنوان سایت وردپرس هم با نام فروشگاه هم‌سان شود</span>
								</label>
							</div>
						</div>
					</div>
				</div>
			</div>

			<div class="bap-col-4 bap-stack">
				<div class="bap-form-section">
					<div class="bap-form-section-head"><span class="bap-form-section-title">واحد پول و نمایش قیمت</span></div>
					<div class="bap-form-section-body">
						<div class="bap-field">
							<label class="bap-label" for="currency">واحد پول</label>
							<select id="currency" name="currency" class="bap-select">
								<?php foreach ( $currencies as $cc => $cname ) : ?>
									<option value="<?php echo esc_attr( $cc ); ?>" <?php selected( $currency, $cc ); ?>><?php echo esc_html( $cname . ' (' . $cc . ')' ); ?></option>
								<?php endforeach; ?>
							</select>
						</div>
						<div class="bap-field" style="margin-top:10px">
							<label class="bap-label" for="currency_pos">جای نماد پول</label>
							<select id="currency_pos" name="currency_pos" class="bap-select">
								<option value="right_space" <?php selected( $currency_pos, 'right_space' ); ?>>راست با فاصله (مثلاً ۱۲۰٬۰۰۰ تومان)</option>
								<option value="right" <?php selected( $currency_pos, 'right' ); ?>>راست بدون فاصله</option>
								<option value="left_space" <?php selected( $currency_pos, 'left_space' ); ?>>چپ با فاصله</option>
								<option value="left" <?php selected( $currency_pos, 'left' ); ?>>چپ بدون فاصله</option>
							</select>
						</div>
						<div class="bap-field" style="margin-top:10px">
							<label class="bap-label" for="price_decimals">تعداد اعشار قیمت</label>
							<select id="price_decimals" name="price_decimals" class="bap-select">
								<?php for ( $d = 0; $d <= 2; $d++ ) : ?>
									<option value="<?php echo esc_attr( $d ); ?>" <?php selected( $decimals, $d ); ?>><?php echo esc_html( bap_fa_digits( $d ) ); ?> رقم اعشار</option>
								<?php endfor; ?>
							</select>
							<div class="bap-help">برای تومان/ریال معمولاً صفر اعشار مناسب است.</div>
						</div>
						<div style="margin-top:14px">
							<button type="submit" class="bap-btn bap-btn-accent bap-btn-block"><?php echo bap_icon( 'check', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> ذخیره تنظیمات فروشگاه</button>
						</div>
					</div>
				</div>

				<div class="bap-form-section">
					<div class="bap-form-section-head"><span class="bap-form-section-title">نمونه نمایش قیمت</span></div>
					<div class="bap-form-section-body">
						<div class="bap-kv">
							<dt>قیمت محصول</dt>
							<dd><?php echo esc_html( bap_price( 1250000 ) ); ?></dd>
							<dt>واحد پول فعلی</dt>
							<dd><?php echo esc_html( isset( $currencies[ $currency ] ) ? $currencies[ $currency ] : $currency ); ?></dd>
							<dt>موقعیت ووکامرس</dt>
							<dd><span class="bap-badge tone-neutral"><?php echo esc_html( $currency_pos ); ?></span></dd>
						</div>
					</div>
				</div>
			</div>
		</div>
	</form>

<?php elseif ( 'commerce' === $tab ) : ?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="bap-settings-form">
		<input type="hidden" name="action" value="bap_action">
		<input type="hidden" name="do" value="settings_save_commerce">
		<?php echo bap_nonce_field( 'bap_admin_post' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>

		<div class="bap-grid cols-12">
			<div class="bap-col-6 bap-stack">
				<div class="bap-form-section">
					<div class="bap-form-section-head"><span class="bap-form-section-title">مالیات</span></div>
					<div class="bap-form-section-body">
						<label class="bap-switch" style="margin-bottom:12px">
							<input type="checkbox" name="calc_taxes" value="1" <?php checked( get_option( 'woocommerce_calc_taxes' ), 'yes' ); ?>>
							<span class="bap-switch-track"></span>
							<span>محاسبه مالیات فعال باشد</span>
						</label>
						<label class="bap-switch" style="margin-bottom:12px">
							<input type="checkbox" name="prices_include_tax" value="1" <?php checked( get_option( 'woocommerce_prices_include_tax' ), 'yes' ); ?>>
							<span class="bap-switch-track"></span>
							<span>قیمت‌های درج‌شده شامل مالیات هستند</span>
						</label>
						<div class="bap-form-grid">
							<div class="bap-field span-12">
								<label class="bap-label" for="tax_based_on">مبنای محاسبه مالیات</label>
								<select id="tax_based_on" name="tax_based_on" class="bap-select">
									<?php foreach ( $tax_based_on_options as $tk => $tl ) : ?>
										<option value="<?php echo esc_attr( $tk ); ?>" <?php selected( get_option( 'woocommerce_tax_based_on', 'base' ), $tk ); ?>><?php echo esc_html( $tl ); ?></option>
									<?php endforeach; ?>
								</select>
							</div>
							<div class="bap-field span-6">
								<label class="bap-label" for="tax_display_shop">نمایش در فروشگاه</label>
								<select id="tax_display_shop" name="tax_display_shop" class="bap-select">
									<option value="excl" <?php selected( get_option( 'woocommerce_tax_display_shop', 'excl' ), 'excl' ); ?>>بدون مالیات</option>
									<option value="incl" <?php selected( get_option( 'woocommerce_tax_display_shop', 'excl' ), 'incl' ); ?>>شامل مالیات</option>
								</select>
							</div>
							<div class="bap-field span-6">
								<label class="bap-label" for="tax_display_cart">نمایش در سبد خرید</label>
								<select id="tax_display_cart" name="tax_display_cart" class="bap-select">
									<option value="excl" <?php selected( get_option( 'woocommerce_tax_display_cart', 'excl' ), 'excl' ); ?>>بدون مالیات</option>
									<option value="incl" <?php selected( get_option( 'woocommerce_tax_display_cart', 'excl' ), 'incl' ); ?>>شامل مالیات</option>
								</select>
							</div>
						</div>
					</div>
				</div>
				<div class="bap-form-section">
					<div class="bap-form-section-head"><span class="bap-form-section-title">انبار</span></div>
					<div class="bap-form-section-body">
						<label class="bap-switch" style="margin-bottom:12px">
							<input type="checkbox" name="manage_stock" value="1" <?php checked( get_option( 'woocommerce_manage_stock' ), 'yes' ); ?>>
							<span class="bap-switch-track"></span>
							<span>مدیریت موجودی کالا فعال باشد</span>
						</label>
						<div class="bap-form-grid">
							<div class="bap-field span-6">
								<label class="bap-label" for="hold_stock_minutes">نگه‌داشتن موجودی (دقیقه)</label>
								<input type="number" id="hold_stock_minutes" name="hold_stock_minutes" class="bap-input" dir="ltr" min="0" value="<?php echo esc_attr( (string) get_option( 'woocommerce_hold_stock_minutes', 60 ) ); ?>">
								<div class="bap-help">مدت رزرو موجودی برای سفارش‌های در انتظار پرداخت.</div>
							</div>
							<div class="bap-field span-6">
								<label class="bap-label" for="stock_format">نمایش موجودی به مشتری</label>
								<select id="stock_format" name="stock_format" class="bap-select">
									<option value="" <?php selected( get_option( 'woocommerce_stock_format', '' ), '' ); ?>>همیشه تعداد</option>
									<option value="low_amount" <?php selected( get_option( 'woocommerce_stock_format', '' ), 'low_amount' ); ?>>فقط وقتی موجودی کم است</option>
									<option value="no_amount" <?php selected( get_option( 'woocommerce_stock_format', '' ), 'no_amount' ); ?>>هرگز تعداد</option>
								</select>
							</div>
						</div>
						<label class="bap-switch" style="margin:12px 0">
							<input type="checkbox" name="notify_low_stock" value="1" <?php checked( get_option( 'woocommerce_notify_low_stock' ), 'yes' ); ?>>
							<span class="bap-switch-track"></span>
							<span>اعلان موجودی کم</span>
						</label>
						<div class="bap-form-grid">
							<div class="bap-field span-6">
								<label class="bap-label" for="notify_low_stock_amount">آستانه موجودی کم</label>
								<input type="number" id="notify_low_stock_amount" name="notify_low_stock_amount" class="bap-input" dir="ltr" min="0" value="<?php echo esc_attr( (string) get_option( 'woocommerce_notify_low_stock_amount', 2 ) ); ?>">
							</div>
							<div class="bap-field span-6">
								<label class="bap-label" for="notify_no_stock_amount">آستانه ناموجودی</label>
								<input type="number" id="notify_no_stock_amount" name="notify_no_stock_amount" class="bap-input" dir="ltr" min="0" value="<?php echo esc_attr( (string) get_option( 'woocommerce_notify_no_stock_amount', 0 ) ); ?>">
							</div>
						</div>
						<label class="bap-switch" style="margin-top:12px">
							<input type="checkbox" name="notify_no_stock" value="1" <?php checked( get_option( 'woocommerce_notify_no_stock' ), 'yes' ); ?>>
							<span class="bap-switch-track"></span>
							<span>اعلان ناموجود شدن کالا</span>
						</label>
					</div>
				</div>
			</div>

			<div class="bap-col-6 bap-stack">
				<div class="bap-form-section">
					<div class="bap-form-section-head"><span class="bap-form-section-title">ارسال</span></div>
					<div class="bap-form-section-body">
						<label class="bap-switch" style="margin-bottom:12px">
							<input type="checkbox" name="enable_shipping_calc" value="1" <?php checked( get_option( 'woocommerce_enable_shipping_calc' ), 'yes' ); ?>>
							<span class="bap-switch-track"></span>
							<span>نمایش محاسبه‌گر هزینه ارسال در سبد خرید</span>
						</label>
						<label class="bap-switch" style="margin-bottom:12px">
							<input type="checkbox" name="shipping_cost_requires_address" value="1" <?php checked( get_option( 'woocommerce_shipping_cost_requires_address' ), 'yes' ); ?>>
							<span class="bap-switch-track"></span>
							<span>محاسبه هزینه ارسال نیازمند وارد کردن نشانی باشد</span>
						</label>
						<div class="bap-form-grid">
							<div class="bap-field span-12">
								<label class="bap-label" for="ship_to_countries">موارد ارسال</label>
								<select id="ship_to_countries" name="ship_to_countries" class="bap-select">
									<option value="" <?php selected( get_option( 'woocommerce_ship_to_countries', '' ), '' ); ?>>ارسال به همه کشورهایی که فروشگاه به آن‌ها می‌فروشد</option>
									<option value="specific" <?php selected( get_option( 'woocommerce_ship_to_countries', '' ), 'specific' ); ?>>ارسال به کشورهای مشخص</option>
									<option value="disabled" <?php selected( get_option( 'woocommerce_ship_to_countries', '' ), 'disabled' ); ?>>غیرفعال (فقط تحویل حضوری)</option>
								</select>
							</div>
							<div class="bap-field span-12">
								<label class="bap-label" for="default_country">کشور/استان پیش‌فرض فروشگاه</label>
								<input type="text" id="default_country" name="default_country" class="bap-input" dir="ltr" value="<?php echo esc_attr( (string) get_option( 'woocommerce_default_country', '' ) ); ?>" placeholder="IR:THR">
								<div class="bap-help">قالب: کد کشور:کد استان (مثلاً IR:THR برای تهران). فهرست کامل در تنظیمات ووکامرس موجود است.</div>
							</div>
							<div class="bap-field span-12">
								<label class="bap-label" for="default_customer_address">مبنای تشخیص نشانی مشتری</label>
								<select id="default_customer_address" name="default_customer_address" class="bap-select">
									<option value="base" <?php selected( get_option( 'woocommerce_default_customer_address', 'base' ), 'base' ); ?>>نشانی فروشگاه</option>
									<option value="geolocation" <?php selected( get_option( 'woocommerce_default_customer_address', 'base' ), 'geolocation' ); ?>>موقعیت جغرافیایی</option>
								</select>
							</div>
						</div>
						<div class="bap-help" style="margin-top:10px">روش‌های ارسال (هزینه‌ها و مناطق) در بخش «ووکامرس ← تنظیمات ← ارسال» مدیریت می‌شوند: <a href="<?php echo esc_url( admin_url( 'admin.php?page=wc-settings&tab=shipping' ) ); ?>">باز کردن تنظیمات ارسال ووکامرس</a></div>
					</div>
				</div>

				<div class="bap-form-section" style="border-color:var(--bap-warning,#f59e0b)">
					<div class="bap-form-section-head" style="background:#fff8ec"><span class="bap-form-section-title"><?php echo bap_icon( 'warning', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> تأیید تغییرات حساس</span></div>
					<div class="bap-form-section-body">
						<div class="bap-alert tone-warning" style="margin-bottom:12px">
							<div class="bap-alert-text">تغییر تنظیمات مالیات، انبار و ارسال روی قیمت‌های نمایش‌داده‌شده به مشتری و محاسبه سفارش‌های جدید اثر مستقیم دارد. لطفاً پیش از ذخیره، مقادیر را بازبینی کنید.</div>
						</div>
						<label class="bap-check">
							<input type="checkbox" name="confirm_sensitive" value="1">
							<span>از اثر تغییرات مالی/مالیاتی آگاهم و ذخیره آن را تأیید می‌کنم.</span>
						</label>
						<div style="margin-top:14px">
							<button type="submit" class="bap-btn bap-btn-accent"><?php echo bap_icon( 'check', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> ذخیره تنظیمات مالی/انبار/ارسال</button>
						</div>
					</div>
				</div>
			</div>
		</div>
	</form>

<?php elseif ( 'payments' === $tab ) : ?>
	<?php if ( current_user_can( 'manage_woocommerce' ) || current_user_can( 'manage_options' ) ) : ?>
		<?php $card_settings = (array) get_option( 'woocommerce_bap_card_transfer_settings', array() ); ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="bap-card" style="margin-bottom:16px">
			<input type="hidden" name="action" value="bap_action"><input type="hidden" name="do" value="settings_card_transfer">
			<?php echo bap_nonce_field( 'bap_admin_post' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<div class="bap-card-head"><div class="bap-card-title">تنظیمات کارت‌به‌کارت باقری</div></div>
			<div class="bap-card-body"><div class="bap-form-grid">
				<div class="bap-field span-6"><label class="bap-label" for="bap-card-number">شماره کارت مقصد</label><input class="bap-input" id="bap-card-number" name="card_number" dir="ltr" inputmode="numeric" value="<?php echo esc_attr( $card_settings['card_number'] ?? '' ); ?>" placeholder="۱۶ رقم کارت مقصد"></div>
				<div class="bap-field span-6"><label class="bap-label" for="bap-card-holder">نام صاحب کارت</label><input class="bap-input" id="bap-card-holder" name="card_holder" value="<?php echo esc_attr( $card_settings['card_holder'] ?? '' ); ?>"></div>
				<div class="bap-field span-6"><label class="bap-label" for="bap-card-bank">نام بانک</label><input class="bap-input" id="bap-card-bank" name="bank_name" value="<?php echo esc_attr( $card_settings['bank_name'] ?? '' ); ?>"></div>
				<div class="bap-field span-6"><label class="bap-label" for="bap-card-title">عنوان روش پرداخت</label><input class="bap-input" id="bap-card-title" name="title" value="<?php echo esc_attr( $card_settings['title'] ?? 'کارت‌به‌کارت' ); ?>"></div>
				<div class="bap-field"><label class="bap-label" for="bap-card-description">توضیح تسویه‌حساب</label><textarea class="bap-textarea" id="bap-card-description" name="description" rows="2"><?php echo esc_textarea( $card_settings['description'] ?? 'پس از ثبت سفارش، اطلاعات کارت مقصد نمایش داده می‌شود. پرداخت پس از بررسی مدیر تأیید خواهد شد.' ); ?></textarea></div>
				<div class="bap-field"><label class="bap-label" for="bap-card-instructions">راهنمای پس از ثبت سفارش</label><textarea class="bap-textarea" id="bap-card-instructions" name="instructions" rows="3"><?php echo esc_textarea( $card_settings['instructions'] ?? 'مبلغ را واریز و کد پیگیری را در فرم سفارش ثبت کنید. پرداخت پس از بررسی مدیر تأیید می‌شود.' ); ?></textarea></div>
			</div><p class="bap-help">کارت مقصد را وارد کنید؛ هرگز رمز یا CVV2 را وارد نکنید. این روش فقط در تسویه‌حساب کلاسیک کار می‌کند و پرداخت به بررسی دستی نیاز دارد.</p>
			<label class="bap-check"><input type="checkbox" name="enabled" value="1" <?php checked( $card_settings['enabled'] ?? 'no', 'yes' ); ?>> فعال‌سازی کارت‌به‌کارت</label>
			<label class="bap-check"><input type="checkbox" name="confirm_sensitive" value="1" required> تغییر اطلاعات پرداخت را تأیید می‌کنم.</label>
			<button class="bap-btn bap-btn-accent" type="submit" style="margin-top:10px">ذخیره تنظیمات کارت‌به‌کارت</button></div>
		</form>
	<?php endif; ?>
	<div class="bap-alert tone-info" style="margin-bottom:14px">
		<?php echo bap_icon( 'info', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		<div class="bap-alert-text">کارت‌به‌کارت در فرم بالا تنظیم می‌شود. تنظیمات درگاه‌های افزونه‌های دیگر در صفحه اختصاصی همان درگاه است؛ نمایش در این جدول به‌معنای اتصال یا تأیید تراکنش نیست.</div>
	</div>

	<div class="bap-card">
		<div class="bap-card-head"><div class="bap-card-title"><?php echo bap_icon( 'card', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> درگاه‌های پرداخت ووکامرس</div></div>
		<div class="bap-table-wrap">
			<table class="bap-table">
				<thead>
					<tr>
						<th>درگاه</th>
						<th>وضعیت</th>
						<th>اتصال / پیکربندی</th>
						<th>توضیح</th>
						<th style="width:180px">عملیات</th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $gateways ) ) : ?>
						<tr><td colspan="5"><div class="bap-empty"><div class="bap-empty-title">درگاه پرداختی ثبت نشده است</div><div class="bap-empty-text">ووکامرس هیچ درگاه پرداختی برنگرداند.</div></div></td></tr>
					<?php endif; ?>
					<?php foreach ( $gateways as $gw ) : ?>
						<?php
						$toggle_url = bap_action_url(
							'settings_toggle_gateway',
							array(
								'gateway' => $gw['id'],
								'enable'  => $gw['enabled'] ? '0' : '1',
								'confirm' => '1',
							)
						);
						?>
						<tr>
							<td>
								<div class="bap-row" style="gap:8px">
									<?php if ( $gw['icon'] ) : ?>
										<span style="width:34px;height:22px;display:inline-flex;align-items:center;justify-content:center;border:1px solid var(--bap-border);border-radius:4px;overflow:hidden;background:#fff"><?php echo wp_kses_post( $gw['icon'] ); ?></span>
									<?php endif; ?>
									<strong><?php echo esc_html( $gw['title'] ); ?></strong>
								</div>
							</td>
							<td>
								<?php if ( $gw['enabled'] ) : ?>
									<span class="bap-badge tone-success is-dot">فعال</span>
								<?php else : ?>
									<span class="bap-badge tone-neutral is-dot">غیرفعال</span>
								<?php endif; ?>
							</td>
							<td>
								<?php if ( $gw['needs_setup'] ) : ?>
									<span class="bap-badge tone-warning">نیازمند تکمیل تنظیمات</span>
								<?php elseif ( $gw['enabled'] ) : ?>
									<span class="bap-badge tone-success">آماده اتصال</span>
								<?php else : ?>
									<span class="bap-badge tone-neutral">تنظیم‌شده</span>
								<?php endif; ?>
							</td>
							<td><span class="bap-help"><?php echo esc_html( wp_strip_all_tags( (string) $gw['description'] ) ); ?></span></td>
							<td>
								<div class="bap-row">
									<a class="bap-btn bap-btn-outline bap-btn-sm" href="<?php echo esc_url( $gw['settings_url'] ); ?>">تنظیمات درگاه</a>
									<a class="bap-btn bap-btn-ghost bap-btn-sm" href="<?php echo esc_url( $toggle_url ); ?>" data-bap-confirm="<?php echo esc_attr( sprintf( 'وضعیت درگاه «%s» تغییر می‌کند (%s). این تغییر روی پرداخت مشتریان اثر مستقیم دارد. ادامه می‌دهید؟', $gw['title'], $gw['enabled'] ? 'غیرفعال شود' : 'فعال شود' ) ); ?>" data-bap-danger><?php echo $gw['enabled'] ? 'غیرفعال کن' : 'فعال کن'; ?></a>
								</div>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	</div>

<?php elseif ( 'sms' === $tab ) : ?>
	<?php if ( ! current_user_can( 'manage_options' ) || ! is_super_admin() ) : ?>
		<div class="bap-alert tone-warning">تنظیمات پیامک فقط برای مدیر کل سایت در دسترس است.</div>
	<?php else : ?>
		<?php $sms_settings = (array) get_option( 'woocommerce_bap_smsir_settings', array() ); $sms_events = array( 'customer_new' => 'ثبت سفارش مشتری', 'customer_status' => 'تغییر وضعیت سفارش مشتری', 'customer_completed' => 'سفارش تکمیل‌شده مشتری', 'customer_cancelled' => 'سفارش لغوشده مشتری', 'admin_new' => 'سفارش جدید مدیر', 'customer_shipment' => 'ثبت یا تغییر رهگیری مرسوله مشتری', 'customer_otp' => 'کد یک‌بارمصرف ورود و ثبت‌نام مشتری (OTP)' ); ?>
		<div class="bap-form-section" style="margin-bottom:16px">
			<div class="bap-form-section-head"><span class="bap-form-section-title">بررسی محلی تنظیمات ذخیره‌شده</span></div>
			<div class="bap-form-section-body">
				<p>ارسال: <strong><?php echo ( isset( $sms_settings['enabled'] ) && 'yes' === $sms_settings['enabled'] ) ? 'فعال' : 'غیرفعال'; ?></strong> · کلید: <strong><?php echo empty( $sms_settings['api_key'] ) ? 'ثبت نشده' : 'ثبت شده'; ?></strong></p>
				<ul>
				<?php foreach ( $sms_events as $event => $event_label ) :
					$template = isset( $sms_settings[ $event ] ) && is_scalar( $sms_settings[ $event ] ) ? (string) $sms_settings[ $event ] : '';
					$valid = '' !== $template && ctype_digit( $template ) && (int) $template > 0 && (float) $template <= 2147483647;
					$event_state = '' === $template ? 'تنظیم نشده' : ( $valid ? 'شناسه ثبت شده' : 'شناسه نامعتبر' );
					if ( 'admin_new' === $event && $valid && empty( $sms_settings['admin_mobile'] ) ) { $event_state = 'شماره مدیر ثبت نشده'; }
					?>
					<li><?php echo esc_html( $event_label . ': ' . $event_state ); ?></li>
				<?php endforeach; ?>
				</ul>
				<p class="bap-help">این بررسی فقط مقادیر ذخیره‌شده را می‌خواند؛ اتصال، اعتبار کلید، تأیید قالب، اعتبار حساب، کارکرد زمان‌بند یا تحویل را آزمایش نمی‌کند و هیچ پیامکی نمی‌فرستد. ورود پیامکی کاربران در این افزونه پیاده‌سازی نشده است.</p>
			</div>
		</div>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-bottom:16px" id="bap-sms-check-form">
			<input type="hidden" name="action" value="bap_action"><input type="hidden" name="do" value="settings_check_smsir">
			<?php echo bap_nonce_field( 'bap_admin_post' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<button type="submit" class="bap-btn">بررسی اتصال با کلید ذخیره‌شده</button>
			<span class="bap-help">فقط با فشار دکمه، اعتبار کلید از طریق درخواست موجودی حساب بررسی می‌شود؛ پیامک ارسال نمی‌شود. تغییرات ذخیره‌نشده فرم استفاده نمی‌شوند.</span>
		</form>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="bap-sms-settings-form" autocomplete="off">
			<input type="hidden" name="action" value="bap_action"><input type="hidden" name="do" value="settings_save_smsir"><?php echo bap_nonce_field( 'bap_admin_post' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<div class="bap-grid cols-12"><div class="bap-col-6 bap-stack">
				<div class="bap-form-section"><div class="bap-form-section-head"><span class="bap-form-section-title">اتصال امن به SMS.ir</span></div><div class="bap-form-section-body">
					<label class="bap-switch"><input type="checkbox" name="sms_enabled" value="1" <?php checked( isset( $sms_settings['enabled'] ) && 'yes' === $sms_settings['enabled'] ); ?>><span class="bap-switch-track"></span><span>ارسال پیامک‌های سفارش فعال باشد</span></label>
					<div class="bap-field" style="margin-top:14px"><label class="bap-label" for="sms_api_key">کلید وب‌سرویس (API Key)</label><input type="password" id="sms_api_key" name="sms_api_key" class="bap-input" dir="ltr" maxlength="256" value="" autocomplete="new-password" placeholder="<?php echo ! empty( $sms_settings['api_key'] ) ? esc_attr__( 'کلید ذخیره شده؛ برای حفظ آن خالی بگذارید', 'bagheri-admin-panel' ) : esc_attr__( 'کلید دریافت‌شده از SMS.ir', 'bagheri-admin-panel' ); ?>"><div class="bap-help"><?php echo ! empty( $sms_settings['api_key'] ) ? 'کلید ثبت شده است و نمایش داده نمی‌شود؛ خالی‌گذاشتن آن کلید فعلی را حفظ می‌کند.' : 'کلیدی ثبت نشده است.'; ?> کلید در پایگاه داده سایت ذخیره می‌شود؛ تنها مدیر کل به این فرم دسترسی دارد.</div></div>
					<label class="bap-check" style="margin-top:10px"><input type="checkbox" name="sms_remove_key" value="1"> حذف کلید ذخیره‌شده (ابتدا ارسال را غیرفعال کنید)</label>
					<div class="bap-field" style="margin-top:14px"><label class="bap-label" for="admin_mobile">موبایل مدیر برای سفارش جدید</label><input type="tel" id="admin_mobile" name="admin_mobile" class="bap-input" dir="ltr" value="<?php echo esc_attr( isset( $sms_settings['admin_mobile'] ) ? $sms_settings['admin_mobile'] : '' ); ?>" placeholder="09120000000"><div class="bap-help">فقط وقتی قالب پیامک سفارش جدید مدیر را وارد کرده‌اید لازم است.</div></div>
				</div></div>
				<div class="bap-guide">کلید را در گفتگو یا تیکت ارسال نکنید. پیامک‌ها ممکن است هزینه داشته باشند. ارسال پس‌زمینه با WP-Cron انجام می‌شود و قبول درخواست به معنی تحویل پیامک نیست.</div>
			</div><div class="bap-col-6 bap-stack">
				<div class="bap-form-section"><div class="bap-form-section-head"><span class="bap-form-section-title">شناسه قالب‌های ارسال سریع</span></div><div class="bap-form-section-body">
					<p class="bap-help">شناسه عددی قالب تأییدشده را از پنل SMS.ir وارد کنید؛ خالی یعنی آن رویداد غیرفعال. در قالب‌ها دو پارامتر با نام دقیق <b dir="ltr">ORDER</b> و <b dir="ltr">STATUS</b> تعریف کنید.</p>
					<p class="bap-help">قالب رهگیری علاوه بر ORDER و STATUS به پارامترهای CARRIER و TRACKING نیاز دارد. ثبت یا تغییر رهگیری در صورت فعال بودن، پیامک را در صف قرار می‌دهد.</p>
					<?php foreach ( $sms_events as $field => $label ) : ?><div class="bap-field" style="margin-top:12px"><label class="bap-label" for="sms-<?php echo esc_attr( $field ); ?>"><?php echo esc_html( $label ); ?></label><input class="bap-input" type="text" inputmode="numeric" maxlength="10" dir="ltr" id="sms-<?php echo esc_attr( $field ); ?>" name="<?php echo esc_attr( $field ); ?>" value="<?php echo esc_attr( isset( $sms_settings[ $field ] ) ? $sms_settings[ $field ] : '' ); ?>" placeholder="شناسه قالب"></div><?php endforeach; ?>
					<p class="bap-help" style="margin-top:12px">تکمیل‌شدن سفارش لزوماً به معنی ارسال مرسوله نیست؛ برای پیامک رهگیری قالب مستقل را تنظیم کنید.</p>
				</div></div>
				<label class="bap-check"><input type="checkbox" name="confirm_sms" value="1" required> تغییر تنظیمات پیامک و احتمال هزینه ارسال را تأیید می‌کنم.</label>
				<button type="submit" class="bap-btn bap-btn-accent"><?php echo bap_icon( 'check', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> ذخیره تنظیمات پیامک</button>
			</div></div>
		</form>
	<?php endif; ?>

<?php else : ?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="bap-settings-form">
		<input type="hidden" name="action" value="bap_action">
		<input type="hidden" name="do" value="settings_save_panel">
		<?php echo bap_nonce_field( 'bap_admin_post' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>

		<div class="bap-grid cols-12">
			<div class="bap-col-6 bap-stack">
				<div class="bap-form-section">
					<div class="bap-form-section-head"><span class="bap-form-section-title">مسیر ورود و پنل</span></div>
					<div class="bap-form-section-body">
						<label class="bap-switch" style="margin-bottom:6px">
							<input type="checkbox" name="redirect_enabled" value="1" <?php checked( 'yes' === $s['redirect_enabled'] ); ?>>
							<span class="bap-switch-track"></span>
							<span>پس از ورود، کاربران دارای دسترسی پنل مستقیم به داشبورد باقری هدایت شوند</span>
						</label>
						<div class="bap-help" style="margin-bottom:12px">در هر صورت مسیر کلاسیک <a href="<?php echo esc_url( admin_url() ); ?>"><?php echo esc_html( wp_parse_url( admin_url(), PHP_URL_PATH ) ); ?></a> برای شما همیشه در دسترس می‌ماند (دکمه «پیشخوان وردپرس» در نوار بالا).</div>
						<div class="bap-form-grid">
							<div class="bap-field span-6">
								<label class="bap-label" for="default_per_page">تعداد ردیف در هر صفحه</label>
								<input type="number" id="default_per_page" name="default_per_page" class="bap-input" dir="ltr" min="5" max="100" value="<?php echo esc_attr( (string) $s['default_per_page'] ); ?>">
							</div>
							<div class="bap-field span-6">
								<label class="bap-label" for="low_stock_threshold">آستانه «موجودی کم»</label>
								<input type="number" id="low_stock_threshold" name="low_stock_threshold" class="bap-input" dir="ltr" min="0" value="<?php echo esc_attr( (string) $s['low_stock_threshold'] ); ?>" placeholder="پیش‌فرض ووکامرس">
								<div class="bap-help">خالی = استفاده از آستانه محصول/ووکامرس.</div>
							</div>
						</div>
					</div>
				</div>

				<div class="bap-form-section">
					<div class="bap-form-section-head"><span class="bap-form-section-title">فونت فارسی</span></div>
					<div class="bap-form-section-body">
						<div class="bap-field">
							<label class="bap-label" for="font_source">منبع فونت</label>
							<select id="font_source" name="font_source" class="bap-select">
								<option value="local" <?php selected( $s['font_source'], 'local' ); ?>>فونت محلی همراه افزونه (Vazirmatn)</option>
								<option value="url" <?php selected( $s['font_source'], 'url' ); ?>>نشانی اینترنتی CSS فونت</option>
							</select>
							<div class="bap-help">فونت وزیرمتن (مجوز SIL OFL 1.1) به‌صورت محلی در پوشه assets/fonts افزونه قرار دارد و بدون اینترنت هم بارگذاری می‌شود.</div>
						</div>
						<div class="bap-field" id="bap-font-url-wrap" style="margin-top:10px">
							<label class="bap-label" for="font_url">نشانی CSS فونت (در صورت انتخاب گزینه دوم)</label>
							<input type="url" id="font_url" name="font_url" class="bap-input" dir="ltr" value="<?php echo esc_attr( (string) $s['font_url'] ); ?>" placeholder="https://example.com/font.css">
							<div class="bap-help">فقط نشانی‌های http/https پذیرفته می‌شوند. اگر نشانی در دسترس نباشد، فونت محلی به‌عنوان جایگزین استفاده می‌شود.</div>
						</div>
						<div class="bap-field" style="margin-top:10px">
							<label class="bap-label" for="jalali_dates">نمایش تاریخ‌ها</label>
							<input type="hidden" name="jalali_dates" value="yes">
							<div id="jalali_dates" class="bap-help">شمسی (فعال در پنل؛ تاریخ‌ها برای سازگاری در قالب استاندارد ذخیره می‌شوند).</div>
						</div>
					</div>
				</div>
			</div>

			<div class="bap-col-6 bap-stack">
				<div class="bap-form-section">
					<div class="bap-form-section-head"><span class="bap-form-section-title">اعلان‌ها</span></div>
					<div class="bap-form-section-body">
						<label class="bap-switch" style="margin-bottom:10px">
							<input type="checkbox" name="notify_new_order" value="1" <?php checked( 'yes' === $s['notify_new_order'] ); ?>>
							<span class="bap-switch-track"></span>
							<span>اعلان سفارش جدید</span>
						</label>
						<label class="bap-switch" style="margin-bottom:10px">
							<input type="checkbox" name="notify_stock" value="1" <?php checked( 'yes' === $s['notify_stock'] ); ?>>
							<span class="bap-switch-track"></span>
							<span>اعلان ناموجود شدن یا موجودی کم کالا</span>
						</label>
						<label class="bap-switch">
							<input type="checkbox" name="notify_failed_payment" value="1" <?php checked( 'yes' === $s['notify_failed_payment'] ); ?>>
							<span class="bap-switch-track"></span>
							<span>اعلان پرداخت ناموفق / خطای درگاه</span>
						</label>
					</div>
				</div>

				<div class="bap-form-section">
					<div class="bap-form-section-head"><span class="bap-form-section-title">نگهداری داده‌ها</span></div>
					<div class="bap-form-section-body">
						<div class="bap-form-grid">
							<div class="bap-field span-6">
								<label class="bap-label" for="activity_retention_days">نگهداری گزارش فعالیت (روز)</label>
								<input type="number" id="activity_retention_days" name="activity_retention_days" class="bap-input" dir="ltr" min="1" value="<?php echo esc_attr( (string) $s['activity_retention_days'] ); ?>">
							</div>
							<div class="bap-field span-6">
								<label class="bap-label" for="notifications_retention">نگهداری اعلان‌ها (روز)</label>
								<input type="number" id="notifications_retention" name="notifications_retention" class="bap-input" dir="ltr" min="1" value="<?php echo esc_attr( (string) $s['notifications_retention'] ); ?>">
							</div>
						</div>
						<div class="bap-help" style="margin-top:8px">پاک‌سازی خودکار هر شب توسط زمان‌بند وردپرس (cron) انجام می‌شود. داده‌های اصلی فروشگاه (سفارش، محصول، مشتری) هرگز توسط این تنظیمات حذف نمی‌شوند.</div>
						<div style="margin-top:14px">
							<button type="submit" class="bap-btn bap-btn-accent"><?php echo bap_icon( 'check', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> ذخیره تنظیمات پنل</button>
						</div>
					</div>
				</div>

				<div class="bap-form-section">
					<div class="bap-form-section-head"><span class="bap-form-section-title">حذف داده‌های افزونه هنگام حذف</span></div>
					<div class="bap-form-section-body">
						<p class="bap-help" style="margin:0 0 10px">در حالت پیش‌فرض، هنگام حذف افزونه از وردپرس هیچ داده‌ای پاک نمی‌شود؛ نه داده‌های اصلی فروشگاه (محصولات، سفارش‌ها، مشتریان) و نه جداول اختصاصی افزونه (تاریخچه انبار، گزارش فعالیت، اعلان‌ها). با فعال‌کردن گزینه زیر، فقط جداول اختصاصی افزونه و تنظیمات افزونه هنگام حذف پاک می‌شوند؛ داده‌های اصلی ووکامرس/وردپرس هرگز حذف نمی‌شوند.</p>
						<label class="bap-switch" style="margin-bottom:10px">
							<input type="checkbox" name="delete_data_on_uninstall" value="1" <?php checked( 'yes' === $s['delete_data_on_uninstall'] ); ?>>
							<span class="bap-switch-track"></span>
							<span>جداول اختصاصی افزونه هنگام حذف افزونه پاک شوند</span>
						</label>
						<label class="bap-check" style="margin-bottom:12px">
							<input type="checkbox" name="confirm_delete_data" value="1">
							<span>می‌دانم با فعال بودن این گزینه، تاریخچه انبار، گزارش فعالیت و اعلان‌های ذخیره‌شده هنگام حذف افزونه از بین می‌روند.</span>
						</label>
						<a href="<?php echo esc_url( admin_url( 'plugins.php' ) ); ?>" class="bap-btn bap-btn-outline bap-btn-sm"><?php echo bap_icon( 'external', 14 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> رفتن به صفحه افزونه‌ها</a>
					</div>
				</div>
			</div>
		</div>
	</form>
<?php endif; ?>
