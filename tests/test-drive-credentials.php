<?php
/**
 * Unit tests for Drive_Credentials class.
 *
 * @package WPMUDEV\PluginTest\Tests
 */

use WPMUDEV\PluginTest\Services\Drive_Credentials;

/**
 * Test Drive_Credentials functionality.
 */
class Test_Drive_Credentials extends WP_UnitTestCase {

	/**
	 * Drive_Credentials instance.
	 *
	 * @var Drive_Credentials
	 */
	private $credentials_service;

	/**
	 * Set up test environment.
	 */
	public function setUp(): void {
		parent::setUp();
		$this->credentials_service = Drive_Credentials::instance();
		
		// Clean up any existing credentials
		$this->credentials_service->delete();
	}

	/**
	 * Clean up after tests.
	 */
	public function tearDown(): void {
		// Clean up any test credentials
		$this->credentials_service->delete();
		parent::tearDown();
	}

	/**
	 * Test encryption and decryption functionality.
	 */
	public function test_encryption_decryption() {
		$test_data = 'This is a test string for encryption';
		
		// Test encryption
		$encrypted = $this->credentials_service->encrypt( $test_data );
		$this->assertNotFalse( $encrypted, 'Encryption should not return false' );
		$this->assertNotEquals( $test_data, $encrypted, 'Encrypted data should be different from original' );
		
		// Test decryption
		$decrypted = $this->credentials_service->decrypt( $encrypted );
		$this->assertEquals( $test_data, $decrypted, 'Decrypted data should match original' );
	}

	/**
	 * Test encryption with empty data.
	 */
	public function test_encryption_empty_data() {
		$encrypted = $this->credentials_service->encrypt( '' );
		$this->assertFalse( $encrypted, 'Encryption of empty data should return false' );
		
		$encrypted = $this->credentials_service->encrypt( null );
		$this->assertFalse( $encrypted, 'Encryption of null should return false' );
	}

	/**
	 * Test decryption with invalid data.
	 */
	public function test_decryption_invalid_data() {
		$decrypted = $this->credentials_service->decrypt( 'invalid_encrypted_data' );
		$this->assertFalse( $decrypted, 'Decryption of invalid data should return false' );
		
		$decrypted = $this->credentials_service->decrypt( '' );
		$this->assertFalse( $decrypted, 'Decryption of empty data should return false' );
	}

	/**
	 * Test credential validation with valid data.
	 */
	public function test_validation_valid_credentials() {
		$valid_credentials = [
			'client_id' => '123456789012-abcdefghijklmnopqrstuvwxyz123456.apps.googleusercontent.com',
			'client_secret' => 'GOCSPX-abcdefghijklmnopqrstuvwxyz123456',
		];

		$result = $this->credentials_service->validate( $valid_credentials );
		$this->assertTrue( $result['valid'], 'Valid credentials should pass validation' );
		$this->assertEmpty( $result['errors'], 'Valid credentials should have no errors' );
	}

	/**
	 * Test credential validation with missing client_id.
	 */
	public function test_validation_missing_client_id() {
		$credentials = [
			'client_secret' => 'GOCSPX-abcdefghijklmnopqrstuvwxyz123456',
		];

		$result = $this->credentials_service->validate( $credentials );
		$this->assertFalse( $result['valid'], 'Credentials without client_id should fail validation' );
		$this->assertContains( 'Client ID is required.', $result['errors'] );
	}

	/**
	 * Test credential validation with missing client_secret.
	 */
	public function test_validation_missing_client_secret() {
		$credentials = [
			'client_id' => '123456789012-abcdefghijklmnopqrstuvwxyz123456.apps.googleusercontent.com',
		];

		$result = $this->credentials_service->validate( $credentials );
		$this->assertFalse( $result['valid'], 'Credentials without client_secret should fail validation' );
		$this->assertContains( 'Client Secret is required.', $result['errors'] );
	}

	/**
	 * Test credential validation with invalid client_id format.
	 */
	public function test_validation_invalid_client_id_format() {
		$credentials = [
			'client_id' => 'invalid@client#id',
			'client_secret' => 'GOCSPX-abcdefghijklmnopqrstuvwxyz123456',
		];

		$result = $this->credentials_service->validate( $credentials );
		$this->assertFalse( $result['valid'], 'Invalid client_id format should fail validation' );
		$this->assertContains( 'Client ID contains invalid characters.', $result['errors'] );
	}

	/**
	 * Test credential validation with short client_id.
	 */
	public function test_validation_short_client_id() {
		$credentials = [
			'client_id' => 'short',
			'client_secret' => 'GOCSPX-abcdefghijklmnopqrstuvwxyz123456',
		];

		$result = $this->credentials_service->validate( $credentials );
		$this->assertFalse( $result['valid'], 'Short client_id should fail validation' );
		$this->assertContains( 'Client ID appears to be too short.', $result['errors'] );
	}

	/**
	 * Test credential validation with invalid client_secret format.
	 */
	public function test_validation_invalid_client_secret_format() {
		$credentials = [
			'client_id' => '123456789012-abcdefghijklmnopqrstuvwxyz123456.apps.googleusercontent.com',
			'client_secret' => 'invalid@secret#key',
		];

		$result = $this->credentials_service->validate( $credentials );
		$this->assertFalse( $result['valid'], 'Invalid client_secret format should fail validation' );
		$this->assertContains( 'Client Secret contains invalid characters.', $result['errors'] );
	}

	/**
	 * Test credential validation with non-array input.
	 */
	public function test_validation_non_array_input() {
		$result = $this->credentials_service->validate( 'not_an_array' );
		$this->assertFalse( $result['valid'], 'Non-array input should fail validation' );
		$this->assertContains( 'Credentials must be provided as an array.', $result['errors'] );
	}

	/**
	 * Test credential sanitization.
	 */
	public function test_sanitization() {
		$dirty_credentials = [
			'client_id' => '  123456789012-abcdefghijklmnopqrstuvwxyz123456.apps.googleusercontent.com  ',
			'client_secret' => '  GOCSPX-abcdefghijklmnopqrstuvwxyz123456  ',
		];

		$sanitized = $this->credentials_service->sanitize( $dirty_credentials );
		
		$this->assertEquals( 
			'123456789012-abcdefghijklmnopqrstuvwxyz123456.apps.googleusercontent.com', 
			$sanitized['client_id'],
			'Client ID should be trimmed'
		);
		
		$this->assertEquals( 
			'GOCSPX-abcdefghijklmnopqrstuvwxyz123456', 
			$sanitized['client_secret'],
			'Client Secret should be trimmed'
		);
	}

	/**
	 * Test saving and retrieving credentials.
	 */
	public function test_save_and_get_credentials() {
		$credentials = [
			'client_id' => '123456789012-abcdefghijklmnopqrstuvwxyz123456.apps.googleusercontent.com',
			'client_secret' => 'GOCSPX-abcdefghijklmnopqrstuvwxyz123456',
		];

		// Test saving
		$result = $this->credentials_service->save( $credentials );
		$this->assertTrue( $result, 'Saving valid credentials should return true' );

		// Test retrieving
		$retrieved = $this->credentials_service->get();
		$this->assertEquals( $credentials['client_id'], $retrieved['client_id'], 'Retrieved client_id should match saved' );
		$this->assertEquals( $credentials['client_secret'], $retrieved['client_secret'], 'Retrieved client_secret should match saved' );
	}

	/**
	 * Test saving invalid credentials.
	 */
	public function test_save_invalid_credentials() {
		$invalid_credentials = [
			'client_id' => 'short',
			'client_secret' => 'also_short',
		];

		$result = $this->credentials_service->save( $invalid_credentials );
		$this->assertInstanceOf( 'WP_Error', $result, 'Saving invalid credentials should return WP_Error' );
		$this->assertEquals( 'validation_failed', $result->get_error_code() );
	}

	/**
	 * Test checking if credentials exist.
	 */
	public function test_credentials_exists() {
		// Initially should not exist
		$this->assertFalse( $this->credentials_service->exists(), 'Credentials should not exist initially' );

		// Save credentials
		$credentials = [
			'client_id' => '123456789012-abcdefghijklmnopqrstuvwxyz123456.apps.googleusercontent.com',
			'client_secret' => 'GOCSPX-abcdefghijklmnopqrstuvwxyz123456',
		];
		$this->credentials_service->save( $credentials );

		// Should now exist
		$this->assertTrue( $this->credentials_service->exists(), 'Credentials should exist after saving' );
	}

	/**
	 * Test deleting credentials.
	 */
	public function test_delete_credentials() {
		// Save credentials first
		$credentials = [
			'client_id' => '123456789012-abcdefghijklmnopqrstuvwxyz123456.apps.googleusercontent.com',
			'client_secret' => 'GOCSPX-abcdefghijklmnopqrstuvwxyz123456',
		];
		$this->credentials_service->save( $credentials );
		$this->assertTrue( $this->credentials_service->exists(), 'Credentials should exist after saving' );

		// Delete credentials
		$result = $this->credentials_service->delete();
		$this->assertTrue( $result, 'Deleting credentials should return true' );
		$this->assertFalse( $this->credentials_service->exists(), 'Credentials should not exist after deletion' );
	}

	/**
	 * Test getting non-existent credentials.
	 */
	public function test_get_nonexistent_credentials() {
		$result = $this->credentials_service->get();
		$this->assertFalse( $result, 'Getting non-existent credentials should return false' );
	}

	/**
	 * Test encryption consistency.
	 */
	public function test_encryption_consistency() {
		$test_data = 'Consistent encryption test';
		
		// Encrypt the same data multiple times
		$encrypted1 = $this->credentials_service->encrypt( $test_data );
		$encrypted2 = $this->credentials_service->encrypt( $test_data );
		
		// Encrypted values should be different (due to random IV)
		$this->assertNotEquals( $encrypted1, $encrypted2, 'Multiple encryptions should produce different results' );
		
		// But both should decrypt to the same original data
		$decrypted1 = $this->credentials_service->decrypt( $encrypted1 );
		$decrypted2 = $this->credentials_service->decrypt( $encrypted2 );
		
		$this->assertEquals( $test_data, $decrypted1, 'First decryption should match original' );
		$this->assertEquals( $test_data, $decrypted2, 'Second decryption should match original' );
	}

	/**
	 * Test validation with non-string values.
	 */
	public function test_validation_non_string_values() {
		$credentials = [
			'client_id' => 123456,
			'client_secret' => ['not', 'a', 'string'],
		];

		$result = $this->credentials_service->validate( $credentials );
		$this->assertFalse( $result['valid'], 'Non-string values should fail validation' );
		$this->assertContains( 'Client ID must be a string.', $result['errors'] );
		$this->assertContains( 'Client Secret must be a string.', $result['errors'] );
	}
}