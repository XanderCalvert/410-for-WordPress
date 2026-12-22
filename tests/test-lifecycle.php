<?php
/**
 * Activation, schema upgrade, and uninstall tests.
 *
 * @package MCLV_410_Plugin
 */

/**
 * Tests table creation, upgrades, and uninstall cleanup.
 */
class Test_MCLV_410_Lifecycle extends MCLV_410_Test_Case {

	/**
	 * Schema upgrade should create the custom table and store the schema version.
	 *
	 * @return void
	 */
	public function test_upgrade_check_creates_table_and_sets_schema_version() {
		global $wpdb;

		$this->without_temporary_table_rewrites(
			function () {
				$this->plugin_query( "DROP TABLE IF EXISTS {$this->table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				delete_option( 'mclv_410_options_version' );
				$this->plugin->upgrade_check();
			}
		);

		$this->assertTrue( $this->table_exists() );
		$this->assertSame( MCLV_410_Plugin::DB_VERSION, (int) get_option( 'mclv_410_options_version' ) );

		$columns = $this->plugin_get_results( "SHOW COLUMNS FROM {$this->table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$names   = wp_list_pluck( $columns, 'Field' );

		$this->assertContains( 'gone_id', $names );
		$this->assertContains( 'gone_key', $names );
		$this->assertContains( 'gone_regex', $names );
		$this->assertContains( 'is_404', $names );

		$indexes = $wpdb->get_results( "SHOW INDEX FROM {$this->table}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$keys    = wp_list_pluck( $indexes, 'Key_name' );
		$this->assertContains( 'PRIMARY', $keys );
		$this->assertContains( 'is_404', $keys );
	}

	/**
	 * Legacy option-based links should be migrated into the table.
	 *
	 * @return void
	 */
	public function test_upgrade_migrates_legacy_option_links() {
		$this->without_temporary_table_rewrites(
			function () {
				$this->plugin_query( "DROP TABLE IF EXISTS {$this->table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				delete_option( 'mclv_410_options_version' );
				update_option(
					'mclv_410_links_list',
					array(
						rawurlencode( $this->site_url_for( '/legacy-one/' ) ),
						rawurlencode( $this->site_url_for( '/legacy-two/' ) ),
					)
				);
				$this->plugin->upgrade_check();
			}
		);

		$this->assertSame( 2, $this->count_rows( 0 ) );
		$this->assertFalse( get_option( 'mclv_410_links_list' ) );
		$this->assertSame( MCLV_410_Plugin::DB_VERSION, (int) get_option( 'mclv_410_options_version' ) );
	}

	/**
	 * A current schema version should skip reinstall work.
	 *
	 * @return void
	 */
	public function test_upgrade_check_is_noop_when_schema_is_current() {
		$this->insert_link_row( $this->site_url_for( '/keep-during-upgrade/' ) );
		update_option( 'mclv_410_options_version', MCLV_410_Plugin::DB_VERSION );

		$this->plugin->upgrade_check();

		$this->assertSame( 1, $this->count_rows( 0 ) );
	}

	/**
	 * Uninstall should drop the table and plugin options.
	 *
	 * @return void
	 */
	public function test_uninstall_drops_table_and_options() {
		$this->insert_link_row( $this->site_url_for( '/will-be-removed/' ) );
		update_option( 'mclv_410_max_404s', 75 );
		update_option( 'mclv_410_options_version', MCLV_410_Plugin::DB_VERSION );

		if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
			define( 'WP_UNINSTALL_PLUGIN', 'wp-410/wp-410.php' );
		}

		$this->without_temporary_table_rewrites(
			static function () {
				require dirname( __DIR__ ) . '/wp-410/uninstall.php';
			}
		);

		$this->assertFalse( $this->table_exists() );
		$this->assertFalse( get_option( 'mclv_410_options_version' ) );
		$this->assertFalse( get_option( 'mclv_410_max_404s' ) );
	}
}
