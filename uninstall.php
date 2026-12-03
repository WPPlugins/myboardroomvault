<?php
/**
 * Uninstall MyBoardroomVault.
 *
 * Settings are always removed. Documents, meetings, categories and files are removed only when the
 * "Also delete all documents, meetings and uploaded files" setting is ticked.
 *
 * @package MyBoardroomVault
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$mydl_remove_all = (int) get_option( 'mydl_remove_data', 0 );

if ( $mydl_remove_all ) {
	// The plugin is not loaded during uninstall, so register what we need to clean up.
	require_once __DIR__ . '/includes/class-mydl-post-types.php';
	MYDL_Post_Types::register();

	// The library's storage folder inside uploads.
	$mydl_folder  = (string) get_option( 'mydl_storage_folder', '' );
	$mydl_uploads = wp_upload_dir( null, false );
	$mydl_dir     = preg_match( '/^(myboardroomvault|mydoclibrary)-[a-z0-9]{16}$/', $mydl_folder ) ? untrailingslashit( $mydl_uploads['basedir'] ) . '/' . $mydl_folder : '';

	// Custom template files.
	$mydl_templates = get_option( 'mydl_custom_templates', array() );
	if ( $mydl_dir && is_array( $mydl_templates ) ) {
		foreach ( $mydl_templates as $mydl_template ) {
			$mydl_file = is_array( $mydl_template ) ? (string) ( $mydl_template['file'] ?? '' ) : '';
			if ( preg_match( '/^[a-z0-9]{32}\.docx$/', $mydl_file ) && is_file( $mydl_dir . '/' . $mydl_file ) ) {
				wp_delete_file( $mydl_dir . '/' . $mydl_file );
			}
		}
	}

	$mydl_ids = get_posts(
		array(
			'post_type'      => array( 'mydl_document', 'mydl_meeting', 'mydl_request' ),
			'post_status'    => array_keys( get_post_stati() ),
			'posts_per_page' => -1,
			'fields'         => 'ids',
		)
	);
	foreach ( $mydl_ids as $mydl_id ) {
		// Document versions and request attachments.
		$mydl_versions = array_merge( (array) get_post_meta( $mydl_id, '_mydl_versions', true ), (array) get_post_meta( $mydl_id, '_mydl_files', true ) );
		if ( $mydl_dir ) {
			foreach ( $mydl_versions as $mydl_version ) {
				if ( ! is_array( $mydl_version ) ) {
					continue;
				}
				$mydl_file = (string) ( $mydl_version['file'] ?? '' );
				if ( preg_match( '/^[a-z0-9]{32}\.[a-z0-9]{1,5}$/', $mydl_file ) && is_file( $mydl_dir . '/' . $mydl_file ) ) {
					wp_delete_file( $mydl_dir . '/' . $mydl_file );
				}
			}
		}
		wp_delete_post( $mydl_id, true );
	}

	foreach ( array( 'mydl_category', 'mydl_meeting_type' ) as $mydl_taxonomy ) {
		$mydl_terms = get_terms(
			array(
				'taxonomy'   => $mydl_taxonomy,
				'hide_empty' => false,
				'fields'     => 'ids',
			)
		);
		if ( is_array( $mydl_terms ) ) {
			foreach ( $mydl_terms as $mydl_term ) {
				wp_delete_term( (int) $mydl_term, $mydl_taxonomy );
			}
		}
	}

	// Remove the plugin's own storage folder.
	if ( $mydl_dir ) {
		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		if ( WP_Filesystem() ) {
			global $wp_filesystem;
			$wp_filesystem->delete( $mydl_dir, true );
		}
	}

	// Roles this plugin created. Anyone left without a role becomes a Subscriber.
	foreach ( array_keys( wp_roles()->roles ) as $mydl_role ) {
		if ( in_array( $mydl_role, array( 'mydl_board', 'mydl_library_manager' ), true ) || 0 === strpos( $mydl_role, 'mydl_role_' ) ) {
			foreach ( get_users(
				array(
					'role'   => $mydl_role,
					'fields' => 'ID',
				)
			) as $mydl_user_id ) {
				$mydl_user = new WP_User( (int) $mydl_user_id );
				$mydl_user->remove_role( $mydl_role );
				if ( ! $mydl_user->roles ) {
					$mydl_user->add_role( 'subscriber' );
				}
			}
			remove_role( $mydl_role );
		}
	}
	delete_metadata( 'user', 0, 'mydl_alerts', '', true );
	delete_metadata( 'user', 0, 'mydl_last_login', '', true );
	delete_metadata( 'user', 0, '_mydl_new_email', '', true );
}

// Permissions are removed from every role; a fresh install sets up the standard ones again.
foreach ( wp_roles()->role_objects as $mydl_role_object ) {
	foreach ( array( 'mydl_submit_forms', 'mydl_get_alerts', 'mydl_upload_documents', 'mydl_manage_documents', 'mydl_manage_meetings', 'mydl_review_forms', 'mydl_manage_templates', 'mydl_manage_members' ) as $mydl_cap ) {
		if ( $mydl_role_object->has_cap( $mydl_cap ) ) {
			$mydl_role_object->remove_cap( $mydl_cap );
		}
	}
}

foreach ( array( 'mydl_default_access', 'mydl_style', 'mydl_accent', 'mydl_remove_data', 'mydl_version', 'mydl_storage_folder', 'mydl_wizard_done', 'mydl_preset', 'mydl_page_id', 'mydl_org_name', 'mydl_custom_templates', 'mydl_portal_page_id', 'mydl_perms_installed', 'mydl_portal_layout' ) as $mydl_option ) {
	if ( ! $mydl_remove_all && in_array( $mydl_option, array( 'mydl_custom_templates', 'mydl_storage_folder', 'mydl_default_access', 'mydl_style', 'mydl_accent', 'mydl_wizard_done', 'mydl_page_id', 'mydl_preset', 'mydl_portal_page_id', 'mydl_portal_layout' ), true ) ) {
		continue; // Documents are kept, so keep the settings that decide who can see them.
	}
	delete_option( $mydl_option );
}
delete_transient( 'mydl_protection_test' );
delete_transient( 'mydl_no_portal' );
if ( $mydl_remove_all ) {
	// WordPress keeps these for the plugin's category lists.
	delete_option( 'mydl_category_children' );
	delete_option( 'mydl_meeting_type_children' );
}
delete_transient( 'mydl_redirect_to_wizard' );
