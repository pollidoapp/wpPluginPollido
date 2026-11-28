<?php
/**
 * Unit tests for the signed-token helpers.
 *
 * @package Pollido
 */

use PHPUnit\Framework\TestCase;

/**
 * Covers token signing, verification, expiry and tamper detection.
 */
class SecurityTest extends TestCase {

	/**
	 * Builds a token and verifies the payload round-trips.
	 */
	public function test_create_and_verify_round_trip() {
		$payload = array(
			'scope'       => 'page-context',
			'path'        => '/ornek',
			'nonce'       => 'abc123',
			'eligible'    => true,
			'anonymousId' => 'anon-1',
			'exp'         => time() + 300,
		);

		$token   = Pollido_Security::create_token( $payload );
		$decoded = Pollido_Security::verify_token( $token );

		$this->assertIsArray( $decoded );
		$this->assertSame( 'page-context', $decoded['scope'] );
		$this->assertSame( '/ornek', $decoded['path'] );
		$this->assertSame( 'abc123', $decoded['nonce'] );
	}

	/**
	 * Modifying the payload invalidates the signature.
	 */
	public function test_tampered_payload_is_rejected() {
		$token = Pollido_Security::create_token(
			array(
				'scope' => 'page-context',
				'exp'   => time() + 300,
			)
		);

		list( $payload, $signature ) = explode( '.', $token, 2 );
		$tampered                    = rtrim( strtr( base64_encode( '{"scope":"evil"}' ), '+/', '-_' ), '=' );

		$result = Pollido_Security::verify_token( $tampered . '.' . $signature );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'pollido_invalid_signed_token', $result->get_error_code() );
	}

	/**
	 * Modifying the signature invalidates the token.
	 */
	public function test_tampered_signature_is_rejected() {
		$token = Pollido_Security::create_token(
			array(
				'scope' => 'page-context',
				'exp'   => time() + 300,
			)
		);

		list( $payload, $signature ) = explode( '.', $token, 2 );
		$signature[0]                = ( 'A' === $signature[0] ) ? 'B' : 'A';

		$result = Pollido_Security::verify_token( $payload . '.' . $signature );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'pollido_invalid_signed_token', $result->get_error_code() );
	}

	/**
	 * Structurally invalid tokens are rejected.
	 *
	 * @dataProvider malformed_token_provider
	 *
	 * @param mixed $token Invalid token.
	 */
	public function test_malformed_token_is_rejected( $token ) {
		$result = Pollido_Security::verify_token( $token );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'pollido_invalid_signed_token', $result->get_error_code() );
	}

	/**
	 * Provides malformed tokens.
	 *
	 * @return array<string, array{0: mixed}>
	 */
	public function malformed_token_provider() {
		return array(
			'empty string'     => array( '' ),
			'no separator'     => array( 'abcdef' ),
			'too many parts'   => array( 'a.b.c' ),
			'empty payload'    => array( '.signature' ),
			'empty signature'  => array( 'payload.' ),
			'non string value' => array( null ),
			'oversized token'  => array( str_repeat( 'a', 9000 ) ),
		);
	}

	/**
	 * Expired tokens are rejected.
	 */
	public function test_expired_token_is_rejected() {
		$token = Pollido_Security::create_token(
			array(
				'scope' => 'page-context',
				'exp'   => time() - 10,
			)
		);

		$result = Pollido_Security::verify_token( $token );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'pollido_expired_signed_token', $result->get_error_code() );
	}

	/**
	 * Page assertions are allowed to omit an expiry.
	 */
	public function test_page_assertion_without_expiry_is_accepted() {
		$token   = Pollido_Security::create_token( array( 'scope' => 'page-assertion' ) );
		$decoded = Pollido_Security::verify_token( $token );

		$this->assertIsArray( $decoded );
		$this->assertSame( 'page-assertion', $decoded['scope'] );
	}

	/**
	 * Other scopes must carry an expiry.
	 */
	public function test_other_scopes_require_expiry() {
		$token  = Pollido_Security::create_token( array( 'scope' => 'tracking' ) );
		$result = Pollido_Security::verify_token( $token );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'pollido_expired_signed_token', $result->get_error_code() );
	}

	/**
	 * Sign/verify helper detects changes.
	 */
	public function test_sign_and_verify() {
		$signature = Pollido_Security::sign( 'merhaba' );

		$this->assertTrue( Pollido_Security::verify( 'merhaba', $signature ) );
		$this->assertFalse( Pollido_Security::verify( 'baska', $signature ) );
		$this->assertFalse( Pollido_Security::verify( 'merhaba', '' ) );
	}
}
