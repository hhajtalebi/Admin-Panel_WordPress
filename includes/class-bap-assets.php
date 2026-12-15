<?php
/**
 * Asset registration and enqueueing for the panel.
 *
 * @package BagheriAdminPanel
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class BAP_Assets
 */
class BAP_Assets {

	/**
	 * Singleton instance.
	 *
	 * @var BAP_Assets|null
	 */
	protected static $instance = null;

	/**
	 * Singleton accessor.
	 *
	 * @return BAP_Assets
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
		// Nothing global: panel assets are enqueued by BAP_Template when a panel screen renders.
		// A tiny style on classic screens keeps the panel entries out of the classic sidebar
		// even in browsers without :has() support (JS-free fallback handled here via inline CSS class).
		add_action( 'admin_enqueue_scripts', array( $this, 'classic_screen_styles' ) );
	}

	/**
	 * Minimal CSS on classic screens: hide the panel's submenu under "پنل باقری".
	 *
	 * @return void
	 */
	public function classic_screen_styles() {
		if ( ! is_admin() ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- routing check only.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		if ( $page && 0 === strpos( $page, 'bagheri-' ) ) {
			return; // panel screens enqueue their own bundle.
		}
		wp_add_inline_style( 'common', '#adminmenu a[href*="page=bagheri-"]{display:none!important}#toplevel_page_bagheri-panel{display:none!important}' );
	}

	/**
	 * Enqueue the panel asset bundle. Called from BAP_Template::print_head().
	 *
	 * @param string $slug Current page slug.
	 * @return void
	 */
	public static function enqueue( $slug = '' ) {
		// Fonts first (Vazirmatn, local woff2 with optional remote override from settings).
		wp_enqueue_style( 'bap-fonts', BAP_PLUGIN_URL . 'assets/css/fonts.css', array(), BAP_VERSION );

		$font_source = bap_get_option( 'font_source', 'local' );
		if ( 'url' === $font_source ) {
			$font_url = esc_url_raw( (string) bap_get_option( 'font_url', '' ) );
			if ( $font_url ) {
				wp_enqueue_style( 'bap-fonts-external', $font_url, array(), null ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- external stylesheet URL provided by the site admin.
			}
		}

		wp_enqueue_style(
			'bap-admin',
			BAP_PLUGIN_URL . 'assets/css/admin.css',
			array( 'bap-fonts' ),
			BAP_VERSION
		);

		// Core admin widgets needed across the panel (media modal on demand is loaded per page).
		wp_enqueue_script( 'jquery' );
		wp_enqueue_script( 'wp-i18n' );
		wp_enqueue_script( 'bap-charts', BAP_PLUGIN_URL . 'assets/js/charts.js', array(), BAP_VERSION, true );
		wp_enqueue_script( 'bap-admin', BAP_PLUGIN_URL . 'assets/js/admin.js', array( 'jquery', 'wp-i18n', 'bap-charts' ), BAP_VERSION, true );
		wp_enqueue_script( 'bap-jalali-date', BAP_PLUGIN_URL . 'assets/js/jalali-date.js', array(), BAP_VERSION, true );
		wp_enqueue_style( 'bap-jalali-date', BAP_PLUGIN_URL . 'assets/css/jalali-date.css', array( 'bap-admin' ), BAP_VERSION );

		wp_localize_script( 'bap-admin', 'BAP', self::script_data( $slug ) );

		// RTL admin sheet provides .button/.wrap styling used inside wp_editor toolbar etc.
		wp_enqueue_style( 'buttons' );
		wp_enqueue_style( 'dashicons' );

		// Inline critical CSS so the shell paints immediately (avoids a flash of unstyled admin).
		wp_add_inline_style( 'bap-admin', self::critical_css() );

		/**
		 * Fires after the panel asset bundle is enqueued.
		 *
		 * @param string $slug Current page slug.
		 */
		do_action( 'bap_enqueue_assets', $slug );
	}

	/**
	 * Data localized to the panel JS. Never contains secrets.
	 *
	 * @param string $slug Current page slug.
	 * @return array
	 */
	protected static function script_data( $slug = '' ) {
		return array(
			'ajaxUrl'    => admin_url( 'admin-ajax.php' ),
			'restUrl'    => esc_url_raw( rest_url( 'bap/v1/' ) ),
			'restNonce'  => wp_create_nonce( 'wp_rest' ),
			'ajaxNonce'  => wp_create_nonce( 'bap_ajax' ),
			'homeUrl'    => home_url( '/' ),
			'panelUrl'   => admin_url( 'admin.php' ),
			'page'       => $slug,
			'currency'   => array(
				'symbol'   => bap_wc_active() ? html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' ) : '',
				'position' => get_option( 'woocommerce_currency_pos', 'right_space' ),
				'decimals' => bap_wc_active() ? wc_get_price_decimals() : 0,
			),
			'jalali'     => 'yes' === bap_get_option( 'jalali_dates', 'yes' ),
			'version'    => BAP_VERSION,
			'i18n'       => array(
				'confirm'       => 'آیا مطمئن هستید؟',
				'confirmDelete' => 'این مورد حذف می‌شود. آیا از حذف آن مطمئن هستید؟',
				'loading'       => 'در حال بارگذاری…',
				'saved'         => 'ذخیره شد.',
				'error'         => 'خطایی رخ داد. لطفاً دوباره تلاش کنید.',
				'selectAtLeastOne' => 'حداقل یک مورد را انتخاب کنید.',
				'noResults'     => 'موردی یافت نشد.',
				'searching'     => 'در حال جستجو…',
				'processing'    => 'در حال پردازش…',
				'copied'        => 'کپی شد.',
			),
		);
	}

	/**
	 * Critical inline CSS for the shell's first paint.
	 *
	 * @return string
	 */
	protected static function critical_css() {
		return 'html,body{background:#F4F6F9;margin:0}#bap-app{min-height:100vh;display:flex}.bap-sidebar{width:264px;background:#172D49;flex:0 0 auto}.bap-main{flex:1;min-width:0;display:flex;flex-direction:column}';
	}
}
