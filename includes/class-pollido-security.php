<?php
/**
 * Signed context and capability helpers.
 *
 * @package Pollido
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Creates and verifies HMAC-signed short-lived tokens.
 */
class Pollido_Security {

	/**
	 * Creates a signed, URL-safe token.
	 *
	 * @param array<string, mixed> $payload Token payload.
	 * @return string
	 */
	public static function create_token( array $payload ) {
		$json      = (string) wp_json_encode( $payload );
		$encoded   = self::base64url_encode( $json );
		$signature = self::sign_token( $encoded );

		return $encoded . '.' . $signature;
	}

	/**
	 * Verifies a signed token and returns its payload.
	 *
	 * @param string $token Signed token.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function verify_token( $token ) {
		if ( ! is_string( $token ) || strlen( $token ) > 8192 ) {
			return new WP_Error(
				'pollido_invalid_signed_token',
				__( 'Geçersiz Pollido imza token\'ı.', 'pollido' ),
				array( 'status' => 403 )
			);
		}

		$parts = explode( '.', $token );
		if ( 2 !== count( $parts ) || '' === $parts[0] || '' === $parts[1] ) {
			return new WP_Error(
				'pollido_invalid_signed_token',
				__( 'Geçersiz Pollido imza token\'ı.', 'pollido' ),
				array( 'status' => 403 )
			);
		}

		$expected = self::sign_token( $parts[0] );
		if ( ! hash_equals( $expected, $parts[1] ) ) {
			return new WP_Error(
				'pollido_invalid_signed_token',
				__( 'Geçersiz Pollido imza token\'ı.', 'pollido' ),
				array( 'status' => 403 )
			);
		}

		$json = self::base64url_decode( $parts[0] );
		if ( false === $json ) {
			return new WP_Error(
				'pollido_invalid_signed_token',
				__( 'Geçersiz Pollido imza token\'ı.', 'pollido' ),
				array( 'status' => 403 )
			);
		}

		$payload = json_decode( $json, true );
		if ( ! is_array( $payload ) ) {
			return new WP_Error(
				'pollido_invalid_signed_token',
				__( 'Geçersiz Pollido imza token\'ı.', 'pollido' ),
				array( 'status' => 403 )
			);
		}

		$scope = isset( $payload['scope'] ) ? (string) $payload['scope'] : '';
		if ( ! empty( $payload['exp'] ) ) {
			if ( ! is_numeric( $payload['exp'] ) || (int) $payload['exp'] < time() ) {
				return new WP_Error(
					'pollido_expired_signed_token',
					__( 'Pollido istek bağlamının süresi doldu.', 'pollido' ),
					array( 'status' => 403 )
				);
			}
		} elseif ( 'page-assertion' !== $scope ) {
			return new WP_Error(
				'pollido_expired_signed_token',
				__( 'Pollido istek bağlamının süresi doldu.', 'pollido' ),
				array( 'status' => 403 )
			);
		}

		return $payload;
	}

	/**
	 * Signs a token payload with a key scoped to the current site.
	 *
	 * @param string $value Value to sign.
	 * @return string
	 */
	private static function sign_token( string $value ) {
		return self::base64url_encode(
			hash_hmac( 'sha256', (string) $value, self::token_signing_key(), true )
		);
	}

	/**
	 * Returns the current site's token-signing key.
	 *
	 * @return string
	 */
	private static function token_signing_key() {
		$site_id    = function_exists( 'get_current_blog_id' ) ? (int) get_current_blog_id() : 0;
		$network_id = function_exists( 'get_current_network_id' ) ? (int) get_current_network_id() : 0;

		return hash_hmac(
			'sha256',
			'pollido-token|' . $network_id . '|' . $site_id,
			wp_salt( 'auth' ),
			true
		);
	}

	/**
	 * Signs an arbitrary value.
	 *
	 * @param string $value Value to sign.
	 * @return string
	 */
	public static function sign( string $value ) {
		return self::base64url_encode(
			hash_hmac( 'sha256', (string) $value, wp_salt( 'auth' ), true )
		);
	}

	/**
	 * Verifies a signed value.
	 *
	 * @param string $value    Value to verify.
	 * @param string $expected Expected signature.
	 * @return bool
	 */
	public static function verify( string $value, string $expected ) {
		if ( '' === $expected ) {
			return false;
		}

		return hash_equals( self::sign( $value ), $expected );
	}

	/**
	 * Encodes bytes using URL-safe base64.
	 *
	 * @param string $value Raw value.
	 * @return string
	 */
	private static function base64url_encode( string $value ) {
		return rtrim( strtr( base64_encode( $value ), '+/', '-_' ), '=' );
	}

	/**
	 * Decodes URL-safe base64.
	 *
	 * @param string $value Encoded value.
	 * @return string|false
	 */
	private static function base64url_decode( string $value ) {
		$padding = strlen( $value ) % 4;
		if ( $padding > 0 ) {
			$value .= str_repeat( '=', 4 - $padding );
		}

		return base64_decode( strtr( $value, '-_', '+/' ), true );
	}
}
