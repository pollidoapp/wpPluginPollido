<?php
/**
 * Unit tests for the server-preferred userId behaviour.
 *
 * Covers the Sprint 1 hardening rule: a browser-sent userId is only honoured
 * for anonymous visitors, while logged-in users are always attributed to the
 * server-computed wp_<id> identity.
 *
 * @package Pollido
 */

use PHPUnit\Framework\TestCase;

if ( ! defined( 'MINUTE_IN_SECONDS' ) ) {
	define( 'MINUTE_IN_SECONDS', 60 );
}

if ( ! function_exists( 'is_user_logged_in' ) ) {
	/**
	 * Login state controlled by the test.
	 *
	 * @return bool
	 */
	function is_user_logged_in() {
		return ! empty( $GLOBALS['pollido_test_logged_in'] );
	}
}

if ( ! function_exists( 'get_current_user_id' ) ) {
	/**
	 * Current user id controlled by the test.
	 *
	 * @return int
	 */
	function get_current_user_id() {
		return isset( $GLOBALS['pollido_test_current_user_id'] ) ? (int) $GLOBALS['pollido_test_current_user_id'] : 0;
	}
}

if ( ! function_exists( 'get_option' ) ) {
	/**
	 * Options controlled by the test.
	 *
	 * @param string $name    Option name.
	 * @param mixed  $default Fallback value.
	 * @return mixed
	 */
	function get_option( $name, $default = false ) {
		return isset( $GLOBALS['pollido_test_options'][ $name ] ) ? $GLOBALS['pollido_test_options'][ $name ] : $default;
	}
}

if ( ! function_exists( 'apply_filters' ) ) {
	/**
	 * Filter passthrough.
	 *
	 * @param string $tag   Filter name.
	 * @param mixed  $value Filtered value.
	 * @return mixed
	 */
	function apply_filters( $tag, $value ) {
		return $value;
	}
}

if ( ! function_exists( 'sanitize_text_field' ) ) {
	/**
	 * Minimal text field sanitizer.
	 *
	 * @param string $str Raw text.
	 * @return string
	 */
	function sanitize_text_field( $str ) {
		return trim( (string) $str );
	}
}

if ( ! function_exists( 'wp_generate_uuid4' ) ) {
	/**
	 * Deterministic nonce for tests.
	 *
	 * @return string
	 */
	function wp_generate_uuid4() {
		return 'pollido-test-nonce';
	}
}

if ( ! function_exists( 'home_url' ) ) {
	/**
	 * Fixed site URL for tests.
	 *
	 * @param string $path Path suffix.
	 * @return string
	 */
	function home_url( $path = '/' ) {
		return 'https://example.test' . $path;
	}
}

if ( ! function_exists( 'set_url_scheme' ) ) {
	/**
	 * Scheme passthrough.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	function set_url_scheme( $url ) {
		return $url;
	}
}

if ( ! function_exists( 'wp_parse_url' ) ) {
	/**
	 * URL parser wrapper.
	 *
	 * @param string $url       URL.
	 * @param int    $component Component to extract.
	 * @return mixed
	 */
	function wp_parse_url( $url, $component = -1 ) {
		return parse_url( $url, $component );
	}
}

if ( ! function_exists( 'esc_url_raw' ) ) {
	/**
	 * URL escaper passthrough.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	function esc_url_raw( $url ) {
		return $url;
	}
}

require_once __DIR__ . '/../includes/class-pollido-plugin.php';

/**
 * Covers the identity rules applied when a page context is created.
 */
class UserIdentityTest extends TestCase {

	/**
	 * Resets the test doubles before every test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$GLOBALS['pollido_test_logged_in']       = false;
		$GLOBALS['pollido_test_current_user_id'] = 0;
		$GLOBALS['pollido_test_options']         = array(
			'pollido_settings' => Pollido_Plugin::default_settings(),
		);
	}

	/**
	 * Builds a page context and returns the decoded token payload.
	 *
	 * @param string $user_id Client-supplied user identifier.
	 * @return array<string, mixed>
	 */
	private function page_context_payload( $user_id ) {
		$plugin = new Pollido_Plugin();

		$result = $plugin->create_page_context( '/products', 'Products', 'anon-1', '', $user_id );

		$decoded = Pollido_Security::verify_token( $result['token'] );

		$this->assertIsArray( $decoded );

		return $decoded;
	}

	/**
	 * Anonymous visitors keep the client-supplied userId (manual identify).
	 *
	 * @return void
	 */
	public function test_anonymous_visitor_keeps_client_user_id() {
		$GLOBALS['pollido_test_logged_in'] = false;

		$payload = $this->page_context_payload( 'client-42' );

		$this->assertSame( 'page-context', $payload['scope'] );
		$this->assertSame( 'client-42', $payload['userId'] );
		$this->assertSame( 0, $payload['loginState'] );
	}

	/**
	 * Logged-in users are attributed to the server identity, not the client value.
	 *
	 * @return void
	 */
	public function test_logged_in_user_prefers_server_identity() {
		$GLOBALS['pollido_test_logged_in']       = true;
		$GLOBALS['pollido_test_current_user_id'] = 7;

		$payload = $this->page_context_payload( 'client-42' );

		$this->assertSame( 'wp_7', $payload['userId'] );
		$this->assertSame( 1, $payload['loginState'] );
	}

	/**
	 * A logged-in user without a client-supplied userId still gets the server identity.
	 *
	 * @return void
	 */
	public function test_logged_in_user_without_client_user_id_uses_server_identity() {
		$GLOBALS['pollido_test_logged_in']       = true;
		$GLOBALS['pollido_test_current_user_id'] = 7;

		$payload = $this->page_context_payload( '' );

		$this->assertSame( 'wp_7', $payload['userId'] );
	}

	/**
	 * Anonymous visitors without a userId stay anonymous.
	 *
	 * @return void
	 */
	public function test_anonymous_visitor_without_user_id_stays_anonymous() {
		$GLOBALS['pollido_test_logged_in'] = false;

		$payload = $this->page_context_payload( '' );

		$this->assertSame( '', $payload['userId'] );
		$this->assertSame( 0, $payload['loginState'] );
	}
}