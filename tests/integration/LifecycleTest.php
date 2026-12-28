<?php
/**
 * @package GravityOps\Folders4Gravity
 */

/**
 * Boot, the overview and uninstall inside real WordPress, Gravity Forms and GravityView.
 */
class LifecycleTest extends FoldersTestCase {

	public function test_both_add_ons_boot() {
		$this->assertSame( 'folders-4-gravity/folders-4-gravity.php', FOLDERS_4_GRAVITY_BASENAME );
		$registered = GFAddOn::get_registered_addons();
		$this->assertContains( 'Gravity_Ops_Form_Folders', $registered );
		$this->assertContains( 'Gravity_Ops_Views_Folders', $registered );
	}

	public function test_the_overview_counts_filed_and_unfiled_items() {
		$this->create_folder( 'Forms', self::FORM_FOLDERS, [ $this->create_form(), $this->create_form() ] );
		$this->create_form();
		$this->create_folder( 'Views', self::VIEW_FOLDERS, [ $this->create_view() ] );
		$html = $this->capture( [ gravity_ops_form_folders(), 'gops_render_overview' ] );
		foreach ( [ 'Total Folders' => 2, 'Forms (filed)' => 2, 'Forms (unfiled)' => 1, 'Views (filed)' => 1, 'Views (unfiled)' => 0 ] as $label => $count ) {
			$this->assertMatchesRegularExpression( '/' . preg_quote( $label, '/' ) . '<\/h3><p[^>]*>' . $count . '</', $html );
		}
	}

	private function log_in_administrator() {
		$user = self::factory()->user->create_and_get( [ 'role' => 'administrator' ] );
		grant_super_admin( $user->ID );
		wp_set_current_user( $user->ID );
	}

	/**
	 * The Forms -> Settings -> Uninstall page, after pressing an add-on's button when one is given.
	 */
	private function uninstall_page( $add_on = '' ) {
		$_GET = [
			'page'    => 'gf_settings',
			'subview' => 'uninstall',
		];
		if ( $add_on ) {
			$_POST    = [
				'uninstall_addon'    => 'uninstall',
				'addon'              => $add_on,
				'gf_addon_uninstall' => wp_create_nonce( 'uninstall' ),
			];
			$_REQUEST = $_POST;
		}
		require_once GFCommon::get_base_path() . '/settings.php';
		try {
			return $this->capture( [ 'GFSettings', 'settings_uninstall_page' ] );
		} finally {
			$_POST = [];
		}
	}

	private function folder_count() {
		global $wpdb;

		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM $wpdb->term_taxonomy WHERE taxonomy LIKE 'go\\_f4g\\_%'" );
	}

	public function test_the_uninstall_page_lists_the_plugin_once_and_names_both_kinds_of_folders() {
		$this->log_in_administrator();
		$html = html_entity_decode( $this->uninstall_page(), ENT_QUOTES );

		$this->assertSame( 1, substr_count( $html, 'aria-label="Uninstall Folders4Gravity"' ) );
		$this->assertStringNotContainsString( 'Uninstall View Folders', $html );
		foreach ( [ 'This operation', 'data-dialog-confirm="Warning! This operation' ] as $start ) {
			$this->assertStringContainsString( $start . ' deletes ALL form folders and ALL View folders, and turns Folders4Gravity off. Your forms, entries and Views are not deleted.', $html );
		}
	}

	public function test_the_right_to_uninstall_is_still_needed() {
		$this->log_in_with( 'gravityforms_edit_forms', 'gravityforms_uninstall' );
		$this->assertStringNotContainsString( 'Uninstall Folders4Gravity', $this->uninstall_page() );
		$this->log_in_with( 'gravityforms_edit_forms', 'go_folders_4_gravity_uninstall' );
		$this->assertStringContainsString( 'Uninstall Folders4Gravity', $this->uninstall_page() );
	}

	public function test_uninstall_removes_folders_and_options_and_keeps_forms_and_views() {
		global $wpdb;
		$this->log_in_administrator();
		$forms = [ $this->create_form(), $this->create_form() ];
		$view  = $this->create_view();
		$this->create_folder( 'Forms', self::FORM_FOLDERS, $forms );
		update_term_meta( $this->create_folder( 'Views', self::VIEW_FOLDERS, [ $view ] ), 'go_f4g_view_order', [ $view ] );
		GFFormsModel::trash_form( $forms[1] );
		$category = self::factory()->category->create( [ 'name' => 'News' ] );
		foreach ( [ 'folder_order', 'views_folder_order', 'rating_asked', 'review_started_at' ] as $option ) {
			update_option( "go_f4g_$option", [ 1 ] );
		}
		foreach ( [ 'forms-folders', 'gv-views-folders' ] as $slug ) {
			update_option( "gravityformsaddon_go_f4g_{$slug}_version", '1.0.0' );
		}
		update_option( 'active_plugins', [ 'other/other.php', FOLDERS_4_GRAVITY_BASENAME ] );
		$stored = [ GFAPI::get_form( $forms[0] ), get_post( $view ), get_post_meta( $view ) ];

		$this->uninstall_page( 'Folders4Gravity' );

		$this->assertSame( [ 'other/other.php' ], array_values( get_option( 'active_plugins' ) ) );
		$this->assertSame( [], $wpdb->get_col( "SELECT option_name FROM $wpdb->options WHERE option_name LIKE 'gravityformsaddon\\_go\\_f4g\\_%'" ) );
		GFFormsModel::flush_current_forms();
		$this->assertEquals( $stored, [ GFAPI::get_form( $forms[0] ), get_post( $view ), get_post_meta( $view ) ] );
		$this->assertSame( '1', GFFormsModel::get_form( $forms[1], true )->is_trash );
		$this->assertSame( [], $wpdb->get_col( "SELECT option_name FROM $wpdb->options WHERE option_name LIKE 'go\\_f4g\\_%'" ) );
		$this->assertSame( '0', $wpdb->get_var( "SELECT COUNT(*) FROM $wpdb->term_taxonomy WHERE taxonomy LIKE 'go\\_f4g\\_%'" ) );
		$this->assertSame( '0', $wpdb->get_var( "SELECT COUNT(*) FROM $wpdb->termmeta WHERE meta_key LIKE 'go\\_f4g\\_%'" ) );
		$this->assertSame( 'News', get_term( $category )->name );
		$this->assertSame( 'publish', get_post_status( $view ) );
		$this->assertCount( 1, GFAPI::get_form( $forms[0] )['fields'] );
	}

	public function test_uninstall_removes_the_view_folders_left_from_when_gravityview_was_on() {
		$this->log_in_administrator();
		$this->create_folder( 'Views', self::VIEW_FOLDERS, [ $this->create_view() ] );
		// The plugin registers this only while GravityView is active.
		unregister_taxonomy( self::VIEW_FOLDERS );

		$this->uninstall_page( 'Folders4Gravity' );

		$this->assertSame( 0, $this->folder_count() );
	}

	/**
	 * @group ms-required
	 */
	public function test_on_a_network_only_this_sites_folders_go() {
		$this->log_in_administrator();
		$other = self::factory()->blog->create();
		switch_to_blog( $other );
		wp_insert_term( 'Elsewhere', self::FORM_FOLDERS );
		restore_current_blog();
		$this->create_folder( 'Forms', self::FORM_FOLDERS, [] );
		update_site_option( 'active_sitewide_plugins', [ FOLDERS_4_GRAVITY_BASENAME => time() ] );

		$this->assertStringContainsString( 'ALL View folders of this site, and turns Folders4Gravity off on every site of the network.', $this->uninstall_page() );
		$this->uninstall_page( 'Folders4Gravity' );

		$this->assertSame( [], get_site_option( 'active_sitewide_plugins' ) );
		$this->assertSame( 0, $this->folder_count() );
		switch_to_blog( $other );
		$this->assertSame( 1, $this->folder_count() );
		restore_current_blog();
	}
}
