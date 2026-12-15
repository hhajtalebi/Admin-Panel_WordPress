<?php
/**
 * Suppliers & Purchase Orders (Goods Receipt) page template.
 *
 * @package BagheriAdminPanel
 */

defined( 'ABSPATH' ) || exit;

if ( ! BAP_Capabilities::user_can( 'bap_manage_inventory' ) ) {
	wp_die( esc_html__( 'دسترسی غیرمجاز', 'bagheri-admin-panel' ), '', array( 'response' => 403 ) );
}

$tab = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : 'purchases';
$suppliers_res = BAP_Suppliers::query_suppliers( array( 'limit' => 100 ) );
$suppliers = $suppliers_res['rows'];
$purchases_res = BAP_Suppliers::query_purchase_orders( array( 'limit' => 30 ) );
$purchases = $purchases_res['rows'];
?>

<?php
$export_type = 'suppliers' === $tab ? 'suppliers' : 'purchases';
$csv_url  = wp_nonce_url( bap_admin_post_url( 'bap_export', array( 'type' => $export_type ) ), 'bap_export_' . $export_type, '_wpnonce' );
$xlsx_url = wp_nonce_url( bap_admin_post_url( 'bap_export', array( 'type' => $export_type, 'format' => 'xlsx' ) ), 'bap_export_' . $export_type, '_wpnonce' );
?>
<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:20px;border-bottom:1px solid #e2e8f0;padding-bottom:10px;">
	<div class="bap-tabs" style="display:flex;gap:10px;">
		<a href="<?php echo esc_url( bap_url( 'suppliers', array( 'tab' => 'purchases' ) ) ); ?>" class="bap-btn <?php echo 'purchases' === $tab ? 'bap-btn-primary' : 'bap-btn-outline'; ?>">فاکتورهای خرید و ورود کالا</a>
		<a href="<?php echo esc_url( bap_url( 'suppliers', array( 'tab' => 'suppliers' ) ) ); ?>" class="bap-btn <?php echo 'suppliers' === $tab ? 'bap-btn-primary' : 'bap-btn-outline'; ?>">فهرست تأمین‌کنندگان</a>
	</div>
	<div style="display:flex;gap:8px;">
		<a class="bap-btn bap-btn-outline bap-btn-sm" href="<?php echo esc_url( $csv_url ); ?>"><?php echo bap_icon( 'download', 14 ); ?> خروجی CSV</a>
		<a class="bap-btn bap-btn-outline bap-btn-sm" href="<?php echo esc_url( $xlsx_url ); ?>"><?php echo bap_icon( 'download', 14 ); ?> خروجی Excel</a>
	</div>
</div>

<?php if ( 'suppliers' === $tab ) : ?>
<div class="bap-grid cols-12">
	<div class="bap-col-8">
		<div class="bap-card">
			<div class="bap-card-head"><div class="bap-card-title">تأمین‌کنندگان ثبت‌شده</div></div>
			<div class="bap-table-wrap">
				<table class="bap-table">
					<thead>
						<tr><th>نام</th><th>شرکت</th><th>تلفن</th><th>ایمیل</th><th>آدرس</th></tr>
					</thead>
					<tbody>
						<?php if ( empty( $suppliers ) ) : ?>
							<tr><td colspan="5" style="text-align:center;padding:20px;" class="text-muted">هنوز هیچ تأمین‌کننده‌ای ثبت نشده است.</td></tr>
						<?php else : ?>
							<?php foreach ( $suppliers as $s ) : ?>
								<tr>
									<td><strong><?php echo esc_html( $s['name'] ); ?></strong></td>
									<td><?php echo esc_html( $s['company'] ? $s['company'] : '—' ); ?></td>
									<td dir="ltr" style="text-align:right"><?php echo esc_html( bap_fa_digits( $s['phone'] ) ); ?></td>
									<td><?php echo esc_html( $s['email'] ? $s['email'] : '—' ); ?></td>
									<td><?php echo esc_html( $s['address'] ? $s['address'] : '—' ); ?></td>
								</tr>
							<?php endforeach; ?>
						<?php endif; ?>
					</tbody>
				</table>
			</div>
		</div>
	</div>

	<div class="bap-col-4">
		<div class="bap-card">
			<div class="bap-card-head"><div class="bap-card-title">افزودن تأمین‌کننده جدید</div></div>
			<div class="bap-card-body">
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="bap_action">
					<input type="hidden" name="do" value="supplier_save">
					<?php echo bap_nonce_field( 'bap_admin_post' ); ?>

					<label class="bap-field" style="margin-bottom:12px;">
						<span class="bap-label">نام و نام خانوادگی مسئول *</span>
						<input type="text" name="name" class="bap-input" required>
					</label>

					<label class="bap-field" style="margin-bottom:12px;">
						<span class="bap-label">نام شرکت / بازرگانی</span>
						<input type="text" name="company" class="bap-input">
					</label>

					<label class="bap-field" style="margin-bottom:12px;">
						<span class="bap-label">شماره تماس</span>
						<input type="tel" name="phone" class="bap-input" dir="ltr">
					</label>

					<label class="bap-field" style="margin-bottom:12px;">
						<span class="bap-label">ایمیل</span>
						<input type="email" name="email" class="bap-input" dir="ltr">
					</label>

					<label class="bap-field" style="margin-bottom:12px;">
						<span class="bap-label">نشانی</span>
						<textarea name="address" class="bap-input" rows="2"></textarea>
					</label>

					<label class="bap-field" style="margin-bottom:12px;">
						<span class="bap-label">یادداشت داخلی</span>
						<textarea name="notes" class="bap-input" rows="2"></textarea>
					</label>

					<button type="submit" class="bap-btn bap-btn-accent bap-btn-block">ثبت تأمین‌کننده</button>
				</form>
			</div>
		</div>
	</div>
</div>

<?php else : ?>

<!-- Purchases Tab -->
<div class="bap-grid cols-12">
	<div class="bap-col-8">
		<div class="bap-card">
			<div class="bap-card-head"><div class="bap-card-title">فاکتورهای خرید ثبت‌شده (ورود کالا)</div></div>
			<div class="bap-table-wrap">
				<table class="bap-table">
					<thead>
						<tr><th>شماره سفارش خرید</th><th>تأمین‌کننده</th><th>شماره فاکتور مبدأ</th><th>مبلغ کل</th><th>وضعیت</th><th>تاریخ</th></tr>
					</thead>
					<tbody>
						<?php if ( empty( $purchases ) ) : ?>
							<tr><td colspan="6" style="text-align:center;padding:20px;" class="text-muted">هنوز هیچ فاکتور خریدی ثبت نشده است.</td></tr>
						<?php else : ?>
							<?php foreach ( $purchases as $p ) : ?>
								<tr>
									<td><strong><?php echo esc_html( $p['order_number'] ); ?></strong></td>
									<td><?php echo esc_html( $p['supplier_name'] ? $p['supplier_name'] : '—' ); ?></td>
									<td><?php echo esc_html( $p['invoice_ref'] ? $p['invoice_ref'] : '—' ); ?></td>
									<td class="num"><?php echo wp_kses_post( bap_price( $p['total_cost'] ) ); ?></td>
									<td><span class="bap-badge tone-success">تحویل و ثبت انبار</span></td>
									<td class="text-muted"><?php echo esc_html( bap_format_date( strtotime( $p['created_gmt'] . ' UTC' ) ) ); ?></td>
								</tr>
							<?php endforeach; ?>
						<?php endif; ?>
					</tbody>
				</table>
			</div>
		</div>
	</div>

	<div class="bap-col-4">
		<div class="bap-card">
			<div class="bap-card-head"><div class="bap-card-title">ثبت ورود کالای جدید به انبار</div></div>
			<div class="bap-card-body">
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="bap_action">
					<input type="hidden" name="do" value="purchase_order_save">
					<?php echo bap_nonce_field( 'bap_admin_post' ); ?>

					<label class="bap-field" style="margin-bottom:12px;">
						<span class="bap-label">انتخاب تأمین‌کننده</span>
						<select name="supplier_id" class="bap-input">
							<option value="0">بدون انتخاب / متفرقه</option>
							<?php foreach ( $suppliers as $s ) : ?>
								<option value="<?php echo esc_attr( $s['id'] ); ?>"><?php echo esc_html( $s['name'] . ( $s['company'] ? ' (' . $s['company'] . ')' : '' ) ); ?></option>
							<?php endforeach; ?>
						</select>
					</label>

					<label class="bap-field" style="margin-bottom:12px;">
						<span class="bap-label">شماره فاکتور / حواله خرید</span>
						<input type="text" name="invoice_ref" class="bap-input" placeholder="مثلاً: فاکتور ۱۴۰۵-۸۷۲">
					</label>

					<div style="border:1px dashed #cbd5e1;padding:10px;border-radius:6px;margin-bottom:12px;background:#f8fafc;">
						<span class="bap-label" style="display:block;margin-bottom:8px;font-weight:bold;">اقلام ورودی کالا</span>
						<div id="bap-po-items-list">
							<div class="bap-po-row" style="margin-bottom:10px;padding-bottom:10px;border-bottom:1px solid #e2e8f0;">
								<label class="bap-field" style="margin-bottom:6px;">
									<span class="bap-label">شناسه محصول (ID)</span>
									<input type="number" name="product_id[]" class="bap-input" required placeholder="شناسه عددی محصول">
								</label>
								<div style="display:flex;gap:6px;">
									<label class="bap-field" style="flex:1;">
										<span class="bap-label">تعداد ورودی</span>
										<input type="number" step="any" name="quantity[]" class="bap-input" required placeholder="تعداد">
									</label>
									<label class="bap-field" style="flex:1;">
										<span class="bap-label">بهای خرید واحد</span>
										<input type="number" step="any" name="unit_cost[]" class="bap-input" placeholder="تومان">
									</label>
								</div>
							</div>
						</div>
					</div>

					<label class="bap-field" style="margin-bottom:12px;">
						<span class="bap-label">توضیحات و یادداشت</span>
						<textarea name="notes" class="bap-input" rows="2"></textarea>
					</label>

					<button type="submit" class="bap-btn bap-btn-accent bap-btn-block">افزایش موجودی و ثبت خرید</button>
				</form>
			</div>
		</div>
	</div>
</div>
<?php endif; ?>
