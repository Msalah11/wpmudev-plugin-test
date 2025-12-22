<?php
/**
 * Tests for OAuth_Tokens class.
 *
 * @package WP_Integrator_X\Core
 */

use WP_Integrator_X\Services\OAuth_Tokens;

/**
 * Test OAuth_Tokens functionality.
 */
class Test_OAuth_Tokens extends WP_UnitTestCase {

	/**
	 * OAuth_Tokens instance.
	 *
	 * @var OAuth_Tokens
	 */
	private $tokens_service;

	/**
	 * Mock Google Client.
	 *
	 * @var PHPUnit\Framework\MockObject\MockObject
	 */
	private $mock_client;

	/**
	 * Set up test environment.
	 */
	public function setUp(): void {
		parent::setUp();

		$this->tokens_service = OAuth_Tokens::instance();
		
		// Create mock Google Client
		$this->mock_client = $this->createMock( Google_Client::class );
		$this->tokens_service->set_client( $this->mock_client );

		// Clean up any existing tokens
		$this->tokens_service->clear();
	}

	/**
	 * Clean up after test.
	 */
	public function tearDown(): void {
		$this->tokens_service->clear();
		parent::tearDown();
	}

	/**
	 * Test storing tokens.
	 */
	public function test_store_tokens() {
		$token_data = [
			'access_token'  => 'test_access_token',
			'refresh_token' => 'test_refresh_token',
			'expires_in'    => 3600,
			'token_type'    => 'Bearer',
		];

		$result = $this->tokens_service->store( $token_data );
		$this->assertTrue( $result );

		// Verify tokens are stored
		$stored_token = $this->tokens_service->get_access_token();
		$this->assertIsArray( $stored_token );
		$this->assertEquals( 'test_access_token', $stored_token['access_token'] );

		$refresh_token = $this->tokens_service->get_refresh_token();
		$this->assertEquals( 'test_refresh_token', $refresh_token );
	}

	/**
	 * Test storing invalid token data.
	 */
	public function test_store_invalid_tokens() {
		$result = $this->tokens_service->store( null );
		$this->assertFalse( $result );

		$result = $this->tokens_service->store( 'invalid' );
		$this->assertFalse( $result );

		$result = $this->tokens_service->store( [] );
		$this->assertFalse( $result );
	}

	/**
	 * Test getting access token when none exists.
	 */
	public function test_get_access_token_none_exists() {
		$token = $this->tokens_service->get_access_token();
		$this->assertFalse( $token );
	}

	/**
	 * Test getting refresh token when none exists.
	 */
	public function test_get_refresh_token_none_exists() {
		$token = $this->tokens_service->get_refresh_token();
		$this->assertFalse( $token );
	}

	/**
	 * Test token expiration check.
	 */
	public function test_is_expired() {
		// No token should be considered expired
		$this->assertTrue( $this->tokens_service->is_expired() );

		// Store a token that expires in the future
		$token_data = [
			'access_token' => 'test_token',
			'expires_in'   => 3600, // 1 hour
		];
		$this->tokens_service->store( $token_data );

		// Should not be expired
		$this->assertFalse( $this->tokens_service->is_expired() );

		// Manually set expiration to past
		update_option( 'WP_INTEGRATOR_X_drive_token_expires', time() - 100 );
		$this->assertTrue( $this->tokens_service->is_expired() );
	}

	/**
	 * Test token refresh success.
	 */
	public function test_refresh_success() {
		// Store initial tokens
		$token_data = [
			'access_token'  => 'old_token',
			'refresh_token' => 'refresh_token',
			'expires_in'    => 3600,
		];
		$this->tokens_service->store( $token_data );

		// Mock successful refresh
		$new_token_data = [
			'access_token' => 'new_token',
			'expires_in'   => 3600,
		];

		$this->mock_client->expects( $this->once() )
			->method( 'fetchAccessTokenWithRefreshToken' )
			->with( 'refresh_token' )
			->willReturn( $new_token_data );

		$result = $this->tokens_service->refresh();
		$this->assertTrue( $result );

		// Verify new token is stored
		$stored_token = $this->tokens_service->get_access_token();
		$this->assertEquals( 'new_token', $stored_token['access_token'] );
	}

	/**
	 * Test token refresh failure.
	 */
	public function test_refresh_failure() {
		// Store initial tokens
		$token_data = [
			'access_token'  => 'old_token',
			'refresh_token' => 'refresh_token',
			'expires_in'    => 3600,
		];
		$this->tokens_service->store( $token_data );

		// Mock failed refresh
		$error_response = [
			'error' => 'invalid_grant',
			'error_description' => 'Token has been expired or revoked.',
		];

		$this->mock_client->expects( $this->once() )
			->method( 'fetchAccessTokenWithRefreshToken' )
			->with( 'refresh_token' )
			->willReturn( $error_response );

		$result = $this->tokens_service->refresh();
		$this->assertWPError( $result );
		$this->assertEquals( 'refresh_failed', $result->get_error_code() );
	}

	/**
	 * Test refresh without refresh token.
	 */
	public function test_refresh_no_refresh_token() {
		$result = $this->tokens_service->refresh();
		$this->assertWPError( $result );
		$this->assertEquals( 'no_refresh_token', $result->get_error_code() );
	}

	/**
	 * Test refresh without client.
	 */
	public function test_refresh_no_client() {
		// Use reflection to reset the client to null
		$tokens_service = OAuth_Tokens::instance();
		$reflection = new ReflectionClass( $tokens_service );
		$client_property = $reflection->getProperty( 'client' );
		$client_property->setAccessible( true );
		$client_property->setValue( $tokens_service, null );
		
		$result = $tokens_service->refresh();
		$this->assertWPError( $result );
		$this->assertEquals( 'no_client', $result->get_error_code() );
	}

	/**
	 * Test has_valid_tokens with valid non-expired tokens.
	 */
	public function test_has_valid_tokens_success() {
		$token_data = [
			'access_token' => 'valid_token',
			'expires_in'   => 3600,
		];
		$this->tokens_service->store( $token_data );

		$this->assertTrue( $this->tokens_service->has_valid_tokens() );
	}

	/**
	 * Test has_valid_tokens with no tokens.
	 */
	public function test_has_valid_tokens_no_tokens() {
		$this->assertFalse( $this->tokens_service->has_valid_tokens() );
	}

	/**
	 * Test has_valid_tokens with expired tokens but valid refresh.
	 */
	public function test_has_valid_tokens_expired_but_refreshable() {
		// Store expired tokens with refresh token
		$token_data = [
			'access_token'  => 'expired_token',
			'refresh_token' => 'refresh_token',
			'expires_in'    => -100, // Already expired
		];
		$this->tokens_service->store( $token_data );

		// Mock successful refresh
		$new_token_data = [
			'access_token' => 'new_token',
			'expires_in'   => 3600,
		];

		$this->mock_client->expects( $this->once() )
			->method( 'fetchAccessTokenWithRefreshToken' )
			->willReturn( $new_token_data );

		$this->assertTrue( $this->tokens_service->has_valid_tokens() );
	}

	/**
	 * Test token revocation.
	 */
	public function test_revoke() {
		// Store tokens
		$token_data = [
			'access_token'  => 'token_to_revoke',
			'refresh_token' => 'refresh_token',
			'expires_in'    => 3600,
		];
		$this->tokens_service->store( $token_data );

		// Mock revoke call
		$this->mock_client->expects( $this->once() )
			->method( 'revokeToken' )
			->with( 'token_to_revoke' );

		$result = $this->tokens_service->revoke();
		$this->assertTrue( $result );

		// Verify tokens are cleared
		$this->assertFalse( $this->tokens_service->get_access_token() );
		$this->assertFalse( $this->tokens_service->get_refresh_token() );
	}

	/**
	 * Test clearing tokens.
	 */
	public function test_clear() {
		// Store tokens
		$token_data = [
			'access_token'  => 'token_to_clear',
			'refresh_token' => 'refresh_token',
			'expires_in'    => 3600,
		];
		$this->tokens_service->store( $token_data );

		$result = $this->tokens_service->clear();
		$this->assertTrue( $result );

		// Verify tokens are cleared
		$this->assertFalse( $this->tokens_service->get_access_token() );
		$this->assertFalse( $this->tokens_service->get_refresh_token() );
		$this->assertFalse( $this->tokens_service->get_expires_at() );
	}

	/**
	 * Test get expires at.
	 */
	public function test_get_expires_at() {
		$this->assertFalse( $this->tokens_service->get_expires_at() );

		$token_data = [
			'access_token' => 'test_token',
			'expires_in'   => 3600,
		];
		$this->tokens_service->store( $token_data );

		$expires_at = $this->tokens_service->get_expires_at();
		$this->assertIsInt( $expires_at );
		$this->assertGreaterThan( time(), $expires_at );
	}
}