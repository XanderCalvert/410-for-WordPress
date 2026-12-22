<?php
/**
 * Nonce and capability tests for admin form submissions.
 *
 * @package MCLV_410_Plugin
 */

/**
 * Tests manage_options and nonce enforcement.
 */
class Test_MCLV_410_Admin_Security extends MCLV_410_Test_Case {

	/**
	 * Users without manage_options must not be able to change plugin data.
	 *
	 * @return void
	 */
	public function test_subscriber_cannot_submit_settings_forms() {
		$subscriber = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		wp_set_current_user( $subscriber );

		$this->insert_link_row( $this->site_url_for( '/protected/' ) );

		$result = $this->submit_settings_form(
			array_merge(
				$this->form_fields( 'delete_regular' ),
				array( 'regular_links_to_remove' => array( 1 ) )
			)
		);

		$this->assertSame( 'error', $result['notice']['type'] );
		$this->assertStringContainsString( 'permission', $result['notice']['message'] );
		$this->assertSame( 1, $this->count_rows( 0 ) );
	}

	/**
	 * An invalid nonce must reject the submission.
	 *
	 * @return void
	 */
	public function test_invalid_nonce_is_rejected() {
		$id = $this->insert_link_row( $this->site_url_for( '/nonce-protected/' ) );

		$result = $this->submit_settings_form(
			array(
				'_wpnonce'                => 'not-a-valid-nonce',
				'mclv_410_action'         => 'delete_regular',
				'regular_links_to_remove' => array( $id ),
			)
		);

		$this->assertSame( 'error', $result['notice']['type'] );
		$this->assertSame( 1, $this->count_rows( 0 ) );
	}

	/**
	 * A missing nonce must reject the submission.
	 *
	 * @return void
	 */
	public function test_missing_nonce_is_rejected() {
		$id = $this->insert_link_row( $this->site_url_for( '/nonce-missing/' ) );

		$result = $this->submit_settings_form(
			array(
				'mclv_410_action'         => 'delete_regular',
				'regular_links_to_remove' => array( $id ),
			)
		);

		$this->assertSame( 'error', $result['notice']['type'] );
		$this->assertSame( 1, $this->count_rows( 0 ) );
	}

	/**
	 * Administrators with a valid nonce can submit forms.
	 *
	 * @return void
	 */
	public function test_administrator_with_valid_nonce_can_delete() {
		$id = $this->insert_link_row( $this->site_url_for( '/admin-delete/' ) );

		$result = $this->submit_settings_form(
			array_merge(
				$this->form_fields( 'delete_regular' ),
				array( 'regular_links_to_remove' => array( $id ) )
			)
		);

		$this->assertSame( 'success', $result['notice']['type'] );
		$this->assertSame( 0, $this->count_rows( 0 ) );
	}

	/**
	 * GET requests must not process form actions.
	 *
	 * @return void
	 */
	public function test_get_requests_are_ignored() {
		$id = $this->insert_link_row( $this->site_url_for( '/get-ignored/' ) );

		$_SERVER['REQUEST_METHOD'] = 'GET';
		$_POST                     = array_merge(
			$this->form_fields( 'delete_regular' ),
			array( 'regular_links_to_remove' => array( $id ) )
		);

		$this->plugin->handle_settings_form_submissions();

		$this->assertSame( 1, $this->count_rows( 0 ) );
	}
}
