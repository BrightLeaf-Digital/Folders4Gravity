<?php
/**
 * WordPress doubles for the unit suite.
 *
 * State lives in $GLOBALS['f4gt_test'] and is reset before each test. Functions that end a
 * request in WordPress throw instead, so a handler that carries on after a rejection is caught.
 *
 * @package GravityOps\Folders4Gravity
 */

/**
 * Thrown where WordPress would send JSON and exit.
 */
class F4GT_Test_Json_Response extends Exception {

	/**
	 * @var bool
	 */
	public $success;

	/**
	 * @var mixed
	 */
	public $data;

	/**
	 * @var int|null
	 */
	public $status;

	public function __construct( $success, $data, $status ) {
		parent::__construct( 'JSON response: ' . json_encode( $data ) );
		$this->success = $success;
		$this->data    = $data;
		$this->status  = $status;
	}
}

class WP_Error {

	private $code;
	private $message;

	public function __construct( $code, $message ) {
		$this->code    = $code;
		$this->message = $message;
	}

	public function get_error_code() {
		return $this->code;
	}

	public function get_error_message() {
		return $this->message;
	}
}

/**
 * Clears all recorded state.
 */
function f4gt_test_reset() {
	$GLOBALS['f4gt_test'] = [
		'hooks'   => [],
		'caps'    => [],
		'options' => [],
		'terms'   => [],
		'posts'   => [],

		'in_folder' => [],
		'results' => [],
		'writes'  => [],
		'suite'   => [],
	];
	$_POST    = [];
	$_REQUEST = [];
}
f4gt_test_reset();

/**
 * Records a write and returns what a test chose for it, or the usual result.
 */
function f4gt_test_write( $function, array $args, $result = true ) {
	$GLOBALS['f4gt_test']['writes'][] = array_merge( [ $function ], $args );
	return $GLOBALS['f4gt_test']['results'][ $function ] ?? $result;
}

function add_action( $hook, $callback, $priority = 10, $args = 1 ) {
	$GLOBALS['f4gt_test']['hooks'][ $hook ] = $callback;
	return true;
}

/**
 * A page visitors see. get_current_screen() is not here on purpose: WordPress has it in the admin area only.
 */
function is_admin() {
	return false;
}

function is_wp_error( $thing ) {
	return $thing instanceof WP_Error;
}

function absint( $value ) {
	return abs( (int) $value );
}

function wp_unslash( $value ) {
	return is_array( $value ) ? array_map( 'wp_unslash', $value ) : ( is_string( $value ) ? stripslashes( $value ) : $value );
}

function wp_slash( $value ) {
	return is_array( $value ) ? array_map( 'wp_slash', $value ) : ( is_string( $value ) ? addslashes( $value ) : $value );
}

function sanitize_text_field( $value ) {
	return trim( preg_replace( '/\s+/', ' ', strip_tags( (string) $value ) ) );
}

function plugins_url( $path = '', $plugin = '' ) {
	return 'https://example.test/wp-content/plugins/folders-4-gravity' . $path;
}

function current_user_can( $capability, ...$args ) {
	return in_array( $capability, $GLOBALS['f4gt_test']['caps'], true );
}

function get_current_user_id() {
	return 7;
}

function wp_create_nonce( $action ) {
	return 'nonce-for-' . $action;
}

function wp_verify_nonce( $nonce, $action ) {
	return wp_create_nonce( $action ) === $nonce ? 1 : false;
}

function check_ajax_referer( $action, $query_arg = false, $stop = true ) {
	$valid = wp_verify_nonce( $_REQUEST[ $query_arg ] ?? '', $action );
	if ( ! $valid && $stop ) {
		throw new LogicException( 'The plugin answers a bad nonce itself.' );
	}
	return $valid;
}

function wp_send_json_success( $data = null, $status = null ) {
	throw new F4GT_Test_Json_Response( true, $data, $status );
}

function wp_send_json_error( $data = null, $status = null ) {
	throw new F4GT_Test_Json_Response( false, $data, $status );
}

function get_option( $name, $fallback = false ) {
	return $GLOBALS['f4gt_test']['options'][ $name ] ?? $fallback;
}

function update_option( $name, $value, $autoload = null ) {
	return f4gt_test_write( __FUNCTION__, [ $name, $value ] );
}

function update_term_meta( $term_id, $key, $value ) {
	return f4gt_test_write( __FUNCTION__, [ $term_id, $key, $value ] );
}

function taxonomy_exists( $taxonomy ) {
	return true;
}

function wp_count_terms( $taxonomy ) {
	return count( $GLOBALS['f4gt_test']['terms'][ $taxonomy ] ?? [] );
}

function get_term( $term_id, $taxonomy ) {
	return $GLOBALS['f4gt_test']['terms'][ $taxonomy ][ $term_id ] ?? null;
}

function get_objects_in_term( $term_id, $taxonomy ) {
	return $GLOBALS['f4gt_test']['in_folder'][ $term_id ] ?? [];
}

function wp_insert_term( $name, $taxonomy ) {
	return f4gt_test_write( __FUNCTION__, [ $name, $taxonomy ], [ 'term_id' => 50 ] );
}

function wp_update_term( $term_id, $taxonomy, $args ) {
	return f4gt_test_write( __FUNCTION__, [ $term_id, $taxonomy, $args ] );
}

function wp_delete_term( $term_id, $taxonomy ) {
	return f4gt_test_write( __FUNCTION__, [ $term_id, $taxonomy ] );
}

function wp_set_object_terms( $object_id, $terms, $taxonomy ) {
	return f4gt_test_write( __FUNCTION__, [ $object_id, $terms, $taxonomy ], $terms );
}

function get_post( $post_id ) {
	return $GLOBALS['f4gt_test']['posts'][ $post_id ] ?? null;
}

function get_post_type( $post_id ) {
	return $GLOBALS['f4gt_test']['posts'][ $post_id ]->post_type ?? false;
}

function wp_insert_post( $post ) {
	return f4gt_test_write( __FUNCTION__, [ $post ], 91 );
}

function wp_trash_post( $post_id ) {
	return f4gt_test_write( __FUNCTION__, [ $post_id ] );
}

function get_post_custom_keys( $post_id ) {
	return [];
}
