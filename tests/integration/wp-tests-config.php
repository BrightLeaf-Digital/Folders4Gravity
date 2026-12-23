<?php
/**
 * WordPress test-library configuration. Every value comes from tests/integration/run.sh;
 * the site's own wp-config.php is never read.
 *
 * @package GravityOps\Folders4Gravity
 */

foreach ( [ 'F4GT_TEST_WP_DIR', 'F4GT_TEST_CONTENT_DIR', 'F4GT_TEST_DB_HOST' ] as $f4gt_required ) {
	if ( ! getenv( $f4gt_required ) ) {
		fwrite( STDERR, "$f4gt_required is not set. Run the suite with composer test:integration.\n" );
		exit( 2 );
	}
}

define( 'ABSPATH', rtrim( getenv( 'F4GT_TEST_WP_DIR' ), '/' ) . '/' );
define( 'WP_CONTENT_DIR', getenv( 'F4GT_TEST_CONTENT_DIR' ) );

define( 'DB_NAME', getenv( 'F4GT_TEST_DB_NAME' ) ?: 'f4gt_tests' );
define( 'DB_USER', getenv( 'F4GT_TEST_DB_USER' ) ?: 'root' );
define( 'DB_PASSWORD', getenv( 'F4GT_TEST_DB_PASSWORD' ) ?: '' );
define( 'DB_HOST', getenv( 'F4GT_TEST_DB_HOST' ) );
define( 'DB_CHARSET', 'utf8mb4' );
define( 'DB_COLLATE', '' );

define( 'WP_TESTS_DOMAIN', 'example.org' );
define( 'WP_TESTS_EMAIL', 'admin@example.org' );
define( 'WP_TESTS_TITLE', 'Folders4Gravity tests' );
define( 'WP_PHP_BINARY', PHP_BINARY );
define( 'WP_DEBUG', true );
define( 'WP_HTTP_BLOCK_EXTERNAL', true );

$table_prefix = 'wptests_';
