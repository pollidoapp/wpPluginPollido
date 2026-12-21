<?php
/**
 * PHPUnit bootstrap for unit tests that do not require a WordPress install.
 *
 * Only the WordPress functions used by the classes under test are stubbed.
 *
 * @package Pollido
 */

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/../' );
}

if ( ! class_exists( 'WP_Error' ) ) {
	/**
	 * Minimal WP_Error stand-in for unit tests.
	 */
	class WP_Error {

		/**
		 * Error code.
		 *
		 * @var string
		 */
		private $code;

		/**
		 * Error message.
		 *
		 * @var string
		 */
		private $message;

		/**
		 * Error data.
		 *
		 * @var mixed
		 */
		private $data;

		/**
		 * Constructor.
		 *
		 * @param string $code    Error code.
		 * @param string $message Error message.
		 * @param mixed  $data    Optional error data.
		 */
		public function __construct( $code = '', $message = '', $data = '' ) {
			$this->code    = (string) $code;
			$this->message = (string) $message;
			$this->data    = $data;
		}

		/**
		 * Returns the error code.
		 *
		 * @return string
		 */
		public function get_error_code() {
			return $this->code;
		}

		/**
		 * Returns the error message.
		 *
		 * @return string
		 */
		public function get_error_message() {
			return $this->message;
		}

		/**
		 * Returns the error data.
		 *
		 * @return mixed
		 */
		public function get_error_data() {
			return $this->data;
		}
	}
}

if ( ! function_exists( 'wp_json_encode' ) ) {
	/**
	 * JSON encode helper.
	 *
	 * @param mixed $data Data to encode.
	 * @return string|false
	 */
	function wp_json_encode( $data ) {
		return json_encode( $data );
	}
}

if ( ! function_exists( 'wp_salt' ) ) {
	/**
	 * Deterministic salt for tests.
	 *
	 * @param string $scheme Salt scheme.
	 * @return string
	 */
	function wp_salt( $scheme = 'auth' ) {
		return 'pollido-test-salt-' . $scheme;
	}
}

if ( ! function_exists( '__' ) ) {
	/**
	 * Translation passthrough.
	 *
	 * @param string $text   Text.
	 * @param string $domain Text domain.
	 * @return string
	 */
	function __( $text, $domain = 'default' ) {
		return $text;
	}
}

if ( ! function_exists( 'get_current_blog_id' ) ) {
	/**
	 * Current site id.
	 *
	 * @return int
	 */
	function get_current_blog_id() {
		return 1;
	}
}

if ( ! function_exists( 'get_current_network_id' ) ) {
	/**
	 * Current network id.
	 *
	 * @return int
	 */
	function get_current_network_id() {
		return 1;
	}
}

require_once __DIR__ . '/../includes/class-pollido-security.php';
require_once __DIR__ . '/../includes/class-pollido-standard-events.php';
