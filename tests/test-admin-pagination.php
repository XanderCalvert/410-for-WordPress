<?php
/**
 * Admin pagination tests.
 *
 * @package MCLV_410_Plugin
 */

/**
 * Tests admin list pagination and the per-page filter.
 */
class Test_MCLV_410_Admin_Pagination extends MCLV_410_Test_Case {

	/**
	 * Default pagination should use 100 rows per page.
	 *
	 * @return void
	 */
	public function test_default_per_page_is_100() {
		$this->assertSame( 100, $this->invoke_plugin_method( 'per_page' ) );
	}

	/**
	 * The mclv_410_admin_per_page filter should change page size.
	 *
	 * @return void
	 */
	public function test_per_page_filter_is_honoured() {
		add_filter(
			'mclv_410_admin_per_page',
			static function () {
				return 2;
			}
		);

		$this->assertSame( 2, $this->invoke_plugin_method( 'per_page' ) );

		for ( $i = 1; $i <= 5; $i++ ) {
			$this->insert_link_row( $this->site_url_for( '/page-' . $i . '/' ) );
		}

		$page_one = $this->invoke_plugin_method( 'get_links_page', false, 1, 2 );
		$page_two = $this->invoke_plugin_method( 'get_links_page', false, 2, 2 );

		$this->assertSame( 5, $page_one->total );
		$this->assertSame( 3, $page_one->total_pages );
		$this->assertCount( 2, $page_one->items );
		$this->assertCount( 2, $page_two->items );
		$this->assertSame( 2, $page_two->page );
	}

	/**
	 * Invalid or oversized page numbers should be clamped into range.
	 *
	 * @return void
	 */
	public function test_page_numbers_are_clamped() {
		add_filter(
			'mclv_410_admin_per_page',
			static function () {
				return 2;
			}
		);

		for ( $i = 1; $i <= 3; $i++ ) {
			$this->insert_link_row( $this->site_url_for( '/clamp-' . $i . '/' ) );
		}

		$too_high = $this->invoke_plugin_method( 'get_links_page', false, 99, 2 );
		$too_low  = $this->invoke_plugin_method( 'get_links_page', false, 0, 2 );

		$this->assertSame( 2, $too_high->page );
		$this->assertSame( 1, $too_low->page );
	}

	/**
	 * Regular URLs, wildcards, and 404s should paginate independently.
	 *
	 * @return void
	 */
	public function test_sections_paginate_independently() {
		$this->insert_link_row( $this->site_url_for( '/regular/' ) );
		$this->insert_link_row( $this->site_url_for( '/wild/*' ) );
		$this->insert_link_row( $this->site_url_for( '/logged/' ), true );

		$regular  = $this->invoke_plugin_method( 'get_links_page', false, 1, 100 );
		$wildcard = $this->invoke_plugin_method( 'get_links_page', true, 1, 100 );
		$logged   = $this->invoke_plugin_method( 'get_404s_page', 1, 100 );

		$this->assertSame( 1, $regular->total );
		$this->assertSame( 1, $wildcard->total );
		$this->assertSame( 1, $logged->total );
		$this->assertSame( $this->site_url_for( '/regular/' ), $regular->items[0]->gone_key );
		$this->assertSame( $this->site_url_for( '/wild/*' ), $wildcard->items[0]->gone_key );
		$this->assertSame( $this->site_url_for( '/logged/' ), $logged->items[0]->gone_key );
	}

	/**
	 * Pagination controls should appear when a filtered page size is exceeded.
	 *
	 * @return void
	 */
	public function test_settings_page_renders_pagination_links() {
		add_filter(
			'mclv_410_admin_per_page',
			static function () {
				return 1;
			}
		);

		$this->insert_link_row( $this->site_url_for( '/alpha/' ) );
		$this->insert_link_row( $this->site_url_for( '/bravo/' ) );

		ob_start();
		$this->plugin->settings_page();
		$html = ob_get_clean();

		$this->assertStringContainsString( 'mclv_410_page=2', $html );
		$this->assertStringContainsString( 'Page 1 of 2', $html );
	}

	/**
	 * A zero or negative filtered page size should be treated as 1.
	 *
	 * @return void
	 */
	public function test_per_page_filter_cannot_drop_below_one() {
		add_filter(
			'mclv_410_admin_per_page',
			static function () {
				return 0;
			}
		);

		$this->assertSame( 1, $this->invoke_plugin_method( 'per_page' ) );
	}
}
