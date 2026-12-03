<?php
/**
 * Admin menus, assets, list columns and notices.
 *
 * @package MyBoardroomVault
 */

defined( 'ABSPATH' ) || exit;

/**
 * General admin wiring.
 */
class MYDL_Admin {

	const MENU = 'edit.php?post_type=mydl_document';

	/**
	 * Hook in.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 9 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notices' ) );
		add_filter( 'manage_' . MYDL_Post_Types::DOCUMENT . '_posts_columns', array( __CLASS__, 'document_columns' ) );
		add_action( 'manage_' . MYDL_Post_Types::DOCUMENT . '_posts_custom_column', array( __CLASS__, 'document_column' ), 10, 2 );
		add_filter( 'manage_' . MYDL_Post_Types::MEETING . '_posts_columns', array( __CLASS__, 'meeting_columns' ) );
		add_action( 'manage_' . MYDL_Post_Types::MEETING . '_posts_custom_column', array( __CLASS__, 'meeting_column' ), 10, 2 );
		add_filter( 'plugin_action_links_' . plugin_basename( MYDL_FILE ), array( __CLASS__, 'action_links' ) );
		add_filter( 'parent_file', array( __CLASS__, 'parent_file' ) );
	}

	/**
	 * Extra submenu entries.
	 */
	public static function menu() {
		add_submenu_page(
			self::MENU,
			__( 'Meeting Types', 'myboardroomvault' ),
			__( 'Meeting Types', 'myboardroomvault' ),
			'edit_pages',
			'edit-tags.php?taxonomy=' . MYDL_Post_Types::MEETING_TYPE . '&post_type=' . MYDL_Post_Types::MEETING
		);
	}

	/**
	 * Keep the menu open on the Meeting Types screen.
	 *
	 * @param string $parent_file Parent file.
	 * @return string
	 */
	public static function parent_file( $parent_file ) {
		$screen = get_current_screen();
		if ( $screen && MYDL_Post_Types::MEETING_TYPE === $screen->taxonomy ) {
			return self::MENU;
		}
		return $parent_file;
	}

	/**
	 * Settings link on the Plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift(
			$links,
			sprintf( '<a href="%s">%s</a>', esc_url( admin_url( self::MENU . '&page=mydl-wizard' ) ), esc_html__( 'Setup', 'myboardroomvault' ) )
		);
		return $links;
	}

	/**
	 * Whether the current screen belongs to the plugin.
	 *
	 * @return bool
	 */
	public static function is_plugin_screen() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen ) {
			return false;
		}
		return in_array( $screen->post_type, array( MYDL_Post_Types::DOCUMENT, MYDL_Post_Types::MEETING ), true )
			|| false !== strpos( (string) $screen->id, 'mydl-' );
	}

	/**
	 * Admin CSS/JS.
	 */
	public static function assets() {
		if ( ! self::is_plugin_screen() ) {
			return;
		}
		$css = MYDL_DIR . 'assets/css/admin.css';
		$js  = MYDL_DIR . 'assets/js/admin.js';
		wp_enqueue_style( 'mydl-admin', MYDL_URL . 'assets/css/admin.css', array(), MYDL_VERSION . '.' . filemtime( $css ) );
		wp_enqueue_script( 'mydl-admin', MYDL_URL . 'assets/js/admin.js', array(), MYDL_VERSION . '.' . filemtime( $js ), true );
		wp_localize_script(
			'mydl-admin',
			'mydlAdmin',
			array(
				'close'   => __( 'Close', 'myboardroomvault' ),
				'loading' => __( 'Opening the document…', 'myboardroomvault' ),
				'failed'  => __( 'This document could not be shown here.', 'myboardroomvault' ),
				'libs'    => MYDL_Plugin::viewer_libs(),
			)
		);
	}

	/**
	 * Add view or result arguments to an admin address, signed with a nonce so the screen
	 * can trust them (for example "saved" after a redirect, or the template to start from).
	 *
	 * @param array  $args Query arguments.
	 * @param string $url  Admin address.
	 * @return string
	 */
	public static function signed_url( $args, $url ) {
		if ( ! $args ) {
			return $url;
		}
		$args['mydl_sig'] = wp_create_nonce( 'mydl_admin_view' );
		return add_query_arg( $args, $url );
	}

	/**
	 * Read signed arguments added by signed_url(). Unsigned or expired addresses give empty values.
	 *
	 * @param string[] $keys Argument names.
	 * @return array<string,string>
	 */
	public static function signed_args( $keys ) {
		$out = array_fill_keys( $keys, '' );
		if ( ! isset( $_GET['mydl_sig'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['mydl_sig'] ) ), 'mydl_admin_view' ) ) {
			return $out;
		}
		foreach ( $keys as $key ) {
			$out[ $key ] = isset( $_GET[ $key ] ) && is_string( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) : '';
		}
		return $out;
	}

	/**
	 * Queue a one-time notice for the current user.
	 *
	 * @param string $message Message.
	 * @param string $type    error|success|warning.
	 */
	public static function flash( $message, $type = 'error' ) {
		$key     = 'mydl_flash_' . get_current_user_id();
		$queue   = get_transient( $key );
		$queue   = is_array( $queue ) ? $queue : array();
		$queue[] = array(
			'message' => $message,
			'type'    => $type,
		);
		set_transient( $key, $queue, 300 );
	}

	/**
	 * Print queued notices.
	 */
	public static function notices() {
		$screen = get_current_screen();
		// Setup reminder: on the plugin's own screens, and on the Plugins screen until setup is done.
		if ( ! get_option( 'mydl_wizard_done' ) && current_user_can( 'manage_options' ) && $screen && 'mydl_document_page_mydl-wizard' !== $screen->id && ( self::is_plugin_screen() || 'plugins' === $screen->id ) ) {
			printf(
				'<div class="notice notice-info"><p>%1$s <a href="%2$s">%3$s</a></p></div>',
				esc_html__( 'Your document library is not set up yet.', 'myboardroomvault' ),
				esc_url( admin_url( self::MENU . '&page=mydl-wizard' ) ),
				esc_html__( 'Run the 3-minute setup', 'myboardroomvault' )
			);
		}
		// Results of the plugin's own actions, shown only on its own screens.
		if ( ! self::is_plugin_screen() ) {
			return;
		}
		$key   = 'mydl_flash_' . get_current_user_id();
		$queue = get_transient( $key );
		if ( is_array( $queue ) ) {
			delete_transient( $key );
			foreach ( $queue as $item ) {
				printf(
					'<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>',
					esc_attr( in_array( $item['type'], array( 'error', 'success', 'warning' ), true ) ? $item['type'] : 'info' ),
					esc_html( $item['message'] )
				);
			}
		}
	}

	/**
	 * Short access label for lists.
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	public static function access_summary( $post_id ) {
		$rule = MYDL_Access::effective_rule( $post_id );
		if ( 'missing-meeting' === $rule['source'] ) {
			return __( 'Hidden: its meeting no longer exists', 'myboardroomvault' );
		}
		switch ( $rule['level'] ) {
			case 'public':
				$label = __( 'Public', 'myboardroomvault' );
				break;
			case 'members':
				$label = __( 'Members', 'myboardroomvault' );
				break;
			default:
				$names = wp_roles()->get_names();
				$list  = array();
				foreach ( $rule['roles'] as $role ) {
					$list[] = isset( $names[ $role ] ) ? translate_user_role( $names[ $role ] ) : $role;
				}
				$label = $list ? implode( ', ', $list ) : __( 'Nobody (no roles chosen)', 'myboardroomvault' );
		}
		if ( 'self' !== $rule['source'] ) {
			/* translators: %s: access level, e.g. "Members". */
			$label = sprintf( __( '%s (inherited)', 'myboardroomvault' ), $label );
		}
		return $label;
	}

	/**
	 * Document list columns.
	 *
	 * @param array $columns Columns.
	 * @return array
	 */
	public static function document_columns( $columns ) {
		$new = array();
		foreach ( $columns as $key => $label ) {
			$new[ $key ] = $label;
			if ( 'title' === $key ) {
				$new['mydl_file']    = __( 'File', 'myboardroomvault' );
				$new['mydl_access']  = __( 'Who can see it', 'myboardroomvault' );
				$new['mydl_meeting'] = __( 'Meeting', 'myboardroomvault' );
				$new['mydl_opens']   = __( 'Opens', 'myboardroomvault' );
			}
		}
		return $new;
	}

	/**
	 * Document list column output.
	 *
	 * @param string $column  Column.
	 * @param int    $post_id Post ID.
	 */
	public static function document_column( $column, $post_id ) {
		switch ( $column ) {
			case 'mydl_file':
				$current = MYDL_Storage::current( $post_id );
				if ( $current ) {
					echo wp_kses( '<span class="mydl-type-cell">' . MYDL_Library::file_icon( MYDL_Storage::type_label( $current ), 22 ) . esc_html( size_format( (int) $current['size'] ) ) . '</span>', MYDL_Plugin::allowed_html() );
					$count = count( MYDL_Storage::versions( $post_id ) );
					if ( $count > 1 ) {
						/* translators: %d: number of versions. */
						echo ' <span class="mydl-muted">' . esc_html( sprintf( _n( '%d version', '%d versions', $count, 'myboardroomvault' ), $count ) ) . '</span>';
					}
				} else {
					echo '<span class="mydl-warn">' . esc_html__( 'No file yet', 'myboardroomvault' ) . '</span>';
				}
				if ( MYDL_Access::is_expired( $post_id ) ) {
					echo '<br><span class="mydl-warn">' . esc_html__( 'Expired (hidden)', 'myboardroomvault' ) . '</span>';
				}
				break;
			case 'mydl_access':
				echo esc_html( self::access_summary( $post_id ) );
				break;
			case 'mydl_meeting':
				$meeting_id = (int) get_post_meta( $post_id, '_mydl_meeting_id', true );
				if ( $meeting_id && get_post( $meeting_id ) ) {
					printf( '<a href="%s">%s</a>', esc_url( get_edit_post_link( $meeting_id ) ), esc_html( get_the_title( $meeting_id ) ) );
				} else {
					echo '&mdash;';
				}
				break;
			case 'mydl_opens':
				echo esc_html( number_format_i18n( (int) get_post_meta( $post_id, '_mydl_downloads', true ) ) );
				break;
		}
	}

	/**
	 * Meeting list columns.
	 *
	 * @param array $columns Columns.
	 * @return array
	 */
	public static function meeting_columns( $columns ) {
		$new = array();
		foreach ( $columns as $key => $label ) {
			if ( 'date' === $key ) {
				continue;
			}
			$new[ $key ] = $label;
			if ( 'title' === $key ) {
				$new['mydl_meeting_date'] = __( 'Meeting date', 'myboardroomvault' );
				$new['mydl_docs']         = __( 'Documents', 'myboardroomvault' );
				$new['mydl_access']       = __( 'Who can see it', 'myboardroomvault' );
			}
		}
		return $new;
	}

	/**
	 * Meeting list column output.
	 *
	 * @param string $column  Column.
	 * @param int    $post_id Post ID.
	 */
	public static function meeting_column( $column, $post_id ) {
		switch ( $column ) {
			case 'mydl_meeting_date':
				$date = (string) get_post_meta( $post_id, '_mydl_meeting_date', true );
				echo $date ? esc_html( MYDL_Library::format_date( $date ) ) : '&mdash;';
				break;
			case 'mydl_docs':
				echo esc_html( number_format_i18n( count( MYDL_Library::meeting_document_ids( $post_id, true ) ) ) );
				break;
			case 'mydl_access':
				echo esc_html( self::access_summary( $post_id ) );
				break;
		}
	}
}
