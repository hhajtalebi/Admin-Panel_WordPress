<?php
/** Customer-facing shipment details stored using WooCommerce order CRUD. */
defined( 'ABSPATH' ) || exit;

final class BAP_Shipment {
	public static function init() {
		add_action( 'woocommerce_order_details_after_order_table', array( __CLASS__, 'render_customer_details' ), 20 );
	}
	/** Called only by WooCommerce's authorized order-details template. */
	public static function render_customer_details( $order ) {
		if ( ! $order instanceof WC_Order || $order instanceof WC_Order_Refund ) { return; }
		$carrier = (string) $order->get_meta( '_bap_shipping_carrier', true );
		$tracking = (string) $order->get_meta( '_bap_shipping_tracking', true );
		if ( '' === $carrier || '' === $tracking ) { return; }
		?>
		<section class="woocommerce-order-details bap-shipment-details" aria-label="اطلاعات رهگیری ارسال">
			<h2 class="woocommerce-order-details__title">اطلاعات رهگیری ارسال</h2>
			<table class="woocommerce-table shop_table"><tbody><tr><th scope="row">شرکت حمل</th><td><?php echo esc_html( $carrier ); ?></td></tr><tr><th scope="row">کد رهگیری</th><td><span dir="ltr"><?php echo esc_html( $tracking ); ?></span></td></tr></tbody></table>
			<p>برای اطلاع از وضعیت مرسوله، کد را در سامانه شرکت حمل وارد کنید.</p>
		</section>
		<?php
	}
}
BAP_Shipment::init();
