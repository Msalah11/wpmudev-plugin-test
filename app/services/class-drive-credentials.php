<?php
/**
 * Google Drive Credentials Storage and Encryption Service.
 *
 * @link          https://wpmudev.com/
 * @since         1.0.0
 *
 * @author        WPMUDEV (https://wpmudev.com)
 * @package       WPMUDEV\PluginTest
 *
 * @copyright (c) 2025, Incsub (http://incsub.com)
 */

namespace WPMUDEV\PluginTest\Services;

// Abort if called directly.
defined( 'WPINC' ) || die;

use WPMUDEV\PluginTest\Base;

/**
 * Class Drive_Credentials
 *
 * Handles secure storage and encryption of Google Drive OAuth credentials.
 */
class Drive_Credentials extends Base {

	/**
	 * Option name for storing encrypted credentials.
	 *
	 * @var string
	 */
	private $option_name = 'wpmudev_plugin_tests_auth';

	/**
	 * Encryption method.
	 *
	 * @var string
	 */
	private $encryption_method = 'AES-256-CBC';

	/**
	 * Initialize the class.
	 */
	public function init() {
		// No hooks needed for this service class
	}

	/**
	 * Encrypt data using WordPress salts.
	 *
	 * @param string $data Data to encrypt.
	 * @return string|false Encrypted data or false on failure.
	 */
	public function encrypt( $data ) {
		if ( empty( $data ) ) {
			return false;
		}

		$key = $this->get_encryption_key();
		if ( ! $key ) {
			return false;
		}

		$iv = openssl_random_pseudo_bytes( openssl_cipher_iv_length( $this->encryption_method ) );
		if ( ! $iv ) {
			return false;
		}

		$encrypted = openssl_encrypt( $data, $this->encryption_method, $key, 0, $iv );
		if ( false === $encrypted ) {
			return false;
		}

		// Combine IV and encrypted data, then base64 encode
		return base64_encode( $iv . $encrypted );
	}

	/**
	 * Decrypt data using WordPress salts.
	 *
	 * @param string $encrypted_data Encrypted data to decrypt.
	 * @return string|false Decrypted data or false on failure.
	 */
	public function decrypt( $encrypted_data ) {
		if ( empty( $encrypted_data ) ) {
			return false;
		}

		$key = $this->get_encryption_key();
		if ( ! $key ) {
			return false;
		}

		$data = base64_decode( $encrypted_data );
		if ( false === $data ) {
			return false;
		}

		$iv_length = openssl_cipher_iv_length( $this->encryption_method );
		if ( strlen( $data ) < $iv_length ) {
			return false;
		}

		$iv = substr( $data, 0, $iv_length );
		$encrypted = substr( $data, $iv_length );

		$decrypted = openssl_decrypt( $encrypted, $this->encryption_method, $key, 0, $iv );
		
		return $decrypted;
	}

	/**
	 * Validate Google OAuth credentials.
	 *
	 * @param array $credentials Credentials array with client_id and client_secret.
	 * @return array Array with 'valid' boolean and 'errors' array.
	 */
	public function validate( $credentials ) {
		$errors = [];
		$valid = true;

		// Check if credentials array is provided
		if ( ! is_array( $credentials ) ) {
			$errors[] = __( 'Credentials must be provided as an array.', 'wpmudev-plugin-test' );
			return [
				'valid' => false,
				'errors' => $errors,
			];
		}

		// Validate client_id
		if ( empty( $credentials['client_id'] ) ) {
			$errors[] = __( 'Client ID is required.', 'wpmudev-plugin-test' );
			$valid = false;
		} elseif ( ! is_string( $credentials['client_id'] ) ) {
			$errors[] = __( 'Client ID must be a string.', 'wpmudev-plugin-test' );
			$valid = false;
		} elseif ( strlen( $credentials['client_id'] ) < 10 ) {
			$errors[] = __( 'Client ID appears to be too short.', 'wpmudev-plugin-test' );
			$valid = false;
		} elseif ( ! preg_match( '/^[a-zA-Z0-9\-_.]+$/', $credentials['client_id'] ) ) {
			$errors[] = __( 'Client ID contains invalid characters.', 'wpmudev-plugin-test' );
			$valid = false;
		}

		// Validate client_secret
		if ( empty( $credentials['client_secret'] ) ) {
			$errors[] = __( 'Client Secret is required.', 'wpmudev-plugin-test' );
			$valid = false;
		} elseif ( ! is_string( $credentials['client_secret'] ) ) {
			$errors[] = __( 'Client Secret must be a string.', 'wpmudev-plugin-test' );
			$valid = false;
		} elseif ( strlen( $credentials['client_secret'] ) < 10 ) {
			$errors[] = __( 'Client Secret appears to be too short.', 'wpmudev-plugin-test' );
			$valid = false;
		} elseif ( ! preg_match( '/^[a-zA-Z0-9\-_]+$/', $credentials['client_secret'] ) ) {
			$errors[] = __( 'Client Secret contains invalid characters.', 'wpmudev-plugin-test' );
			$valid = false;
		}

		return [
			'valid' => $valid,
			'errors' => $errors,
		];
	}

	/**
	 * Sanitize credentials data.
	 *
	 * @param array $credentials Raw credentials data.
	 * @return array Sanitized credentials.
	 */
	public function sanitize( $credentials ) {
		$sanitized = [];

		if ( isset( $credentials['client_id'] ) ) {
			$sanitized['client_id'] = sanitize_text_field( trim( $credentials['client_id'] ) );
		}

		if ( isset( $credentials['client_secret'] ) ) {
			$sanitized['client_secret'] = sanitize_text_field( trim( $credentials['client_secret'] ) );
		}

		return $sanitized;
	}

	/**
	 * Save credentials securely.
	 *
	 * @param array $credentials Credentials to save.
	 * @return bool|WP_Error True on success, WP_Error on failure.
	 */
	public function save( $credentials ) {
		// Sanitize credentials
		$sanitized = $this->sanitize( $credentials );

		// Validate credentials
		$validation = $this->validate( $sanitized );
		if ( ! $validation['valid'] ) {
			return new \WP_Error( 'validation_failed', implode( ' ', $validation['errors'] ) );
		}

		// Encrypt credentials
		$encrypted_data = $this->encrypt( wp_json_encode( $sanitized ) );
		if ( false === $encrypted_data ) {
			return new \WP_Error( 'encryption_failed', __( 'Failed to encrypt credentials.', 'wpmudev-plugin-test' ) );
		}

		// Store encrypted credentials
		$stored = update_option( $this->option_name, $encrypted_data );
		if ( ! $stored ) {
			return new \WP_Error( 'storage_failed', __( 'Failed to store credentials.', 'wpmudev-plugin-test' ) );
		}

		return true;
	}

	/**
	 * Retrieve and decrypt credentials.
	 *
	 * @return array|false Decrypted credentials or false on failure.
	 */
	public function get() {
		$encrypted_data = get_option( $this->option_name, '' );
		if ( empty( $encrypted_data ) ) {
			return false;
		}

		$decrypted = $this->decrypt( $encrypted_data );
		if ( false === $decrypted ) {
			return false;
		}

		$credentials = json_decode( $decrypted, true );
		if ( null === $credentials ) {
			return false;
		}

		return $credentials;
	}

	/**
	 * Delete stored credentials.
	 *
	 * @return bool True on success, false on failure.
	 */
	public function delete() {
		return delete_option( $this->option_name );
	}

	/**
	 * Check if credentials are stored.
	 *
	 * @return bool True if credentials exist, false otherwise.
	 */
	public function exists() {
		$credentials = $this->get();
		return ! empty( $credentials['client_id'] ) && ! empty( $credentials['client_secret'] );
	}

	/**
	 * Get encryption key derived from WordPress salts.
	 *
	 * @return string|false Encryption key or false on failure.
	 */
	private function get_encryption_key() {
		// Use WordPress salts to create a consistent encryption key
		$salts = [
			defined( 'AUTH_KEY' ) ? AUTH_KEY : '',
			defined( 'SECURE_AUTH_KEY' ) ? SECURE_AUTH_KEY : '',
			defined( 'LOGGED_IN_KEY' ) ? LOGGED_IN_KEY : '',
			defined( 'NONCE_KEY' ) ? NONCE_KEY : '',
		];

		$combined_salt = implode( '', $salts );
		if ( empty( $combined_salt ) ) {
			return false;
		}

		// Create a 32-byte key for AES-256
		return hash( 'sha256', $combined_salt, true );
	}
}