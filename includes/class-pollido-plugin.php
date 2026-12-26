<?php
/**
 * Main Pollido plugin controller.
 *
 * @package Pollido
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Loads the plugin and coordinates frontend/admin integrations.
 */
class Pollido_Plugin {

	const OPTION_NAME    = 'pollido_settings';
	const TOKEN_OPTION   = 'pollido_site_token';
	const TEST_OPTION    = 'pollido_last_test';
	const REST_NAMESPACE = 'pollido/v1';

	/**
	 * Singleton instance.
	 *
	 * @var Pollido_Plugin|null
	 */
	private static $instance = null;

	/**
	 * REST controller.
	 *
	 * @var Pollido_REST|null
	 */
	private $rest = null;

	/**
	 * Admin controller.
	 *
	 * @var Pollido_Admin|null
	 */
	private $admin = null;

	/**
	 * Standard events controller.
	 *
	 * @var Pollido_Standard_Events|null
	 */
	private $events = null;

	/**
	 * Whether a purchase event was already queued for this request.
	 *
	 * @var bool
	 */
	private $purchase_queued = false;

	/**
	 * Returns the singleton instance.
	 *
	 * @return Pollido_Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Registers WordPress hooks.
	 *
	 * @return void
	 */
	public function init() {
		$this->rest = new Pollido_REST( $this );

		add_action( 'init', array( $this, 'load_textdomain' ) );
		add_action( 'change_locale', array( $this, 'reload_textdomain' ) );
		add_action( 'admin_init', array( $this, 'add_privacy_policy_content' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_frontend_assets' ) );
		add_action( 'rest_api_init', array( $this, 'register_rest_routes' ) );
		add_filter( 'rest_authentication_errors', array( $this->rest, 'filter_rest_authentication_errors' ), 101 );
		add_shortcode( 'pollido_button', array( $this, 'render_shortcode' ) );
		add_filter(
			'plugin_action_links_' . plugin_basename( POLLIDO_WP_FILE ),
			array( $this, 'add_plugin_action_links' )
		);
		add_action( 'woocommerce_thankyou', array( $this, 'render_woocommerce_purchase' ), 10, 1 );
		add_action( 'wp_enqueue_scripts', array( $this, 'maybe_render_order_received_purchase' ), 99 );

		$this->events = new Pollido_Standard_Events( $this );
		$this->events->init();

		if ( is_admin() ) {
			$this->admin = new Pollido_Admin( $this );
		}
	}

	/**
	 * Loads bundled translations for distributions outside WordPress.org.
	 *
	 * @return void
	 */
	public function load_textdomain() {
		load_plugin_textdomain(
			'pollido',
			false,
			dirname( plugin_basename( POLLIDO_WP_FILE ) ) . '/languages'
		);
	}

	/**
	 * Adds a suggested privacy policy section to the WordPress privacy policy editor.
	 *
	 * @return void
	 */
	public function add_privacy_policy_content() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}

		$content = '<p>' . sprintf(
			/* translators: %s: Pollido API base URL. */
			esc_html__( 'Pollido connects to the Pollido API at %s to evaluate popup campaigns and to report page views, campaign impressions, clicks, closes, custom events and WooCommerce purchases. These requests are only made after a Pollido API key is saved under Pollido > Settings.', 'pollido' ),
			'https://api.pollido.com'
		) . '</p>';
		$content .= '<p>' . esc_html__( 'Requests may include the anonymous visitor identifier (a signed, HttpOnly pollido_anonymous_id cookie valid for one year), the page URL and path, page language, session state, campaign and experience IDs, event names and properties, order IDs, and for logged-in users a pseudonymous identifier (wp_<id> by default). Email addresses, names and phone numbers are not sent.', 'pollido' ) . '</p>';
		$content .= '<p>' . esc_html__( 'The plugin also stores the visitor identifier and snooze preferences in the browser\'s localStorage, and short-lived, hashed rate-limit and replay records in the wp_pollido_guards table in the WordPress database. When the plugin is uninstalled, the settings, table and cookie are deleted.', 'pollido' ) . '</p>';
		$content .= '<p>' . sprintf(
			/* translators: %s: Pollido privacy policy URL. */
			esc_html__( 'Site owners are responsible for providing an appropriate privacy notice and obtaining any required consent before data is sent to Pollido. For details, see the Pollido privacy policy: %s', 'pollido' ),
			'https://pollido.com/gizlilik-politikasi'
		) . '</p>';

		wp_add_privacy_policy_content(
			esc_html__( 'Pollido', 'pollido' ),
			wp_kses_post( $content )
		);
	}

	/**
	 * Reloads the translations when the locale changes mid-request.
	 *
	 * @return void
	 */
	public function reload_textdomain() {
		global $l10n, $l10n_unloaded;

		unset( $l10n['pollido'], $l10n_unloaded['pollido'] );

		$this->load_textdomain();
	}

	/**
	 * Creates the default options on activation.
	 *
	 * @param bool $network_wide Whether the plugin is network activated.
	 * @return void
	 */
	public static function activate( $network_wide = false ) {
		if ( $network_wide && is_multisite() ) {
			$sites = get_sites(
				array(
					'fields' => 'ids',
					'number' => 0,
				)
			);

			foreach ( $sites as $site_id ) {
				switch_to_blog( (int) $site_id );
				self::activate_current_site();
				restore_current_blog();
			}

			return;
		}

		self::activate_current_site();
	}

	/**
	 * Creates options for the current site.
	 *
	 * @return void
	 */
	private static function activate_current_site() {
		$defaults = self::default_settings();

		Pollido_Storage::install();

		if ( false === get_option( self::OPTION_NAME, false ) ) {
			add_option( self::OPTION_NAME, $defaults );
		}

		if ( false === get_option( self::TOKEN_OPTION, false ) ) {
			add_option( self::TOKEN_OPTION, wp_generate_password( 40, false, false ), '', 'no' );
		}
	}

	/**
	 * Default plugin settings.
	 *
	 * @return array<string, mixed>
	 */
	public static function default_settings() {
		return array(
			'enabled'              => 1,
			'auto_display'         => 1,
			'audience'             => 'all',
			'api_base_url'         => 'https://api.pollido.com',
			'api_key'              => '',
			'dashboard_url'        => 'https://pollido.com/app/dashboard',
			'delay_ms'             => 1200,
			'snooze_hours'         => 24,
			'excluded_paths'       => '',
			'trusted_proxy_cidrs'  => '',
			'open_in_new_tab'      => 1,
			'auto_track'           => 0,
			'track_page_views'     => 1,
			'woocommerce_tracking' => 1,
			'standard_events'      => 1,
			'debug'                => 0,
		);
	}

	/**
	 * Returns merged plugin settings.
	 *
	 * @return array<string, mixed>
	 */
	public function get_settings() {
		$saved = get_option( self::OPTION_NAME, array() );

		if ( ! is_array( $saved ) ) {
			$saved = array();
		}

		/**
		 * Filters the effective Pollido settings.
		 *
		 * @param array<string, mixed> $settings Merged settings.
		 */
		return apply_filters( 'pollido_wp_settings', array_merge( self::default_settings(), $saved ) );
	}

	/**
	 * Returns the effective Pollido API base URL.
	 *
	 * @return string
	 */
	public function get_api_base_url() {
		$settings = $this->get_settings();
		$base_url = untrailingslashit( (string) $settings['api_base_url'] );

		/**
		 * Filters the Pollido API base URL used by the WordPress proxy.
		 *
		 * @param string $base_url API base URL.
		 */
		return untrailingslashit( (string) apply_filters( 'pollido_wp_api_base_url', $base_url ) );
	}

	/**
	 * Validates an API base URL for both admin and runtime requests.
	 *
	 * Plain HTTP is accepted only for local development while WP_DEBUG is on.
	 *
	 * @param string $url Candidate URL.
	 * @return bool
	 */
	public function is_valid_api_base_url( $url ) {
		if ( ! is_string( $url ) || '' === $url ) {
			return false;
		}

		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			return false;
		}

		if ( ! empty( $parts['query'] ) || ! empty( $parts['fragment'] ) || ! empty( $parts['user'] ) || ! empty( $parts['pass'] ) ) {
			return false;
		}

		$scheme   = strtolower( $parts['scheme'] );
		$host     = strtolower( $parts['host'] );
		$is_local = in_array( $host, array( 'localhost', '127.0.0.1', '::1', '[::1]' ), true );
		$debug    = defined( 'WP_DEBUG' ) && WP_DEBUG;

		if ( 'https' !== $scheme && ! ( 'http' === $scheme && $is_local && $debug ) ) {
			return false;
		}

		if ( $is_local && $debug ) {
			return true;
		}

		return (bool) wp_http_validate_url( $url );
	}

	/**
	 * Creates a signed assertion for the page currently being rendered.
	 *
	 * Unlike the short-lived evaluation context, this assertion does not expire.
	 * It only binds a request to a server-rendered path and cannot authorize an
	 * excluded path.
	 *
	 * @param string $path  Page path.
	 * @param string $title Page title.
	 * @return string
	 */
	public function create_page_assertion( $path, $title = '' ) {
		$path = $this->normalize_context_path( $path );

		return Pollido_Security::create_token(
			array(
				'v'         => 1,
				'scope'     => 'page-assertion',
				'path'      => $path,
				'title'     => substr( sanitize_text_field( (string) $title ), 0, 255 ),
				'siteId'    => get_current_blog_id(),
				'networkId' => $this->get_network_id(),
			)
		);
	}

	/**
	 * Creates a signed, page-specific evaluation context.
	 *
	 * @param string $path         Page path.
	 * @param string $title        Page title.
	 * @param string $anonymous_id Stable anonymous visitor ID.
	 * @param string $query        Optional page query string.
	 * @param string $user_id      Optional externally identified user ID.
	 * @return array<string, mixed>
	 */
	public function create_page_context( $path, $title, $anonymous_id, $query = '', $user_id = '' ) {
		$settings  = $this->get_settings();
		$audience  = isset( $settings['audience'] ) ? $settings['audience'] : 'all';
		$logged_in = is_user_logged_in();
		$path      = $this->normalize_context_path( $path );
		$eligible  = $this->is_context_eligible( $path );
		$user_id   = $this->sanitize_user_id( $user_id );

		if ( $logged_in ) {
			// Server-preferred identity for logged-in users: a browser-sent
			// userId is only honoured for anonymous visitors so that events are
			// never attributed to an identity the server did not compute.
			$user_id = $this->get_pollido_user_id();
		}

		$payload = array(
			'v'           => 1,
			'scope'       => 'page-context',
			'url'         => $this->build_page_url( $path, $query ),
			'path'        => $path,
			'title'       => substr( sanitize_text_field( (string) $title ), 0, 255 ),
			'audience'    => $audience,
			'loginState'  => $logged_in ? 1 : 0,
			'eligible'    => $eligible,
			'anonymousId' => (string) $anonymous_id,
			'userId'      => $user_id,
			'siteId'      => get_current_blog_id(),
			'networkId'   => $this->get_network_id(),
			'exp'         => time() + 15 * MINUTE_IN_SECONDS,
			'nonce'       => wp_generate_uuid4(),
		);

		return array(
			'token'    => Pollido_Security::create_token( $payload ),
			'eligible' => $eligible,
		);
	}

	/**
	 * Checks the configured audience scope.
	 *
	 * @param string $audience   Audience mode.
	 * @param bool   $logged_in  Whether the visitor is authenticated.
	 * @return bool
	 */
	private function is_audience_allowed( $audience, $logged_in ) {
		if ( 'logged_in' === $audience ) {
			return (bool) $logged_in;
		}

		if ( 'logged_out' === $audience ) {
			return ! $logged_in;
		}

		return true;
	}

	/**
	 * Normalizes a client-supplied page path.
	 *
	 * @param string $path Raw path.
	 * @return string
	 */
	public function normalize_context_path( $path ) {
		$path = (string) $path;
		$path = preg_replace( '/[\x00-\x1F\x7F]/u', '', $path );

		if (
			! is_string( $path ) ||
			'' === $path ||
			'/' !== substr( $path, 0, 1 ) ||
			false !== strpos( $path, '?' ) ||
			false !== strpos( $path, '#' ) ||
			false !== strpos( $path, '\\' )
		) {
			return '/';
		}

		return substr( $path, 0, 2048 );
	}

	/**
	 * Builds a page URL on the site's own origin.
	 *
	 * @param string $path  Page path.
	 * @param string $query Optional query string.
	 * @return string
	 */
	private function build_page_url( $path, $query = '' ) {
		$home_url = set_url_scheme( home_url( '/' ) );
		$parts    = wp_parse_url( $home_url );

		if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
			return home_url( '/' );
		}

		$origin = ( ! empty( $parts['scheme'] ) ? $parts['scheme'] : 'https' ) . '://' . $parts['host'];
		if ( ! empty( $parts['port'] ) ) {
			$origin .= ':' . $parts['port'];
		}

		$url   = $origin . $this->normalize_context_path( $path );
		$query = is_string( $query ) ? substr( $query, 0, 2048 ) : '';
		$query = preg_replace( '/[\x00-\x1F\x7F]/u', '', $query );

		if ( is_string( $query ) && '' !== $query ) {
			$url .= '?' . $query;
		}

		return esc_url_raw( $url );
	}

	/**
	 * Sanitizes an analytics user identifier.
	 *
	 * Personal data such as e-mail addresses must never be sent here.
	 *
	 * @param mixed $value Raw user identifier.
	 * @return string
	 */
	public function sanitize_user_id( $value ) {
		if ( ! is_string( $value ) && ! is_int( $value ) && ! is_float( $value ) ) {
			return '';
		}

		$value = preg_replace( '/[\x00-\x1F\x7F]/u', '', (string) $value );

		return is_string( $value ) ? substr( trim( $value ), 0, 128 ) : '';
	}

	/**
	 * Returns the Pollido user identifier for the current WordPress user.
	 *
	 * Uses a non-personal pseudonym (wp_<id>) by default. Sites that have their
	 * own customer identifiers can override it with the pollido_wp_user_id filter.
	 *
	 * @return string
	 */
	public function get_pollido_user_id() {
		$user_id    = get_current_user_id();
		$pollido_id = $user_id > 0 ? 'wp_' . $user_id : '';

		/**
		 * Filters the Pollido user identifier sent for a WordPress user.
		 *
		 * @param string $pollido_id Pseudonymous identifier.
		 * @param int    $user_id    WordPress user ID.
		 */
		$pollido_id = apply_filters( 'pollido_wp_user_id', $pollido_id, $user_id );

		return $this->sanitize_user_id( $pollido_id );
	}

	/**
	 * Returns the site-specific public request token.
	 *
	 * The token is not an authentication secret. It prevents unrelated sites
	 * from casually calling the site's public WordPress proxy endpoints.
	 *
	 * @return string
	 */
	public function get_site_token() {
		$token = get_option( self::TOKEN_OPTION, '' );

		if ( ! is_string( $token ) || '' === $token ) {
			$candidate = wp_generate_password( 40, false, false );
			add_option( self::TOKEN_OPTION, $candidate, '', 'no' );
			$token = get_option( self::TOKEN_OPTION, '' );
		}

		return is_string( $token ) ? $token : '';
	}

	/**
	 * Returns the current multisite network ID.
	 *
	 * @return int
	 */
	public function get_network_id() {
		return function_exists( 'get_current_network_id' ) ? (int) get_current_network_id() : 0;
	}

	/**
	 * Whether the plugin has enough configuration to call Pollido.
	 *
	 * @return bool
	 */
	public function is_configured() {
		$settings = $this->get_settings();

		return ! empty( $settings['enabled'] ) && ! empty( $settings['api_key'] );
	}

	/**
	 * Whether automatic campaign evaluation is allowed for this request.
	 *
	 * @return bool
	 */
	public function can_auto_display() {
		$settings = $this->get_settings();

		return ! empty( $settings['enabled'] ) && ! empty( $settings['auto_display'] );
	}

	/**
	 * Whether the current visitor and page are eligible for evaluation.
	 *
	 * @param string $path Page path.
	 * @return bool
	 */
	public function is_context_eligible( $path ) {
		$settings     = $this->get_settings();
		$audience     = isset( $settings['audience'] ) ? $settings['audience'] : 'all';
		$is_logged_in = is_user_logged_in();

		return $this->is_audience_allowed( $audience, $is_logged_in ) && ! $this->is_path_excluded( $path, $settings );
	}

	/**
	 * Whether the current visitor and page are eligible for evaluation.
	 *
	 * @return bool
	 */
	public function is_current_context_eligible() {
		return $this->is_context_eligible( $this->get_current_request_path() );
	}

	/**
	 * Determines whether the current request path matches an exclusion.
	 *
	 * @param array<string, mixed>|null $settings Optional settings.
	 * @return bool
	 */
	public function is_current_path_excluded( $settings = null ) {
		return $this->is_path_excluded( $this->get_current_request_path(), $settings );
	}

	/**
	 * Determines whether a page path matches an exclusion.
	 *
	 * @param string                    $path     Page path.
	 * @param array<string, mixed>|null $settings Optional settings.
	 * @return bool
	 */
	public function is_path_excluded( $path, $settings = null ) {
		$settings = null === $settings ? $this->get_settings() : $settings;
		$patterns = $this->excluded_path_patterns( $settings );

		if ( empty( $patterns ) ) {
			return false;
		}

		$path = $this->normalize_context_path( $path );

		foreach ( $patterns as $pattern ) {
			if ( $this->path_matches_pattern( $path, $pattern ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Extracts normalized exclusion patterns from settings.
	 *
	 * @param array<string, mixed> $settings Plugin settings.
	 * @return array<int, string>
	 */
	private function excluded_path_patterns( $settings ) {
		$raw   = isset( $settings['excluded_paths'] ) ? (string) $settings['excluded_paths'] : '';
		$raw   = str_replace( array( "\r\n", "\r" ), "\n", $raw );
		$items = array_filter( array_map( 'trim', explode( "\n", $raw ) ) );

		return array_slice( array_values( $items ), 0, 50 );
	}

	/**
	 * Matches a URL path against a wildcard path pattern.
	 *
	 * @param string $path    Request path.
	 * @param string $pattern Wildcard pattern.
	 * @return bool
	 */
	private function path_matches_pattern( $path, $pattern ) {
		$quoted = preg_quote( $pattern, '~' );
		$quoted = str_replace( array( '\*', '\?' ), array( '.*', '[^/]' ), $quoted );

		return 1 === preg_match( '~^' . $quoted . '$~i', $path );
	}

	/**
	 * Returns the path of the page currently being rendered.
	 *
	 * @return string
	 */
	private function get_current_request_path() {
		$request_uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';
		$path        = wp_parse_url( $request_uri, PHP_URL_PATH );
		$path        = is_string( $path ) && '' !== $path ? $path : '/';

		return $this->normalize_context_path( $path );
	}

	/**
	 * Returns the public URL of an asset, preferring a minified build.
	 *
	 * The minified file is used when SCRIPT_DEBUG is not enabled and the
	 * corresponding ".min" file exists next to the original asset.
	 *
	 * @param string $relative Path relative to the assets directory.
	 * @return string
	 */
	private function asset_url( $relative ) {
		$relative = ltrim( (string) $relative, '/' );

		if ( ! ( defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG ) ) {
			$minified = preg_replace( '/\.(js|css)$/', '.min.$1', $relative );

			if ( $minified !== $relative && file_exists( POLLIDO_WP_DIR . 'assets/' . $minified ) ) {
				$relative = $minified;
			}
		}

		return POLLIDO_WP_URL . 'assets/' . $relative;
	}

	/**
	 * Enqueues the public runtime.
	 *
	 * @return void
	 */
	public function enqueue_frontend_assets() {
		if ( is_admin() || wp_doing_ajax() || wp_doing_cron() || is_feed() ) {
			return;
		}

		if ( ! $this->is_configured() ) {
			return;
		}

		$settings = $this->get_settings();

		wp_enqueue_style(
			'pollido-wordpress',
			$this->asset_url( 'css/pollido.css' ),
			array(),
			POLLIDO_WP_VERSION
		);

		wp_enqueue_script(
			'pollido-wordpress',
			$this->asset_url( 'js/pollido.js' ),
			array(),
			POLLIDO_WP_VERSION,
			true
		);

		wp_localize_script(
			'pollido-wordpress',
			'PollidoWP',
			array(
				'restUrl'        => esc_url_raw( rest_url( self::REST_NAMESPACE . '/' ) ),
				'token'          => $this->get_site_token(),
				'pageToken'      => $this->create_page_assertion( $this->get_current_request_path(), wp_get_document_title() ),
				'frameScriptUrl' => esc_url_raw( $this->asset_url( 'js/pollido-frame.js' ) . '?ver=' . POLLIDO_WP_VERSION ),
				'delayMs'        => isset( $settings['delay_ms'] ) ? absint( $settings['delay_ms'] ) : 1200,
				'snoozeHours'    => isset( $settings['snooze_hours'] ) ? absint( $settings['snooze_hours'] ) : 24,
				'autoEvaluate'   => $this->can_auto_display(),
				'trackPageViews' => ! empty( $settings['track_page_views'] ),
				'autoTrack'      => ! empty( $settings['auto_track'] ),
				'userId'         => $this->get_pollido_user_id(),
				'openInNewTab'   => ! empty( $settings['open_in_new_tab'] ),
				'debug'          => ! empty( $settings['debug'] ),
			)
		);

		wp_add_inline_script(
			'pollido-wordpress',
			'window.Pollido=window.Pollido||{_q:[]};window.Pollido._q=window.Pollido._q||[];'
			. '["init","identify","reset","track","page","purchase","close"].forEach(function(m){'
			. 'if(typeof window.Pollido[m]!=="function"){window.Pollido[m]=function(){window.Pollido._q.push([m,Array.prototype.slice.call(arguments)]);};}'
			. '});',
			'before'
		);
	}

	/**
	 * Reports a completed WooCommerce order to Pollido on the thank-you page.
	 *
	 * @param int $order_id WooCommerce order ID.
	 * @return void
	 */
	public function render_woocommerce_purchase( $order_id ) {
		if ( $this->purchase_queued ) {
			return;
		}

		if ( ! $this->is_configured() || ! function_exists( 'wc_get_order' ) ) {
			return;
		}

		$settings = $this->get_settings();
		if ( empty( $settings['woocommerce_tracking'] ) ) {
			return;
		}

		$order = wc_get_order( $order_id );
		if ( ! $order || ! is_object( $order ) ) {
			return;
		}

		$order_number = method_exists( $order, 'get_order_number' ) ? $order->get_order_number() : $order_id;
		$properties   = array(
			'orderId' => sanitize_text_field( (string) $order_number ),
		);

		if ( method_exists( $order, 'get_item_count' ) ) {
			$properties['itemCount'] = (int) $order->get_item_count();
		}

		if ( method_exists( $order, 'get_items' ) ) {
			foreach ( $order->get_items() as $item ) {
				if ( ! is_object( $item ) || ! method_exists( $item, 'get_product' ) ) {
					continue;
				}

				$product = $item->get_product();
				if ( ! $product || ! is_object( $product ) ) {
					continue;
				}

				$product_id = method_exists( $product, 'get_id' ) ? (int) $product->get_id() : 0;
				if ( $product_id > 0 ) {
					$terms = get_the_terms( $product_id, 'product_cat' );
					if ( is_array( $terms ) && ! empty( $terms ) && isset( $terms[0]->name ) ) {
						$properties['category'] = sanitize_text_field( (string) $terms[0]->name );
					}
				}

				if ( method_exists( $product, 'get_attribute' ) ) {
					$brand = $product->get_attribute( 'brand' );
					if ( is_string( $brand ) && '' !== trim( $brand ) ) {
						$properties['brand'] = sanitize_text_field( $brand );
					}
				}

				break;
			}
		}

		$this->purchase_queued = true;

		wp_add_inline_script(
			'pollido-wordpress',
			'window.Pollido&&typeof window.Pollido.purchase==="function"&&window.Pollido.purchase(' . wp_json_encode( $properties ) . ');',
			'after'
		);
	}

	/**
	 * Reports the purchase when the order confirmation page is rendered by the
	 * WooCommerce block checkout.
	 *
	 * The block-based order confirmation does not run the classic thank-you
	 * template, so the woocommerce_thankyou action never fires there. This
	 * fallback runs on the order-received endpoint and validates the order key
	 * before queueing the event; the flag keeps classic checkouts from sending
	 * the purchase twice.
	 *
	 * @return void
	 */
	public function maybe_render_order_received_purchase() {
		if ( $this->purchase_queued ) {
			return;
		}

		if ( ! function_exists( 'is_order_received_page' ) || ! is_order_received_page() ) {
			return;
		}

		$order_id = absint( get_query_var( 'order-received' ) );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only order key validation, no state is changed.
		$raw_key = isset( $_GET['key'] ) ? sanitize_text_field( wp_unslash( $_GET['key'] ) ) : '';

		if ( $order_id <= 0 || '' === $raw_key || ! function_exists( 'wc_get_order' ) ) {
			return;
		}

		$order = wc_get_order( $order_id );
		if ( ! $order || ! is_object( $order ) || ! method_exists( $order, 'get_order_key' ) ) {
			return;
		}

		if ( ! hash_equals( (string) $order->get_order_key(), (string) $raw_key ) ) {
			return;
		}

		$this->render_woocommerce_purchase( $order_id );
	}

	/**
	 * Registers the WordPress REST proxy routes.
	 *
	 * @return void
	 */
	public function register_rest_routes() {
		if ( null === $this->rest ) {
			$this->rest = new Pollido_REST( $this );
		}

		$this->rest->register_routes();
	}

	/**
	 * Renders a manual campaign trigger button.
	 *
	 * @param array<string, string>|string $atts Shortcode attributes.
	 * @return string
	 */
	public function render_shortcode( $atts ) {
		if ( ! $this->is_configured() || ! $this->is_current_context_eligible() ) {
			return '<!-- Pollido context is not available on this page. -->';
		}

		$atts = shortcode_atts(
			array(
				'text'  => __( 'Show campaign', 'pollido' ),
				'class' => '',
			),
			$atts,
			'pollido_button'
		);

		$classes = trim( 'pollido-trigger ' . sanitize_html_class( $atts['class'] ) );

		return sprintf(
			'<button type="button" class="%1$s" data-pollido-trigger="1">%2$s</button>',
			esc_attr( $classes ),
			esc_html( $atts['text'] )
		);
	}

	/**
	 * Adds a settings shortcut to the plugin list.
	 *
	 * @param array<int, string> $links Existing links.
	 * @return array<int, string>
	 */
	public function add_plugin_action_links( $links ) {
		$settings_url = admin_url( 'admin.php?page=pollido-settings' );
		$settings     = sprintf(
			'<a href="%s">%s</a>',
			esc_url( $settings_url ),
			esc_html__( 'Settings', 'pollido' )
		);

		array_unshift( $links, $settings );

		return $links;
	}
}
