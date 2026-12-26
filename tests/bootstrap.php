<?php
/**
 * PHPUnit bootstrap for the HTTP 410 plugin.
 *
 * @package MCLV_410_Plugin
 */

$mclv_410_root = dirname( __DIR__ );

require_once $mclv_410_root . '/vendor/autoload.php';

$_tests_dir = getenv( 'WP_TESTS_DIR' );
if ( ! $_tests_dir ) {
	$_tests_dir = rtrim( sys_get_temp_dir(), '/\\' ) . '/wordpress-tests-lib';
}

$_wp_core_dir = getenv( 'WP_CORE_DIR' );
if ( ! $_wp_core_dir ) {
	$_wp_core_dir = rtrim( sys_get_temp_dir(), '/\\' ) . '/wordpress';
}

if ( ! defined( 'WP_CORE_DIR' ) ) {
	define( 'WP_CORE_DIR', trailingslashit_fallback( $_wp_core_dir ) );
}

/**
 * Add a trailing slash without requiring WordPress to be loaded yet.
 *
 * @param string $path Directory path.
 * @return string
 */
function trailingslashit_fallback( $path ) {
	return rtrim( $path, '/\\' ) . '/';
}

if ( ! file_exists( $_tests_dir . '/includes/functions.php' ) ) {
	fwrite( STDERR, "Could not find {$_tests_dir}/includes/functions.php. Run composer test-install first.\n" );
	exit( 1 );
}

if ( ! file_exists( $mclv_410_root . '/tests/wp-tests-config.php' ) && file_exists( $_tests_dir . '/wp-tests-config.php' ) ) {
	putenv( 'WP_PHPUNIT__TESTS_CONFIG=' . $_tests_dir . '/wp-tests-config.php' );
}

require_once $_tests_dir . '/includes/functions.php';

/**
 * Load the plugin and enable pretty permalinks before it reads that option.
 *
 * @return void
 */
function mclv_410_manually_load_plugin() {
	update_option( 'permalink_structure', '/%postname%/' );
	flush_rewrite_rules();
	require dirname( __DIR__ ) . '/wp-410/wp-410.php';
}

tests_add_filter( 'muplugins_loaded', 'mclv_410_manually_load_plugin' );

require $_tests_dir . '/includes/bootstrap.php';

require_once __DIR__ . '/class-mclv-410-test-case.php';
require_once __DIR__ . '/class-mclv-410-cli-stubs.php';
require_once __DIR__ . '/cli-format-items.php';
