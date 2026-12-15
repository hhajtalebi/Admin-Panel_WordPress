<?php
/**
 * Plugin activation routine.
 *
 * @package BagheriAdminPanel
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class BAP_Activator
 */
class BAP_Activator {

	/**
	 * Fired on plugin activation.
	 *
	 * @param bool $network_wide Whether activating for the whole network.
	 * @return void
	 */
	public static function activate( $network_wide = false ) {
		if ( is_multisite() && $network_wide ) {
			// Store capability baseline for options; tables are installed per-site on first load.
			update_site_option( 'bap_network_activated', 'yes' );
		}

		// Create custom tables.
		BAP_Database::install();

		// Add capabilities to roles.
		BAP_Capabilities::install();

		// Default settings.
		if ( false === get_option( 'bap_settings', false ) ) {
			add_option( 'bap_settings', bap_default_settings(), '', true );
		} else {
			// Merge in any new keys added by an update.
			$saved = get_option( 'bap_settings', array() );
			if ( is_array( $saved ) ) {
				update_option( 'bap_settings', array_merge( bap_default_settings(), $saved ), true );
			}
		}

		// Schedule maintenance cron (prunes old logs/notifications and evaluates stock alerts).
		if ( ! wp_next_scheduled( 'bap_daily_maintenance' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'bap_daily_maintenance' );
		}

		// Remember activation for a one-time welcome notice.
		set_transient( 'bap_activated_notice', 1, 60 );

		// Flush rewrite rules once (submenus live under admin.php, but keep permalink cache fresh).
		flush_rewrite_rules( false );
	}
}
