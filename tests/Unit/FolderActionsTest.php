<?php
/**
 * @package GravityOps\Folders4Gravity
 */

/**
 * The admin-ajax actions: who is refused, and exactly what an accepted request writes.
 */
class FolderActionsTest extends UnitTestCase {

	/**
	 * A new action must be added to UnitTestCase::actions(), and so to every test here.
	 */
	public function test_every_registered_action_is_covered_and_none_is_public() {
		$hooks = array_values( preg_grep( '/^(wp_ajax_|admin_post_|rest_api_init)/', array_keys( $GLOBALS['f4gt_test']['hooks'] ) ) );
		$this->assertEqualsCanonicalizing( array_map( static fn( $action ) => "wp_ajax_go_f4g_$action", array_keys( self::actions() ) ), $hooks );
	}

	/**
	 * @dataProvider each_action
	 */
	public function test_an_allowed_request_makes_only_its_own_writes( $action, $nonce, array $post, array $writes ) {
		$this->log_in_manager();
		$this->assertTrue( $this->request( $action, $post, $nonce )->success );
		$this->assertSame( $writes, $GLOBALS['f4gt_test']['writes'] );
	}

	/**
	 * @dataProvider each_action
	 */
	public function test_a_missing_or_wrong_nonce_is_refused( $action, $nonce, array $post ) {
		$this->log_in_manager();
		foreach ( [ null, 'something-else' ] as $wrong ) {
			$response = $this->request( $action, $post, $wrong );
			$this->assert_refused( $response );
			$this->assertSame( 403, $response->status );
		}
	}

	/**
	 * @dataProvider each_action
	 */
	public function test_an_empty_request_is_refused( $action, $nonce ) {
		$this->log_in_manager();
		$this->assert_refused( $this->request( $action, [], $nonce ) );
	}

	/**
	 * @dataProvider capability_checks
	 */
	public function test_people_without_the_capability_are_refused( $action, array $wrong, array $right ) {
		[ $nonce, $post ] = self::actions()[ $action ];
		foreach ( [ [], $wrong ] as $capabilities ) {
			$this->log_in_with( ...$capabilities );
			$this->assert_refused( $this->request( $action, $post, $nonce ) );
		}
		foreach ( $right as $capability ) {
			$this->log_in_with( $capability );
			$this->assertTrue( $this->request( $action, $post, $nonce )->success, $capability );
		}
	}

	public function test_trashing_needs_a_view_the_user_may_delete() {
		$this->log_in_with( 'edit_gravityviews' );
		$this->assert_refused( $this->request( 'trash_view', [ 'viewID' => '20' ], 'trash_view' ) );
		$this->log_in_with( 'delete_post' );
		$this->assert_refused( $this->request( 'trash_view', [ 'viewID' => '20' ], 'trash_view' ) );
		$this->log_in_manager();
		$this->assert_refused( $this->request( 'trash_view', [ 'viewID' => '21' ], 'trash_view' ) );
	}

	public function capability_checks() {
		$forms = [ 'gform_full_access', 'gravityforms_edit_forms' ];
		$views = [ 'edit_gravityviews' ];
		return [
			'create_folder'           => [ 'create_folder', $views, $forms ],
			'assign_forms_to_folder'  => [ 'assign_forms_to_folder', $views, $forms ],
			'remove_form_from_folder' => [ 'remove_form_from_folder', $views, $forms ],
			'rename_folder'           => [ 'rename_folder', $views, $forms ],
			'delete_folder'           => [ 'delete_folder', $views, $forms ],
			// As on Gravity Forms' own form list.
			'duplicate_form'          => [ 'duplicate_form', [ 'gravityforms_edit_forms' ], [ 'gform_full_access', 'gravityforms_create_form' ] ],
			'trash_form'              => [ 'trash_form', [ 'gravityforms_edit_forms' ], [ 'gform_full_access', 'gravityforms_delete_forms' ] ],
			'save_form_order'         => [ 'save_form_order', $views, $forms ],
			'save_folder_order'       => [ 'save_folder_order', $views, $forms ],
			'create_view_folder'      => [ 'create_view_folder', $forms, $views ],
			'assign_views_to_folder'  => [ 'assign_views_to_folder', $forms, $views ],
			'remove_view_from_folder' => [ 'remove_view_from_folder', $forms, $views ],
			'rename_view_folder'      => [ 'rename_view_folder', $forms, $views ],
			'delete_view_folder'      => [ 'delete_view_folder', $forms, $views ],
			'clone_view'              => [ 'clone_view', $forms, $views ],
			'save_view_order'         => [ 'save_view_order', $forms, $views ],
			'save_views_folder_order' => [ 'save_views_folder_order', $forms, $views ],
		];
	}

	public function test_a_folder_of_the_other_kind_is_not_found() {
		$this->log_in_manager();
		foreach ( [ 'rename_folder' => 4, 'delete_folder' => 4, 'assign_forms_to_folder' => 4, 'rename_view_folder' => 3, 'delete_view_folder' => 3, 'assign_views_to_folder' => 3 ] as $action => $folder ) {
			$post     = [ 'folderID' => $folder, 'folderName' => 'x', 'formIDs' => [ '5' ], 'viewIDs' => [ '20' ] ];
			$response = $this->request( $action, $post, self::actions()[ $action ][0] );
			$this->assert_refused( $response );
			$this->assertSame( 404, $response->status );
		}
	}

	public function test_a_folder_that_holds_something_is_not_deleted() {
		$this->log_in_manager();
		$GLOBALS['f4gt_test']['in_folder'] = [ 3 => [ '5' ], 4 => [ '20' ] ];
		foreach ( [ 'delete_folder' => 3, 'delete_view_folder' => 4 ] as $action => $folder ) {
			$response = $this->request( $action, [ 'folderID' => $folder ], $action );
			$this->assert_refused( $response );
			$this->assertSame( 409, $response->status );
		}
	}

	public function test_a_form_is_restored_when_it_cannot_leave_its_folder() {
		$this->log_in_manager();
		$GLOBALS['f4gt_test']['results']['wp_set_object_terms'] = new WP_Error( 'db', 'No' );
		$this->assertFalse( $this->request( 'trash_form', [ 'formID' => '5' ], 'trash_form' )->success );
		$this->assertSame( [ 'GFFormsModel::restore_form', 5 ], end( $GLOBALS['f4gt_test']['writes'] ) );
	}

	/**
	 * @dataProvider failing_writes
	 */
	public function test_a_failed_write_is_reported( $action, $function, $result ) {
		$this->log_in_manager();
		$GLOBALS['f4gt_test']['results'][ $function ] = $result;
		[ $nonce, $post ]                             = self::actions()[ $action ];
		$this->assertFalse( $this->request( $action, $post, $nonce )->success );
	}

	public function failing_writes() {
		$error = new WP_Error( 'db', 'No' );
		return [
			[ 'create_folder', 'wp_insert_term', $error ],
			[ 'assign_forms_to_folder', 'wp_set_object_terms', $error ],
			[ 'remove_form_from_folder', 'wp_set_object_terms', $error ],
			[ 'rename_folder', 'wp_update_term', $error ],
			[ 'delete_folder', 'wp_delete_term', $error ],
			[ 'duplicate_form', 'GFAPI::duplicate_form', $error ],
			[ 'trash_form', 'GFFormsModel::trash_form', true ],
			[ 'trash_form', 'GFFormsModel::trash_form', $error ],
			[ 'create_view_folder', 'wp_insert_term', $error ],
			[ 'assign_views_to_folder', 'wp_set_object_terms', $error ],
			[ 'remove_view_from_folder', 'wp_set_object_terms', $error ],
			[ 'rename_view_folder', 'wp_update_term', $error ],
			[ 'delete_view_folder', 'wp_delete_term', $error ],
			[ 'clone_view', 'wp_insert_post', $error ],
			[ 'trash_view', 'wp_trash_post', false ],
		];
	}
}
