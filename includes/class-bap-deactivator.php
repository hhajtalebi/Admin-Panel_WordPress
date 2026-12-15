<?php
/**
 * Plugin deactivation routine.
 *
 * @package BagheriAdminPanel
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class BAP_Deactivator
 */
class BAP_Deactivator {

	/**
	 * Fired on plugin deactivation.
	 *
	 * Data is intentionally preserved: only scheduled tasks and caches are cleared.
	 *
	 * @return void
	 */
	public static function deactivate() {
		$timestamp = wp_next_scheduled( 'bap_daily_maintenance' );
		if ( $timestamp ) {
			wp_unschedule_event( $timestamp, 'bap_daily_maintenance' );
		}
		wp_clear_scheduled_hook( 'bap_daily_maintenance' );

		// Clear dashboard/report transient caches.
		if ( method_exists( 'BAP_Dashboard', 'clear_cache' ) ) {
			BAP_Dashboard::clear_cache();
		}

		if ( is_multisite() ) {
			delete_site_option( 'bap_network_activated' );
		}
	}
}
