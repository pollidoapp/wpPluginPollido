<?php
/**
 * Standard events that GA4 and Meta Pixel do not send.
 *
 * @package Pollido
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sends Pollido standard events from WordPress and WooCommerce actions.
 *
 * Actions that happen during AJAX, REST or login requests are queued in a
 * short-lived cookie and flushed on the next frontend page load, because those
 * requests do not render HTML the SDK could run on.
 */
class Pollido_Standard_Events {

	const COOKIE_NAME  = 'pollido_pending_events';
	const COOKIE_TTL   = 600;
	const MAX_QUEUE    = 10;
	const MAX_PROPS    = 30;
	const MAX_PROP_KEY = 40;
	const MAX_STR_LEN  = 500;

	/**
	 * Main plugin instance.
	 *
	 * @var Pollido_Plugin
	 */
	private $plugin;

	/**
	 * Stores the plugin instance.
	 *
	 * @param Pollido_Plugin $plugin Main plugin instance.
	 */
	public function __construct( Pollido_Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	/**
	 * Registers WordPress and WooCommerce hooks.
	 *
	 * @return void
	 */
	public function init() {
		add_action( 'woocommerce_applied_coupon', array( $this, 'on_coupon_applied' ), 20, 1 );
		add_action( 'woocommerce_add_to_cart', array( $this, 'on_add_to_cart' ), 20, 6 );
		add_action( 'woocommerce_cart_item_removed', array( $this, 'on_cart_item_removed' ), 20, 2 );
		add_action( 'wp_login', array( $this, 'on_login' ), 20, 2 );
		add_action( 'user_register', array( $this, 'on_register' ), 20, 1 );
		add_action( 'wp_enqueue_scripts', array( $this, 'flush_events' ), 99 );
	}

	/**
	 * Returns the standard events for the current automatic tracking mode.
	 *
	 * Events that autoTrack sources from GA4 or Meta Pixel are only sent when
	 * automatic tracking is off, so the same action is never reported twice
	 * with different timing. Coupon, login and sign-up events are never sent by
	 * GA4 or Meta Pixel on WordPress, so they are always included.
	 *
	 * @param bool $auto_track Whether GA4 / Meta Pixel automatic tracking is on.
	 * @return array<string>
	 */
	public static function events_for_mode( $auto_track ) {
		$events = array( 'Coupon Applied', 'Login', 'Sign Up' );

		if ( ! $auto_track ) {
			$events = array_merge(
				$events,
				array( 'Product Viewed', 'Add To Cart', 'Remove From Cart', 'Search', 'Category Viewed', 'Begin Checkout' )
			);
		}

		return $events;
	}

	/**
	 * Validates event properties against the Pollido SDK data limits.
	 *
	 * @param mixed $properties Raw properties.
	 * @return array<string, mixed>
	 */
	public static function sanitize_properties( $properties ) {
		if ( ! is_array( $properties ) ) {
			return array();
		}

		$clean = array();

		foreach ( $properties as $key => $value ) {
			if ( count( $clean ) >= self::MAX_PROPS ) {
				break;
			}

			if ( ! is_string( $key ) || ! preg_match( '/^[A-Za-z0-9_-]{1,' . self::MAX_PROP_KEY . '}$/', $key ) ) {
				continue;
			}

			if ( is_bool( $value ) || null === $value ) {
				$clean[ $key ] = $value;
				continue;
			}

			if ( is_int( $value ) ) {
				$clean[ $key ] = $value;
				continue;
			}

			if ( is_float( $value ) ) {
				$clean[ $key ] = is_finite( $value ) ? $value : 0;
				continue;
			}

			if ( ! is_string( $value ) ) {
				continue;
			}

			$stripped = preg_replace( '/[\x00-\x1F\x7F]/u', '', $value );
			$value    = is_string( $stripped ) ? $stripped : '';
			$value    = trim( $value );

			if ( '' === $value ) {
				continue;
			}

			if ( strlen( $value ) > self::MAX_STR_LEN ) {
				$value = substr( $value, 0, self::MAX_STR_LEN );
			}

			$clean[ $key ] = $value;
		}

		return $clean;
	}

	/**
	 * Validates a queued event name against the SDK rules.
	 *
	 * @param mixed $value Raw event name.
	 * @return string Safe event name or an empty string.
	 */
	public static function sanitize_event_name( $value ) {
		if ( ! is_string( $value ) ) {
			return '';
		}

		$value = trim( $value );

		if (
			'' === $value ||
			strlen( $value ) > 64 ||
			preg_match( '/[\x00-\x1F\x7F]/', $value ) ||
			( 0 === strpos( $value, '$' ) && '$purchase' !== $value )
		) {
			return '';
		}

		return $value;
	}

	/**
	 * Returns the events that are enabled for this request.
	 *
	 * @return array<string>
	 */
	private function enabled_events() {
		$settings = $this->plugin->get_settings();

		if ( empty( $settings['standard_events'] ) || ! $this->plugin->is_configured() ) {
			return array();
		}

		$auto_track = ! empty( $settings['auto_track'] );
		$events     = self::events_for_mode( $auto_track );

		/**
		 * Filters the standard events sent by the plugin.
		 *
		 * @param array<string> $events    Event names to send.
		 * @param bool          $auto_track Whether automatic tracking is on.
		 */
		return apply_filters( 'pollido_standard_events', $events, $auto_track );
	}

	/**
	 * Queues an event for the next frontend page load.
	 *
	 * @param string $name       Event name.
	 * @param mixed  $properties Event properties.
	 * @return void
	 */
	private function queue_event( $name, $properties ) {
		if ( ! in_array( $name, $this->enabled_events(), true ) ) {
			return;
		}

		// admin-ajax.php reports is_admin() === true, so only cron is skipped here.
		if ( function_exists( 'wp_doing_cron' ) && wp_doing_cron() ) {
			return;
		}

		$queue   = $this->read_queue();
		$queue[] = array(
			'name'       => self::sanitize_event_name( $name ),
			'properties' => self::sanitize_properties( $properties ),
		);

		$queue = array_slice( $queue, -1 * self::MAX_QUEUE );

		$this->write_queue( $queue );
	}

	/**
	 * Sends queued events and page-level events on frontend page loads.
	 *
	 * @return void
	 */
	public function flush_events() {
		$enabled = $this->enabled_events();

		if ( array() === $enabled ) {
			$this->clear_queue();
			return;
		}

		$this->render_page_events( $enabled );

		foreach ( $this->read_queue() as $queued ) {
			if ( in_array( $queued['name'], $enabled, true ) ) {
				$this->emit( $queued['name'], $queued['properties'] );
			}
		}

		$this->clear_queue();
	}

	/**
	 * Emits events that are known while the page renders.
	 *
	 * @param array<string> $enabled Enabled event names.
	 * @return void
	 */
	private function render_page_events( $enabled ) {
		if ( in_array( 'Product Viewed', $enabled, true ) && function_exists( 'is_product' ) && is_product() ) {
			$this->emit_product_viewed( (int) get_queried_object_id() );
		}

		if ( in_array( 'Search', $enabled, true ) && function_exists( 'is_search' ) && is_search() ) {
			$query = function_exists( 'get_search_query' ) ? (string) get_search_query( false ) : '';
			$found = isset( $GLOBALS['wp_query'] ) && is_object( $GLOBALS['wp_query'] )
				? (int) $GLOBALS['wp_query']->found_posts
				: 0;

			if ( '' !== $query ) {
				$this->emit(
					'Search',
					array(
						'query'       => $query,
						'resultCount' => $found,
					)
				);
			}
		}

		if ( in_array( 'Category Viewed', $enabled, true ) ) {
			$category = $this->current_category_name();

			if ( null !== $category ) {
				$this->emit( 'Category Viewed', array( 'category' => $category ) );
			}
		}

		if (
			in_array( 'Begin Checkout', $enabled, true ) &&
			function_exists( 'is_checkout' ) &&
			is_checkout() &&
			( ! function_exists( 'is_order_received_page' ) || ! is_order_received_page() )
		) {
			$cart  = function_exists( 'WC' ) ? WC() : null;
			$count = isset( $cart->cart ) && $cart->cart ? (int) $cart->cart->get_cart_contents_count() : 0;

			if ( $count > 0 ) {
				$this->emit( 'Begin Checkout', array( 'itemCount' => $count ) );
			}
		}
	}

	/**
	 * Returns the category name for the current archive view.
	 *
	 * @return string|null Category name or null when not on a listing view.
	 */
	private function current_category_name() {
		if ( function_exists( 'is_shop' ) && is_shop() ) {
			$shop_id = function_exists( 'wc_get_page_id' ) ? (int) wc_get_page_id( 'shop' ) : -1;
			$title   = $shop_id > 0 ? (string) get_the_title( $shop_id ) : '';

			return '' !== $title ? $title : 'Shop';
		}

		if ( function_exists( 'is_product_taxonomy' ) && is_product_taxonomy() ) {
			$term = get_queried_object();

			if ( $term && isset( $term->name ) ) {
				return sanitize_text_field( (string) $term->name );
			}
		}

		return null;
	}

	/**
	 * Emits Product Viewed for the current product page.
	 *
	 * @param int $product_id Product ID.
	 * @return void
	 */
	private function emit_product_viewed( $product_id ) {
		if ( $product_id <= 0 || ! function_exists( 'wc_get_product' ) ) {
			return;
		}

		$product = wc_get_product( $product_id );

		if ( ! $product || is_wp_error( $product ) ) {
			return;
		}

		$this->emit( 'Product Viewed', $this->product_properties( $product ) );
	}

	/**
	 * Builds the standard product properties for an event.
	 *
	 * @param WC_Product $product Product object.
	 * @return array<string, mixed>
	 */
	private function product_properties( $product ) {
		$properties = array(
			'productId'   => (string) $product->get_id(),
			'productName' => sanitize_text_field( (string) $product->get_name() ),
		);

		$price = $product->get_price();

		if ( null !== $price && '' !== $price ) {
			$properties['price'] = (float) $price;
		}

		if ( method_exists( $product, 'get_attribute' ) ) {
			$brand = $product->get_attribute( 'brand' );

			if ( is_string( $brand ) && '' !== trim( $brand ) ) {
				$properties['brand'] = sanitize_text_field( $brand );
			}
		}

		$category_id = method_exists( $product, 'get_parent_id' ) && $product->get_parent_id()
			? (int) $product->get_parent_id()
			: (int) $product->get_id();
		$category    = $this->product_category( $category_id );

		if ( '' !== $category ) {
			$properties['category'] = $category;
		}

		return $properties;
	}

	/**
	 * Returns the deepest product category name.
	 *
	 * @param int $product_id Product ID.
	 * @return string Category name or an empty string.
	 */
	private function product_category( $product_id ) {
		if ( ! function_exists( 'get_the_terms' ) ) {
			return '';
		}

		$terms = get_the_terms( (int) $product_id, 'product_cat' );

		if ( ! is_array( $terms ) || array() === $terms ) {
			return '';
		}

		$best       = null;
		$best_depth = -1;

		foreach ( $terms as $term ) {
			if ( ! is_object( $term ) || ! isset( $term->term_id, $term->name ) ) {
				continue;
			}

			$depth = function_exists( 'get_ancestors' )
				? count( get_ancestors( (int) $term->term_id, 'product_cat', 'taxonomy' ) )
				: 0;

			if ( $depth > $best_depth ) {
				$best       = $term;
				$best_depth = $depth;
			}
		}

		return $best ? sanitize_text_field( (string) $best->name ) : '';
	}

	/**
	 * Sends an event through the SDK queue.
	 *
	 * @param string $name       Event name.
	 * @param mixed  $properties Event properties.
	 * @return void
	 */
	private function emit( $name, $properties ) {
		if ( ! wp_script_is( 'pollido-wordpress', 'enqueued' ) ) {
			return;
		}

		$name       = self::sanitize_event_name( $name );
		$properties = self::sanitize_properties( $properties );

		if ( '' === $name ) {
			return;
		}

		wp_add_inline_script(
			'pollido-wordpress',
			'window.Pollido&&typeof window.Pollido.track==="function"&&window.Pollido.track('
				. wp_json_encode( $name ) . ',' . wp_json_encode( $properties ) . ');',
			'after'
		);
	}

	/**
	 * Reads the pending event queue from the request cookie.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function read_queue() {
		if ( empty( $_COOKIE[ self::COOKIE_NAME ] ) || ! is_string( $_COOKIE[ self::COOKIE_NAME ] ) ) {
			return array();
		}

		// The cookie value is JSON decoded, then every entry is validated by
		// sanitize_event_name() and sanitize_properties() below.
		$raw = json_decode(
			wp_unslash( $_COOKIE[ self::COOKIE_NAME ] ), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			true
		);

		if ( ! is_array( $raw ) ) {
			return array();
		}

		$queue = array();

		foreach ( $raw as $entry ) {
			if ( ! is_array( $entry ) || ! isset( $entry['name'] ) ) {
				continue;
			}

			$name = self::sanitize_event_name( $entry['name'] );

			if ( '' === $name ) {
				continue;
			}

			$queue[] = array(
				'name'       => $name,
				'properties' => self::sanitize_properties( isset( $entry['properties'] ) ? $entry['properties'] : array() ),
			);

			if ( count( $queue ) >= self::MAX_QUEUE ) {
				break;
			}
		}

		return $queue;
	}

	/**
	 * Stores the pending event queue in a short-lived cookie.
	 *
	 * @param array<int, array<string, mixed>> $queue Queued events.
	 * @return void
	 */
	private function write_queue( array $queue ) {
		if ( headers_sent() ) {
			return;
		}

		$value = wp_json_encode( $queue );

		if ( ! is_string( $value ) ) {
			return;
		}

		// Keep the request-time cookie value in sync so that events queued
		// later in the same request see the events added above.
		$_COOKIE[ self::COOKIE_NAME ] = $value;

		setcookie(
			self::COOKIE_NAME,
			$value,
			array(
				'expires'  => time() + self::COOKIE_TTL,
				'path'     => '/',
				'httponly' => true,
				'secure'   => is_ssl(),
				'samesite' => 'Lax',
			)
		);
	}

	/**
	 * Removes the pending event queue cookie.
	 *
	 * @return void
	 */
	private function clear_queue() {
		if ( empty( $_COOKIE[ self::COOKIE_NAME ] ) || headers_sent() ) {
			return;
		}

		setcookie(
			self::COOKIE_NAME,
			'',
			array(
				'expires'  => time() - HOUR_IN_SECONDS,
				'path'     => '/',
				'httponly' => true,
				'secure'   => is_ssl(),
				'samesite' => 'Lax',
			)
		);

		unset( $_COOKIE[ self::COOKIE_NAME ] );
	}

	/**
	 * Records a coupon application.
	 *
	 * @param string $code Coupon code.
	 * @return void
	 */
	public function on_coupon_applied( $code ) {
		$code = is_string( $code ) ? sanitize_text_field( $code ) : '';

		if ( '' === $code ) {
			return;
		}

		$this->queue_event( 'Coupon Applied', array( 'couponCode' => $code ) );
	}

	/**
	 * Records a product added to the cart.
	 *
	 * WooCommerce passes ($cart_item_key, $product_id, $quantity, $variation_id,
	 * $variation, $cart_item_data) — product id comes before quantity.
	 *
	 * @param string $cart_item_key  Cart item key.
	 * @param int    $product_id     Product ID.
	 * @param int    $quantity       Quantity added.
	 * @param int    $variation_id   Variation ID.
	 * @param mixed  $variation      Variation data.
	 * @param array  $cart_item_data Additional cart item data.
	 * @return void
	 */
	public function on_add_to_cart( $cart_item_key, $product_id, $quantity, $variation_id, $variation, $cart_item_data ) {
		unset( $cart_item_key, $variation, $cart_item_data );

		$target_id  = $variation_id ? (int) $variation_id : (int) $product_id;
		$properties = array(
			'productId' => (string) $target_id,
			'quantity'  => (int) $quantity,
		);

		$product = function_exists( 'wc_get_product' ) ? wc_get_product( $target_id ) : false;

		if ( $product && ! is_wp_error( $product ) ) {
			$properties = array_merge( $this->product_properties( $product ), $properties );
		}

		$this->queue_event( 'Add To Cart', $properties );
	}

	/**
	 * Records a product removed from the cart.
	 *
	 * WooCommerce passes the WC_Cart object here; the removed item is read from
	 * its removed_cart_contents bucket.
	 *
	 * @param string  $cart_item_key Cart item key.
	 * @param WC_Cart $cart          Cart object after removal.
	 * @return void
	 */
	public function on_cart_item_removed( $cart_item_key, $cart ) {
		if ( ! is_object( $cart ) || ! isset( $cart->removed_cart_contents[ $cart_item_key ] ) ) {
			return;
		}

		$cart_item = $cart->removed_cart_contents[ $cart_item_key ];

		if ( ! is_array( $cart_item ) ) {
			return;
		}

		$product_id   = isset( $cart_item['product_id'] ) ? (int) $cart_item['product_id'] : 0;
		$variation_id = isset( $cart_item['variation_id'] ) ? (int) $cart_item['variation_id'] : 0;
		$target_id    = $variation_id ? $variation_id : $product_id;

		if ( $target_id <= 0 ) {
			return;
		}

		$this->queue_event(
			'Remove From Cart',
			array(
				'productId' => (string) $target_id,
				'quantity'  => isset( $cart_item['quantity'] ) ? (int) $cart_item['quantity'] : 1,
			)
		);
	}

	/**
	 * Records a user sign-in. No personal data is sent.
	 *
	 * @param string  $user_login Username.
	 * @param WP_User $user      User object.
	 * @return void
	 */
	public function on_login( $user_login, $user ) {
		unset( $user_login, $user );

		$this->queue_event( 'Login', array( 'method' => 'wordpress' ) );
	}

	/**
	 * Records a user registration. No personal data is sent.
	 *
	 * @param int $user_id New user ID.
	 * @return void
	 */
	public function on_register( $user_id ) {
		unset( $user_id );

		$this->queue_event( 'Sign Up', array( 'method' => 'wordpress' ) );
	}
}
