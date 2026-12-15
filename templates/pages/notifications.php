<?php
/**
 * Notifications page: paginated list of real, data-driven notifications with
 * filter by type, unread state and mark-as-read operations.
 *
 * @package BagheriAdminPanel
 *
 * @var string $slug
 * @var array  $page
 * @var object $admin
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only filters.
$type   = isset( $_GET['type'] ) ? sanitize_key( wp_unslash( $_GET['type'] ) ) : '';
$unread = ! empty( $_GET['unread'] );
$paged  = bap_paged();
$per    = bap_per_page( 20 );
// phpcs:enable

$labels = BAP_Module_Notifications::type_labels();
if ( '' !== $type && ! isset( $labels[ $type ] ) ) {
	$type = '';
}

$offset = ( $paged - 1 ) * $per;

if ( $unread ) {
	// Unread-only listing cannot use the generic query (it ignores unread_only with type combo cleanly), so query directly.
	$total = BAP_Database::count_notifications( true );
	$rows  = BAP_Database::get_notifications(
		array(
			'limit'       => $per,
			'offset'      => $offset,
			'unread_only' => true,
			'type'        => $type,
		)
	);
} else {
	$total_all = BAP_Database::count_notifications( false );
	if ( '' !== $type ) {
		global $wpdb;
		$table = BAP_Database::notifications_table();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery -- internal table, prepared.
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE type = %s", $type ) );
	} else {
		$total = $total_all;
	}
	$rows = BAP_Database::get_notifications(
		array(
			'limit'  => $per,
			'offset' => $offset,
			'type'   => $type,
		)
	);
}

$unread_total = BAP_Database::count_unread_notifications();
$all_total    = BAP_Database::count_notifications( false );

$base_url  = bap_url( 'notifications' );
$base_args = array();
if ( '' !== $type ) {
	$base_args['type'] = $type;
}

$icon_for = static function ( $t ) {
	switch ( $t ) {
		case 'new_order':
			return 'orders';
		case 'order_status':
			return 'truck';
		case 'payment_failed':
		case 'gateway_error':
			return 'card';
		case 'out_of_stock':
		case 'low_stock':
			return 'inventory';
		case 'store_error':
			return 'warning';
		default:
			return 'bell';
	}
};
?>

<div id="bap-notifications-page">
	<div class="bap-guide">
		<?php echo bap_icon( 'info', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		<span>اعلان‌ها از رویدادهای واقعی فروشگاه ساخته می‌شوند: ثبت سفارش جدید، تغییر وضعیت سفارش، ناموجود یا کم‌موجود شدن کالا، پرداخت ناموفق و خطاهای فروشگاه/درگاه. هیچ اعلان ساختگی در این فهرست وجود ندارد و همه از رویدادهای واقعی ووکامرس ثبت شده‌اند.</span>
	</div>

	<div class="bap-card">
		<div class="bap-toolbar">
			<div class="bap-range-pills">
				<a href="<?php echo esc_url( $base_url ); ?>" class="bap-range-pill<?php echo ( ! $unread && '' === $type ) ? ' is-active' : ''; ?>">همه <span style="opacity:.65">(<?php echo esc_html( bap_fa_digits( $all_total ) ); ?>)</span></a>
				<a href="<?php echo esc_url( add_query_arg( 'unread', '1', $base_url ) ); ?>" class="bap-range-pill<?php echo $unread ? ' is-active' : ''; ?>">خوانده‌نشده <span style="opacity:.65">(<?php echo esc_html( bap_fa_digits( $unread_total ) ); ?>)</span></a>
			</div>
			<span class="bap-spacer"></span>
			<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="bap-row" style="gap:8px">
				<input type="hidden" name="page" value="bagheri-notifications">
				<?php if ( $unread ) : ?>
					<input type="hidden" name="unread" value="1">
				<?php endif; ?>
				<select name="type" class="bap-select" style="min-width:170px" data-bap-autosubmit>
					<option value="">همه انواع</option>
					<?php foreach ( $labels as $tk => $tl ) : ?>
						<option value="<?php echo esc_attr( $tk ); ?>" <?php selected( $type, $tk ); ?>><?php echo esc_html( $tl[0] ); ?></option>
					<?php endforeach; ?>
				</select>
				<noscript><button type="submit" class="bap-btn bap-btn-outline bap-btn-sm">فیلتر</button></noscript>
			</form>
		</div>

		<?php if ( empty( $rows ) ) : ?>
			<div class="bap-empty">
				<div class="bap-empty-icon"><?php echo bap_icon( 'bell', 30 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
				<div class="bap-empty-title"><?php echo esc_html( $unread ? 'اعلان خوانده‌نشده‌ای وجود ندارد' : 'اعلانی در این فیلتر وجود ندارد' ); ?></div>
				<div class="bap-empty-text">اعلان‌های جدید از سفارش‌ها، موجودی و پرداخت‌های فروشگاه به‌طور خودکار همین‌جا ظاهر می‌شوند.</div>
			</div>
		<?php else : ?>
			<div class="bap-notif-list" style="max-height:none">
				<?php foreach ( $rows as $row ) : ?>
					<?php
					$is_unread = ! (int) $row->is_read;
					$t         = isset( $labels[ $row->type ] ) ? $labels[ $row->type ] : array( $row->type, $row->tone );
					$tone      = in_array( $row->tone, array( 'info', 'success', 'warning', 'danger', 'neutral' ), true ) ? $row->tone : $t[1];
					$tone_bg   = array(
						'info'    => 'var(--bap-primary-50)',
						'success' => '#e8f7ef',
						'warning' => '#fff4e3',
						'danger'  => '#fdecec',
						'neutral' => 'var(--bap-neutral-bg)',
					);
					$tone_fg   = array(
						'info'    => 'var(--bap-primary)',
						'success' => '#1a7f4b',
						'warning' => '#b45309',
						'danger'  => '#b42318',
						'neutral' => 'var(--bap-text-2)',
					);
					?>
					<div class="bap-notif-item<?php echo $is_unread ? ' is-unread' : ''; ?>">
						<span class="bap-notif-ico" style="background:<?php echo esc_attr( $tone_bg[ $tone ] ); ?>;color:<?php echo esc_attr( $tone_fg[ $tone ] ); ?>">
							<?php echo bap_icon( $icon_for( $row->type ), 17 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						</span>
						<div class="bap-notif-body">
							<div class="bap-row" style="gap:8px;flex-wrap:wrap">
								<span class="bap-notif-title"><?php echo esc_html( $row->title ); ?></span>
								<span class="bap-badge tone-<?php echo esc_attr( $tone ); ?>"><?php echo esc_html( $t[0] ); ?></span>
								<?php if ( $is_unread ) : ?><span class="bap-badge tone-info is-dot">جدید</span><?php endif; ?>
							</div>
							<?php if ( ! empty( $row->message ) ) : ?>
								<div class="bap-notif-msg"><?php echo wp_kses_post( $row->message ); ?></div>
							<?php endif; ?>
							<div class="bap-notif-time">
								<?php echo esc_html( bap_format_date( strtotime( $row->created_gmt . ' UTC' ), true ) ); ?>
								• <?php echo esc_html( human_time_diff( strtotime( $row->created_gmt . ' UTC' ), time() ) ); ?> پیش
							</div>
							<?php if ( ! empty( $row->link ) ) : ?>
								<div style="margin-top:6px"><a class="bap-link-btn" href="<?php echo esc_url( $row->link ); ?>">مشاهده جزئیات ←</a></div>
							<?php endif; ?>
						</div>
						<div class="bap-row" style="flex:none;align-self:flex-start">
							<?php if ( $is_unread ) : ?>
								<button type="button" class="bap-btn bap-btn-ghost bap-btn-sm" data-bap-mark-read="<?php echo esc_attr( (int) $row->id ); ?>">خواندم</button>
							<?php endif; ?>
						</div>
					</div>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>

		<?php
		BAP_Template::load_template(
			'components/pagination.php',
			array(
				'total'   => $total,
				'paged'   => $paged,
				'per'     => $per,
				'baseUrl' => $base_url,
				'args'    => array_merge( $base_args, $unread ? array( 'unread' => '1' ) : array() ),
			)
		);
		?>
	</div>
</div>
