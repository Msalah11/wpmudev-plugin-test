<?php
/**
 * Posts Maintenance Manager service.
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

class Posts_Maintenance_Manager extends Base {
	/**
	 * Meta key for last scan timestamp.
	 *
	 * @var string
	 */
	const META_KEY = 'wp_integrator_x_last_scan';

	/**
	 * Transient key for scan progress.
	 *
	 * @var string
	 */
	const PROGRESS_TRANSIENT = 'wp_integrator_x_scan_progress';

	/**
	 * Background Post Processor instance.
	 *
	 * @var Background_Post_Processor
	 */
	private $background_processor;

	/**
	 * Initialize the service.
	 *
	 * @return void
	 */
	public function init() {
		$this->background_processor = Background_Post_Processor::instance();
	}

	/**
	 * Scan posts and update metadata.
	 *
	 * @param array $post_types Post types to scan.
	 * @param int   $batch_size Number of posts to process per batch.
	 * @return array Scan result information.
	 */
	public function scan_posts( $post_types = array( 'post', 'page' ), $batch_size = 50 ) {
		// Validate post types
		$post_types = $this->validate_post_types( $post_types );

		if ( empty( $post_types ) ) {
			throw new \Exception( __( 'No valid post types specified.', 'wp-integrator-x' ) );
		}

		// Get total count of posts to process
		$total_posts = $this->get_posts_count( $post_types );

		if ( $total_posts === 0 ) {
			return array(
				'message'      => __( 'No posts found to process.', 'wp-integrator-x' ),
				'total_posts'  => 0,
				'processed'    => 0,
				'is_complete'  => true,
			);
		}

		// Initialize progress tracking
		$progress = array(
			'total_posts'          => $total_posts,
			'processed_posts'      => 0,
			'current_batch'        => 0,
			'batch_size'           => $batch_size,
			'start_time'           => time(),
			'estimated_completion' => null,
			'is_complete'          => false,
			'post_types'           => $post_types,
			'errors'               => array(),
			'percentage'           => 0,
		);

		$this->update_scan_progress( $progress );

		// Start background processing
		$this->background_processor->start_processing( $post_types, $batch_size );

		return array(
			'message'     => __( 'Scan started successfully.', 'wp-integrator-x' ),
			'total_posts' => $total_posts,
			'batch_size'  => $batch_size,
			'post_types'  => $post_types,
		);
	}

	/**
	 * Get the current scan progress.
	 *
	 * @return array|null Progress information or null if no scan in progress.
	 */
	public function get_scan_progress() {
		return get_transient( self::PROGRESS_TRANSIENT );
	}

	/**
	 * Update scan progress.
	 *
	 * @param array $progress Progress data.
	 * @return void
	 */
	public function update_scan_progress( $progress ) {
		// Calculate percentage
		if ( $progress['total_posts'] > 0 ) {
			$progress['percentage'] = ( $progress['processed_posts'] / $progress['total_posts'] ) * 100;
		} else {
			$progress['percentage'] = 0;
		}

		// Calculate estimated completion time
		if ( $progress['processed_posts'] > 0 && ! $progress['is_complete'] ) {
			$elapsed_time = time() - $progress['start_time'];
			if ( $elapsed_time > 0 ) {
				$posts_per_second = $progress['processed_posts'] / $elapsed_time;
				if ( $posts_per_second > 0 ) {
					$remaining_posts = $progress['total_posts'] - $progress['processed_posts'];
					$estimated_seconds = $remaining_posts / $posts_per_second;
					$progress['estimated_completion'] = time() + $estimated_seconds;
				}
			}
		}

		// Store progress for 1 hour
		set_transient( self::PROGRESS_TRANSIENT, $progress, HOUR_IN_SECONDS );
	}

	/**
	 * Clear scan progress.
	 *
	 * @return void
	 */
	public function clear_scan_progress() {
		delete_transient( self::PROGRESS_TRANSIENT );
	}

	/**
	 * Schedule automatic daily execution.
	 *
	 * @return void
	 */
	public function schedule_daily_scan() {
		if ( ! wp_next_scheduled( 'wp_integrator_x_daily_posts_maintenance' ) ) {
			wp_schedule_event( time(), 'daily', 'wp_integrator_x_daily_posts_maintenance' );
		}
	}

	/**
	 * Process a single post by updating its metadata.
	 *
	 * @param int $post_id Post ID to process.
	 * @return bool True on success, false on failure.
	 */
	public function process_post( $post_id ) {
		try {
			$current_time = current_time( 'timestamp' );
			$result = update_post_meta( $post_id, self::META_KEY, $current_time );

			// update_post_meta returns meta_id on success, false on failure
			return $result !== false;
		} catch ( Exception $e ) {
			error_log( sprintf( 'Error processing post %d: %s', $post_id, $e->getMessage() ) );
			return false;
		}
	}

	/**
	 * Get posts to process.
	 *
	 * @param array $post_types Post types to query.
	 * @param int   $offset     Offset for pagination.
	 * @param int   $limit      Number of posts to retrieve.
	 * @return array Array of post IDs.
	 */
	public function get_posts_to_process( $post_types, $offset = 0, $limit = 50 ) {
		$args = array(
			'post_type'      => $post_types,
			'post_status'    => 'publish',
			'posts_per_page' => $limit,
			'offset'         => $offset,
			'fields'         => 'ids',
			'no_found_rows'  => true,
			'orderby'        => 'ID',
			'order'          => 'ASC',
		);

		$query = new \WP_Query( $args );
		return $query->posts;
	}

	/**
	 * Get total count of posts to process.
	 *
	 * @param array $post_types Post types to count.
	 * @return int Total number of posts.
	 */
	private function get_posts_count( $post_types ) {
		$args = array(
			'post_type'      => $post_types,
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'no_found_rows'  => false,
		);

		$query = new \WP_Query( $args );
		return $query->found_posts;
	}

	/**
	 * Validate and sanitize post types.
	 *
	 * @param array $post_types Post types to validate.
	 * @return array Valid post types.
	 */
	private function validate_post_types( $post_types ) {
		if ( ! is_array( $post_types ) ) {
			$post_types = array( $post_types );
		}

		$valid_post_types = array();
		$public_post_types = get_post_types( array( 'public' => true ) );

		foreach ( $post_types as $post_type ) {
			$post_type = sanitize_text_field( $post_type );
			if ( in_array( $post_type, $public_post_types, true ) ) {
				$valid_post_types[] = $post_type;
			}
		}

		return array_unique( $valid_post_types );
	}

	/**
	 * Get statistics about processed posts.
	 *
	 * @param array $post_types Post types to check.
	 * @return array Statistics array.
	 */
	public function get_scan_statistics( $post_types = array( 'post', 'page' ) ) {
		$post_types = $this->validate_post_types( $post_types );

		if ( empty( $post_types ) ) {
			return array();
		}

		$stats = array();

		foreach ( $post_types as $post_type ) {
			// Get total posts of this type
			$total_query = new \WP_Query( array(
				'post_type'      => $post_type,
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'fields'         => 'ids',
			) );

			// Get posts with scan meta
			$scanned_query = new \WP_Query( array(
				'post_type'      => $post_type,
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'meta_query'     => array(
					array(
						'key'     => self::META_KEY,
						'compare' => 'EXISTS',
					),
				),
			) );

			$stats[ $post_type ] = array(
				'total'   => $total_query->found_posts,
				'scanned' => $scanned_query->found_posts,
				'pending' => $total_query->found_posts - $scanned_query->found_posts,
			);
		}

		return $stats;
	}
}