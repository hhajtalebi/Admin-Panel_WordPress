<?php
/**
 * Categories management page.
 *
 * Add/edit form (left/right) + category tree with image, counts, ordering and actions.
 *
 * @package BagheriAdminPanel
 *
 * @var string $slug
 * @var array  $page
 * @var object $admin
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only.
$edit_id = isset( $_GET['edit'] ) ? absint( wp_unslash( $_GET['edit'] ) ) : 0;
// phpcs:enable

$edit_term = $edit_id ? get_term( $edit_id, 'product_cat' ) : null;
if ( $edit_term && is_wp_error( $edit_term ) ) {
	$edit_term = null;
	$edit_id   = 0;
}

$edit_name   = $edit_term ? $edit_term->name : '';
$edit_slug   = $edit_term ? $edit_term->slug : '';
$edit_parent = $edit_term ? (int) $edit_term->parent : 0;
$edit_desc   = $edit_term ? $edit_term->description : '';
$edit_image  = $edit_term ? (int) get_term_meta( $edit_id, 'thumbnail_id', true ) : 0;
$edit_order  = $edit_term ? (int) get_term_meta( $edit_id, 'bap_cat_order', true ) : 0;

$tree = BAP_Module_Categories::get_tree();
$flat = $tree['flat'];

// Parent options for the form (all terms except self & descendants when editing).
$exclude_ids = array();
if ( $edit_id ) {
	$exclude_ids[] = $edit_id;
	$kids = get_term_children( $edit_id, 'product_cat' );
	if ( ! is_wp_error( $kids ) ) {
		$exclude_ids = array_merge( $exclude_ids, array_map( 'intval', $kids ) );
	}
}

// Map term => children count for display.
$child_counts = array();
foreach ( $flat as $node ) {
	$pid = (int) $node['term']->parent;
	if ( ! isset( $child_counts[ $pid ] ) ) {
		$child_counts[ $pid ] = 0;
	}
	$child_counts[ $pid ]++;
}
?>

<div class="bap-guide">
	<?php echo bap_icon( 'info', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
	<span>دسته‌بندی‌ها همان دسته‌های محصول ووکامرس هستند. می‌توانید دسته والد و زیرمجموعه بسازید، تصویر و توضیح اضافه کنید و ترتیب نمایش زیرمجموعه‌ها را با دکمه‌های بالا/پایین تغییر دهید. حذف یک دسته، زیرمجموعه‌های آن را به دسته والد منتقل می‌کند.</span>
</div>

<div class="bap-grid cols-12">
	<!-- Tree -->
	<div class="bap-col-7">
		<div class="bap-card">
			<div class="bap-card-head">
				<div class="bap-card-title"><?php echo bap_icon( 'category', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> درخت دسته‌بندی‌ها <span class="bap-card-sub">(<?php echo esc_html( bap_fa_digits( $tree['count'] ) ); ?> دسته)</span></div>
			</div>
			<div class="bap-card-body" style="padding:0">
				<?php if ( empty( $flat ) ) : ?>
					<div class="bap-empty">
						<div class="bap-empty-icon"><?php echo bap_icon( 'category', 30 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
						<div class="bap-empty-title">هنوز دسته‌بندی‌ای وجود ندارد</div>
						<div class="bap-empty-text">از فرم «افزودن دسته‌بندی جدید» اولین دسته را بسازید.</div>
					</div>
				<?php else : ?>
					<ul class="bap-cat-list">
						<?php foreach ( $flat as $node ) : ?>
							<?php
							$term   = $node['term'];
							$tid    = (int) $term->term_id;
							$img_id = $node['image_id'];
							$img    = $img_id ? wp_get_attachment_image_url( $img_id, 'thumbnail' ) : '';
							$kids_n = isset( $child_counts[ $tid ] ) ? $child_counts[ $tid ] : 0;
							$is_root = 0 === (int) $term->parent;
							?>
							<li class="bap-cat-item" style="padding-inline-start:<?php echo esc_attr( 14 + $node['depth'] * 22 ); ?>px">
								<div class="bap-cat-row">
									<?php if ( $img ) : ?>
										<img class="bap-thumb" src="<?php echo esc_url( $img ); ?>" alt="" width="42" height="42" loading="lazy">
									<?php else : ?>
										<span class="bap-thumb-placeholder"><?php echo bap_icon( 'category', 17 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
									<?php endif; ?>
									<div class="bap-cat-info">
										<div class="bap-cat-name">
											<?php echo esc_html( $term->name ); ?>
											<?php if ( $node['depth'] > 0 ) : ?><span class="bap-badge tone-neutral" style="font-size:10px">زیرمجموعه</span><?php endif; ?>
										</div>
										<div class="bap-cat-meta">
											شناسه <?php echo esc_html( bap_fa_digits( $tid ) ); ?>
											• نامک: <span dir="ltr"><?php echo esc_html( $term->slug ); ?></span>
											• <?php echo esc_html( bap_fa_digits( (int) $term->count ) ); ?> محصول
											<?php if ( $kids_n ) : ?> • <?php echo esc_html( bap_fa_digits( $kids_n ) ); ?> زیرمجموعه<?php endif; ?>
											• ترتیب: <?php echo esc_html( bap_fa_digits( (int) $node['order'] ) ); ?>
										</div>
									</div>
									<div class="bap-row" style="flex-wrap:nowrap">
										<?php if ( ! $is_root || $kids_n ) : ?>
											<a class="bap-icon-action" href="<?php echo esc_url( bap_action_url( 'category_reorder', array( 'id' => $tid, 'dir' => 'up' ) ) ); ?>" title="بالا" aria-label="انتقال به بالا">↑</a>
											<a class="bap-icon-action" href="<?php echo esc_url( bap_action_url( 'category_reorder', array( 'id' => $tid, 'dir' => 'down' ) ) ); ?>" title="پایین" aria-label="انتقال به پایین">↓</a>
										<?php endif; ?>
										<a class="bap-icon-action" href="<?php echo esc_url( bap_url( 'products', array( 'cat' => $tid ) ) ); ?>" title="مشاهده محصولات این دسته"><?php echo bap_icon( 'products', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></a>
										<a class="bap-icon-action" href="<?php echo esc_url( bap_url( 'categories', array( 'edit' => $tid ) ) ); ?>#bap-cat-form" title="ویرایش"><?php echo bap_icon( 'edit', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></a>
										<a class="bap-icon-action danger" href="<?php echo esc_url( bap_action_url( 'category_delete', array( 'id' => $tid ) ) ); ?>" data-bap-confirm="<?php echo esc_attr( sprintf( 'دسته‌بندی «%s» حذف می‌شود و زیرمجموعه‌های آن به والد منتقل می‌شوند. ادامه می‌دهید؟', $term->name ) ); ?>" data-bap-danger title="حذف" aria-label="حذف"><?php echo bap_icon( 'trash', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></a>
									</div>
								</div>
							</li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
			</div>
		</div>
	</div>

	<!-- Form -->
	<div class="bap-col-5">
		<div class="bap-card" id="bap-cat-form">
			<div class="bap-card-head">
				<div class="bap-card-title"><?php echo bap_icon( $edit_id ? 'edit' : 'plus', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> <?php echo $edit_id ? 'ویرایش دسته‌بندی' : 'افزودن دسته‌بندی جدید'; ?></div>
				<?php if ( $edit_id ) : ?>
					<a class="bap-btn bap-btn-ghost bap-btn-sm" href="<?php echo esc_url( bap_url( 'categories' ) ); ?>">لغو ویرایش</a>
				<?php endif; ?>
			</div>
			<div class="bap-card-body">
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="bap-cat-form">
					<input type="hidden" name="action" value="bap_action">
					<input type="hidden" name="do" value="category_save">
					<input type="hidden" name="term_id" value="<?php echo esc_attr( $edit_id ); ?>">
					<?php echo bap_nonce_field( 'bap_admin_post' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>

					<div class="bap-field">
						<label class="bap-label" for="cat-name">نام دسته‌بندی <span class="req">*</span></label>
						<input type="text" id="cat-name" name="name" class="bap-input" value="<?php echo esc_attr( $edit_name ); ?>" required>
					</div>
					<div class="bap-field">
						<label class="bap-label" for="cat-slug">نامک (Slug) — اختیاری</label>
						<input type="text" id="cat-slug" name="slug" class="bap-input" dir="ltr" value="<?php echo esc_attr( $edit_slug ); ?>" placeholder="خودکار از نام ساخته می‌شود">
					</div>
					<div class="bap-field">
						<label class="bap-label" for="cat-parent">دسته والد</label>
						<select id="cat-parent" name="parent" class="bap-select">
							<option value="0">— بدون والد (دسته اصلی) —</option>
							<?php foreach ( $flat as $node ) : ?>
								<?php
								$tid = (int) $node['term']->term_id;
								if ( in_array( $tid, $exclude_ids, true ) ) {
									continue;
								}
								?>
								<option value="<?php echo esc_attr( $tid ); ?>" <?php selected( $edit_parent, $tid ); ?>><?php echo esc_html( str_repeat( '— ', $node['depth'] ) . $node['term']->name ); ?></option>
							<?php endforeach; ?>
						</select>
					</div>
					<div class="bap-field">
						<label class="bap-label" for="cat-desc">توضیحات</label>
						<textarea id="cat-desc" name="description" class="bap-textarea" rows="4"><?php echo esc_textarea( $edit_desc ); ?></textarea>
						<div class="bap-help">توضیحات دسته در صفحه آرشیو دسته در فروشگاه نمایش داده می‌شود.</div>
					</div>
					<div class="bap-field">
						<label class="bap-label">تصویر دسته‌بندی</label>
						<div class="bap-image-picker" data-bap-image-field>
							<div class="bap-image-preview" data-bap-image-preview style="width:110px;height:110px">
								<?php if ( $edit_image && wp_get_attachment_image_url( $edit_image, 'medium' ) ) : ?>
									<img src="<?php echo esc_url( wp_get_attachment_image_url( $edit_image, 'medium' ) ); ?>" alt="">
								<?php else : ?>
									بدون تصویر
								<?php endif; ?>
							</div>
							<input type="hidden" name="image_id" value="<?php echo esc_attr( $edit_image ); ?>" data-bap-image-id>
							<div class="bap-row">
								<button type="button" class="bap-btn bap-btn-outline bap-btn-sm" data-bap-pick-image><?php echo bap_icon( 'image', 15 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> انتخاب تصویر</button>
								<button type="button" class="bap-btn bap-btn-ghost bap-btn-sm" data-bap-clear-image>حذف</button>
							</div>
						</div>
					</div>
					<div class="bap-field">
						<label class="bap-label" for="cat-order">ترتیب نمایش (عدد کوچک‌تر = بالاتر)</label>
						<input type="number" id="cat-order" name="cat_order" class="bap-input" value="<?php echo esc_attr( $edit_order ); ?>" step="1" inputmode="numeric">
					</div>
					<div class="bap-row">
						<button type="submit" class="bap-btn bap-btn-accent"><?php echo bap_icon( 'check', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> <?php echo $edit_id ? 'ذخیره تغییرات' : 'افزودن دسته‌بندی'; ?></button>
						<?php if ( $edit_id ) : ?>
							<a class="bap-btn bap-btn-outline" href="<?php echo esc_url( bap_url( 'categories' ) ); ?>">انصراف</a>
						<?php endif; ?>
					</div>
				</form>
			</div>
		</div>
	</div>
</div>
