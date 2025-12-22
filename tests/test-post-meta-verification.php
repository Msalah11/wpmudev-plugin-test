<?php
/**
 * Post Meta Updates and Verification Test Suite
 *
 * @package WP_INTEGRATOR_X_Plugin_Test
 */

/**
 * Post Meta Verification test case.
 */
class PostMetaVerificationTest extends WP_UnitTestCase {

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
	 * Test meta key constant is properly defined.
	 */
	public function test_meta_key_constant() {
		$this->assertEquals('WP_INTEGRATOR_X_test_last_scan', \WP_Integrator_X\Services\Posts_Maintenance_Manager::META_KEY);
	}

	/**
	 * Test meta value format and validation.
	 */
	public function test_meta_value_format() {
		$post_id = $this->create_test_post();
		
		$before_time = time();
		$result = $this->maintenance_manager->process_post($post_id);
		$after_time = time();
		
		$this->assertTrue($result);
		
		$meta_value = get_post_meta($post_id, 'WP_INTEGRATOR_X_test_last_scan', true);
		
		// Verify meta value is numeric timestamp
		$this->assertIsNumeric($meta_value);
		$this->assertGreaterThanOrEqual($before_time, $meta_value);
		$this->assertLessThanOrEqual($after_time, $meta_value);
		
		// Verify timestamp is reasonable (not in future, not too old)
		$this->assertLessThanOrEqual(time() + 60, $meta_value); // Not more than 1 minute in future
		$this->assertGreaterThan(time() - 3600, $meta_value); // Not more than 1 hour old
	}

	/**
	 * Test meta update overwrites existing values.
	 */
	public function test_meta_update_overwrites() {
		$post_id = $this->create_test_post();
		
		// Set initial meta value
		$old_timestamp = time() - 3600; // 1 hour ago
		update_post_meta($post_id, 'WP_INTEGRATOR_X_test_last_scan', $old_timestamp);
		
		// Verify old value exists
		$initial_meta = get_post_meta($post_id, 'WP_INTEGRATOR_X_test_last_scan', true);
		$this->assertEquals($old_timestamp, $initial_meta);
		
		// Process post to update meta
		sleep(1); // Ensure timestamp difference
		$this->maintenance_manager->process_post($post_id);
		
		// Verify meta was updated
		$updated_meta = get_post_meta($post_id, 'WP_INTEGRATOR_X_test_last_scan', true);
		$this->assertGreaterThan($old_timestamp, $updated_meta);
		$this->assertNotEquals($initial_meta, $updated_meta);
	}

	/**
	 * Test meta persistence across WordPress operations.
	 */
	public function test_meta_persistence() {
		$post_id = $this->create_test_post();
		
		// Process post
		$this->maintenance_manager->process_post($post_id);
		$original_meta = get_post_meta($post_id, 'WP_INTEGRATOR_X_test_last_scan', true);
		
		// Update post content
		wp_update_post([
			'ID' => $post_id,
			'post_content' => 'Updated content'
		]);
		
		// Verify meta persists
		$meta_after_update = get_post_meta($post_id, 'WP_INTEGRATOR_X_test_last_scan', true);
		$this->assertEquals($original_meta, $meta_after_update);
		
		// Change post status
		wp_update_post([
			'ID' => $post_id,
			'post_status' => 'draft'
		]);
		
		// Verify meta still persists
		$meta_after_status_change = get_post_meta($post_id, 'WP_INTEGRATOR_X_test_last_scan', true);
		$this->assertEquals($original_meta, $meta_after_status_change);
	}

	/**
	 * Test meta removal and cleanup.
	 */
	public function test_meta_cleanup() {
		$post_id = $this->create_test_post();
		
		// Process post to add meta
		$this->maintenance_manager->process_post($post_id);
		$this->assertNotEmpty(get_post_meta($post_id, 'WP_INTEGRATOR_X_test_last_scan', true));
		
		// Delete meta
		delete_post_meta($post_id, 'WP_INTEGRATOR_X_test_last_scan');
		$this->assertEmpty(get_post_meta($post_id, 'WP_INTEGRATOR_X_test_last_scan', true));
		
		// Process again to re-add meta
		$this->maintenance_manager->process_post($post_id);
		$this->assertNotEmpty(get_post_meta($post_id, 'WP_INTEGRATOR_X_test_last_scan', true));
	}

	/**
	 * Test meta values for different post types.
	 */
	public function test_meta_different_post_types() {
		// Create different post types
		$post_id = $this->create_test_post('post');
		$page_id = $this->create_test_post('page');
		
		// Process both
		$this->maintenance_manager->process_post($post_id);
		$this->maintenance_manager->process_post($page_id);
		
		// Verify both have meta
		$post_meta = get_post_meta($post_id, 'WP_INTEGRATOR_X_test_last_scan', true);
		$page_meta = get_post_meta($page_id, 'WP_INTEGRATOR_X_test_last_scan', true);
		
		$this->assertNotEmpty($post_meta);
		$this->assertNotEmpty($page_meta);
		$this->assertIsNumeric($post_meta);
		$this->assertIsNumeric($page_meta);
	}

	/**
	 * Test meta values are unique per processing.
	 */
	public function test_meta_uniqueness() {
		$post_ids = $this->create_test_posts(5);
		
		$timestamps = [];
		
		// Process posts with small delays
		foreach ($post_ids as $post_id) {
			$this->maintenance_manager->process_post($post_id);
			$meta_value = get_post_meta($post_id, 'WP_INTEGRATOR_X_test_last_scan', true);
			$timestamps[] = $meta_value;
			usleep(1000); // 1ms delay
		}
		
		// Verify all timestamps are unique (or very close)
		$unique_timestamps = array_unique($timestamps);
		$this->assertGreaterThanOrEqual(count($timestamps) - 1, count($unique_timestamps));
	}

	/**
	 * Test meta query functionality.
	 */
	public function test_meta_query_functionality() {
		// Create posts and process some
		$post_ids = $this->create_test_posts(5);
		
		// Process first 3 posts
		for ($i = 0; $i < 3; $i++) {
			$this->maintenance_manager->process_post($post_ids[$i]);
		}
		
		// Query posts with meta
		$query = new WP_Query([
			'post_type' => 'post',
			'meta_query' => [
				[
					'key' => 'WP_INTEGRATOR_X_test_last_scan',
					'compare' => 'EXISTS'
				]
			],
			'fields' => 'ids'
		]);
		
		$found_posts = $query->posts;
		$this->assertCount(3, $found_posts);
		
		// Verify the correct posts were found
		foreach ($found_posts as $found_post_id) {
			$this->assertContains($found_post_id, array_slice($post_ids, 0, 3));
		}
	}

	/**
	 * Test meta query with timestamp ranges.
	 */
	public function test_meta_timestamp_range_queries() {
		$post_ids = $this->create_test_posts(3);
		
		// Process posts at different times
		$timestamps = [];
		foreach ($post_ids as $i => $post_id) {
			if ($i > 0) {
				sleep(1); // Ensure different timestamps
			}
			$this->maintenance_manager->process_post($post_id);
			$timestamps[] = get_post_meta($post_id, 'WP_INTEGRATOR_X_test_last_scan', true);
		}
		
		// Query posts processed after the first timestamp
		$query = new WP_Query([
			'post_type' => 'post',
			'meta_query' => [
				[
					'key' => 'WP_INTEGRATOR_X_test_last_scan',
					'value' => $timestamps[0],
					'compare' => '>'
				]
			],
			'fields' => 'ids'
		]);
		
		$this->assertCount(2, $query->posts);
	}

	/**
	 * Test meta value validation and sanitization.
	 */
	public function test_meta_value_validation() {
		$post_id = $this->create_test_post();
		
		// Process post normally
		$this->maintenance_manager->process_post($post_id);
		$meta_value = get_post_meta($post_id, 'WP_INTEGRATOR_X_test_last_scan', true);
		
		// Verify meta value is a valid timestamp
		$this->assertIsNumeric($meta_value);
		$this->assertGreaterThan(0, $meta_value);
		
		// Verify it can be converted to a date
		$date = date('Y-m-d H:i:s', $meta_value);
		$this->assertNotFalse($date);
		
		// Verify timestamp is reasonable (within last hour)
		$this->assertGreaterThan(time() - 3600, $meta_value);
		$this->assertLessThanOrEqual(time(), $meta_value);
	}

	/**
	 * Test bulk meta operations.
	 */
	public function test_bulk_meta_operations() {
		$post_ids = $this->create_test_posts(10);
		
		$start_time = microtime(true);
		
		// Process all posts
		foreach ($post_ids as $post_id) {
			$this->maintenance_manager->process_post($post_id);
		}
		
		$end_time = microtime(true);
		$processing_time = $end_time - $start_time;
		
		// Verify all posts have meta
		foreach ($post_ids as $post_id) {
			$meta_value = get_post_meta($post_id, 'WP_INTEGRATOR_X_test_last_scan', true);
			$this->assertNotEmpty($meta_value);
			$this->assertIsNumeric($meta_value);
		}
		
		// Verify processing was reasonably fast (less than 5 seconds for 10 posts)
		$this->assertLessThan(5.0, $processing_time);
	}

	/**
	 * Test meta data integrity after post deletion.
	 */
	public function test_meta_integrity_after_deletion() {
		$post_id = $this->create_test_post();
		
		// Process post
		$this->maintenance_manager->process_post($post_id);
		$this->assertNotEmpty(get_post_meta($post_id, 'WP_INTEGRATOR_X_test_last_scan', true));
		
		// Delete post
		wp_delete_post($post_id, true);
		
		// Verify meta is also deleted
		$meta_after_deletion = get_post_meta($post_id, 'WP_INTEGRATOR_X_test_last_scan', true);
		$this->assertEmpty($meta_after_deletion);
	}

	/**
	 * Test meta data with post revisions.
	 */
	public function test_meta_with_post_revisions() {
		$post_id = $this->create_test_post();
		
		// Process post
		$this->maintenance_manager->process_post($post_id);
		$original_meta = get_post_meta($post_id, 'WP_INTEGRATOR_X_test_last_scan', true);
		
		// Create a revision by updating the post
		wp_update_post([
			'ID' => $post_id,
			'post_content' => 'Updated content to create revision'
		]);
		
		// Verify original post still has meta
		$meta_after_revision = get_post_meta($post_id, 'WP_INTEGRATOR_X_test_last_scan', true);
		$this->assertEquals($original_meta, $meta_after_revision);
		
		// Verify revisions don't have the meta
		$revisions = wp_get_post_revisions($post_id);
		foreach ($revisions as $revision) {
			$revision_meta = get_post_meta($revision->ID, 'WP_INTEGRATOR_X_test_last_scan', true);
			$this->assertEmpty($revision_meta);
		}
	}

	/**
	 * Test meta statistics and reporting.
	 */
	public function test_meta_statistics() {
		// Create posts and process some
		$post_ids = $this->create_test_posts(10);
		
		// Process 6 out of 10 posts
		for ($i = 0; $i < 6; $i++) {
			$this->maintenance_manager->process_post($post_ids[$i]);
		}
		
		// Get statistics
		$stats = $this->maintenance_manager->get_scan_statistics(['post']);
		
		$this->assertArrayHasKey('post', $stats);
		$this->assertEquals(10, $stats['post']['total']);
		$this->assertEquals(6, $stats['post']['scanned']);
		$this->assertEquals(4, $stats['post']['pending']);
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
			'post_content' => 'Test content for meta verification testing.',
			'post_status' => 'publish',
			'post_type' => $post_type,
		]);

		$this->test_post_ids[] = $post_id;

		return $post_id;
	}
}