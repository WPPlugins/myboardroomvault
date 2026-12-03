<?php
/**
 * Edit screens for documents, meetings and categories.
 *
 * @package MyBoardroomVault
 */

defined( 'ABSPATH' ) || exit;

/**
 * Meta boxes and term fields.
 */
class MYDL_Metaboxes {

	/**
	 * Hook in.
	 */
	public static function init() {
		add_action( 'add_meta_boxes', array( __CLASS__, 'add' ) );
		add_action( 'post_edit_form_tag', array( __CLASS__, 'form_tag' ) );
		add_action( 'save_post_' . MYDL_Post_Types::DOCUMENT, array( __CLASS__, 'save_document' ), 10, 2 );
		add_action( 'save_post_' . MYDL_Post_Types::MEETING, array( __CLASS__, 'save_meeting' ), 10, 2 );
		add_action( MYDL_Post_Types::CATEGORY . '_add_form_fields', array( __CLASS__, 'term_add_fields' ) );
		add_action( MYDL_Post_Types::CATEGORY . '_edit_form_fields', array( __CLASS__, 'term_edit_fields' ) );
		add_action( 'created_' . MYDL_Post_Types::CATEGORY, array( __CLASS__, 'save_term' ) );
		add_action( 'edited_' . MYDL_Post_Types::CATEGORY, array( __CLASS__, 'save_term' ) );
		add_filter( 'enter_title_here', array( __CLASS__, 'title_placeholder' ), 10, 2 );
	}

	/**
	 * Title placeholders.
	 *
	 * @param string  $text Placeholder.
	 * @param WP_Post $post Post.
	 * @return string
	 */
	public static function title_placeholder( $text, $post ) {
		if ( MYDL_Post_Types::DOCUMENT === $post->post_type ) {
			return __( 'Document title (leave blank to use the file name)', 'myboardroomvault' );
		}
		if ( MYDL_Post_Types::MEETING === $post->post_type ) {
			return __( 'Meeting name, e.g. "March Board Meeting"', 'myboardroomvault' );
		}
		return $text;
	}

	/**
	 * Allow file uploads on the document form.
	 *
	 * @param WP_Post $post Post.
	 */
	public static function form_tag( $post ) {
		if ( $post && MYDL_Post_Types::DOCUMENT === $post->post_type ) {
			echo ' enctype="multipart/form-data"';
		}
	}

	/**
	 * Register boxes.
	 */
	public static function add() {
		add_meta_box( 'mydl-file', __( 'File', 'myboardroomvault' ), array( __CLASS__, 'file_box' ), MYDL_Post_Types::DOCUMENT, 'normal', 'high' );
		add_meta_box( 'mydl-visibility', __( 'Who can see it', 'myboardroomvault' ), array( __CLASS__, 'visibility_box' ), MYDL_Post_Types::DOCUMENT, 'side', 'core' );
		add_meta_box( 'mydl-settings', __( 'Details', 'myboardroomvault' ), array( __CLASS__, 'document_settings_box' ), MYDL_Post_Types::DOCUMENT, 'side', 'core' );
		add_meta_box( 'mydl-meeting', __( 'Meeting details', 'myboardroomvault' ), array( __CLASS__, 'meeting_box' ), MYDL_Post_Types::MEETING, 'normal', 'high' );
		add_meta_box( 'mydl-paperwork', __( 'Meeting paperwork', 'myboardroomvault' ), array( __CLASS__, 'paperwork_box' ), MYDL_Post_Types::MEETING, 'normal', 'high' );
	}

	/**
	 * Access level as a set of choices, plus role checkboxes.
	 *
	 * @param string   $name_prefix   Field name prefix.
	 * @param string   $level         Current level.
	 * @param string[] $roles         Current roles.
	 * @param string   $inherit_label Label for "inherit".
	 * @param string   $inherit_hint  Hint under the inherit choice.
	 */
	public static function access_fields( $name_prefix, $level, $roles, $inherit_label, $inherit_hint = '' ) {
		$choices = array(
			'inherit' => array( $inherit_label, $inherit_hint ),
			'public'  => array( __( 'Everyone', 'myboardroomvault' ), __( 'Anyone visiting the website', 'myboardroomvault' ) ),
			'members' => array( __( 'Members', 'myboardroomvault' ), __( 'People who log in to this website', 'myboardroomvault' ) ),
			'roles'   => array( __( 'Specific roles', 'myboardroomvault' ), __( 'Only the roles you tick, such as Board Member', 'myboardroomvault' ) ),
		);
		echo '<fieldset class="mydl-access" data-mydl-access><legend class="screen-reader-text">' . esc_html__( 'Who can see it', 'myboardroomvault' ) . '</legend>';
		foreach ( $choices as $value => $choice ) {
			printf(
				'<label class="mydl-choice"><input type="radio" name="%1$s_access" value="%2$s" class="mydl-access-level"%3$s><span class="mydl-choice-text"><span class="mydl-choice-label">%4$s</span>%5$s</span></label>',
				esc_attr( $name_prefix ),
				esc_attr( $value ),
				checked( $level, $value, false ),
				esc_html( $choice[0] ),
				'' !== $choice[1] ? '<span class="mydl-choice-hint">' . esc_html( $choice[1] ) . '</span>' : ''
			);
		}
		echo '<div class="mydl-roles"' . ( 'roles' === $level ? '' : ' hidden' ) . '>';
		foreach ( wp_roles()->get_names() as $slug => $name ) {
			printf(
				'<label><input type="checkbox" name="%1$s_roles[]" value="%2$s"%3$s> %4$s</label>',
				esc_attr( $name_prefix ),
				esc_attr( $slug ),
				checked( in_array( $slug, $roles, true ), true, false ),
				esc_html( translate_user_role( $name ) )
			);
		}
		echo '<p class="description">' . esc_html__( 'Editors and administrators can always see everything.', 'myboardroomvault' ) . '</p>';
		echo '</div></fieldset>';
	}

	/**
	 * File box: current file, replace, description, version history.
	 *
	 * @param WP_Post $post Post.
	 */
	public static function file_box( $post ) {
		wp_nonce_field( 'mydl_save_document', 'mydl_document_nonce' );
		$versions = MYDL_Storage::versions( $post->ID );
		$current  = MYDL_Storage::current_index( $post->ID );
		$max      = size_format( wp_max_upload_size() );

		if ( $current >= 0 ) {
			$record = $versions[ $current ];
			$user   = ! empty( $record['user'] ) ? get_userdata( (int) $record['user'] ) : false;
			$meta   = $user
				/* translators: 1: file size, 2: version number, 3: date, 4: person. */
				? sprintf( __( '%1$s, version %2$d, uploaded %3$s by %4$s', 'myboardroomvault' ), size_format( (int) $record['size'] ), $current + 1, wp_date( get_option( 'date_format' ), (int) $record['uploaded'] ), $user->display_name )
				/* translators: 1: file size, 2: version number, 3: date. */
				: sprintf( __( '%1$s, version %2$d, uploaded %3$s', 'myboardroomvault' ), size_format( (int) $record['size'] ), $current + 1, wp_date( get_option( 'date_format' ), (int) $record['uploaded'] ) );
			echo wp_kses( '<div class="mydl-filecard">' . MYDL_Library::file_icon( MYDL_Storage::type_label( $record ), 40 ), MYDL_Plugin::allowed_html() );
			echo '<div class="mydl-filecard-text"><span class="mydl-filecard-name">' . esc_html( $record['name'] ) . '</span><span class="mydl-filecard-meta">' . esc_html( $meta ) . '</span></div>';
			echo '<div class="mydl-filecard-actions">';
			$kind = MYDL_Storage::preview_kind( $record );
			if ( 'docx' === $kind ) {
				printf( '<a class="mydl-btn mydl-btn-primary" href="%1$s">%2$s</a>', esc_url( MYDL_Download::url( $post->ID ) ), esc_html__( 'Edit in Word', 'myboardroomvault' ) );
				printf( '<button type="button" class="mydl-btn" data-mydl-preview-docx="%1$s" data-mydl-title="%2$s">%3$s</button>', esc_url( MYDL_Download::url( $post->ID ) ), esc_attr( get_the_title( $post ) ), esc_html__( 'Preview', 'myboardroomvault' ) );
			} elseif ( MYDL_Storage::previewable( $record ) ) {
				printf( '<a class="mydl-btn" href="%1$s" target="_blank" rel="noopener">%2$s</a>', esc_url( MYDL_Download::url( $post->ID, true ) ), esc_html__( 'Preview', 'myboardroomvault' ) );
			} else {
				printf( '<a class="mydl-btn" href="%1$s">%2$s</a>', esc_url( MYDL_Download::url( $post->ID ) ), esc_html__( 'Download', 'myboardroomvault' ) );
			}
			if ( 'publish' === $post->post_status ) {
				printf( '<button type="button" class="mydl-btn" data-mydl-copy="%1$s" data-mydl-copied="%2$s">%3$s</button>', esc_attr( MYDL_Download::url( $post->ID ) ), esc_attr__( 'Link copied', 'myboardroomvault' ), esc_html__( 'Copy link', 'myboardroomvault' ) );
			}
			echo '</div></div>';
			if ( 'docx' === $kind && 'publish' !== $post->post_status ) {
				echo '<ol class="mydl-steps"><li>' . esc_html__( 'Click "Edit in Word" and open the file.', 'myboardroomvault' ) . '</li><li>' . esc_html__( 'Replace the grey [bracketed] text, then save.', 'myboardroomvault' ) . '</li><li>' . esc_html__( 'Drop the saved file into the box below and click Publish.', 'myboardroomvault' ) . '</li></ol>';
			}
			if ( 'publish' === $post->post_status ) {
				echo '<p class="mydl-sharelink"><label for="mydl-link">' . esc_html__( 'Link to share. It always opens the latest version.', 'myboardroomvault' ) . '</label>';
				printf( '<input type="text" id="mydl-link" class="code" readonly value="%s"></p>', esc_attr( MYDL_Download::url( $post->ID ) ) );
			}
		}

		$prefill = self::prefill();
		$asked   = 'auto-draft' === $post->post_status ? $prefill['role'] : '';
		$meeting = $prefill['meeting'];
		if ( $current < 0 ) {
			$use = $meeting && in_array( $asked, array( 'agenda', 'minutes' ), true ) ? array(
				'use'     => 'builtin:' . $asked,
				'meeting' => $meeting,
			) : array();
			printf(
				'<p class="mydl-template-tip">%1$s <a href="%2$s">%3$s</a></p>',
				esc_html__( 'Don’t have the file yet?', 'myboardroomvault' ),
				esc_url( MYDL_Template_Page::url( $use ) . ( $use ? '#mydl-create' : '' ) ),
				esc_html__( 'Start from a template', 'myboardroomvault' )
			);
		}

		echo '<div class="mydl-drop" data-mydl-drop>';
		echo '<svg aria-hidden="true" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 16V4M7 9l5-5 5 5M5 20h14"/></svg>';
		echo '<div class="mydl-drop-text">';
		if ( $current >= 0 ) {
			echo '<span class="mydl-drop-title">' . esc_html__( 'Replace with a new version', 'myboardroomvault' ) . '</span>';
			/* translators: %s: maximum upload size. */
			echo '<span class="mydl-drop-hint" data-mydl-drop-hint>' . esc_html( sprintf( __( 'Drop a file here. The link stays the same and the current file moves to the history. Up to %s.', 'myboardroomvault' ), $max ) ) . '</span>';
		} else {
			echo '<span class="mydl-drop-title">' . esc_html__( 'Upload the file', 'myboardroomvault' ) . '</span>';
			/* translators: %s: maximum upload size. */
			echo '<span class="mydl-drop-hint" data-mydl-drop-hint>' . esc_html( sprintf( __( 'Drop a file here or choose one. PDF, Word, Excel, PowerPoint, images and more, up to %s.', 'myboardroomvault' ), $max ) ) . '</span>';
		}
		echo '</div><label class="mydl-btn" for="mydl_file">' . esc_html__( 'Choose file', 'myboardroomvault' ) . '</label>';
		echo '<input type="file" name="mydl_file" id="mydl_file" class="mydl-file-input">';
		echo '</div>';
		printf(
			'<p class="mydl-upload-tip" hidden data-mydl-tip data-word="%1$s" data-slides="%2$s" data-old="%3$s"></p>',
			esc_attr__( 'Tip: Word files can be viewed on the website, but a PDF looks exactly the same on every phone and computer. In Word, choose File, then Save As, then PDF.', 'myboardroomvault' ),
			esc_attr__( 'Tip: PowerPoint files can only be downloaded. Save it as a PDF (File, then Save As, then PDF) so people can view it on the website.', 'myboardroomvault' ),
			esc_attr__( 'Tip: This older file type can only be downloaded. Save it as a PDF, or in the newer .docx or .xlsx format, so people can view it on the website.', 'myboardroomvault' )
		);
		if ( $current >= 0 ) {
			echo '<p class="mydl-field"><label for="mydl_note">' . esc_html__( 'What changed? (optional)', 'myboardroomvault' ) . '</label><input type="text" name="mydl_note" id="mydl_note" maxlength="200" placeholder="' . esc_attr__( 'For example: Section 4.2 amended by member vote', 'myboardroomvault' ) . '"></p>';
		}

		echo '<p class="mydl-field"><label for="mydl_excerpt">' . esc_html__( 'Description (optional)', 'myboardroomvault' ) . '</label>';
		printf( '<textarea name="excerpt" id="mydl_excerpt" rows="2" placeholder="%2$s">%1$s</textarea></p>', esc_textarea( $post->post_excerpt ), esc_attr__( 'One line shown under the title in the library', 'myboardroomvault' ) );

		if ( count( $versions ) > 1 ) {
			echo '<div class="mydl-history"><h3>' . esc_html__( 'Version history', 'myboardroomvault' ) . '</h3><ol class="mydl-timeline">';
			for ( $i = count( $versions ) - 1; $i >= 0; $i-- ) {
				$v    = $versions[ $i ];
				$user = ! empty( $v['user'] ) ? get_userdata( (int) $v['user'] ) : false;
				$meta = wp_date( get_option( 'date_format' ), (int) $v['uploaded'] ) . ( $user ? ' ' . sprintf( /* translators: %s: person. */ __( 'by %s', 'myboardroomvault' ), $user->display_name ) : '' ) . ', ' . size_format( (int) $v['size'] );
				printf( '<li class="%s">', $i === $current ? 'is-current' : '' );
				echo '<span class="mydl-timeline-dot" aria-hidden="true"></span><div class="mydl-timeline-text">';
				/* translators: 1: version number, 2: file name. */
				printf( '<a href="%1$s" class="mydl-timeline-title">%2$s</a>', esc_url( MYDL_Download::url( $post->ID, false, $i ) ), esc_html( sprintf( __( 'Version %1$d: %2$s', 'myboardroomvault' ), $i + 1, $v['name'] ) ) );
				echo '<span class="mydl-timeline-meta">' . esc_html( $meta ) . '</span>';
				if ( ! empty( $v['note'] ) ) {
					echo '<span class="mydl-timeline-note">' . esc_html( (string) $v['note'] ) . '</span>';
				}
				echo '</div><div class="mydl-timeline-act">';
				if ( $i === $current ) {
					echo '<span class="mydl-current-tag">' . esc_html__( 'Current', 'myboardroomvault' ) . '</span>';
				} else {
					printf( '<button type="submit" class="mydl-linkbtn" name="mydl_restore" value="%1$d">%2$s</button>', (int) $i, esc_html__( 'Make current', 'myboardroomvault' ) );
				}
				echo '</div></li>';
			}
			echo '</ol></div>';
		}
	}

	/**
	 * Side box: who can see it, meeting, expiry, opens.
	 *
	 * @param WP_Post $post Post.
	 */
	public static function visibility_box( $post ) {
		$rule = MYDL_Access::own_rule( $post->ID );
		self::access_fields(
			'mydl',
			$rule['level'],
			$rule['roles'],
			__( 'Same as its category or meeting', 'myboardroomvault' ),
			/* translators: %s: current visibility, e.g. "Members (inherited)". */
			sprintf( __( 'Right now: %s', 'myboardroomvault' ), MYDL_Admin::access_summary( $post->ID ) )
		);
	}

	/**
	 * Side box: meeting, role, expiry, opens.
	 *
	 * @param WP_Post $post Post.
	 */
	public static function document_settings_box( $post ) {

		$meeting_id = (int) get_post_meta( $post->ID, '_mydl_meeting_id', true );
		if ( ! $meeting_id ) {
			$prefill    = self::prefill();
			$meeting_id = $prefill['meeting'];
		}
		$meetings = get_posts(
			array(
				'post_type'      => MYDL_Post_Types::MEETING,
				'post_status'    => array( 'publish', 'draft', 'future', 'private' ),
				'posts_per_page' => 200,
				'meta_key'       => '_mydl_meeting_date', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Small admin list, sorted by date.
				'orderby'        => 'meta_value',
				'order'          => 'DESC',
			)
		);
		echo '<p><label for="mydl_meeting_id"><strong>' . esc_html__( 'Meeting', 'myboardroomvault' ) . '</strong></label><br>';
		echo '<select name="mydl_meeting_id" id="mydl_meeting_id" class="widefat"><option value="0">' . esc_html__( 'Not part of a meeting', 'myboardroomvault' ) . '</option>';
		foreach ( $meetings as $meeting ) {
			$date = (string) get_post_meta( $meeting->ID, '_mydl_meeting_date', true );
			printf(
				'<option value="%1$d"%2$s>%3$s</option>',
				(int) $meeting->ID,
				selected( $meeting_id, $meeting->ID, false ),
				esc_html( ( $date ? MYDL_Library::format_date( $date ) . ' – ' : '' ) . get_the_title( $meeting ) )
			);
		}
		echo '</select></p>';

		$role = (string) get_post_meta( $post->ID, '_mydl_meeting_role', true );
		if ( '' === $role && 'auto-draft' === $post->post_status ) {
			$prefill = self::prefill();
			$role    = $prefill['role'];
		}
		$roles = array(
			''        => __( 'Work it out from the title', 'myboardroomvault' ),
			'agenda'  => __( 'Agenda', 'myboardroomvault' ),
			'minutes' => __( 'Minutes', 'myboardroomvault' ),
			'packet'  => __( 'Board packet', 'myboardroomvault' ),
			'other'   => __( 'Other meeting document', 'myboardroomvault' ),
		);
		echo '<p class="mydl-role-field"><label for="mydl_meeting_role"><strong>' . esc_html__( 'In the meeting this is the', 'myboardroomvault' ) . '</strong></label><br>';
		echo '<select name="mydl_meeting_role" id="mydl_meeting_role" class="widefat">';
		foreach ( $roles as $value => $label ) {
			printf( '<option value="%1$s"%2$s>%3$s</option>', esc_attr( $value ), selected( $role, $value, false ), esc_html( $label ) );
		}
		echo '</select></p>';

		$expires = (string) get_post_meta( $post->ID, '_mydl_expires', true );
		echo '<p><label for="mydl_expires"><strong>' . esc_html__( 'Hide after (optional)', 'myboardroomvault' ) . '</strong></label><br>';
		printf( '<input type="date" name="mydl_expires" id="mydl_expires" value="%s"></p>', esc_attr( $expires ) );
		echo '<p class="description">' . esc_html__( 'After this date the document disappears from the library. You can still see it here.', 'myboardroomvault' ) . '</p>';

		$opens = (int) get_post_meta( $post->ID, '_mydl_downloads', true );
		/* translators: %s: number of times opened. */
		echo '<p class="mydl-muted">' . esc_html( sprintf( __( 'Opened %s times', 'myboardroomvault' ), number_format_i18n( $opens ) ) ) . '</p>';
	}

	/**
	 * Meeting box.
	 *
	 * @param WP_Post $post Post.
	 */
	public static function meeting_box( $post ) {
		wp_nonce_field( 'mydl_save_meeting', 'mydl_meeting_nonce' );
		$date = (string) get_post_meta( $post->ID, '_mydl_meeting_date', true );
		$rule = MYDL_Access::own_rule( $post->ID );
		echo '<table class="form-table" role="presentation"><tr><th scope="row"><label for="mydl_meeting_date">' . esc_html__( 'Meeting date', 'myboardroomvault' ) . '</label></th><td>';
		printf( '<input type="date" name="mydl_meeting_date" id="mydl_meeting_date" value="%s" required>', esc_attr( $date ? $date : wp_date( 'Y-m-d' ) ) );
		echo '</td></tr><tr><th scope="row"><label for="mydl_meeting_time">' . esc_html__( 'Start time', 'myboardroomvault' ) . '</label></th><td>';
		printf( '<input type="time" name="mydl_meeting_time" id="mydl_meeting_time" value="%s">', esc_attr( (string) get_post_meta( $post->ID, '_mydl_meeting_time', true ) ) );
		echo '</td></tr><tr><th scope="row"><label for="mydl_meeting_location">' . esc_html__( 'Location', 'myboardroomvault' ) . '</label></th><td>';
		printf( '<input type="text" class="regular-text" name="mydl_meeting_location" id="mydl_meeting_location" maxlength="200" value="%1$s" placeholder="%2$s">', esc_attr( (string) get_post_meta( $post->ID, '_mydl_meeting_location', true ) ), esc_attr__( 'For example: Clubhouse, 100 Willow Creek Drive, or Zoom', 'myboardroomvault' ) );
		echo '<p class="description">' . esc_html__( 'Used on agendas, minutes and notices made from the templates.', 'myboardroomvault' ) . '</p>';
		echo '</td></tr><tr><th scope="row">' . esc_html__( 'Who can see it', 'myboardroomvault' ) . '</th><td>';
		self::access_fields( 'mydl', $rule['level'], $rule['roles'], __( 'Same as library default', 'myboardroomvault' ) );
		echo '<p class="description">' . esc_html__( 'Documents in this meeting follow this setting unless you set them individually.', 'myboardroomvault' ) . '</p>';
		echo '</td></tr></table>';

		echo '<h4>' . esc_html__( 'Documents in this meeting', 'myboardroomvault' ) . '</h4>';
		$ids = $post->ID ? MYDL_Library::meeting_document_ids( $post->ID, true ) : array();
		if ( $ids ) {
			echo '<ul class="mydl-meeting-docs">';
			foreach ( $ids as $id ) {
				$current = MYDL_Storage::current( $id );
				printf(
					'<li><span class="mydl-badge">%1$s</span> <a href="%2$s">%3$s</a>%4$s</li>',
					esc_html( MYDL_Storage::type_label( $current ) ),
					esc_url( get_edit_post_link( $id ) ),
					esc_html( get_the_title( $id ) ),
					'publish' !== get_post_status( $id ) ? ' <span class="mydl-muted">(' . esc_html__( 'not published', 'myboardroomvault' ) . ')</span>' : ''
				);
			}
			echo '</ul>';
		} else {
			echo '<p class="mydl-muted">' . esc_html__( 'No documents yet. Add the agenda, minutes or packet below.', 'myboardroomvault' ) . '</p>';
		}
		if ( 'auto-draft' !== $post->post_status ) {
			printf(
				'<p><a class="button button-secondary" href="%1$s">%2$s</a></p>',
				esc_url( wp_nonce_url( admin_url( 'post-new.php?post_type=' . MYDL_Post_Types::DOCUMENT . '&mydl_meeting=' . (int) $post->ID ), 'mydl_prefill', 'mydl_prefill' ) ),
				esc_html__( 'Add a document to this meeting', 'myboardroomvault' )
			);
		} else {
			echo '<p class="mydl-muted">' . esc_html__( 'Save the meeting first, then add its documents.', 'myboardroomvault' ) . '</p>';
		}
	}

	/**
	 * Meeting and meeting role from an "Add document to this meeting" link (signed with a nonce).
	 *
	 * @return array{meeting:int,role:string}
	 */
	private static function prefill() {
		$none = array(
			'meeting' => 0,
			'role'    => '',
		);
		if ( ! isset( $_GET['mydl_prefill'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['mydl_prefill'] ) ), 'mydl_prefill' ) ) {
			return $none;
		}
		$type = get_post_type_object( MYDL_Post_Types::DOCUMENT );
		if ( ! $type || ! current_user_can( $type->cap->create_posts ) ) {
			return $none;
		}
		$role = isset( $_GET['mydl_role'] ) ? sanitize_key( wp_unslash( $_GET['mydl_role'] ) ) : '';
		return array(
			'meeting' => isset( $_GET['mydl_meeting'] ) ? absint( wp_unslash( $_GET['mydl_meeting'] ) ) : 0,
			'role'    => in_array( $role, array( 'agenda', 'minutes', 'packet', 'other' ), true ) ? $role : '',
		);
	}

	/**
	 * Meeting paperwork: templates to start from and what has been posted.
	 *
	 * @param WP_Post $post Meeting.
	 */
	public static function paperwork_box( $post ) {
		if ( 'auto-draft' === $post->post_status ) {
			echo '<p class="mydl-muted">' . esc_html__( 'Save the meeting first. Then you can download templates filled in with its date, time and place.', 'myboardroomvault' ) . '</p>';
			return;
		}
		$found  = MYDL_Templates::found_documents( $post->ID );
		$labels = MYDL_Templates::labels();
		$items  = array(
			'notice'  => array( $labels['notice'], __( 'Sent or posted before the meeting.', 'myboardroomvault' ), 'other' ),
			'agenda'  => array( $labels['agenda'], __( 'The order of business, with who leads each item.', 'myboardroomvault' ), 'agenda' ),
			'packet'  => array( __( 'Board packet', 'myboardroomvault' ), __( 'Reports and supporting documents for the board.', 'myboardroomvault' ), 'packet' ),
			'minutes' => array( $labels['minutes'], __( 'Attendance, decisions, motions and votes.', 'myboardroomvault' ), 'minutes' ),
		);
		echo '<p class="mydl-paper-intro">' . esc_html__( 'Start from a template filled in with this meeting’s details, or upload a file you already have. Either way it is posted to this meeting.', 'myboardroomvault' ) . '</p>';
		echo '<ul class="mydl-paper">';
		foreach ( $items as $key => $item ) {
			$doc = $found[ $key ] ?? 0;
			echo '<li class="mydl-paper-row">';
			echo '<div class="mydl-paper-text"><span class="mydl-paper-name">' . esc_html( $item[0] ) . '</span><span class="mydl-paper-hint">' . esc_html( $item[1] ) . '</span></div>';
			if ( $doc ) {
				$posted = 'publish' === get_post_status( $doc );
				printf( '<span class="mydl-pill %1$s">%2$s</span>', $posted ? 'is-posted' : 'is-draft', esc_html( $posted ? __( 'Posted', 'myboardroomvault' ) : __( 'Draft', 'myboardroomvault' ) ) );
			} else {
				echo '<span class="mydl-pill">' . esc_html__( 'Not added', 'myboardroomvault' ) . '</span>';
			}
			echo '<div class="mydl-paper-actions">';
			if ( isset( $labels[ $key ] ) && ! $doc ) {
				printf(
					'<a class="mydl-btn" href="%1$s">%2$s</a>',
					esc_url(
						MYDL_Template_Page::url(
							array(
								'use'     => 'builtin:' . $key,
								'meeting' => (int) $post->ID,
							)
						) . '#mydl-create'
					),
					esc_html__( 'Start from template', 'myboardroomvault' )
				);
			}
			if ( $doc ) {
				printf( '<a class="mydl-btn" href="%1$s">%2$s</a>', esc_url( (string) get_edit_post_link( $doc ) ), esc_html__( 'Open', 'myboardroomvault' ) );
			} else {
				printf(
					'<a class="mydl-btn mydl-btn-primary" href="%1$s">%2$s</a>',
					esc_url( wp_nonce_url( admin_url( 'post-new.php?post_type=' . MYDL_Post_Types::DOCUMENT . '&mydl_meeting=' . (int) $post->ID . '&mydl_role=' . $item[2] ), 'mydl_prefill', 'mydl_prefill' ) ),
					esc_html__( 'Upload', 'myboardroomvault' )
				);
			}
			echo '</div></li>';
		}
		echo '</ul>';
		echo '<p class="description">' . esc_html__( 'Templates are a starting point. Check the notice and minutes requirements in your governing documents and state law.', 'myboardroomvault' ) . '</p>';
	}

	/**
	 * Read and sanitize shared access fields from the request.
	 *
	 * The form's nonce is checked here as well as by the caller, which also checks permission.
	 *
	 * @param int    $post_id      Post ID.
	 * @param string $nonce_field  Nonce field name.
	 * @param string $nonce_action Nonce action.
	 */
	private static function save_access( $post_id, $nonce_field, $nonce_action ) {
		if ( ! isset( $_POST[ $nonce_field ] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ $nonce_field ] ) ), $nonce_action ) ) {
			return;
		}
		if ( isset( $_POST['mydl_access'] ) ) {
			$level = MYDL_Access::sanitize_level( sanitize_key( wp_unslash( $_POST['mydl_access'] ) ) );
			$roles = isset( $_POST['mydl_roles'] ) ? MYDL_Access::sanitize_roles( array_map( 'sanitize_key', (array) wp_unslash( $_POST['mydl_roles'] ) ) ) : array();
			update_post_meta( $post_id, '_mydl_access', $level );
			update_post_meta( $post_id, '_mydl_roles', 'roles' === $level ? $roles : array() );
		}
	}

	/**
	 * Save a document.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post.
	 */
	public static function save_document( $post_id, $post ) {
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( ! isset( $_POST['mydl_document_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['mydl_document_nonce'] ) ), 'mydl_save_document' ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		self::save_access( $post_id, 'mydl_document_nonce', 'mydl_save_document' );

		$meeting_id = isset( $_POST['mydl_meeting_id'] ) ? absint( wp_unslash( $_POST['mydl_meeting_id'] ) ) : 0;
		if ( $meeting_id && ( MYDL_Post_Types::MEETING !== get_post_type( $meeting_id ) || ! current_user_can( 'edit_post', $meeting_id ) ) ) {
			$meeting_id = 0;
		}
		update_post_meta( $post_id, '_mydl_meeting_id', $meeting_id );
		$role = isset( $_POST['mydl_meeting_role'] ) ? sanitize_key( wp_unslash( $_POST['mydl_meeting_role'] ) ) : '';
		update_post_meta( $post_id, '_mydl_meeting_role', in_array( $role, array( 'agenda', 'minutes', 'packet', 'other' ), true ) ? $role : '' );

		$expires = isset( $_POST['mydl_expires'] ) ? sanitize_text_field( wp_unslash( $_POST['mydl_expires'] ) ) : '';
		if ( '' !== $expires && ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $expires ) ) {
			$expires = '';
		}
		update_post_meta( $post_id, '_mydl_expires', $expires );

		if ( isset( $_POST['mydl_restore'] ) ) {
			$index    = absint( wp_unslash( $_POST['mydl_restore'] ) );
			$versions = MYDL_Storage::versions( $post_id );
			if ( isset( $versions[ $index ] ) ) {
				update_post_meta( $post_id, '_mydl_current', $index );
				/* translators: %d: version number. */
				MYDL_Admin::flash( sprintf( __( 'Version %d is now the current file.', 'myboardroomvault' ), $index + 1 ), 'success' );
			}
		}

		$file = null;
		if ( isset( $_FILES['mydl_file']['name'], $_FILES['mydl_file']['tmp_name'] ) && is_string( $_FILES['mydl_file']['name'] ) ) {
			$file = MYDL_Storage::upload_entry(
				sanitize_file_name( wp_unslash( $_FILES['mydl_file']['name'] ) ),
				sanitize_text_field( $_FILES['mydl_file']['tmp_name'] ),
				isset( $_FILES['mydl_file']['error'] ) ? absint( $_FILES['mydl_file']['error'] ) : UPLOAD_ERR_NO_FILE,
				isset( $_FILES['mydl_file']['size'] ) ? absint( $_FILES['mydl_file']['size'] ) : 0
			);
		}
		if ( is_array( $file ) && ! empty( $file['name'] ) ) {
			$record = MYDL_Storage::store_upload( $file );
			if ( is_wp_error( $record ) ) {
				MYDL_Admin::flash( $record->get_error_message(), 'error' );
			} else {
				$note = isset( $_POST['mydl_note'] ) ? sanitize_text_field( wp_unslash( $_POST['mydl_note'] ) ) : '';
				MYDL_Storage::add_version( $post_id, $record, $note );
				if ( '' === trim( $post->post_title ) ) {
					$title = ucwords( str_replace( array( '-', '_' ), ' ', pathinfo( $record['name'], PATHINFO_FILENAME ) ) );
					remove_action( 'save_post_' . MYDL_Post_Types::DOCUMENT, array( __CLASS__, 'save_document' ), 10 );
					wp_update_post(
						array(
							'ID'         => $post_id,
							'post_title' => $title,
						)
					);
					add_action( 'save_post_' . MYDL_Post_Types::DOCUMENT, array( __CLASS__, 'save_document' ), 10, 2 );
				}
			}
		}

		if ( 'publish' === get_post_status( $post_id ) && ! MYDL_Storage::current( $post_id ) ) {
			remove_action( 'save_post_' . MYDL_Post_Types::DOCUMENT, array( __CLASS__, 'save_document' ), 10 );
			wp_update_post(
				array(
					'ID'          => $post_id,
					'post_status' => 'draft',
				)
			);
			add_action( 'save_post_' . MYDL_Post_Types::DOCUMENT, array( __CLASS__, 'save_document' ), 10, 2 );
			MYDL_Admin::flash( __( 'This document was saved as a draft because it has no file yet. Upload a file, then publish.', 'myboardroomvault' ), 'warning' );
		}
	}

	/**
	 * Save a meeting.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function save_meeting( $post_id ) {
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( ! isset( $_POST['mydl_meeting_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['mydl_meeting_nonce'] ) ), 'mydl_save_meeting' ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		self::save_access( $post_id, 'mydl_meeting_nonce', 'mydl_save_meeting' );
		$date = isset( $_POST['mydl_meeting_date'] ) ? sanitize_text_field( wp_unslash( $_POST['mydl_meeting_date'] ) ) : '';
		if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
			update_post_meta( $post_id, '_mydl_meeting_date', $date );
		}
		$time = isset( $_POST['mydl_meeting_time'] ) ? sanitize_text_field( wp_unslash( $_POST['mydl_meeting_time'] ) ) : '';
		update_post_meta( $post_id, '_mydl_meeting_time', preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $time ) ? $time : '' );
		$location = isset( $_POST['mydl_meeting_location'] ) ? sanitize_text_field( wp_unslash( $_POST['mydl_meeting_location'] ) ) : '';
		update_post_meta( $post_id, '_mydl_meeting_location', mb_substr( $location, 0, 200 ) );
	}

	/**
	 * Category fields on the add form.
	 */
	public static function term_add_fields() {
		wp_nonce_field( 'mydl_save_term', 'mydl_term_nonce' );
		echo '<div class="form-field"><label>' . esc_html__( 'Who can see documents in this category', 'myboardroomvault' ) . '</label>';
		self::access_fields( 'mydl_term', 'inherit', array(), __( 'Same as library default', 'myboardroomvault' ) );
		echo '</div>';
	}

	/**
	 * Category fields on the edit form.
	 *
	 * @param WP_Term $term Term.
	 */
	public static function term_edit_fields( $term ) {
		$level = MYDL_Access::sanitize_level( get_term_meta( $term->term_id, 'mydl_access', true ) );
		$roles = MYDL_Access::sanitize_roles( get_term_meta( $term->term_id, 'mydl_roles', true ) );
		echo '<tr class="form-field"><th scope="row">' . esc_html__( 'Who can see documents in this category', 'myboardroomvault' ) . '</th><td>';
		wp_nonce_field( 'mydl_save_term', 'mydl_term_nonce' );
		self::access_fields( 'mydl_term', $level, $roles, __( 'Same as library default', 'myboardroomvault' ) );
		echo '</td></tr>';
	}

	/**
	 * Save category access.
	 *
	 * @param int $term_id Term ID.
	 */
	public static function save_term( $term_id ) {
		if ( ! isset( $_POST['mydl_term_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['mydl_term_nonce'] ) ), 'mydl_save_term' ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_pages' ) ) {
			return;
		}
		$level = isset( $_POST['mydl_term_access'] ) ? MYDL_Access::sanitize_level( sanitize_key( wp_unslash( $_POST['mydl_term_access'] ) ) ) : 'inherit';
		$roles = isset( $_POST['mydl_term_roles'] ) ? MYDL_Access::sanitize_roles( array_map( 'sanitize_key', (array) wp_unslash( $_POST['mydl_term_roles'] ) ) ) : array();
		update_term_meta( $term_id, 'mydl_access', $level );
		update_term_meta( $term_id, 'mydl_roles', 'roles' === $level ? $roles : array() );
	}
}
