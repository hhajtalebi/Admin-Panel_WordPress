<?php
/**
 * Activity (audit) log page — reads the plugin's activity_log_bap table.
 *
 * @package BagheriAdminPanel
 *
 * @var string $slug
 * @var array  $page
 * @var object $admin
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only filters.
$action = isset( $_GET['action_type'] ) ? sanitize_key( wp_unslash( $_GET['action_type'] ) ) : '';
$user_f = isset( $_GET['user'] ) ? absint( wp_unslash( $_GET['user'] ) ) : 0;
$s      = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
$from   = isset( $_GET['from'] ) ? bap_sanitize_date( wp_unslash( $_GET['from'] ) ) : '';
$to     = isset( $_GET['to'] ) ? bap_sanitize_date( wp_unslash( $_GET['to'] ) ) : '';
$paged  = bap_paged();
$per    = bap_per_page( 30 );
// phpcs:enable

$action_options = BAP_Database::activity_action_options();
if ( '' !== $action && ! isset( $action_options[ $action ] ) ) {
	$action = '';
}

$from_gmt = '';
$to_gmt   = '';
if ( $from ) {
	$ts       = bap_local_to_ts( $from . ' 00:00:00' );
	$from_gmt = $ts ? gmdate( 'Y-m-d H:i:s', $ts ) : '';
}
if ( $to ) {
	$ts     = bap_local_to_ts( $to . ' 23:59:59' );
	$to_gmt = $ts ? gmdate( 'Y-m-d H:i:s', $ts ) : '';
}

$result = BAP_Database::query_activity(
	array(
		'action'   => $action,
		'user_id'  => $user_f,
		'search'   => $s,
		'from_gmt' => $from_gmt,
		'to_gmt'   => $to_gmt,
		'limit'    => $per,
		'offset'   => ( $paged - 1 ) * $per,
	)
);
$rows  = $result['rows'];
$total = (int) $result['total'];

$base_url  = bap_url( 'activity' );
$base_args = array_filter(
	array(
		'action_type' => $action,
		'user'        => $user_f,
		's'           => $s,
		'from'        => $from,
		'to'          => $to,
	),
	static function ( $v ) {
		return '' !== $v && null !== $v && 0 !== $v;
	}
);

$tone_for = static function ( $act ) {
	if ( false !== strpos( $act, 'delete' ) || false !== strpos( $act, 'trash' ) ) {
		return 'danger';
	}
	if ( false !== strpos( $act, 'create' ) || false !== strpos( $act, 'upload' ) ) {
		return 'success';
	}
	if ( false !== strpos( $act, 'settings' ) || false !== strpos( $act, 'caps' ) || false !== strpos( $act, 'stock' ) ) {
		return 'warning';
	}
	return 'info';
};
?>

<div class="bap-guide">
	<?php echo bap_icon( 'info', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
	<span>گزارش فعالیت مدیران: چه کسی، چه زمانی، چه تغییری داد. هر ردیف شامل کاربر، نوع عملیات، موضوع، زمان و جزئیات قبل/بعد است. گذرواژه‌ها و کلیدهای محرمانه هرگز در این گزارش ثبت نمی‌شوند. نگهداری گزارش طبق تنظیمات پنل به‌صورت خودکار پاک‌سازی می‌شود.</span>
</div>

<div class="bap-card">
	<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="bap-toolbar">
		<input type="hidden" name="page" value="bagheri-activity">
		<div class="bap-toolbar-search">
			<?php echo bap_icon( 'search', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<input type="search" name="s" value="<?php echo esc_attr( $s ); ?>" class="bap-input" placeholder="جستجو در عنوان یا جزئیات…">
		</div>
		<select name="action_type" class="bap-select" style="min-width:180px" data-bap-autosubmit>
			<option value="">همه عملیات</option>
			<?php foreach ( $action_options as $ak => $al ) : ?>
				<option value="<?php echo esc_attr( $ak ); ?>" <?php selected( $action, $ak ); ?>><?php echo esc_html( $al ); ?></option>
			<?php endforeach; ?>
		</select>
		<label class="bap-help" style="margin:0">از <input type="date" name="from" value="<?php echo esc_attr( $from ); ?>" class="bap-input" style="width:150px;display:inline-block"></label>
		<label class="bap-help" style="margin:0">تا <input type="date" name="to" value="<?php echo esc_attr( $to ); ?>" class="bap-input" style="width:150px;display:inline-block"></label>
		<button type="submit" class="bap-btn bap-btn-primary bap-btn-sm"><?php echo bap_icon( 'filter', 15 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> فیلتر</button>
		<?php if ( $base_args ) : ?>
			<a href="<?php echo esc_url( $base_url ); ?>" class="bap-btn bap-btn-ghost bap-btn-sm">حذف فیلترها</a>
		<?php endif; ?>
		<span class="bap-spacer"></span>
		<span class="bap-badge tone-neutral"><?php echo esc_html( bap_fa_digits( $total ) ); ?> رویداد</span>
	</form>

	<div class="bap-table-wrap">
		<table class="bap-table">
			<thead>
				<tr>
					<th style="width:64px">#</th>
					<th style="width:170px">زمان</th>
					<th style="width:190px">کاربر</th>
					<th style="width:150px">عملیات</th>
					<th>موضوع و جزئیات</th>
				</tr>
			</thead>
			<tbody>
				<?php if ( empty( $rows ) ) : ?>
					<tr><td colspan="5"><div class="bap-empty"><div class="bap-empty-icon"><?php echo bap_icon( 'activity', 30 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div><div class="bap-empty-title">رویدادی با این فیلتر پیدا نشد</div><div class="bap-empty-text">هر تغییر مهمی در محصولات، سفارش‌ها، موجودی، کوپن‌ها، مشتریان و تنظیمات به‌طور خودکار اینجا ثبت می‌شود.</div></div></td></tr>
				<?php endif; ?>
				<?php foreach ( $rows as $row ) : ?>
					<?php
					$user_obj  = $row->user_id ? get_userdata( (int) $row->user_id ) : null;
					$user_name = $user_obj ? $user_obj->display_name : ( $row->user_id ? 'کاربر حذف‌شده #' . $row->user_id : 'سیستم/مهمان' );
					$details   = '';
					if ( ! empty( $row->details ) ) {
						$decoded = json_decode( $row->details, true );
						if ( is_array( $decoded ) ) {
							$details = wp_json_encode( $decoded, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT );
						} else {
							$details = (string) $row->details;
						}
					}
					$act_label = isset( $action_options[ $row->action ] ) ? $action_options[ $row->action ] : $row->action;
					?>
					<tr>
						<td><?php echo esc_html( bap_fa_digits( (int) $row->id ) ); ?></td>
						<td>
							<?php echo esc_html( bap_format_date( strtotime( $row->created_gmt . ' UTC' ), true ) ); ?>
							<div class="bap-help"><?php echo esc_html( human_time_diff( strtotime( $row->created_gmt . ' UTC' ), time() ) ); ?> پیش</div>
						</td>
						<td>
							<?php if ( $user_obj && current_user_can( 'list_users' ) ) : ?>
								<a href="<?php echo esc_url( bap_url( 'users', array( 'view' => 'edit', 'user' => (int) $row->user_id ) ) ); ?>"><?php echo esc_html( $user_name ); ?></a>
							<?php else : ?>
								<?php echo esc_html( $user_name ); ?>
							<?php endif; ?>
							<?php if ( ! empty( $row->ip ) ) : ?>
								<div class="bap-help" dir="ltr" style="text-align:right"><?php echo esc_html( $row->ip ); ?></div>
							<?php endif; ?>
						</td>
						<td><span class="bap-badge tone-<?php echo esc_attr( $tone_for( $row->action ) ); ?>"><?php echo esc_html( $act_label ); ?></span></td>
						<td>
							<div style="font-weight:500"><?php echo esc_html( $row->title ); ?></div>
							<?php if ( '' !== $details ) : ?>
								<details style="margin-top:4px">
									<summary class="bap-help" style="cursor:pointer">جزئیات قبل/بعد</summary>
									<pre dir="ltr" style="text-align:left;font-size:11px;background:var(--bap-surface-2);border:1px solid var(--bap-border);border-radius:8px;padding:8px;margin-top:6px;white-space:pre-wrap;overflow-wrap:anywhere;max-height:220px;overflow:auto"><?php echo esc_html( $details ); ?></pre>
								</details>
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
			'total'   => $total,
			'paged'   => $paged,
			'per'     => $per,
			'baseUrl' => $base_url,
			'args'    => $base_args,
		)
	);
	?>
</div>
