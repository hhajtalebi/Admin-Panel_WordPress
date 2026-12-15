<?php
/**
 * Internal notifications: event listeners + stock alert evaluation.
 *
 * Notifications are generated from real store events:
 *  - new order placed
 *  - order status changed
 *  - failed payment
 *  - product out of stock / low stock (evaluated on stock changes and daily)
 *
 * @package BagheriAdminPanel
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class BAP_Notifications
 */
class BAP_Notifications {

	/**
	 * Singleton instance.
	 *
	 * @var BAP_Notifications|null
	 */
	protected static $instance = null;

	/**
	 * Singleton accessor.
	 *
	 * @return BAP_Notifications
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function init() {
		// Notification API endpoints are part of the AJAX controller.
	}

	/**
	 * Register WooCommerce event listeners that create notifications.
	 *
	 * Kept separate from init() so the loader can call it explicitly; listeners are
	 * lightweight (single inserts) and never load module templates.
	 *
	 * @return void
	 */
	public function register_events() {
		add_action( 'woocommerce_new_order', array( $this, 'on_new_order' ), 20, 1 );
		add_action( 'woocommerce_order_status_changed', array( $this, 'on_status_changed' ), 20, 4 );
		add_action( 'woocommerce_product_set_stock', array( $this, 'on_stock_change' ), 20, 1 );
		add_action( 'woocommerce_variation_set_stock', array( $this, 'on_stock_change' ), 20, 1 );
		add_action( 'woocommerce_product_set_stock_status', array( $this, 'on_stock_status_change' ), 20, 3 );
		add_action( 'woocommerce_variation_set_stock_status', array( $this, 'on_stock_status_change' ), 20, 3 );
	}

	/**
	 * New order notification.
	 *
	 * @param int $order_id Order ID.
	 * @return void
	 */
	public function on_new_order( $order_id ) {
		if ( 'yes' !== bap_get_option( 'notify_new_order', 'yes' ) ) {
			return;
		}
		$order = wc_get_order( $order_id );
		if ( ! $order || $order instanceof WC_Order_Refund ) {
			return;
		}
		// Skip auto-drafts and pending-checkout placeholders.
		if ( 'checkout-draft' === $order->get_status() ) {
			return;
		}
		if ( $order->get_meta( '_bap_notified_new' ) ) {
			return;
		}
		$order->update_meta_data( '_bap_notified_new', 1 );
		$order->save_meta_data();

		BAP_Database::add_notification(
			array(
				'type'        => 'new_order',
				'tone'        => 'info',
				'title'       => sprintf( 'سفارش جدید #%s', $order->get_order_number() ),
				'message'     => sprintf( '%s — %s', bap_order_customer_name( $order ), bap_price_plain( $order->get_total() ) ),
				'link'        => bap_url( 'order', array( 'id' => $order->get_id() ) ),
				'object_type' => 'order',
				'object_id'   => $order->get_id(),
				'dedupe_key'  => 'new_order_' . $order->get_id(),
			)
		);
	}

	/**
	 * Order status change notification.
	 *
	 * @param int    $order_id   Order ID.
	 * @param string $old_status Old status (no wc- prefix).
	 * @param string $new_status New status.
	 * @param WC_Order $order    Order.
	 * @return void
	 */
	public function on_status_changed( $order_id, $old_status, $new_status, $order ) {
		if ( $old_status === $new_status ) {
			return;
		}
		if ( ! $order instanceof WC_Order ) {
			$order = wc_get_order( $order_id );
		}
		if ( ! $order ) {
			return;
		}
		$tone = bap_order_status_tone( $new_status );

		// Failed payment needs special emphasis and can respect its own toggle.
		if ( 'failed' === $new_status && 'yes' !== bap_get_option( 'notify_failed_payment', 'yes' ) ) {
			return;
		}

		BAP_Database::add_notification(
			array(
				'type'        => 'failed' === $new_status ? 'payment_error' : ( 'completed' === $new_status || 'processing' === $new_status ? 'order_status' : 'order_status' ),
				'tone'        => $tone,
				'title'       => sprintf( 'وضعیت سفارش #%s: %s', $order->get_order_number(), bap_order_status_label( $new_status ) ),
				'message'     => sprintf( 'از «%s» به «%s» تغییر یافت — %s', bap_order_status_label( $old_status ), bap_order_status_label( $new_status ), bap_order_customer_name( $order ) ),
				'link'        => bap_url( 'order', array( 'id' => $order->get_id() ) ),
				'object_type' => 'order',
				'object_id'   => $order->get_id(),
				'dedupe_key'  => 'status_' . $order->get_id() . '_' . $new_status,
			)
		);
	}

	/**
	 * React to a product/variation stock quantity change.
	 *
	 * @param WC_Product $product Product object.
	 * @return void
	 */
	public function on_stock_change( $product ) {
		if ( ! $product instanceof WC_Product ) {
			return;
		}
		$this->evaluate_product_alert( $product, 'stock' );
	}

	/**
	 * React to a stock status change.
	 *
	 * @param int    $product_id Product ID.
	 * @param string $status     New status.
	 * @param mixed  $product    Product object (may be missing in some hooks).
	 * @return void
	 */
	public function on_stock_status_change( $product_id, $status, $product = null ) {
		if ( ! $product instanceof WC_Product ) {
			$product = wc_get_product( $product_id );
		}
		if ( $product ) {
			$this->evaluate_product_alert( $product, 'status' );
		}
	}

	/**
	 * Evaluate and create an alert for a single product based on its current stock state.
	 *
	 * @param WC_Product $product Product.
	 * @param string     $context Context (unused, for potential filtering).
	 * @return void
	 */
	public function evaluate_product_alert( $product, $context = '' ) {
		if ( 'yes' !== bap_get_option( 'notify_stock', 'yes' ) ) {
			return;
		}
		// Only alert on published products; skip variations if parent isn't published.
		$parent_for_status = $product->get_parent_id() ? wc_get_product( $product->get_parent_id() ) : $product;
		if ( ! $parent_for_status || 'publish' !== $parent_for_status->get_status() ) {
			return;
		}

		$state = bap_product_stock_state( $product );
		$pid   = $product->get_id();

		if ( 'outofstock' === $state['key'] ) {
			$stock_status = $product->get_stock_status();
			if ( 'outofstock' === $stock_status ) {
				BAP_Database::add_notification(
					array(
						'type'        => 'out_of_stock',
						'tone'        => 'danger',
						'title'       => sprintf( 'محصول ناموجود شد: %s', $product->get_name() ),
						'message'     => sprintf( 'شناسه %d%s', $pid, $product->get_sku() ? ' — SKU: ' . $product->get_sku() : '' ),
						'link'        => bap_url( 'inventory', array( 'filter' => 'outofstock' ) ),
						'object_type' => 'product',
						'object_id'   => $pid,
						'dedupe_key'  => 'out_of_stock_' . $pid,
					)
				);
			}
		} elseif ( 'lowstock' === $state['key'] ) {
			BAP_Database::add_notification(
				array(
					'type'        => 'low_stock',
					'tone'        => 'warning',
					'title'       => sprintf( 'موجودی کم: %s', $product->get_name() ),
					'message'     => sprintf( 'موجودی فعلی: %s عدد', bap_fa_digits( number_format_i18n( (float) $product->get_stock_quantity(), 0 ) ) ),
					'link'        => bap_url( 'inventory', array( 'filter' => 'lowstock' ) ),
					'object_type' => 'product',
					'object_id'   => $pid,
					'dedupe_key'  => 'low_stock_' . $pid,
				)
			);
		}
	}

	/**
	 * Evaluate alerts for all out-of-stock and low-stock products (daily cron).
	 *
	 * @return void
	 */
	public function evaluate_stock_alerts() {
		if ( ! bap_wc_active() ) {
			return;
		}
		if ( 'yes' !== bap_get_option( 'notify_stock', 'yes' ) ) {
			return;
		}
		$low_ids = BAP_Dashboard::low_stock_product_ids( 50 );
		foreach ( $low_ids as $id ) {
			$product = wc_get_product( $id );
			if ( $product ) {
				$this->evaluate_product_alert( $product, 'cron' );
			}
		}

		// Out of stock products (published, stock_status = outofstock).
		$out = wc_get_products(
			array(
				'limit'        => 50,
				'status'       => array( 'publish' ),
				'stock_status' => 'outofstock',
				'return'       => 'objects',
			)
		);
		foreach ( $out as $product ) {
			if ( $product instanceof WC_Product ) {
				$this->evaluate_product_alert( $product, 'cron' );
			}
		}
	}

	/**
	 * Format a notification row for JSON output.
	 *
	 * @param object $row DB row.
	 * @return array
	 */
	public static function format_row( $row ) {
		return array(
			'id'        => (int) $row->id,
			'type'      => $row->type,
			'tone'      => $row->tone,
			'title'     => $row->title,
			'message'   => $row->message,
			'link'      => $row->link,
			'is_read'   => (bool) $row->is_read,
			'time_ago'  => human_time_diff( strtotime( $row->created_gmt . ' UTC' ), time() ) . ' پیش',
			'date'      => bap_format_date( $row->created_gmt, true ),
		);
	}
}
