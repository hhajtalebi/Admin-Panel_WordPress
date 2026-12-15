<?php
/**
 * Content editor page: add/edit post or page with WordPress editor.
 *
 * @package BagheriAdminPanel
 *
 * @var string $slug
 * @var array  $page
 * @var object $admin
 */

defined( 'ABSPATH' ) || exit;

// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- routing params.
$post_id = isset( $_GET['id'] ) ? absint( wp_unslash( $_GET['id'] ) ) : 0;
$post    = $post_id ? get_post( $post_id ) : null;

if ( $post && ! in_array( $post->post_type, array( 'post', 'page' ), true ) ) {
	$post    = null;
	$post_id = 0;
}

$is_new   = ! $post;
$type     = $post ? $post->post_type : ( isset( $_GET['type'] ) && 'page' === $_GET['type'] ? 'page' : 'post' );

$title    = $post ? $post->post_title : '';
$content  = $post ? $post->post_content : '';
$excerpt  = $post ? $post->post_excerpt : '';
$status   = $post ? $post->post_status : 'draft';
$slug     = $post ? $post->post_name : '';
$cat_ids  = $post ? wp_get_post_categories( $post_id ) : array();
$tags     = $post ? implode( ', ', wp_get_post_tags( $post_id, array( 'fields' => 'names' ) ) ) : '';
$image_id = $post ? (int) get_post_thumbnail_id( $post_id ) : 0;
$comment_status = $post ? $post->comment_status : get_default_comment_status( $type );
$post_date = '';
$post_time = '';
if ( $post && '0000-00-00 00:00:00' !== $post->post_date ) {
	$ts        = get_post_timestamp( $post, 'date' );
	$post_date = $ts ? wp_date( 'Y-m-d', $ts ) : '';
	$post_time = $ts ? wp_date( 'H:i', $ts ) : '';
}

$cats = ( 'post' === $type ) ? get_categories( array( 'hide_empty' => false, 'number' => 500 ) ) : array();

$status_options = array(
	'publish' => 'منتشرشده',
	'draft'   => 'پیش‌نویس',
	'pending' => 'در انتظار بررسی',
	'private' => 'خصوصی',
);
if ( 'future' === $status ) {
	$status = 'publish';
}

$type_label = 'page' === $type ? 'برگه' : 'نوشته';
?>

<div class="bap-guide">
	<?php echo bap_icon( 'info', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
	<span><?php echo $is_new ? 'ایجاد ' . esc_html( $type_label ) . ' جدید. متن را با ویرایشگر استاندارد وردپرس بنویسید؛ دکمه‌های «افزودن رسانه» برای درج تصویر و فایل کار می‌کنند.' : 'در حال ویرایش ' . esc_html( $type_label ) . ' «' . esc_html( $title ) . '». تاریخ انتشار را می‌توانید تغییر دهید تا محتوا زمان‌بندی شود.'; ?></span>
</div>

<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="bap-content-form">
	<input type="hidden" name="action" value="bap_action">
	<input type="hidden" name="do" value="content_save">
	<input type="hidden" name="post_id" value="<?php echo esc_attr( $post_id ); ?>">
	<input type="hidden" name="post_type" value="<?php echo esc_attr( $type ); ?>">
	<?php echo bap_nonce_field( 'bap_admin_post' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>

	<div class="bap-grid cols-12">
		<div class="bap-col-8 bap-stack">
			<div class="bap-form-section">
				<div class="bap-form-section-head"><span class="bap-form-section-title">محتوای <?php echo esc_html( $type_label ); ?></span></div>
				<div class="bap-form-section-body">
					<div class="bap-field" style="margin-bottom:12px">
						<label class="bap-label" for="content-title">عنوان</label>
						<input type="text" id="content-title" name="title" class="bap-input" value="<?php echo esc_attr( $title ); ?>" style="font-size:16px;font-weight:600">
					</div>
					<div class="bap-field">
						<label class="bap-label">متن اصلی</label>
						<?php
						wp_editor(
							$content,
							'content',
							array(
								'textarea_name' => 'content',
								'textarea_rows' => 16,
								'media_buttons' => true,
								'editor_class'  => 'bap-editor',
								'quicktags'     => true,
							)
						);
						?>
					</div>
					<?php if ( 'post' === $type ) : ?>
						<div class="bap-field" style="margin-top:12px">
							<label class="bap-label" for="content-excerpt">خلاصه (اختیاری)</label>
							<textarea id="content-excerpt" name="excerpt" class="bap-textarea" rows="2"><?php echo esc_textarea( $excerpt ); ?></textarea>
							<div class="bap-help">در فهرست نوشته‌ها و آرشیوها نمایش داده می‌شود.</div>
						</div>
					<?php endif; ?>
				</div>
			</div>

			<?php if ( 'post' === $type ) : ?>
				<div class="bap-form-section">
					<div class="bap-form-section-head"><span class="bap-form-section-title">دسته‌بندی و برچسب‌ها</span></div>
					<div class="bap-form-section-body">
						<div class="bap-form-grid">
							<div class="bap-field span-6">
								<label class="bap-label">دسته‌ها</label>
								<div style="max-height:220px;overflow:auto;border:1px solid var(--bap-border);border-radius:9px;padding:8px;display:flex;flex-direction:column;gap:3px">
									<?php if ( empty( $cats ) ) : ?>
										<span class="bap-help">دسته نوشته‌ای وجود ندارد.</span>
									<?php endif; ?>
									<?php foreach ( $cats as $c ) : ?>
										<label class="bap-check">
											<input type="checkbox" name="cats[]" value="<?php echo esc_attr( $c->term_id ); ?>" <?php checked( in_array( (int) $c->term_id, array_map( 'intval', (array) $cat_ids ), true ) ); ?>>
											<?php echo esc_html( $c->name ); ?> <span class="bap-help">(<?php echo esc_html( bap_fa_digits( $c->count ) ); ?>)</span>
										</label>
									<?php endforeach; ?>
								</div>
							</div>
							<div class="bap-field span-6">
								<label class="bap-label" for="content-tags">برچسب‌ها (با کاما جدا کنید)</label>
								<textarea id="content-tags" name="tags" class="bap-textarea" rows="4" placeholder="ابزار، تعمیر، راهنما"><?php echo esc_textarea( $tags ); ?></textarea>
								<div class="bap-help">برچسب‌های جدید به‌صورت خودکار ساخته می‌شوند.</div>
							</div>
						</div>
					</div>
				</div>
			<?php endif; ?>
		</div>

		<div class="bap-col-4 bap-stack">
			<div class="bap-form-section">
				<div class="bap-form-section-head"><span class="bap-form-section-title">انتشار</span></div>
				<div class="bap-form-section-body">
					<div class="bap-field">
						<label class="bap-label" for="content-status">وضعیت</label>
						<select id="content-status" name="status" class="bap-select">
							<?php foreach ( $status_options as $sk => $sl ) : ?>
								<option value="<?php echo esc_attr( $sk ); ?>" <?php selected( $status, $sk ); ?>><?php echo esc_html( $sl ); ?></option>
							<?php endforeach; ?>
						</select>
					</div>
					<div class="bap-form-grid" style="margin-top:10px">
						<div class="bap-field span-6">
							<label class="bap-label" for="content-date">تاریخ انتشار</label>
							<input type="date" id="content-date" name="post_date" class="bap-input" value="<?php echo esc_attr( $post_date ); ?>">
						</div>
						<div class="bap-field span-6">
							<label class="bap-label" for="content-time">ساعت</label>
							<input type="time" id="content-time" name="post_time" class="bap-input" value="<?php echo esc_attr( $post_time ); ?>">
						</div>
					</div>
					<div class="bap-field" style="margin-top:10px">
						<label class="bap-label" for="content-slug">نامک (URL)</label>
						<input type="text" id="content-slug" name="slug" class="bap-input" dir="ltr" value="<?php echo esc_attr( $slug ); ?>" placeholder="خودکار از عنوان">
					</div>
					<div class="bap-field" style="margin-top:10px">
						<label class="bap-label" for="content-comments">وضعیت دیدگاه‌ها</label>
						<select id="content-comments" name="comment_status" class="bap-select">
							<option value="open" <?php selected( $comment_status, 'open' ); ?>>باز (امکان ثبت دیدگاه)</option>
							<option value="closed" <?php selected( $comment_status, 'closed' ); ?>>بسته</option>
						</select>
					</div>
					<?php if ( $post ) : ?>
						<div class="bap-kv" style="margin-top:12px">
							<dt>شناسه</dt>
							<dd><?php echo esc_html( bap_fa_digits( $post_id ) ); ?></dd>
							<dt>آخرین ویرایش</dt>
							<dd><?php echo esc_html( bap_format_date( get_post_timestamp( $post, 'modified' ), true ) ); ?></dd>
							<dt>بازدید/دیدگاه</dt>
							<dd><?php echo esc_html( bap_fa_digits( get_comments_number( $post_id ) ) ); ?> دیدگاه</dd>
						</div>
					<?php endif; ?>
					<div style="margin-top:14px">
						<button type="submit" class="bap-btn bap-btn-accent bap-btn-block"><?php echo bap_icon( 'check', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> <?php echo $is_new ? 'ایجاد و ذخیره' : 'ذخیره تغییرات'; ?></button>
					</div>
				</div>
			</div>

			<div class="bap-form-section">
				<div class="bap-form-section-head"><span class="bap-form-section-title">تصویر شاخص</span></div>
				<div class="bap-form-section-body">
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
			</div>
		</div>
	</div>

	<div class="bap-form-actions">
		<button type="submit" class="bap-btn bap-btn-accent"><?php echo bap_icon( 'check', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> <?php echo $is_new ? 'ایجاد و ذخیره' : 'ذخیره تغییرات'; ?></button>
		<a class="bap-btn bap-btn-outline" href="<?php echo esc_url( bap_url( 'content', array( 'type' => $type ) ) ); ?>">انصراف</a>
		<?php if ( $post ) : ?>
			<a class="bap-btn bap-btn-ghost" target="_blank" rel="noopener" href="<?php echo esc_url( get_permalink( $post_id ) ); ?>"><?php echo bap_icon( 'external', 15 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> مشاهده در سایت</a>
		<?php endif; ?>
	</div>
</form>
