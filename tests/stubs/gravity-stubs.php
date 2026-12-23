<?php
/**
 * Gravity Forms doubles for the unit suite.
 *
 * @package GravityOps\Folders4Gravity
 */

class GFForms {

	public static function include_addon_framework() {}
}

class GFAPI {

	public static function duplicate_form( $form_id ) {
		return f4gt_test_write( __METHOD__, [ $form_id ], 90 );
	}
}

class GFFormsModel {

	/** Gravity Forms returns true when nothing was trashed. */
	public static function trash_form( $form_id ) {
		return f4gt_test_write( __METHOD__, [ $form_id ], false );
	}

	public static function restore_form( $form_id ) {
		f4gt_test_write( __METHOD__, [ $form_id ] );
	}
}

class GFAddOn {

	public function init() {}

	public function init_admin() {}
}
