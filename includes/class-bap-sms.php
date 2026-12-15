<?php
/** SMS.ir optional order notices. */
defined( 'ABSPATH' ) || exit;

class BAP_SMS_Settings extends WC_Integration {
	public function __construct() {
		$this->id = 'bap_smsir';
		$this->method_title = 'پیامک SMS.ir باقری';
		$this->method_description = 'ارسال اختیاری با قالب‌های تأییدشده SMS.ir. رویدادها با WP-Cron در صف قرار می‌گیرند.';
		$this->init_form_fields();
		$this->init_settings();
		add_action( 'woocommerce_update_options_integration_' . $this->id, array( $this, 'process_admin_options' ) );
	}
	public function init_form_fields() {
		$this->form_fields = array(
			'enabled' => array( 'title' => 'فعال‌سازی', 'type' => 'checkbox', 'label' => 'ارسال اعلان‌های پیامکی فعال شود', 'default' => 'no' ),
			'api_key' => array( 'title' => 'کلید API', 'type' => 'password', 'description' => 'کلید محرمانه را فقط در اختیار مدیران مورد اعتماد بگذارید. در پایگاه داده تنظیمات سایت ذخیره می‌شود.' ),
			'customer_new' => array( 'title' => 'قالب ثبت سفارش مشتری', 'type' => 'text', 'description' => 'شناسه عددی قالب تأییدشده؛ خالی یعنی غیرفعال.' ),
			'customer_status' => array( 'title' => 'قالب تغییر وضعیت مشتری', 'type' => 'text', 'description' => 'برای وضعیت‌های دیگر به‌جز تکمیل و لغو؛ خالی یعنی غیرفعال.' ),
			'customer_completed' => array( 'title' => 'قالب سفارش تکمیل‌شده', 'type' => 'text', 'description' => 'وضعیت تکمیل‌شده لزوماً به معنی ارسال مرسوله نیست.' ),
			'customer_cancelled' => array( 'title' => 'قالب سفارش لغوشده', 'type' => 'text' ),
			'customer_shipment' => array( 'title' => 'قالب رهگیری مرسوله مشتری', 'type' => 'text' ),
			'admin_new' => array( 'title' => 'قالب سفارش جدید مدیر', 'type' => 'text' ),
			'admin_mobile' => array( 'title' => 'شماره موبایل مدیر', 'type' => 'text', 'description' => 'شماره موبایل ایرانی، مانند 09120000000.' ),
		);
	}
}

final class BAP_SMS_Order_Notices {
	const HOOK = 'bap_smsir_send_order_notice';
	public static function init() {
		add_action( 'woocommerce_new_order', array( __CLASS__, 'new_order' ), 10, 1 );
		add_action( 'woocommerce_order_status_changed', array( __CLASS__, 'status_change' ), 10, 4 );
		add_action( self::HOOK, array( __CLASS__, 'send' ), 10, 3 );
	}
	private static function settings() { return (array) get_option( 'woocommerce_bap_smsir_settings', array() ); }
	private static function queue( $id, $event, $status ) {
		$s = self::settings();
		if ( 'yes' !== ( $s['enabled'] ?? 'no' ) || empty( $s['api_key'] ) || empty( $s[$event] ) || ! ctype_digit( (string) $s[$event] ) || (int) $s[$event] < 1 ) { return; }
		$args = array( (int) $id, $event, (string) $status );
		if ( ! wp_next_scheduled( self::HOOK, $args ) ) { wp_schedule_single_event( time() + 60, self::HOOK, $args ); }
	}
	public static function new_order( $order_id ) {
		self::queue( $order_id, 'customer_new', '' );
		self::queue( $order_id, 'admin_new', '' );
	}
	public static function status_change( $order_id, $old, $new, $order ) {
		$event = 'completed' === $new ? 'customer_completed' : ( 'cancelled' === $new ? 'customer_cancelled' : 'customer_status' );
		self::queue( $order_id, $event, $new );
	}
	public static function shipment_changed( $order_id, $carrier, $tracking ) {
		if ( '' === $carrier || '' === $tracking ) { return; }
		self::queue( $order_id, 'customer_shipment', hash( 'sha256', wp_json_encode( array( $carrier, $tracking ) ) ) );
	}
	public static function send( $order_id, $event, $status ) {
		$allowed = array( 'customer_new', 'customer_status', 'customer_completed', 'customer_cancelled', 'admin_new', 'customer_shipment' );
		if ( ! in_array( $event, $allowed, true ) ) { return; }
		$s = self::settings();
		$order = wc_get_order( $order_id );
		if ( ! $order || 'yes' !== ( $s['enabled'] ?? 'no' ) || empty( $s['api_key'] ) || empty( $s[$event] ) || ! ctype_digit( (string) $s[$event] ) || (int) $s[$event] < 1 ) { return; }
		if ( in_array( $order->get_status(), array( 'checkout-draft', 'draft', 'auto-draft', 'trash' ), true ) ) { return; }
		if ( 'customer_shipment' === $event ) {
			$carrier = (string) $order->get_meta( '_bap_shipping_carrier', true );
			$tracking = (string) $order->get_meta( '_bap_shipping_tracking', true );
			if ( '' === $carrier || '' === $tracking || ! hash_equals( hash( 'sha256', wp_json_encode( array( $carrier, $tracking ) ) ), (string) $status ) ) { return; }
		}
		$mobile = 'admin_new' === $event ? ( $s['admin_mobile'] ?? '' ) : $order->get_billing_phone();
		$mobile = str_replace( array('۰','۱','۲','۳','۴','۵','۶','۷','۸','۹','٠','١','٢','٣','٤','٥','٦','٧','٨','٩'), array('0','1','2','3','4','5','6','7','8','9','0','1','2','3','4','5','6','7','8','9'), (string) $mobile );
		$mobile = preg_replace( '/[\s\-()]/', '', $mobile );
		if ( preg_match( '/^\+989\d{9}$/', $mobile ) ) { $mobile = '0' . substr( $mobile, 3 ); }
		if ( ! preg_match( '/^09\d{9}$/', $mobile ) ) { return; }
		$label = $status && 'customer_shipment' !== $event ? wc_get_order_status_name( $status ) : wc_get_order_status_name( $order->get_status() );
		$payload = array( 'mobile' => $mobile, 'templateId' => (int) $s[$event], 'parameters' => array(
			array( 'name' => 'ORDER', 'value' => (string) $order->get_order_number() ),
			array( 'name' => 'STATUS', 'value' => (string) $label ),
		) );
		if ( 'customer_shipment' === $event ) {
			$payload['parameters'][] = array( 'name' => 'CARRIER', 'value' => $carrier );
			$payload['parameters'][] = array( 'name' => 'TRACKING', 'value' => $tracking );
		}
		$response = wp_safe_remote_post( 'https://api.sms.ir/v1/send/verify', array(
			'timeout' => 10, 'redirection' => 0, 'headers' => array( 'Content-Type' => 'application/json', 'Accept' => 'application/json', 'X-API-KEY' => $s['api_key'] ), 'body' => wp_json_encode( $payload ),
		) );
		$body = is_wp_error( $response ) ? null : json_decode( wp_remote_retrieve_body( $response ), true );
		if ( is_wp_error( $response ) || wp_remote_retrieve_response_code( $response ) !== 200 || ! is_array( $body ) || 1 !== (int) ( $body['status'] ?? 0 ) ) {
			wc_get_logger()->warning( 'SMS.ir request was not accepted. Event: ' . $event . ', order: ' . (int) $order_id, array( 'source' => 'bap-smsir' ) );
		}
	}
}
