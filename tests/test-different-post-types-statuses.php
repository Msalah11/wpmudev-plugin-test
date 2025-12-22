<?php
/**
 * Different Post Types and Statuses Test Suite
 *
 * @package WP_INTEGRATOR_X_Plugin_Test
 */

/**
 * Different Post Types and Statuses test case.
 */
class DifferentPostTypesStatusesTest extends WP_UnitTestCase {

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
	 * Custom post types registered for testing.
	 *
	 * @var array
	 */
	private $custom_post_types = [];

	/**
	 * Set up test environment.
	 */
	public function setUp(): void {
		parent::setUp();

		$this->maintenance_manager = \WP_Integrator_X\Services\Posts_Maintenance_Manager::instance();
		$this->maintenance_manager->init();
		$this->maintenance_manager->clear_scan_progress();

		// Register custom post types for testing
		$this->register_custom_post_types();
	}

	/**
	 * Clean up after tests.
	 */
	public function tearDown(): void {
		// Clean up test posts
		foreach ($this->test_post_ids as $post_id) {
			wp_delete_post($post_id, true);
		}

		// Unregister custom post types
		foreach ($this->custom_post_types as $post_type) {
			unregister_post_type($post_type);
		}

		// Clear scan progress
		$this->maintenance_manager->clear_scan_progress();

		parent::tearDown();
	}

	/**
	 * Test scanning default WordPress post types.
	 */
	public function test_default_post_types() {
		// Create posts of default types
		$post_id = $this->create_test_post('post');
		$page_id = $this->create_test_post('page');

		// Test scanning posts only
		$result = $this->maintenance_manager->scan_posts(['post'], 10);
		$this->assertEquals(1, $result['total_posts']);

		// Test scanning pages only
		$result = $this->maintenance_manager->scan_posts(['page'], 10);
		$this->assertEquals(1, $result['total_posts']);

		// Test scanning both
		$result = $this->maintenance_manager->scan_posts(['post', 'page'], 10);
		$this->assertEquals(2, $result['total_posts']);
	}

	/**
	 * Test scanning custom public post types.
	 */
	public function test_custom_public_post_types() {
		// Create posts of custom types
		$product_id = $this->create_test_post('test_product');
		$event_id = $this->create_test_post('test_event');

		// Test scanning custom post types
		$result = $this->maintenance_manager->scan_posts(['test_product'], 10);
		$this->assertEquals(1, $result['total_posts']);

		$result = $this->maintenance_manager->scan_posts(['test_event'], 10);
		$this->assertEquals(1, $result['total_posts']);

		// Test scanning multiple custom types
		$result = $this->maintenance_manager->scan_posts(['test_product', 'test_event'], 10);
		$this->assertEquals(2, $result['total_posts']);
	}

	/**
	 * Test scanning non-public post types.
	 */
	public function test_non_public_post_types() {
		// Create post of non-public type
		$private_id = $this->create_test_post('test_private');

		// Non-public post types should not be scannable
		$this->expectException(Exception::class);
		$this->expectExceptionMessage('No valid post types specified.');
		
		$this->maintenance_manager->scan_posts(['test_private'], 10);
	}

	/**
	 * Test different post statuses.
	 */
	public function test_different_post_statuses() {
		// Create posts with different statuses
		$published_id = $this->create_test_post('post', 'publish');
		$draft_id = $this->create_test_post('post', 'draft');
		$private_id = $this->create_test_post('post', 'private');
		$pending_id = $this->create_test_post('post', 'pending');
		$trash_id = $this->create_test_post('post', 'trash');

		// Only published posts should be included in scan
		$result = $this->maintenance_manager->scan_posts(['post'], 10);
		$this->assertEquals(1, $result['total_posts']);

		// Verify only published post can be processed
		$this->assertTrue($this->maintenance_manager->process_post($published_id));
		$this->assertFalse($this->maintenance_manager->process_post($draft_id));
		$this->assertFalse($this->maintenance_manager->process_post($private_id));
		$this->assertFalse($this->maintenance_manager->process_post($pending_id));
		$this->assertFalse($this->maintenance_manager->process_post($trash_id));
	}

	/**
	 * Test post status changes during processing.
	 */
	public function test_post_status_changes() {
		$post_id = $this->create_test_post('post', 'publish');

		// Process published post
		$this->assertTrue($this->maintenance_manager->process_post($post_id));
		$meta_value = get_post_meta($post_id, 'WP_INTEGRATOR_X_test_last_scan', true);
		$this->assertNotEmpty($meta_value);

		// Change to draft
		wp_update_post([
			'ID' => $post_id,
			'post_status' => 'draft'
		]);

		// Should not be processable as draft
		$this->assertFalse($this->maintenance_manager->process_post($post_id));

		// Change back to published
		wp_update_post([
			'ID' => $post_id,
			'post_status' => 'publish'
		]);

		// Should be processable again
		$this->assertTrue($this->maintenance_manager->process_post($post_id));
	}

	/**
	 * Test hierarchical post types (pages).
	 */
	public function test_hierarchical_post_types() {
		// Create parent page
		$parent_id = $this->create_test_post('page');

		// Create child pages
		$child1_id = $this->create_test_post('page', 'publish', null, $parent_id);
		$child2_id = $this->create_test_post('page', 'publish', null, $parent_id);

		// Create grandchild page
		$grandchild_id = $this->create_test_post('page', 'publish', null, $child1_id);

		// All should be included in scan
		$result = $this->maintenance_manager->scan_posts(['page'], 10);
		$this->assertEquals(4, $result['total_posts']);

		// All should be processable
		$this->assertTrue($this->maintenance_manager->process_post($parent_id));
		$this->assertTrue($this->maintenance_manager->process_post($child1_id));
		$this->assertTrue($this->maintenance_manager->process_post($child2_id));
		$this->assertTrue($this->maintenance_manager->process_post($grandchild_id));
	}

	/**
	 * Test post types with custom capabilities.
	 */
	public function test_custom_capability_post_types() {
		// Create post of type with custom capabilities
		$portfolio_id = $this->create_test_post('test_portfolio');

		// Should be scannable since it's public
		$result = $this->maintenance_manager->scan_posts(['test_portfolio'], 10);
		$this->assertEquals(1, $result['total_posts']);

		// Should be processable
		$this->assertTrue($this->maintenance_manager->process_post($portfolio_id));
	}

	/**
	 * Test post types with custom supports.
	 */
	public function test_custom_supports_post_types() {
		// Create posts of types with different supports
		$testimonial_id = $this->create_test_post('test_testimonial');
		$faq_id = $this->create_test_post('test_faq');

		// Both should be scannable
		$result = $this->maintenance_manager->scan_posts(['test_testimonial', 'test_faq'], 10);
		$this->assertEquals(2, $result['total_posts']);

		// Both should be processable regardless of supports
		$this->assertTrue($this->maintenance_manager->process_post($testimonial_id));
		$this->assertTrue($this->maintenance_manager->process_post($faq_id));
	}

	/**
	 * Test mixed post types and statuses in single scan.
	 */
	public function test_mixed_types_and_statuses() {
		// Create various combinations
		$published_post = $this->create_test_post('post', 'publish');
		$draft_post = $this->create_test_post('post', 'draft');
		$published_page = $this->create_test_post('page', 'publish');
		$draft_page = $this->create_test_post('page', 'draft');
		$published_product = $this->create_test_post('test_product', 'publish');
		$draft_product = $this->create_test_post('test_product', 'draft');

		// Scan all types - should only get published ones
		$result = $this->maintenance_manager->scan_posts(['post', 'page', 'test_product'], 10);
		$this->assertEquals(3, $result['total_posts']);

		// Get statistics to verify breakdown
		$stats = $this->maintenance_manager->get_scan_statistics(['post', 'page', 'test_product']);
		$this->assertEquals(1, $stats['post']['total']);
		$this->assertEquals(1, $stats['page']['total']);
		$this->assertEquals(1, $stats['test_product']['total']);
	}

	/**
	 * Test post type validation.
	 */
	public function test_post_type_validation() {
		// Test with invalid post type
		$this->expectException(Exception::class);
		$this->expectExceptionMessage('No valid post types specified.');
		
		$this->maintenance_manager->scan_posts(['nonexistent_type'], 10);
	}

	/**
	 * Test post type filtering in get_posts_to_process.
	 */
	public function test_post_type_filtering() {
		// Create posts of different types
		$post_ids = [];
		$post_ids[] = $this->create_test_post('post');
		$post_ids[] = $this->create_test_post('post');
		$page_ids = [];
		$page_ids[] = $this->create_test_post('page');
		$page_ids[] = $this->create_test_post('page');

		// Get only posts
		$posts_only = $this->maintenance_manager->get_posts_to_process(['post'], 0, 10);
		$this->assertCount(2, $posts_only);
		foreach ($posts_only as $post_id) {
			$this->assertEquals('post', get_post_type($post_id));
		}

		// Get only pages
		$pages_only = $this->maintenance_manager->get_posts_to_process(['page'], 0, 10);
		$this->assertCount(2, $pages_only);
		foreach ($pages_only as $post_id) {
			$this->assertEquals('page', get_post_type($post_id));
		}

		// Get both
		$both = $this->maintenance_manager->get_posts_to_process(['post', 'page'], 0, 10);
		$this->assertCount(4, $both);
	}

	/**
	 * Test post type specific statistics.
	 */
	public function test_post_type_statistics() {
		// Create and process posts of different types
		$post_ids = $this->create_test_posts(3, 'post');
		$page_ids = $this->create_test_posts(2, 'page');
		$product_ids = $this->create_test_posts(4, 'test_product');

		// Process some posts
		$this->maintenance_manager->process_post($post_ids[0]);
		$this->maintenance_manager->process_post($post_ids[1]);
		$this->maintenance_manager->process_post($page_ids[0]);
		$this->maintenance_manager->process_post($product_ids[0]);
		$this->maintenance_manager->process_post($product_ids[1]);
		$this->maintenance_manager->process_post($product_ids[2]);

		// Get statistics
		$stats = $this->maintenance_manager->get_scan_statistics(['post', 'page', 'test_product']);

		// Verify post statistics
		$this->assertEquals(3, $stats['post']['total']);
		$this->assertEquals(2, $stats['post']['scanned']);
		$this->assertEquals(1, $stats['post']['pending']);

		// Verify page statistics
		$this->assertEquals(2, $stats['page']['total']);
		$this->assertEquals(1, $stats['page']['scanned']);
		$this->assertEquals(1, $stats['page']['pending']);

		// Verify product statistics
		$this->assertEquals(4, $stats['test_product']['total']);
		$this->assertEquals(3, $stats['test_product']['scanned']);
		$this->assertEquals(1, $stats['test_product']['pending']);
	}

	/**
	 * Register custom post types for testing.
	 */
	private function register_custom_post_types() {
		// Public custom post type
		register_post_type('test_product', [
			'public' => true,
			'supports' => ['title', 'editor', 'thumbnail']
		]);
		$this->custom_post_types[] = 'test_product';

		// Another public custom post type
		register_post_type('test_event', [
			'public' => true,
			'hierarchical' => true,
			'supports' => ['title', 'editor', 'page-attributes']
		]);
		$this->custom_post_types[] = 'test_event';

		// Non-public custom post type
		register_post_type('test_private', [
			'public' => false,
			'supports' => ['title', 'editor']
		]);
		$this->custom_post_types[] = 'test_private';

		// Custom post type with custom capabilities
		register_post_type('test_portfolio', [
			'public' => true,
			'capability_type' => 'portfolio',
			'supports' => ['title', 'editor', 'thumbnail']
		]);
		$this->custom_post_types[] = 'test_portfolio';

		// Custom post type with minimal supports
		register_post_type('test_testimonial', [
			'public' => true,
			'supports' => ['title']
		]);
		$this->custom_post_types[] = 'test_testimonial';

		// Custom post type with no editor support
		register_post_type('test_faq', [
			'public' => true,
			'supports' => ['title', 'custom-fields']
		]);
		$this->custom_post_types[] = 'test_faq';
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
	 * @param int    $parent_id Parent post ID for hierarchical types.
	 * @return int Created post ID.
	 */
	private function create_test_post($post_type = 'post', $status = 'publish', $title = null, $parent_id = 0) {
		if (!$title) {
			$title = 'Test ' . ucfirst($post_type) . ' ' . uniqid();
		}

		$post_data = [
			'post_title' => $title,
			'post_content' => 'Test content for ' . $post_type . ' testing.',
			'post_status' => $status,
			'post_type' => $post_type,
		];

		if ($parent_id > 0) {
			$post_data['post_parent'] = $parent_id;
		}

		$post_id = wp_insert_post($post_data);

		$this->test_post_ids[] = $post_id;

		return $post_id;
	}
}