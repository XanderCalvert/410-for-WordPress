<?php
/**
 * 404 logging tests.
 *
 * @package MCLV_410_Plugin
 */

/**
 * Tests 404 logging, disablement, trimming, and the 10,000-entry cap.
 */
class Test_MCLV_410_Logging extends MCLV_410_Test_Case {

	/**
	 * Unknown 404s should be stored when logging is enabled.
	 *
	 * @return void
	 */
	public function test_unknown_404_is_logged() {
		$this->simulate_404_request( '/missing-one/' );
		$this->plugin->check_for_410();

		$this->assertSame( 1, $this->count_rows( 1 ) );
		$this->assertSame( 0, $this->count_rows( 0 ) );
	}

	/**
	 * Setting the maximum list length to zero disables logging.
	 *
	 * @return void
	 */
	public function test_logging_can_be_disabled() {
		update_option( 'mclv_410_max_404s', 0 );
		$this->simulate_404_request( '/missing-disabled/' );
		$this->plugin->check_for_410();

		$this->assertSame( 0, $this->count_rows( 1 ) );
	}

	/**
	 * Duplicate 404 hits should not create extra rows.
	 *
	 * @return void
	 */
	public function test_duplicate_404_is_not_logged_twice() {
		$this->simulate_404_request( '/missing-twice/' );
		$this->plugin->check_for_410();
		$this->plugin->check_for_410();

		$this->assertSame( 1, $this->count_rows( 1 ) );
	}

	/**
	 * The logged list should be trimmed to the configured maximum, oldest first.
	 *
	 * @return void
	 */
	public function test_logged_404s_are_trimmed_to_configured_maximum() {
		update_option( 'mclv_410_max_404s', 3 );

		for ( $i = 1; $i <= 5; $i++ ) {
			$this->insert_link_row( $this->site_url_for( '/trim-' . $i . '/' ), true );
		}

		$this->invoke_plugin_method( 'concat_404_list' );

		$this->assertSame( 3, $this->count_rows( 1 ) );

		$remaining = $this->plugin_get_results( "SELECT gone_key FROM {$this->table} WHERE is_404 = 1 ORDER BY gone_id ASC" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$keys      = wp_list_pluck( $remaining, 'gone_key' );

		$this->assertSame(
			array(
				$this->site_url_for( '/trim-3/' ),
				$this->site_url_for( '/trim-4/' ),
				$this->site_url_for( '/trim-5/' ),
			),
			$keys
		);
	}

	/**
	 * The settings form must refuse to keep more than 10,000 logged 404s.
	 *
	 * @return void
	 */
	public function test_max_404_setting_is_capped_at_10000() {
		$result = $this->submit_settings_form(
			array_merge(
				$this->form_fields( 'set_max_404s' ),
				array( 'max_404_list_length' => '25000' )
			)
		);

		$this->assertNotEmpty( $result['location'] );
		$this->assertSame( 10000, (int) get_option( 'mclv_410_max_404s' ) );
	}

	/**
	 * When the cap is 10,000, a 10,001st logged 404 should drop the oldest row.
	 *
	 * @return void
	 */
	public function test_logging_honours_the_10000_entry_cap() {
		global $wpdb;

		update_option( 'mclv_410_max_404s', 10000 );

		$values = array();
		for ( $i = 1; $i <= 10001; $i++ ) {
			$key      = $this->site_url_for( '/cap-' . $i . '/' );
			$values[] = $wpdb->prepare( '(%s, %s, 1)', $key, '|^' . preg_quote( $key, '|' ) . '$|i' );
		}

		foreach ( array_chunk( $values, 500 ) as $chunk ) {
			$this->plugin_query( "INSERT INTO {$this->table} (gone_key, gone_regex, is_404) VALUES " . implode( ',', $chunk ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		}

		$this->assertSame( 10001, $this->count_rows( 1 ) );

		$this->invoke_plugin_method( 'concat_404_list' );

		$this->assertSame( 10000, $this->count_rows( 1 ) );
		$this->assertSame(
			0,
			(int) $this->plugin_get_var(
				$wpdb->prepare(
					"SELECT COUNT(*) FROM {$this->table} WHERE gone_key = %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$this->site_url_for( '/cap-1/' )
				)
			)
		);
		$this->assertSame(
			1,
			(int) $this->plugin_get_var(
				$wpdb->prepare(
					"SELECT COUNT(*) FROM {$this->table} WHERE gone_key = %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$this->site_url_for( '/cap-10001/' )
				)
			)
		);
	}

	/**
	 * Logged 404 URLs that contain `*` must be stored as a literal matcher.
	 *
	 * @return void
	 */
	public function test_logged_404_with_asterisk_is_literal() {
		$path = '/literal-star/*/page/';
		$this->simulate_404_request( $path );
		$this->plugin->check_for_410();

		$regex = $this->plugin_get_var(
			$GLOBALS['wpdb']->prepare(
				"SELECT gone_regex FROM {$this->table} WHERE gone_key = %s AND is_404 = 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$this->site_url_for( $path )
			)
		);

		$this->assertSame( '|^' . preg_quote( $this->site_url_for( $path ), '|' ) . '$|i', $regex );
		$this->assertStringNotContainsString( '.*', $regex );
	}
}
