<?php
/**
 * Members screen in the portal: invite people, change their role, remove access.
 *
 * @package MyBoardroomVault
 */

defined( 'ABSPATH' ) || exit;

/**
 * Lets the board manage who can use the portal without going into WordPress.
 *
 * Safety rules:
 * - Only "portal roles" can be given here: roles whose only permissions are reading the site and
 *   MyBoardroomVault permissions (Subscriber, Board Member, Library Manager and roles added on the
 *   Roles screen). Administrator, Editor, Author and other WordPress roles never appear.
 * - Only people whose every role is a portal role can be changed here, so nobody can demote or
 *   remove an administrator or editor from the portal.
 * - A person can only give roles whose MyBoardroomVault permissions they hold themselves, so nobody
 *   can make someone more powerful than they are.
 * - Nobody can change or remove their own account here.
 */
class MYDL_Members {

	/**
	 * Hook in.
	 */
	public static function init() {
		foreach ( array( 'member_invite', 'member_save', 'member_resend', 'member_remove' ) as $action ) {
			add_action( 'admin_post_mydl_portal_' . $action, array( __CLASS__, 'handle_' . substr( $action, 7 ) ) );
		}
		add_action( 'wp_login', array( __CLASS__, 'remember_sign_in' ), 10, 2 );
	}

	/**
	 * Record when someone last signed in, so the board can see who hasn't used the portal yet.
	 *
	 * @param string  $login User login.
	 * @param WP_User $user  User.
	 */
	public static function remember_sign_in( $login, $user ) {
		if ( $user instanceof WP_User ) {
			update_user_meta( $user->ID, 'mydl_last_login', time() );
		}
	}

	/**
	 * Whether the current user may manage members.
	 *
	 * @return bool
	 */
	public static function can_manage() {
		return MYDL_Permissions::can( 'mydl_manage_members' );
	}

	/**
	 * Roles that can be given in the portal, by slug => name, limited to what the current user may give.
	 *
	 * @return array<string,string>
	 */
	public static function assignable_roles() {
		$mine  = array_keys( MYDL_Permissions::caps() );
		$out   = array();
		$names = wp_roles()->get_names();
		foreach ( wp_roles()->role_objects as $slug => $role ) {
			if ( ! self::is_portal_role( $slug ) ) {
				continue;
			}
			$ok = true;
			foreach ( array_keys( array_filter( (array) $role->capabilities ) ) as $cap ) {
				if ( in_array( $cap, $mine, true ) && ! MYDL_Permissions::can( $cap ) ) {
					$ok = false; // Can't hand out a permission you don't have.
					break;
				}
			}
			if ( $ok ) {
				$out[ $slug ] = translate_user_role( $names[ $slug ] );
			}
		}
		// Plain members first, then the rest alphabetically.
		uksort(
			$out,
			static function ( $a, $b ) use ( $out ) {
				if ( 'subscriber' === $a || 'subscriber' === $b ) {
					return 'subscriber' === $a ? -1 : 1;
				}
				return strcasecmp( $out[ $a ], $out[ $b ] );
			}
		);
		return $out;
	}

	/**
	 * A role with no WordPress powers beyond reading: only "read", "level_0" and MyBoardroomVault permissions.
	 *
	 * @param string $slug Role slug.
	 * @return bool
	 */
	public static function is_portal_role( $slug ) {
		$role = get_role( $slug );
		if ( ! $role || 'administrator' === $slug ) {
			return false;
		}
		$allowed = array_merge( array( 'read', 'level_0' ), array_keys( MYDL_Permissions::caps() ) );
		foreach ( array_keys( array_filter( (array) $role->capabilities ) ) as $cap ) {
			if ( ! in_array( $cap, $allowed, true ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Whether the current user may change this person here.
	 *
	 * @param WP_User|false $user Person.
	 * @return bool
	 */
	public static function can_edit( $user ) {
		if ( ! $user instanceof WP_User || ! $user->exists() || ! self::can_manage() || get_current_user_id() === (int) $user->ID ) {
			return false;
		}
		if ( is_multisite() && ! is_user_member_of_blog( $user->ID ) ) {
			return false;
		}
		$assignable = self::assignable_roles();
		foreach ( (array) $user->roles as $role ) {
			if ( ! isset( $assignable[ $role ] ) ) {
				return false; // Has a role this person can't manage (for example Administrator or Editor).
			}
		}
		// Permissions given to the person directly (not through a role) count too.
		$mydl    = array_keys( MYDL_Permissions::caps() );
		$allowed = array_merge( array( 'read', 'level_0' ), $mydl );
		foreach ( array_keys( array_filter( (array) $user->caps ) ) as $cap ) {
			if ( isset( $assignable[ $cap ] ) ) {
				continue; // A role name.
			}
			if ( ! in_array( $cap, $allowed, true ) || ! MYDL_Permissions::can( $cap ) ) {
				return false;
			}
		}
		// Also catches powers other plugins add on the fly.
		foreach ( array( 'edit_posts', 'upload_files', 'list_users', 'create_users', 'edit_users', 'promote_users', 'delete_users', 'unfiltered_html', 'moderate_comments', 'manage_options' ) as $power ) {
			if ( user_can( $user, $power ) ) {
				return false;
			}
		}
		// People who manage members can only be changed by an administrator or by someone with more permissions,
		// so board members can't remove or demote each other.
		if ( user_can( $user, 'mydl_manage_members' ) && ! current_user_can( 'manage_options' ) ) {
			$theirs = array_filter( $mydl, static fn( $c ) => user_can( $user, $c ) );
			$mine   = array_filter( $mydl, static fn( $c ) => MYDL_Permissions::can( $c ) );
			if ( array_diff( $theirs, $mine ) || count( $theirs ) >= count( $mine ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * A view choice from the address (a registered query variable; display only).
	 *
	 * @param string $key Key.
	 * @return string
	 */
	private static function q( $key ) {
		return MYDL_Plugin::query_var( $key );
	}

	/**
	 * Human "last signed in" text.
	 *
	 * @param int $user_id User ID.
	 * @return string
	 */
	private static function last_seen( $user_id ) {
		$time = (int) get_user_meta( $user_id, 'mydl_last_login', true );
		if ( ! $time ) {
			return __( 'Hasn’t signed in yet', 'myboardroomvault' );
		}
		/* translators: %s: time ago, for example "3 days". */
		return sprintf( __( '%s ago', 'myboardroomvault' ), human_time_diff( $time ) );
	}

	/*
	---------------------------------------------------------------------
	 * Views.
	 * ------------------------------------------------------------------- */

	/**
	 * The list of members.
	 */
	public static function render_list() {
		if ( ! self::can_manage() ) {
			return;
		}
		$roles  = self::assignable_roles();
		$search = self::q( 'mydl_s' );
		$filter = sanitize_key( self::q( 'mydl_role' ) );
		MYDL_Portal::head(
			__( 'Members', 'myboardroomvault' ),
			__( 'Invite people to the portal, choose what they can do, and remove access when someone moves away.', 'myboardroomvault' ),
			array( __( 'Invite someone', 'myboardroomvault' ) => array( MYDL_Portal::url( array( 'mydl_tab' => 'member-new' ) ), true ) )
		);

		echo '<form class="mydl-p-searchbar" method="get" action="' . esc_url( MYDL_Portal::url() ) . '" role="search">';
		foreach ( wp_parse_args( (string) wp_parse_url( MYDL_Portal::url(), PHP_URL_QUERY ) ) as $k => $v ) {
			echo '<input type="hidden" name="' . esc_attr( $k ) . '" value="' . esc_attr( $v ) . '">';
		}
		echo '<input type="hidden" name="mydl_tab" value="members">';
		echo '<label class="screen-reader-text" for="mydl-msearch">' . esc_html__( 'Search members', 'myboardroomvault' ) . '</label><input type="search" id="mydl-msearch" name="mydl_s" value="' . esc_attr( $search ) . '" placeholder="' . esc_attr__( 'Search by name or email', 'myboardroomvault' ) . '">';
		echo '<label class="screen-reader-text" for="mydl-mrole">' . esc_html__( 'Role', 'myboardroomvault' ) . '</label><select id="mydl-mrole" name="mydl_role"><option value="">' . esc_html__( 'Everyone', 'myboardroomvault' ) . '</option>';
		foreach ( $roles as $slug => $name ) {
			printf( '<option value="%1$s"%2$s>%3$s</option>', esc_attr( $slug ), selected( $filter, $slug, false ), esc_html( 'subscriber' === $slug ? __( 'Member', 'myboardroomvault' ) : $name ) );
		}
		echo '</select><button type="submit" class="mydl-button mydl-button-ghost">' . esc_html__( 'Search', 'myboardroomvault' ) . '</button></form>';

		if ( ! $roles ) {
			echo '<p class="mydl-p-empty">' . esc_html__( 'There are no roles you can give yet.', 'myboardroomvault' ) . '</p>';
			return;
		}
		$args = array(
			'role__in' => isset( $roles[ $filter ] ) ? array( $filter ) : array_keys( $roles ),
			'number'   => 100,
			'orderby'  => 'display_name',
			'order'    => 'ASC',
		);
		if ( '' !== $search ) {
			$args['search']         = '*' . $search . '*';
			$args['search_columns'] = array( 'user_login', 'user_email', 'display_name' );
		}
		$people = get_users( $args );
		if ( ! $people ) {
			echo '<p class="mydl-p-empty">' . esc_html( '' !== $search ? __( 'Nobody matches that search.', 'myboardroomvault' ) : __( 'Nobody here yet. Invite your first member.', 'myboardroomvault' ) ) . '</p>';
			return;
		}
		$names = wp_roles()->get_names();
		echo '<table class="mydl-p-table"><thead><tr><th scope="col">' . esc_html__( 'Name', 'myboardroomvault' ) . '</th><th scope="col">' . esc_html__( 'Role', 'myboardroomvault' ) . '</th><th scope="col">' . esc_html__( 'Last signed in', 'myboardroomvault' ) . '</th><th scope="col"><span class="screen-reader-text">' . esc_html__( 'Actions', 'myboardroomvault' ) . '</span></th></tr></thead><tbody>';
		foreach ( $people as $person ) {
			$role_names = array();
			foreach ( (array) $person->roles as $r ) {
				$role_names[] = 'subscriber' === $r ? __( 'Member', 'myboardroomvault' ) : ( isset( $names[ $r ] ) ? translate_user_role( $names[ $r ] ) : $r );
			}
			$editable = self::can_edit( $person );
			echo '<tr><td><span class="mydl-p-strong">' . esc_html( $person->display_name ) . '</span><span class="mydl-p-muted">' . esc_html( $person->user_email ) . '</span></td>';
			echo '<td class="mydl-p-muted-cell">' . esc_html( implode( ', ', $role_names ) ) . '</td>';
			echo '<td class="mydl-p-muted-cell">' . esc_html( self::last_seen( $person->ID ) ) . '</td>';
			echo '<td class="mydl-p-right">';
			if ( $editable ) {
				echo '<a class="mydl-button mydl-button-ghost mydl-button-sm" href="' . esc_url(
					MYDL_Portal::url(
						array(
							'mydl_tab' => 'member-edit',
							'user'     => $person->ID,
						)
					)
				) . '">' . esc_html__( 'Edit', 'myboardroomvault' ) . '<span class="screen-reader-text"> ' . esc_html( $person->display_name ) . '</span></a>';
			} elseif ( get_current_user_id() === (int) $person->ID ) {
				echo '<span class="mydl-p-muted">' . esc_html__( 'You', 'myboardroomvault' ) . '</span>';
			}
			echo '</td></tr>';
		}
		echo '</tbody></table>';
		if ( count( $people ) >= 100 ) {
			echo '<p class="mydl-p-muted">' . esc_html__( 'Showing the first 100. Search to find someone else.', 'myboardroomvault' ) . '</p>';
		}
	}

	/**
	 * Invite form.
	 */
	public static function render_invite() {
		if ( ! self::can_manage() ) {
			return;
		}
		$roles = self::assignable_roles();
		MYDL_Portal::head(
			__( 'Invite someone', 'myboardroomvault' ),
			__( 'They get an email with a link to choose their password, then they can sign in to the portal.', 'myboardroomvault' ),
			array( __( 'Back to members', 'myboardroomvault' ) => array( MYDL_Portal::url( array( 'mydl_tab' => 'members' ) ), false ) )
		);
		echo wp_kses( MYDL_Portal::form( 'member_invite', false, 'mydl-p-panel mydl-p-memberform' ), MYDL_Plugin::allowed_html() );
		echo '<div class="mydl-p-cols">';
		echo '<p class="mydl-p-field"><label for="mydl-mfirst">' . esc_html__( 'First name', 'myboardroomvault' ) . '</label><input type="text" id="mydl-mfirst" name="mydl_first" maxlength="60" required autocomplete="off"></p>';
		echo '<p class="mydl-p-field"><label for="mydl-mlast">' . esc_html__( 'Last name', 'myboardroomvault' ) . '</label><input type="text" id="mydl-mlast" name="mydl_last" maxlength="60" autocomplete="off"></p>';
		echo '</div>';
		echo '<p class="mydl-p-field"><label for="mydl-memail">' . esc_html__( 'Email', 'myboardroomvault' ) . '</label><input type="email" id="mydl-memail" name="mydl_email" required autocomplete="off"></p>';
		self::role_select( $roles, 'subscriber' );
		echo '<p class="mydl-p-save"><button type="submit" class="mydl-button">' . esc_html__( 'Send invitation', 'myboardroomvault' ) . '</button></p></form>';
	}

	/**
	 * Edit one member.
	 *
	 * @param int $user_id User ID.
	 */
	public static function render_edit( $user_id ) {
		$user = get_userdata( $user_id );
		if ( ! self::can_edit( $user ) ) {
			MYDL_Portal::head( __( 'Members', 'myboardroomvault' ) );
			echo '<p class="mydl-p-empty">' . esc_html__( 'You can’t change this person here.', 'myboardroomvault' ) . ' <a href="' . esc_url( MYDL_Portal::url( array( 'mydl_tab' => 'members' ) ) ) . '">' . esc_html__( 'Back to members', 'myboardroomvault' ) . '</a></p>';
			return;
		}
		$roles   = self::assignable_roles();
		$current = (string) ( $user->roles ? reset( $user->roles ) : 'subscriber' );
		MYDL_Portal::head(
			$user->display_name,
			$user->user_email . ' · ' . self::last_seen( $user->ID ),
			array( __( 'Back to members', 'myboardroomvault' ) => array( MYDL_Portal::url( array( 'mydl_tab' => 'members' ) ), false ) )
		);
		echo '<div class="mydl-p-grid"><div class="mydl-p-main">';
		echo wp_kses( MYDL_Portal::form( 'member_save', false, 'mydl-p-panel mydl-p-memberform' ), MYDL_Plugin::allowed_html() );
		echo '<input type="hidden" name="mydl_user" value="' . esc_attr( (string) $user->ID ) . '">';
		self::role_select( $roles, $current );
		echo '<p class="mydl-p-save"><button type="submit" class="mydl-button">' . esc_html__( 'Save role', 'myboardroomvault' ) . '</button></p></form>';
		echo '</div><aside class="mydl-p-side">';
		echo '<section class="mydl-p-side-block"><h3 class="mydl-p-h3">' . esc_html__( 'Sign-in email', 'myboardroomvault' ) . '</h3><p class="mydl-p-muted">' . esc_html__( 'Sends a new link to choose a password. Use it if the invitation got lost or they forgot their password.', 'myboardroomvault' ) . '</p>';
		echo wp_kses( MYDL_Portal::form( 'member_resend' ), MYDL_Plugin::allowed_html() );
		echo '<input type="hidden" name="mydl_user" value="' . esc_attr( (string) $user->ID ) . '"><p><button type="submit" class="mydl-button mydl-button-ghost">' . esc_html__( 'Send a new sign-in link', 'myboardroomvault' ) . '</button></p></form></section>';
		echo '<section class="mydl-p-side-block"><details class="mydl-p-danger"><summary>' . esc_html__( 'Remove access', 'myboardroomvault' ) . '</summary>';
		echo wp_kses( MYDL_Portal::form( 'member_remove' ), MYDL_Plugin::allowed_html() );
		echo '<input type="hidden" name="mydl_user" value="' . esc_attr( (string) $user->ID ) . '">';
		echo '<p>' . esc_html__( 'Their account is deleted and they can no longer sign in. Documents they added and requests they sent are kept, under the site administrator’s name.', 'myboardroomvault' ) . '</p>';
		echo '<p><label class="mydl-p-check"><input type="checkbox" name="mydl_confirm" value="1" required> ' . esc_html__( 'Yes, remove their access', 'myboardroomvault' ) . '</label></p>';
		echo '<p><button type="submit" class="mydl-button mydl-button-danger">' . esc_html__( 'Remove access', 'myboardroomvault' ) . '</button></p></form></details></section>';
		echo '</aside></div>';
	}

	/**
	 * Role choice with a short note about what each role can do.
	 *
	 * @param array<string,string> $roles   Roles.
	 * @param string               $current Selected role.
	 */
	private static function role_select( $roles, $current ) {
		echo '<fieldset class="mydl-p-choices mydl-p-rolepick"><legend>' . esc_html__( 'Role', 'myboardroomvault' ) . '</legend>';
		$labels = MYDL_Permissions::caps();
		foreach ( $roles as $slug => $name ) {
			$role = get_role( $slug );
			$can  = array();
			foreach ( $labels as $cap => $info ) {
				if ( $role && $role->has_cap( $cap ) ) {
					$can[] = $info[0];
				}
			}
			$note = $can ? implode( ', ', $can ) : __( 'View documents for members', 'myboardroomvault' );
			printf(
				'<label class="mydl-p-choice"><input type="radio" name="mydl_role" value="%1$s"%2$s required><span><span class="mydl-p-choice-label">%3$s</span><span class="mydl-p-choice-hint">%4$s</span></span></label>',
				esc_attr( $slug ),
				checked( $current, $slug, false ),
				esc_html( 'subscriber' === $slug ? __( 'Member', 'myboardroomvault' ) : $name ),
				esc_html( $note )
			);
		}
		echo '</fieldset>';
	}

	/*
	---------------------------------------------------------------------
	 * Handlers.
	 * ------------------------------------------------------------------- */

	/**
	 * A role slug, if the current user may give it.
	 *
	 * @param string $role Sanitized role slug from the form.
	 * @return string Role slug or ''.
	 */
	private static function valid_role( $role ) {
		return isset( self::assignable_roles()[ $role ] ) ? $role : '';
	}

	/**
	 * The person a form is about, if the current user may change them.
	 *
	 * @param int $id User ID from the form.
	 * @return WP_User
	 */
	private static function editable_user( $id ) {
		$user = get_userdata( $id );
		if ( ! self::can_edit( $user ) ) {
			MYDL_Portal::go(
				array(
					'mydl_tab' => 'members',
					'mydl_err' => 'denied',
				)
			);
		}
		return $user;
	}

	/**
	 * Invite someone.
	 */
	public static function handle_invite() {
		if ( ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), 'mydl_portal_member_invite' ) ) {
			wp_die( esc_html__( 'This form has expired. Go back, reload the page and try again.', 'myboardroomvault' ), '', array( 'response' => 403 ) );
		}
		if ( ! is_user_logged_in() ) {
			wp_die( esc_html__( 'This form has expired. Go back, reload the page and try again.', 'myboardroomvault' ), '', array( 'response' => 403 ) );
		}
		if ( ! self::can_manage() ) {
			MYDL_Portal::go( array( 'mydl_err' => 'denied' ) );
		}
		$first = isset( $_POST['mydl_first'] ) ? mb_substr( sanitize_text_field( wp_unslash( $_POST['mydl_first'] ) ), 0, 60 ) : '';
		$last  = isset( $_POST['mydl_last'] ) ? mb_substr( sanitize_text_field( wp_unslash( $_POST['mydl_last'] ) ), 0, 60 ) : '';
		$email = isset( $_POST['mydl_email'] ) ? sanitize_email( wp_unslash( $_POST['mydl_email'] ) ) : '';
		$role  = self::valid_role( isset( $_POST['mydl_role'] ) ? sanitize_key( wp_unslash( $_POST['mydl_role'] ) ) : '' );
		$back  = array( 'mydl_tab' => 'member-new' );
		if ( '' === $first || ! is_email( $email ) || preg_match( '#(://|www\.|<|>)#i', $first . ' ' . $last ) ) {
			MYDL_Portal::go( $back + array( 'mydl_err' => 'required' ) );
		}
		if ( ! self::under_limit( 'invite_' . get_current_user_id(), 20 ) ) {
			MYDL_Portal::go( $back + array( 'mydl_err' => 'limit' ) );
		}
		if ( '' === $role ) {
			MYDL_Portal::go( $back + array( 'mydl_err' => 'memberrole' ) );
		}
		if ( email_exists( $email ) ) {
			MYDL_Portal::go( $back + array( 'mydl_err' => 'memberexists' ) );
		}
		// A unique sign-in name from the email address; people sign in with their email anyway.
		$base  = sanitize_user( strtolower( (string) strstr( $email, '@', true ) ), true );
		$base  = '' !== $base ? mb_substr( $base, 0, 50 ) : 'member';
		$login = $base;
		for ( $i = 2; username_exists( $login ); $i++ ) {
			$login = $base . $i;
		}
		$id = wp_insert_user(
			array(
				'user_login'   => $login,
				'user_email'   => $email,
				'user_pass'    => wp_generate_password( 24, true, true ),
				'first_name'   => $first,
				'last_name'    => $last,
				'display_name' => trim( $first . ' ' . $last ),
				'role'         => $role,
			)
		);
		if ( is_wp_error( $id ) ) {
			MYDL_Portal::go( $back + array( 'mydl_err' => 'memberemail' ) );
		}
		self::send_invite( (int) $id, true );
		MYDL_Portal::go(
			array(
				'mydl_tab' => 'members',
				'mydl_msg' => 'invited',
			)
		);
	}

	/**
	 * Change someone's role.
	 */
	public static function handle_save() {
		if ( ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), 'mydl_portal_member_save' ) ) {
			wp_die( esc_html__( 'This form has expired. Go back, reload the page and try again.', 'myboardroomvault' ), '', array( 'response' => 403 ) );
		}
		if ( ! is_user_logged_in() ) {
			wp_die( esc_html__( 'This form has expired. Go back, reload the page and try again.', 'myboardroomvault' ), '', array( 'response' => 403 ) );
		}
		$user = self::editable_user( isset( $_POST['mydl_user'] ) ? absint( wp_unslash( $_POST['mydl_user'] ) ) : 0 );
		$role = self::valid_role( isset( $_POST['mydl_role'] ) ? sanitize_key( wp_unslash( $_POST['mydl_role'] ) ) : '' );
		if ( '' === $role ) {
			MYDL_Portal::go(
				array(
					'mydl_tab' => 'member-edit',
					'user'     => $user->ID,
					'mydl_err' => 'memberrole',
				)
			);
		}
		$user->set_role( $role ); // One role per person, like the WordPress Users screen.
		MYDL_Portal::go(
			array(
				'mydl_tab' => 'member-edit',
				'user'     => $user->ID,
				'mydl_msg' => 'member',
			)
		);
	}

	/**
	 * Send a new sign-in link.
	 */
	public static function handle_resend() {
		if ( ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), 'mydl_portal_member_resend' ) ) {
			wp_die( esc_html__( 'This form has expired. Go back, reload the page and try again.', 'myboardroomvault' ), '', array( 'response' => 403 ) );
		}
		if ( ! is_user_logged_in() ) {
			wp_die( esc_html__( 'This form has expired. Go back, reload the page and try again.', 'myboardroomvault' ), '', array( 'response' => 403 ) );
		}
		$user = self::editable_user( isset( $_POST['mydl_user'] ) ? absint( wp_unslash( $_POST['mydl_user'] ) ) : 0 );
		if ( ! self::under_limit( 'resend_' . $user->ID, 5 ) ) {
			MYDL_Portal::go(
				array(
					'mydl_tab' => 'member-edit',
					'user'     => $user->ID,
					'mydl_err' => 'limit',
				)
			);
		}
		self::send_invite( $user->ID, false );
		MYDL_Portal::go(
			array(
				'mydl_tab' => 'member-edit',
				'user'     => $user->ID,
				'mydl_msg' => 'resent',
			)
		);
	}

	/**
	 * Remove someone's access (delete their account, keeping their documents and requests).
	 */
	public static function handle_remove() {
		if ( ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), 'mydl_portal_member_remove' ) ) {
			wp_die( esc_html__( 'This form has expired. Go back, reload the page and try again.', 'myboardroomvault' ), '', array( 'response' => 403 ) );
		}
		if ( ! is_user_logged_in() ) {
			wp_die( esc_html__( 'This form has expired. Go back, reload the page and try again.', 'myboardroomvault' ), '', array( 'response' => 403 ) );
		}
		$user = self::editable_user( isset( $_POST['mydl_user'] ) ? absint( wp_unslash( $_POST['mydl_user'] ) ) : 0 );
		if ( empty( $_POST['mydl_confirm'] ) ) {
			MYDL_Portal::go(
				array(
					'mydl_tab' => 'member-edit',
					'user'     => $user->ID,
					'mydl_err' => 'required',
				)
			);
		}
		$keeper = self::content_keeper();
		if ( is_multisite() ) {
			remove_user_from_blog( $user->ID, get_current_blog_id(), $keeper );
		} else {
			wp_delete_user( $user->ID, $keeper ); // admin-post.php has already loaded WordPress's user functions.
		}
		MYDL_Portal::go(
			array(
				'mydl_tab' => 'members',
				'mydl_msg' => 'removed-member',
			)
		);
	}

	/**
	 * Who keeps the documents and requests of someone whose access is removed: the site's first
	 * administrator, so removing a person never gives the remover extra access to their files.
	 *
	 * @return int User ID.
	 */
	private static function content_keeper() {
		$admins = get_users(
			array(
				'role'    => 'administrator',
				'number'  => 1,
				'orderby' => 'ID',
				'order'   => 'ASC',
				'fields'  => 'ID',
			)
		);
		return $admins ? (int) $admins[0] : get_current_user_id();
	}

	/**
	 * Hourly limit check and count, for invitations and sign-in links.
	 *
	 * @param string $what  Key.
	 * @param int    $limit Allowed per hour.
	 * @return bool Whether this one is allowed.
	 */
	public static function under_limit( $what, $limit ) {
		if ( current_user_can( 'manage_options' ) ) {
			return true;
		}
		$key   = 'mydl_rate_' . $what;
		$count = (int) get_transient( $key );
		if ( $count >= $limit ) {
			return false;
		}
		set_transient( $key, $count + 1, HOUR_IN_SECONDS );
		return true;
	}

	/**
	 * Email a signed-in person a link to choose a new password (up to three an hour).
	 *
	 * @param int $user_id User ID.
	 * @return bool Whether the email was sent.
	 */
	public static function send_password_link( $user_id ) {
		if ( ! self::under_limit( 'reset_' . $user_id, 3 ) ) {
			return false;
		}
		self::send_invite( $user_id, false );
		return true;
	}

	/**
	 * Email someone a link to choose their password, pointing back to the portal.
	 *
	 * @param int  $user_id User ID.
	 * @param bool $welcome First invitation (true) or a new link (false).
	 */
	private static function send_invite( $user_id, $welcome ) {
		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return;
		}
		$key = get_password_reset_key( $user );
		if ( is_wp_error( $key ) ) {
			return;
		}
		$link   = add_query_arg(
			array(
				'action' => 'rp',
				'key'    => $key,
				'login'  => rawurlencode( $user->user_login ),
			),
			wp_login_url()
		);
		$portal = MYDL_Portal::page_id() ? (string) get_permalink( MYDL_Portal::page_id() ) : home_url( '/' );
		$name   = '' !== trim( (string) $user->first_name ) ? $user->first_name : $user->display_name;
		$body   = sprintf(
			/* translators: %s: person's first name. */
			__( 'Hello %s,', 'myboardroomvault' ),
			$name
		) . "\n\n";
		$body  .= $welcome
			/* translators: %s: portal name. */
			? sprintf( __( 'You have been invited to the %s, where you can see documents and meetings and send requests to the board.', 'myboardroomvault' ), MYDL_Portal::portal_name() )
			: __( 'Here is a new link to choose your password.', 'myboardroomvault' );
		$body .= "\n\n" . __( '1. Choose your password here (the link works once):', 'myboardroomvault' ) . "\n" . $link . "\n\n";
		$body .= __( '2. Then sign in to the portal with your email address:', 'myboardroomvault' ) . "\n" . $portal;
		// The organization's name is added to the subject and signature by MYDL_Forms::mail().
		$subject = $welcome ? __( 'Your invitation to the portal', 'myboardroomvault' ) : __( 'Your new sign-in link', 'myboardroomvault' );
		MYDL_Forms::mail( $user->user_email, $subject, $body );
	}
}
