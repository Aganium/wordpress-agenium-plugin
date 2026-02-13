<?php
/**
 * WooCommerce Integration for Agenium.
 *
 * @package Agenium_Agent
 */

defined( 'ABSPATH' ) || exit;

class Agenium_Integration_WooCommerce extends Agenium_Integration_Base {

	protected string $slug = 'woocommerce';

	protected function init(): void {
		// Fire agent events on WooCommerce hooks.
		add_action( 'woocommerce_new_order', [ $this, 'on_new_order' ], 10, 2 );
		add_action( 'woocommerce_product_set_stock', [ $this, 'on_stock_change' ] );
		add_action( 'woocommerce_order_refunded', [ $this, 'on_refund' ], 10, 2 );
	}

	public function register_routes(): void {
		// Products.
		$this->register_route( 'products', [
			'methods'             => 'GET',
			'callback'            => [ $this, 'get_products' ],
			'permission_callback' => [ $this, 'permission_callback' ],
			'args'                => [
				'search'   => [ 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ],
				'category' => [ 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ],
				'min_price' => [ 'type' => 'number' ],
				'max_price' => [ 'type' => 'number' ],
				'per_page' => [ 'type' => 'integer', 'default' => 10 ],
				'page'     => [ 'type' => 'integer', 'default' => 1 ],
			],
		] );

		// Single product stock.
		$this->register_route( 'products/(?P<id>\d+)/stock', [
			'methods'             => 'GET',
			'callback'            => [ $this, 'get_stock' ],
			'permission_callback' => [ $this, 'permission_callback' ],
		] );

		// Orders.
		$this->register_route( 'orders', [
			'methods'             => 'GET',
			'callback'            => [ $this, 'get_orders' ],
			'permission_callback' => [ $this, 'permission_callback' ],
			'args'                => [
				'order_id' => [ 'type' => 'integer' ],
				'email'    => [ 'type' => 'string', 'sanitize_callback' => 'sanitize_email' ],
				'status'   => [ 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ],
				'per_page' => [ 'type' => 'integer', 'default' => 10 ],
			],
		] );

		// Create order.
		$this->register_route( 'orders', [
			'methods'             => 'POST',
			'callback'            => [ $this, 'create_order' ],
			'permission_callback' => [ $this, 'permission_callback' ],
		] );

		// Cart management.
		$this->register_route( 'cart', [
			'methods'             => 'POST',
			'callback'            => [ $this, 'manage_cart' ],
			'permission_callback' => [ $this, 'permission_callback' ],
			'args'                => [
				'action'     => [ 'required' => true, 'type' => 'string', 'enum' => [ 'add', 'remove', 'clear', 'coupon', 'get' ] ],
				'product_id' => [ 'type' => 'integer' ],
				'quantity'   => [ 'type' => 'integer', 'default' => 1 ],
				'coupon'     => [ 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ],
			],
		] );

		// Recommendations.
		$this->register_route( 'recommendations', [
			'methods'             => 'GET',
			'callback'            => [ $this, 'get_recommendations' ],
			'permission_callback' => [ $this, 'permission_callback' ],
			'args'                => [
				'customer_id' => [ 'type' => 'integer' ],
				'product_id'  => [ 'type' => 'integer' ],
				'limit'       => [ 'type' => 'integer', 'default' => 5 ],
			],
		] );
	}

	public function get_capabilities(): array {
		return [ 'woocommerce' ];
	}

	public function get_card_info(): array {
		return [
			'version'  => defined( 'WC_VERSION' ) ? WC_VERSION : 'unknown',
			'features' => [ 'products', 'orders', 'cart', 'payments', 'stock', 'recommendations', 'webhooks' ],
		];
	}

	public function get_endpoints(): array {
		return [
			'products'        => 'Browse and search products',
			'orders'          => 'Query and create orders',
			'cart'            => 'Cart management',
			'recommendations' => 'Product recommendations',
		];
	}

	// --- Callbacks ---

	public function get_products( WP_REST_Request $request ): WP_REST_Response {
		$args = [
			'status'   => 'publish',
			'limit'    => $request->get_param( 'per_page' ),
			'page'     => $request->get_param( 'page' ),
			'orderby'  => 'date',
			'order'    => 'DESC',
			'return'   => 'objects',
		];

		if ( $request->get_param( 'search' ) ) {
			$args['s'] = $request->get_param( 'search' );
		}

		if ( $request->get_param( 'category' ) ) {
			$args['category'] = [ $request->get_param( 'category' ) ];
		}

		if ( $request->get_param( 'min_price' ) !== null ) {
			$args['min_price'] = $request->get_param( 'min_price' );
		}

		if ( $request->get_param( 'max_price' ) !== null ) {
			$args['max_price'] = $request->get_param( 'max_price' );
		}

		$products = wc_get_products( $args );
		$result   = [];

		foreach ( $products as $product ) {
			$result[] = $this->format_product( $product );
		}

		return new WP_REST_Response( [ 'products' => $result ], 200 );
	}

	public function get_stock( WP_REST_Request $request ): WP_REST_Response {
		$product = wc_get_product( (int) $request->get_param( 'id' ) );

		if ( ! $product ) {
			return new WP_REST_Response( [ 'error' => 'Product not found.' ], 404 );
		}

		return new WP_REST_Response( [
			'product_id'      => $product->get_id(),
			'name'            => $product->get_name(),
			'manage_stock'    => $product->managing_stock(),
			'stock_quantity'  => $product->get_stock_quantity(),
			'stock_status'    => $product->get_stock_status(),
			'backorders'      => $product->get_backorders(),
		], 200 );
	}

	public function get_orders( WP_REST_Request $request ): WP_REST_Response {
		$args = [
			'limit'   => $request->get_param( 'per_page' ),
			'orderby' => 'date',
			'order'   => 'DESC',
			'return'  => 'objects',
		];

		if ( $request->get_param( 'order_id' ) ) {
			$order = wc_get_order( $request->get_param( 'order_id' ) );
			if ( ! $order ) {
				return new WP_REST_Response( [ 'error' => 'Order not found.' ], 404 );
			}
			return new WP_REST_Response( [ 'order' => $this->format_order( $order ) ], 200 );
		}

		if ( $request->get_param( 'email' ) ) {
			$args['billing_email'] = $request->get_param( 'email' );
		}

		if ( $request->get_param( 'status' ) ) {
			$args['status'] = $request->get_param( 'status' );
		}

		$orders = wc_get_orders( $args );
		$result = [];

		foreach ( $orders as $order ) {
			$result[] = $this->format_order( $order );
		}

		return new WP_REST_Response( [ 'orders' => $result ], 200 );
	}

	public function create_order( WP_REST_Request $request ): WP_REST_Response {
		$data = $request->get_json_params();

		try {
			$order = wc_create_order();

			// Add line items.
			if ( ! empty( $data['items'] ) && is_array( $data['items'] ) ) {
				foreach ( $data['items'] as $item ) {
					$product = wc_get_product( (int) ( $item['product_id'] ?? 0 ) );
					if ( $product ) {
						$order->add_product( $product, (int) ( $item['quantity'] ?? 1 ) );
					}
				}
			}

			// Set billing address.
			if ( ! empty( $data['billing'] ) ) {
				$order->set_address( $data['billing'], 'billing' );
			}

			// Set shipping address.
			if ( ! empty( $data['shipping'] ) ) {
				$order->set_address( $data['shipping'], 'shipping' );
			}

			// Set payment method.
			if ( ! empty( $data['payment_method'] ) ) {
				$order->set_payment_method( sanitize_text_field( $data['payment_method'] ) );
			}

			// Set status.
			$order->set_status( sanitize_text_field( $data['status'] ?? 'pending' ) );

			$order->calculate_totals();
			$order->save();

			return new WP_REST_Response( [
				'order_id' => $order->get_id(),
				'status'   => $order->get_status(),
				'total'    => $order->get_total(),
			], 201 );

		} catch ( \Exception $e ) {
			return new WP_REST_Response( [ 'error' => $e->getMessage() ], 400 );
		}
	}

	public function manage_cart( WP_REST_Request $request ): WP_REST_Response {
		// Ensure WC session/cart is available.
		if ( ! WC()->cart ) {
			return new WP_REST_Response( [ 'error' => 'Cart not available in this context.' ], 400 );
		}

		$action = $request->get_param( 'action' );

		switch ( $action ) {
			case 'add':
				$product_id = (int) $request->get_param( 'product_id' );
				$quantity   = (int) $request->get_param( 'quantity' );
				$result     = WC()->cart->add_to_cart( $product_id, $quantity );
				if ( ! $result ) {
					return new WP_REST_Response( [ 'error' => 'Could not add product to cart.' ], 400 );
				}
				break;

			case 'remove':
				$product_id = (int) $request->get_param( 'product_id' );
				$cart_id    = WC()->cart->generate_cart_id( $product_id );
				$cart_key   = WC()->cart->find_product_in_cart( $cart_id );
				if ( $cart_key ) {
					WC()->cart->remove_cart_item( $cart_key );
				}
				break;

			case 'clear':
				WC()->cart->empty_cart();
				break;

			case 'coupon':
				$coupon = $request->get_param( 'coupon' );
				if ( $coupon ) {
					$applied = WC()->cart->apply_coupon( $coupon );
					if ( ! $applied ) {
						return new WP_REST_Response( [ 'error' => 'Invalid coupon.' ], 400 );
					}
				}
				break;

			case 'get':
				break;

			default:
				return new WP_REST_Response( [ 'error' => 'Invalid cart action.' ], 400 );
		}

		WC()->cart->calculate_totals();

		return new WP_REST_Response( [
			'items'    => $this->format_cart_items(),
			'total'    => WC()->cart->get_total( 'edit' ),
			'subtotal' => WC()->cart->get_subtotal(),
			'coupons'  => WC()->cart->get_applied_coupons(),
		], 200 );
	}

	public function get_recommendations( WP_REST_Request $request ): WP_REST_Response {
		$limit      = $request->get_param( 'limit' );
		$product_id = $request->get_param( 'product_id' );
		$products   = [];

		if ( $product_id ) {
			// Related products.
			$related_ids = wc_get_related_products( $product_id, $limit );
			foreach ( $related_ids as $id ) {
				$p = wc_get_product( $id );
				if ( $p ) {
					$products[] = $this->format_product( $p );
				}
			}
		} elseif ( $request->get_param( 'customer_id' ) ) {
			// Based on purchase history - get top-selling products from same categories.
			$customer_id = $request->get_param( 'customer_id' );
			$orders      = wc_get_orders( [
				'customer_id' => $customer_id,
				'limit'       => 10,
				'status'      => 'completed',
			] );

			$cat_ids = [];
			foreach ( $orders as $order ) {
				foreach ( $order->get_items() as $item ) {
					$terms = get_the_terms( $item->get_product_id(), 'product_cat' );
					if ( $terms ) {
						foreach ( $terms as $term ) {
							$cat_ids[ $term->term_id ] = true;
						}
					}
				}
			}

			if ( ! empty( $cat_ids ) ) {
				$recommended = wc_get_products( [
					'category_id' => array_keys( $cat_ids ),
					'limit'       => $limit,
					'orderby'     => 'popularity',
					'status'      => 'publish',
				] );
				foreach ( $recommended as $p ) {
					$products[] = $this->format_product( $p );
				}
			}
		}

		return new WP_REST_Response( [ 'recommendations' => $products ], 200 );
	}

	// --- Event handlers ---

	public function on_new_order( int $order_id, $order = null ): void {
		if ( ! $order ) {
			$order = wc_get_order( $order_id );
		}
		if ( $order ) {
			$this->fire_agent_event( 'new_order', $this->format_order( $order ) );
		}
	}

	public function on_stock_change( $product ): void {
		if ( $product instanceof WC_Product ) {
			$this->fire_agent_event( 'stock_change', [
				'product_id'     => $product->get_id(),
				'name'           => $product->get_name(),
				'stock_quantity' => $product->get_stock_quantity(),
				'stock_status'   => $product->get_stock_status(),
			] );
		}
	}

	public function on_refund( int $order_id, int $refund_id ): void {
		$this->fire_agent_event( 'refund', [
			'order_id'  => $order_id,
			'refund_id' => $refund_id,
		] );
	}

	// --- Helpers ---

	private function format_product( WC_Product $product ): array {
		return [
			'id'             => $product->get_id(),
			'name'           => $product->get_name(),
			'slug'           => $product->get_slug(),
			'type'           => $product->get_type(),
			'status'         => $product->get_status(),
			'price'          => $product->get_price(),
			'regular_price'  => $product->get_regular_price(),
			'sale_price'     => $product->get_sale_price(),
			'sku'            => $product->get_sku(),
			'stock_status'   => $product->get_stock_status(),
			'stock_quantity' => $product->get_stock_quantity(),
			'categories'     => wp_get_post_terms( $product->get_id(), 'product_cat', [ 'fields' => 'names' ] ),
			'short_description' => $product->get_short_description(),
			'permalink'      => $product->get_permalink(),
			'image'          => wp_get_attachment_url( $product->get_image_id() ),
		];
	}

	private function format_order( WC_Order $order ): array {
		$items = [];
		foreach ( $order->get_items() as $item ) {
			$items[] = [
				'product_id' => $item->get_product_id(),
				'name'       => $item->get_name(),
				'quantity'   => $item->get_quantity(),
				'total'      => $item->get_total(),
			];
		}

		return [
			'id'            => $order->get_id(),
			'status'        => $order->get_status(),
			'total'         => $order->get_total(),
			'currency'      => $order->get_currency(),
			'date_created'  => $order->get_date_created()?->format( 'c' ),
			'billing_email' => $order->get_billing_email(),
			'items'         => $items,
			'payment_method' => $order->get_payment_method(),
		];
	}

	private function format_cart_items(): array {
		$items = [];
		foreach ( WC()->cart->get_cart() as $cart_item ) {
			$product = $cart_item['data'];
			$items[] = [
				'product_id' => $cart_item['product_id'],
				'name'       => $product->get_name(),
				'quantity'   => $cart_item['quantity'],
				'total'      => $cart_item['line_total'],
			];
		}
		return $items;
	}
}
