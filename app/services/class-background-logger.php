<?php
/**
 * Background Logger service for background processing operations.
 *
 * @link          https://msalah.dev/
 * @since         1.0.0
 *
 * @author        WP Integrator X (https://msalah.dev)
 * @package       WP_Integrator_X\Services
 *
 * @copyright (c) 2025, Mohamed Salah (https://msalah.dev)
 */

namespace WP_Integrator_X\Services;

// Abort if called directly.
defined( 'WPINC' ) || die;

use WP_Integrator_X\Core\Base;

class Background_Logger extends Base {
	/**
	 * Log levels.
	 */
	const LOG_LEVEL_DEBUG = 'debug';
	const LOG_LEVEL_INFO = 'info';
	const LOG_LEVEL_WARNING = 'warning';
	const LOG_LEVEL_ERROR = 'error';

	/**
	 * Maximum log entries to keep.
	 *
	 * @var int
	 */
	const MAX_LOG_ENTRIES = 1000;

	/**
	 * Option key for storing logs.
	 *
	 * @var string
	 */
	const LOG_OPTION_KEY = 'wp_integrator_x_background_processing_logs';

	/**
	 * Current log level threshold.
	 *
	 * @var string
	 */
	private $log_level_threshold;

	/**
	 * Log level priorities for filtering.
	 *
	 * @var array
	 */
	private $log_levels = array(
		self::LOG_LEVEL_DEBUG   => 0,
		self::LOG_LEVEL_INFO    => 1,
		self::LOG_LEVEL_WARNING => 2,
		self::LOG_LEVEL_ERROR   => 3,
	);

	/**
	 * Initialize the logger.
	 *
	 * @return void
	 */
	public function init() {
		// Set default log level based on WP_DEBUG
		$this->log_level_threshold = defined( 'WP_DEBUG' ) && WP_DEBUG
			? self::LOG_LEVEL_DEBUG
			: self::LOG_LEVEL_INFO;

		// Allow filtering of log level
		$this->log_level_threshold = apply_filters(
			'wp_integrator_x_background_logger_level',
			$this->log_level_threshold
		);

		// Schedule log cleanup
		if ( ! wp_next_scheduled( 'wp_integrator_x_cleanup_background_logs' ) ) {
			wp_schedule_event( time(), 'daily', 'wp_integrator_x_cleanup_background_logs' );
		}

		add_action( 'wp_integrator_x_cleanup_background_logs', array( $this, 'cleanup_old_logs' ) );
	}

	/**
	 * Log a message.
	 *
	 * @param string $level   Log level.
	 * @param string $message Log message.
	 * @param array  $context Additional context data.
	 * @return void
	 */
	public function log( $level, $message, $context = array() ) {
		// Check if this level should be logged
		if ( ! $this->should_log( $level ) ) {
			return;
		}

		$log_entry = array(
			'timestamp' => current_time( 'timestamp' ),
			'level'     => $level,
			'message'   => $message,
			'context'   => $context,
			'memory'    => memory_get_usage(),
			'peak_memory' => memory_get_peak_usage(),
		);

		// Add to WordPress error log for errors and warnings
		if ( in_array( $level, array( self::LOG_LEVEL_ERROR, self::LOG_LEVEL_WARNING ), true ) ) {
			error_log( sprintf(
				'WP Integrator X Background Processing [%s]: %s',
				strtoupper( $level ),
				$message
			) );
		}

		// Store in database
		$this->store_log_entry( $log_entry );

		// Fire action for external logging systems
		do_action( 'wp_integrator_x_background_log', $level, $message, $context );
	}

	/**
	 * Log debug message.
	 *
	 * @param string $message Log message.
	 * @param array  $context Additional context data.
	 * @return void
	 */
	public function debug( $message, $context = array() ) {
		$this->log( self::LOG_LEVEL_DEBUG, $message, $context );
	}

	/**
	 * Log info message.
	 *
	 * @param string $message Log message.
	 * @param array  $context Additional context data.
	 * @return void
	 */
	public function info( $message, $context = array() ) {
		$this->log( self::LOG_LEVEL_INFO, $message, $context );
	}

	/**
	 * Log warning message.
	 *
	 * @param string $message Log message.
	 * @param array  $context Additional context data.
	 * @return void
	 */
	public function warning( $message, $context = array() ) {
		$this->log( self::LOG_LEVEL_WARNING, $message, $context );
	}

	/**
	 * Log error message.
	 *
	 * @param string $message Log message.
	 * @param array  $context Additional context data.
	 * @return void
	 */
	public function error( $message, $context = array() ) {
		$this->log( self::LOG_LEVEL_ERROR, $message, $context );
	}

	/**
	 * Check if a log level should be logged.
	 *
	 * @param string $level Log level to check.
	 * @return bool True if should be logged.
	 */
	private function should_log( $level ) {
		if ( ! isset( $this->log_levels[ $level ] ) ) {
			return false;
		}

		return $this->log_levels[ $level ] >= $this->log_levels[ $this->log_level_threshold ];
	}

	/**
	 * Store log entry in database.
	 *
	 * @param array $log_entry Log entry data.
	 * @return void
	 */
	private function store_log_entry( $log_entry ) {
		$logs = get_option( self::LOG_OPTION_KEY, array() );

		// Add new entry
		$logs[] = $log_entry;

		// Keep only the most recent entries
		if ( count( $logs ) > self::MAX_LOG_ENTRIES ) {
			$logs = array_slice( $logs, -self::MAX_LOG_ENTRIES );
		}

		update_option( self::LOG_OPTION_KEY, $logs );
	}

	/**
	 * Get log entries.
	 *
	 * @param string $level  Filter by log level (optional).
	 * @param int    $limit  Maximum number of entries to return.
	 * @param int    $offset Offset for pagination.
	 * @return array Log entries.
	 */
	public function get_logs( $level = null, $limit = 100, $offset = 0 ) {
		$logs = get_option( self::LOG_OPTION_KEY, array() );

		// Filter by level if specified
		if ( $level && isset( $this->log_levels[ $level ] ) ) {
			$logs = array_filter( $logs, function( $log ) use ( $level ) {
				return $log['level'] === $level;
			} );
		}

		// Sort by timestamp (newest first)
		usort( $logs, function( $a, $b ) {
			return $b['timestamp'] - $a['timestamp'];
		} );

		// Apply pagination
		return array_slice( $logs, $offset, $limit );
	}

	/**
	 * Get log statistics.
	 *
	 * @return array Log statistics.
	 */
	public function get_log_statistics() {
		$logs = get_option( self::LOG_OPTION_KEY, array() );

		$stats = array(
			'total' => count( $logs ),
			'by_level' => array(),
			'recent_errors' => 0,
			'oldest_entry' => null,
			'newest_entry' => null,
		);

		// Initialize level counts
		foreach ( $this->log_levels as $level => $priority ) {
			$stats['by_level'][ $level ] = 0;
		}

		if ( empty( $logs ) ) {
			return $stats;
		}

		// Count by level and find recent errors
		$one_hour_ago = time() - HOUR_IN_SECONDS;
		$timestamps = array();

		foreach ( $logs as $log ) {
			if ( isset( $stats['by_level'][ $log['level'] ] ) ) {
				$stats['by_level'][ $log['level'] ]++;
			}

			if ( $log['level'] === self::LOG_LEVEL_ERROR && $log['timestamp'] > $one_hour_ago ) {
				$stats['recent_errors']++;
			}

			$timestamps[] = $log['timestamp'];
		}

		$stats['oldest_entry'] = min( $timestamps );
		$stats['newest_entry'] = max( $timestamps );

		return $stats;
	}

	/**
	 * Clear all logs.
	 *
	 * @return bool True on success.
	 */
	public function clear_logs() {
		$result = delete_option( self::LOG_OPTION_KEY );

		if ( $result ) {
			$this->log( self::LOG_LEVEL_INFO, 'All background processing logs cleared' );
		}

		return $result;
	}

	/**
	 * Cleanup old log entries.
	 *
	 * @return void
	 */
	public function cleanup_old_logs() {
		$logs = get_option( self::LOG_OPTION_KEY, array() );

		if ( empty( $logs ) ) {
			return;
		}

		$original_count = count( $logs );

		// Remove entries older than 30 days
		$thirty_days_ago = time() - ( 30 * DAY_IN_SECONDS );
		$logs = array_filter( $logs, function( $log ) use ( $thirty_days_ago ) {
			return $log['timestamp'] > $thirty_days_ago;
		} );

		// Ensure we don't exceed max entries
		if ( count( $logs ) > self::MAX_LOG_ENTRIES ) {
			$logs = array_slice( $logs, -self::MAX_LOG_ENTRIES );
		}

		$cleaned_count = $original_count - count( $logs );

		if ( $cleaned_count > 0 ) {
			update_option( self::LOG_OPTION_KEY, $logs );
			$this->log( self::LOG_LEVEL_INFO, sprintf(
				'Cleaned up %d old log entries, %d entries remaining',
				$cleaned_count,
				count( $logs )
			) );
		}
	}

	/**
	 * Export logs to file.
	 *
	 * @param string $level  Filter by log level (optional).
	 * @param int    $days   Number of days to export (default: 7).
	 * @return string|false File path on success, false on failure.
	 */
	public function export_logs( $level = null, $days = 7 ) {
		$logs = get_option( self::LOG_OPTION_KEY, array() );

		if ( empty( $logs ) ) {
			return false;
		}

		// Filter by date
		$cutoff_time = time() - ( $days * DAY_IN_SECONDS );
		$logs = array_filter( $logs, function( $log ) use ( $cutoff_time ) {
			return $log['timestamp'] > $cutoff_time;
		} );

		// Filter by level if specified
		if ( $level && isset( $this->log_levels[ $level ] ) ) {
			$logs = array_filter( $logs, function( $log ) use ( $level ) {
				return $log['level'] === $level;
			} );
		}

		if ( empty( $logs ) ) {
			return false;
		}

		// Sort by timestamp
		usort( $logs, function( $a, $b ) {
			return $a['timestamp'] - $b['timestamp'];
		} );

		// Generate export content
		$content = "WP Integrator X Background Processing Logs Export\n";
		$content .= "Generated: " . current_time( 'Y-m-d H:i:s' ) . "\n";
		$content .= "Period: Last {$days} days\n";
		if ( $level ) {
			$content .= "Level: " . strtoupper( $level ) . "\n";
		}
		$content .= str_repeat( '=', 50 ) . "\n\n";

		foreach ( $logs as $log ) {
			$content .= sprintf(
				"[%s] %s: %s\n",
				date( 'Y-m-d H:i:s', $log['timestamp'] ),
				strtoupper( $log['level'] ),
				$log['message']
			);

			if ( ! empty( $log['context'] ) ) {
				$content .= "Context: " . wp_json_encode( $log['context'] ) . "\n";
			}

			$content .= sprintf(
				"Memory: %s (Peak: %s)\n\n",
				size_format( $log['memory'] ),
				size_format( $log['peak_memory'] )
			);
		}

		// Save to uploads directory
		$upload_dir = wp_upload_dir();
		$filename = sprintf(
			'wp-integrator-x-background-logs-%s.txt',
			date( 'Y-m-d-H-i-s' )
		);
		$filepath = $upload_dir['path'] . '/' . $filename;

		$result = file_put_contents( $filepath, $content );

		return $result !== false ? $filepath : false;
	}
}