<?php
/**
 * Suppliers & Purchase Orders panel module.
 *
 * @package BagheriAdminPanel
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class BAP_Module_Suppliers
 */
class BAP_Module_Suppliers {

	/**
	 * Register handlers.
	 *
	 * @return void
	 */
	public static function register() {
		BAP_Modules::register_post_handler( 'supplier_save', array( __CLASS__, 'handle_save_supplier' ), 'bap_manage_suppliers' );
		BAP_Modules::register_post_handler( 'purchase_order_save', array( __CLASS__, 'handle_save_purchase_order' ), 'bap_manage_suppliers' );
	}

	/**
	 * Handle saving supplier.
	 *
	 * @return void
	 */
	public static function handle_save_supplier() {
		$post = wp_unslash( $_POST );
		$back = bap_url( 'suppliers', array( 'tab' => 'suppliers' ) );

		$id = BAP_Suppliers::save_supplier(
			array(
				'id'      => isset( $post['supplier_id'] ) ? absint( $post['supplier_id'] ) : 0,
				'name'    => $post['name'] ?? '',
				'company' => $post['company'] ?? '',
				'phone'   => $post['phone'] ?? '',
				'email'   => $post['email'] ?? '',
				'address' => $post['address'] ?? '',
				'notes'   => $post['notes'] ?? '',
			)
		);

		if ( ! $id ) {
			bap_redirect_detail( $back, 'error_validation', 'نام تأمین‌کننده الزامی است.' );
		}

		bap_redirect_detail( $back, 'saved', 'اطلاعات تأمین‌کننده با موفقیت ذخیره شد.' );
	}

	/**
	 * Handle saving purchase order (receiving goods).
	 *
	 * @return void
	 */
	public static function handle_save_purchase_order() {
		$post = wp_unslash( $_POST );
		$back = bap_url( 'suppliers', array( 'tab' => 'purchases' ) );

		$supplier_id = isset( $post['supplier_id'] ) ? absint( $post['supplier_id'] ) : 0;
		$invoice_ref = isset( $post['invoice_ref'] ) ? sanitize_text_field( $post['invoice_ref'] ) : '';
		$notes       = isset( $post['notes'] ) ? sanitize_textarea_field( $post['notes'] ) : '';

		$product_ids  = (array) ( $post['product_id'] ?? array() );
		$quantities   = (array) ( $post['quantity'] ?? array() );
		$unit_costs   = (array) ( $post['unit_cost'] ?? array() );

		$items = array();
		foreach ( $product_ids as $index => $pid ) {
			$p_id = absint( $pid );
			$qty  = isset( $quantities[ $index ] ) ? (float) bap_normalize_digits( (string) $quantities[ $index ] ) : 0;
			$cost = isset( $unit_costs[ $index ] ) ? (float) bap_normalize_digits( (string) $unit_costs[ $index ] ) : 0;

			if ( $p_id > 0 && $qty > 0 ) {
				$items[] = array(
					'product_id'   => $p_id,
					'variation_id' => 0,
					'quantity'     => $qty,
					'unit_cost'    => $cost,
				);
			}
		}

		if ( empty( $items ) ) {
			bap_redirect_detail( $back, 'error_validation', 'حداقل یک ردیف کالا با تعداد مشخص الزامی است.' );
		}

		$po_id = BAP_Suppliers::create_purchase_order(
			array(
				'supplier_id' => $supplier_id,
				'invoice_ref' => $invoice_ref,
				'notes'       => $notes,
				'items'       => $items,
			)
		);

		if ( ! $po_id ) {
			bap_redirect_detail( $back, 'error_validation', 'ثبت فاکتور خرید انجام نشد.' );
		}

		bap_redirect_detail( $back, 'saved', 'فاکتور خرید ثبت شد و موجودی انبار به‌روزرسانی گردید.' );
	}
}

BAP_Module_Suppliers::register();
