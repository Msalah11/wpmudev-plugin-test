<?php
/**
 * Google Drive test block.
 *
 * @link          https://msalah.dev/
 * @since         1.0.0
 *
 * @author        WP Integrator X (https://msalah.dev)
 * @package       WP_Integrator_X\App\Admin_Pages
 *
 * @copyright (c) 2025, Mohamed Salah (https://msalah.dev)
 */

namespace WP_Integrator_X\App\Admin_Pages;

// Abort if called directly.
defined( 'WPINC' ) || die;

use WP_Integrator_X\Core\Base;

class Google_Drive extends Base {
	/**
	 * The page title.
	 *
	 * @var string
	 */
	private $page_title;

	/**
	 * The page slug.
	 *
	 * @var string
	 */
	private $page_slug = 'wp_integrator_x_drive';

	/**
	 * Google Drive auth credentials.
	 *
	 * @since 1.0.0
	 *
	 * @var array
	 */
	private $creds = array();

	/**
	 * Option name for credentials (reusing the same as original auth).
	 *
	 * @var string
	 */
	private $option_name = 'wp_integrator_x_auth';

	/**
	 * Page Assets.
	 *
	 * @var array
	 */
	private $page_scripts = array();

	/**
	 * Assets version.
	 *
	 * @var string
	 */
	private $assets_version = '';

	/**
	 * A unique string id to be used in markup and jsx.
	 *
	 * @var string
	 */
	private $unique_id = '';

	/**
	 * Initializes the page.
	 *
	 * @return void
	 * @since 1.0.0
	 *
	 */
	public function init() {
		$this->page_title     = __( 'Google Drive Test', 'wp-integrator-x' );
		$this->creds          = get_option( $this->option_name, array() );
		$this->assets_version = ! empty( $this->script_data( 'version' ) ) ? $this->script_data( 'version' ) : WP_INTEGRATOR_X_VERSION;
		$this->unique_id      = "wp_integrator_x_drive_main_wrap-{$this->assets_version}";

		add_action( 'admin_menu', array( $this, 'register_admin_page' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		// Add body class to admin pages.
		add_filter( 'admin_body_class', array( $this, 'admin_body_classes' ) );
	}

	public function register_admin_page() {
		$page = add_menu_page(
			'Google Drive Test',
			$this->page_title,
			'manage_options',
			$this->page_slug,
			array( $this, 'callback' ),
			'dashicons-cloud',
			7
		);

		add_action( 'load-' . $page, array( $this, 'prepare_assets' ) );
	}

	/**
	 * The admin page callback method.
	 *
	 * @return void
	 */
	public function callback() {
		// Check if we're returning from OAuth
		if ( isset( $_GET['auth'] ) && $_GET['auth'] === 'success' ) {
			// Add success notice
			add_action( 'admin_notices', array( $this, 'auth_success_notice' ) );
		}

		$this->view();
	}

	/**
	 * Display authentication success notice.
	 *
	 * @return void
	 */
	public function auth_success_notice() {
		echo '<div class="notice notice-success is-dismissible">';
		echo '<p>' . esc_html__( 'Successfully authenticated with Google Drive!', 'wp-integrator-x' ) . '</p>';
		echo '</div>';
	}

	/**
	 * Prepares assets.
	 *
	 * @return void
	 */
	public function prepare_assets() {
		if ( ! is_array( $this->page_scripts ) ) {
			$this->page_scripts = array();
		}

		$handle       = 'wp_integrator_x_drivepage';
		$src          = WP_INTEGRATOR_X_ASSETS_URL . '/js/drivetestpage.min.js';
		$style_src    = WP_INTEGRATOR_X_ASSETS_URL . '/css/drivetestpage.min.css';
		$dependencies = ! empty( $this->script_data( 'dependencies' ) )
			? $this->script_data( 'dependencies' )
			: array(
				'react',
				'wp-element',
				'wp-i18n',
				'wp-is-shallow-equal',
				'wp-polyfill',
			);

		$this->page_scripts[ $handle ] = array(
			'src'       => $src,
			'style_src' => $style_src,
			'deps'      => $dependencies,
			'ver'       => $this->assets_version,
			'strategy'  => true,
			'localize'  => array(
				'dom_element_id'       => $this->unique_id,
				'restEndpointSave'     => 'wp-integrator-x/v1/drive/save-credentials',
				'restEndpointAuth'     => 'wp-integrator-x/v1/drive/auth',
				'restEndpointFiles'    => 'wp-integrator-x/v1/drive/files',
				'restEndpointUpload'   => 'wp-integrator-x/v1/drive/upload',
				'restEndpointDownload' => 'wp-integrator-x/v1/drive/download',
				'restEndpointCreate'   => 'wp-integrator-x/v1/drive/create-folder',
				'restEndpointStatus'   => 'wp-integrator-x/v1/drive/auth-status',
				'nonce'                => wp_create_nonce( 'wp_rest' ),
				'authStatus'           => $this->get_auth_status(),
				'redirectUri'          => home_url( '/wp-json/wp-integrator-x/v1/drive/callback' ),
				'hasCredentials'       => ! empty( $this->creds['client_id'] ) && ! empty( $this->creds['client_secret'] ),
			),
		);
	}

	/**
	 * Checks if user is authenticated with Google Drive.
	 *
	 * @return bool
	 */
	private function get_auth_status() {
		// Use the OAuth tokens service to check authentication
		$tokens_service = \WP_Integrator_X\Services\OAuth_Tokens::instance();
		return $tokens_service->has_valid_tokens();
	}

	/**
	 * Gets assets data for given key.
	 *
	 * @param string $key
	 *
	 * @return string|array
	 */
	protected function script_data( string $key = '' ) {
		$raw_script_data = $this->raw_script_data();

		return ! empty( $key ) && ! empty( $raw_script_data[ $key ] ) ? $raw_script_data[ $key ] : '';
	}

	/**
	 * Gets the script data from assets php file.
	 *
	 * @return array
	 */
	protected function raw_script_data(): array {
		static $script_data = null;

		if ( is_null( $script_data ) && file_exists( WP_INTEGRATOR_X_DIR . 'assets/js/drivetestpage.min.asset.php' ) ) {
			$script_data = include WP_INTEGRATOR_X_DIR . 'assets/js/drivetestpage.min.asset.php';
		}

		return (array) $script_data;
	}

	/**
	 * Prepares assets.
	 *
	 * @return void
	 */
	public function enqueue_assets() {
		if ( ! empty( $this->page_scripts ) ) {
			foreach ( $this->page_scripts as $handle => $page_script ) {
				wp_register_script(
					$handle,
					$page_script['src'],
					$page_script['deps'],
					$page_script['ver'],
					$page_script['strategy']
				);

				if ( ! empty( $page_script['localize'] ) ) {
					wp_localize_script( $handle, 'WPIntegratorXDriveTest', $page_script['localize'] );
				}

				wp_enqueue_script( $handle );

				if ( ! empty( $page_script['style_src'] ) ) {
					wp_enqueue_style( $handle, $page_script['style_src'], array(), $this->assets_version );
				}
			}
		}
	}

	/**
	 * Prints the wrapper element which React will use as root.
	 *
	 * @return void
	 */
	protected function view() {
		echo '<div id="' . esc_attr( $this->unique_id ) . '" class="sui-wrap"></div>';
	}

	/**
	 * Adds the SUI class on markup body.
	 *
	 * @param string $classes
	 *
	 * @return string
	 */
	public function admin_body_classes( $classes = '' ) {
		if ( ! function_exists( 'get_current_screen' ) ) {
			return $classes;
		}

		$current_screen = get_current_screen();

		if ( empty( $current_screen->id ) || ! strpos( $current_screen->id, $this->page_slug ) ) {
			return $classes;
		}

		$classes .= ' sui-' . str_replace( '.', '-', WP_INTEGRATOR_X_SUI_VERSION ) . ' ';

		return $classes;
	}
}