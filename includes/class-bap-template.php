<?php
/**
 * Template engine for the panel shell and its pages.
 *
 * Renders a standalone HTML document (no classic WP admin chrome) while still
 * firing the core admin print hooks so enqueued scripts, TinyMCE, the media
 * modal and admin styles work exactly as on a normal admin screen.
 *
 * @package BagheriAdminPanel
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class BAP_Template
 */
class BAP_Template {

	/**
	 * Render the full-screen shell for a panel page.
	 *
	 * @param array $context {
	 *     @type string $slug  Page slug.
	 *     @type array  $page  Page config.
	 *     @type object $admin BAP_Admin instance.
	 *     @type string $hook  Page hook suffix.
	 * }
	 * @return void
	 */
	public static function render_shell( $context ) {
		$slug  = $context['slug'];
		$page  = $context['page'];
		$admin = $context['admin'];
		$hook  = isset( $context['hook'] ) ? (string) $context['hook'] : '';

		BAP_Admin::$current_slug = $slug;

		// Fire the admin enqueue hook so our assets (and editor/media assets) enqueue.
		do_action( 'admin_enqueue_scripts', $hook );

		// Give modules a chance to enqueue page-specific assets and prepare data.
		do_action( 'bap_enqueue_' . $slug, $slug, $page );

		nocache_headers();
		header( 'Content-Type: ' . get_bloginfo( 'html_type' ) . '; charset=' . get_bloginfo( 'charset' ) );

		// $page_vars is extracted inside the page template.
		$page_vars = (array) apply_filters(
			'bap_template_vars',
			array(
				'slug'  => $slug,
				'page'  => $page,
				'admin' => $admin,
			),
			$slug
		);

		// Render the page body first so template part data is known before the header prints.
		ob_start();
		self::render_page( $slug, $page, $page_vars );
		$page_html = ob_get_clean();

		$layout_vars = array(
			'slug'      => $slug,
			'page'      => $page,
			'admin'     => $admin,
			'page_html' => $page_html,
			'hook'      => $hook,
			'title'     => isset( $page['title'] ) ? $page['title'] : 'پنل مدیریت',
			'breadcrumb'=> $admin->get_breadcrumb( $slug ),
		);

		self::load_template( 'layout/shell.php', $layout_vars );
	}

	/**
	 * Render the inner page template into the shell.
	 *
	 * @param string $slug      Page slug.
	 * @param array  $page      Page config.
	 * @param array  $page_vars Variables for the template.
	 * @return void
	 */
	public static function render_page( $slug, $page, $page_vars = array() ) {
		$template = isset( $page['template'] ) ? $page['template'] : '';
		$path     = $template ? BAP_PLUGIN_DIR . 'templates/pages/' . $template : '';

		/**
		 * Short-circuit the page template (used by modules that render from code).
		 *
		 * @param string|null $output Pre-rendered HTML.
		 * @param string      $slug   Page slug.
		 * @param array       $vars   Template variables.
		 */
		$pre = apply_filters( 'bap_pre_render_page_' . $slug, null, $slug, $page_vars );
		if ( null !== $pre ) {
			echo $pre; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- module output is escaped at source.
			return;
		}

		if ( $path && is_readable( $path ) ) {
			self::load_template( 'pages/' . $template, $page_vars );
			return;
		}

		echo '<div class="bap-card bap-empty"><p>' . esc_html__( 'قالب این صفحه یافت نشد.', 'bagheri-admin-panel' ) . '</p></div>';
	}

	/**
	 * Load a template file with variables in scope.
	 *
	 * @param string $relative Relative path under templates/.
	 * @param array  $vars     Variables extracted for the template.
	 * @return void
	 */
	public static function load_template( $relative, $vars = array() ) {
		$file = BAP_PLUGIN_DIR . 'templates/' . ltrim( $relative, '/' );
		if ( ! is_readable( $file ) ) {
			return;
		}
		// phpcs:ignore WordPress.PHP.DontExtract.extract_extract -- controlled local vars for template scope.
		extract( $vars, EXTR_SKIP );
		include $file;
	}

	/**
	 * Get a template part as a string.
	 *
	 * @param string $relative Relative path under templates/.
	 * @param array  $vars     Variables.
	 * @return string
	 */
	public static function get_part( $relative, $vars = array() ) {
		ob_start();
		self::load_template( $relative, $vars );
		return (string) ob_get_clean();
	}

	/**
	 * Render a standalone document head + core print hooks (used by shell.php).
	 *
	 * @param array $vars Shell vars.
	 * @return void
	 */
	public static function print_head( $vars ) {
		global $hook_suffix, $pagenow, $plugin_page, $typenow, $taxnow, $title, $wp_version;

		$title        = $vars['title'];
		$hook_suffix  = $vars['hook'];
		$pagenow      = 'admin.php';
		$plugin_page  = 'bagheri-panel' === $vars['slug'] ? null : $vars['slug'];
		$typenow      = '';
		$taxnow       = '';
		$paged        = 1;

		// Core always enqueues these on admin screens (needed by TinyMCE, the media modal and the classic buttons).
		wp_enqueue_style( 'common' );
		wp_enqueue_style( 'forms' );
		wp_enqueue_style( 'buttons' );
		wp_enqueue_style( 'dashicons' );
		wp_enqueue_script( 'common' );
		wp_enqueue_script( 'utils' );

		BAP_Assets::enqueue( $vars['slug'] );
		?>
<!DOCTYPE html>
<html <?php language_attributes(); ?> dir="rtl">
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title><?php echo esc_html( $vars['title'] . ' — ' . get_bloginfo( 'name' ) ); ?></title>
<?php
		// Fire core admin print hooks so all enqueued assets (TinyMCE, media modal, etc.) print.
		do_action( 'admin_print_styles' );
		do_action( 'admin_print_scripts' );
		do_action( 'admin_head' );

		// Page-specific hooks mirroring core behaviour.
		do_action( "admin_print_styles-{$hook_suffix}" );
		do_action( "admin_print_scripts-{$hook_suffix}" );
		do_action( "admin_head-{$hook_suffix}" );

		// Panel-specific head hook.
		do_action( 'bap_shell_head', $vars );
		?>
</head>
		<?php
	}

	/**
	 * Print the footer print hooks and close the document (used by shell.php).
	 *
	 * @param array $vars Shell vars.
	 * @return void
	 */
	public static function print_footer( $vars ) {
		global $hook_suffix;
		$hook_suffix = $vars['hook'];

		do_action( 'admin_footer', '' );
		do_action( "admin_print_footer_scripts-{$hook_suffix}" );
		do_action( 'admin_print_footer_scripts' );
		do_action( "admin_footer-{$hook_suffix}" );
		do_action( 'bap_shell_footer', $vars );
		?>
<script>
if ( typeof wpOnload === 'function' ) { wpOnload(); }
</script>
</body>
</html>
		<?php
	}
}
