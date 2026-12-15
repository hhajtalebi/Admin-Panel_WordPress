<?php
/**
 * REST API endpoints (namespace bap/v1).
 *
 * Used by the dashboard to refresh statistics without a page reload, and as a
 * programmatic read-only interface for the panel's data. Every route checks a
 * panel capability through BAP_Security::rest_permission().
 *
 * @package BagheriAdminPanel
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class BAP_Rest_Api
 */
class BAP_Rest_Api {

	/**
	 * Namespace.
	 */
	const NS = 'bap/v1';

	/**
	 * Singleton instance.
	 *
	 * @var BAP_Rest_Api|null
	 */
	protected static $instance = null;

	/**
	 * Singleton accessor.
	 *
	 * @return BAP_Rest_Api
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
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Register REST routes.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			self::NS,
			'/dashboard',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_dashboard' ),
				'permission_callback' => BAP_Security::rest_permission( 'bap_view_dashboard' ),
				'args'                => array(
					'range' => array(
						'type'              => 'string',
						'default'           => '7days',
						'sanitize_callback' => 'sanitize_key',
					),
					'from'  => array(
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'to'    => array(
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/search',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_search' ),
				'permission_callback' => BAP_Security::rest_permission( 'bap_access_panel' ),
				'args'                => array(
					'q' => array(
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);
	}

	/**
	 * Dashboard data for a range.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function get_dashboard( $request ) {
		if ( ! bap_wc_active() ) {
			return new WP_Error( 'bap_no_wc', 'ووکامرس فعال نیست.', array( 'status' => 503 ) );
		}
		$range = bap_resolve_range(
			$request->get_param( 'range' ),
			$request->get_param( 'from' ),
			$request->get_param( 'to' )
		);
		$data = BAP_Dashboard::dashboard_data( $range );

		// Shape a lightweight response for chart refresh.
		$response = array(
			'range' => array(
				'from'  => $range['from'],
				'to'    => $range['to'],
				'label' => $range['label'],
			),
			'kpis'  => array(
				'sales'          => $data['summary']['current']['total'],
				'sales_plain'    => bap_price_plain( $data['summary']['current']['total'] ),
				'orders'         => $data['summary']['current']['count'],
				'avg'            => $data['summary']['current']['avg'],
				'avg_plain'      => bap_price_plain( $data['summary']['current']['avg'] ),
				'delta'          => $data['summary']['delta'],
				'today_sales'    => $data['today_sales']['total'],
				'today_sales_plain' => bap_price_plain( $data['today_sales']['total'] ),
				'today_orders'   => (int) $data['today_orders'],
				'month_sales'    => $data['month_sales']['total'],
				'month_sales_plain' => bap_price_plain( $data['month_sales']['total'] ),
			),
			'series' => array(
				'labels' => array_map( 'bap_format_short_date', $data['series']['dates'] ),
				'totals' => $data['series']['totals'],
				'orders' => $data['series']['orders'],
			),
			'top_products' => array_map(
				static function ( $p ) {
					return array(
						'id'    => $p['id'],
						'name'  => $p['name'],
						'qty'   => $p['qty'],
						'total' => $p['total'],
						'total_plain' => bap_price_plain( $p['total'] ),
					);
				},
				$data['top_products']
			),
			'status_counts' => $data['status_counts'],
		);

		return rest_ensure_response( $response );
	}

	/**
	 * Global search via REST (mirror of the AJAX endpoint's core).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_search( $request ) {
		$q = bap_normalize_digits( trim( (string) $request->get_param( 'q' ) ) );
		if ( mb_strlen( $q ) < 2 ) {
			return new WP_Error( 'bap_search_short', 'عبارت جستجو باید حداقل ۲ حرف باشد.', array( 'status' => 400 ) );
		}

		$result = array(
			'products'  => array(),
			'orders'    => array(),
			'customers' => array(),
		);

		if ( bap_wc_active() && BAP_Capabilities::user_can( 'bap_manage_products' ) ) {
			$prods_by_id = array();
			$products = wc_get_products(
				array(
					'limit'  => 5,
					'status' => array( 'publish', 'draft', 'pending', 'private' ),
					's'      => $q,
					'return' => 'objects',
				)
			);
			foreach ( $products as $p ) {
				$prods_by_id[ $p->get_id() ] = $p;
			}
			$meta_p = wc_get_products(
				array(
					'limit'      => 5,
					'status'     => array( 'publish', 'draft', 'pending', 'private' ),
					'meta_query' => array(
						'relation' => 'OR',
						array( 'key' => '_bap_barcode', 'value' => $q, 'compare' => 'LIKE' ),
						array( 'key' => '_bap_brand', 'value' => $q, 'compare' => 'LIKE' ),
						array( 'key' => '_bap_model', 'value' => $q, 'compare' => 'LIKE' ),
					),
					'return'     => 'objects',
				)
			);
			foreach ( $meta_p as $p ) {
				$prods_by_id[ $p->get_id() ] = $p;
			}
			foreach ( array_slice( $prods_by_id, 0, 5 ) as $p ) {
				$result['products'][] = array(
					'id'      => $p->get_id(),
					'name'    => $p->get_name(),
					'sku'     => $p->get_sku(),
					'barcode' => (string) $p->get_meta( '_bap_barcode', true ),
					'brand'   => (string) $p->get_meta( '_bap_brand', true ),
					'price'   => $p->get_price(),
					'url'     => bap_url( 'product-edit', array( 'id' => $p->get_id() ) ),
				);
			}
		}

		if ( bap_wc_active() && BAP_Capabilities::user_can( 'bap_manage_orders' ) ) {
			$orders = wc_get_orders(
				array(
					'limit'  => 5,
					'type'   => 'shop_order',
					'status' => BAP_Dashboard::all_statuses(),
					's'      => $q,
					'return' => 'objects',
				)
			);
			foreach ( $orders as $o ) {
				$result['orders'][] = array(
					'id'      => $o->get_id(),
					'number'  => $o->get_order_number(),
					'status'  => $o->get_status(),
					'status_label' => bap_order_status_label( $o->get_status() ),
					'customer' => bap_order_customer_name( $o ),
					'total'   => $o->get_total(),
					'url'     => bap_url( 'order', array( 'id' => $o->get_id() ) ),
				);
			}
		}

		if ( BAP_Capabilities::user_can( 'bap_manage_customers' ) ) {
			$users = new WP_User_Query(
				array(
					'number'         => 5,
					'search'         => '*' . $q . '*',
					'search_columns' => array( 'user_login', 'user_email', 'display_name' ),
					'role__in'       => array( 'customer', 'subscriber' ),
				)
			);
			foreach ( $users->get_results() as $u ) {
				$result['customers'][] = array(
					'id'    => $u->ID,
					'name'  => $u->display_name,
					'email' => $u->user_email,
					'url'   => bap_url( 'customer', array( 'user' => $u->ID ) ),
				);
			}
		}

		return rest_ensure_response( $result );
	}
}
