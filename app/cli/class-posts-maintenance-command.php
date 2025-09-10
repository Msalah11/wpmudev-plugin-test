<?php
/**
 * WP-CLI Commands for Posts Maintenance functionality.
 *
 * @link          https://wpmudev.com/
 * @since         1.0.0
 *
 * @author        WPMUDEV (https://wpmudev.com)
 * @package       WPMUDEV\PluginTest
 *
 * @copyright (c) 2025, Incsub (http://incsub.com)
 */

namespace WPMUDEV\PluginTest\App\CLI;

// Abort if called directly.
defined('WPINC') || die;

use WPMUDEV\PluginTest\Base;
use WPMUDEV\PluginTest\Services\Posts_Maintenance_Manager;
use WP_CLI;

/**
 * WP-CLI commands for Posts Maintenance functionality.
 */
class Posts_Maintenance_Command extends Base
{

	/**
	 * Posts Maintenance Manager instance.
	 *
	 * @var Posts_Maintenance_Manager
	 */
	private $maintenance_manager;

	/**
	 * Initialize the CLI command.
	 *
	 * @return void
	 */
	public function init()
	{
		if (!class_exists('WP_CLI')) {
			return;
		}

		$this->maintenance_manager = Posts_Maintenance_Manager::instance();

		// Register the command
		WP_CLI::add_command('wpmudev posts-maintenance', $this);
	}

	/**
	 * Scan posts and update their metadata with last scan timestamp.
	 *
	 * ## OPTIONS
	 *
	 * [--post-types=<types>]
	 * : Comma-separated list of post types to scan. Default: post,page
	 *
	 * [--batch-size=<size>]
	 * : Number of posts to process per batch. Default: 50
	 *
	 * [--dry-run]
	 * : Show what would be processed without making changes.
	 *
	 * ## EXAMPLES
	 *
	 *     # Scan all posts and pages
	 *     wp wpmudev posts-maintenance scan
	 *
	 *     # Scan only posts with custom batch size
	 *     wp wpmudev posts-maintenance scan --post-types=post --batch-size=100
	 *
	 *     # Dry run to see what would be processed
	 *     wp wpmudev posts-maintenance scan --dry-run
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function scan($args, $assoc_args)
	{
		// Parse arguments
		$post_types = $this->parse_post_types($assoc_args);
		$batch_size = $this->parse_batch_size($assoc_args);
		$dry_run = isset($assoc_args['dry-run']);

		// Validate arguments
		if (empty($post_types)) {
			WP_CLI::error(__('No valid post types specified. Available post types: ' . implode(', ', $this->get_public_post_types()), 'wpmudev-plugin-test'));
		}

		if ($batch_size <= 0) {
			WP_CLI::error(__('Batch size must be a positive integer.', 'wpmudev-plugin-test'));
		}

		// Display scan information
		WP_CLI::line(sprintf(
			__('Starting posts maintenance scan...', 'wpmudev-plugin-test')
		));
		WP_CLI::line(sprintf(
			__('Post types: %s', 'wpmudev-plugin-test'),
			implode(', ', $post_types)
		));
		WP_CLI::line(sprintf(
			__('Batch size: %d', 'wpmudev-plugin-test'),
			$batch_size
		));

		if ($dry_run) {
			WP_CLI::line(WP_CLI::colorize('%Y[DRY RUN] No changes will be made.%n'));
		}

		try {
			// Get total posts count
			$total_posts = $this->get_posts_count($post_types);

			if ($total_posts === 0) {
				WP_CLI::success(__('No posts found to process.', 'wpmudev-plugin-test'));
				return;
			}

			WP_CLI::line(sprintf(
				__('Found %d posts to process.', 'wpmudev-plugin-test'),
				$total_posts
			));

			if ($dry_run) {
				$this->show_dry_run_results($post_types, $total_posts);
				return;
			}

			// Process posts in batches
			$processed = 0;
			$errors = 0;
			$offset = 0;

			// Create progress bar
			$progress = WP_CLI\Utils\make_progress_bar(
				sprintf(__('Processing %d posts', 'wpmudev-plugin-test'), $total_posts),
				$total_posts
			);

			while ($processed < $total_posts) {
				$post_ids = $this->maintenance_manager->get_posts_to_process(
					$post_types,
					$offset,
					$batch_size
				);

				if (empty($post_ids)) {
					break;
				}

				foreach ($post_ids as $post_id) {
					$success = $this->maintenance_manager->process_post($post_id);

					if ($success) {
						$processed++;
					} else {
						$errors++;
					}

					$progress->tick();
				}

				$offset += $batch_size;

				// Prevent memory issues
				if (function_exists('wp_suspend_cache_addition')) {
					wp_suspend_cache_addition(true);
				}
			}

			$progress->finish();

			// Display completion summary
			$this->display_completion_summary($processed, $errors, $total_posts);

		} catch (Exception $e) {
			WP_CLI::error(sprintf(
				__('Scan failed: %s', 'wpmudev-plugin-test'),
				$e->getMessage()
			));
		}
	}

	/**
	 * Show current scan progress if a background scan is running.
	 *
	 * ## EXAMPLES
	 *
	 *     # Check current scan progress
	 *     wp wpmudev posts-maintenance progress
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function progress($args, $assoc_args)
	{
		$progress = $this->maintenance_manager->get_scan_progress();

		if (!$progress) {
			WP_CLI::line(__('No scan currently in progress.', 'wpmudev-plugin-test'));
			return;
		}

		WP_CLI::line(WP_CLI::colorize('%G=== Scan Progress ===%n'));
		WP_CLI::line(sprintf(
			__('Total posts: %d', 'wpmudev-plugin-test'),
			$progress['total_posts']
		));
		WP_CLI::line(sprintf(
			__('Processed: %d', 'wpmudev-plugin-test'),
			$progress['processed_posts']
		));
		WP_CLI::line(sprintf(
			__('Progress: %.1f%%', 'wpmudev-plugin-test'),
			$progress['percentage']
		));
		WP_CLI::line(sprintf(
			__('Post types: %s', 'wpmudev-plugin-test'),
			implode(', ', $progress['post_types'])
		));

		if ($progress['estimated_completion']) {
			$eta = human_time_diff(time(), $progress['estimated_completion']);
			WP_CLI::line(sprintf(
				__('Estimated completion: %s', 'wpmudev-plugin-test'),
				$eta
			));
		}

		if (!empty($progress['errors'])) {
			WP_CLI::line(WP_CLI::colorize(sprintf(
				'%R%d errors encountered%n',
				count($progress['errors'])
			)));
		}

		if ($progress['is_complete']) {
			WP_CLI::success(__('Scan completed!', 'wpmudev-plugin-test'));
		}
	}

	/**
	 * Show statistics about scanned posts.
	 *
	 * ## OPTIONS
	 *
	 * [--post-types=<types>]
	 * : Comma-separated list of post types to check. Default: post,page
	 *
	 * [--format=<format>]
	 * : Output format. Options: table, json, csv. Default: table
	 *
	 * ## EXAMPLES
	 *
	 *     # Show statistics for all post types
	 *     wp wpmudev posts-maintenance stats
	 *
	 *     # Show statistics for specific post types
	 *     wp wpmudev posts-maintenance stats --post-types=post,product
	 *
	 *     # Output as JSON
	 *     wp wpmudev posts-maintenance stats --format=json
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function stats($args, $assoc_args)
	{
		$post_types = $this->parse_post_types($assoc_args);
		$format = isset($assoc_args['format']) ? $assoc_args['format'] : 'table';

		if (empty($post_types)) {
			WP_CLI::error(__('No valid post types specified.', 'wpmudev-plugin-test'));
		}

		$statistics = $this->maintenance_manager->get_scan_statistics($post_types);

		if (empty($statistics)) {
			WP_CLI::line(__('No statistics available.', 'wpmudev-plugin-test'));
			return;
		}

		// Prepare data for output
		$output_data = array();
		foreach ($statistics as $post_type => $stats) {
			$output_data[] = array(
				'post_type' => $post_type,
				'total' => $stats['total'],
				'scanned' => $stats['scanned'],
				'pending' => $stats['pending'],
				'percentage' => $stats['total'] > 0 ? round(($stats['scanned'] / $stats['total']) * 100, 1) . '%' : '0%',
			);
		}

		// Output in requested format
		WP_CLI\Utils\format_items($format, $output_data, array('post_type', 'total', 'scanned', 'pending', 'percentage'));
	}

	/**
	 * Clear any running scan progress.
	 *
	 * ## EXAMPLES
	 *
	 *     # Clear scan progress
	 *     wp wpmudev posts-maintenance clear-progress
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function clear_progress($args, $assoc_args)
	{
		$this->maintenance_manager->clear_scan_progress();
		WP_CLI::success(__('Scan progress cleared.', 'wpmudev-plugin-test'));
	}

	/**
	 * Parse post types from command arguments.
	 *
	 * @param array $assoc_args Associative arguments.
	 * @return array Valid post types.
	 */
	private function parse_post_types($assoc_args)
	{
		$post_types_arg = isset($assoc_args['post-types']) ? $assoc_args['post-types'] : 'post,page';
		$post_types = array_map('trim', explode(',', $post_types_arg));

		// Validate post types
		$public_post_types = $this->get_public_post_types();
		$valid_post_types = array();

		foreach ($post_types as $post_type) {
			if (in_array($post_type, $public_post_types, true)) {
				$valid_post_types[] = $post_type;
			}
		}

		return array_unique($valid_post_types);
	}

	/**
	 * Parse batch size from command arguments.
	 *
	 * @param array $assoc_args Associative arguments.
	 * @return int Batch size.
	 */
	private function parse_batch_size($assoc_args)
	{
		$batch_size = isset($assoc_args['batch-size']) ? intval($assoc_args['batch-size']) : 50;
		return max(1, $batch_size); // Ensure minimum of 1
	}

	/**
	 * Get public post types.
	 *
	 * @return array Public post types.
	 */
	private function get_public_post_types()
	{
		return get_post_types(array('public' => true));
	}

	/**
	 * Get total count of posts for given post types.
	 *
	 * @param array $post_types Post types to count.
	 * @return int Total posts count.
	 */
	private function get_posts_count($post_types)
	{
		$args = array(
			'post_type' => $post_types,
			'post_status' => 'publish',
			'posts_per_page' => -1,
			'fields' => 'ids',
			'no_found_rows' => false,
		);

		$query = new \WP_Query($args);
		return $query->found_posts;
	}

	/**
	 * Show dry run results.
	 *
	 * @param array $post_types Post types.
	 * @param int   $total_posts Total posts count.
	 * @return void
	 */
	private function show_dry_run_results($post_types, $total_posts)
	{
		WP_CLI::line('');
		WP_CLI::line(WP_CLI::colorize('%Y=== DRY RUN RESULTS ===%n'));

		foreach ($post_types as $post_type) {
			$count = $this->get_posts_count(array($post_type));
			WP_CLI::line(sprintf(
				__('%s: %d posts would be processed', 'wpmudev-plugin-test'),
				ucfirst($post_type),
				$count
			));
		}

		WP_CLI::line('');
		WP_CLI::line(sprintf(
			__('Total: %d posts would have their %s meta updated', 'wpmudev-plugin-test'),
			$total_posts,
			Posts_Maintenance_Manager::META_KEY
		));

		WP_CLI::success(__('Dry run completed. Use without --dry-run to execute.', 'wpmudev-plugin-test'));
	}

	/**
	 * Display completion summary.
	 *
	 * @param int $processed   Number of successfully processed posts.
	 * @param int $errors      Number of errors encountered.
	 * @param int $total_posts Total posts that should have been processed.
	 * @return void
	 */
	private function display_completion_summary($processed, $errors, $total_posts)
	{
		WP_CLI::line('');
		WP_CLI::line(WP_CLI::colorize('%G=== SCAN COMPLETED ===%n'));
		WP_CLI::line(sprintf(
			__('Successfully processed: %d posts', 'wpmudev-plugin-test'),
			$processed
		));

		if ($errors > 0) {
			WP_CLI::line(WP_CLI::colorize(sprintf(
				'%RErrors encountered: %d%n',
				$errors
			)));
		}

		$success_rate = $total_posts > 0 ? ($processed / $total_posts) * 100 : 0;
		WP_CLI::line(sprintf(
			__('Success rate: %.1f%%', 'wpmudev-plugin-test'),
			$success_rate
		));

		if ($errors === 0) {
			WP_CLI::success(__('All posts processed successfully!', 'wpmudev-plugin-test'));
		} else {
			WP_CLI::warning(sprintf(
				__('Scan completed with %d errors. Check error logs for details.', 'wpmudev-plugin-test'),
				$errors
			));
		}
	}
}