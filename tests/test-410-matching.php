<?php
/**
 * Front-end HTTP 410 matching tests.
 *
 * @package MCLV_410_Plugin
 */

/**
 * Tests exact and wildcard 410 matching, plus unaffected URLs.
 */
class Test_MCLV_410_Matching extends MCLV_410_Test_Case {

	/**
	 * An exact stored URL should emit a 410 response.
	 *
	 * @return void
	 */
	public function test_exact_url_returns_410() {
		$this->insert_link_row( $this->site_url_for( '/removed-article/' ) );
		$this->simulate_404_request( '/removed-article/' );

		$this->assert_request_sends_410();
		$this->assertSame( 0, $this->count_rows( 1 ) );
	}

	/**
	 * A wildcard pattern should match any URL covered by the asterisks.
	 *
	 * @return void
	 */
	public function test_wildcard_url_returns_410() {
		$this->insert_link_row( $this->site_url_for( '/archive/*/gone/' ) );
		$this->simulate_404_request( '/archive/2020/gone/' );

		$this->assert_request_sends_410();
		$this->assertSame( 0, $this->count_rows( 1 ) );
	}

	/**
	 * Matching is case-insensitive because stored regexes use the i modifier.
	 *
	 * @return void
	 */
	public function test_matching_is_case_insensitive() {
		$this->insert_link_row( $this->site_url_for( '/Removed-Article/' ) );
		$this->simulate_404_request( '/removed-article/' );

		$this->assert_request_sends_410();
	}

	/**
	 * URLs that are not on the 410 list should remain ordinary 404s and be logged.
	 *
	 * @return void
	 */
	public function test_non_matching_url_is_unaffected_and_logged() {
		$this->insert_link_row( $this->site_url_for( '/removed-article/' ) );
		$this->simulate_404_request( '/still-missing/' );

		$this->plugin->check_for_410();

		$this->assertSame( 1, $this->count_rows( 1 ) );
		$this->assertSame(
			1,
			(int) $this->plugin_get_var(
				$GLOBALS['wpdb']->prepare(
					"SELECT COUNT(*) FROM {$this->table} WHERE gone_key = %s AND is_404 = 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$this->site_url_for( '/still-missing/' )
				)
			)
		);
		$this->assertSame( 0, did_action( 'mclv_410_response' ) );
	}

	/**
	 * A wildcard should not match a URL outside the pattern.
	 *
	 * @return void
	 */
	public function test_wildcard_does_not_match_unrelated_url() {
		$this->insert_link_row( $this->site_url_for( '/archive/*/gone/' ) );
		$this->simulate_404_request( '/archive/2020/kept/' );

		$this->plugin->check_for_410();

		$this->assertSame( 0, did_action( 'mclv_410_response' ) );
		$this->assertSame( 1, $this->count_rows( 1 ) );
	}

	/**
	 * Successful pages must not be rewritten as 410 responses.
	 *
	 * @return void
	 */
	public function test_existing_content_is_not_turned_into_410() {
		$post_id = self::factory()->post->create(
			array(
				'post_title'  => 'Still here',
				'post_name'   => 'still-here',
				'post_status' => 'publish',
			)
		);

		$this->insert_link_row( get_permalink( $post_id ) );
		$this->go_to( get_permalink( $post_id ) );
		$this->unhook_front_end_handler();

		$this->assertFalse( is_404() );

		$this->plugin->check_for_410();

		$this->assertSame( 0, did_action( 'mclv_410_response' ) );
		$this->assertSame( 0, $this->count_rows( 1 ) );
	}

	/**
	 * Invoke check_for_410() and stop before the plugin calls exit.
	 *
	 * @return void
	 */
	private function assert_request_sends_410() {
		$handler = static function () {
			throw new MCLV_410_Response_Exception( '410' );
		};

		add_action( 'mclv_410_response', $handler );

		try {
			$this->plugin->check_for_410();
			$this->fail( 'Expected the plugin to emit a 410 response.' );
		} catch ( MCLV_410_Response_Exception $e ) {
			$this->assertSame( '410', $e->getMessage() );
		}

		remove_action( 'mclv_410_response', $handler );
		$this->assertTrue( defined( 'DONOTCACHEPAGE' ) && DONOTCACHEPAGE );
	}

	/**
	 * A 410 response should emit no-cache headers as well as DONOTCACHEPAGE.
	 *
	 * @return void
	 */
	public function test_410_response_sends_nocache_headers() {
		$this->insert_link_row( $this->site_url_for( '/removed-headers/' ) );
		$this->simulate_404_request( '/removed-headers/' );

		$this->assert_request_sends_410();

		$headers = headers_list();
		if ( ! empty( $headers ) ) {
			$joined = strtolower( implode( "\n", $headers ) );
			$this->assertStringContainsString( 'cache-control:', $joined );
			$this->assertStringContainsString( 'no-cache', $joined );
		}
	}

	/**
	 * Cached 410 lookups should refresh after a direct insert once the cache is cleared.
	 *
	 * @return void
	 */
	public function test_links_cache_is_used_until_invalidated() {
		$this->simulate_404_request( '/cached-miss/' );
		$this->plugin->check_for_410();
		$this->assertSame( 1, $this->count_rows( 1 ) );

		$cached = get_transient( MCLV_410_Plugin::LINKS_CACHE_KEY );
		$this->assertIsArray( $cached );

		$this->insert_link_row( $this->site_url_for( '/cached-hit/' ) );
		$cached_after_insert = get_transient( MCLV_410_Plugin::LINKS_CACHE_KEY );
		$this->assertFalse( $cached_after_insert );
	}
}
