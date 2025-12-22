<?php
/**
 * Independent and Repeatable Tests Suite
 *
 * @package WP_INTEGRATOR_X_Plugin_Test
 */

/**
 * Independent and Repeatable Tests test case.
 */
class IndependentRepeatableTest extends WP_UnitTestCase {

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

		// Initialize services
		$this->logger->init();
		$this->maintenance_manager->init();
		$this->background_processor->init();

		// Ensure clean state for each test
		$this->ensure_clean_state();
	}

	/**
	 * Clean up after tests.
	 */
	public function tearDown(): void {
		// Clean up test posts
		foreach ($this->test_post_ids as $post_id) {
			wp_delete_post($post_id, true);
		}

		// Ensure clean state for next test
		$this->ensure_clean_state();

		parent::tearDown();
	}

	/**
	 * Test that can be run multiple times with same results.
	 */
	public function test_repeatable_scan_operation() {
		// Run the same test multiple times
		for ($i = 0; $i < 3; $i++) {
			// Create fresh test posts for each iteration
			$post_ids = $this->create_test_posts(5);

			// Run scan
			$result = $this->maintenance_manager->scan_posts(['post'], 10);

			// Verify consistent results
			$this->assertIsArray($result);
			$this->assertEquals(5, $result['total_posts']);
			$this->assertFalse($result['is_complete']);

			// Clean up for next iteration
			foreach ($post_ids as $post_id) {
				wp_delete_post($post_id, true);
			}
			$this->maintenance_manager->clear_scan_progress();
		}
	}

	/**
	 * Test that processing same posts multiple times is idempotent.
	 */
	public function test_idempotent_post_processing() {
		$post_id = $this->create_test_post();

		// Process post multiple times
		$timestamps = [];
		for ($i = 0; $i < 3; $i++) {
			$result = $this->maintenance_manager->process_post($post_id);
			$this->assertTrue($result);

			$meta_value = get_post_meta($post_id, 'WP_INTEGRATOR_X_test_last_scan', true);
			$timestamps[] = $meta_value;

			// Small delay to ensure different timestamps
			usleep(1000);
		}

		// Each processing should update the timestamp
		$this->assertCount(3, $timestamps);
		$this->assertGreaterThan($timestamps[0], $timestamps[1]);
		$this->assertGreaterThan($timestamps[1], $timestamps[2]);
	}

	/**
	 * Test that tests don't interfere with each other.
	 */
	public function test_isolation_between_operations() {
		// First operation
		$post_ids_1 = $this->create_test_posts(3);
		$result_1 = $this->maintenance_manager->scan_posts(['post'], 5);
		$this->assertEquals(3, $result_1['total_posts']);

		// Clear state
		$this->maintenance_manager->clear_scan_progress();

		// Second operation should be independent
		$post_ids_2 = $this->create_test_posts(2);
		$result_2 = $this->maintenance_manager->scan_posts(['post'], 5);
		$this->assertEquals(5, $result_2['total_posts']); // 3 + 2 posts total

		// Operations should not interfere
		$this->assertNotEquals($result_1['total_posts'], $result_2['total_posts']);
	}

	/**
	 * Test that background processing can be repeated reliably.
	 */
	public function test_repeatable_background_processing() {
		for ($iteration = 0; $iteration < 2; $iteration++) {
			// Create test posts
			$post_ids = $this->create_test_posts(4);

			// Initialize scan
			$this->maintenance_manager->scan_posts(['post'], 2);

			// Process first batch
			$this->background_processor->process_batch(['post'], 2, 0);

			// Verify consistent behavior
			$progress = $this->maintenance_manager->get_scan_progress();
			$this->assertGreaterThan(0, $progress['processed_posts']);
			$this->assertLessThanOrEqual(2, $progress['processed_posts']);

			// Clean up for next iteration
			foreach ($post_ids as $post_id) {
				wp_delete_post($post_id, true);
			}
			$this->maintenance_manager->clear_scan_progress();
		}
	}

	/**
	 * Test that statistics calculations are consistent.
	 */
	public function test_consistent_statistics() {
		// Create and process posts
		$post_ids = $this->create_test_posts(6);
		
		// Process half the posts
		for ($i = 0; $i < 3; $i++) {
			$this->maintenance_manager->process_post($post_ids[$i]);
		}

		// Get statistics multiple times
		$stats_1 = $this->maintenance_manager->get_scan_statistics(['post']);
		$stats_2 = $this->maintenance_manager->get_scan_statistics(['post']);
		$stats_3 = $this->maintenance_manager->get_scan_statistics(['post']);

		// All should be identical
		$this->assertEquals($stats_1, $stats_2);
		$this->assertEquals($stats_2, $stats_3);
		$this->assertEquals(6, $stats_1['post']['total']);
		$this->assertEquals(3, $stats_1['post']['scanned']);
		$this->assertEquals(3, $stats_1['post']['pending']);
	}

	/**
	 * Test that logger operations are independent.
	 */
	public function test_independent_logging() {
		// Clear logs
		$this->logger->clear_logs();

		// Log some messages
		$this->logger->log('info', 'Test message 1');
		$this->logger->log('warning', 'Test message 2');

		$logs_1 = $this->logger->get_logs();
		$this->assertCount(2, $logs_1);

		// Clear and log different messages
		$this->logger->clear_logs();
		$this->logger->log('error', 'Test message 3');

		$logs_2 = $this->logger->get_logs();
		$this->assertCount(1, $logs_2);

		// Logs should be independent
		$this->assertNotEquals($logs_1, $logs_2);
	}

	/**
	 * Test that progress tracking is isolated.
	 */
	public function test_isolated_progress_tracking() {
		// Create test posts
		$post_ids = $this->create_test_posts(5);

		// Start scan
		$this->maintenance_manager->scan_posts(['post'], 2);
		$progress_1 = $this->maintenance_manager->get_scan_progress();

		// Update progress
		$progress_1['processed_posts'] = 2;
		$this->maintenance_manager->update_scan_progress($progress_1);

		// Clear and start new scan
		$this->maintenance_manager->clear_scan_progress();
		$this->maintenance_manager->scan_posts(['post'], 3);
		$progress_2 = $this->maintenance_manager->get_scan_progress();

		// Progress should be independent
		$this->assertEquals(0, $progress_2['processed_posts']);
		$this->assertEquals(3, $progress_2['batch_size']);
	}

	/**
	 * Test that memory usage is consistent across runs.
	 */
	public function test_consistent_memory_usage() {
		$memory_usages = [];

		for ($i = 0; $i < 3; $i++) {
			$initial_memory = memory_get_usage();

			// Create and process posts
			$post_ids = $this->create_test_posts(10);
			foreach ($post_ids as $post_id) {
				$this->maintenance_manager->process_post($post_id);
			}

			$final_memory = memory_get_usage();
			$memory_usages[] = $final_memory - $initial_memory;

			// Clean up
			foreach ($post_ids as $post_id) {
				wp_delete_post($post_id, true);
			}

			// Force garbage collection
			if (function_exists('gc_collect_cycles')) {
				gc_collect_cycles();
			}
		}

		// Memory usage should be relatively consistent (within 20% variance)
		$avg_memory = array_sum($memory_usages) / count($memory_usages);
		foreach ($memory_usages as $usage) {
			$variance = abs($usage - $avg_memory) / $avg_memory;
			$this->assertLessThan(0.2, $variance, 'Memory usage variance too high');
		}
	}

	/**
	 * Test that database state is properly isolated.
	 */
	public function test_database_state_isolation() {
		// Create posts and add meta
		$post_ids_1 = $this->create_test_posts(3);
		foreach ($post_ids_1 as $post_id) {
			$this->maintenance_manager->process_post($post_id);
		}

		// Count posts with meta
		$query_1 = new WP_Query([
			'post_type' => 'post',
			'meta_query' => [
				[
					'key' => 'WP_INTEGRATOR_X_test_last_scan',
					'compare' => 'EXISTS'
				]
			],
			'fields' => 'ids'
		]);
		$count_1 = $query_1->found_posts;

		// Create more posts without processing
		$post_ids_2 = $this->create_test_posts(2);

		// Count should be same as before
		$query_2 = new WP_Query([
			'post_type' => 'post',
			'meta_query' => [
				[
					'key' => 'WP_INTEGRATOR_X_test_last_scan',
					'compare' => 'EXISTS'
				]
			],
			'fields' => 'ids'
		]);
		$count_2 = $query_2->found_posts;

		$this->assertEquals($count_1, $count_2);
	}

	/**
	 * Test that WordPress hooks don't interfere between tests.
	 */
	public function test_hook_isolation() {
		// Check initial hook state
		$initial_hooks = has_action('WP_INTEGRATOR_X_process_posts_batch');

		// Initialize background processor (adds hooks)
		$this->background_processor->init();

		// Check hooks were added
		$this->assertTrue(has_action('WP_INTEGRATOR_X_process_posts_batch'));

		// Simulate cleanup (in real tearDown)
		wp_clear_scheduled_hook('WP_INTEGRATOR_X_process_posts_batch');

		// Hooks should still exist (they're not removed, just scheduled events)
		$this->assertTrue(has_action('WP_INTEGRATOR_X_process_posts_batch'));
	}

	/**
	 * Test that transients are properly isolated.
	 */
	public function test_transient_isolation() {
		// Set a transient
		set_transient('WP_INTEGRATOR_X_test_transient', 'test_value_1', 3600);
		$value_1 = get_transient('WP_INTEGRATOR_X_test_transient');
		$this->assertEquals('test_value_1', $value_1);

		// Update transient
		set_transient('WP_INTEGRATOR_X_test_transient', 'test_value_2', 3600);
		$value_2 = get_transient('WP_INTEGRATOR_X_test_transient');
		$this->assertEquals('test_value_2', $value_2);

		// Delete transient
		delete_transient('WP_INTEGRATOR_X_test_transient');
		$value_3 = get_transient('WP_INTEGRATOR_X_test_transient');
		$this->assertFalse($value_3);
	}

	/**
	 * Test that global state doesn't leak between operations.
	 */
	public function test_global_state_isolation() {
		global $wpdb;

		// Store initial state
		$initial_queries = $wpdb->num_queries;

		// Perform operations
		$post_ids = $this->create_test_posts(5);
		$this->maintenance_manager->scan_posts(['post'], 10);

		// Check queries increased
		$this->assertGreaterThan($initial_queries, $wpdb->num_queries);

		// Reset for next operation
		$wpdb->num_queries = $initial_queries;

		// Perform same operations
		$this->maintenance_manager->clear_scan_progress();
		$this->maintenance_manager->scan_posts(['post'], 10);

		// Should have similar query count increase
		$this->assertGreaterThan($initial_queries, $wpdb->num_queries);
	}

	/**
	 * Ensure clean state for tests.
	 */
	private function ensure_clean_state() {
		// Clear scan progress
		$this->maintenance_manager->clear_scan_progress();

		// Clear logs
		$this->logger->clear_logs();

		// Clear scheduled events
		wp_clear_scheduled_hook('WP_INTEGRATOR_X_process_posts_batch');
		wp_clear_scheduled_hook('WP_INTEGRATOR_X_memory_cleanup');

		// Clear any test transients
		delete_transient('WP_INTEGRATOR_X_test_transient');

		// Reset post IDs array
		$this->test_post_ids = [];

		// Force garbage collection if available
		if (function_exists('gc_collect_cycles')) {
			gc_collect_cycles();
		}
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
			'post_content' => 'Test content for independence testing.',
			'post_status' => 'publish',
			'post_type' => $post_type,
		]);

		$this->test_post_ids[] = $post_id;

		return $post_id;
	}
}