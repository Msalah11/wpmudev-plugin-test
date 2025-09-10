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
	 * Maximum retry attempts for failed batches.
	 *
	 * @var int
	 */
	const MAX_RETRY_ATTEMPTS = 3;

	/**
	 * Memory threshold percentage for memory management.
	 *
	 * @var float
	 */
	const MEMORY_THRESHOLD = 0.8;

	/**
	 * Posts Maintenance Manager instance.
	 *
	 * @var Posts_Maintenance_Manager
	 */
	private $maintenance_manager;

	/**
	 * Logger instance for background processing operations.
	 *
	 * @var Background_Logger
	 */
	private $logger;

	/**
	 * Initialize the service.
	 *
	 * @return void
	 */
	public function init() {
		$this->maintenance_manager = Posts_Maintenance_Manager::instance();
		$this->logger = Background_Logger::instance();
		
		// Hook into WordPress action scheduler or use wp_cron
		add_action( self::BACKGROUND_ACTION, array( $this, 'process_batch' ), 10, 3 );
		
		// Hook to handle batch processing completion
		add_action( 'wp_ajax_nopriv_' . self::BACKGROUND_ACTION, array( $this, 'handle_ajax_batch' ) );
		add_action( 'wp_ajax_' . self::BACKGROUND_ACTION, array( $this, 'handle_ajax_batch' ) );
		
		// Hook for memory cleanup
		add_action( 'wpmudev_memory_cleanup', array( $this, 'perform_memory_cleanup' ) );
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
		$batch_start_time = microtime( true );
		$initial_memory = memory_get_usage();
		
		$this->logger->log( 'info', sprintf( 
			'Starting batch processing: offset=%d, batch_size=%d, memory=%s',
			$offset, 
			$batch_size, 
			size_format( $initial_memory )
		) );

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
			$this->logger->log( 'warning', 'No scan progress found, exiting batch processing' );
			return;
		}

		// Check for retry attempts
		$retry_count = $progress['retry_count'] ?? 0;
		if ( $retry_count >= self::MAX_RETRY_ATTEMPTS ) {
			$this->logger->log( 'error', sprintf( 
				'Maximum retry attempts (%d) reached, stopping processing',
				self::MAX_RETRY_ATTEMPTS
			) );
			$this->complete_processing( $progress, true );
			return;
		}

		try {
			// Get posts to process
			$post_ids = $this->maintenance_manager->get_posts_to_process( $post_types, $offset, $batch_size );
			
			if ( empty( $post_ids ) ) {
				$this->logger->log( 'info', 'No more posts to process, completing' );
				$this->complete_processing( $progress );
				return;
			}

			$processed_count = 0;
			$errors = $progress['errors'] ?? array();
			$batch_errors = array();

			$this->logger->log( 'info', sprintf( 'Processing %d posts in batch', count( $post_ids ) ) );

			// Process each post in the batch
			foreach ( $post_ids as $post_id ) {
				// Check memory usage before processing each post
				if ( $this->is_memory_threshold_exceeded() ) {
					$this->logger->log( 'warning', sprintf( 
						'Memory threshold exceeded at post %d, performing cleanup',
						$post_id
					) );
					$this->perform_memory_cleanup();
				}

				$success = $this->maintenance_manager->process_post( $post_id );
				
				if ( $success ) {
					$processed_count++;
				} else {
					$error_msg = sprintf( __( 'Failed to process post ID: %d', 'wpmudev-plugin-test' ), $post_id );
					$batch_errors[] = $error_msg;
					$this->logger->log( 'error', $error_msg );
				}

				// Prevent memory issues by clearing object cache periodically
				if ( $processed_count % 10 === 0 ) {
					$this->perform_memory_cleanup();
				}
			}

			// Update progress
			$progress['processed_posts'] += $processed_count;
			$progress['current_batch']++;
			$progress['errors'] = array_merge( $errors, $batch_errors );
			$progress['retry_count'] = 0; // Reset retry count on successful batch

			$this->maintenance_manager->update_scan_progress( $progress );

			$batch_duration = microtime( true ) - $batch_start_time;
			$memory_used = memory_get_usage() - $initial_memory;
			
			$this->logger->log( 'info', sprintf( 
				'Batch completed: processed=%d, errors=%d, duration=%.2fs, memory_delta=%s',
				$processed_count,
				count( $batch_errors ),
				$batch_duration,
				size_format( $memory_used )
			) );

			// Schedule next batch if there are more posts
			$next_offset = $offset + $batch_size;
			if ( $progress['processed_posts'] < $progress['total_posts'] ) {
				$this->schedule_next_batch( $post_types, $batch_size, $next_offset );
			} else {
				// All posts processed
				$this->complete_processing( $progress );
			}

		} catch ( Exception $e ) {
			// Handle processing error with retry logic
			$this->handle_processing_error( $e, $progress, $post_types, $batch_size, $offset );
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
	 * @param bool  $failed   Whether processing failed.
	 * @return void
	 */
	private function complete_processing( $progress, $failed = false ) {
		$progress['is_complete'] = true;
		$progress['estimated_completion'] = time();
		$progress['percentage'] = $failed ? $progress['percentage'] : 100;
		$progress['completion_status'] = $failed ? 'failed' : 'completed';

		$this->maintenance_manager->update_scan_progress( $progress );

		$total_duration = time() - $progress['start_time'];
		$error_count = count( $progress['errors'] ?? array() );

		if ( $failed ) {
			$this->logger->log( 'error', sprintf( 
				'Processing failed after %d seconds: processed=%d/%d posts, batches=%d, errors=%d',
				$total_duration,
				$progress['processed_posts'],
				$progress['total_posts'],
				$progress['current_batch'],
				$error_count
			) );
		} else {
			$this->logger->log( 'info', sprintf( 
				'Processing completed successfully in %d seconds: processed=%d posts, batches=%d, errors=%d',
				$total_duration,
				$progress['processed_posts'],
				$progress['current_batch'],
				$error_count
			) );
		}

		// Clear any scheduled events
		wp_clear_scheduled_hook( self::BACKGROUND_ACTION );
		
		// Perform final memory cleanup
		$this->perform_memory_cleanup();
	}

	/**
	 * Handle processing errors with retry logic.
	 *
	 * @param Exception $exception  The exception that occurred.
	 * @param array     $progress   Current progress data.
	 * @param array     $post_types Post types being processed.
	 * @param int       $batch_size Batch size.
	 * @param int       $offset     Current offset.
	 * @return void
	 */
	private function handle_processing_error( $exception, $progress, $post_types, $batch_size, $offset ) {
		$retry_count = $progress['retry_count'] ?? 0;
		$retry_count++;
		
		$error_message = sprintf( 
			__( 'Batch processing error (attempt %d/%d): %s', 'wpmudev-plugin-test' ), 
			$retry_count,
			self::MAX_RETRY_ATTEMPTS,
			$exception->getMessage() 
		);

		$progress['errors'][] = $error_message;
		$progress['retry_count'] = $retry_count;

		$this->logger->log( 'error', $error_message );
		$this->logger->log( 'debug', sprintf( 
			'Error details: File=%s, Line=%d, Trace=%s',
			$exception->getFile(),
			$exception->getLine(),
			$exception->getTraceAsString()
		) );

		if ( $retry_count >= self::MAX_RETRY_ATTEMPTS ) {
			$this->logger->log( 'error', 'Maximum retry attempts reached, stopping processing' );
			$progress['is_complete'] = true;
			$progress['completion_status'] = 'failed';
		} else {
			$this->logger->log( 'info', sprintf( 
				'Scheduling retry attempt %d in %d seconds',
				$retry_count,
				$this->get_retry_delay( $retry_count )
			) );
			
			// Schedule retry with exponential backoff
			$retry_delay = $this->get_retry_delay( $retry_count );
			wp_schedule_single_event( 
				time() + $retry_delay, 
				self::BACKGROUND_ACTION, 
				array( $post_types, $batch_size, $offset ) 
			);
		}

		$this->maintenance_manager->update_scan_progress( $progress );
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
			$this->logger->log( 'warning', 'No progress found for retry processing' );
			return false;
		}

		// Reset completion status and retry count
		$progress['is_complete'] = false;
		$progress['retry_count'] = 0;
		$progress['completion_status'] = 'processing';

		$this->maintenance_manager->update_scan_progress( $progress );

		$this->logger->log( 'info', sprintf( 
			'Retrying processing from offset %d with batch size %d',
			$progress['processed_posts'],
			$batch_size
		) );

		// Resume from where we left off
		$offset = $progress['processed_posts'];
		$this->schedule_next_batch( $post_types, $batch_size, $offset );

		return true;
	}

	/**
	 * Check if memory usage exceeds threshold.
	 *
	 * @return bool True if memory threshold is exceeded.
	 */
	private function is_memory_threshold_exceeded() {
		$memory_limit = $this->get_memory_limit_bytes();
		$current_usage = memory_get_usage();
		
		if ( $memory_limit === -1 ) {
			// No memory limit set
			return false;
		}
		
		$usage_percentage = $current_usage / $memory_limit;
		return $usage_percentage > self::MEMORY_THRESHOLD;
	}

	/**
	 * Get memory limit in bytes.
	 *
	 * @return int Memory limit in bytes, or -1 if unlimited.
	 */
	private function get_memory_limit_bytes() {
		$memory_limit = ini_get( 'memory_limit' );
		
		if ( $memory_limit === '-1' ) {
			return -1;
		}
		
		$unit = strtolower( substr( $memory_limit, -1 ) );
		$value = (int) $memory_limit;
		
		switch ( $unit ) {
			case 'g':
				$value *= 1024 * 1024 * 1024;
				break;
			case 'm':
				$value *= 1024 * 1024;
				break;
			case 'k':
				$value *= 1024;
				break;
		}
		
		return $value;
	}

	/**
	 * Perform memory cleanup operations.
	 *
	 * @return void
	 */
	public function perform_memory_cleanup() {
		// Clear WordPress object cache
		wp_cache_flush();
		
		// Clear WordPress transients cache if available
		if ( function_exists( 'wp_cache_flush_group' ) ) {
			wp_cache_flush_group( 'transient' );
		}
		
		// Force garbage collection
		if ( function_exists( 'gc_collect_cycles' ) ) {
			gc_collect_cycles();
		}
		
		$this->logger->log( 'debug', sprintf( 
			'Memory cleanup performed: current usage=%s, peak usage=%s',
			size_format( memory_get_usage() ),
			size_format( memory_get_peak_usage() )
		) );
	}

	/**
	 * Get retry delay with exponential backoff.
	 *
	 * @param int $retry_count Current retry attempt.
	 * @return int Delay in seconds.
	 */
	private function get_retry_delay( $retry_count ) {
		// Exponential backoff: 30s, 60s, 120s
		return min( 30 * pow( 2, $retry_count - 1 ), 120 );
	}

	/**
	 * Get detailed processing statistics.
	 *
	 * @return array Processing statistics.
	 */
	public function get_processing_statistics() {
		$progress = $this->maintenance_manager->get_scan_progress();
		
		if ( ! $progress ) {
			return array(
				'is_processing' => false,
				'message' => __( 'No processing in progress.', 'wpmudev-plugin-test' ),
			);
		}

		$current_time = time();
		$elapsed_time = $current_time - $progress['start_time'];
		$posts_per_second = $elapsed_time > 0 ? $progress['processed_posts'] / $elapsed_time : 0;
		
		$statistics = array(
			'is_processing' => ! $progress['is_complete'],
			'progress' => $progress,
			'elapsed_time' => $elapsed_time,
			'posts_per_second' => round( $posts_per_second, 2 ),
			'estimated_time_remaining' => 0,
			'memory_usage' => array(
				'current' => memory_get_usage(),
				'peak' => memory_get_peak_usage(),
				'limit' => $this->get_memory_limit_bytes(),
			),
		);

		if ( ! $progress['is_complete'] && $posts_per_second > 0 ) {
			$remaining_posts = $progress['total_posts'] - $progress['processed_posts'];
			$statistics['estimated_time_remaining'] = round( $remaining_posts / $posts_per_second );
		}

		return $statistics;
	}

	/**
	 * Force stop processing and cleanup.
	 *
	 * @return bool True if stopped successfully.
	 */
	public function force_stop_processing() {
		$progress = $this->maintenance_manager->get_scan_progress();
		
		if ( ! $progress ) {
			return false;
		}

		// Clear all scheduled events
		wp_clear_scheduled_hook( self::BACKGROUND_ACTION );
		
		// Mark as stopped
		$progress['is_complete'] = true;
		$progress['completion_status'] = 'stopped';
		$progress['errors'][] = __( 'Processing forcefully stopped by user.', 'wpmudev-plugin-test' );

		$this->maintenance_manager->update_scan_progress( $progress );
		
		$this->logger->log( 'warning', 'Processing forcefully stopped by user' );
		
		// Perform cleanup
		$this->perform_memory_cleanup();

		return true;
	}
}