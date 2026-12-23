<?php
/**
 * PHPUnit bootstrap for the unit suite.
 *
 * Nothing in tests/Unit loads WordPress, Gravity Forms, GravityView or GravityOps core. The add-on
 * classes run against the doubles in tests/stubs, which record every write they are asked for.
 * What the actions do to real forms, Views and folders is covered in tests/integration.
 *
 * @package GravityOps\Folders4Gravity
 */

define( 'ABSPATH', __DIR__ . '/stubs/' );
define( 'FOLDERS_4_GRAVITY_VERSION', '0.0.0-test' );
define( 'FOLDERS_4_GRAVITY_BASENAME', 'folders-4-gravity/folders-4-gravity.php' );

require_once __DIR__ . '/stubs/wordpress-stubs.php';
require_once __DIR__ . '/stubs/gravityops-stubs.php';
require_once __DIR__ . '/stubs/gravity-stubs.php';

require_once dirname( __DIR__ ) . '/includes/class-gravity-ops-form-folders.php';
require_once dirname( __DIR__ ) . '/includes/class-gravity-ops-views-folders.php';
require_once __DIR__ . '/Unit/UnitTestCase.php';
