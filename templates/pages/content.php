<?php
/**
 * Content page: tabs for posts, pages, and post categories.
 *
 * @package BagheriAdminPanel
 *
 * @var string $slug
 * @var array  $page
 * @var object $admin
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only filters.
$type   = isset( $_GET['type'] ) ? sanitize_key( wp_unslash( $_GET['type'] ) ) : 'post';
$tab    = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
$s      = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
$status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : 'all';
$cat    = isset( $_GET['cat'] ) ? absint( wp_unslash( $_GET['cat'] ) ) : 0;
$paged  = bap_paged();
$per    = bap_per_page( 20 );
// phpcs:enable

if ( ! in_array( $type, array( 'post', 'page' ), true ) ) {
	$type = 'post';
}
if ( ! in_array( $status, array( 'all', 'publish', 'draft', 'pending', 'private', 'trash' ), true ) ) {
	$status = 'all';
}
if ( ! in_array( $tab, array( '', 'categories' ), true ) ) {
	$tab = '';
}
if ( 'page' === $type ) {
	$tab = '';
}

$base_url = bap_url( 'content' );

// ---- Categories tab ----
if ( 'categories' === $tab ) {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- edit target.
	$edit_id   = isset( $_GET['edit'] ) ? absint( wp_unslash( $_GET['edit'] ) ) : 0;
	$edit_term = $edit_id ? get_term( $edit_id, 'category' ) : null;
	$edit_term = ( $edit_term && ! is_wp_error( $edit_term ) ) ? $edit_term : null;
	if ( ! $edit_term ) {
		$edit_id = 0;
	}
	$cats = get_categories(
		array(
			'hide_empty' => false,
			'number'     => 500,
		)
	);
	$cat_form_action = bap_url( 'content', array( 'type' => 'post', 'tab' => 'categories' ) );
	?>
	<div class="bap-guide">
		<?php echo bap_icon( 'info', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		<span>دسته‌بندی نوشته‌های وبلاگ. برای دسته‌های محصولات به بخش «دسته‌بندی‌ها» (زیر محصولات) بروید. حذف یک دسته نوشته، نوشته‌های آن را به دسته پیش‌فرض وردپرس منتقل می‌کند.</span>
	</div>
	<div class="bap-grid cols-12">
		<div class="bap-col-7">
			<div class="bap-card">
				<div class="bap-card-head"><div class="bap-card-title"><?php echo bap_icon( 'category', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> دسته‌های نوشته‌ها <span class="bap-card-sub">(<?php echo esc_html( bap_fa_digits( count( $cats ) ) ); ?> دسته)</span></div></div>
				<div class="bap-card-body" style="padding:0">
					<?php if ( empty( $cats ) ) : ?>
						<div class="bap-empty"><div class="bap-empty-title">هنوز دسته‌ای وجود ندارد</div></div>
					<?php else : ?>
						<table class="bap-table">
							<thead><tr><th>نام</th><th>نامک</th><th>والد</th><th>تعداد نوشته</th><th class="col-actions">عملیات</th></tr></thead>
							<tbody>
								<?php foreach ( $cats as $c ) : ?>
									<?php $parent = $c->parent ? get_term( $c->parent, 'category' ) : null; ?>
									<tr>
										<td><a class="row-title" href="<?php echo esc_url( add_query_arg( array( 'page' => 'bagheri-content', 'type' => 'post', 'tab' => 'categories', 'edit' => $c->term_id ), admin_url( 'admin.php' ) ) ); ?>#bap-wpcat-form"><?php echo esc_html( $c->name ); ?></a></td>
										<td class="text-muted" dir="ltr"><?php echo esc_html( $c->slug ); ?></td>
										<td class="text-muted"><?php echo $parent && ! is_wp_error( $parent ) ? esc_html( $parent->name ) : '—'; ?></td>
										<td class="num"><?php echo esc_html( bap_fa_digits( $c->count ) ); ?></td>
										<td class="col-actions">
											<a class="bap-icon-action" href="<?php echo esc_url( add_query_arg( array( 'page' => 'bagheri-content', 'type' => 'post', 'tab' => 'categories', 'edit' => $c->term_id ), admin_url( 'admin.php' ) ) ); ?>#bap-wpcat-form" title="ویرایش"><?php echo bap_icon( 'edit', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></a>
											<a class="bap-icon-action danger" href="<?php echo esc_url( bap_action_url( 'content_term_delete', array( 'id' => $c->term_id ) ) ); ?>" data-bap-confirm="<?php echo esc_attr( sprintf( 'دسته «%s» حذف شود؟ نوشته‌های آن به دسته پیش‌فرض منتقل می‌شوند.', $c->name ) ); ?>" data-bap-danger title="حذف"><?php echo bap_icon( 'trash', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></a>
										</td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					<?php endif; ?>
				</div>
			</div>
		</div>
		<div class="bap-col-5">
			<div class="bap-card" id="bap-wpcat-form">
				<div class="bap-card-head">
					<div class="bap-card-title"><?php echo bap_icon( $edit_id ? 'edit' : 'plus', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> <?php echo $edit_id ? 'ویرایش دسته نوشته' : 'افزودن دسته نوشته'; ?></div>
					<?php if ( $edit_id ) : ?><a class="bap-btn bap-btn-ghost bap-btn-sm" href="<?php echo esc_url( bap_url( 'content', array( 'type' => 'post', 'tab' => 'categories' ) ) ); ?>">لغو ویرایش</a><?php endif; ?>
				</div>
				<div class="bap-card-body">
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="bap-cat-form">
						<input type="hidden" name="action" value="bap_action">
						<input type="hidden" name="do" value="content_term_save">
						<input type="hidden" name="term_id" value="<?php echo esc_attr( $edit_id ); ?>">
						<?php echo bap_nonce_field( 'bap_admin_post' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						<div class="bap-field">
							<label class="bap-label" for="wpcat-name">نام دسته <span class="req">*</span></label>
							<input type="text" id="wpcat-name" name="name" class="bap-input" value="<?php echo esc_attr( $edit_term ? $edit_term->name : '' ); ?>" required>
						</div>
						<div class="bap-field">
							<label class="bap-label" for="wpcat-slug">نامک (اختیاری)</label>
							<input type="text" id="wpcat-slug" name="slug" class="bap-input" dir="ltr" value="<?php echo esc_attr( $edit_term ? $edit_term->slug : '' ); ?>">
						</div>
						<div class="bap-field">
							<label class="bap-label" for="wpcat-parent">دسته والد</label>
							<select id="wpcat-parent" name="parent" class="bap-select">
								<option value="0">— بدون والد —</option>
								<?php foreach ( $cats as $c ) : ?>
									<?php if ( $edit_id && (int) $c->term_id === $edit_id ) { continue; } ?>
									<option value="<?php echo esc_attr( $c->term_id ); ?>" <?php selected( $edit_term ? (int) $edit_term->parent : 0, (int) $c->term_id ); ?>><?php echo esc_html( $c->name ); ?></option>
								<?php endforeach; ?>
							</select>
						</div>
						<div class="bap-field">
							<label class="bap-label" for="wpcat-desc">توضیحات</label>
							<textarea id="wpcat-desc" name="description" class="bap-textarea" rows="3"><?php echo esc_textarea( $edit_term ? $edit_term->description : '' ); ?></textarea>
						</div>
						<div class="bap-row">
							<button type="submit" class="bap-btn bap-btn-accent"><?php echo bap_icon( 'check', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> <?php echo $edit_id ? 'ذخیره تغییرات' : 'افزودن دسته'; ?></button>
						</div>
					</form>
				</div>
			</div>
		</div>
	</div>
	<?php
	return;
}

// ---- Posts/Pages list ----
$result = BAP_Module_Content::query(
	array(
		'type'   => $type,
		's'      => $s,
		'status' => $status,
		'cat'    => $cat,
		'paged'  => $paged,
		'per'    => $per,
	)
);
$posts = $result['posts'];

$base_args = array_filter(
	array(
		'type'     => 'page' === $type ? 'page' : '',
		's'        => $s,
		'status'   => 'all' !== $status ? $status : '',
		'cat'      => $cat ? $cat : '',
		'per_page' => $per,
	),
	static function ( $v ) {
		return '' !== $v && null !== $v;
	}
);

$status_tabs = array(
	'all'     => 'همه',
	'publish' => 'منتشرشده',
	'draft'   => 'پیش‌نویس',
	'pending' => 'در انتظار بررسی',
	'private' => 'خصوصی',
	'trash'   => 'زباله‌دان',
);

if ( 'post' === $type ) {
	$cats = get_categories( array( 'hide_empty' => false, 'number' => 500 ) );
} else {
	$cats = array();
}
?>

<div class="bap-guide">
	<?php echo bap_icon( 'info', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
	<span>مدیریت نوشته‌ها و برگه‌های سایت با ویرایشگر استاندارد وردپرس (TinyMCE با دکمه‌های رسانه). تصویر شاخص از کتابخانه رسانه انتخاب می‌شود. برای دسته‌بندی نوشته‌ها از زبانه «دسته‌های نوشته» استفاده کنید.</span>
</div>

<div class="bap-tabs">
	<a class="bap-tab<?php echo 'post' === $type && '' === $tab ? ' is-active' : ''; ?>" href="<?php echo esc_url( bap_url( 'content', array( 'type' => 'post' ) ) ); ?>"><?php echo bap_icon( 'content', 15 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> نوشته‌ها</a>
	<a class="bap-tab<?php echo 'page' === $type ? ' is-active' : ''; ?>" href="<?php echo esc_url( bap_url( 'content', array( 'type' => 'page' ) ) ); ?>"><?php echo bap_icon( 'content', 15 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> برگه‌ها</a>
	<a class="bap-tab" href="<?php echo esc_url( bap_url( 'content', array( 'type' => 'post', 'tab' => 'categories' ) ) ); ?>"><?php echo bap_icon( 'category', 15 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> دسته‌های نوشته</a>
	<a class="bap-tab" href="<?php echo esc_url( bap_url( 'comments' ) ); ?>"><?php echo bap_icon( 'comments', 15 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> دیدگاه‌ها</a>
	<a class="bap-tab" href="<?php echo esc_url( bap_url( 'media' ) ); ?>"><?php echo bap_icon( 'media', 15 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> رسانه‌ها</a>
</div>

<div class="bap-card">
	<div class="bap-toolbar" style="border-bottom:0;padding-bottom:2px">
		<div class="bap-range-pills">
			<?php foreach ( $status_tabs as $sk => $sl ) : ?>
				<?php
				$tab_args = $base_args;
				unset( $tab_args['status'], $tab_args['per_page'] );
				if ( 'all' !== $sk ) {
					$tab_args['status'] = $sk;
				}
				if ( 'page' === $type ) {
					$tab_args['type'] = 'page';
				}
				?>
				<a href="<?php echo esc_url( add_query_arg( $tab_args, $base_url ) ); ?>" class="bap-range-pill<?php echo $status === $sk ? ' is-active' : ''; ?>"><?php echo esc_html( $sl ); ?></a>
			<?php endforeach; ?>
		</div>
	</div>

	<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="bap-toolbar">
		<input type="hidden" name="page" value="bagheri-content">
		<?php if ( 'page' === $type ) : ?><input type="hidden" name="type" value="page"><?php endif; ?>
		<input type="hidden" name="status" value="<?php echo esc_attr( $status ); ?>">
		<div class="bap-toolbar-search">
			<?php echo bap_icon( 'search', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<input type="search" name="s" value="<?php echo esc_attr( $s ); ?>" class="bap-input" placeholder="جستجوی عنوان یا متن…">
		</div>
		<?php if ( $cats ) : ?>
			<select name="cat" class="bap-select" aria-label="دسته">
				<option value="0">همه دسته‌ها</option>
				<?php foreach ( $cats as $c ) : ?>
					<option value="<?php echo esc_attr( $c->term_id ); ?>" <?php selected( $cat, $c->term_id ); ?>><?php echo esc_html( $c->name ); ?> (<?php echo esc_html( bap_fa_digits( $c->count ) ); ?>)</option>
				<?php endforeach; ?>
			</select>
		<?php endif; ?>
		<button type="submit" class="bap-btn bap-btn-primary bap-btn-sm"><?php echo bap_icon( 'filter', 15 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> اعمال</button>
		<?php if ( $s || $cat || 'all' !== $status ) : ?>
			<a href="<?php echo esc_url( bap_url( 'content', 'page' === $type ? array( 'type' => 'page' ) : array() ) ); ?>" class="bap-btn bap-btn-ghost bap-btn-sm">حذف فیلترها</a>
		<?php endif; ?>
		<span class="bap-spacer"></span>
		<span class="bap-badge tone-neutral"><?php echo esc_html( bap_fa_digits( $result['total'] ) ); ?> مورد</span>
	</form>

	<div class="bap-table-wrap">
		<table class="bap-table">
			<thead>
				<tr>
					<th>عنوان</th>
					<th>دسته‌ها</th>
					<th>نویسنده</th>
					<th>تاریخ</th>
					<th>وضعیت</th>
					<th>دیدگاه‌ها</th>
					<th class="col-actions">عملیات</th>
				</tr>
			</thead>
			<tbody>
				<?php if ( empty( $posts ) ) : ?>
					<tr>
						<td colspan="7">
							<div class="bap-empty">
								<div class="bap-empty-icon"><?php echo bap_icon( 'content', 30 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
								<div class="bap-empty-title"><?php echo esc_html( ( $s || $cat || 'all' !== $status ) ? 'محتوایی با این فیلترها پیدا نشد' : ( 'page' === $type ? 'هنوز برگه‌ای ثبت نشده است' : 'هنوز نوشته‌ای ثبت نشده است' ) ); ?></div>
								<div class="bap-empty-text">از دکمه «افزودن» در بالای صفحه برای ایجاد مورد جدید استفاده کنید.</div>
							</div>
						</td>
					</tr>
				<?php endif; ?>
				<?php foreach ( $posts as $p ) : ?>
					<?php
					$p_id     = (int) $p->ID;
					$author   = get_userdata( (int) $p->post_author );
					$p_cats   = 'post' === $p->post_type ? get_the_category( $p_id ) : array();
					$thumb    = get_the_post_thumbnail_url( $p_id, 'thumbnail' );
					$st_label = array(
						'publish' => array( 'منتشرشده', 'success' ),
						'draft'   => array( 'پیش‌نویس', 'neutral' ),
						'pending' => array( 'در انتظار بررسی', 'warning' ),
						'private' => array( 'خصوصی', 'info' ),
						'future'  => array( 'زمان‌بندی‌شده', 'info' ),
						'trash'   => array( 'زباله‌دان', 'danger' ),
					);
					$sl = isset( $st_label[ $p->post_status ] ) ? $st_label[ $p->post_status ] : array( $p->post_status, 'neutral' );
					$comments_n = get_comments_number( $p_id );
					?>
					<tr>
						<td>
							<div class="bap-prod-cell" style="display:flex;gap:9px;align-items:center">
								<?php if ( $thumb ) : ?>
									<img class="bap-thumb" src="<?php echo esc_url( $thumb ); ?>" alt="" width="42" height="42" loading="lazy">
								<?php else : ?>
									<span class="bap-thumb-placeholder"><?php echo bap_icon( 'content', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
								<?php endif; ?>
								<div class="bap-prod-info">
									<a class="row-title" href="<?php echo esc_url( bap_url( 'content-edit', array( 'id' => $p_id ) ) ); ?>"><?php echo esc_html( $p->post_title ? $p->post_title : '(بدون عنوان)' ); ?></a>
									<div class="row-sub">شناسه <?php echo esc_html( bap_fa_digits( $p_id ) ); ?> • <?php echo 'page' === $p->post_type ? 'برگه' : 'نوشته'; ?></div>
								</div>
							</div>
						</td>
						<td class="text-muted">
							<?php
							if ( $p_cats ) {
								echo esc_html( implode( '، ', wp_list_pluck( $p_cats, 'name' ) ) );
							} else {
								echo '—';
							}
							?>
						</td>
						<td class="text-muted"><?php echo $author ? esc_html( $author->display_name ) : '—'; ?></td>
						<td class="text-muted"><?php echo esc_html( bap_format_date( get_post_timestamp( $p, 'date' ) ) ); ?></td>
						<td><span class="bap-badge tone-<?php echo esc_attr( $sl[1] ); ?> is-dot"><?php echo esc_html( $sl[0] ); ?></span></td>
						<td class="num">
							<?php if ( 'post' === $p->post_type ) : ?>
								<a href="<?php echo esc_url( bap_url( 'comments', array( 'post' => $p_id ) ) ); ?>"><?php echo esc_html( bap_fa_digits( $comments_n ) ); ?></a>
							<?php else : ?>
								—
							<?php endif; ?>
						</td>
						<td class="col-actions">
							<a class="bap-icon-action" href="<?php echo esc_url( bap_url( 'content-edit', array( 'id' => $p_id ) ) ); ?>" title="ویرایش" aria-label="ویرایش"><?php echo bap_icon( 'edit', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></a>
							<?php if ( 'trash' === $p->post_status ) : ?>
								<a class="bap-icon-action" href="<?php echo esc_url( bap_action_url( 'content_restore', array( 'id' => $p_id ) ) ); ?>" title="بازیابی" aria-label="بازیابی"><?php echo bap_icon( 'undo', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></a>
								<a class="bap-icon-action danger" href="<?php echo esc_url( bap_action_url( 'content_delete', array( 'id' => $p_id ) ) ); ?>" data-bap-confirm="این محتوا برای همیشه حذف می‌شود. آیا مطمئن هستید؟" data-bap-danger title="حذف کامل"><?php echo bap_icon( 'trash', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></a>
							<?php else : ?>
								<a class="bap-icon-action" target="_blank" rel="noopener" href="<?php echo esc_url( get_permalink( $p_id ) ); ?>" title="مشاهده در سایت"><?php echo bap_icon( 'eye', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></a>
								<a class="bap-icon-action danger" href="<?php echo esc_url( bap_action_url( 'content_trash', array( 'id' => $p_id ) ) ); ?>" data-bap-confirm="این محتوا به زباله‌دان منتقل می‌شود. ادامه می‌دهید؟" title="انتقال به زباله‌دان"><?php echo bap_icon( 'trash', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></a>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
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
