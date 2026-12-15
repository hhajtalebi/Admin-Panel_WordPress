<?php
/**
 * Admin controller: panel page registration, dashboard redirect, module loading.
 *
 * The panel is rendered as its own full-screen shell on `load-{$page_hook}`,
 * i.e. right before WordPress would print the classic admin chrome. Core print
 * hooks (`admin_enqueue_scripts`, `admin_print_styles`, `admin_print_scripts`,
 * `admin_head`, `admin_footer`, `admin_print_footer_scripts`) are fired by the
 * shell, so TinyMCE, the media modal and every admin asset keep working.
 *
 * WordPress' standard dashboard stays reachable through an explicit link:
 * index.php?bap_classic=1&_wpnonce=... (see classic_dashboard_url()).
 *
 * @package BagheriAdminPanel
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class BAP_Admin
 */
class BAP_Admin {

	/**
	 * Singleton instance.
	 *
	 * @var BAP_Admin|null
	 */
	protected static $instance = null;

	/**
	 * Registered panel pages: slug => config.
	 *
	 * @var array
	 */
	protected $pages = array();

	/**
	 * Hook suffixes returned by add_menu_page()/add_submenu_page(): slug => hook.
	 *
	 * @var array<string,string>
	 */
	protected $hooks = array();

	/**
	 * Module map: page slug => module directory name.
	 *
	 * @var array<string,string>
	 */
	protected $module_map = array(
		'bagheri-panel'         => 'dashboard',
		'bagheri-products'      => 'products',
		'bagheri-product-edit'  => 'products',
		'bagheri-categories'    => 'categories',
		'bagheri-orders'        => 'orders',
		'bagheri-order'         => 'orders',
		'bagheri-customers'     => 'customers',
		'bagheri-customer'      => 'customers',
		'bagheri-inventory'     => 'inventory',
		'bagheri-coupons'       => 'coupons',
		'bagheri-coupon-edit'   => 'coupons',
		'bagheri-reports'       => 'reports',
		'bagheri-content'       => 'content',
		'bagheri-content-edit'  => 'content',
		'bagheri-comments'      => 'content',
		'bagheri-media'         => 'media',
		'bagheri-plugins'       => 'system',
		'bagheri-appearance'    => 'system',
		'bagheri-settings'      => 'settings',
		'bagheri-users'         => 'users',
		'bagheri-activity'      => 'activity',
		'bagheri-notifications' => 'notifications',
	);

	/**
	 * Singleton accessor.
	 *
	 * @return BAP_Admin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function init() {
		// Redirect admins from the classic dashboard to the custom panel.
		add_action( 'load-index.php', array( $this, 'maybe_redirect_from_dashboard' ), 1 );

		// Administrators always hold every panel capability (covers admins created after activation).
		add_filter( 'user_has_cap', array( $this, 'map_admin_capabilities' ), 10, 4 );

		// Register the panel menu (top-level entry + submenu pages).
		add_action( 'admin_menu', array( $this, 'register_menus' ) );

		// Post-login redirect for users with panel access.
		add_filter( 'login_redirect', array( $this, 'filter_login_redirect' ), 20, 3 );

		// Register per-page "load" handlers used to take over rendering.
		add_action( 'admin_menu', array( $this, 'register_load_handlers' ), 20 );

		// Classic dashboard access flag (?bap_classic=1 with nonce).
		add_action( 'admin_init', array( $this, 'handle_classic_mode_flag' ) );

		// Hide the panel entries from the classic sidebar (pages stay routable).
		add_action( 'admin_head', array( $this, 'classic_menu_styles' ) );
	}

	/**
	 * Process the ?bap_classic=1 flag (nonce-protected, sets a short-lived transient).
	 *
	 * @return void
	 */
	public function handle_classic_mode_flag() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nonce verified below.
		if ( ! isset( $_GET['bap_classic'] ) || ! isset( $_GET['_wpnonce'] ) ) {
			return;
		}
		$nonce = sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) );
		if ( wp_verify_nonce( $nonce, 'bap_classic_dashboard' ) ) {
			set_transient( 'bap_classic_mode_' . get_current_user_id(), 1, 15 * MINUTE_IN_SECONDS );
		}
	}

	/**
	 * URL that opens the classic WordPress dashboard (temporary, 15 minutes).
	 *
	 * @return string
	 */
	public static function classic_dashboard_url() {
		return add_query_arg(
			array(
				'bap_classic' => 1,
				'_wpnonce'    => wp_create_nonce( 'bap_classic_dashboard' ),
			),
			admin_url( 'index.php' )
		);
	}

	/**
	 * URL that opens the classic WordPress admin permanently for this user's session
	 * (clears the classic-mode transient when the user exits it again).
	 *
	 * @return string
	 */
	public static function classic_admin_url() {
		return self::classic_dashboard_url();
	}

	/**
	 * Whether the redirect-to-panel behaviour is enabled for the current user.
	 *
	 * @return bool
	 */
	public function redirect_enabled() {
		$settings = bap_settings();
		if ( 'yes' !== $settings['redirect_enabled'] ) {
			return false;
		}
		$enabled = (bool) apply_filters( 'bap_redirect_to_panel', true, wp_get_current_user() );
		if ( get_transient( 'bap_classic_mode_' . get_current_user_id() ) ) {
			return false;
		}
		return $enabled;
	}

	/**
	 * Redirect users with panel access from wp-admin/index.php to the custom dashboard.
	 *
	 * Internal requests (AJAX, REST, cron, CLI), non-GET requests and requests with
	 * an explicit action are never redirected.
	 *
	 * @return void
	 */
	public function maybe_redirect_from_dashboard() {
		if ( ! is_user_logged_in() ) {
			return;
		}
		if ( bap_is_internal_request() ) {
			return;
		}
		if ( is_network_admin() || is_user_admin() ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- routing decision only.
		if ( isset( $_REQUEST['action'] ) ) {
			return;
		}
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( (string) $_SERVER['REQUEST_METHOD'] ) : 'GET';
		if ( 'GET' !== $method ) {
			return;
		}
		if ( ! $this->redirect_enabled() ) {
			return;
		}
		if ( ! bap_user_can_access() ) {
			return;
		}
		wp_safe_redirect( bap_url( 'dashboard' ) );
		exit;
	}

	/**
	 * After login, send users with panel access straight to the panel dashboard.
	 *
	 * @param string           $redirect_to           Redirect target.
	 * @param string           $requested_redirect_to Requested target from the form.
	 * @param WP_User|WP_Error $user                  Logged in user.
	 * @return string
	 */
	public function filter_login_redirect( $redirect_to, $requested_redirect_to, $user ) {
		if ( is_wp_error( $user ) || ! $user instanceof WP_User ) {
			return $redirect_to;
		}
		if ( ! $this->redirect_enabled() ) {
			return $redirect_to;
		}
		if ( ! user_can( $user, 'bap_access_panel' ) && ! user_can( $user, 'manage_options' ) ) {
			return $redirect_to;
		}
		// Honour an explicit non-admin target (e.g. redirect_to=cart).
		if ( $requested_redirect_to && false === strpos( $requested_redirect_to, 'wp-admin' ) ) {
			return $redirect_to;
		}
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( (string) $_SERVER['REQUEST_METHOD'] ) : 'GET';
		if ( 'POST' !== $method ) {
			return $redirect_to;
		}
		return bap_url( 'dashboard' );
	}

	/**
	 * Define the panel pages.
	 *
	 * @return array
	 */
	public function get_pages() {
		if ( ! empty( $this->pages ) ) {
			return $this->pages;
		}

		$this->pages = array(
			'bagheri-panel'         => array(
				'title'    => 'داشبورد',
				'cap'      => 'bap_view_dashboard',
				'template' => 'dashboard.php',
				'icon'     => 'dashboard',
				'group'    => 'main',
				'menu'     => true,
			),
			'bagheri-products'      => array(
				'title'    => 'محصولات',
				'cap'      => 'bap_manage_products',
				'template' => 'products.php',
				'icon'     => 'products',
				'group'    => 'shop',
				'menu'     => true,
				'parent'   => 'bagheri-panel',
			),
			'bagheri-product-edit'  => array(
				'title'    => 'ویرایش محصول',
				'cap'      => 'bap_manage_products',
				'template' => 'product-edit.php',
				'group'    => 'shop',
				'menu'     => false,
				'parent'   => 'bagheri-products',
				'nav'      => 'bagheri-products',
			),
			'bagheri-categories'    => array(
				'title'    => 'دسته‌بندی‌ها',
				'cap'      => 'bap_manage_products',
				'template' => 'categories.php',
				'icon'     => 'category',
				'group'    => 'shop',
				'menu'     => true,
				'parent'   => 'bagheri-panel',
				'nav'      => 'bagheri-products',
			),
			'bagheri-orders'        => array(
				'title'    => 'سفارشات',
				'cap'      => 'bap_manage_orders',
				'template' => 'orders.php',
				'icon'     => 'orders',
				'group'    => 'shop',
				'menu'     => true,
				'parent'   => 'bagheri-panel',
			),
			'bagheri-order'         => array(
				'title'    => 'جزئیات سفارش',
				'cap'      => 'bap_manage_orders',
				'template' => 'order-view.php',
				'group'    => 'shop',
				'menu'     => false,
				'parent'   => 'bagheri-orders',
				'nav'      => 'bagheri-orders',
			),
			'bagheri-customers'     => array(
				'title'    => 'مشتریان',
				'cap'      => 'bap_manage_customers',
				'template' => 'customers.php',
				'icon'     => 'customers',
				'group'    => 'shop',
				'menu'     => true,
				'parent'   => 'bagheri-panel',
			),
			'bagheri-customer'      => array(
				'title'    => 'پروفایل مشتری',
				'cap'      => 'bap_manage_customers',
				'template' => 'customer-view.php',
				'group'    => 'shop',
				'menu'     => false,
				'parent'   => 'bagheri-customers',
				'nav'      => 'bagheri-customers',
			),
			'bagheri-inventory'     => array(
				'title'    => 'انبار',
				'cap'      => 'bap_manage_inventory',
				'template' => 'inventory.php',
				'icon'     => 'inventory',
				'group'    => 'shop',
				'menu'     => true,
				'parent'   => 'bagheri-panel',
			),
			'bagheri-suppliers'     => array(
				'title'    => 'تأمین‌کنندگان و خرید',
				'cap'      => 'bap_manage_suppliers',
				'template' => 'suppliers.php',
				'icon'     => 'inventory',
				'group'    => 'shop',
				'menu'     => true,
				'parent'   => 'bagheri-panel',
			),
			'bagheri-coupons'       => array(
				'title'    => 'تخفیف‌ها و کوپن‌ها',
				'cap'      => 'bap_manage_coupons',
				'template' => 'coupons.php',
				'icon'     => 'coupons',
				'group'    => 'shop',
				'menu'     => true,
				'parent'   => 'bagheri-panel',
			),
			'bagheri-coupon-edit'   => array(
				'title'    => 'ویرایش کوپن',
				'cap'      => 'bap_manage_coupons',
				'template' => 'coupon-edit.php',
				'group'    => 'shop',
				'menu'     => false,
				'parent'   => 'bagheri-coupons',
				'nav'      => 'bagheri-coupons',
			),
			'bagheri-reports'       => array(
				'title'    => 'گزارش‌ها',
				'cap'      => 'bap_view_reports',
				'template' => 'reports.php',
				'icon'     => 'reports',
				'group'    => 'growth',
				'menu'     => true,
				'parent'   => 'bagheri-panel',
			),
			'bagheri-content'       => array(
				'title'    => 'محتوا',
				'cap'      => 'bap_manage_content',
				'template' => 'content.php',
				'icon'     => 'content',
				'group'    => 'growth',
				'menu'     => true,
				'parent'   => 'bagheri-panel',
			),
			'bagheri-content-edit'  => array(
				'title'    => 'ویرایش محتوا',
				'cap'      => 'bap_manage_content',
				'template' => 'content-edit.php',
				'group'    => 'growth',
				'menu'     => false,
				'parent'   => 'bagheri-content',
				'nav'      => 'bagheri-content',
			),
			'bagheri-comments'      => array(
				'title'    => 'مدیریت دیدگاه‌ها',
				'cap'      => 'bap_manage_content',
				'template' => 'comments.php',
				'icon'     => 'comments',
				'group'    => 'growth',
				'menu'     => true,
				'parent'   => 'bagheri-panel',
			),
			'bagheri-media'         => array(
				'title'    => 'مدیریت رسانه‌ها',
				'cap'      => 'bap_manage_content',
				'template' => 'media.php',
				'icon'     => 'media',
				'group'    => 'growth',
				'menu'     => true,
				'parent'   => 'bagheri-panel',
			),
			'bagheri-appearance'    => array(
				'title' => 'نمایش و قالب‌ها', 'cap' => 'manage_options', 'template' => 'system-appearance.php',
				'icon' => 'settings', 'group' => 'system', 'menu' => true, 'parent' => 'bagheri-panel',
			),
			'bagheri-plugins'       => array(
				'title' => 'مدیریت افزونه‌ها', 'cap' => 'manage_options', 'template' => 'system-plugins.php',
				'icon' => 'settings', 'group' => 'system', 'menu' => true, 'parent' => 'bagheri-panel',
			),
			'bagheri-settings'      => array(
				'title'    => 'تنظیمات',
				'cap'      => 'bap_manage_settings',
				'template' => 'settings.php',
				'icon'     => 'settings',
				'group'    => 'system',
				'menu'     => true,
				'parent'   => 'bagheri-panel',
			),
			'bagheri-users'         => array(
				'title'    => 'کاربران و دسترسی‌ها',
				'cap'      => 'bap_manage_users',
				'template' => 'users.php',
				'icon'     => 'users',
				'group'    => 'system',
				'menu'     => true,
				'parent'   => 'bagheri-panel',
			),
			'bagheri-activity'      => array(
				'title'    => 'گزارش فعالیت',
				'cap'      => 'bap_view_activity',
				'template' => 'activity.php',
				'group'    => 'system',
				'menu'     => false,
				'parent'   => 'bagheri-users',
				'nav'      => 'bagheri-users',
			),
			'bagheri-notifications' => array(
				'title'    => 'اعلان‌ها',
				'cap'      => 'bap_view_dashboard',
				'template' => 'notifications.php',
				'group'    => 'system',
				'menu'     => false,
				'parent'   => 'bagheri-panel',
			),
		);

		// Theme/plugin management is reserved for a site administrator / network super admin.
		if ( ! current_user_can( 'manage_options' ) || ! is_super_admin() ) {
			unset( $this->pages['bagheri-plugins'], $this->pages['bagheri-appearance'] );
		}

		// Lite mode: without WooCommerce, drop the store-dependent screens.
		// Content, media, comments, users, activity, notifications and the
		// plugin settings screen keep working.
		if ( ! bap_wc_active() ) {
			foreach ( array_keys( $this->pages ) as $bap_page_slug ) {
				if ( in_array( $bap_page_slug, self::wc_page_slugs(), true ) ) {
					unset( $this->pages[ $bap_page_slug ] );
				}
			}
		}

		return $this->pages;
	}

	/**
	 * Panel page slugs that depend on WooCommerce.
	 *
	 * @return string[]
	 */
	public static function wc_page_slugs() {
		return array(
			'bagheri-products',
			'bagheri-product-edit',
			'bagheri-categories',
			'bagheri-orders',
			'bagheri-order',
			'bagheri-customers',
			'bagheri-customer',
			'bagheri-inventory',
			'bagheri-coupons',
			'bagheri-coupon-edit',
			'bagheri-reports',
		);
	}

	/**
	 * URL for a registered panel page slug.
	 *
	 * @param string $slug Slug.
	 * @param array  $args Query args.
	 * @return string
	 */
	public static function page_url( $slug, $args = array() ) {
		$url = admin_url( 'admin.php?page=' . $slug );
		if ( $args ) {
			$url = add_query_arg( $args, $url );
		}
		return $url;
	}

	/**
	 * Register the top-level menu + all panel pages.
	 *
	 * @return void
	 */
	public function register_menus() {
		$pages = $this->get_pages();

		$icon = 'data:image/svg+xml;base64,' . base64_encode(
			'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="#a7aaad" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M21 8.2 12 3 3 8.2v7.6L12 21l9-5.2z"/><path d="M3.3 8.3 12 13.3l8.7-5"/><path d="M12 13.3V21"/></svg>'
		);

		$this->hooks['bagheri-panel'] = (string) add_menu_page(
			'پنل مدیریت باقری',
			'پنل باقری',
			'bap_access_panel',
			'bagheri-panel',
			array( $this, 'render_panel_page' ),
			$icon,
			apply_filters( 'bap_menu_position', 2 )
		);

		// The dashboard screen itself requires the dashboard capability.
		add_submenu_page(
			'bagheri-panel',
			'داشبورد — پنل مدیریت باقری',
			'داشبورد',
			'bap_view_dashboard',
			'bagheri-panel',
			array( $this, 'render_panel_page' )
		);

		// Register every panel screen. Hidden screens stay registered so WordPress
		// routes and authorises them; they are simply not rendered in our sidebar.
		foreach ( $pages as $slug => $page ) {
			if ( 'bagheri-panel' === $slug ) {
				continue;
			}
			$hook = add_submenu_page(
				'bagheri-panel',
				$page['title'] . ' — پنل مدیریت باقری',
				$page['title'],
				$page['cap'],
				$slug,
				array( $this, 'render_panel_page' )
			);
			if ( $hook ) {
				$this->hooks[ $slug ] = (string) $hook;
			}
		}
	}

	/**
	 * Administrators always hold every panel capability.
	 *
	 * Capabilities granted on activation cover existing admins; this filter keeps
	 * administrators created later (WP-CLI, another admin, multisite) working without
	 * needing to re-run the capability installer.
	 *
	 * @param array   $allcaps All capabilities of the user.
	 * @param array   $caps    Required primitive capabilities.
	 * @param array   $args    Requested cap and args.
	 * @param WP_User $user    User object.
	 * @return array
	 */
	public function map_admin_capabilities( $allcaps, $caps, $args, $user ) {
		if ( empty( $allcaps['manage_options'] ) ) {
			return $allcaps;
		}
		foreach ( array_keys( BAP_Capabilities::all() ) as $cap ) {
			$allcaps[ $cap ] = true;
		}
		return $allcaps;
	}

	/**
	 * Hide the panel entries in the classic WordPress sidebar.
	 *
	 * All panel pages remain registered so routing and capability checks work;
	 * only their visual presence in the classic menu is removed.
	 *
	 * @return void
	 */
	public function classic_menu_styles() {
		if ( ! is_admin() ) {
			return;
		}
		// Never print inside the panel itself.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		if ( $page && isset( $this->pages[ $page ] ) ) {
			return;
		}
		echo '<style id="bap-classic-menu-hide">#adminmenu a[href*="page=bagheri-"],#adminmenu li:nth-child(2):has(a[href*="bagheri-panel"]){display:none!important}</style>';
	}

	/**
	 * Attach a `load-{$hook}` handler for each panel page.
	 *
	 * The handler fires before admin-header.php is loaded, so the custom shell can
	 * take over the whole response.
	 *
	 * @return void
	 */
	public function register_load_handlers() {
		foreach ( $this->hooks as $slug => $hook ) {
			if ( ! $hook ) {
				continue;
			}
			add_action( "load-{$hook}", function () use ( $slug ) {
				$this->handle_panel_load( $slug );
			} );
		}
	}

	/**
	 * Handle a panel page request: capability check, module load, shell render.
	 *
	 * @param string $slug Page slug.
	 * @return void
	 */
	public function handle_panel_load( $slug ) {
		$pages = $this->get_pages();
		if ( ! isset( $pages[ $slug ] ) ) {
			return;
		}
		$page = $pages[ $slug ];
		$page['slug'] = $slug;

		// Lite mode dashboard: no WooCommerce, so no store KPIs — render a
		// WP-native overview (posts/pages/comments/users) instead.
		if ( 'bagheri-panel' === $slug && ! bap_wc_active() ) {
			$page['template'] = 'dashboard-lite.php';
		}

		// Capability check (core also checks the menu cap; be explicit).
		if ( ! BAP_Capabilities::user_can( $page['cap'] ) ) {
			wp_die(
				esc_html__( 'شما مجوز دسترسی به این بخش را ندارید.', 'bagheri-admin-panel' ),
				esc_html__( 'دسترسی غیرمجاز', 'bagheri-admin-panel' ),
				array( 'response' => 403, 'back_link' => true )
			);
		}

		// Load only the module that owns this screen.
		if ( isset( $this->module_map[ $slug ] ) ) {
			$module = $this->module_map[ $slug ];
			$file   = BAP_PLUGIN_DIR . 'modules/' . $module . '/class-bap-' . $module . '.php';
			if ( is_readable( $file ) ) {
				require_once $file;
			}
		}

		/**
		 * Fires when a panel screen is being handled, after its module is loaded
		 * and before the shell renders. Modules use it to run screen-specific logic.
		 *
		 * @param string $slug Page slug.
		 * @param array  $page Page config.
		 */
		do_action( 'bap_panel_load', $slug, $page );

		$context = array(
			'slug'  => $slug,
			'page'  => $page,
			'admin' => $this,
			'hook'  => $this->hooks[ $slug ] ?? '',
		);
		$context = apply_filters( 'bap_page_context', $context );

		BAP_Template::render_shell( $context );
		exit;
	}

	/**
	 * Page callback required by add_menu_page()/add_submenu_page().
	 *
	 * Rendering is taken over on `load-{$hook}` before this callback can run;
	 * it exists so WordPress treats the page as properly registered.
	 *
	 * @return void
	 */
	public function render_panel_page() {
		echo '<div class="wrap"><p>' . esc_html__( 'در حال آماده‌سازی پنل…', 'bagheri-admin-panel' ) . '</p></div>';
	}

	/**
	 * Slug of the page currently being rendered (set by BAP_Template).
	 *
	 * @var string
	 */
	public static $current_slug = '';

	/**
	 * Breadcrumb trail for a page.
	 *
	 * @param string $slug Page slug.
	 * @return array{title:string,url:string}[]
	 */
	public function get_breadcrumb( $slug = '' ) {
		$pages  = $this->get_pages();
		$slug   = $slug ? $slug : self::$current_slug;
		$crumbs = array(
			array(
				'title' => 'داشبورد',
				'url'   => bap_url( 'dashboard' ),
			),
		);
		if ( ! $slug || ! isset( $pages[ $slug ] ) || 'bagheri-panel' === $slug ) {
			return $crumbs;
		}

		// Walk up the parent chain; include the "nav" link structure when nested.
		$chain  = array();
		$cursor = $slug;
		$guard  = 0;
		while ( $cursor && isset( $pages[ $cursor ] ) && $guard < 8 ) {
			$chain[] = $cursor;
			$cursor  = isset( $pages[ $cursor ]['parent'] ) ? $pages[ $cursor ]['parent'] : null;
			$guard++;
		}
		$chain = array_reverse( $chain );

		foreach ( $chain as $item ) {
			if ( 'bagheri-panel' === $item ) {
				continue;
			}
			$crumbs[] = array(
				'title' => $pages[ $item ]['title'],
				'url'   => $item === $slug ? '' : self::page_url( $item ),
			);
		}
		return $crumbs;
	}
}
