<?php
/**
 * @package GravityOps\Folders4Gravity
 */

/**
 * What each form-folder action does to real forms and folders.
 */
class FormFoldersTest extends FoldersTestCase {

	public function set_up() {
		parent::set_up();
		$this->log_in_with( 'gform_full_access' );
	}

	public function test_a_folder_is_created_renamed_and_deleted() {
		$this->assertTrue( $this->request( 'create_folder', 'create_folder', [ 'folderName' => "Donors' <b>forms</b>" ] )['success'] );
		$folder = get_term_by( 'name', "Donors' forms", self::FORM_FOLDERS );
		$this->assertInstanceOf( WP_Term::class, $folder );

		$this->assertTrue( $this->request( 'rename_folder', 'rename_folder', [ 'folderID' => $folder->term_id, 'folderName' => 'Renamed' ] )['success'] );
		$this->assertSame( 'Renamed', get_term( $folder->term_id )->name );

		$this->assertTrue( $this->request( 'delete_folder', 'delete_folder', [ 'folderID' => $folder->term_id ] )['success'] );
		$this->assertNull( get_term( $folder->term_id, self::FORM_FOLDERS ) );
	}

	public function test_two_folders_cannot_share_a_name() {
		$this->create_folder( 'Donors' );
		$this->assertFalse( $this->request( 'create_folder', 'create_folder', [ 'folderName' => 'Donors' ] )['success'] );
	}

	public function test_only_form_folders_can_be_renamed_or_deleted() {
		$category = self::factory()->category->create( [ 'name' => 'News' ] );
		$this->assertFalse( $this->request( 'rename_folder', 'rename_folder', [ 'folderID' => $category, 'folderName' => 'Hijacked' ] )['success'] );
		$this->assertFalse( $this->request( 'delete_folder', 'delete_folder', [ 'folderID' => $category ] )['success'] );
		$this->assertSame( 'News', get_term( $category )->name );
	}

	public function test_only_an_empty_folder_can_be_deleted() {
		$form_id = $this->create_form();
		$folder  = $this->create_folder( 'Old', self::FORM_FOLDERS, [ $form_id ] );
		$this->assertStringNotContainsString( 'delete-folder-button', $this->page() );
		$this->assertFalse( $this->request( 'delete_folder', 'delete_folder', [ 'folderID' => $folder ] )['success'] );
		$this->assertSame( [ $folder ], $this->folders_of( $form_id ) );

		$this->request( 'remove_form_from_folder', 'remove_form', [ 'formID' => $form_id ] );
		$this->assertStringContainsString( 'delete-folder-button', $this->page() );
		$this->assertTrue( $this->request( 'delete_folder', 'delete_folder', [ 'folderID' => $folder ] )['success'] );
		$this->assertSame( '0', (string) GFFormsModel::get_form( $form_id )->is_trash );
	}

	public function test_forms_move_between_folders_and_out() {
		$forms = [ $this->create_form(), $this->create_form() ];
		$first = $this->create_folder( 'First', self::FORM_FOLDERS, $forms );
		$next  = $this->create_folder( 'Next' );
		$this->assertTrue( $this->request( 'assign_forms_to_folder', 'assign_form', [ 'formIDs' => $forms, 'folderID' => $next ] )['success'] );
		foreach ( $forms as $form_id ) {
			$this->assertSame( [ $next ], $this->folders_of( $form_id ) );
		}
		$this->assertSame( [], get_objects_in_term( $first, self::FORM_FOLDERS ) );

		$this->assertTrue( $this->request( 'remove_form_from_folder', 'remove_form', [ 'formID' => $forms[0] ] )['success'] );
		$this->assertSame( [], $this->folders_of( $forms[0] ) );
		$this->assertSame( [ $next ], $this->folders_of( $forms[1] ) );
	}

	public function test_assigning_to_a_deleted_folder_leaves_the_form_where_it_is() {
		$form_id = $this->create_form();
		$folder  = $this->create_folder( 'Kept', self::FORM_FOLDERS, [ $form_id ] );
		$deleted = $this->create_folder( 'Deleted', self::FORM_FOLDERS );
		wp_delete_term( $deleted, self::FORM_FOLDERS );
		$this->assertFalse( $this->request( 'assign_forms_to_folder', 'assign_form', [ 'formIDs' => [ $form_id ], 'folderID' => $deleted ] )['success'] );
		$this->assertSame( [ $folder ], $this->folders_of( $form_id, self::FORM_FOLDERS ) );
	}

	public function test_trashing_a_form_takes_it_out_of_its_folder_and_can_be_undone() {
		$form_id = $this->create_form();
		$this->create_folder( 'Folder', self::FORM_FOLDERS, [ $form_id ] );
		$this->assertTrue( $this->request( 'trash_form', 'trash_form', [ 'formID' => $form_id ] )['success'] );
		$this->assertSame( '1', (string) GFFormsModel::get_form( $form_id, true )->is_trash );
		$this->assertSame( [], $this->folders_of( $form_id ) );
		GFFormsModel::restore_form( $form_id );
		$this->assertCount( 1, GFAPI::get_form( $form_id )['fields'] );
	}

	public function test_a_form_that_cannot_be_trashed_stays_in_its_folder() {
		$form_id = $this->create_form();
		$folder  = $this->create_folder( 'Folder', self::FORM_FOLDERS, [ $form_id ] );
		GFFormsModel::trash_form( $form_id );
		$this->assertFalse( $this->request( 'trash_form', 'trash_form', [ 'formID' => $form_id ] )['success'], 'already in the trash' );
		$this->assertSame( [ $folder ], $this->folders_of( $form_id ) );
	}

	public function test_a_duplicate_lands_in_the_same_folder() {
		$form_id = $this->create_form();
		$folder  = $this->create_folder( 'Folder', self::FORM_FOLDERS, [ $form_id ] );
		$this->assertTrue( $this->request( 'duplicate_form', 'duplicate_form', [ 'formID' => $form_id, 'folderID' => $folder ] )['success'] );
		$in_folder = array_map( 'intval', get_objects_in_term( $folder, self::FORM_FOLDERS ) );
		$this->assertCount( 2, $in_folder );
		$copy = array_values( array_diff( $in_folder, [ $form_id ] ) )[0];
		$this->assertCount( 1, GFAPI::get_form( $copy )['fields'] );
	}

	public function test_the_saved_order_is_the_order_shown() {
		$forms = [ $this->create_form( 'One' ), $this->create_form( 'Two' ), $this->create_form( 'Three' ) ];
		$order = [ $forms[2], $forms[0], $forms[1] ];
		$first = $this->create_folder( 'First', self::FORM_FOLDERS, $forms );
		$last  = $this->create_folder( 'Last' );

		$this->assertTrue( $this->request( 'save_form_order', 'save_form_order', [ 'folder_id' => $first, 'order' => array_map( 'strval', $order ) ] )['success'] );
		$this->assertTrue( $this->request( 'save_folder_order', 'save_folder_order', [ 'order' => [ $last, $first ] ] )['success'] );

		$this->assertSame( $order, $this->ids_shown( 'data-form-id', $this->page( $first ), '<tr ' ) );
		$this->assertSame( [ $last, $first ], $this->ids_shown( 'data-folder-id', $this->page(), 'gf-folder-item" ' ) );
	}

	private function ids_shown( $attribute, $html, $before ) {
		preg_match_all( '/' . preg_quote( $before, '/' ) . $attribute . '="(\d+)"/', $html, $ids );
		return array_map( 'intval', $ids[1] );
	}

	/**
	 * Renders the folder list, or one folder.
	 */
	private function page( $folder = 0 ) {
		$_GET = $folder ? [
			'folder_id'         => (string) $folder,
			'view_folder_nonce' => wp_create_nonce( 'view_folder' ),
		] : [];
		return $this->capture( [ gravity_ops_form_folders(), 'form_folders_page' ] );
	}

	public function test_names_and_titles_are_printed_escaped() {
		$form_id = $this->create_form();
		$filed   = $this->create_form();
		foreach ( [ $form_id, $filed ] as $id ) {
			GFAPI::update_form_property( $id, 'title', 'Form <script>alert(1)</script>' );
			$form          = GFAPI::get_form( $id );
			$form['title'] = 'Form <script>alert(1)</script>';
			GFFormsModel::update_form_meta( $id, $form );
		}
		GFFormsModel::flush_current_forms();
		$folder = $this->create_folder( 'Folder', self::FORM_FOLDERS, [ $filed ] );
		$GLOBALS['wpdb']->update( $GLOBALS['wpdb']->terms, [ 'name' => 'Folder <img src=x>' ], [ 'term_id' => $folder ] );
		clean_term_cache( $folder, self::FORM_FOLDERS );

		$pages = [
			'list'   => $this->page(),
			'folder' => $this->page( $folder ),
			'widget' => $this->capture( [ gravity_ops_form_folders(), 'dashboard_widget' ] ),
		];
		foreach ( $pages as $name => $html ) {
			$this->assertStringContainsString( 'Folder &lt;img', $html, $name );
			$this->assertStringNotContainsString( '<img src=x', $html, $name );
			$this->assertStringNotContainsString( '<script>alert', $html, $name );
		}
		$this->assertSame( 1, substr_count( $pages['list'], 'Form &lt;script&gt;' ), 'the unfiled form is offered' );
		$this->assertSame( 2, substr_count( $pages['folder'], 'Form &lt;script&gt;' ) );
	}

	public function test_everyone_the_menu_is_shown_to_can_open_the_pages() {
		$form_id = $this->create_form( 'Filed' );
		$folder  = $this->create_folder( 'Folder', self::FORM_FOLDERS, [ $form_id ] );
		$this->log_in_with( 'gravityforms_edit_forms' );
		gravity_ops_form_folders()->register_menus();
		$item = array_values( array_filter( $GLOBALS['submenu']['gf_edit_forms'] ?? [], static fn( $item ) => 'Form Folders' === $item[0] ) );
		$this->assertCount( 1, $item );

		$this->assertStringContainsString( 'Folder', $this->page() );
		$html = $this->page( $folder );
		$this->assertStringContainsString( 'Filed', $html );
		$this->assertStringContainsString( 'remove_form_from_folder', $html );
		// Gravity Forms lets them edit forms, not copy or delete them.
		$this->assertStringNotContainsString( 'duplicate_form', $html );
		$this->assertStringNotContainsString( 'trash_form', $html );

		$this->log_in_with( 'gform_full_access' );
		$html = $this->page( $folder );
		$this->assertStringContainsString( 'duplicate_form', $html );
		$this->assertStringContainsString( 'trash_form', $html );
	}

	public function test_the_pages_are_closed_to_everyone_else() {
		$folder = $this->create_folder( 'Folder' );
		$this->log_in_with( 'edit_posts', 'edit_gravityviews', 'gravityforms_view_entries' );
		foreach ( [ 0, $folder ] as $page ) {
			try {
				$this->page( $page );
				$this->fail( 'The page was shown.' );
			} catch ( WPDieException $refusal ) {
				$this->assertStringContainsString( 'sufficient permissions', $refusal->getMessage() );
			}
		}
	}

	public function test_a_folder_page_needs_the_link_nonce() {
		$folder = $this->create_folder( 'Folder' );
		$_GET   = [
			'folder_id'         => (string) $folder,
			'view_folder_nonce' => 'nonsense',
		];
		$this->expectException( WPDieException::class );
		$this->capture( [ gravity_ops_form_folders(), 'form_folders_page' ] );
	}

	/**
	 * The dashboard widgets need the capability of the folder pages they link to.
	 *
	 * @dataProvider dashboard_people
	 *
	 * @param string[] $capabilities Capabilities.
	 * @param bool     $forms        Whether the form folders are shown.
	 * @param bool     $views        Whether the View folders are shown.
	 */
	public function test_dashboard_widgets_need_the_capability_of_their_page( $capabilities, $forms, $views ) {
		require_once ABSPATH . 'wp-admin/includes/dashboard.php';
		set_current_screen( 'dashboard' );
		$this->log_in_with( ...$capabilities );
		$GLOBALS['wp_meta_boxes'] = [];
		Gravity_Ops_Form_Folders::get_instance()->init_admin();
		Gravity_Ops_Views_Folders::get_instance()->init_admin();

		do_action( 'wp_dashboard_setup' );

		$widgets = array_keys( $GLOBALS['wp_meta_boxes']['dashboard']['normal']['core'] ?? [] );
		$this->assertSame( $forms, in_array( 'folders_4_gravity_dashboard_widget', $widgets, true ) );
		$this->assertSame( $views, in_array( 'folders_4_gravity_views_dashboard_widget', $widgets, true ) );
	}

	public function dashboard_people() {
		return [
			'full access'  => [ [ 'gform_full_access', 'edit_gravityviews', 'unfiltered_html' ], true, true ],
			'edits forms'  => [ [ 'gravityforms_edit_forms' ], true, false ],
			'edits Views'  => [ [ 'edit_gravityviews', 'unfiltered_html' ], false, true ],
			'only entries' => [ [ 'gravityforms_view_entries' ], false, false ],
			'subscriber'   => [ [], false, false ],
		];
	}
}
