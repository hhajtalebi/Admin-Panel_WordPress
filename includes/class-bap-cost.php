<?php
/** Purchase cost snapshots; checkout finalization never changes payment status. */
defined( 'ABSPATH' ) || exit;

final class BAP_Cost_Snapshot {
	public static function init() {
		add_action( 'woocommerce_before_order_item_object_save', array( __CLASS__, 'capture' ), 10, 1 );
		add_action( 'woocommerce_checkout_order_processed', array( __CLASS__, 'classic_checkout' ), 20, 3 );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( __CLASS__, 'block_checkout' ), 20, 1 );
	}
	private static function product_cost( $item ) {
		$product = $item->get_product();
		$raw = $product ? $product->get_meta( '_bap_unit_cost', true, 'edit' ) : '';
		$raw = is_scalar( $raw ) ? (string) $raw : '';
		return '' !== $raw && preg_match( '/\A[0-9]{1,14}(?:\.[0-9]{1,4})?\z/', $raw ) ? $raw : '';
	}
	public static function capture( $item ) {
		// Never backfill existing items: an absent historical cost is unknown, not zero.
		if ( ! $item instanceof WC_Order_Item_Product || $item->get_id() || $item->meta_exists( '_bap_cost_state' ) ) { return; }
		$order = $item->get_order_id() ? wc_get_order( $item->get_order_id() ) : null;
		if ( $order instanceof WC_Order_Refund ) { return; }
		$raw = self::product_cost( $item );
		if ( '' !== $raw ) {
			$item->update_meta_data( '_bap_unit_cost_snapshot', $raw );
			$item->update_meta_data( '_bap_cost_state', 'known' );
		} else { $item->update_meta_data( '_bap_cost_state', 'unknown' ); }
		// Provisional until validated at checkout or explicitly confirmed by an administrator.
		$item->update_meta_data( '_bap_cost_capture_stage', 'item_created' );
	}
	public static function classic_checkout( $order_id, $posted_data, $order ) {
		self::freeze_checkout( $order );
	}
	public static function block_checkout( $order ) { self::freeze_checkout( $order ); }
	/** Record each eligible line's current cost once at the validated checkout hook. */
	private static function freeze_checkout( $order ) {
		if ( ! $order instanceof WC_Order || $order instanceof WC_Order_Refund || ! $order->get_id() ) { return; }
		global $wpdb;
		$id = $order->get_id(); $lock = 'bapcheckout_' . substr( hash( 'sha256', $wpdb->prefix . ':' . $id ), 0, 36 );
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $lock ) ) ) { return; }
		try {
			$fresh = wc_get_order( $id );
			if ( ! $fresh || $fresh instanceof WC_Order_Refund ) { return; }
			$state = (string) $fresh->get_meta( '_bap_checkout_cost_capture', true );
			// Do not resnapshot on gateway retries, or silently retry an interrupted capture later.
			if ( in_array( $state, array( 'pending', 'done' ), true ) ) { return; }
			$fresh->update_meta_data( '_bap_checkout_cost_capture', 'pending' );
			$fresh->save_meta_data();
			$check_order = wc_get_order( $id );
			if ( ! $check_order || 'pending' !== $check_order->get_meta( '_bap_checkout_cost_capture', true ) ) { throw new RuntimeException( 'pending marker not saved' ); }
			foreach ( $fresh->get_items( 'line_item' ) as $item ) {
				if ( ! $item instanceof WC_Order_Item_Product || 'item_created' !== $item->get_meta( '_bap_cost_capture_stage', true ) ) { continue; }
				$item_lock = 'bapcost_' . substr( hash( 'sha256', $wpdb->prefix . ':' . $item->get_id() ), 0, 40 );
				if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $item_lock ) ) ) { throw new RuntimeException( 'item lock unavailable' ); }
				try {
					$item = new WC_Order_Item_Product( $item->get_id() );
					if ( (int) $item->get_order_id() !== (int) $id ) { throw new RuntimeException( 'item order changed' ); }
					if ( 'item_created' !== $item->get_meta( '_bap_cost_capture_stage', true ) ) { continue; }
					$raw = self::product_cost( $item );
					if ( '' === $raw ) { $item->delete_meta_data( '_bap_unit_cost_snapshot' ); $item->update_meta_data( '_bap_cost_state', 'unknown' ); }
					else { $item->update_meta_data( '_bap_unit_cost_snapshot', $raw ); $item->update_meta_data( '_bap_cost_state', 'known' ); }
					$item->update_meta_data( '_bap_cost_source', 'checkout' );
					$item->update_meta_data( '_bap_cost_capture_stage', 'checkout_frozen' );
					$item->update_meta_data( '_bap_cost_snapshot_currency', $fresh->get_currency() );
					$item->update_meta_data( '_bap_cost_checkout_gmt', current_time( 'mysql', true ) );
					$item->save();
					$check = new WC_Order_Item_Product( $item->get_id() );
					if ( 'checkout_frozen' !== $check->get_meta( '_bap_cost_capture_stage', true ) || $fresh->get_currency() !== $check->get_meta( '_bap_cost_snapshot_currency', true ) || ( '' === $raw ? ( 'unknown' !== $check->get_meta( '_bap_cost_state', true ) || $check->meta_exists( '_bap_unit_cost_snapshot' ) ) : ( 'known' !== $check->get_meta( '_bap_cost_state', true ) || $raw !== (string) $check->get_meta( '_bap_unit_cost_snapshot', true ) ) ) ) { throw new RuntimeException( 'item snapshot not saved' ); }
				} finally { $wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $item_lock ) ); }
			}
			$fresh->update_meta_data( '_bap_checkout_cost_capture', 'done' );
			$fresh->save_meta_data();
		} catch ( Throwable $error ) {
			// The pending marker remains; financial report fails closed. Do not interrupt checkout.
			if ( function_exists( 'wc_get_logger' ) ) { wc_get_logger()->warning( 'Checkout cost capture failed for order ' . (int) $id, array( 'source' => 'bap-cost' ) ); }
		} finally { $wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) ); }
	}
	/** Whether a snapshot has a defensible source/currency for the estimate. */
	public static function reportable( $item, $currency, $capture_state = '' ) {
		if ( ! $item instanceof WC_Order_Item_Product || 'known' !== $item->get_meta( '_bap_cost_state', true ) ) { return false; }
		$value = $item->get_meta( '_bap_unit_cost_snapshot', true );
		if ( ! is_scalar( $value ) || ! preg_match( '/\A[0-9]{1,14}(?:\.[0-9]{1,4})?\z/', (string) $value ) ) { return false; }
		$stage = (string) $item->get_meta( '_bap_cost_capture_stage', true );
		$source = (string) $item->get_meta( '_bap_cost_source', true );
		$saved_currency = (string) $item->get_meta( '_bap_cost_snapshot_currency', true );
		if ( 'checkout_frozen' === $stage ) { return 'done' === $capture_state && '' !== $saved_currency && $saved_currency === $currency; }
		if ( 'manual_verified' === $stage ) { return '' !== $saved_currency && $saved_currency === $currency; }
		// Manual evidence entered by versions 1.3.5–1.4.0 explicitly used the order currency.
		return '' === $stage && in_array( $source, array( 'manual', 'manual_correction' ), true );
	}
}
