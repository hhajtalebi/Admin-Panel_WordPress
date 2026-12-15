<?php
/**
 * Order detail page: view + operations (status, notes, items, invoice, resend email).
 *
 * @package BagheriAdminPanel
 *
 * @var string $slug
 * @var array  $page
 * @var object $admin
 */

defined( 'ABSPATH' ) || exit;

// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- routing param.
$order_id = isset( $_GET['id'] ) ? absint( wp_unslash( $_GET['id'] ) ) : 0;
$order    = $order_id ? wc_get_order( $order_id ) : null;

if ( ! $order || $order instanceof WC_Order_Refund ) {
	echo '<div class="bap-card"><div class="bap-empty"><div class="bap-empty-icon">' . bap_icon( 'warning', 30 ) . '</div><div class="bap-empty-title">سفارش یافت نشد</div><div class="bap-empty-text">شناسه سفارش در سیستم موجود نیست.</div><div style="margin-top:14px"><a class="bap-btn bap-btn-primary" href="' . esc_url( bap_url( 'orders' ) ) . '">بازگشت به سفارشات</a></div></div></div>';
	return;
}

$created  = $order->get_date_created();
$paid     = $order->get_date_paid();
$pay      = bap_order_payment_state( $order );
$notes    = wc_get_order_notes( array( 'order_id' => $order_id ) );
$currency = html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' );
$items    = $order->get_items();
$status_labels = bap_order_status_labels();

// Items refunded amounts (for badges).
$refunded_qty = array();
foreach ( $order->get_refunds() as $refund ) {
	foreach ( $refund->get_items() as $refund_item ) {
		if ( $refund_item instanceof WC_Order_Item_Product ) {
			$rid = $refund_item->get_meta( '_refunded_item_id' );
			if ( $rid ) {
				$refunded_qty[ (int) $rid ] = ( isset( $refunded_qty[ (int) $rid ] ) ? $refunded_qty[ (int) $rid ] : 0 ) + abs( (int) $refund_item->get_quantity() );
			}
		}
	}
}
?>

<div id="bap-order-page" data-order-id="<?php echo esc_attr( $order_id ); ?>">
	<div class="bap-guide">
		<?php echo bap_icon( 'info', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		<span>تغییر وضعیت از مسیر استاندارد ووکامرس انجام می‌شود (ایمیل‌ها و کاهش/بازگشت موجودی طبق تنظیمات ووکامرس اجرا می‌شوند). تمام عملیات در تاریخچه سفارش و گزارش فعالیت ثبت می‌گردد. برای PDF، فاکتور را چاپ کرده و گزینه «ذخیره به‌صورت PDF» مرورگر را انتخاب کنید.</span>
	</div>

	<div class="bap-grid cols-12">
		<!-- Main column -->
		<div class="bap-col-8 bap-stack">

			<!-- Header card -->
			<div class="bap-card">
				<div class="bap-card-head">
					<div class="bap-card-title" style="font-size:16px">
						<?php echo bap_icon( 'orders', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						سفارش #<?php echo esc_html( bap_fa_digits( $order->get_order_number() ) ); ?>
						<span class="bap-badge tone-<?php echo esc_attr( bap_order_status_tone( $order->get_status() ) ); ?> is-dot" style="margin-inline-start:6px"><?php echo esc_html( bap_order_status_label( $order->get_status() ) ); ?></span>
						<span class="bap-badge tone-<?php echo esc_attr( $pay['tone'] ); ?>" style="margin-inline-start:4px"><?php echo esc_html( $pay['label'] ); ?></span>
					</div>
					<div class="bap-row">
						<a class="bap-btn bap-btn-outline bap-btn-sm" target="_blank" rel="noopener" href="<?php echo esc_url( bap_action_url( 'order_invoice', array( 'id' => $order_id ) ) ); ?>"><?php echo bap_icon( 'print', 15 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> چاپ / PDF فاکتور</a>
						<a class="bap-btn bap-btn-ghost bap-btn-sm" target="_blank" rel="noopener" href="<?php echo esc_url( $order->get_checkout_order_received_url() ); ?>"><?php echo bap_icon( 'external', 15 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> مشاهده در سایت</a>
					</div>
				</div>
				<div class="bap-card-body">
					<div class="bap-kv" style="grid-template-columns:repeat(4, minmax(0,1fr))">
						<div>
							<dt>تاریخ ثبت سفارش</dt>
							<dd><?php echo esc_html( bap_print_jalali_date( $created ? $created->getTimestamp() : 0, true ) ); ?></dd>
						</div>
						<div>
							<dt>تاریخ پرداخت</dt>
							<dd><?php echo $paid ? esc_html( bap_print_jalali_date( $paid->getTimestamp(), true ) ) : '—'; ?></dd>
						</div>
						<div>
							<dt>روش پرداخت</dt>
							<dd><?php echo $order->get_payment_method_title() ? esc_html( $order->get_payment_method_title() ) : '—'; ?></dd>
						</div>
						<div>
							<dt>روش ارسال</dt>
							<dd><?php echo $order->get_shipping_method() ? esc_html( $order->get_shipping_method() ) : '—'; ?></dd>
						</div>
						<div>
							<dt>کد پیگیری تراکنش</dt>
							<dd dir="ltr"><?php echo $order->get_transaction_id() ? esc_html( $order->get_transaction_id() ) : '—'; ?></dd>
						</div>
						<div>
							<dt>شناسه سفارش</dt>
							<dd><?php echo esc_html( bap_fa_digits( $order_id ) ); ?></dd>
						</div>
						<div>
							<dt>محل ذخیره‌سازی</dt>
							<dd><?php echo bap_is_hpos() ? 'HPOS (جدول‌های سفارش)' : 'ساختار کلاسیک'; ?></dd>
						</div>
						<div>
							<dt>ارز</dt>
							<dd><?php echo esc_html( $order->get_currency() ); ?> (<?php echo esc_html( $currency ); ?>)</dd>
						</div>
					</div>
				</div>
			</div>

			<?php if ( current_user_can( 'manage_options' ) && is_super_admin() ) : ?>
			<div class="bap-card" id="bap-historical-cost">
				<div class="bap-card-head"><div class="bap-card-title">بهای خرید تاریخی اقلام سفارش</div></div>
				<div class="bap-card-body">
					<p class="bap-help">فقط بهای واقعی هر واحد در زمان سفارش را از مدرک معتبر و به واحد <?php echo esc_html( $order->get_currency() ); ?> وارد کنید؛ قیمت فعلی محصول مبنای خودکار نیست. خالی یعنی نامشخص، صفر یعنی بهای واقعاً صفر. بهای نامشخص فقط یک‌بار ثبت می‌شود؛ برای اصلاح بهای موجود، مدرک و علت لازم است و گزارش گذشته تغییر می‌کند. اطلاعات خرید به مشتری نمایش داده نمی‌شود مگر افزونه یا قالبی متای خصوصی را افشا کند.</p>
					<?php if ( 'pending' === $order->get_meta( '_bap_checkout_cost_capture', true ) ) : ?>
					<div class="bap-alert tone-warning">ثبت بهای تسویه ناتمام است و گزارش مالی مسدود می‌شود. ابتدا بهای تک‌تک اقلام را با مدرک به‌صورت دستی تأیید کنید؛ سپس با فرم زیر ثبت ناتمام را رفع کنید.</div>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="bap-stack"><input type="hidden" name="action" value="bap_action"><input type="hidden" name="do" value="order_resolve_checkout_cost"><input type="hidden" name="order_id" value="<?php echo esc_attr( $order_id ); ?>"><?php echo bap_nonce_field( 'bap_admin_post' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					<label class="bap-field"><span class="bap-label">مرجع بررسی کامل اقلام</span><input class="bap-input" name="resolution_reference" maxlength="250" required></label><label class="bap-check"><input type="checkbox" name="confirm_cost_resolution" value="1" required> تأیید می‌کنم بهای همه اقلام با مدارک بررسی و دستی تأیید شده است.</label><button class="bap-btn bap-btn-outline bap-btn-sm" type="submit">رفع ثبت ناتمام پس از بررسی دستی</button></form>
					<?php endif; ?>
					<?php foreach ( $items as $hist_id => $hist_item ) : if ( ! $hist_item instanceof WC_Order_Item_Product ) { continue; }
					$hist_state = (string) $hist_item->get_meta( '_bap_cost_state', true );
					$hist_known = 'known' === $hist_state && $hist_item->meta_exists( '_bap_unit_cost_snapshot' );
					$hist_editable = ! $hist_item->meta_exists( '_bap_unit_cost_snapshot' ) && in_array( $hist_state, array( '', 'unknown' ), true ); ?>
					<div style="border-top:1px solid #e4e7eb;padding:12px 0">
						<strong><?php echo esc_html( $hist_item->get_name() ); ?></strong>
						<?php if ( $hist_known ) :
						$hist_cost = (string) $hist_item->get_meta( '_bap_unit_cost_snapshot', true );
						$hist_source = (string) $hist_item->get_meta( '_bap_cost_source', true );
						$hist_reference = (string) $hist_item->get_meta( '_bap_cost_manual_reference', true );
						$hist_stage = (string) $hist_item->get_meta( '_bap_cost_capture_stage', true );
						$hist_currency = (string) $hist_item->get_meta( '_bap_cost_snapshot_currency', true );
						$hist_reportable = class_exists( 'BAP_Cost_Snapshot' ) && BAP_Cost_Snapshot::reportable( $hist_item, $order->get_currency(), (string) $order->get_meta( '_bap_checkout_cost_capture', true ) ) && 'pending' !== $order->get_meta( '_bap_checkout_cost_capture', true );
						$hist_all_revisions = (array) $hist_item->get_meta( '_bap_cost_revision', false );
						$hist_rev = hash( 'sha256', wp_json_encode( array( $hist_state, $hist_cost, $hist_source, $hist_reference, $hist_stage, $hist_currency, count( $hist_all_revisions ) ) ) );
						$hist_valid = (bool) preg_match( '/\A[0-9]{1,14}(?:\.[0-9]{1,4})?\z/', $hist_cost );
						$hist_revisions = array_slice( $hist_all_revisions, -5 ); ?>
						<p class="bap-help">بهای واحد ثبت‌شده: <span dir="ltr"><?php echo esc_html( $hist_cost . ' ' . $order->get_currency() ); ?></span> — منبع: <?php echo 'manual_correction' === $hist_source ? 'اصلاح دستی' : ( 'manual' === $hist_source ? 'ورود دستی' : 'تصویر زمان ذخیره قلم' ); ?></p>
						<?php if ( ! $hist_reportable ) : ?><p class="bap-help">بهای ثبت‌شده هنوز برای گزارش تأیید نشده است؛ با سند می‌توانید همان مبلغ را نیز تأیید کنید.</p><?php endif; ?>
						<?php if ( $hist_valid ) : ?><details><summary>تأیید یا اصلاح بهای تاریخی با ثبت سابقه</summary>
						<p class="bap-help">اصلاح می‌تواند گزارش دوره‌های گذشته را تغییر دهد؛ شماره سند و علت را با دقت ثبت کنید.</p>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="bap-stack" style="margin-top:8px">
							<input type="hidden" name="action" value="bap_action"><input type="hidden" name="do" value="order_correct_historical_cost"><input type="hidden" name="order_id" value="<?php echo esc_attr( $order_id ); ?>"><input type="hidden" name="item_id" value="<?php echo esc_attr( $hist_id ); ?>"><input type="hidden" name="cost_revision" value="<?php echo esc_attr( $hist_rev ); ?>"><?php echo bap_nonce_field( 'bap_admin_post' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
							<label class="bap-field"><span class="bap-label">بهای اصلاح‌شده هر واحد</span><input class="bap-input" name="corrected_cost" inputmode="decimal" dir="ltr" required></label>
							<label class="bap-field"><span class="bap-label">مدرک اصلاح</span><input class="bap-input" name="correction_reference" maxlength="250" required></label>
							<label class="bap-field"><span class="bap-label">علت اصلاح</span><input class="bap-input" name="correction_reason" maxlength="250" required></label>
							<label class="bap-check"><input type="checkbox" name="confirm_correction" value="1" required> تغییر گزارش‌های گذشته را می‌پذیرم و اطلاعات را تأیید می‌کنم.</label>
							<button class="bap-btn bap-btn-outline bap-btn-sm" type="submit">ثبت اصلاح بهای تاریخی</button>
						</form></details><?php endif; ?>
						<?php if ( $hist_revisions ) : ?><details><summary>آخرین اصلاحات بها (حداکثر ۵ مورد)</summary><ul>
						<?php foreach ( array_reverse( $hist_revisions ) as $hist_meta ) : $hist_entry = json_decode( (string) $hist_meta->value, true ); if ( ! is_array( $hist_entry ) ) { continue; } ?>
							<li><span dir="ltr"><?php echo esc_html( ( $hist_entry['old'] ?? '' ) . ' → ' . ( $hist_entry['new'] ?? '' ) . ' ' . ( $hist_entry['currency'] ?? '' ) ); ?></span> — <?php echo esc_html( $hist_entry['reason'] ?? '' ); ?> — سند: <?php echo esc_html( $hist_entry['reference'] ?? '' ); ?> — کاربر #<?php echo esc_html( $hist_entry['user_id'] ?? '' ); ?> — UTC: <span dir="ltr"><?php echo esc_html( $hist_entry['created_gmt'] ?? '' ); ?></span></li>
						<?php endforeach; ?></ul></details><?php endif; ?>
						<?php elseif ( $hist_editable ) : ?><form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="bap-stack" style="margin-top:8px">
							<input type="hidden" name="action" value="bap_action"><input type="hidden" name="do" value="order_set_historical_cost"><input type="hidden" name="order_id" value="<?php echo esc_attr( $order_id ); ?>"><input type="hidden" name="item_id" value="<?php echo esc_attr( $hist_id ); ?>"><?php echo bap_nonce_field( 'bap_admin_post' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
							<label class="bap-field"><span class="bap-label">بهای تاریخی هر واحد</span><input class="bap-input" name="historical_cost" inputmode="decimal" dir="ltr" required placeholder="بهای هر واحد"></label>
							<label class="bap-field"><span class="bap-label">مدرک یا منبع بهای خرید</span><input class="bap-input" name="historical_source" maxlength="250" required placeholder="مثلاً شماره فاکتور خرید"></label>
							<label class="bap-check"><input type="checkbox" name="confirm_historical_cost" value="1" required> بهای تاریخی و مدرک را بررسی و ثبت را تأیید می‌کنم؛ اصلاح بعدی نیازمند علت و مدرک است.</label>
							<button class="bap-btn bap-btn-outline bap-btn-sm" type="submit">ثبت بهای تاریخی این قلم</button>
						</form><?php else : ?><p class="bap-help">داده بهای این قلم ناسازگار است؛ ویرایش خودکار مجاز نیست.</p><?php endif; ?>
					</div><?php endforeach; ?>
				</div>
			</div>
			<?php endif; ?>

			<?php if ( current_user_can( 'manage_options' ) && is_super_admin() && $order->get_refunds() ) : ?>
			<div class="bap-card" id="bap-refund-review">
				<div class="bap-card-head"><div class="bap-card-title">ارزیابی بازگشت کالاهای مرجوعی</div></div>
				<div class="bap-card-body"><p class="bap-help">پس از بررسی فیزیکی و مدرک، تعداد واحدهای قابل بازگشت به موجودی را برای هر قلم مرجوعی ثبت کنید؛ صفر یعنی هیچ واحدی قابل بازگشت نیست. این فرم موجودی ووکامرس را تغییر نمی‌دهد و به معنی پرداخت واقعی وجه مرجوعی نیست. ثبت اولیه یک‌بار است؛ اصلاح بعدی نیاز به علت، مدرک و تأیید دارد و می‌تواند گزارش گذشته را تغییر دهد.</p>
				<?php foreach ( $order->get_refunds() as $review_refund ) : foreach ( $review_refund->get_items( 'line_item' ) as $review_id => $review_item ) : if ( ! $review_item instanceof WC_Order_Item_Product ) { continue; } ?>
					<div style="border-top:1px solid #e4e7eb;padding:12px 0"><strong><?php echo esc_html( $review_item->get_name() ); ?></strong> — مرجوعی #<?php echo esc_html( $review_refund->get_id() ); ?> — تعداد مرجوعی: <span dir="ltr"><?php echo esc_html( ltrim( (string) $review_item->get_quantity(), '-' ) ); ?></span>
					<?php if ( 'reviewed' === $review_item->get_meta( '_bap_refund_stock_state', true ) ) :
					$rr_qty = (string) $review_item->get_meta( '_bap_refund_stock_qty', true );
					$rr_ref = (string) $review_item->get_meta( '_bap_refund_stock_reference', true );
					$rr_max = ltrim( (string) $review_item->get_quantity(), '-' );
					$rr_history = (array) $review_item->get_meta( '_bap_refund_stock_revision', false );
					$rr_hash = hash( 'sha256', wp_json_encode( array( 'reviewed', $rr_qty, $rr_ref, $rr_max, count( $rr_history ) ) ) );
					$rr_valid = function_exists( 'bccomp' ) && preg_match( '/\A[0-9]{1,10}(?:\.[0-9]{1,4})?\z/', $rr_qty ) && preg_match( '/\A[0-9]{1,10}(?:\.[0-9]{1,4})?\z/', $rr_max ) && bccomp( $rr_qty, $rr_max, 4 ) <= 0; ?>
					<p class="bap-help">تعداد تأییدشده: <span dir="ltr"><?php echo esc_html( $rr_qty ); ?></span> — سند: <?php echo esc_html( $rr_ref ); ?></p>
					<?php if ( $rr_valid ) : ?><details><summary>اصلاح ارزیابی مرجوعی</summary><p class="bap-help">اصلاح فقط داده حسابداری را تغییر می‌دهد، نه موجودی واقعی؛ گزارش گذشته ممکن است تغییر کند.</p>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="bap-stack" style="margin-top:8px"><input type="hidden" name="action" value="bap_action"><input type="hidden" name="do" value="order_correct_refund_stock"><input type="hidden" name="order_id" value="<?php echo esc_attr( $order_id ); ?>"><input type="hidden" name="refund_id" value="<?php echo esc_attr( $review_refund->get_id() ); ?>"><input type="hidden" name="refund_item_id" value="<?php echo esc_attr( $review_id ); ?>"><input type="hidden" name="refund_revision" value="<?php echo esc_attr( $rr_hash ); ?>"><?php echo bap_nonce_field( 'bap_admin_post' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						<label class="bap-field"><span class="bap-label">تعداد اصلاح‌شده قابل بازگشت</span><input class="bap-input" name="corrected_returned_qty" dir="ltr" inputmode="decimal" required></label>
						<label class="bap-field"><span class="bap-label">مدرک اصلاح</span><input class="bap-input" name="correction_reference" maxlength="250" required></label>
						<label class="bap-field"><span class="bap-label">علت اصلاح</span><input class="bap-input" name="correction_reason" maxlength="250" required></label>
						<label class="bap-check"><input type="checkbox" name="confirm_refund_correction" value="1" required> اصلاح و اثر احتمالی بر گزارش گذشته را تأیید می‌کنم.</label><button class="bap-btn bap-btn-outline bap-btn-sm" type="submit">ثبت اصلاح ارزیابی</button></form></details><?php else : ?><p class="bap-help">تعداد یا اطلاعات ارزیابی ناسازگار است یا BCMath در دسترس نیست؛ اصلاح خودکار مجاز نیست.</p><?php endif; ?>
					<?php if ( $rr_history ) : ?><details><summary>آخرین اصلاحات ارزیابی (حداکثر ۵ مورد)</summary><ul><?php foreach ( array_reverse( array_slice( $rr_history, -5 ) ) as $rr_meta ) : $rr_entry = json_decode( (string) $rr_meta->value, true ); if ( ! is_array( $rr_entry ) ) { continue; } ?><li><span dir="ltr"><?php echo esc_html( ( $rr_entry['old'] ?? '' ) . ' → ' . ( $rr_entry['new'] ?? '' ) ); ?></span> — <?php echo esc_html( $rr_entry['reason'] ?? '' ); ?> — سند: <?php echo esc_html( $rr_entry['reference'] ?? '' ); ?> — کاربر #<?php echo esc_html( $rr_entry['user_id'] ?? '' ); ?> — UTC: <span dir="ltr"><?php echo esc_html( $rr_entry['created_gmt'] ?? '' ); ?></span></li><?php endforeach; ?></ul></details><?php endif; ?>
					<?php elseif ( $review_item->meta_exists( '_bap_refund_stock_state' ) || $review_item->meta_exists( '_bap_refund_stock_qty' ) ) : ?><p class="bap-help">اطلاعات ارزیابی ناسازگار است؛ ثبت خودکار مجاز نیست.</p>
					<?php else : ?><form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="bap-stack" style="margin-top:8px"><input type="hidden" name="action" value="bap_action"><input type="hidden" name="do" value="order_record_refund_stock"><input type="hidden" name="order_id" value="<?php echo esc_attr( $order_id ); ?>"><input type="hidden" name="refund_id" value="<?php echo esc_attr( $review_refund->get_id() ); ?>"><input type="hidden" name="refund_item_id" value="<?php echo esc_attr( $review_id ); ?>"><?php echo bap_nonce_field( 'bap_admin_post' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						<label class="bap-field"><span class="bap-label">تعداد قابل بازگشت به موجودی</span><input class="bap-input" name="returned_qty" dir="ltr" inputmode="decimal" required></label>
						<label class="bap-field"><span class="bap-label">مدرک یا توضیح ارزیابی</span><input class="bap-input" name="refund_reference" maxlength="250" required></label>
						<label class="bap-check"><input type="checkbox" name="confirm_refund_stock" value="1" required> بررسی واقعی و ثبت یک‌باره را تأیید می‌کنم.</label><button class="bap-btn bap-btn-outline bap-btn-sm" type="submit">ثبت ارزیابی مرجوعی</button>
					</form><?php endif; ?></div>
				<?php endforeach; endforeach; ?></div>
			</div><?php endif; ?>

			<!-- Refund and Return Form -->
			<div class="bap-card" style="margin-bottom:16px;">
				<div class="bap-card-head">
					<div class="bap-card-title"><?php echo bap_icon( 'refresh', 18 ); ?> ثبت استرداد وجه و مرجوعی سفارش</div>
				</div>
				<div class="bap-card-body">
					<?php
					$refundable = (float) $order->get_total() - (float) $order->get_total_refunded();
					if ( $refundable > 0 ) : ?>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
							<input type="hidden" name="action" value="bap_action">
							<input type="hidden" name="do" value="order_create_refund">
							<input type="hidden" name="order_id" value="<?php echo esc_attr( $order_id ); ?>">
							<?php echo bap_nonce_field( 'bap_admin_post' ); ?>

							<div style="display:flex;gap:10px;margin-bottom:10px;">
								<div class="bap-field" style="flex:1;">
									<span class="bap-label">مبلغ استرداد وجه (حداکثر <?php echo esc_html( bap_price_plain( $refundable ) ); ?>)</span>
									<input type="number" step="any" name="refund_amount" class="bap-input" required placeholder="مبلغ استرداد">
								</div>
								<div class="bap-field" style="flex:2;">
									<span class="bap-label">علت مرجوعی / استرداد</span>
									<input type="text" name="refund_reason" class="bap-input" placeholder="علت بازگشت وجه">
								</div>
							</div>
							<label class="bap-check" style="margin-bottom:10px;display:block;">
								<input type="checkbox" name="restock_refunded_items" value="1"> بازگرداندن خودکار موجودی اقلام مرجوعی به انبار ووکامرس
							</label>
							<button type="submit" class="bap-btn bap-btn-outline bap-btn-sm">ثبت استرداد وجه در ووکامرس</button>
						</form>
					<?php else : ?>
						<p class="bap-help">کل مبلغ این سفارش مسترد شده است.</p>
					<?php endif; ?>
				</div>
			</div>

			<!-- Shipment tracking: a single manual shipment per order. -->
			<div class="bap-card" id="bap-shipment">
				<div class="bap-card-head"><div class="bap-card-title"><?php echo bap_icon( 'box', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> رهگیری ارسال</div></div>
				<div class="bap-card-body">
					<p class="bap-help">نام شرکت حمل و کد رهگیری را وارد کنید؛ اطلاعات در جزئیات سفارش مشتری نمایش داده می‌شود. ثبت این بخش وضعیت سفارش را تغییر نمی‌دهد. در صورت فعال بودن قالب رهگیری SMS.ir، ثبت یا ویرایش کد پیامک را در صف قرار می‌دهد؛ ایمیل خودکار ارسال نمی‌شود.</p>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="bap-stack" style="margin-top:12px">
						<input type="hidden" name="action" value="bap_action"><input type="hidden" name="do" value="order_shipment"><input type="hidden" name="order_id" value="<?php echo esc_attr( $order_id ); ?>">
						<input type="hidden" name="shipment_revision" value="<?php echo esc_attr( hash( 'sha256', wp_json_encode( array( (string) $order->get_meta( '_bap_shipping_carrier', true ), (string) $order->get_meta( '_bap_shipping_tracking', true ) ) ) ) ); ?>"><?php echo bap_nonce_field( 'bap_admin_post' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						<div class="bap-grid cols-2"><label class="bap-field"><span class="bap-label">شرکت حمل</span><input class="bap-input" type="text" name="shipping_carrier" maxlength="60" value="<?php echo esc_attr( $order->get_meta( '_bap_shipping_carrier', true ) ); ?>" placeholder="مثلاً پست یا تیپاکس"></label><label class="bap-field"><span class="bap-label">کد رهگیری مرسوله</span><input class="bap-input" type="text" name="shipping_tracking" maxlength="60" value="<?php echo esc_attr( $order->get_meta( '_bap_shipping_tracking', true ) ); ?>" autocomplete="off"></label></div>
						<div class="bap-row"><button class="bap-btn bap-btn-primary bap-btn-sm" type="submit">ذخیره رهگیری</button><span class="bap-help">برای حذف اطلاعات، هر دو فیلد را خالی و ذخیره کنید.</span>
						<?php
						$current_tracking = (string) $order->get_meta( '_bap_shipping_tracking', true );
						$current_carrier  = (string) $order->get_meta( '_bap_shipping_carrier', true );
						if ( $current_tracking ) : ?>
							<div style="margin-top:8px;font-size:13px;">
								<?php if ( 'post' === $current_carrier || false !== strpos( $current_carrier, 'پست' ) ) : ?>
									<a href="https://tracking.post.ir/?id=<?php echo esc_attr( $current_tracking ); ?>" target="_blank" rel="noopener noreferrer" class="bap-btn bap-btn-outline bap-btn-xs" style="color:var(--bap-primary);">سامانه رهگیری شرکت ملی پست</a>
								<?php elseif ( 'tipax' === $current_carrier || false !== strpos( $current_carrier, 'تیپاکس' ) ) : ?>
									<a href="https://tipaxco.com/tracking?id=<?php echo esc_attr( $current_tracking ); ?>" target="_blank" rel="noopener noreferrer" class="bap-btn bap-btn-outline bap-btn-xs" style="color:var(--bap-primary);">سامانه رهگیری تیپاکس</a>
								<?php endif; ?>
							</div>
						<?php endif; ?></div>
					</form>
				</div>
			</div>

			<!-- Line items -->
			<div class="bap-card">
				<div class="bap-card-head">
					<div class="bap-card-title"><?php echo bap_icon( 'box', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> اقلام سفارش <span class="bap-card-sub">(<?php echo esc_html( bap_fa_digits( $order->get_item_count() ) ); ?> قلم)</span></div>
				</div>
				<div class="bap-card-body" style="padding:0">
					<div class="bap-table-wrap">
						<table class="bap-table">
							<thead>
								<tr>
									<th>محصول</th>
									<th style="width:130px">قیمت واحد</th>
									<th style="width:150px">تعداد</th>
									<th>جمع</th>
									<th class="col-actions">عملیات</th>
								</tr>
							</thead>
							<tbody>
								<?php if ( empty( $items ) ) : ?>
									<tr><td colspan="5"><div class="bap-empty" style="padding:20px"><div class="bap-empty-title">این سفارش قلمی ندارد</div><div class="bap-empty-text">از بخش «افزودن محصول به سفارش» پایین همین صفحه محصول اضافه کنید.</div></div></td></tr>
								<?php endif; ?>
								<?php foreach ( $items as $item_id => $item ) : ?>
									<?php
									if ( ! $item instanceof WC_Order_Item_Product ) {
										continue;
									}
									$qty      = (float) $item->get_quantity();
									$subtotal = (float) $item->get_subtotal();
									$unit     = $qty > 0 ? $subtotal / $qty : $subtotal;
									$line     = (float) $item->get_total();
									$product  = $item->get_product();
									$thumb    = $product ? wp_get_attachment_image_url( $product->get_image_id(), 'thumbnail' ) : '';
									$rfq      = isset( $refunded_qty[ $item_id ] ) ? $refunded_qty[ $item_id ] : 0;
									?>
									<tr>
										<td>
											<div class="bap-prod-cell" style="display:flex;gap:9px;align-items:center">
												<?php if ( $thumb ) : ?>
													<img class="bap-thumb" src="<?php echo esc_url( $thumb ); ?>" alt="" width="42" height="42">
												<?php else : ?>
													<span class="bap-thumb-placeholder"><?php echo bap_icon( 'box', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
												<?php endif; ?>
												<div class="bap-prod-info">
													<?php if ( $product ) : ?>
														<a class="row-title" href="<?php echo esc_url( bap_url( 'product-edit', array( 'id' => $product->get_id() ) ) ); ?>"><?php echo esc_html( $item->get_name() ); ?></a>
													<?php else : ?>
														<span class="row-title"><?php echo esc_html( $item->get_name() ); ?></span>
													<?php endif; ?>
													<div class="row-sub">
														<?php if ( $product && $product->get_sku() ) : ?>SKU: <span dir="ltr"><?php echo esc_html( $product->get_sku() ); ?></span><?php endif; ?>
														<?php if ( $rfq ) : ?> • <span style="color:var(--bap-danger)">مرجوعی: <?php echo esc_html( bap_fa_digits( $rfq ) ); ?></span><?php endif; ?>
													</div>
												</div>
											</div>
										</td>
										<td class="num"><?php echo wp_kses_post( wc_price( $unit ) ); ?></td>
										<td>
											<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="bap-row" style="flex-wrap:nowrap;gap:4px">
												<input type="hidden" name="action" value="bap_action">
												<input type="hidden" name="do" value="order_item_qty">
												<input type="hidden" name="order_id" value="<?php echo esc_attr( $order_id ); ?>">
												<input type="hidden" name="item_id" value="<?php echo esc_attr( $item_id ); ?>">
												<?php echo bap_nonce_field( 'bap_admin_post' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
												<div data-bap-stepper style="display:flex;align-items:center;gap:2px">
													<button type="button" class="bap-icon-action" data-bap-step="-1" aria-label="کاهش">−</button>
													<input type="text" name="qty" class="bap-input" value="<?php echo esc_attr( $qty ); ?>" inputmode="decimal" style="width:56px;height:34px;min-height:34px;text-align:center" aria-label="تعداد">
													<button type="button" class="bap-icon-action" data-bap-step="1" aria-label="افزایش">+</button>
												</div>
												<button type="submit" class="bap-btn bap-btn-outline bap-btn-sm" title="ذخیره تعداد">ذخیره</button>
											</form>
										</td>
										<td class="num"><strong><?php echo wp_kses_post( wc_price( $line ) ); ?></strong></td>
										<td class="col-actions">
											<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
												<input type="hidden" name="action" value="bap_action">
												<input type="hidden" name="do" value="order_remove_item">
												<input type="hidden" name="order_id" value="<?php echo esc_attr( $order_id ); ?>">
												<input type="hidden" name="item_id" value="<?php echo esc_attr( $item_id ); ?>">
												<?php echo bap_nonce_field( 'bap_admin_post' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
												<button type="submit" class="bap-icon-action danger" data-bap-confirm="این قلم از سفارش حذف و جمع سفارش دوباره محاسبه می‌شود. ادامه می‌دهید؟" data-bap-danger title="حذف قلم" aria-label="حذف قلم"><?php echo bap_icon( 'trash', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></button>
											</form>
										</td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
				</div>
			</div>

			<!-- Totals -->
			<div class="bap-card">
				<div class="bap-card-head">
					<div class="bap-card-title"><?php echo bap_icon( 'card', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> جمع‌بندی مالی</div>
				</div>
				<div class="bap-card-body">
					<table class="bap-order-totals">
						<tr><td>جمع کالاها (قبل از تخفیف)</td><td><?php echo wp_kses_post( wc_price( $order->get_subtotal() ) ); ?></td></tr>
						<?php if ( (float) $order->get_discount_total() > 0 ) : ?>
							<tr><td>تخفیف<?php if ( $order->get_coupon_codes() ) : ?> (<?php echo esc_html( implode( '، ', $order->get_coupon_codes() ) ); ?>)<?php endif; ?></td><td>−<?php echo wp_kses_post( wc_price( $order->get_discount_total() ) ); ?></td></tr>
						<?php endif; ?>
						<?php foreach ( $order->get_shipping_methods() as $shipping ) : ?>
							<tr><td>هزینه ارسال — <?php echo esc_html( $shipping->get_name() ); ?></td><td><?php echo wp_kses_post( wc_price( $shipping->get_total() ) ); ?></td></tr>
						<?php endforeach; ?>
						<?php if ( (float) $order->get_total_tax() > 0 ) : ?>
							<tr><td>مالیات</td><td><?php echo wp_kses_post( wc_price( $order->get_total_tax() ) ); ?></td></tr>
						<?php endif; ?>
						<?php if ( (float) $order->get_total_refunded() > 0 ) : ?>
							<tr><td>مبلغ مستردشده</td><td>−<?php echo wp_kses_post( wc_price( $order->get_total_refunded() ) ); ?></td></tr>
						<?php endif; ?>
						<tr class="is-total"><td>مبلغ نهایی سفارش</td><td><?php echo wp_kses_post( wc_price( $order->get_total() ) ); ?></td></tr>
					</table>
				</div>
			</div>

			<!-- Add product -->
			<div class="bap-card">
				<div class="bap-card-head">
					<div class="bap-card-title"><?php echo bap_icon( 'plus', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> افزودن محصول به سفارش</div>
				</div>
				<div class="bap-card-body">
					<div class="bap-form-grid">
						<div class="bap-field span-6" style="position:relative">
							<label class="bap-label" for="bap-order-product-search">جستجوی محصول (نام یا SKU)</label>
							<input type="text" id="bap-order-product-search" class="bap-input" placeholder="حداقل ۲ حرف تایپ کنید…" autocomplete="off">
							<input type="hidden" id="bap-order-chosen-product" value="">
							<div id="bap-order-product-results" class="bap-search-panel" hidden style="position:absolute;z-index:30;top:100%;right:0;left:0;background:#fff;border:1px solid var(--bap-border);border-radius:10px;box-shadow:var(--bap-shadow-lg);max-height:280px;overflow:auto;padding:4px"></div>
						</div>
						<div class="bap-field span-3">
							<label class="bap-label" for="bap-order-new-qty">تعداد</label>
							<input type="number" id="bap-order-new-qty" class="bap-input" min="1" step="1" value="1">
						</div>
						<div class="bap-field span-3" style="display:flex;align-items:flex-end">
							<button type="button" id="bap-order-add-product" class="bap-btn bap-btn-accent bap-btn-block"><?php echo bap_icon( 'plus', 15 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> افزودن به سفارش</button>
						</div>
					</div>
					<div class="bap-help" style="margin-top:8px">محصول انتخاب‌شده با قیمت فعلی فروشگاه به سفارش اضافه می‌شود؛ پس از افزودن، جمع‌ها به‌صورت خودکار بازمحاسبه می‌شوند. برای محصولات متغیر، متغیر موردنظر را از نتایج انتخاب کنید.</div>
				</div>
			</div>

			<!-- Notes & history -->
			<div class="bap-grid cols-12">
				<div class="bap-col-6">
					<div class="bap-card">
						<div class="bap-card-head"><div class="bap-card-title"><?php echo bap_icon( 'edit', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> افزودن یادداشت</div></div>
						<div class="bap-card-body">
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="bap-note-form">
								<input type="hidden" name="action" value="bap_action">
								<input type="hidden" name="do" value="order_note">
								<input type="hidden" name="order_id" value="<?php echo esc_attr( $order_id ); ?>">
								<?php echo bap_nonce_field( 'bap_admin_post' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
								<textarea name="note" class="bap-textarea" rows="3" placeholder="متن یادداشت…" required></textarea>
								<label class="bap-check"><input type="checkbox" name="customer_note" value="1"> این یادداشت برای مشتری نمایش داده شود (یادداشت مشتری)</label>
								<div class="bap-help">یادداشت داخلی فقط در پنل و صفحه ویرایش سفارش ووکامرس دیده می‌شود. یادداشت مشتری در صفحه «سفارش من» و ایمیل اعلان نمایش داده می‌شود.</div>
								<div><button type="submit" class="bap-btn bap-btn-primary bap-btn-sm"><?php echo bap_icon( 'check', 15 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> ثبت یادداشت</button></div>
							</form>
						</div>
					</div>
				</div>
				<div class="bap-col-6">
					<div class="bap-card">
						<div class="bap-card-head"><div class="bap-card-title"><?php echo bap_icon( 'mail', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> ارسال مجدد اعلان‌ها</div></div>
						<div class="bap-card-body">
							<p class="bap-help" style="margin-bottom:10px">ارسال مجدد از طریق سیستم ایمیل استاندارد ووکامرس (WC_Email) انجام می‌شود و روی همان قالب‌های تنظیم‌شده ووکامرس اثر می‌گذارد.</p>
							<div class="bap-row">
								<?php
								$email_types = array(
									'processing'       => 'در حال انجام (برای مشتری)',
									'completed'        => 'تکمیل‌شده (برای مشتری)',
									'on-hold'          => 'در انتظار بررسی (برای مشتری)',
									'customer_invoice' => 'فاکتور سفارش (برای مشتری)',
									'new_order'        => 'سفارش جدید (برای مدیر فروشگاه)',
								);
								foreach ( $email_types as $etype => $elabel ) :
									?>
									<a class="bap-btn bap-btn-outline bap-btn-sm" href="<?php echo esc_url( bap_action_url( 'order_resend_email', array( 'id' => $order_id, 'type' => $etype ) ) ); ?>" data-bap-confirm="<?php echo esc_attr( 'ایمیل «' . $elabel . '» برای سفارش #' . $order->get_order_number() . ' ارسال شود؟' ); ?>"><?php echo esc_html( $elabel ); ?></a>
								<?php endforeach; ?>
							</div>
							<div class="bap-help" style="margin-top:10px">اگر سرور ایمیل (SMTP/میل سرور) روی هاست فعال نباشد، ارسال انجام نمی‌شود؛ در آن صورت از افزونه SMTP استفاده کنید.</div>
						</div>
					</div>
				</div>
			</div>

			<!-- History timeline -->
			<div class="bap-card">
				<div class="bap-card-head">
					<div class="bap-card-title"><?php echo bap_icon( 'history', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> تاریخچه وضعیت و یادداشت‌ها</div>
				</div>
				<div class="bap-card-body">
					<?php if ( empty( $notes ) ) : ?>
						<div class="bap-empty" style="padding:18px"><div class="bap-empty-title">هنوز رویدادی ثبت نشده است</div></div>
					<?php else : ?>
						<div class="bap-timeline">
							<?php foreach ( $notes as $note ) : ?>
								<?php
								$is_customer = ! empty( $note->customer_note );
								$added_by    = 'system' === $note->added_by ? 'سیستم' : ( 'system' === (string) $note->added_by ? 'سیستم' : '' );
								$author      = '';
								if ( $note->added_by && 'system' !== $note->added_by ) {
									$author = get_userdata( $note->added_by );
								}
								?>
								<div class="bap-timeline-item">
									<span class="bap-timeline-dot<?php echo $is_customer ? ' is-customer' : ''; ?>"></span>
									<div class="bap-timeline-body">
										<div class="bap-timeline-text">
											<?php echo wp_kses_post( wpautop( $note->content ) ); ?>
										</div>
										<div class="bap-timeline-meta">
											<?php echo esc_html( bap_print_jalali_date( $note->date_created ? $note->date_created->getTimestamp() : 0, true ) ); ?>
											<?php if ( $is_customer ) : ?> • <span class="bap-badge tone-info" style="font-size:10px">یادداشت مشتری</span><?php endif; ?>
											<?php if ( $author instanceof WP_User ) : ?> • توسط <?php echo esc_html( $author->display_name ); ?><?php endif; ?>
										</div>
									</div>
								</div>
							<?php endforeach; ?>
						</div>
					<?php endif; ?>
				</div>
			</div>
		</div>

		<!-- Sidebar -->
		<div class="bap-col-4 bap-stack">
			<!-- Change status -->
			<div class="bap-card">
				<div class="bap-card-head"><div class="bap-card-title"><?php echo bap_icon( 'refresh', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> تغییر وضعیت سفارش</div></div>
				<div class="bap-card-body">
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="bap_action">
						<input type="hidden" name="do" value="order_status">
						<input type="hidden" name="order_id" value="<?php echo esc_attr( $order_id ); ?>">
						<?php echo bap_nonce_field( 'bap_admin_post' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						<div class="bap-field">
							<label class="bap-label" for="new_status">وضعیت جدید</label>
							<select id="new_status" name="new_status" class="bap-select">
								<?php foreach ( $status_labels as $sk => $sl ) : ?>
									<option value="<?php echo esc_attr( $sk ); ?>" <?php selected( $order->get_status(), $sk ); ?>><?php echo esc_html( $sl ); ?></option>
								<?php endforeach; ?>
							</select>
						</div>
						<div class="bap-field" style="margin-top:10px">
							<label class="bap-label" for="status_note">یادداشت همراه تغییر وضعیت (اختیاری)</label>
							<textarea id="status_note" name="status_note" class="bap-textarea" rows="2" placeholder="مثلاً: کد رهگیری مرسوله…"></textarea>
						</div>
						<div class="bap-field" style="margin-top:10px">
							<label class="bap-check"><input type="checkbox" name="notify_customer" value="1"> یادداشت برای مشتری ارسال شود</label>
						</div>
						<button type="submit" class="bap-btn bap-btn-accent bap-btn-block" style="margin-top:12px"><?php echo bap_icon( 'check', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> اعمال وضعیت جدید</button>
						<div class="bap-help" style="margin-top:8px">با تغییر وضعیت، ایمیل‌های استاندارد ووکامرس (طبق تنظیمات فروشگاه) ارسال و در صورت نیاز موجودی به‌روزرسانی می‌شود.</div>
					</form>
				</div>
			</div>

			<!-- Customer -->
			<div class="bap-card">
				<div class="bap-card-head"><div class="bap-card-title"><?php echo bap_icon( 'user', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> مشتری</div></div>
				<div class="bap-card-body">
					<?php
					$customer_name = bap_order_customer_name( $order );
					$customer_id   = $order->get_customer_id();
					?>
					<div class="bap-row" style="margin-bottom:10px">
						<span class="bap-avatar" style="width:40px;height:40px;font-size:15px"><?php echo esc_html( mb_substr( $customer_name, 0, 1 ) ); ?></span>
						<div>
							<div style="font-weight:700">
								<?php if ( $customer_id ) : ?>
									<a href="<?php echo esc_url( bap_url( 'customer', array( 'user' => $customer_id ) ) ); ?>"><?php echo esc_html( $customer_name ); ?></a>
								<?php else : ?>
									<?php echo esc_html( $customer_name ); ?>
								<?php endif; ?>
							</div>
							<div class="bap-help"><?php echo $customer_id ? 'مشتری ثبت‌نام‌شده' : 'خرید مهمان'; ?></div>
						</div>
					</div>
					<dl class="bap-kv">
						<dt>موبایل</dt>
						<dd dir="ltr"><?php echo $order->get_billing_phone() ? esc_html( bap_fa_digits( $order->get_billing_phone() ) ) : '—'; ?></dd>
						<dt>ایمیل</dt>
						<dd dir="ltr"><?php echo $order->get_billing_email() ? esc_html( $order->get_billing_email() ) : '—'; ?></dd>
						<?php if ( $customer_id ) : ?>
							<dt>تعداد کل سفارش‌ها</dt>
							<dd><?php echo esc_html( bap_fa_digits( wc_get_customer_order_count( $customer_id ) ) ); ?></dd>
							<dt>مجموع خرید</dt>
							<dd><?php echo wp_kses_post( wc_price( wc_get_customer_total_spent( $customer_id ) ) ); ?></dd>
						<?php endif; ?>
					</dl>
				</div>
			</div>

			<!-- Addresses -->
			<div class="bap-card">
				<div class="bap-card-head"><div class="bap-card-title"><?php echo bap_icon( 'truck', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> نشانی‌ها</div></div>
				<div class="bap-card-body">
					<h4 style="margin:0 0 6px;font-size:12.5px;color:var(--bap-text-3)">نشانی صورتحساب</h4>
					<div style="font-size:13px;line-height:1.9;margin-bottom:14px">
						<?php echo wp_kses_post( $order->get_formatted_billing_address() ? $order->get_formatted_billing_address() : 'ثبت نشده است.' ); ?>
					</div>
					<h4 style="margin:0 0 6px;font-size:12.5px;color:var(--bap-text-3)">نشانی ارسال</h4>
					<div style="font-size:13px;line-height:1.9">
						<?php echo wp_kses_post( $order->get_formatted_shipping_address() ? $order->get_formatted_shipping_address() : 'نشانی ارسال ثبت نشده است.' ); ?>
					</div>
					<?php if ( $order->get_customer_note() ) : ?>
						<h4 style="margin:14px 0 6px;font-size:12.5px;color:var(--bap-text-3)">یادداشت مشتری در زمان ثبت</h4>
						<div style="font-size:13px;line-height:1.9;background:var(--bap-warning-bg);border-radius:9px;padding:9px 11px"><?php echo esc_html( $order->get_customer_note() ); ?></div>
					<?php endif; ?>
				</div>
			</div>
		</div>
	</div>
</div>
