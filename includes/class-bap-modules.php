<?php
/**
 * Tiny registry for module-owned admin-post handlers.
 *
 * Modules are loaded per screen (see BAP_Admin::handle_panel_load), so their
 * admin-post callbacks are registered lazily: every panel form posts to
 * admin-post.php?action=bap_action&do={key}, and the dispatcher in BAP_Loader
 * resolves the handler either from this registry or from the action map
 * returned by `bap_admin_post_handlers`.
 *
 * @package BagheriAdminPanel
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class BAP_Modules
 */
class BAP_Modules {

	/**
	 * Registered handlers: key => [callback, cap].
	 *
	 * @var array<string,array{callback:callable,cap:string}>
	 */
	protected static $post_handlers = array();

	/**
	 * Register an admin-post handler for the panel dispatcher.
	 *
	 * @param string   $key      Handler key (used as `do` parameter).
	 * @param callable $callback Callback.
	 * @param string   $cap      Panel capability.
	 * @return void
	 */
	public static function register_post_handler( $key, $callback, $cap ) {
		self::$post_handlers[ sanitize_key( $key ) ] = array(
			'callback' => $callback,
			'cap'      => $cap,
		);
	}

	/**
	 * All handlers registered during this request.
	 *
	 * @return array<string,array{callback:callable,cap:string}>
	 */
	public static function post_handlers() {
		return self::$post_handlers;
	}

	/**
	 * Map of module key => module file for every panel module.
	 *
	 * Modules load their own admin-post handlers at file scope; because the
	 * dispatcher needs the handler *before* the screen module loads, the fully
	 * qualified dispatcher action map is declared statically in each module
	 * via `bap_admin_post_handlers` filter produced by BAP_Modules::action_map().
	 *
	 * @return array<string,string> module folder => absolute file path.
	 */
	public static function files() {
		$modules = array( 'dashboard', 'products', 'categories', 'orders', 'customers', 'inventory', 'suppliers', 'coupons', 'reports', 'content', 'media', 'settings', 'users', 'activity', 'notifications', 'system' );
		$out     = array();
		foreach ( $modules as $module ) {
			$out[ $module ] = BAP_PLUGIN_DIR . 'modules/' . $module . '/class-bap-' . $module . '.php';
		}
		return $out;
	}

	/**
	 * Load every module file (used by the admin-post dispatcher so handlers and
	 * the `bap_admin_post_handlers` filter are available regardless of screen).
	 *
	 * Files are lightweight: they only declare classes/hook registrations.
	 *
	 * @return void
	 */
	public static function load_all() {
		static $loaded = false;
		if ( $loaded ) {
			return;
		}
		$loaded = true;
		foreach ( self::files() as $file ) {
			if ( is_readable( $file ) ) {
				require_once $file;
			}
		}
	}
}
