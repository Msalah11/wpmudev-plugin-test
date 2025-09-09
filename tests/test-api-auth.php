<?php
/**
 * Unit tests for Drive API authentication endpoints.
 *
 * @package WPMUDEV\PluginTest\Tests
 */

use WPMUDEV\PluginTest\Endpoints\V1\Drive_API;
use WPMUDEV\PluginTest\Services\Drive_Credentials;

/**
 * Test Drive API authentication functionality.
 */
class Test_API_Auth extends WP_Test_REST_TestCase {

	/**
	 * Drive_API instance.
	 *
	 * @var Drive_API
	 */
	private $api;

	/**
	 * Drive_Credentials instance.
	 *
	 * @var Drive_Credentials
	 */
	private $credentials_service;

	/**
	 * Test user ID with admin privileges.
	 *
	 * @var int
	 */
	private $admin_user_id;

	/**
	 * Set up test environment.
	 */
	public function setUp() {
		parent::setUp();
		
		$this->api = Drive_API::instance();
		$this->credentials_service = Drive_Credentials::instance();
		
		// Create test user
		$this->admin_user_id = $this->factory->user->create( array( 'role' => 'administrator' ) );
		
		// Initialize the API
		$this->api->init();
		
		// Clean up any existing credentials
		$this->credentials_service->delete();
	}

	/**
	 * Clean up after tests.
	 */
	public function tearDown() {
		// Clean up test credentials
		$this->credentials_service->delete();
		parent::tearDown();
	}

	/**
	 * Test that save-credentials endpoint exists and is properly registered.
	 */
	public function test_save_credentials_endpoint_exists() {
		$request = new WP_REST_Request( 'POST', '/wpmudev/v1/drive/save-credentials' );
		$response = rest_get_server()->dispatch( $request );
		
		// Should not be "not found" error - endpoint should exist
		$this->assertNotEquals( 'rest_no_route', $response->get_error_code() );
	}

	/**
	 * Test that auth endpoint exists and is properly registered.
	 */
	public function test_auth_endpoint_exists() {
		$request = new WP_REST_Request( 'POST', '/wpmudev/v1/drive/auth' );
		$response = rest_get_server()->dispatch( $request );
		
		// Should not be "not found" error - endpoint should exist
		$this->assertNotEquals( 'rest_no_route', $response->get_error_code() );
	}

	/**
	 * Test that callback endpoint exists and is properly registered.
	 */
	public function test_callback_endpoint_exists() {
		$request = new WP_REST_Request( 'GET', '/wpmudev/v1/drive/callback' );
		$response = rest_get_server()->dispatch( $request );
		
		// Should not be "not found" error - endpoint should exist
		$this->assertNotEquals( 'rest_no_route', $response->get_error_code() );
	}

	/**
	 * Test that files endpoint exists and is properly registered.
	 */
	public function test_files_endpoint_exists() {
		$request = new WP_REST_Request( 'GET', '/wpmudev/v1/drive/files' );
		$response = rest_get_server()->dispatch( $request );
		
		// Should not be "not found" error - endpoint should exist
		$this->assertNotEquals( 'rest_no_route', $response->get_error_code() );
	}

	/**
	 * Test authentication flow without credentials.
	 */
	public function test_auth_without_credentials() {
		wp_set_current_user( $this->admin_user_id );
		
		$request = new WP_REST_Request( 'POST', '/wpmudev/v1/drive/auth' );
		$response = rest_get_server()->dispatch( $request );
		
		// Should return error when no credentials are configured
		$this->assertWPError( $response );
		$this->assertEquals( 'missing_credentials', $response->get_error_code() );
	}

	/**
	 * Test files endpoint without authentication.
	 */
	public function test_files_without_auth() {
		wp_set_current_user( $this->admin_user_id );
		
		$request = new WP_REST_Request( 'GET', '/wpmudev/v1/drive/files' );
		$response = rest_get_server()->dispatch( $request );
		
		// Should return error when not authenticated with Google
		$this->assertWPError( $response );
		$this->assertEquals( 'no_access_token', $response->get_error_code() );
	}

	/**
	 * Test that endpoints require proper authentication.
	 */
	public function test_endpoints_require_auth() {
		// Test without being logged in
		wp_set_current_user( 0 );
		
		$endpoints = [
			'/wpmudev/v1/drive/save-credentials',
			'/wpmudev/v1/drive/auth',
			'/wpmudev/v1/drive/files',
		];
		
		foreach ( $endpoints as $endpoint ) {
			$method = ( $endpoint === '/wpmudev/v1/drive/files' ) ? 'GET' : 'POST';
			$request = new WP_REST_Request( $method, $endpoint );
			$response = rest_get_server()->dispatch( $request );
			
			// Should return permission error for non-authenticated users
			$this->assertEquals( 403, $response->get_status(), "Endpoint $endpoint should require authentication" );
		}
	}

	/**
	 * Test credential storage integration with auth flow.
	 */
	public function test_credential_storage_integration() {
		wp_set_current_user( $this->admin_user_id );
		
		// First save credentials
		$request = new WP_REST_Request( 'POST', '/wpmudev/v1/drive/save-credentials' );
		$request->set_param( 'client_id', '123456789012-abcdefghijklmnopqrstuvwxyz123456.apps.googleusercontent.com' );
		$request->set_param( 'client_secret', 'GOCSPX-abcdefghijklmnopqrstuvwxyz123456' );
		$request->set_header( 'X-WP-Nonce', wp_create_nonce( 'wp_rest' ) );
		
		$response = rest_get_server()->dispatch( $request );
		$this->assertEquals( 200, $response->get_status() );
		
		// Now test auth endpoint - should not return missing_credentials error
		$auth_request = new WP_REST_Request( 'POST', '/wpmudev/v1/drive/auth' );
		$auth_response = rest_get_server()->dispatch( $auth_request );
		
		// Should not be missing_credentials error anymore
		if ( is_wp_error( $auth_response ) ) {
			$this->assertNotEquals( 'missing_credentials', $auth_response->get_error_code() );
		}
	}
}
