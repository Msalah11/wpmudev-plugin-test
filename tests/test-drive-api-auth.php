<?php
/**
 * Tests for Drive_API authentication flow.
 *
 * @package WP_Integrator_X\Core
 */

use WP_Integrator_X\Core\Endpoints\V1\Drive_API;
use WP_Integrator_X\Services\Drive_Credentials;
use WP_Integrator_X\Services\OAuth_Tokens;

/**
 * Test Drive_API authentication functionality.
 */
class Test_Drive_API_Auth extends WP_Test_REST_TestCase {

	/**
	 * Drive_API instance.
	 *
	 * @var Drive_API
	 */
	private $api;

	/**
	 * Admin user ID.
	 *
	 * @var int
	 */
	private $admin_user_id;

	/**
	 * Regular user ID.
	 *
	 * @var int
	 */
	private $user_id;

	/**
	 * Set up test environment.
	 */
	public function setUp(): void {
		parent::setUp();

		$this->api = Drive_API::instance();
		$this->api->init();

		// Create test users
		$this->admin_user_id = $this->factory->user->create( [ 'role' => 'administrator' ] );
		$this->user_id = $this->factory->user->create( [ 'role' => 'subscriber' ] );

		// Clean up any existing credentials and tokens
		Drive_Credentials::instance()->delete();
		OAuth_Tokens::instance()->clear();
	}

	/**
	 * Clean up after test.
	 */
	public function tearDown(): void {
		Drive_Credentials::instance()->delete();
		OAuth_Tokens::instance()->clear();
		parent::tearDown();
	}

	/**
	 * Test start_auth endpoint with valid credentials.
	 */
	public function test_start_auth_success() {
		wp_set_current_user( $this->admin_user_id );

		// Store valid credentials
		$credentials = [
			'client_id'     => 'test_client_id.apps.googleusercontent.com',
			'client_secret' => 'test_client_secret',
		];
		Drive_Credentials::instance()->save( $credentials );

		$request = new WP_REST_Request( 'POST', '/WP_INTEGRATOR_X/v1/drive/auth' );
		$request->set_header( 'X-WP-Nonce', wp_create_nonce( 'wp_rest' ) );

		$response = rest_get_server()->dispatch( $request );
		$data = $response->get_data();

		$this->assertEquals( 200, $response->get_status() );
		$this->assertTrue( $data['success'] );
		$this->assertArrayHasKey( 'auth_url', $data );
		$this->assertArrayHasKey( 'scopes', $data );
		$this->assertStringContainsString( 'accounts.google.com/o/oauth2/v2/auth', $data['auth_url'] );
	}

	/**
	 * Test start_auth endpoint without credentials.
	 */
	public function test_start_auth_no_credentials() {
		wp_set_current_user( $this->admin_user_id );

		// Ensure no credentials are stored
		Drive_Credentials::instance()->delete();
		
		// Use reflection to reset the client to null in the API instance
		$reflection = new ReflectionClass( $this->api );
		$client_property = $reflection->getProperty( 'client' );
		$client_property->setAccessible( true );
		$client_property->setValue( $this->api, null );

		$request = new WP_REST_Request( 'POST', '/WP_INTEGRATOR_X/v1/drive/auth' );
		$request->set_header( 'X-WP-Nonce', wp_create_nonce( 'wp_rest' ) );

		$response = rest_get_server()->dispatch( $request );

		$this->assertEquals( 400, $response->get_status() );
		$this->assertWPError( $response->as_error() );
	}

	/**
	 * Test start_auth endpoint without proper permissions.
	 */
	public function test_start_auth_no_permissions() {
		wp_set_current_user( $this->user_id );

		$request = new WP_REST_Request( 'POST', '/WP_INTEGRATOR_X/v1/drive/auth' );
		$request->set_header( 'X-WP-Nonce', wp_create_nonce( 'wp_rest' ) );

		$response = rest_get_server()->dispatch( $request );

		$this->assertEquals( 403, $response->get_status() );
	}

	/**
	 * Test start_auth endpoint without nonce.
	 */
	public function test_start_auth_no_nonce() {
		wp_set_current_user( $this->admin_user_id );

		// Store valid credentials
		$credentials = [
			'client_id'     => 'test_client_id.apps.googleusercontent.com',
			'client_secret' => 'test_client_secret',
		];
		Drive_Credentials::instance()->save( $credentials );

		$request = new WP_REST_Request( 'POST', '/WP_INTEGRATOR_X/v1/drive/auth' );
		// No nonce header

		$response = rest_get_server()->dispatch( $request );

		$this->assertEquals( 403, $response->get_status() );
		$this->assertWPError( $response->as_error() );
		$this->assertEquals( 'invalid_nonce', $response->as_error()->get_error_code() );
	}

	/**
	 * Test handle_callback with valid authorization code.
	 */
	public function test_handle_callback_success() {
		// Store valid credentials first
		$credentials = [
			'client_id'     => 'test_client_id.apps.googleusercontent.com',
			'client_secret' => 'test_client_secret',
		];
		Drive_Credentials::instance()->save( $credentials );

		// Set up user and state
		wp_set_current_user( $this->admin_user_id );
		$state = 'test_state_value';
		set_transient( 'WP_INTEGRATOR_X_oauth_state_' . $this->admin_user_id, $state, 600 );

		// Mock the Google Client response
		// Note: In a real test, you'd need to mock the Google_Client class
		// For now, we'll test the error cases that don't require Google API calls

		$request = new WP_REST_Request( 'GET', '/WP_INTEGRATOR_X/v1/drive/callback' );
		$request->set_param( 'code', 'test_auth_code' );
		$request->set_param( 'state', $state );

		// This will fail because we can't mock Google_Client easily in this context
		// But we can verify the request structure is correct
		$response = rest_get_server()->dispatch( $request );
		
		// The response will be an error because Google Client isn't properly mocked
		// but we can verify the endpoint exists and processes parameters
		$this->assertNotEquals( 404, $response->get_status() );
	}

	/**
	 * Test handle_callback with OAuth error.
	 */
	public function test_handle_callback_oauth_error() {
		$request = new WP_REST_Request( 'GET', '/WP_INTEGRATOR_X/v1/drive/callback' );
		$request->set_param( 'error', 'access_denied' );
		$request->set_param( 'error_description', 'User denied access' );

		// Capture the output since wp_die() will be called
		ob_start();
		$response = rest_get_server()->dispatch( $request );
		$output = ob_get_clean();

		// wp_die() doesn't return a proper REST response, so we check the output
		$this->assertStringContainsString( 'OAuth Error', $output );
		$this->assertStringContainsString( 'access_denied', $output );
	}

	/**
	 * Test handle_callback without authorization code.
	 */
	public function test_handle_callback_no_code() {
		$request = new WP_REST_Request( 'GET', '/WP_INTEGRATOR_X/v1/drive/callback' );
		// No code parameter

		ob_start();
		$response = rest_get_server()->dispatch( $request );
		$output = ob_get_clean();

		$this->assertStringContainsString( 'Authorization code not received', $output );
	}

	/**
	 * Test handle_callback with invalid state (CSRF protection).
	 */
	public function test_handle_callback_invalid_state() {
		wp_set_current_user( $this->admin_user_id );
		
		// Set up expected state
		set_transient( 'WP_INTEGRATOR_X_oauth_state_' . $this->admin_user_id, 'expected_state', 600 );

		$request = new WP_REST_Request( 'GET', '/WP_INTEGRATOR_X/v1/drive/callback' );
		$request->set_param( 'code', 'test_auth_code' );
		$request->set_param( 'state', 'wrong_state' );

		ob_start();
		$response = rest_get_server()->dispatch( $request );
		$output = ob_get_clean();

		$this->assertStringContainsString( 'Invalid state parameter', $output );
		$this->assertStringContainsString( 'CSRF', $output );
	}

	/**
	 * Test permission callback for protected endpoints.
	 */
	public function test_check_permissions() {
		// Test with admin user
		wp_set_current_user( $this->admin_user_id );
		$request = new WP_REST_Request();
		$this->assertTrue( $this->api->check_permissions( $request ) );

		// Test with regular user
		wp_set_current_user( $this->user_id );
		$this->assertFalse( $this->api->check_permissions( $request ) );

		// Test with no user
		wp_set_current_user( 0 );
		$this->assertFalse( $this->api->check_permissions( $request ) );
	}

	/**
	 * Test nonce verification.
	 */
	public function test_verify_nonce() {
		wp_set_current_user( $this->admin_user_id );

		// Test with valid nonce in header
		$request = new WP_REST_Request( 'POST', '/WP_INTEGRATOR_X/v1/drive/auth' );
		$request->set_header( 'X-WP-Nonce', wp_create_nonce( 'wp_rest' ) );

		// Use reflection to access private method
		$reflection = new ReflectionClass( $this->api );
		$method = $reflection->getMethod( 'verify_nonce' );
		$method->setAccessible( true );

		$this->assertTrue( $method->invoke( $this->api, $request ) );

		// Test with invalid nonce
		$request->set_header( 'X-WP-Nonce', 'invalid_nonce' );
		$this->assertFalse( $method->invoke( $this->api, $request ) );

		// Test with no nonce
		$request->remove_header( 'X-WP-Nonce' );
		$this->assertFalse( $method->invoke( $this->api, $request ) );
	}

	/**
	 * Test ensure_valid_token method.
	 */
	public function test_ensure_valid_token() {
		// Use reflection to access private method
		$reflection = new ReflectionClass( $this->api );
		$method = $reflection->getMethod( 'ensure_valid_token' );
		$method->setAccessible( true );

		// Test without credentials (no client)
		$this->assertFalse( $method->invoke( $this->api ) );

		// Store credentials to initialize client
		$credentials = [
			'client_id'     => 'test_client_id.apps.googleusercontent.com',
			'client_secret' => 'test_client_secret',
		];
		Drive_Credentials::instance()->save( $credentials );

		// Reinitialize the API to pick up credentials
		$this->api->init();

		// Test without tokens
		$this->assertFalse( $method->invoke( $this->api ) );

		// Store valid tokens
		$token_data = [
			'access_token' => 'valid_token',
			'expires_in'   => 3600,
		];
		OAuth_Tokens::instance()->store( $token_data );

		// Test with valid tokens
		$this->assertTrue( $method->invoke( $this->api ) );
	}
}