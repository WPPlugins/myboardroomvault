<?php
/**
 * Plugin Name:       MyBoardroomVault – HOA & Board Document Portal
 * Description:       A secure member portal and document library for HOAs, boards and community organizations: protected files, meetings, templates, requests and members.
 * Version:           1.0.1
 * Requires at least: 6.3
 * Requires PHP:      8.0
 * Author:            ConsultraCloud
 * Author URI:        https://consultracloud.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       myboardroomvault
 *
 * @package MyBoardroomVault
 */

defined( 'ABSPATH' ) || exit;

define( 'MYDL_VERSION', '1.0.1' );
define( 'MYDL_FILE', __FILE__ );
define( 'MYDL_DIR', plugin_dir_path( __FILE__ ) );
define( 'MYDL_URL', plugin_dir_url( __FILE__ ) );

spl_autoload_register(
	static function ( $class_name ) {
		if ( 0 !== strpos( $class_name, 'MYDL_' ) ) {
			return;
		}
		$slug = 'class-' . str_replace( '_', '-', strtolower( $class_name ) ) . '.php';
		foreach ( array( 'includes/', 'admin/' ) as $dir ) {
			$path = MYDL_DIR . $dir . $slug;
			if ( is_readable( $path ) ) {
				require_once $path;
				return;
			}
		}
	}
);

register_activation_hook( __FILE__, array( 'MYDL_Activator', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'MYDL_Activator', 'deactivate' ) );

add_action( 'plugins_loaded', array( 'MYDL_Plugin', 'instance' ) );
