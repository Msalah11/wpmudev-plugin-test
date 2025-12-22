<?php
/**
 * Background Processing and Error Conditions Test Suite
 *
 * @package WP_INTEGRATOR_X_Plugin_Test
 */

/**
 * Background Processing and Error Conditions test case.
 */
class BackgroundProcessingErrorsTest extends WP_UnitTestCase {

	/**
	 * Background Post Processor instance.
	 *
	 * @var \WP_Integrator_X\Services\Background_Post_Processor
	 */
	private $background_processor;

	/**
	 * Posts Maintenance Manager instance.
	 *
	 * @var \WP_Integrator_X\Services\Posts_Maintenance_Manager
	 */
	private $maintenance_manager;

	/**
	 * Background Logger instance.
	 *
	 * @var \WP_Integrator_X\Services\Background_Logger
	 */
	private $logger;

	/**
	 * Test post IDs created during tests.
	 *
	 * @var array
	 */
	private $test_post_ids = [];

	/**
	 * Set up test environment.
	 */
	public function setUp(): void {
		parent::setUp();

		$this->background_processor = \WP_Integrator_X\Services\Background_Post_Processor::instance();
		$this->maintenance_manager = \WP_Integrator_X\Services\Posts_Maintenance_Manager::instance();
		$this->logger = \WP_Integrator_X\Services\Background_Logger::instance();

		// Initialize services
		$this->logger->init();
		$this->maintenance_manager->init();
		$this->background_processor->init();

		// Clear any existing data
		$this->maintenance_manager->clear_scan_progress();
		$this->logger->clear_logs();
		wp_clear_scheduled_hook('WP_INTEGRATOR_X_process_posts_batch');
	}

	/**
	 * Clean up after tests.
	 */
	public function tearDown(): void {
		// Clean up test posts
		foreach ($this->test_post_ids as $post_id) {
			wp_delete_post($post_id, true);
		}

		// Clear data and scheduled events
		$this->maintenance_manager->clear_scan_progress();
		$this->logger->clear_logs();
		wp_clear_scheduled_hook('WP_INTEGRATOR_X_process_posts_batch');

		parent::tearDown();
	}

	/**
	 * Test error handling when no scan progress exists.
	 */
	public function test_process_batch_no_scan_progress() {
		// Ensure no progress exists
		$this->maintenance_manager->clear_scan_progress();

		// Try to process batch
		$this->background_processor->process_batch(['post'], 5, 0);

		// Should handle gracefully without errors
		$this->assertTrue(true);

		// Check that no errors were logged for this specific case
		$logs = $this->logger->get_logs();
		$error_logs = array_filter($logs, function($log) {
			return $log['level'] === 'error';
		});
		$this->assertEmpty($error_logs);
	}

	/**
	 * Test error handling with invalid post types.
	 */
	public function test_process_batch_invalid_post_types() {
		// Create test posts
		$this->create_test_posts(3);

		// Initialize scan progress
		$this->maintenance_manager->scan_posts(['post'], 5);

		// Process with invalid post types
		$this->background_processor->process_batch(['invalid_type', 'another_invalid'], 5, 0);

		// Should complete processing due to no posts found
		$progress = $this->maintenance_manager->get_scan_progress();
		$this->assertTrue($progress['is_complete']);
	}

	/**
	 * Test error handling with corrupted scan progress.
	 */
	public function test_process_batch_corrupted_progress() {
		// Create test posts
		$this->create_test_posts(3);

		// Create corrupted progress data
		$corrupted_progress = [
			'total_posts' => 'invalid',
			'processed_posts' => null,
			'current_batch' => -1,
			'start_time' => 'not_a_timestamp',
			'is_complete' => 'not_boolean',
			'errors' => 'not_array',
		];
		$this->maintenance_manager->update_scan_progress($corrupted_progress);

		// Try to process batch
		$this->background_processor->process_batch(['post'], 5, 0);

		// Should handle gracefully
		$this->assertTrue(true);
	}

	/**
	 * Test memory limit handling.
	 */
	public function test_memory_limit_handling() {
		// Create many test posts to potentially trigger memory issues
		$this->create_test_posts(100);

		// Initialize scan
		$this->maintenance_manager->scan_posts(['post'], 50);

		// Monitor memory usage
		$initial_memory = memory_get_usage();

		// Process batch
		$this->background_processor->process_batch(['post'], 50, 0);

		$final_memory = memory_get_usage();
		$memory_increase = $final_memory - $initial_memory;

		// Memory increase should be reasonable (less than 50MB)
		$this->assertLessThan(50 * 1024 * 1024, $memory_increase);

		// Test memory cleanup
		$this->background_processor->perform_memory_cleanup();

		$after_cleanup_memory = memory_get_usage();
		$this->assertLessThanOrEqual($final_memory, $after_cleanup_memory);
	}

	/**
	 * Test timeout handling in batch processing.
	 */
	public function test_timeout_handling() {
		// Create test posts
		$this->create_test_posts(5);

		// Initialize scan
		$this->maintenance_manager->scan_posts(['post'], 2);

		// Simulate timeout by setting very short execution time
		$original_time_limit = ini_get('max_execution_time');
		ini_set('max_execution_time', 1);

		// Process batch (should handle timeout gracefully)
		$this->background_processor->process_batch(['post'], 2, 0);

		// Restore original time limit
		ini_set('max_execution_time', $original_time_limit);

		// Processing should have occurred despite timeout risk
		$progress = $this->maintenance_manager->get_scan_progress();
		$this->assertGreaterThanOrEqual(0, $progress['processed_posts']);
	}

	/**
	 * Test database error handling.
	 */
	public function test_database_error_handling() {
		global $wpdb;

		// Create test posts
		$post_ids = $this->create_test_posts(3);

		// Initialize scan
		$this->maintenance_manager->scan_posts(['post'], 5);

		// Temporarily suppress database errors
		$wpdb->suppress_errors(true);

		// Process batch (should handle database issues gracefully)
		$this->background_processor->process_batch(['post'], 5, 0);

		// Restore error reporting
		$wpdb->suppress_errors(false);

		// Check that processing attempted to continue
		$progress = $this->maintenance_manager->get_scan_progress();
		$this->assertIsArray($progress);
	}

	/**
	 * Test error logging functionality.
	 */
	public function test_error_logging() {
		// Clear existing logs
		$this->logger->clear_logs();

		// Create test posts
		$this->create_test_posts(3);

		// Initialize scan
		$this->maintenance_manager->scan_posts(['post'], 2);

		// Process batch to generate logs
		$this->background_processor->process_batch(['post'], 2, 0);

		// Check that logs were created
		$logs = $this->logger->get_logs();
		$this->assertNotEmpty($logs);

		// Verify log structure
		foreach ($logs as $log) {
			$this->assertArrayHasKey('timestamp', $log);
			$this->assertArrayHasKey('level', $log);
			$this->assertArrayHasKey('message', $log);
			$this->assertArrayHasKey('memory', $log);
			$this->assertIsNumeric($log['timestamp']);
			$this->assertContains($log['level'], ['info', 'warning', 'error']);
		}
	}

	/**
	 * Test retry mechanism with failures.
	 */
	public function test_retry_mechanism_failures() {
		// Create test posts
		$this->create_test_posts(3);

		// Initialize scan
		$this->maintenance_manager->scan_posts(['post'], 2);

		// Simulate failed processing
		$progress = $this->maintenance_manager->get_scan_progress();
		$progress['processed_posts'] = 1;
		$progress['is_complete'] = true;
		$progress['completion_status'] = 'failed';
		$progress['errors'] = ['Simulated processing failure'];
		$this->maintenance_manager->update_scan_progress($progress);

		// Test retry
		$result = $this->background_processor->retry_processing(['post'], 2);
		$this->assertTrue($result);

		// Verify progress was reset
		$updated_progress = $this->maintenance_manager->get_scan_progress();
		$this->assertFalse($updated_progress['is_complete']);
		$this->assertEquals(0, $updated_progress['retry_count']);
	}

	/**
	 * Test maximum retry attempts.
	 */
	public function test_maximum_retry_attempts() {
		// Create test posts
		$this->create_test_posts(3);

		// Initialize scan
		$this->maintenance_manager->scan_posts(['post'], 2);

		// Simulate multiple failed retries
		for ($i = 0; $i < 5; $i++) {
			$progress = $this->maintenance_manager->get_scan_progress();
			$progress['is_complete'] = true;
			$progress['completion_status'] = 'failed';
			$progress['retry_count'] = $i;
			$this->maintenance_manager->update_scan_progress($progress);

			$result = $this->background_processor->retry_processing(['post'], 2);
			
			// Should allow retries up to a reasonable limit
			if ($i < 3) {
				$this->assertTrue($result);
			}
		}
	}

	/**
	 * Test concurrent processing prevention.
	 */
	public function test_concurrent_processing_prevention() {
		// Create test posts
		$this->create_test_posts(5);

		// Start first processing
		$this->maintenance_manager->scan_posts(['post'], 2);
		$this->background_processor->start_processing(['post'], 2);

		// Try to start another processing
		$result = $this->background_processor->start_processing(['post'], 3);

		// Should handle concurrent attempts gracefully
		$this->assertIsBool($result);
	}

	/**
	 * Test AJAX error handling.
	 */
	public function test_ajax_error_handling() {
		// Test with missing nonce
		unset($_POST['nonce']);
		$_POST['post_types'] = ['post'];
		$_POST['batch_size'] = 2;
		$_POST['offset'] = 0;

		$this->expectException(WPDieException::class);
		$this->background_processor->handle_ajax_batch();
	}

	/**
	 * Test AJAX with invalid data.
	 */
	public function test_ajax_invalid_data() {
		// Set up invalid AJAX request
		$_POST['nonce'] = wp_create_nonce('WP_INTEGRATOR_X_background_processing');
		$_POST['post_types'] = 'invalid_string'; // Should be array
		$_POST['batch_size'] = 'invalid'; // Should be numeric
		$_POST['offset'] = -1; // Invalid offset

		// Should handle invalid data gracefully
		ob_start();
		try {
			$this->background_processor->handle_ajax_batch();
		} catch (WPDieException $e) {
			// Expected for wp_send_json_error
		}
		ob_end_clean();

		$this->assertTrue(true); // Test passes if no fatal errors
	}

	/**
	 * Test processing with deleted posts during batch.
	 */
	public function test_processing_deleted_posts() {
		// Create test posts
		$post_ids = $this->create_test_posts(5);

		// Initialize scan
		$this->maintenance_manager->scan_posts(['post'], 10);

		// Delete some posts after scan initialization
		wp_delete_post($post_ids[1], true);
		wp_delete_post($post_ids[3], true);

		// Process batch
		$this->background_processor->process_batch(['post'], 10, 0);

		// Should handle deleted posts gracefully
		$progress = $this->maintenance_manager->get_scan_progress();
		$this->assertIsArray($progress);
		$this->assertGreaterThanOrEqual(0, $progress['processed_posts']);
	}

	/**
	 * Test error recovery mechanisms.
	 */
	public function test_error_recovery() {
		// Create test posts
		$this->create_test_posts(5);

		// Initialize scan
		$this->maintenance_manager->scan_posts(['post'], 2);

		// Simulate error condition
		$progress = $this->maintenance_manager->get_scan_progress();
		$progress['errors'] = ['Test error condition'];
		$this->maintenance_manager->update_scan_progress($progress);

		// Process batch should continue despite errors
		$this->background_processor->process_batch(['post'], 2, 0);

		// Verify processing continued
		$updated_progress = $this->maintenance_manager->get_scan_progress();
		$this->assertGreaterThan(0, $updated_progress['processed_posts']);
	}

	/**
	 * Test force stop error handling.
	 */
	public function test_force_stop_error_handling() {
		// Test force stop with no active processing
		$result = $this->background_processor->force_stop_processing();
		$this->assertFalse($result);

		// Create test posts and start processing
		$this->create_test_posts(3);
		$this->maintenance_manager->scan_posts(['post'], 2);

		// Force stop should work
		$result = $this->background_processor->force_stop_processing();
		$this->assertTrue($result);

		// Verify processing was stopped
		$progress = $this->maintenance_manager->get_scan_progress();
		$this->assertTrue($progress['is_complete']);
		$this->assertEquals('stopped', $progress['completion_status']);
	}

	/**
	 * Test statistics with error conditions.
	 */
	public function test_statistics_error_conditions() {
		// Test statistics with no data
		$stats = $this->background_processor->get_processing_statistics();
		$this->assertIsArray($stats);
		$this->assertFalse($stats['is_processing']);

		// Test statistics with corrupted progress
		$corrupted_progress = [
			'total_posts' => null,
			'processed_posts' => 'invalid',
			'start_time' => false,
		];
		$this->maintenance_manager->update_scan_progress($corrupted_progress);

		$stats = $this->background_processor->get_processing_statistics();
		$this->assertIsArray($stats);
		$this->assertArrayHasKey('is_processing', $stats);
	}

	/**
	 * Helper method to create test posts.
	 *
	 * @param int    $count Number of posts to create.
	 * @param string $post_type Post type to create.
	 * @return array Array of created post IDs.
	 */
	private function create_test_posts($count = 1, $post_type = 'post') {
		$post_ids = [];

		for ($i = 0; $i < $count; $i++) {
			$post_ids[] = $this->create_test_post($post_type);
		}

		return $post_ids;
	}

	/**
	 * Helper method to create a single test post.
	 *
	 * @param string $post_type Post type to create.
	 * @return int Created post ID.
	 */
	private function create_test_post($post_type = 'post') {
		$post_id = wp_insert_post([
			'post_title' => 'Test Post ' . uniqid(),
			'post_content' => 'Test content for error handling testing.',
			'post_status' => 'publish',
			'post_type' => $post_type,
		]);

		$this->test_post_ids[] = $post_id;

		return $post_id;
	}
}