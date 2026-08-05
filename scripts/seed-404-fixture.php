<?php
/**
 * Development fixture: populate the plugin's table with a large number of
 * logged 404 entries, so the original "large selection silently reloads"
 * failure scenario (and the pagination/bulk-promotion fix) can be reproduced
 * and tested against a real WordPress database.
 *
 * Usage (from the WordPress root, with WP-CLI installed):
 *   wp eval-file wp-content/plugins/wp-410/../../../scripts/seed-404-fixture.php [count]
 *
 * Or simply:
 *   wp eval-file scripts/seed-404-fixture.php 1500
 *
 * @package MCLV_410_Plugin
 */

if ( ! defined( 'ABSPATH' ) ) {
	fwrite( STDERR, "This script must be run via WP-CLI's `wp eval-file`, inside a WordPress install.\n" );
	exit( 1 );
}

global $wpdb;

$count = isset( $args[0] ) ? absint( $args[0] ) : 1500;
$table = $wpdb->prefix . '410_links';

// Raise the option so seeded rows aren't immediately trimmed back down again.
update_option( 'mclv_410_max_404s', max( $count, (int) get_option( 'mclv_410_max_404s', 50 ) ) );

$inserted = 0;

for ( $i = 1; $i <= $count; $i++ ) {
	$key = home_url( '/dev-fixture-404/' . $i . '/' );

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Dev-only fixture script, not part of the plugin runtime.
	$result = $wpdb->insert(
		$table,
		array(
			'gone_key'   => $key,
			'gone_regex' => '|^' . preg_quote( $key, '|' ) . '$|i',
			'is_404'     => 1,
		)
	);

	if ( false !== $result ) {
		++$inserted;
	}

	if ( 0 === $i % 250 || $i === $count ) {
		printf( "...%1\$d/%2\$d\n", $i, $count );
	}
}

printf( "Inserted %1\$d logged 404 rows into %2\$s.\n", $inserted, $table );
