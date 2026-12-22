<?php
/**
 * Shared helpers for HTTP 410 plugin tests.
 *
 * @package MCLV_410_Plugin
 */

/**
 * Base test case with database, request, and reflection helpers.
 */
class MCLV_410_Test_Case extends WP_UnitTestCase {

	/**
	 * Plugin table name for the current site.
	 *
	 * @var string
	 */
	protected $table;

	/**
	 * Fresh plugin instance used by most tests.
	 *
	 * @var MCLV_410_Plugin
	 */
	protected $plugin;

	/**
	 * Administrator user ID.
	 *
	 * @var int
	 */
	protected $admin_id;

	/**
	 * Prepare a clean plugin table and an administrator user.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();

		global $wpdb;

		$this->table    = $wpdb->prefix . '410_links';
		$this->admin_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $this->admin_id );

		$this->ensure_plugin_table();
		$this->reset_plugin_table();
		$this->invalidate_links_cache();
		$this->set_permalink_structure( '/%postname%/' );
		update_option( 'mclv_410_options_version', MCLV_410_Plugin::DB_VERSION );
		update_option( 'mclv_410_max_404s', 50 );

		$this->plugin = new MCLV_410_Plugin();
		$this->unhook_front_end_handler();

		$_SERVER['REQUEST_METHOD'] = 'GET';
		$_SERVER['HTTP_HOST']      = 'example.org';
		$_SERVER['REQUEST_URI']    = '/';
		$_POST                     = array();
		$_GET                      = array();
	}

	/**
	 * Restore request globals after each test.
	 *
	 * @return void
	 */
	public function tear_down() {
		$_POST                     = array();
		$_GET                      = array();
		$_SERVER['REQUEST_METHOD'] = 'GET';
		remove_all_filters( 'wp_redirect' );
		remove_all_filters( 'mclv_410_admin_per_page' );

		parent::tear_down();
	}

	/**
	 * Recreate the plugin table when a schema test has dropped it.
	 *
	 * @return void
	 */
	protected function ensure_plugin_table() {
		if ( $this->table_exists() ) {
			return;
		}

		delete_option( 'mclv_410_options_version' );
		$this->without_temporary_table_rewrites(
			function () {
				$plugin = new MCLV_410_Plugin();
				$plugin->upgrade_check();
			}
		);
	}

	/**
	 * Empty the plugin table.
	 *
	 * @return void
	 */
	protected function reset_plugin_table() {
		$this->plugin_query( "TRUNCATE TABLE {$this->table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$this->invalidate_links_cache();
	}

	/**
	 * Drop the cached 410 list so direct table writes are visible to get_links().
	 *
	 * @return void
	 */
	protected function invalidate_links_cache() {
		wp_cache_delete( MCLV_410_Plugin::LINKS_CACHE_KEY, MCLV_410_Plugin::LINKS_CACHE_GROUP );
		delete_transient( MCLV_410_Plugin::LINKS_CACHE_KEY );
	}

	/**
	 * Run a callback with the WP test suite's temporary-table rewrites disabled.
	 *
	 * Schema installs and uninstalls need real CREATE/DROP TABLE statements.
	 *
	 * @param callable $callback Callback to run.
	 * @return mixed
	 */
	protected function without_temporary_table_rewrites( $callback ) {
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );

		try {
			return $callback();
		} finally {
			add_filter( 'query', array( $this, '_create_temporary_tables' ) );
			add_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		}
	}

	/**
	 * Whether the plugin table currently exists.
	 *
	 * @return bool
	 */
	protected function table_exists() {
		global $wpdb;

		$found = $this->plugin_get_var(
			$wpdb->prepare( 'SHOW TABLES LIKE %s', $this->table )
		);

		return $found === $this->table;
	}

	/**
	 * Run a SQL query against the plugin table.
	 *
	 * @param string $sql SQL statement.
	 * @return int|bool
	 */
	protected function plugin_query( $sql ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
		return $wpdb->query( $sql );
	}

	/**
	 * Fetch plugin table rows.
	 *
	 * @param string $sql SQL statement.
	 * @return object[]
	 */
	protected function plugin_get_results( $sql ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
		return $wpdb->get_results( $sql );
	}

	/**
	 * Fetch a single plugin table value.
	 *
	 * @param string $sql SQL statement.
	 * @return string|null
	 */
	protected function plugin_get_var( $sql ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
		return $wpdb->get_var( $sql );
	}

	/**
	 * Insert a row directly into the plugin table.
	 *
	 * @param string $key    URL key.
	 * @param bool   $is_404 Whether the row is a logged 404.
	 * @return int Inserted gone_id.
	 */
	protected function insert_link_row( $key, $is_404 = false ) {
		global $wpdb;

		if ( $is_404 ) {
			$regex = '|^' . preg_quote( $key, '|' ) . '$|i';
		} else {
			$parts = preg_split( '/(\*)/', $key, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY );
			foreach ( $parts as &$part ) {
				if ( '*' !== $part ) {
					$part = preg_quote( $part, '|' );
				}
			}
			unset( $part );
			$parts = str_replace( '*', '.*', $parts );
			$regex = '|^' . implode( '', $parts ) . '$|i';
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->insert(
			$this->table,
			array(
				'gone_key'   => $key,
				'gone_regex' => $regex,
				'is_404'     => $is_404 ? 1 : 0,
			)
		);

		if ( ! $is_404 ) {
			$this->invalidate_links_cache();
		}

		return (int) $wpdb->insert_id;
	}

	/**
	 * Count plugin table rows matching an is_404 flag.
	 *
	 * @param int|null $is_404 Optional is_404 value.
	 * @return int
	 */
	protected function count_rows( $is_404 = null ) {
		if ( null === $is_404 ) {
			return (int) $this->plugin_get_var( "SELECT COUNT(*) FROM {$this->table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}

		global $wpdb;

		return (int) $this->plugin_get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$this->table} WHERE is_404 = %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$is_404
			)
		);
	}

	/**
	 * Call a private or protected plugin method.
	 *
	 * @param string $method Method name.
	 * @param mixed  ...$args Method arguments.
	 * @return mixed
	 */
	protected function invoke_plugin_method( $method, ...$args ) {
		$reflection = new ReflectionMethod( MCLV_410_Plugin::class, $method );
		$reflection->setAccessible( true );

		return $reflection->invokeArgs( $this->plugin, $args );
	}

	/**
	 * Prevent the bootstrap plugin instance from handling front-end requests.
	 *
	 * Tests call check_for_410() explicitly so a 410 exit cannot abort PHPUnit.
	 *
	 * @return void
	 */
	protected function unhook_front_end_handler() {
		remove_all_actions( 'template_redirect' );
	}

	/**
	 * Build a fully qualified front-end URL for the test site.
	 *
	 * @param string $path Path beginning with a slash.
	 * @return string
	 */
	protected function site_url_for( $path ) {
		return 'http://example.org' . $path;
	}

	/**
	 * Simulate a front-end 404 request for a path.
	 *
	 * @param string $path Request path, including query string if needed.
	 * @return void
	 */
	protected function simulate_404_request( $path ) {
		$_SERVER['HTTP_HOST']   = 'example.org';
		$_SERVER['REQUEST_URI'] = $path;
		$this->go_to( home_url( $path ) );
		$this->unhook_front_end_handler();
		$this->assertTrue( is_404(), 'The simulated request should be a 404.' );
	}

	/**
	 * Submit an admin settings form and capture the PRG redirect.
	 *
	 * @param array $post POST body.
	 * @return array{location:string,notice:array|null}
	 */
	protected function submit_settings_form( array $post ) {
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_POST                     = $post;

		$location = null;
		$catcher  = function ( $redirect_location ) use ( &$location ) {
			$location = $redirect_location;
			throw new MCLV_410_Redirect_Exception( esc_url_raw( $redirect_location ) );
		};

		add_filter( 'wp_redirect', $catcher );

		try {
			$this->plugin->handle_settings_form_submissions();
		} catch ( MCLV_410_Redirect_Exception $e ) {
			$location = $e->getMessage();
		}

		remove_filter( 'wp_redirect', $catcher );

		return array(
			'location' => $location,
			'notice'   => $this->invoke_plugin_method( 'consume_notice' ),
		);
	}

	/**
	 * Valid nonce and action fields for a settings form.
	 *
	 * @param string $action Action name.
	 * @return array
	 */
	protected function form_fields( $action ) {
		return array(
			'_wpnonce'        => wp_create_nonce( MCLV_410_Plugin::NONCE_ACTION ),
			'mclv_410_action' => $action,
		);
	}
}

/**
 * Exception used to intercept admin redirects without calling exit.
 */
class MCLV_410_Redirect_Exception extends Exception {}

/**
 * Exception used to intercept a 410 response before the plugin calls exit.
 */
class MCLV_410_Response_Exception extends Exception {}
