<?php
/**
 * Class to boot up plugin.
 *
 * @link    https://msalah.dev/
 * @since   1.0.0
 *
 * @author  WP Integrator X (https://msalah.dev)
 * @package WP_Integrator_X
 *
 * @copyright (c) 2025, Mohamed Salah (https://msalah.dev)
 */

namespace WP_Integrator_X\Core;

use WP_Integrator_X\Core\Base;
use WP_Integrator_X\Services;
use WP_Integrator_X\App;
use WP_Integrator_X\Endpoints;

// If this file is called directly, abort.
defined( 'WPINC' ) || die;

final class Loader extends Base {
	/**
	 * Settings helper class instance.
	 *
	 * @since 1.0.0
	 * @var object
	 */
	public $settings;

	/**
	 * Minimum supported php version.
	 *
	 * @since  1.0.0
	 * @var float
	 */
	public $php_version = '7.4';

	/**
	 * Minimum WordPress version.
	 *
	 * @since  1.0.0
	 * @var float
	 */
	public $wp_version = '6.1';

	/**
	 * Initialize functionality of the plugin.
	 *
	 * This is where we kick-start the plugin by defining
	 * everything required and register all hooks.
	 *
	 * @since  1.0.0
	 * @access protected
	 * @return void
	 */
	protected function __construct() {
		if ( ! $this->can_boot() ) {
			return;
		}

		$this->init();
	}

	/**
	 * Main condition that checks if plugin parts should continue loading.
	 *
	 * @return bool
	 */
	private function can_boot() {
		/**
		 * Checks
		 *  - PHP version
		 *  - WP Version
		 * If not then return.
		 */
		global $wp_version;

		return (
			version_compare( PHP_VERSION, $this->php_version, '>' ) &&
			version_compare( $wp_version, $this->wp_version, '>' )
		);
	}

	/**
	 * Register all the actions and filters.
	 *
	 * @since  1.0.0
	 * @access private
	 * @return void
	 */
	private function init() {
		Services\Drive_Credentials::instance()->init();
		Services\OAuth_Tokens::instance()->init();
		Services\Background_Logger::instance()->init();
		Services\Posts_Maintenance_Manager::instance()->init();
		Services\Background_Post_Processor::instance()->init();
		App\Admin_Pages\Google_Drive::instance()->init();
		App\Admin_Pages\Posts_Maintenance::instance()->init();
		App\CLI\Posts_Maintenance_Command::instance()->init();
		Endpoints\V1\Drive_API::instance()->init();
	}
}
