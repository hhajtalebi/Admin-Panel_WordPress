<?php
/** Offline card transfer for the classic WooCommerce checkout. */
defined( 'ABSPATH' ) || exit;

class BAP_Card_Transfer extends WC_Payment_Gateway {
	public function __construct() {
		$this->id                 = 'bap_card_transfer';
		$this->method_title       = 'کارت‌به‌کارت باقری';
		$this->method_description = 'پرداخت خارج از سایت انجام می‌شود و سفارش پس از بررسی دستی مدیر تأیید خواهد شد.';
		$this->has_fields         = false;
		$this->supports           = array( 'products' );
		$this->init_form_fields();
		$this->init_settings();
		$this->title       = $this->get_option( 'title', 'کارت‌به‌کارت' );
		$this->description = $this->get_option( 'description', 'پس از ثبت سفارش، اطلاعات کارت مقصد نمایش داده می‌شود. پرداخت پس از بررسی مدیر تأیید خواهد شد.' );
		$this->enabled     = $this->get_option( 'enabled', 'no' );
		add_action( 'woocommerce_update_options_payment_gateways_' . $this->id, array( $this, 'process_admin_options' ) );
		add_action( 'woocommerce_thankyou_' . $this->id, array( $this, 'thankyou_page' ) );
		add_action( 'woocommerce_email_before_order_table', array( $this, 'email_instructions' ), 10, 4 );
	}

	public function init_form_fields() {
		$this->form_fields = array(
			'enabled' => array( 'title' => 'فعال‌سازی', 'type' => 'checkbox', 'label' => 'فعال‌سازی کارت‌به‌کارت', 'default' => 'no' ),
			'title' => array( 'title' => 'عنوان', 'type' => 'text', 'default' => 'کارت‌به‌کارت' ),
			'description' => array( 'title' => 'توضیح در تسویه‌حساب', 'type' => 'textarea', 'default' => 'پس از ثبت سفارش، اطلاعات کارت مقصد نمایش داده می‌شود. پرداخت پس از بررسی مدیر تأیید خواهد شد.' ),
			'card_number' => array( 'title' => 'شماره کارت مقصد', 'type' => 'text', 'description' => 'فقط شماره کارت مقصد فروشگاه؛ رمز، CVV2 و تاریخ انقضا وارد نکنید.', 'default' => '' ),
			'card_holder' => array( 'title' => 'نام صاحب کارت', 'type' => 'text', 'default' => '' ),
			'bank_name' => array( 'title' => 'نام بانک', 'type' => 'text', 'default' => '' ),
			'instructions' => array( 'title' => 'راهنمای پرداخت', 'type' => 'textarea', 'default' => 'مبلغ سفارش را به کارت بالا واریز و کد پیگیری را در فرم زیر ثبت کنید. سفارش پس از بررسی مدیر تأیید می‌شود.' ),
		);
	}

	private function card_number() {
		$number = str_replace( array( '۰','۱','۲','۳','۴','۵','۶','۷','۸','۹','٠','١','٢','٣','٤','٥','٦','٧','٨','٩' ), array( '0','1','2','3','4','5','6','7','8','9','0','1','2','3','4','5','6','7','8','9' ), (string) $this->get_option( 'card_number', '' ) );
		return preg_replace( '/[^0-9]/', '', $number );
	}

	public function is_available() {
		$number = $this->card_number();
		return 16 === strlen( $number ) && parent::is_available();
	}

	public function process_payment( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order || ! $this->is_available() ) {
			wc_add_notice( 'روش کارت‌به‌کارت در دسترس نیست؛ لطفاً روش دیگری انتخاب کنید.', 'error' );
			return array( 'result' => 'failure' );
		}
		// Never mark a transfer as paid without a human checking the bank account.
		$order->update_status( 'on-hold', 'در انتظار بررسی دستی پرداخت کارت‌به‌کارت توسط مدیر.' );
		if ( WC()->cart ) {
			WC()->cart->empty_cart();
		}
		return array( 'result' => 'success', 'redirect' => $this->get_return_url( $order ) );
	}

	private function instructions_html() {
		$number = $this->card_number();
		if ( 16 !== strlen( $number ) ) {
			return '';
		}
		$holder = $this->get_option( 'card_holder', '' );
		$bank = $this->get_option( 'bank_name', '' );
		$text = $this->get_option( 'instructions', '' );
		$html = '<div dir="rtl" style="border:1px solid #d5dce6;border-radius:12px;padding:20px;margin:20px 0;background:#f8fafc;color:#172033">';
		$html .= '<strong>اطلاعات پرداخت کارت‌به‌کارت</strong><p>شماره کارت مقصد: <b dir="ltr" style="display:inline-block;letter-spacing:2px">' . esc_html( implode( ' ', str_split( $number, 4 ) ) ) . '</b></p>';
		if ( $holder ) { $html .= '<p>صاحب کارت: ' . esc_html( $holder ) . '</p>'; }
		if ( $bank ) { $html .= '<p>بانک: ' . esc_html( $bank ) . '</p>'; }
		if ( $text ) { $html .= wpautop( esc_html( $text ) ); }
		return $html . '</div>';
	}

	public function thankyou_page( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order || $order->get_payment_method() !== $this->id ) { return; }
		echo wp_kses_post( $this->instructions_html() );
		if ( ! $order->has_status( 'on-hold' ) ) { return; }
		if ( $order->get_meta( '_bap_transfer_reference', true ) ) {
			echo '<p role="status">کد پیگیری ثبت شده و در انتظار بررسی مدیر است؛ این ثبت به معنی تأیید پرداخت نیست.</p>';
			return;
		}
		// Only an order-received URL with the secret order key may display this form.
		$key = isset( $_GET['key'] ) ? sanitize_text_field( wp_unslash( $_GET['key'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! $key || ! hash_equals( $order->get_order_key(), $key ) ) { return; }
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" dir="rtl" style="border:1px solid #d5dce6;border-radius:12px;padding:20px;margin:20px 0">
			<strong>ثبت کد پیگیری واریز</strong>
			<p>پس از واریز، کد پیگیری را ثبت کنید. مدیر پرداخت را بررسی می‌کند. رمز، CVV2 یا اطلاعات محرمانه کارت را وارد نکنید.</p>
			<label for="bap-transfer-reference">کد پیگیری</label>
			<input id="bap-transfer-reference" name="reference" type="text" required maxlength="50" autocomplete="off" style="display:block;width:100%;max-width:320px;margin:8px 0" />
			<input type="hidden" name="action" value="bap_submit_transfer_reference" />
			<input type="hidden" name="order_id" value="<?php echo esc_attr( $order_id ); ?>" />
			<input type="hidden" name="order_key" value="<?php echo esc_attr( $key ); ?>" />
			<?php wp_nonce_field( 'bap_transfer_' . $order_id ); ?>
			<button type="submit">ثبت برای بررسی</button>
		</form>
		<?php
	}

	public function email_instructions( $order, $sent_to_admin, $plain_text, $email = null ) {
		if ( $sent_to_admin || ! $order || $order->get_payment_method() !== $this->id || ! $order->has_status( 'on-hold' ) ) { return; }
		if ( $plain_text ) {
			echo "\n" . wp_strip_all_tags( str_replace( array( '</p>', '<br>', '<br />' ), "\n", $this->instructions_html() ) ) . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		} else {
			echo wp_kses_post( $this->instructions_html() );
		}
	}
}
