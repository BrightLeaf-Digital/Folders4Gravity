<?php
/**
 * Plugin Name: Folders4Gravity - Folders for Gravity Forms and GravityView
 * Plugin URI: https://brightleafdigital.io/folders-4-gravity/
 * Author URI: https://brightleafdigital.io/
 * Description: Organize your Gravity Forms and Gravity Views by folders.
 * Version: 1.1.6
 * Author: BrightLeaf Digital
 * License: GPL-2.0+
 * Requires PHP: 8.0
 */

use GravityOps\Core\SuiteCore\BootGuard;
use GravityOps\Core\SuiteCore\SuiteCore;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'FOLDERS_4_GRAVITY_VERSION', '1.1.6' );
define( 'FOLDERS_4_GRAVITY_BASENAME', plugin_basename( __FILE__ ) );

if ( ! file_exists( __DIR__ . '/vendor/autoload.php' ) ) {
	// Nothing below loads without the autoloader, the GravityOps core included, so stop here and say why.
	error_log( 'Folders4Gravity - Folders for Gravity Forms and GravityView did not start: vendor/autoload.php is missing. Reinstall the plugin.' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- A plugin that cannot load must not fail silently.
	add_action(
		is_network_admin() ? 'network_admin_notices' : 'admin_notices',
		static function () {
			if ( current_user_can( 'activate_plugins' ) ) {
				echo '<div class="notice notice-error"><p><strong>Folders4Gravity - Folders for Gravity Forms and GravityView</strong> could not start: its vendor/autoload.php file is missing. Reinstall the plugin.</p></div>';
			}
		}
	);
	return;
}

require_once __DIR__ . '/vendor/autoload.php';

if ( file_exists( __DIR__ . '/vendor/F4G/autoload.php' ) ) {
	require_once __DIR__ . '/vendor/F4G/autoload.php';
}

// Register this plugin with SuiteCore early so the latest provider can be selected.
add_action(
    'plugins_loaded',
    function () {
	    if ( file_exists( __DIR__ . '/vendor/F4G/gravityops/core/assets/' ) ) {
            $assets_base_url = plugins_url( 'vendor/F4G/gravityops/core/assets/', __FILE__ );
        } else {
            $assets_base_url = plugins_url( 'vendor/gravityops/core/assets/', __FILE__ );
        }

	    SuiteCore::register(
            [
                'assets_base_url' => $assets_base_url,
            ]
        );
    },
    1
);


if ( function_exists( 'register_form_folders_submenu' ) ) {
	add_action(
        'admin_notices',
        function () {
			echo '<div class="notice notice-error"><p>The Form Folders snippet version has been detected. Please deactivate it before using this plugin.</p></div>';
		}
        );

	return;
}

add_action(
	'gform_loaded',
	function () {
		// Run through BootGuard, a failure here costs this plugin only, never the whole site.
		$bootstrap = static function () {
			if ( ! method_exists( 'GFForms', 'include_addon_framework' ) ) {
				return;
			}
			require_once 'includes/class-gravity-ops-form-folders.php';

			GFAddOn::register( 'Gravity_Ops_Form_Folders' );

			// Load Views Folders class if GravityView is active
			if ( class_exists( 'GVCommon' ) ) {
				require_once 'includes/class-gravity-ops-views-folders.php';
				GFAddOn::register( 'Gravity_Ops_Views_Folders' );
			}
		};
		if ( class_exists( BootGuard::class ) ) {
			BootGuard::run( 'Folders4Gravity - Folders for Gravity Forms and GravityView', $bootstrap );
		} else {
			$bootstrap();
		}
	}
);

/**
 * Returns the instance of the Form_Folders class.
 *
 * @return Gravity_Ops_Form_Folders|null
 */
function gravity_ops_form_folders() {
	if ( class_exists( 'Gravity_Ops_Form_Folders' ) ) {
		return Gravity_Ops_Form_Folders::get_instance();
	}
	return null;
}

/**
 * Returns the instance of the Views_Folders class.
 *
 * @return Gravity_Ops_Views_Folders|null
 */
function gravity_ops_views_folders() {
	if ( class_exists( 'Gravity_Ops_Views_Folders' ) ) {
		return Gravity_Ops_Views_Folders::get_instance();
	}
	return null;
}
