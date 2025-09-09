<?php
/**
 * Google Drive API endpoints using Google Client Library.
 *
 * @link          https://wpmudev.com/
 * @since         1.0.0
 *
 * @author        WPMUDEV (https://wpmudev.com)
 * @package       WPMUDEV\PluginTest
 *
 * @copyright (c) 2025, Incsub (http://incsub.com)
 */

namespace WPMUDEV\PluginTest\Endpoints\V1;

// Abort if called directly.
defined( 'WPINC' ) || die;

use WPMUDEV\PluginTest\Base;
use WPMUDEV\PluginTest\Services\Drive_Credentials;
use WPMUDEV\PluginTest\Services\OAuth_Tokens;
use WP_REST_Request;
use WP_REST_Response;
use WP_Error;
use Google_Client;
use Google_Service_Drive;
use Google_Service_Drive_DriveFile;

class Drive_API extends Base {

	/**
	 * Google Client instance.
	 *
	 * @var Google_Client
	 */
	private $client;

	/**
	 * Google Drive service.
	 *
	 * @var Google_Service_Drive
	 */
	private $drive_service;

	/**
	 * OAuth redirect URI.
	 *
	 * @var string
	 */
	private $redirect_uri;

	/**
	 * Google Drive API scopes.
	 *
	 * @var array
	 */
	private $scopes = array(
		Google_Service_Drive::DRIVE_FILE,
		Google_Service_Drive::DRIVE_READONLY,
	);

	/**
	 * Credentials service instance.
	 *
	 * @var Drive_Credentials
	 */
	private $credentials_service;

	/**
	 * OAuth tokens service instance.
	 *
	 * @var OAuth_Tokens
	 */
	private $tokens_service;

	/**
	 * Initialize the class.
	 */
	public function init() {
		$this->redirect_uri = home_url( '/wp-json/wpmudev/v1/drive/callback' );
		$this->credentials_service = Drive_Credentials::instance();
		$this->tokens_service = OAuth_Tokens::instance();
		$this->setup_google_client();

		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Setup Google Client.
	 */
	private function setup_google_client() {
		$credentials = $this->credentials_service->get();
		
		if ( ! $credentials || empty( $credentials['client_id'] ) || empty( $credentials['client_secret'] ) ) {
			return;
		}

		$this->client = new Google_Client();
		$this->client->setClientId( $credentials['client_id'] );
		$this->client->setClientSecret( $credentials['client_secret'] );
		$this->client->setRedirectUri( $this->redirect_uri );
		$this->client->setScopes( $this->scopes );
		$this->client->setAccessType( 'offline' );
		$this->client->setPrompt( 'consent' );

		// Set the client in tokens service
		$this->tokens_service->set_client( $this->client );

		// Set access token if available
		$access_token = $this->tokens_service->get_access_token();
		if ( $access_token ) {
			$this->client->setAccessToken( $access_token );
		}

		$this->drive_service = new Google_Service_Drive( $this->client );
	}

	/**
	 * Register REST API routes.
	 */
	public function register_routes() {
		// Save credentials endpoint
		register_rest_route( 'wpmudev/v1/drive', '/save-credentials', array(
			'methods'             => 'POST',
			'callback'            => array( $this, 'save_credentials' ),
			'permission_callback' => array( $this, 'check_permissions' ),
		) );

		// Authentication endpoint
		register_rest_route( 'wpmudev/v1/drive', '/auth', array(
			'methods'             => 'POST',
			'callback'            => array( $this, 'start_auth' ),
			'permission_callback' => array( $this, 'check_permissions' ),
		) );

		// OAuth callback
		register_rest_route( 'wpmudev/v1/drive', '/callback', array(
			'methods'             => 'GET',
			'callback'            => array( $this, 'handle_callback' ),
			'permission_callback' => '__return_true',
		) );

		// List files
		register_rest_route( 'wpmudev/v1/drive', '/files', array(
			'methods'             => 'GET',
			'callback'            => array( $this, 'list_files' ),
			'permission_callback' => array( $this, 'check_permissions' ),
		) );

		// Upload file
		register_rest_route( 'wpmudev/v1/drive', '/upload', array(
			'methods'             => 'POST',
			'callback'            => array( $this, 'upload_file' ),
			'permission_callback' => array( $this, 'check_permissions' ),
		) );

		// Download file
		register_rest_route( 'wpmudev/v1/drive', '/download', array(
			'methods'             => 'GET',
			'callback'            => array( $this, 'download_file' ),
			'permission_callback' => array( $this, 'check_permissions' ),
		) );

		// Create folder
		register_rest_route( 'wpmudev/v1/drive', '/create-folder', array(
			'methods'             => 'POST',
			'callback'            => array( $this, 'create_folder' ),
			'permission_callback' => array( $this, 'check_permissions' ),
		) );
	}

	/**
	 * Save Google OAuth credentials.
	 *
	 * @param WP_REST_Request $request REST request object.
	 * @return WP_REST_Response|WP_Error Response object or error.
	 */
	public function save_credentials( WP_REST_Request $request ) {
		// Check permissions
		if ( ! current_user_can( 'manage_options' ) ) {
			return new WP_Error( 'insufficient_permissions', __( 'You do not have permission to perform this action.', 'wpmudev-plugin-test' ), array( 'status' => 403 ) );
		}

		// Verify nonce for security
		if ( ! $this->verify_nonce( $request ) ) {
			return new WP_Error( 'invalid_nonce', __( 'Invalid security token.', 'wpmudev-plugin-test' ), array( 'status' => 403 ) );
		}

		// Get credentials from request
		$client_id = $request->get_param( 'client_id' );
		$client_secret = $request->get_param( 'client_secret' );

		// Validate client_id
		$client_id_validation = $this->validate_client_id( $client_id, $request, 'client_id' );
		if ( is_wp_error( $client_id_validation ) ) {
			return new WP_Error( $client_id_validation->get_error_code(), $client_id_validation->get_error_message(), array( 'status' => 400 ) );
		}

		// Validate client_secret
		$client_secret_validation = $this->validate_client_secret( $client_secret, $request, 'client_secret' );
		if ( is_wp_error( $client_secret_validation ) ) {
			return new WP_Error( $client_secret_validation->get_error_code(), $client_secret_validation->get_error_message(), array( 'status' => 400 ) );
		}

		$credentials = array(
			'client_id'     => $client_id,
			'client_secret' => $client_secret,
		);

		// Save credentials using the credentials service
		$result = $this->credentials_service->save( $credentials );

		if ( is_wp_error( $result ) ) {
			return new WP_Error( 
				$result->get_error_code(), 
				$result->get_error_message(), 
				array( 'status' => 400 ) 
			);
		}

		// Reinitialize Google Client with new credentials
		$this->setup_google_client();

		return new WP_REST_Response( array(
			'success' => true,
			'message' => __( 'Credentials saved successfully.', 'wpmudev-plugin-test' ),
		), 200 );
	}

	/**
	 * Start Google OAuth flow.
	 *
	 * @param WP_REST_Request $request REST request object.
	 * @return WP_REST_Response|WP_Error Response object or error.
	 */
	public function start_auth( WP_REST_Request $request ) {
		// Verify nonce for security
		if ( ! $this->verify_nonce( $request ) ) {
			return new WP_Error( 'invalid_nonce', __( 'Invalid security token.', 'wpmudev-plugin-test' ), array( 'status' => 403 ) );
		}

		if ( ! $this->client ) {
			return new WP_Error( 'missing_credentials', __( 'Google OAuth credentials not configured.', 'wpmudev-plugin-test' ), array( 'status' => 400 ) );
		}

		try {
			// Generate state parameter for CSRF protection
			$state = wp_generate_password( 32, false );
			set_transient( 'wpmudev_oauth_state_' . get_current_user_id(), $state, 600 ); // 10 minutes

			// Generate authorization URL with required scopes
			$this->client->setState( $state );
			$auth_url = $this->client->createAuthUrl();

			return new WP_REST_Response( array(
				'success'  => true,
				'auth_url' => $auth_url,
				'scopes'   => $this->scopes,
			), 200 );

		} catch ( \Exception $e ) {
			return new WP_Error( 'auth_error', $e->getMessage(), array( 'status' => 500 ) );
		}
	}

	/**
	 * Handle OAuth callback.
	 *
	 * @param WP_REST_Request $request REST request object.
	 * @return void Redirects user to admin page.
	 */
	public function handle_callback( WP_REST_Request $request ) {
		$code  = $request->get_param( 'code' );
		$state = $request->get_param( 'state' );
		$error = $request->get_param( 'error' );

		// Check for OAuth errors
		if ( ! empty( $error ) ) {
			$error_description = $request->get_param( 'error_description' );
			wp_die( 
				sprintf( 
					/* translators: %1$s: error code, %2$s: error description */
					__( 'OAuth Error: %1$s - %2$s', 'wpmudev-plugin-test' ), 
					esc_html( $error ), 
					esc_html( $error_description ?: 'Unknown error' ) 
				) 
			);
		}

		if ( empty( $code ) ) {
			wp_die( __( 'Authorization code not received.', 'wpmudev-plugin-test' ) );
		}

		// Verify state parameter for CSRF protection
		if ( is_user_logged_in() ) {
			$expected_state = get_transient( 'wpmudev_oauth_state_' . get_current_user_id() );
			if ( empty( $state ) || $state !== $expected_state ) {
				wp_die( __( 'Invalid state parameter. Possible CSRF attack.', 'wpmudev-plugin-test' ) );
			}
			// Clean up the state
			delete_transient( 'wpmudev_oauth_state_' . get_current_user_id() );
		}

		if ( ! $this->client ) {
			wp_die( __( 'Google Client not initialized.', 'wpmudev-plugin-test' ) );
		}

		try {
			// Exchange authorization code for access token
			$token_data = $this->client->fetchAccessTokenWithAuthCode( $code );

			if ( array_key_exists( 'error', $token_data ) ) {
				wp_die( 
					sprintf( 
						/* translators: %s: error message */
						__( 'Failed to get access token: %s', 'wpmudev-plugin-test' ), 
						esc_html( $token_data['error_description'] ?? $token_data['error'] ) 
					) 
				);
			}

			// Store tokens using the tokens service
			$store_result = $this->tokens_service->store( $token_data );
			if ( ! $store_result ) {
				wp_die( __( 'Failed to store access tokens.', 'wpmudev-plugin-test' ) );
			}

			// Redirect back to admin page with success message
			wp_redirect( admin_url( 'admin.php?page=wpmudev_plugintest_drive&auth=success' ) );
			exit;

		} catch ( \Exception $e ) {
			wp_die( 
				sprintf( 
					/* translators: %s: error message */
					__( 'Failed to complete OAuth flow: %s', 'wpmudev-plugin-test' ), 
					esc_html( $e->getMessage() ) 
				) 
			);
		}
	}

	/**
	 * Ensure we have a valid access token.
	 *
	 * @return bool True if we have a valid token, false otherwise.
	 */
	private function ensure_valid_token() {
		if ( ! $this->client ) {
			return false;
		}

		// Use the tokens service to check and refresh if needed
		if ( ! $this->tokens_service->has_valid_tokens() ) {
			return false;
		}

		// Update the client with the current token
		$access_token = $this->tokens_service->get_access_token();
		if ( $access_token ) {
			$this->client->setAccessToken( $access_token );
		}

		return true;
	}

	/**
	 * List files in Google Drive.
	 *
	 * @param WP_REST_Request $request REST request object.
	 * @return WP_REST_Response|WP_Error Response object or error.
	 */
	public function list_files( WP_REST_Request $request ) {
		if ( ! $this->ensure_valid_token() ) {
			return new WP_Error( 'no_access_token', __( 'Not authenticated with Google Drive.', 'wpmudev-plugin-test' ), array( 'status' => 401 ) );
		}

		try {
			// Get pagination parameters
			$page_size = $request->get_param( 'page_size' ) ?: 20;
			$page_token = $request->get_param( 'page_token' ) ?: '';
			$query = $request->get_param( 'q' ) ?: 'trashed=false';

			// Validate page size
			$page_size = max( 1, min( 100, (int) $page_size ) );

			$options = array(
				'pageSize' => $page_size,
				'q'        => $query,
				'fields'   => 'nextPageToken,files(id,name,mimeType,size,modifiedTime,webViewLink)',
			);

			if ( ! empty( $page_token ) ) {
				$options['pageToken'] = $page_token;
			}

			$results = $this->drive_service->files->listFiles( $options );
			$files   = $results->getFiles();

			$file_list = array();
			foreach ( $files as $file ) {
				$file_list[] = array(
					'id'           => $file->getId(),
					'name'         => $file->getName(),
					'mimeType'     => $file->getMimeType(),
					'size'         => $file->getSize(),
					'modifiedTime' => $file->getModifiedTime(),
					'webViewLink'  => $file->getWebViewLink(),
				);
			}

			return new WP_REST_Response( array(
				'success'       => true,
				'files'         => $file_list,
				'nextPageToken' => $results->getNextPageToken(),
			), 200 );

		} catch ( \Exception $e ) {
			return new WP_Error( 'api_error', $e->getMessage(), array( 'status' => 500 ) );
		}
	}

	/**
	 * Upload file to Google Drive.
	 *
	 * @param WP_REST_Request $request REST request object.
	 * @return WP_REST_Response|WP_Error Response object or error.
	 */
	public function upload_file( WP_REST_Request $request ) {
		// Verify nonce for security
		if ( ! $this->verify_nonce( $request ) ) {
			return new WP_Error( 'invalid_nonce', __( 'Invalid security token.', 'wpmudev-plugin-test' ), array( 'status' => 403 ) );
		}

		if ( ! $this->ensure_valid_token() ) {
			return new WP_Error( 'no_access_token', __( 'Not authenticated with Google Drive.', 'wpmudev-plugin-test' ), array( 'status' => 401 ) );
		}

		$files = $request->get_file_params();
		
		if ( empty( $files['file'] ) ) {
			return new WP_Error( 'no_file', __( 'No file provided.', 'wpmudev-plugin-test' ), array( 'status' => 400 ) );
		}

		$file = $files['file'];
		
		if ( $file['error'] !== UPLOAD_ERR_OK ) {
			return new WP_Error( 'upload_error', __( 'File upload error.', 'wpmudev-plugin-test' ), array( 'status' => 400 ) );
		}

		try {
			// Create file metadata
			$drive_file = new Google_Service_Drive_DriveFile();
			$drive_file->setName( $file['name'] );

			// Upload file
			$result = $this->drive_service->files->create(
				$drive_file,
				array(
					'data'       => file_get_contents( $file['tmp_name'] ),
					'mimeType'   => $file['type'],
					'uploadType' => 'multipart',
					'fields'     => 'id,name,mimeType,size,webViewLink',
				)
			);

			return new WP_REST_Response( array(
				'success' => true,
				'file'    => array(
					'id'          => $result->getId(),
					'name'        => $result->getName(),
					'mimeType'    => $result->getMimeType(),
					'size'        => $result->getSize(),
					'webViewLink' => $result->getWebViewLink(),
				),
			) );

		} catch ( \Exception $e ) {
			return new WP_Error( 'upload_failed', $e->getMessage(), array( 'status' => 500 ) );
		}
	}

	/**
	 * Download file from Google Drive.
	 *
	 * @param WP_REST_Request $request REST request object.
	 * @return WP_REST_Response|WP_Error Response object or error.
	 */
	public function download_file( WP_REST_Request $request ) {
		if ( ! $this->ensure_valid_token() ) {
			return new WP_Error( 'no_access_token', __( 'Not authenticated with Google Drive.', 'wpmudev-plugin-test' ), array( 'status' => 401 ) );
		}

		$file_id = $request->get_param( 'file_id' );
		
		if ( empty( $file_id ) ) {
			return new WP_Error( 'missing_file_id', __( 'File ID is required.', 'wpmudev-plugin-test' ), array( 'status' => 400 ) );
		}

		try {
			// Get file metadata
			$file = $this->drive_service->files->get( $file_id, array(
				'fields' => 'id,name,mimeType,size',
			) );

			// Download file content
			$response = $this->drive_service->files->get( $file_id, array(
				'alt' => 'media',
			) );

			$content = $response->getBody()->getContents();

			// Return file content as base64 for JSON response
			return new WP_REST_Response( array(
				'success'  => true,
				'content'  => base64_encode( $content ),
				'filename' => $file->getName(),
				'mimeType' => $file->getMimeType(),
			) );

		} catch ( \Exception $e ) {
			return new WP_Error( 'download_failed', $e->getMessage(), array( 'status' => 500 ) );
		}
	}

	/**
	 * Create folder in Google Drive.
	 *
	 * @param WP_REST_Request $request REST request object.
	 * @return WP_REST_Response|WP_Error Response object or error.
	 */
	public function create_folder( WP_REST_Request $request ) {
		// Verify nonce for security
		if ( ! $this->verify_nonce( $request ) ) {
			return new WP_Error( 'invalid_nonce', __( 'Invalid security token.', 'wpmudev-plugin-test' ), array( 'status' => 403 ) );
		}

		if ( ! $this->ensure_valid_token() ) {
			return new WP_Error( 'no_access_token', __( 'Not authenticated with Google Drive.', 'wpmudev-plugin-test' ), array( 'status' => 401 ) );
		}

		$name = $request->get_param( 'name' );
		
		if ( empty( $name ) ) {
			return new WP_Error( 'missing_name', __( 'Folder name is required.', 'wpmudev-plugin-test' ), array( 'status' => 400 ) );
		}

		try {
			$folder = new Google_Service_Drive_DriveFile();
			$folder->setName( sanitize_text_field( $name ) );
			$folder->setMimeType( 'application/vnd.google-apps.folder' );

			$result = $this->drive_service->files->create( $folder, array(
				'fields' => 'id,name,mimeType,webViewLink',
			) );

			return new WP_REST_Response( array(
				'success' => true,
				'folder'  => array(
					'id'          => $result->getId(),
					'name'        => $result->getName(),
					'mimeType'    => $result->getMimeType(),
					'webViewLink' => $result->getWebViewLink(),
				),
			) );

		} catch ( \Exception $e ) {
			return new WP_Error( 'create_failed', $e->getMessage(), array( 'status' => 500 ) );
		}
	}

	/**
	 * Check if user has permission to access endpoints.
	 *
	 * @param WP_REST_Request $request REST request object.
	 * @return bool True if user has permission, false otherwise.
	 */
	public function check_permissions( WP_REST_Request $request ) {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Validate client ID parameter.
	 *
	 * @param string $value Client ID value.
	 * @param WP_REST_Request $request REST request object.
	 * @param string $param Parameter name.
	 * @return bool|WP_Error True if valid, WP_Error if invalid.
	 */
	public function validate_client_id( $value, $request, $param ) {
		if ( empty( $value ) ) {
			return new WP_Error( 'invalid_client_id', __( 'Client ID is required.', 'wpmudev-plugin-test' ) );
		}

		if ( ! is_string( $value ) ) {
			return new WP_Error( 'invalid_client_id', __( 'Client ID must be a string.', 'wpmudev-plugin-test' ) );
		}

		if ( strlen( $value ) < 10 ) {
			return new WP_Error( 'invalid_client_id', __( 'Client ID appears to be too short.', 'wpmudev-plugin-test' ) );
		}

		if ( ! preg_match( '/^[a-zA-Z0-9\-_.]+$/', $value ) ) {
			return new WP_Error( 'invalid_client_id', __( 'Client ID contains invalid characters.', 'wpmudev-plugin-test' ) );
		}

		return true;
	}

	/**
	 * Validate client secret parameter.
	 *
	 * @param string $value Client secret value.
	 * @param WP_REST_Request $request REST request object.
	 * @param string $param Parameter name.
	 * @return bool|WP_Error True if valid, WP_Error if invalid.
	 */
	public function validate_client_secret( $value, $request, $param ) {
		if ( empty( $value ) ) {
			return new WP_Error( 'invalid_client_secret', __( 'Client Secret is required.', 'wpmudev-plugin-test' ) );
		}

		if ( ! is_string( $value ) ) {
			return new WP_Error( 'invalid_client_secret', __( 'Client Secret must be a string.', 'wpmudev-plugin-test' ) );
		}

		if ( strlen( $value ) < 10 ) {
			return new WP_Error( 'invalid_client_secret', __( 'Client Secret appears to be too short.', 'wpmudev-plugin-test' ) );
		}

		if ( ! preg_match( '/^[a-zA-Z0-9\-_]+$/', $value ) ) {
			return new WP_Error( 'invalid_client_secret', __( 'Client Secret contains invalid characters.', 'wpmudev-plugin-test' ) );
		}

		return true;
	}

	/**
	 * Verify nonce for security.
	 *
	 * @param WP_REST_Request $request REST request object.
	 * @return bool True if nonce is valid, false otherwise.
	 */
	private function verify_nonce( WP_REST_Request $request ) {
		$nonce = $request->get_header( 'X-WP-Nonce' );
		if ( empty( $nonce ) ) {
			$nonce = $request->get_param( '_wpnonce' );
		}

		if ( empty( $nonce ) ) {
			return false;
		}

		// wp_verify_nonce returns 1 for success, convert to boolean
		return (bool) wp_verify_nonce( $nonce, 'wp_rest' );
	}
}