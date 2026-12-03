<?php
/**
 * Creating and updating meetings outside the classic editor (templates screen, portal).
 *
 * @package MyBoardroomVault
 */

defined( 'ABSPATH' ) || exit;

/**
 * Meeting records.
 */
class MYDL_Meetings {

	/**
	 * Read just the meeting fields from the submitted form, each sanitized as it is read.
	 * The form's nonce is checked here as well as by the caller, which also checks permission.
	 *
	 * @param string $prefix       Field name prefix (mydl_meeting_ or mydl_new_).
	 * @param string $nonce_action Nonce action of the submitted form.
	 * @return array
	 */
	public static function fields_from_post( $prefix, $nonce_action ) {
		if ( ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), $nonce_action ) ) {
			wp_die( esc_html__( 'This form has expired. Go back, reload the page and try again.', 'myboardroomvault' ), '', array( 'response' => 403 ) );
		}
		$text = array();
		foreach ( array( 'title', 'date', 'time', 'location', 'type', 'access', 'status' ) as $key ) {
			$name         = $prefix . $key;
			$text[ $key ] = isset( $_POST[ $name ] ) && is_scalar( $_POST[ $name ] ) ? sanitize_text_field( wp_unslash( $_POST[ $name ] ) ) : '';
		}
		$roles = isset( $_POST[ $prefix . 'roles' ] ) && is_array( $_POST[ $prefix . 'roles' ] ) ? array_map( 'sanitize_key', wp_unslash( $_POST[ $prefix . 'roles' ] ) ) : array();
		return array(
			'title'    => $text['title'],
			'date'     => $text['date'],
			'time'     => $text['time'],
			'location' => $text['location'],
			'type'     => $text['type'],
			'access'   => sanitize_key( $text['access'] ),
			'roles'    => $roles,
			'status'   => sanitize_key( $text['status'] ),
		);
	}

	/**
	 * Create or update a meeting.
	 *
	 * @param array $f  Fields from fields_from_post().
	 * @param int   $id Meeting ID to update, or 0 to create.
	 * @return int|WP_Error Meeting ID.
	 */
	public static function save( $f, $id = 0 ) {
		$title = trim( sanitize_text_field( $f['title'] ) );
		$date  = sanitize_text_field( $f['date'] );
		if ( '' === $title ) {
			return new WP_Error( 'mydl_meeting', __( 'Give the meeting a name.', 'myboardroomvault' ) );
		}
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
			return new WP_Error( 'mydl_meeting', __( 'Choose the meeting date.', 'myboardroomvault' ) );
		}
		$status = 'draft' === $f['status'] ? 'draft' : 'publish';
		$args   = array(
			'post_type'   => MYDL_Post_Types::MEETING,
			'post_title'  => $title,
			'post_status' => $status,
		);
		if ( $id ) {
			$args['ID'] = (int) $id;
			$result     = wp_update_post( $args, true );
		} else {
			$result = wp_insert_post( $args, true );
		}
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$id   = (int) $result;
		$time = sanitize_text_field( $f['time'] );
		update_post_meta( $id, '_mydl_meeting_date', $date );
		update_post_meta( $id, '_mydl_meeting_time', preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $time ) ? $time : '' );
		update_post_meta( $id, '_mydl_meeting_location', mb_substr( sanitize_text_field( $f['location'] ), 0, 200 ) );
		if ( '' !== $f['access'] ) {
			$level = MYDL_Access::sanitize_level( sanitize_key( $f['access'] ) );
			update_post_meta( $id, '_mydl_access', $level );
			update_post_meta( $id, '_mydl_roles', 'roles' === $level ? MYDL_Access::sanitize_roles( $f['roles'] ) : array() );
		} elseif ( ! metadata_exists( 'post', $id, '_mydl_access' ) ) {
			update_post_meta( $id, '_mydl_access', 'inherit' );
		}
		$type = absint( $f['type'] );
		if ( $type && term_exists( $type, MYDL_Post_Types::MEETING_TYPE ) ) {
			wp_set_object_terms( $id, array( $type ), MYDL_Post_Types::MEETING_TYPE );
		} elseif ( '' !== $f['type'] ) {
			wp_set_object_terms( $id, array(), MYDL_Post_Types::MEETING_TYPE );
		}
		return $id;
	}

	/**
	 * Meeting types for a select menu.
	 *
	 * @return WP_Term[]
	 */
	public static function types() {
		$terms = get_terms(
			array(
				'taxonomy'   => MYDL_Post_Types::MEETING_TYPE,
				'hide_empty' => false,
			)
		);
		return is_array( $terms ) ? $terms : array();
	}
}
