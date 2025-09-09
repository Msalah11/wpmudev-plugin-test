<?php
/**
 * Unit tests for Drive API REST endpoints.
 *
 * @package WPMUDEV\PluginTest\Tests
 */

use WPMUDEV\PluginTest\Endpoints\V1\Drive_API;
use WPMUDEV\PluginTest\Services\Drive_Credentials;

/**
 * Test Drive API REST endpoints.
 */
class Test_Drive_API_REST extends WP_Test_REST_TestCase
{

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
     * Test user ID for subscriber.
     *
     * @var int
     */
    private $subscriber_user_id;

    /**
     * Set up test environment.
     */
    public function setUp(): void
    {
        parent::setUp();

        $this->api = Drive_API::instance();
        $this->credentials_service = Drive_Credentials::instance();

        // Create test users
        $this->admin_user_id = $this->factory->user->create(array('role' => 'administrator'));
        $this->subscriber_user_id = $this->factory->user->create(array('role' => 'subscriber'));

        // Initialize the API
        $this->api->init();

        // Clean up any existing credentials
        $this->credentials_service->delete();
    }

    /**
     * Clean up after tests.
     */
    public function tearDown(): void
    {
        // Clean up test credentials
        $this->credentials_service->delete();
        parent::tearDown();
    }

    /**
     * Test REST API route registration.
     */
    public function test_rest_routes_registered()
    {
        $routes = rest_get_server()->get_routes();

        $this->assertArrayHasKey('/wpmudev/v1/drive/save-credentials', $routes);

        $route = $routes['/wpmudev/v1/drive/save-credentials'];
        $this->assertCount(1, $route);

        $handler = $route[0];
        $this->assertArrayHasKey('methods', $handler);
        
        // Check if methods contains POST (WordPress REST API stores methods as associative array)
        $methods = $handler['methods'];
        $this->assertTrue( 
            ( is_array( $methods ) && ( in_array( 'POST', $methods ) || isset( $methods['POST'] ) ) ) ||
            ( is_string( $methods ) && $methods === 'POST' ),
            'Route should accept POST method. Got: ' . print_r( $methods, true )
        );
        
        $this->assertArrayHasKey('permission_callback', $handler);
    }

    /**
     * Test permission check for admin user.
     */
    public function test_permission_check_admin()
    {
        wp_set_current_user($this->admin_user_id);

        $request = new WP_REST_Request();
        $result = $this->api->check_permissions($request);

        $this->assertTrue($result);
    }

    /**
     * Test permission check for non-admin user.
     */
    public function test_permission_check_non_admin()
    {
        wp_set_current_user($this->subscriber_user_id);

        $request = new WP_REST_Request();
        $result = $this->api->check_permissions($request);

        $this->assertFalse($result);
    }

    /**
     * Test permission check for non-logged-in user.
     */
    public function test_permission_check_not_logged_in()
    {
        wp_set_current_user(0);

        $request = new WP_REST_Request();
        $result = $this->api->check_permissions($request);

        $this->assertFalse($result);
    }

    /**
     * Test client ID validation with valid input.
     */
    public function test_validate_client_id_valid()
    {
        $valid_client_id = '123456789012-abcdefghijklmnopqrstuvwxyz123456.apps.googleusercontent.com';
        $request = new WP_REST_Request();

        $result = $this->api->validate_client_id($valid_client_id, $request, 'client_id');

        $this->assertTrue($result);
    }

    /**
     * Test client ID validation with empty input.
     */
    public function test_validate_client_id_empty()
    {
        $request = new WP_REST_Request();

        $result = $this->api->validate_client_id('', $request, 'client_id');

        $this->assertWPError($result);
        $this->assertEquals('invalid_client_id', $result->get_error_code());
        $this->assertStringContainsString('Client ID is required', $result->get_error_message());
    }

    /**
     * Test client ID validation with short input.
     */
    public function test_validate_client_id_short()
    {
        $request = new WP_REST_Request();

        $result = $this->api->validate_client_id('short', $request, 'client_id');

        $this->assertWPError($result);
        $this->assertEquals('invalid_client_id', $result->get_error_code());
        $this->assertStringContainsString('too short', $result->get_error_message());
    }

    /**
     * Test client ID validation with invalid characters.
     */
    public function test_validate_client_id_invalid_chars()
    {
        $request = new WP_REST_Request();

        $result = $this->api->validate_client_id('invalid@client#id', $request, 'client_id');

        $this->assertWPError($result);
        $this->assertEquals('invalid_client_id', $result->get_error_code());
        $this->assertStringContainsString('invalid characters', $result->get_error_message());
    }

    /**
     * Test client secret validation with valid input.
     */
    public function test_validate_client_secret_valid()
    {
        $valid_client_secret = 'GOCSPX-abcdefghijklmnopqrstuvwxyz123456';
        $request = new WP_REST_Request();

        $result = $this->api->validate_client_secret($valid_client_secret, $request, 'client_secret');

        $this->assertTrue($result);
    }

    /**
     * Test client secret validation with empty input.
     */
    public function test_validate_client_secret_empty()
    {
        $request = new WP_REST_Request();

        $result = $this->api->validate_client_secret('', $request, 'client_secret');

        $this->assertWPError($result);
        $this->assertEquals('invalid_client_secret', $result->get_error_code());
        $this->assertStringContainsString('Client Secret is required', $result->get_error_message());
    }

    /**
     * Test client secret validation with short input.
     */
    public function test_validate_client_secret_short()
    {
        $request = new WP_REST_Request();

        $result = $this->api->validate_client_secret('short', $request, 'client_secret');

        $this->assertWPError($result);
        $this->assertEquals('invalid_client_secret', $result->get_error_code());
        $this->assertStringContainsString('too short', $result->get_error_message());
    }

    /**
     * Test client secret validation with invalid characters.
     */
    public function test_validate_client_secret_invalid_chars()
    {
        $request = new WP_REST_Request();

        $result = $this->api->validate_client_secret('invalid@secret#key', $request, 'client_secret');

        $this->assertWPError($result);
        $this->assertEquals('invalid_client_secret', $result->get_error_code());
        $this->assertStringContainsString('invalid characters', $result->get_error_message());
    }

    /**
     * Test save credentials endpoint with valid data.
     */
    public function test_save_credentials_endpoint_valid()
    {
        wp_set_current_user($this->admin_user_id);

        $request = new WP_REST_Request('POST', '/wpmudev/v1/drive/save-credentials');
        $request->set_param('client_id', '123456789012-abcdefghijklmnopqrstuvwxyz123456.apps.googleusercontent.com');
        $request->set_param('client_secret', 'GOCSPX-abcdefghijklmnopqrstuvwxyz123456');
        $request->set_header('X-WP-Nonce', wp_create_nonce('wp_rest'));

        $response = rest_get_server()->dispatch($request);

        $this->assertEquals(200, $response->get_status());

        $data = $response->get_data();
        $this->assertTrue($data['success']);
        $this->assertArrayHasKey('message', $data);
    }

    /**
     * Test save credentials endpoint without proper permissions.
     */
    public function test_save_credentials_endpoint_no_permission()
    {
        wp_set_current_user($this->subscriber_user_id);

        $request = new WP_REST_Request('POST', '/wpmudev/v1/drive/save-credentials');
        $request->set_param('client_id', '123456789012-abcdefghijklmnopqrstuvwxyz123456.apps.googleusercontent.com');
        $request->set_param('client_secret', 'GOCSPX-abcdefghijklmnopqrstuvwxyz123456');
        $request->set_header('X-WP-Nonce', wp_create_nonce('wp_rest'));

        $response = rest_get_server()->dispatch($request);

        $this->assertEquals(403, $response->get_status());
    }

    /**
     * Test save credentials endpoint without nonce.
     */
    public function test_save_credentials_endpoint_no_nonce()
    {
        wp_set_current_user($this->admin_user_id);

        $request = new WP_REST_Request('POST', '/wpmudev/v1/drive/save-credentials');
        $request->set_param('client_id', '123456789012-abcdefghijklmnopqrstuvwxyz123456.apps.googleusercontent.com');
        $request->set_param('client_secret', 'GOCSPX-abcdefghijklmnopqrstuvwxyz123456');

        $response = rest_get_server()->dispatch($request);

        $this->assertEquals(403, $response->get_status());
        $data = $response->get_data();
        $this->assertEquals('invalid_nonce', $data['code']);
    }

    /**
     * Test save credentials endpoint with invalid client ID.
     */
    public function test_save_credentials_endpoint_invalid_client_id()
    {
        wp_set_current_user($this->admin_user_id);

        $request = new WP_REST_Request('POST', '/wpmudev/v1/drive/save-credentials');
        $request->set_param('client_id', 'short');
        $request->set_param('client_secret', 'GOCSPX-abcdefghijklmnopqrstuvwxyz123456');
        $request->set_header('X-WP-Nonce', wp_create_nonce('wp_rest'));

        $response = rest_get_server()->dispatch($request);

        $this->assertEquals(400, $response->get_status());
    }

    /**
     * Test save credentials endpoint with missing client secret.
     */
    public function test_save_credentials_endpoint_missing_client_secret()
    {
        wp_set_current_user($this->admin_user_id);

        $request = new WP_REST_Request('POST', '/wpmudev/v1/drive/save-credentials');
        $request->set_param('client_id', '123456789012-abcdefghijklmnopqrstuvwxyz123456.apps.googleusercontent.com');
        $request->set_header('X-WP-Nonce', wp_create_nonce('wp_rest'));

        $response = rest_get_server()->dispatch($request);

        $this->assertEquals(400, $response->get_status());
    }

    /**
     * Test that credentials are actually saved and encrypted.
     */
    public function test_credentials_saved_and_encrypted()
    {
        wp_set_current_user($this->admin_user_id);

        $client_id = '123456789012-abcdefghijklmnopqrstuvwxyz123456.apps.googleusercontent.com';
        $client_secret = 'GOCSPX-abcdefghijklmnopqrstuvwxyz123456';

        $request = new WP_REST_Request('POST', '/wpmudev/v1/drive/save-credentials');
        $request->set_param('client_id', $client_id);
        $request->set_param('client_secret', $client_secret);
        $request->set_header('X-WP-Nonce', wp_create_nonce('wp_rest'));

        $response = rest_get_server()->dispatch($request);

        $this->assertEquals(200, $response->get_status());

        // Check that credentials are saved
        $this->assertTrue($this->credentials_service->exists());

        // Check that saved credentials match input
        $saved_credentials = $this->credentials_service->get();
        $this->assertEquals($client_id, $saved_credentials['client_id']);
        $this->assertEquals($client_secret, $saved_credentials['client_secret']);

        // Check that raw option value is encrypted (not plain text)
        $raw_option = get_option('wpmudev_plugin_tests_auth');
        $this->assertNotEquals($client_id, $raw_option);
        $this->assertNotEquals($client_secret, $raw_option);
        $this->assertFalse(strpos($raw_option, $client_id));
        $this->assertFalse(strpos($raw_option, $client_secret));
    }

    /**
     * Test nonce verification with parameter.
     */
    public function test_nonce_verification_with_param()
    {
        $request = new WP_REST_Request();
        $request->set_param('_wpnonce', wp_create_nonce('wp_rest'));

        $reflection = new ReflectionClass($this->api);
        $method = $reflection->getMethod('verify_nonce');
        $method->setAccessible(true);

        $result = $method->invoke($this->api, $request);

        $this->assertTrue($result);
    }

    /**
     * Test nonce verification with header.
     */
    public function test_nonce_verification_with_header()
    {
        $request = new WP_REST_Request();
        $request->set_header('X-WP-Nonce', wp_create_nonce('wp_rest'));

        $reflection = new ReflectionClass($this->api);
        $method = $reflection->getMethod('verify_nonce');
        $method->setAccessible(true);

        $result = $method->invoke($this->api, $request);

        $this->assertTrue($result);
    }

    /**
     * Test nonce verification with invalid nonce.
     */
    public function test_nonce_verification_invalid()
    {
        $request = new WP_REST_Request();
        $request->set_header('X-WP-Nonce', 'invalid_nonce');

        $reflection = new ReflectionClass($this->api);
        $method = $reflection->getMethod('verify_nonce');
        $method->setAccessible(true);

        $result = $method->invoke($this->api, $request);

        $this->assertFalse($result);
    }
}