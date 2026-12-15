<?php
/**
 * Product add/edit page.
 *
 * @package BagheriAdminPanel
 *
 * @var string $slug
 * @var array  $page
 * @var object $admin
 */

defined( 'ABSPATH' ) || exit;

// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- routing param.
$product_id = isset( $_GET['id'] ) ? absint( wp_unslash( $_GET['id'] ) ) : 0;
$product    = $product_id ? wc_get_product( $product_id ) : null;
$is_new     = ! $product;

if ( ! $is_new && $product instanceof WC_Product_Variation ) {
	// Variations are edited on their parent page; redirect to the parent.
	$product_id = $product->get_parent_id();
	$product    = wc_get_product( $product_id );
}

if ( ! $is_new && ! $product ) {
	echo '<div class="bap-card"><div class="bap-empty"><div class="bap-empty-icon">' . bap_icon( 'warning', 30 ) . '</div><div class="bap-empty-title">محصول یافت نشد</div><div class="bap-empty-text">شناسه محصول در سیستم موجود نیست یا حذف شده است.</div><div style="margin-top:14px"><a class="bap-btn bap-btn-primary" href="' . esc_url( bap_url( 'products' ) ) . '">بازگشت به فهرست محصولات</a></div></div></div>';
	return;
}

$type = $is_new ? 'simple' : $product->get_type();
if ( ! in_array( $type, array( 'simple', 'variable', 'grouped', 'external' ), true ) ) {
	$type = 'simple';
}

$name          = $is_new ? '' : $product->get_name();
$description   = $is_new ? '' : $product->get_description();
$short_desc    = $is_new ? '' : $product->get_short_description();
$status        = $is_new ? 'publish' : $product->get_status();
$sku           = $is_new ? '' : $product->get_sku();
$regular_price = $is_new ? '' : $product->get_regular_price( 'edit' );
$sale_price    = $is_new ? '' : $product->get_sale_price( 'edit' );
$sale_from     = ( ! $is_new && $product->get_date_on_sale_from( 'edit' ) ) ? $product->get_date_on_sale_from( 'edit' )->date( 'Y-m-d' ) : '';
$sale_to       = ( ! $is_new && $product->get_date_on_sale_to( 'edit' ) ) ? $product->get_date_on_sale_to( 'edit' )->date( 'Y-m-d' ) : '';
$manage_stock  = $is_new ? false : $product->get_manage_stock();
$stock_qty     = ( ! $is_new && $product->get_stock_quantity( 'edit' ) !== null ) ? $product->get_stock_quantity( 'edit' ) : '';
$low_stock     = ( ! $is_new && '' !== $product->get_low_stock_amount( 'edit' ) ) ? $product->get_low_stock_amount( 'edit' ) : '';
$stock_status  = $is_new ? 'instock' : $product->get_stock_status( 'edit' );
$backorders    = $is_new ? 'no' : $product->get_backorders( 'edit' );
$sold_ind      = $is_new ? false : $product->get_sold_individually();
$virtual       = $is_new ? false : $product->get_virtual();
$weight        = $is_new ? '' : $product->get_weight( 'edit' );
$length        = $is_new ? '' : $product->get_length( 'edit' );
$width         = $is_new ? '' : $product->get_width( 'edit' );
$height        = $is_new ? '' : $product->get_height( 'edit' );
$featured      = $is_new ? false : $product->get_featured();
$visibility    = $is_new ? 'visible' : $product->get_catalog_visibility( 'edit' );
$image_id      = $is_new ? 0 : $product->get_image_id( 'edit' );
$gallery_ids   = $is_new ? array() : $product->get_gallery_image_ids( 'edit' );
$cat_ids       = $is_new ? array() : $product->get_category_ids( 'edit' );
$tag_names     = $is_new ? array() : wp_get_post_terms( $product_id, 'product_tag', array( 'fields' => 'names' ) );
$tag_names     = is_wp_error( $tag_names ) ? array() : $tag_names;
$upsell_ids    = $is_new ? array() : $product->get_upsell_ids( 'edit' );
$cross_ids     = $is_new ? array() : $product->get_cross_sell_ids( 'edit' );
$product_url   = ( ! $is_new && $type === 'external' ) ? $product->get_product_url( 'edit' ) : '';
$button_text   = ( ! $is_new && $type === 'external' ) ? $product->get_button_text( 'edit' ) : '';
$grouped_ids   = ( ! $is_new && $type === 'grouped' ) ? $product->get_children( 'edit' ) : array();

$all_cats = get_terms(
	array(
		'taxonomy'   => 'product_cat',
		'hide_empty' => false,
		'number'     => 500,
	)
);
$all_cats = is_wp_error( $all_cats ) ? array() : $all_cats;

// Build a simple hierarchical display: indent children by parent.
$cats_by_parent = array();
foreach ( $all_cats as $term ) {
	$cats_by_parent[ (int) $term->parent ][] = $term;
}
$ordered_cats = array();
$walk = static function ( $parent, $depth ) use ( &$walk, &$ordered_cats, $cats_by_parent ) {
	if ( empty( $cats_by_parent[ $parent ] ) ) {
		return;
	}
	foreach ( $cats_by_parent[ $parent ] as $term ) {
		$ordered_cats[] = array( 'term' => $term, 'depth' => $depth );
		$walk( (int) $term->term_id, $depth + 1 );
	}
};
$walk( 0, 0 );
if ( count( $ordered_cats ) < count( $all_cats ) ) {
	foreach ( $all_cats as $term ) {
		$found = false;
		foreach ( $ordered_cats as $oc ) {
			if ( (int) $oc['term']->term_id === (int) $term->term_id ) {
				$found = true;
				break;
			}
		}
		if ( ! $found ) {
			$ordered_cats[] = array( 'term' => $term, 'depth' => 0 );
		}
	}
}

$existing_attrs = ( ! $is_new && $type === 'variable' ) ? $product->get_attributes( 'edit' ) : array();
$global_attrs   = wc_get_attribute_taxonomies();

// Children info for grouped product input (IDs + names).
$grouped_names = array();
foreach ( (array) $grouped_ids as $gid ) {
	$gp = wc_get_product( $gid );
	if ( $gp ) {
		$grouped_names[] = $gid . ' (' . $gp->get_name() . ')';
	}
}

$currency = html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' );

$status_options = array(
	'publish' => 'منتشرشده',
	'draft'   => 'پیش‌نویس',
	'pending' => 'در انتظار بررسی',
	'private' => 'خصوصی',
);
$vis_options = array(
	'visible'   => 'نمایش در فروشگاه و جستجو',
	'catalog'   => 'نمایش فقط در فروشگاه',
	'search'    => 'نمایش فقط در نتایج جستجو',
	'hidden'    => 'مخفی',
);
?>

<div class="bap-guide">
	<?php echo bap_icon( 'info', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
	<span><?php echo $is_new ? 'برای ساخت محصول جدید، نام و حداقل یکی از اطلاعات قیمت یا موجودی را وارد کنید. محصولات متغیر دارای چند ویژگی (مثل اندازه یا رنگ) هستند که هر ترکیب، متغیر مستقل با قیمت و موجودی خودش می‌شود.' : 'در حال ویرایش «' . esc_html( $name ) . '» (شناسه ' . esc_html( bap_fa_digits( $product_id ) ) . '). تغییرات پس از ذخیره بلافاصله در فروشگاه اعمال می‌شود و در گزارش فعالیت ثبت می‌گردد.'; ?></span>
</div>

<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="bap-product-form" enctype="multipart/form-data">
	<input type="hidden" name="action" value="bap_action">
	<input type="hidden" name="do" value="product_save">
	<input type="hidden" name="product_id" value="<?php echo esc_attr( $product_id ); ?>">
	<?php echo bap_nonce_field( 'bap_admin_post' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>

	<div class="bap-grid cols-12">
		<!-- Main column -->
		<div class="bap-col-8 bap-stack">

			<div class="bap-form-section">
				<div class="bap-form-section-head">
					<span class="bap-form-section-title">اطلاعات اصلی محصول</span>
				</div>
				<div class="bap-form-section-body">
					<div class="bap-form-grid">
						<div class="bap-field span-8">
							<label class="bap-label" for="product_name">نام محصول <span class="req">*</span></label>
							<input type="text" id="product_name" name="product_name" class="bap-input" value="<?php echo esc_attr( $name ); ?>" required>
							<div class="bap-help">نام کامل محصول که در فروشگاه نمایش داده می‌شود.</div>
						</div>
						<div class="bap-field span-4">
							<label class="bap-label" for="product_type">نوع محصول</label>
							<select id="product_type" name="product_type" class="bap-select">
								<option value="simple" <?php selected( $type, 'simple' ); ?>>محصول ساده</option>
								<option value="variable" <?php selected( $type, 'variable' ); ?>>محصول متغیر</option>
								<option value="grouped" <?php selected( $type, 'grouped' ); ?>>محصول گروهی (بسته‌ای)</option>
								<option value="external" <?php selected( $type, 'external' ); ?>>محصول خارجی / وابسته</option>
							</select>
						</div>
						<div class="bap-field">
							<label class="bap-label">توضیحات کامل</label>
							<?php
							wp_editor( $description, 'product_description', array(
								'textarea_name' => 'product_description',
								'textarea_rows' => 14,
								'media_buttons' => true,
								'quicktags' => true,
								'tinymce' => array(
									'toolbar1' => 'formatselect,fontselect,fontsizeselect,bold,italic,underline,strikethrough,bullist,numlist,blockquote,alignright,aligncenter,alignleft,link,unlink,wp_more,wp_adv',
									'toolbar2' => 'forecolor,backcolor,removeformat,charmap,outdent,indent,undo,redo,pastetext,fullscreen,wp_help',
									'font_formats' => 'پیش‌فرض قالب=inherit;وزیرمتن=Vazirmatn;Tahoma=Tahoma;Arial=Arial;Georgia=Georgia;Times New Roman=Times New Roman',
									'content_css' => get_stylesheet_uri() . ',' . BAP_PLUGIN_URL . 'assets/css/fonts.css',
								),
							) );
							?>
							<div class="bap-help">فونت پیش‌فرض و ظاهر نهایی را قالب فروشگاه تعیین می‌کند؛ فونت‌های انتخابی باید در قالب نیز در دسترس باشند.</div>
						</div>
						<div class="bap-field">
							<label class="bap-label">توضیح کوتاه</label>
							<textarea name="product_short_description" class="bap-textarea" rows="3"><?php echo esc_textarea( $short_desc ); ?></textarea>
							<div class="bap-help">در کارت محصول و فهرست‌ها نمایش داده می‌شود.</div>
						</div>
					</div>
				</div>
			</div>

			<!-- Simple pricing -->
			<div class="bap-form-section" data-bap-type-panel="simple,external">
				<div class="bap-form-section-head">
					<span class="bap-form-section-title">قیمت‌گذاری</span>
				</div>
				<div class="bap-form-section-body">
					<div class="bap-form-grid">
						<div class="bap-field span-4">
							<label class="bap-label" for="regular_price">قیمت اصلی (<?php echo esc_html( $currency ); ?>)</label>
							<input type="text" id="regular_price" name="regular_price" class="bap-input" value="<?php echo esc_attr( $regular_price ); ?>" inputmode="decimal" placeholder="مثلاً 220000">
						</div>
						<div class="bap-field span-4">
							<label class="bap-label" for="sale_price">قیمت فروش ویژه</label>
							<input type="text" id="sale_price" name="sale_price" class="bap-input" value="<?php echo esc_attr( $sale_price ); ?>" inputmode="decimal" placeholder="در صورت تخفیف">
							<div class="bap-field-error" id="bap-sale-note"></div>
						</div>
						<div class="bap-field span-4">
							<label class="bap-label" for="bap_supplier_id">تأمین‌کننده اصلی</label>
							<select id="bap_supplier_id" name="bap_supplier_id" class="bap-input">
								<option value="0">بدون انتخاب / نامشخص</option>
								<?php
								$all_suppliers = class_exists( 'BAP_Suppliers' ) ? BAP_Suppliers::query_suppliers( array( 'limit' => 100 ) )['rows'] : array();
								$curr_sup = $is_new ? 0 : absint( $product->get_meta( '_bap_supplier_id', true, 'edit' ) );
								foreach ( $all_suppliers as $as ) : ?>
									<option value="<?php echo esc_attr( $as['id'] ); ?>" <?php selected( $curr_sup, (int) $as['id'] ); ?>><?php echo esc_html( $as['name'] . ( $as['company'] ? ' (' . $as['company'] . ')' : '' ) ); ?></option>
								<?php endforeach; ?>
							</select>
						</div>
						<div class="bap-field span-4">
							<label class="bap-label" for="bap_unit_cost">بهای خرید هر واحد (<?php echo esc_html( $currency ); ?>)</label>
							<input type="text" id="bap_unit_cost" name="bap_unit_cost" class="bap-input" dir="ltr" inputmode="decimal" value="<?php echo esc_attr( $is_new ? '' : $product->get_meta( '_bap_unit_cost', true, 'edit' ) ); ?>" placeholder="نامشخص">
							<div class="bap-help">فقط برای مدیریت؛ خالی یعنی نامشخص، صفر یعنی رایگان. قیمت فروش در فیلدهای جداگانه است.</div>
						</div>
						<div class="bap-field span-4">
							<label class="bap-label" for="sale_date_from">شروع فروش ویژه</label>
							<input type="date" id="sale_date_from" name="sale_date_from" class="bap-input" value="<?php echo esc_attr( $sale_from ); ?>">
						</div>
						<div class="bap-field span-4">
							<label class="bap-label" for="sale_date_to">پایان فروش ویژه</label>
							<input type="date" id="sale_date_to" name="sale_date_to" class="bap-input" value="<?php echo esc_attr( $sale_to ); ?>">
						</div>
						<div class="bap-field span-4">
							<div class="bap-help" style="margin-top:24px">قیمت‌ها را به تومان/ریال (واحد پول فروشگاه) وارد کنید. قیمت فروش ویژه باید از قیمت اصلی کمتر باشد.</div>
						</div>
					</div>
					<div data-bap-type-panel="external" hidden style="margin-top:12px">
						<div class="bap-form-grid">
							<div class="bap-field span-8">
								<label class="bap-label" for="product_url">نشانی محصول خارجی (URL)</label>
								<input type="url" id="product_url" name="product_url" class="bap-input" value="<?php echo esc_attr( $product_url ); ?>" placeholder="https://…" dir="ltr">
							</div>
							<div class="bap-field span-4">
								<label class="bap-label" for="button_text">متن دکمه</label>
								<input type="text" id="button_text" name="button_text" class="bap-input" value="<?php echo esc_attr( $button_text ); ?>" placeholder="خرید از فروشگاه دیگر">
							</div>
						</div>
					</div>
				</div>
			</div>

			<!-- Variable product: attributes -->
			<div class="bap-form-section" data-bap-type-panel="variable" hidden>
				<div class="bap-form-section-head">
					<span class="bap-form-section-title">ویژگی‌ها (برای ساخت متغیرها)</span>
				</div>
				<div class="bap-form-section-body">
					<p class="bap-help" style="margin-bottom:10px">هر ویژگی یک ردیف است؛ مقدارها را با کاما جدا کنید (مثلاً: کوچک، متوسط، بزرگ). برای ویژگی‌های سراسری ووکامرس (مانند «اندازه» با شناسه pa_size) نام ویژگی را همان شناسه وارد کنید یا از فهرست زیر انتخاب کنید.</p>
					<div id="bap-attr-rows">
						<?php
						$attr_index = 0;
						if ( ! empty( $existing_attrs ) ) :
							foreach ( $existing_attrs as $attribute ) :
								$attr_name = $attribute->get_name();
								$is_tax    = $attribute->is_taxonomy();
								if ( $is_tax ) {
									$label   = wc_attribute_label( $attr_name, $product );
									$terms_o = wc_get_product_terms( $product_id, $attr_name, array( 'fields' => 'names' ) );
									if ( empty( $terms_o ) ) {
										$terms_o = wc_get_product_terms( $product_id, $attr_name, array( 'fields' => 'names' ) );
									}
									$val_str = implode( ', ', (array) $terms_o );
								} else {
									$label   = $attr_name;
									$val_str = implode( ', ', (array) $attribute->get_options() );
								}
								?>
								<div class="bap-attr-row">
									<div>
										<input type="text" name="attr_name[]" class="bap-input" value="<?php echo esc_attr( $label ); ?>" placeholder="نام ویژگی">
										<input type="hidden" name="attr_taxonomy[]" value="<?php echo esc_attr( $is_tax ? $attr_name : '' ); ?>">
									</div>
									<input type="text" name="attr_values[]" class="bap-input" value="<?php echo esc_attr( $val_str ); ?>" placeholder="مقدارها با کاما: کوچک، بزرگ">
									<div class="bap-attr-flags">
										<label class="bap-check" title="نمایش در صفحه محصول"><input type="checkbox" name="attr_visible[<?php echo esc_attr( $attr_index ); ?>]" value="1" <?php checked( $attribute->get_visible() ); ?>> نمایش</label>
										<label class="bap-check" title="استفاده برای تنوع"><input type="checkbox" name="attr_variation[<?php echo esc_attr( $attr_index ); ?>]" value="1" <?php checked( $attribute->get_variation() ); ?>> تنوع</label>
									</div>
								</div>
								<?php
								$attr_index++;
							endforeach;
						else :
							?>
							<div class="bap-attr-row">
								<div>
									<input type="text" name="attr_name[]" class="bap-input" value="" placeholder="نام ویژگی، مثلاً اندازه">
									<input type="hidden" name="attr_taxonomy[]" value="">
								</div>
								<input type="text" name="attr_values[]" class="bap-input" value="" placeholder="مقدارها با کاما: کوچک، بزرگ">
								<div class="bap-attr-flags">
									<label class="bap-check"><input type="checkbox" name="attr_visible[0]" value="1" checked> نمایش</label>
									<label class="bap-check"><input type="checkbox" name="attr_variation[0]" value="1" checked> تنوع</label>
								</div>
							</div>
						<?php endif; ?>
					</div>
					<div class="bap-help" style="margin-top:8px">
						<?php if ( $global_attrs ) : ?>
							ویژگی‌های سراسری ثبت‌شده در ووکامرس:
							<?php foreach ( $global_attrs as $ga ) : ?>
								<span class="bap-badge tone-neutral" style="margin-inline-start:4px"><?php echo esc_html( $ga->attribute_label ); ?> = <?php echo esc_html( wc_attribute_taxonomy_name( $ga->attribute_name ) ); ?></span>
							<?php endforeach; ?>
							<br>کافی است نام ویژگی را برابر شناسه (مثل pa_size) قرار دهید تا از مقادیر همان ویژگی سراسری استفاده شود.
						<?php else : ?>
							هنوز ویژگی سراسری در ووکامرس تعریف نشده است؛ می‌توانید ویژگی سفارشی با نام دلخواه بسازید.
						<?php endif; ?>
					</div>
					<hr style="border:0;border-top:1px dashed var(--bap-border);margin:14px 0">
					<label class="bap-check">
						<input type="checkbox" name="create_variations" value="1" <?php echo ( $is_new ? 'checked' : '' ); ?>>
						ساخت خودکار همه ترکیب‌های متغیر بر اساس ویژگی‌ها هنگام ذخیره (اگر قبلاً ساخته نشده باشند)
					</label>
				</div>
			</div>

			<!-- Grouped products -->
			<div class="bap-form-section" data-bap-type-panel="grouped" hidden>
				<div class="bap-form-section-head">
					<span class="bap-form-section-title">محصولات گروه</span>
				</div>
				<div class="bap-form-section-body">
					<div class="bap-field">
						<label class="bap-label" for="grouped_products">شناسه محصولات (با کاما جدا کنید)</label>
						<input type="text" id="grouped_products" name="grouped_products" class="bap-input" dir="ltr" value="<?php echo esc_attr( implode( ',', array_map( 'absint', (array) $grouped_ids ) ) ); ?>" placeholder="مثلاً 11, 14">
						<div class="bap-help">
							<?php if ( $grouped_names ) : ?>
								شناسه‌های فعلی: <?php echo esc_html( implode( ' | ', $grouped_names ) ); ?>
							<?php else : ?>
								شناسه محصولات ساده‌ای که در این بسته نمایش داده می‌شوند را وارد کنید.
							<?php endif; ?>
						</div>
					</div>
				</div>
			</div>

			<!-- Inventory -->
			<div class="bap-form-section">
				<div class="bap-form-section-head">
					<span class="bap-form-section-title">موجودی و حمل‌ونقل</span>
				</div>
				<div class="bap-form-section-body">
					<div class="bap-form-grid">
						<div class="bap-field span-4">
							<label class="bap-switch" style="margin-top:4px">
								<input type="checkbox" name="manage_stock" value="1" <?php checked( $manage_stock ); ?>>
								<span class="bap-switch-track"></span>
								مدیریت موجودی (شمارش عددی)
							</label>
						</div>
						<div class="bap-field span-4">
							<label class="bap-label" for="stock_quantity">تعداد موجودی</label>
							<input type="text" id="stock_quantity" name="stock_quantity" class="bap-input" value="<?php echo esc_attr( $stock_qty ); ?>" inputmode="decimal" placeholder="مثلاً 25">
						</div>
						<div class="bap-field span-4">
							<label class="bap-label" for="low_stock_amount">آستانه کم‌موجودی (اختصاصی)</label>
							<input type="text" id="low_stock_amount" name="low_stock_amount" class="bap-input" value="<?php echo esc_attr( $low_stock ); ?>" inputmode="numeric" placeholder="<?php echo esc_attr( bap_fa_digits( bap_low_stock_threshold() ) ); ?> (پیش‌فرض)"> 
						</div>
						<div class="bap-field span-4">
							<label class="bap-label" for="stock_status">وضعیت موجودی</label>
							<select id="stock_status" name="stock_status" class="bap-select">
								<option value="instock" <?php selected( $stock_status, 'instock' ); ?>>موجود</option>
								<option value="outofstock" <?php selected( $stock_status, 'outofstock' ); ?>>ناموجود</option>
								<option value="onbackorder" <?php selected( $stock_status, 'onbackorder' ); ?>>پیش‌سفارش (قابل سفارش)</option>
							</select>
							<div class="bap-help">اگر «مدیریت موجودی» فعال باشد، وضعیت با رسیدن موجودی به صفر خودکار «ناموجود» می‌شود.</div>
						</div>
						<div class="bap-field span-4">
							<label class="bap-label" for="backorders">سفارش بدون موجودی</label>
							<select id="backorders" name="backorders" class="bap-select">
								<option value="no" <?php selected( $backorders, 'no' ); ?>>مجاز نیست</option>
								<option value="notify" <?php selected( $backorders, 'notify' ); ?>>مجاز است (با اطلاع مشتری)</option>
								<option value="yes" <?php selected( $backorders, 'yes' ); ?>>مجاز است</option>
							</select>
						</div>
						<div class="bap-field span-4" style="display:flex;align-items:flex-end;gap:14px;flex-wrap:wrap">
							<label class="bap-check"><input type="checkbox" name="sold_individually" value="1" <?php checked( $sold_ind ); ?>> فروش تکی</label>
							<label class="bap-check"><input type="checkbox" name="virtual" value="1" <?php checked( $virtual ); ?>> مجازی</label>
						</div>
						<div class="bap-field span-3">
							<label class="bap-label" for="weight">وزن (<?php echo esc_html( get_option( 'woocommerce_weight_unit', 'kg' ) ); ?>)</label>
							<input type="text" id="weight" name="weight" class="bap-input" value="<?php echo esc_attr( $weight ); ?>" inputmode="decimal">
						</div>
						<div class="bap-field span-3">
							<label class="bap-label" for="length">طول (<?php echo esc_html( get_option( 'woocommerce_dimension_unit', 'cm' ) ); ?>)</label>
							<input type="text" id="length" name="length" class="bap-input" value="<?php echo esc_attr( $length ); ?>" inputmode="decimal">
						</div>
						<div class="bap-field span-3">
							<label class="bap-label" for="width">عرض</label>
							<input type="text" id="width" name="width" class="bap-input" value="<?php echo esc_attr( $width ); ?>" inputmode="decimal">
						</div>
						<div class="bap-field span-3">
							<label class="bap-label" for="height">ارتفاع</label>
							<input type="text" id="height" name="height" class="bap-input" value="<?php echo esc_attr( $height ); ?>" inputmode="decimal">
						</div>
					</div>
				</div>
			</div>

			<!-- Variations list (existing variable products) -->
			<?php if ( ! $is_new && $type === 'variable' && $product instanceof WC_Product_Variable ) : ?>
				<?php $variations = $product->get_children(); ?>
				<div class="bap-form-section" id="bap-variations" data-product-id="<?php echo esc_attr( $product_id ); ?>">
					<div class="bap-form-section-head" style="justify-content:space-between">
						<span class="bap-form-section-title">متغیرهای محصول (<?php echo esc_html( bap_fa_digits( count( $variations ) ) ); ?>)</span>
						<span class="bap-help">قیمت، SKU، موجودی و فعال بودن هر متغیر را همان‌جا ویرایش و سپس دکمه «ذخیره تغییرات» پایین صفحه را بزنید.</span>
					</div>
					<div class="bap-form-section-body" style="padding:10px">
						<?php if ( empty( $variations ) ) : ?>
							<div class="bap-empty" style="padding:18px">
								<div class="bap-empty-title">هنوز متغیری ساخته نشده است</div>
								<div class="bap-empty-text">ویژگی‌ها را در بخش «ویژگی‌ها» تعریف کنید و گزینه «ساخت خودکار همه ترکیب‌ها» را هنگام ذخیره فعال نگه دارید.</div>
							</div>
						<?php else : ?>
							<input type="hidden" name="var_manage_stock_present" value="1">
							<div style="overflow-x:auto">
								<table class="bap-var-table">
									<thead>
										<tr>
											<th>ترکیب ویژگی‌ها</th>
											<th style="width:120px">قیمت اصلی</th>
											<th style="width:110px">فروش ویژه</th>
													<th style="width:120px">بهای خرید واحد</th>
											<th style="width:120px">SKU</th>
											<th style="width:110px">موجودی</th>
											<th style="width:90px">وضعیت</th>
											<th style="width:80px">عملیات</th>
										</tr>
									</thead>
									<tbody>
										<?php foreach ( $variations as $vid ) : ?>
											<?php
											$v = wc_get_product( $vid );
											if ( ! $v instanceof WC_Product_Variation ) {
												continue;
											}
											$v_attrs = wc_get_formatted_variation( $v, true, false, false );
											$v_enabled = 'publish' === $v->get_status( 'edit' );
											?>
											<tr>
												<td class="bap-var-attr-val"><?php echo esc_html( $v_attrs ? $v_attrs : '#' . $vid ); ?></td>
												<td><input type="text" name="var_regular_price[<?php echo esc_attr( $vid ); ?>]" class="bap-input" value="<?php echo esc_attr( $v->get_regular_price( 'edit' ) ); ?>" inputmode="decimal" aria-label="قیمت اصلی"></td>
												<td><input type="text" name="var_sale_price[<?php echo esc_attr( $vid ); ?>]" class="bap-input" value="<?php echo esc_attr( $v->get_sale_price( 'edit' ) ); ?>" inputmode="decimal" aria-label="فروش ویژه"></td>
												<td><input type="text" name="var_bap_unit_cost[<?php echo esc_attr( $vid ); ?>]" class="bap-input" value="<?php echo esc_attr( $v->get_meta( '_bap_unit_cost', true, 'edit' ) ); ?>" dir="ltr" inputmode="decimal" placeholder="نامشخص" aria-label="بهای خرید واحد"></td>
												<td><input type="text" name="var_sku[<?php echo esc_attr( $vid ); ?>]" class="bap-input" value="<?php echo esc_attr( $v->get_sku( 'edit' ) ); ?>" dir="ltr" aria-label="SKU"></td>
												<td>
													<input type="text" name="var_stock[<?php echo esc_attr( $vid ); ?>]" class="bap-input" value="<?php echo esc_attr( null !== $v->get_stock_quantity( 'edit' ) ? $v->get_stock_quantity( 'edit' ) : '' ); ?>" inputmode="decimal" placeholder="—" aria-label="موجودی">
													<label class="bap-check" style="font-size:11px;margin-top:3px"><input type="checkbox" name="var_manage_stock[<?php echo esc_attr( $vid ); ?>]" value="1" <?php checked( $v->get_manage_stock( 'edit' ) ); ?>> مدیریت موجودی</label>
												</td>
												<td>
													<select name="var_status[<?php echo esc_attr( $vid ); ?>]" class="bap-select" aria-label="وضعیت">
														<option value="publish" <?php selected( $v_enabled ); ?>>فعال</option>
														<option value="private" <?php selected( ! $v_enabled ); ?>>غیرفعال</option>
													</select>
													<span class="bap-badge bap-var-status tone-<?php echo $v_enabled ? 'success' : 'neutral'; ?>" style="display:none"><?php echo $v_enabled ? 'فعال' : 'غیرفعال'; ?></span>
												</td>
												<td>
													<button type="button" class="bap-icon-action" data-bap-variation-toggle="<?php echo esc_attr( $vid ); ?>" title="فعال/غیرفعال کردن سریع"><?php echo bap_icon( 'refresh', 15 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></button>
													<button type="button" class="bap-icon-action danger" data-bap-variation-delete="<?php echo esc_attr( $vid ); ?>" title="حذف متغیر"><?php echo bap_icon( 'trash', 15 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></button>
												</td>
											</tr>
										<?php endforeach; ?>
									</tbody>
								</table>
							</div>
							<div class="bap-help" style="margin-top:8px">برای افزودن ترکیب جدید، ویژگی‌های بالای صفحه را تغییر دهید و دوباره ذخیره کنید؛ ترکیب‌های ساخته‌نشده به‌صورت خودکار اضافه می‌شوند.</div>
						<?php endif; ?>
					</div>
				</div>
			<?php endif; ?>

			<!-- Images -->
			<div class="bap-form-section">
				<div class="bap-form-section-head">
					<span class="bap-form-section-title">تصویر محصول</span>
				</div>
				<div class="bap-form-section-body">
					<div class="bap-form-grid">
						<div class="bap-field span-4">
							<label class="bap-label">تصویر اصلی (شاخص)</label>
							<div class="bap-image-picker" data-bap-image-field>
								<div class="bap-image-preview" data-bap-image-preview>
									<?php if ( $image_id && wp_get_attachment_image_url( $image_id, 'medium' ) ) : ?>
										<img src="<?php echo esc_url( wp_get_attachment_image_url( $image_id, 'medium' ) ); ?>" alt="">
									<?php else : ?>
										بدون تصویر
									<?php endif; ?>
								</div>
								<input type="hidden" name="image_id" value="<?php echo esc_attr( $image_id ); ?>" data-bap-image-id>
								<div class="bap-row">
									<button type="button" class="bap-btn bap-btn-outline bap-btn-sm" data-bap-pick-image><?php echo bap_icon( 'image', 15 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> انتخاب تصویر</button>
									<button type="button" class="bap-btn bap-btn-ghost bap-btn-sm" data-bap-clear-image>حذف</button>
								</div>
							</div>
						</div>
						<div class="bap-field span-8">
							<label class="bap-label">گالری تصاویر</label>
							<div class="bap-image-picker" data-bap-image-field data-bap-multiple="1">
								<div class="bap-gallery" data-bap-image-gallery>
									<?php foreach ( (array) $gallery_ids as $gid ) : ?>
										<?php $gurl = wp_get_attachment_image_url( $gid, 'thumbnail' ); ?>
										<?php if ( $gurl ) : ?>
											<div class="bap-gallery-item">
												<img src="<?php echo esc_url( $gurl ); ?>" alt="">
												<button type="button" class="bap-gallery-remove" data-bap-remove-gallery="<?php echo esc_attr( $gid ); ?>" aria-label="حذف">✕</button>
											</div>
										<?php endif; ?>
									<?php endforeach; ?>
								</div>
								<input type="hidden" name="gallery_ids" value="<?php echo esc_attr( implode( ',', array_map( 'absint', (array) $gallery_ids ) ) ); ?>" data-bap-image-ids>
								<div class="bap-row">
									<button type="button" class="bap-btn bap-btn-outline bap-btn-sm" data-bap-pick-image><?php echo bap_icon( 'upload', 15 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> افزودن به گالری</button>
									<button type="button" class="bap-btn bap-btn-ghost bap-btn-sm" data-bap-clear-image>پاک کردن گالری</button>
								</div>
							</div>
							<div class="bap-help">تصاویر از کتابخانه رسانه وردپرس انتخاب یا از صفحه «رسانه‌ها» بارگذاری می‌شوند.</div>
						</div>
					</div>
				</div>
			</div>
		</div>

		<!-- Sidebar column -->
		<div class="bap-col-4 bap-stack">
			<div class="bap-form-section">
				<div class="bap-form-section-head">
					<span class="bap-form-section-title">انتشار</span>
				</div>
				<div class="bap-form-section-body">
					<div class="bap-field">
						<label class="bap-label" for="product_status">وضعیت انتشار</label>
						<select id="product_status" name="product_status" class="bap-select">
							<?php foreach ( $status_options as $sk => $sl ) : ?>
								<option value="<?php echo esc_attr( $sk ); ?>" <?php selected( $status, $sk ); ?>><?php echo esc_html( $sl ); ?></option>
							<?php endforeach; ?>
						</select>
					</div>
					<div class="bap-field" style="margin-top:12px">
						<label class="bap-label" for="catalog_visibility">نمایش در فروشگاه</label>
						<select id="catalog_visibility" name="catalog_visibility" class="bap-select">
							<?php foreach ( $vis_options as $vk => $vl ) : ?>
								<option value="<?php echo esc_attr( $vk ); ?>" <?php selected( $visibility, $vk ); ?>><?php echo esc_html( $vl ); ?></option>
							<?php endforeach; ?>
						</select>
					</div>
					<div class="bap-field" style="margin-top:12px">
						<label class="bap-check"><input type="checkbox" name="featured" value="1" <?php checked( $featured ); ?>> محصول ویژه (ستاره‌دار)</label>
					</div>
					<?php if ( ! $is_new ) : ?>
						<div class="bap-kv" style="margin-top:14px">
							<dt>زمان ایجاد</dt>
							<dd><?php echo esc_html( bap_format_date( $product->get_date_created() ? $product->get_date_created()->getTimestamp() : 0, true ) ); ?></dd>
							<dt>آخرین ویرایش</dt>
							<dd><?php echo esc_html( bap_format_date( $product->get_date_modified() ? $product->get_date_modified()->getTimestamp() : 0, true ) ); ?></dd>
							<dt>تعداد فروش</dt>
							<dd><?php echo esc_html( bap_fa_digits( $product->get_total_sales() ) ); ?></dd>
						</div>
					<?php endif; ?>
					<div style="margin-top:16px;display:flex;gap:8px;flex-wrap:wrap">
						<button type="submit" class="bap-btn bap-btn-accent bap-btn-block"><?php echo bap_icon( 'check', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> <?php echo $is_new ? 'ذخیره محصول' : 'ذخیره تغییرات'; ?></button>
					</div>
					<?php if ( ! $is_new ) : ?>
						<div class="bap-row" style="margin-top:10px">
							<a class="bap-btn bap-btn-outline bap-btn-sm" href="<?php echo esc_url( bap_action_url( 'product_duplicate', array( 'id' => $product_id ) ) ); ?>"><?php echo bap_icon( 'copy', 14 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> کپی محصول</a>
							<?php if ( 'trash' !== $product->get_status() ) : ?>
								<a class="bap-btn bap-btn-danger bap-btn-sm" href="<?php echo esc_url( bap_action_url( 'product_trash', array( 'id' => $product_id ) ) ); ?>" data-bap-confirm="این محصول به زباله‌دان منتقل می‌شود. ادامه می‌دهید؟" data-bap-danger><?php echo bap_icon( 'trash', 14 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> انتقال به زباله‌دان</a>
							<?php endif; ?>
						</div>
					<?php endif; ?>
				</div>
			</div>

			<div class="bap-form-section">
				<div class="bap-form-section-head">
					<span class="bap-form-section-title">SKU و شناسه</span>
				</div>
				<div class="bap-form-section-body">
					<div class="bap-field">
						<label class="bap-label" for="bap_brand">برند / سازنده</label>
							<input type="text" id="bap_brand" name="bap_brand" class="bap-input" value="<?php echo esc_attr( $is_new ? '' : $product->get_meta( '_bap_brand', true, 'edit' ) ); ?>" placeholder="مثلاً: رونیکس، توسن، ماکیتا">
						</div>
						<div class="bap-field span-4">
							<label class="bap-label" for="bap_model">مدل کالا</label>
							<input type="text" id="bap_model" name="bap_model" class="bap-input" value="<?php echo esc_attr( $is_new ? '' : $product->get_meta( '_bap_model', true, 'edit' ) ); ?>" placeholder="مثلاً: RH-1204">
						</div>
						<div class="bap-field span-4">
							<label class="bap-label" for="bap_barcode">بارکد کالا</label>
							<input type="text" id="bap_barcode" name="bap_barcode" class="bap-input" dir="ltr" value="<?php echo esc_attr( $is_new ? '' : $product->get_meta( '_bap_barcode', true, 'edit' ) ); ?>" placeholder="بارکد استاندارد">
						</div>
						<div class="bap-field span-4">
							<label class="bap-label" for="sku">کد کالا (SKU)</label>
						<input type="text" id="sku" name="sku" class="bap-input" value="<?php echo esc_attr( $sku ); ?>" dir="ltr" placeholder="مثلاً BAP-HAMMER-500">
						<div class="bap-field-error" id="bap-sku-note"></div>
						<div class="bap-help">SKU باید در کل فروشگاه یکتا باشد؛ هنگام ترک فیلد، تکراری بودن بررسی می‌شود.</div>
					</div>
				</div>
			</div>

			<div class="bap-form-section">
				<div class="bap-form-section-head">
					<span class="bap-form-section-title">دسته‌بندی‌ها</span>
				</div>
				<div class="bap-form-section-body">
					<?php if ( empty( $ordered_cats ) ) : ?>
						<div class="bap-help">هنوز دسته‌بندی محصولی وجود ندارد. از بخش «دسته‌بندی‌ها» یکی بسازید.</div>
					<?php else : ?>
						<input type="hidden" name="product_cats" value="<?php echo esc_attr( implode( ',', array_map( 'absint', (array) $cat_ids ) ) ); ?>" id="bap-cats-value">
						<div style="max-height:260px;overflow:auto;display:flex;flex-direction:column;gap:4px" id="bap-cats-list">
							<?php foreach ( $ordered_cats as $oc ) : ?>
								<?php $oc_term = $oc['term']; ?>
								<label class="bap-check" style="padding-inline-start:<?php echo esc_attr( $oc['depth'] * 16 ); ?>px">
									<input type="checkbox" class="bap-cat-check" value="<?php echo esc_attr( $oc_term->term_id ); ?>" <?php checked( in_array( (int) $oc_term->term_id, array_map( 'intval', (array) $cat_ids ), true ) ); ?>>
									<?php echo esc_html( $oc_term->name ); ?> <span class="bap-help">(<?php echo esc_html( bap_fa_digits( $oc_term->count ) ); ?>)</span>
								</label>
							<?php endforeach; ?>
						</div>
						<div class="bap-help" style="margin-top:8px">امکان انتخاب چند دسته‌بندی وجود دارد.</div>
					<?php endif; ?>
				</div>
			</div>

			<div class="bap-form-section">
				<div class="bap-form-section-head">
					<span class="bap-form-section-title">برچسب‌ها</span>
				</div>
				<div class="bap-form-section-body">
					<div class="bap-tags" data-bap-tags>
						<?php foreach ( (array) $tag_names as $tn ) : ?>
							<span class="bap-tag" data-value="<?php echo esc_attr( $tn ); ?>"><span><?php echo esc_html( $tn ); ?></span><button type="button" aria-label="حذف">✕</button></span>
						<?php endforeach; ?>
						<input type="text" class="bap-tags-input" placeholder="برچسب بنویسید و Enter بزنید">
					</div>
					<input type="hidden" name="product_tags" value="<?php echo esc_attr( implode( ',', (array) $tag_names ) ); ?>" data-bap-tags-value>
				</div>
			</div>

			<div class="bap-form-section">
				<div class="bap-form-section-head">
					<span class="bap-form-section-title">محصولات مرتبط (Up-sell و Cross-sell)</span>
				</div>
				<div class="bap-form-section-body">
					<div class="bap-field">
						<label class="bap-label" for="upsell_ids">شناسه محصولات پیشنهادی (Up-sell)</label>
						<input type="text" id="upsell_ids" name="upsell_ids" class="bap-input" dir="ltr" value="<?php echo esc_attr( implode( ',', array_map( 'absint', (array) $upsell_ids ) ) ); ?>" placeholder="مثلاً 11, 14">
					</div>
					<div class="bap-field" style="margin-top:10px">
						<label class="bap-label" for="cross_sell_ids">شناسه محصولات مکمل (Cross-sell)</label>
						<input type="text" id="cross_sell_ids" name="cross_sell_ids" class="bap-input" dir="ltr" value="<?php echo esc_attr( implode( ',', array_map( 'absint', (array) $cross_ids ) ) ); ?>" placeholder="مثلاً 17">
					</div>
					<div class="bap-help" style="margin-top:8px">شناسه محصولات را از ستون «شناسه» در فهرست محصولات بردارید.</div>
				</div>
			</div>
		</div>
	</div>

	<div class="bap-form-actions" style="position:sticky;bottom:0;background:rgba(244,246,249,.92);backdrop-filter:blur(4px);padding:12px 0;margin-top:6px;z-index:5">
		<button type="submit" class="bap-btn bap-btn-accent"><?php echo bap_icon( 'check', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> <?php echo $is_new ? 'ذخیره محصول' : 'ذخیره تغییرات'; ?></button>
		<a class="bap-btn bap-btn-outline" href="<?php echo esc_url( bap_url( 'products' ) ); ?>">انصراف</a>
		<?php if ( ! $is_new ) : ?>
			<a class="bap-btn bap-btn-ghost" target="_blank" rel="noopener" href="<?php echo esc_url( get_permalink( $product_id ) ); ?>"><?php echo bap_icon( 'external', 15 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> مشاهده در سایت</a>
		<?php endif; ?>
	</div>
</form>

<script>
(function () {
  // Keep the category multi-select hidden field in sync with checkboxes.
  var list = document.getElementById('bap-cats-list');
  var valueInput = document.getElementById('bap-cats-value');
  if (list && valueInput) {
    var sync = function () {
      var ids = Array.prototype.slice.call(list.querySelectorAll('.bap-cat-check:checked')).map(function (c) { return c.value; });
      valueInput.value = ids.join(',');
    };
    list.addEventListener('change', sync);
    sync();
  }
})();
</script>
