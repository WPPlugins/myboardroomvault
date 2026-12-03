<?php
/**
 * Overview screen and the plugin's admin header bar.
 *
 * @package MyBoardroomVault
 */

defined( 'ABSPATH' ) || exit;

/**
 * The first screen admins see: recent documents, the next meeting and library health.
 */
class MYDL_Overview {

	/**
	 * Hook in.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 8 );
		add_action( 'in_admin_header', array( __CLASS__, 'header_bar' ) );
		add_filter( 'admin_body_class', array( __CLASS__, 'body_class' ) );
	}

	/**
	 * Submenu page, listed first.
	 */
	public static function menu() {
		add_submenu_page( MYDL_Admin::MENU, __( 'Overview', 'myboardroomvault' ), __( 'Overview', 'myboardroomvault' ), 'edit_pages', 'mydl-overview', array( __CLASS__, 'render' ), 0 );
	}

	/**
	 * Body class used to scope the admin styles.
	 *
	 * @param string $classes Classes.
	 * @return string
	 */
	public static function body_class( $classes ) {
		return MYDL_Admin::is_plugin_screen() ? $classes . ' mydl-admin' : $classes;
	}

	/**
	 * Which header tab is active on this screen.
	 *
	 * @return string
	 */
	private static function active_tab() {
		$screen = get_current_screen();
		if ( ! $screen ) {
			return '';
		}
		if ( MYDL_Post_Types::MEETING === $screen->post_type || MYDL_Post_Types::MEETING_TYPE === $screen->taxonomy ) {
			return 'meetings';
		}
		if ( MYDL_Post_Types::CATEGORY === $screen->taxonomy ) {
			return 'categories';
		}
		foreach ( array( 'overview', 'templates', 'settings', 'health', 'wizard' ) as $page ) {
			if ( false !== strpos( (string) $screen->id, 'mydl-' . $page ) ) {
				return 'wizard' === $page ? 'settings' : $page;
			}
			if ( false !== strpos( (string) $screen->id, 'mydl-roles' ) ) {
				return 'settings';
			}
		}
		return 'documents';
	}

	/**
	 * Header bar across every MyBoardroomVault screen.
	 */
	public static function header_bar() {
		if ( ! MYDL_Admin::is_plugin_screen() ) {
			return;
		}
		$active = self::active_tab();
		$tabs   = array(
			'overview'   => array( __( 'Overview', 'myboardroomvault' ), admin_url( MYDL_Admin::MENU . '&page=mydl-overview' ), 'edit_pages' ),
			'documents'  => array( __( 'Documents', 'myboardroomvault' ), admin_url( MYDL_Admin::MENU ), 'edit_pages' ),
			'templates'  => array( __( 'Templates', 'myboardroomvault' ), admin_url( MYDL_Admin::MENU . '&page=mydl-templates' ), 'edit_pages' ),
			'meetings'   => array( __( 'Meetings', 'myboardroomvault' ), admin_url( 'edit.php?post_type=' . MYDL_Post_Types::MEETING ), 'edit_pages' ),
			'categories' => array( __( 'Categories', 'myboardroomvault' ), admin_url( 'edit-tags.php?taxonomy=' . MYDL_Post_Types::CATEGORY . '&post_type=' . MYDL_Post_Types::DOCUMENT ), 'edit_pages' ),
			'settings'   => array( __( 'Settings', 'myboardroomvault' ), admin_url( MYDL_Admin::MENU . '&page=mydl-settings' ), 'manage_options' ),
			'health'     => array( __( 'Health', 'myboardroomvault' ), admin_url( MYDL_Admin::MENU . '&page=mydl-health' ), 'manage_options' ),
		);
		echo wp_kses( '<div class="mydl-topbar"><span class="mydl-brand">' . self::mark() . '<span>MyBoardroomVault</span></span>', MYDL_Plugin::allowed_html() );
		echo '<nav class="mydl-topnav" aria-label="' . esc_attr__( 'MyBoardroomVault', 'myboardroomvault' ) . '">';
		foreach ( $tabs as $key => $tab ) {
			if ( ! current_user_can( $tab[2] ) ) {
				continue;
			}
			printf(
				'<a href="%1$s" class="%2$s"%3$s>%4$s</a>',
				esc_url( $tab[1] ),
				$key === $active ? 'is-active' : '',
				$key === $active ? ' aria-current="page"' : '',
				esc_html( $tab[0] )
			);
		}
		echo '</nav>';
		printf(
			'<a class="mydl-topbar-tpl" href="%1$s">%2$s</a>',
			esc_url( admin_url( MYDL_Admin::MENU . '&page=mydl-templates' ) ),
			esc_html__( 'New from template', 'myboardroomvault' )
		);
		printf(
			'<a class="mydl-topbar-add" href="%1$s"><svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><path d="M12 5v14M5 12h14"/></svg>%2$s</a>',
			esc_url( admin_url( 'post-new.php?post_type=' . MYDL_Post_Types::DOCUMENT ) ),
			esc_html__( 'Add document', 'myboardroomvault' )
		);
		echo '</div>';
	}

	/**
	 * Small product mark.
	 *
	 * @return string
	 */
	public static function mark() {
		// The MyBoardroomVault mark (split lock: keyhole half and document half), small version from the logo kit.
		return '<svg aria-hidden="true" width="28" height="28" viewBox="0 0 256 256"><g transform="translate(0 -1)"><defs><linearGradient id="mydl-mark-sh" x1="0" y1="0" x2="1" y2="0"><stop offset="0" stop-color="#2A4A70"/><stop offset="1" stop-color="#22C55E"/></linearGradient><linearGradient id="mydl-mark-gr" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#22C55E"/><stop offset="1" stop-color="#15803D"/></linearGradient><linearGradient id="mydl-mark-nv" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#2A4A70"/><stop offset="1" stop-color="#0F2B46"/></linearGradient></defs><path d="M82 116 V86 a46 46 0 0 1 92 0 V116" fill="none" stroke="url(#mydl-mark-sh)" stroke-width="22" stroke-linecap="round"/><path d="M122 112 V228 H62 a22 22 0 0 1 -22 -22 V134 a22 22 0 0 1 22 -22 Z" fill="url(#mydl-mark-nv)"/><circle cx="81.0" cy="158" r="14" fill="#FFFFFF"/><path d="M74.0 163 H88.0 L91.5 194 H70.5 Z" fill="#FFFFFF"/><path d="M134 112 H190 L216 138 V206 a22 22 0 0 1 -22 22 H134 Z" fill="url(#mydl-mark-gr)"/><path d="M190 112 V138 H216 Z" fill="#BBF7D0"/><rect x="148" y="162" width="52" height="12" rx="6.0" fill="#FFFFFF" opacity=".92"/><rect x="148" y="186" width="36" height="12" rx="6.0" fill="#FFFFFF" opacity=".92"/></g></svg>';
	}

	/**
	 * Render the overview.
	 */
	public static function render() {
		if ( ! current_user_can( 'edit_pages' ) ) {
			return;
		}
		echo '<div class="wrap mydl-wrap mydl-overview"><h1 class="mydl-page-title">' . esc_html__( 'Overview', 'myboardroomvault' ) . '</h1>';
		echo '<div class="mydl-overview-grid">';

		// Recently updated documents.
		$recent = get_posts(
			array(
				'post_type'      => MYDL_Post_Types::DOCUMENT,
				'post_status'    => array( 'publish', 'draft', 'pending', 'future' ),
				'posts_per_page' => 8,
				'orderby'        => 'modified',
				'order'          => 'DESC',
			)
		);
		$counts = wp_count_posts( MYDL_Post_Types::DOCUMENT );
		$total  = (int) ( $counts->publish ?? 0 );
		echo '<section class="mydl-card-panel"><div class="mydl-panel-head"><h2>' . esc_html__( 'Recently updated', 'myboardroomvault' ) . '</h2>';
		/* translators: %s: number of documents. */
		printf( '<a href="%1$s">%2$s</a>', esc_url( admin_url( MYDL_Admin::MENU ) ), esc_html( sprintf( _n( 'View all %s document', 'View all %s documents', $total, 'myboardroomvault' ), number_format_i18n( $total ) ) ) );
		echo '</div>';
		if ( $recent ) {
			echo '<table class="mydl-recent"><thead><tr><th scope="col">' . esc_html__( 'Document', 'myboardroomvault' ) . '</th><th scope="col">' . esc_html__( 'Who can see it', 'myboardroomvault' ) . '</th><th scope="col">' . esc_html__( 'Updated', 'myboardroomvault' ) . '</th><th scope="col" class="num">' . esc_html__( 'Opens', 'myboardroomvault' ) . '</th></tr></thead><tbody>';
			foreach ( $recent as $doc ) {
				$current = MYDL_Storage::current( $doc->ID );
				$type    = $current ? MYDL_Storage::type_label( $current ) : '';
				$by      = $current && ! empty( $current['user'] ) ? get_userdata( (int) $current['user'] ) : false;
				$status  = 'publish' !== $doc->post_status ? ' <span class="mydl-status">' . esc_html( get_post_status_object( $doc->post_status )->label ?? $doc->post_status ) . '</span>' : '';
				echo wp_kses( '<tr><td><div class="mydl-doc-cell">' . ( $type ? MYDL_Library::file_icon( $type, 24 ) : '' ), MYDL_Plugin::allowed_html() );
				printf( '<div><a class="mydl-doc-title" href="%1$s">%2$s</a>%3$s', esc_url( (string) get_edit_post_link( $doc->ID ) ), esc_html( get_the_title( $doc ) ), wp_kses( $status, MYDL_Plugin::allowed_html() ) );
				if ( $by ) {
					/* translators: %s: user name. */
					echo '<span class="mydl-doc-sub">' . esc_html( sprintf( __( 'Uploaded by %s', 'myboardroomvault' ), $by->display_name ) ) . '</span>';
				}
				echo '</div></div></td>';
				echo '<td>' . esc_html( MYDL_Admin::access_summary( $doc->ID ) ) . '</td>';
				echo '<td class="mydl-nowrap">' . esc_html( get_the_modified_date( '', $doc ) ) . '</td>';
				echo '<td class="num">' . esc_html( number_format_i18n( (int) get_post_meta( $doc->ID, '_mydl_downloads', true ) ) ) . '</td></tr>';
			}
			echo '</tbody></table>';
		} else {
			printf(
				'<div class="mydl-empty-admin"><p><strong>%1$s</strong></p><p>%2$s</p><p><a class="button button-primary" href="%3$s">%4$s</a></p></div>',
				esc_html__( 'No documents yet', 'myboardroomvault' ),
				esc_html__( 'Upload your first document and it will show up here and on your library page.', 'myboardroomvault' ),
				esc_url( admin_url( 'post-new.php?post_type=' . MYDL_Post_Types::DOCUMENT ) ),
				esc_html__( 'Add document', 'myboardroomvault' )
			);
		}
		echo '</section>';

		echo '<div class="mydl-overview-side">';
		self::next_meeting();
		self::health_summary();
		echo '</div></div></div>';
	}

	/**
	 * Next (or most recent) meeting and which of its documents are posted.
	 */
	private static function next_meeting() {
		$today    = wp_date( 'Y-m-d' );
		$upcoming = get_posts(
			array(
				'post_type'      => MYDL_Post_Types::MEETING,
				'post_status'    => array( 'publish', 'draft', 'future' ),
				'posts_per_page' => 1,
				'meta_key'       => '_mydl_meeting_date', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Small admin query.
				'orderby'        => 'meta_value',
				'order'          => 'ASC',
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Small admin query.
				'meta_query'     => array(
					array(
						'key'     => '_mydl_meeting_date',
						'value'   => $today,
						'compare' => '>=',
					),
				),
			)
		);
		$label = __( 'Next meeting', 'myboardroomvault' );
		if ( ! $upcoming ) {
			$upcoming = get_posts(
				array(
					'post_type'      => MYDL_Post_Types::MEETING,
					'post_status'    => array( 'publish', 'draft' ),
					'posts_per_page' => 1,
					'meta_key'       => '_mydl_meeting_date', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Small admin query.
					'orderby'        => 'meta_value',
					'order'          => 'DESC',
				)
			);
			$label    = __( 'Latest meeting', 'myboardroomvault' );
		}
		echo '<section class="mydl-card-panel mydl-pad"><h2>' . esc_html( $label ) . '</h2>';
		if ( ! $upcoming ) {
			printf( '<p class="mydl-muted">%1$s</p><p><a href="%2$s">%3$s</a></p>', esc_html__( 'No meetings yet.', 'myboardroomvault' ), esc_url( admin_url( 'post-new.php?post_type=' . MYDL_Post_Types::MEETING ) ), esc_html__( 'Add a meeting', 'myboardroomvault' ) );
			echo '</section>';
			return;
		}
		$meeting = $upcoming[0];
		$date    = (string) get_post_meta( $meeting->ID, '_mydl_meeting_date', true );
		printf(
			'<p class="mydl-meeting-name"><a href="%1$s">%2$s</a><span>%3$s</span></p>',
			esc_url( (string) get_edit_post_link( $meeting->ID ) ),
			esc_html( get_the_title( $meeting ) ),
			esc_html( $date ? date_i18n( 'l, F j', strtotime( $date . ' 12:00:00' ) ) : '' )
		);
		$slots = array(
			'agenda'  => __( 'Agenda', 'myboardroomvault' ),
			'packet'  => __( 'Board packet', 'myboardroomvault' ),
			'minutes' => __( 'Minutes', 'myboardroomvault' ),
		);
		$found = MYDL_Templates::found_documents( $meeting->ID );
		echo '<ul class="mydl-slots">';
		foreach ( $slots as $role => $name ) {
			echo '<li><span>' . esc_html( $name ) . '</span>';
			if ( isset( $found[ $role ] ) ) {
				$state = 'publish' === get_post_status( $found[ $role ] ) ? __( 'Posted', 'myboardroomvault' ) : __( 'Draft', 'myboardroomvault' );
				printf( '<a class="mydl-slot-ok" href="%1$s">%2$s</a>', esc_url( (string) get_edit_post_link( $found[ $role ] ) ), esc_html( $state ) );
			} else {
				printf( '<a href="%1$s">%2$s</a>', esc_url( wp_nonce_url( admin_url( 'post-new.php?post_type=' . MYDL_Post_Types::DOCUMENT . '&mydl_meeting=' . (int) $meeting->ID . '&mydl_role=' . $role ), 'mydl_prefill', 'mydl_prefill' ) ), esc_html__( 'Add', 'myboardroomvault' ) );
			}
			echo '</li>';
		}
		echo '</ul></section>';
	}

	/**
	 * Compact health summary.
	 */
	private static function health_summary() {
		$rows = array();
		$test = get_transient( 'mydl_protection_test' );
		if ( is_array( $test ) ) {
			if ( in_array( $test['status'], array( 'protected' ), true ) ) {
				$rows[] = array( 'good', __( 'Files are protected', 'myboardroomvault' ) );
			} elseif ( 'exposed' === $test['status'] ) {
				$rows[] = array( 'warn', __( 'Files need one more protection step', 'myboardroomvault' ) );
			} else {
				$rows[] = array( 'warn', __( 'File protection could not be tested', 'myboardroomvault' ) );
			}
		} else {
			$rows[] = array( 'info', __( 'File protection not checked yet', 'myboardroomvault' ) );
		}
		/* translators: %s: size. */
		$rows[] = array( wp_max_upload_size() >= 32 * MB_IN_BYTES ? 'good' : 'warn', sprintf( __( 'Uploads up to %s', 'myboardroomvault' ), size_format( wp_max_upload_size() ) ) );
		if ( get_option( 'users_can_register' ) ) {
			$rows[] = array( 'warn', __( 'Anyone can register on this site', 'myboardroomvault' ) );
		}
		echo '<section class="mydl-card-panel mydl-pad"><h2>' . esc_html__( 'Library health', 'myboardroomvault' ) . '</h2><ul class="mydl-health-mini">';
		foreach ( $rows as $row ) {
			echo '<li class="mydl-h-' . esc_attr( $row[0] ) . '"><span class="mydl-dot" aria-hidden="true"></span>' . esc_html( $row[1] ) . '</li>';
		}
		echo '</ul>';
		if ( current_user_can( 'manage_options' ) ) {
			printf( '<p><a href="%1$s">%2$s</a></p>', esc_url( admin_url( MYDL_Admin::MENU . '&page=mydl-health' ) ), esc_html__( 'Open Library Health', 'myboardroomvault' ) );
		}
		echo '</section>';
	}
}
