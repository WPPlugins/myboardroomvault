<?php
/**
 * Meeting templates: agenda, minutes and notice of meeting as Word documents,
 * filled in from the meeting's details.
 *
 * @package MyBoardroomVault
 */

defined( 'ABSPATH' ) || exit;

/**
 * Builds .docx files without any external library.
 */
class MYDL_Templates {

	/** Brand colors used in the documents. */
	const NAVY  = '0F2C4A';
	const INK   = '1F2A37';
	const MUTED = '5B6B80';
	const HINT  = '7A8899';
	const LINE  = 'D5DDE6';
	const SHADE = 'F2F5F8';

	/** Text width in twentieths of a point (US Letter, 0.875" side margins). */
	const WIDTH = 9720;

	/**
	 * Hook in.
	 */
	public static function init() {
		add_action( 'admin_post_mydl_template', array( __CLASS__, 'download' ) );
		add_action( 'admin_post_mydl_custom_template', array( __CLASS__, 'download_custom' ) );
	}

	/*
	---------------------------------------------------------------------
	 * Custom templates: Word files a board uploads to reuse.
	 * ------------------------------------------------------------------- */

	/**
	 * Merge fields that custom templates can use.
	 *
	 * @return array<string,string> Field => description.
	 */
	public static function merge_fields() {
		return array(
			'{{organization}}'     => __( 'Organization name', 'myboardroomvault' ),
			'{{meeting}}'          => __( 'Meeting name', 'myboardroomvault' ),
			'{{meeting_date}}'     => __( 'Meeting date', 'myboardroomvault' ),
			'{{meeting_time}}'     => __( 'Meeting start time', 'myboardroomvault' ),
			'{{meeting_location}}' => __( 'Meeting location', 'myboardroomvault' ),
			'{{today}}'            => __( 'Today’s date', 'myboardroomvault' ),
		);
	}

	/**
	 * Uploaded templates.
	 *
	 * @return array<string,array{name:string,description:string,file:string,size:int,added:int}>
	 */
	public static function custom() {
		$list = get_option( 'mydl_custom_templates', array() );
		$out  = array();
		foreach ( is_array( $list ) ? $list : array() as $id => $item ) {
			if ( preg_match( '/^[a-z0-9]{12}$/', (string) $id ) && is_array( $item ) && ! empty( $item['file'] ) && preg_match( '/^[a-z0-9]{32}\.docx$/', (string) $item['file'] ) ) {
				$out[ $id ] = array(
					'name'        => (string) ( $item['name'] ?? '' ),
					'description' => (string) ( $item['description'] ?? '' ),
					'file'        => (string) $item['file'],
					'size'        => (int) ( $item['size'] ?? 0 ),
					'added'       => (int) ( $item['added'] ?? 0 ),
				);
			}
		}
		return $out;
	}

	/**
	 * Save an uploaded Word file as a custom template.
	 *
	 * @param array  $file        $_FILES entry.
	 * @param string $name        Template name.
	 * @param string $description Description.
	 * @return true|WP_Error
	 */
	public static function add_custom( $file, $name, $description ) {
		if ( empty( $file['tmp_name'] ) || ! is_uploaded_file( $file['tmp_name'] ) || ! empty( $file['error'] ) ) {
			return new WP_Error( 'mydl_upload', __( 'Choose a Word file to upload.', 'myboardroomvault' ) );
		}
		if ( 'docx' !== strtolower( pathinfo( (string) $file['name'], PATHINFO_EXTENSION ) ) || (int) $file['size'] > 10 * MB_IN_BYTES ) {
			return new WP_Error( 'mydl_type', __( 'Templates must be Word (.docx) files up to 10 MB.', 'myboardroomvault' ) );
		}
		$bytes = (string) MYDL_Storage::filesystem()->get_contents( $file['tmp_name'] );
		if ( 0 !== strpos( $bytes, "PK\x03\x04" ) || false === strpos( $bytes, 'word/document.xml' ) ) {
			return new WP_Error( 'mydl_type', __( 'That file is not a Word document. Open it in Word and save it as .docx.', 'myboardroomvault' ) );
		}
		if ( class_exists( 'ZipArchive' ) ) {
			$zip  = new ZipArchive();
			$okay = true === $zip->open( $file['tmp_name'] );
			$stat = $okay ? $zip->statName( 'word/document.xml' ) : false;
			if ( $okay ) {
				$zip->close();
			}
			if ( ! $stat || (int) $stat['size'] > 20 * MB_IN_BYTES ) {
				return new WP_Error( 'mydl_type', __( 'That file is not a Word document. Open it in Word and save it as .docx.', 'myboardroomvault' ) );
			}
		}
		if ( ! MYDL_Storage::ensure_storage() ) {
			return new WP_Error( 'mydl_storage', __( 'The storage folder is not writable.', 'myboardroomvault' ) );
		}
		$stored = strtolower( wp_generate_password( 32, false, false ) ) . '.docx';
		if ( ! self::write( $stored, $bytes ) ) {
			return new WP_Error( 'mydl_storage', __( 'The template could not be saved.', 'myboardroomvault' ) );
		}
		$name = '' !== trim( $name ) ? $name : self::clean_title( (string) $file['name'] );
		$list = self::custom();
		$id   = strtolower( wp_generate_password( 12, false, false ) );

		$list[ $id ] = array(
			'name'        => mb_substr( sanitize_text_field( $name ), 0, 100 ),
			'description' => mb_substr( sanitize_text_field( $description ), 0, 200 ),
			'file'        => $stored,
			'size'        => strlen( $bytes ),
			'added'       => time(),
		);
		update_option( 'mydl_custom_templates', $list, false );
		return true;
	}

	/**
	 * Remove a custom template and its file.
	 *
	 * @param string $id Template ID.
	 */
	public static function delete_custom( $id ) {
		$list = self::custom();
		if ( isset( $list[ $id ] ) ) {
			wp_delete_file( MYDL_Storage::base_dir() . '/' . $list[ $id ]['file'] );
			unset( $list[ $id ] );
			update_option( 'mydl_custom_templates', $list, false );
		}
	}

	/**
	 * Link that sends a custom template (for previews).
	 *
	 * @param string $id Template ID.
	 * @return string
	 */
	public static function custom_url( $id ) {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action' => 'mydl_custom_template',
					'id'     => $id,
				),
				admin_url( 'admin-post.php' )
			),
			'mydl_template'
		);
	}

	/**
	 * Send a custom template.
	 */
	public static function download_custom() {
		check_admin_referer( 'mydl_template' );
		$id   = isset( $_GET['id'] ) ? sanitize_key( wp_unslash( $_GET['id'] ) ) : '';
		$list = self::custom();
		if ( ! current_user_can( 'edit_pages' ) || ! isset( $list[ $id ] ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'myboardroomvault' ), '', array( 'response' => 403 ) );
		}
		self::send( self::custom_bytes( $id, self::data( 0 ) ), $list[ $id ]['name'] );
	}

	/**
	 * A custom template's file with its merge fields filled in.
	 *
	 * @param string $id Template ID.
	 * @param array  $d  Data.
	 * @return string
	 */
	public static function custom_bytes( $id, $d ) {
		$list  = self::custom();
		$path  = MYDL_Storage::base_dir() . '/' . $list[ $id ]['file'];
		$bytes = is_readable( $path ) ? (string) MYDL_Storage::filesystem()->get_contents( $path ) : '';
		if ( '' === $bytes || ! class_exists( 'ZipArchive' ) ) {
			return $bytes;
		}
		$values = array(
			'{{organization}}'     => $d['org'],
			'{{meeting}}'          => $d['title'],
			'{{meeting_date}}'     => $d['date'],
			'{{meeting_time}}'     => $d['time'],
			'{{meeting_location}}' => $d['location'],
			'{{today}}'            => $d['today'],
		);
		foreach ( $values as $field => $value ) {
			$values[ $field ] = self::x( $value );
		}
		$tmp = wp_tempnam( 'mydl-template' );
		MYDL_Storage::filesystem()->put_contents( $tmp, $bytes, MYDL_Storage::file_mode() );
		$zip = new ZipArchive();
		if ( true === $zip->open( $tmp ) ) {
			for ( $i = 0; $i < $zip->numFiles; $i++ ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHP class.
				$name = (string) $zip->getNameIndex( $i );
				$stat = $zip->statIndex( $i );
				if ( ! $stat || (int) $stat['size'] > 20 * MB_IN_BYTES ) {
					continue; // Never expand oversized parts.
				}
				if ( preg_match( '#^word/(document|header\d*|footer\d*)\.xml$#', $name ) ) {
					$xml = (string) $zip->getFromIndex( $i );
					$new = strtr( $xml, $values );
					if ( $new !== $xml ) {
						$zip->addFromString( $name, $new );
					}
				}
			}
			$zip->close();
			$bytes = (string) MYDL_Storage::filesystem()->get_contents( $tmp );
		}
		wp_delete_file( $tmp );
		return $bytes;
	}

	/*
	---------------------------------------------------------------------
	 * Creating a draft document from a template.
	 * ------------------------------------------------------------------- */

	/**
	 * Create a draft document whose first version is the filled-in template.
	 *
	 * @param string $source     'builtin:key' or 'custom:id'.
	 * @param string $title      Document title.
	 * @param int    $meeting_id Meeting ID or 0.
	 * @param int    $category   Category term ID or 0.
	 * @return int|WP_Error Document ID.
	 */
	public static function create( $source, $title, $meeting_id = 0, $category = 0 ) {
		list( $type, $key ) = array_pad( explode( ':', $source, 2 ), 2, '' );
		$all                = self::registry();
		$custom             = self::custom();
		if ( ! ( 'builtin' === $type && isset( $all[ $key ] ) ) && ! ( 'custom' === $type && isset( $custom[ $key ] ) ) ) {
			return new WP_Error( 'mydl_template', __( 'That template no longer exists.', 'myboardroomvault' ) );
		}
		if ( $meeting_id && ! MYDL_Permissions::can_attach_meeting( $meeting_id ) ) {
			$meeting_id = 0;
		}
		$data  = self::data( $meeting_id );
		$bytes = 'builtin' === $type ? self::build( $key, $data ) : self::custom_bytes( $key, $data );
		$label = 'builtin' === $type ? $all[ $key ]['name'] : $custom[ $key ]['name'];
		if ( '' === $bytes || ! MYDL_Storage::ensure_storage() ) {
			return new WP_Error( 'mydl_storage', __( 'The document could not be created because the storage folder is not writable.', 'myboardroomvault' ) );
		}
		$title = '' !== trim( $title ) ? $title : trim( $data['title'] . ' ' . $label );

		$stored = strtolower( wp_generate_password( 32, false, false ) ) . '.docx';
		if ( ! self::write( $stored, $bytes ) ) {
			return new WP_Error( 'mydl_storage', __( 'The document could not be saved.', 'myboardroomvault' ) );
		}
		$post_id = wp_insert_post(
			array(
				'post_type'   => MYDL_Post_Types::DOCUMENT,
				'post_status' => 'draft',
				'post_title'  => sanitize_text_field( $title ),
			),
			true
		);
		if ( is_wp_error( $post_id ) ) {
			wp_delete_file( MYDL_Storage::base_dir() . '/' . $stored );
			return $post_id;
		}
		if ( $category && term_exists( (int) $category, MYDL_Post_Types::CATEGORY ) ) {
			wp_set_object_terms( $post_id, array( (int) $category ), MYDL_Post_Types::CATEGORY );
		}
		update_post_meta(
			$post_id,
			'_mydl_versions',
			array(
				array(
					'file'     => $stored,
					'name'     => sanitize_file_name( $title . '.docx' ),
					'mime'     => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
					'size'     => strlen( $bytes ),
					'uploaded' => time(),
					'user'     => get_current_user_id(),
					/* translators: %s: template name. */
					'note'     => sprintf( __( 'Created from the %s template', 'myboardroomvault' ), $label ),
				),
			)
		);
		update_post_meta( $post_id, '_mydl_current', 0 );
		update_post_meta( $post_id, '_mydl_access', 'inherit' );
		update_post_meta( $post_id, '_mydl_meeting_id', $meeting_id );
		$role = $meeting_id && 'builtin' === $type ? $all[ $key ]['role'] : '';
		if ( in_array( $role, array( 'agenda', 'minutes', 'packet' ), true ) && ! MYDL_Permissions::can_set_official_role() ) {
			$role = 'other';
		}
		update_post_meta( $post_id, '_mydl_meeting_role', $role );
		update_post_meta( $post_id, '_mydl_downloads', 0 );
		return (int) $post_id;
	}

	/**
	 * Write bytes into the storage folder.
	 *
	 * @param string $stored File name.
	 * @param string $bytes  Contents.
	 * @return bool
	 */
	private static function write( $stored, $bytes ) {
		$path = MYDL_Storage::base_dir() . '/' . $stored;
		$ok   = MYDL_Storage::filesystem()->put_contents( $path, $bytes, MYDL_Storage::file_mode() );
		return (bool) $ok && is_file( $path );
	}

	/**
	 * Title from a file name.
	 *
	 * @param string $file File name.
	 * @return string
	 */
	private static function clean_title( $file ) {
		return ucwords( trim( (string) preg_replace( '/[-_]+/', ' ', (string) pathinfo( $file, PATHINFO_FILENAME ) ) ) );
	}

	/**
	 * Every built-in template.
	 *
	 * @return array<string,array{group:string,name:string,description:string,meeting:bool,role:string,build:string}>
	 */
	public static function registry() {
		return array(
			'notice'          => array(
				'group'       => 'meetings',
				'name'        => __( 'Notice of meeting', 'myboardroomvault' ),
				'description' => __( 'Formal notice to members with the date, time, place and purpose.', 'myboardroomvault' ),
				'meeting'     => true,
				'role'        => 'other',
				'build'       => 'notice',
			),
			'agenda'          => array(
				'group'       => 'meetings',
				'name'        => __( 'Agenda', 'myboardroomvault' ),
				'description' => __( 'Order of business for a board meeting, with who leads each item.', 'myboardroomvault' ),
				'meeting'     => true,
				'role'        => 'agenda',
				'build'       => 'agenda',
			),
			'annual_agenda'   => array(
				'group'       => 'meetings',
				'name'        => __( 'Annual meeting agenda', 'myboardroomvault' ),
				'description' => __( 'Proof of notice, quorum, reports, budget and the election of directors.', 'myboardroomvault' ),
				'meeting'     => true,
				'role'        => 'agenda',
				'build'       => 'annual_agenda',
			),
			'minutes'         => array(
				'group'       => 'meetings',
				'name'        => __( 'Minutes', 'myboardroomvault' ),
				'description' => __( 'Attendance, quorum, proceedings, motions and votes, and action items.', 'myboardroomvault' ),
				'meeting'     => true,
				'role'        => 'minutes',
				'build'       => 'minutes',
			),
			'signin'          => array(
				'group'       => 'meetings',
				'name'        => __( 'Sign-in sheet', 'myboardroomvault' ),
				'description' => __( 'Owner attendance and proxies held, for quorum counts.', 'myboardroomvault' ),
				'meeting'     => true,
				'role'        => 'other',
				'build'       => 'signin',
			),
			'consent'         => array(
				'group'       => 'meetings',
				'name'        => __( 'Written consent of the board', 'myboardroomvault' ),
				'description' => __( 'A decision the board makes in writing instead of at a meeting.', 'myboardroomvault' ),
				'meeting'     => false,
				'role'        => '',
				'build'       => 'consent',
			),
			'arch_request'    => array(
				'group'       => 'forms',
				'name'        => __( 'Architectural change request', 'myboardroomvault' ),
				'description' => __( 'Owner application for exterior changes, with a section for the committee’s decision.', 'myboardroomvault' ),
				'meeting'     => false,
				'role'        => '',
				'build'       => 'arch_request',
			),
			'proxy'           => array(
				'group'       => 'forms',
				'name'        => __( 'Proxy form', 'myboardroomvault' ),
				'description' => __( 'Lets an owner who can’t attend name someone to vote for them.', 'myboardroomvault' ),
				'meeting'     => true,
				'role'        => 'other',
				'build'       => 'proxy',
			),
			'records_request' => array(
				'group'       => 'forms',
				'name'        => __( 'Records request', 'myboardroomvault' ),
				'description' => __( 'Owner request to inspect or receive copies of association records.', 'myboardroomvault' ),
				'meeting'     => false,
				'role'        => '',
				'build'       => 'records_request',
			),
			'courtesy'        => array(
				'group'       => 'letters',
				'name'        => __( 'Courtesy notice', 'myboardroomvault' ),
				'description' => __( 'A friendly first letter about a rule that needs attention.', 'myboardroomvault' ),
				'meeting'     => false,
				'role'        => '',
				'build'       => 'courtesy',
			),
			'welcome'         => array(
				'group'       => 'letters',
				'name'        => __( 'Welcome letter', 'myboardroomvault' ),
				'description' => __( 'Greets new owners with assessments, contacts and where to find documents.', 'myboardroomvault' ),
				'meeting'     => false,
				'role'        => '',
				'build'       => 'welcome',
			),
			'assessment'      => array(
				'group'       => 'letters',
				'name'        => __( 'Annual assessment letter', 'myboardroomvault' ),
				'description' => __( 'Next year’s assessment, due dates, payment options and the budget.', 'myboardroomvault' ),
				'meeting'     => false,
				'role'        => '',
				'build'       => 'assessment',
			),
		);
	}

	/**
	 * Template groups, in display order.
	 *
	 * @return array<string,string>
	 */
	public static function groups() {
		return array(
			'meetings' => __( 'Meetings', 'myboardroomvault' ),
			'forms'    => __( 'Owner forms', 'myboardroomvault' ),
			'letters'  => __( 'Letters', 'myboardroomvault' ),
		);
	}

	/**
	 * Names of the three meeting templates shown on each meeting.
	 *
	 * @return array<string,string>
	 */
	public static function labels() {
		$all = self::registry();
		return array(
			'agenda'  => $all['agenda']['name'],
			'minutes' => $all['minutes']['name'],
			'notice'  => $all['notice']['name'],
		);
	}

	/**
	 * Documents already added to a meeting, by role: agenda, minutes, packet, notice.
	 *
	 * @param int $meeting_id Meeting ID.
	 * @return array<string,int>
	 */
	public static function found_documents( $meeting_id ) {
		$found = array();
		foreach ( MYDL_Library::meeting_document_ids( $meeting_id, true ) as $id ) {
			$current = MYDL_Storage::current( $id );
			if ( ! $current ) {
				continue;
			}
			$role = MYDL_Library::meeting_role(
				array(
					'id'      => $id,
					'title'   => get_the_title( $id ),
					'version' => $current,
				)
			);
			if ( 'other' === $role && false !== stripos( get_the_title( $id ) . ' ' . $current['name'], 'notice' ) ) {
				$role = 'notice';
			}
			if ( 'other' !== $role && ! isset( $found[ $role ] ) ) {
				$found[ $role ] = $id;
			}
		}
		return $found;
	}

	/**
	 * Download link for a built-in template (optionally filled in from a meeting).
	 *
	 * @param string $key        Template key.
	 * @param int    $meeting_id Meeting ID or 0.
	 * @return string
	 */
	public static function url( $key, $meeting_id = 0 ) {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action'   => 'mydl_template',
					'template' => $key,
					'meeting'  => (int) $meeting_id,
				),
				admin_url( 'admin-post.php' )
			),
			'mydl_template'
		);
	}

	/**
	 * Send a template as a Word file (used for previews and downloads).
	 */
	public static function download() {
		check_admin_referer( 'mydl_template' );
		$key        = isset( $_GET['template'] ) ? sanitize_key( wp_unslash( $_GET['template'] ) ) : '';
		$meeting_id = isset( $_GET['meeting'] ) ? absint( wp_unslash( $_GET['meeting'] ) ) : 0;
		$all        = self::registry();
		if ( ! current_user_can( 'edit_pages' ) || ! isset( $all[ $key ] ) || ( $meeting_id && ( MYDL_Post_Types::MEETING !== get_post_type( $meeting_id ) || ! current_user_can( 'edit_post', $meeting_id ) ) ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'myboardroomvault' ), '', array( 'response' => 403 ) );
		}
		$data  = self::data( $meeting_id );
		$bytes = self::build( $key, $data );
		self::send( $bytes, ( '' !== $data['title'] ? $data['title'] . ' ' : '' ) . $all[ $key ]['name'] );
	}

	/**
	 * Stream Word file bytes to the browser.
	 *
	 * @param string $bytes File.
	 * @param string $name  File name without extension.
	 */
	public static function send( $bytes, $name ) {
		nocache_headers();
		header( 'Content-Type: application/vnd.openxmlformats-officedocument.wordprocessingml.document' );
		header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $name . '.docx' ) . '"' );
		header( 'Content-Length: ' . strlen( $bytes ) );
		header( 'X-Content-Type-Options: nosniff' );
		$tmp = wp_tempnam( 'mydl-template' );
		MYDL_Storage::filesystem()->put_contents( $tmp, $bytes, MYDL_Storage::file_mode() );
		while ( ob_get_level() ) {
			ob_end_clean();
		}
		readfile( $tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- Sends the generated Word file.
		wp_delete_file( $tmp );
		exit;
	}

	/**
	 * Details used in the templates. Meeting fields are empty when no meeting is given.
	 *
	 * @param int $meeting_id Meeting ID or 0.
	 * @return array
	 */
	public static function data( $meeting_id = 0 ) {
		$meeting_id = MYDL_Post_Types::MEETING === get_post_type( (int) $meeting_id ) ? (int) $meeting_id : 0;
		$date       = $meeting_id ? (string) get_post_meta( $meeting_id, '_mydl_meeting_date', true ) : '';
		$time       = $meeting_id ? (string) get_post_meta( $meeting_id, '_mydl_meeting_time', true ) : '';
		$types      = $meeting_id ? get_the_terms( $meeting_id, MYDL_Post_Types::MEETING_TYPE ) : false;
		$utc        = new DateTimeZone( 'UTC' );
		$page       = (int) get_option( 'mydl_page_id' );
		return array(
			'org'      => self::plain( MYDL_Plugin::org_name() ),
			'title'    => $meeting_id ? self::plain( wp_strip_all_tags( get_the_title( $meeting_id ) ) ) : '',
			'type'     => is_array( $types ) && $types ? self::plain( $types[0]->name ) : '',
			'date'     => $date ? wp_date( 'l, F j, Y', strtotime( $date . ' 12:00:00 UTC' ), $utc ) : '',
			'time'     => $time ? wp_date( (string) get_option( 'time_format', 'g:i a' ), strtotime( '2000-01-01 ' . $time . ':00 UTC' ), $utc ) : '',
			'location' => $meeting_id ? self::plain( (string) get_post_meta( $meeting_id, '_mydl_meeting_location', true ) ) : '',
			'library'  => $page && 'publish' === get_post_status( $page ) ? (string) get_permalink( $page ) : '',
			'today'    => wp_date( 'F j, Y' ),
		);
	}

	/**
	 * Plain text from a WordPress value that may hold HTML entities (titles, term names).
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function plain( $text ) {
		return html_entity_decode( (string) $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	}

	/*
	---------------------------------------------------------------------
	 * Word markup helpers.
	 * ------------------------------------------------------------------- */

	/**
	 * Escape text for XML.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function x( $text ) {
		$text = (string) preg_replace( '/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', (string) $text );
		return htmlspecialchars( $text, ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' );
	}

	/**
	 * A run of text.
	 *
	 * @param string $text Text.
	 * @param array  $o    Options: b, i, color, size (pt), font, caps, spacing.
	 * @return string
	 */
	private static function r( $text, $o = array() ) {
		$pr = '';
		if ( ! empty( $o['font'] ) ) {
			$pr .= '<w:rFonts w:ascii="' . $o['font'] . '" w:hAnsi="' . $o['font'] . '" w:cs="' . $o['font'] . '"/>';
		}
		if ( ! empty( $o['b'] ) ) {
			$pr .= '<w:b/>';
		}
		if ( ! empty( $o['i'] ) ) {
			$pr .= '<w:i/>';
		}
		if ( ! empty( $o['caps'] ) ) {
			$pr .= '<w:smallCaps/>';
		}
		if ( ! empty( $o['color'] ) ) {
			$pr .= '<w:color w:val="' . $o['color'] . '"/>';
		}
		if ( ! empty( $o['spacing'] ) ) {
			$pr .= '<w:spacing w:val="' . (int) $o['spacing'] . '"/>';
		}
		if ( ! empty( $o['size'] ) ) {
			$pr .= '<w:sz w:val="' . (int) round( $o['size'] * 2 ) . '"/><w:szCs w:val="' . (int) round( $o['size'] * 2 ) . '"/>';
		}
		$out   = '';
		$lines = explode( "\n", (string) $text );
		foreach ( $lines as $n => $line ) {
			if ( $n > 0 ) {
				$out .= '<w:br/>';
			}
			$out .= '<w:t xml:space="preserve">' . self::x( $line ) . '</w:t>';
		}
		return '<w:r>' . ( $pr ? '<w:rPr>' . $pr . '</w:rPr>' : '' ) . $out . '</w:r>';
	}

	/**
	 * Placeholder text the writer replaces: grey and in brackets.
	 *
	 * @param string $text Hint.
	 * @return string
	 */
	private static function hint( $text ) {
		return self::r( '[' . $text . ']', array( 'color' => self::HINT ) );
	}

	/**
	 * A value, or a placeholder when it is empty.
	 *
	 * @param string $value Value.
	 * @param string $hint  Hint when empty.
	 * @param array  $o     Run options.
	 * @return string
	 */
	private static function val( $value, $hint, $o = array() ) {
		return '' !== trim( (string) $value ) ? self::r( $value, $o ) : self::hint( $hint );
	}

	/**
	 * A paragraph.
	 *
	 * @param string $runs  Runs.
	 * @param string $style Style ID.
	 * @param array  $o     Options: align, before, after, keep, border (bottom|top), indent, tab (right tab position), num.
	 * @return string
	 */
	private static function p( $runs, $style = '', $o = array() ) {
		$pr = $style ? '<w:pStyle w:val="' . $style . '"/>' : '';
		if ( ! empty( $o['keep'] ) ) {
			$pr .= '<w:keepNext/>';
		}
		if ( ! empty( $o['num'] ) ) {
			$pr .= '<w:numPr><w:ilvl w:val="0"/><w:numId w:val="' . (int) $o['num'] . '"/></w:numPr>';
		}
		if ( ! empty( $o['border'] ) ) {
			$pr .= '<w:pBdr><w:' . $o['border'] . ' w:val="single" w:sz="6" w:space="6" w:color="' . self::LINE . '"/></w:pBdr>';
		}
		if ( ! empty( $o['tab'] ) ) {
			$pr .= '<w:tabs><w:tab w:val="right" w:pos="' . (int) $o['tab'] . '"/></w:tabs>';
		}
		if ( isset( $o['before'] ) || isset( $o['after'] ) ) {
			$pr .= '<w:spacing' . ( isset( $o['before'] ) ? ' w:before="' . (int) $o['before'] . '"' : '' ) . ( isset( $o['after'] ) ? ' w:after="' . (int) $o['after'] . '"' : '' ) . '/>';
		}
		if ( ! empty( $o['indent'] ) ) {
			$pr .= '<w:ind w:left="' . (int) $o['indent'] . '"/>';
		}
		if ( ! empty( $o['align'] ) ) {
			$pr .= '<w:jc w:val="' . $o['align'] . '"/>';
		}
		return '<w:p>' . ( $pr ? '<w:pPr>' . $pr . '</w:pPr>' : '' ) . $runs . '</w:p>';
	}

	/**
	 * A table.
	 *
	 * @param int[]   $widths Column widths.
	 * @param array[] $rows   Rows of cells; a cell is a string of paragraphs or array( 'c' => paragraphs, 'shade' => hex, 'span' => n ).
	 * @param array   $o      Options: header (first row repeats and is shaded), lines (row rules), box (outer border), pad (cell padding).
	 * @return string
	 */
	private static function table( $widths, $rows, $o = array() ) {
		$line    = self::LINE;
		$borders = '<w:tblBorders>';
		foreach ( array( 'top', 'left', 'bottom', 'right' ) as $side ) {
			$borders .= ! empty( $o['box'] ) ? '<w:' . $side . ' w:val="single" w:sz="6" w:space="0" w:color="' . $line . '"/>' : '<w:' . $side . ' w:val="nil"/>';
		}
		$borders .= '<w:insideH w:val="' . ( ! empty( $o['lines'] ) ? 'single" w:sz="4" w:space="0" w:color="' . $line : 'nil' ) . '"/>';
		$borders .= '<w:insideV w:val="nil"/></w:tblBorders>';
		$pad      = isset( $o['pad'] ) ? (int) $o['pad'] : 100;
		$xml      = '<w:tbl><w:tblPr><w:tblW w:w="' . array_sum( $widths ) . '" w:type="dxa"/><w:tblLayout w:type="fixed"/>' . $borders;
		$xml     .= '<w:tblCellMar><w:top w:w="' . $pad . '" w:type="dxa"/><w:left w:w="120" w:type="dxa"/><w:bottom w:w="' . $pad . '" w:type="dxa"/><w:right w:w="120" w:type="dxa"/></w:tblCellMar></w:tblPr><w:tblGrid>';
		foreach ( $widths as $w ) {
			$xml .= '<w:gridCol w:w="' . (int) $w . '"/>';
		}
		$xml .= '</w:tblGrid>';
		foreach ( $rows as $i => $row ) {
			$head = 0 === $i && ! empty( $o['header'] );
			$xml .= '<w:tr>' . ( $head ? '<w:trPr><w:tblHeader/><w:cantSplit/></w:trPr>' : '<w:trPr><w:cantSplit/></w:trPr>' );
			$col  = 0;
			foreach ( $row as $cell ) {
				$cell  = is_array( $cell ) ? $cell : array( 'c' => $cell );
				$span  = isset( $cell['span'] ) ? (int) $cell['span'] : 1;
				$width = array_sum( array_slice( $widths, $col, $span ) );
				$shade = $head ? self::SHADE : ( $cell['shade'] ?? '' );
				$xml  .= '<w:tc><w:tcPr><w:tcW w:w="' . $width . '" w:type="dxa"/>' . ( $span > 1 ? '<w:gridSpan w:val="' . $span . '"/>' : '' ) . ( $shade ? '<w:shd w:val="clear" w:color="auto" w:fill="' . $shade . '"/>' : '' ) . '<w:vAlign w:val="' . ( $head ? 'center' : 'top' ) . '"/></w:tcPr>';
				$xml  .= '' !== $cell['c'] ? $cell['c'] : '<w:p/>';
				$xml  .= '</w:tc>';
				$col  += $span;
			}
			$xml .= '</w:tr>';
		}
		return $xml . '</w:tbl>';
	}

	/**
	 * Table header label.
	 *
	 * @param string $text Label.
	 * @param string $align Alignment.
	 * @return string
	 */
	private static function th( $text, $align = 'left' ) {
		return self::p(
			self::r(
				$text,
				array(
					'b'     => true,
					'color' => self::MUTED,
					'size'  => 8.5,
				)
			),
			'Cell',
			array( 'align' => $align )
		);
	}

	/**
	 * Section heading.
	 *
	 * @param string $text Heading.
	 * @return string
	 */
	private static function h( $text ) {
		return self::p( self::r( $text ), 'Heading1' );
	}

	/**
	 * Title block shared by every template: title, meeting name, and a details table.
	 *
	 * @param string  $title   Document title.
	 * @param array   $d       Meeting data.
	 * @param array[] $details Label => run XML pairs.
	 * @return string
	 */
	private static function title_block( $title, $d, $details ) {
		$xml   = self::p( self::r( $title ), 'Title' );
		$xml  .= self::p(
			self::val( $d['title'], __( 'Meeting name', 'myboardroomvault' ) ) . ( '' !== $d['type'] && false === stripos( $d['title'], $d['type'] ) ? self::r(
				'   ' . $d['type'],
				array(
					'color' => self::MUTED,
					'size'  => 11,
				)
			) : '' ),
			'Subtitle'
		);
		$rows  = array();
		$keys  = array_keys( $details );
		$count = count( $keys );
		for ( $i = 0; $i < $count; $i += 2 ) {
			$row = array();
			foreach ( array( $i, $i + 1 ) as $k ) {
				if ( isset( $keys[ $k ] ) ) {
					$row[] = self::p(
						self::r(
							$keys[ $k ],
							array(
								'color' => self::MUTED,
								'size'  => 8.5,
							)
						),
						'Cell'
					) . self::p( $details[ $keys[ $k ] ], 'Cell', array( 'before' => 20 ) );
				} else {
					$row[] = '';
				}
			}
			$rows[] = $row;
		}
		$xml .= self::table(
			array( self::WIDTH / 2, self::WIDTH / 2 ),
			$rows,
			array(
				'box'   => false,
				'lines' => true,
				'pad'   => 90,
			)
		);
		return $xml;
	}

	/*
	---------------------------------------------------------------------
	 * The three documents.
	 * ------------------------------------------------------------------- */

	/**
	 * Agenda body.
	 *
	 * @param array $d Meeting data.
	 * @return string
	 */
	private static function agenda( $d ) {
		$bold = array(
			'b'     => true,
			'color' => self::INK,
		);
		$xml  = self::title_block(
			__( 'Agenda', 'myboardroomvault' ),
			$d,
			array(
				__( 'Date', 'myboardroomvault' )      => self::val( $d['date'], __( 'Date', 'myboardroomvault' ), $bold ),
				__( 'Time', 'myboardroomvault' )      => self::val( $d['time'], __( 'Start time', 'myboardroomvault' ), $bold ),
				__( 'Location', 'myboardroomvault' )  => self::val( $d['location'], __( 'Location or video link', 'myboardroomvault' ), $bold ),
				__( 'Presiding', 'myboardroomvault' ) => self::hint( __( 'Name, President', 'myboardroomvault' ) ),
			)
		);

		$xml  .= self::h( __( 'Order of business', 'myboardroomvault' ) );
		$items = array(
			array( __( 'Call to order', 'myboardroomvault' ), __( 'The presiding officer calls the meeting to order.', 'myboardroomvault' ), '' ),
			array( __( 'Roll call and quorum', 'myboardroomvault' ), __( 'The secretary records directors present and confirms a quorum.', 'myboardroomvault' ), '' ),
			array( __( 'Approval of the agenda', 'myboardroomvault' ), '', '' ),
			array( __( 'Approval of prior minutes', 'myboardroomvault' ), '', __( 'Date of previous meeting', 'myboardroomvault' ) ),
			array( __( 'Officer reports', 'myboardroomvault' ), __( 'President’s report. Treasurer’s report and financial statements.', 'myboardroomvault' ), '' ),
			array( __( 'Management report', 'myboardroomvault' ), '', '' ),
			array( __( 'Committee reports', 'myboardroomvault' ), '', __( 'Architectural review, landscaping, social', 'myboardroomvault' ) ),
			array( __( 'Unfinished business', 'myboardroomvault' ), '', __( 'Item carried over from a previous meeting', 'myboardroomvault' ) ),
			array( __( 'New business', 'myboardroomvault' ), '', __( 'Item for discussion or vote', 'myboardroomvault' ) ),
			array( __( 'Owner comments', 'myboardroomvault' ), __( 'Owners may address the board. Please keep remarks to three minutes.', 'myboardroomvault' ), '' ),
			array( __( 'Next meeting', 'myboardroomvault' ), '', __( 'Date, time and place', 'myboardroomvault' ) ),
			array( __( 'Adjournment', 'myboardroomvault' ), '', '' ),
		);
		$rows  = array(
			array(
				self::th( '#', 'center' ),
				self::th( __( 'Item', 'myboardroomvault' ) ),
				self::th( __( 'Led by', 'myboardroomvault' ) ),
				self::th( __( 'Time', 'myboardroomvault' ), 'right' ),
			),
		);
		foreach ( $items as $n => $item ) {
			$detail = self::p(
				self::r(
					$item[0],
					array(
						'b'     => true,
						'color' => self::INK,
					)
				),
				'Cell'
			);
			if ( '' !== $item[1] ) {
				$detail .= self::p(
					self::r(
						$item[1],
						array(
							'color' => self::MUTED,
							'size'  => 9.5,
						)
					),
					'Cell',
					array( 'before' => 10 )
				);
			}
			if ( '' !== $item[2] ) {
				$detail .= self::p( self::hint( $item[2] ), 'Cell', array( 'before' => 10 ) );
			}
			$rows[] = array(
				self::p(
					self::r(
						(string) ( $n + 1 ),
						array(
							'b'     => true,
							'color' => self::NAVY,
						)
					),
					'Cell',
					array( 'align' => 'center' )
				),
				$detail,
				self::p( self::hint( __( 'Name', 'myboardroomvault' ) ), 'Cell' ),
				self::p( 0 === $n && '' !== $d['time'] ? self::r( $d['time'], array( 'color' => self::INK ) ) : self::r( '' ), 'Cell', array( 'align' => 'right' ) ),
			);
		}
		$xml .= self::table(
			array( 600, 5820, 2100, 1200 ),
			$rows,
			array(
				'header' => true,
				'lines'  => true,
				'pad'    => 72,
			)
		);

		$xml .= self::p(
			self::r(
				__( 'The board may meet in executive session to discuss legal, personnel, contract or delinquency matters, as permitted by the governing documents and applicable law.', 'myboardroomvault' ),
				array(
					'color' => self::MUTED,
					'size'  => 9,
				)
			),
			'',
			array(
				'before' => 200,
				'after'  => 60,
			)
		);
		if ( '' !== $d['library'] ) {
			$xml .= self::p(
				self::r(
					/* translators: %s: web address. */
					sprintf( __( 'Meeting documents are available at %s', 'myboardroomvault' ), $d['library'] ),
					array(
						'color' => self::MUTED,
						'size'  => 9,
					)
				)
			);
		}
		return $xml;
	}

	/**
	 * Minutes body.
	 *
	 * @param array $d Meeting data.
	 * @return string
	 */
	private static function minutes( $d ) {
		$bold = array(
			'b'     => true,
			'color' => self::INK,
		);
		$xml  = self::title_block(
			__( 'Minutes', 'myboardroomvault' ),
			$d,
			array(
				__( 'Date', 'myboardroomvault' )            => self::val( $d['date'], __( 'Date', 'myboardroomvault' ), $bold ),
				__( 'Called to order', 'myboardroomvault' ) => self::hint( __( 'Time', 'myboardroomvault' ) ),
				__( 'Location', 'myboardroomvault' )        => self::val( $d['location'], __( 'Location or video link', 'myboardroomvault' ), $bold ),
				__( 'Presiding / recorded by', 'myboardroomvault' ) => self::hint( __( 'President', 'myboardroomvault' ) ) . self::r( '  /  ', array( 'color' => self::MUTED ) ) . self::hint( __( 'Secretary', 'myboardroomvault' ) ),
			)
		);

		$xml .= self::h( __( 'Attendance', 'myboardroomvault' ) );
		$xml .= self::table(
			array( 2400, self::WIDTH - 2400 ),
			array(
				array( self::p( self::r( __( 'Directors present', 'myboardroomvault' ), $bold ), 'Cell' ), self::p( self::hint( __( 'Names and offices', 'myboardroomvault' ) ), 'Cell' ) ),
				array( self::p( self::r( __( 'Directors absent', 'myboardroomvault' ), $bold ), 'Cell' ), self::p( self::hint( __( 'Names', 'myboardroomvault' ) ), 'Cell' ) ),
				array( self::p( self::r( __( 'Also present', 'myboardroomvault' ), $bold ), 'Cell' ), self::p( self::hint( __( 'Community manager, legal counsel, number of owners', 'myboardroomvault' ) ), 'Cell' ) ),
			),
			array(
				'lines' => true,
				'box'   => false,
			)
		);
		$box  = array(
			'font'  => 'Segoe UI Symbol',
			'color' => self::NAVY,
		);
		$xml .= self::p( self::r( __( 'A quorum of the board', 'myboardroomvault' ) . '   ' ) . self::r( '☐', $box ) . self::r( ' ' . __( 'was present', 'myboardroomvault' ) . '     ' ) . self::r( '☐', $box ) . self::r( ' ' . __( 'was not present', 'myboardroomvault' ) ), '', array( 'before' => 160 ) );

		$xml     .= self::h( __( 'Proceedings', 'myboardroomvault' ) );
		$sections = array(
			array( __( 'Call to order', 'myboardroomvault' ), __( 'The meeting was called to order at [time] by [name], presiding.', 'myboardroomvault' ) ),
			array( __( 'Approval of the agenda', 'myboardroomvault' ), __( 'The agenda was approved [as presented / as amended].', 'myboardroomvault' ) ),
			array( __( 'Approval of prior minutes', 'myboardroomvault' ), __( 'The minutes of the [date] meeting were approved [as presented / as corrected].', 'myboardroomvault' ) ),
			array( __( 'Officer and management reports', 'myboardroomvault' ), __( '[Summarize each report in one or two sentences. Note that financial statements were reviewed.]', 'myboardroomvault' ) ),
			array( __( 'Committee reports', 'myboardroomvault' ), __( '[Summary]', 'myboardroomvault' ) ),
			array( __( 'Unfinished business', 'myboardroomvault' ), __( '[Item, discussion summary and any action taken. Record motions in the table below.]', 'myboardroomvault' ) ),
			array( __( 'New business', 'myboardroomvault' ), __( '[Item, discussion summary and any action taken.]', 'myboardroomvault' ) ),
			array( __( 'Owner comments', 'myboardroomvault' ), __( '[Number of owners who spoke and the topics raised.]', 'myboardroomvault' ) ),
		);
		foreach ( $sections as $n => $section ) {
			$xml .= self::p(
				self::r(
					( $n + 1 ) . '.  ',
					array(
						'b'     => true,
						'color' => self::NAVY,
					)
				) . self::r(
					$section[0],
					array(
						'b'     => true,
						'color' => self::INK,
					)
				),
				'Item',
				array( 'keep' => true )
			);
			$xml .= self::p( self::bracketed( $section[1] ), 'ItemBody' );
		}

		$xml   .= self::h( __( 'Motions and votes', 'myboardroomvault' ) );
		$rows   = array(
			array(
				self::th( __( 'Motion', 'myboardroomvault' ) ),
				self::th( __( 'Moved', 'myboardroomvault' ) ),
				self::th( __( 'Seconded', 'myboardroomvault' ) ),
				self::th( __( 'For', 'myboardroomvault' ), 'center' ),
				self::th( __( 'Against', 'myboardroomvault' ), 'center' ),
				self::th( __( 'Abstain', 'myboardroomvault' ), 'center' ),
				self::th( __( 'Result', 'myboardroomvault' ) ),
			),
		);
		$rows[] = array(
			self::p( self::hint( __( 'To approve the 2027 operating budget as presented', 'myboardroomvault' ) ), 'Cell' ),
			self::p( self::hint( __( 'Name', 'myboardroomvault' ) ), 'Cell' ),
			self::p( self::hint( __( 'Name', 'myboardroomvault' ) ), 'Cell' ),
			self::p( '', 'Cell', array( 'align' => 'center' ) ),
			self::p( '', 'Cell', array( 'align' => 'center' ) ),
			self::p( '', 'Cell', array( 'align' => 'center' ) ),
			self::p( self::hint( __( 'Carried', 'myboardroomvault' ) ), 'Cell' ),
		);
		for ( $i = 0; $i < 3; $i++ ) {
			$rows[] = array_fill( 0, 7, self::p( '', 'Cell' ) );
		}
		$xml .= self::table(
			array( 3520, 1300, 1300, 700, 850, 850, 1200 ),
			$rows,
			array(
				'header' => true,
				'lines'  => true,
				'box'    => true,
				'pad'    => 120,
			)
		);

		$xml .= self::h( __( 'Action items', 'myboardroomvault' ) );
		$rows = array(
			array( self::th( __( 'Action', 'myboardroomvault' ) ), self::th( __( 'Responsible', 'myboardroomvault' ) ), self::th( __( 'Due', 'myboardroomvault' ) ) ),
			array( self::p( self::hint( __( 'Obtain three bids for pool resurfacing', 'myboardroomvault' ) ), 'Cell' ), self::p( self::hint( __( 'Name', 'myboardroomvault' ) ), 'Cell' ), self::p( self::hint( __( 'Date', 'myboardroomvault' ) ), 'Cell' ) ),
			array( self::p( '', 'Cell' ), self::p( '', 'Cell' ), self::p( '', 'Cell' ) ),
			array( self::p( '', 'Cell' ), self::p( '', 'Cell' ), self::p( '', 'Cell' ) ),
		);
		$xml .= self::table(
			array( 5720, 2400, 1600 ),
			$rows,
			array(
				'header' => true,
				'lines'  => true,
				'box'    => true,
				'pad'    => 120,
			)
		);

		$xml .= self::h( __( 'Adjournment', 'myboardroomvault' ) );
		$xml .= self::p( self::bracketed( __( 'There being no further business, the meeting was adjourned at [time]. The next meeting is scheduled for [date].', 'myboardroomvault' ) ) );

		// Signature block.
		$sig  = function ( $label ) {
			return self::p( '', 'Cell', array( 'before' => 600 ) ) . self::p(
				self::r(
					$label,
					array(
						'color' => self::MUTED,
						'size'  => 9,
					)
				),
				'Cell',
				array( 'border' => 'top' )
			);
		};
		$xml .= self::p(
			'',
			'',
			array(
				'before' => 240,
				'keep'   => true,
			)
		);
		$xml .= self::table(
			array( 4560, 600, 4560 ),
			array(
				array( $sig( __( 'Secretary’s signature and date', 'myboardroomvault' ) ), '', $sig( __( 'Approved by the board on (date)', 'myboardroomvault' ) ) ),
			),
			array( 'pad' => 0 )
		);
		return $xml;
	}

	/**
	 * Notice of meeting body.
	 *
	 * @param array $d Meeting data.
	 * @return string
	 */
	private static function notice( $d ) {
		$xml  = self::p(
			self::r( $d['today'], array( 'color' => self::MUTED ) ),
			'',
			array(
				'align' => 'right',
				'after' => 240,
			)
		);
		$xml .= self::p( self::r( __( 'Notice of Meeting', 'myboardroomvault' ) ), 'Title' );
		$xml .= self::p( self::val( $d['title'], __( 'Meeting name', 'myboardroomvault' ) ), 'Subtitle' );

		/* translators: %s: organization name. */
		$xml .= self::p( self::r( sprintf( __( 'To all members of %s:', 'myboardroomvault' ), $d['org'] ) ), '', array( 'before' => 120 ) );
		$kind = '' !== $d['type'] ? strtolower( $d['type'] ) : __( 'meeting', 'myboardroomvault' );
		/* translators: 1: kind of meeting, e.g. "board meeting", 2: organization name. */
		$xml .= self::p( self::r( sprintf( __( 'Notice is hereby given that a %1$s of %2$s will be held as follows.', 'myboardroomvault' ), $kind, $d['org'] ) ) );

		// Highlight panel with the essentials.
		$big   = array(
			'b'     => true,
			'color' => self::NAVY,
			'size'  => 13,
		);
		$label = function ( $text ) {
			return self::p(
				self::r(
					$text,
					array(
						'color' => self::MUTED,
						'size'  => 9,
					)
				),
				'Cell'
			);
		};
		$rows  = array(
			array(
				array(
					'c'     => $label( __( 'Date', 'myboardroomvault' ) ) . self::p( self::val( $d['date'], __( 'Date', 'myboardroomvault' ), $big ), 'Cell' ),
					'shade' => self::SHADE,
				),
				array(
					'c'     => $label( __( 'Time', 'myboardroomvault' ) ) . self::p( self::val( $d['time'], __( 'Start time', 'myboardroomvault' ), $big ), 'Cell' ),
					'shade' => self::SHADE,
				),
			),
			array(
				array(
					'c'     => $label( __( 'Location', 'myboardroomvault' ) ) . self::p( self::val( $d['location'], __( 'Location or video link', 'myboardroomvault' ), $big ), 'Cell' ),
					'shade' => self::SHADE,
					'span'  => 2,
				),
			),
		);
		$xml  .= self::p( '', '', array( 'after' => 60 ) );
		$xml  .= self::table( array( 5400, self::WIDTH - 5400 ), $rows, array( 'pad' => 160 ) );

		$xml .= self::h( __( 'Purpose of the meeting', 'myboardroomvault' ) );
		foreach ( array( __( 'Consider and vote on the proposed 2027 operating budget', 'myboardroomvault' ), __( 'Elect directors to the board', 'myboardroomvault' ), __( 'Any other business that may properly come before the meeting', 'myboardroomvault' ) ) as $i => $item ) {
			$xml .= self::p( 2 === $i ? self::r( $item ) : self::hint( $item ), 'Bullet', array( 'num' => 1 ) );
		}

		$xml   .= self::h( __( 'Attending', 'myboardroomvault' ) );
		$attend = __( 'All owners are welcome to attend.', 'myboardroomvault' ) . ' ';
		if ( '' !== $d['library'] ) {
			/* translators: %s: web address. */
			$attend .= sprintf( __( 'The agenda and supporting documents will be posted in the community document library at %s before the meeting.', 'myboardroomvault' ), $d['library'] );
		} else {
			$attend .= __( 'The agenda and supporting documents will be posted in the community document library before the meeting.', 'myboardroomvault' );
		}
		$xml .= self::p( self::r( $attend ) );
		$xml .= self::p( self::hint( __( 'If a vote will be held: Owners who cannot attend may vote by proxy. Proxy forms are available from the management office and must be received before the meeting begins.', 'myboardroomvault' ) ) );

		$xml .= self::p( self::r( __( 'By order of the Board of Directors', 'myboardroomvault' ) ), '', array( 'before' => 360 ) );
		$xml .= self::p(
			'',
			'',
			array(
				'before' => 480,
				'after'  => 0,
			)
		);
		$xml .= self::p( self::hint( __( 'Name', 'myboardroomvault' ) ) . self::r( ', ' . __( 'Secretary', 'myboardroomvault' ), array( 'color' => self::INK ) ), '', array( 'after' => 0 ) );
		$xml .= self::p( self::r( $d['org'], array( 'color' => self::MUTED ) ) );
		return $xml;
	}

	/*
	---------------------------------------------------------------------
	 * Shared pieces for forms and letters.
	 * ------------------------------------------------------------------- */

	/**
	 * Muted run options.
	 *
	 * @param float $size Size in points.
	 * @return array
	 */
	private static function muted( $size = 9 ) {
		return array(
			'color' => self::MUTED,
			'size'  => $size,
		);
	}

	/**
	 * A labelled form table: label column, then a writing space.
	 *
	 * @param array<int,array{0:string,1:string}> $rows Label and hint pairs.
	 * @param int                                 $label_width Label column width.
	 * @return string
	 */
	private static function fields( $rows, $label_width = 2600 ) {
		$out = array();
		foreach ( $rows as $row ) {
			$out[] = array(
				self::p(
					self::r(
						$row[0],
						array(
							'b'     => true,
							'color' => self::INK,
						)
					),
					'Cell'
				),
				self::p( '' !== $row[1] ? self::hint( $row[1] ) : '', 'Cell' ),
			);
		}
		return self::table(
			array( $label_width, self::WIDTH - $label_width ),
			$out,
			array(
				'lines' => true,
				'box'   => true,
				'pad'   => 130,
			)
		);
	}

	/**
	 * Checkbox options on one or more lines.
	 *
	 * @param string[] $options Options.
	 * @param int      $per_row Options per line.
	 * @return string
	 */
	private static function checks( $options, $per_row = 3 ) {
		$box  = array(
			'font'  => 'Segoe UI Symbol',
			'color' => self::NAVY,
		);
		$rows = array_chunk( $options, $per_row );
		$out  = array();
		foreach ( $rows as $row ) {
			$cells = array();
			foreach ( $row as $option ) {
				$cells[] = self::p( self::r( '☐ ', $box ) . self::r( $option ), 'Cell' );
			}
			while ( count( $cells ) < $per_row ) {
				$cells[] = '';
			}
			$out[] = $cells;
		}
		return self::table( array_fill( 0, $per_row, (int) floor( self::WIDTH / $per_row ) ), $out, array( 'pad' => 50 ) );
	}

	/**
	 * Signature lines side by side.
	 *
	 * @param string[] $labels Labels under each line.
	 * @return string
	 */
	private static function signatures( $labels ) {
		$cells  = array();
		$widths = array();
		$gap    = 500;
		$width  = (int) floor( ( self::WIDTH - $gap * ( count( $labels ) - 1 ) ) / count( $labels ) );
		foreach ( $labels as $i => $label ) {
			if ( $i > 0 ) {
				$cells[]  = '';
				$widths[] = $gap;
			}
			$cells[]  = self::p( '', 'Cell', array( 'before' => 560 ) ) . self::p( self::r( $label, self::muted() ), 'Cell', array( 'border' => 'top' ) );
			$widths[] = $width;
		}
		return self::p(
			'',
			'',
			array(
				'after' => 0,
				'keep'  => true,
			)
		) . self::table( $widths, array( $cells ), array( 'pad' => 0 ) );
	}

	/**
	 * Letter opening: date, recipient address block and subject line.
	 *
	 * @param array  $d       Data.
	 * @param string $subject Subject line runs.
	 * @return string
	 */
	private static function letter_open( $d, $subject ) {
		$xml  = self::p( self::r( $d['today'], array( 'color' => self::MUTED ) ), '', array( 'after' => 360 ) );
		$xml .= self::p( self::hint( __( 'Owner name', 'myboardroomvault' ) ), '', array( 'after' => 0 ) );
		$xml .= self::p( self::hint( __( 'Street address', 'myboardroomvault' ) ), '', array( 'after' => 0 ) );
		$xml .= self::p( self::hint( __( 'City, State ZIP', 'myboardroomvault' ) ), '', array( 'after' => 360 ) );
		$xml .= self::p( $subject, '', array( 'after' => 240 ) );
		return $xml;
	}

	/**
	 * Letter closing with signature space.
	 *
	 * @param array  $d       Data.
	 * @param string $closing Closing phrase.
	 * @return string
	 */
	private static function letter_close( $d, $closing ) {
		$xml  = self::p(
			self::r( $closing ),
			'',
			array(
				'before' => 240,
				'keep'   => true,
			)
		);
		$xml .= self::p(
			'',
			'',
			array(
				'before' => 480,
				'after'  => 0,
				'keep'   => true,
			)
		);
		$xml .= self::p( self::hint( __( 'Name, title', 'myboardroomvault' ) ), '', array( 'after' => 0 ) );
		$xml .= self::p( self::r( sprintf( /* translators: %s: organization name. */ __( 'On behalf of the Board of Directors, %s', 'myboardroomvault' ), $d['org'] ), array( 'color' => self::MUTED ) ) );
		return $xml;
	}

	/*
	---------------------------------------------------------------------
	 * Meeting extras.
	 * ------------------------------------------------------------------- */

	/**
	 * Annual meeting agenda body.
	 *
	 * @param array $d Data.
	 * @return string
	 */
	private static function annual_agenda( $d ) {
		$bold  = array(
			'b'     => true,
			'color' => self::INK,
		);
		$xml   = self::title_block(
			__( 'Annual Meeting Agenda', 'myboardroomvault' ),
			$d,
			array(
				__( 'Date', 'myboardroomvault' )      => self::val( $d['date'], __( 'Date', 'myboardroomvault' ), $bold ),
				__( 'Time', 'myboardroomvault' )      => self::val( $d['time'], __( 'Start time', 'myboardroomvault' ), $bold ),
				__( 'Location', 'myboardroomvault' )  => self::val( $d['location'], __( 'Location or video link', 'myboardroomvault' ), $bold ),
				__( 'Presiding', 'myboardroomvault' ) => self::hint( __( 'Name, President', 'myboardroomvault' ) ),
			)
		);
		$xml  .= self::h( __( 'Order of business', 'myboardroomvault' ) );
		$items = array(
			array( __( 'Registration and sign-in', 'myboardroomvault' ), __( 'Owners sign in and hand in proxies and ballots.', 'myboardroomvault' ) ),
			array( __( 'Call to order and welcome', 'myboardroomvault' ), '' ),
			array( __( 'Proof of notice', 'myboardroomvault' ), __( 'The secretary confirms notice was given as the bylaws require.', 'myboardroomvault' ) ),
			array( __( 'Quorum', 'myboardroomvault' ), __( 'Owners present in person and by proxy are counted.', 'myboardroomvault' ) ),
			array( __( 'Approval of last year’s annual meeting minutes', 'myboardroomvault' ), '' ),
			array( __( 'President’s report', 'myboardroomvault' ), __( 'The year in review and the year ahead.', 'myboardroomvault' ) ),
			array( __( 'Treasurer’s report', 'myboardroomvault' ), __( 'Financial results, reserves and the adopted budget.', 'myboardroomvault' ) ),
			array( __( 'Election of directors', 'myboardroomvault' ), __( 'Introduction of candidates, voting, counting by the inspectors of election, and results.', 'myboardroomvault' ) ),
			array( __( 'Owner forum', 'myboardroomvault' ), __( 'Questions and comments from owners.', 'myboardroomvault' ) ),
			array( __( 'Adjournment', 'myboardroomvault' ), '' ),
		);
		$rows  = array( array( self::th( '#', 'center' ), self::th( __( 'Item', 'myboardroomvault' ) ), self::th( __( 'Led by', 'myboardroomvault' ) ) ) );
		foreach ( $items as $n => $item ) {
			$detail = self::p( self::r( $item[0], $bold ), 'Cell' );
			if ( '' !== $item[1] ) {
				$detail .= self::p( self::r( $item[1], self::muted( 9.5 ) ), 'Cell', array( 'before' => 10 ) );
			}
			$rows[] = array(
				self::p(
					self::r(
						(string) ( $n + 1 ),
						array(
							'b'     => true,
							'color' => self::NAVY,
						)
					),
					'Cell',
					array( 'align' => 'center' )
				),
				$detail,
				self::p( self::hint( __( 'Name', 'myboardroomvault' ) ), 'Cell' ),
			);
		}
		$xml .= self::table(
			array( 600, 6720, 2400 ),
			$rows,
			array(
				'header' => true,
				'lines'  => true,
				'pad'    => 72,
			)
		);
		$xml .= self::p( self::r( __( 'Only owners in good standing may vote. Bring photo identification to registration.', 'myboardroomvault' ), self::muted() ), '', array( 'before' => 200 ) );
		return $xml;
	}

	/**
	 * Sign-in sheet body.
	 *
	 * @param array $d Data.
	 * @return string
	 */
	private static function signin( $d ) {
		$xml  = self::p( self::r( __( 'Sign-in Sheet', 'myboardroomvault' ) ), 'Title' );
		$xml .= self::p( self::val( $d['title'], __( 'Meeting name', 'myboardroomvault' ) ) . ( '' !== $d['date'] ? self::r( '   ' . $d['date'], self::muted( 11 ) ) : '' ), 'Subtitle' );
		$rows = array(
			array(
				self::th( '#', 'center' ),
				self::th( __( 'Owner name (please print)', 'myboardroomvault' ) ),
				self::th( __( 'Property address or unit', 'myboardroomvault' ) ),
				self::th( __( 'Signature', 'myboardroomvault' ) ),
				self::th( __( 'Proxy held for', 'myboardroomvault' ) ),
			),
		);
		for ( $i = 1; $i <= 18; $i++ ) {
			$rows[] = array(
				self::p( self::r( (string) $i, self::muted() ), 'Cell', array( 'align' => 'center' ) ),
				self::p( '', 'Cell' ),
				self::p( '', 'Cell' ),
				self::p( '', 'Cell' ),
				self::p( '', 'Cell' ),
			);
		}
		$xml .= self::table(
			array( 520, 2700, 2500, 2200, 1800 ),
			$rows,
			array(
				'header' => true,
				'lines'  => true,
				'box'    => true,
				'pad'    => 150,
			)
		);
		$xml .= self::p( self::r( __( 'Owners holding a proxy: write the name of the owner you represent and hand the proxy to the secretary.', 'myboardroomvault' ), self::muted() ), '', array( 'before' => 160 ) );
		return $xml;
	}

	/**
	 * Written consent body.
	 *
	 * @param array $d Data.
	 * @return string
	 */
	private static function consent( $d ) {
		$xml  = self::p( self::r( __( 'Written Consent of the Board of Directors', 'myboardroomvault' ) ), 'Title' );
		$xml .= self::p( self::r( __( 'Action taken without a meeting', 'myboardroomvault' ) ), 'Subtitle' );
		/* translators: %s: organization name. */
		$xml .= self::p( self::bracketed( sprintf( __( 'The undersigned, being [all] of the directors of %s, consent to and adopt the following resolution as if it had been adopted at a duly called meeting of the board, as permitted by the bylaws and applicable law.', 'myboardroomvault' ), $d['org'] ) ) );
		$xml .= self::h( __( 'Resolution', 'myboardroomvault' ) );
		$xml .= self::p(
			self::r(
				__( 'WHEREAS', 'myboardroomvault' ) . ', ',
				array(
					'b'     => true,
					'color' => self::NAVY,
				)
			) . self::hint(
				__(
					'the reason for the decision, for example: the pool heater has failed and the pool season begins in two weeks',
					'myboardroomvault'
				)
			) . self::r( ';' )
		);
		$xml .= self::p(
			self::r(
				__( 'NOW, THEREFORE, BE IT RESOLVED', 'myboardroomvault' ) . ', ',
				array(
					'b'     => true,
					'color' => self::NAVY,
				)
			) . self::r(
				__(
					'that ',
					'myboardroomvault'
				)
			) . self::hint(
				__(
					'the decision, for example: the association approves the replacement of the pool heater by ABC Pools for an amount not to exceed $8,400, paid from the reserve fund',
					'myboardroomvault'
				)
			) . self::r( '.' )
		);
		$xml .= self::p( self::bracketed( __( 'This consent takes effect on [date / the date the last director signs]. It may be signed in counterparts and by electronic signature, and will be filed with the minutes of the board.', 'myboardroomvault' ) ), '', array( 'before' => 200 ) );
		$xml .= self::h( __( 'Directors', 'myboardroomvault' ) );
		$rows = array( array( self::th( __( 'Director', 'myboardroomvault' ) ), self::th( __( 'Signature', 'myboardroomvault' ) ), self::th( __( 'Date', 'myboardroomvault' ) ) ) );
		for ( $i = 0; $i < 5; $i++ ) {
			$rows[] = array( self::p( self::hint( __( 'Name, office', 'myboardroomvault' ) ), 'Cell' ), self::p( '', 'Cell' ), self::p( '', 'Cell' ) );
		}
		$xml .= self::table(
			array( 3400, 4120, 2200 ),
			$rows,
			array(
				'header' => true,
				'lines'  => true,
				'box'    => true,
				'pad'    => 220,
			)
		);
		$xml .= self::p( self::r( __( 'Many associations require every director to sign a written consent. Check your bylaws and state law before acting this way.', 'myboardroomvault' ), self::muted() ), '', array( 'before' => 200 ) );
		return $xml;
	}

	/*
	---------------------------------------------------------------------
	 * Owner forms.
	 * ------------------------------------------------------------------- */

	/**
	 * Architectural change request body.
	 *
	 * @param array $d Data.
	 * @return string
	 */
	private static function arch_request( $d ) {
		$xml  = self::p( self::r( __( 'Architectural Change Request', 'myboardroomvault' ) ), 'Title' );
		$xml .= self::p( self::r( __( 'Please complete this form and wait for written approval before starting any exterior change.', 'myboardroomvault' ) ), 'Subtitle' );
		$xml .= self::h( __( 'Owner', 'myboardroomvault' ) );
		$xml .= self::fields(
			array(
				array( __( 'Owner name', 'myboardroomvault' ), '' ),
				array( __( 'Property address', 'myboardroomvault' ), '' ),
				array( __( 'Phone', 'myboardroomvault' ), '' ),
				array( __( 'Email', 'myboardroomvault' ), '' ),
			)
		);
		$xml .= self::h( __( 'Type of project', 'myboardroomvault' ) );
		$xml .= self::checks( array( __( 'Fence or wall', 'myboardroomvault' ), __( 'Exterior paint', 'myboardroomvault' ), __( 'Roof', 'myboardroomvault' ), __( 'Windows or doors', 'myboardroomvault' ), __( 'Deck or patio', 'myboardroomvault' ), __( 'Landscaping', 'myboardroomvault' ), __( 'Addition or structure', 'myboardroomvault' ), __( 'Solar panels', 'myboardroomvault' ), __( 'Other', 'myboardroomvault' ) ) );
		$xml .= self::h( __( 'Project details', 'myboardroomvault' ) );
		$xml .= self::fields(
			array(
				array( __( 'Description', 'myboardroomvault' ), __( 'What you plan to do, and where on the property', 'myboardroomvault' ) ),
				array( __( 'Materials and colors', 'myboardroomvault' ), __( 'Include manufacturer and color names', 'myboardroomvault' ) ),
				array( __( 'Contractor', 'myboardroomvault' ), __( 'Company name and phone, or “owner”', 'myboardroomvault' ) ),
				array( __( 'Planned start and finish', 'myboardroomvault' ), '' ),
			)
		);
		$xml .= self::p(
			self::r(
				__( 'Please attach:', 'myboardroomvault' ),
				array(
					'b'     => true,
					'color' => self::INK,
				)
			),
			'',
			array(
				'before' => 200,
				'after'  => 60,
			)
		);
		$xml .= self::checks( array( __( 'Site plan or drawing', 'myboardroomvault' ), __( 'Photos of the area', 'myboardroomvault' ), __( 'Color samples or brochure', 'myboardroomvault' ) ) );
		$xml .= self::p( self::r( __( 'I understand that work may not begin until I receive written approval, that approval does not replace any required permits, and that I am responsible for any damage to common areas.', 'myboardroomvault' ) ), '', array( 'before' => 240 ) );
		$xml .= self::signatures( array( __( 'Owner signature', 'myboardroomvault' ), __( 'Date', 'myboardroomvault' ) ) );
		$xml .= self::h( __( 'For committee use', 'myboardroomvault' ) );
		$xml .= self::checks( array( __( 'Approved', 'myboardroomvault' ), __( 'Approved with conditions', 'myboardroomvault' ), __( 'Denied', 'myboardroomvault' ) ) );
		$xml .= self::fields(
			array(
				array( __( 'Conditions or reasons', 'myboardroomvault' ), '' ),
				array( __( 'Date received', 'myboardroomvault' ), '' ),
				array( __( 'Decision date', 'myboardroomvault' ), '' ),
			)
		);
		$xml .= self::signatures( array( __( 'Committee chair signature', 'myboardroomvault' ), __( 'Date', 'myboardroomvault' ) ) );
		return $xml;
	}

	/**
	 * Proxy form body.
	 *
	 * @param array $d Data.
	 * @return string
	 */
	private static function proxy( $d ) {
		$xml  = self::p( self::r( __( 'Proxy', 'myboardroomvault' ) ), 'Title' );
		$xml .= self::p( self::val( $d['title'], __( 'Meeting name', 'myboardroomvault' ) ) . ( '' !== $d['date'] ? self::r( '   ' . $d['date'], self::muted( 11 ) ) : '' ), 'Subtitle' );
		/* translators: %s: organization name. */
		$xml   .= self::p( self::r( sprintf( __( 'I am the owner of the property below, a member of %s, and I appoint the person checked below as my proxy to attend the meeting, count toward quorum, and vote on my behalf, including at any adjournment of the meeting.', 'myboardroomvault' ), $d['org'] ) ) );
		$xml   .= self::fields(
			array(
				array( __( 'Owner name', 'myboardroomvault' ), '' ),
				array( __( 'Property address', 'myboardroomvault' ), '' ),
			)
		);
		$xml   .= self::h( __( 'My proxy is', 'myboardroomvault' ) );
		$xml   .= self::checks( array( __( 'The secretary of the association', 'myboardroomvault' ), __( 'This person:', 'myboardroomvault' ) . ' ______________________' ), 2 );
		$xml   .= self::h( __( 'How my proxy should vote', 'myboardroomvault' ) );
		$xml   .= self::checks( array( __( 'General: my proxy may vote as they see fit', 'myboardroomvault' ), __( 'Directed: my proxy must vote as I mark below', 'myboardroomvault' ) ), 2 );
		$rows   = array( array( self::th( __( 'Question or candidate', 'myboardroomvault' ) ), self::th( __( 'For', 'myboardroomvault' ), 'center' ), self::th( __( 'Against', 'myboardroomvault' ), 'center' ), self::th( __( 'Abstain', 'myboardroomvault' ), 'center' ) ) );
		$rows[] = array( self::p( self::hint( __( 'Approve the 2027 budget', 'myboardroomvault' ) ), 'Cell' ), self::p( '', 'Cell' ), self::p( '', 'Cell' ), self::p( '', 'Cell' ) );
		for ( $i = 0; $i < 3; $i++ ) {
			$rows[] = array( self::p( '', 'Cell' ), self::p( '', 'Cell' ), self::p( '', 'Cell' ), self::p( '', 'Cell' ) );
		}
		$xml .= self::table(
			array( 6120, 1200, 1200, 1200 ),
			$rows,
			array(
				'header' => true,
				'lines'  => true,
				'box'    => true,
				'pad'    => 120,
			)
		);
		$xml .= self::signatures( array( __( 'Owner signature', 'myboardroomvault' ), __( 'Date', 'myboardroomvault' ) ) );
		$xml .= self::p( self::bracketed( __( 'Please return this proxy to [the management office / the secretary] before the meeting begins. You may revoke it in writing at any time before the vote, or by attending the meeting in person. A proxy is valid only for the meeting named above.', 'myboardroomvault' ) ), '', array( 'before' => 240 ) );
		return $xml;
	}

	/**
	 * Records request body.
	 *
	 * @param array $d Data.
	 * @return string
	 */
	private static function records_request( $d ) {
		$xml = self::p( self::r( __( 'Records Request', 'myboardroomvault' ) ), 'Title' );
		/* translators: %s: organization name. */
		$xml .= self::p( self::r( sprintf( __( 'Request to inspect or copy the records of %s', 'myboardroomvault' ), $d['org'] ) ), 'Subtitle' );
		$xml .= self::fields(
			array(
				array( __( 'Owner name', 'myboardroomvault' ), '' ),
				array( __( 'Property address', 'myboardroomvault' ), '' ),
				array( __( 'Phone and email', 'myboardroomvault' ), '' ),
			)
		);
		$xml .= self::h( __( 'Records requested', 'myboardroomvault' ) );
		$xml .= self::checks( array( __( 'Governing documents', 'myboardroomvault' ), __( 'Rules and policies', 'myboardroomvault' ), __( 'Board meeting minutes', 'myboardroomvault' ), __( 'Annual budget', 'myboardroomvault' ), __( 'Financial statements', 'myboardroomvault' ), __( 'Reserve study', 'myboardroomvault' ), __( 'Contracts', 'myboardroomvault' ), __( 'Insurance policies', 'myboardroomvault' ), __( 'Other (describe below)', 'myboardroomvault' ) ) );
		$xml .= self::fields(
			array(
				array( __( 'Details and dates', 'myboardroomvault' ), __( 'For example: minutes from January to June 2026', 'myboardroomvault' ) ),
			)
		);
		$xml .= self::h( __( 'How you would like them', 'myboardroomvault' ) );
		$xml .= self::checks( array( __( 'Inspect in person', 'myboardroomvault' ), __( 'Paper copies', 'myboardroomvault' ), __( 'Email', 'myboardroomvault' ) ) );
		$xml .= self::p( self::bracketed( __( 'Many records are already in the community document library. The association will respond within [number] business days. Copies may carry a fee of [amount] per page, as allowed by law. Some records, such as personnel, legal and other owners’ private information, may be withheld.', 'myboardroomvault' ) ), '', array( 'before' => 200 ) );
		$xml .= self::signatures( array( __( 'Owner signature', 'myboardroomvault' ), __( 'Date', 'myboardroomvault' ) ) );
		$xml .= self::h( __( 'For office use', 'myboardroomvault' ) );
		$xml .= self::fields(
			array(
				array( __( 'Date received', 'myboardroomvault' ), '' ),
				array( __( 'Date fulfilled', 'myboardroomvault' ), '' ),
				array( __( 'Fee collected', 'myboardroomvault' ), '' ),
			)
		);
		return $xml;
	}

	/*
	---------------------------------------------------------------------
	 * Letters.
	 * ------------------------------------------------------------------- */

	/**
	 * Courtesy notice body.
	 *
	 * @param array $d Data.
	 * @return string
	 */
	private static function courtesy( $d ) {
		$xml  = self::letter_open(
			$d,
			self::r(
				__( 'Courtesy notice:', 'myboardroomvault' ) . ' ',
				array(
					'b'     => true,
					'color' => self::NAVY,
				)
			) . self::hint(
				__(
					'Property address',
					'myboardroomvault'
				)
			)
		);
		$xml .= self::p( self::r( __( 'Dear ', 'myboardroomvault' ) ) . self::hint( __( 'Owner name', 'myboardroomvault' ) ) . self::r( ',' ) );
		$xml .= self::p( self::r( __( 'During a recent review of the community, we noticed something at your property that needs attention:', 'myboardroomvault' ) ) );
		$xml .= self::table(
			array( self::WIDTH ),
			array(
				array(
					array(
						'c'     => self::p( self::hint( __( 'What was observed, for example: trash containers visible from the street on non-collection days', 'myboardroomvault' ) ), 'Cell' ) . self::p(
							self::r(
								__( 'Rule:', 'myboardroomvault' ) . ' ',
								array(
									'b'     => true,
									'color' => self::INK,
								)
							) . self::hint(
								__(
									'Rule or section, for example: Rules and Regulations, Section 4.2',
									'myboardroomvault'
								)
							),
							'Cell',
							array( 'before' => 80 )
						),
						'shade' => self::SHADE,
					),
				),
			),
			array( 'pad' => 180 )
		);
		$xml .= self::p( self::r( __( 'We know these things are often an oversight, and this letter is simply a friendly reminder. Please take care of it by ', 'myboardroomvault' ) ) . self::hint( __( 'date', 'myboardroomvault' ) ) . self::r( '.' ), '', array( 'before' => 240 ) );
		$xml .= self::p( self::r( __( 'If you have already corrected it, thank you, and please disregard this letter. If you have questions, need more time, or believe this notice was sent in error, please contact ', 'myboardroomvault' ) ) . self::hint( __( 'name, phone or email', 'myboardroomvault' ) ) . self::r( '.' ) );
		$xml .= self::p( self::r( __( 'Thank you for helping keep our community a great place to live.', 'myboardroomvault' ) ) );
		$xml .= self::letter_close( $d, __( 'Sincerely,', 'myboardroomvault' ) );
		return $xml;
	}

	/**
	 * Welcome letter body.
	 *
	 * @param array $d Data.
	 * @return string
	 */
	private static function welcome( $d ) {
		$xml = self::letter_open(
			$d,
			self::r(
				/* translators: %s: organization name. */
				sprintf( __( 'Welcome to %s', 'myboardroomvault' ), $d['org'] ),
				array(
					'b'     => true,
					'color' => self::NAVY,
				)
			)
		);
		$xml    .= self::p( self::r( __( 'Dear ', 'myboardroomvault' ) ) . self::hint( __( 'Owner name', 'myboardroomvault' ) ) . self::r( ',' ) );
		$xml    .= self::p( self::r( __( 'On behalf of the Board of Directors, welcome to the neighborhood. We are glad you are here, and we want to make it easy to get settled. Here is what new owners usually ask about first.', 'myboardroomvault' ) ) );
		$xml    .= self::fields(
			array(
				array( __( 'Assessments', 'myboardroomvault' ), __( 'Amount, how often, and when it is due', 'myboardroomvault' ) ),
				array( __( 'How to pay', 'myboardroomvault' ), __( 'Online portal, mail or automatic payment', 'myboardroomvault' ) ),
				array( __( 'Management contact', 'myboardroomvault' ), __( 'Company, name, phone and email', 'myboardroomvault' ) ),
				array( __( 'Trash and recycling', 'myboardroomvault' ), __( 'Collection days', 'myboardroomvault' ) ),
				array( __( 'Amenities', 'myboardroomvault' ), __( 'Pool and clubhouse hours, how to get access', 'myboardroomvault' ) ),
				array( __( 'Board meetings', 'myboardroomvault' ), __( 'When and where; owners are welcome', 'myboardroomvault' ) ),
			)
		);
		$library = '' !== $d['library'] ? sprintf( /* translators: %s: web address. */ __( 'Our governing documents, rules, forms, newsletters and meeting minutes are in the community document library at %s.', 'myboardroomvault' ), $d['library'] ) : __( 'Our governing documents, rules, forms, newsletters and meeting minutes are in the community document library on our website.', 'myboardroomvault' );
		$xml    .= self::p( self::r( $library . ' ' . __( 'Before making any exterior changes, please submit an architectural change request.', 'myboardroomvault' ) ), '', array( 'before' => 240 ) );
		$xml    .= self::p( self::r( __( 'We hope you will join us at a meeting or community event soon. Please reach out with any questions.', 'myboardroomvault' ) ) );
		$xml    .= self::letter_close( $d, __( 'Warm regards,', 'myboardroomvault' ) );
		return $xml;
	}

	/**
	 * Annual assessment letter body.
	 *
	 * @param array $d Data.
	 * @return string
	 */
	private static function assessment( $d ) {
		$xml  = self::letter_open(
			$d,
			self::r(
				__( 'Annual assessment notice for ', 'myboardroomvault' ),
				array(
					'b'     => true,
					'color' => self::NAVY,
				)
			) . self::hint(
				__(
					'year',
					'myboardroomvault'
				)
			)
		);
		$xml .= self::p( self::r( __( 'Dear ', 'myboardroomvault' ) ) . self::hint( __( 'Owner name', 'myboardroomvault' ) ) . self::r( ',' ) );
		$xml .= self::p( self::r( __( 'The Board of Directors has adopted the budget for the coming year. Your assessment pays for the care of the common areas, insurance, utilities, management and savings for future repairs.', 'myboardroomvault' ) ) );
		$big  = array(
			'b'     => true,
			'color' => self::NAVY,
			'size'  => 13,
		);
		$xml .= self::table(
			array( 4860, 4860 ),
			array(
				array(
					array(
						'c'     => self::p( self::r( __( 'Your assessment', 'myboardroomvault' ), self::muted() ), 'Cell' ) . self::p( self::r( '', $big ) . self::hint( __( '$000 per quarter', 'myboardroomvault' ) ), 'Cell' ),
						'shade' => self::SHADE,
					),
					array(
						'c'     => self::p( self::r( __( 'First payment due', 'myboardroomvault' ), self::muted() ), 'Cell' ) . self::p( self::hint( __( 'January 1', 'myboardroomvault' ) ), 'Cell' ),
						'shade' => self::SHADE,
					),
				),
			),
			array( 'pad' => 180 )
		);
		$xml .= self::h( __( 'What changed', 'myboardroomvault' ) );
		$xml .= self::p( self::hint( __( 'One or two sentences on the main reasons for any increase, for example higher insurance premiums and a larger reserve contribution recommended by the reserve study.', 'myboardroomvault' ) ) );
		$xml .= self::h( __( 'How to pay', 'myboardroomvault' ) );
		foreach ( array( __( 'Online through the owner portal', 'myboardroomvault' ), __( 'By check payable to the association, mailed to the address on your statement', 'myboardroomvault' ), __( 'Automatic payment from your bank account', 'myboardroomvault' ) ) as $item ) {
			$xml .= self::p( self::r( $item ), 'Bullet', array( 'num' => 1 ) );
		}
		$xml   .= self::p( self::bracketed( __( 'Payments received after [date] are subject to a late fee of [amount], as set by the association’s collection policy. If you are having difficulty paying, please contact us before the due date to discuss a payment plan.', 'myboardroomvault' ) ), '', array( 'before' => 200 ) );
		$budget = '' !== $d['library'] ? sprintf( /* translators: %s: web address. */ __( 'The full budget is in the community document library at %s.', 'myboardroomvault' ), $d['library'] ) : __( 'The full budget is in the community document library on our website.', 'myboardroomvault' );
		$xml   .= self::p( self::r( $budget ) );
		$xml   .= self::letter_close( $d, __( 'Sincerely,', 'myboardroomvault' ) );
		return $xml;
	}

	/**
	 * Text where [bracketed] parts become placeholders.
	 *
	 * @param string $text Text.
	 * @return string Runs.
	 */
	private static function bracketed( $text ) {
		$out   = '';
		$parts = preg_split( '/(\[[^\]]*\])/u', $text, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY );
		foreach ( (array) $parts as $part ) {
			$out .= '[' === $part[0] ? self::r( $part, array( 'color' => self::HINT ) ) : self::r( $part );
		}
		return $out;
	}

	/*
	---------------------------------------------------------------------
	 * Package.
	 * ------------------------------------------------------------------- */

	/**
	 * Build the .docx file.
	 *
	 * @param string $kind agenda|minutes|notice.
	 * @param array  $d    Meeting data.
	 * @return string Binary.
	 */
	public static function build( $kind, $d ) {
		$all    = self::registry();
		$method = $all[ $kind ]['build'];
		$body   = self::$method( $d );
		$right  = 'minutes' === $kind ? __( 'Draft, subject to board approval', 'myboardroomvault' ) : $all[ $kind ]['name'];
		$foot   = '' !== $d['title'] ? $d['title'] . ( '' !== $d['date'] ? ', ' . $d['date'] : '' ) : $all[ $kind ]['name'];
		$ns     = 'xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"';

		$document = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:document ' . $ns . '><w:body>' . $body
			. '<w:sectPr><w:headerReference w:type="default" r:id="rIdHeader"/><w:footerReference w:type="default" r:id="rIdFooter"/>'
			. '<w:pgSz w:w="12240" w:h="15840"/><w:pgMar w:top="1300" w:right="1260" w:bottom="1200" w:left="1260" w:header="560" w:footer="560" w:gutter="0"/></w:sectPr></w:body></w:document>';

		$header = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:hdr ' . $ns . '>'
			. self::p(
				self::r(
					$d['org'],
					array(
						'b'       => true,
						'caps'    => true,
						'color'   => self::NAVY,
						'size'    => 10,
						'spacing' => 10,
						'font'    => 'Georgia',
					)
				) . '<w:r><w:tab/></w:r>' . self::r(
					$right,
					array(
						'color' => self::MUTED,
						'size'  => 8.5,
					)
				),
				'',
				array(
					'tab'    => self::WIDTH,
					'border' => 'bottom',
					'after'  => 0,
				)
			)
			. '</w:hdr>';

		/* translators: 1: page number, 2: page count. Placeholders are replaced by Word fields. */
		$page  = explode( '%', str_replace( array( '%1$s', '%2$s' ), array( '%P%', '%N%' ), __( 'Page %1$s of %2$s', 'myboardroomvault' ) ) );
		$small = array(
			'color' => self::MUTED,
			'size'  => 8.5,
		);
		$runs  = '';
		foreach ( $page as $piece ) {
			if ( 'P' === $piece || 'N' === $piece ) {
				$runs .= '<w:fldSimple w:instr="' . ( 'P' === $piece ? 'PAGE' : 'NUMPAGES' ) . '">' . self::r( '1', $small ) . '</w:fldSimple>';
			} elseif ( '' !== $piece ) {
				$runs .= self::r( $piece, $small );
			}
		}
		$footer = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:ftr ' . $ns . '>'
			. self::p(
				self::r( $foot, $small ) . '<w:r><w:tab/></w:r>' . $runs,
				'',
				array(
					'tab'    => self::WIDTH,
					'border' => 'top',
					'after'  => 0,
				)
			)
			. '</w:ftr>';

		$files = array(
			'[Content_Types].xml'          => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/><Override PartName="/word/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.styles+xml"/><Override PartName="/word/numbering.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.numbering+xml"/><Override PartName="/word/settings.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.settings+xml"/><Override PartName="/word/header1.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.header+xml"/><Override PartName="/word/footer1.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.footer+xml"/><Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/><Override PartName="/docProps/app.xml" ContentType="application/vnd.openxmlformats-officedocument.extended-properties+xml"/></Types>',
			'_rels/.rels'                  => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/><Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/extended-properties" Target="docProps/app.xml"/></Relationships>',
			'word/_rels/document.xml.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rIdStyles" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/><Relationship Id="rIdNumbering" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/numbering" Target="numbering.xml"/><Relationship Id="rIdSettings" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/settings" Target="settings.xml"/><Relationship Id="rIdHeader" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/header" Target="header1.xml"/><Relationship Id="rIdFooter" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/footer" Target="footer1.xml"/></Relationships>',
			'word/document.xml'            => $document,
			'word/styles.xml'              => self::styles(),
			'word/numbering.xml'           => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:numbering xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:abstractNum w:abstractNumId="0"><w:multiLevelType w:val="singleLevel"/><w:lvl w:ilvl="0"><w:start w:val="1"/><w:numFmt w:val="bullet"/><w:lvlText w:val="•"/><w:lvlJc w:val="left"/><w:pPr><w:ind w:left="400" w:hanging="260"/></w:pPr><w:rPr><w:color w:val="' . self::NAVY . '"/></w:rPr></w:lvl></w:abstractNum><w:num w:numId="1"><w:abstractNumId w:val="0"/></w:num></w:numbering>',
			'word/settings.xml'            => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:settings xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:defaultTabStop w:val="720"/><w:characterSpacingControl w:val="doNotCompress"/><w:compat><w:compatSetting w:name="compatibilityMode" w:uri="http://schemas.microsoft.com/office/word" w:val="15"/></w:compat></w:settings>',
			'word/header1.xml'             => $header,
			'word/footer1.xml'             => $footer,
			'docProps/core.xml'            => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:dcterms="http://purl.org/dc/terms/" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"><dc:title>' . self::x( trim( $d['title'] . ' ' . $all[ $kind ]['name'] ) ) . '</dc:title><dc:creator>' . self::x( $d['org'] ) . '</dc:creator><dcterms:created xsi:type="dcterms:W3CDTF">' . gmdate( 'Y-m-d\TH:i:s\Z' ) . '</dcterms:created></cp:coreProperties>',
			'docProps/app.xml'             => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Properties xmlns="http://schemas.openxmlformats.org/officeDocument/2006/extended-properties"><Application>MyBoardroomVault</Application></Properties>',
		);
		return self::zip( $files );
	}

	/**
	 * Paragraph and character styles.
	 *
	 * @return string
	 */
	private static function styles() {
		$serif = '<w:rFonts w:ascii="Georgia" w:hAnsi="Georgia" w:cs="Georgia"/>';
		return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:styles xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">'
			. '<w:docDefaults><w:rPrDefault><w:rPr><w:rFonts w:ascii="Calibri" w:hAnsi="Calibri" w:eastAsia="Calibri" w:cs="Calibri"/><w:color w:val="' . self::INK . '"/><w:sz w:val="21"/><w:szCs w:val="21"/><w:lang w:val="en-US"/></w:rPr></w:rPrDefault>'
			. '<w:pPrDefault><w:pPr><w:spacing w:after="120" w:line="276" w:lineRule="auto"/></w:pPr></w:pPrDefault></w:docDefaults>'
			. '<w:style w:type="paragraph" w:default="1" w:styleId="Normal"><w:name w:val="Normal"/><w:qFormat/></w:style>'
			. '<w:style w:type="paragraph" w:styleId="Title"><w:name w:val="Title"/><w:basedOn w:val="Normal"/><w:next w:val="Subtitle"/><w:qFormat/><w:pPr><w:spacing w:before="120" w:after="40" w:line="240" w:lineRule="auto"/></w:pPr><w:rPr>' . $serif . '<w:color w:val="' . self::NAVY . '"/><w:sz w:val="60"/><w:szCs w:val="60"/></w:rPr></w:style>'
			. '<w:style w:type="paragraph" w:styleId="Subtitle"><w:name w:val="Subtitle"/><w:basedOn w:val="Normal"/><w:qFormat/><w:pPr><w:spacing w:after="280"/></w:pPr><w:rPr><w:color w:val="' . self::INK . '"/><w:sz w:val="28"/><w:szCs w:val="28"/></w:rPr></w:style>'
			. '<w:style w:type="paragraph" w:styleId="Heading1"><w:name w:val="heading 1"/><w:basedOn w:val="Normal"/><w:next w:val="Normal"/><w:qFormat/><w:pPr><w:keepNext/><w:keepLines/><w:spacing w:before="400" w:after="140"/><w:outlineLvl w:val="0"/></w:pPr><w:rPr>' . $serif . '<w:color w:val="' . self::NAVY . '"/><w:sz w:val="28"/><w:szCs w:val="28"/></w:rPr></w:style>'
			. '<w:style w:type="paragraph" w:styleId="Cell"><w:name w:val="Table Text"/><w:basedOn w:val="Normal"/><w:qFormat/><w:pPr><w:spacing w:after="0" w:line="252" w:lineRule="auto"/></w:pPr></w:style>'
			. '<w:style w:type="paragraph" w:styleId="Item"><w:name w:val="Minutes Item"/><w:basedOn w:val="Normal"/><w:pPr><w:keepNext/><w:spacing w:before="200" w:after="40"/></w:pPr></w:style>'
			. '<w:style w:type="paragraph" w:styleId="ItemBody"><w:name w:val="Minutes Item Text"/><w:basedOn w:val="Normal"/><w:pPr><w:ind w:left="340"/></w:pPr></w:style>'
			. '<w:style w:type="paragraph" w:styleId="Bullet"><w:name w:val="List Bullet"/><w:basedOn w:val="Normal"/><w:pPr><w:spacing w:after="80"/></w:pPr></w:style>'
			. '</w:styles>';
	}

	/**
	 * Minimal ZIP writer (stored entries), so no PHP extension is required.
	 *
	 * @param array<string,string> $files Path => contents.
	 * @return string
	 */
	private static function zip( $files ) {
		$data    = '';
		$central = '';
		$offset  = 0;
		$time    = getdate();
		$dostime = ( $time['hours'] << 11 ) | ( $time['minutes'] << 5 ) | intdiv( $time['seconds'], 2 );
		$dosdate = ( ( $time['year'] - 1980 ) << 9 ) | ( $time['mon'] << 5 ) | $time['mday'];
		foreach ( $files as $name => $content ) {
			$crc      = crc32( $content );
			$len      = strlen( $content );
			$local    = pack( 'VvvvvvVVVvv', 0x04034b50, 20, 0x0800, 0, $dostime, $dosdate, $crc, $len, $len, strlen( $name ), 0 ) . $name . $content;
			$central .= pack( 'VvvvvvvVVVvvvvvVV', 0x02014b50, 20, 20, 0x0800, 0, $dostime, $dosdate, $crc, $len, $len, strlen( $name ), 0, 0, 0, 0, 0, $offset ) . $name;
			$data    .= $local;
			$offset  += strlen( $local );
		}
		return $data . $central . pack( 'VvvvvVVv', 0x06054b50, 0, 0, count( $files ), count( $files ), strlen( $central ), $offset, 0 );
	}
}
