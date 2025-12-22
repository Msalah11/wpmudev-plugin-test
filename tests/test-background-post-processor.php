<?php
/**
 * Class BackgroundPostProcessorTest
 *
 * @package WP_INTEGRATOR_X_Plugin_Test
 */

/**
 * Background Post Processor test case.
 */
class BackgroundPostProcessorTest extends WP_UnitTestCase {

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
	private $test_post_ids = array();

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
		
		// Clear any existing scan progress and logs
		$this->maintenance_manager->clear_scan_progress();
		$this->logger->clear_logs();
	}

	/**
	 * Clean up after tests.
	 */
	public function tearDown(): void {
		// Clean up test posts
		foreach ( $this->test_post_ids as $post_id ) {
			wp_delete_post( $post_id, true );
		}
		
		// Clear scan progress and logs
		$this->maintenance_manager->clear_scan_progress();
		$this->logger->clear_logs();
		
		// Clear any scheduled events
		wp_clear_scheduled_hook( 'WP_INTEGRATOR_X_process_posts_batch' );
		
		parent::tearDown();
	}

	/**
	 * Test background processor initialization.
	 */
	public function test_background_processor_init() {
		// Verify hooks are registered
		$this->assertTrue( has_action( 'WP_INTEGRATOR_X_process_posts_batch' ) );
		$this->assertTrue( has_action( 'wp_ajax_WP_INTEGRATOR_X_process_posts_batch' ) );
		$this->assertTrue( has_action( 'wp_ajax_nopriv_WP_INTEGRATOR_X_process_posts_batch' ) );
		$this->assertTrue( has_action( 'WP_INTEGRATOR_X_memory_cleanup' ) );
	}

	/**
	 * Test starting background processing.
	 */
	public function test_start_processing() {
		// Create test posts
		$post_ids = $this->create_test_posts( 5 );
		
		// Initialize scan progress
		$this->maintenance_manager->scan_posts( array( 'post' ), 2 );
		
		// Start processing
		$this->background_processor->start_processing( array( 'post' ), 2 );
		
		// Verify event was scheduled
		$scheduled = wp_next_scheduled( 'WP_INTEGRATOR_X_process_posts_batch' );
		$this->assertNotFalse( $scheduled );
	}

	/**
	 * Test batch processing functionality.
	 */
	public function test_process_batch() {
		// Create test posts
		$post_ids = $this->create_test_posts( 5 );
		
		// Initialize scan progress
		$this->maintenance_manager->scan_posts( array( 'post' ), 2 );
		
		// Process first batch
		$this->background_processor->process_batch( array( 'post' ), 2, 0 );
		
		// Check progress was updated
		$progress = $this->maintenance_manager->get_scan_progress();
		$this->assertIsArray( $progress );
		$this->assertGreaterThan( 0, $progress['processed_posts'] );
		$this->assertGreaterThan( 0, $progress['current_batch'] );
		
		// Verify posts were processed (meta added)
		$processed_posts = $this->maintenance_manager->get_posts_to_process( array( 'post' ), 0, 2 );
		foreach ( $processed_posts as $post_id ) {
			$meta_value = get_post_meta( $post_id, 'WP_INTEGRATOR_X_test_last_scan', true );
			$this->assertNotEmpty( $meta_value );
		}
	}

	/**
	 * Test batch processing with no posts.
	 */
	public function test_process_batch_no_posts() {
		// Initialize scan progress with no posts
		$progress = array(
			'total_posts'     => 0,
			'processed_posts' => 0,
			'current_batch'   => 0,
			'start_time'      => time(),
			'is_complete'     => false,
			'errors'          => array(),
		);
		$this->maintenance_manager->update_scan_progress( $progress );
		
		// Process batch
		$this->background_processor->process_batch( array( 'post' ), 2, 0 );
		
		// Check processing was completed
		$updated_progress = $this->maintenance_manager->get_scan_progress();
		$this->assertTrue( $updated_progress['is_complete'] );
	}

	/**
	 * Test batch processing with no scan progress.
	 */
	public function test_process_batch_no_progress() {
		// Ensure no progress exists
		$this->maintenance_manager->clear_scan_progress();
		
		// Process batch should exit gracefully
		$this->background_processor->process_batch( array( 'post' ), 2, 0 );
		
		// No assertions needed - just verify no errors occur
		$this->assertTrue( true );
	}

	/**
	 * Test error handling in batch processing.
	 */
	public function test_process_batch_error_handling() {
		// Create test posts
		$this->create_test_posts( 3 );
		
		// Initialize scan progress
		$this->maintenance_manager->scan_posts( array( 'post' ), 2 );
		
		// Mock an error by using invalid post type
		$this->background_processor->process_batch( array( 'invalid_type' ), 2, 0 );
		
		// Check that processing completed due to no posts found
		$progress = $this->maintenance_manager->get_scan_progress();
		$this->assertTrue( $progress['is_complete'] );
	}

	/**
	 * Test retry mechanism.
	 */
	public function test_retry_processing() {
		// Create test posts
		$this->create_test_posts( 3 );
		
		// Initialize scan progress
		$this->maintenance_manager->scan_posts( array( 'post' ), 2 );
		
		// Simulate partial processing
		$progress = $this->maintenance_manager->get_scan_progress();
		$progress['processed_posts'] = 1;
		$progress['is_complete'] = true;
		$progress['completion_status'] = 'failed';
		$this->maintenance_manager->update_scan_progress( $progress );
		
		// Retry processing
		$result = $this->background_processor->retry_processing( array( 'post' ), 2 );
		$this->assertTrue( $result );
		
		// Check progress was reset
		$updated_progress = $this->maintenance_manager->get_scan_progress();
		$this->assertFalse( $updated_progress['is_complete'] );
		$this->assertEquals( 0, $updated_progress['retry_count'] );
	}

	/**
	 * Test retry processing with no progress.
	 */
	public function test_retry_processing_no_progress() {
		// Clear any existing progress
		$this->maintenance_manager->clear_scan_progress();
		
		// Try to retry
		$result = $this->background_processor->retry_processing( array( 'post' ), 2 );
		$this->assertFalse( $result );
	}

	/**
	 * Test processing status retrieval.
	 */
	public function test_get_processing_status() {
		// Initially no processing
		$status = $this->background_processor->get_processing_status();
		$this->assertIsArray( $status );
		$this->assertFalse( $status['is_processing'] );
		
		// Start processing
		$this->create_test_posts( 3 );
		$this->maintenance_manager->scan_posts( array( 'post' ), 2 );
		
		// Check status shows processing
		$status = $this->background_processor->get_processing_status();
		$this->assertIsArray( $status );
		$this->assertArrayHasKey( 'is_processing', $status );
		$this->assertArrayHasKey( 'progress', $status );
	}

	/**
	 * Test stopping processing.
	 */
	public function test_stop_processing() {
		// Create test posts and start processing
		$this->create_test_posts( 3 );
		$this->maintenance_manager->scan_posts( array( 'post' ), 2 );
		
		// Stop processing
		$result = $this->background_processor->stop_processing();
		$this->assertTrue( $result );
		
		// Check processing was stopped
		$progress = $this->maintenance_manager->get_scan_progress();
		$this->assertTrue( $progress['is_complete'] );
		$this->assertContains( 'Processing stopped by user.', $progress['errors'] );
	}

	/**
	 * Test stopping processing with no active processing.
	 */
	public function test_stop_processing_no_active() {
		// Try to stop with no active processing
		$result = $this->background_processor->stop_processing();
		$this->assertFalse( $result );
	}

	/**
	 * Test memory management functionality.
	 */
	public function test_memory_management() {
		// Test memory cleanup
		$this->background_processor->perform_memory_cleanup();
		
		// No specific assertions - just verify no errors occur
		$this->assertTrue( true );
	}

	/**
	 * Test processing statistics.
	 */
	public function test_get_processing_statistics() {
		// Test with no processing
		$stats = $this->background_processor->get_processing_statistics();
		$this->assertIsArray( $stats );
		$this->assertFalse( $stats['is_processing'] );
		
		// Start processing
		$this->create_test_posts( 5 );
		$this->maintenance_manager->scan_posts( array( 'post' ), 2 );
		
		// Get statistics
		$stats = $this->background_processor->get_processing_statistics();
		$this->assertIsArray( $stats );
		$this->assertArrayHasKey( 'is_processing', $stats );
		$this->assertArrayHasKey( 'progress', $stats );
		$this->assertArrayHasKey( 'elapsed_time', $stats );
		$this->assertArrayHasKey( 'posts_per_second', $stats );
		$this->assertArrayHasKey( 'memory_usage', $stats );
		
		// Check memory usage structure
		$this->assertArrayHasKey( 'current', $stats['memory_usage'] );
		$this->assertArrayHasKey( 'peak', $stats['memory_usage'] );
		$this->assertArrayHasKey( 'limit', $stats['memory_usage'] );
	}

	/**
	 * Test force stop processing.
	 */
	public function test_force_stop_processing() {
		// Create test posts and start processing
		$this->create_test_posts( 3 );
		$this->maintenance_manager->scan_posts( array( 'post' ), 2 );
		
		// Force stop processing
		$result = $this->background_processor->force_stop_processing();
		$this->assertTrue( $result );
		
		// Check processing was stopped
		$progress = $this->maintenance_manager->get_scan_progress();
		$this->assertTrue( $progress['is_complete'] );
		$this->assertEquals( 'stopped', $progress['completion_status'] );
		$this->assertContains( 'Processing forcefully stopped by user.', $progress['errors'] );
	}

	/**
	 * Test force stop with no active processing.
	 */
	public function test_force_stop_no_active() {
		// Try to force stop with no active processing
		$result = $this->background_processor->force_stop_processing();
		$this->assertFalse( $result );
	}

	/**
	 * Test AJAX batch processing handler.
	 */
	public function test_handle_ajax_batch() {
		// Create test posts
		$this->create_test_posts( 3 );
		$this->maintenance_manager->scan_posts( array( 'post' ), 2 );
		
		// Set up AJAX request data
		$_POST['nonce'] = wp_create_nonce( 'WP_INTEGRATOR_X_background_processing' );
		$_POST['post_types'] = array( 'post' );
		$_POST['batch_size'] = 2;
		$_POST['offset'] = 0;
		
		// Capture output
		ob_start();
		
		try {
			$this->background_processor->handle_ajax_batch();
		} catch ( WPDieException $e ) {
			// Expected for wp_send_json_success
		}
		
		$output = ob_get_clean();
		
		// Verify processing occurred
		$progress = $this->maintenance_manager->get_scan_progress();
		$this->assertGreaterThan( 0, $progress['processed_posts'] );
	}

	/**
	 * Test AJAX batch processing with invalid nonce.
	 */
	public function test_handle_ajax_batch_invalid_nonce() {
		// Set up invalid AJAX request
		$_POST['nonce'] = 'invalid_nonce';
		$_POST['post_types'] = array( 'post' );
		$_POST['batch_size'] = 2;
		$_POST['offset'] = 0;
		
		// Expect wp_die to be called
		$this->expectException( WPDieException::class );
		
		$this->background_processor->handle_ajax_batch();
	}

	/**
	 * Test batch processing with different batch sizes.
	 */
	public function test_different_batch_sizes() {
		// Create test posts
		$post_ids = $this->create_test_posts( 10 );
		
		// Test with batch size 1
		$this->maintenance_manager->scan_posts( array( 'post' ), 1 );
		$this->background_processor->process_batch( array( 'post' ), 1, 0 );
		
		$progress = $this->maintenance_manager->get_scan_progress();
		$this->assertEquals( 1, $progress['processed_posts'] );
		
		// Clear and test with larger batch size
		$this->maintenance_manager->clear_scan_progress();
		$this->maintenance_manager->scan_posts( array( 'post' ), 5 );
		$this->background_processor->process_batch( array( 'post' ), 5, 0 );
		
		$progress = $this->maintenance_manager->get_scan_progress();
		$this->assertEquals( 5, $progress['processed_posts'] );
	}

	/**
	 * Test batch processing with multiple post types.
	 */
	public function test_multiple_post_types() {
		// Create posts and pages
		$post_ids = $this->create_test_posts( 3, 'post' );
		$page_ids = $this->create_test_posts( 2, 'page' );
		
		// Process both types
		$this->maintenance_manager->scan_posts( array( 'post', 'page' ), 10 );
		$this->background_processor->process_batch( array( 'post', 'page' ), 10, 0 );
		
		// Check all posts were processed
		$progress = $this->maintenance_manager->get_scan_progress();
		$this->assertEquals( 5, $progress['processed_posts'] );
		
		// Verify meta was added to all posts
		foreach ( array_merge( $post_ids, $page_ids ) as $post_id ) {
			$meta_value = get_post_meta( $post_id, 'WP_INTEGRATOR_X_test_last_scan', true );
			$this->assertNotEmpty( $meta_value );
		}
	}

	/**
	 * Test error logging during batch processing.
	 */
	public function test_error_logging() {
		// Clear existing logs
		$this->logger->clear_logs();
		
		// Create test posts
		$this->create_test_posts( 3 );
		$this->maintenance_manager->scan_posts( array( 'post' ), 2 );
		
		// Process batch (should generate info logs)
		$this->background_processor->process_batch( array( 'post' ), 2, 0 );
		
		// Check logs were created
		$logs = $this->logger->get_logs();
		$this->assertNotEmpty( $logs );
		
		// Verify log structure
		$this->assertArrayHasKey( 'timestamp', $logs[0] );
		$this->assertArrayHasKey( 'level', $logs[0] );
		$this->assertArrayHasKey( 'message', $logs[0] );
		$this->assertArrayHasKey( 'memory', $logs[0] );
	}

	/**
	 * Helper method to create test posts.
	 *
	 * @param int    $count Number of posts to create.
	 * @param string $post_type Post type to create.
	 * @return array Array of created post IDs.
	 */
	private function create_test_posts( $count = 1, $post_type = 'post' ) {
		$post_ids = array();
		
		for ( $i = 0; $i < $count; $i++ ) {
			$post_id = $this->create_test_post( $post_type );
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
	private function create_test_post( $post_type = 'post' ) {
		$post_id = wp_insert_post( array(
			'post_title'   => 'Test Post ' . uniqid(),
			'post_content' => 'Test content for background processing testing.',
			'post_status'  => 'publish',
			'post_type'    => $post_type,
		) );
		
		$this->test_post_ids[] = $post_id;
		
		return $post_id;
	}
}