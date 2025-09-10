<?php
/**
 * Posts Maintenance admin page.
 *
 * @link          https://wpmudev.com/
 * @since         1.0.0
 *
 * @author        WPMUDEV (https://wpmudev.com)
 * @package       WPMUDEV\PluginTest
 *
 * @copyright (c) 2025, Incsub (http://incsub.com)
 */

namespace WPMUDEV\PluginTest\App\Admin_Pages;

// Abort if called directly.
defined( 'WPINC' ) || die;

use WPMUDEV\PluginTest\Base;
use WPMUDEV\PluginTest\Services\Posts_Maintenance_Manager;
use WPMUDEV\PluginTest\Services\Background_Post_Processor;

class Posts_Maintenance extends Base {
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
	private $page_slug = 'wpmudev_plugintest_posts_maintenance';

	/**
	 * Posts Maintenance Manager instance.
	 *
	 * @var Posts_Maintenance_Manager
	 */
	private $maintenance_manager;

	/**
	 * Background Post Processor instance.
	 *
	 * @var Background_Post_Processor
	 */
	private $background_processor;

	/**
	 * Initializes the page.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public function init() {
		$this->page_title           = __( 'Posts Maintenance', 'wpmudev-plugin-test' );
		$this->maintenance_manager  = Posts_Maintenance_Manager::instance();
		$this->background_processor = Background_Post_Processor::instance();

		add_action( 'admin_menu', array( $this, 'register_admin_page' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'wp_ajax_wpmudev_scan_posts', array( $this, 'handle_scan_posts_ajax' ) );
		add_action( 'wp_ajax_wpmudev_get_scan_progress', array( $this, 'handle_get_progress_ajax' ) );
		
		// Schedule daily maintenance task
		$this->schedule_daily_maintenance();
	}

	/**
	 * Register the admin page.
	 *
	 * @return void
	 */
	public function register_admin_page() {
		$page = add_submenu_page(
			'wpmudev_plugintest_drive', // Parent slug (Google Drive page)
			$this->page_title,
			$this->page_title,
			'manage_options',
			$this->page_slug,
			array( $this, 'callback' )
		);

		add_action( 'load-' . $page, array( $this, 'prepare_assets' ) );
	}

	/**
	 * The admin page callback method.
	 *
	 * @return void
	 */
	public function callback() {
		$this->view();
	}

	/**
	 * Prepares assets for the page.
	 *
	 * @return void
	 */
	public function prepare_assets() {
		// No React assets needed for this simple page
	}

	/**
	 * Enqueue page assets.
	 *
	 * @return void
	 */
	public function enqueue_assets() {
		$screen = get_current_screen();
		if ( ! $screen || strpos( $screen->id, $this->page_slug ) === false ) {
			return;
		}

		wp_enqueue_script(
			'wpmudev-posts-maintenance',
			WPMUDEV_PLUGINTEST_ASSETS_URL . '/js/posts-maintenance.js',
			array( 'jquery' ),
			WPMUDEV_PLUGINTEST_VERSION,
			true
		);

		wp_localize_script(
			'wpmudev-posts-maintenance',
			'wpmudevPostsMaintenance',
			array(
				'ajaxUrl'     => admin_url( 'admin-ajax.php' ),
				'nonce'       => wp_create_nonce( 'wpmudev_posts_maintenance' ),
				'strings'     => array(
					'scanning'         => __( 'Scanning posts...', 'wpmudev-plugin-test' ),
					'scanComplete'     => __( 'Scan completed successfully!', 'wpmudev-plugin-test' ),
					'scanError'        => __( 'An error occurred during scanning.', 'wpmudev-plugin-test' ),
					'processingPosts'  => __( 'Processing posts: %d of %d', 'wpmudev-plugin-test' ),
					'scanInProgress'   => __( 'Scan in progress...', 'wpmudev-plugin-test' ),
				),
			)
		);

		wp_enqueue_style(
			'wpmudev-posts-maintenance',
			WPMUDEV_PLUGINTEST_ASSETS_URL . '/css/posts-maintenance.css',
			array(),
			WPMUDEV_PLUGINTEST_VERSION
		);
	}

	/**
	 * Handle AJAX request to scan posts.
	 *
	 * @return void
	 */
	public function handle_scan_posts_ajax() {
		// Verify nonce
		if ( ! wp_verify_nonce( $_POST['nonce'] ?? '', 'wpmudev_posts_maintenance' ) ) {
			wp_die( __( 'Security check failed.', 'wpmudev-plugin-test' ) );
		}

		// Check user capabilities
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( __( 'You do not have permission to perform this action.', 'wpmudev-plugin-test' ) );
		}

		$post_types = isset( $_POST['post_types'] ) ? array_map( 'sanitize_text_field', $_POST['post_types'] ) : array( 'post', 'page' );
		$batch_size = isset( $_POST['batch_size'] ) ? intval( $_POST['batch_size'] ) : 50;

		try {
			$result = $this->maintenance_manager->scan_posts( $post_types, $batch_size );
			wp_send_json_success( $result );
		} catch ( Exception $e ) {
			wp_send_json_error( array( 'message' => $e->getMessage() ) );
		}
	}

	/**
	 * Handle AJAX request to get scan progress.
	 *
	 * @return void
	 */
	public function handle_get_progress_ajax() {
		// Verify nonce
		if ( ! wp_verify_nonce( $_POST['nonce'] ?? '', 'wpmudev_posts_maintenance' ) ) {
			wp_die( __( 'Security check failed.', 'wpmudev-plugin-test' ) );
		}

		// Check user capabilities
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( __( 'You do not have permission to perform this action.', 'wpmudev-plugin-test' ) );
		}

		$progress = $this->maintenance_manager->get_scan_progress();
		wp_send_json_success( $progress );
	}

	/**
	 * Schedule daily maintenance task.
	 *
	 * @return void
	 */
	private function schedule_daily_maintenance() {
		if ( ! wp_next_scheduled( 'wpmudev_daily_posts_maintenance' ) ) {
			wp_schedule_event( time(), 'daily', 'wpmudev_daily_posts_maintenance' );
		}

		add_action( 'wpmudev_daily_posts_maintenance', array( $this, 'run_daily_maintenance' ) );
	}

	/**
	 * Run daily maintenance task.
	 *
	 * @return void
	 */
	public function run_daily_maintenance() {
		$this->maintenance_manager->scan_posts( array( 'post', 'page' ) );
	}

	/**
	 * Render the admin page view.
	 *
	 * @return void
	 */
	protected function view() {
		$available_post_types = get_post_types( array( 'public' => true ), 'objects' );
		$scan_progress = $this->maintenance_manager->get_scan_progress();
		?>
		<div class="wrap">
			<h1><?php echo esc_html( $this->page_title ); ?></h1>
			
			<div class="wpmudev-posts-maintenance-container">
				<div class="card">
					<h2><?php esc_html_e( 'Scan Posts', 'wpmudev-plugin-test' ); ?></h2>
					<p><?php esc_html_e( 'Scan and update post metadata for maintenance purposes. This will add or update the "wpmudev_test_last_scan" meta field for all selected post types.', 'wpmudev-plugin-test' ); ?></p>
					
					<form id="posts-maintenance-form">
						<table class="form-table">
							<tr>
								<th scope="row">
									<label for="post-types"><?php esc_html_e( 'Post Types', 'wpmudev-plugin-test' ); ?></label>
								</th>
								<td>
									<fieldset>
										<?php foreach ( $available_post_types as $post_type ) : ?>
											<label>
												<input type="checkbox" name="post_types[]" value="<?php echo esc_attr( $post_type->name ); ?>" 
													<?php checked( in_array( $post_type->name, array( 'post', 'page' ) ) ); ?>>
												<?php echo esc_html( $post_type->label ); ?>
											</label><br>
										<?php endforeach; ?>
									</fieldset>
									<p class="description"><?php esc_html_e( 'Select which post types to scan and update.', 'wpmudev-plugin-test' ); ?></p>
								</td>
							</tr>
							<tr>
								<th scope="row">
									<label for="batch-size"><?php esc_html_e( 'Batch Size', 'wpmudev-plugin-test' ); ?></label>
								</th>
								<td>
									<input type="number" id="batch-size" name="batch_size" value="50" min="10" max="500" class="small-text">
									<p class="description"><?php esc_html_e( 'Number of posts to process in each batch (10-500).', 'wpmudev-plugin-test' ); ?></p>
								</td>
							</tr>
						</table>
						
						<?php submit_button( __( 'Start Scan', 'wpmudev-plugin-test' ), 'primary', 'scan-posts', false, array( 'id' => 'scan-posts-btn' ) ); ?>
					</form>
				</div>

				<?php if ( $scan_progress && $scan_progress['total_posts'] > 0 ) : ?>
				<div class="card">
					<h2><?php esc_html_e( 'Scan Progress', 'wpmudev-plugin-test' ); ?></h2>
					<div id="scan-progress-container">
						<div class="progress-info">
							<p><strong><?php esc_html_e( 'Status:', 'wpmudev-plugin-test' ); ?></strong> 
								<span id="scan-status">
									<?php echo $scan_progress['is_complete'] ? esc_html__( 'Complete', 'wpmudev-plugin-test' ) : esc_html__( 'In Progress', 'wpmudev-plugin-test' ); ?>
								</span>
							</p>
							<p><strong><?php esc_html_e( 'Progress:', 'wpmudev-plugin-test' ); ?></strong> 
								<span id="scan-progress"><?php echo esc_html( $scan_progress['processed_posts'] ); ?></span> / 
								<span id="scan-total"><?php echo esc_html( $scan_progress['total_posts'] ); ?></span>
							</p>
							<?php if ( $scan_progress['start_time'] ) : ?>
							<p><strong><?php esc_html_e( 'Started:', 'wpmudev-plugin-test' ); ?></strong> 
								<?php echo esc_html( date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $scan_progress['start_time'] ) ); ?>
							</p>
							<?php endif; ?>
							<?php if ( $scan_progress['estimated_completion'] && ! $scan_progress['is_complete'] ) : ?>
							<p><strong><?php esc_html_e( 'Estimated Completion:', 'wpmudev-plugin-test' ); ?></strong> 
								<?php echo esc_html( date_i18n( get_option( 'time_format' ), $scan_progress['estimated_completion'] ) ); ?>
							</p>
							<?php endif; ?>
						</div>
						<div class="progress-bar-container">
							<div class="progress-bar">
								<div class="progress-bar-fill" style="width: <?php echo esc_attr( $scan_progress['percentage'] ); ?>%"></div>
							</div>
							<span class="progress-percentage"><?php echo esc_html( round( $scan_progress['percentage'], 1 ) ); ?>%</span>
						</div>
						<?php if ( ! empty( $scan_progress['errors'] ) ) : ?>
						<div class="scan-errors">
							<h4><?php esc_html_e( 'Errors:', 'wpmudev-plugin-test' ); ?></h4>
							<ul>
								<?php foreach ( $scan_progress['errors'] as $error ) : ?>
									<li><?php echo esc_html( $error ); ?></li>
								<?php endforeach; ?>
							</ul>
						</div>
						<?php endif; ?>
					</div>
				</div>
				<?php endif; ?>

				<div class="card">
					<h2><?php esc_html_e( 'Scheduled Maintenance', 'wpmudev-plugin-test' ); ?></h2>
					<p><?php esc_html_e( 'Posts maintenance is automatically scheduled to run daily. The next scheduled run is:', 'wpmudev-plugin-test' ); ?></p>
					<?php
					$next_scheduled = wp_next_scheduled( 'wpmudev_daily_posts_maintenance' );
					if ( $next_scheduled ) {
						echo '<p><strong>' . esc_html( date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $next_scheduled ) ) . '</strong></p>';
					} else {
						echo '<p><em>' . esc_html__( 'No scheduled maintenance found.', 'wpmudev-plugin-test' ) . '</em></p>';
					}
					?>
				</div>
			</div>
		</div>
		<?php
	}
}