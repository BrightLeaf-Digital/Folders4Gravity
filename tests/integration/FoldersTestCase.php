<?php
/**
 * @package GravityOps\Folders4Gravity
 */

/**
 * Real forms, Views and folders, and admin-ajax requests against them.
 */
abstract class FoldersTestCase extends WP_Ajax_UnitTestCase {

	protected const FORM_FOLDERS = 'go_f4g_form_folders';
	protected const VIEW_FOLDERS = 'go_f4g_gv_view_folders';

	public function set_up() {
		parent::set_up();
		// The test library unregisters what a plugin added on init. The plugin registers these there too.
		foreach ( [ self::FORM_FOLDERS => 'gf_form', self::VIEW_FOLDERS => 'gravityview' ] as $taxonomy => $object_type ) {
			if ( ! taxonomy_exists( $taxonomy ) ) {
				register_taxonomy( $taxonomy, $object_type, [ 'public' => false ] );
			}
		}
	}

	public function tear_down() {
		GFFormsModel::flush_current_forms();
		$_REQUEST = [];
		$_GET     = [];
		parent::tear_down();
	}

	/**
	 * Logs in a subscriber with extra capabilities.
	 */
	protected function log_in_with( ...$capabilities ) {
		$user = self::factory()->user->create_and_get( [ 'role' => 'subscriber' ] );
		foreach ( $capabilities as $capability ) {
			$user->add_cap( $capability );
		}
		wp_set_current_user( $user->ID );
	}

	/**
	 * The capabilities GravityView gives someone who manages every View. It also requires unfiltered_html.
	 */
	protected function log_in_view_manager() {
		$this->log_in_with( 'unfiltered_html', 'edit_gravityviews', 'edit_others_gravityviews', 'edit_published_gravityviews', 'delete_gravityviews', 'delete_others_gravityviews', 'delete_published_gravityviews' );
	}

	protected function create_form( $title = 'A form' ) {
		$form_id = GFAPI::add_form(
			[
				'title'  => $title . ' ' . wp_generate_password( 6, false ),
				'fields' => [
					[
						'id'    => 1,
						'type'  => 'text',
						'label' => 'Name',
					],
				],
			]
		);
		$this->assertIsInt( $form_id );

		return $form_id;
	}

	protected function create_view( array $overrides = [] ) {
		return self::factory()->post->create( $overrides + [ 'post_type' => 'gravityview', 'post_title' => 'A View' ] );
	}

	protected function create_folder( $name, $taxonomy = self::FORM_FOLDERS, array $items = [] ) {
		$folder = self::factory()->term->create( [ 'taxonomy' => $taxonomy, 'name' => $name ] );
		foreach ( $items as $item ) {
			wp_set_object_terms( $item, [ $folder ], $taxonomy );
		}

		return $folder;
	}

	/**
	 * Folder IDs an item is in.
	 */
	protected function folders_of( $item, $taxonomy = self::FORM_FOLDERS ) {
		return wp_get_object_terms( $item, $taxonomy, [ 'fields' => 'ids' ] );
	}

	/**
	 * Posts to admin-ajax as the current user.
	 *
	 * @param string $action Action without the plugin's prefix.
	 * @param string $nonce  Nonce action.
	 *
	 * @return array Decoded response.
	 */
	protected function request( $action, $nonce, array $post ) {
		$_POST                = wp_slash( $post );
		$_POST['action']      = "go_f4g_$action";
		$_POST['nonce']       = wp_create_nonce( $nonce );
		$_REQUEST             = $_POST;
		$this->_last_response = '';
		$this->assertNotFalse( has_action( "wp_ajax_go_f4g_$action" ), $action );
		$buffers = ob_get_level();
		ob_start();
		try {
			do_action( "wp_ajax_go_f4g_$action" );
			$this->fail( "$action sent no response." );
		} catch ( WPAjaxDieContinueException $done ) {
			unset( $done );
		} finally {
			// WordPress's test die handler moves the output into _last_response and closes the buffer.
			while ( ob_get_level() > $buffers ) {
				ob_end_clean();
			}
		}
		GFFormsModel::flush_current_forms();

		return json_decode( $this->_last_response, true );
	}

	protected function capture( callable $render ) {
		$buffers = ob_get_level();
		ob_start();
		try {
			$render();
			return ob_get_contents();
		} finally {
			// A refusal through wp_die() has closed the buffer already.
			while ( ob_get_level() > $buffers ) {
				ob_end_clean();
			}
			while ( ob_get_level() < $buffers ) {
				ob_start();
			}
		}
	}
}
