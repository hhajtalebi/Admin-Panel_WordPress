<?php
/**
 * Comments moderation page, including pending (unapproved) comments.
 *
 * @package BagheriAdminPanel
 *
 * @var string $slug
 * @var array  $page
 * @var object $admin
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only filters.
$status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : 'all';
$s      = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
$paged  = bap_paged();
$per    = bap_per_page( 20 );
// phpcs:enable

if ( ! in_array( $status, array( 'all', 'hold', 'approve', 'spam', 'trash' ), true ) ) {
	$status = 'all';
}

$result   = BAP_Module_Content::query_comments(
	array(
		'status' => $status,
		's'      => $s,
		'paged'  => $paged,
		'per'    => $per,
	)
);
$comments = $result['comments'];
$counts   = $result['counts'];

$base_url  = bap_url( 'comments' );
$base_args = array_filter(
	array(
		's'        => $s,
		'per_page' => $per,
	),
	static function ( $v ) {
		return '' !== $v && null !== $v;
	}
);

$status_tabs = array(
	'all'     => 'همه',
	'hold'    => 'در انتظار تأیید',
	'approve' => 'تأییدشده',
	'spam'    => 'هرزنامه',
	'trash'   => 'زباله‌دان',
);
?>

<div class="bap-guide">
	<?php echo bap_icon( 'info', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
	<span>مدیریت دیدگاه‌های نوشته‌ها و محصولات. دیدگاه‌های «در انتظار تأیید» تا زمانی که تأیید نشوند در سایت نمایش داده نمی‌شوند. عملیات تأیید، رد، هرزنامه، زباله‌دان و حذف از مسیر استاندارد وردپرس انجام می‌شود و شمارنده دیدگاه‌های نوشته به‌روزرسانی می‌گردد.</span>
</div>

<div class="bap-card">
	<div class="bap-toolbar" style="border-bottom:0;padding-bottom:2px">
		<div class="bap-range-pills">
			<?php foreach ( $status_tabs as $sk => $sl ) : ?>
				<?php
				$tab_args = $base_args;
				unset( $tab_args['per_page'] );
				$tab_args['status'] = $sk;
				?>
				<a href="<?php echo esc_url( add_query_arg( $tab_args, $base_url ) ); ?>" class="bap-range-pill<?php echo $status === $sk ? ' is-active' : ''; ?>">
					<?php echo esc_html( $sl ); ?> <span style="opacity:.65">(<?php echo esc_html( bap_fa_digits( isset( $counts[ $sk ] ) ? $counts[ $sk ] : 0 ) ); ?>)</span>
				</a>
			<?php endforeach; ?>
		</div>
	</div>

	<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="bap-toolbar">
		<input type="hidden" name="page" value="bagheri-comments">
		<input type="hidden" name="status" value="<?php echo esc_attr( $status ); ?>">
		<div class="bap-toolbar-search">
			<?php echo bap_icon( 'search', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<input type="search" name="s" value="<?php echo esc_attr( $s ); ?>" class="bap-input" placeholder="جستجو در متن دیدگاه‌ها…">
		</div>
		<button type="submit" class="bap-btn bap-btn-primary bap-btn-sm"><?php echo bap_icon( 'search', 15 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> جستجو</button>
		<?php if ( $s ) : ?>
			<a href="<?php echo esc_url( bap_url( 'comments' ) ); ?>" class="bap-btn bap-btn-ghost bap-btn-sm">حذف جستجو</a>
		<?php endif; ?>
	</form>

	<div class="bap-card-body" style="padding:0">
		<?php if ( empty( $comments ) ) : ?>
			<div class="bap-empty">
				<div class="bap-empty-icon"><?php echo bap_icon( 'comments', 30 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
				<div class="bap-empty-title"><?php echo esc_html( $s ? 'دیدگاهی با این جستجو پیدا نشد' : 'در این وضعیت دیدگاهی وجود ندارد' ); ?></div>
				<div class="bap-empty-text">دیدگاه‌های ثبت‌شده روی نوشته‌ها و محصولات در این بخش نمایش داده می‌شوند.</div>
			</div>
		<?php else : ?>
			<?php foreach ( $comments as $comment ) : ?>
				<?php
				$cid     = (int) $comment->comment_ID;
				$post    = get_post( (int) $comment->comment_post_ID );
				$is_hold = '0' === (string) $comment->comment_approved;
				$st_key  = '1' === (string) $comment->comment_approved ? 'approve' : ( $is_hold ? 'hold' : $comment->comment_approved );
				$st_badge = array(
					'approve' => array( 'تأییدشده', 'success' ),
					'hold'    => array( 'در انتظار تأیید', 'warning' ),
					'spam'    => array( 'هرزنامه', 'danger' ),
					'trash'   => array( 'زباله‌دان', 'neutral' ),
				);
				$sb = isset( $st_badge[ $st_key ] ) ? $st_badge[ $st_key ] : array( $st_key, 'neutral' );
				?>
				<div class="bap-card" style="margin:12px 14px;box-shadow:none">
					<div class="bap-card-body">
						<div class="bap-row is-between" style="align-items:flex-start">
							<div style="min-width:0;flex:1">
								<div class="bap-row" style="gap:8px;margin-bottom:6px">
									<strong><?php echo esc_html( $comment->comment_author ); ?></strong>
									<span class="bap-text-muted" style="color:var(--bap-text-3);font-size:12px" dir="ltr"><?php echo esc_html( $comment->comment_author_email ); ?></span>
									<span class="bap-badge tone-<?php echo esc_attr( $sb[1] ); ?> is-dot"><?php echo esc_html( $sb[0] ); ?></span>
									<?php if ( ! empty( $comment->comment_author_url ) ) : ?>
										<a href="<?php echo esc_url( $comment->comment_author_url ); ?>" target="_blank" rel="noopener nofollow" class="bap-help">وب‌سایت</a>
									<?php endif; ?>
								</div>
								<div style="font-size:13px;line-height:1.9;background:var(--bap-surface-2);border-radius:9px;padding:9px 12px;margin-bottom:8px">
									<?php echo wp_kses_post( wpautop( $comment->comment_content ) ); ?>
								</div>
								<div class="bap-help">
									برای: <?php echo $post ? '<a href="' . esc_url( bap_url( 'content-edit', array( 'id' => $post->ID ) ) ) . '">' . esc_html( $post->post_title ? $post->post_title : '(بدون عنوان)' ) . '</a>' : 'محتوای حذف‌شده'; ?>
									• <?php echo esc_html( bap_format_date( strtotime( $comment->comment_date_gmt . ' UTC' ), true ) ); ?>
									<?php if ( $comment->comment_parent ) : ?> • پاسخ به دیدگاه #<?php echo esc_html( bap_fa_digits( (int) $comment->comment_parent ) ); ?><?php endif; ?>
								</div>
							</div>
							<div class="bap-row" style="flex:none">
								<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline">
									<input type="hidden" name="action" value="bap_action">
									<input type="hidden" name="do" value="comment_moderate">
									<input type="hidden" name="comment_id" value="<?php echo esc_attr( $cid ); ?>">
									<?php echo bap_nonce_field( 'bap_admin_post' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
									<?php if ( $is_hold ) : ?>
										<button type="submit" name="op" value="approve" class="bap-btn bap-btn-accent bap-btn-sm"><?php echo bap_icon( 'check', 14 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> تأیید</button>
									<?php elseif ( '1' === (string) $comment->comment_approved ) : ?>
										<button type="submit" name="op" value="hold" class="bap-btn bap-btn-outline bap-btn-sm">رد به انتظار تأیید</button>
									<?php endif; ?>
								</form>
								<?php if ( ! in_array( $comment->comment_approved, array( 'spam', 'trash' ), true ) ) : ?>
									<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline">
										<input type="hidden" name="action" value="bap_action">
										<input type="hidden" name="do" value="comment_moderate">
										<input type="hidden" name="comment_id" value="<?php echo esc_attr( $cid ); ?>">
										<?php echo bap_nonce_field( 'bap_admin_post' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
										<button type="submit" name="op" value="spam" class="bap-btn bap-btn-outline bap-btn-sm">هرزنامه</button>
										<button type="submit" name="op" value="trash" class="bap-btn bap-btn-ghost bap-btn-sm">زباله‌دان</button>
									</form>
								<?php endif; ?>
								<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline">
									<input type="hidden" name="action" value="bap_action">
									<input type="hidden" name="do" value="comment_moderate">
									<input type="hidden" name="comment_id" value="<?php echo esc_attr( $cid ); ?>">
									<?php echo bap_nonce_field( 'bap_admin_post' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
									<button type="submit" name="op" value="delete" class="bap-btn bap-btn-danger bap-btn-sm" data-bap-confirm="این دیدگاه برای همیشه حذف می‌شود. آیا مطمئن هستید؟" data-bap-danger><?php echo bap_icon( 'trash', 14 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> حذف کامل</button>
								</form>
							</div>
						</div>
					</div>
				</div>
			<?php endforeach; ?>
		<?php endif; ?>
	</div>

	<?php
	BAP_Template::load_template(
		'components/pagination.php',
		array(
			'total'   => (int) $result['total'],
			'paged'   => $paged,
			'per'     => $per,
			'baseUrl' => $base_url,
			'args'    => array_merge( $base_args, array( 'status' => $status ) ),
		)
	);
	?>
</div>
