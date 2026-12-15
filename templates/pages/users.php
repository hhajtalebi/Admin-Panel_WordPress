<?php
/**
 * Users & access page: list view, edit view, create view and the role-capability
 * matrix. View is picked by the `view` query arg (list|edit|new|caps).
 *
 * @package BagheriAdminPanel
 *
 * @var string $slug
 * @var array  $page
 * @var object $admin
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.NonceVerification.Recommended -- routing/filters.
$view = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : 'list';
if ( ! in_array( $view, array( 'list', 'edit', 'new', 'caps' ), true ) ) {
	$view = 'list';
}
$user_id = isset( $_GET['user'] ) ? absint( wp_unslash( $_GET['user'] ) ) : 0;
$s       = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
$role_f  = isset( $_GET['role'] ) ? sanitize_key( wp_unslash( $_GET['role'] ) ) : '';
$paged   = bap_paged();
$per     = bap_per_page( 20 );
// phpcs:enable

$list_url = bap_url( 'users' );
$caps_url = bap_url( 'users', array( 'view' => 'caps' ) );
$new_url  = bap_url( 'users', array( 'view' => 'new' ) );

$editable_roles = BAP_Module_Users::editable_role_list();
$all_roles      = wp_roles()->get_names();
$all_caps       = BAP_Capabilities::all();
$can_manage_options = current_user_can( 'manage_options' );
?>

<div class="bap-tabs">
	<a class="bap-tab<?php echo in_array( $view, array( 'list', 'edit', 'new' ), true ) ? ' is-active' : ''; ?>" href="<?php echo esc_url( $list_url ); ?>"><?php echo bap_icon( 'users', 15 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> کاربران پنل</a>
	<a class="bap-tab<?php echo 'new' === $view ? ' is-active' : ''; ?>" href="<?php echo esc_url( $new_url ); ?>"><?php echo bap_icon( 'plus', 15 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> افزودن کاربر</a>
	<a class="bap-tab<?php echo 'caps' === $view ? ' is-active' : ''; ?>" href="<?php echo esc_url( $caps_url ); ?>"><?php echo bap_icon( 'settings', 15 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> دسترسی نقش‌ها</a>
	<a class="bap-tab" href="<?php echo esc_url( bap_url( 'activity' ) ); ?>"><?php echo bap_icon( 'activity', 15 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> گزارش فعالیت</a>
</div>

<?php if ( 'edit' === $view ) : ?>
	<?php
	$user = $user_id ? get_userdata( $user_id ) : false;
	if ( ! $user ) : ?>
		<div class="bap-card"><div class="bap-empty"><div class="bap-empty-title">کاربر پیدا نشد</div><div class="bap-empty-text">شناسه کاربر معتبر نیست یا کاربر حذف شده است.</div><div style="margin-top:10px"><a class="bap-btn bap-btn-outline" href="<?php echo esc_url( $list_url ); ?>">بازگشت به فهرست</a></div></div></div>
	<?php else : ?>
		<?php
		$user_role = $user->roles ? reset( $user->roles ) : '';
		$user_caps = array_keys( array_filter( (array) $user->allcaps ) );
		$bap_caps  = array_values( array_intersect( $user_caps, array_keys( $all_caps ) ) );
		?>
		<div class="bap-guide">
			<?php echo bap_icon( 'info', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<span>ویرایش اطلاعات کاربر «<?php echo esc_html( $user->user_login ); ?>». گذرواژه هرگز در این صفحه نمایش داده نمی‌شود؛ برای تغییر گذرواژه از پروفایل خود کاربر در پیشخوان وردپرس استفاده کنید.</span>
		</div>

		<div class="bap-grid cols-12">
			<div class="bap-col-7">
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="bap_action">
					<input type="hidden" name="do" value="user_save">
					<input type="hidden" name="user_id" value="<?php echo esc_attr( $user->ID ); ?>">
					<?php echo bap_nonce_field( 'bap_admin_post' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					<div class="bap-form-section">
						<div class="bap-form-section-head"><span class="bap-form-section-title">اطلاعات کاربر</span></div>
						<div class="bap-form-section-body">
							<div class="bap-form-grid">
								<div class="bap-field span-6">
									<label class="bap-label" for="u_display_name">نام نمایشی</label>
									<input type="text" id="u_display_name" name="display_name" class="bap-input" value="<?php echo esc_attr( $user->display_name ); ?>" required>
								</div>
								<div class="bap-field span-6">
									<label class="bap-label" for="u_email">ایمیل</label>
									<input type="email" id="u_email" name="email" class="bap-input" dir="ltr" value="<?php echo esc_attr( $user->user_email ); ?>" required>
								</div>
								<div class="bap-field span-6">
									<label class="bap-label" for="u_first_name">نام</label>
									<input type="text" id="u_first_name" name="first_name" class="bap-input" value="<?php echo esc_attr( (string) get_user_meta( $user->ID, 'first_name', true ) ); ?>">
								</div>
								<div class="bap-field span-6">
									<label class="bap-label" for="u_last_name">نام خانوادگی</label>
									<input type="text" id="u_last_name" name="last_name" class="bap-input" value="<?php echo esc_attr( (string) get_user_meta( $user->ID, 'last_name', true ) ); ?>">
								</div>
								<div class="bap-field span-6">
									<label class="bap-label" for="u_role">نقش</label>
									<?php
									$self_admin = ( (int) $user->ID === get_current_user_id() && user_can( $user, 'manage_options' ) );
									?>
									<select id="u_role" name="role" class="bap-select" <?php disabled( $self_admin || ! current_user_can( 'promote_users' ) ); ?>>
										<?php foreach ( $all_roles as $rk => $rl ) : ?>
											<?php
											$assignable = isset( $editable_roles[ $rk ] ) || $rk === $user_role;
											if ( ! $assignable ) {
												continue;
											}
											?>
											<option value="<?php echo esc_attr( $rk ); ?>" <?php selected( $user_role, $rk ); ?>><?php echo esc_html( translate_user_role( $rl ) ); ?></option>
										<?php endforeach; ?>
										<?php if ( ! isset( $editable_roles[ $user_role ] ) && '' !== $user_role ) : ?>
											<option value="<?php echo esc_attr( $user_role ); ?>" selected><?php echo esc_html( translate_user_role( isset( $all_roles[ $user_role ] ) ? $all_roles[ $user_role ] : $user_role ) ); ?></option>
										<?php endif; ?>
									</select>
									<div class="bap-help">نقش «مدیر کل» قابل تغییر از این بخش نیست.</div>
								</div>
								<div class="bap-field span-6">
									<label class="bap-label">نام کاربری</label>
									<input type="text" class="bap-input" dir="ltr" value="<?php echo esc_attr( $user->user_login ); ?>" disabled>
								</div>
							</div>
							<div style="margin-top:14px" class="bap-row">
								<button type="submit" class="bap-btn bap-btn-accent"><?php echo bap_icon( 'check', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> ذخیره تغییرات</button>
								<a class="bap-btn bap-btn-outline" href="<?php echo esc_url( $list_url ); ?>">بازگشت به فهرست</a>
								<a class="bap-btn bap-btn-ghost" href="<?php echo esc_url( get_edit_user_link( $user->ID ) ); ?>"><?php echo bap_icon( 'external', 14 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> پروفایل در وردپرس</a>
							</div>
						</div>
					</div>
				</form>
			</div>
			<div class="bap-col-5 bap-stack">
				<div class="bap-form-section">
					<div class="bap-form-section-head"><span class="bap-form-section-title">دسترسی‌های پنل باقری</span></div>
					<div class="bap-form-section-body">
						<div class="bap-kv" style="margin-bottom:10px">
							<dt>نقش فعلی</dt>
							<dd><span class="bap-badge tone-info"><?php echo esc_html( translate_user_role( isset( $all_roles[ $user_role ] ) ? $all_roles[ $user_role ] : $user_role ) ); ?></span></dd>
							<dt>عضویت</dt>
							<dd><?php echo esc_html( bap_format_date( strtotime( $user->user_registered . ' UTC' ) ) ); ?></dd>
							<dt>دسترسی پنل</dt>
							<dd><?php echo in_array( 'bap_access_panel', $user_caps, true ) || user_can( $user, 'manage_options' ) ? '<span class="bap-badge tone-success is-dot">دارد</span>' : '<span class="bap-badge tone-neutral is-dot">ندارد</span>'; ?></dd>
						</div>
						<?php if ( empty( $bap_caps ) ) : ?>
							<div class="bap-help">این کاربر هیچ دسترسی اختصاصی پنل ندارد. دسترسی‌ها از طریق نقش کاربر (تب «دسترسی نقش‌ها») یا دادن نقش مناسب تعیین می‌شود.</div>
						<?php else : ?>
							<div class="bap-row" style="flex-wrap:wrap;gap:6px">
								<?php foreach ( $bap_caps as $cap ) : ?>
									<span class="bap-badge tone-neutral"><?php echo esc_html( isset( $all_caps[ $cap ] ) ? $all_caps[ $cap ] : $cap ); ?></span>
								<?php endforeach; ?>
							</div>
						<?php endif; ?>
					</div>
				</div>
			</div>
		</div>
	<?php endif; ?>

<?php elseif ( 'new' === $view ) : ?>
	<div class="bap-guide">
		<?php echo bap_icon( 'info', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		<span>ایجاد کاربر جدید برای مدیریت بخش‌های پنل. گذرواژه به‌صورت تصادفی و قوی توسط سرور ساخته می‌شود و یک‌بار پس از ایجاد نمایش داده می‌شود. نقش‌های دارای دسترسی «مدیر کل» از این بخش قابل تخصیص نیستند.</span>
	</div>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="bap_action">
		<input type="hidden" name="do" value="user_create">
		<?php echo bap_nonce_field( 'bap_admin_post' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		<div class="bap-form-section" style="max-width:760px">
			<div class="bap-form-section-head"><span class="bap-form-section-title">کاربر جدید</span></div>
			<div class="bap-form-section-body">
				<div class="bap-form-grid">
					<div class="bap-field span-6">
						<label class="bap-label" for="n_login">نام کاربری</label>
						<input type="text" id="n_login" name="user_login" class="bap-input" dir="ltr" required pattern="[a-zA-Z0-9_\-\.]+" placeholder="operator1">
						<div class="bap-help">فقط حروف لاتین، عدد، نقطه، خط تیره و زیرخط.</div>
					</div>
					<div class="bap-field span-6">
						<label class="bap-label" for="n_email">ایمیل</label>
						<input type="email" id="n_email" name="email" class="bap-input" dir="ltr" required>
					</div>
					<div class="bap-field span-6">
						<label class="bap-label" for="n_display">نام نمایشی</label>
						<input type="text" id="n_display" name="display_name" class="bap-input">
					</div>
					<div class="bap-field span-6">
						<label class="bap-label" for="n_role">نقش</label>
						<select id="n_role" name="role" class="bap-select" required>
							<option value="">انتخاب کنید…</option>
							<?php foreach ( $editable_roles as $rk => $rl ) : ?>
								<option value="<?php echo esc_attr( $rk ); ?>"><?php echo esc_html( translate_user_role( $rl ) ); ?></option>
							<?php endforeach; ?>
						</select>
					</div>
					<div class="bap-field span-6">
						<label class="bap-label" for="n_first">نام</label>
						<input type="text" id="n_first" name="first_name" class="bap-input">
					</div>
					<div class="bap-field span-6">
						<label class="bap-label" for="n_last">نام خانوادگی</label>
						<input type="text" id="n_last" name="last_name" class="bap-input">
					</div>
				</div>
				<div class="bap-help" style="margin-top:10px">برای اینکه کاربر جدید به پنل باقری دسترسی داشته باشد، ابتدا در تب «دسترسی نقش‌ها» قابلیت‌های موردنظر را به نقش او بدهید (شامل «ورود به پنل مدیریت باقری»).</div>
				<div style="margin-top:14px" class="bap-row">
					<button type="submit" class="bap-btn bap-btn-accent"><?php echo bap_icon( 'plus', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> ایجاد کاربر</button>
					<a class="bap-btn bap-btn-outline" href="<?php echo esc_url( $list_url ); ?>">انصراف</a>
				</div>
			</div>
		</div>
	</form>

<?php elseif ( 'caps' === $view ) : ?>
	<div class="bap-guide">
		<?php echo bap_icon( 'info', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		<span>ماتریس دسترسی نقش‌ها به بخش‌های پنل. دسترسی‌ها همان capabilityهای استاندارد وردپرس هستند (<code>bap_*</code>) و با APIهای وردپرس روی WP_Role ذخیره می‌شوند. نقش «مدیر کل» همیشه همه دسترسی‌ها را دارد و قابل تغییر نیست. این جدول فقط برای مدیر کل قابل ذخیره است.</span>
	</div>

	<?php if ( ! $can_manage_options ) : ?>
		<div class="bap-alert tone-warning"><div class="bap-alert-text">شما دسترسی «مدیر کل» (manage_options) ندارید؛ جدول زیر فقط‌خواندنی است.</div></div>
	<?php endif; ?>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="bap_action">
		<input type="hidden" name="do" value="caps_save">
		<?php echo bap_nonce_field( 'bap_admin_post' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		<div class="bap-card">
			<div class="bap-table-wrap">
				<table class="bap-table">
					<thead>
						<tr>
							<th style="min-width:220px">دسترسی</th>
							<?php foreach ( $editable_roles as $rk => $rl ) : ?>
								<th style="text-align:center"><?php echo esc_html( translate_user_role( $rl ) ); ?></th>
							<?php endforeach; ?>
							<th style="text-align:center">مدیر کل</th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $all_caps as $cap => $cap_label ) : ?>
							<tr>
								<td>
									<strong><?php echo esc_html( $cap_label ); ?></strong>
									<div class="bap-help" dir="ltr" style="text-align:right"><?php echo esc_html( $cap ); ?></div>
								</td>
								<?php foreach ( array_keys( $editable_roles ) as $rk ) : ?>
									<?php $role_obj = get_role( $rk ); $has = $role_obj && $role_obj->has_cap( $cap ); ?>
									<td style="text-align:center">
										<input type="checkbox" name="caps[<?php echo esc_attr( $rk ); ?>][<?php echo esc_attr( $cap ); ?>]" value="1" <?php checked( $has ); ?> <?php disabled( ! $can_manage_options ); ?> aria-label="<?php echo esc_attr( $cap_label . ' برای ' . translate_user_role( $editable_roles[ $rk ] ) ); ?>">
									</td>
								<?php endforeach; ?>
								<td style="text-align:center"><span class="bap-badge tone-success is-dot">همیشه</span></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		</div>
		<?php if ( $can_manage_options ) : ?>
			<div style="margin-top:14px" class="bap-row">
				<button type="submit" class="bap-btn bap-btn-accent"><?php echo bap_icon( 'check', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> ذخیره دسترسی نقش‌ها</button>
				<span class="bap-help">توجه: با برداشتن «ورود به پنل مدیریت باقری»، کاربران آن نقش دیگر به پنل دسترسی نخواهند داشت.</span>
			</div>
		<?php endif; ?>
	</form>

<?php else : ?>
	<?php
	$result = BAP_Module_Users::query(
		array(
			's'     => $s,
			'role'  => 'all' === $role_f ? '' : $role_f,
			'paged' => $paged,
			'per'   => $per,
		)
	);
	$users = $result['users'];

	$base_url  = $list_url;
	$base_args = array_filter(
		array(
			's'    => $s,
			'role' => $role_f,
		),
		static function ( $v ) {
			return '' !== $v && null !== $v;
		}
	);
	?>
	<div class="bap-guide">
		<?php echo bap_icon( 'info', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		<span>فهرست همه کاربران سایت (مدیران، مدیر فروشگاه، مشتریان…). برای ویرایش اطلاعات یا تغییر نقش روی نام کاربر کلیک کنید. مبنای دسترسی‌ها فقط capabilityهای وردپرس است و هیچ مدیر پنهانی وجود ندارد.</span>
	</div>

	<div class="bap-card">
		<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="bap-toolbar">
			<input type="hidden" name="page" value="bagheri-users">
			<div class="bap-toolbar-search">
				<?php echo bap_icon( 'search', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<input type="search" name="s" value="<?php echo esc_attr( $s ); ?>" class="bap-input" placeholder="نام، نام کاربری یا ایمیل…">
			</div>
			<select name="role" class="bap-select" style="min-width:170px" data-bap-autosubmit>
				<option value="">همه نقش‌ها</option>
				<?php foreach ( $all_roles as $rk => $rl ) : ?>
					<option value="<?php echo esc_attr( $rk ); ?>" <?php selected( $role_f, $rk ); ?>><?php echo esc_html( translate_user_role( $rl ) ); ?></option>
				<?php endforeach; ?>
			</select>
			<button type="submit" class="bap-btn bap-btn-primary bap-btn-sm"><?php echo bap_icon( 'search', 15 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> جستجو</button>
			<?php if ( $s || $role_f ) : ?>
				<a href="<?php echo esc_url( $list_url ); ?>" class="bap-btn bap-btn-ghost bap-btn-sm">حذف فیلتر</a>
			<?php endif; ?>
			<span class="bap-spacer"></span>
			<a class="bap-btn bap-btn-accent bap-btn-sm" href="<?php echo esc_url( $new_url ); ?>"><?php echo bap_icon( 'plus', 15 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> کاربر جدید</a>
		</form>

		<div class="bap-table-wrap">
			<table class="bap-table">
				<thead>
					<tr>
						<th>کاربر</th>
						<th>ایمیل</th>
						<th>نقش‌ها</th>
						<th>دسترسی پنل باقری</th>
						<th>عضویت</th>
						<th>عملیات</th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $users ) ) : ?>
						<tr><td colspan="6"><div class="bap-empty"><div class="bap-empty-title">کاربری با این مشخصات پیدا نشد</div><div class="bap-empty-text">فیلترها را تغییر دهید یا عبارت جستجو را کوتاه‌تر کنید.</div></div></td></tr>
					<?php endif; ?>
					<?php foreach ( $users as $u ) : ?>
						<?php
						$role_keys = (array) $u->roles;
						$bap_on    = user_can( $u, 'manage_options' ) || user_can( $u, 'bap_access_panel' );
						$edit_link = bap_url( 'users', array( 'view' => 'edit', 'user' => $u->ID ) );
						?>
						<tr>
							<td>
								<a href="<?php echo esc_url( $edit_link ); ?>" style="font-weight:600"><?php echo esc_html( $u->display_name ? $u->display_name : $u->user_login ); ?></a>
								<div class="bap-help" dir="ltr" style="text-align:right">@<?php echo esc_html( $u->user_login ); ?></div>
							</td>
							<td dir="ltr" style="text-align:right"><?php echo esc_html( $u->user_email ); ?></td>
							<td>
								<?php if ( empty( $role_keys ) ) : ?>
									<span class="bap-badge tone-neutral">بدون نقش</span>
								<?php else : ?>
									<?php foreach ( $role_keys as $rk ) : ?>
										<span class="bap-badge tone-info"><?php echo esc_html( translate_user_role( isset( $all_roles[ $rk ] ) ? $all_roles[ $rk ] : $rk ) ); ?></span>
									<?php endforeach; ?>
								<?php endif; ?>
							</td>
							<td>
								<?php if ( $bap_on ) : ?>
									<span class="bap-badge tone-success is-dot">فعال</span>
								<?php else : ?>
									<span class="bap-badge tone-neutral is-dot">ندارد</span>
								<?php endif; ?>
							</td>
							<td><?php echo esc_html( bap_format_short_date( strtotime( $u->user_registered . ' UTC' ) ) ); ?></td>
							<td>
								<div class="bap-row">
									<a class="bap-btn bap-btn-outline bap-btn-sm" href="<?php echo esc_url( $edit_link ); ?>">تغییر نقش / ویرایش</a>
								</div>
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
<?php endif; ?>
