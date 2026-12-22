<?php
/**
 * Post/Redirect/Get tests for admin form submissions.
 *
 * @package MCLV_410_Plugin
 */

/**
 * Tests that successful and failed submissions redirect back to settings.
 */
class Test_MCLV_410_Admin_PRG extends MCLV_410_Test_Case {

	/**
	 * A successful submission should redirect to the settings page.
	 *
	 * @return void
	 */
	public function test_successful_submission_redirects_to_settings() {
		$result = $this->submit_settings_form(
			array_merge(
				$this->form_fields( 'add_manual_urls' ),
				array( 'links_to_add' => $this->site_url_for( '/prg-success/' ) )
			)
		);

		$this->assertNotEmpty( $result['location'] );
		$this->assertStringContainsString( 'page=mclv_410_settings', $result['location'] );
		$this->assertStringContainsString( 'plugins.php', $result['location'] );
		$this->assertSame( 'success', $result['notice']['type'] );
	}

	/**
	 * Failed submissions should still redirect so a reload cannot resubmit POST.
	 *
	 * @return void
	 */
	public function test_failed_submission_also_redirects() {
		$result = $this->submit_settings_form(
			array_merge(
				$this->form_fields( 'add_manual_urls' ),
				array( 'links_to_add' => '' )
			)
		);

		$this->assertNotEmpty( $result['location'] );
		$this->assertStringContainsString( 'page=mclv_410_settings', $result['location'] );
		$this->assertSame( 'error', $result['notice']['type'] );
	}

	/**
	 * Redirects should preserve the current pagination arguments.
	 *
	 * @return void
	 */
	public function test_redirect_preserves_pagination_arguments() {
		$result = $this->submit_settings_form(
			array_merge(
				$this->form_fields( 'set_max_404s' ),
				array(
					'max_404_list_length' => '25',
					'mclv_410_page'       => '3',
					'mclv_wild_page'      => '2',
					'mclv_404_page'       => '4',
				)
			)
		);

		$this->assertStringContainsString( 'mclv_410_page=3', $result['location'] );
		$this->assertStringContainsString( 'mclv_wild_page=2', $result['location'] );
		$this->assertStringContainsString( 'mclv_404_page=4', $result['location'] );
	}

	/**
	 * Notices should be consumed once after the redirect.
	 *
	 * @return void
	 */
	public function test_notice_is_consumed_once() {
		$result = $this->submit_settings_form(
			array_merge(
				$this->form_fields( 'set_max_404s' ),
				array( 'max_404_list_length' => '10' )
			)
		);

		$second = $this->invoke_plugin_method( 'consume_notice' );

		$this->assertIsArray( $result['notice'] );
		$this->assertNull( $second );
	}
}
