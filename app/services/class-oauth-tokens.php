<?php
/**
 * OAuth Tokens Management Service.
 *
 * @link          https://msalah.dev/
 * @since         1.0.0
 *
 * @author        WP Integrator X (https://msalah.dev)
 * @package       WP_Integrator_X\Services
 *
 * @copyright (c) 2025, Mohamed Salah (https://msalah.dev)
 */

namespace WP_Integrator_X\Services;

// Abort if called directly.
defined( 'WPINC' ) || die;

use WP_Integrator_X\Core\Base;
use Google_Client;

/**
 * Class OAuth_Tokens
 *
 * Handles OAuth token lifecycle management including storage, refresh, and validation.
 */
class OAuth_Tokens extends Base {

	/**
	 * Option name for storing access token.
	 *
	 * @var string
	 */
	private $access_token_option = 'wp_integrator_x_drive_access_token';

	/**
	 * Option name for storing refresh token.
	 *
	 * @var string
	 */
	private $refresh_token_option = 'wp_integrator_x_drive_refresh_token';

	/**
	 * Option name for storing token expiration.
	 *
	 * @var string
	 */
	private $token_expires_option = 'wp_integrator_x_drive_token_expires';

	/**
	 * Google Client instance.
	 *
	 * @var Google_Client
	 */
	private $client;

	/**
	 * Initialize the class.
	 */
	public function init() {
		// No hooks needed for this service class
	}

	/**
	 * Set Google Client instance.
	 *
	 * @param Google_Client $client Google Client instance.
	 */
	public function set_client( Google_Client $client ) {
		$this->client = $client;
	}

	/**
	 * Store OAuth tokens securely.
	 *
	 * @param array $token_data Token data from Google OAuth response.
	 * @return bool True on success, false on failure.
	 */
	public function store( $token_data ) {
		if ( empty( $token_data ) || ! is_array( $token_data ) ) {
			return false;
		}

		// Store access token
		if ( isset( $token_data['access_token'] ) ) {
			update_option( $this->access_token_option, wp_json_encode( $token_data ) );
		}

		// Store refresh token if provided
		if ( isset( $token_data['refresh_token'] ) ) {
			update_option( $this->refresh_token_option, $token_data['refresh_token'] );
		}

		// Calculate and store expiration time
		if ( isset( $token_data['expires_in'] ) ) {
			$expires_at = time() + (int) $token_data['expires_in'];
			update_option( $this->token_expires_option, $expires_at );
		}

		return true;
	}

	/**
	 * Get stored access token.
	 *
	 * @return array|false Token data or false if not found.
	 */
	public function get_access_token() {
		$token_json = get_option( $this->access_token_option, '' );
		if ( empty( $token_json ) ) {
			return false;
		}

		$token_data = json_decode( $token_json, true );
		return is_array( $token_data ) ? $token_data : false;
	}

	/**
	 * Get stored refresh token.
	 *
	 * @return string|false Refresh token or false if not found.
	 */
	public function get_refresh_token() {
		return get_option( $this->refresh_token_option, false );
	}

	/**
	 * Get token expiration timestamp.
	 *
	 * @return int|false Expiration timestamp or false if not found.
	 */
	public function get_expires_at() {
		return get_option( $this->token_expires_option, false );
	}

	/**
	 * Check if access token is expired.
	 *
	 * @return bool True if expired, false otherwise.
	 */
	public function is_expired() {
		$expires_at = get_option( $this->token_expires_option, 0 );
		if ( empty( $expires_at ) ) {
			return true;
		}

		// Add 5 minute buffer to prevent edge cases
		return time() >= ( $expires_at - 300 );
	}

	/**
	 * Refresh access token using refresh token.
	 *
	 * @return bool|\WP_Error True on success, WP_Error on failure.
	 */
	public function refresh() {
		if ( ! $this->client ) {
			return new \WP_Error( 'no_client', __( 'Google Client not initialized.', 'wp-integrator-x' ) );
		}

		$refresh_token = $this->get_refresh_token();
		if ( ! $refresh_token ) {
			return new \WP_Error( 'no_refresh_token', __( 'No refresh token available.', 'wp-integrator-x' ) );
		}

		try {
			$new_token = $this->client->fetchAccessTokenWithRefreshToken( $refresh_token );

			if ( array_key_exists( 'error', $new_token ) ) {
				return new \WP_Error( 'refresh_failed', $new_token['error_description'] ?? $new_token['error'] );
			}

			// Store the new token
			$this->store( $new_token );

			return true;

		} catch ( \Exception $e ) {
			return new \WP_Error( 'refresh_exception', $e->getMessage() );
		}
	}

	/**
	 * Revoke stored tokens.
	 *
	 * @return bool True on success, false on failure.
	 */
	public function revoke() {
		if ( $this->client ) {
			$access_token = $this->get_access_token();
			if ( $access_token && isset( $access_token['access_token'] ) ) {
				try {
					$this->client->revokeToken( $access_token['access_token'] );
				} catch ( \Exception $e ) {
					// Log error but continue with local cleanup
					error_log( 'Failed to revoke token: ' . $e->getMessage() );
				}
			}
		}

		// Clear stored tokens
		delete_option( $this->access_token_option );
		delete_option( $this->refresh_token_option );
		delete_option( $this->token_expires_option );

		return true;
	}

	/**
	 * Check if we have valid tokens.
	 *
	 * @return bool True if we have valid tokens, false otherwise.
	 */
	public function has_valid_tokens() {
		$access_token = $this->get_access_token();
		error_log( 'has_valid_tokens: access_token exists = ' . ( $access_token ? 'true' : 'false' ) );

		if ( ! $access_token ) {
			return false;
		}

		// If not expired, we're good
		$is_expired = $this->is_expired();
		error_log( 'has_valid_tokens: is_expired = ' . ( $is_expired ? 'true' : 'false' ) );

		if ( ! $is_expired ) {
			error_log( 'has_valid_tokens: token not expired, returning true' );
			return true;
		}

		// If expired but we have refresh token, try to refresh
		$refresh_token = $this->get_refresh_token();
		error_log( 'has_valid_tokens: refresh_token exists = ' . ( $refresh_token ? 'true' : 'false' ) );

		if ( $refresh_token ) {
			error_log( 'has_valid_tokens: attempting to refresh token' );
			$refresh_result = $this->refresh();
			$success = ! is_wp_error( $refresh_result );
			error_log( 'has_valid_tokens: refresh result = ' . ( $success ? 'success' : 'failed' ) );
			if ( is_wp_error( $refresh_result ) ) {
				error_log( 'has_valid_tokens: refresh error = ' . $refresh_result->get_error_message() );
			}
			return $success;
		}

		error_log( 'has_valid_tokens: no refresh token, returning false' );
		return false;
	}

	/**
	 * Clear all stored tokens.
	 *
	 * @return bool True on success.
	 */
	public function clear() {
		delete_option( $this->access_token_option );
		delete_option( $this->refresh_token_option );
		delete_option( $this->token_expires_option );

		return true;
	}
}