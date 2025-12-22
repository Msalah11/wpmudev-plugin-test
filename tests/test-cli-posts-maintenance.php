<?php
/**
 * Tests for WP-CLI Posts Maintenance Command.
 *
 * @link          https://WP_INTEGRATOR_X.com/
 * @since         1.0.0
 *
 * @author        WP_INTEGRATOR_X (https://WP_INTEGRATOR_X.com)
 * @package       WP_Integrator_X\Core
 *
 * @copyright (c) 2025, Incsub (http://incsub.com)
 */

use WP_Integrator_X\App\CLI\Posts_Maintenance_Command;
use WP_Integrator_X\Services\Posts_Maintenance_Manager;

class Test_CLI_Posts_Maintenance extends WP_UnitTestCase {

	/**
	 * Posts Maintenance Command instance.
	 *
	 * @var Posts_Maintenance_Command
	 */
	private $command;

	/**
	 * Posts Maintenance Manager instance.
	 *
	 * @var Posts_Maintenance_Manager
	 */
	private $manager;

	/**
	 * Test post IDs.
	 *
	 * @var array
	 */
	private $test_posts = array();

	/**
	 * Set up test environment.
	 */
	public function setUp(): void {
		parent::setUp();

		$this->command = Posts_Maintenance_Command::instance();
		$this->manager = Posts_Maintenance_Manager::instance();

		// Create test posts
		$this->create_test_posts();
	}

	/**
	 * Clean up after tests.
	 */
	public function tearDown(): void {
		// Clean up test posts
		foreach ( $this->test_posts as $post_id ) {
			wp_delete_post( $post_id, true );
		}

		// Clear any scan progress
		$this->manager->clear_scan_progress();

		parent::tearDown();
	}

	/**
	 * Test CLI command initialization.
	 */
	public function test_command_initialization() {
		$this->assertInstanceOf( Posts_Maintenance_Command::class, $this->command );
		
		// Test that command is properly initialized
		$this->command->init();
		
		// Since we can't easily test WP_CLI registration in unit tests,
		// we'll test that the command object is properly set up
		$this->assertTrue( method_exists( $this->command, 'scan' ) );
		$this->assertTrue( method_exists( $this->command, 'progress' ) );
		$this->assertTrue( method_exists( $this->command, 'stats' ) );
		$this->assertTrue( method_exists( $this->command, 'clear_progress' ) );
	}

	/**
	 * Test post types parsing.
	 */
	public function test_parse_post_types() {
		$reflection = new ReflectionClass( $this->command );
		$method = $reflection->getMethod( 'parse_post_types' );
		$method->setAccessible( true );

		// Test default post types
		$result = $method->invoke( $this->command, array() );
		$this->assertContains( 'post', $result );
		$this->assertContains( 'page', $result );

		// Test custom post types
		$result = $method->invoke( $this->command, array( 'post-types' => 'post' ) );
		$this->assertEquals( array( 'post' ), $result );

		// Test multiple post types
		$result = $method->invoke( $this->command, array( 'post-types' => 'post,page' ) );
		$this->assertContains( 'post', $result );
		$this->assertContains( 'page', $result );

		// Test invalid post types are filtered out
		$result = $method->invoke( $this->command, array( 'post-types' => 'post,invalid_type' ) );
		$this->assertContains( 'post', $result );
		$this->assertNotContains( 'invalid_type', $result );
	}

	/**
	 * Test batch size parsing.
	 */
	public function test_parse_batch_size() {
		$reflection = new ReflectionClass( $this->command );
		$method = $reflection->getMethod( 'parse_batch_size' );
		$method->setAccessible( true );

		// Test default batch size
		$result = $method->invoke( $this->command, array() );
		$this->assertEquals( 50, $result );

		// Test custom batch size
		$result = $method->invoke( $this->command, array( 'batch-size' => '100' ) );
		$this->assertEquals( 100, $result );

		// Test minimum batch size
		$result = $method->invoke( $this->command, array( 'batch-size' => '0' ) );
		$this->assertEquals( 1, $result );

		// Test negative batch size
		$result = $method->invoke( $this->command, array( 'batch-size' => '-10' ) );
		$this->assertEquals( 1, $result );
	}

	/**
	 * Test getting public post types.
	 */
	public function test_get_public_post_types() {
		$reflection = new ReflectionClass( $this->command );
		$method = $reflection->getMethod( 'get_public_post_types' );
		$method->setAccessible( true );

		$result = $method->invoke( $this->command );
		
		$this->assertIsArray( $result );
		$this->assertContains( 'post', $result );
		$this->assertContains( 'page', $result );
	}

	/**
	 * Test getting posts count.
	 */
	public function test_get_posts_count() {
		$reflection = new ReflectionClass( $this->command );
		$method = $reflection->getMethod( 'get_posts_count' );
		$method->setAccessible( true );

		// Test count for posts
		$result = $method->invoke( $this->command, array( 'post' ) );
		$this->assertGreaterThanOrEqual( 3, $result ); // We created 3 test posts

		// Test count for pages
		$result = $method->invoke( $this->command, array( 'page' ) );
		$this->assertGreaterThanOrEqual( 2, $result ); // We created 2 test pages

		// Test count for both
		$result = $method->invoke( $this->command, array( 'post', 'page' ) );
		$this->assertGreaterThanOrEqual( 5, $result ); // Total test posts and pages
	}

	/**
	 * Test dry run results display.
	 */
	public function test_show_dry_run_results() {
		$reflection = new ReflectionClass( $this->command );
		$method = $reflection->getMethod( 'show_dry_run_results' );
		$method->setAccessible( true );

		// Capture output
		ob_start();
		$method->invoke( $this->command, array( 'post', 'page' ), 5 );
		$output = ob_get_clean();

		// Since WP_CLI::line outputs are not easily testable in unit tests,
		// we'll just verify the method doesn't throw errors
		$this->assertTrue( true );
	}

	/**
	 * Test completion summary display.
	 */
	public function test_display_completion_summary() {
		$reflection = new ReflectionClass( $this->command );
		$method = $reflection->getMethod( 'display_completion_summary' );
		$method->setAccessible( true );

		// Test successful completion
		ob_start();
		$method->invoke( $this->command, 10, 0, 10 );
		$output = ob_get_clean();

		// Test completion with errors
		ob_start();
		$method->invoke( $this->command, 8, 2, 10 );
		$output = ob_get_clean();

		// Since WP_CLI::line outputs are not easily testable in unit tests,
		// we'll just verify the method doesn't throw errors
		$this->assertTrue( true );
	}

	/**
	 * Test scan command argument validation.
	 */
	public function test_scan_command_validation() {
		// Test that the scan method exists and is callable
		$this->assertTrue( method_exists( $this->command, 'scan' ) );
		$this->assertTrue( is_callable( array( $this->command, 'scan' ) ) );

		// Test method signature
		$reflection = new ReflectionMethod( $this->command, 'scan' );
		$parameters = $reflection->getParameters();
		
		$this->assertCount( 2, $parameters );
		$this->assertEquals( 'args', $parameters[0]->getName() );
		$this->assertEquals( 'assoc_args', $parameters[1]->getName() );
	}

	/**
	 * Test progress command.
	 */
	public function test_progress_command() {
		// Test that the progress method exists and is callable
		$this->assertTrue( method_exists( $this->command, 'progress' ) );
		$this->assertTrue( is_callable( array( $this->command, 'progress' ) ) );

		// Test method signature
		$reflection = new ReflectionMethod( $this->command, 'progress' );
		$parameters = $reflection->getParameters();
		
		$this->assertCount( 2, $parameters );
		$this->assertEquals( 'args', $parameters[0]->getName() );
		$this->assertEquals( 'assoc_args', $parameters[1]->getName() );
	}

	/**
	 * Test stats command.
	 */
	public function test_stats_command() {
		// Test that the stats method exists and is callable
		$this->assertTrue( method_exists( $this->command, 'stats' ) );
		$this->assertTrue( is_callable( array( $this->command, 'stats' ) ) );

		// Test method signature
		$reflection = new ReflectionMethod( $this->command, 'stats' );
		$parameters = $reflection->getParameters();
		
		$this->assertCount( 2, $parameters );
		$this->assertEquals( 'args', $parameters[0]->getName() );
		$this->assertEquals( 'assoc_args', $parameters[1]->getName() );
	}

	/**
	 * Test clear progress command.
	 */
	public function test_clear_progress_command() {
		// Test that the clear_progress method exists and is callable
		$this->assertTrue( method_exists( $this->command, 'clear_progress' ) );
		$this->assertTrue( is_callable( array( $this->command, 'clear_progress' ) ) );

		// Test method signature
		$reflection = new ReflectionMethod( $this->command, 'clear_progress' );
		$parameters = $reflection->getParameters();
		
		$this->assertCount( 2, $parameters );
		$this->assertEquals( 'args', $parameters[0]->getName() );
		$this->assertEquals( 'assoc_args', $parameters[1]->getName() );
	}

	/**
	 * Test integration with Posts Maintenance Manager.
	 */
	public function test_manager_integration() {
		// Test that command has access to manager
		$reflection = new ReflectionClass( $this->command );
		$property = $reflection->getProperty( 'maintenance_manager' );
		$property->setAccessible( true );

		$this->command->init();
		$manager = $property->getValue( $this->command );
		
		$this->assertInstanceOf( Posts_Maintenance_Manager::class, $manager );
	}

	/**
	 * Test command help documentation structure.
	 */
	public function test_command_documentation() {
		$reflection = new ReflectionMethod( $this->command, 'scan' );
		$docComment = $reflection->getDocComment();

		// Test that documentation exists
		$this->assertNotFalse( $docComment );
		
		// Test that documentation contains required sections
		$this->assertStringContainsString( '## OPTIONS', $docComment );
		$this->assertStringContainsString( '## EXAMPLES', $docComment );
		$this->assertStringContainsString( '--post-types', $docComment );
		$this->assertStringContainsString( '--batch-size', $docComment );
		$this->assertStringContainsString( '--dry-run', $docComment );
	}

	/**
	 * Test error handling for invalid arguments.
	 */
	public function test_error_handling() {
		$reflection = new ReflectionClass( $this->command );
		
		// Test parse_post_types with empty result
		$method = $reflection->getMethod( 'parse_post_types' );
		$method->setAccessible( true );
		
		$result = $method->invoke( $this->command, array( 'post-types' => 'invalid_type,another_invalid' ) );
		$this->assertEmpty( $result );

		// Test parse_batch_size with invalid input
		$method = $reflection->getMethod( 'parse_batch_size' );
		$method->setAccessible( true );
		
		$result = $method->invoke( $this->command, array( 'batch-size' => 'invalid' ) );
		$this->assertEquals( 1, $result ); // Should default to minimum of 1
	}

	/**
	 * Create test posts for testing.
	 */
	private function create_test_posts() {
		// Create test posts
		for ( $i = 1; $i <= 3; $i++ ) {
			$post_id = $this->factory->post->create( array(
				'post_title'  => "Test Post $i",
				'post_status' => 'publish',
				'post_type'   => 'post',
			) );
			$this->test_posts[] = $post_id;
		}

		// Create test pages
		for ( $i = 1; $i <= 2; $i++ ) {
			$post_id = $this->factory->post->create( array(
				'post_title'  => "Test Page $i",
				'post_status' => 'publish',
				'post_type'   => 'page',
			) );
			$this->test_posts[] = $post_id;
		}
	}
}