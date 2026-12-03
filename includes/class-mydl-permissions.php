<?php
/**
 * Roles and permissions for the portal.
 *
 * Permissions are real WordPress capabilities added to roles, so they work with
 * current_user_can() and with any role-editor plugin a site already uses.
 *
 * @package MyBoardroomVault
 */

defined( 'ABSPATH' ) || exit;

/**
 * What each role may do in MyBoardroomVault.
 */
class MYDL_Permissions {

	/** Role created for people who run the library without other WordPress access. */
	const MANAGER_ROLE = 'mydl_library_manager';

	/** Board role (also offered by the setup wizard). */
	const BOARD_ROLE = 'mydl_board';

	/** Prefix for roles added on the Roles screen. */
	const CUSTOM_PREFIX = 'mydl_role_';

	/**
	 * Every permission, in display order.
	 *
	 * @return array<string,array{0:string,1:string}> Capability => label, description.
	 */
	public static function caps() {
		return array(
			'mydl_submit_forms'     => array( __( 'Submit forms', 'myboardroomvault' ), __( 'Send requests such as an architectural change or records request.', 'myboardroomvault' ) ),
			'mydl_get_alerts'       => array( __( 'Email alerts', 'myboardroomvault' ), __( 'Choose to get an email when new documents they can see are posted.', 'myboardroomvault' ) ),
			'mydl_upload_documents' => array( __( 'Add documents', 'myboardroomvault' ), __( 'Upload documents and create them from templates, and edit their own.', 'myboardroomvault' ) ),
			'mydl_manage_documents' => array( __( 'Manage all documents', 'myboardroomvault' ), __( 'Edit, publish, hide and remove any document, and see every document.', 'myboardroomvault' ) ),
			'mydl_manage_meetings'  => array( __( 'Manage meetings', 'myboardroomvault' ), __( 'Create and edit meetings and their paperwork.', 'myboardroomvault' ) ),
			'mydl_review_forms'     => array( __( 'Review forms', 'myboardroomvault' ), __( 'See submitted forms, reply and record decisions.', 'myboardroomvault' ) ),
			'mydl_manage_templates' => array( __( 'Manage templates', 'myboardroomvault' ), __( 'Add and remove the organization’s own templates.', 'myboardroomvault' ) ),
			'mydl_manage_members'   => array( __( 'Manage members', 'myboardroomvault' ), __( 'Invite people to the portal, change their role and remove access.', 'myboardroomvault' ) ),
		);
	}

	/**
	 * Standard permissions for each role, used the first time and by "Reset to standard".
	 *
	 * @return array<string,string[]>
	 */
	public static function defaults() {
		$all = array_keys( self::caps() );
		return array(
			'administrator'    => $all,
			'editor'           => $all,
			self::MANAGER_ROLE => $all,
			self::BOARD_ROLE   => array( 'mydl_submit_forms', 'mydl_get_alerts', 'mydl_upload_documents', 'mydl_manage_documents', 'mydl_manage_meetings', 'mydl_review_forms', 'mydl_manage_members' ),
			'author'           => array( 'mydl_submit_forms', 'mydl_get_alerts' ),
			'contributor'      => array( 'mydl_submit_forms', 'mydl_get_alerts' ),
			'subscriber'       => array( 'mydl_submit_forms', 'mydl_get_alerts' ),
		);
	}

	/**
	 * Create the standard roles and give them their permissions. Runs once per install or upgrade.
	 *
	 * @param bool $reset Also reset existing roles to the standard permissions.
	 */
	public static function install( $reset = false ) {
		// Only the first time (or on "Reset to standard"), so permissions an admin removed stay removed.
		if ( ! $reset && get_option( 'mydl_perms_installed' ) ) {
			return;
		}
		update_option( 'mydl_perms_installed', 1, false );
		if ( ! get_role( self::MANAGER_ROLE ) ) {
			add_role( self::MANAGER_ROLE, __( 'Library Manager', 'myboardroomvault' ), array( 'read' => true ) );
		}
		if ( ! get_role( self::BOARD_ROLE ) ) {
			add_role( self::BOARD_ROLE, __( 'Board Member', 'myboardroomvault' ), array( 'read' => true ) );
		}
		foreach ( self::defaults() as $slug => $caps ) {
			$role = get_role( $slug );
			if ( ! $role ) {
				continue;
			}
			foreach ( array_keys( self::caps() ) as $cap ) {
				$has = in_array( $cap, $caps, true );
				if ( $has && ! $role->has_cap( $cap ) ) {
					$role->add_cap( $cap );
				} elseif ( $reset && ! $has && $role->has_cap( $cap ) ) {
					$role->remove_cap( $cap );
				}
			}
		}
	}

	/**
	 * Give permissions added in an update to the roles that get them on a new install, without
	 * touching anything else an administrator has changed.
	 */
	public static function add_new_caps() {
		$defaults = self::defaults();
		foreach ( array( 'mydl_manage_members' ) as $cap ) {
			foreach ( $defaults as $slug => $caps ) {
				$role = get_role( $slug );
				if ( $role && in_array( $cap, $caps, true ) && ! $role->has_cap( $cap ) ) {
					$role->add_cap( $cap );
				}
			}
		}
	}

	/**
	 * Save the permission grid.
	 *
	 * @param array<string,string[]> $grid Role slug => granted capabilities.
	 */
	public static function save( $grid ) {
		$valid = array_keys( self::caps() );
		foreach ( wp_roles()->role_objects as $slug => $role ) {
			if ( 'administrator' === $slug ) {
				continue; // Administrators always keep everything.
			}
			$granted = isset( $grid[ $slug ] ) ? array_intersect( (array) $grid[ $slug ], $valid ) : array();
			foreach ( $valid as $cap ) {
				if ( in_array( $cap, $granted, true ) ) {
					$role->add_cap( $cap );
				} elseif ( $role->has_cap( $cap ) ) {
					$role->remove_cap( $cap );
				}
			}
		}
	}

	/**
	 * Add a role created on the Roles screen.
	 *
	 * @param string $name Display name.
	 * @return string|WP_Error Role slug.
	 */
	public static function add_role( $name ) {
		$name = trim( sanitize_text_field( $name ) );
		if ( '' === $name ) {
			return new WP_Error( 'mydl_role', __( 'Give the role a name.', 'myboardroomvault' ) );
		}
		$slug = self::CUSTOM_PREFIX . substr( sanitize_key( str_replace( ' ', '_', strtolower( remove_accents( $name ) ) ) ), 0, 40 );
		if ( self::CUSTOM_PREFIX === $slug ) {
			$slug .= strtolower( wp_generate_password( 6, false, false ) );
		}
		if ( get_role( $slug ) ) {
			return new WP_Error( 'mydl_role', __( 'A role with that name already exists.', 'myboardroomvault' ) );
		}
		add_role( $slug, $name, array( 'read' => true ) );
		return $slug;
	}

	/**
	 * Remove a role created on the Roles screen. People in it become Subscribers.
	 *
	 * @param string $slug Role slug.
	 * @return bool
	 */
	public static function remove_role( $slug ) {
		if ( 0 !== strpos( $slug, self::CUSTOM_PREFIX ) || ! get_role( $slug ) ) {
			return false;
		}
		foreach ( get_users(
			array(
				'role'   => $slug,
				'fields' => 'ID',
			)
		) as $user_id ) {
			$user = new WP_User( (int) $user_id );
			$user->remove_role( $slug );
			if ( ! $user->roles ) {
				$user->add_role( 'subscriber' );
			}
		}
		remove_role( $slug );
		return true;
	}

	/**
	 * Remove every MyBoardroomVault permission from every role (used on uninstall).
	 */
	public static function uninstall() {
		foreach ( wp_roles()->role_objects as $role ) {
			foreach ( array_keys( self::caps() ) as $cap ) {
				if ( $role->has_cap( $cap ) ) {
					$role->remove_cap( $cap );
				}
			}
		}
	}

	/**
	 * Whether the current user may do something.
	 *
	 * @param string $cap Capability.
	 * @return bool
	 */
	public static function can( $cap ) {
		return is_user_logged_in() && ( current_user_can( $cap ) || current_user_can( 'manage_options' ) );
	}

	/**
	 * Whether the current user may edit a particular document.
	 *
	 * @param int $doc_id Document ID.
	 * @return bool
	 */
	public static function can_edit_document( $doc_id ) {
		$post = get_post( $doc_id );
		if ( ! $post || MYDL_Post_Types::DOCUMENT !== $post->post_type || 'trash' === $post->post_status ) {
			return false;
		}
		if ( self::can( 'mydl_manage_documents' ) || current_user_can( 'edit_post', $doc_id ) ) {
			return true;
		}
		return self::can( 'mydl_upload_documents' ) && get_current_user_id() === (int) $post->post_author;
	}

	/**
	 * Whether the current user may attach a document to a meeting.
	 *
	 * Meeting managers may use any meeting; others only published meetings they can see,
	 * so a draft or restricted meeting's details never reach them through a template.
	 *
	 * @param int $meeting_id Meeting ID.
	 * @return bool
	 */
	public static function can_attach_meeting( $meeting_id ) {
		$post = get_post( $meeting_id );
		if ( ! $post || MYDL_Post_Types::MEETING !== $post->post_type || 'trash' === $post->post_status ) {
			return false;
		}
		if ( self::can( 'mydl_manage_meetings' ) || current_user_can( 'edit_post', $post->ID ) ) {
			return true;
		}
		return 'publish' === $post->post_status && MYDL_Access::can_view( $post->ID );
	}

	/**
	 * Whether the current user may mark a document as a meeting's official agenda, minutes or packet.
	 *
	 * @return bool
	 */
	public static function can_set_official_role() {
		return self::can( 'mydl_manage_meetings' ) || self::can( 'mydl_manage_documents' ) || current_user_can( 'edit_pages' );
	}

	/**
	 * Meetings the current user may attach documents to, newest first.
	 *
	 * @return WP_Post[]
	 */
	public static function attachable_meetings() {
		$list = get_posts(
			array(
				'post_type'      => MYDL_Post_Types::MEETING,
				'post_status'    => array( 'publish', 'draft' ),
				'posts_per_page' => 100,
				'orderby'        => 'date',
				'order'          => 'DESC',
			)
		);
		$list = array_values( array_filter( $list, static fn( $m ) => self::can_attach_meeting( $m->ID ) ) );
		// Newest meeting date first; meetings without a date yet go to the top so they're easy to find.
		usort(
			$list,
			static function ( $a, $b ) {
				$da = (string) get_post_meta( $a->ID, '_mydl_meeting_date', true );
				$db = (string) get_post_meta( $b->ID, '_mydl_meeting_date', true );
				return strcmp( '' === $db ? '9999' : $db, '' === $da ? '9999' : $da );
			}
		);
		return array_slice( $list, 0, 50 );
	}

	/**
	 * Whether the current user has any of the portal's management permissions.
	 *
	 * @return bool
	 */
	public static function can_manage_anything() {
		return self::can( 'mydl_upload_documents' ) || self::can( 'mydl_manage_documents' ) || self::can( 'mydl_manage_meetings' );
	}
}
