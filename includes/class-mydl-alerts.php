<?php
/**
 * Email alerts when documents are published.
 *
 * @package MyBoardroomVault
 */

defined( 'ABSPATH' ) || exit;

/**
 * Tells members who opted in that a new document they can see was posted.
 */
class MYDL_Alerts {

	/**
	 * Hook in.
	 */
	public static function init() {
		add_action( 'transition_post_status', array( __CLASS__, 'on_status' ), 10, 3 );
		add_action( 'mydl_send_alerts', array( __CLASS__, 'send' ) );
	}

	/**
	 * Queue alerts when a document is published for the first time.
	 *
	 * @param string  $new  New status.
	 * @param string  $old  Old status.
	 * @param WP_Post $post Post.
	 */
	public static function on_status( $new, $old, $post ) {
		if ( 'publish' !== $new || 'publish' === $old || MYDL_Post_Types::DOCUMENT !== $post->post_type ) {
			return;
		}
		if ( get_post_meta( $post->ID, '_mydl_alerted', true ) ) {
			return; // Already announced once; unpublishing and republishing doesn't email everyone again.
		}
		update_post_meta( $post->ID, '_mydl_alerted', time() );
		if ( ! wp_next_scheduled( 'mydl_send_alerts', array( (int) $post->ID ) ) ) {
			wp_schedule_single_event( time() + 120, 'mydl_send_alerts', array( (int) $post->ID ) );
		}
	}

	/**
	 * Send the alerts for one document.
	 *
	 * @param int $doc_id Document ID.
	 */
	public static function send( $doc_id ) {
		$doc = get_post( (int) $doc_id );
		if ( ! $doc || 'publish' !== $doc->post_status ) {
			return;
		}
		$users  = get_users(
			array(
				'meta_key'   => 'mydl_alerts', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Opted-in members only.
				'meta_value' => '1', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Opted-in members only.
				'number'     => 1000,
			)
		);
		$before = get_current_user_id();
		$base   = MYDL_Portal::page_id() ? (string) get_permalink( MYDL_Portal::page_id() ) : ( (int) get_option( 'mydl_page_id' ) ? (string) get_permalink( (int) get_option( 'mydl_page_id' ) ) : home_url( '/' ) );
		$title  = wp_strip_all_tags( get_the_title( $doc ) );
		foreach ( $users as $user ) {
			if ( ! user_can( $user, 'mydl_get_alerts' ) && ! user_can( $user, 'manage_options' ) ) {
				continue;
			}
			wp_set_current_user( $user->ID );
			$allowed = MYDL_Access::can_view( $doc->ID );
			if ( $allowed ) {
				/* translators: %s: document title. */
				$subject = sprintf( __( 'New document: %s', 'myboardroomvault' ), $title );
				/* translators: %s: document title. */
				$body = sprintf( __( 'A new document was posted: %s', 'myboardroomvault' ), $title ) . "\n\n" . __( 'Open the portal to view it:', 'myboardroomvault' ) . "\n" . $base . "\n\n" . __( 'You are getting this because you asked for email alerts. You can turn them off in My profile.', 'myboardroomvault' );
				MYDL_Forms::mail( $user->user_email, $subject, $body );
			}
		}
		wp_set_current_user( $before );
	}
}
