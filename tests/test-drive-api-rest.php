<?php
/**
 * Unit tests for Drive API REST endpoints.
 *
 * @package WP_Integrator_X\Core\Tests
 */

use WP_Integrator_X\Core\Endpoints\V1\Drive_API;
use WP_Integrator_X\Services\Drive_Credentials;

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

        $this->assertArrayHasKey('/WP_INTEGRATOR_X/v1/drive/save-credentials', $routes);

        $route = $routes['/WP_INTEGRATOR_X/v1/drive/save-credentials'];
        $this->assertCount(1, $route);

        $handler = $route[0];
        $this->assertArrayHasKey('methods', $handler);

        // Check if methods contains POST (WordPress REST API stores methods as associative array)
        $methods = $handler['methods'];
        $this->assertTrue(
            (is_array($methods) && (in_array('POST', $methods) || isset($methods['POST']))) ||
            (is_string($methods) && $methods === 'POST'),
            'Route should accept POST method. Got: ' . print_r($methods, true)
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

        $request = new WP_REST_Request('POST', '/WP_INTEGRATOR_X/v1/drive/save-credentials');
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

        $request = new WP_REST_Request('POST', '/WP_INTEGRATOR_X/v1/drive/save-credentials');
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

        $request = new WP_REST_Request('POST', '/WP_INTEGRATOR_X/v1/drive/save-credentials');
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

        $request = new WP_REST_Request('POST', '/WP_INTEGRATOR_X/v1/drive/save-credentials');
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

        $request = new WP_REST_Request('POST', '/WP_INTEGRATOR_X/v1/drive/save-credentials');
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

        $request = new WP_REST_Request('POST', '/WP_INTEGRATOR_X/v1/drive/save-credentials');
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
        $raw_option = get_option('WP_INTEGRATOR_X_plugin_tests_auth');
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

    /**
     * Test start_auth endpoint with valid nonce.
     */
    public function test_start_auth_endpoint_valid()
    {
        wp_set_current_user($this->admin_user_id);

        // First save credentials
        $this->credentials_service->save(array(
            'client_id' => '123456789012-abcdefghijklmnopqrstuvwxyz123456.apps.googleusercontent.com',
            'client_secret' => 'GOCSPX-abcdefghijklmnopqrstuvwxyz123456',
        ));

        $request = new WP_REST_Request('POST', '/WP_INTEGRATOR_X/v1/drive/auth');
        $request->set_header('X-WP-Nonce', wp_create_nonce('wp_rest'));

        $response = rest_get_server()->dispatch($request);

        $this->assertEquals(200, $response->get_status());

        $data = $response->get_data();
        $this->assertTrue($data['success']);
        $this->assertArrayHasKey('auth_url', $data);
        $this->assertArrayHasKey('scopes', $data);
        $this->assertStringContainsString('accounts.google.com', $data['auth_url']);
    }

    /**
     * Test start_auth endpoint without credentials.
     */
    public function test_start_auth_endpoint_no_credentials()
    {
        wp_set_current_user($this->admin_user_id);

        // Make sure no credentials are saved
        $this->credentials_service->delete();

        // Reinitialize API to clear any cached client
        $this->api = Drive_API::instance();
        $this->api->init();

        $request = new WP_REST_Request('POST', '/WP_INTEGRATOR_X/v1/drive/auth');
        $request->set_header('X-WP-Nonce', wp_create_nonce('wp_rest'));

        $response = rest_get_server()->dispatch($request);

        $this->assertEquals(400, $response->get_status());
        $data = $response->get_data();
        $this->assertEquals('missing_credentials', $data['code']);
    }

    /**
     * Test list_files endpoint without authentication.
     */
    public function test_list_files_endpoint_no_auth()
    {
        wp_set_current_user($this->admin_user_id);

        $request = new WP_REST_Request('GET', '/WP_INTEGRATOR_X/v1/drive/files');
        $request->set_header('X-WP-Nonce', wp_create_nonce('wp_rest'));

        $response = rest_get_server()->dispatch($request);

        $this->assertEquals(401, $response->get_status());
        $data = $response->get_data();
        $this->assertEquals('no_access_token', $data['code']);
    }

    /**
     * Test list_files endpoint with invalid page size.
     */
    public function test_list_files_endpoint_invalid_page_size()
    {
        wp_set_current_user($this->admin_user_id);

        $request = new WP_REST_Request('GET', '/WP_INTEGRATOR_X/v1/drive/files');
        $request->set_param('page_size', 150); // Over limit
        $request->set_header('X-WP-Nonce', wp_create_nonce('wp_rest'));

        $response = rest_get_server()->dispatch($request);

        // Without authentication, it will return 401 first
        $this->assertEquals(401, $response->get_status());
        $data = $response->get_data();
        $this->assertEquals('no_access_token', $data['code']);
    }

    /**
     * Test list_files endpoint with invalid page token.
     */
    public function test_list_files_endpoint_invalid_page_token()
    {
        wp_set_current_user($this->admin_user_id);

        $request = new WP_REST_Request('GET', '/WP_INTEGRATOR_X/v1/drive/files');
        $request->set_param('page_token', 'invalid@token#'); // Invalid characters
        $request->set_header('X-WP-Nonce', wp_create_nonce('wp_rest'));

        $response = rest_get_server()->dispatch($request);

        // Without authentication, it will return 401 first
        $this->assertEquals(401, $response->get_status());
        $data = $response->get_data();
        $this->assertEquals('no_access_token', $data['code']);
    }

    /**
     * Test upload_file endpoint without file.
     */
    public function test_upload_file_endpoint_no_file()
    {
        wp_set_current_user($this->admin_user_id);

        $request = new WP_REST_Request('POST', '/WP_INTEGRATOR_X/v1/drive/upload');
        $request->set_header('X-WP-Nonce', wp_create_nonce('wp_rest'));

        $response = rest_get_server()->dispatch($request);

        // Without authentication, it will return 401 first
        $this->assertEquals(401, $response->get_status());
        $data = $response->get_data();
        $this->assertEquals('no_access_token', $data['code']);
    }

    /**
     * Test download_file endpoint without file ID.
     */
    public function test_download_file_endpoint_no_file_id()
    {
        wp_set_current_user($this->admin_user_id);

        $request = new WP_REST_Request('GET', '/WP_INTEGRATOR_X/v1/drive/download');
        $request->set_header('X-WP-Nonce', wp_create_nonce('wp_rest'));

        $response = rest_get_server()->dispatch($request);

        // Without authentication, it will return 401 first
        $this->assertEquals(401, $response->get_status());
        $data = $response->get_data();
        $this->assertEquals('no_access_token', $data['code']);
    }

    /**
     * Test download_file endpoint with invalid file ID.
     */
    public function test_download_file_endpoint_invalid_file_id()
    {
        wp_set_current_user($this->admin_user_id);

        $request = new WP_REST_Request('GET', '/WP_INTEGRATOR_X/v1/drive/download');
        $request->set_param('file_id', 'invalid@file#id');
        $request->set_header('X-WP-Nonce', wp_create_nonce('wp_rest'));

        $response = rest_get_server()->dispatch($request);

        // Without authentication, it will return 401 first
        $this->assertEquals(401, $response->get_status());
        $data = $response->get_data();
        $this->assertEquals('no_access_token', $data['code']);
    }

    /**
     * Test create_folder endpoint without name.
     */
    public function test_create_folder_endpoint_no_name()
    {
        wp_set_current_user($this->admin_user_id);

        $request = new WP_REST_Request('POST', '/WP_INTEGRATOR_X/v1/drive/create-folder');
        $request->set_header('X-WP-Nonce', wp_create_nonce('wp_rest'));

        $response = rest_get_server()->dispatch($request);

        // Without authentication, it will return 401 first
        $this->assertEquals(401, $response->get_status());
        $data = $response->get_data();
        $this->assertEquals('no_access_token', $data['code']);
    }

    /**
     * Test create_folder endpoint with invalid name.
     */
    public function test_create_folder_endpoint_invalid_name()
    {
        wp_set_current_user($this->admin_user_id);

        $request = new WP_REST_Request('POST', '/WP_INTEGRATOR_X/v1/drive/create-folder');
        $request->set_param('name', 'folder/with\\invalid:characters');
        $request->set_header('X-WP-Nonce', wp_create_nonce('wp_rest'));

        $response = rest_get_server()->dispatch($request);

        // Without authentication, it will return 401 first
        $this->assertEquals(401, $response->get_status());
        $data = $response->get_data();
        $this->assertEquals('no_access_token', $data['code']);
    }

    /**
    /**
     * Test create_folder endpoint with too long name.
     */
    public function test_create_folder_endpoint_name_too_long()
    {
        wp_set_current_user($this->admin_user_id);

        $long_name = str_repeat('a', 300); // Over 255 character limit

        $request = new WP_REST_Request('POST', '/WP_INTEGRATOR_X/v1/drive/create-folder');
        $request->set_param('name', $long_name);
        $request->set_header('X-WP-Nonce', wp_create_nonce('wp_rest'));

        $response = rest_get_server()->dispatch($request);

        // Without authentication, it will return 401 first
        $this->assertEquals(401, $response->get_status());
        $data = $response->get_data();
        $this->assertEquals('no_access_token', $data['code']);
    }

    /**
     * Test format_file_size helper method.
     */
    public function test_format_file_size()
    {
        $reflection = new ReflectionClass($this->api);
        $method = $reflection->getMethod('format_file_size');
        $method->setAccessible(true);

        // Test various file sizes
        $this->assertEquals('1 B', $method->invoke($this->api, 1));
        $this->assertEquals('1 KB', $method->invoke($this->api, 1024));
        $this->assertEquals('1 MB', $method->invoke($this->api, 1024 * 1024));
        $this->assertEquals('1 GB', $method->invoke($this->api, 1024 * 1024 * 1024));
        $this->assertEquals('1.5 KB', $method->invoke($this->api, 1536));
        $this->assertEquals('', $method->invoke($this->api, null));
        $this->assertEquals('', $method->invoke($this->api, ''));
    }

    /**
     * Test sanitize_folder_name helper method.
     */
    public function test_sanitize_folder_name()
    {
        $reflection = new ReflectionClass($this->api);
        $method = $reflection->getMethod('sanitize_folder_name');
        $method->setAccessible(true);

        // Test valid names
        $this->assertEquals('Valid Folder Name', $method->invoke($this->api, 'Valid Folder Name'));
        $this->assertEquals('Folder123', $method->invoke($this->api, '  Folder123  '));

        // Test invalid names
        $result = $method->invoke($this->api, '');
        $this->assertWPError($result);
        $this->assertEquals('missing_name', $result->get_error_code());

        $result = $method->invoke($this->api, 'folder/with\\invalid:characters');
        $this->assertWPError($result);
        $this->assertEquals('invalid_characters', $result->get_error_code());

        $result = $method->invoke($this->api, str_repeat('a', 300));
        $this->assertWPError($result);
        $this->assertEquals('name_too_long', $result->get_error_code());
    }

    /**
     * Test validate_file_upload helper method.
     */
    public function test_validate_file_upload()
    {
        $reflection = new ReflectionClass($this->api);
        $method = $reflection->getMethod('validate_file_upload');
        $method->setAccessible(true);

        // Test empty file
        $result = $method->invoke($this->api, array());
        $this->assertWPError($result);
        $this->assertEquals('no_file', $result->get_error_code());

        // Test file with upload error
        $file_with_error = array(
            'name' => 'test.txt',
            'type' => 'text/plain',
            'size' => 1024,
            'tmp_name' => '/tmp/test',
            'error' => UPLOAD_ERR_INI_SIZE,
        );
        $result = $method->invoke($this->api, $file_with_error);
        $this->assertWPError($result);
        $this->assertEquals('upload_error', $result->get_error_code());

        // Test file too large
        $large_file = array(
            'name' => 'large.txt',
            'type' => 'text/plain',
            'size' => 200 * 1024 * 1024, // 200MB
            'tmp_name' => '/tmp/large',
            'error' => UPLOAD_ERR_OK,
        );
        $result = $method->invoke($this->api, $large_file);
        $this->assertWPError($result);
        $this->assertEquals('file_too_large', $result->get_error_code());

        // Test invalid filename
        $invalid_name_file = array(
            'name' => '',
            'type' => 'text/plain',
            'size' => 1024,
            'tmp_name' => tempnam(sys_get_temp_dir(), 'test'),
            'error' => UPLOAD_ERR_OK,
        );
        // Create the temp file
        file_put_contents($invalid_name_file['tmp_name'], 'test content');
        $result = $method->invoke($this->api, $invalid_name_file);
        $this->assertWPError($result);
        $this->assertEquals('invalid_filename', $result->get_error_code());
        // Clean up
        unlink($invalid_name_file['tmp_name']);
    }

    /**
     * Test all endpoints require proper permissions.
     */
    public function test_all_endpoints_require_permissions()
    {
        wp_set_current_user($this->subscriber_user_id);

        $endpoints = array(
            array('POST', '/WP_INTEGRATOR_X/v1/drive/save-credentials', array('client_id' => 'test', 'client_secret' => 'test')),
            array('POST', '/WP_INTEGRATOR_X/v1/drive/auth', array()),
            array('GET', '/WP_INTEGRATOR_X/v1/drive/files', array()),
            array('POST', '/WP_INTEGRATOR_X/v1/drive/upload', array()),
            array('GET', '/WP_INTEGRATOR_X/v1/drive/download', array('file_id' => 'test123')),
            array('POST', '/WP_INTEGRATOR_X/v1/drive/create-folder', array('name' => 'test')),
        );

        foreach ($endpoints as $endpoint) {
            $request = new WP_REST_Request($endpoint[0], $endpoint[1]);
            $request->set_header('X-WP-Nonce', wp_create_nonce('wp_rest'));

            // Add parameters if provided
            if (!empty($endpoint[2])) {
                foreach ($endpoint[2] as $param => $value) {
                    $request->set_param($param, $value);
                }
            }

            $response = rest_get_server()->dispatch($request);

            $this->assertEquals(
                403,
                $response->get_status(),
                sprintf('Endpoint %s %s should require admin permissions', $endpoint[0], $endpoint[1])
            );
        }
    }

    /**
     * Test all endpoints require valid nonce.
     */
    public function test_all_endpoints_require_nonce()
    {
        wp_set_current_user($this->admin_user_id);

        $endpoints = array(
            array('POST', '/WP_INTEGRATOR_X/v1/drive/save-credentials', array('client_id' => 'test', 'client_secret' => 'test')),
            array('POST', '/WP_INTEGRATOR_X/v1/drive/auth', array()),
            array('GET', '/WP_INTEGRATOR_X/v1/drive/files', array()),
            array('POST', '/WP_INTEGRATOR_X/v1/drive/upload', array()),
            array('GET', '/WP_INTEGRATOR_X/v1/drive/download', array('file_id' => 'test123')),
            array('POST', '/WP_INTEGRATOR_X/v1/drive/create-folder', array('name' => 'test')),
        );

        foreach ($endpoints as $endpoint) {
            $request = new WP_REST_Request($endpoint[0], $endpoint[1]);
            // No nonce header

            // Add parameters if provided
            if (!empty($endpoint[2])) {
                foreach ($endpoint[2] as $param => $value) {
                    $request->set_param($param, $value);
                }
            }

            $response = rest_get_server()->dispatch($request);

            $this->assertEquals(
                403,
                $response->get_status(),
                sprintf('Endpoint %s %s should require valid nonce', $endpoint[0], $endpoint[1])
            );

            $data = $response->get_data();
            $this->assertEquals('invalid_nonce', $data['code']);
        }
    }
}