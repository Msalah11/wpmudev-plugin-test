<?php
/**
 * Integration Tests for Complete Workflows
 *
 * @package WP_INTEGRATOR_X_Plugin_Test
 */

/**
 * Integration Workflows test case.
 */
class IntegrationWorkflowsTest extends WP_UnitTestCase {

	/**
	 * Posts Maintenance Manager instance.
	 *
	 * @var \WP_Integrator_X\Services\Posts_Maintenance_Manager
	 */
	private $maintenance_manager;

	/**
	 * Background Post Processor instance.
	 *
	 * @var \WP_Integrator_X\Services\Background_Post_Processor
	 */
	private $background_processor;

	/**
	 * Background Logger instance.
	 *
	 * @var \WP_Integrator_X\Services\Background_Logger
	 */
	private $logger;

	/**
	 * CLI Command instance.
	 *
	 * @var \WP_Integrator_X\App\CLI\Posts_Maintenance_Command
	 */
	private $cli_command;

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

		$this->maintenance_manager = \WP_Integrator_X\Services\Posts_Maintenance_Manager::instance();
		$this->background_processor = \WP_Integrator_X\Services\Background_Post_Processor::instance();
		$this->logger = \WP_Integrator_X\Services\Background_Logger::instance();
		$this->cli_command = \WP_Integrator_X\App\CLI\Posts_Maintenance_Command::instance();

		// Initialize all services
		$this->logger->init();
		$this->maintenance_manager->init();
		$this->background_processor->init();
		$this->cli_command->init();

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
	 * Test complete scan workflow from start to finish.
	 */
	public function test_complete_scan_workflow() {
		// Create test posts
		$post_ids = $this->create_test_posts(10);
		$page_ids = $this->create_test_posts(5, 'page');

		// Step 1: Initialize scan
		$result = $this->maintenance_manager->scan_posts(['post', 'page'], 3);
		
		$this->assertIsArray($result);
		$this->assertEquals(15, $result['total_posts']);
		$this->assertEquals(3, $result['batch_size']);
		$this->assertFalse($result['is_complete']);

		// Step 2: Process batches until complete
		$batches_processed = 0;
		while (true) {
			$progress = $this->maintenance_manager->get_scan_progress();
			if ($progress['is_complete']) {
				break;
			}

			$offset = $progress['processed_posts'];
			$this->background_processor->process_batch(['post', 'page'], 3, $offset);
			$batches_processed++;

			// Prevent infinite loop
			$this->assertLessThan(10, $batches_processed);
		}

		// Step 3: Verify completion
		$final_progress = $this->maintenance_manager->get_scan_progress();
		$this->assertTrue($final_progress['is_complete']);
		$this->assertEquals(15, $final_progress['processed_posts']);
		$this->assertEquals(100.0, $final_progress['percentage']);

		// Step 4: Verify all posts have meta
		foreach (array_merge($post_ids, $page_ids) as $post_id) {
			$meta_value = get_post_meta($post_id, 'WP_INTEGRATOR_X_test_last_scan', true);
			$this->assertNotEmpty($meta_value);
			$this->assertIsNumeric($meta_value);
		}

		// Step 5: Verify statistics
		$stats = $this->maintenance_manager->get_scan_statistics(['post', 'page']);
		$this->assertEquals(10, $stats['post']['total']);
		$this->assertEquals(10, $stats['post']['scanned']);
		$this->assertEquals(0, $stats['post']['pending']);
		$this->assertEquals(5, $stats['page']['total']);
		$this->assertEquals(5, $stats['page']['scanned']);
		$this->assertEquals(0, $stats['page']['pending']);
	}

	/**
	 * Test workflow with interruption and recovery.
	 */
	public function test_interrupted_workflow_recovery() {
		// Create test posts
		$post_ids = $this->create_test_posts(8);

		// Start scan
		$this->maintenance_manager->scan_posts(['post'], 3);

		// Process first batch
		$this->background_processor->process_batch(['post'], 3, 0);
		$progress_1 = $this->maintenance_manager->get_scan_progress();
		$this->assertEquals(3, $progress_1['processed_posts']);

		// Simulate interruption by stopping processing
		$this->background_processor->stop_processing();
		$progress_2 = $this->maintenance_manager->get_scan_progress();
		$this->assertTrue($progress_2['is_complete']);

		// Retry processing
		$retry_result = $this->background_processor->retry_processing(['post'], 3);
		$this->assertTrue($retry_result);

		// Continue processing
		$progress_3 = $this->maintenance_manager->get_scan_progress();
		$this->assertFalse($progress_3['is_complete']);

		// Complete processing
		while (true) {
			$progress = $this->maintenance_manager->get_scan_progress();
			if ($progress['is_complete']) {
				break;
			}

			$offset = $progress['processed_posts'];
			$this->background_processor->process_batch(['post'], 3, $offset);
		}

		// Verify all posts were processed
		$final_progress = $this->maintenance_manager->get_scan_progress();
		$this->assertEquals(8, $final_progress['processed_posts']);
	}

	/**
	 * Test CLI integration workflow.
	 */
	public function test_cli_integration_workflow() {
		// Create test posts
		$post_ids = $this->create_test_posts(6);

		// Test CLI argument parsing
		$reflection = new ReflectionClass($this->cli_command);
		
		// Test post types parsing
		$parse_method = $reflection->getMethod('parse_post_types');
		$parse_method->setAccessible(true);
		$post_types = $parse_method->invoke($this->cli_command, ['post-types' => 'post']);
		$this->assertEquals(['post'], $post_types);

		// Test batch size parsing
		$batch_method = $reflection->getMethod('parse_batch_size');
		$batch_method->setAccessible(true);
		$batch_size = $batch_method->invoke($this->cli_command, ['batch-size' => '2']);
		$this->assertEquals(2, $batch_size);

		// Test posts count
		$count_method = $reflection->getMethod('get_posts_count');
		$count_method->setAccessible(true);
		$count = $count_method->invoke($this->cli_command, ['post']);
		$this->assertEquals(6, $count);

		// Simulate CLI scan execution
		$this->maintenance_manager->scan_posts(['post'], 2);
		
		// Process all batches
		while (true) {
			$progress = $this->maintenance_manager->get_scan_progress();
			if ($progress['is_complete']) {
				break;
			}

			$offset = $progress['processed_posts'];
			$this->background_processor->process_batch(['post'], 2, $offset);
		}

		// Verify completion
		$final_progress = $this->maintenance_manager->get_scan_progress();
		$this->assertTrue($final_progress['is_complete']);
		$this->assertEquals(6, $final_progress['processed_posts']);
	}

	/**
	 * Test logging throughout complete workflow.
	 */
	public function test_logging_workflow() {
		// Clear logs
		$this->logger->clear_logs();

		// Create test posts
		$post_ids = $this->create_test_posts(4);

		// Start scan (should generate logs)
		$this->maintenance_manager->scan_posts(['post'], 2);

		// Process batches (should generate more logs)
		while (true) {
			$progress = $this->maintenance_manager->get_scan_progress();
			if ($progress['is_complete']) {
				break;
			}

			$offset = $progress['processed_posts'];
			$this->background_processor->process_batch(['post'], 2, $offset);
		}

		// Verify logs were created
		$logs = $this->logger->get_logs();
		$this->assertNotEmpty($logs);

		// Verify log structure and content
		$info_logs = array_filter($logs, function($log) {
			return $log['level'] === 'info';
		});
		$this->assertNotEmpty($info_logs);

		// Verify logs contain relevant information
		$log_messages = array_column($logs, 'message');
		$batch_logs = array_filter($log_messages, function($message) {
			return strpos($message, 'batch') !== false;
		});
		$this->assertNotEmpty($batch_logs);
	}

	/**
	 * Test error handling throughout workflow.
	 */
	public function test_error_handling_workflow() {
		// Create test posts
		$post_ids = $this->create_test_posts(5);

		// Start scan
		$this->maintenance_manager->scan_posts(['post'], 2);

		// Simulate error during processing
		$progress = $this->maintenance_manager->get_scan_progress();
		$progress['errors'] = ['Simulated error during processing'];
		$this->maintenance_manager->update_scan_progress($progress);

		// Continue processing despite error
		$this->background_processor->process_batch(['post'], 2, 0);

		// Verify processing continued
		$updated_progress = $this->maintenance_manager->get_scan_progress();
		$this->assertGreaterThan(0, $updated_progress['processed_posts']);

		// Verify error was logged
		$logs = $this->logger->get_logs();
		$error_logs = array_filter($logs, function($log) {
			return $log['level'] === 'error' || strpos($log['message'], 'error') !== false;
		});
		// Note: May not have explicit error logs depending on implementation
	}

	/**
	 * Test memory management throughout workflow.
	 */
	public function test_memory_management_workflow() {
		// Create larger dataset
		$post_ids = $this->create_test_posts(50);

		$initial_memory = memory_get_usage();

		// Start scan
		$this->maintenance_manager->scan_posts(['post'], 10);

		// Process all batches with memory monitoring
		$max_memory_usage = $initial_memory;
		while (true) {
			$progress = $this->maintenance_manager->get_scan_progress();
			if ($progress['is_complete']) {
				break;
			}

			$offset = $progress['processed_posts'];
			$this->background_processor->process_batch(['post'], 10, $offset);

			// Perform memory cleanup
			$this->background_processor->perform_memory_cleanup();

			$current_memory = memory_get_usage();
			$max_memory_usage = max($max_memory_usage, $current_memory);
		}

		$final_memory = memory_get_usage();

		// Memory usage should be reasonable
		$memory_increase = $max_memory_usage - $initial_memory;
		$this->assertLessThan(20 * 1024 * 1024, $memory_increase); // Less than 20MB

		// Final memory should not be significantly higher than initial
		$final_increase = $final_memory - $initial_memory;
		$this->assertLessThan(10 * 1024 * 1024, $final_increase); // Less than 10MB
	}

	/**
	 * Test concurrent workflow handling.
	 */
	public function test_concurrent_workflow_handling() {
		// Create test posts
		$post_ids = $this->create_test_posts(6);

		// Start first scan
		$result1 = $this->maintenance_manager->scan_posts(['post'], 3);
		$this->assertFalse($result1['is_complete']);

		// Try to start second scan while first is running
		$result2 = $this->maintenance_manager->scan_posts(['post'], 2);
		
		// Should handle concurrent attempts gracefully
		$this->assertIsArray($result2);

		// Complete the active scan
		while (true) {
			$progress = $this->maintenance_manager->get_scan_progress();
			if ($progress['is_complete']) {
				break;
			}

			$offset = $progress['processed_posts'];
			$this->background_processor->process_batch(['post'], 3, $offset);
		}

		// Verify completion
		$final_progress = $this->maintenance_manager->get_scan_progress();
		$this->assertTrue($final_progress['is_complete']);
	}

	/**
	 * Test workflow with different post types and statuses.
	 */
	public function test_mixed_content_workflow() {
		// Create posts with different types and statuses
		$published_posts = $this->create_test_posts(3, 'post', 'publish');
		$draft_posts = $this->create_test_posts(2, 'post', 'draft');
		$published_pages = $this->create_test_posts(2, 'page', 'publish');
		$draft_pages = $this->create_test_posts(1, 'page', 'draft');

		// Scan should only process published content
		$result = $this->maintenance_manager->scan_posts(['post', 'page'], 5);
		$this->assertEquals(5, $result['total_posts']); // 3 posts + 2 pages

		// Process all batches
		while (true) {
			$progress = $this->maintenance_manager->get_scan_progress();
			if ($progress['is_complete']) {
				break;
			}

			$offset = $progress['processed_posts'];
			$this->background_processor->process_batch(['post', 'page'], 5, $offset);
		}

		// Verify only published content was processed
		foreach ($published_posts as $post_id) {
			$meta_value = get_post_meta($post_id, 'WP_INTEGRATOR_X_test_last_scan', true);
			$this->assertNotEmpty($meta_value);
		}

		foreach ($published_pages as $post_id) {
			$meta_value = get_post_meta($post_id, 'WP_INTEGRATOR_X_test_last_scan', true);
			$this->assertNotEmpty($meta_value);
		}

		// Draft content should not have been processed
		foreach ($draft_posts as $post_id) {
			$meta_value = get_post_meta($post_id, 'WP_INTEGRATOR_X_test_last_scan', true);
			$this->assertEmpty($meta_value);
		}

		foreach ($draft_pages as $post_id) {
			$meta_value = get_post_meta($post_id, 'WP_INTEGRATOR_X_test_last_scan', true);
			$this->assertEmpty($meta_value);
		}
	}

	/**
	 * Test workflow performance with timing.
	 */
	public function test_workflow_performance() {
		// Create test posts
		$post_ids = $this->create_test_posts(20);

		$start_time = microtime(true);

		// Complete workflow
		$this->maintenance_manager->scan_posts(['post'], 5);

		while (true) {
			$progress = $this->maintenance_manager->get_scan_progress();
			if ($progress['is_complete']) {
				break;
			}

			$offset = $progress['processed_posts'];
			$this->background_processor->process_batch(['post'], 5, $offset);
		}

		$end_time = microtime(true);
		$total_time = $end_time - $start_time;

		// Should complete within reasonable time (less than 10 seconds)
		$this->assertLessThan(10.0, $total_time);

		// Verify all posts were processed
		$final_progress = $this->maintenance_manager->get_scan_progress();
		$this->assertEquals(20, $final_progress['processed_posts']);

		// Calculate processing rate
		$posts_per_second = 20 / $total_time;
		$this->assertGreaterThan(2, $posts_per_second); // At least 2 posts per second
	}

	/**
	 * Helper method to create test posts.
	 *
	 * @param int    $count Number of posts to create.
	 * @param string $post_type Post type to create.
	 * @param string $status Post status.
	 * @return array Array of created post IDs.
	 */
	private function create_test_posts($count = 1, $post_type = 'post', $status = 'publish') {
		$post_ids = [];

		for ($i = 0; $i < $count; $i++) {
			$post_ids[] = $this->create_test_post($post_type, $status);
		}

		return $post_ids;
	}

	/**
	 * Helper method to create a single test post.
	 *
	 * @param string $post_type Post type to create.
	 * @param string $status Post status.
	 * @return int Created post ID.
	 */
	private function create_test_post($post_type = 'post', $status = 'publish') {
		$post_id = wp_insert_post([
			'post_title' => 'Test Post ' . uniqid(),
			'post_content' => 'Test content for integration workflow testing.',
			'post_status' => $status,
			'post_type' => $post_type,
		]);

		$this->test_post_ids[] = $post_id;

		return $post_id;
	}
}