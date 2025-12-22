<?php
/**
 * Class PostsMaintenanceTest
 *
 * @package WP_INTEGRATOR_X_Plugin_Test
 */

/**
 * Posts Maintenance test case.
 */
class PostsMaintenanceTest extends WP_UnitTestCase
{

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
	 * Test post IDs created during tests.
	 *
	 * @var array
	 */
	private $test_post_ids = array();

	/**
	 * Set up test environment.
	 */
	public function setUp(): void
	{
		parent::setUp();

		$this->maintenance_manager = \WP_Integrator_X\Services\Posts_Maintenance_Manager::instance();
		$this->background_processor = \WP_Integrator_X\Services\Background_Post_Processor::instance();

		// Initialize services
		$this->maintenance_manager->init();
		$this->background_processor->init();

		// Clear any existing scan progress
		$this->maintenance_manager->clear_scan_progress();
	}

	/**
	 * Clean up after tests.
	 */
	public function tearDown(): void
	{
		// Clean up test posts
		foreach ($this->test_post_ids as $post_id) {
			wp_delete_post($post_id, true);
		}

		// Clear scan progress
		$this->maintenance_manager->clear_scan_progress();

		parent::tearDown();
	}

	/**
	 * Test scanning posts functionality.
	 */
	public function test_scan_posts()
	{
		// Create test posts
		$post_ids = $this->create_test_posts(5);

		// Run scan
		$result = $this->maintenance_manager->scan_posts(array('post'), 10);

		// Verify scan started successfully
		$this->assertIsArray($result);
		$this->assertArrayHasKey('message', $result);
		$this->assertArrayHasKey('total_posts', $result);
		$this->assertEquals(5, $result['total_posts']);
	}

	/**
	 * Test scanning with no posts.
	 */
	public function test_scan_posts_empty()
	{
		// Run scan on non-existent post type
		$result = $this->maintenance_manager->scan_posts(array('nonexistent'), 10);

		// Should return empty result
		$this->assertIsArray($result);
		$this->assertEquals(0, $result['total_posts']);
		$this->assertTrue($result['is_complete']);
	}

	/**
	 * Test scanning with invalid post types.
	 */
	public function test_scan_posts_invalid_post_types()
	{
		$this->expectException(Exception::class);
		$this->expectExceptionMessage('No valid post types specified.');

		$this->maintenance_manager->scan_posts(array('invalid_type'), 10);
	}

	/**
	 * Test processing individual posts.
	 */
	public function test_process_post()
	{
		// Create a test post
		$post_id = $this->create_test_post();

		// Process the post
		$result = $this->maintenance_manager->process_post($post_id);

		// Verify processing was successful
		$this->assertTrue($result);

		// Verify meta was added
		$meta_value = get_post_meta($post_id, 'WP_INTEGRATOR_X_test_last_scan', true);
		$this->assertNotEmpty($meta_value);
		$this->assertIsNumeric($meta_value);

		// Verify timestamp is recent (within last minute)
		$this->assertGreaterThan(time() - 60, $meta_value);
	}

	/**
	 * Test processing non-existent post.
	 */
	public function test_process_nonexistent_post()
	{
		// Try to process non-existent post
		$result = $this->maintenance_manager->process_post(999999);

		// Should return false
		$this->assertFalse($result);
	}

	/**
	 * Test getting posts to process.
	 */
	public function test_get_posts_to_process()
	{
		// Create test posts
		$post_ids = $this->create_test_posts(10);

		// Get first batch
		$batch1 = $this->maintenance_manager->get_posts_to_process(array('post'), 0, 5);
		$this->assertCount(5, $batch1);

		// Get second batch
		$batch2 = $this->maintenance_manager->get_posts_to_process(array('post'), 5, 5);
		$this->assertCount(5, $batch2);

		// Verify no overlap
		$this->assertEmpty(array_intersect($batch1, $batch2));
	}

	/**
	 * Test scan progress tracking.
	 */
	public function test_scan_progress_tracking()
	{
		// Initially no progress
		$progress = $this->maintenance_manager->get_scan_progress();
		$this->assertNull($progress);

		// Create test posts and start scan
		$this->create_test_posts(3);
		$this->maintenance_manager->scan_posts(array('post'), 10);

		// Check progress was created
		$progress = $this->maintenance_manager->get_scan_progress();
		$this->assertIsArray($progress);
		$this->assertArrayHasKey('total_posts', $progress);
		$this->assertArrayHasKey('processed_posts', $progress);
		$this->assertArrayHasKey('is_complete', $progress);
		$this->assertEquals(3, $progress['total_posts']);
		$this->assertEquals(0, $progress['processed_posts']);
		$this->assertFalse($progress['is_complete']);
	}

	/**
	 * Test scan progress update.
	 */
	public function test_update_scan_progress()
	{
		$progress_data = array(
			'total_posts' => 100,
			'processed_posts' => 50,
			'current_batch' => 5,
			'start_time' => time() - 300, // 5 minutes ago
			'is_complete' => false,
			'errors' => array(),
		);

		$this->maintenance_manager->update_scan_progress($progress_data);

		$stored_progress = $this->maintenance_manager->get_scan_progress();
		$this->assertIsArray($stored_progress);
		$this->assertEquals(100, $stored_progress['total_posts']);
		$this->assertEquals(50, $stored_progress['processed_posts']);
		$this->assertEquals(50, $stored_progress['percentage']);
		$this->assertArrayHasKey('estimated_completion', $stored_progress);
	}

	/**
	 * Test scan statistics.
	 */
	public function test_get_scan_statistics()
	{
		// Create test posts
		$post_ids = $this->create_test_posts(5);

		// Process some posts manually
		$this->maintenance_manager->process_post($post_ids[0]);
		$this->maintenance_manager->process_post($post_ids[1]);

		// Get statistics
		$stats = $this->maintenance_manager->get_scan_statistics(array('post'));

		$this->assertIsArray($stats);
		$this->assertArrayHasKey('post', $stats);
		$this->assertEquals(5, $stats['post']['total']);
		$this->assertEquals(2, $stats['post']['scanned']);
		$this->assertEquals(3, $stats['post']['pending']);
	}

	/**
	 * Test background processor status.
	 */
	public function test_background_processor_status()
	{
		// Initially no processing
		$status = $this->background_processor->get_processing_status();
		$this->assertIsArray($status);
		$this->assertFalse($status['is_processing']);

		// Start processing
		$this->create_test_posts(3);
		$this->maintenance_manager->scan_posts(array('post'), 10);

		// Check status shows processing
		$status = $this->background_processor->get_processing_status();
		$this->assertIsArray($status);
		$this->assertArrayHasKey('is_processing', $status);
		$this->assertArrayHasKey('progress', $status);
	}

	/**
	 * Test batch processing.
	 */
	public function test_process_batch()
	{
		// Create test posts
		$post_ids = $this->create_test_posts(5);

		// Start scan to initialize progress
		$this->maintenance_manager->scan_posts(array('post'), 2);

		// Process first batch
		$this->background_processor->process_batch(array('post'), 2, 0);

		// Check that posts were processed
		$progress = $this->maintenance_manager->get_scan_progress();
		$this->assertGreaterThan(0, $progress['processed_posts']);

		// Verify meta was added to processed posts
		$processed_posts = $this->maintenance_manager->get_posts_to_process(array('post'), 0, 2);
		foreach ($processed_posts as $post_id) {
			$meta_value = get_post_meta($post_id, 'WP_INTEGRATOR_X_test_last_scan', true);
			$this->assertNotEmpty($meta_value);
		}
	}

	/**
	 * Test different post types.
	 */
	public function test_scan_different_post_types()
	{
		// Create posts and pages
		$post_id = $this->create_test_post('post');
		$page_id = $this->create_test_post('page');

		// Scan only posts
		$result = $this->maintenance_manager->scan_posts(array('post'), 10);
		$this->assertEquals(1, $result['total_posts']);

		// Scan only pages
		$result = $this->maintenance_manager->scan_posts(array('page'), 10);
		$this->assertEquals(1, $result['total_posts']);

		// Scan both
		$result = $this->maintenance_manager->scan_posts(array('post', 'page'), 10);
		$this->assertEquals(2, $result['total_posts']);
	}

	/**
	 * Test edge cases with batch processing.
	 */
	public function test_batch_processing_edge_cases()
	{
		// Test with batch size larger than total posts
		$post_ids = $this->create_test_posts(3);
		$result = $this->maintenance_manager->scan_posts(array('post'), 10);
		$this->assertEquals(3, $result['total_posts']);

		// Test with batch size of 1
		$this->maintenance_manager->clear_scan_progress();
		$result = $this->maintenance_manager->scan_posts(array('post'), 1);
		$this->assertEquals(3, $result['total_posts']);
		$this->assertEquals(1, $result['batch_size']);
	}

	/**
	 * Test error handling in post processing.
	 */
	public function test_error_handling()
	{
		// Test processing with invalid post ID
		$result = $this->maintenance_manager->process_post(-1);
		$this->assertFalse($result);

		// Test processing with null post ID
		$result = $this->maintenance_manager->process_post(null);
		$this->assertFalse($result);
	}

	/**
	 * Test background processor memory management.
	 */
	public function test_background_processor_memory_management()
	{
		// Test memory cleanup
		$this->background_processor->perform_memory_cleanup();

		// No specific assertions - just verify no errors occur
		$this->assertTrue(true);
	}

	/**
	 * Test background processor statistics.
	 */
	public function test_background_processor_statistics()
	{
		// Test with no processing
		$stats = $this->background_processor->get_processing_statistics();
		$this->assertIsArray($stats);
		$this->assertFalse($stats['is_processing']);

		// Start processing
		$this->create_test_posts(5);
		$this->maintenance_manager->scan_posts(array('post'), 2);

		// Get statistics
		$stats = $this->background_processor->get_processing_statistics();
		$this->assertIsArray($stats);
		$this->assertArrayHasKey('is_processing', $stats);
		$this->assertArrayHasKey('progress', $stats);
		$this->assertArrayHasKey('elapsed_time', $stats);
		$this->assertArrayHasKey('posts_per_second', $stats);
		$this->assertArrayHasKey('memory_usage', $stats);
	}

	/**
	 * Test background processor retry functionality.
	 */
	public function test_background_processor_retry()
	{
		// Create test posts
		$this->create_test_posts(3);

		// Initialize scan progress
		$this->maintenance_manager->scan_posts(array('post'), 2);

		// Simulate partial processing
		$progress = $this->maintenance_manager->get_scan_progress();
		$progress['processed_posts'] = 1;
		$progress['is_complete'] = true;
		$progress['completion_status'] = 'failed';
		$this->maintenance_manager->update_scan_progress($progress);

		// Retry processing
		$result = $this->background_processor->retry_processing(array('post'), 2);
		$this->assertTrue($result);

		// Check progress was reset
		$updated_progress = $this->maintenance_manager->get_scan_progress();
		$this->assertFalse($updated_progress['is_complete']);
		$this->assertEquals(0, $updated_progress['retry_count']);
	}

	/**
	 * Test background processor force stop.
	 */
	public function test_background_processor_force_stop()
	{
		// Create test posts and start processing
		$this->create_test_posts(3);
		$this->maintenance_manager->scan_posts(array('post'), 2);

		// Force stop processing
		$result = $this->background_processor->force_stop_processing();
		$this->assertTrue($result);

		// Check processing was stopped
		$progress = $this->maintenance_manager->get_scan_progress();
		$this->assertTrue($progress['is_complete']);
		$this->assertEquals('stopped', $progress['completion_status']);
		$this->assertContains('Processing forcefully stopped by user.', $progress['errors']);
	}

	/**
	 * Helper method to create test posts.
	 *
	 * @param int    $count Number of posts to create.
	 * @param string $post_type Post type to create.
	 * @return array Array of created post IDs.
	 */
	private function create_test_posts($count = 1, $post_type = 'post')
	{
		$post_ids = array();

		for ($i = 0; $i < $count; $i++) {
			$post_id = $this->create_test_post($post_type);
			$post_ids[] = $post_id;
		}

		return $post_ids;
	}

	/**
	 * Helper method to create a single test post.
	 *
	 * @param string $post_type Post type to create.
	 * @return int Created post ID.
	 */
	private function create_test_post($post_type = 'post')
	{
		$post_id = wp_insert_post(array(
			'post_title' => 'Test Post ' . uniqid(),
			'post_content' => 'Test content for maintenance testing.',
			'post_status' => 'publish',
			'post_type' => $post_type,
		));

		$this->test_post_ids[] = $post_id;

		return $post_id;
	}
}