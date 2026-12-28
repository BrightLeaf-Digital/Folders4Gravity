<?php
/**
 * @package GravityOps\Folders4Gravity
 */

/**
 * Admin registration and packaging. Uninstall needs real taxonomies: see tests/integration.
 */
class LifecycleTest extends UnitTestCase {

	public function test_the_admin_page_and_prompts_are_registered() {
		Gravity_Ops_Form_Folders::get_instance()->init_admin();
		$suite           = $GLOBALS['f4gt_test']['suite'];
		[ $slug, $page ] = $suite['page'];
		$this->assertSame( 'folders-4-gravity', $slug );
		$this->assertIsCallable( $page['tabs']['overview']['callback'] );
		$this->assertSame( [ 2, 10 ], $suite['review_count'], 'form and View folders both count' );
		$this->assertSame( 'free', $suite['survey'] );
	}

	/**
	 * Gravity Forms asks for the styles on every page with a form, where WordPress has no get_current_screen().
	 */
	public function test_no_style_is_loaded_on_a_page_with_a_form() {
		foreach ( Gravity_Ops_Form_Folders::get_instance()->styles() as $style ) {
			foreach ( array_filter( $style['enqueue'], 'is_callable' ) as $condition ) {
				$this->assertFalse( $condition(), $style['handle'] );
			}
		}
	}

	public function test_development_files_are_not_in_the_release_package() {
		$root     = dirname( __DIR__, 2 );
		$manifest = json_decode( file_get_contents( $root . '/release.json' ), true );
		foreach ( [ 'tests', 'phpunit.xml', 'phpunit-integration.xml', 'release.json' ] as $name ) {
			$this->assertFileExists( $root . '/' . $name );
			$this->assertContains( $name, $manifest['dev'] );
			foreach ( $manifest['ship'] as $pattern ) {
				$this->assertFalse( fnmatch( $pattern, $name ), "$pattern ships $name" );
			}
		}
	}
}
