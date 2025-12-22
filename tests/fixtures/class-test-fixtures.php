<?php
/**
 * Test Fixtures and Mock Data for Consistent Testing
 *
 * @package WP_INTEGRATOR_X_Plugin_Test
 */

/**
 * Test Fixtures class for creating consistent test data.
 */
class Test_Fixtures {

	/**
	 * Create a set of test posts with consistent data.
	 *
	 * @param int    $count Number of posts to create.
	 * @param string $post_type Post type to create.
	 * @param string $status Post status.
	 * @return array Array of created post IDs.
	 */
	public static function create_test_posts($count = 5, $post_type = 'post', $status = 'publish') {
		$post_ids = [];
		$base_time = time() - 3600; // 1 hour ago

		for ($i = 0; $i < $count; $i++) {
			$post_data = [
				'post_title' => sprintf('Test %s %d', ucfirst($post_type), $i + 1),
				'post_content' => self::get_sample_content($post_type, $i),
				'post_excerpt' => self::get_sample_excerpt($post_type, $i),
				'post_status' => $status,
				'post_type' => $post_type,
				'post_date' => date('Y-m-d H:i:s', $base_time + ($i * 60)), // 1 minute apart
				'post_author' => 1,
			];

			$post_id = wp_insert_post($post_data);
			
			if ($post_id && !is_wp_error($post_id)) {
				// Add some consistent meta data
				update_post_meta($post_id, 'test_meta_key', 'test_value_' . $i);
				update_post_meta($post_id, 'test_numeric_meta', $i * 10);
				
				$post_ids[] = $post_id;
			}
		}

		return $post_ids;
	}

	/**
	 * Create hierarchical test posts (pages with parent-child relationships).
	 *
	 * @param int $depth Maximum depth of hierarchy.
	 * @param int $children_per_level Number of children per parent.
	 * @return array Array of created post IDs with hierarchy info.
	 */
	public static function create_hierarchical_posts($depth = 3, $children_per_level = 2) {
		$posts = [];
		$current_level = [0]; // Start with no parent

		for ($level = 0; $level < $depth; $level++) {
			$next_level = [];

			foreach ($current_level as $parent_id) {
				for ($i = 0; $i < $children_per_level; $i++) {
					$post_data = [
						'post_title' => sprintf('Page Level %d Child %d', $level + 1, $i + 1),
						'post_content' => sprintf('Content for page at level %d, child %d', $level + 1, $i + 1),
						'post_status' => 'publish',
						'post_type' => 'page',
						'post_parent' => $parent_id,
					];

					$post_id = wp_insert_post($post_data);
					
					if ($post_id && !is_wp_error($post_id)) {
						$posts[] = [
							'id' => $post_id,
							'level' => $level + 1,
							'parent' => $parent_id,
						];
						$next_level[] = $post_id;
					}
				}
			}

			$current_level = $next_level;
		}

		return $posts;
	}

	/**
	 * Create posts with various meta data patterns.
	 *
	 * @param int $count Number of posts to create.
	 * @return array Array of created post IDs.
	 */
	public static function create_posts_with_meta($count = 10) {
		$post_ids = [];

		for ($i = 0; $i < $count; $i++) {
			$post_id = wp_insert_post([
				'post_title' => 'Meta Test Post ' . ($i + 1),
				'post_content' => 'Content for meta testing.',
				'post_status' => 'publish',
				'post_type' => 'post',
			]);

			if ($post_id && !is_wp_error($post_id)) {
				// Add various types of meta data
				update_post_meta($post_id, 'string_meta', 'value_' . $i);
				update_post_meta($post_id, 'numeric_meta', $i * 100);
				update_post_meta($post_id, 'boolean_meta', $i % 2 === 0 ? 1 : 0);
				update_post_meta($post_id, 'array_meta', ['item1', 'item2', 'item' . $i]);
				update_post_meta($post_id, 'json_meta', json_encode(['key' => 'value' . $i]));
				
				// Add timestamp meta for some posts
				if ($i % 3 === 0) {
					update_post_meta($post_id, 'WP_INTEGRATOR_X_test_last_scan', time() - ($i * 3600));
				}

				$post_ids[] = $post_id;
			}
		}

		return $post_ids;
	}

	/**
	 * Create custom post types for testing.
	 *
	 * @return array Array of registered post type names.
	 */
	public static function register_test_post_types() {
		$post_types = [];

		// Public custom post type
		register_post_type('test_product', [
			'public' => true,
			'supports' => ['title', 'editor', 'thumbnail'],
			'labels' => [
				'name' => 'Test Products',
				'singular_name' => 'Test Product',
			],
		]);
		$post_types[] = 'test_product';

		// Hierarchical custom post type
		register_post_type('test_portfolio', [
			'public' => true,
			'hierarchical' => true,
			'supports' => ['title', 'editor', 'page-attributes'],
			'labels' => [
				'name' => 'Test Portfolio',
				'singular_name' => 'Test Portfolio Item',
			],
		]);
		$post_types[] = 'test_portfolio';

		// Non-public custom post type
		register_post_type('test_private', [
			'public' => false,
			'supports' => ['title', 'editor'],
			'labels' => [
				'name' => 'Test Private',
				'singular_name' => 'Test Private Item',
			],
		]);
		$post_types[] = 'test_private';

		return $post_types;
	}

	/**
	 * Create mock scan progress data.
	 *
	 * @param int  $total_posts Total posts in scan.
	 * @param int  $processed_posts Number of processed posts.
	 * @param bool $is_complete Whether scan is complete.
	 * @return array Mock progress data.
	 */
	public static function create_mock_progress($total_posts = 100, $processed_posts = 50, $is_complete = false) {
		$start_time = time() - 1800; // 30 minutes ago
		$percentage = $total_posts > 0 ? ($processed_posts / $total_posts) * 100 : 0;

		$progress = [
			'total_posts' => $total_posts,
			'processed_posts' => $processed_posts,
			'current_batch' => ceil($processed_posts / 10), // Assuming batch size of 10
			'batch_size' => 10,
			'start_time' => $start_time,
			'is_complete' => $is_complete,
			'percentage' => round($percentage, 1),
			'post_types' => ['post', 'page'],
			'errors' => [],
			'retry_count' => 0,
		];

		if (!$is_complete && $processed_posts > 0) {
			$elapsed_time = time() - $start_time;
			$posts_per_second = $processed_posts / $elapsed_time;
			$remaining_posts = $total_posts - $processed_posts;
			$estimated_completion = time() + ($remaining_posts / $posts_per_second);
			$progress['estimated_completion'] = $estimated_completion;
		}

		if ($is_complete) {
			$progress['completion_time'] = time();
			$progress['completion_status'] = 'success';
		}

		return $progress;
	}

	/**
	 * Create mock log entries.
	 *
	 * @param int $count Number of log entries to create.
	 * @return array Array of mock log entries.
	 */
	public static function create_mock_logs($count = 10) {
		$logs = [];
		$levels = ['info', 'warning', 'error'];
		$messages = [
			'info' => [
				'Processing batch started',
				'Post processed successfully',
				'Batch completed',
				'Memory cleanup performed',
			],
			'warning' => [
				'Post not found, skipping',
				'Memory usage high',
				'Processing taking longer than expected',
			],
			'error' => [
				'Failed to process post',
				'Database connection error',
				'Memory limit exceeded',
			],
		];

		for ($i = 0; $i < $count; $i++) {
			$level = $levels[array_rand($levels)];
			$message = $messages[$level][array_rand($messages[$level])];

			$logs[] = [
				'timestamp' => time() - ($count - $i) * 60, // 1 minute apart
				'level' => $level,
				'message' => $message . ' (entry ' . ($i + 1) . ')',
				'memory' => memory_get_usage() + rand(1000000, 5000000), // Mock memory usage
				'context' => [
					'batch' => ceil($i / 3),
					'post_id' => rand(1, 1000),
				],
			];
		}

		return $logs;
	}

	/**
	 * Create mock statistics data.
	 *
	 * @param array $post_types Post types to create stats for.
	 * @return array Mock statistics data.
	 */
	public static function create_mock_statistics($post_types = ['post', 'page']) {
		$stats = [];

		foreach ($post_types as $post_type) {
			$total = rand(50, 200);
			$scanned = rand(0, $total);
			$pending = $total - $scanned;

			$stats[$post_type] = [
				'total' => $total,
				'scanned' => $scanned,
				'pending' => $pending,
				'percentage' => $total > 0 ? round(($scanned / $total) * 100, 1) : 0,
			];
		}

		return $stats;
	}

	/**
	 * Get sample content for posts.
	 *
	 * @param string $post_type Post type.
	 * @param int    $index Post index.
	 * @return string Sample content.
	 */
	private static function get_sample_content($post_type, $index) {
		$content_templates = [
			'post' => [
				'This is a sample blog post content for testing purposes. It contains multiple paragraphs and various elements.',
				'Lorem ipsum dolor sit amet, consectetur adipiscing elit. Sed do eiusmod tempor incididunt ut labore et dolore magna aliqua.',
				'Sample post content with <strong>HTML tags</strong> and <em>formatting</em> for comprehensive testing.',
			],
			'page' => [
				'This is a sample page content that provides information about our services and offerings.',
				'Welcome to our test page. This content is used for testing the posts maintenance functionality.',
				'Page content with various elements including lists, links, and formatted text for testing purposes.',
			],
		];

		$templates = $content_templates[$post_type] ?? $content_templates['post'];
		return $templates[$index % count($templates)];
	}

	/**
	 * Get sample excerpt for posts.
	 *
	 * @param string $post_type Post type.
	 * @param int    $index Post index.
	 * @return string Sample excerpt.
	 */
	private static function get_sample_excerpt($post_type, $index) {
		$excerpt_templates = [
			'post' => [
				'Sample blog post excerpt for testing.',
				'Brief description of the post content.',
				'Test excerpt with relevant keywords.',
			],
			'page' => [
				'Sample page excerpt for testing.',
				'Brief page description.',
				'Test page excerpt content.',
			],
		];

		$templates = $excerpt_templates[$post_type] ?? $excerpt_templates['post'];
		return $templates[$index % count($templates)];
	}

	/**
	 * Clean up all test data.
	 *
	 * @param array $post_ids Array of post IDs to delete.
	 * @param array $post_types Array of post types to unregister.
	 */
	public static function cleanup_test_data($post_ids = [], $post_types = []) {
		// Delete posts
		foreach ($post_ids as $post_id) {
			wp_delete_post($post_id, true);
		}

		// Unregister post types
		foreach ($post_types as $post_type) {
			unregister_post_type($post_type);
		}

		// Clear any test transients
		delete_transient('WP_INTEGRATOR_X_test_progress');
		delete_transient('WP_INTEGRATOR_X_test_logs');

		// Clear scheduled events
		wp_clear_scheduled_hook('WP_INTEGRATOR_X_process_posts_batch');
		wp_clear_scheduled_hook('WP_INTEGRATOR_X_memory_cleanup');
	}
}