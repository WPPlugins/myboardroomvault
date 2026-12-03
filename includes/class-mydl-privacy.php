<?php
/**
 * WordPress privacy tools integration.
 *
 * @package MyBoardroomVault
 */

defined( 'ABSPATH' ) || exit;

/**
 * Personal data: who uploaded each file version, and the requests members send through the portal.
 */
class MYDL_Privacy {

	/**
	 * Hook in.
	 */
	public static function init() {
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'register_eraser' ) );
		add_action( 'admin_init', array( __CLASS__, 'policy_text' ) );
	}

	/**
	 * Suggested privacy policy text.
	 */
	public static function policy_text() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		wp_add_privacy_policy_content(
			'MyBoardroomVault',
			wp_kses_post( wpautop( __( 'Our document library records which logged-in user uploaded each document file, and counts how many times each document is opened. Download counts are totals and are not linked to individual visitors. When you send a request through the member portal (for example an architectural or records request), we keep what you entered, any files you attached and the messages about it, so the board can review it and keep a record of its decision. If you turn on email alerts, we store that choice with your account. We record when you last signed in, so the board can see who hasn’t used the portal yet.', 'myboardroomvault' ) ) )
		);
	}

	/**
	 * Register exporter.
	 *
	 * @param array $exporters Exporters.
	 * @return array
	 */
	public static function register_exporter( $exporters ) {
		$exporters['myboardroomvault']          = array(
			'exporter_friendly_name' => __( 'MyBoardroomVault uploads', 'myboardroomvault' ),
			'callback'               => array( __CLASS__, 'export' ),
		);
		$exporters['myboardroomvault-requests'] = array(
			'exporter_friendly_name' => __( 'MyBoardroomVault requests', 'myboardroomvault' ),
			'callback'               => array( __CLASS__, 'export_requests' ),
		);
		return $exporters;
	}

	/**
	 * Register eraser.
	 *
	 * @param array $erasers Erasers.
	 * @return array
	 */
	public static function register_eraser( $erasers ) {
		$erasers['myboardroomvault']          = array(
			'eraser_friendly_name' => __( 'MyBoardroomVault uploads', 'myboardroomvault' ),
			'callback'             => array( __CLASS__, 'erase' ),
		);
		$erasers['myboardroomvault-requests'] = array(
			'eraser_friendly_name' => __( 'MyBoardroomVault requests', 'myboardroomvault' ),
			'callback'             => array( __CLASS__, 'erase_requests' ),
		);
		return $erasers;
	}

	/**
	 * Documents with at least one version uploaded by this user.
	 *
	 * @param int $user_id User ID.
	 * @param int $page    Page.
	 * @return array{ids:int[],more:bool}
	 */
	private static function find( $user_id, $page ) {
		$per_page = 50;
		$query    = new WP_Query(
			array(
				'post_type'      => MYDL_Post_Types::DOCUMENT,
				'post_status'    => array_keys( get_post_stati() ),
				'posts_per_page' => $per_page,
				'paged'          => max( 1, (int) $page ),
				'fields'         => 'ids',
				'no_found_rows'  => false,
			)
		);
		$ids      = array();
		foreach ( $query->posts as $id ) {
			foreach ( MYDL_Storage::versions( $id ) as $version ) {
				if ( (int) ( $version['user'] ?? 0 ) === (int) $user_id ) {
					$ids[] = (int) $id;
					break;
				}
			}
		}
		return array(
			'ids'  => $ids,
			'more' => $query->max_num_pages > $page,
		);
	}

	/**
	 * Export callback.
	 *
	 * @param string $email Email address.
	 * @param int    $page  Page.
	 * @return array
	 */
	public static function export( $email, $page = 1 ) {
		$user = get_user_by( 'email', $email );
		if ( ! $user ) {
			return array(
				'data' => array(),
				'done' => true,
			);
		}
		$found = self::find( $user->ID, $page );
		$data  = array();
		$last  = (int) get_user_meta( $user->ID, 'mydl_last_login', true );
		if ( 1 === (int) $page && $last ) {
			$data[] = array(
				'group_id'    => 'myboardroomvault-account',
				'group_label' => __( 'Portal account', 'myboardroomvault' ),
				'item_id'     => 'mydl-account-' . $user->ID,
				'data'        => array(
					array(
						'name'  => __( 'Last signed in', 'myboardroomvault' ),
						'value' => wp_date( 'Y-m-d H:i', $last ),
					),
				),
			);
		}
		foreach ( $found['ids'] as $id ) {
			$data[] = array(
				'group_id'    => 'myboardroomvault',
				'group_label' => __( 'Document library uploads', 'myboardroomvault' ),
				'item_id'     => 'mydl-document-' . $id,
				'data'        => array(
					array(
						'name'  => __( 'Document', 'myboardroomvault' ),
						'value' => get_the_title( $id ),
					),
				),
			);
		}
		return array(
			'data' => $data,
			'done' => ! $found['more'],
		);
	}

	/**
	 * Erase callback: removes the uploader link, keeps the documents.
	 *
	 * @param string $email Email address.
	 * @param int    $page  Page.
	 * @return array
	 */
	public static function erase( $email, $page = 1 ) {
		$user    = get_user_by( 'email', $email );
		$removed = false;
		$more    = false;
		if ( $user ) {
			$found = self::find( $user->ID, $page );
			$more  = $found['more'];
			foreach ( $found['ids'] as $id ) {
				$versions = MYDL_Storage::versions( $id );
				foreach ( $versions as $i => $version ) {
					if ( (int) ( $version['user'] ?? 0 ) === (int) $user->ID ) {
						$versions[ $i ]['user'] = 0;
						$removed                = true;
					}
				}
				update_post_meta( $id, '_mydl_versions', $versions );
			}
		}
		return array(
			'items_removed'  => $removed,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => ! $more,
		);
	}

	/**
	 * Requests a person sent.
	 *
	 * @param int $user_id User ID.
	 * @param int $page    Page.
	 * @return array{posts:WP_Post[],more:bool}
	 */
	private static function find_requests( $user_id, $page ) {
		$query = new WP_Query(
			array(
				'post_type'      => MYDL_Forms::TYPE,
				'post_status'    => 'any',
				'author'         => (int) $user_id,
				'posts_per_page' => 20,
				'paged'          => max( 1, (int) $page ),
			)
		);
		return array(
			'posts' => $query->posts,
			'more'  => $query->max_num_pages > $page,
		);
	}

	/**
	 * Export a person's requests, their answers and their own messages.
	 *
	 * @param string $email Email address.
	 * @param int    $page  Page.
	 * @return array
	 */
	public static function export_requests( $email, $page = 1 ) {
		$user = get_user_by( 'email', $email );
		if ( ! $user ) {
			return array(
				'data' => array(),
				'done' => true,
			);
		}
		$found    = self::find_requests( $user->ID, $page );
		$forms    = MYDL_Forms::definitions();
		$statuses = MYDL_Forms::statuses();
		$data     = array();
		foreach ( $found['posts'] as $post ) {
			$type   = (string) get_post_meta( $post->ID, '_mydl_form', true );
			$status = (string) get_post_meta( $post->ID, '_mydl_status', true );
			$rows   = array(
				array(
					'name'  => __( 'Form', 'myboardroomvault' ),
					'value' => $forms[ $type ]['name'] ?? $type,
				),
				array(
					'name'  => __( 'Sent', 'myboardroomvault' ),
					'value' => get_the_date( 'Y-m-d H:i', $post ),
				),
				array(
					'name'  => __( 'Status', 'myboardroomvault' ),
					'value' => $statuses[ $status ] ?? $status,
				),
			);
			foreach ( (array) get_post_meta( $post->ID, '_mydl_fields', true ) as $label => $value ) {
				if ( '' !== trim( (string) $value ) ) {
					$rows[] = array(
						'name'  => (string) $label,
						'value' => (string) $value,
					);
				}
			}
			foreach ( (array) get_post_meta( $post->ID, '_mydl_files', true ) as $file ) {
				$rows[] = array(
					'name'  => __( 'Attachment', 'myboardroomvault' ),
					'value' => is_array( $file ) ? (string) ( $file['name'] ?? '' ) : '',
				);
			}
			foreach ( (array) get_post_meta( $post->ID, '_mydl_history', true ) as $entry ) {
				if ( is_array( $entry ) && (int) ( $entry['user'] ?? 0 ) === (int) $user->ID && '' !== (string) ( $entry['message'] ?? '' ) ) {
					$rows[] = array(
						/* translators: %s: date. */
						'name'  => sprintf( __( 'Your message (%s)', 'myboardroomvault' ), wp_date( 'Y-m-d H:i', (int) ( $entry['time'] ?? 0 ) ) ),
						'value' => (string) $entry['message'],
					);
				}
			}
			$data[] = array(
				'group_id'    => 'myboardroomvault-requests',
				'group_label' => __( 'Portal requests', 'myboardroomvault' ),
				'item_id'     => 'mydl-request-' . $post->ID,
				'data'        => $rows,
			);
		}
		return array(
			'data' => $data,
			'done' => ! $found['more'],
		);
	}

	/**
	 * Erase a person's requests.
	 *
	 * Open requests are deleted with their attachments. Requests the board has already decided
	 * are kept, because an association needs a record of its decisions (for example an approved
	 * architectural change); the site owner can delete those by hand if they choose.
	 *
	 * @param string $email Email address.
	 * @param int    $page  Page.
	 * @return array
	 */
	public static function erase_requests( $email, $page = 1 ) {
		$user     = get_user_by( 'email', $email );
		$removed  = false;
		$retained = false;
		$messages = array();
		if ( ! $user ) {
			return array(
				'items_removed'  => false,
				'items_retained' => false,
				'messages'       => array(),
				'done'           => true,
			);
		}
		$decided = array( 'approved', 'conditions', 'denied', 'completed' );
		$base    = array(
			'post_type'   => MYDL_Forms::TYPE,
			'post_status' => 'any',
			'author'      => (int) $user->ID,
			'fields'      => 'ids',
		);
		// Deleting shifts later pages forward, so each pass takes the first open batch.
		$open = get_posts(
			$base + array(
				'posts_per_page' => 20,
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Privacy erasure, run rarely.
					array(
						'key'     => '_mydl_status',
						'value'   => $decided,
						'compare' => 'NOT IN',
					),
				),
			)
		);
		foreach ( $open as $id ) {
			wp_delete_post( (int) $id, true );
			$removed = true;
		}
		$more = 20 === count( $open );
		if ( ! $more ) {
			$kept = get_posts(
				$base + array(
					'posts_per_page' => 1,
					'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Privacy erasure, run rarely.
						array(
							'key'     => '_mydl_status',
							'value'   => $decided,
							'compare' => 'IN',
						),
					),
				)
			);
			if ( $kept ) {
				$retained   = true;
				$messages[] = __( 'Requests the board has already decided were kept as association records. If they are no longer needed, an administrator can open each one from the portal Inbox and choose Delete this request.', 'myboardroomvault' );
			}
		}
		return array(
			'items_removed'  => $removed,
			'items_retained' => $retained,
			'messages'       => $messages,
			'done'           => ! $more,
		);
	}
}
