<?php
/**
 * Bulk add/delete tests, including chunking and the hidden action field.
 *
 * @package MCLV_410_Plugin
 */

/**
 * Tests bulk promotion, deletion, chunking, and the max_input_vars regression.
 */
class Test_MCLV_410_Bulk_Operations extends MCLV_410_Test_Case {

	/**
	 * Manual URL submission should add valid fully qualified URLs.
	 *
	 * @return void
	 */
	public function test_manual_add_inserts_valid_urls() {
		$result = $this->submit_settings_form(
			array_merge(
				$this->form_fields( 'add_manual_urls' ),
				array(
					'links_to_add' => $this->site_url_for( '/manual-one/' ) . "\n" . $this->site_url_for( '/manual-two/' ),
				)
			)
		);

		$this->assertSame( 'success', $result['notice']['type'] );
		$this->assertSame( 2, $this->count_rows( 0 ) );
	}

	/**
	 * Manually adding a URL that is currently a logged 404 should promote it.
	 *
	 * @return void
	 */
	public function test_manual_add_promotes_matching_logged_404() {
		$id = $this->insert_link_row( $this->site_url_for( '/admin-was-404/' ), true );

		$result = $this->submit_settings_form(
			array_merge(
				$this->form_fields( 'add_manual_urls' ),
				array( 'links_to_add' => $this->site_url_for( '/admin-was-404/' ) )
			)
		);

		$this->assertSame( 'success', $result['notice']['type'] );
		$this->assertSame( 1, $this->count_rows( 0 ) );
		$this->assertSame( 0, $this->count_rows( 1 ) );
		$this->assertSame( 0, (int) $this->plugin->get_entry_by_id( $id )->is_404 );
	}

	/**
	 * Selected 404s should be promoted to 410 entries.
	 *
	 * @return void
	 */
	public function test_promote_404s_converts_selected_rows() {
		$id_one = $this->insert_link_row( $this->site_url_for( '/logged-one/' ), true );
		$id_two = $this->insert_link_row( $this->site_url_for( '/logged-two/' ), true );

		$result = $this->submit_settings_form(
			array_merge(
				$this->form_fields( 'promote_404s' ),
				array( 'add_404s' => array( $id_one, $id_two ) )
			)
		);

		$this->assertSame( 'success', $result['notice']['type'] );
		$this->assertSame( 2, $this->count_rows( 0 ) );
		$this->assertSame( 0, $this->count_rows( 1 ) );
	}

	/**
	 * Bulk delete should remove selected regular URLs and leave wildcards alone.
	 *
	 * @return void
	 */
	public function test_delete_regular_does_not_remove_wildcards() {
		$regular  = $this->insert_link_row( $this->site_url_for( '/plain-gone/' ) );
		$wildcard = $this->insert_link_row( $this->site_url_for( '/wild/*/gone/' ) );

		$result = $this->submit_settings_form(
			array_merge(
				$this->form_fields( 'delete_regular' ),
				array( 'regular_links_to_remove' => array( $regular, $wildcard ) )
			)
		);

		$this->assertContains( $result['notice']['type'], array( 'warning', 'error', 'success' ) );
		$this->assertSame( 0, $this->count_matching_key( $this->site_url_for( '/plain-gone/' ) ) );
		$this->assertSame( 1, $this->count_matching_key( $this->site_url_for( '/wild/*/gone/' ) ) );
	}

	/**
	 * Bulk operations larger than BULK_CHUNK_SIZE should still affect every selected row.
	 *
	 * @return void
	 */
	public function test_bulk_delete_processes_more_ids_than_chunk_size() {
		$ids   = array();
		$total = MCLV_410_Plugin::BULK_CHUNK_SIZE + 25;

		for ( $i = 1; $i <= $total; $i++ ) {
			$ids[] = $this->insert_link_row( $this->site_url_for( '/chunk-' . $i . '/' ) );
		}

		$result = $this->submit_settings_form(
			array_merge(
				$this->form_fields( 'delete_regular' ),
				array( 'regular_links_to_remove' => $ids )
			)
		);

		$this->assertSame( 'success', $result['notice']['type'] );
		$this->assertSame( 0, $this->count_rows( 0 ) );
	}

	/**
	 * Bulk promotion should also succeed across chunk boundaries.
	 *
	 * @return void
	 */
	public function test_bulk_promote_processes_more_ids_than_chunk_size() {
		$ids   = array();
		$total = MCLV_410_Plugin::BULK_CHUNK_SIZE + 10;

		for ( $i = 1; $i <= $total; $i++ ) {
			$ids[] = $this->insert_link_row( $this->site_url_for( '/promote-chunk-' . $i . '/' ), true );
		}

		$result = $this->submit_settings_form(
			array_merge(
				$this->form_fields( 'promote_404s' ),
				array( 'add_404s' => $ids )
			)
		);

		$this->assertSame( 'success', $result['notice']['type'] );
		$this->assertSame( $total, $this->count_rows( 0 ) );
		$this->assertSame( 0, $this->count_rows( 1 ) );
	}

	/**
	 * A large checkbox payload that still includes mclv_410_action must be processed.
	 *
	 * This is the regression case for the max_input_vars silent-reload bug: the
	 * action field is submitted independently of which button was clicked.
	 *
	 * @return void
	 */
	public function test_large_selection_with_hidden_action_field_is_processed() {
		$ids = array();
		for ( $i = 1; $i <= 50; $i++ ) {
			$ids[] = $this->insert_link_row( $this->site_url_for( '/bulk-action-' . $i . '/' ), true );
		}

		$post             = $this->form_fields( 'promote_404s' );
		$post['add_404s'] = $ids;

		// Simulate a crowded POST body without dropping the hidden action field.
		for ( $i = 0; $i < 1200; $i++ ) {
			$post[ 'unused_field_' . $i ] = '1';
		}

		$result = $this->submit_settings_form( $post );

		$this->assertSame( 'success', $result['notice']['type'] );
		$this->assertSame( 50, $this->count_rows( 0 ) );
	}

	/**
	 * If the hidden action field is missing, the request must not mutate data.
	 *
	 * @return void
	 */
	public function test_missing_hidden_action_field_does_not_change_rows() {
		$id = $this->insert_link_row( $this->site_url_for( '/keep-me/' ), true );

		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_POST                     = array(
			'_wpnonce' => wp_create_nonce( MCLV_410_Plugin::NONCE_ACTION ),
			'add_404s' => array( $id ),
		);

		$this->plugin->handle_settings_form_submissions();

		$this->assertSame( 1, $this->count_rows( 1 ) );
		$this->assertSame( 0, $this->count_rows( 0 ) );
	}

	/**
	 * Settings forms must emit the nonce and action field before checkbox lists.
	 *
	 * @return void
	 */
	public function test_settings_markup_places_action_field_before_checkboxes() {
		$this->insert_link_row( $this->site_url_for( '/listed/' ) );
		$this->insert_link_row( $this->site_url_for( '/listed-wild/*' ) );
		$this->insert_link_row( $this->site_url_for( '/listed-404/' ), true );

		ob_start();
		$this->plugin->settings_page();
		$html = ob_get_clean();

		$this->assertNotFalse( strpos( $html, 'name="mclv_410_action" value="delete_regular"' ) );
		$this->assertLessThan(
			strpos( $html, 'name="regular_links_to_remove[]"' ),
			strpos( $html, 'name="mclv_410_action" value="delete_regular"' )
		);
		$this->assertLessThan(
			strpos( $html, 'name="wildcard_links_to_remove[]"' ),
			strpos( $html, 'name="mclv_410_action" value="delete_wildcard"' )
		);
		$this->assertLessThan(
			strpos( $html, 'name="add_404s[]"' ),
			strpos( $html, 'name="mclv_410_action" value="promote_404s"' )
		);
		$this->assertLessThan(
			strpos( $html, 'name="regular_links_to_remove[]"' ),
			strpos( $html, 'name="_wpnonce"' )
		);
	}

	/**
	 * Count rows for a specific key.
	 *
	 * @param string $key URL key.
	 * @return int
	 */
	private function count_matching_key( $key ) {
		global $wpdb;

		return (int) $this->plugin_get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$this->table} WHERE gone_key = %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$key
			)
		);
	}
}
