<?php
/**
 * PHPUnit bootstrap file.
 *
 * @package Wpmudev_Plugin_Test
 */

// Check if we have WordPress test suite available
$_tests_dir = getenv('WP_TESTS_DIR');

if (!$_tests_dir) {
	$_tests_dir = rtrim(sys_get_temp_dir(), '/\\') . '/wordpress-tests-lib';
}

// Try to use WordPress test suite if available, otherwise use existing WordPress installation
if (file_exists("{$_tests_dir}/includes/functions.php")) {
	// WordPress test suite is available - use it

	// Forward custom PHPUnit Polyfills configuration to PHPUnit bootstrap file.
	$_phpunit_polyfills_path = getenv('WP_TESTS_PHPUNIT_POLYFILLS_PATH');
	if (false !== $_phpunit_polyfills_path) {
		define('WP_TESTS_PHPUNIT_POLYFILLS_PATH', $_phpunit_polyfills_path);
	}

	// Give access to tests_add_filter() function.
	require_once "{$_tests_dir}/includes/functions.php";

	/**
	 * Manually load the plugin being tested.
	 */
	function _manually_load_plugin()
	{
		require dirname(dirname(__FILE__)) . '/wpmudev-plugin-test.php';
	}

	tests_add_filter('muplugins_loaded', '_manually_load_plugin');

	// Start up the WP testing environment.
	require "{$_tests_dir}/includes/bootstrap.php";

	// Load test fixtures
	require_once dirname(__FILE__) . '/fixtures/class-test-fixtures.php';

} else {
	// WordPress test suite not available - use existing WordPress installation

	// Load WordPress
	require_once __DIR__ . '/../../../../wp-load.php';

	// Manually load our plugin
	if (!class_exists('WPMUDEV_PluginTest')) {
		require_once dirname(dirname(__FILE__)) . '/wpmudev-plugin-test.php';

		// Initialize the plugin
		if (class_exists('WPMUDEV_PluginTest')) {
			WPMUDEV_PluginTest::get_instance()->load();
		}
	}

	// Load test fixtures
	require_once dirname(__FILE__) . '/fixtures/class-test-fixtures.php';

	// Mock some WordPress test functions if they don't exist
	if (!class_exists('WP_UnitTestCase')) {
		/**
		 * Mock WP_UnitTestCase for basic testing without WordPress test suite.
		 */
		class WP_UnitTestCase extends PHPUnit\Framework\TestCase
		{

			/**
			 * Factory for creating test data.
			 *
			 * @var object
			 */
			protected $factory;

			/**
			 * Set up test environment.
			 */
			public function setUp(): void
			{
				parent::setUp();

				// Create a mock factory object
				$this->factory = new stdClass();
				$this->factory->user = new class {
					public function create($args = array())
					{
						// Create a mock user ID
						$user_id = wp_insert_user(array(
							'user_login' => 'testuser_' . uniqid(),
							'user_email' => 'test_' . uniqid() . '@example.com',
							'user_pass' => 'password',
							'role' => isset($args['role']) ? $args['role'] : 'subscriber',
						));

						return is_wp_error($user_id) ? 1 : $user_id;
					}
				};
			}

			/**
			 * Clean up after test.
			 */
			public function tearDown(): void
			{
				parent::tearDown();
			}

			/**
			 * Assert that a condition is a WP_Error.
			 */
			public function assertWPError($actual, $message = '')
			{
				$this->assertInstanceOf('WP_Error', $actual, $message);
			}
		}
	}

	if (!class_exists('WP_Test_REST_TestCase')) {
		/**
		 * Mock WP_Test_REST_TestCase for REST API testing.
		 */
		class WP_Test_REST_TestCase extends WP_UnitTestCase
		{

			/**
			 * Set up REST server.
			 */
			public function setUp(): void
			{
				parent::setUp();

				// Set up REST server if not already done
				global $wp_rest_server;
				if (empty($wp_rest_server)) {
					$wp_rest_server = new WP_REST_Server;
					do_action('rest_api_init');
				}
			}
		}
	}
}
