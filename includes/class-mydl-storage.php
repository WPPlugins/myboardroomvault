<?php
/**
 * Protected file storage and version handling.
 *
 * @package MyBoardroomVault
 */

defined( 'ABSPATH' ) || exit;

/**
 * Stores document files in a protected folder with unguessable names.
 *
 * Default location: wp-content/uploads/myboardroomvault-<random>/ with deny rules for Apache/IIS.
 * Hosts that ignore .htaccess (nginx) are detected by MYDL_Health and the admin is told plainly.
 */
class MYDL_Storage {

	/**
	 * Hook in.
	 */
	public static function init() {
		add_action( 'before_delete_post', array( __CLASS__, 'delete_post_files' ) );
	}

	/**
	 * File types the library accepts (extension regex => mime).
	 *
	 * @return array<string,string>
	 */
	public static function allowed_mimes() {
		$mimes = array(
			'pdf'          => 'application/pdf',
			'doc'          => 'application/msword',
			'docx'         => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
			'xls'          => 'application/vnd.ms-excel',
			'xlsx'         => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
			'ppt'          => 'application/vnd.ms-powerpoint',
			'pptx'         => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
			'odt'          => 'application/vnd.oasis.opendocument.text',
			'ods'          => 'application/vnd.oasis.opendocument.spreadsheet',
			'odp'          => 'application/vnd.oasis.opendocument.presentation',
			'rtf'          => 'application/rtf',
			'txt'          => 'text/plain',
			'csv'          => 'text/csv',
			'jpg|jpeg|jpe' => 'image/jpeg',
			'png'          => 'image/png',
			'gif'          => 'image/gif',
			'webp'         => 'image/webp',
			'zip'          => 'application/zip',
			'mp3|m4a'      => 'audio/mpeg',
			'mp4|m4v'      => 'video/mp4',
		);
		/**
		 * Filter the file types MyBoardroomVault accepts. Executable and script types are always removed.
		 *
		 * @param array $mimes Extension regex => mime type.
		 */
		$mimes = (array) apply_filters( 'mydl_allowed_mimes', $mimes );
		foreach ( array_keys( $mimes ) as $ext ) {
			if ( preg_match( '/(^|\|)(php\d?|phps|phtml|phar|pht|cgi|pl|py|sh|exe|js|html?|xhtml|shtml|svgz?|xml|asp|aspx|jsp|swf|htaccess)(\||$)/i', (string) $ext ) ) {
				unset( $mimes[ $ext ] );
			}
		}
		return $mimes;
	}

	/**
	 * Absolute path of the storage folder (no trailing slash), inside the uploads folder.
	 *
	 * @return string
	 */
	public static function base_dir() {
		$uploads = wp_upload_dir( null, false );
		return untrailingslashit( $uploads['basedir'] ) . '/' . self::folder_name();
	}

	/**
	 * Web address of the storage folder (direct access is blocked; used for the protection test).
	 *
	 * @return string
	 */
	public static function base_url() {
		$uploads = wp_upload_dir( null, false );
		return untrailingslashit( $uploads['baseurl'] ) . '/' . self::folder_name();
	}

	/**
	 * Random folder name, created once.
	 *
	 * @return string
	 */
	public static function folder_name() {
		$name = (string) get_option( 'mydl_storage_folder', '' );
		// Folders made before the rename keep their mydoclibrary- name.
		if ( ! preg_match( '/^(myboardroomvault|mydoclibrary)-[a-z0-9]{16}$/', $name ) ) {
			$name = 'myboardroomvault-' . strtolower( wp_generate_password( 16, false, false ) );
			update_option( 'mydl_storage_folder', $name, false );
		}
		return $name;
	}

	/**
	 * Create the folder and its protection files if missing.
	 *
	 * @return bool True when the folder exists and is writable.
	 */
	public static function ensure_storage() {
		$dir = self::base_dir();
		if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
			return false;
		}

		$fs = self::filesystem();

		$files = array(
			'.htaccess'  => "# MyBoardroomVault: files are served only through WordPress.\n<IfModule mod_authz_core.c>\n\tRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n\tOrder deny,allow\n\tDeny from all\n</IfModule>\n",
			'index.php'  => "<?php\n// Silence is golden.\n",
			'web.config' => "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<configuration><system.webServer><authorization><deny users=\"*\" /></authorization></system.webServer></configuration>\n",
		);
		foreach ( $files as $name => $contents ) {
			$path = $dir . '/' . $name;
			if ( file_exists( $path ) ) {
				continue;
			}
			$fs->put_contents( $path, $contents, self::file_mode() );
		}
		return wp_is_writable( $dir );
	}

	/**
	 * Permissions for files the library writes: WordPress's setting, or the standard 0644.
	 *
	 * @return int
	 */
	public static function file_mode() {
		return defined( 'FS_CHMOD_FILE' ) ? (int) FS_CHMOD_FILE : 0644;
	}

	/**
	 * The WordPress filesystem object for the library's own folder.
	 *
	 * The library folder is written by PHP itself, like the uploads folder, so when WordPress is set to
	 * use FTP or SSH for updates the direct filesystem class is still the right one here.
	 *
	 * @return WP_Filesystem_Base
	 */
	public static function filesystem() {
		global $wp_filesystem;
		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		if ( WP_Filesystem() && $wp_filesystem instanceof WP_Filesystem_Base && 'direct' === $wp_filesystem->method ) {
			return $wp_filesystem;
		}
		if ( ! class_exists( 'WP_Filesystem_Direct' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
			require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';
		}
		return new WP_Filesystem_Direct( null );
	}

	/**
	 * Build an upload entry from already-sanitized parts of a $_FILES item. The browser's file
	 * type is never used: the type comes from the file name here and from the file itself in
	 * store_upload(), and the temporary path must be a genuine PHP upload.
	 *
	 * @param string $name  File name (sanitize_file_name()).
	 * @param string $tmp   Temporary path.
	 * @param int    $error Upload error code.
	 * @param int    $size  Size in bytes.
	 * @return array
	 */
	public static function upload_entry( $name, $tmp, $error, $size ) {
		$type = wp_check_filetype( $name );
		return array(
			'name'     => $name,
			'type'     => (string) $type['type'],
			'tmp_name' => '' !== $tmp && is_uploaded_file( $tmp ) ? $tmp : '',
			'error'    => '' !== $tmp && is_uploaded_file( $tmp ) ? (int) $error : UPLOAD_ERR_NO_FILE,
			'size'     => (int) $size,
		);
	}

	/**
	 * Store an uploaded file ($_FILES entry) and return its version record.
	 *
	 * @param array    $file Entry from $_FILES (already unslashed).
	 * @param string[] $only Optional: only these extension keys from allowed_mimes().
	 * @return array|WP_Error Version record or error.
	 */
	public static function store_upload( $file, $only = array() ) {
		if ( empty( $file['name'] ) || ! isset( $file['error'] ) ) {
			return new WP_Error( 'mydl_no_file', __( 'No file was uploaded.', 'myboardroomvault' ) );
		}
		if ( UPLOAD_ERR_OK !== (int) $file['error'] ) {
			return new WP_Error( 'mydl_upload_error', __( 'The upload failed. The file may be larger than your server allows.', 'myboardroomvault' ) );
		}
		if ( ! self::ensure_storage() ) {
			return new WP_Error( 'mydl_storage', __( 'The document storage folder could not be created. Check Library Health.', 'myboardroomvault' ) );
		}

		$original = sanitize_file_name( self::clean_name( wp_basename( (string) $file['name'] ) ) );
		$mimes    = self::allowed_mimes();
		if ( $only ) {
			$mimes = array_intersect_key( $mimes, array_flip( $only ) );
		}
		$check = wp_check_filetype_and_ext( (string) $file['tmp_name'], $original, $mimes );
		if ( empty( $check['ext'] ) || empty( $check['type'] ) ) {
			return new WP_Error( 'mydl_type', __( 'This file type is not allowed in the document library.', 'myboardroomvault' ) );
		}

		// Resolve paths first: calling wp_upload_dir() inside the upload_dir filter would recurse.
		$target_dir = self::base_dir();
		$target_url = self::base_url();
		$dir_filter = static function ( $dirs ) use ( $target_dir, $target_url ) {
			$dirs['path']   = $target_dir;
			$dirs['url']    = $target_url;
			$dirs['subdir'] = '';
			return $dirs;
		};
		$ext        = strtolower( $check['ext'] );
		$name_cb    = static function () use ( $ext ) {
			return strtolower( wp_generate_password( 32, false, false ) ) . '.' . $ext;
		};

		add_filter( 'upload_dir', $dir_filter, 999 );
		if ( ! function_exists( 'wp_handle_upload' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		$result = wp_handle_upload(
			$file,
			array(
				'test_form'                => false,
				'mimes'                    => $mimes,
				'unique_filename_callback' => $name_cb,
			)
		);
		remove_filter( 'upload_dir', $dir_filter, 999 );

		if ( isset( $result['error'] ) ) {
			return new WP_Error( 'mydl_upload', $result['error'] );
		}

		$stored = wp_basename( $result['file'] );

		return array(
			'file'     => $stored,
			'name'     => $original,
			'mime'     => $check['type'],
			'size'     => (int) filesize( $result['file'] ),
			'uploaded' => time(),
			'user'     => get_current_user_id(),
			'note'     => '',
		);
	}

	/**
	 * Absolute path of a stored file name, or '' if unsafe/missing.
	 *
	 * @param string $stored Stored file name.
	 * @return string
	 */
	public static function path( $stored ) {
		$stored = (string) $stored;
		if ( ! preg_match( '/^[a-z0-9]{32}\.[a-z0-9]{1,5}$/', $stored ) ) {
			return '';
		}
		$path = self::base_dir() . '/' . $stored;
		return is_file( $path ) ? $path : '';
	}

	/**
	 * All versions of a document, oldest first.
	 *
	 * @param int $post_id Document ID.
	 * @return array[]
	 */
	public static function versions( $post_id ) {
		$versions = get_post_meta( $post_id, '_mydl_versions', true );
		return is_array( $versions ) ? array_values( $versions ) : array();
	}

	/**
	 * Index of the current version, or -1.
	 *
	 * @param int $post_id Document ID.
	 * @return int
	 */
	public static function current_index( $post_id ) {
		$versions = self::versions( $post_id );
		if ( ! $versions ) {
			return -1;
		}
		$index = get_post_meta( $post_id, '_mydl_current', true );
		$index = ( '' === $index ) ? count( $versions ) - 1 : (int) $index;
		return isset( $versions[ $index ] ) ? $index : count( $versions ) - 1;
	}

	/**
	 * Current version record or null.
	 *
	 * @param int $post_id Document ID.
	 * @return array|null
	 */
	public static function current( $post_id ) {
		$versions = self::versions( $post_id );
		$index    = self::current_index( $post_id );
		return $index >= 0 ? $versions[ $index ] : null;
	}

	/**
	 * Add a version and make it current.
	 *
	 * @param int    $post_id Document ID.
	 * @param array  $record  Version record.
	 * @param string $note    Optional note.
	 */
	public static function add_version( $post_id, $record, $note = '' ) {
		wp_cache_delete( $post_id, 'post_meta' ); // Re-read right before writing to narrow the window for concurrent uploads.
		$versions       = self::versions( $post_id );
		$record['note'] = sanitize_text_field( $note );
		$versions[]     = $record;
		update_post_meta( $post_id, '_mydl_versions', $versions );
		update_post_meta( $post_id, '_mydl_current', count( $versions ) - 1 );
	}

	/**
	 * Delete all stored files when a document is permanently deleted.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function delete_post_files( $post_id ) {
		if ( MYDL_Post_Types::DOCUMENT !== get_post_type( $post_id ) ) {
			return;
		}
		foreach ( self::versions( $post_id ) as $version ) {
			$stored = (string) ( $version['file'] ?? '' );
			$path   = self::path( $stored );
			if ( $path && ! self::is_shared( $stored, $post_id ) ) {
				wp_delete_file( $path );
			}
		}
	}

	/**
	 * Whether another document also references a stored file (e.g. copied by a duplicate-post plugin).
	 *
	 * @param string $stored  Stored file name.
	 * @param int    $post_id Document being deleted.
	 * @return bool
	 */
	public static function is_shared( $stored, $post_id ) {
		$others = get_posts(
			array(
				'post_type'      => MYDL_Post_Types::DOCUMENT,
				'post_status'    => array_keys( get_post_stati() ),
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'post__not_in'   => array( (int) $post_id ), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- Single exclusion, runs only on permanent delete.
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Runs only on permanent delete.
				'meta_query'     => array(
					array(
						'key'     => '_mydl_versions',
						'value'   => $stored,
						'compare' => 'LIKE',
					),
				),
			)
		);
		return ! empty( $others );
	}

	/**
	 * Remove invisible direction-control characters that can disguise a file name.
	 *
	 * @param string $name File name.
	 * @return string
	 */
	public static function clean_name( $name ) {
		return (string) preg_replace( '/[\x{200E}\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', '', (string) $name );
	}

	/**
	 * Current version only if its file is actually present.
	 *
	 * @param int $post_id Document ID.
	 * @return array|null
	 */
	public static function current_available( $post_id ) {
		$current = self::current( $post_id );
		return ( $current && self::path( $current['file'] ) ) ? $current : null;
	}

	/**
	 * Short label for a file type, e.g. "PDF".
	 *
	 * @param array|null $version Version record.
	 * @return string
	 */
	public static function type_label( $version ) {
		if ( ! $version ) {
			return '';
		}
		$ext = strtolower( pathinfo( (string) $version['file'], PATHINFO_EXTENSION ) );
		return strtoupper( $ext );
	}

	/**
	 * How the library can show a version: pdf, image, docx, xlsx, or '' for download only.
	 *
	 * @param array|null $version Version record.
	 * @return string
	 */
	public static function preview_kind( $version ) {
		if ( ! $version ) {
			return '';
		}
		$mime = (string) $version['mime'];
		if ( 'application/pdf' === $mime ) {
			return 'pdf';
		}
		if ( in_array( $mime, array( 'image/jpeg', 'image/png', 'image/gif', 'image/webp' ), true ) ) {
			return 'image';
		}
		// Word and Excel open in a viewer that runs in the browser; very large files are left as downloads.
		if ( (int) $version['size'] > 15 * MB_IN_BYTES ) {
			return '';
		}
		$ext = strtolower( pathinfo( (string) $version['file'], PATHINFO_EXTENSION ) );
		if ( 'docx' === $ext ) {
			return 'docx';
		}
		if ( 'xlsx' === $ext ) {
			return 'xlsx';
		}
		return '';
	}

	/**
	 * Whether the browser can show this version itself (PDF or image).
	 *
	 * @param array|null $version Version record.
	 * @return bool
	 */
	public static function previewable( $version ) {
		if ( ! $version ) {
			return false;
		}
		return in_array( $version['mime'], array( 'application/pdf', 'image/jpeg', 'image/png', 'image/gif', 'image/webp' ), true );
	}
}
