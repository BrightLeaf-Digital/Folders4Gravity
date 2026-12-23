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

	public function test_uninstall_removes_folders_and_options_and_keeps_forms_and_views() {
		global $wpdb;
		$forms = [ $this->create_form(), $this->create_form() ];
		$view  = $this->create_view();
		$this->create_folder( 'Forms', self::FORM_FOLDERS, $forms );
		update_term_meta( $this->create_folder( 'Views', self::VIEW_FOLDERS, [ $view ] ), 'go_f4g_view_order', [ $view ] );
		GFFormsModel::trash_form( $forms[1] );
		$category = self::factory()->category->create( [ 'name' => 'News' ] );
		foreach ( [ 'folder_order', 'views_folder_order', 'rating_asked', 'review_started_at' ] as $option ) {
			update_option( "go_f4g_$option", [ 1 ] );
		}

		gravity_ops_form_folders()->uninstall();
		gravity_ops_views_folders()->uninstall();

		$this->assertSame( [], $wpdb->get_col( "SELECT option_name FROM $wpdb->options WHERE option_name LIKE 'go\\_f4g\\_%'" ) );
		$this->assertSame( '0', $wpdb->get_var( "SELECT COUNT(*) FROM $wpdb->term_taxonomy WHERE taxonomy LIKE 'go\\_f4g\\_%'" ) );
		$this->assertSame( '0', $wpdb->get_var( "SELECT COUNT(*) FROM $wpdb->termmeta WHERE meta_key LIKE 'go\\_f4g\\_%'" ) );
		$this->assertSame( 'News', get_term( $category )->name );
		$this->assertSame( 'publish', get_post_status( $view ) );
		$this->assertCount( 1, GFAPI::get_form( $forms[0] )['fields'] );
	}
}
