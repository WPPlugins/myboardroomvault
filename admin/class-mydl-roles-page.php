<?php
/**
 * Roles and permissions screen.
 *
 * @package MyBoardroomVault
 */

defined( 'ABSPATH' ) || exit;

/**
 * A grid of roles and permissions the site owner can tick.
 */
class MYDL_Roles_Page {

	/**
	 * Hook in.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 11 );
		add_action( 'admin_post_mydl_save_roles', array( __CLASS__, 'handle_save' ) );
		add_action( 'admin_post_mydl_add_role', array( __CLASS__, 'handle_add' ) );
		add_action( 'admin_post_mydl_remove_role', array( __CLASS__, 'handle_remove' ) );
	}

	/**
	 * Submenu page.
	 */
	public static function menu() {
		add_submenu_page( MYDL_Admin::MENU, __( 'Roles and permissions', 'myboardroomvault' ), __( 'Roles', 'myboardroomvault' ), 'manage_options', 'mydl-roles', array( __CLASS__, 'render' ) );
	}

	/**
	 * Address of the screen.
	 *
	 * @param array $args Query arguments.
	 * @return string
	 */
	private static function url( $args = array() ) {
		return MYDL_Admin::signed_url( $args, admin_url( MYDL_Admin::MENU . '&page=mydl-roles' ) );
	}

	/**
	 * Check permission (each handler checks its own nonce).
	 */
	private static function guard() {
		if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'promote_users' ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'myboardroomvault' ), '', array( 'response' => 403 ) );
		}
	}

	/**
	 * Save the grid.
	 */
	public static function handle_save() {
		self::guard();
		check_admin_referer( 'mydl_save_roles' );
		if ( isset( $_POST['mydl_reset'] ) ) {
			MYDL_Permissions::install( true );
			wp_safe_redirect( self::url( array( 'mydl_done' => 'reset' ) ) );
			exit;
		}
		$grid = array();
		if ( isset( $_POST['mydl_caps'] ) && is_array( $_POST['mydl_caps'] ) ) {
			// Every value is sanitized by map_deep(); keys are sanitized here, and both are checked against known roles and capabilities in save().
			$posted = map_deep( wp_unslash( $_POST['mydl_caps'] ), 'sanitize_key' );
			foreach ( $posted as $role => $caps ) {
				$grid[ sanitize_key( $role ) ] = array_map( 'sanitize_key', (array) $caps );
			}
		}
		MYDL_Permissions::save( $grid );
		wp_safe_redirect( self::url( array( 'mydl_done' => 'saved' ) ) );
		exit;
	}

	/**
	 * Add a role.
	 */
	public static function handle_add() {
		self::guard();
		check_admin_referer( 'mydl_add_role' );
		$result = MYDL_Permissions::add_role( isset( $_POST['mydl_role_name'] ) ? sanitize_text_field( wp_unslash( $_POST['mydl_role_name'] ) ) : '' );
		wp_safe_redirect( self::url( is_wp_error( $result ) ? array( 'mydl_error' => 'role' ) : array( 'mydl_done' => 'added' ) ) );
		exit;
	}

	/**
	 * Remove a custom role.
	 */
	public static function handle_remove() {
		self::guard();
		check_admin_referer( 'mydl_remove_role' );
		MYDL_Permissions::remove_role( isset( $_POST['mydl_role'] ) ? sanitize_key( wp_unslash( $_POST['mydl_role'] ) ) : '' );
		wp_safe_redirect( self::url( array( 'mydl_done' => 'removed' ) ) );
		exit;
	}

	/**
	 * Render.
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$result = MYDL_Admin::signed_args( array( 'mydl_done', 'mydl_error' ) );
		$done   = sanitize_key( $result['mydl_done'] );
		$error  = sanitize_key( $result['mydl_error'] );
		$messages = array(
			'saved'   => __( 'Permissions saved.', 'myboardroomvault' ),
			'reset'   => __( 'Permissions reset to the standard setup.', 'myboardroomvault' ),
			'added'   => __( 'Role added. Tick what it can do, then save.', 'myboardroomvault' ),
			'removed' => __( 'Role removed. Anyone who had it is now a Subscriber.', 'myboardroomvault' ),
		);

		echo '<div class="wrap mydl-wrap mydl-roles"><h1 class="mydl-page-title">' . esc_html__( 'Roles and permissions', 'myboardroomvault' ) . '</h1>';
		echo '<p class="mydl-lead">' . esc_html__( 'Decide what each group of people can do in the portal. Who can see each document is still set on the document, category or meeting. Administrators can always do everything. Each person has one role.', 'myboardroomvault' ) . '</p>';
		if ( isset( $messages[ $done ] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $messages[ $done ] ) . '</p></div>';
		}
		if ( 'role' === $error ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'The role could not be added. Choose a different name.', 'myboardroomvault' ) . '</p></div>';
		}

		$caps  = MYDL_Permissions::caps();
		$roles = wp_roles()->role_objects;
		$names = wp_roles()->get_names();
		$order = array_merge( array( 'administrator', 'editor', MYDL_Permissions::MANAGER_ROLE, MYDL_Permissions::BOARD_ROLE ), array_keys( $roles ) );

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'mydl_save_roles' );
		echo '<input type="hidden" name="action" value="mydl_save_roles">';
		echo '<div class="mydl-card-panel mydl-grid-wrap"><table class="mydl-grid"><thead><tr><th scope="col" class="mydl-grid-role">' . esc_html__( 'Role', 'myboardroomvault' ) . '</th>';
		foreach ( $caps as $info ) {
			echo '<th scope="col"><span class="mydl-grid-cap">' . esc_html( $info[0] ) . '</span><span class="mydl-grid-desc">' . esc_html( $info[1] ) . '</span></th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( array_unique( $order ) as $slug ) {
			if ( ! isset( $roles[ $slug ] ) ) {
				continue;
			}
			$role   = $roles[ $slug ];
			$locked = 'administrator' === $slug;
			$users  = count_users();
			$count  = (int) ( $users['avail_roles'][ $slug ] ?? 0 );
			echo '<tr><th scope="row" class="mydl-grid-role"><span class="mydl-grid-name">' . esc_html( translate_user_role( $names[ $slug ] ) ) . '</span>';
			/* translators: %s: number of people. */
			echo '<span class="mydl-grid-count">' . esc_html( sprintf( _n( '%s person', '%s people', $count, 'myboardroomvault' ), number_format_i18n( $count ) ) ) . '</span>';
			if ( 0 === strpos( $slug, MYDL_Permissions::CUSTOM_PREFIX ) ) {
				printf( '<button type="submit" class="mydl-linkbtn mydl-grid-remove" form="mydl-remove-%1$s">%2$s</button>', esc_attr( $slug ), esc_html__( 'Remove role', 'myboardroomvault' ) );
			}
			echo '</th>';
			foreach ( array_keys( $caps ) as $cap ) {
				$on = $locked || $role->has_cap( $cap );
				printf(
					'<td><label class="mydl-grid-check"><input type="checkbox" name="mydl_caps[%1$s][]" value="%2$s"%3$s%4$s><span class="screen-reader-text">%5$s</span></label></td>',
					esc_attr( $slug ),
					esc_attr( $cap ),
					checked( $on, true, false ),
					disabled( $locked, true, false ),
					/* translators: 1: permission, 2: role. */
					esc_html( sprintf( __( '%1$s for %2$s', 'myboardroomvault' ), $caps[ $cap ][0], translate_user_role( $names[ $slug ] ) ) )
				);
			}
			echo '</tr>';
		}
		echo '</tbody></table></div>';
		echo '<p class="mydl-roles-actions"><button type="submit" class="button button-primary">' . esc_html__( 'Save permissions', 'myboardroomvault' ) . '</button> <button type="submit" class="button" name="mydl_reset" value="1">' . esc_html__( 'Reset to standard', 'myboardroomvault' ) . '</button></p>';
		echo '</form>';

		foreach ( array_keys( $roles ) as $slug ) {
			if ( 0 === strpos( $slug, MYDL_Permissions::CUSTOM_PREFIX ) ) {
				echo wp_kses( '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" id="mydl-remove-' . esc_attr( $slug ) . '">' . wp_nonce_field( 'mydl_remove_role', '_wpnonce', true, false ) . '<input type="hidden" name="action" value="mydl_remove_role"><input type="hidden" name="mydl_role" value="' . esc_attr( $slug ) . '"></form>', MYDL_Plugin::allowed_html() );
			}
		}

		echo '<section class="mydl-card-panel mydl-pad mydl-add-role"><h2>' . esc_html__( 'Add a role', 'myboardroomvault' ) . '</h2><p>' . esc_html__( 'For example Treasurer, Architectural Committee or Property Manager. New roles start with no permissions.', 'myboardroomvault' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="mydl-inline-form">';
		wp_nonce_field( 'mydl_add_role' );
		echo '<input type="hidden" name="action" value="mydl_add_role"><label class="screen-reader-text" for="mydl_role_name">' . esc_html__( 'Role name', 'myboardroomvault' ) . '</label><input type="text" id="mydl_role_name" name="mydl_role_name" maxlength="60" placeholder="' . esc_attr__( 'Role name', 'myboardroomvault' ) . '" required> <button type="submit" class="mydl-btn mydl-btn-primary">' . esc_html__( 'Add role', 'myboardroomvault' ) . '</button></form>';
		echo '<p class="description">' . esc_html__( 'Each person has one role. Invite people and choose their role on the Members tab of the portal, or under Users in WordPress.', 'myboardroomvault' );
		if ( MYDL_Portal::page_id() ) {
			echo ' <a href="' . esc_url( MYDL_Portal::url( array( 'mydl_tab' => 'members' ), (string) get_permalink( MYDL_Portal::page_id() ) ) ) . '">' . esc_html__( 'Open Members', 'myboardroomvault' ) . '</a> ·';
		}
		echo ' <a href="' . esc_url( admin_url( 'users.php' ) ) . '">' . esc_html__( 'Open Users', 'myboardroomvault' ) . '</a></p></section>';
		echo '</div>';
	}
}
