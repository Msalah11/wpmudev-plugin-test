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
defined('WPINC') || die;

use WPMUDEV\PluginTest\Base;
use WPMUDEV\PluginTest\Services\Drive_Credentials;
use WPMUDEV\PluginTest\Services\OAuth_Tokens;
use WP_REST_Request;
use WP_REST_Response;
use WP_Error;
use Google_Client;
use Google_Service_Drive;
use Google_Service_Drive_DriveFile;

class Drive_API extends Base
{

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
	public function init()
	{
		$this->redirect_uri = home_url('/wp-json/wpmudev/v1/drive/callback');
		$this->credentials_service = Drive_Credentials::instance();
		$this->tokens_service = OAuth_Tokens::instance();
		$this->setup_google_client();

		add_action('rest_api_init', array($this, 'register_routes'));
	}

	/**
	 * Setup Google Client.
	 */
	private function setup_google_client()
	{
		$credentials = $this->credentials_service->get();

		if (!$credentials || empty($credentials['client_id']) || empty($credentials['client_secret'])) {
			return;
		}

		$this->client = new Google_Client();
		$this->client->setClientId($credentials['client_id']);
		$this->client->setClientSecret($credentials['client_secret']);
		$this->client->setRedirectUri($this->redirect_uri);
		$this->client->setScopes($this->scopes);
		$this->client->setAccessType('offline');
		$this->client->setPrompt('consent');

		// Set the client in tokens service
		$this->tokens_service->set_client($this->client);

		// Set access token if available
		$access_token = $this->tokens_service->get_access_token();
		if ($access_token) {
			$this->client->setAccessToken($access_token);
		}

		$this->drive_service = new Google_Service_Drive($this->client);
	}

	/**
	 * Register REST API routes.
	 */
	public function register_routes()
	{
		// Save credentials endpoint
		register_rest_route('wpmudev/v1/drive', '/save-credentials', array(
			'methods' => 'POST',
			'callback' => array($this, 'save_credentials'),
			'permission_callback' => array($this, 'check_permissions'),
		));

		// Authentication endpoint
		register_rest_route('wpmudev/v1/drive', '/auth', array(
			'methods' => 'POST',
			'callback' => array($this, 'start_auth'),
			'permission_callback' => array($this, 'check_permissions'),
		));

		// OAuth callback
		register_rest_route('wpmudev/v1/drive', '/callback', array(
			'methods' => 'GET',
			'callback' => array($this, 'handle_callback'),
			'permission_callback' => '__return_true',
		));

		// List files
		register_rest_route('wpmudev/v1/drive', '/files', array(
			'methods' => 'GET',
			'callback' => array($this, 'list_files'),
			'permission_callback' => array($this, 'check_permissions'),
		));

		// Upload file
		register_rest_route('wpmudev/v1/drive', '/upload', array(
			'methods' => 'POST',
			'callback' => array($this, 'upload_file'),
			'permission_callback' => array($this, 'check_permissions'),
		));

		// Download file
		register_rest_route('wpmudev/v1/drive', '/download', array(
			'methods' => 'GET',
			'callback' => array($this, 'download_file'),
			'permission_callback' => array($this, 'check_permissions'),
		));

		// Create folder
		register_rest_route('wpmudev/v1/drive', '/create-folder', array(
			'methods' => 'POST',
			'callback' => array($this, 'create_folder'),
			'permission_callback' => array($this, 'check_permissions'),
		));

		// Check authentication status
		register_rest_route('wpmudev/v1/drive', '/auth-status', array(
			'methods' => 'GET',
			'callback' => array($this, 'get_auth_status'),
			'permission_callback' => array($this, 'check_permissions'),
		));

		// Disconnect/logout
		register_rest_route('wpmudev/v1/drive', '/disconnect', array(
			'methods' => 'POST',
			'callback' => array($this, 'disconnect'),
			'permission_callback' => array($this, 'check_permissions'),
		));
	}

	/**
	 * Save Google OAuth credentials.
	 *
	 * @param WP_REST_Request $request REST request object.
	 * @return WP_REST_Response|WP_Error Response object or error.
	 */
	public function save_credentials(WP_REST_Request $request)
	{
		// Check permissions
		if (!current_user_can('manage_options')) {
			$this->log_error('Insufficient permissions for save_credentials', array('user_id' => get_current_user_id()));
			return new WP_Error('insufficient_permissions', __('You do not have permission to perform this action.', 'wpmudev-plugin-test'), array('status' => 403));
		}

		// Verify nonce for security
		if (!$this->verify_nonce($request)) {
			$this->log_error('Invalid nonce in save_credentials request', array('user_id' => get_current_user_id()));
			return new WP_Error('invalid_nonce', __('Invalid security token.', 'wpmudev-plugin-test'), array('status' => 403));
		}

		// Get credentials from request
		$client_id = $request->get_param('client_id');
		$client_secret = $request->get_param('client_secret');

		$this->log_info('Attempting to save Google OAuth credentials', array('user_id' => get_current_user_id()));

		// Validate client_id
		$client_id_validation = $this->validate_client_id($client_id, $request, 'client_id');
		if (is_wp_error($client_id_validation)) {
			$this->log_error('Client ID validation failed', array(
				'error' => $client_id_validation->get_error_message(),
				'user_id' => get_current_user_id(),
			));
			return new WP_Error($client_id_validation->get_error_code(), $client_id_validation->get_error_message(), array('status' => 400));
		}

		// Validate client_secret
		$client_secret_validation = $this->validate_client_secret($client_secret, $request, 'client_secret');
		if (is_wp_error($client_secret_validation)) {
			$this->log_error('Client Secret validation failed', array(
				'error' => $client_secret_validation->get_error_message(),
				'user_id' => get_current_user_id(),
			));
			return new WP_Error($client_secret_validation->get_error_code(), $client_secret_validation->get_error_message(), array('status' => 400));
		}

		$credentials = array(
			'client_id' => $client_id,
			'client_secret' => $client_secret,
		);

		// Save credentials using the credentials service
		$result = $this->credentials_service->save($credentials);

		if (is_wp_error($result)) {
			$this->log_error('Failed to save credentials', array(
				'error' => $result->get_error_message(),
				'user_id' => get_current_user_id(),
			));
			return new WP_Error(
				$result->get_error_code(),
				$result->get_error_message(),
				array('status' => 400)
			);
		}

		// Reinitialize Google Client with new credentials
		$this->setup_google_client();

		$this->log_info('Successfully saved Google OAuth credentials', array('user_id' => get_current_user_id()));

		return new WP_REST_Response(array(
			'success' => true,
			'message' => __('Credentials saved successfully.', 'wpmudev-plugin-test'),
			'redirect_uri' => $this->redirect_uri,
		), 200);
	}

	/**
	 * Start Google OAuth flow.
	 *
	 * @param WP_REST_Request $request REST request object.
	 * @return WP_REST_Response|WP_Error Response object or error.
	 */
	public function start_auth(WP_REST_Request $request)
	{
		// Verify nonce for security
		if (!$this->verify_nonce($request)) {
			$this->log_error('Invalid nonce in start_auth request', array('user_id' => get_current_user_id()));
			return new WP_Error('invalid_nonce', __('Invalid security token.', 'wpmudev-plugin-test'), array('status' => 403));
		}

		if (!$this->client) {
			$this->log_error('Google client not initialized in start_auth', array('user_id' => get_current_user_id()));
			return new WP_Error('missing_credentials', __('Google OAuth credentials not configured.', 'wpmudev-plugin-test'), array('status' => 400));
		}

		try {
			$this->log_info('Starting Google OAuth flow', array('user_id' => get_current_user_id()));

			// Generate state parameter for CSRF protection with user ID embedded
			$user_id = get_current_user_id();
			$random_state = wp_generate_password(24, false);
			$state = $user_id . '_' . $random_state;
			set_transient('wpmudev_oauth_state_' . $state, $user_id, 600); // 10 minutes

			// Generate authorization URL with required scopes
			$this->client->setState($state);
			$auth_url = $this->client->createAuthUrl();

			$response_data = array(
				'success' => true,
				'auth_url' => $auth_url,
				'scopes' => $this->scopes,
				'redirect_uri' => $this->redirect_uri,
			);

			$this->log_info('Successfully generated OAuth authorization URL', array('user_id' => get_current_user_id()));

			return new WP_REST_Response($response_data, 200);

		} catch (\Exception $e) {
			$this->log_error('Error generating OAuth authorization URL', array(
				'error_message' => $e->getMessage(),
				'user_id' => get_current_user_id(),
			));
			return new WP_Error('auth_error', __('Failed to generate authorization URL.', 'wpmudev-plugin-test'), array('status' => 500));
		}
	}

	/**
	 * Handle OAuth callback.
	 *
	 * @param WP_REST_Request $request REST request object.
	 * @return void Redirects user to admin page.
	 */
	public function handle_callback(WP_REST_Request $request)
	{
		$code = $request->get_param('code');
		$state = $request->get_param('state');
		$error = $request->get_param('error');

		// Check for OAuth errors
		if (!empty($error)) {
			$error_description = $request->get_param('error_description');
			wp_die(
				sprintf(
					/* translators: %1$s: error code, %2$s: error description */
					__('OAuth Error: %1$s - %2$s', 'wpmudev-plugin-test'),
					esc_html($error),
					esc_html($error_description ?: 'Unknown error')
				)
			);
		}

		if (empty($code)) {
			wp_die(__('Authorization code not received.', 'wpmudev-plugin-test'));
		}

		// Verify state parameter for CSRF protection
		if (empty($state)) {
			wp_die(__('Missing state parameter.', 'wpmudev-plugin-test'));
		}

		// Extract user ID from state and verify
		$stored_user_id = get_transient('wpmudev_oauth_state_' . $state);
		if ($stored_user_id === false) {
			wp_die(__('Invalid or expired state parameter.', 'wpmudev-plugin-test'));
		}

		// Clean up the state
		delete_transient('wpmudev_oauth_state_' . $state);
		// Set the user context for token storage
		if (!is_user_logged_in() && $stored_user_id) {
			wp_set_current_user($stored_user_id);
		}

		if (!$this->client) {
			wp_die(__('Google Client not initialized.', 'wpmudev-plugin-test'));
		}

		try {
			// Exchange authorization code for access token
			$token_data = $this->client->fetchAccessTokenWithAuthCode($code);
			if (array_key_exists('error', $token_data)) {
				wp_die(
					sprintf(
						/* translators: %s: error message */
						__('Failed to get access token: %s', 'wpmudev-plugin-test'),
						esc_html($token_data['error_description'] ?? $token_data['error'])
					)
				);
			}

			// Store tokens using the tokens service
			$store_result = $this->tokens_service->store($token_data);
			if (!$store_result) {
				wp_die(__('Failed to store access tokens.', 'wpmudev-plugin-test'));
			}

			$this->log_info('Successfully stored OAuth tokens', array('user_id' => get_current_user_id()));

			// Redirect back to admin page with success message
			wp_redirect(admin_url('admin.php?page=wpmudev_plugintest_drive&auth=success'));
			exit;

		} catch (\Exception $e) {
			wp_die(
				sprintf(
					/* translators: %s: error message */
					__('Failed to complete OAuth flow: %s', 'wpmudev-plugin-test'),
					esc_html($e->getMessage())
				)
			);
		}
	}



	/**
	 * List files in Google Drive.
	 *
	 * @param WP_REST_Request $request REST request object.
	 * @return WP_REST_Response|WP_Error Response object or error.
	 */
	public function list_files(WP_REST_Request $request)
	{
		// Verify nonce for security
		if (!$this->verify_nonce($request)) {
			$this->log_error('Invalid nonce in list_files request', array('user_id' => get_current_user_id()));
			return new WP_Error('invalid_nonce', __('Invalid security token.', 'wpmudev-plugin-test'), array('status' => 403));
		}

		if (!$this->ensure_valid_token()) {
			$this->log_error('No valid access token for list_files', array('user_id' => get_current_user_id()));
			return new WP_Error('no_access_token', __('Not authenticated with Google Drive.', 'wpmudev-plugin-test'), array('status' => 401));
		}

		try {
			// Get and validate pagination parameters
			$page_size = $request->get_param('page_size');
			$page_token = $request->get_param('page_token');
			$query = $request->get_param('q');
			$folder_id = $request->get_param('folder_id');

			// Validate and sanitize page_size
			if (!empty($page_size)) {
				$page_size = absint($page_size);
				if ($page_size < 1 || $page_size > 100) {
					return new WP_Error('invalid_page_size', __('Page size must be between 1 and 100.', 'wpmudev-plugin-test'), array('status' => 400));
				}
			} else {
				$page_size = 20; // Default page size
			}

			// Validate and sanitize page_token
			if (!empty($page_token)) {
				$page_token = sanitize_text_field($page_token);
				if (!preg_match('/^[a-zA-Z0-9_\-=]+$/', $page_token)) {
					return new WP_Error('invalid_page_token', __('Invalid page token format.', 'wpmudev-plugin-test'), array('status' => 400));
				}
			}

			// Validate and sanitize query
			if (!empty($query)) {
				$query = sanitize_text_field($query);
				// Basic validation for Google Drive query syntax
				if (strlen($query) > 500) {
					return new WP_Error('invalid_query', __('Query too long. Maximum 500 characters allowed.', 'wpmudev-plugin-test'), array('status' => 400));
				}
			} else {
				$query = 'trashed=false'; // Default query
			}

			// Validate and sanitize folder_id
			if (!empty($folder_id)) {
				$folder_id = sanitize_text_field($folder_id);
				if (!preg_match('/^[a-zA-Z0-9_\-]+$/', $folder_id)) {
					return new WP_Error('invalid_folder_id', __('Invalid folder ID format.', 'wpmudev-plugin-test'), array('status' => 400));
				}
				// Add folder filter to query
				$query .= " and '" . $folder_id . "' in parents";
			}

			$options = array(
				'pageSize' => $page_size,
				'q' => $query,
				'fields' => 'nextPageToken,files(id,name,mimeType,size,modifiedTime,webViewLink,parents)',
				'orderBy' => 'modifiedTime desc',
			);

			if (!empty($page_token)) {
				$options['pageToken'] = $page_token;
			}

			$this->log_info('Listing Google Drive files', array(
				'page_size' => $page_size,
				'query' => $query,
				'user_id' => get_current_user_id(),
			));

			$results = $this->drive_service->files->listFiles($options);
			$files = $results->getFiles();

			$file_list = array();
			foreach ($files as $file) {
				$file_data = array(
					'id' => $file->getId(),
					'name' => $file->getName(),
					'mimeType' => $file->getMimeType(),
					'size' => $file->getSize(),
					'modifiedTime' => $file->getModifiedTime(),
					'webViewLink' => $file->getWebViewLink(),
					'parents' => $file->getParents(),
					'isFolder' => $file->getMimeType() === 'application/vnd.google-apps.folder',
				);

				// Format file size for display
				if ($file_data['size']) {
					$file_data['formattedSize'] = $this->format_file_size($file_data['size']);
				}

				// Format modification time
				if ($file_data['modifiedTime']) {
					$file_data['formattedModifiedTime'] = $this->format_date_time($file_data['modifiedTime']);
				}

				$file_list[] = $file_data;
			}

			$response_data = array(
				'success' => true,
				'files' => $file_list,
				'nextPageToken' => $results->getNextPageToken(),
				'totalFiles' => count($file_list),
				'pageSize' => $page_size,
			);

			$this->log_info('Successfully listed Google Drive files', array(
				'file_count' => count($file_list),
				'user_id' => get_current_user_id(),
			));

			return new WP_REST_Response($response_data, 200);

		} catch (\Google_Service_Exception $e) {
			$error_message = $e->getMessage();
			$error_code = $e->getCode();

			$this->log_error('Google Drive API error in list_files', array(
				'error_code' => $error_code,
				'error_message' => $error_message,
				'user_id' => get_current_user_id(),
			));

			// Handle specific Google API errors
			if ($error_code === 401) {
				return new WP_Error('unauthorized', __('Google Drive authorization expired. Please re-authenticate.', 'wpmudev-plugin-test'), array('status' => 401));
			} elseif ($error_code === 403) {
				return new WP_Error('forbidden', __('Access denied to Google Drive. Please check your permissions.', 'wpmudev-plugin-test'), array('status' => 403));
			} elseif ($error_code === 404) {
				return new WP_Error('not_found', __('Requested folder not found in Google Drive.', 'wpmudev-plugin-test'), array('status' => 404));
			} else {
				return new WP_Error('google_api_error', sprintf(__('Google Drive API error: %s', 'wpmudev-plugin-test'), $error_message), array('status' => 500));
			}
		} catch (\Exception $e) {
			$this->log_error('Unexpected error in list_files', array(
				'error_message' => $e->getMessage(),
				'user_id' => get_current_user_id(),
			));
			return new WP_Error('api_error', __('An unexpected error occurred while listing files.', 'wpmudev-plugin-test'), array('status' => 500));
		}
	}

	/**
	 * Upload file to Google Drive.
	 *
	 * @param WP_REST_Request $request REST request object.
	 * @return WP_REST_Response|WP_Error Response object or error.
	 */
	public function upload_file(WP_REST_Request $request)
	{
		// Verify nonce for security
		if (!$this->verify_nonce($request)) {
			$this->log_error('Invalid nonce in upload_file request', array('user_id' => get_current_user_id()));
			return new WP_Error('invalid_nonce', __('Invalid security token.', 'wpmudev-plugin-test'), array('status' => 403));
		}

		if (!$this->ensure_valid_token()) {
			$this->log_error('No valid access token for upload_file', array('user_id' => get_current_user_id()));
			return new WP_Error('no_access_token', __('Not authenticated with Google Drive.', 'wpmudev-plugin-test'), array('status' => 401));
		}

		$files = $request->get_file_params();

		if (empty($files['file'])) {
			$this->log_error('No file provided in upload_file request', array('user_id' => get_current_user_id()));
			return new WP_Error('no_file', __('No file provided.', 'wpmudev-plugin-test'), array('status' => 400));
		}

		$file = $files['file'];

		// Validate file upload
		$validation_result = $this->validate_file_upload($file);
		if (is_wp_error($validation_result)) {
			$this->log_error('File validation failed in upload_file', array(
				'error' => $validation_result->get_error_message(),
				'user_id' => get_current_user_id(),
			));
			return new WP_Error($validation_result->get_error_code(), $validation_result->get_error_message(), array('status' => 400));
		}

		// Get optional parent folder ID
		$parent_folder_id = $request->get_param('parent_folder_id');
		if (!empty($parent_folder_id)) {
			$parent_folder_id = sanitize_text_field($parent_folder_id);
			if (!preg_match('/^[a-zA-Z0-9_\-]+$/', $parent_folder_id)) {
				return new WP_Error('invalid_parent_folder', __('Invalid parent folder ID format.', 'wpmudev-plugin-test'), array('status' => 400));
			}
		}

		try {
			$this->log_info('Starting file upload to Google Drive', array(
				'filename' => $file['name'],
				'size' => $file['size'],
				'type' => $file['type'],
				'user_id' => get_current_user_id(),
			));

			// Create file metadata
			$drive_file = new Google_Service_Drive_DriveFile();
			$drive_file->setName(sanitize_file_name($file['name']));

			// Set parent folder if specified
			if (!empty($parent_folder_id)) {
				$drive_file->setParents(array($parent_folder_id));
			}

			// Upload file
			$result = $this->drive_service->files->create(
				$drive_file,
				array(
					'data' => file_get_contents($file['tmp_name']),
					'mimeType' => $file['type'],
					'uploadType' => 'multipart',
					'fields' => 'id,name,mimeType,size,webViewLink,parents',
				)
			);

			$response_data = array(
				'success' => true,
				'file' => array(
					'id' => $result->getId(),
					'name' => $result->getName(),
					'mimeType' => $result->getMimeType(),
					'size' => $result->getSize(),
					'webViewLink' => $result->getWebViewLink(),
					'parents' => $result->getParents(),
				),
			);

			// Add formatted size
			if ($result->getSize()) {
				$response_data['file']['formattedSize'] = $this->format_file_size($result->getSize());
			}

			$this->log_info('Successfully uploaded file to Google Drive', array(
				'file_id' => $result->getId(),
				'filename' => $result->getName(),
				'user_id' => get_current_user_id(),
			));

			return new WP_REST_Response($response_data, 200);

		} catch (\Google_Service_Exception $e) {
			$error_message = $e->getMessage();
			$error_code = $e->getCode();

			$this->log_error('Google Drive API error in upload_file', array(
				'error_code' => $error_code,
				'error_message' => $error_message,
				'filename' => $file['name'],
				'user_id' => get_current_user_id(),
			));

			// Handle specific Google API errors
			if ($error_code === 401) {
				return new WP_Error('unauthorized', __('Google Drive authorization expired. Please re-authenticate.', 'wpmudev-plugin-test'), array('status' => 401));
			} elseif ($error_code === 403) {
				return new WP_Error('forbidden', __('Access denied to Google Drive. Please check your permissions.', 'wpmudev-plugin-test'), array('status' => 403));
			} elseif ($error_code === 404) {
				return new WP_Error('parent_not_found', __('Parent folder not found in Google Drive.', 'wpmudev-plugin-test'), array('status' => 404));
			} else {
				return new WP_Error('google_api_error', sprintf(__('Google Drive API error: %s', 'wpmudev-plugin-test'), $error_message), array('status' => 500));
			}
		} catch (\Exception $e) {
			$this->log_error('Unexpected error in upload_file', array(
				'error_message' => $e->getMessage(),
				'filename' => $file['name'],
				'user_id' => get_current_user_id(),
			));
			return new WP_Error('upload_failed', __('An unexpected error occurred while uploading the file.', 'wpmudev-plugin-test'), array('status' => 500));
		}
	}

	/**
	 * Download file from Google Drive.
	 *
	 * @param WP_REST_Request $request REST request object.
	 * @return WP_REST_Response|WP_Error Response object or error.
	 */
	public function download_file(WP_REST_Request $request)
	{
		// Verify nonce for security
		if (!$this->verify_nonce($request)) {
			$this->log_error('Invalid nonce in download_file request', array('user_id' => get_current_user_id()));
			return new WP_Error('invalid_nonce', __('Invalid security token.', 'wpmudev-plugin-test'), array('status' => 403));
		}

		if (!$this->ensure_valid_token()) {
			$this->log_error('No valid access token for download_file', array('user_id' => get_current_user_id()));
			return new WP_Error('no_access_token', __('Not authenticated with Google Drive.', 'wpmudev-plugin-test'), array('status' => 401));
		}

		$file_id = $request->get_param('file_id');

		if (empty($file_id)) {
			$this->log_error('Missing file_id in download_file request', array('user_id' => get_current_user_id()));
			return new WP_Error('missing_file_id', __('File ID is required.', 'wpmudev-plugin-test'), array('status' => 400));
		}

		// Validate and sanitize file_id
		$file_id = sanitize_text_field($file_id);
		if (!preg_match('/^[a-zA-Z0-9_\-]+$/', $file_id)) {
			return new WP_Error('invalid_file_id', __('Invalid file ID format.', 'wpmudev-plugin-test'), array('status' => 400));
		}

		try {
			$this->log_info('Starting file download from Google Drive', array(
				'file_id' => $file_id,
				'user_id' => get_current_user_id(),
			));

			// Get file metadata first
			$file = $this->drive_service->files->get($file_id, array(
				'fields' => 'id,name,mimeType,size',
			));

			// Check if it's a Google Workspace document that needs export
			$mime_type = $file->getMimeType();
			$export_formats = array(
				'application/vnd.google-apps.document' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
				'application/vnd.google-apps.spreadsheet' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
				'application/vnd.google-apps.presentation' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
			);

			if (array_key_exists($mime_type, $export_formats)) {
				// Export Google Workspace document
				$export_mime_type = $export_formats[$mime_type];
				$response = $this->drive_service->files->export($file_id, $export_mime_type);
				$content = $response->getBody()->getContents();
				$actual_mime_type = $export_mime_type;
			} else {
				// Download regular file
				$response = $this->drive_service->files->get($file_id, array(
					'alt' => 'media',
				));
				$content = $response->getBody()->getContents();
				$actual_mime_type = $mime_type;
			}

			// Check file size limit for base64 encoding (max 50MB)
			$content_size = strlen($content);
			if ($content_size > 50 * 1024 * 1024) {
				return new WP_Error('file_too_large', __('File too large to download via API. Please use direct download link.', 'wpmudev-plugin-test'), array('status' => 413));
			}

			$response_data = array(
				'success' => true,
				'content' => base64_encode($content),
				'filename' => $file->getName(),
				'mimeType' => $actual_mime_type,
				'size' => $content_size,
			);

			// Add formatted size
			$response_data['formattedSize'] = $this->format_file_size($content_size);

			$this->log_info('Successfully downloaded file from Google Drive', array(
				'file_id' => $file_id,
				'filename' => $file->getName(),
				'size' => $content_size,
				'user_id' => get_current_user_id(),
			));

			return new WP_REST_Response($response_data, 200);

		} catch (\Google_Service_Exception $e) {
			$error_message = $e->getMessage();
			$error_code = $e->getCode();

			$this->log_error('Google Drive API error in download_file', array(
				'error_code' => $error_code,
				'error_message' => $error_message,
				'file_id' => $file_id,
				'user_id' => get_current_user_id(),
			));

			// Handle specific Google API errors
			if ($error_code === 401) {
				return new WP_Error('unauthorized', __('Google Drive authorization expired. Please re-authenticate.', 'wpmudev-plugin-test'), array('status' => 401));
			} elseif ($error_code === 403) {
				return new WP_Error('forbidden', __('Access denied to this file. Please check your permissions.', 'wpmudev-plugin-test'), array('status' => 403));
			} elseif ($error_code === 404) {
				return new WP_Error('file_not_found', __('File not found in Google Drive.', 'wpmudev-plugin-test'), array('status' => 404));
			} else {
				return new WP_Error('google_api_error', sprintf(__('Google Drive API error: %s', 'wpmudev-plugin-test'), $error_message), array('status' => 500));
			}
		} catch (\Exception $e) {
			$this->log_error('Unexpected error in download_file', array(
				'error_message' => $e->getMessage(),
				'file_id' => $file_id,
				'user_id' => get_current_user_id(),
			));
			return new WP_Error('download_failed', __('An unexpected error occurred while downloading the file.', 'wpmudev-plugin-test'), array('status' => 500));
		}
	}

	/**
	 * Create folder in Google Drive.
	 *
	 * @param WP_REST_Request $request REST request object.
	 * @return WP_REST_Response|WP_Error Response object or error.
	 */
	public function create_folder(WP_REST_Request $request)
	{
		// Verify nonce for security
		if (!$this->verify_nonce($request)) {
			$this->log_error('Invalid nonce in create_folder request', array('user_id' => get_current_user_id()));
			return new WP_Error('invalid_nonce', __('Invalid security token.', 'wpmudev-plugin-test'), array('status' => 403));
		}

		if (!$this->ensure_valid_token()) {
			$this->log_error('No valid access token for create_folder', array('user_id' => get_current_user_id()));
			return new WP_Error('no_access_token', __('Not authenticated with Google Drive.', 'wpmudev-plugin-test'), array('status' => 401));
		}

		$name = $request->get_param('name');

		// Validate and sanitize folder name
		$sanitized_name = $this->sanitize_folder_name($name);
		if (is_wp_error($sanitized_name)) {
			$this->log_error('Invalid folder name in create_folder', array(
				'error' => $sanitized_name->get_error_message(),
				'name' => $name,
				'user_id' => get_current_user_id(),
			));
			return new WP_Error($sanitized_name->get_error_code(), $sanitized_name->get_error_message(), array('status' => 400));
		}

		// Get optional parent folder ID
		$parent_folder_id = $request->get_param('parent_folder_id');
		if (!empty($parent_folder_id)) {
			$parent_folder_id = sanitize_text_field($parent_folder_id);
			if (!preg_match('/^[a-zA-Z0-9_\-]+$/', $parent_folder_id)) {
				return new WP_Error('invalid_parent_folder', __('Invalid parent folder ID format.', 'wpmudev-plugin-test'), array('status' => 400));
			}
		}

		try {
			$this->log_info('Creating folder in Google Drive', array(
				'folder_name' => $sanitized_name,
				'parent_folder_id' => $parent_folder_id,
				'user_id' => get_current_user_id(),
			));

			$folder = new Google_Service_Drive_DriveFile();
			$folder->setName($sanitized_name);
			$folder->setMimeType('application/vnd.google-apps.folder');

			// Set parent folder if specified
			if (!empty($parent_folder_id)) {
				$folder->setParents(array($parent_folder_id));
			}

			$result = $this->drive_service->files->create($folder, array(
				'fields' => 'id,name,mimeType,webViewLink,parents,createdTime',
			));

			$response_data = array(
				'success' => true,
				'folder' => array(
					'id' => $result->getId(),
					'name' => $result->getName(),
					'mimeType' => $result->getMimeType(),
					'webViewLink' => $result->getWebViewLink(),
					'parents' => $result->getParents(),
					'createdTime' => $result->getCreatedTime(),
					'isFolder' => true,
				),
			);

			// Format creation time
			if ($result->getCreatedTime()) {
				$response_data['folder']['formattedCreatedTime'] = $this->format_date_time($result->getCreatedTime());
			}

			$this->log_info('Successfully created folder in Google Drive', array(
				'folder_id' => $result->getId(),
				'folder_name' => $result->getName(),
				'user_id' => get_current_user_id(),
			));

			return new WP_REST_Response($response_data, 201);

		} catch (\Google_Service_Exception $e) {
			$error_message = $e->getMessage();
			$error_code = $e->getCode();

			$this->log_error('Google Drive API error in create_folder', array(
				'error_code' => $error_code,
				'error_message' => $error_message,
				'folder_name' => $sanitized_name,
				'user_id' => get_current_user_id(),
			));

			// Handle specific Google API errors
			if ($error_code === 401) {
				return new WP_Error('unauthorized', __('Google Drive authorization expired. Please re-authenticate.', 'wpmudev-plugin-test'), array('status' => 401));
			} elseif ($error_code === 403) {
				return new WP_Error('forbidden', __('Access denied to Google Drive. Please check your permissions.', 'wpmudev-plugin-test'), array('status' => 403));
			} elseif ($error_code === 404) {
				return new WP_Error('parent_not_found', __('Parent folder not found in Google Drive.', 'wpmudev-plugin-test'), array('status' => 404));
			} else {
				return new WP_Error('google_api_error', sprintf(__('Google Drive API error: %s', 'wpmudev-plugin-test'), $error_message), array('status' => 500));
			}
		} catch (\Exception $e) {
			$this->log_error('Unexpected error in create_folder', array(
				'error_message' => $e->getMessage(),
				'folder_name' => $sanitized_name,
				'user_id' => get_current_user_id(),
			));
			return new WP_Error('create_failed', __('An unexpected error occurred while creating the folder.', 'wpmudev-plugin-test'), array('status' => 500));
		}
	}

	/**
	 * Get authentication status.
	 *
	 * @param WP_REST_Request $request REST request object.
	 * @return WP_REST_Response Response object.
	 */
	public function get_auth_status(WP_REST_Request $request)
	{
		// Verify nonce for security
		if (!$this->verify_nonce($request)) {
			return new WP_Error('invalid_nonce', __('Invalid security token.', 'wpmudev-plugin-test'), array('status' => 403));
		}

		$has_credentials = false;
		$is_authenticated = false;
		$debug_info = array();

		// Check if credentials exist
		$credentials = $this->credentials_service->get();
		if ($credentials && !empty($credentials['client_id']) && !empty($credentials['client_secret'])) {
			$has_credentials = true;
			$debug_info['credentials_found'] = true;
		} else {
			$debug_info['credentials_found'] = false;
		}

		// Check if authenticated
		if ($has_credentials) {
			// Check if we have tokens
			$access_token = $this->tokens_service->get_access_token();
			$debug_info['has_access_token'] = !empty($access_token);

			if ($access_token) {
				$debug_info['token_expired'] = $this->tokens_service->is_expired();
				$debug_info['has_refresh_token'] = !empty($this->tokens_service->get_refresh_token());
			}

			// Check if client is initialized
			$debug_info['client_initialized'] = !empty($this->client);

			// Check if tokens are valid
			$debug_info['tokens_valid'] = $this->tokens_service->has_valid_tokens();

			if ($this->ensure_valid_token()) {
				$is_authenticated = true;
			}
		}

		$response_data = array(
			'success' => true,
			'hasCredentials' => $has_credentials,
			'isAuthenticated' => $is_authenticated,
			'redirectUri' => $this->redirect_uri,
		);

		// Add debug info in development
		if (defined('WP_DEBUG') && WP_DEBUG) {
			$response_data['debug'] = $debug_info;
		}

		return new WP_REST_Response($response_data, 200);
	}

	/**
	 * Disconnect from Google Drive.
	 *
	 * @param WP_REST_Request $request REST request object.
	 * @return WP_REST_Response|WP_Error Response object or error.
	 */
	public function disconnect(WP_REST_Request $request)
	{
		// Verify nonce for security
		if (!$this->verify_nonce($request)) {
			return new WP_Error('invalid_nonce', __('Invalid security token.', 'wpmudev-plugin-test'), array('status' => 403));
		}

		try {
			$this->log_info('Disconnecting from Google Drive', array('user_id' => get_current_user_id()));

			// Revoke tokens
			$this->tokens_service->revoke();

			$this->log_info('Successfully disconnected from Google Drive', array('user_id' => get_current_user_id()));

			return new WP_REST_Response(array(
				'success' => true,
				'message' => __('Successfully disconnected from Google Drive.', 'wpmudev-plugin-test'),
			), 200);

		} catch (\Exception $e) {
			$this->log_error('Error disconnecting from Google Drive', array(
				'error_message' => $e->getMessage(),
				'user_id' => get_current_user_id(),
			));
			return new WP_Error('disconnect_error', __('Failed to disconnect from Google Drive.', 'wpmudev-plugin-test'), array('status' => 500));
		}
	}

	/**
	 * Check if user has permission to access endpoints.
	 *
	 * @param WP_REST_Request $request REST request object.
	 * @return bool True if user has permission, false otherwise.
	 */
	public function check_permissions(WP_REST_Request $request)
	{
		return current_user_can('manage_options');
	}

	/**
	 * Validate client ID parameter.
	 *
	 * @param string $value Client ID value.
	 * @param WP_REST_Request $request REST request object.
	 * @param string $param Parameter name.
	 * @return bool|WP_Error True if valid, WP_Error if invalid.
	 */
	public function validate_client_id($value, $request, $param)
	{
		if (empty($value)) {
			return new WP_Error('invalid_client_id', __('Client ID is required.', 'wpmudev-plugin-test'));
		}

		if (!is_string($value)) {
			return new WP_Error('invalid_client_id', __('Client ID must be a string.', 'wpmudev-plugin-test'));
		}

		if (strlen($value) < 10) {
			return new WP_Error('invalid_client_id', __('Client ID appears to be too short.', 'wpmudev-plugin-test'));
		}

		if (!preg_match('/^[a-zA-Z0-9\-_.]+$/', $value)) {
			return new WP_Error('invalid_client_id', __('Client ID contains invalid characters.', 'wpmudev-plugin-test'));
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
	public function validate_client_secret($value, $request, $param)
	{
		if (empty($value)) {
			return new WP_Error('invalid_client_secret', __('Client Secret is required.', 'wpmudev-plugin-test'));
		}

		if (!is_string($value)) {
			return new WP_Error('invalid_client_secret', __('Client Secret must be a string.', 'wpmudev-plugin-test'));
		}

		if (strlen($value) < 10) {
			return new WP_Error('invalid_client_secret', __('Client Secret appears to be too short.', 'wpmudev-plugin-test'));
		}

		if (!preg_match('/^[a-zA-Z0-9\-_]+$/', $value)) {
			return new WP_Error('invalid_client_secret', __('Client Secret contains invalid characters.', 'wpmudev-plugin-test'));
		}

		return true;
	}

	/**
	 * Verify nonce for security.
	 *
	 * @param WP_REST_Request $request REST request object.
	 * @return bool True if nonce is valid, false otherwise.
	 */
	private function verify_nonce(WP_REST_Request $request)
	{
		$nonce = $request->get_header('X-WP-Nonce');
		if (empty($nonce)) {
			$nonce = $request->get_param('_wpnonce');
		}

		if (empty($nonce)) {
			return false;
		}

		// wp_verify_nonce returns 1 for success, convert to boolean
		return (bool) wp_verify_nonce($nonce, 'wp_rest');
	}

	/**
	 * Format file size in human readable format.
	 *
	 * @param int $size File size in bytes.
	 * @return string Formatted file size.
	 */
	private function format_file_size($size)
	{
		if (empty($size) || !is_numeric($size)) {
			return '';
		}

		$size = (int) $size;
		$units = array('B', 'KB', 'MB', 'GB', 'TB');

		for ($i = 0; $size >= 1024 && $i < count($units) - 1; $i++) {
			$size /= 1024;
		}

		return round($size, 2) . ' ' . $units[$i];
	}

	/**
	 * Format date time for display.
	 *
	 * @param string $datetime ISO 8601 datetime string.
	 * @return string Formatted datetime.
	 */
	private function format_date_time($datetime)
	{
		if (empty($datetime)) {
			return '';
		}

		try {
			$date = new \DateTime($datetime);
			return $date->format(get_option('date_format') . ' ' . get_option('time_format'));
		} catch (\Exception $e) {
			return $datetime; // Return original if parsing fails
		}
	}

	/**
	 * Ensure we have a valid access token.
	 *
	 * @return bool True if we have a valid token, false otherwise.
	 */
	private function ensure_valid_token()
	{
		// Check if we have valid tokens
		$has_valid_tokens = $this->tokens_service->has_valid_tokens();
		error_log('ensure_valid_token: has_valid_tokens = ' . ($has_valid_tokens ? 'true' : 'false'));

		if (!$has_valid_tokens) {
			$access_token = $this->tokens_service->get_access_token();
			$is_expired = $this->tokens_service->is_expired();
			$refresh_token = $this->tokens_service->get_refresh_token();

			error_log('ensure_valid_token: access_token exists = ' . ($access_token ? 'true' : 'false'));
			error_log('ensure_valid_token: is_expired = ' . ($is_expired ? 'true' : 'false'));
			error_log('ensure_valid_token: refresh_token exists = ' . ($refresh_token ? 'true' : 'false'));

			return false;
		}

		// Make sure Google Client is set up
		if (!$this->client) {
			error_log('ensure_valid_token: client not initialized, calling setup_google_client');
			$this->setup_google_client();
			if (!$this->client) {
				error_log('ensure_valid_token: setup_google_client failed');
				return false;
			}
			error_log('ensure_valid_token: client initialized successfully');
		}

		// Set the access token on the client
		$access_token = $this->tokens_service->get_access_token();
		if ($access_token) {
			error_log('ensure_valid_token: setting access token on client');
			$this->client->setAccessToken($access_token);
			return true;
		}

		error_log('ensure_valid_token: no access token available');
		return false;
	}

	/**
	 * Log error message.
	 *
	 * @param string $message Error message.
	 * @param array  $context Additional context data.
	 */
	private function log_error($message, $context = array())
	{
		if (function_exists('error_log')) {
			$log_message = '[WPMU DEV Plugin Test - Drive API] ERROR: ' . $message;
			if (!empty($context)) {
				$log_message .= ' Context: ' . wp_json_encode($context);
			}
			error_log($log_message);
		}
	}

	/**
	 * Log info message.
	 *
	 * @param string $message Info message.
	 * @param array  $context Additional context data.
	 */
	private function log_info($message, $context = array())
	{
		if (defined('WP_DEBUG') && WP_DEBUG && function_exists('error_log')) {
			$log_message = '[WPMU DEV Plugin Test - Drive API] INFO: ' . $message;
			if (!empty($context)) {
				$log_message .= ' Context: ' . wp_json_encode($context);
			}
			error_log($log_message);
		}
	}

	/**
	 * Validate file upload parameters.
	 *
	 * @param array $file File data from $_FILES.
	 * @return bool|WP_Error True if valid, WP_Error if invalid.
	 */
	private function validate_file_upload($file)
	{
		if (empty($file) || !is_array($file)) {
			return new WP_Error('no_file', __('No file provided.', 'wpmudev-plugin-test'));
		}

		if ($file['error'] !== UPLOAD_ERR_OK) {
			$error_messages = array(
				UPLOAD_ERR_INI_SIZE => __('File exceeds maximum upload size.', 'wpmudev-plugin-test'),
				UPLOAD_ERR_FORM_SIZE => __('File exceeds form maximum size.', 'wpmudev-plugin-test'),
				UPLOAD_ERR_PARTIAL => __('File was only partially uploaded.', 'wpmudev-plugin-test'),
				UPLOAD_ERR_NO_FILE => __('No file was uploaded.', 'wpmudev-plugin-test'),
				UPLOAD_ERR_NO_TMP_DIR => __('Missing temporary folder.', 'wpmudev-plugin-test'),
				UPLOAD_ERR_CANT_WRITE => __('Failed to write file to disk.', 'wpmudev-plugin-test'),
				UPLOAD_ERR_EXTENSION => __('File upload stopped by extension.', 'wpmudev-plugin-test'),
			);

			$error_message = isset($error_messages[$file['error']])
				? $error_messages[$file['error']]
				: __('Unknown upload error.', 'wpmudev-plugin-test');

			return new WP_Error('upload_error', $error_message);
		}

		// Check file size (max 100MB)
		$max_size = 100 * 1024 * 1024; // 100MB in bytes
		if ($file['size'] > $max_size) {
			return new WP_Error('file_too_large', __('File size exceeds 100MB limit.', 'wpmudev-plugin-test'));
		}

		// Check if file exists and is readable
		if (!file_exists($file['tmp_name']) || !is_readable($file['tmp_name'])) {
			return new WP_Error('file_not_readable', __('Uploaded file is not readable.', 'wpmudev-plugin-test'));
		}

		// Validate file name
		if (empty($file['name']) || strlen($file['name']) > 255) {
			return new WP_Error('invalid_filename', __('Invalid or too long filename.', 'wpmudev-plugin-test'));
		}

		// Basic MIME type validation
		$allowed_types = array(
			'image/jpeg',
			'image/png',
			'image/gif',
			'image/webp',
			'application/pdf',
			'text/plain',
			'text/csv',
			'application/msword',
			'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
			'application/vnd.ms-excel',
			'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
			'application/zip',
			'application/x-zip-compressed',
		);

		if (!empty($file['type']) && !in_array($file['type'], $allowed_types, true)) {
			return new WP_Error('invalid_file_type', __('File type not allowed.', 'wpmudev-plugin-test'));
		}

		return true;
	}

	/**
	 * Sanitize folder name.
	 *
	 * @param string $name Folder name.
	 * @return string|WP_Error Sanitized name or error.
	 */
	private function sanitize_folder_name($name)
	{
		if (empty($name)) {
			return new WP_Error('missing_name', __('Folder name is required.', 'wpmudev-plugin-test'));
		}

		$name = sanitize_text_field($name);
		$name = trim($name);

		if (empty($name)) {
			return new WP_Error('invalid_name', __('Folder name cannot be empty after sanitization.', 'wpmudev-plugin-test'));
		}

		if (strlen($name) > 255) {
			return new WP_Error('name_too_long', __('Folder name too long. Maximum 255 characters allowed.', 'wpmudev-plugin-test'));
		}

		// Check for invalid characters
		if (preg_match('/[\/\\\\:*?"<>|]/', $name)) {
			return new WP_Error('invalid_characters', __('Folder name contains invalid characters.', 'wpmudev-plugin-test'));
		}

		return $name;
	}

	/**
	 * Validate page size parameter.
	 *
	 * @param int $value Page size value.
	 * @param WP_REST_Request $request REST request object.
	 * @param string $param Parameter name.
	 * @return bool|WP_Error True if valid, WP_Error if invalid.
	 */
	public function validate_page_size($value, $request, $param)
	{
		if (empty($value)) {
			return true; // Optional parameter
		}

		$value = absint($value);
		if ($value < 1 || $value > 100) {
			return new WP_Error('invalid_page_size', __('Page size must be between 1 and 100.', 'wpmudev-plugin-test'));
		}

		return true;
	}

	/**
	 * Validate page token parameter.
	 *
	 * @param string $value Page token value.
	 * @param WP_REST_Request $request REST request object.
	 * @param string $param Parameter name.
	 * @return bool|WP_Error True if valid, WP_Error if invalid.
	 */
	public function validate_page_token($value, $request, $param)
	{
		if (empty($value)) {
			return true; // Optional parameter
		}

		if (!is_string($value)) {
			return new WP_Error('invalid_page_token', __('Page token must be a string.', 'wpmudev-plugin-test'));
		}

		if (!preg_match('/^[a-zA-Z0-9_\-=]+$/', $value)) {
			return new WP_Error('invalid_page_token', __('Invalid page token format.', 'wpmudev-plugin-test'));
		}

		return true;
	}

	/**
	 * Validate query parameter.
	 *
	 * @param string $value Query value.
	 * @param WP_REST_Request $request REST request object.
	 * @param string $param Parameter name.
	 * @return bool|WP_Error True if valid, WP_Error if invalid.
	 */
	public function validate_query($value, $request, $param)
	{
		if (empty($value)) {
			return true; // Optional parameter
		}

		if (!is_string($value)) {
			return new WP_Error('invalid_query', __('Query must be a string.', 'wpmudev-plugin-test'));
		}

		if (strlen($value) > 500) {
			return new WP_Error('invalid_query', __('Query too long. Maximum 500 characters allowed.', 'wpmudev-plugin-test'));
		}

		return true;
	}

	/**
	 * Validate folder ID parameter.
	 *
	 * @param string $value Folder ID value.
	 * @param WP_REST_Request $request REST request object.
	 * @param string $param Parameter name.
	 * @return bool|WP_Error True if valid, WP_Error if invalid.
	 */
	public function validate_folder_id($value, $request, $param)
	{
		if (empty($value)) {
			return true; // Optional parameter
		}

		if (!is_string($value)) {
			return new WP_Error('invalid_folder_id', __('Folder ID must be a string.', 'wpmudev-plugin-test'));
		}

		if (!preg_match('/^[a-zA-Z0-9_\-]+$/', $value)) {
			return new WP_Error('invalid_folder_id', __('Invalid folder ID format.', 'wpmudev-plugin-test'));
		}

		return true;
	}

	/**
	 * Validate file ID parameter.
	 *
	 * @param string $value File ID value.
	 * @param WP_REST_Request $request REST request object.
	 * @param string $param Parameter name.
	 * @return bool|WP_Error True if valid, WP_Error if invalid.
	 */
	public function validate_file_id($value, $request, $param)
	{
		if (empty($value)) {
			return new WP_Error('missing_file_id', __('File ID is required.', 'wpmudev-plugin-test'));
		}

		if (!is_string($value)) {
			return new WP_Error('invalid_file_id', __('File ID must be a string.', 'wpmudev-plugin-test'));
		}

		if (!preg_match('/^[a-zA-Z0-9_\-]+$/', $value)) {
			return new WP_Error('invalid_file_id', __('Invalid file ID format.', 'wpmudev-plugin-test'));
		}

		return true;
	}

	/**
	 * Validate folder name parameter.
	 *
	 * @param string $value Folder name value.
	 * @param WP_REST_Request $request REST request object.
	 * @param string $param Parameter name.
	 * @return bool|WP_Error True if valid, WP_Error if invalid.
	 */
	public function validate_folder_name($value, $request, $param)
	{
		$result = $this->sanitize_folder_name($value);
		if (is_wp_error($result)) {
			return $result;
		}
		return true;
	}
}