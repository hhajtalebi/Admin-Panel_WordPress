<?php
/** Customer-submitted transfer reference; never verifies a bank payment. */
defined( 'ABSPATH' ) || exit;

final class BAP_Transfer_Reference {
	public static function init() {
		add_action( 'admin_post_bap_submit_transfer_reference', array( __CLASS__, 'handle' ) );
		add_action( 'admin_post_nopriv_bap_submit_transfer_reference', array( __CLASS__, 'handle' ) );
	}
	public static function handle() {
		if ( 'POST' !== strtoupper( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! function_exists( 'wc_get_order' ) ) {
			wp_die( 'درخواست نامعتبر است.', '', array( 'response' => 400 ) );
		}
		$id = isset( $_POST['order_id'] ) ? absint( wp_unslash( $_POST['order_id'] ) ) : 0;
		$key = isset( $_POST['order_key'] ) ? sanitize_text_field( wp_unslash( $_POST['order_key'] ) ) : '';
		$nonce = isset( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '';
		$order = $id ? wc_get_order( $id ) : false;
		if ( ! $order || ! $key || ! hash_equals( (string) $order->get_order_key(), $key ) || ! wp_verify_nonce( $nonce, 'bap_transfer_' . $id ) || 'bap_card_transfer' !== $order->get_payment_method() ) {
			wp_die( 'دسترسی به این سفارش مجاز نیست.', '', array( 'response' => 403 ) );
		}
		if ( ! $order->has_status( 'on-hold' ) ) {
			wp_die( 'این سفارش در انتظار بررسی کارت‌به‌کارت نیست.', '', array( 'response' => 409 ) );
		}
		$reference = isset( $_POST['reference'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['reference'] ) ) ) : '';
		if ( ! preg_match( '/\A[\p{L}\p{N}\-\_]{3,50}\z/u', $reference ) ) {
			wp_die( 'کد پیگیری باید ۳ تا ۵۰ حرف یا عدد باشد؛ خط تیره و زیرخط مجاز است.', '', array( 'response' => 400 ) );
		}
		if ( ! $order->get_meta( '_bap_transfer_reference', true ) ) {
			$order->update_meta_data( '_bap_transfer_reference', $reference );
			$order->save();
			$order->add_order_note( 'کد پیگیری کارت‌به‌کارت توسط مشتری ثبت شد: ' . $reference . ' — نیازمند بررسی دستی؛ پرداخت تأیید نشده است.' );
		}
		wp_safe_redirect( $order->get_checkout_order_received_url() );
		exit;
	}
}
