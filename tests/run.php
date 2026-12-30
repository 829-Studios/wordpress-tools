<?php
/**
 * Runs the plugin's tests inside WordPress, on a development site only:
 * wp eval-file wp-content/plugins/wordpress-tools/tests/run.php
 *
 * Creates posts, menus and media named "WPT Test", options starting with "mcptest_"
 * and a user named "wpt-test-mcp", and deletes them again.
 *
 * @package  WordPressTools
 */

namespace WordPressTools\Tests;

if ( ! defined( 'ABSPATH' ) || ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit;
}

require_once __DIR__ . '/Harness.php';
require_once __DIR__ . '/McpTest.php';

if ( 'production' === wp_get_environment_type() && ! \WordPressTools\Utils\is_local_environment() ) {
	\WP_CLI::error( 'Run the tests on a development site only.' );
}

McpTest::run();

foreach ( Harness::$skipped as $wpt_reason ) {
	\WP_CLI::line( 'SKIP  ' . $wpt_reason );
}

foreach ( Harness::$failures as $wpt_failure ) {
	\WP_CLI::line( 'FAIL  ' . $wpt_failure );
}

\WP_CLI::line( sprintf( '%d passed, %d failed.', Harness::$passed, count( Harness::$failures ) ) );

if ( Harness::$failures ) {
	\WP_CLI::halt( 1 );
}
