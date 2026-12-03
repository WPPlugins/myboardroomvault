<?php
/**
 * Templates screen: the gallery, creating a draft from a template, and custom templates.
 *
 * @package MyBoardroomVault
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin UI for document templates.
 */
class MYDL_Template_Page {

	/**
	 * Hook in.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 9 );
		add_action( 'admin_post_mydl_create_from_template', array( __CLASS__, 'handle_create' ) );
		add_action( 'admin_post_mydl_upload_template', array( __CLASS__, 'handle_upload' ) );
		add_action( 'admin_post_mydl_delete_template', array( __CLASS__, 'handle_delete' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notices' ) );
	}

	/**
	 * Submenu page.
	 */
	public static function menu() {
		add_submenu_page( MYDL_Admin::MENU, __( 'Templates', 'myboardroomvault' ), __( 'Templates', 'myboardroomvault' ), 'edit_pages', 'mydl-templates', array( __CLASS__, 'render' ), 3 );
	}

	/**
	 * Address of the templates screen.
	 *
	 * @param array $args Extra query arguments.
	 * @return string
	 */
	public static function url( $args = array() ) {
		return MYDL_Admin::signed_url( $args, admin_url( MYDL_Admin::MENU . '&page=mydl-templates' ) );
	}

	/**
	 * Create a draft from the form.
	 */
	public static function handle_create() {
		if ( ! current_user_can( 'edit_pages' ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'myboardroomvault' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'mydl_create_from_template' );
		$source  = isset( $_POST['mydl_source'] ) ? sanitize_text_field( wp_unslash( $_POST['mydl_source'] ) ) : '';
		$title   = isset( $_POST['mydl_title'] ) ? sanitize_text_field( wp_unslash( $_POST['mydl_title'] ) ) : '';
		$pick    = isset( $_POST['mydl_meeting_id'] ) ? sanitize_key( wp_unslash( $_POST['mydl_meeting_id'] ) ) : '0';
		$meeting = absint( $pick );
		if ( 'new' === $pick ) {
			if ( ! current_user_can( 'edit_pages' ) && ! MYDL_Permissions::can( 'mydl_manage_meetings' ) ) {
				wp_die( esc_html__( 'You are not allowed to do that.', 'myboardroomvault' ), '', array( 'response' => 403 ) );
			}
			$meeting = MYDL_Meetings::save( MYDL_Meetings::fields_from_post( 'mydl_new_', 'mydl_create_from_template' ) );
			if ( is_wp_error( $meeting ) ) {
				wp_safe_redirect( self::url( array( 'mydl_error' => 'meeting' ) ) );
				exit;
			}
		}
		$category = isset( $_POST['mydl_category'] ) ? absint( wp_unslash( $_POST['mydl_category'] ) ) : 0;
		$id       = MYDL_Templates::create( $source, $title, $meeting, $category );
		if ( is_wp_error( $id ) ) {
			wp_safe_redirect( self::url( array( 'mydl_error' => 'create' ) ) );
			exit;
		}
		wp_safe_redirect( MYDL_Admin::signed_url( array( 'mydl_created' => 1 ), (string) get_edit_post_link( $id, 'raw' ) ) );
		exit;
	}

	/**
	 * Upload a custom template.
	 */
	public static function handle_upload() {
		if ( ! MYDL_Permissions::can( 'mydl_manage_templates' ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'myboardroomvault' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'mydl_upload_template' );
		$name        = isset( $_POST['mydl_name'] ) ? sanitize_text_field( wp_unslash( $_POST['mydl_name'] ) ) : '';
		$description = isset( $_POST['mydl_description'] ) ? sanitize_text_field( wp_unslash( $_POST['mydl_description'] ) ) : '';
		// The file is validated (extension, size, Word structure) in add_custom().
		$file = array();
		if ( isset( $_FILES['mydl_template_file']['name'], $_FILES['mydl_template_file']['tmp_name'] ) && is_string( $_FILES['mydl_template_file']['name'] ) ) {
			$file = MYDL_Storage::upload_entry(
				sanitize_file_name( wp_unslash( $_FILES['mydl_template_file']['name'] ) ),
				sanitize_text_field( $_FILES['mydl_template_file']['tmp_name'] ),
				isset( $_FILES['mydl_template_file']['error'] ) ? absint( $_FILES['mydl_template_file']['error'] ) : UPLOAD_ERR_NO_FILE,
				isset( $_FILES['mydl_template_file']['size'] ) ? absint( $_FILES['mydl_template_file']['size'] ) : 0
			);
		}
		$result = MYDL_Templates::add_custom( $file, $name, $description );
		wp_safe_redirect( self::url( is_wp_error( $result ) ? array( 'mydl_error' => $result->get_error_code() ) : array( 'mydl_done' => 'uploaded' ) ) . '#mydl-yours' );
		exit;
	}

	/**
	 * Delete a custom template.
	 */
	public static function handle_delete() {
		if ( ! MYDL_Permissions::can( 'mydl_manage_templates' ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'myboardroomvault' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'mydl_delete_template' );
		MYDL_Templates::delete_custom( isset( $_POST['mydl_id'] ) ? sanitize_key( wp_unslash( $_POST['mydl_id'] ) ) : '' );
		wp_safe_redirect( self::url( array( 'mydl_done' => 'deleted' ) ) . '#mydl-yours' );
		exit;
	}

	/**
	 * Messages after actions, including the "next steps" note on a new draft.
	 */
	public static function notices() {
		$screen = get_current_screen();
		$result = MYDL_Admin::signed_args( array( 'mydl_created', 'mydl_error', 'mydl_done' ) );
		if ( $screen && MYDL_Post_Types::DOCUMENT === $screen->post_type && 'post' === $screen->base && '' !== $result['mydl_created'] ) {
			echo '<div class="notice notice-success mydl-next-steps"><p><strong>' . esc_html__( 'Your draft is ready.', 'myboardroomvault' ) . '</strong> ' . esc_html__( 'Next: click "Edit in Word" and make your changes. Save the file, drop it into the upload box below, then click Publish when it is ready to share.', 'myboardroomvault' ) . '</p></div>';
		}
		if ( ! $screen || false === strpos( (string) $screen->id, 'mydl-templates' ) ) {
			return;
		}
		$errors = array(
			'create'       => __( 'The document could not be created. Check Library Health for storage problems.', 'myboardroomvault' ),
			'meeting'      => __( 'The meeting could not be created. Give it a name and a date.', 'myboardroomvault' ),
			'mydl_upload'  => __( 'Choose a Word file to upload.', 'myboardroomvault' ),
			'mydl_type'    => __( 'Templates must be Word (.docx) files up to 10 MB.', 'myboardroomvault' ),
			'mydl_storage' => __( 'The template could not be saved. Check Library Health for storage problems.', 'myboardroomvault' ),
		);
		$done   = array(
			'uploaded' => __( 'Your template was added.', 'myboardroomvault' ),
			'deleted'  => __( 'The template was removed.', 'myboardroomvault' ),
		);
		$error  = sanitize_key( $result['mydl_error'] );
		$ok     = sanitize_key( $result['mydl_done'] );
		if ( isset( $errors[ $error ] ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html( $errors[ $error ] ) . '</p></div>';
		}
		if ( isset( $done[ $ok ] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $done[ $ok ] ) . '</p></div>';
		}
	}

	/**
	 * Small drawing of a page, varied by kind of template.
	 *
	 * @param string $group meetings|forms|letters|custom.
	 * @return string SVG.
	 */
	private static function thumb( $group ) {
		$body = array(
			'meetings' => '<rect x="14" y="40" width="72" height="6" rx="1" fill="#E7ECF2"/><path d="M14 54h72M14 62h72M14 70h72M14 78h72M14 86h72M14 94h72" stroke="#E1E7EE"/><path d="M20 58h30M20 66h40M20 74h26M20 82h36M20 90h22" stroke="#9AA8B8" stroke-width="2" stroke-linecap="round"/>',
			'forms'    => '<rect x="14" y="40" width="72" height="22" rx="1" fill="none" stroke="#C9D2DD"/><path d="M14 47h72M14 54h72M34 40v22" stroke="#C9D2DD"/><path d="M16 70h6v6h-6zM38 70h6v6h-6zM60 70h6v6h-6zM16 80h6v6h-6zM38 80h6v6h-6z" fill="none" stroke="#5B6B80"/><path d="M14 102h30M56 102h30" stroke="#9AA8B8"/>',
			'letters'  => '<path d="M14 40h20M14 45h24M14 50h18" stroke="#9AA8B8" stroke-width="2" stroke-linecap="round"/><path d="M14 60h72M14 66h68M14 72h72M14 78h60M14 88h72M14 94h70" stroke="#C9D2DD" stroke-width="2" stroke-linecap="round"/>',
			'custom'   => '<path d="M14 42h72M14 50h64M14 58h72M14 66h56M14 74h72M14 82h48" stroke="#C9D2DD" stroke-width="2" stroke-linecap="round"/>',
		);
		return '<svg class="mydl-tpl-thumb" aria-hidden="true" viewBox="0 0 100 120" width="100" height="120"><rect x="0.5" y="0.5" width="99" height="119" rx="3" fill="#fff" stroke="#D5DDE6"/><path d="M14 14h40" stroke="#0F2C4A" stroke-width="2.5" stroke-linecap="round"/><path d="M14 18.5h72" stroke="#D5DDE6"/><path d="M14 28h50" stroke="#0F2C4A" stroke-width="5" stroke-linecap="round"/>' . ( $body[ $group ] ?? $body['custom'] ) . '</svg>';
	}

	/**
	 * Render the screen.
	 */
	public static function render() {
		if ( ! current_user_can( 'edit_pages' ) ) {
			return;
		}
		$view    = MYDL_Admin::signed_args( array( 'use', 'meeting' ) );
		$use     = $view['use'];
		$meeting = absint( $view['meeting'] );
		$all    = MYDL_Templates::registry();
		$custom = MYDL_Templates::custom();

		echo '<div class="wrap mydl-wrap mydl-templates"><h1 class="mydl-page-title">' . esc_html__( 'Templates', 'myboardroomvault' ) . '</h1>';
		echo '<p class="mydl-lead">' . esc_html__( 'Start a document from a professional template. It is filled in with your organization name and, for meeting templates, the meeting’s date, time and place. You create a draft here, finish it in Word, and publish it when it’s ready.', 'myboardroomvault' ) . '</p>';
		if ( '' === trim( (string) get_option( 'mydl_org_name', '' ) ) && current_user_can( 'manage_options' ) ) {
			/* translators: %s: organization name currently used. */
			echo '<p class="mydl-template-tip">' . esc_html( sprintf( __( 'Templates will say "%s" at the top.', 'myboardroomvault' ), MYDL_Plugin::org_name() ) ) . ' <a href="' . esc_url( admin_url( MYDL_Admin::MENU . '&page=mydl-settings' ) ) . '">' . esc_html__( 'Set your organization name', 'myboardroomvault' ) . '</a></p>';
		}

		list( $type, $key ) = array_pad( explode( ':', $use, 2 ), 2, '' );
		if ( ( 'builtin' === $type && isset( $all[ $key ] ) ) || ( 'custom' === $type && isset( $custom[ $key ] ) ) ) {
			self::create_form( $type, $key, $meeting );
		}

		foreach ( MYDL_Templates::groups() as $group => $label ) {
			echo '<h2 class="mydl-tpl-group">' . esc_html( $label ) . '</h2><ul class="mydl-tpl-grid">';
			foreach ( $all as $tkey => $template ) {
				if ( $group !== $template['group'] ) {
					continue;
				}
				self::card( 'builtin:' . $tkey, $template['name'], $template['description'], $group, MYDL_Templates::url( $tkey ), '' );
			}
			echo '</ul>';
		}

		echo '<h2 class="mydl-tpl-group" id="mydl-yours">' . esc_html__( 'Your templates', 'myboardroomvault' ) . '</h2><ul class="mydl-tpl-grid">';
		$can_manage = MYDL_Permissions::can( 'mydl_manage_templates' );
		foreach ( $custom as $id => $template ) {
			$delete = ! $can_manage ? '' : '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="mydl-tpl-delete">' . wp_nonce_field( 'mydl_delete_template', '_wpnonce', true, false ) . '<input type="hidden" name="action" value="mydl_delete_template"><input type="hidden" name="mydl_id" value="' . esc_attr( $id ) . '"><button type="submit" class="mydl-linkbtn">' . esc_html__( 'Remove', 'myboardroomvault' ) . '</button></form>';
			self::card( 'custom:' . $id, $template['name'], '' !== $template['description'] ? $template['description'] : __( 'Your own Word template.', 'myboardroomvault' ), 'custom', MYDL_Templates::custom_url( $id ), $delete );
		}
		if ( $can_manage ) {
			self::upload_card();
		} elseif ( ! $custom ) {
			echo '<li class="mydl-tpl-card"><span class="mydl-tpl-desc">' . esc_html__( 'Your organization hasn\'t added its own templates yet.', 'myboardroomvault' ) . '</span></li>';
		}
		echo '</ul>';

		echo '</div>';
	}

	/**
	 * One template card.
	 *
	 * @param string $source      Source key.
	 * @param string $name        Name.
	 * @param string $description Description.
	 * @param string $group       Group for the thumbnail.
	 * @param string $preview     Preview file URL.
	 * @param string $extra       Extra HTML (escaped).
	 */
	private static function card( $source, $name, $description, $group, $preview, $extra ) {
		echo wp_kses( '<li class="mydl-tpl-card">' . self::thumb( $group ), MYDL_Plugin::allowed_html() );
		echo '<div class="mydl-tpl-text"><span class="mydl-tpl-name">' . esc_html( $name ) . '</span><span class="mydl-tpl-desc">' . esc_html( $description ) . '</span></div>';
		echo '<div class="mydl-tpl-actions">';
		printf( '<a class="mydl-btn mydl-btn-primary" href="%1$s">%2$s</a>', esc_url( self::url( array( 'use' => $source ) ) . '#mydl-create' ), esc_html__( 'Use template', 'myboardroomvault' ) );
		printf( '<button type="button" class="mydl-btn" data-mydl-preview-docx="%1$s" data-mydl-title="%2$s">%3$s</button>', esc_url( $preview ), esc_attr( $name ), esc_html__( 'Preview', 'myboardroomvault' ) );
		echo wp_kses( $extra, MYDL_Plugin::allowed_html() );
		echo '</div></li>';
	}

	/**
	 * Card for adding a custom template.
	 */
	private static function upload_card() {
		echo '<li class="mydl-tpl-card mydl-tpl-upload"><form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'mydl_upload_template' );
		echo '<input type="hidden" name="action" value="mydl_upload_template">';
		echo '<span class="mydl-tpl-name">' . esc_html__( 'Add your own template', 'myboardroomvault' ) . '</span>';
		echo '<span class="mydl-tpl-desc">' . esc_html__( 'Upload a Word file your board already uses, such as a letterhead or a standard form.', 'myboardroomvault' ) . '</span>';
		echo '<p class="mydl-field"><label for="mydl_name">' . esc_html__( 'Name', 'myboardroomvault' ) . '</label><input type="text" id="mydl_name" name="mydl_name" maxlength="100"></p>';
		echo '<p class="mydl-field"><label for="mydl_description">' . esc_html__( 'Description (optional)', 'myboardroomvault' ) . '</label><input type="text" id="mydl_description" name="mydl_description" maxlength="200"></p>';
		echo '<p class="mydl-field"><label for="mydl_template_file">' . esc_html__( 'Word file (.docx)', 'myboardroomvault' ) . '</label><input type="file" id="mydl_template_file" name="mydl_template_file" accept=".docx" required></p>';
		echo '<details class="mydl-dev"><summary>' . esc_html__( 'Fill in details automatically', 'myboardroomvault' ) . '</summary><p>' . esc_html__( 'Type any of these in your Word file and they are replaced when a document is created. Type each one in a single go so Word keeps it together.', 'myboardroomvault' ) . '</p><ul>';
		foreach ( MYDL_Templates::merge_fields() as $field => $label ) {
			echo '<li><code>' . esc_html( $field ) . '</code> ' . esc_html( $label ) . '</li>';
		}
		echo '</ul></details>';
		echo '<p><button type="submit" class="mydl-btn mydl-btn-primary">' . esc_html__( 'Add template', 'myboardroomvault' ) . '</button></p></form></li>';
	}

	/**
	 * Fields for creating a meeting together with the document.
	 *
	 * @param string $template Template name (for the hint).
	 */
	private static function new_meeting_fields( $template ) {
		echo '<fieldset class="mydl-new-meeting" data-mydl-new-meeting><legend>' . esc_html__( 'New meeting', 'myboardroomvault' ) . '</legend><div class="mydl-tpl-form">';
		echo '<p class="mydl-field"><label for="mydl_new_title">' . esc_html__( 'Meeting name', 'myboardroomvault' ) . '</label><input type="text" id="mydl_new_title" name="mydl_new_title" maxlength="200" placeholder="' . esc_attr__( 'For example: November Board Meeting', 'myboardroomvault' ) . '"></p>';
		echo '<p class="mydl-field"><label for="mydl_new_date">' . esc_html__( 'Date', 'myboardroomvault' ) . '</label><input type="date" id="mydl_new_date" name="mydl_new_date"></p>';
		echo '<p class="mydl-field"><label for="mydl_new_time">' . esc_html__( 'Start time', 'myboardroomvault' ) . '</label><input type="time" id="mydl_new_time" name="mydl_new_time"></p>';
		echo '<p class="mydl-field"><label for="mydl_new_location">' . esc_html__( 'Location', 'myboardroomvault' ) . '</label><input type="text" id="mydl_new_location" name="mydl_new_location" maxlength="200" placeholder="' . esc_attr__( 'Clubhouse, address, or video link', 'myboardroomvault' ) . '"></p>';
		$types = MYDL_Meetings::types();
		if ( $types ) {
			echo '<p class="mydl-field"><label for="mydl_new_type">' . esc_html__( 'Type of meeting', 'myboardroomvault' ) . '</label><select id="mydl_new_type" name="mydl_new_type"><option value="">' . esc_html__( 'None', 'myboardroomvault' ) . '</option>';
			foreach ( $types as $term ) {
				printf( '<option value="%1$d">%2$s</option>', (int) $term->term_id, esc_html( $term->name ) );
			}
			echo '</select></p>';
		}
		echo '</div><p class="mydl-field-hint">' . esc_html__( 'The meeting is created and shown with your other meetings. You can change its details later under Meetings.', 'myboardroomvault' ) . '</p></fieldset>';
	}

	/**
	 * Panel for creating a draft from the chosen template.
	 *
	 * @param string $type    builtin|custom.
	 * @param string $key     Template key.
	 * @param int    $meeting Pre-selected meeting.
	 */
	private static function create_form( $type, $key, $meeting ) {
		$all      = MYDL_Templates::registry();
		$custom   = MYDL_Templates::custom();
		$name     = 'builtin' === $type ? $all[ $key ]['name'] : $custom[ $key ]['name'];
		$meetings = 'custom' === $type || $all[ $key ]['meeting'];
		$default  = $name;
		if ( $meeting && MYDL_Post_Types::MEETING === get_post_type( $meeting ) ) {
			$default = get_the_title( $meeting ) . ' ' . $name;
		} else {
			$meeting = 0;
		}

		echo '<section class="mydl-card-panel mydl-pad mydl-tpl-create" id="mydl-create">';
		/* translators: %s: template name. */
		echo '<h2>' . esc_html( sprintf( __( 'New document from the %s template', 'myboardroomvault' ), $name ) ) . '</h2>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'mydl_create_from_template' );
		echo '<input type="hidden" name="action" value="mydl_create_from_template"><input type="hidden" name="mydl_source" value="' . esc_attr( $type . ':' . $key ) . '">';
		echo '<div class="mydl-tpl-form">';
		if ( $meetings ) {
			echo '<p class="mydl-field"><label for="mydl_meeting_pick">' . esc_html__( 'Meeting', 'myboardroomvault' ) . '</label><select id="mydl_meeting_pick" name="mydl_meeting_id" data-mydl-template-name="' . esc_attr( $name ) . '"><option value="0">' . esc_html__( 'Not for a particular meeting', 'myboardroomvault' ) . '</option>';
			$list = MYDL_Permissions::attachable_meetings();
			foreach ( $list as $item ) {
				$date = (string) get_post_meta( $item->ID, '_mydl_meeting_date', true );
				printf( '<option value="%1$d" data-title="%4$s"%2$s>%3$s</option>', (int) $item->ID, selected( $meeting, $item->ID, false ), esc_html( ( $date ? MYDL_Library::format_date( $date ) . ' – ' : '' ) . get_the_title( $item ) ), esc_attr( get_the_title( $item ) ) );
			}
			echo '<option value="new"' . selected( ! $list && 'builtin' === $type, true, false ) . '>' . esc_html__( '+ New meeting…', 'myboardroomvault' ) . '</option>';
			echo '</select><span class="mydl-field-hint">' . esc_html__( 'Fills in the meeting’s date, time and place, and posts the document to that meeting.', 'myboardroomvault' ) . '</span></p>';
		}
		echo '</div>';
		if ( $meetings ) {
			self::new_meeting_fields( $name );
		}
		echo '<div class="mydl-tpl-form">';
		echo '<p class="mydl-field"><label for="mydl_title_pick">' . esc_html__( 'Document title', 'myboardroomvault' ) . '</label><input type="text" id="mydl_title_pick" name="mydl_title" value="' . esc_attr( $default ) . '" required maxlength="200"></p>';
		$cats = get_terms(
			array(
				'taxonomy'   => MYDL_Post_Types::CATEGORY,
				'hide_empty' => false,
			)
		);
		if ( is_array( $cats ) && $cats ) {
			echo '<p class="mydl-field"><label for="mydl_category_pick">' . esc_html__( 'Category (optional)', 'myboardroomvault' ) . '</label><select id="mydl_category_pick" name="mydl_category"><option value="0">' . esc_html__( 'None', 'myboardroomvault' ) . '</option>';
			foreach ( $cats as $cat ) {
				printf( '<option value="%1$d">%2$s</option>', (int) $cat->term_id, esc_html( $cat->name ) );
			}
			echo '</select></p>';
		}
		echo '</div><p class="mydl-tpl-submit"><button type="submit" class="mydl-btn mydl-btn-primary">' . esc_html__( 'Create draft', 'myboardroomvault' ) . '</button> <a class="mydl-btn" href="' . esc_url( self::url() ) . '">' . esc_html__( 'Cancel', 'myboardroomvault' ) . '</a></p>';
		echo '<p class="description">' . esc_html__( 'The draft is not shown on your website until you publish it. Templates are a starting point; check your governing documents and state law for any requirements.', 'myboardroomvault' ) . '</p>';
		echo '</form></section>';
	}
}
