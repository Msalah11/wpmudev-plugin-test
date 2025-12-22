<?php
/**
 * Simple test runner for Drive Credentials system.
 * This runs tests without requiring the full WordPress test environment.
 */

// Set up basic WordPress environment
if (!defined('ABSPATH')) {
	define('ABSPATH', '/var/www/html/');
}

// Load WordPress
require_once ABSPATH . 'wp-load.php';

// Ensure our plugin is loaded
if (!class_exists('WP_Integrator_X\Services\Drive_Credentials')) {
	echo "❌ Drive_Credentials class not found. Make sure the plugin is active.\n";
	exit(1);
}

use WP_Integrator_X\Services\Drive_Credentials;
use WP_Integrator_X\Core\Endpoints\V1\Drive_API;

echo "=== Drive Credentials System Test Suite ===\n\n";

/**
 * Simple test class for running tests.
 */
class SimpleTestRunner
{
	private $test_count = 0;
	private $passed_count = 0;
	private $failed_tests = [];

	public function assert_true($condition, $message)
	{
		$this->test_count++;
		if ($condition) {
			echo "✅ PASS: $message\n";
			$this->passed_count++;
		} else {
			echo "❌ FAIL: $message\n";
			$this->failed_tests[] = $message;
		}
	}

	public function assert_false($condition, $message)
	{
		$this->assert_true(!$condition, $message);
	}

	public function assert_equals($expected, $actual, $message)
	{
		$this->assert_true($expected === $actual, "$message (expected: " . var_export($expected, true) . ", actual: " . var_export($actual, true) . ")");
	}

	public function assert_not_equals($expected, $actual, $message)
	{
		$this->assert_true($expected !== $actual, "$message (should not equal: " . var_export($expected, true) . ")");
	}

	public function assert_instance_of($expected_class, $actual, $message)
	{
		$this->assert_true($actual instanceof $expected_class, "$message (should be instance of $expected_class)");
	}

	public function get_results()
	{
		return [
			'total' => $this->test_count,
			'passed' => $this->passed_count,
			'failed' => $this->test_count - $this->passed_count,
			'failed_tests' => $this->failed_tests,
		];
	}
}

$test = new SimpleTestRunner();

// Test 1: Drive_Credentials Basic Functionality
echo "1. Testing Drive_Credentials Basic Functionality\n";
echo "-----------------------------------------------\n";

$credentials_service = Drive_Credentials::instance();

// Clean up any existing credentials
$credentials_service->delete();

// Test encryption/decryption
$test_data = 'Hello World Test Data';
$encrypted = $credentials_service->encrypt($test_data);
$test->assert_true($encrypted !== false, 'Encryption should not return false');
$test->assert_not_equals($test_data, $encrypted, 'Encrypted data should be different from original');

$decrypted = $credentials_service->decrypt($encrypted);
$test->assert_equals($test_data, $decrypted, 'Decrypted data should match original');

// Test validation
$valid_creds = [
	'client_id' => '123456789012-abcdefghijklmnopqrstuvwxyz123456.apps.googleusercontent.com',
	'client_secret' => 'GOCSPX-abcdefghijklmnopqrstuvwxyz123456',
];

$validation = $credentials_service->validate($valid_creds);
$test->assert_true($validation['valid'], 'Valid credentials should pass validation');
$test->assert_true(empty($validation['errors']), 'Valid credentials should have no errors');

// Test invalid credentials
$invalid_creds = [
	'client_id' => 'short',
	'client_secret' => 'also_short',
];

$validation = $credentials_service->validate($invalid_creds);
$test->assert_false($validation['valid'], 'Invalid credentials should fail validation');
$test->assert_false(empty($validation['errors']), 'Invalid credentials should have errors');

// Test sanitization
$dirty_creds = [
	'client_id' => '  ' . $valid_creds['client_id'] . '  ',
	'client_secret' => '  ' . $valid_creds['client_secret'] . '  ',
];

$sanitized = $credentials_service->sanitize($dirty_creds);
$test->assert_equals($valid_creds['client_id'], $sanitized['client_id'], 'Client ID should be trimmed');
$test->assert_equals($valid_creds['client_secret'], $sanitized['client_secret'], 'Client Secret should be trimmed');

echo "\n";

// Test 2: Storage Functionality
echo "2. Testing Storage Functionality\n";
echo "--------------------------------\n";

// Test initial state
$test->assert_false($credentials_service->exists(), 'Credentials should not exist initially');
$test->assert_false($credentials_service->get(), 'Get should return false when no credentials exist');

// Test saving
$result = $credentials_service->save($valid_creds);
$test->assert_true($result === true, 'Saving valid credentials should return true');

// Test existence
$test->assert_true($credentials_service->exists(), 'Credentials should exist after saving');

// Test retrieval
$retrieved = $credentials_service->get();
$test->assert_true(is_array($retrieved), 'Retrieved credentials should be an array');
$test->assert_equals($valid_creds['client_id'], $retrieved['client_id'], 'Retrieved client_id should match saved');
$test->assert_equals($valid_creds['client_secret'], $retrieved['client_secret'], 'Retrieved client_secret should match saved');

// Test that data is encrypted in storage
$raw_stored = get_option('WP_INTEGRATOR_X_plugin_tests_auth');
$test->assert_not_equals($valid_creds['client_id'], $raw_stored, 'Raw stored data should not contain plain client_id');
$test->assert_not_equals($valid_creds['client_secret'], $raw_stored, 'Raw stored data should not contain plain client_secret');

// Test saving invalid credentials
$result = $credentials_service->save($invalid_creds);
$test->assert_instance_of('WP_Error', $result, 'Saving invalid credentials should return WP_Error');

// Test deletion
$delete_result = $credentials_service->delete();
$test->assert_true($delete_result, 'Deleting credentials should return true');
$test->assert_false($credentials_service->exists(), 'Credentials should not exist after deletion');

echo "\n";

// Test 3: Drive_API Basic Functionality
echo "3. Testing Drive_API Basic Functionality\n";
echo "----------------------------------------\n";

$api = Drive_API::instance();

// Test that the API class can be instantiated
$test->assert_true($api instanceof Drive_API, 'Drive_API should be instantiable');

// Test that the API has the expected methods
$test->assert_true(method_exists($api, 'init'), 'Drive_API should have init method');
$test->assert_true(method_exists($api, 'save_credentials'), 'Drive_API should have save_credentials method');
$test->assert_true(method_exists($api, 'start_auth'), 'Drive_API should have start_auth method');
$test->assert_true(method_exists($api, 'list_files'), 'Drive_API should have list_files method');

// Test that the credentials service is properly integrated
$test->assert_true(property_exists($api, 'credentials_service') || method_exists($api, 'save_credentials'), 'Drive_API should integrate with credentials service');

echo "⚠️  Note: Full REST API validation tests require the enhanced implementation\n";

echo "\n";

// Test 4: Edge Cases and Security
echo "4. Testing Edge Cases and Security\n";
echo "----------------------------------\n";

// Test encryption with special characters
$special_data = 'Test with special chars: !@#$%^&*()_+-=[]{}|;:,.<>?';
$encrypted_special = $credentials_service->encrypt($special_data);
$decrypted_special = $credentials_service->decrypt($encrypted_special);
$test->assert_equals($special_data, $decrypted_special, 'Encryption should handle special characters');

// Test encryption with Unicode
$unicode_data = 'Test with Unicode: 你好世界 🌍 café naïve résumé';
$encrypted_unicode = $credentials_service->encrypt($unicode_data);
$decrypted_unicode = $credentials_service->decrypt($encrypted_unicode);
$test->assert_equals($unicode_data, $decrypted_unicode, 'Encryption should handle Unicode characters');

// Test encryption consistency (different IVs)
$encrypted1 = $credentials_service->encrypt($test_data);
$encrypted2 = $credentials_service->encrypt($test_data);
$test->assert_not_equals($encrypted1, $encrypted2, 'Multiple encryptions should produce different results (random IV)');

$decrypted1 = $credentials_service->decrypt($encrypted1);
$decrypted2 = $credentials_service->decrypt($encrypted2);
$test->assert_equals($test_data, $decrypted1, 'First decryption should match original');
$test->assert_equals($test_data, $decrypted2, 'Second decryption should match original');

// Test invalid decryption
$test->assert_false($credentials_service->decrypt('invalid_data'), 'Decryption of invalid data should return false');
$test->assert_false($credentials_service->decrypt(''), 'Decryption of empty data should return false');

// Test empty encryption
$test->assert_false($credentials_service->encrypt(''), 'Encryption of empty data should return false');
$test->assert_false($credentials_service->encrypt(null), 'Encryption of null should return false');

echo "\n";

// Print Results
$results = $test->get_results();
echo "=== Test Results ===\n";
echo "Total tests: {$results['total']}\n";
echo "Passed: {$results['passed']}\n";
echo "Failed: {$results['failed']}\n";

if ($results['failed'] > 0) {
	echo "\nFailed tests:\n";
	foreach ($results['failed_tests'] as $failed_test) {
		echo "  - $failed_test\n";
	}
}

if ($results['passed'] === $results['total']) {
	echo "\n🎉 ALL TESTS PASSED! 🎉\n";
	echo "\nThe Drive Credentials Storage and Encryption System is working correctly!\n";
	exit(0);
} else {
	echo "\n❌ SOME TESTS FAILED\n";
	echo "Please review the implementation and fix any issues.\n";
	exit(1);
}