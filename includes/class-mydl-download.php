<?php
/**
 * Permission-checked file delivery.
 *
 * @package MyBoardroomVault
 */

defined( 'ABSPATH' ) || exit;

/**
 * Serves files through WordPress so access rules always apply.
 *
 * URL: /?mydl_file=<document id>[&mydl_view=1][&mydl_v=<version index, managers only>]
 */
class MYDL_Download {

	/**
	 * Hook in.
	 */
	public static function init() {
		add_action( 'parse_request', array( __CLASS__, 'maybe_serve' ) );
	}

	/**
	 * Public link to a document.
	 *
	 * @param int  $post_id Document ID.
	 * @param bool $view    Open in the browser instead of downloading.
	 * @param int  $version Specific version index (managers only), -1 for current.
	 * @return string
	 */
	public static function url( $post_id, $view = false, $version = -1 ) {
		$args = array( 'mydl_file' => (int) $post_id );
		if ( $view ) {
			$args['mydl_view'] = 1;
		}
		if ( $version >= 0 ) {
			$args['mydl_v'] = (int) $version;
		}
		return add_query_arg( $args, home_url( '/' ) );
	}

	/**
	 * Serve a file if this request asks for one. Document links are shareable by design (they
	 * go out in alert emails), so they are read-only and access is checked on every request.
	 *
	 * @param WP $wp Current request.
	 */
	public static function maybe_serve( $wp ) {
		if ( empty( $wp->query_vars['mydl_file'] ) ) {
			return;
		}
		$post_id = absint( $wp->query_vars['mydl_file'] );
		$view    = ! empty( $wp->query_vars['mydl_view'] );
		$version = isset( $wp->query_vars['mydl_v'] ) && '' !== $wp->query_vars['mydl_v'] ? absint( $wp->query_vars['mydl_v'] ) : -1;

		$post = $post_id ? get_post( $post_id ) : null;
		if ( ! $post || MYDL_Post_Types::DOCUMENT !== $post->post_type ) {
			self::deny( 404 );
		}

		if ( ! MYDL_Access::can_view( $post_id ) ) {
			if ( ! is_user_logged_in() && 'publish' === $post->post_status && ! MYDL_Access::is_expired( $post_id ) ) {
				$current = add_query_arg( array( 'mydl_file' => $post_id ), home_url( '/' ) );
				wp_safe_redirect( wp_login_url( $current ) );
				exit;
			}
			$published = 'publish' === $post->post_status && ! MYDL_Access::is_expired( $post_id );
			self::deny( is_user_logged_in() && $published ? 403 : 404 );
		}

		$versions = MYDL_Storage::versions( $post_id );
		if ( $version >= 0 ) {
			if ( ! MYDL_Access::is_manager() || ! isset( $versions[ $version ] ) ) {
				self::deny( 404 );
			}
			$record = $versions[ $version ];
		} else {
			$record = MYDL_Storage::current( $post_id );
		}

		$path = $record ? MYDL_Storage::path( $record['file'] ) : '';
		if ( ! $path ) {
			self::deny( 404 );
		}

		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';
		if ( $version < 0 && 'GET' === $method && ! MYDL_Access::is_manager() ) {
			$count = (int) get_post_meta( $post_id, '_mydl_downloads', true );
			update_post_meta( $post_id, '_mydl_downloads', $count + 1 );
		}

		/**
		 * Fires before a document file is delivered.
		 *
		 * @param int   $post_id Document ID.
		 * @param array $record  Version record.
		 * @param bool  $view    True when opened in the browser.
		 */
		do_action( 'mydl_before_serve', $post_id, $record, $view );

		self::stream( $path, $record, $view && MYDL_Storage::previewable( $record ) );
	}

	/**
	 * Stop with a status code.
	 *
	 * @param int $status HTTP status.
	 */
	private static function deny( $status ) {
		$message = ( 403 === $status )
			? __( 'You do not have permission to open this document.', 'myboardroomvault' )
			: __( 'This document is not available.', 'myboardroomvault' );
		wp_die( esc_html( $message ), esc_html__( 'Document not available', 'myboardroomvault' ), array( 'response' => (int) $status ) );
	}

	/**
	 * Send the file.
	 *
	 * @param string $path   Absolute path.
	 * @param array  $record Version record.
	 * @param bool   $inline Show inline.
	 */
	public static function stream( $path, $record, $inline ) {
		while ( ob_get_level() > 0 ) {
			ob_end_clean();
		}

		$name     = sanitize_file_name( MYDL_Storage::clean_name( (string) $record['name'] ) );
		$name     = '' !== $name ? $name : 'document';
		$fallback = preg_replace( '/[^A-Za-z0-9._-]/', '_', $name );
		$mime     = (string) $record['mime'];

		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Standard constant read by caching plugins.
		}
		nocache_headers();
		header( 'X-LiteSpeed-Cache-Control: no-cache' );
		header( 'CDN-Cache-Control: no-store' );
		header( 'Content-Type: ' . $mime );
		header( 'Content-Length: ' . (string) filesize( $path ) );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'X-Robots-Tag: noindex, nofollow' );
		header(
			sprintf(
				'Content-Disposition: %s; filename="%s"; filename*=UTF-8\'\'%s',
				$inline ? 'inline' : 'attachment',
				$fallback,
				rawurlencode( $name )
			)
		);

		if ( isset( $_SERVER['REQUEST_METHOD'] ) && 'HEAD' === strtoupper( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) ) {
			exit;
		}

		// Send the file as-is, the way WordPress serves files on multisite (wp-includes/ms-files.php).
		while ( ob_get_level() ) {
			ob_end_clean();
		}
		readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- Streams a large file without loading it into memory; WP_Filesystem has no streaming method.
		exit;
	}
}
