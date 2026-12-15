<?php
/**
 * Products list page.
 *
 * @package BagheriAdminPanel
 *
 * @var string $slug
 * @var array  $page
 * @var object $admin
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only filters.
$s         = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
$cat       = isset( $_GET['cat'] ) ? absint( wp_unslash( $_GET['cat'] ) ) : 0;
$stock     = isset( $_GET['stock'] ) ? sanitize_key( wp_unslash( $_GET['stock'] ) ) : '';
$min_price = isset( $_GET['min_price'] ) ? bap_sanitize_amount( wp_unslash( $_GET['min_price'] ) ) : '';
$max_price = isset( $_GET['max_price'] ) ? bap_sanitize_amount( wp_unslash( $_GET['max_price'] ) ) : '';
$status    = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : 'active';
$orderby   = isset( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : 'date';
$order     = isset( $_GET['order'] ) ? sanitize_key( wp_unslash( $_GET['order'] ) ) : 'desc';
$paged     = bap_paged();
$per       = bap_per_page( 20 );
// phpcs:enable

if ( ! in_array( $status, array( 'active', 'trash', 'publish', 'draft', 'pending', 'private' ), true ) ) {
	$status = 'active';
}
if ( ! in_array( $orderby, array( 'date', 'title', 'price', 'stock', 'sku', 'popularity' ), true ) ) {
	$orderby = 'date';
}
$order = 'asc' === strtolower( $order ) ? 'asc' : 'desc';

$result   = BAP_Module_Products::query(
	array(
		's'         => $s,
		'cat'       => $cat,
		'stock'     => $stock,
		'min_price' => $min_price,
		'max_price' => $max_price,
		'status'    => $status,
		'orderby'   => $orderby,
		'order'     => $order,
		'paged'     => $paged,
		'per'       => $per,
	)
);
$products = BAP_Module_Products::load_products( $result['ids'] );

$cats = get_terms(
	array(
		'taxonomy'   => 'product_cat',
		'hide_empty' => false,
		'number'     => 500,
	)
);
$cats = is_wp_error( $cats ) ? array() : $cats;

$base_url  = bap_url( 'products' );
$base_args = array_filter(
	array(
		's'         => $s,
		'cat'       => $cat ? $cat : '',
		'stock'     => $stock,
		'min_price' => $min_price,
		'max_price' => $max_price,
		'status'    => $status,
		'per_page'  => $per,
	),
	static function ( $v ) {
		return '' !== $v && null !== $v;
	}
);
$back_url = add_query_arg( array_merge( $base_args, array( 'orderby' => $orderby, 'order' => $order, 'paged' => $paged ) ), $base_url );

$counts = wp_count_posts( 'product' );
$status_tabs = array(
	'active'  => 'همه (فعال)',
	'publish' => 'منتشرشده',
	'draft'   => 'پیش‌نویس',
	'pending' => 'در انتظار بررسی',
	'private' => 'خصوصی',
	'trash'   => 'زباله‌دان',
);
$status_counts = array(
	'active'  => (int) ( isset( $counts->publish ) ? $counts->publish : 0 ) + (int) ( isset( $counts->draft ) ? $counts->draft : 0 ) + (int) ( isset( $counts->pending ) ? $counts->pending : 0 ) + (int) ( isset( $counts->private ) ? $counts->private : 0 ),
	'publish' => (int) ( isset( $counts->publish ) ? $counts->publish : 0 ),
	'draft'   => (int) ( isset( $counts->draft ) ? $counts->draft : 0 ),
	'pending' => (int) ( isset( $counts->pending ) ? $counts->pending : 0 ),
	'private' => (int) ( isset( $counts->private ) ? $counts->private : 0 ),
	'trash'   => (int) ( isset( $counts->trash ) ? $counts->trash : 0 ),
);
?>

<div id="bap-products-page">
	<div class="bap-guide">
		<?php echo bap_icon( 'info', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		<span>محصولات را جستجو، فیلتر و مدیریت کنید. برای ویرایش قیمت، موجودی، تصویر و متغیرها روی نام محصول کلیک کنید. عملیات گروهی با انتخاب چک‌باکس‌ها و نوار آبی پایین جدول انجام می‌شود.</span>
	</div>

	<div class="bap-card">
		<!-- Status tabs -->
		<div class="bap-toolbar" style="border-bottom:0;padding-bottom:0">
			<div class="bap-range-pills">
				<?php foreach ( $status_tabs as $tab_key => $tab_label ) : ?>
					<a href="<?php echo esc_url( add_query_arg( array_merge( $base_args, array( 'status' => $tab_key ) ), $base_url ) ); ?>" class="bap-range-pill<?php echo $status === $tab_key ? ' is-active' : ''; ?>">
						<?php echo esc_html( $tab_label ); ?> <span style="opacity:.65">(<?php echo esc_html( bap_fa_digits( $status_counts[ $tab_key ] ) ); ?>)</span>
					</a>
				<?php endforeach; ?>
			</div>
		</div>

		<!-- Filters -->
		<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="bap-toolbar">
			<input type="hidden" name="page" value="bagheri-products">
			<input type="hidden" name="status" value="<?php echo esc_attr( $status ); ?>">
			<input type="hidden" name="orderby" value="<?php echo esc_attr( $orderby ); ?>">
			<input type="hidden" name="order" value="<?php echo esc_attr( $order ); ?>">
			<div class="bap-toolbar-search">
				<?php echo bap_icon( 'search', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<input type="search" name="s" value="<?php echo esc_attr( $s ); ?>" class="bap-input" placeholder="جستجو: نام محصول، SKU یا شناسه…">
			</div>
			<select name="cat" class="bap-select" aria-label="دسته‌بندی">
				<option value="0">همه دسته‌ها</option>
				<?php foreach ( $cats as $term ) : ?>
					<option value="<?php echo esc_attr( $term->term_id ); ?>" <?php selected( $cat, $term->term_id ); ?>><?php echo esc_html( $term->name ); ?> (<?php echo esc_html( bap_fa_digits( $term->count ) ); ?>)</option>
				<?php endforeach; ?>
			</select>
			<select name="stock" class="bap-select" aria-label="وضعیت موجودی">
				<option value="">همه وضعیت‌های موجودی</option>
				<option value="instock" <?php selected( $stock, 'instock' ); ?>>موجود</option>
				<option value="outofstock" <?php selected( $stock, 'outofstock' ); ?>>ناموجود</option>
				<option value="onbackorder" <?php selected( $stock, 'onbackorder' ); ?>>پیش‌سفارش</option>
				<option value="lowstock" <?php selected( $stock, 'lowstock' ); ?>>کم‌موجودی</option>
			</select>
			<input type="text" name="min_price" value="<?php echo esc_attr( $min_price ); ?>" class="bap-input" style="width:110px" placeholder="قیمت از" inputmode="numeric" aria-label="حداقل قیمت">
			<input type="text" name="max_price" value="<?php echo esc_attr( $max_price ); ?>" class="bap-input" style="width:110px" placeholder="تا" inputmode="numeric" aria-label="حداکثر قیمت">
			<select name="orderby" class="bap-select" aria-label="مرتب‌سازی" onchange="this.form.submit()">
				<option value="date" <?php selected( $orderby, 'date' ); ?>>تاریخ ایجاد</option>
				<option value="title" <?php selected( $orderby, 'title' ); ?>>نام محصول</option>
				<option value="price" <?php selected( $orderby, 'price' ); ?>>قیمت</option>
				<option value="stock" <?php selected( $orderby, 'stock' ); ?>>موجودی</option>
				<option value="sku" <?php selected( $orderby, 'sku' ); ?>>SKU</option>
				<option value="popularity" <?php selected( $orderby, 'popularity' ); ?>>پرفروش‌ترین</option>
			</select>
			<select name="order" class="bap-select" aria-label="جهت مرتب‌سازی" onchange="this.form.submit()">
				<option value="desc" <?php selected( $order, 'desc' ); ?>>نزولی</option>
				<option value="asc" <?php selected( $order, 'asc' ); ?>>صعودی</option>
			</select>
			<button type="submit" class="bap-btn bap-btn-primary bap-btn-sm"><?php echo bap_icon( 'filter', 15 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> اعمال فیلتر</button>
			<?php if ( $s || $cat || $stock || $min_price || $max_price ) : ?>
				<a href="<?php echo esc_url( add_query_arg( array( 'page' => 'bagheri-products', 'status' => $status ), admin_url( 'admin.php' ) ) ); ?>" class="bap-btn bap-btn-ghost bap-btn-sm">حذف فیلترها</a>
			<?php endif; ?>
		</form>

		<!-- Bulk + table -->
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="bap-products-form">
			<input type="hidden" name="action" value="bap_action">
			<input type="hidden" name="do" value="products_bulk">
			<?php echo bap_nonce_field( 'bap_admin_post' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<input type="hidden" name="back_url" value="<?php echo esc_attr( $back_url ); ?>">

			<div class="bap-bulkbar" data-bap-bulkbar>
				<span class="bap-bulk-count">۰ مورد انتخاب شد</span>
				<select name="bulk_action" data-bap-bulk-action aria-label="عملیات گروهی">
					<option value="">— عملیات گروهی —</option>
					<?php if ( 'trash' === $status ) : ?>
						<option value="restore">بازیابی به پیش‌نویس</option>
						<option value="delete">حذف کامل</option>
					<?php else : ?>
						<option value="publish">انتشار</option>
						<option value="draft">تبدیل به پیش‌نویس</option>
						<option value="price_percent">تغییر درصدی قیمت</option>
						<option value="trash">انتقال به زباله‌دان</option>
					<?php endif; ?>
				</select>
				<input type="text" name="bulk_price_percent" class="bap-input" style="height:34px;min-height:34px;width:110px;font-size:12.5px" placeholder="درصد مثلاً 10 یا 10-" aria-label="درصد تغییر قیمت">
				<button type="submit" class="bap-btn bap-btn-accent">اجرای عملیات</button>
			</div>

			<div class="bap-table-wrap">
				<table class="bap-table" data-bap-bulk-table>
					<thead>
						<tr>
							<th class="col-check"><input type="checkbox" data-bap-check-all aria-label="انتخاب همه"></th>
							<th style="width:52px"></th>
							<th><?php echo bap_sort_header( 'title', 'نام محصول', $orderby, $order, $base_url, array_merge( $base_args, array( 'status' => $status ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></th>
							<th>SKU</th>
							<th><?php echo bap_sort_header( 'price', 'قیمت', $orderby, $order, $base_url, array_merge( $base_args, array( 'status' => $status ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></th>
							<th><?php echo bap_sort_header( 'stock', 'موجودی', $orderby, $order, $base_url, array_merge( $base_args, array( 'status' => $status ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></th>
							<th>دسته‌بندی</th>
							<th>وضعیت انتشار</th>
							<th>تاریخ</th>
							<th class="col-actions">عملیات</th>
						</tr>
					</thead>
					<tbody>
						<?php if ( empty( $products ) ) : ?>
							<tr>
								<td colspan="10">
									<div class="bap-empty">
										<div class="bap-empty-icon"><?php echo bap_icon( 'products', 30 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
										<div class="bap-empty-title"><?php echo esc_html( $s || $cat || $stock || $min_price || $max_price ? 'محصولی با این فیلترها پیدا نشد' : 'هنوز محصولی ثبت نشده است' ); ?></div>
										<div class="bap-empty-text"><?php echo esc_html( $s || $cat || $stock || $min_price || $max_price ? 'فیلترها را تغییر دهید یا جستجو را پاک کنید.' : 'با دکمه «افزودن محصول» اولین محصول را ثبت کنید.' ); ?></div>
									</div>
								</td>
							</tr>
						<?php endif; ?>
						<?php foreach ( $products as $product ) : ?>
							<?php
							$pid     = $product->get_id();
							$pstatus = $product->get_status();
							$thumb   = $product->get_image_id() ? wp_get_attachment_image_url( $product->get_image_id(), 'thumbnail' ) : '';
							$terms   = get_the_terms( $pid, 'product_cat' );
							$terms   = is_wp_error( $terms ) || ! $terms ? array() : $terms;
							$state   = bap_product_stock_state( $product );
							$type_labels = array(
								'simple'    => 'ساده',
								'variable'  => 'متغیر',
								'grouped'   => 'گروهی',
								'external'  => 'خارجی',
								'variation' => 'متغیر',
							);
							$status_labels = array(
								'publish' => array( 'منتشرشده', 'success' ),
								'draft'   => array( 'پیش‌نویس', 'neutral' ),
								'pending' => array( 'در انتظار بررسی', 'warning' ),
								'private' => array( 'خصوصی', 'info' ),
								'trash'   => array( 'زباله‌دان', 'danger' ),
							);
							$sl = isset( $status_labels[ $pstatus ] ) ? $status_labels[ $pstatus ] : array( $pstatus, 'neutral' );
							?>
							<tr>
								<td class="col-check"><input type="checkbox" name="ids[]" value="<?php echo esc_attr( $pid ); ?>" aria-label="انتخاب <?php echo esc_attr( $product->get_name() ); ?>"></td>
								<td>
									<?php if ( $thumb ) : ?>
										<img class="bap-thumb" src="<?php echo esc_url( $thumb ); ?>" alt="" loading="lazy" width="42" height="42">
									<?php else : ?>
										<span class="bap-thumb-placeholder"><?php echo bap_icon( 'box', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
									<?php endif; ?>
								</td>
								<td>
									<a class="row-title" href="<?php echo esc_url( bap_url( 'product-edit', array( 'id' => $pid ) ) ); ?>"><?php echo esc_html( $product->get_name() ); ?></a>
									<div class="row-sub">شناسه: <?php echo esc_html( bap_fa_digits( $pid ) ); ?> • نوع: <?php echo esc_html( isset( $type_labels[ $product->get_type() ] ) ? $type_labels[ $product->get_type() ] : $product->get_type() ); ?><?php echo $product->get_featured() ? ' • ★ ویژه' : ''; ?></div>
								</td>
								<td class="num text-muted">
									<span data-bap-sku-display><?php echo $product->get_sku() ? esc_html( $product->get_sku() ) : '—'; ?></span>
									<?php if ( $product->is_type( 'simple' ) && 'trash' !== $pstatus && current_user_can( 'bap_manage_products' ) && current_user_can( 'edit_post', $pid ) ) : ?>
										<div data-bap-quick-sku data-product-id="<?php echo esc_attr( $pid ); ?>" data-original="<?php echo esc_attr( $product->get_sku( 'edit' ) ); ?>" style="margin-top:6px;display:flex;gap:4px;align-items:center">
											<input type="text" class="bap-input" value="<?php echo esc_attr( $product->get_sku( 'edit' ) ); ?>" maxlength="100" aria-label="شناسه کالا <?php echo esc_attr( $product->get_name() ); ?>" placeholder="شناسه کالا" style="width:100px;min-width:0;height:30px;min-height:30px" dir="ltr">
											<button type="button" class="bap-btn bap-btn-outline bap-btn-sm" data-bap-save-sku aria-label="ذخیره شناسه <?php echo esc_attr( $product->get_name() ); ?>">ثبت</button>
										</div>
									<?php endif; ?>
								</td>
								<td class="num">
									<div data-bap-price-display>
									<?php if ( $product->is_type( 'variable' ) ) : ?>
										<?php echo wp_kses_post( bap_price( $product->get_price() ) ); ?>
										<div class="row-sub">از <?php echo wp_kses_post( bap_price( $product->get_variation_price( 'min', true ) ) ); ?></div>
									<?php elseif ( $product->is_type( 'grouped' ) ) : ?>
										<span class="text-muted">بسته‌ای</span>
									<?php else : ?>
										<?php if ( $product->is_on_sale() && '' !== $product->get_sale_price() ) : ?>
											<del class="text-muted" style="font-size:11.5px"><?php echo wp_kses_post( bap_price( $product->get_regular_price() ) ); ?></del><br>
											<strong style="color:var(--bap-danger)"><?php echo wp_kses_post( bap_price( $product->get_sale_price() ) ); ?></strong>
										<?php else : ?>
											<?php echo '' !== $product->get_price() ? wp_kses_post( bap_price( $product->get_price() ) ) : '<span class="text-muted">قیمت ندارد</span>'; ?>
										<?php endif; ?>
									<?php endif; ?>
									</div>
									<?php if ( $product->is_type( 'simple' ) && 'trash' !== $pstatus && current_user_can( 'bap_manage_products' ) && current_user_can( 'edit_post', $pid ) ) : ?>
										<div data-bap-quick-price data-product-id="<?php echo esc_attr( $pid ); ?>" data-original="<?php echo esc_attr( $product->get_regular_price( 'edit' ) ); ?>" style="margin-top:6px;display:flex;gap:4px;align-items:center">
											<input type="text" class="bap-input" inputmode="decimal" value="<?php echo esc_attr( $product->get_regular_price( 'edit' ) ); ?>" aria-label="قیمت اصلی <?php echo esc_attr( $product->get_name() ); ?>" placeholder="قیمت اصلی" style="width:100px;min-width:0;height:30px;min-height:30px" dir="ltr">
											<button type="button" class="bap-btn bap-btn-outline bap-btn-sm" data-bap-save-price aria-label="ذخیره قیمت <?php echo esc_attr( $product->get_name() ); ?>">ثبت</button>
										</div>
									<?php endif; ?>
								</td>
								<td>
									<span class="bap-badge tone-<?php echo esc_attr( $state['tone'] ); ?>"><?php echo esc_html( $state['label'] ); ?></span>
									<?php if ( $product->managing_stock() && null !== $product->get_stock_quantity() && ! $product->is_type( 'variable' ) ) : ?>
										<div class="row-sub"><span data-bap-stock-qty><?php echo esc_html( bap_fa_digits( wc_format_localized_decimal( $product->get_stock_quantity() ) ) ); ?></span> عدد</div>
										<?php if ( $product->is_type( 'simple' ) && 'trash' !== $pstatus && current_user_can( 'bap_manage_inventory' ) && current_user_can( 'edit_post', $pid ) ) : ?>
											<div data-bap-quick-stock data-product-id="<?php echo esc_attr( $pid ); ?>" data-qty="<?php echo esc_attr( $product->get_stock_quantity() ); ?>" style="margin-top:6px;display:flex;gap:4px">
												<button type="button" class="bap-btn bap-btn-outline bap-btn-sm" data-bap-stock-change="decrease" aria-label="کاهش یک عدد از موجودی <?php echo esc_attr( $product->get_name() ); ?>">−۱</button>
												<button type="button" class="bap-btn bap-btn-outline bap-btn-sm" data-bap-stock-change="increase" aria-label="افزایش یک عدد به موجودی <?php echo esc_attr( $product->get_name() ); ?>">+۱</button>
											</div>
										<?php endif; ?>
									<?php endif; ?>
								</td>
								<td>
									<?php if ( $terms ) : ?>
										<?php echo esc_html( implode( '، ', wp_list_pluck( $terms, 'name' ) ) ); ?>
									<?php else : ?>
										<span class="text-muted">بدون دسته</span>
									<?php endif; ?>
								</td>
								<td><span class="bap-badge tone-<?php echo esc_attr( $sl[1] ); ?> is-dot"><?php echo esc_html( $sl[0] ); ?></span></td>
								<td class="text-muted">
									<?php echo esc_html( bap_format_date( $product->get_date_created() ? $product->get_date_created()->getTimestamp() : 0 ) ); ?>
								</td>
								<td class="col-actions">
									<a class="bap-icon-action" href="<?php echo esc_url( bap_url( 'product-edit', array( 'id' => $pid ) ) ); ?>" title="ویرایش" aria-label="ویرایش"><?php echo bap_icon( 'edit', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></a>
									<?php if ( 'trash' === $pstatus ) : ?>
										<a class="bap-icon-action" href="<?php echo esc_url( bap_action_url( 'product_restore', array( 'id' => $pid ) ) ); ?>" title="بازیابی" aria-label="بازیابی"><?php echo bap_icon( 'undo', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></a>
										<a class="bap-icon-action danger" href="<?php echo esc_url( bap_action_url( 'product_delete', array( 'id' => $pid ) ) ); ?>" data-bap-confirm="این محصول برای همیشه حذف می‌شود. آیا مطمئن هستید؟" data-bap-danger title="حذف کامل" aria-label="حذف کامل"><?php echo bap_icon( 'trash', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></a>
									<?php else : ?>
										<a class="bap-icon-action" target="_blank" rel="noopener" href="<?php echo esc_url( get_permalink( $pid ) ); ?>" title="مشاهده در سایت" aria-label="مشاهده در سایت"><?php echo bap_icon( 'eye', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></a>
										<a class="bap-icon-action" href="<?php echo esc_url( bap_action_url( 'product_duplicate', array( 'id' => $pid ) ) ); ?>" title="کپی محصول" aria-label="کپی محصول"><?php echo bap_icon( 'copy', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></a>
										<a class="bap-icon-action danger" href="<?php echo esc_url( bap_action_url( 'product_trash', array( 'id' => $pid ) ) ); ?>" data-bap-confirm="این محصول به زباله‌دان منتقل می‌شود. ادامه می‌دهید؟" title="انتقال به زباله‌دان" aria-label="انتقال به زباله‌دان"><?php echo bap_icon( 'trash', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></a>
									<?php endif; ?>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		</form>

		<?php
		BAP_Template::load_template(
			'components/pagination.php',
			array(
				'total'   => $result['total'],
				'paged'   => $paged,
				'per'     => $per,
				'baseUrl' => $base_url,
				'args'    => array_merge( $base_args, array( 'orderby' => $orderby, 'order' => $order ) ),
			)
		);
		?>
	</div>
</div>
