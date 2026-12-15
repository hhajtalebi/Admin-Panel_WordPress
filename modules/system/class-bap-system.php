<?php
/** Local installed themes and plugins management. */
defined( 'ABSPATH' ) || exit;

final class BAP_Module_System {
	public static function register() {
		BAP_Modules::register_post_handler( 'system_plugin_toggle', array( __CLASS__, 'toggle_plugin' ), 'manage_options' );
		BAP_Modules::register_post_handler( 'system_theme_switch', array( __CLASS__, 'switch_theme' ), 'manage_options' );
		BAP_Modules::register_post_handler( 'system_update_package', array( __CLASS__, 'update_package' ), 'manage_options' );
		BAP_Modules::register_post_handler( 'system_delete_package', array( __CLASS__, 'delete_package' ), 'manage_options' );
		BAP_Modules::register_post_handler( 'system_install_zip', array( __CLASS__, 'install_zip' ), 'manage_options' );
	}
	private static function guard( $cap, $back ) {
		if ( 'POST' !== strtoupper( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! current_user_can( 'manage_options' ) || ! is_super_admin() || ! current_user_can( $cap ) ) {
			wp_die( 'دسترسی به این عملیات مجاز نیست.', '', array( 'response' => 403 ) );
		}
		if ( is_multisite() ) { bap_redirect_detail( $back, 'error_validation', 'مدیریت نصب یا فعال‌سازی در شبکه چندسایتی از این بخش پشتیبانی نمی‌شود.' ); }
		if ( empty( $_POST['confirm_sensitive'] ) ) { bap_redirect_detail( $back, 'error_validation', 'تأیید عملیات الزامی است.' ); }
	}
	/** Inspect ZIP before passing it to WordPress; never extract user paths here. */
	private static function validate_zip( $path ) {
		if ( ! class_exists( 'ZipArchive' ) ) { return new WP_Error( 'zip_missing', 'افزونه ZIP در PHP فعال نیست.' ); }
		$zip = new ZipArchive();
		if ( true !== $zip->open( $path, ZipArchive::RDONLY ) ) { return new WP_Error( 'zip_invalid', 'فایل ZIP معتبر نیست.' ); }
		$error = null; $size = 0;
		if ( $zip->numFiles < 1 || $zip->numFiles > 5000 ) { $error = 'تعداد فایل‌های بسته خارج از محدوده مجاز است.'; }
		for ( $i = 0; ! $error && $i < $zip->numFiles; $i++ ) {
			$entry = $zip->statIndex( $i );
			if ( ! is_array( $entry ) || ! isset( $entry['name'], $entry['size'] ) ) { $error = 'خواندن فایل‌های بسته ممکن نیست.'; break; }
			$name = str_replace( '\\', '/', $entry['name'] );
			if ( '' === $name || '/' === substr( $name, 0, 1 ) || preg_match( '/\A[A-Za-z]:/', $name ) || in_array( '..', explode( '/', $name ), true ) || false !== strpos( $name, "\0" ) ) { $error = 'مسیر نامعتبر در بسته ZIP وجود دارد.'; break; }
			$opsys = 0; $attributes = 0;
			if ( $zip->getExternalAttributesIndex( $i, $opsys, $attributes ) && 3 === $opsys && 0120000 === ( ( $attributes >> 16 ) & 0170000 ) ) { $error = 'پیوند نمادین در بسته ZIP مجاز نیست.'; break; }
			$size += (float) $entry['size'];
			if ( $size > 250 * MB_IN_BYTES ) { $error = 'حجم بازشده بسته بیش از حد مجاز است.'; }
		}
		$zip->close();
		return $error ? new WP_Error( 'zip_unsafe', $error ) : true;
	}
	/** Install a user-uploaded plugin or theme without activation or overwrite. */
	public static function install_zip() {
		$type = isset( $_POST['package_type'] ) ? sanitize_key( wp_unslash( $_POST['package_type'] ) ) : '';
		$back = BAP_Admin::page_url( 'theme' === $type ? 'bagheri-appearance' : 'bagheri-plugins' );
		if ( ! in_array( $type, array( 'plugin', 'theme' ), true ) ) { wp_die( 'نوع بسته نامعتبر است.', '', array( 'response' => 400 ) ); }
		self::guard( 'plugin' === $type ? 'install_plugins' : 'install_themes', $back );
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/misc.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		if ( 'direct' !== get_filesystem_method() ) { bap_redirect_detail( $back, 'error_validation', 'سرور برای نصب به اطلاعات FTP یا SSH نیاز دارد؛ از ابزار اصلی وردپرس استفاده کنید.' ); }
		$file = isset( $_FILES['package'] ) && is_array( $_FILES['package'] ) ? $_FILES['package'] : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( ! isset( $file['error'], $file['tmp_name'], $file['name'], $file['size'] ) || ! is_scalar( $file['error'] ) || ! is_string( $file['tmp_name'] ) || ! is_string( $file['name'] ) || ! is_scalar( $file['size'] ) || UPLOAD_ERR_OK !== (int) $file['error'] || ! is_uploaded_file( $file['tmp_name'] ) || ! preg_match( '/\.zip\z/i', $file['name'] ) || (int) $file['size'] < 1 || (int) $file['size'] > min( 50 * MB_IN_BYTES, wp_max_upload_size() ) ) {
			bap_redirect_detail( $back, 'error_validation', 'فایل ZIP معتبر با حجم مجاز انتخاب کنید.' );
		}
		$valid = self::validate_zip( $file['tmp_name'] );
		if ( is_wp_error( $valid ) ) { bap_redirect_detail( $back, 'error_validation', $valid->get_error_message() ); }
		$tmp = wp_tempnam( 'bap-package.zip' );
		if ( ! $tmp || ! move_uploaded_file( $file['tmp_name'], $tmp ) ) { if ( $tmp ) { @unlink( $tmp ); } bap_redirect_detail( $back, 'error_validation', 'انتقال فایل موقت ممکن نشد.' ); }
		@chmod( $tmp, 0600 );
		$skin = new Automatic_Upgrader_Skin();
		$upgrader = 'plugin' === $type ? new Plugin_Upgrader( $skin ) : new Theme_Upgrader( $skin );
		try {
			$result = $upgrader->install( $tmp, array( 'overwrite_package' => false, 'clear_update_cache' => true ) );
		} finally {
			if ( is_file( $tmp ) ) { @unlink( $tmp ); }
		}
		if ( true !== $result ) {
			$reason = is_wp_error( $result ) ? $result->get_error_message() : 'بسته نصب نشد؛ ممکن است از قبل وجود داشته باشد یا فایل نامعتبر باشد.';
			bap_redirect_detail( $back, 'error_validation', wp_strip_all_tags( $reason ) );
		}
		BAP_Database::log_activity( array( 'action' => 'package_install', 'object_type' => $type, 'title' => 'نصب بسته ' . ( 'plugin' === $type ? 'افزونه' : 'قالب' ), 'details' => array( 'package' => sanitize_file_name( $file['name'] ) ) ) );
		bap_redirect_detail( $back, 'settings_saved', 'بسته نصب شد؛ به‌صورت خودکار فعال نشده است.' );
	}

	/** Upgrade packages only from the update offer held by WordPress. */
	public static function update_package() {
		$type = isset( $_POST['package_type'] ) && is_string( $_POST['package_type'] ) ? sanitize_key( wp_unslash( $_POST['package_type'] ) ) : '';
		if ( ! in_array( $type, array( 'plugin', 'theme' ), true ) ) { wp_die( 'نوع بسته نامعتبر است.', '', array( 'response' => 400 ) ); }
		$back = BAP_Admin::page_url( 'plugin' === $type ? 'bagheri-plugins' : 'bagheri-appearance' );
		self::guard( 'plugin' === $type ? 'update_plugins' : 'update_themes', $back );
		$id = isset( $_POST['package_id'] ) && is_string( $_POST['package_id'] ) ? sanitize_text_field( wp_unslash( $_POST['package_id'] ) ) : '';
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		require_once ABSPATH . 'wp-admin/includes/misc.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		if ( 'direct' !== get_filesystem_method() ) { bap_redirect_detail( $back, 'error_validation', 'برای به‌روزرسانی به اطلاعات FTP یا SSH نیاز است؛ از پیشخوان وردپرس استفاده کنید.' ); }
		if ( 'plugin' === $type ) {
			$installed = get_plugins();
			if ( ! isset( $installed[ $id ] ) || BAP_PLUGIN_BASENAME === $id ) { bap_redirect_detail( $back, 'error_validation', 'افزونه پیدا نشد یا برای به‌روزرسانی خود پنل باید از پیشخوان وردپرس استفاده کنید.' ); }
			$offers = get_site_transient( 'update_plugins' );
			$offer = is_object( $offers ) && isset( $offers->response[ $id ] ) ? (array) $offers->response[ $id ] : array();
		} else {
			$installed = wp_get_themes();
			if ( ! isset( $installed[ $id ] ) ) { bap_redirect_detail( $back, 'error_validation', 'قالب نصب‌شده پیدا نشد.' ); }
			$offers = get_site_transient( 'update_themes' );
			$offer = is_object( $offers ) && isset( $offers->response[ $id ] ) ? (array) $offers->response[ $id ] : array();
		}
		if ( empty( $offer['package'] ) || ! is_string( $offer['package'] ) || empty( $offer['new_version'] ) ) { bap_redirect_detail( $back, 'error_validation', 'بسته به‌روزرسانی در داده‌های وردپرس موجود نیست؛ در پیشخوان وردپرس دوباره بررسی کنید.' ); }
		if ( ! empty( $offer['requires'] ) && ! is_wp_version_compatible( $offer['requires'] ) ) { bap_redirect_detail( $back, 'error_validation', 'این نسخه با وردپرس فعلی سازگار نیست.' ); }
		if ( ! empty( $offer['requires_php'] ) && ! is_php_version_compatible( $offer['requires_php'] ) ) { bap_redirect_detail( $back, 'error_validation', 'این نسخه با PHP فعلی سازگار نیست.' ); }
		$skin = new Automatic_Upgrader_Skin();
		$upgrader = 'plugin' === $type ? new Plugin_Upgrader( $skin ) : new Theme_Upgrader( $skin );
		$result = $upgrader->upgrade( $id );
		if ( true !== $result ) {
			$reason = is_wp_error( $result ) ? $result->get_error_message() : 'به‌روزرسانی انجام نشد؛ بسته و مجوز فایل‌ها را در پیشخوان وردپرس بررسی کنید.';
			bap_redirect_detail( $back, 'error_validation', wp_strip_all_tags( $reason ) );
		}
		BAP_Database::log_activity( array( 'action' => 'package_update', 'object_type' => $type, 'title' => 'به‌روزرسانی بسته', 'details' => array( 'package' => $id, 'version' => sanitize_text_field( $offer['new_version'] ) ) ) );
		bap_redirect_detail( $back, 'settings_saved', 'به‌روزرسانی انجام شد. عملکرد سایت و وضعیت افزونه را بررسی کنید.' );
	}

	/** Delete only an inactive, unshared package after explicit confirmation. */
	public static function delete_package() {
		$type = isset( $_POST['package_type'] ) && is_string( $_POST['package_type'] ) ? sanitize_key( wp_unslash( $_POST['package_type'] ) ) : '';
		if ( ! in_array( $type, array( 'plugin', 'theme' ), true ) ) { wp_die( 'نوع بسته نامعتبر است.', '', array( 'response' => 400 ) ); }
		$back = BAP_Admin::page_url( 'plugin' === $type ? 'bagheri-plugins' : 'bagheri-appearance' );
		self::guard( 'plugin' === $type ? 'delete_plugins' : 'delete_themes', $back );
		$id = isset( $_POST['package_id'] ) && is_string( $_POST['package_id'] ) ? sanitize_text_field( wp_unslash( $_POST['package_id'] ) ) : '';
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		require_once ABSPATH . 'wp-admin/includes/theme.php';
		if ( 'direct' !== get_filesystem_method() ) { bap_redirect_detail( $back, 'error_validation', 'برای حذف به اطلاعات FTP یا SSH نیاز است؛ از پیشخوان وردپرس استفاده کنید.' ); }
		if ( 'plugin' === $type ) {
			$all = get_plugins();
			if ( ! isset( $all[ $id ] ) ) { bap_redirect_detail( $back, 'error_validation', 'افزونه نصب‌شده پیدا نشد.' ); }
			if ( ! current_user_can( 'delete_plugins' ) ) { wp_die( 'دسترسی به حذف این افزونه مجاز نیست.', '', array( 'response' => 403 ) ); }
			if ( is_plugin_active( $id ) || in_array( $id, array( BAP_PLUGIN_BASENAME, 'woocommerce/woocommerce.php' ), true ) ) { bap_redirect_detail( $back, 'error_validation', 'افزونه فعال یا محافظت‌شده حذف نمی‌شود.' ); }
			if ( class_exists( 'WP_Plugin_Dependencies' ) ) { WP_Plugin_Dependencies::initialize(); if ( WP_Plugin_Dependencies::has_dependents( $id ) ) { bap_redirect_detail( $back, 'error_validation', 'افزونه نصب‌شده دیگری به این افزونه وابسته است.' ); } }
			$dir = dirname( $id );
			foreach ( $all as $other => $meta ) { if ( $other !== $id && '.' !== $dir && dirname( $other ) === $dir ) { bap_redirect_detail( $back, 'error_validation', 'چند افزونه در یک پوشه مشترک هستند؛ حذف از این بخش مجاز نیست.' ); } }
			$name = $all[ $id ]['Name'];
			$result = delete_plugins( array( $id ) );
		} else {
			$themes = wp_get_themes();
			if ( ! isset( $themes[ $id ] ) ) { bap_redirect_detail( $back, 'error_validation', 'قالب نصب‌شده پیدا نشد.' ); }
			if ( ! current_user_can( 'delete_themes' ) ) { wp_die( 'دسترسی به حذف این قالب مجاز نیست.', '', array( 'response' => 403 ) ); }
			if ( $id === get_stylesheet() || $id === get_template() ) { bap_redirect_detail( $back, 'error_validation', 'قالب فعال یا والد قالب فعال حذف نمی‌شود.' ); }
			foreach ( $themes as $other => $theme ) { if ( $other !== $id && $theme->get_template() === $id ) { bap_redirect_detail( $back, 'error_validation', 'این قالب والد یک قالب نصب‌شده است و حذف نمی‌شود.' ); } }
			$name = $themes[ $id ]->get( 'Name' );
			$result = delete_theme( $id );
		}
		if ( true !== $result ) { $reason = is_wp_error( $result ) ? $result->get_error_message() : 'حذف انجام نشد.'; bap_redirect_detail( $back, 'error_validation', wp_strip_all_tags( $reason ) ); }
		BAP_Database::log_activity( array( 'action' => 'package_delete', 'object_type' => $type, 'title' => 'حذف بسته: ' . $name, 'details' => array( 'package' => $id ) ) );
		bap_redirect_detail( $back, 'settings_saved', 'بسته حذف شد.' );
	}

	public static function toggle_plugin() {
		$back = BAP_Admin::page_url( 'bagheri-plugins' );
		$operation = isset( $_POST['operation'] ) ? sanitize_key( wp_unslash( $_POST['operation'] ) ) : '';
		self::guard( 'activate' === $operation ? 'activate_plugins' : 'deactivate_plugins', $back );
		if ( ! in_array( $operation, array( 'activate', 'deactivate' ), true ) ) { bap_redirect_detail( $back, 'error_validation', 'عملیات نامعتبر است.' ); }
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		$file = isset( $_POST['plugin_file'] ) ? sanitize_text_field( wp_unslash( $_POST['plugin_file'] ) ) : '';
		$all = get_plugins();
		if ( ! isset( $all[ $file ] ) ) { bap_redirect_detail( $back, 'error_validation', 'افزونه نصب‌شده پیدا نشد.' ); }
		if ( ! current_user_can( 'activate' === $operation ? 'activate_plugin' : 'deactivate_plugin', $file ) ) { wp_die( 'دسترسی به این افزونه مجاز نیست.', '', array( 'response' => 403 ) ); }
		if ( in_array( $file, array( BAP_PLUGIN_BASENAME, 'woocommerce/woocommerce.php' ), true ) ) { bap_redirect_detail( $back, 'error_validation', 'برای محافظت از پنل و فروشگاه تغییر وضعیت این افزونه از این بخش مجاز نیست.' ); }
		if ( class_exists( 'WP_Plugin_Dependencies' ) ) {
			WP_Plugin_Dependencies::initialize();
			if ( 'activate' === $operation && ( WP_Plugin_Dependencies::has_unmet_dependencies( $file ) || WP_Plugin_Dependencies::has_circular_dependency( $file ) ) ) { bap_redirect_detail( $back, 'error_validation', 'وابستگی‌های افزونه فعال نیستند یا وابستگی حلقوی وجود دارد.' ); }
			if ( 'deactivate' === $operation && WP_Plugin_Dependencies::has_active_dependents( $file ) ) { bap_redirect_detail( $back, 'error_validation', 'افزونه فعال دیگری به این افزونه وابسته است.' ); }
		}
		if ( 'activate' === $operation ) {
			if ( is_plugin_active( $file ) ) { bap_redirect_detail( $back, 'error_validation', 'افزونه از قبل فعال است.' ); }
			$result = activate_plugin( $file );
			if ( is_wp_error( $result ) ) { bap_redirect_detail( $back, 'error_validation', 'فعال‌سازی ناموفق بود: ' . $result->get_error_message() ); }
		} else {
			if ( ! is_plugin_active( $file ) ) { bap_redirect_detail( $back, 'error_validation', 'افزونه فعال نیست.' ); }
			deactivate_plugins( $file );
		}
		BAP_Database::log_activity( array( 'action' => 'plugin_change', 'object_type' => 'plugin', 'title' => 'تغییر وضعیت افزونه: ' . $all[$file]['Name'], 'details' => array( 'plugin' => $file, 'operation' => $operation ) ) );
		bap_redirect_detail( $back, 'settings_saved', 'وضعیت افزونه تغییر کرد.' );
	}
	public static function switch_theme() {
		$back = BAP_Admin::page_url( 'bagheri-appearance' );
		self::guard( 'switch_themes', $back );
		$stylesheet = isset( $_POST['stylesheet'] ) ? sanitize_text_field( wp_unslash( $_POST['stylesheet'] ) ) : '';
		$themes = wp_get_themes();
		if ( ! isset( $themes[ $stylesheet ] ) || $themes[ $stylesheet ]->errors() ) { bap_redirect_detail( $back, 'error_validation', 'قالب نصب‌شده یا قالب والد آن معتبر نیست.' ); }
		if ( get_stylesheet() === $stylesheet ) { bap_redirect_detail( $back, 'error_validation', 'این قالب از قبل فعال است.' ); }
		$before = get_stylesheet();
		switch_theme( $stylesheet );
		if ( get_stylesheet() !== $stylesheet ) { bap_redirect_detail( $back, 'error_validation', 'تغییر قالب انجام نشد.' ); }
		BAP_Database::log_activity( array( 'action' => 'theme_change', 'object_type' => 'theme', 'title' => 'تغییر قالب فعال', 'details' => array( 'before' => $before, 'after' => $stylesheet ) ) );
		bap_redirect_detail( $back, 'settings_saved', 'قالب فعال تغییر کرد.' );
	}
}
BAP_Module_System::register();
