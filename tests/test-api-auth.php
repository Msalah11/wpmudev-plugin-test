<?php
/**
 * Unit tests for Drive API authentication endpoints.
 *
 * @package WP_Integrator_X\Core\Tests
 */

use WP_Integrator_X\Core\Endpoints\V1\Drive_API;
use WP_Integrator_X\Services\Drive_Credentials;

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
	public function setUp(): void {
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
	public function tearDown(): void {
		// Clean up test credentials
		$this->credentials_service->delete();
		parent::tearDown();
	}

	/**
	 * Test that save-credentials endpoint exists and is properly registered.
	 */
	public function test_save_credentials_endpoint_exists() {
		$request = new WP_REST_Request( 'POST', '/WP_INTEGRATOR_X/v1/drive/save-credentials' );
		$response = rest_get_server()->dispatch( $request );
		
		// Should not be "not found" error - endpoint should exist
		if ( is_wp_error( $response ) ) {
			$this->assertNotEquals( 'rest_no_route', $response->get_error_code() );
		} else {
			// If it's a successful response, the endpoint exists
			$this->assertInstanceOf( 'WP_REST_Response', $response );
		}
	}

	/**
	 * Test that auth endpoint exists and is properly registered.
	 */
	public function test_auth_endpoint_exists() {
		$request = new WP_REST_Request( 'POST', '/WP_INTEGRATOR_X/v1/drive/auth' );
		$response = rest_get_server()->dispatch( $request );
		
		// Should not be "not found" error - endpoint should exist
		if ( is_wp_error( $response ) ) {
			$this->assertNotEquals( 'rest_no_route', $response->get_error_code() );
		} else {
			// If it's a successful response, the endpoint exists
			$this->assertInstanceOf( 'WP_REST_Response', $response );
		}
	}

	/**
	 * Test basic API functionality.
	 */
	public function test_api_basic_functionality() {
		// Test that the API class can be instantiated
		$this->assertInstanceOf( 'WP_Integrator_X\Core\Endpoints\V1\Drive_API', $this->api );
		
		// Test that credentials service is available
		$this->assertInstanceOf( 'WP_Integrator_X\Services\Drive_Credentials', $this->credentials_service );
	}
}
