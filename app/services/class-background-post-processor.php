<?php
/**
 * Background Post Processor service.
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

class Background_Post_Processor extends Base {
	/**
	 * Action hook for background processing.
	 *
	 * @var string
	 */
	const BACKGROUND_ACTION = 'wpmudev_process_posts_batch';

	/**
	 * Posts Maintenance Manager instance.
	 *
	 * @var Posts_Maintenance_Manager
	 */
	private $maintenance_manager;

	/**
	 * Initialize the service.
	 *
	 * @return void
	 */
	public function init() {
		$this->maintenance_manager = Posts_Maintenance_Manager::instance();
		
		// Hook into WordPress action scheduler or use wp_cron
		add_action( self::BACKGROUND_ACTION, array( $this, 'process_batch' ), 10, 3 );
		
		// Hook to handle batch processing completion
		add_action( 'wp_ajax_nopriv_' . self::BACKGROUND_ACTION, array( $this, 'handle_ajax_batch' ) );
		add_action( 'wp_ajax_' . self::BACKGROUND_ACTION, array( $this, 'handle_ajax_batch' ) );
	}

	/**
	 * Start background processing.
	 *
	 * @param array $post_types Post types to process.
	 * @param int   $batch_size Batch size for processing.
	 * @return void
	 */
	public function start_processing( $post_types, $batch_size = 50 ) {
		// Schedule the first batch
		$this->schedule_next_batch( $post_types, $batch_size, 0 );
	}

	/**
	 * Process a batch of posts.
	 *
	 * @param array $post_types Post types to process.
	 * @param int   $batch_size Batch size.
	 * @param int   $offset     Current offset.
	 * @return void
	 */
	public function process_batch( $post_types, $batch_size, $offset ) {
		// Increase time limit for batch processing
		if ( ! ini_get( 'safe_mode' ) ) {
			set_time_limit( 300 ); // 5 minutes
		}

		// Increase memory limit if possible
		if ( function_exists( 'wp_raise_memory_limit' ) ) {
			wp_raise_memory_limit( 'admin' );
		}

		$progress = $this->maintenance_manager->get_scan_progress();
		
		if ( ! $progress ) {
			// No scan in progress, exit
			return;
		}

		try {
			// Get posts to process
			$post_ids = $this->maintenance_manager->get_posts_to_process( $post_types, $offset, $batch_size );
			
			if ( empty( $post_ids ) ) {
				// No more posts to process, mark as complete
				$this->complete_processing( $progress );
				return;
			}

			$processed_count = 0;
			$errors = $progress['errors'] ?? array();

			// Process each post in the batch
			foreach ( $post_ids as $post_id ) {
				$success = $this->maintenance_manager->process_post( $post_id );
				
				if ( $success ) {
					$processed_count++;
				} else {
					$errors[] = sprintf( __( 'Failed to process post ID: %d', 'wpmudev-plugin-test' ), $post_id );
				}

				// Prevent memory issues by clearing object cache periodically
				if ( $processed_count % 10 === 0 ) {
					wp_cache_flush();
				}
			}

			// Update progress
			$progress['processed_posts'] += $processed_count;
			$progress['current_batch']++;
			$progress['errors'] = $errors;

			$this->maintenance_manager->update_scan_progress( $progress );

			// Schedule next batch if there are more posts
			$next_offset = $offset + $batch_size;
			if ( $progress['processed_posts'] < $progress['total_posts'] ) {
				$this->schedule_next_batch( $post_types, $batch_size, $next_offset );
			} else {
				// All posts processed
				$this->complete_processing( $progress );
			}

		} catch ( Exception $e ) {
			// Handle processing error
			$this->handle_processing_error( $e, $progress );
		}
	}

	/**
	 * Schedule the next batch for processing.
	 *
	 * @param array $post_types Post types to process.
	 * @param int   $batch_size Batch size.
	 * @param int   $offset     Offset for next batch.
	 * @return void
	 */
	private function schedule_next_batch( $post_types, $batch_size, $offset ) {
		// Use wp_schedule_single_event for immediate processing
		wp_schedule_single_event( time() + 1, self::BACKGROUND_ACTION, array( $post_types, $batch_size, $offset ) );
	}

	/**
	 * Complete the processing and update final progress.
	 *
	 * @param array $progress Current progress data.
	 * @return void
	 */
	private function complete_processing( $progress ) {
		$progress['is_complete'] = true;
		$progress['estimated_completion'] = time();
		$progress['percentage'] = 100;

		$this->maintenance_manager->update_scan_progress( $progress );

		// Log completion
		error_log( sprintf( 
			'WPMUDEV Posts Maintenance: Completed processing %d posts in %d batches with %d errors.',
			$progress['processed_posts'],
			$progress['current_batch'],
			count( $progress['errors'] ?? array() )
		) );
	}

	/**
	 * Handle processing errors.
	 *
	 * @param Exception $exception The exception that occurred.
	 * @param array     $progress  Current progress data.
	 * @return void
	 */
	private function handle_processing_error( $exception, $progress ) {
		$error_message = sprintf( 
			__( 'Batch processing error: %s', 'wpmudev-plugin-test' ), 
			$exception->getMessage() 
		);

		$progress['errors'][] = $error_message;
		$progress['is_complete'] = true; // Mark as complete due to error

		$this->maintenance_manager->update_scan_progress( $progress );

		// Log the error
		error_log( 'WPMUDEV Posts Maintenance Error: ' . $exception->getMessage() );
	}

	/**
	 * Handle AJAX batch processing (fallback method).
	 *
	 * @return void
	 */
	public function handle_ajax_batch() {
		// This method can be used as a fallback if wp_cron is not working
		// It allows processing to continue via AJAX calls
		
		if ( ! wp_verify_nonce( $_POST['nonce'] ?? '', 'wpmudev_background_processing' ) ) {
			wp_die( __( 'Security check failed.', 'wpmudev-plugin-test' ) );
		}

		$post_types = isset( $_POST['post_types'] ) ? array_map( 'sanitize_text_field', $_POST['post_types'] ) : array();
		$batch_size = isset( $_POST['batch_size'] ) ? intval( $_POST['batch_size'] ) : 50;
		$offset = isset( $_POST['offset'] ) ? intval( $_POST['offset'] ) : 0;

		$this->process_batch( $post_types, $batch_size, $offset );

		wp_send_json_success( array( 'message' => __( 'Batch processed successfully.', 'wpmudev-plugin-test' ) ) );
	}

	/**
	 * Get processing status.
	 *
	 * @return array Processing status information.
	 */
	public function get_processing_status() {
		$progress = $this->maintenance_manager->get_scan_progress();
		
		if ( ! $progress ) {
			return array(
				'is_processing' => false,
				'message' => __( 'No processing in progress.', 'wpmudev-plugin-test' ),
			);
		}

		return array(
			'is_processing' => ! $progress['is_complete'],
			'progress' => $progress,
			'message' => $progress['is_complete'] 
				? __( 'Processing completed.', 'wpmudev-plugin-test' )
				: __( 'Processing in progress.', 'wpmudev-plugin-test' ),
		);
	}

	/**
	 * Stop current processing.
	 *
	 * @return bool True if stopped successfully, false otherwise.
	 */
	public function stop_processing() {
		$progress = $this->maintenance_manager->get_scan_progress();
		
		if ( ! $progress || $progress['is_complete'] ) {
			return false;
		}

		// Mark as complete to stop further processing
		$progress['is_complete'] = true;
		$progress['errors'][] = __( 'Processing stopped by user.', 'wpmudev-plugin-test' );

		$this->maintenance_manager->update_scan_progress( $progress );

		// Clear any scheduled events
		wp_clear_scheduled_hook( self::BACKGROUND_ACTION );

		return true;
	}

	/**
	 * Retry failed processing.
	 *
	 * @param array $post_types Post types to retry.
	 * @param int   $batch_size Batch size.
	 * @return bool True if retry started, false otherwise.
	 */
	public function retry_processing( $post_types, $batch_size = 50 ) {
		$progress = $this->maintenance_manager->get_scan_progress();
		
		if ( ! $progress ) {
			return false;
		}

		// Reset completion status and clear errors
		$progress['is_complete'] = false;
		$progress['errors'] = array();

		$this->maintenance_manager->update_scan_progress( $progress );

		// Resume from where we left off
		$offset = $progress['processed_posts'];
		$this->schedule_next_batch( $post_types, $batch_size, $offset );

		return true;
	}
}