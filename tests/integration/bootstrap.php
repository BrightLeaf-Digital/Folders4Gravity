<?php
/**
 * Integration test bootstrap: boots WordPress through wp-phpunit with Gravity Forms,
 * GravityView and the plugin loaded from the temporary wp-content that tests/integration/run.sh prepares.
 *
 * @package GravityOps\Folders4Gravity
 */

$f4gt_plugin_dir = dirname( __DIR__, 2 );
$f4gt_wp_phpunit = $f4gt_plugin_dir . '/vendor/wp-phpunit/wp-phpunit';

require_once $f4gt_plugin_dir . '/vendor/autoload.php';
require_once $f4gt_wp_phpunit . '/includes/functions.php';

tests_add_filter(
	'muplugins_loaded',
	static function () {
		$plugins = [
			'gravityforms/gravityforms.php',
			'gravityview/gravityview.php',
			'folders-4-gravity/folders-4-gravity.php',
		];
		foreach ( $plugins as $plugin ) {
			// All are symlinks. Registering them lets plugin_basename() and plugins_url() resolve.
			wp_register_plugin_realpath( WP_PLUGIN_DIR . '/' . $plugin );
			require_once WP_PLUGIN_DIR . '/' . $plugin;
		}
	}
);

// Gravity Forms creates its tables on init, before any test starts a transaction.
tests_add_filter(
	'init',
	static function () {
		if ( ! GFCommon::table_exists( GFFormsModel::get_form_table_name() ) ) {
			gf_upgrade()->install();
		}
	},
	0
);

require_once $f4gt_wp_phpunit . '/includes/bootstrap.php';

require_once __DIR__ . '/FoldersTestCase.php';
