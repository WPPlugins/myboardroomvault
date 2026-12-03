<?php
/**
 * Library Health screen.
 *
 * @package MyBoardroomVault
 */

defined( 'ABSPATH' ) || exit;

/**
 * Plain-English checks a volunteer can act on.
 */
class MYDL_Health {

	/**
	 * Hook in.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 21 );
		add_action( 'admin_post_mydl_retest', array( __CLASS__, 'retest' ) );
		add_action( 'admin_post_mydl_create_page', array( __CLASS__, 'create_page' ) );
		add_action( 'admin_notices', array( __CLASS__, 'result_notice' ) );
	}

	/**
	 * Submenu page.
	 */
	public static function menu() {
		add_submenu_page( MYDL_Admin::MENU, __( 'Library Health', 'myboardroomvault' ), __( 'Library Health', 'myboardroomvault' ), 'manage_options', 'mydl-health', array( __CLASS__, 'render' ) );
	}

	/**
	 * Re-run the protection test.
	 */
	public static function retest() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'myboardroomvault' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'mydl_retest' );
		delete_transient( 'mydl_protection_test' );
		wp_safe_redirect( admin_url( MYDL_Admin::MENU . '&page=mydl-health' ) );
		exit;
	}

	/**
	 * Create and publish the portal page (or open the existing one).
	 */
	public static function create_page() {
		if ( ! current_user_can( 'publish_pages' ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'myboardroomvault' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'mydl_create_page' );
		// The portal is the only page MyBoardroomVault creates.
		$existed = MYDL_Portal::page_id();
		$id      = MYDL_Portal::create_page();
		wp_safe_redirect( MYDL_Admin::signed_url( array( 'mydl_done' => $id ? ( $existed ? 'portal-exists' : 'portal' ) : 'page-failed' ), admin_url( MYDL_Admin::MENU . '&page=mydl-health' ) ) );
		exit;
	}

	/**
	 * Confirmation after a one-click fix.
	 */
	public static function result_notice() {
		$result   = MYDL_Admin::signed_args( array( 'mydl_done' ) );
		$done     = sanitize_key( $result['mydl_done'] );
		$messages = array(
			'portal'        => array( 'success', __( 'Your portal page is published. Add it to your site menu so members can find it.', 'myboardroomvault' ) ),
			'portal-exists' => array( 'info', __( 'You already have a portal page, so no new page was made. There is only ever one portal.', 'myboardroomvault' ) ),
			'page-failed' => array( 'error', __( 'The page could not be created. Add the MyBoardroomVault block to any page instead, or use the [myboardroomvault] shortcode.', 'myboardroomvault' ) ),
		);
		if ( isset( $messages[ $done ] ) && MYDL_Admin::is_plugin_screen() ) {
			printf( '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>', esc_attr( $messages[ $done ][0] ), esc_html( $messages[ $done ][1] ) );
		}
	}

	/**
	 * The published page that shows the library: the saved one, or any page using the block or shortcode.
	 *
	 * @return int Page ID or 0.
	 */
	public static function library_page() {
		$saved = (int) get_option( 'mydl_page_id' );
		if ( $saved && 'publish' === get_post_status( $saved ) && self::shows_library( $saved ) ) {
			return $saved;
		}
		global $wpdb;
		// One small, read-only query; no WordPress API searches post content for a block or shortcode.
		$found = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type = 'page' AND ( post_content LIKE %s OR post_content LIKE %s OR post_content LIKE %s OR post_content LIKE %s OR post_content LIKE %s ) ORDER BY ID ASC LIMIT 1",
				'%' . $wpdb->esc_like( 'wp:myboardroomvault/library' ) . '%',
				'%' . $wpdb->esc_like( '[myboardroomvault_library' ) . '%',
				'%' . $wpdb->esc_like( 'wp:mydoclibrary/library' ) . '%',
				'%' . $wpdb->esc_like( '[mydoclibrary]' ) . '%',
				'%' . $wpdb->esc_like( '[mydoclibrary ' ) . '%'
			)
		);
		if ( $found ) {
			update_option( 'mydl_page_id', $found );
			return $found;
		}
		// Page builders such as Elementor keep their content in post meta.
		$found = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare(
				"SELECT p.ID FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID WHERE p.post_status = 'publish' AND p.post_type = 'page' AND m.meta_key = '_elementor_data' AND ( m.meta_value LIKE %s OR m.meta_value LIKE %s OR m.meta_value LIKE %s ) LIMIT 1",
				'%' . $wpdb->esc_like( '[myboardroomvault_library' ) . '%',
				'%' . $wpdb->esc_like( '[mydoclibrary]' ) . '%',
				'%' . $wpdb->esc_like( '[mydoclibrary ' ) . '%'
			)
		);
		if ( $found ) {
			update_option( 'mydl_page_id', $found );
		}
		return $found;
	}

	/**
	 * Whether a post shows the library (block, shortcode, or shortcode inside Elementor).
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	private static function shows_library( $post_id ) {
		$content = (string) get_post_field( 'post_content', $post_id ) . ' ' . (string) get_post_meta( $post_id, '_elementor_data', true );
		foreach ( array( 'wp:myboardroomvault/library', '[myboardroomvault_library', 'wp:mydoclibrary/library', '[mydoclibrary]', '[mydoclibrary ' ) as $needle ) {
			if ( false !== strpos( $content, $needle ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Check whether a file in the storage folder can be fetched directly from the web.
	 *
	 * @return array{status:string,detail:string,time?:int}
	 */
	public static function protection_test() {
		$cached = get_transient( 'mydl_protection_test' );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		if ( ! MYDL_Storage::ensure_storage() ) {
			return array(
				'status' => 'nostorage',
				'detail' => '',
			);
		}

		$fs = MYDL_Storage::filesystem();
		if ( ! $fs ) {
			return array(
				'status' => 'unknown',
				'detail' => __( 'WordPress could not write to the storage folder.', 'myboardroomvault' ),
			);
		}
		$token   = 'mydl-' . wp_generate_password( 24, false, false );
		$name    = 'mydl-check-' . strtolower( wp_generate_password( 12, false, false ) ) . '.txt';
		$path    = MYDL_Storage::base_dir() . '/' . $name;
		$uploads = wp_upload_dir( null, false );
		$control = trailingslashit( $uploads['basedir'] ) . $name;
		$fs->put_contents( $path, $token, MYDL_Storage::file_mode() );
		$fs->put_contents( $control, $token, MYDL_Storage::file_mode() );

		$args = array(
			'timeout'     => 8,
			'redirection' => 2,
			'sslverify'   => apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core filter used by WordPress loopback checks.
		);
		// First prove the website can fetch an ordinary upload; otherwise a block proves nothing.
		$control_response = wp_remote_get( trailingslashit( $uploads['baseurl'] ) . $name, $args );
		$response         = wp_remote_get( MYDL_Storage::base_url() . '/' . $name, $args );
		wp_delete_file( $path );
		wp_delete_file( $control );

		$control_ok = ! is_wp_error( $control_response )
			&& 200 === (int) wp_remote_retrieve_response_code( $control_response )
			&& false !== strpos( (string) wp_remote_retrieve_body( $control_response ), $token );
		if ( ! $control_ok ) {
			$result         = array(
				'status' => 'unknown',
				'detail' => is_wp_error( $control_response ) ? $control_response->get_error_message() : '',
			);
			$result['time'] = time();
			set_transient( 'mydl_protection_test', $result, HOUR_IN_SECONDS );
			return $result;
		}

		if ( is_wp_error( $response ) ) {
			$result         = array(
				'status' => 'unknown',
				'detail' => $response->get_error_message(),
			);
			$result['time'] = time();
			set_transient( 'mydl_protection_test', $result, HOUR_IN_SECONDS );
			return $result;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = (string) wp_remote_retrieve_body( $response );
		if ( 200 === $code && false !== strpos( $body, $token ) ) {
			$result = array(
				'status' => 'exposed',
				'detail' => '',
			);
		} elseif ( $code >= 500 ) {
			$result = array(
				'status' => 'unknown',
				/* translators: %d: HTTP status code. */
				'detail' => sprintf( __( 'The website answered with error %d.', 'myboardroomvault' ), $code ),
			);
		} else {
			$result = array(
				'status' => 'protected',
				'detail' => (string) $code,
			);
		}
		$result['time'] = time();
		set_transient( 'mydl_protection_test', $result, 'unknown' === $result['status'] ? HOUR_IN_SECONDS : 12 * HOUR_IN_SECONDS );
		return $result;
	}

	/**
	 * Results collected during render.
	 *
	 * @var array<int,array{0:string,1:string,2:string}>
	 */
	private static $rows = array();

	/**
	 * Record one result.
	 *
	 * @param string $state  good|warn|bad.
	 * @param string $title  Title.
	 * @param string $detail Detail HTML (already escaped).
	 */
	private static function row( $state, $title, $detail ) {
		self::$rows[] = array( $state, $title, $detail );
	}

	/**
	 * Status icon.
	 *
	 * @param string $state good|warn|bad.
	 * @return string SVG.
	 */
	private static function state_icon( $state ) {
		$paths = array(
			'good' => '<path d="M7.5 12.5l3 3 6-6.5" fill="none" stroke="#fff" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/>',
			'warn' => '<path d="M12 7v6" stroke="#fff" stroke-width="2.4" stroke-linecap="round"/><circle cx="12" cy="16.8" r="1.4" fill="#fff"/>',
			'bad'  => '<path d="M8.5 8.5l7 7M15.5 8.5l-7 7" stroke="#fff" stroke-width="2.2" stroke-linecap="round"/>',
		);
		return '<svg class="mydl-state-icon" aria-hidden="true" width="24" height="24" viewBox="0 0 24 24"><circle cx="12" cy="12" r="12"/>' . $paths[ $state ] . '</svg>';
	}

	/**
	 * Plain-language help for a storage folder the web server does not block.
	 *
	 * @return string HTML.
	 */
	private static function exposed_help() {
		// The folder's address on this website, for example /wp-content/uploads/myboardroomvault-abc123.
		$folder = untrailingslashit( (string) wp_parse_url( MYDL_Storage::base_url(), PHP_URL_PATH ) );
		$html   = '<p>' . esc_html__( 'Your documents can only be found through the library, which checks who is allowed to see each one. But your hosting company\'s server doesn\'t honor the "keep out" file the library put in its folder, so someone who somehow learned a file\'s exact web address could open it without logging in. Those addresses are long, random and never shown anywhere, so this is unlikely. Here is how to close the gap completely.', 'myboardroomvault' ) . '</p>';

		$message = sprintf(
			/* translators: 1: website address, 2: server rule. */
			__( "Hello,\n\nI use the MyBoardroomVault plugin on my WordPress site %1\$s. Could you please add this rule to my site's nginx configuration, so files in my private document folder can't be opened directly?\n\n%2\$s\n\nThank you!", 'myboardroomvault' ),
			home_url( '/' ),
			'location ^~ ' . $folder . '/ { deny all; }'
		);
		$html .= '<div class="mydl-fix"><p class="mydl-fix-title">' . esc_html__( 'Ask your hosting company to block the folder', 'myboardroomvault' ) . '</p>';
		$html .= '<p>' . esc_html__( 'Copy this message and send it to your hosting company\'s support team by chat or email. It takes them a minute. When they reply that it\'s done, click Check again at the top of this page.', 'myboardroomvault' ) . '</p>';
		$html .= '<div class="mydl-message"><pre>' . esc_html( $message ) . '</pre><button type="button" class="mydl-btn" data-mydl-copy="' . esc_attr( $message ) . '" data-mydl-copied="' . esc_attr__( 'Message copied', 'myboardroomvault' ) . '">' . esc_html__( 'Copy message', 'myboardroomvault' ) . '</button></div></div>';
		return $html;
	}

	/**
	 * Output the collected results: a summary, then problems first.
	 */
	private static function output() {
		$labels = array(
			'bad'  => __( 'Problem', 'myboardroomvault' ),
			'warn' => __( 'Needs attention', 'myboardroomvault' ),
			'good' => __( 'Good', 'myboardroomvault' ),
		);
		$order  = array_flip( array_keys( $labels ) );
		$rows   = self::$rows;
		usort(
			$rows,
			function ( $a, $b ) use ( $order ) {
				return $order[ $a[0] ] <=> $order[ $b[0] ];
			}
		);
		$issues = count(
			array_filter(
				$rows,
				function ( $r ) {
					return 'good' !== $r[0];
				}
			)
		);
		$worst  = $rows ? $rows[0][0] : 'good';

		echo wp_kses( '<section class="mydl-health-summary mydl-sum-' . esc_attr( $worst ) . '">' . self::state_icon( $worst ) . '<div>', MYDL_Plugin::allowed_html() );
		if ( $issues ) {
			/* translators: %d: number of items. */
			echo '<h2>' . esc_html( sprintf( _n( '%d thing needs your attention', '%d things need your attention', $issues, 'myboardroomvault' ), $issues ) ) . '</h2>';
			echo '<p>' . esc_html__( 'Your library works, but these items are worth fixing. Each one explains what to do.', 'myboardroomvault' ) . '</p>';
		} else {
			echo '<h2>' . esc_html__( 'Your library is healthy', 'myboardroomvault' ) . '</h2>';
			echo '<p>' . esc_html__( 'Files are protected and uploads will work on this server.', 'myboardroomvault' ) . '</p>';
		}
		$test = get_transient( 'mydl_protection_test' );
		if ( is_array( $test ) && ! empty( $test['time'] ) ) {
			/* translators: %s: time ago, e.g. "5 minutes". */
			echo '<p class="mydl-sum-meta">' . esc_html( sprintf( __( 'Last checked %s ago', 'myboardroomvault' ), human_time_diff( (int) $test['time'] ) ) ) . '</p>';
		}
		echo '</div><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'mydl_retest' );
		echo '<input type="hidden" name="action" value="mydl_retest"><button type="submit" class="mydl-btn">' . esc_html__( 'Check again', 'myboardroomvault' ) . '</button></form></section>';

		echo '<ul class="mydl-checks">';
		foreach ( $rows as $row ) {
			printf(
				'<li class="mydl-chk mydl-chk-%1$s">%2$s<div class="mydl-chk-body"><p class="mydl-chk-title">%3$s</p>%4$s</div><span class="mydl-pill">%5$s</span></li>',
				esc_attr( $row[0] ),
				wp_kses( self::state_icon( $row[0] ), MYDL_Plugin::allowed_html() ),
				esc_html( $row[1] ),
				'' !== $row[2] ? '<div class="mydl-chk-detail">' . wp_kses( $row[2], self::allowed_html() ) . '</div>' : '',
				esc_html( $labels[ $row[0] ] )
			);
		}
		echo '</ul>';
	}

	/**
	 * Markup allowed in result details.
	 *
	 * @return array
	 */
	private static function allowed_html() {
		$allowed            = wp_kses_allowed_html( 'post' );
		$allowed['form']    = array(
			'method' => true,
			'action' => true,
		);
		$allowed['input']   = array(
			'type'  => true,
			'name'  => true,
			'value' => true,
			'id'    => true,
		);
		$allowed['details'] = array( 'class' => true );
		$allowed['summary'] = array();
		$allowed['button']  = array(
			'type'             => true,
			'class'            => true,
			'data-mydl-copy'   => true,
			'data-mydl-copied' => true,
		);
		return $allowed;
	}

	/**
	 * Render.
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		echo '<div class="wrap mydl-health"><h1>' . esc_html__( 'Library Health', 'myboardroomvault' ) . '</h1>';
		echo '<p class="mydl-lead">' . esc_html__( 'Checks that your documents are stored safely and that uploads will work on this server.', 'myboardroomvault' ) . '</p>';
		self::$rows = array();

		if ( MYDL_Storage::ensure_storage() ) {
			self::row( 'good', __( 'Storage folder is ready', 'myboardroomvault' ), '<code>' . esc_html( (string) wp_parse_url( MYDL_Storage::base_url(), PHP_URL_PATH ) ) . '</code>' );
		} else {
			self::row( 'bad', __( 'Storage folder cannot be created', 'myboardroomvault' ), esc_html__( 'Uploads will fail. Ask your host to make the uploads folder writable.', 'myboardroomvault' ) );
		}

		$test = self::protection_test();
		switch ( $test['status'] ) {
			case 'protected':
				self::row( 'good', __( 'Files cannot be opened by direct link', 'myboardroomvault' ), esc_html__( 'Every download goes through the library\'s permission check.', 'myboardroomvault' ) );
				break;
			case 'exposed':
				self::row( 'warn', __( 'One more step to fully protect your files', 'myboardroomvault' ), self::exposed_help() );
				break;
			case 'unknown':
				self::row( 'warn', __( 'Could not test file protection', 'myboardroomvault' ), '<p>' . esc_html__( 'Your website could not reach itself to run the test (some security services block this). Click Check again later.', 'myboardroomvault' ) . ( $test['detail'] ? ' <span class="mydl-muted">' . esc_html( $test['detail'] ) . '</span>' : '' ) . '</p>' );
				break;
			default:
				self::row( 'bad', __( 'Storage folder is missing', 'myboardroomvault' ), '' );
		}

		$max = wp_max_upload_size();
		if ( $max >= 32 * MB_IN_BYTES ) {
			/* translators: %s: size, e.g. "64 MB". */
			self::row( 'good', sprintf( __( 'Uploads up to %s', 'myboardroomvault' ), size_format( $max ) ), esc_html__( 'Large enough for most board packets and scanned documents.', 'myboardroomvault' ) );
		} else {
			/* translators: %s: size, e.g. "8 MB". */
			self::row( 'warn', sprintf( __( 'Uploads are limited to %s', 'myboardroomvault' ), size_format( $max ) ), esc_html__( 'Scanned minutes and packets are often bigger. Ask your host to raise "upload_max_filesize" and "post_max_size".', 'myboardroomvault' ) );
		}

		$counts = wp_count_posts( MYDL_Post_Types::DOCUMENT );
		$total  = (int) ( $counts->publish ?? 0 );
		$nofile = 0;
		$ids    = get_posts(
			array(
				'post_type'      => MYDL_Post_Types::DOCUMENT,
				'post_status'    => 'publish',
				'posts_per_page' => 500,
				'fields'         => 'ids',
			)
		);
		foreach ( $ids as $id ) {
			if ( ! MYDL_Storage::current_available( $id ) ) {
				++$nofile;
			}
		}
		if ( $nofile ) {
			/* translators: %d: number of documents. */
			self::row( 'warn', sprintf( _n( '%d published document has no file', '%d published documents have no file', $nofile, 'myboardroomvault' ), $nofile ), esc_html__( 'Either no file was uploaded or the file is missing from the storage folder. They are hidden from the library until a file is uploaded.', 'myboardroomvault' ) );
		} else {
			/* translators: %d: number of documents. */
			self::row( 'good', sprintf( _n( '%d published document', '%d published documents', $total, 'myboardroomvault' ), $total ), '' );
		}

		if ( get_option( 'users_can_register' ) ) {
			self::row( 'warn', __( 'Anyone can register on this website', 'myboardroomvault' ), esc_html__( '"Members only" means anyone who can log in, and Settings, General allows anyone to create an account. Turn off "Anyone can register", or use "Specific roles only" for private documents.', 'myboardroomvault' ) );
		}

		$portal  = MYDL_Portal::page_id();
		$page_id = self::library_page();
		if ( $portal ) {
			$view = '<a href="' . esc_url( get_permalink( $portal ) ) . '" target="_blank" rel="noopener">' . esc_html( get_the_title( $portal ) ) . '</a>';
			self::row( 'good', __( 'Your portal page is published', 'myboardroomvault' ), $view . '<p class="mydl-chk-small">' . esc_html__( 'Visitors see the documents anyone can view; members sign in here to see the rest and send requests. Add it to your site menu so people can find it.', 'myboardroomvault' ) . '</p>' );
			$extra = array_diff( MYDL_Portal::all_pages(), array( $portal ) );
			if ( $extra ) {
				$links = array();
				foreach ( $extra as $other ) {
					$links[] = '<a href="' . esc_url( (string) get_edit_post_link( $other ) ) . '">' . esc_html( get_the_title( $other ) ) . '</a>';
				}
				self::row( 'warn', __( 'The portal is on more than one page', 'myboardroomvault' ), '<p>' . esc_html__( 'There is only one portal. These pages just show a link to it, so you can delete them or remove the portal block from them:', 'myboardroomvault' ) . '</p><p>' . implode( ', ', $links ) . '</p>' );
			}
			if ( $page_id && $page_id !== $portal ) {
				self::row( 'good', __( 'You also have a separate Documents page', 'myboardroomvault' ), '<a href="' . esc_url( get_permalink( $page_id ) ) . '" target="_blank" rel="noopener">' . esc_html( get_the_title( $page_id ) ) . '</a><p class="mydl-chk-small">' . esc_html__( 'The portal already shows public documents to visitors, so you don\'t need this page. Keep it if you like it, or take it out of your menu and move it to the trash.', 'myboardroomvault' ) . '</p>' );
			}
		} else {
			$detail = '<p>' . esc_html__( 'The portal is your documents page. Visitors see the documents anyone can view, members sign in to see member documents and send requests, and your board adds documents and meetings there without using WordPress.', 'myboardroomvault' ) . '</p>';
			if ( current_user_can( 'publish_pages' ) ) {
				/* translators: %s: portal name. */
				$detail .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . wp_nonce_field( 'mydl_create_page', '_wpnonce', true, false ) . '<input type="hidden" name="action" value="mydl_create_page"><input type="hidden" name="mydl_kind" value="portal"><button type="submit" class="mydl-btn mydl-btn-primary" data-mydl-once>' . esc_html( sprintf( __( 'Create the %s page', 'myboardroomvault' ), MYDL_Portal::portal_name() ) ) . '</button></form>';
			}
			if ( $page_id ) {
				$detail .= '<p class="mydl-chk-small">' . esc_html__( 'You have a Documents page already. It keeps working; the portal adds sign-in, requests and board tools.', 'myboardroomvault' ) . '</p>';
			}
			self::row( 'warn', __( 'There is no portal page yet', 'myboardroomvault' ), $detail );
		}

		self::output();
		echo '</div>';
	}
}
