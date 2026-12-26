<?php
/**
 * WP-CLI commands for HTTP 410 (Gone) responses.
 *
 * @package MCLV_410_Plugin
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || ! class_exists( 'WP_CLI' ) ) {
	return;
}

/**
 * Manage 410 entries, logged 404s, and plugin settings from WP-CLI.
 */
class MCLV_410_CLI {

	/**
	 * Plugin instance used for storage and validation.
	 *
	 * @var MCLV_410_Plugin
	 */
	private $plugin;

	/**
	 * Allowed --format values for list-style commands.
	 *
	 * @var string[]
	 */
	private $formats = array( 'table', 'json', 'csv', 'yaml', 'ids', 'count' );

	/**
	 * Allowed --type values for the list command.
	 *
	 * @var string[]
	 */
	private $list_types = array( 'url', 'wildcard', '410', '404', 'all' );

	/**
	 * Store the plugin instance used by each command.
	 *
	 * @param MCLV_410_Plugin|null $plugin Optional plugin instance. WP-CLI constructs the class with no arguments.
	 */
	public function __construct( $plugin = null ) {
		if ( $plugin instanceof MCLV_410_Plugin ) {
			$this->plugin = $plugin;
			return;
		}

		if ( isset( $GLOBALS['mclv_410_plugin'] ) && $GLOBALS['mclv_410_plugin'] instanceof MCLV_410_Plugin ) {
			$this->plugin = $GLOBALS['mclv_410_plugin'];
			return;
		}

		$this->plugin = new MCLV_410_Plugin();
	}

	/**
	 * List stored 410 entries.
	 *
	 * ## OPTIONS
	 *
	 * [--type=<type>]
	 * : Which entries to list.
	 * ---
	 * default: 410
	 * options:
	 *   - url
	 *   - wildcard
	 *   - 410
	 *   - 404
	 *   - all
	 * ---
	 *
	 * [--format=<format>]
	 * : Output format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 *   - csv
	 *   - yaml
	 *   - ids
	 *   - count
	 * ---
	 *
	 * [--fields=<fields>]
	 * : Comma-separated fields to display. Defaults to id,url,type.
	 *
	 * ## EXAMPLES
	 *
	 *     wp mclv-410 list
	 *     wp mclv-410 list --type=wildcard --format=json
	 *     wp mclv-410 list --type=404 --format=csv
	 *
	 * @subcommand list
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 * @return void
	 */
	public function list_entries( $args, $assoc_args ) {
		unset( $args );

		$type   = isset( $assoc_args['type'] ) ? (string) $assoc_args['type'] : '410';
		$format = $this->get_format( $assoc_args );
		$fields = $this->get_fields( $assoc_args, array( 'id', 'url', 'type' ) );

		if ( ! in_array( $type, $this->list_types, true ) ) {
			WP_CLI::error( 'Invalid --type value. Use url, wildcard, 410, 404, or all.' );
		}

		$entries = $this->plugin->get_entries( $type );
		if ( false === $entries ) {
			WP_CLI::error( 'Invalid --type value. Use url, wildcard, 410, 404, or all.' );
		}

		$items = array();
		foreach ( $entries as $row ) {
			$items[] = $this->format_entry( $row );
		}

		\WP_CLI\Utils\format_items( $format, $items, $fields );
	}

	/**
	 * Add one or more 410 URLs or wildcard patterns.
	 *
	 * ## OPTIONS
	 *
	 * <url>...
	 * : Fully qualified URL to add. Use `*` as a wildcard.
	 *
	 * ## EXAMPLES
	 *
	 *     wp mclv-410 add "https://example.org/removed-page/"
	 *     wp mclv-410 add "https://example.org/old-one/" "https://example.org/old-section/*"
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 * @return void
	 */
	public function add( $args, $assoc_args ) {
		unset( $assoc_args );

		if ( empty( $args ) ) {
			WP_CLI::error( 'Please provide at least one URL to add.' );
		}

		if ( count( $args ) > MCLV_410_Plugin::MAX_MANUAL_URLS ) {
			WP_CLI::error(
				sprintf(
					'You submitted %1$d URLs, but only %2$d can be added at a time.',
					count( $args ),
					MCLV_410_Plugin::MAX_MANUAL_URLS
				)
			);
		}

		$added      = 0;
		$duplicates = 0;
		$errors     = array();

		foreach ( $args as $raw_url ) {
			$url = sanitize_text_field( $raw_url );

			if ( '' === $url ) {
				$errors[] = 'An empty URL was skipped.';
				continue;
			}

			if ( ! $this->plugin->is_valid_url( $url ) ) {
				$errors[] = sprintf( '%s is not a URL this WordPress site handles.', $url );
				continue;
			}

			if ( ! $this->plugin->is_within_storage_limit( $url ) ) {
				$errors[] = sprintf( '%s is longer than the 512-character storage limit.', $url );
				continue;
			}

			$result = $this->plugin->add_manual_url( $url );

			if ( false === $result ) {
				$errors[] = sprintf( '%s could not be saved due to a database error.', $url );
			} elseif ( 0 === $result ) {
				++$duplicates;
				WP_CLI::warning( sprintf( '%s is already on the 410 list.', $url ) );
			} else {
				++$added;
			}
		}

		if ( ! empty( $errors ) ) {
			WP_CLI::error( implode( ' ', $errors ) );
		}

		if ( 0 === $added && $duplicates > 0 ) {
			WP_CLI::success( 'No new URLs were added.' );
			return;
		}

		WP_CLI::success(
			sprintf(
				/* translators: %d: number of URLs. */
				_n( '%d URL was added to the 410 list.', '%d URLs were added to the 410 list.', $added, 'wp-410' ),
				$added
			)
		);
	}

	/**
	 * Delete one or more 410 entries by URL or ID.
	 *
	 * ## OPTIONS
	 *
	 * [<url>...]
	 * : Fully qualified 410 URL or wildcard pattern to delete.
	 *
	 * [--id=<id>]
	 * : One ID or a comma-separated list of IDs to delete.
	 *
	 * [--yes]
	 * : Skip the confirmation prompt.
	 *
	 * ## EXAMPLES
	 *
	 *     wp mclv-410 delete "https://example.org/removed-page/"
	 *     wp mclv-410 delete --id=12,15 --yes
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 * @return void
	 */
	public function delete( $args, $assoc_args ) {
		$ids = $this->resolve_410_ids( $args, $assoc_args, 'delete' );

		WP_CLI::confirm( 'Delete these 410 entries?', $assoc_args );

		$result = $this->plugin->delete_410_ids( $ids );

		if ( $result['deleted'] !== $result['requested'] ) {
			WP_CLI::error( 'One or more 410 entries could not be deleted.' );
		}

		WP_CLI::success(
			sprintf(
				/* translators: %d: number of entries. */
				_n( '%d entry was deleted.', '%d entries were deleted.', $result['deleted'], 'wp-410' ),
				$result['deleted']
			)
		);
	}

	/**
	 * Promote logged 404 entries to the 410 list.
	 *
	 * ## OPTIONS
	 *
	 * [<url>...]
	 * : Logged 404 URL to promote.
	 *
	 * [--id=<id>]
	 * : One ID or a comma-separated list of logged 404 IDs to promote.
	 *
	 * [--all]
	 * : Promote every logged 404 entry.
	 *
	 * [--yes]
	 * : Skip the confirmation prompt used by --all.
	 *
	 * ## EXAMPLES
	 *
	 *     wp mclv-410 promote "https://example.org/missing-page/"
	 *     wp mclv-410 promote --id=8
	 *     wp mclv-410 promote --all --yes
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 * @return void
	 */
	public function promote( $args, $assoc_args ) {
		if ( ! empty( $assoc_args['all'] ) ) {
			if ( ! empty( $args ) || ! empty( $assoc_args['id'] ) ) {
				WP_CLI::error( 'Use --all on its own, without URLs or --id.' );
			}

			$logged = $this->plugin->get_entries( '404' );
			$ids    = array();
			if ( is_array( $logged ) ) {
				foreach ( $logged as $row ) {
					$ids[] = (int) $row->gone_id;
				}
			}

			if ( empty( $ids ) ) {
				WP_CLI::error( 'There are no logged 404 entries to promote.' );
			}

			WP_CLI::confirm( 'Promote all logged 404 entries to the 410 list?', $assoc_args );
		} else {
			$ids = $this->resolve_404_ids( $args, $assoc_args );
		}

		$result = $this->plugin->promote_404_ids( $ids );

		if ( 0 === $result['updated'] ) {
			WP_CLI::error( 'None of the selected logged 404 entries could be promoted.' );
		}

		if ( $result['updated'] !== $result['requested'] ) {
			WP_CLI::error(
				sprintf(
					'%1$d logged 404 entries were promoted, but %2$d could not be processed.',
					$result['updated'],
					$result['requested'] - $result['updated']
				)
			);
		}

		WP_CLI::success(
			sprintf(
				/* translators: %d: number of entries. */
				_n( '%d logged 404 entry was added to the 410 list.', '%d logged 404 entries were added to the 410 list.', $result['updated'], 'wp-410' ),
				$result['updated']
			)
		);
	}

	/**
	 * Clear every logged 404 entry.
	 *
	 * ## OPTIONS
	 *
	 * [--yes]
	 * : Skip the confirmation prompt.
	 *
	 * ## EXAMPLES
	 *
	 *     wp mclv-410 clear-404s
	 *     wp mclv-410 clear-404s --yes
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 * @return void
	 */
	public function clear_404s( $args, $assoc_args ) {
		unset( $args );

		$logged = $this->plugin->get_entries( '404' );
		$count  = is_array( $logged ) ? count( $logged ) : 0;

		if ( 0 === $count ) {
			WP_CLI::success( 'No logged 404 entries to clear.' );
			return;
		}

		WP_CLI::confirm( 'Clear all logged 404 entries?', $assoc_args );

		$deleted = $this->plugin->clear_logged_404s();

		if ( false === $deleted ) {
			WP_CLI::error( 'Logged 404 entries could not be cleared due to a database error.' );
		}

		WP_CLI::success(
			sprintf(
				/* translators: %d: number of entries. */
				_n( '%d logged 404 entry was cleared.', '%d logged 404 entries were cleared.', $deleted, 'wp-410' ),
				$deleted
			)
		);
	}

	/**
	 * Show the maximum number of logged 404 entries to keep.
	 *
	 * ## EXAMPLES
	 *
	 *     wp mclv-410 get-max-404s
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 * @return void
	 */
	public function get_max_404s( $args, $assoc_args ) {
		unset( $args, $assoc_args );

		WP_CLI::line( (string) $this->plugin->get_max_404s() );
	}

	/**
	 * Set the maximum number of logged 404 entries to keep.
	 *
	 * ## OPTIONS
	 *
	 * <number>
	 * : Maximum number of logged 404s to keep. Use 0 to disable logging. Values above 10000 are capped.
	 *
	 * ## EXAMPLES
	 *
	 *     wp mclv-410 set-max-404s 100
	 *     wp mclv-410 set-max-404s 0
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 * @return void
	 */
	public function set_max_404s( $args, $assoc_args ) {
		unset( $assoc_args );

		if ( empty( $args[0] ) && ( ! isset( $args[0] ) || '0' !== (string) $args[0] ) ) {
			WP_CLI::error( 'Please provide a maximum number of logged 404 entries.' );
		}

		if ( ! isset( $args[0] ) || ! preg_match( '/^\d+$/', (string) $args[0] ) ) {
			WP_CLI::error( 'The maximum number of logged 404 entries must be a whole number.' );
		}

		$requested = (int) $args[0];
		$stored    = $this->plugin->set_max_404s( $requested );

		if ( $stored !== $requested ) {
			WP_CLI::warning( 'The maximum number of logged 404 entries was capped at 10000.' );
		}

		WP_CLI::success(
			sprintf(
				'The maximum number of logged 404 entries was set to %d.',
				$stored
			)
		);
	}

	/**
	 * Show plugin status information from the admin settings screen.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : Output format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 *   - csv
	 *   - yaml
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp mclv-410 status
	 *     wp mclv-410 status --format=json
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 * @return void
	 */
	public function status( $args, $assoc_args ) {
		unset( $args );

		$format = isset( $assoc_args['format'] ) ? (string) $assoc_args['format'] : 'table';
		if ( ! in_array( $format, array( 'table', 'json', 'csv', 'yaml' ), true ) ) {
			WP_CLI::error( 'Invalid --format value. Use table, json, csv, or yaml.' );
		}

		$cache     = $this->plugin->get_cache_status();
		$urls      = $this->plugin->get_entries( 'url' );
		$wildcards = $this->plugin->get_entries( 'wildcard' );
		$logged    = $this->plugin->get_entries( '404' );
		$status    = array(
			'urls'            => is_array( $urls ) ? count( $urls ) : 0,
			'wildcards'       => is_array( $wildcards ) ? count( $wildcards ) : 0,
			'logged_404s'     => is_array( $logged ) ? count( $logged ) : 0,
			'max_404s'        => $this->plugin->get_max_404s(),
			'custom_template' => $this->plugin->has_410_template() ? 'yes' : 'no',
			'page_cache'      => null === $cache ? 'disabled' : 'enabled',
		);

		if ( 'json' === $format ) {
			WP_CLI::line( wp_json_encode( $status ) );
			return;
		}

		$rows = array();
		foreach ( $status as $key => $value ) {
			$rows[] = array(
				'name'  => $key,
				'value' => (string) $value,
			);
		}

		\WP_CLI\Utils\format_items( $format, $rows, array( 'name', 'value' ) );
	}

	/**
	 * Resolve delete targets to 410 entry IDs.
	 *
	 * @param array  $args       Positional URL arguments.
	 * @param array  $assoc_args Associative arguments.
	 * @param string $action     Action label used in error messages.
	 * @return int[]
	 */
	private function resolve_410_ids( $args, $assoc_args, $action ) {
		$ids = $this->parse_ids( $assoc_args );

		foreach ( $args as $raw_url ) {
			$url = sanitize_text_field( $raw_url );
			$row = $this->plugin->get_entry_by_key( $url );

			if ( ! $row ) {
				WP_CLI::error( sprintf( 'No stored entry matched %s.', $url ) );
			}

			if ( 1 === (int) $row->is_404 ) {
				WP_CLI::error( sprintf( '%s is a logged 404. Promote it or clear logged 404s instead of using %s.', $url, $action ) );
			}

			$ids[] = (int) $row->gone_id;
		}

		$ids = array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );

		if ( empty( $ids ) ) {
			WP_CLI::error( 'Please provide at least one 410 URL or --id to delete.' );
		}

		foreach ( $ids as $id ) {
			$row = $this->plugin->get_entry_by_id( $id );
			if ( ! $row ) {
				WP_CLI::error( sprintf( 'No stored entry matched ID %d.', $id ) );
			}
			if ( 1 === (int) $row->is_404 ) {
				WP_CLI::error( sprintf( 'ID %d is a logged 404. Promote it or clear logged 404s instead.', $id ) );
			}
		}

		return $ids;
	}

	/**
	 * Resolve promote targets to logged 404 IDs.
	 *
	 * @param array $args       Positional URL arguments.
	 * @param array $assoc_args Associative arguments.
	 * @return int[]
	 */
	private function resolve_404_ids( $args, $assoc_args ) {
		$ids = $this->parse_ids( $assoc_args );

		foreach ( $args as $raw_url ) {
			$url = sanitize_text_field( $raw_url );
			$row = $this->plugin->get_entry_by_key( $url );

			if ( ! $row ) {
				WP_CLI::error( sprintf( 'No logged 404 matched %s.', $url ) );
			}

			if ( 1 !== (int) $row->is_404 ) {
				WP_CLI::error( sprintf( '%s is already on the 410 list.', $url ) );
			}

			$ids[] = (int) $row->gone_id;
		}

		$ids = array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );

		if ( empty( $ids ) ) {
			WP_CLI::error( 'Please provide at least one logged 404 URL, --id, or --all.' );
		}

		foreach ( $ids as $id ) {
			$row = $this->plugin->get_entry_by_id( $id );
			if ( ! $row ) {
				WP_CLI::error( sprintf( 'No stored entry matched ID %d.', $id ) );
			}
			if ( 1 !== (int) $row->is_404 ) {
				WP_CLI::error( sprintf( 'ID %d is not a logged 404.', $id ) );
			}
		}

		return $ids;
	}

	/**
	 * Parse --id values from associative arguments.
	 *
	 * @param array $assoc_args Associative arguments.
	 * @return int[]
	 */
	private function parse_ids( $assoc_args ) {
		if ( empty( $assoc_args['id'] ) ) {
			return array();
		}

		$raw = $assoc_args['id'];
		if ( ! is_array( $raw ) ) {
			$raw = explode( ',', (string) $raw );
		}

		$ids = array();
		foreach ( $raw as $value ) {
			$value = trim( (string) $value );
			if ( '' === $value || ! ctype_digit( $value ) || '0' === $value ) {
				WP_CLI::error( sprintf( 'Invalid --id value "%s". Use a positive integer.', $value ) );
			}
			$ids[] = (int) $value;
		}

		return $ids;
	}

	/**
	 * Convert a stored row into a CLI list item.
	 *
	 * @param object $row Stored entry.
	 * @return array{id:int,url:string,type:string}
	 */
	private function format_entry( $row ) {
		if ( 1 === (int) $row->is_404 ) {
			$type = '404';
		} elseif ( $this->plugin->is_wildcard_entry( $row ) ) {
			$type = 'wildcard';
		} else {
			$type = 'url';
		}

		return array(
			'id'   => (int) $row->gone_id,
			'url'  => $row->gone_key,
			'type' => $type,
		);
	}

	/**
	 * Read and validate --format.
	 *
	 * @param array $assoc_args Associative arguments.
	 * @return string
	 */
	private function get_format( $assoc_args ) {
		$format = isset( $assoc_args['format'] ) ? (string) $assoc_args['format'] : 'table';

		if ( ! in_array( $format, $this->formats, true ) ) {
			WP_CLI::error( 'Invalid --format value. Use table, json, csv, yaml, ids, or count.' );
		}

		return $format;
	}

	/**
	 * Read --fields or fall back to the default field list.
	 *
	 * @param array    $assoc_args Associative arguments.
	 * @param string[] $fallback   Default fields.
	 * @return string[]
	 */
	private function get_fields( $assoc_args, array $fallback ) {
		if ( empty( $assoc_args['fields'] ) ) {
			return $fallback;
		}

		$fields = array_filter( array_map( 'trim', explode( ',', (string) $assoc_args['fields'] ) ) );

		return empty( $fields ) ? $fallback : array_values( $fields );
	}
}

WP_CLI::add_command( 'mclv-410', 'MCLV_410_CLI' );
