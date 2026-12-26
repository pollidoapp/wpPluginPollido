<?php
/**
 * Public WordPress REST proxy for Pollido.
 *
 * @package Pollido
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Proxies campaign evaluation and tracking without exposing the API key.
 */
class Pollido_REST {

	const ANONYMOUS_COOKIE     = 'pollido_anonymous_id';
	const MAX_CAMPAIGNS        = 20;
	const MAX_HTML_BYTES       = 262144;
	const MAX_TOTAL_HTML_BYTES = 262144;
	const MAX_RESPONSE_BYTES   = 524288;

	/**
	 * Main plugin controller.
	 *
	 * @var Pollido_Plugin
	 */
	private $plugin;

	/**
	 * Constructor.
	 *
	 * @param Pollido_Plugin $plugin Main plugin controller.
	 */
	public function __construct( $plugin ) {
		$this->plugin = $plugin;
	}

	/**
	 * Preserves cookie authentication for Pollido's public proxy routes.
	 *
	 * Pollido requests are issued from pages that may be served from a full-page
	 * cache and therefore cannot carry a page-specific wp_rest nonce. These
	 * routes enforce their own same-origin, site-token, size and rate checks, so
	 * a stale or user-specific nonce must not make cached pages unusable. When a
	 * valid logged-in auth cookie is present on a Pollido route, the invalid
	 * nonce failure is replaced by a successful authentication result.
	 *
	 * @param WP_Error|null|true $errors Existing authentication result.
	 * @return WP_Error|null|true
	 */
	public function filter_rest_authentication_errors( $errors ) {
		// Only override the specific stale-nonce failure; other errors stand.
		if ( is_wp_error( $errors ) && 'rest_cookie_invalid_nonce' !== $errors->get_error_code() ) {
			return $errors;
		}

		// Authentication already succeeded; nothing to override.
		if ( true === $errors ) {
			return $errors;
		}

		if ( empty( $GLOBALS['wp_rest_server'] ) || ! $this->is_pollido_rest_route() ) {
			return $errors;
		}

		$user_id = wp_validate_auth_cookie( '', 'logged_in' );
		if ( ! is_numeric( $user_id ) || (int) $user_id <= 0 ) {
			return $errors;
		}

		wp_set_current_user( (int) $user_id );

		return true;
	}

	/**
	 * Whether the current request targets the Pollido REST namespace.
	 *
	 * @return bool
	 */
	private function is_pollido_rest_route() {
		$route = '';

		if ( isset( $GLOBALS['wp'] ) && isset( $GLOBALS['wp']->query_vars['rest_route'] ) ) {
			$route = (string) $GLOBALS['wp']->query_vars['rest_route'];
		} elseif ( isset( $_GET['rest_route'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only route lookup.
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only route lookup, no state is changed.
			$route = sanitize_text_field( wp_unslash( $_GET['rest_route'] ) );
		} else {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only request path lookup.
			$request_uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
			$path        = wp_parse_url( $request_uri, PHP_URL_PATH );
			$prefix      = '/' . trim( rest_get_url_prefix(), '/' ) . '/';

			if ( is_string( $path ) && 0 === strpos( $path, $prefix ) ) {
				$route = substr( $path, strlen( $prefix ) );
			}
		}

		$route = trim( (string) $route, '/' );

		return 'pollido/v1' === $route || 0 === strpos( $route, 'pollido/v1/' );
	}

	/**
	 * Registers REST routes.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			Pollido_Plugin::REST_NAMESPACE,
			'/context',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'context' ),
				'permission_callback' => array( $this, 'check_request' ),
				'args'                => array(
					'pageToken' => array(
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => array( $this, 'sanitize_token_argument' ),
						'validate_callback' => array( $this, 'validate_token_argument' ),
					),
					'path'      => array(
						'type'              => 'string',
						'required'          => false,
						'sanitize_callback' => array( $this, 'sanitize_path_argument' ),
						'validate_callback' => array( $this, 'validate_path_argument' ),
					),
					'title'     => array(
						'type'              => 'string',
						'required'          => false,
						'sanitize_callback' => 'sanitize_text_field',
						'validate_callback' => array( $this, 'validate_title_argument' ),
					),
					'userId'    => array(
						'type'              => 'string',
						'required'          => false,
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);

		register_rest_route(
			Pollido_Plugin::REST_NAMESPACE,
			'/page',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'page' ),
				'permission_callback' => array( $this, 'check_request' ),
				'args'                => array(
					'path'   => array(
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => array( $this, 'sanitize_path_argument' ),
						'validate_callback' => array( $this, 'validate_path_argument' ),
					),
					'title'  => array(
						'type'              => 'string',
						'required'          => false,
						'sanitize_callback' => 'sanitize_text_field',
						'validate_callback' => array( $this, 'validate_title_argument' ),
					),
					'query'  => array(
						'type'              => 'string',
						'required'          => false,
						'sanitize_callback' => array( $this, 'sanitize_query_argument' ),
					),
					'userId' => array(
						'type'              => 'string',
						'required'          => false,
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);

		register_rest_route(
			Pollido_Plugin::REST_NAMESPACE,
			'/event',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'event' ),
				'permission_callback' => array( $this, 'check_request' ),
				'args'                => array(
					'name'       => array(
						'type'     => 'string',
						'required' => true,
					),
					'properties' => array(
						'required' => false,
					),
					'eventId'    => array(
						'type'              => 'string',
						'required'          => false,
						'sanitize_callback' => array( $this, 'sanitize_token_argument' ),
					),
					'userId'     => array(
						'type'              => 'string',
						'required'          => false,
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);

		register_rest_route(
			Pollido_Plugin::REST_NAMESPACE,
			'/evaluate',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'evaluate' ),
				'permission_callback' => array( $this, 'check_request' ),
				'args'                => array(
					'context' => array(
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => array( $this, 'sanitize_token_argument' ),
						'validate_callback' => array( $this, 'validate_token_argument' ),
					),
				),
			)
		);

		register_rest_route(
			Pollido_Plugin::REST_NAMESPACE,
			'/impression',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'impression' ),
				'permission_callback' => array( $this, 'check_request' ),
				'args'                => array(
					'trackingToken' => array(
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => array( $this, 'sanitize_token_argument' ),
						'validate_callback' => array( $this, 'validate_token_argument' ),
					),
				),
			)
		);

		register_rest_route(
			Pollido_Plugin::REST_NAMESPACE,
			'/track',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'track' ),
				'permission_callback' => array( $this, 'check_request' ),
				'args'                => array(
					'trackingToken' => array(
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => array( $this, 'sanitize_token_argument' ),
						'validate_callback' => array( $this, 'validate_token_argument' ),
					),
					'event'         => array(
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_key',
						'validate_callback' => array( $this, 'validate_event_argument' ),
					),
				),
			)
		);
	}

	/**
	 * Sanitizes a signed token argument.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public function sanitize_token_argument( $value ) {
		if ( ! is_string( $value ) ) {
			return '';
		}

		return preg_replace( '/[^A-Za-z0-9_.-]/', '', $value );
	}

	/**
	 * Validates a signed token argument.
	 *
	 * @param mixed $value Raw value.
	 * @return bool
	 */
	public function validate_token_argument( $value ) {
		return is_string( $value ) && strlen( $value ) <= 8192 && '' !== $value;
	}

	/**
	 * Validates a tracking event name.
	 *
	 * @param mixed $value Raw value.
	 * @return bool
	 */
	public function validate_event_argument( $value ) {
		return is_string( $value ) && in_array( $value, array( 'click', 'close' ), true );
	}

	/**
	 * Sanitizes an optional page query string argument.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public function sanitize_query_argument( $value ) {
		if ( ! is_string( $value ) ) {
			return '';
		}

		$value = preg_replace( '/[\x00-\x1F\x7F]/u', '', ltrim( $value, '?' ) );

		return is_string( $value ) ? substr( $value, 0, 2048 ) : '';
	}

	/**
	 * Sanitizes a page path argument.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public function sanitize_path_argument( $value ) {
		if ( ! is_string( $value ) ) {
			return '';
		}

		$value = preg_replace( '/[\x00-\x1F\x7F]/u', '', $value );

		return is_string( $value ) ? substr( $value, 0, 2048 ) : '';
	}

	/**
	 * Validates a page path argument.
	 *
	 * @param mixed $value Raw value.
	 * @return bool
	 */
	public function validate_path_argument( $value ) {
		return is_string( $value ) &&
			'' !== $value &&
			'/' === substr( $value, 0, 1 ) &&
			strlen( $value ) <= 2048 &&
			false === strpos( $value, '?' ) &&
			false === strpos( $value, '#' ) &&
			false === strpos( $value, '\\' );
	}

	/**
	 * Validates a page title argument.
	 *
	 * @param mixed $value Raw value.
	 * @return bool
	 */
	public function validate_title_argument( $value ) {
		return is_string( $value ) && strlen( $value ) <= 1024;
	}

	/**
	 * Checks request origin, size and the public site token.
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return true|WP_Error
	 */
	public function check_request( $request ) {
		$size_error = $this->check_request_size( $request );
		if ( is_wp_error( $size_error ) ) {
			return $size_error;
		}

		$origin_error = $this->check_request_origin( $request );
		if ( is_wp_error( $origin_error ) ) {
			return $origin_error;
		}

		$provided = $request->get_header( 'x-pollido-token' );
		$expected = $this->plugin->get_site_token();

		if ( ! is_string( $provided ) || '' === $provided || ! hash_equals( $expected, $provided ) ) {
			return new WP_Error(
				'pollido_invalid_token',
				__( 'Invalid Pollido request.', 'pollido' ),
				array( 'status' => 403 )
			);
		}

		return true;
	}

	/**
	 * Rejects oversized request bodies.
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return true|WP_Error
	 */
	private function check_request_size( $request ) {
		$content_length = $request->get_header( 'content-length' );
		$body_length    = strlen( (string) $request->get_body() );

		if (
			( is_numeric( $content_length ) && (int) $content_length > 16384 ) ||
			$body_length > 16384
		) {
			return new WP_Error(
				'pollido_request_too_large',
				__( 'The Pollido request is too large.', 'pollido' ),
				array( 'status' => 413 )
			);
		}

		return true;
	}

	/**
	 * Rejects cross-origin browser requests.
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return true|WP_Error
	 */
	private function check_request_origin( $request ) {
		$fetch_site = $request->get_header( 'sec-fetch-site' );
		$fetch_site = is_string( $fetch_site ) ? strtolower( trim( $fetch_site ) ) : '';

		// Only an explicit same-origin browser signal is acceptable. Cross-site,
		// same-site, navigation ("none") and any unknown value are rejected.
		if ( '' !== $fetch_site && 'same-origin' !== $fetch_site ) {
			return new WP_Error(
				'pollido_cross_origin_request',
				__( 'The Pollido request cannot originate from a different origin.', 'pollido' ),
				array( 'status' => 403 )
			);
		}

		$origin = $request->get_header( 'origin' );
		if ( is_string( $origin ) && '' !== trim( $origin ) ) {
			$allowed = array();
			foreach ( array( home_url( '/' ), site_url( '/' ), network_home_url( '/' ) ) as $base_url ) {
				$normalized = $this->normalize_origin( $base_url );
				if ( '' !== $normalized ) {
					$allowed[] = $normalized;
				}
			}

			$request_origin = $this->normalize_origin( $origin );
			if ( '' === $request_origin || ! in_array( $request_origin, $allowed, true ) ) {
				return new WP_Error(
					'pollido_cross_origin_request',
					__( 'The Pollido request cannot originate from a different origin.', 'pollido' ),
					array( 'status' => 403 )
				);
			}

			return true;
		}

		// No Origin header: accept only an explicit same-origin browser request.
		if ( 'same-origin' === $fetch_site ) {
			return true;
		}

		return new WP_Error(
			'pollido_same_origin_required',
			__( 'The Pollido request must be sent from the same origin.', 'pollido' ),
			array( 'status' => 403 )
		);
	}

	/**
	 * Normalizes an origin for comparison.
	 *
	 * @param string $url Candidate URL.
	 * @return string
	 */
	private function normalize_origin( $url ) {
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			return '';
		}

		$scheme = strtolower( $parts['scheme'] );
		$origin = $scheme . '://' . strtolower( $parts['host'] );
		if ( ! empty( $parts['port'] ) ) {
			$port       = (int) $parts['port'];
			$is_default = ( 'https' === $scheme && 443 === $port ) || ( 'http' === $scheme && 80 === $port );
			if ( ! $is_default ) {
				$origin .= ':' . $port;
			}
		}

		return $origin;
	}

	/**
	 * Returns the path and query from a same-origin Referer header.
	 *
	 * @return array<string, string>
	 */
	private function get_same_origin_referer_parts() {
		$referer = isset( $_SERVER['HTTP_REFERER'] ) ? esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ) ) : '';
		if ( '' === $referer ) {
			return array();
		}

		$allowed = array();
		foreach ( array( home_url( '/' ), site_url( '/' ), network_home_url( '/' ) ) as $base_url ) {
			$normalized = $this->normalize_origin( $base_url );
			if ( '' !== $normalized ) {
				$allowed[] = $normalized;
			}
		}

		$referer_origin = $this->normalize_origin( $referer );
		if ( '' === $referer_origin || ! in_array( $referer_origin, $allowed, true ) ) {
			return array();
		}

		$path = wp_parse_url( $referer, PHP_URL_PATH );
		$path = is_string( $path ) && '' !== $path ? $path : '/';

		return array(
			'path'  => $path,
			'query' => (string) wp_parse_url( $referer, PHP_URL_QUERY ),
		);
	}

	/**
	 * Creates a fresh signed context for the current browser page.
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function context( $request ) {
		if ( ! $this->plugin->is_configured() ) {
			return new WP_Error(
				'pollido_not_configured',
				__( 'The Pollido API key is not configured.', 'pollido' ),
				array( 'status' => 503 )
			);
		}

		// The browser runtime authenticates each page with a signed assertion.
		if ( null === $request->get_param( 'pageToken' ) ) {
			return new WP_Error(
				'pollido_invalid_context',
				__( 'No context was provided.', 'pollido' ),
				array( 'status' => 403 )
			);
		}

		$page = $this->verify_page_assertion( $request );
		if ( is_wp_error( $page ) ) {
			return $page;
		}

		$path  = $page['path'];
		$title = $page['title'];

		$referer = $this->get_same_origin_referer_parts();
		$query   = '';

		if ( ! empty( $referer['path'] ) && $this->plugin->normalize_context_path( $referer['path'] ) !== $path ) {
			return new WP_Error(
				'pollido_context_path_mismatch',
				__( 'The Pollido page context is invalid.', 'pollido' ),
				array( 'status' => 403 )
			);
		}

		if ( ! empty( $referer['path'] ) && isset( $referer['query'] ) ) {
			$query = $referer['query'];
		}

		$anonymous_id = $this->get_anonymous_id();

		$rate_error = $this->check_rate_limit( 'context_ip', $this->get_request_ip(), 300, MINUTE_IN_SECONDS );
		if ( is_wp_error( $rate_error ) ) {
			return $rate_error;
		}

		$rate_error = $this->check_rate_limit( 'context_visitor', $anonymous_id, 60, MINUTE_IN_SECONDS );
		if ( is_wp_error( $rate_error ) ) {
			return $rate_error;
		}

		$user_id = $this->plugin->sanitize_user_id( $this->request_text( $request, 'userId' ) );

		$context_data = $this->plugin->create_page_context(
			$path,
			$title,
			$anonymous_id,
			$query,
			$user_id
		);

		$response = new WP_REST_Response(
			array(
				'success'  => true,
				'context'  => $context_data['token'],
				'eligible' => $context_data['eligible'],
			),
			200
		);

		$response->header( 'Set-Cookie', $this->anonymous_cookie_header( $anonymous_id ) );
		$response->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0' );

		return $response;
	}

	/**
	 * Creates a signed context for a client-side (SPA) page navigation.
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function page( $request ) {
		if ( ! $this->plugin->is_configured() ) {
			return new WP_Error(
				'pollido_not_configured',
				__( 'The Pollido API key is not configured.', 'pollido' ),
				array( 'status' => 503 )
			);
		}

		$path = $this->request_text( $request, 'path' );
		if ( ! $this->validate_path_argument( $path ) ) {
			return new WP_Error(
				'pollido_invalid_path',
				__( 'The Pollido page path is invalid.', 'pollido' ),
				array( 'status' => 400 )
			);
		}

		$anonymous_id = $this->get_anonymous_id();

		$rate_error = $this->check_rate_limit( 'page_ip', $this->get_request_ip(), 300, MINUTE_IN_SECONDS );
		if ( is_wp_error( $rate_error ) ) {
			return $rate_error;
		}

		$rate_error = $this->check_rate_limit( 'page_visitor', $anonymous_id, 60, MINUTE_IN_SECONDS );
		if ( is_wp_error( $rate_error ) ) {
			return $rate_error;
		}

		$title   = $this->request_text( $request, 'title' );
		$query   = $this->sanitize_query_argument( $request->get_param( 'query' ) );
		$user_id = $this->plugin->sanitize_user_id( $this->request_text( $request, 'userId' ) );

		$context_data = $this->plugin->create_page_context(
			$path,
			$title,
			$anonymous_id,
			$query,
			$user_id
		);

		$response = new WP_REST_Response(
			array(
				'success'  => true,
				'context'  => $context_data['token'],
				'eligible' => $context_data['eligible'],
			),
			200
		);

		$response->header( 'Set-Cookie', $this->anonymous_cookie_header( $anonymous_id ) );
		$response->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0' );

		return $response;
	}

	/**
	 * Forwards a custom event or purchase to the Pollido backend.
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function event( $request ) {
		if ( ! $this->plugin->is_configured() ) {
			return new WP_Error(
				'pollido_not_configured',
				__( 'The Pollido API key is not configured.', 'pollido' ),
				array( 'status' => 503 )
			);
		}

		$name = $this->sanitize_event_name( $request->get_param( 'name' ) );
		if ( '' === $name ) {
			return new WP_Error(
				'pollido_invalid_event_name',
				__( 'The Pollido event name is invalid.', 'pollido' ),
				array( 'status' => 400 )
			);
		}

		$properties = $this->sanitize_event_properties( $request->get_param( 'properties' ) );
		if ( is_wp_error( $properties ) ) {
			return $properties;
		}

		$anonymous_id = $this->get_anonymous_id();

		$rate_error = $this->check_rate_limit( 'event_ip', $this->get_request_ip(), 600, MINUTE_IN_SECONDS );
		if ( is_wp_error( $rate_error ) ) {
			return $rate_error;
		}

		$rate_error = $this->check_rate_limit( 'event_visitor', $anonymous_id, 120, MINUTE_IN_SECONDS );
		if ( is_wp_error( $rate_error ) ) {
			return $rate_error;
		}

		$user_id = $this->plugin->sanitize_user_id( $this->request_text( $request, 'userId' ) );
		if ( is_user_logged_in() ) {
			// Logged-in users are always attributed to their server-known
			// identity; the browser-sent userId is honoured only for anonymous
			// visitors.
			$user_id = $this->plugin->get_pollido_user_id();
		}

		$payload = array(
			'anonymousId' => $anonymous_id,
			'platform'    => 'web',
			'sdkVersion'  => POLLIDO_WP_VERSION,
			'event'       => array(
				'name'       => $name,
				'properties' => $properties,
			),
		);

		if ( '' !== $user_id ) {
			$payload['userId'] = $user_id;
		}

		$event_id = $this->request_text( $request, 'eventId' );
		$key      = preg_match( '/^[a-zA-Z0-9._:-]{1,128}$/', $event_id ) ? 'pollido-event-' . $event_id : '';

		$result = $this->request_backend(
			'/sdk/v1/campaigns/evaluate',
			'POST',
			$payload,
			$key
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		if ( $result['status'] < 200 || $result['status'] >= 300 ) {
			return $this->upstream_error( $result );
		}

		$response = new WP_REST_Response( array( 'success' => true ), 200 );
		$response->header( 'Set-Cookie', $this->anonymous_cookie_header( $anonymous_id ) );
		$response->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0' );

		return $response;
	}

	/**
	 * Validates and normalizes an event name.
	 *
	 * @param mixed $value Raw event name.
	 * @return string
	 */
	private function sanitize_event_name( $value ) {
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
	 * Validates event properties against the Pollido SDK data limits.
	 *
	 * @param mixed $value Raw properties.
	 * @return array<string, mixed>|WP_Error
	 */
	private function sanitize_event_properties( $value ) {
		if ( null === $value || '' === $value || array() === $value ) {
			return array();
		}

		if ( ! is_array( $value ) || $this->is_list_array( $value ) ) {
			return new WP_Error(
				'pollido_invalid_event_properties',
				__( 'Pollido event properties must be an object.', 'pollido' ),
				array( 'status' => 400 )
			);
		}

		if ( count( $value ) > 30 ) {
			return new WP_Error(
				'pollido_invalid_event_properties',
				__( 'A Pollido event may contain at most 30 properties.', 'pollido' ),
				array( 'status' => 400 )
			);
		}

		$clean = array();
		foreach ( $value as $key => $item ) {
			if ( ! is_string( $key ) || ! preg_match( '/^[A-Za-z0-9_-]{1,40}$/', $key ) ) {
				return new WP_Error(
					'pollido_invalid_event_properties',
					__( 'A Pollido event property name is invalid.', 'pollido' ),
					array( 'status' => 400 )
				);
			}

			if ( null === $item || is_bool( $item ) ) {
				$clean[ $key ] = $item;
				continue;
			}

			if ( is_int( $item ) ) {
				$clean[ $key ] = $item;
				continue;
			}

			if ( is_float( $item ) ) {
				if ( ! is_finite( $item ) ) {
					return new WP_Error(
						'pollido_invalid_event_properties',
						__( 'A Pollido event property value is invalid.', 'pollido' ),
						array( 'status' => 400 )
					);
				}
				$clean[ $key ] = $item;
				continue;
			}

			if ( is_string( $item ) ) {
				$item = preg_replace( '/[\x00-\x1F\x7F]/u', '', $item );
				if ( ! is_string( $item ) ) {
					$item = '';
				}
				$max_length    = in_array( $key, array( 'url', 'path', 'referrer' ), true ) ? 2048 : 500;
				$clean[ $key ] = substr( $item, 0, $max_length );
				continue;
			}

			return new WP_Error(
				'pollido_invalid_event_properties',
				__( 'Pollido event properties may only be strings, numbers, true/false or null.', 'pollido' ),
				array( 'status' => 400 )
			);
		}

		return $clean;
	}

	/**
	 * Verifies the signed page assertion and returns the page context.
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return array{path: string, title: string}|WP_Error
	 */
	private function verify_page_assertion( $request ) {
		$assertion = Pollido_Security::verify_token( $this->request_text( $request, 'pageToken' ) );
		if ( is_wp_error( $assertion ) ) {
			return $assertion;
		}

		$asserted_path = isset( $assertion['path'] ) ? $this->plugin->normalize_context_path( (string) $assertion['path'] ) : '';
		$request_title = $this->request_text( $request, 'title' );

		if (
			empty( $assertion['scope'] ) ||
			'page-assertion' !== $assertion['scope'] ||
			'' === $asserted_path ||
			! $this->is_current_site_scope( $assertion )
		) {
			return new WP_Error(
				'pollido_context_path_mismatch',
				__( 'The Pollido page context is invalid.', 'pollido' ),
				array( 'status' => 403 )
			);
		}

		$title = isset( $assertion['title'] ) && '' !== (string) $assertion['title']
			? sanitize_text_field( (string) $assertion['title'] )
			: sanitize_text_field( (string) $request_title );

		return array(
			'path'  => $asserted_path,
			'title' => $title,
		);
	}

	/**
	 * Evaluates campaigns for the current visitor.
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function evaluate( $request ) {
		if ( ! $this->plugin->is_configured() ) {
			return new WP_Error(
				'pollido_not_configured',
				__( 'The Pollido API key is not configured.', 'pollido' ),
				array( 'status' => 503 )
			);
		}

		$context = Pollido_Security::verify_token( $this->request_text( $request, 'context' ) );
		if ( is_wp_error( $context ) ) {
			return $context;
		}

		$context_error = $this->validate_page_context( $context );
		if ( is_wp_error( $context_error ) ) {
			return $context_error;
		}

		$anonymous_id   = isset( $context['anonymousId'] ) ? sanitize_text_field( (string) $context['anonymousId'] ) : '';
		$evaluation_key = 'evaluation:' . (string) $context['nonce'];

		$rate_error = $this->check_rate_limit( 'evaluate_ip', $this->get_request_ip(), 300, MINUTE_IN_SECONDS );
		if ( is_wp_error( $rate_error ) ) {
			return $rate_error;
		}

		$rate_error = $this->check_rate_limit( 'evaluate_visitor', $anonymous_id, 30, MINUTE_IN_SECONDS );
		if ( is_wp_error( $rate_error ) ) {
			return $rate_error;
		}

		$cached = $this->get_cached_campaigns( $evaluation_key );
		if ( false !== $cached ) {
			return $this->evaluation_response( $cached, $anonymous_id, true );
		}

		if ( ! Pollido_Storage::claim( $evaluation_key, 15 * MINUTE_IN_SECONDS, 'evaluation' ) ) {
			$cached = $this->wait_for_cached_campaigns( $evaluation_key, 600 );
			if ( false !== $cached ) {
				return $this->evaluation_response( $cached, $anonymous_id, true );
			}

			return new WP_Error(
				'pollido_evaluation_in_progress',
				__( 'The evaluation for this page context is still running.', 'pollido' ),
				array( 'status' => 409 )
			);
		}

		$campaigns = $this->fetch_campaigns( $context, $anonymous_id, $evaluation_key );
		if ( is_wp_error( $campaigns ) ) {
			return $campaigns;
		}

		$saved = Pollido_Storage::save_payload(
			$evaluation_key,
			wp_json_encode( array( 'campaigns' => $campaigns ) ),
			15 * MINUTE_IN_SECONDS
		);

		if ( ! $saved ) {
			Pollido_Storage::release( $evaluation_key );

			return new WP_Error(
				'pollido_evaluation_cache_failed',
				__( 'The Pollido evaluation result could not be stored.', 'pollido' ),
				array( 'status' => 503 )
			);
		}

		return $this->evaluation_response( $campaigns, $anonymous_id, false );
	}

	/**
	 * Requests campaigns from the backend and attaches tracking capabilities.
	 *
	 * @param array<string, mixed> $context      Signed page context.
	 * @param string               $anonymous_id Anonymous visitor ID.
	 * @param string               $evaluation_key Storage key of the evaluation claim.
	 * @return array<int, array<string, mixed>>|WP_Error
	 */
	private function fetch_campaigns( $context, $anonymous_id, $evaluation_key ) {
		$payload = array(
			'anonymousId' => $anonymous_id,
			'event'       => array(
				'name'       => '$page_view',
				'properties' => $this->page_view_properties( $context ),
			),
		);

		$user_id = isset( $context['userId'] ) ? $this->plugin->sanitize_user_id( $context['userId'] ) : '';
		if ( '' === $user_id && is_user_logged_in() ) {
			$user_id = $this->plugin->get_pollido_user_id();
		}
		if ( '' !== $user_id ) {
			$payload['userId'] = $user_id;
		}

		$result = $this->request_backend(
			'/sdk/v1/campaigns/evaluate',
			'POST',
			$payload,
			'pollido-evaluate-' . (string) $context['nonce']
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		if ( $result['status'] < 200 || $result['status'] >= 300 ) {
			if ( $this->is_safe_to_retry_upstream_status( $result['status'] ) ) {
				Pollido_Storage::release( $evaluation_key );
			}

			return $this->upstream_error( $result );
		}

		$data      = json_decode( $result['body'], true );
		$campaigns = $this->extract_campaigns( is_array( $data ) ? $data : array() );

		foreach ( $campaigns as $index => $campaign ) {
			$campaigns[ $index ]['trackingToken'] = $this->create_tracking_capability(
				$context,
				$campaign,
				$anonymous_id
			);
		}

		return $campaigns;
	}

	/**
	 * Builds an evaluation response.
	 *
	 * @param array<int, array<string, mixed>> $campaigns   Campaign list.
	 * @param string                           $anonymous_id Anonymous visitor ID.
	 * @param bool                             $duplicate   Whether this is a cached result.
	 * @return WP_REST_Response
	 */
	private function evaluation_response( $campaigns, $anonymous_id, $duplicate ) {
		$data = array(
			'success'   => true,
			'campaigns' => $campaigns,
		);

		if ( $duplicate ) {
			$data['duplicate'] = true;
		}

		$response = new WP_REST_Response( $data, 200 );
		$response->header( 'Set-Cookie', $this->anonymous_cookie_header( $anonymous_id ) );
		$response->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0' );

		return $response;
	}

	/**
	 * Returns a cached evaluation result.
	 *
	 * @param string $evaluation_key Storage key.
	 * @return array<int, array<string, mixed>>|false
	 */
	private function get_cached_campaigns( $evaluation_key ) {
		$record = Pollido_Storage::get_record( $evaluation_key );
		if ( ! is_array( $record ) || ! isset( $record['payload'] ) || '' === $record['payload'] ) {
			return false;
		}

		$payload = json_decode( (string) $record['payload'], true );
		if ( ! is_array( $payload ) || ! isset( $payload['campaigns'] ) || ! is_array( $payload['campaigns'] ) ) {
			return false;
		}

		return $payload['campaigns'];
	}

	/**
	 * Waits briefly for a concurrent evaluation to publish its result.
	 *
	 * Uses a bounded, exponentially backing-off poll so waiting requests do
	 * not hammer the database or hold a PHP worker for long. The client also
	 * retries on a 409, so a short server-side wait is sufficient.
	 *
	 * @param string $evaluation_key Storage key.
	 * @param int    $timeout_ms     Maximum wait in milliseconds.
	 * @return array<int, array<string, mixed>>|false
	 */
	private function wait_for_cached_campaigns( $evaluation_key, $timeout_ms ) {
		$deadline = microtime( true ) + ( max( 0, (int) $timeout_ms ) / 1000 );
		$attempt  = 0;

		while ( microtime( true ) < $deadline ) {
			$cached = $this->get_cached_campaigns( $evaluation_key );
			if ( false !== $cached ) {
				return $cached;
			}

			$sleep_ms = min( 200, 20 * ( 1 << min( $attempt, 4 ) ) );
			++$attempt;

			if ( microtime( true ) + ( $sleep_ms / 1000 ) >= $deadline ) {
				break;
			}

			usleep( $sleep_ms * 1000 );
		}

		return false;
	}

	/**
	 * Whether an upstream status proves that no event was recorded.
	 *
	 * @param int $status HTTP status code.
	 * @return bool
	 */
	private function is_safe_to_retry_upstream_status( $status ) {
		return in_array( (int) $status, array( 400, 401, 403, 404, 422, 429 ), true );
	}

	/**
	 * Records a campaign impression.
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function impression( $request ) {
		if ( ! $this->plugin->is_configured() ) {
			return new WP_Error(
				'pollido_not_configured',
				__( 'The Pollido API key is not configured.', 'pollido' ),
				array( 'status' => 503 )
			);
		}

		$capability = $this->verify_tracking_capability( $request, 'impression' );
		if ( is_wp_error( $capability ) ) {
			return $capability;
		}

		if ( ! $this->claim_tracking_event( $capability, 'impression' ) ) {
			$response = new WP_REST_Response(
				array(
					'success'   => true,
					'duplicate' => true,
				),
				200
			);
			$response->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0' );

			return $response;
		}

		$rate_error = $this->check_rate_limit( 'impression', $capability['anonymousId'], 120, MINUTE_IN_SECONDS );
		if ( is_wp_error( $rate_error ) ) {
			$this->release_tracking_event( $capability, 'impression' );
			return $rate_error;
		}

		$payload = array(
			'anonymousId' => $capability['anonymousId'],
		);

		if ( '' !== $capability['experienceId'] ) {
			$payload['experienceId'] = $capability['experienceId'];
		}

		$user_id = isset( $capability['userId'] ) ? $this->plugin->sanitize_user_id( $capability['userId'] ) : '';
		if ( '' === $user_id && ! empty( $capability['loginState'] ) && is_user_logged_in() ) {
			$user_id = $this->plugin->get_pollido_user_id();
		}
		if ( '' !== $user_id ) {
			$payload['userId'] = $user_id;
		}

		$result = $this->request_backend(
			'/sdk/v1/campaigns/' . rawurlencode( $capability['campaignId'] ) . '/impression',
			'POST',
			$payload,
			'pollido-event-' . $capability['nonce'] . '-impression'
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		if ( $result['status'] < 200 || $result['status'] >= 300 ) {
			if ( $this->is_safe_to_retry_upstream_status( $result['status'] ) ) {
				$this->release_tracking_event( $capability, 'impression' );
			}

			return $this->upstream_error( $result );
		}

		$response = new WP_REST_Response( array( 'success' => true ), 200 );
		$response->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0' );

		return $response;
	}

	/**
	 * Records a click or close interaction.
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function track( $request ) {
		if ( ! $this->plugin->is_configured() ) {
			return new WP_Error(
				'pollido_not_configured',
				__( 'The Pollido API key is not configured.', 'pollido' ),
				array( 'status' => 503 )
			);
		}

		$event = $this->request_text( $request, 'event' );
		if ( ! in_array( $event, array( 'click', 'close' ), true ) ) {
			return new WP_Error(
				'pollido_invalid_event',
				__( 'The event value must be click or close.', 'pollido' ),
				array( 'status' => 400 )
			);
		}

		$capability = $this->verify_tracking_capability( $request, $event );
		if ( is_wp_error( $capability ) ) {
			return $capability;
		}

		if ( ! $this->claim_tracking_event( $capability, $event ) ) {
			$response = new WP_REST_Response(
				array(
					'success'   => true,
					'duplicate' => true,
				),
				200
			);
			$response->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0' );

			return $response;
		}

		$rate_error = $this->check_rate_limit( 'track', $capability['anonymousId'], 120, MINUTE_IN_SECONDS );
		if ( is_wp_error( $rate_error ) ) {
			$this->release_tracking_event( $capability, $event );
			return $rate_error;
		}

		$payload = array(
			'anonymousId' => $capability['anonymousId'],
		);

		if ( '' !== $capability['experienceId'] ) {
			$payload['experienceId'] = $capability['experienceId'];
		}

		$user_id = isset( $capability['userId'] ) ? $this->plugin->sanitize_user_id( $capability['userId'] ) : '';
		if ( '' === $user_id && ! empty( $capability['loginState'] ) && is_user_logged_in() ) {
			$user_id = $this->plugin->get_pollido_user_id();
		}
		if ( '' !== $user_id ) {
			$payload['userId'] = $user_id;
		}

		$result = $this->request_backend(
			'/sdk/v1/campaigns/' . rawurlencode( $capability['campaignId'] ) . '/' . rawurlencode( $event ),
			'POST',
			$payload,
			'pollido-event-' . $capability['nonce'] . '-' . $event
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		if ( $result['status'] < 200 || $result['status'] >= 300 ) {
			if ( $this->is_safe_to_retry_upstream_status( $result['status'] ) ) {
				$this->release_tracking_event( $capability, $event );
			}

			return $this->upstream_error( $result );
		}

		$response = new WP_REST_Response( array( 'success' => true ), 200 );
		$response->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0' );

		return $response;
	}

	/**
	 * Whether a signed payload belongs to the current site.
	 *
	 * @param array<string, mixed> $payload Signed payload.
	 * @return bool
	 */
	private function is_current_site_scope( $payload ) {
		return isset( $payload['siteId'], $payload['networkId'] ) &&
			(int) get_current_blog_id() === (int) $payload['siteId'] &&
			(int) $this->plugin->get_network_id() === (int) $payload['networkId'];
	}

	/**
	 * Validates the signed page evaluation context.
	 *
	 * @param array<string, mixed> $context Signed context.
	 * @return true|WP_Error
	 */
	private function validate_page_context( $context ) {
		if (
			empty( $context['v'] ) ||
			1 !== (int) $context['v'] ||
			! isset( $context['scope'] ) ||
			'page-context' !== $context['scope'] ||
			! $this->is_current_site_scope( $context )
		) {
			return new WP_Error(
				'pollido_invalid_context',
				__( 'Invalid Pollido page context.', 'pollido' ),
				array( 'status' => 403 )
			);
		}

		if ( empty( $context['eligible'] ) ) {
			return new WP_Error(
				'pollido_ineligible_context',
				__( 'No Pollido campaign is targeted at this visitor or page.', 'pollido' ),
				array( 'status' => 403 )
			);
		}

		$context_nonce = isset( $context['nonce'] ) ? (string) $context['nonce'] : '';
		$anonymous_id  = isset( $context['anonymousId'] ) ? sanitize_text_field( (string) $context['anonymousId'] ) : '';
		$path          = isset( $context['path'] ) ? (string) $context['path'] : '';

		$context_user_id = isset( $context['userId'] ) ? (string) $context['userId'] : '';

		if (
			! preg_match( '/^[a-zA-Z0-9._:-]{8,128}$/', $context_nonce ) ||
			! preg_match( '/^[a-zA-Z0-9._:-]{8,128}$/', $anonymous_id ) ||
			strlen( $context_user_id ) > 128 ||
			preg_match( '/[\x00-\x1F\x7F]/', $context_user_id ) ||
			'' === $path ||
			'/' !== substr( $path, 0, 1 ) ||
			strlen( $path ) > 2048 ||
			false !== strpos( $path, '?' ) ||
			false !== strpos( $path, '#' ) ||
			false !== strpos( $path, '\\' )
		) {
			return new WP_Error(
				'pollido_invalid_context',
				__( 'Invalid Pollido page context.', 'pollido' ),
				array( 'status' => 403 )
			);
		}

		$audience    = isset( $context['audience'] ) ? $context['audience'] : 'all';
		$login_state = ! empty( $context['loginState'] );
		$logged_in   = is_user_logged_in();

		if ( ( 'logged_in' === $audience && ! $logged_in ) ||
			( 'logged_out' === $audience && $logged_in ) ||
			$login_state !== $logged_in ||
			! $this->plugin->is_context_eligible( $path ) ) {
			return new WP_Error(
				'pollido_context_visitor_mismatch',
				__( 'The Pollido context does not match the visitor state.', 'pollido' ),
				array( 'status' => 403 )
			);
		}

		return true;
	}

	/**
	 * Returns a stable tracking capability for one page context and campaign.
	 *
	 * @param array<string, mixed> $context      Signed page context.
	 * @param array<string, mixed> $campaign     Campaign item.
	 * @param string               $anonymous_id Anonymous visitor ID.
	 * @return string
	 */
	private function create_tracking_capability( $context, $campaign, $anonymous_id ) {
		$context_nonce = isset( $context['nonce'] ) ? (string) $context['nonce'] : '';
		$event_seed    = hash(
			'sha256',
			$context_nonce . '|' . $campaign['id'] . '|' . $campaign['experienceId'] . '|' . $anonymous_id
		);

		return Pollido_Security::create_token(
			array(
				'v'            => 1,
				'scope'        => 'tracking',
				'campaignId'   => $campaign['id'],
				'experienceId' => $campaign['experienceId'],
				'anonymousId'  => $anonymous_id,
				'userId'       => isset( $context['userId'] ) ? $this->plugin->sanitize_user_id( $context['userId'] ) : '',
				'loginState'   => is_user_logged_in() ? 1 : 0,
				'contextNonce' => $context_nonce,
				'nonce'        => $event_seed,
				'siteId'       => get_current_blog_id(),
				'networkId'    => $this->plugin->get_network_id(),
				'exp'          => time() + 2 * HOUR_IN_SECONDS,
			)
		);
	}

	/**
	 * Verifies a tracking capability returned by evaluate.
	 *
	 * @param WP_REST_Request $request REST request.
	 * @param string          $event   Tracking event.
	 * @return array<string, mixed>|WP_Error
	 */
	private function verify_tracking_capability( $request, $event ) {
		$capability = Pollido_Security::verify_token( $this->request_text( $request, 'trackingToken' ) );
		if ( is_wp_error( $capability ) ) {
			return $capability;
		}

		$campaign_id  = isset( $capability['campaignId'] ) ? sanitize_text_field( (string) $capability['campaignId'] ) : '';
		$anonymous_id = isset( $capability['anonymousId'] ) ? sanitize_text_field( (string) $capability['anonymousId'] ) : '';
		$nonce        = isset( $capability['nonce'] ) ? sanitize_text_field( (string) $capability['nonce'] ) : '';

		if (
			empty( $capability['scope'] ) ||
			'tracking' !== $capability['scope'] ||
			! $this->is_current_site_scope( $capability ) ||
			empty( $campaign_id ) ||
			! preg_match( '/^[a-zA-Z0-9._:-]{8,128}$/', $anonymous_id ) ||
			! preg_match( '/^[a-zA-Z0-9._:-]{8,128}$/', $nonce )
		) {
			return new WP_Error(
				'pollido_invalid_tracking_capability',
				__( 'Invalid Pollido tracking context.', 'pollido' ),
				array( 'status' => 403 )
			);
		}

		$capability['campaignId']   = $campaign_id;
		$capability['anonymousId']  = $anonymous_id;
		$capability['nonce']        = $nonce;
		$capability['experienceId'] = isset( $capability['experienceId'] )
			? substr( sanitize_text_field( (string) $capability['experienceId'] ), 0, 128 )
			: '';
		$capability['loginState']   = ! empty( $capability['loginState'] ) ? 1 : 0;
		$capability['userId']       = isset( $capability['userId'] ) ? $this->plugin->sanitize_user_id( $capability['userId'] ) : '';
		$capability['event']        = in_array( $event, array( 'impression', 'click', 'close' ), true ) ? $event : '';

		if ( ( is_user_logged_in() ? 1 : 0 ) !== $capability['loginState'] ) {
			return new WP_Error(
				'pollido_invalid_tracking_capability',
				__( 'Invalid Pollido tracking context.', 'pollido' ),
				array( 'status' => 403 )
			);
		}

		return $capability;
	}

	/**
	 * Claims an interaction event once for a tracking capability.
	 *
	 * @param array<string, mixed> $capability Tracking capability.
	 * @param string               $event      Event name.
	 * @return bool True when the event was claimed, false for a replay.
	 */
	private function claim_tracking_event( $capability, $event ) {
		if ( empty( $capability['nonce'] ) || ! in_array( $event, array( 'impression', 'click', 'close' ), true ) ) {
			return false;
		}

		$key  = $this->get_tracking_event_key( $capability, $event );
		$type = in_array( $event, array( 'click', 'close' ), true ) ? 'terminal' : 'event';

		return Pollido_Storage::claim( $key, 2 * HOUR_IN_SECONDS, $type );
	}

	/**
	 * Releases a claimed interaction after a delivery was definitively rejected.
	 *
	 * @param array<string, mixed> $capability Tracking capability.
	 * @param string               $event      Event name.
	 * @return void
	 */
	private function release_tracking_event( $capability, $event ) {
		if ( empty( $capability['nonce'] ) || ! in_array( $event, array( 'impression', 'click', 'close' ), true ) ) {
			return;
		}

		Pollido_Storage::release( $this->get_tracking_event_key( $capability, $event ) );
	}

	/**
	 * Builds the atomic storage key for one tracking interaction.
	 *
	 * Click and close deliberately share one key so only one terminal event can
	 * be accepted for a campaign capability.
	 *
	 * @param array<string, mixed> $capability Tracking capability.
	 * @param string               $event      Event name.
	 * @return string
	 */
	private function get_tracking_event_key( $capability, $event ) {
		$nonce = (string) $capability['nonce'];

		if ( in_array( $event, array( 'click', 'close' ), true ) ) {
			return 'terminal:' . $nonce;
		}

		return 'event:' . $nonce . ':' . $event;
	}

	/**
	 * Builds page-view event properties from a signed context.
	 *
	 * @param array<string, mixed> $context Signed context.
	 * @return array<string, mixed>
	 */
	private function page_view_properties( $context ) {
		$title = isset( $context['title'] ) ? (string) $context['title'] : '';

		return array(
			'url'         => isset( $context['url'] ) ? esc_url_raw( (string) $context['url'] ) : '',
			'path'        => isset( $context['path'] ) ? sanitize_text_field( (string) $context['path'] ) : '/',
			'title'       => substr( sanitize_text_field( $title ), 0, 255 ),
			'locale'      => get_locale(),
			'wpLoggedIn'  => is_user_logged_in(),
			'wpUserScope' => is_user_logged_in() ? 'authenticated' : 'anonymous',
		);
	}

	/**
	 * Sends a request to the Pollido backend.
	 *
	 * @param string               $path    API path.
	 * @param string               $method  HTTP method.
	 * @param array<string, mixed> $payload JSON payload.
	 * @param string               $idempotency_key Optional upstream idempotency key.
	 * @return array<string, mixed>|WP_Error
	 */
	private function request_backend( $path, $method, $payload, $idempotency_key = '' ) {
		$settings = $this->plugin->get_settings();
		$base_url = $this->plugin->get_api_base_url();
		$api_key  = trim( (string) $settings['api_key'] );

		if ( ! $this->plugin->is_valid_api_base_url( $base_url ) ) {
			return new WP_Error(
				'pollido_invalid_api_base_url',
				__( 'The Pollido API address is invalid.', 'pollido' ),
				array( 'status' => 503 )
			);
		}

		$headers = array(
			'Content-Type' => 'application/json',
			'X-Api-Key'    => $api_key,
			'User-Agent'   => 'Pollido WordPress Plugin/' . POLLIDO_WP_VERSION,
		);

		if ( is_string( $idempotency_key ) && '' !== $idempotency_key ) {
			$headers['Idempotency-Key'] = substr( $idempotency_key, 0, 255 );
		}

		$response = wp_remote_request(
			$base_url . $path,
			array(
				'method'              => $method,
				'timeout'             => 12,
				'redirection'         => 0,
				'limit_response_size' => self::MAX_RESPONSE_BYTES,
				'headers'             => $headers,
				'body'                => wp_json_encode( $payload ),
				'data_format'         => 'body',
			)
		);

		if ( is_wp_error( $response ) ) {
			return new WP_Error(
				'pollido_upstream_unreachable',
				__( 'The Pollido service could not be reached.', 'pollido' ),
				array( 'status' => 502 )
			);
		}

		return array(
			'status' => (int) wp_remote_retrieve_response_code( $response ),
			'body'   => (string) wp_remote_retrieve_body( $response ),
		);
	}

	/**
	 * Converts an upstream failure into a safe REST error.
	 *
	 * @param array<string, mixed> $result Upstream result.
	 * @return WP_Error
	 */
	private function upstream_error( $result ) {
		$message = __( 'The Pollido service rejected the request.', 'pollido' );
		$data    = json_decode( $result['body'], true );

		if ( 401 === $result['status'] || 403 === $result['status'] ) {
			$message = __( 'The Pollido API key was rejected.', 'pollido' );
		} elseif ( 429 === $result['status'] ) {
			$message = __( 'The Pollido request limit was reached. Please try again later.', 'pollido' );
		} elseif ( is_array( $data ) && ! empty( $data['message'] ) && $result['status'] < 500 ) {
			$message = sanitize_text_field( (string) $data['message'] );
		}

		$preserved_statuses = array( 400, 401, 403, 404, 409, 422, 429 );
		$status             = in_array( $result['status'], $preserved_statuses, true ) ? (int) $result['status'] : 502;

		return new WP_Error(
			'pollido_upstream_error',
			$message,
			array( 'status' => $status )
		);
	}

	/**
	 * Extracts renderable campaigns from a backend response.
	 *
	 * @param array<string, mixed> $data Decoded backend response.
	 * @return array<int, array<string, mixed>>
	 */
	private function extract_campaigns( $data ) {
		$items = array();

		if ( isset( $data['campaigns'] ) && is_array( $data['campaigns'] ) ) {
			$items = $this->is_list_array( $data['campaigns'] ) ? $data['campaigns'] : array( $data['campaigns'] );
		} elseif ( isset( $data['contents'] ) && is_array( $data['contents'] ) ) {
			$items = $this->is_list_array( $data['contents'] ) ? $data['contents'] : array( $data['contents'] );
		} elseif ( isset( $data['data'] ) && is_array( $data['data'] ) ) {
			$items = $this->is_list_array( $data['data'] ) ? $data['data'] : array( $data['data'] );
		}

		$campaigns        = array();
		$seen             = array();
		$total_html_bytes = 0;

		foreach ( $items as $item ) {
			if ( count( $campaigns ) >= self::MAX_CAMPAIGNS || ! is_array( $item ) ) {
				continue;
			}

			$campaign = $this->normalize_campaign( $item );
			if ( null === $campaign || isset( $seen[ $campaign['id'] ] ) ) {
				continue;
			}

			$campaign_html_bytes = strlen( $campaign['html'] );
			if ( $total_html_bytes + $campaign_html_bytes > self::MAX_TOTAL_HTML_BYTES ) {
				continue;
			}

			$total_html_bytes       += $campaign_html_bytes;
			$seen[ $campaign['id'] ] = true;
			$campaigns[]             = $campaign;
		}

		return $campaigns;
	}

	/**
	 * Checks whether an array is sequential.
	 *
	 * @param array<mixed> $value Array to inspect.
	 * @return bool
	 */
	private function is_list_array( $value ) {
		if ( array() === $value ) {
			return true;
		}

		return array_keys( $value ) === range( 0, count( $value ) - 1 );
	}

	/**
	 * Normalizes one campaign response item.
	 *
	 * @param array<string, mixed> $item Campaign item.
	 * @return array<string, mixed>|null
	 */
	private function normalize_campaign( $item ) {
		$id = '';
		foreach ( array( 'id', '_id', 'activityId', 'campaignId' ) as $id_key ) {
			if ( ! empty( $item[ $id_key ] ) ) {
				$id = substr( sanitize_text_field( (string) $item[ $id_key ] ), 0, 128 );
				break;
			}
		}

		$html          = isset( $item['html'] ) ? (string) $item['html'] : '';
		$content       = isset( $item['content'] ) && is_array( $item['content'] ) ? $item['content'] : array();
		$experience_id = isset( $item['experienceId'] ) ? substr( sanitize_text_field( (string) $item['experienceId'] ), 0, 128 ) : '';

		if ( '' === $html && ! empty( $content['html'] ) ) {
			$html = (string) $content['html'];
		}

		if ( '' === $html && ! empty( $item['experiences'] ) && is_array( $item['experiences'] ) ) {
			foreach ( $item['experiences'] as $experience ) {
				if ( ! is_array( $experience ) ) {
					continue;
				}

				$experience_html = isset( $experience['html'] ) ? (string) $experience['html'] : '';
				if ( '' === $experience_html && ! empty( $experience['content']['html'] ) ) {
					$experience_html = (string) $experience['content']['html'];
				}

				if ( '' !== $experience_html ) {
					$html = $experience_html;
					if ( '' === $experience_id && ! empty( $experience['id'] ) ) {
						$experience_id = substr( sanitize_text_field( (string) $experience['id'] ), 0, 128 );
					}
					break;
				}
			}
		}

		if ( '' === $id || '' === $html || strlen( $html ) > self::MAX_HTML_BYTES ) {
			return null;
		}

		return array(
			'id'           => $id,
			'experienceId' => $experience_id,
			'name'         => isset( $item['name'] ) ? sanitize_text_field( (string) $item['name'] ) : '',
			'type'         => isset( $item['type'] ) ? sanitize_text_field( (string) $item['type'] ) : '',
			'html'         => $html,
		);
	}

	/**
	 * Returns the current signed anonymous visitor identifier.
	 *
	 * @return string
	 */
	private function get_anonymous_id() {
		$cookie = isset( $_COOKIE[ self::ANONYMOUS_COOKIE ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ self::ANONYMOUS_COOKIE ] ) ) : '';
		$parts  = explode( '.', $cookie, 2 );

		if ( 2 === count( $parts ) && preg_match( '/^[a-zA-Z0-9._:-]{8,128}$/', $parts[0] ) ) {
			if ( Pollido_Security::verify( $parts[0], $parts[1] ) ) {
				return $parts[0];
			}
		}

		return wp_generate_uuid4();
	}

	/**
	 * Builds the signed anonymous identifier cookie header.
	 *
	 * @param string $anonymous_id Anonymous identifier.
	 * @return string
	 */
	private function anonymous_cookie_header( $anonymous_id ) {
		$path  = defined( 'COOKIEPATH' ) && COOKIEPATH ? COOKIEPATH : '/';
		$host  = defined( 'COOKIE_DOMAIN' ) ? (string) COOKIE_DOMAIN : '';
		$value = $anonymous_id . '.' . Pollido_Security::sign( $anonymous_id );

		$parts = array(
			self::ANONYMOUS_COOKIE . '=' . rawurlencode( $value ),
			'Max-Age=31536000',
			'Path=' . $path,
			'SameSite=Lax',
			'HttpOnly',
		);

		if ( '' !== $host ) {
			$parts[] = 'Domain=' . $host;
		}

		if ( is_ssl() ) {
			$parts[] = 'Secure';
		}

		return implode( '; ', $parts );
	}

	/**
	 * Reads and sanitizes a text request parameter.
	 *
	 * @param WP_REST_Request $request REST request.
	 * @param string          $key     Parameter key.
	 * @return string
	 */
	private function request_text( $request, $key ) {
		$value = $request->get_param( $key );

		return is_scalar( $value ) ? sanitize_text_field( (string) $value ) : '';
	}

	/**
	 * Applies a simple per-identifier rate limit.
	 *
	 * @param string $action     Rate-limit bucket.
	 * @param string $identifier Rate-limit identifier.
	 * @param int    $limit      Allowed requests.
	 * @param int    $window     Window in seconds.
	 * @return true|WP_Error
	 */
	private function check_rate_limit( $action, $identifier, $limit, $window ) {
		$key = $action . '|' . $identifier . '|' . wp_salt( 'auth' );

		if ( Pollido_Storage::rate_limit( $key, $limit, $window ) ) {
			return true;
		}

		return new WP_Error(
			'pollido_rate_limited',
			__( 'Too many Pollido requests were sent. Please try again in a moment.', 'pollido' ),
			array( 'status' => 429 )
		);
	}

	/**
	 * Returns the current request IP without trusting proxy headers.
	 *
	 * @return string
	 */
	private function get_request_ip() {
		$remote_ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$remote_ip = filter_var( $remote_ip, FILTER_VALIDATE_IP ) ? $remote_ip : 'unknown';

		if ( 'unknown' === $remote_ip ) {
			return $remote_ip;
		}

		$trusted_cidrs = $this->get_trusted_proxy_cidrs();
		if ( empty( $trusted_cidrs ) || ! $this->is_ip_in_any_cidr( $remote_ip, $trusted_cidrs ) ) {
			return $remote_ip;
		}

		$forwarded_ip = $this->get_forwarded_client_ip( $trusted_cidrs );

		return '' !== $forwarded_ip ? $forwarded_ip : $remote_ip;
	}

	/**
	 * Returns the configured trusted proxy CIDR list.
	 *
	 * @return array<int, string>
	 */
	private function get_trusted_proxy_cidrs() {
		$settings = $this->plugin->get_settings();
		$raw      = isset( $settings['trusted_proxy_cidrs'] ) ? (string) $settings['trusted_proxy_cidrs'] : '';
		$raw      = str_replace( array( "\r\n", "\r" ), "\n", $raw );
		$items    = array_filter( array_map( 'trim', explode( "\n", $raw ) ) );
		$items    = array_slice( array_values( $items ), 0, 50 );

		/**
		 * Filters the CIDR ranges of reverse proxies trusted to supply the
		 * client IP address.
		 *
		 * @param array<int, string>       $items    Trusted CIDR ranges.
		 * @param array<string, mixed> $settings Effective plugin settings.
		 */
		$items = apply_filters( 'pollido_wp_trusted_proxy_cidrs', $items, $settings );
		if ( ! is_array( $items ) ) {
			return array();
		}

		$clean = array();
		foreach ( $items as $item ) {
			if ( is_string( $item ) && '' !== trim( $item ) ) {
				$clean[] = substr( trim( $item ), 0, 64 );
			}
		}

		return array_slice( array_values( array_unique( $clean ) ), 0, 50 );
	}

	/**
	 * Extracts a client IP from trusted forwarding headers.
	 *
	 * @param array<int, string> $trusted_cidrs Trusted proxy CIDR ranges.
	 * @return string
	 */
	private function get_forwarded_client_ip( $trusted_cidrs ) {
		$forwarded_for = isset( $_SERVER['HTTP_X_FORWARDED_FOR'] )
			? substr( sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ), 0, 4096 )
			: '';
		$addresses     = array();

		if ( '' !== $forwarded_for ) {
			foreach ( explode( ',', $forwarded_for ) as $candidate ) {
				$ip = $this->normalize_forwarded_ip( $candidate );
				if ( '' !== $ip ) {
					$addresses[] = $ip;
				}
			}
		}

		if ( empty( $addresses ) ) {
			$forwarded = isset( $_SERVER['HTTP_FORWARDED'] )
				? substr( sanitize_text_field( wp_unslash( $_SERVER['HTTP_FORWARDED'] ) ), 0, 4096 )
				: '';
			$addresses = $this->parse_forwarded_header( $forwarded );
		}

		if ( empty( $addresses ) ) {
			$real_ip = isset( $_SERVER['HTTP_X_REAL_IP'] )
				? $this->normalize_forwarded_ip( sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_REAL_IP'] ) ) )
				: '';
			if ( '' !== $real_ip ) {
				$addresses[] = $real_ip;
			}
		}

		if ( empty( $addresses ) ) {
			return '';
		}

		for ( $index = count( $addresses ) - 1; $index >= 0; $index-- ) {
			if ( ! $this->is_ip_in_any_cidr( $addresses[ $index ], $trusted_cidrs ) ) {
				return $addresses[ $index ];
			}
		}

		return $addresses[0];
	}

	/**
	 * Parses a Forwarded header into client/proxy IP addresses.
	 *
	 * @param string $header Forwarded header value.
	 * @return array<int, string>
	 */
	private function parse_forwarded_header( $header ) {
		$addresses = array();

		foreach ( explode( ',', $header ) as $entry ) {
			foreach ( explode( ';', $entry ) as $part ) {
				$pair = explode( '=', $part, 2 );
				if ( 2 !== count( $pair ) || 'for' !== strtolower( trim( $pair[0] ) ) ) {
					continue;
				}

				$ip = $this->normalize_forwarded_ip( $pair[1] );
				if ( '' !== $ip ) {
					$addresses[] = $ip;
				}
			}
		}

		return $addresses;
	}

	/**
	 * Normalizes an IP from a forwarding header.
	 *
	 * @param string $value Candidate IP value.
	 * @return string
	 */
	private function normalize_forwarded_ip( $value ) {
		$value = trim( (string) $value );
		$value = trim( $value, " \t\"'" );

		if ( '' === $value ) {
			return '';
		}

		if ( '[' === substr( $value, 0, 1 ) ) {
			$closing = strpos( $value, ']' );
			if ( false === $closing ) {
				return '';
			}
			$value = substr( $value, 1, $closing - 1 );
		} elseif ( substr_count( $value, ':' ) === 1 ) {
			$parts = explode( ':', $value, 2 );
			$value = $parts[0];
		}

		return filter_var( $value, FILTER_VALIDATE_IP ) ? $value : '';
	}

	/**
	 * Checks whether an IP belongs to any trusted CIDR range.
	 *
	 * @param string             $ip     IP address.
	 * @param array<int, string> $cidrs  Trusted CIDR ranges.
	 * @return bool
	 */
	private function is_ip_in_any_cidr( $ip, $cidrs ) {
		foreach ( $cidrs as $cidr ) {
			if ( $this->is_ip_in_cidr( $ip, $cidr ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Checks whether an IP belongs to a CIDR range.
	 *
	 * @param string $ip   IP address.
	 * @param string $cidr CIDR range.
	 * @return bool
	 */
	private function is_ip_in_cidr( $ip, $cidr ) {
		$cidr = trim( (string) $cidr );
		if ( false === strpos( $cidr, '/' ) ) {
			return hash_equals( (string) $ip, $cidr );
		}

		$parts = explode( '/', $cidr, 2 );
		$bits  = (int) $parts[1];

		// Validate both addresses first so inet_pton() cannot emit warnings.
		if ( false === filter_var( $ip, FILTER_VALIDATE_IP ) || false === filter_var( $parts[0], FILTER_VALIDATE_IP ) ) {
			return false;
		}

		$ip_bin  = inet_pton( $ip );
		$net_bin = inet_pton( $parts[0] );

		if ( false === $ip_bin || false === $net_bin ) {
			return false;
		}

		$net_is_mapped = 16 === strlen( $net_bin ) &&
			"\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\xff\xff" === substr( $net_bin, 0, 12 );

		$ip_bin  = $this->normalize_packed_ip( $ip_bin );
		$net_bin = $this->normalize_packed_ip( $net_bin );

		if ( $net_is_mapped ) {
			if ( $bits < 96 ) {
				return false;
			}

			$bits -= 96;
		}

		if ( strlen( $ip_bin ) !== strlen( $net_bin ) ) {
			return false;
		}

		$max_bits = strlen( $ip_bin ) * 8;
		if ( $bits < 0 || $bits > $max_bits ) {
			return false;
		}

		$full_bytes = intdiv( $bits, 8 );
		$remaining  = $bits % 8;

		if ( $full_bytes > 0 && substr( $ip_bin, 0, $full_bytes ) !== substr( $net_bin, 0, $full_bytes ) ) {
			return false;
		}

		if ( $remaining > 0 ) {
			$mask = chr( 0xff << ( 8 - $remaining ) & 0xff );
			if ( ( ord( $ip_bin[ $full_bytes ] ) & ord( $mask ) ) !== ( ord( $net_bin[ $full_bytes ] ) & ord( $mask ) ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Converts IPv4-mapped IPv6 bytes to IPv4 bytes.
	 *
	 * @param string $packed Packed IP bytes.
	 * @return string
	 */
	private function normalize_packed_ip( $packed ) {
		if (
			16 === strlen( $packed ) &&
			"\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\xff\xff" === substr( $packed, 0, 12 )
		) {
			return substr( $packed, 12 );
		}

		return $packed;
	}
}
