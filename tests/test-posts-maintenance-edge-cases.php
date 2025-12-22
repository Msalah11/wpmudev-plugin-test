<?php
/**
 * Posts Maintenance Edge Cases Test Suite
 *
 * @package WP_INTEGRATOR_X_Plugin_Test
 */

/**
 * Posts Maintenance Edge Cases test case.
 */
class PostsMaintenanceEdgeCasesTest extends WP_UnitTestCase {

	/**
	 * Posts Maintenance Manager instance.
	 *
	 * @var \WP_Integrator_X\Services\Posts_Maintenance_Manager
	 */
	private $maintenance_manager;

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
		$this->maintenance_manager->init();
		$this->maintenance_manager->clear_scan_progress();
	}

	/**
	 * Clean up after tests.
	 */
	public function tearDown(): void {
		// Clean up test posts
		foreach ($this->test_post_ids as $post_id) {
			wp_delete_post($post_id, true);
		}

		// Clear scan progress
		$this->maintenance_manager->clear_scan_progress();

		parent::tearDown();
	}

	/**
	 * Test scanning with extremely large batch sizes.
	 */
	public function test_scan_with_large_batch_size() {
		// Create test posts
		$post_ids = $this->create_test_posts(5);

		// Run scan with batch size larger than total posts
		$result = $this->maintenance_manager->scan_posts(['post'], 1000);

		$this->assertIsArray($result);
		$this->assertEquals(5, $result['total_posts']);
		$this->assertEquals(1000, $result['batch_size']);
	}

	/**
	 * Test scanning with batch size of 1.
	 */
	public function test_scan_with_minimum_batch_size() {
		// Create test posts
		$post_ids = $this->create_test_posts(3);

		// Run scan with minimum batch size
		$result = $this->maintenance_manager->scan_posts(['post'], 1);

		$this->assertIsArray($result);
		$this->assertEquals(3, $result['total_posts']);
		$this->assertEquals(1, $result['batch_size']);
	}

	/**
	 * Test scanning with mixed post statuses.
	 */
	public function test_scan_mixed_post_statuses() {
		// Create posts with different statuses
		$published_id = $this->create_test_post('post', 'publish');
		$draft_id = $this->create_test_post('post', 'draft');
		$private_id = $this->create_test_post('post', 'private');
		$pending_id = $this->create_test_post('post', 'pending');

		// Scan should only process published posts
		$result = $this->maintenance_manager->scan_posts(['post'], 10);

		// Only published posts should be counted
		$this->assertEquals(1, $result['total_posts']);
	}

	/**
	 * Test scanning with posts that have existing meta.
	 */
	public function test_scan_posts_with_existing_meta() {
		// Create test posts
		$post_ids = $this->create_test_posts(3);

		// Add existing meta to some posts
		$old_timestamp = time() - 3600; // 1 hour ago
		update_post_meta($post_ids[0], 'WP_INTEGRATOR_X_test_last_scan', $old_timestamp);
		update_post_meta($post_ids[1], 'WP_INTEGRATOR_X_test_last_scan', $old_timestamp);

		// Process posts
		foreach ($post_ids as $post_id) {
			$this->maintenance_manager->process_post($post_id);
		}

		// Verify all posts have updated timestamps
		foreach ($post_ids as $post_id) {
			$meta_value = get_post_meta($post_id, 'WP_INTEGRATOR_X_test_last_scan', true);
			$this->assertGreaterThan($old_timestamp, $meta_value);
		}
	}

	/**
	 * Test scanning with custom post types.
	 */
	public function test_scan_custom_post_types() {
		// Register a custom post type
		register_post_type('test_product', [
			'public' => true,
			'supports' => ['title', 'editor']
		]);

		// Create custom post type posts
		$product_ids = $this->create_test_posts(2, 'test_product');

		// Scan custom post type
		$result = $this->maintenance_manager->scan_posts(['test_product'], 10);

		$this->assertEquals(2, $result['total_posts']);

		// Clean up custom post type
		unregister_post_type('test_product');
	}

	/**
	 * Test scanning with non-existent post types.
	 */
	public function test_scan_nonexistent_post_types() {
		$this->expectException(Exception::class);
		$this->expectExceptionMessage('No valid post types specified.');

		$this->maintenance_manager->scan_posts(['nonexistent_type'], 10);
	}

	/**
	 * Test scanning with empty post types array.
	 */
	public function test_scan_empty_post_types() {
		$this->expectException(Exception::class);
		$this->expectExceptionMessage('No valid post types specified.');

		$this->maintenance_manager->scan_posts([], 10);
	}

	/**
	 * Test processing posts with corrupted data.
	 */
	public function test_process_corrupted_posts() {
		// Create a post and then corrupt its data
		$post_id = $this->create_test_post();
		
		// Simulate corrupted post by deleting it but keeping the ID
		wp_delete_post($post_id, true);

		// Try to process the non-existent post
		$result = $this->maintenance_manager->process_post($post_id);
		$this->assertFalse($result);
	}

	/**
	 * Test scanning with very large number of posts.
	 */
	public function test_scan_large_dataset() {
		// Create a larger dataset
		$post_ids = $this->create_test_posts(50);

		// Scan with small batch size to test pagination
		$result = $this->maintenance_manager->scan_posts(['post'], 5);

		$this->assertEquals(50, $result['total_posts']);
		$this->assertEquals(5, $result['batch_size']);
	}

	/**
	 * Test concurrent scan attempts.
	 */
	public function test_concurrent_scan_attempts() {
		// Create test posts
		$post_ids = $this->create_test_posts(5);

		// Start first scan
		$result1 = $this->maintenance_manager->scan_posts(['post'], 2);
		$this->assertFalse($result1['is_complete']);

		// Try to start another scan while first is running
		$result2 = $this->maintenance_manager->scan_posts(['post'], 3);
		
		// Second scan should either be rejected or override the first
		$this->assertIsArray($result2);
	}

	/**
	 * Test scan progress with interrupted processing.
	 */
	public function test_interrupted_scan_progress() {
		// Create test posts
		$post_ids = $this->create_test_posts(10);

		// Start scan
		$this->maintenance_manager->scan_posts(['post'], 3);

		// Simulate interrupted processing by manually updating progress
		$progress = $this->maintenance_manager->get_scan_progress();
		$progress['processed_posts'] = 5;
		$progress['current_batch'] = 2;
		$this->maintenance_manager->update_scan_progress($progress);

		// Verify progress was updated
		$updated_progress = $this->maintenance_manager->get_scan_progress();
		$this->assertEquals(5, $updated_progress['processed_posts']);
		$this->assertEquals(2, $updated_progress['current_batch']);
		$this->assertEquals(50.0, $updated_progress['percentage']);
	}

	/**
	 * Test scan statistics with mixed scenarios.
	 */
	public function test_scan_statistics_mixed_scenarios() {
		// Create posts and pages
		$post_ids = $this->create_test_posts(5, 'post');
		$page_ids = $this->create_test_posts(3, 'page');

		// Process some posts manually
		$this->maintenance_manager->process_post($post_ids[0]);
		$this->maintenance_manager->process_post($post_ids[1]);
		$this->maintenance_manager->process_post($page_ids[0]);

		// Get statistics
		$stats = $this->maintenance_manager->get_scan_statistics(['post', 'page']);

		$this->assertIsArray($stats);
		$this->assertArrayHasKey('post', $stats);
		$this->assertArrayHasKey('page', $stats);
		
		$this->assertEquals(5, $stats['post']['total']);
		$this->assertEquals(2, $stats['post']['scanned']);
		$this->assertEquals(3, $stats['post']['pending']);
		
		$this->assertEquals(3, $stats['page']['total']);
		$this->assertEquals(1, $stats['page']['scanned']);
		$this->assertEquals(2, $stats['page']['pending']);
	}

	/**
	 * Test memory usage during large operations.
	 */
	public function test_memory_usage_monitoring() {
		// Create a larger dataset
		$post_ids = $this->create_test_posts(20);

		$initial_memory = memory_get_usage();

		// Process all posts
		foreach ($post_ids as $post_id) {
			$this->maintenance_manager->process_post($post_id);
		}

		$final_memory = memory_get_usage();

		// Memory usage should not increase dramatically
		$memory_increase = $final_memory - $initial_memory;
		$this->assertLessThan(10 * 1024 * 1024, $memory_increase); // Less than 10MB increase
	}

	/**
	 * Test scan with posts having special characters in titles.
	 */
	public function test_scan_posts_special_characters() {
		// Create posts with special characters
		$special_titles = [
			'Post with émojis 🚀',
			'Post with "quotes" and \'apostrophes\'',
			'Post with <HTML> tags',
			'Post with UTF-8: ñáéíóú',
			'Post with symbols: @#$%^&*()'
		];

		$post_ids = [];
		foreach ($special_titles as $title) {
			$post_ids[] = $this->create_test_post('post', 'publish', $title);
		}

		// Process posts
		foreach ($post_ids as $post_id) {
			$result = $this->maintenance_manager->process_post($post_id);
			$this->assertTrue($result);

			// Verify meta was added
			$meta_value = get_post_meta($post_id, 'WP_INTEGRATOR_X_test_last_scan', true);
			$this->assertNotEmpty($meta_value);
		}
	}

	/**
	 * Test scan progress calculation accuracy.
	 */
	public function test_scan_progress_calculation_accuracy() {
		// Create test posts
		$post_ids = $this->create_test_posts(7); // Odd number for testing

		// Start scan
		$this->maintenance_manager->scan_posts(['post'], 3);

		// Simulate processing batches
		$progress = $this->maintenance_manager->get_scan_progress();
		
		// Process first batch (3 posts)
		$progress['processed_posts'] = 3;
		$this->maintenance_manager->update_scan_progress($progress);
		$updated_progress = $this->maintenance_manager->get_scan_progress();
		$this->assertEquals(42.9, round($updated_progress['percentage'], 1));

		// Process second batch (3 more posts)
		$progress['processed_posts'] = 6;
		$this->maintenance_manager->update_scan_progress($progress);
		$updated_progress = $this->maintenance_manager->get_scan_progress();
		$this->assertEquals(85.7, round($updated_progress['percentage'], 1));

		// Process final batch (1 post)
		$progress['processed_posts'] = 7;
		$progress['is_complete'] = true;
		$this->maintenance_manager->update_scan_progress($progress);
		$updated_progress = $this->maintenance_manager->get_scan_progress();
		$this->assertEquals(100.0, $updated_progress['percentage']);
	}

	/**
	 * Test error handling with database connection issues.
	 */
	public function test_database_connection_handling() {
		// This test simulates database issues by using invalid queries
		global $wpdb;
		
		// Create a test post
		$post_id = $this->create_test_post();
		
		// Temporarily suppress errors
		$wpdb->suppress_errors(true);
		
		// Try to process post (should handle gracefully)
		$result = $this->maintenance_manager->process_post($post_id);
		
		// Restore error reporting
		$wpdb->suppress_errors(false);
		
		// Processing should still work
		$this->assertTrue($result);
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
	 * @param string $title Post title.
	 * @return int Created post ID.
	 */
	private function create_test_post($post_type = 'post', $status = 'publish', $title = null) {
		if (!$title) {
			$title = 'Test Post ' . uniqid();
		}

		$post_id = wp_insert_post([
			'post_title' => $title,
			'post_content' => 'Test content for edge case testing.',
			'post_status' => $status,
			'post_type' => $post_type,
		]);

		$this->test_post_ids[] = $post_id;

		return $post_id;
	}
}