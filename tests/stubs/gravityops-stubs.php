<?php
/**
 * GravityOps core doubles for the unit suite. Defined before anything autoloads the real classes.
 *
 * @package GravityOps\Folders4Gravity
 */

namespace GravityOps\Core\Traits {

	trait SingletonTrait {

		private static $instance = null;

		public static function get_instance() {
			if ( is_null( self::$instance ) ) {
				self::$instance = new self();
			}
			return self::$instance;
		}
	}
}

namespace GravityOps\Core\SuiteCore {

	/**
	 * Records every call the plugin makes, in $GLOBALS['f4gt_test']['suite'].
	 */
	class SuiteCore {

		public static function instance() {
			return new self();
		}

		public static function uninstall( $basename ) {
			$GLOBALS['f4gt_test']['suite']['uninstall'] = $basename;
		}

		public function shell() {
			return $this;
		}

		public function register_shell_page( $slug ) {}

		public function register_plugin_page( $slug, $config ) {
			$GLOBALS['f4gt_test']['suite']['page'] = [ $slug, $config ];
		}

		public function review_prompter( $prefix, $title, $target ) {
			$GLOBALS['f4gt_test']['suite']['review'] = $target;
			return $this;
		}

		public function init() {}

		public function maybe_show_review_request( $count, $threshold ) {
			$GLOBALS['f4gt_test']['suite']['review_count'] = [ $count, $threshold ];
		}

		public function register_survey_product( $prefix, $title, $version, $plan_resolver ) {
			$GLOBALS['f4gt_test']['suite']['survey'] = $plan_resolver;
		}
	}
}

namespace GravityOps\Core\Utils {

	class AssetHelper {

		public function __construct( $url, $path ) {}

		public function build_style( $handle, $src, array $enqueue ) {
			return compact( 'handle', 'src', 'enqueue' );
		}
	}
}
