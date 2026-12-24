<?php
/**
 * @package GravityOps\Folders4Gravity
 */

/**
 * What each View-folder action does to real Views and folders.
 */
class ViewFoldersTest extends FoldersTestCase {

	public function set_up() {
		parent::set_up();
		$this->log_in_view_manager();
	}

	public function test_a_folder_is_created_renamed_and_deleted() {
		$this->assertTrue( $this->request( 'create_view_folder', 'create_view_folder', [ 'folderName' => 'Boards' ] )['success'] );
		$folder = get_term_by( 'name', 'Boards', self::VIEW_FOLDERS )->term_id;
		$this->assertTrue( $this->request( 'rename_view_folder', 'rename_view_folder', [ 'folderID' => $folder, 'folderName' => 'Tables' ] )['success'] );
		$this->assertSame( 'Tables', get_term( $folder )->name );
		$this->assertTrue( $this->request( 'delete_view_folder', 'delete_view_folder', [ 'folderID' => $folder ] )['success'] );
		$this->assertNull( get_term( $folder, self::VIEW_FOLDERS ) );
	}

	public function test_form_folders_are_out_of_reach() {
		$folder = $this->create_folder( 'Forms' );
		$this->assertFalse( $this->request( 'rename_view_folder', 'rename_view_folder', [ 'folderID' => $folder, 'folderName' => 'x' ] )['success'] );
		$this->assertFalse( $this->request( 'delete_view_folder', 'delete_view_folder', [ 'folderID' => $folder ] )['success'] );
		$this->assertSame( 'Forms', get_term( $folder )->name );
	}

	public function test_views_move_between_folders_and_out() {
		$view   = $this->create_view();
		$folder = $this->create_folder( 'Folder', self::VIEW_FOLDERS );
		$this->assertTrue( $this->request( 'assign_views_to_folder', 'assign_view', [ 'viewIDs' => [ $view ], 'folderID' => $folder ] )['success'] );
		$this->assertSame( [ $folder ], $this->folders_of( $view, self::VIEW_FOLDERS ) );
		$this->assertTrue( $this->request( 'remove_view_from_folder', 'remove_view', [ 'viewID' => $view ] )['success'] );
		$this->assertSame( [], $this->folders_of( $view, self::VIEW_FOLDERS ) );
	}

	public function test_trashing_a_view_takes_it_out_of_its_folder() {
		$view = $this->create_view();
		$this->create_folder( 'Folder', self::VIEW_FOLDERS, [ $view ] );
		$this->assertTrue( $this->request( 'trash_view', 'trash_view', [ 'viewID' => $view ] )['success'] );
		$this->assertSame( 'trash', get_post_status( $view ) );
		$this->assertSame( [], $this->folders_of( $view, self::VIEW_FOLDERS ) );
	}

	public function test_assigning_to_a_deleted_folder_leaves_the_view_where_it_is() {
		$view_id = $this->create_view();
		$folder  = $this->create_folder( 'Kept', self::VIEW_FOLDERS, [ $view_id ] );
		$deleted = $this->create_folder( 'Deleted', self::VIEW_FOLDERS );
		wp_delete_term( $deleted, self::VIEW_FOLDERS );
		$this->assertFalse( $this->request( 'assign_views_to_folder', 'assign_view', [ 'viewIDs' => [ $view_id ], 'folderID' => $deleted ] )['success'] );
		$this->assertSame( [ $folder ], $this->folders_of( $view_id, self::VIEW_FOLDERS ) );
	}

	public function test_only_views_the_user_may_delete_can_be_trashed() {
		$page = self::factory()->post->create( [ 'post_type' => 'page' ] );
		$this->assertFalse( $this->request( 'trash_view', 'trash_view', [ 'viewID' => $page ] )['success'] );
		$this->assertSame( 'publish', get_post_status( $page ) );

		$view   = $this->create_view();
		$folder = $this->create_folder( 'Folder', self::VIEW_FOLDERS, [ $view ] );
		$this->log_in_with( 'unfiltered_html', 'edit_gravityviews' );
		$this->assertFalse( $this->request( 'trash_view', 'trash_view', [ 'viewID' => $view ] )['success'] );
		$this->assertSame( 'publish', get_post_status( $view ) );
		$this->assertSame( [ $folder ], $this->folders_of( $view, self::VIEW_FOLDERS ) );
	}

	public function test_a_clone_is_a_draft_of_the_current_user_with_the_same_configuration() {
		$fields = [
			'directory_table-columns' => [
				'a' => [
					'id'      => 'custom',
					'content' => 'Path C:\\forms and "quotes" and \\d+',
				],
			],
		];
		$view   = $this->create_view( [ 'post_title' => 'Tom\'s \\ View' ] );
		update_post_meta( $view, '_gravityview_directory_fields', wp_slash( $fields ) );
		update_post_meta( $view, '_gravityview_directory_widgets', wp_slash( [ 'search_fields' => '[{"label":"Say \\"hi\\""}]' ] ) );
		$folder = $this->create_folder( 'Folder', self::VIEW_FOLDERS, [ $view ] );
		$title  = get_post( $view )->post_title;

		$this->assertTrue( $this->request( 'clone_view', 'clone_view', [ 'viewID' => $view, 'folderID' => $folder ] )['success'] );

		$copy = array_values( array_diff( array_map( 'intval', get_objects_in_term( $folder, self::VIEW_FOLDERS ) ), [ $view ] ) )[0];
		$this->assertSame( 'draft', get_post_status( $copy ) );
		$this->assertSame( get_current_user_id(), (int) get_post( $copy )->post_author );
		$this->assertSame( $title . ' (Copy)', get_post( $copy )->post_title );
		$this->assertSame( $fields, get_post_meta( $copy, '_gravityview_directory_fields', true ) );
		$this->assertSame( [ [ 'label' => 'Say "hi"' ] ], json_decode( get_post_meta( $copy, '_gravityview_directory_widgets', true )['search_fields'], true ) );
	}

	public function test_only_views_can_be_cloned() {
		$page = self::factory()->post->create( [ 'post_type' => 'page' ] );
		$this->assertFalse( $this->request( 'clone_view', 'clone_view', [ 'viewID' => $page ] )['success'] );
		$this->assertCount( 1, get_posts( [ 'post_type' => 'page', 'post_status' => 'any' ] ) );
	}

	public function test_the_saved_order_is_the_order_shown() {
		$views  = [ $this->create_view(), $this->create_view(), $this->create_view() ];
		$order  = [ $views[1], $views[2], $views[0] ];
		$folder = $this->create_folder( 'First', self::VIEW_FOLDERS, $views );
		$last   = $this->create_folder( 'Last', self::VIEW_FOLDERS );
		$this->assertTrue( $this->request( 'save_view_order', 'save_view_order', [ 'folder_id' => $folder, 'order' => $order ] )['success'] );
		$this->assertTrue( $this->request( 'save_views_folder_order', 'save_views_folder_order', [ 'order' => [ $last, $folder ] ] )['success'] );

		preg_match_all( '/<tr data-view-id="(\d+)"/', $this->page( $folder ), $shown );
		$this->assertSame( $order, array_map( 'intval', $shown[1] ) );
		preg_match_all( '/gf-folder-item" data-folder-id="(\d+)"/', $this->page(), $shown );
		$this->assertSame( [ $last, $folder ], array_map( 'intval', $shown[1] ) );
	}

	private function page( $folder = 0 ) {
		$_GET = $folder ? [
			'folder_id'         => (string) $folder,
			'view_folder_nonce' => wp_create_nonce( 'view_folder' ),
		] : [];
		return $this->capture( [ gravity_ops_views_folders(), 'view_folders_page' ] );
	}

	public function test_names_and_titles_are_printed_escaped() {
		global $wpdb;
		$views  = [ $this->create_view(), $this->create_view() ];
		update_post_meta( $views[0], '_gravityview_template_settings', [ 'is_secure' => '1' ] );
		$folder = $this->create_folder( 'Folder', self::VIEW_FOLDERS, [ $views[0] ] );
		$wpdb->update( $wpdb->terms, [ 'name' => 'Folder <img src=x>' ], [ 'term_id' => $folder ] );
		clean_term_cache( $folder, self::VIEW_FOLDERS );
		foreach ( $views as $view ) {
			$wpdb->update( $wpdb->posts, [ 'post_title' => 'View <script>alert(1)</script>' ], [ 'ID' => $view ] );
			clean_post_cache( $view );
		}
		$pages = [ $this->page(), $this->page( $folder ), $this->capture( [ gravity_ops_views_folders(), 'dashboard_widget' ] ) ];
		foreach ( $pages as $html ) {
			$this->assertStringContainsString( 'Folder &lt;img', $html );
			$this->assertStringNotContainsString( '<img src=x', $html );
			$this->assertStringNotContainsString( '<script>alert', $html );
		}
		$this->assertStringContainsString( 'View &lt;script&gt;', $pages[0] );
		$this->assertStringContainsString( 'secret=', $pages[1] );
	}

	public function test_the_pages_need_the_view_capability() {
		$this->log_in_with( 'gravityforms_edit_forms' );
		$this->expectException( WPDieException::class );
		$this->page();
	}
}
