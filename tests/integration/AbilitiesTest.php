<?php
/**
 * @package GravityOps\Folders4Gravity
 */

use GravityOps\Core\SuiteCore\Abilities\Confirmation;

/**
 * The abilities over the REST API, next to the requests of the folder pages.
 */
class AbilitiesTest extends FoldersTestCase {

	private const FORMS = [ 'list-form-folders', 'create-form-folder', 'rename-form-folder', 'move-forms-to-folder', 'delete-form-folder' ];
	private const VIEWS = [ 'list-view-folders', 'create-view-folder', 'rename-view-folder', 'move-views-to-folder', 'delete-view-folder' ];

	public function set_up() {
		if ( ! function_exists( 'wp_get_ability' ) ) {
			$this->markTestSkipped( 'The Abilities API needs WordPress 6.9.' );
		}
		parent::set_up();
		// In a network only network administrators may use unfiltered HTML, which GravityView asks for.
		add_filter( 'map_meta_cap', static fn( $caps, $cap ) => 'unfiltered_html' === $cap ? [ 'unfiltered_html' ] : $caps, 10, 2 );
		$this->log_in_with( 'gravityforms_edit_forms' );
	}

	/**
	 * Runs an ability over the REST API.
	 *
	 * @return array Status and data.
	 */
	private function rest( $name, $input = null ) {
		$method  = wp_get_ability( "f4g/$name" )->get_meta_item( 'annotations' )['readonly'] ? 'GET' : 'POST';
		$request = new WP_REST_Request( $method, "/wp-abilities/v1/abilities/f4g/$name/run" );
		if ( null !== $input ) {
			if ( 'GET' === $method ) {
				$request->set_query_params( [ 'input' => $input ] );
			} else {
				$request->set_header( 'Content-Type', 'application/json' );
				$request->set_body( wp_json_encode( [ 'input' => $input ] ) );
			}
		}
		$response = rest_do_request( $request );

		return [ $response->get_status(), json_decode( wp_json_encode( $response->get_data() ), true ) ];
	}

	private function assert_error( $status, $code, array $response ) {
		$this->assertSame( [ $status, $code ], [ $response[0], $response[1]['code'] ?? 'no error' ] );
	}

	public function test_every_ability_has_described_schemas_and_honest_annotations() {
		$found = array_filter( array_map( static fn( $ability ) => $ability->get_name(), array_values( wp_get_abilities() ) ), static fn( $name ) => str_starts_with( $name, 'f4g/' ) );
		$this->assertEqualsCanonicalizing( array_map( static fn( $name ) => "f4g/$name", [ ...self::FORMS, ...self::VIEWS ] ), array_values( $found ) );
		foreach ( $found as $name ) {
			$ability     = wp_get_ability( $name );
			$input       = $ability->get_input_schema();
			$annotations = $ability->get_meta_item( 'annotations' );
			$this->assertFalse( $input['additionalProperties'], $name );
			$this->assertGreaterThan( 40, strlen( $ability->get_description() ), $name );
			foreach ( ( $input['properties'] ?? [] ) + $ability->get_output_schema()['properties'] as $property => $schema ) {
				$this->assertNotEmpty( $schema['description'] ?? $schema['properties'] ?? '', "$name: $property" );
				$this->assertNotEmpty( $schema['type'] ?? '', "$name: $property" );
			}
			$this->assertSame( str_contains( $name, '/list-' ), $annotations['readonly'], $name );
			$this->assertSame( str_contains( $name, '/delete-' ), $annotations['destructive'], $name );
		}
	}

	/**
	 * @dataProvider people
	 */
	public function test_who_may_not_open_the_page_may_not_use_the_abilities( array $capabilities, $forms, $views ) {
		$form   = $this->create_form();
		$view   = $this->create_view();
		$folder = [
			'form' => $this->create_folder( 'Forms' ),
			'view' => $this->create_folder( 'Views', self::VIEW_FOLDERS ),
		];
		if ( $capabilities ) {
			$this->log_in_with( ...$capabilities );
		} else {
			wp_set_current_user( 0 );
		}
		foreach ( [ 'form' => $forms, 'view' => $views ] as $kind => $allowed ) {
			$inputs = [
				"list-$kind-folders"    => null,
				"create-$kind-folder"   => [ 'name' => 'New' ],
				"rename-$kind-folder"   => [ 'folder_id' => $folder[ $kind ], 'name' => 'Other' ],
				"delete-$kind-folder"   => [ 'folder_id' => $folder[ $kind ] ],
				"move-{$kind}s-to-folder" => [ "{$kind}_ids" => [ 'form' === $kind ? $form : $view ], 'folder_id' => $folder[ $kind ] ],
			];
			foreach ( $inputs as $name => $input ) {
				$response = $this->rest( $name, $input );
				if ( $allowed ) {
					$this->assertSame( 200, $response[0], $name . wp_json_encode( $response ) );
				} else {
					$this->assert_error( $capabilities ? 403 : 401, 'rest_ability_cannot_execute', $response );
				}
			}
		}
	}

	public function people() {
		return [
			'nobody'          => [ [], false, false ],
			'subscriber'      => [ [ 'read' ], false, false ],
			'site admin only' => [ [ 'manage_options' ], false, false ],
			'entries only'    => [ [ 'gravityforms_view_entries' ], false, false ],
			'form editor'     => [ [ 'gravityforms_edit_forms' ], true, false ],
			'full access'     => [ [ 'gform_full_access' ], true, false ],
			'view manager'    => [ [ 'unfiltered_html', 'edit_gravityviews', 'edit_others_gravityviews', 'edit_published_gravityviews' ], false, true ],
		];
	}

	public function test_folders_are_listed_with_everything_in_them() {
		[ $a, $b, $off, $trash, $gone, $free ] = array_map( [ $this, 'create_form' ], [ 'A', 'B', 'Off', 'Trash', 'Gone', 'Free' ] );
		$first                                  = $this->create_folder( 'First & "best"', self::FORM_FOLDERS, [ $a, $b, $off, $trash, $gone ] );
		$second                                 = $this->create_folder( 'Second' );
		update_option( 'go_f4g_folder_order', [ $second, $first ] );
		update_term_meta( $first, 'go_f4g_form_order', [ $b, $a ] );
		GFAPI::update_form_property( $off, 'is_active', 0 );
		GFAPI::update_form_property( $trash, 'is_trash', 1 );
		$free_trash = $this->create_form( 'Free trash' );
		GFAPI::update_form_property( $free_trash, 'is_trash', 1 );
		GFAPI::delete_form( $gone );

		[ $status, $data ] = $this->rest( 'list-form-folders' );
		$this->assertSame( 200, $status );
		$this->assertSame( [ $second, $first ], array_column( $data['folders'], 'id' ) );
		$this->assertSame( [ 'Second', 'First & "best"' ], array_column( $data['folders'], 'name' ) );
		$this->assertSame( [ 0, 5 ], array_column( $data['folders'], 'count' ) );
		$this->assertSame( [ $b, $a, $off, $trash, $gone ], array_column( $data['folders'][1]['forms'], 'id' ) );
		$this->assertSame( [ 'active', 'active', 'inactive', 'trash', 'deleted' ], array_column( $data['folders'][1]['forms'], 'status' ) );
		$this->assertContains( $free, array_column( $data['not_in_folder'], 'id' ) );
		$this->assertNotContains( $free_trash, array_column( $data['not_in_folder'], 'id' ) );
		$this->assertNotContains( $a, array_column( $data['not_in_folder'], 'id' ) );

		// What was deleted for good keeps its folder from being deleted. It can be taken out, but not put in.
		$this->assert_error( 404, 'f4g_not_found', $this->rest( 'move-forms-to-folder', [ 'form_ids' => [ $gone ], 'folder_id' => $second ] ) );
		$this->assertSame( 200, $this->rest( 'move-forms-to-folder', [ 'form_ids' => [ $gone ], 'folder_id' => 0 ] )[0] );
		$this->assertSame( [], $this->folders_of( $gone ) );
	}

	public function test_a_folder_is_created_and_renamed_as_on_the_page() {
		foreach ( [ 'Plain', 'Q&A <b>x</b>', "O'Neil" ] as $name ) {
			$this->request( 'create_folder', 'create_folder', [ 'folderName' => "$name page" ] );
			$this->assertTrue( $this->rest( 'create-form-folder', [ 'name' => "$name api" ] )[1]['id'] > 0 );
		}
		$names = get_terms( [ 'taxonomy' => self::FORM_FOLDERS, 'hide_empty' => false, 'fields' => 'names' ] );
		$this->assertEqualsCanonicalizing( str_replace( ' page', '', preg_grep( '/ page$/', $names ) ), str_replace( ' api', '', preg_grep( '/ api$/', $names ) ) );

		$made = $this->rest( 'create-form-folder', [ 'name' => 'Back\\slash & Co' ] )[1];
		$this->assertSame( [ 'Back\\slash & Co', 0 ], [ $made['name'], $made['count'] ] );
		$this->assert_error( 409, 'f4g_exists', $this->rest( 'create-form-folder', [ 'name' => 'Plain api' ] ) );
		$this->assert_error( 400, 'f4g_failed', $this->rest( 'create-form-folder', [ 'name' => ' <i></i> ' ] ) );

		$form = $this->create_form();
		wp_set_object_terms( $form, [ $made['id'] ], self::FORM_FOLDERS );
		$renamed = $this->rest( 'rename-form-folder', [ 'folder_id' => $made['id'], 'name' => 'New' ] )[1];
		$this->assertSame( [ $made['id'], 'New', 1, 'Back\\slash & Co' ], array_values( $renamed ) );
		$this->assert_error( 404, 'f4g_not_found', $this->rest( 'rename-form-folder', [ 'folder_id' => 999999, 'name' => 'New' ] ) );
	}

	/**
	 * A term ID is unique over all taxonomies, so an ID from elsewhere must not be accepted as a folder.
	 */
	public function test_only_folders_of_the_own_kind_are_touched() {
		$form     = $this->create_form();
		$category = self::factory()->category->create( [ 'name' => 'News' ] );
		$views    = $this->create_folder( 'Views', self::VIEW_FOLDERS );
		foreach ( [ $category, $views ] as $other ) {
			$this->assert_error( 404, 'f4g_not_found', $this->rest( 'rename-form-folder', [ 'folder_id' => $other, 'name' => 'Mine' ] ) );
			$this->assert_error( 404, 'f4g_not_found', $this->rest( 'delete-form-folder', [ 'folder_id' => $other ] ) );
			$this->assert_error( 404, 'f4g_not_found', $this->rest( 'move-forms-to-folder', [ 'form_ids' => [ $form ], 'folder_id' => $other ] ) );
		}
		$this->assertSame( 'News', get_term( $category )->name );
	}

	public function test_one_form_moves_at_once_and_several_after_a_confirmation() {
		[ $a, $b, $c ] = array_map( [ $this, 'create_form' ], [ 'A', 'B', 'C' ] );
		$old           = $this->create_folder( 'Old', self::FORM_FOLDERS, [ $a ] );
		$new           = $this->create_folder( 'New', self::FORM_FOLDERS, [ $c ] );

		$one = $this->rest( 'move-forms-to-folder', [ 'form_ids' => [ $b ], 'folder_id' => $old ] )[1];
		$this->assertSame( [ true, [ [ 'id' => $b, 'previous_folder_ids' => [] ] ] ], [ $one['done'], $one['moved'] ] );
		$this->assertSame( [ $old ], $this->folders_of( $b ) );

		$input = [ 'form_ids' => [ $a, $b, $c ], 'folder_id' => $new ];
		$this->assert_error( 409, 'f4g_confirmation_required', $this->rest( 'move-forms-to-folder', $input + [ 'confirm' => true ] ) );
		$plan = $this->rest( 'move-forms-to-folder', $input )[1];
		$this->assertFalse( $plan['done'] );
		$this->assertSame( [ $a, $b ], array_column( $plan['moved'], 'id' ) );
		$this->assertSame( [ $old ], $this->folders_of( $a ) );
		$go = [ 'confirm' => true, 'confirmation' => $plan['confirmation'] ];
		$this->assert_error( 409, 'f4g_confirmation_mismatch', $this->rest( 'move-forms-to-folder', [ 'form_ids' => [ $a, $c ], 'folder_id' => $new ] + $go ) );
		$done = $this->rest( 'move-forms-to-folder', $input + $go );
		$this->assertSame( [ 200, true ], [ $done[0], $done[1]['done'] ] );
		$this->assertSame( [ [ $new ], [ $new ], [ $new ] ], array_map( [ $this, 'folders_of' ], [ $a, $b, $c ] ) );
		$this->assert_error( 409, 'f4g_already_confirmed', $this->rest( 'move-forms-to-folder', $input + $go ) );

		// Somebody moves one of them in the meantime.
		$input = [ 'form_ids' => [ $a, $b ], 'folder_id' => 0 ];
		$plan  = $this->rest( 'move-forms-to-folder', $input )[1];
		wp_set_object_terms( $a, [ $old ], self::FORM_FOLDERS );
		$this->assert_error( 409, 'f4g_changed', $this->rest( 'move-forms-to-folder', $input + [ 'confirm' => true, 'confirmation' => $plan['confirmation'] ] ) );
		$this->assertSame( [ [ $old ], [ $new ] ], array_map( [ $this, 'folders_of' ], [ $a, $b ] ) );

		$this->assert_error( 404, 'f4g_not_found', $this->rest( 'move-forms-to-folder', [ 'form_ids' => [ $a, 999999 ], 'folder_id' => $new ] ) );
		$this->assert_error( 400, 'ability_invalid_input', $this->rest( 'move-forms-to-folder', [ 'form_ids' => [], 'folder_id' => $new ] ) );
		$dry = $this->rest( 'move-forms-to-folder', [ 'form_ids' => [ $a ], 'folder_id' => 0, 'dry_run' => true ] )[1];
		$this->assertFalse( $dry['done'] );
		$this->assertSame( [ $old ], $this->folders_of( $a ) );
	}

	public function test_only_an_empty_folder_is_deleted_and_only_once_confirmed() {
		$form   = $this->create_form();
		$folder = $this->create_folder( 'Full', self::FORM_FOLDERS, [ $form ] );
		$this->assert_error( 409, 'f4g_not_empty', $this->rest( 'delete-form-folder', [ 'folder_id' => $folder ] ) );
		wp_set_object_terms( $form, [], self::FORM_FOLDERS );

		$plan = $this->rest( 'delete-form-folder', [ 'folder_id' => $folder ] )[1];
		$this->assertSame( [ false, 'Full' ], [ $plan['done'], $plan['folder']['name'] ] );
		$this->assertInstanceOf( WP_Term::class, get_term( $folder ) );
		$confirm = [ 'folder_id' => $folder, 'confirm' => true, 'confirmation' => $plan['confirmation'] ];

		// Another person cannot use it, and neither does it work when the folder was filled since.
		$first = get_current_user_id();
		$this->log_in_with( 'gravityforms_edit_forms' );
		$this->assert_error( 409, 'f4g_confirmation_invalid', $this->rest( 'delete-form-folder', $confirm ) );
		wp_set_current_user( $first );
		wp_set_object_terms( $form, [ $folder ], self::FORM_FOLDERS );
		$this->assert_error( 409, 'f4g_not_empty', $this->rest( 'delete-form-folder', $confirm ) );
		$this->assertInstanceOf( WP_Term::class, get_term( $folder ) );
		wp_set_object_terms( $form, [], self::FORM_FOLDERS );

		$plan = $this->rest( 'delete-form-folder', [ 'folder_id' => $folder ] )[1];
		$done = $this->rest( 'delete-form-folder', [ 'confirmation' => $plan['confirmation'] ] + $confirm );
		$this->assertSame( [ 200, true ], [ $done[0], $done[1]['done'] ] );
		$this->assertNull( get_term( $folder ) );
	}

	public function test_views_need_the_right_to_edit_each_of_them() {
		$this->log_in_view_manager();
		$view   = $this->create_view( [ 'post_title' => 'Donors', 'post_status' => 'draft' ] );
		$folder = $this->create_folder( 'Views', self::VIEW_FOLDERS );
		$this->assertSame( 200, $this->rest( 'move-views-to-folder', [ 'view_ids' => [ $view ], 'folder_id' => $folder ] )[0] );
		$this->assertSame( [ $folder ], $this->folders_of( $view, self::VIEW_FOLDERS ) );
		$listed = array_column( $this->rest( 'list-view-folders' )[1]['folders'], null, 'id' )[ $folder ];
		$this->assertSame( [ [ 'id' => $view, 'title' => 'Donors', 'status' => 'draft' ] ], $listed['views'] );
		// Posts that are not Views are not there for this ability.
		$this->assert_error( 404, 'f4g_not_found', $this->rest( 'move-views-to-folder', [ 'view_ids' => [ self::factory()->post->create() ], 'folder_id' => $folder ] ) );

		$this->log_in_with( 'unfiltered_html', 'edit_gravityviews' );
		$this->assertTrue( current_user_can( 'edit_gravityviews' ) );
		$this->assert_error( 403, 'f4g_not_allowed', $this->rest( 'move-views-to-folder', [ 'view_ids' => [ $view ], 'folder_id' => 0 ] ) );
		$this->assertSame( [ $folder ], $this->folders_of( $view, self::VIEW_FOLDERS ) );
	}

	public function test_every_answer_fits_its_output_schema_and_no_input_is_accepted() {
		$this->assertTrue( class_exists( Confirmation::class ) );
		$ability = wp_get_ability( 'f4g/list-form-folders' );
		$this->create_folder( 'One', self::FORM_FOLDERS, [ $this->create_form() ] );
		$this->assertTrue( rest_validate_value_from_schema( $ability->execute( [] ), $ability->get_output_schema() ) );
		$this->assertSame( $ability->execute(), $ability->execute( [] ) );
	}
}
