<?php
/**
 * @package GravityOps\Folders4Gravity
 */

use PHPUnit\Framework\TestCase;

/**
 * Folders, a View and requests for the unit tests.
 */
abstract class UnitTestCase extends TestCase {

	protected const FORM_FOLDERS = 'go_f4g_form_folders';
	protected const VIEW_FOLDERS = 'go_f4g_gv_view_folders';

	protected function setUp(): void {
		parent::setUp();
		f4gt_test_reset();
		$GLOBALS['f4gt_test']['terms'] = [
			self::FORM_FOLDERS => [ 3 => (object) [ 'term_id' => 3 ] ],
			self::VIEW_FOLDERS => [ 4 => (object) [ 'term_id' => 4 ] ],
		];
		$GLOBALS['f4gt_test']['posts'] = [
			20 => (object) [
				'ID'             => 20,
				'post_type'      => 'gravityview',
				'post_title'     => 'A View',
				'post_content'   => '',
				'comment_status' => 'closed',
				'ping_status'    => 'closed',
			],
			21 => (object) [
				'ID'        => 21,
				'post_type' => 'page',
			],
		];
		Gravity_Ops_Form_Folders::get_instance()->init();
		Gravity_Ops_Views_Folders::get_instance()->init();
	}

	/**
	 * Every AJAX action: its nonce, a request that succeeds, and the writes that request makes.
	 */
	public static function actions() {
		$forms = self::FORM_FOLDERS;
		$views = self::VIEW_FOLDERS;
		return [
			'create_folder'           => [ 'create_folder', [ 'folderName' => 'New' ], [ [ 'wp_insert_term', 'New', $forms ] ] ],
			'assign_forms_to_folder'  => [ 'assign_form', [ 'formIDs' => [ '5', '6' ], 'folderID' => '3' ], [ [ 'wp_set_object_terms', 5, [ 3 ], $forms ], [ 'wp_set_object_terms', 6, [ 3 ], $forms ] ] ],
			'remove_form_from_folder' => [ 'remove_form', [ 'formID' => '5' ], [ [ 'wp_set_object_terms', 5, [], $forms ] ] ],
			'rename_folder'           => [ 'rename_folder', [ 'folderID' => '3', 'folderName' => 'Other' ], [ [ 'wp_update_term', 3, $forms, [ 'name' => 'Other' ] ] ] ],
			'delete_folder'           => [ 'delete_folder', [ 'folderID' => '3' ], [ [ 'wp_delete_term', 3, $forms ] ] ],
			'duplicate_form'          => [ 'duplicate_form', [ 'formID' => '5', 'folderID' => '3' ], [ [ 'GFAPI::duplicate_form', 5 ], [ 'wp_set_object_terms', 90, [ 3 ], $forms ] ] ],
			'trash_form'              => [ 'trash_form', [ 'formID' => '5' ], [ [ 'GFFormsModel::trash_form', 5 ], [ 'wp_set_object_terms', 5, [], $forms ] ] ],
			'save_form_order'         => [ 'save_form_order', [ 'folder_id' => '3', 'order' => [ '6', '5' ] ], [ [ 'update_term_meta', 3, 'go_f4g_form_order', [ 6, 5 ] ] ] ],
			'save_folder_order'       => [ 'save_folder_order', [ 'order' => [ '3' ] ], [ [ 'update_option', 'go_f4g_folder_order', [ 3 ] ] ] ],
			'create_view_folder'      => [ 'create_view_folder', [ 'folderName' => 'New' ], [ [ 'wp_insert_term', 'New', $views ] ] ],
			'assign_views_to_folder'  => [ 'assign_view', [ 'viewIDs' => [ '20' ], 'folderID' => '4' ], [ [ 'wp_set_object_terms', 20, [ 4 ], $views ] ] ],
			'remove_view_from_folder' => [ 'remove_view', [ 'viewID' => '20' ], [ [ 'wp_set_object_terms', 20, [], $views ] ] ],
			'rename_view_folder'      => [ 'rename_view_folder', [ 'folderID' => '4', 'folderName' => 'Other' ], [ [ 'wp_update_term', 4, $views, [ 'name' => 'Other' ] ] ] ],
			'delete_view_folder'      => [ 'delete_view_folder', [ 'folderID' => '4' ], [ [ 'wp_delete_term', 4, $views ] ] ],
			'clone_view'              => [
				'clone_view',
				[ 'viewID' => '20', 'folderID' => '4' ],
				[
					[
						'wp_insert_post',
						[
							'post_title'     => 'A View (Copy)',
							'post_content'   => '',
							'post_status'    => 'draft',
							'post_type'      => 'gravityview',
							'comment_status' => 'closed',
							'ping_status'    => 'closed',
							'post_author'    => 7,
						],
					],
					[ 'wp_set_object_terms', 91, [ 4 ], $views ],
				],
			],
			'trash_view'              => [ 'trash_view', [ 'viewID' => '20' ], [ [ 'wp_set_object_terms', 20, [], $views ], [ 'wp_trash_post', 20 ] ] ],
			'save_view_order'         => [ 'save_view_order', [ 'folder_id' => '4', 'order' => [ '20' ] ], [ [ 'update_term_meta', 4, 'go_f4g_view_order', [ 20 ] ] ] ],
			'save_views_folder_order' => [ 'save_views_folder_order', [ 'order' => [ '4' ] ], [ [ 'update_option', 'go_f4g_views_folder_order', [ 4 ] ] ] ],
		];
	}

	/**
	 * The actions as data sets, with the action name first.
	 */
	public function each_action() {
		$sets = [];
		foreach ( self::actions() as $action => $set ) {
			$sets[ $action ] = array_merge( [ $action ], $set );
		}
		return $sets;
	}

	protected function log_in_with( ...$capabilities ) {
		$GLOBALS['f4gt_test']['caps'] = $capabilities;
	}

	protected function log_in_manager() {
		$this->log_in_with( 'gform_full_access', 'edit_gravityviews', 'delete_post' );
	}

	/**
	 * Runs an action to the first response it sends.
	 *
	 * @return F4GT_Test_Json_Response
	 */
	protected function request( $action, array $post, $nonce = null ) {
		$_POST = wp_slash( $post );
		if ( null !== $nonce ) {
			$_POST['nonce'] = 'nonce-for-' . $nonce;
		}
		$_REQUEST = $_POST;
		try {
			call_user_func( $GLOBALS['f4gt_test']['hooks'][ "wp_ajax_go_f4g_$action" ] );
		} catch ( F4GT_Test_Json_Response $response ) {
			return $response;
		}
		$this->fail( "$action sent no response." );
	}

	protected function assert_refused( F4GT_Test_Json_Response $response ) {
		$this->assertFalse( $response->success );
		$this->assertSame( [], $GLOBALS['f4gt_test']['writes'] );
	}
}
