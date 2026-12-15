<?php
/**
 * Panel shell: sidebar + topbar + page content.
 *
 * @package BagheriAdminPanel
 *
 * @var string $slug
 * @var array  $page
 * @var object $admin
 * @var string $page_html
 * @var string $hook
 * @var string $title
 * @var array  $breadcrumb
 */

defined( 'ABSPATH' ) || exit;

$current_user = wp_get_current_user();
$user_name    = $current_user->display_name ? $current_user->display_name : $current_user->user_login;
$avatar_url   = get_avatar_url( $current_user->ID, array( 'size' => 64 ) );
$unread       = BAP_Database::count_unread_notifications();
$nav_slug     = isset( $page['nav'] ) ? $page['nav'] : $slug;
$store_name   = get_bloginfo( 'name' );

// Sidebar groups.
$pages       = $admin->get_pages();
$nav_groups  = array(
	'main'   => '',
	'shop'   => 'فروشگاه',
	'growth' => 'رشد و محتوا',
	'system' => 'سیستم',
);
$sidebar_items = array();
foreach ( $pages as $item_slug => $item ) {
	if ( empty( $item['menu'] ) ) {
		continue;
	}
	if ( ! BAP_Capabilities::user_can( $item['cap'] ) ) {
		continue;
	}
	$sidebar_items[ $item['group'] ][] = array(
		'slug'  => $item_slug,
		'title' => $item['title'],
		'icon'  => isset( $item['icon'] ) ? $item['icon'] : 'circle',
	);
}

// Sub-items that live under another nav entry (rendered as chips on their parent page).
$sub_items = array(
	'bagheri-products' => array(
		array( 'slug' => 'bagheri-categories', 'title' => 'دسته‌بندی‌ها', 'cap' => 'bap_manage_products' ),
	),
	'bagheri-content'  => array(
		array( 'slug' => 'bagheri-comments', 'title' => 'دیدگاه‌ها', 'cap' => 'bap_manage_content' ),
		array( 'slug' => 'bagheri-media', 'title' => 'رسانه‌ها', 'cap' => 'bap_manage_content' ),
	),
	'bagheri-users'    => array(
		array( 'slug' => 'bagheri-activity', 'title' => 'گزارش فعالیت', 'cap' => 'bap_view_activity' ),
	),
	'bagheri-panel'    => array(
		array( 'slug' => 'bagheri-notifications', 'title' => 'مرکز اعلان‌ها', 'cap' => 'bap_view_dashboard' ),
	),
);

BAP_Template::print_head(
	array(
		'slug' => $slug,
		'page' => $page,
		'hook' => $hook,
		'title'=> $title,
	)
);
?>
<body class="bap-body wp-core-ui <?php echo is_rtl() ? 'rtl' : 'ltr'; ?> bap-page-<?php echo esc_attr( $slug ); ?>">
<a class="bap-skip" href="#bap-content">پرش به محتوای اصلی</a>

<div id="bap-app" class="bap-app">

	<!-- Sidebar -->
	<aside class="bap-sidebar" id="bap-sidebar" aria-label="منوی اصلی پنل">
		<div class="bap-brand">
			<a href="<?php echo esc_url( bap_url( 'dashboard' ) ); ?>" class="bap-brand-link">
				<span class="bap-brand-logo" aria-hidden="true">
					<svg width="34" height="34" viewBox="0 0 40 40" fill="none" xmlns="http://www.w3.org/2000/svg">
						<rect width="40" height="40" rx="11" fill="#F28C28"/>
						<path d="M20 8.5 30.5 14.6v11.8L20 32.5 9.5 26.4V14.6L20 8.5Z" stroke="#fff" stroke-width="2" stroke-linejoin="round"/>
						<path d="M9.9 14.8 20 20.8l10.1-6" stroke="#fff" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
						<path d="M20 20.8v11.2" stroke="#fff" stroke-width="2" stroke-linecap="round"/>
						<circle cx="20" cy="20.8" r="2.2" fill="#fff"/>
					</svg>
				</span>
				<span class="bap-brand-text">
					<span class="bap-brand-title">پنل باقری</span>
					<span class="bap-brand-sub"><?php echo esc_html( wp_html_excerpt( $store_name, 26, '…' ) ); ?></span>
				</span>
			</a>
			<button type="button" class="bap-sidebar-close" data-bap-sidebar-toggle aria-label="بستن منو"><?php echo bap_icon( 'close', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></button>
		</div>

		<nav class="bap-nav" aria-label="ناوبری پنل">
			<?php foreach ( $nav_groups as $group_key => $group_label ) : ?>
				<?php if ( empty( $sidebar_items[ $group_key ] ) ) : continue; endif; ?>
				<?php if ( $group_label ) : ?>
					<div class="bap-nav-label"><?php echo esc_html( $group_label ); ?></div>
				<?php endif; ?>
				<ul class="bap-nav-list">
					<?php foreach ( $sidebar_items[ $group_key ] as $nav_item ) : ?>
						<?php
						$is_active = ( $nav_item['slug'] === $nav_slug ) || ( isset( $page['parent'] ) && $page['parent'] === $nav_item['slug'] );
						?>
						<li>
							<a href="<?php echo esc_url( BAP_Admin::page_url( $nav_item['slug'] ) ); ?>" class="bap-nav-item<?php echo $is_active ? ' is-active' : ''; ?>" <?php echo $is_active ? 'aria-current="page"' : ''; ?>>
								<span class="bap-nav-icon"><?php echo bap_icon( $nav_item['icon'], 20 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
								<span class="bap-nav-text"><?php echo esc_html( $nav_item['title'] ); ?></span>
								<?php if ( 'bagheri-panel' === $nav_item['slug'] && $unread > 0 ) : ?>
									<span class="bap-nav-badge"><?php echo esc_html( bap_fa_digits( $unread ) ); ?></span>
								<?php endif; ?>
							</a>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endforeach; ?>

			<?php if ( bap_wc_active() && current_user_can( 'manage_options' ) && is_super_admin() && BAP_Capabilities::user_can( 'bap_manage_settings' ) ) : ?>
			<div class="bap-nav-label">ارتباط با مشتری</div><ul class="bap-nav-list"><li><a class="bap-nav-item" href="<?php echo esc_url( bap_url( 'settings', array( 'tab' => 'sms' ) ) ); ?>"><span class="bap-nav-icon"><?php echo bap_icon( 'bell', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span><span class="bap-nav-text">پنل پیامک SMS.ir</span></a></li></ul>
			<?php endif; ?>

			<div class="bap-nav-label">دسترسی سریع</div>
			<ul class="bap-nav-list">
				<?php if ( bap_wc_active() ) : ?>
				<li>
					<a href="<?php echo esc_url( BAP_Admin::page_url( 'bagheri-product-edit' ) ); ?>" class="bap-nav-item">
						<span class="bap-nav-icon"><?php echo bap_icon( 'plus', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
						<span class="bap-nav-text">افزودن محصول</span>
					</a>
				</li>
				<li>
					<a href="<?php echo esc_url( BAP_Admin::page_url( 'bagheri-coupon-edit' ) ); ?>" class="bap-nav-item">
						<span class="bap-nav-icon"><?php echo bap_icon( 'coupons', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
						<span class="bap-nav-text">ایجاد کوپن</span>
					</a>
				</li>
				<?php endif; ?>
				<li>
					<a href="<?php echo esc_url( BAP_Admin::page_url( 'bagheri-content-edit', array( 'type' => 'post' ) ) ); ?>" class="bap-nav-item">
						<span class="bap-nav-icon"><?php echo bap_icon( 'edit', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
						<span class="bap-nav-text">نوشته جدید</span>
					</a>
				</li>
			</ul>
			<div class="bap-nav-label">پیوندهای سایت</div>
			<ul class="bap-nav-list bap-nav-site-links">
				<li><a href="<?php echo esc_url( home_url( '/' ) ); ?>" target="_blank" rel="noopener" class="bap-nav-item" aria-label="مشاهده سایت"><span class="bap-nav-icon"><?php echo bap_icon( 'external', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span><span class="bap-nav-text">مشاهده سایت</span></a></li>
				<li><a href="<?php echo esc_url( BAP_Admin::classic_dashboard_url() ); ?>" class="bap-nav-item" aria-label="پیشخوان کلاسیک وردپرس"><span class="bap-nav-icon"><?php echo bap_icon( 'dashboard', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span><span class="bap-nav-text">پیشخوان کلاسیک وردپرس</span></a></li>
			</ul>
		</nav>
	</aside>

	<div class="bap-sidebar-backdrop" data-bap-sidebar-toggle></div>

	<!-- Main column -->
	<div class="bap-main">

		<!-- Topbar -->
		<header class="bap-topbar">
			<div class="bap-topbar-start">
				<button type="button" class="bap-icon-btn bap-hamburger" data-bap-sidebar-toggle aria-label="باز کردن منو">
					<?php echo bap_icon( 'menu', 22 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				</button>

				<div class="bap-quick-search" role="search">
					<span class="bap-quick-search-icon"><?php echo bap_icon( 'search', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
					<input type="search" id="bap-global-search" class="bap-quick-search-input" placeholder="جستجوی سریع: محصول، سفارش، مشتری، SKU، موبایل…" autocomplete="off" aria-label="جستجوی سریع" aria-expanded="false" aria-controls="bap-search-results">
					<kbd class="bap-kbd" aria-hidden="true">/</kbd>
					<div id="bap-search-results" class="bap-search-panel" hidden role="listbox" aria-label="نتایج جستجو"></div>
				</div>
			</div>

			<div class="bap-topbar-end">
				<?php if ( 'bagheri-panel' === $slug ) : ?>
					<div class="bap-dashboard-top-actions" aria-label="عملیات داشبورد"><?php do_action( 'bap_page_actions_' . $slug ); ?></div>
				<?php endif; ?>
				<button type="button" class="bap-icon-btn bap-notif-btn" id="bap-notif-toggle" aria-label="اعلان‌ها" aria-haspopup="true" aria-expanded="false">
					<?php echo bap_icon( 'bell', 21 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					<?php if ( $unread > 0 ) : ?>
						<span class="bap-notif-dot" id="bap-notif-count" data-count="<?php echo esc_attr( $unread ); ?>"><?php echo esc_html( bap_fa_digits( $unread > 99 ? '99+' : $unread ) ); ?></span>
					<?php endif; ?>
				</button>

				<div class="bap-user-menu" id="bap-user-menu">
					<button type="button" class="bap-user-btn" id="bap-user-toggle" aria-haspopup="true" aria-expanded="false">
						<img class="bap-avatar" src="<?php echo esc_url( $avatar_url ); ?>" width="36" height="36" alt="" loading="lazy">
						<span class="bap-user-meta">
							<span class="bap-user-name"><?php echo esc_html( $user_name ); ?></span>
							<span class="bap-user-role">مدیر فروشگاه</span>
						</span>
						<?php echo bap_icon( 'chevron-down', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					</button>
					<div class="bap-menu-dropdown" id="bap-user-dropdown" hidden>
						<a class="bap-dropdown-item" href="<?php echo esc_url( admin_url( 'profile.php' ) ); ?>">
							<?php echo bap_icon( 'user', 17 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> پروفایل من
						</a>
						<a class="bap-dropdown-item" href="<?php echo esc_url( BAP_Admin::classic_dashboard_url() ); ?>">
							<?php echo bap_icon( 'dashboard', 17 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> پیشخوان کلاسیک
						</a>
						<a class="bap-dropdown-item" href="<?php echo esc_url( BAP_Admin::page_url( 'bagheri-settings' ) ); ?>">
							<?php echo bap_icon( 'settings', 17 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> تنظیمات پنل
						</a>
						<div class="bap-dropdown-sep"></div>
						<a class="bap-dropdown-item is-danger" href="<?php echo esc_url( wp_logout_url( home_url( '/' ) ) ); ?>">
							<?php echo bap_icon( 'logout', 17 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> خروج از حساب
						</a>
					</div>
				</div>
			</div>
		</header>

		<!-- Notifications dropdown panel -->
		<div class="bap-notif-panel" id="bap-notif-panel" hidden>
			<div class="bap-notif-head">
				<strong>اعلان‌ها</strong>
				<div class="bap-notif-head-actions">
					<button type="button" class="bap-link-btn" id="bap-notif-read-all">خواندن همه</button>
					<a class="bap-link-btn" href="<?php echo esc_url( BAP_Admin::page_url( 'bagheri-notifications' ) ); ?>">همه اعلان‌ها</a>
				</div>
			</div>
			<div style="padding:8px 14px;border-bottom:1px solid #e5e9ef">
				<button type="button" class="bap-link-btn" id="bap-desktop-notifications" aria-pressed="false">فعال‌سازی اعلان مرورگر</button>
				<div id="bap-desktop-notifications-status" class="bap-help" role="status">فقط هنگام باز بودن پنل و با اجازه مرورگر.</div>
			</div>
			<div class="bap-notif-list" id="bap-notif-list">
				<div class="bap-notif-empty">در حال بارگذاری…</div>
			</div>
		</div>

		<!-- Content -->
		<main class="bap-content" id="bap-content" role="main">
			<?php if ( 'bagheri-panel' === $slug ) : ?>
				<h1 class="bap-sr-only"><?php echo esc_html( isset( $page['heading'] ) ? $page['heading'] : $page['title'] ); ?></h1>
			<?php else : ?>
			<div class="bap-content-head">
				<div class="bap-content-head-main">
					<nav class="bap-breadcrumb" aria-label="مسیر صفحه">
						<ol>
							<?php foreach ( $breadcrumb as $i => $crumb ) : ?>
								<li>
									<?php if ( ! empty( $crumb['url'] ) && $i < count( $breadcrumb ) - 1 ) : ?>
										<a href="<?php echo esc_url( $crumb['url'] ); ?>"><?php echo esc_html( $crumb['title'] ); ?></a>
									<?php else : ?>
										<span aria-current="page"><?php echo esc_html( $crumb['title'] ); ?></span>
									<?php endif; ?>
									<?php if ( $i < count( $breadcrumb ) - 1 ) : ?>
										<span class="bap-breadcrumb-sep" aria-hidden="true"><?php echo bap_icon( 'chevron-left', 14 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
									<?php endif; ?>
								</li>
							<?php endforeach; ?>
						</ol>
					</nav>
					<h1 class="bap-page-title"><?php echo esc_html( isset( $page['heading'] ) ? $page['heading'] : $page['title'] ); ?></h1>
					<?php
					// Sub-navigation chips for nested screens (categories under products, etc.).
					$page_sub_items = isset( $sub_items[ $nav_slug ] ) ? $sub_items[ $nav_slug ] : array();
					$visible_sub    = array_filter(
						$page_sub_items,
						static function ( $item ) {
							return BAP_Capabilities::user_can( $item['cap'] );
						}
					);
					if ( ! empty( $visible_sub ) ) :
						?>
						<div class="bap-subnav">
							<?php foreach ( $visible_sub as $sub ) : ?>
								<a href="<?php echo esc_url( BAP_Admin::page_url( $sub['slug'] ) ); ?>" class="bap-subnav-chip<?php echo $sub['slug'] === $slug ? ' is-active' : ''; ?>"><?php echo esc_html( $sub['title'] ); ?></a>
							<?php endforeach; ?>
						</div>
					<?php endif; ?>
				</div>
				<div class="bap-content-head-actions">
					<?php
					/**
					 * Print page-head action buttons (e.g. "افزودن محصول").
					 *
					 * @param string $slug Page slug.
					 */
					do_action( 'bap_page_actions_' . $slug );
					?>
				</div>
			</div>
			<?php endif; ?>

			<?php
			// Flash notice from redirect (?bap_notice=code).
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
			if ( isset( $_GET['bap_notice'] ) ) {
				$notice = bap_get_notice( sanitize_key( wp_unslash( $_GET['bap_notice'] ) ) );
				if ( $notice ) {
					// phpcs:ignore WordPress.Security.NonceVerification.Recommended
					$detail = isset( $_GET['bap_notice_detail'] ) ? sanitize_text_field( wp_unslash( $_GET['bap_notice_detail'] ) ) : '';
					BAP_Template::load_template(
						'components/alert.php',
						array(
							'tone'    => $notice[0],
							'message' => $detail ? $detail : $notice[1],
							'dismiss' => true,
						)
					);
				}
			}

			// Server-side validation errors queue (set by modules before render).
			if ( ! empty( $GLOBALS['bap_errors'] ) && is_array( $GLOBALS['bap_errors'] ) ) {
				foreach ( $GLOBALS['bap_errors'] as $error_message ) {
					BAP_Template::load_template(
						'components/alert.php',
						array(
							'tone'    => 'error',
							'message' => $error_message,
							'dismiss' => true,
						)
					);
				}
			}
			?>

			<div class="bap-page" id="bap-page-body">
				<?php echo $page_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- templates escape at source. ?>
			</div>
		</main>

		<footer class="bap-footer">
			<span>پنل مدیریت اختصاصی ابزار و یراق باقری — نسخه <?php echo esc_html( bap_fa_digits( BAP_VERSION ) ); ?></span>
			<span class="bap-footer-sep">•</span>
			<span>وردپرس <?php echo esc_html( bap_fa_digits( get_bloginfo( 'version' ) ) ); ?><?php if ( bap_wc_active() ) : ?> / ووکامرس <?php echo esc_html( bap_fa_digits( WC_VERSION ) ); ?><?php else : ?> / بدون ووکامرس (حالت محدود)<?php endif; ?></span>
		</footer>
	</div><!-- /.bap-main -->
</div><!-- /#bap-app -->

<?php BAP_Template::print_footer( array( 'slug' => $slug, 'hook' => $hook ) ); ?>
