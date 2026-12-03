<?php
/**
 * Activation and deactivation.
 *
 * @package MyBoardroomVault
 */

defined( 'ABSPATH' ) || exit;

/**
 * Sets defaults and prepares protected storage.
 */
class MYDL_Activator {

	/**
	 * Run on activation.
	 */
	public static function activate() {
		add_option( 'mydl_default_access', 'public' );
		add_option( 'mydl_remove_data', 0 );
		add_option( 'mydl_style', 'branded' );
		add_option( 'mydl_accent', '#2563EB' );
		add_option( 'mydl_version', MYDL_VERSION );

		MYDL_Storage::ensure_storage();
		MYDL_Permissions::install();
	}

	/**
	 * Run on deactivation.
	 */
	public static function deactivate() {
		delete_transient( 'mydl_protection_test' );
	}
}
