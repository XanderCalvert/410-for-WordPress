<?php
/**
 * WP-CLI command tests.
 *
 * @package MCLV_410_Plugin
 */

/**
 * Tests every mclv-410 WP-CLI command, including invalid input and output formats.
 */
class Test_MCLV_410_WP_CLI extends MCLV_410_Test_Case {

	/**
	 * Command object under test.
	 *
	 * @var MCLV_410_CLI
	 */
	private $cli;

	/**
	 * Load the command class with WP-CLI stubbed.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();

		if ( ! defined( 'WP_CLI' ) ) {
			define( 'WP_CLI', true );
		}

		require_once dirname( __DIR__ ) . '/wp-410/cli/class-mclv-410-cli.php';

		WP_CLI::reset();
		$this->cli = new MCLV_410_CLI( $this->plugin );
	}

	/**
	 * The plugin bootstrap must load WP-CLI commands only in a WP-CLI request.
	 *
	 * @return void
	 */
	public function test_plugin_bootstrap_loads_cli_commands_only_for_wp_cli() {
		$source = file_get_contents( dirname( __DIR__ ) . '/wp-410/wp-410.php' );

		$this->assertNotFalse( $source );
		$this->assertStringContainsString( "defined( 'WP_CLI' ) && WP_CLI", $source );
		$this->assertStringContainsString( 'cli/class-mclv-410-cli.php', $source );
		$this->assertArrayHasKey( 'mclv-410', WP_CLI::$commands );
	}

	/**
	 * Listing 410 entries should include URLs and wildcards, but not logged 404s.
	 *
	 * @return void
	 */
	public function test_list_shows_410_entries_in_table_json_and_csv() {
		$url_id  = $this->insert_link_row( $this->site_url_for( '/gone-page/' ) );
		$wild_id = $this->insert_link_row( $this->site_url_for( '/old-section/*' ) );
		$this->insert_link_row( $this->site_url_for( '/logged-miss/' ), true );

		$table = $this->capture_cli_output(
			function () {
				$this->cli->list_entries( array(), array() );
			}
		);
		$this->assertStringContainsString( 'id	url	type', $table );
		$this->assertStringContainsString( $this->site_url_for( '/gone-page/' ), $table );
		$this->assertStringContainsString( $this->site_url_for( '/old-section/*' ), $table );
		$this->assertStringNotContainsString( $this->site_url_for( '/logged-miss/' ), $table );

		$json    = $this->capture_cli_output(
			function () {
				$this->cli->list_entries( array(), array( 'format' => 'json' ) );
			}
		);
		$decoded = json_decode( $json, true );
		$this->assertIsArray( $decoded );
		$this->assertCount( 2, $decoded );
		$this->assertSame( $url_id, $decoded[0]['id'] );
		$this->assertSame( 'url', $decoded[0]['type'] );
		$this->assertSame( $wild_id, $decoded[1]['id'] );
		$this->assertSame( 'wildcard', $decoded[1]['type'] );

		$csv = $this->capture_cli_output(
			function () {
				$this->cli->list_entries(
					array(),
					array(
						'format' => 'csv',
						'type'   => 'wildcard',
					)
				);
			}
		);
		$this->assertStringContainsString( 'id,url,type', $csv );
		$this->assertStringContainsString( $this->site_url_for( '/old-section/*' ), $csv );
		$this->assertStringNotContainsString( $this->site_url_for( '/gone-page/' ), $csv );
	}

	/**
	 * Listing logged 404s should use the 404 type and most-recent-first order from storage.
	 *
	 * @return void
	 */
	public function test_list_can_show_logged_404s() {
		$this->insert_link_row( $this->site_url_for( '/missing-one/' ), true );

		$json = $this->capture_cli_output(
			function () {
				$this->cli->list_entries(
					array(),
					array(
						'type'   => '404',
						'format' => 'json',
					)
				);
			}
		);

		$decoded = json_decode( $json, true );
		$this->assertCount( 1, $decoded );
		$this->assertSame( '404', $decoded[0]['type'] );
		$this->assertSame( $this->site_url_for( '/missing-one/' ), $decoded[0]['url'] );
	}

	/**
	 * An unknown list type or format should fail.
	 *
	 * @return void
	 */
	public function test_list_rejects_invalid_type_and_format() {
		$this->expect_cli_error(
			function () {
				$this->cli->list_entries( array(), array( 'type' => 'draft' ) );
			},
			'Invalid --type value'
		);

		$this->expect_cli_error(
			function () {
				$this->cli->list_entries( array(), array( 'format' => 'xml' ) );
			},
			'Invalid --format value'
		);
	}

	/**
	 * Adding exact and wildcard URLs should store 410 entries.
	 *
	 * @return void
	 */
	public function test_add_inserts_exact_and_wildcard_urls() {
		$this->cli->add(
			array(
				$this->site_url_for( '/cli-added/' ),
				$this->site_url_for( '/cli-wild/*' ),
			),
			array()
		);

		$this->assertNotEmpty( WP_CLI::$successes );
		$this->assertSame( 2, $this->count_rows( 0 ) );
		$this->assertNotNull( $this->plugin->get_entry_by_key( $this->site_url_for( '/cli-added/' ) ) );
		$this->assertTrue( $this->plugin->is_wildcard_entry( $this->plugin->get_entry_by_key( $this->site_url_for( '/cli-wild/*' ) ) ) );
	}

	/**
	 * Add should reject missing, invalid, and duplicate input.
	 *
	 * @return void
	 */
	public function test_add_rejects_invalid_input() {
		$this->expect_cli_error(
			function () {
				$this->cli->add( array(), array() );
			},
			'Please provide at least one URL to add.'
		);

		$this->expect_cli_error(
			function () {
				$this->cli->add( array( 'not-a-valid-url' ), array() );
			},
			'is not a URL this WordPress site handles'
		);

		$this->cli->add( array( $this->site_url_for( '/already-there/' ) ), array() );
		WP_CLI::reset();
		$this->cli->add( array( $this->site_url_for( '/already-there/' ) ), array() );
		$this->assertNotEmpty( WP_CLI::$warnings );
		$this->assertSame( 1, $this->count_rows( 0 ) );

		$too_long = $this->site_url_for( '/' . str_repeat( 'a', 520 ) . '/' );
		$this->expect_cli_error(
			function () use ( $too_long ) {
				$this->cli->add( array( $too_long ), array() );
			},
			'512-character storage limit'
		);
	}

	/**
	 * Adding a URL that is currently a logged 404 should promote it to a 410 entry.
	 *
	 * @return void
	 */
	public function test_add_promotes_matching_logged_404() {
		$id = $this->insert_link_row( $this->site_url_for( '/was-404/' ), true );

		$this->cli->add( array( $this->site_url_for( '/was-404/' ) ), array() );

		$row = $this->plugin->get_entry_by_id( $id );
		$this->assertNotNull( $row );
		$this->assertSame( 0, (int) $row->is_404 );
		$this->assertSame( 1, $this->count_rows( 0 ) );
		$this->assertSame( 0, $this->count_rows( 1 ) );
	}

	/**
	 * Delete should remove 410 entries by URL or ID and leave logged 404s alone.
	 *
	 * @return void
	 */
	public function test_delete_removes_410_entries_by_url_or_id() {
		$url_id  = $this->insert_link_row( $this->site_url_for( '/delete-me/' ) );
		$wild_id = $this->insert_link_row( $this->site_url_for( '/delete-wild/*' ) );
		$this->insert_link_row( $this->site_url_for( '/keep-404/' ), true );

		$this->cli->delete( array( $this->site_url_for( '/delete-me/' ) ), array( 'yes' => true ) );
		$this->assertNull( $this->plugin->get_entry_by_id( $url_id ) );

		WP_CLI::reset();
		$this->cli->delete(
			array(),
			array(
				'id'  => (string) $wild_id,
				'yes' => true,
			)
		);
		$this->assertNull( $this->plugin->get_entry_by_id( $wild_id ) );
		$this->assertSame( 1, $this->count_rows( 1 ) );
	}

	/**
	 * Delete should fail when no target is given or the target is a logged 404.
	 *
	 * @return void
	 */
	public function test_delete_rejects_invalid_input() {
		$gone_id = $this->insert_link_row( $this->site_url_for( '/still-here/' ) );
		$miss_id = $this->insert_link_row( $this->site_url_for( '/logged-only/' ), true );

		$this->expect_cli_error(
			function () {
				$this->cli->delete( array(), array( 'yes' => true ) );
			},
			'Please provide at least one 410 URL or --id to delete.'
		);

		$this->expect_cli_error(
			function () {
				$this->cli->delete( array( $this->site_url_for( '/does-not-exist/' ) ), array( 'yes' => true ) );
			},
			'No stored entry matched'
		);

		$this->expect_cli_error(
			function () use ( $miss_id ) {
				$this->cli->delete(
					array(),
					array(
						'id'  => (string) $miss_id,
						'yes' => true,
					)
				);
			},
			'logged 404'
		);

		$this->expect_cli_error(
			function () use ( $gone_id ) {
				$this->cli->delete(
					array(),
					array(
						'id'  => $gone_id . 'abc',
						'yes' => true,
					)
				);
			},
			'Invalid --id value'
		);

		$this->expect_cli_error(
			function () use ( $gone_id ) {
				$this->cli->delete( array(), array( 'id' => (string) $gone_id ) );
			},
			'Cancelled.'
		);

		$this->assertNotNull( $this->plugin->get_entry_by_id( $gone_id ) );
	}

	/**
	 * Promote should convert logged 404s by URL, ID, or --all.
	 *
	 * @return void
	 */
	public function test_promote_converts_logged_404s() {
		$url_id = $this->insert_link_row( $this->site_url_for( '/promote-url/' ), true );
		$id     = $this->insert_link_row( $this->site_url_for( '/promote-id/' ), true );
		$this->insert_link_row( $this->site_url_for( '/promote-all/' ), true );

		$this->cli->promote( array( $this->site_url_for( '/promote-url/' ) ), array() );
		$this->assertSame( 0, (int) $this->plugin->get_entry_by_id( $url_id )->is_404 );

		WP_CLI::reset();
		$this->cli->promote( array(), array( 'id' => (string) $id ) );
		$this->assertSame( 0, (int) $this->plugin->get_entry_by_id( $id )->is_404 );

		WP_CLI::reset();
		$this->cli->promote(
			array(),
			array(
				'all' => true,
				'yes' => true,
			)
		);
		$this->assertSame( 0, $this->count_rows( 1 ) );
		$this->assertSame( 3, $this->count_rows( 0 ) );
	}

	/**
	 * Promote --all should require confirmation.
	 *
	 * @return void
	 */
	public function test_promote_all_requires_confirmation() {
		$this->insert_link_row( $this->site_url_for( '/promote-all-confirm/' ), true );

		$this->expect_cli_error(
			function () {
				$this->cli->promote( array(), array( 'all' => true ) );
			},
			'Cancelled.'
		);
		$this->assertSame( 1, $this->count_rows( 1 ) );
	}

	/**
	 * Promoting a logged 404 that contains `*` should keep the matcher literal.
	 *
	 * @return void
	 */
	public function test_cli_promote_keeps_asterisk_literal() {
		$path = '/literal-star/*/page/';
		$id   = $this->insert_link_row( $this->site_url_for( $path ), true );

		$this->cli->promote( array( $this->site_url_for( $path ) ), array() );

		$row = $this->plugin->get_entry_by_id( $id );
		$this->assertNotNull( $row );
		$this->assertSame( 0, (int) $row->is_404 );
		$this->assertSame( '|^' . preg_quote( $this->site_url_for( $path ), '|' ) . '$|i', $row->gone_regex );
		$this->assertStringNotContainsString( '.*', $row->gone_regex );
	}

	/**
	 * Promote should reject missing targets, 410 rows, and mixed --all usage.
	 *
	 * @return void
	 */
	public function test_promote_rejects_invalid_input() {
		$this->insert_link_row( $this->site_url_for( '/already-410/' ) );

		$this->expect_cli_error(
			function () {
				$this->cli->promote( array(), array() );
			},
			'Please provide at least one logged 404 URL, --id, or --all.'
		);

		$this->expect_cli_error(
			function () {
				$this->cli->promote( array( $this->site_url_for( '/already-410/' ) ), array() );
			},
			'already on the 410 list'
		);

		$this->expect_cli_error(
			function () {
				$this->cli->promote( array(), array( 'all' => true ) );
			},
			'There are no logged 404 entries to promote.'
		);

		$this->insert_link_row( $this->site_url_for( '/still-404/' ), true );
		$this->expect_cli_error(
			function () {
				$this->cli->promote( array( $this->site_url_for( '/still-404/' ) ), array( 'all' => true ) );
			},
			'Use --all on its own'
		);
	}

	/**
	 * Clear-404s should remove logged 404s after confirmation and support list formats.
	 *
	 * @return void
	 */
	public function test_clear_404s_removes_logged_entries() {
		$this->insert_link_row( $this->site_url_for( '/clear-one/' ), true );
		$this->insert_link_row( $this->site_url_for( '/keep-410/' ) );

		$this->cli->clear_404s( array(), array( 'yes' => true ) );

		$this->assertSame( 0, $this->count_rows( 1 ) );
		$this->assertSame( 1, $this->count_rows( 0 ) );
		$this->assertNotEmpty( WP_CLI::$successes );
	}

	/**
	 * Clear-404s should refuse to run without confirmation and succeed when the list is empty.
	 *
	 * @return void
	 */
	public function test_clear_404s_requires_confirmation_and_handles_empty_list() {
		$this->insert_link_row( $this->site_url_for( '/needs-confirm/' ), true );

		$this->expect_cli_error(
			function () {
				$this->cli->clear_404s( array(), array() );
			},
			'Cancelled.'
		);
		$this->assertSame( 1, $this->count_rows( 1 ) );

		$this->plugin->clear_logged_404s();
		WP_CLI::reset();
		$this->cli->clear_404s( array(), array() );
		$this->assertContains( 'No logged 404 entries to clear.', WP_CLI::$successes );
	}

	/**
	 * Unknown entry types should be rejected instead of falling back to 410 rows.
	 *
	 * @return void
	 */
	public function test_get_entries_rejects_unknown_type() {
		$this->assertFalse( $this->plugin->get_entries( 'draft' ) );
	}

	/**
	 * Clearing logged 404s should return the deleted row count.
	 *
	 * @return void
	 */
	public function test_clear_logged_404s_returns_deleted_count() {
		$this->insert_link_row( $this->site_url_for( '/clear-count/' ), true );

		$this->assertSame( 1, $this->plugin->clear_logged_404s() );
		$this->assertSame( 0, $this->count_rows( 1 ) );
	}

	/**
	 * The max-404s getter should print the stored option.
	 *
	 * @return void
	 */
	public function test_get_max_404s_prints_the_current_value() {
		update_option( 'mclv_410_max_404s', 75 );

		$this->cli->get_max_404s( array(), array() );

		$this->assertSame( array( '75' ), WP_CLI::$lines );
	}

	/**
	 * The max-404s setter should store a valid value and cap values above 10000.
	 *
	 * @return void
	 */
	public function test_set_max_404s_updates_and_caps_the_option() {
		$this->cli->set_max_404s( array( '120' ), array() );
		$this->assertSame( 120, (int) get_option( 'mclv_410_max_404s' ) );

		WP_CLI::reset();
		$this->cli->set_max_404s( array( '0' ), array() );
		$this->assertSame( 0, (int) get_option( 'mclv_410_max_404s' ) );

		WP_CLI::reset();
		$this->cli->set_max_404s( array( '25000' ), array() );
		$this->assertSame( 10000, (int) get_option( 'mclv_410_max_404s' ) );
		$this->assertNotEmpty( WP_CLI::$warnings );
	}

	/**
	 * The max-404s setter should reject missing or non-numeric values.
	 *
	 * @return void
	 */
	public function test_set_max_404s_rejects_invalid_input() {
		$this->expect_cli_error(
			function () {
				$this->cli->set_max_404s( array(), array() );
			},
			'Please provide a maximum number of logged 404 entries.'
		);

		$this->expect_cli_error(
			function () {
				$this->cli->set_max_404s( array( 'many' ), array() );
			},
			'must be a whole number'
		);
	}

	/**
	 * Status should report counts, the max-404s setting, and output formats.
	 *
	 * @return void
	 */
	public function test_status_reports_admin_overview_in_supported_formats() {
		$this->insert_link_row( $this->site_url_for( '/status-url/' ) );
		$this->insert_link_row( $this->site_url_for( '/status-wild/*' ) );
		$this->insert_link_row( $this->site_url_for( '/status-404/' ), true );
		update_option( 'mclv_410_max_404s', 40 );

		$table = $this->capture_cli_output(
			function () {
				$this->cli->status( array(), array() );
			}
		);
		$this->assertStringContainsString( 'name	value', $table );
		$this->assertStringContainsString( 'max_404s	40', $table );
		$this->assertStringContainsString( 'urls	1', $table );
		$this->assertStringContainsString( 'wildcards	1', $table );
		$this->assertStringContainsString( 'logged_404s	1', $table );

		$json    = $this->capture_cli_output(
			function () {
				$this->cli->status( array(), array( 'format' => 'json' ) );
			}
		);
		$decoded = json_decode( $json, true );
		$this->assertSame( 1, $decoded['urls'] );
		$this->assertSame( 40, $decoded['max_404s'] );
		$this->assertSame( 'no', $decoded['custom_template'] );

		$csv = $this->capture_cli_output(
			function () {
				$this->cli->status( array(), array( 'format' => 'csv' ) );
			}
		);
		$this->assertStringContainsString( 'name,value', $csv );
		$this->assertStringContainsString( 'page_cache,disabled', $csv );
	}

	/**
	 * Status should reject an unsupported format.
	 *
	 * @return void
	 */
	public function test_status_rejects_invalid_format() {
		$this->expect_cli_error(
			function () {
				$this->cli->status( array(), array( 'format' => 'ids' ) );
			},
			'Invalid --format value'
		);
	}

	/**
	 * Capture CLI output written through format_items or WP_CLI::line().
	 *
	 * @param callable $callback Command invocation.
	 * @return string
	 */
	private function capture_cli_output( $callback ) {
		ob_start();
		$callback();
		$output = (string) ob_get_clean();

		if ( '' === $output && ! empty( WP_CLI::$lines ) ) {
			$output = implode( "\n", WP_CLI::$lines );
		}

		return $output;
	}

	/**
	 * Assert that a command fails with a matching error message.
	 *
	 * @param callable $callback Command invocation.
	 * @param string   $needle   Expected error text.
	 * @return void
	 */
	private function expect_cli_error( $callback, $needle ) {
		try {
			$callback();
			$this->fail( 'Expected the command to fail.' );
		} catch ( MCLV_410_CLI_Exception $e ) {
			$this->assertStringContainsString( $needle, $e->getMessage() );
		}
	}
}
