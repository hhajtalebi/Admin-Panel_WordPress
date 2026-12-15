<?php
/**
 * Lite dashboard: shown instead of the store dashboard when WooCommerce is not
 * active. Displays WordPress-native counts (content, comments, users), recent
 * activity log entries and notifications, so the panel remains useful.
 *
 * @package BagheriAdminPanel
 *
 * @var string $slug
 * @var array  $page
 * @var object $admin
 */

defined( 'ABSPATH' ) || exit;

$counts = wp_count_posts( 'post' );
$page_counts = wp_count_posts( 'page' );
$comment_counts = wp_count_comments();
$user_counts = count_users();

$posts_published = isset( $counts->publish ) ? (int) $counts->publish : 0;
$posts_drafts    = isset( $counts->draft ) ? (int) $counts->draft : 0;
$pages_published = isset( $page_counts->publish ) ? (int) $page_counts->publish : 0;
$comments_total  = isset( $comment_counts->total_comments ) ? (int) $comment_counts->total_comments : 0;
$comments_mod    = isset( $comment_counts->moderated ) ? (int) $comment_counts->moderated : 0;
$users_total     = isset( $user_counts['total_users'] ) ? (int) $user_counts['total_users'] : 0;

$recent_activity = BAP_Database::query_activity( array( 'limit' => 8, 'offset' => 0 ) );
$recent_notifs   = BAP_Database::get_notifications( array( 'limit' => 5, 'offset' => 0 ) );
$action_options  = BAP_Database::activity_action_options();
?>

<div class="bap-guide">
	<?php echo bap_icon( 'info', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
	<span>ووکامرس نصب یا فعال نیست؛ بنابراین داشبورد فروشگاهی (فروش، سفارش‌ها، موجودی) در دسترس نیست. این داشبورد خلاصه‌ای از محتوای وردپرس و فعالیت مدیران را نشان می‌دهد. پس از نصب و فعال‌سازی ووکامرس، همه بخش‌های فروشگاهی به‌صورت خودکار فعال می‌شوند.</span>
</div>

<div class="bap-kpi-grid" style="margin-bottom:16px">
	<div class="bap-kpi">
		<div class="bap-kpi-label">نوشته‌های منتشرشده</div>
		<div class="bap-kpi-value"><?php echo esc_html( bap_fa_digits( $posts_published ) ); ?></div>
		<div class="bap-help"><?php echo esc_html( bap_fa_digits( $posts_drafts ) ); ?> پیش‌نویس</div>
	</div>
	<div class="bap-kpi">
		<div class="bap-kpi-label">برگه‌های منتشرشده</div>
		<div class="bap-kpi-value"><?php echo esc_html( bap_fa_digits( $pages_published ) ); ?></div>
	</div>
	<div class="bap-kpi">
		<div class="bap-kpi-label">دیدگاه‌ها</div>
		<div class="bap-kpi-value"><?php echo esc_html( bap_fa_digits( $comments_total ) ); ?></div>
		<div class="bap-help"><?php echo esc_html( bap_fa_digits( $comments_mod ) ); ?> در انتظار تأیید</div>
	</div>
	<div class="bap-kpi">
		<div class="bap-kpi-label">کاربران سایت</div>
		<div class="bap-kpi-value"><?php echo esc_html( bap_fa_digits( $users_total ) ); ?></div>
	</div>
</div>

<div class="bap-grid cols-12">
	<div class="bap-col-7">
		<div class="bap-card">
			<div class="bap-card-head"><div class="bap-card-title"><?php echo bap_icon( 'activity', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> آخرین فعالیت مدیران</div></div>
			<?php if ( empty( $recent_activity['rows'] ) ) : ?>
				<div class="bap-empty">
					<div class="bap-empty-title">هنوز فعالیتی ثبت نشده است</div>
					<div class="bap-empty-text">هر تغییر مهم در محتوا، کاربران و تنظیمات اینجا ثبت می‌شود.</div>
				</div>
			<?php else : ?>
				<div class="bap-table-wrap">
					<table class="bap-table">
						<thead><tr><th>زمان</th><th>کاربر</th><th>عملیات</th><th>موضوع</th></tr></thead>
						<tbody>
							<?php foreach ( $recent_activity['rows'] as $row ) : ?>
								<?php $u = $row->user_id ? get_userdata( (int) $row->user_id ) : null; ?>
								<tr>
									<td><?php echo esc_html( bap_format_date( strtotime( $row->created_gmt . ' UTC' ), true ) ); ?></td>
									<td><?php echo esc_html( $u ? $u->display_name : 'سیستم' ); ?></td>
									<td><span class="bap-badge tone-neutral"><?php echo esc_html( isset( $action_options[ $row->action ] ) ? $action_options[ $row->action ] : $row->action ); ?></span></td>
									<td><?php echo esc_html( $row->title ); ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
				<div class="bap-card-body" style="border-top:1px solid var(--bap-border)">
					<a class="bap-link-btn" href="<?php echo esc_url( bap_url( 'activity' ) ); ?>">مشاهده کل گزارش فعالیت ←</a>
				</div>
			<?php endif; ?>
		</div>
	</div>
	<div class="bap-col-5">
		<div class="bap-card">
			<div class="bap-card-head"><div class="bap-card-title"><?php echo bap_icon( 'bell', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> آخرین اعلان‌ها</div></div>
			<?php if ( empty( $recent_notifs ) ) : ?>
				<div class="bap-empty">
					<div class="bap-empty-title">اعلانی وجود ندارد</div>
					<div class="bap-empty-text">اعلان‌های فروشگاهی پس از فعال‌سازی ووکامرس فعال می‌شوند؛ اعلان‌های عمومی همچنان اینجا نمایش داده می‌شوند.</div>
				</div>
			<?php else : ?>
				<div class="bap-notif-list" style="max-height:none">
					<?php foreach ( $recent_notifs as $n ) : ?>
						<div class="bap-notif-item<?php echo (int) $n->is_read ? '' : ' is-unread'; ?>">
							<div class="bap-notif-body">
								<div class="bap-notif-title"><?php echo esc_html( $n->title ); ?></div>
								<div class="bap-notif-time"><?php echo esc_html( bap_format_date( strtotime( $n->created_gmt . ' UTC' ), true ) ); ?></div>
							</div>
						</div>
					<?php endforeach; ?>
				</div>
				<div class="bap-card-body" style="border-top:1px solid var(--bap-border)">
					<a class="bap-link-btn" href="<?php echo esc_url( bap_url( 'notifications' ) ); ?>">مشاهده همه اعلان‌ها ←</a>
				</div>
			<?php endif; ?>
		</div>
	</div>
</div>
