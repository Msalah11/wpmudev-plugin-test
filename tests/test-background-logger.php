<?php
/**
 * Class BackgroundLoggerTest
 *
 * @package WP_INTEGRATOR_X_Plugin_Test
 */

/**
 * Background Logger test case.
 */
class BackgroundLoggerTest extends WP_UnitTestCase {

	/**
	 * Background Logger instance.
	 *
	 * @var \WP_Integrator_X\Services\Background_Logger
	 */
	private $logger;

	/**
	 * Set up test environment.
	 */
	public function setUp(): void {
		parent::setUp();
		
		$this->logger = \WP_Integrator_X\Services\Background_Logger::instance();
		$this->logger->init();
		
		// Clear existing logs
		$this->logger->clear_logs();
	}

	/**
	 * Clean up after tests.
	 */
	public function tearDown(): void {
		// Clear logs
		$this->logger->clear_logs();
		
		// Clear scheduled events
		wp_clear_scheduled_hook( 'WP_INTEGRATOR_X_cleanup_background_logs' );
		
		parent::tearDown();
	}

	/**
	 * Test logger initialization.
	 */
	public function test_logger_init() {
		// Verify cleanup event is scheduled
		$scheduled = wp_next_scheduled( 'WP_INTEGRATOR_X_cleanup_background_logs' );
		$this->assertNotFalse( $scheduled );
		
		// Verify action is registered
		$this->assertTrue( has_action( 'WP_INTEGRATOR_X_cleanup_background_logs' ) );
	}

	/**
	 * Test basic logging functionality.
	 */
	public function test_basic_logging() {
		// Log different levels
		$this->logger->debug( 'Debug message' );
		$this->logger->info( 'Info message' );
		$this->logger->warning( 'Warning message' );
		$this->logger->error( 'Error message' );
		
		// Get logs
		$logs = $this->logger->get_logs();
		$this->assertCount( 4, $logs );
		
		// Verify log structure
		$log = $logs[0];
		$this->assertArrayHasKey( 'timestamp', $log );
		$this->assertArrayHasKey( 'level', $log );
		$this->assertArrayHasKey( 'message', $log );
		$this->assertArrayHasKey( 'context', $log );
		$this->assertArrayHasKey( 'memory', $log );
		$this->assertArrayHasKey( 'peak_memory', $log );
	}

	/**
	 * Test logging with context.
	 */
	public function test_logging_with_context() {
		$context = array(
			'post_id' => 123,
			'batch_size' => 50,
			'user_id' => 1,
		);
		
		$this->logger->info( 'Processing batch', $context );
		
		$logs = $this->logger->get_logs();
		$this->assertCount( 1, $logs );
		$this->assertEquals( $context, $logs[0]['context'] );
	}

	/**
	 * Test log level filtering.
	 */
	public function test_log_level_filtering() {
		// Log different levels
		$this->logger->debug( 'Debug message' );
		$this->logger->info( 'Info message' );
		$this->logger->warning( 'Warning message' );
		$this->logger->error( 'Error message' );
		
		// Get only error logs
		$error_logs = $this->logger->get_logs( 'error' );
		$this->assertCount( 1, $error_logs );
		$this->assertEquals( 'error', $error_logs[0]['level'] );
		$this->assertEquals( 'Error message', $error_logs[0]['message'] );
		
		// Get only warning logs
		$warning_logs = $this->logger->get_logs( 'warning' );
		$this->assertCount( 1, $warning_logs );
		$this->assertEquals( 'warning', $warning_logs[0]['level'] );
	}

	/**
	 * Test log pagination.
	 */
	public function test_log_pagination() {
		// Create multiple log entries
		for ( $i = 1; $i <= 10; $i++ ) {
			$this->logger->info( "Message {$i}" );
		}
		
		// Get first 5 logs
		$logs_page1 = $this->logger->get_logs( null, 5, 0 );
		$this->assertCount( 5, $logs_page1 );
		
		// Get next 5 logs
		$logs_page2 = $this->logger->get_logs( null, 5, 5 );
		$this->assertCount( 5, $logs_page2 );
		
		// Verify no overlap
		$messages_page1 = array_column( $logs_page1, 'message' );
		$messages_page2 = array_column( $logs_page2, 'message' );
		$this->assertEmpty( array_intersect( $messages_page1, $messages_page2 ) );
	}

	/**
	 * Test log statistics.
	 */
	public function test_log_statistics() {
		// Create logs of different levels
		$this->logger->debug( 'Debug 1' );
		$this->logger->debug( 'Debug 2' );
		$this->logger->info( 'Info 1' );
		$this->logger->warning( 'Warning 1' );
		$this->logger->error( 'Error 1' );
		$this->logger->error( 'Error 2' );
		
		$stats = $this->logger->get_log_statistics();
		
		$this->assertIsArray( $stats );
		$this->assertEquals( 6, $stats['total'] );
		$this->assertEquals( 2, $stats['by_level']['debug'] );
		$this->assertEquals( 1, $stats['by_level']['info'] );
		$this->assertEquals( 1, $stats['by_level']['warning'] );
		$this->assertEquals( 2, $stats['by_level']['error'] );
		$this->assertEquals( 2, $stats['recent_errors'] ); // All errors are recent
		$this->assertNotNull( $stats['oldest_entry'] );
		$this->assertNotNull( $stats['newest_entry'] );
	}

	/**
	 * Test clearing logs.
	 */
	public function test_clear_logs() {
		// Create some logs
		$this->logger->info( 'Test message 1' );
		$this->logger->info( 'Test message 2' );
		
		// Verify logs exist
		$logs = $this->logger->get_logs();
		$this->assertCount( 2, $logs );
		
		// Clear logs
		$result = $this->logger->clear_logs();
		$this->assertTrue( $result );
		
		// Verify logs are cleared
		$logs = $this->logger->get_logs();
		$this->assertEmpty( $logs );
	}

	/**
	 * Test log cleanup functionality.
	 */
	public function test_log_cleanup() {
		// Create old log entries by directly manipulating the option
		$old_logs = array();
		$thirty_one_days_ago = time() - ( 31 * DAY_IN_SECONDS );
		
		for ( $i = 1; $i <= 5; $i++ ) {
			$old_logs[] = array(
				'timestamp' => $thirty_one_days_ago,
				'level' => 'info',
				'message' => "Old message {$i}",
				'context' => array(),
				'memory' => memory_get_usage(),
				'peak_memory' => memory_get_peak_usage(),
			);
		}
		
		// Add recent logs
		$this->logger->info( 'Recent message 1' );
		$this->logger->info( 'Recent message 2' );
		
		// Manually add old logs to the option
		$current_logs = get_option( 'WP_INTEGRATOR_X_background_processing_logs', array() );
		$all_logs = array_merge( $old_logs, $current_logs );
		update_option( 'WP_INTEGRATOR_X_background_processing_logs', $all_logs );
		
		// Verify we have 7 logs total
		$logs_before = $this->logger->get_logs( null, 100 );
		$this->assertCount( 7, $logs_before );
		
		// Run cleanup
		$this->logger->cleanup_old_logs();
		
		// Verify old logs were removed
		$logs_after = $this->logger->get_logs( null, 100 );
		$this->assertCount( 2, $logs_after );
		
		// Verify remaining logs are recent
		foreach ( $logs_after as $log ) {
			$this->assertGreaterThan( $thirty_one_days_ago, $log['timestamp'] );
		}
	}

	/**
	 * Test log export functionality.
	 */
	public function test_log_export() {
		// Create test logs
		$this->logger->info( 'Export test message 1' );
		$this->logger->warning( 'Export test warning' );
		$this->logger->error( 'Export test error' );
		
		// Export all logs
		$export_file = $this->logger->export_logs();
		$this->assertNotFalse( $export_file );
		$this->assertFileExists( $export_file );
		
		// Verify file content
		$content = file_get_contents( $export_file );
		$this->assertStringContains( 'WP_INTEGRATOR_X Background Processing Logs Export', $content );
		$this->assertStringContains( 'Export test message 1', $content );
		$this->assertStringContains( 'Export test warning', $content );
		$this->assertStringContains( 'Export test error', $content );
		
		// Clean up
		unlink( $export_file );
	}

	/**
	 * Test log export with level filtering.
	 */
	public function test_log_export_with_level_filter() {
		// Create test logs
		$this->logger->info( 'Info message' );
		$this->logger->warning( 'Warning message' );
		$this->logger->error( 'Error message' );
		
		// Export only error logs
		$export_file = $this->logger->export_logs( 'error' );
		$this->assertNotFalse( $export_file );
		
		// Verify file content contains only error logs
		$content = file_get_contents( $export_file );
		$this->assertStringContains( 'Error message', $content );
		$this->assertStringNotContains( 'Info message', $content );
		$this->assertStringNotContains( 'Warning message', $content );
		
		// Clean up
		unlink( $export_file );
	}

	/**
	 * Test log export with no logs.
	 */
	public function test_log_export_no_logs() {
		// Ensure no logs exist
		$this->logger->clear_logs();
		
		// Try to export
		$export_file = $this->logger->export_logs();
		$this->assertFalse( $export_file );
	}

	/**
	 * Test maximum log entries limit.
	 */
	public function test_max_log_entries_limit() {
		// Create more logs than the maximum
		$max_entries = 1000; // From Background_Logger::MAX_LOG_ENTRIES
		
		for ( $i = 1; $i <= $max_entries + 100; $i++ ) {
			$this->logger->info( "Message {$i}" );
		}
		
		// Verify only max entries are kept
		$logs = $this->logger->get_logs( null, $max_entries + 200 );
		$this->assertLessThanOrEqual( $max_entries, count( $logs ) );
	}

	/**
	 * Test log ordering (newest first).
	 */
	public function test_log_ordering() {
		// Create logs with slight delays
		$this->logger->info( 'First message' );
		sleep( 1 );
		$this->logger->info( 'Second message' );
		sleep( 1 );
		$this->logger->info( 'Third message' );
		
		$logs = $this->logger->get_logs();
		
		// Verify newest is first
		$this->assertEquals( 'Third message', $logs[0]['message'] );
		$this->assertEquals( 'Second message', $logs[1]['message'] );
		$this->assertEquals( 'First message', $logs[2]['message'] );
		
		// Verify timestamps are in descending order
		$this->assertGreaterThanOrEqual( $logs[1]['timestamp'], $logs[0]['timestamp'] );
		$this->assertGreaterThanOrEqual( $logs[2]['timestamp'], $logs[1]['timestamp'] );
	}

	/**
	 * Test convenience logging methods.
	 */
	public function test_convenience_methods() {
		$context = array( 'test' => 'data' );
		
		$this->logger->debug( 'Debug test', $context );
		$this->logger->info( 'Info test', $context );
		$this->logger->warning( 'Warning test', $context );
		$this->logger->error( 'Error test', $context );
		
		$logs = $this->logger->get_logs();
		$this->assertCount( 4, $logs );
		
		// Verify each log has correct level and context
		$levels = array_column( $logs, 'level' );
		$this->assertContains( 'debug', $levels );
		$this->assertContains( 'info', $levels );
		$this->assertContains( 'warning', $levels );
		$this->assertContains( 'error', $levels );
		
		foreach ( $logs as $log ) {
			$this->assertEquals( $context, $log['context'] );
		}
	}

	/**
	 * Test invalid log level handling.
	 */
	public function test_invalid_log_level() {
		// Try to log with invalid level
		$this->logger->log( 'invalid_level', 'Test message' );
		
		// Should not create any log entries
		$logs = $this->logger->get_logs();
		$this->assertEmpty( $logs );
	}

	/**
	 * Test log statistics with no logs.
	 */
	public function test_log_statistics_empty() {
		// Ensure no logs exist
		$this->logger->clear_logs();
		
		$stats = $this->logger->get_log_statistics();
		
		$this->assertEquals( 0, $stats['total'] );
		$this->assertEquals( 0, $stats['recent_errors'] );
		$this->assertNull( $stats['oldest_entry'] );
		$this->assertNull( $stats['newest_entry'] );
		
		// Verify all level counts are zero
		foreach ( $stats['by_level'] as $count ) {
			$this->assertEquals( 0, $count );
		}
	}
}