<?php
/**
 * Media library page: upload zone + grid + delete.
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
$type  = isset( $_GET['type'] ) ? sanitize_key( wp_unslash( $_GET['type'] ) ) : 'all';
$paged = bap_paged();
$per   = 24;
// phpcs:enable

if ( ! in_array( $type, array( 'all', 'image', 'file' ), true ) ) {
	$type = 'all';
}

$result = BAP_Module_Media::query(
	array(
		's'     => $s,
		'type'  => $type,
		'paged' => $paged,
		'per'   => $per,
	)
);

$base_url  = bap_url( 'media' );
$base_args = array_filter(
	array(
		's'    => $s,
		'type' => 'all' !== $type ? $type : '',
	),
	static function ( $v ) {
		return '' !== $v && null !== $v;
	}
);

$type_tabs = array(
	'all'   => 'همه فایل‌ها',
	'image' => 'تصاویر',
	'file'  => 'اسناد',
);

$max_upload = wp_max_upload_size();
?>

<div class="bap-guide">
	<?php echo bap_icon( 'info', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
	<span>کتابخانه رسانه وردپرس: تصاویر محصولات، تصویر شاخص نوشته‌ها و فایل‌های سایت از این بخش بارگذاری و مدیریت می‌شوند. حداکثر حجم هر فایل طبق تنظیمات سرور <?php echo esc_html( bap_format_bytes( $max_upload ) ); ?> است. فقط انواع فایل مجاز وردپرس پذیرفته می‌شوند.</span>
</div>

<!-- Upload -->
<div class="bap-card" style="margin-bottom:16px">
	<div class="bap-card-head"><div class="bap-card-title"><?php echo bap_icon( 'upload', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> بارگذاری فایل جدید</div></div>
	<div class="bap-card-body">
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data" id="bap-upload-form">
			<input type="hidden" name="action" value="bap_action">
			<input type="hidden" name="do" value="media_upload">
			<?php echo bap_nonce_field( 'bap_admin_post' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<input type="file" id="bap-upload-input" name="media_files[]" multiple accept="image/*,.pdf,.zip,.doc,.docx,.xls,.xlsx,.csv,.txt" style="display:none">
			<div class="bap-upload-zone" id="bap-upload-zone" role="button" tabindex="0" aria-label="انتخاب فایل برای بارگذاری">
				<div style="margin-bottom:6px;color:var(--bap-secondary)"><?php echo bap_icon( 'upload', 26 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
				<div class="bap-upload-text" style="font-weight:700;color:var(--bap-text)">فایل‌ها را اینجا رها کنید یا برای انتخاب کلیک کنید</div>
				<div class="bap-help" style="margin-top:4px">می‌توانید چند فایل را هم‌زمان انتخاب کنید (تصویر، PDF، Word، Excel، ZIP). حداکثر هر فایل: <?php echo esc_html( bap_format_bytes( $max_upload ) ); ?></div>
			</div>
			<noscript><button type="submit" class="bap-btn bap-btn-accent" style="margin-top:10px">بارگذاری</button></noscript>
		</form>
	</div>
</div>

<div class="bap-card">
	<div class="bap-toolbar" style="border-bottom:0;padding-bottom:2px">
		<div class="bap-range-pills">
			<?php foreach ( $type_tabs as $tk => $tl ) : ?>
				<?php
				$tab_args = $base_args;
				unset( $tab_args['type'] );
				if ( 'all' !== $tk ) {
					$tab_args['type'] = $tk;
				}
				?>
				<a href="<?php echo esc_url( add_query_arg( $tab_args, $base_url ) ); ?>" class="bap-range-pill<?php echo $type === $tk ? ' is-active' : ''; ?>"><?php echo esc_html( $tl ); ?></a>
			<?php endforeach; ?>
		</div>
	</div>
	<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="bap-toolbar">
		<input type="hidden" name="page" value="bagheri-media">
		<input type="hidden" name="type" value="<?php echo esc_attr( $type ); ?>">
		<div class="bap-toolbar-search">
			<?php echo bap_icon( 'search', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<input type="search" name="s" value="<?php echo esc_attr( $s ); ?>" class="bap-input" placeholder="جستجوی نام یا عنوان فایل…">
		</div>
		<button type="submit" class="bap-btn bap-btn-primary bap-btn-sm"><?php echo bap_icon( 'search', 15 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> جستجو</button>
		<?php if ( $s ) : ?>
			<a href="<?php echo esc_url( bap_url( 'media', 'all' !== $type ? array( 'type' => $type ) : array() ) ); ?>" class="bap-btn bap-btn-ghost bap-btn-sm">حذف جستجو</a>
		<?php endif; ?>
		<span class="bap-spacer"></span>
		<span class="bap-badge tone-neutral"><?php echo esc_html( bap_fa_digits( $result['total'] ) ); ?> فایل</span>
	</form>

	<div class="bap-card-body">
		<?php if ( empty( $result['ids'] ) ) : ?>
			<div class="bap-empty">
				<div class="bap-empty-icon"><?php echo bap_icon( 'media', 30 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
				<div class="bap-empty-title"><?php echo esc_html( $s ? 'فایلی با این جستجو پیدا نشد' : 'هنوز فایلی بارگذاری نشده است' ); ?></div>
				<div class="bap-empty-text">از ناحیه بارگذاری بالای صفحه، اولین تصویر یا فایل را اضافه کنید.</div>
			</div>
		<?php else : ?>
			<div class="bap-media-grid">
				<?php foreach ( $result['ids'] as $att_id ) : ?>
					<?php
					$att     = get_post( $att_id );
					$mime    = get_post_mime_type( $att_id );
					$is_img  = 0 === strpos( (string) $mime, 'image/' );
					$thumb   = $is_img ? wp_get_attachment_image_url( $att_id, 'thumbnail' ) : '';
					$full    = wp_get_attachment_url( $att_id );
					$file    = get_attached_file( $att_id );
					$size    = $file && file_exists( $file ) ? filesize( $file ) : 0;
					?>
					<div class="bap-media-item">
						<a class="bap-media-thumb" href="<?php echo esc_url( $full ); ?>" target="_blank" rel="noopener">
							<?php if ( $thumb ) : ?>
								<img src="<?php echo esc_url( $thumb ); ?>" alt="<?php echo esc_attr( $att->post_title ); ?>" loading="lazy">
							<?php else : ?>
								<span style="display:flex;align-items:center;justify-content:center;height:100%;color:var(--bap-text-3)"><?php echo bap_icon( 'content', 28 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
							<?php endif; ?>
						</a>
						<div class="bap-media-info">
							<div class="bap-media-name" title="<?php echo esc_attr( $att->post_title ); ?>"><?php echo esc_html( $att->post_title ? $att->post_title : basename( (string) $file ) ); ?></div>
							<div class="bap-media-meta"><?php echo esc_html( $mime ); ?> • <?php echo esc_html( bap_format_bytes( $size ) ); ?></div>
							<div class="bap-media-meta"><?php echo esc_html( bap_format_date( get_post_timestamp( $att ) ) ); ?></div>
						</div>
						<div class="bap-media-actions">
							<button type="button" class="bap-icon-action" data-bap-copy="<?php echo esc_attr( $full ); ?>" title="کپی نشانی فایل"><?php echo bap_icon( 'copy', 15 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></button>
							<a class="bap-icon-action" href="<?php echo esc_url( admin_url( 'post.php?post=' . $att_id . '&action=edit' ) ); ?>" title="ویرایش در وردپرس"><?php echo bap_icon( 'edit', 15 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></a>
							<a class="bap-icon-action danger" href="<?php echo esc_url( bap_action_url( 'media_delete', array( 'id' => $att_id ) ) ); ?>" data-bap-confirm="این فایل برای همیشه از کتابخانه و سرور حذف می‌شود. اگر در جایی استفاده شده باشد، جای تصویر خالی می‌ماند. ادامه می‌دهید؟" data-bap-danger title="حذف فایل"><?php echo bap_icon( 'trash', 15 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></a>
						</div>
					</div>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>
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
