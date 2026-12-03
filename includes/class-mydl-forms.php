<?php
/**
 * Web forms members send through the portal (architectural change, records request),
 * and the inbox where reviewers respond.
 *
 * @package MyBoardroomVault
 */

defined( 'ABSPATH' ) || exit;

/**
 * Requests and the review inbox.
 */
class MYDL_Forms {

	/** Post type for submitted requests. */
	const TYPE = 'mydl_request';

	/**
	 * Hook in.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'parse_request', array( __CLASS__, 'maybe_serve' ) );
		add_action( 'admin_post_mydl_portal_form_submit', array( __CLASS__, 'handle_submit' ) );
		add_action( 'admin_post_mydl_portal_request_update', array( __CLASS__, 'handle_update' ) );
		add_action( 'admin_post_mydl_portal_request_delete', array( __CLASS__, 'handle_delete' ) );
		add_action( 'before_delete_post', array( __CLASS__, 'delete_files' ) );
	}

	/**
	 * Register the private post type that stores requests.
	 */
	public static function register() {
		register_post_type(
			self::TYPE,
			array(
				'labels'              => array(
					'name'          => __( 'Requests', 'myboardroomvault' ),
					'singular_name' => __( 'Request', 'myboardroomvault' ),
				),
				'public'              => false,
				'publicly_queryable'  => false,
				'exclude_from_search' => true,
				'show_ui'             => false,
				'show_in_rest'        => false,
				'capability_type'     => 'page',
				'map_meta_cap'        => true,
				'supports'            => array( 'title' ),
				'rewrite'             => false,
				'query_var'           => false,
			)
		);
	}

	/**
	 * Request statuses.
	 *
	 * @return array<string,string>
	 */
	public static function statuses() {
		return array(
			'new'        => __( 'New', 'myboardroomvault' ),
			'review'     => __( 'In review', 'myboardroomvault' ),
			'info'       => __( 'More information needed', 'myboardroomvault' ),
			'approved'   => __( 'Approved', 'myboardroomvault' ),
			'conditions' => __( 'Approved with conditions', 'myboardroomvault' ),
			'denied'     => __( 'Denied', 'myboardroomvault' ),
			'completed'  => __( 'Completed', 'myboardroomvault' ),
		);
	}

	/**
	 * The forms members can send.
	 *
	 * @return array<string,array>
	 */
	public static function definitions() {
		return array(
			'architectural' => array(
				'name'        => __( 'Architectural change request', 'myboardroomvault' ),
				'description' => __( 'Ask for approval before changing the outside of your home, such as a fence, paint color or patio.', 'myboardroomvault' ),
				'title'       => 'address',
				'fields'      => array(
					'address'     => array( __( 'Property address', 'myboardroomvault' ), 'text', true ),
					'phone'       => array( __( 'Phone', 'myboardroomvault' ), 'tel', false ),
					'project'     => array( __( 'Type of project', 'myboardroomvault' ), 'checks', true, array( __( 'Fence or wall', 'myboardroomvault' ), __( 'Exterior paint', 'myboardroomvault' ), __( 'Roof', 'myboardroomvault' ), __( 'Windows or doors', 'myboardroomvault' ), __( 'Deck or patio', 'myboardroomvault' ), __( 'Landscaping', 'myboardroomvault' ), __( 'Addition or structure', 'myboardroomvault' ), __( 'Solar panels', 'myboardroomvault' ), __( 'Other', 'myboardroomvault' ) ) ),
					'description' => array( __( 'What you plan to do', 'myboardroomvault' ), 'textarea', true ),
					'materials'   => array( __( 'Materials and colors', 'myboardroomvault' ), 'textarea', false ),
					'contractor'  => array( __( 'Contractor', 'myboardroomvault' ), 'text', false ),
					'start'       => array( __( 'Planned start', 'myboardroomvault' ), 'date', false ),
					'finish'      => array( __( 'Planned finish', 'myboardroomvault' ), 'date', false ),
					'files'       => array( __( 'Plans, drawings or photos', 'myboardroomvault' ), 'files', false ),
					'agree'       => array( __( 'I understand that work may not begin until I receive written approval, and that approval does not replace any required permits.', 'myboardroomvault' ), 'agree', true ),
				),
			),
			'records'       => array(
				'name'        => __( 'Records request', 'myboardroomvault' ),
				'description' => __( 'Ask to see or receive copies of association records that aren’t already in the library.', 'myboardroomvault' ),
				'title'       => 'address',
				'fields'      => array(
					'address'  => array( __( 'Property address', 'myboardroomvault' ), 'text', true ),
					'phone'    => array( __( 'Phone', 'myboardroomvault' ), 'tel', false ),
					'records'  => array( __( 'Records requested', 'myboardroomvault' ), 'checks', true, array( __( 'Governing documents', 'myboardroomvault' ), __( 'Rules and policies', 'myboardroomvault' ), __( 'Board meeting minutes', 'myboardroomvault' ), __( 'Annual budget', 'myboardroomvault' ), __( 'Financial statements', 'myboardroomvault' ), __( 'Reserve study', 'myboardroomvault' ), __( 'Contracts', 'myboardroomvault' ), __( 'Insurance policies', 'myboardroomvault' ), __( 'Other', 'myboardroomvault' ) ) ),
					'details'  => array( __( 'Details and dates', 'myboardroomvault' ), 'textarea', false ),
					'delivery' => array( __( 'How you would like them', 'myboardroomvault' ), 'radio', true, array( __( 'Email', 'myboardroomvault' ), __( 'Paper copies', 'myboardroomvault' ), __( 'Inspect in person', 'myboardroomvault' ) ) ),
					'agree'    => array( __( 'I understand that copies may carry a fee allowed by law and that some records may be withheld.', 'myboardroomvault' ), 'agree', true ),
				),
			),
		);
	}

	/**
	 * Number of new requests (for the inbox badge).
	 *
	 * @return int
	 */
	public static function count_new() {
		$ids = get_posts(
			array(
				'post_type'      => self::TYPE,
				'post_status'    => 'private',
				'posts_per_page' => 99,
				'fields'         => 'ids',
				'meta_key'       => '_mydl_status', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Small private list.
				'meta_value'     => 'new', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Small private list.
			)
		);
		return count( $ids );
	}

	/**
	 * Whether the current user may see a request.
	 *
	 * @param WP_Post|null $post     Request.
	 * @param bool         $reviewer Set to whether they see it as a reviewer.
	 * @return bool
	 */
	private static function can_see( $post, &$reviewer = false ) {
		if ( ! $post || self::TYPE !== $post->post_type || ! is_user_logged_in() ) {
			return false;
		}
		$reviewer = MYDL_Permissions::can( 'mydl_review_forms' );
		return $reviewer || get_current_user_id() === (int) $post->post_author;
	}

	/**
	 * Status pill.
	 *
	 * @param string $status Status key.
	 * @return string
	 */
	private static function pill( $status ) {
		$all   = self::statuses();
		$class = in_array( $status, array( 'approved', 'conditions', 'completed' ), true ) ? 'is-live' : ( 'denied' === $status ? 'is-bad' : ( in_array( $status, array( 'new', 'info' ), true ) ? 'is-draft' : '' ) );
		return '<span class="mydl-p-pill ' . esc_attr( $class ) . '">' . esc_html( $all[ $status ] ?? $status ) . '</span>';
	}

	/*
	---------------------------------------------------------------------
	 * Views.
	 * ------------------------------------------------------------------- */

	/**
	 * Requests tab: forms to start, and my requests.
	 */
	public static function render_requests() {
		if ( ! MYDL_Permissions::can( 'mydl_submit_forms' ) ) {
			echo '<p class="mydl-p-empty">' . esc_html__( 'You can’t send requests.', 'myboardroomvault' ) . '</p>';
			return;
		}
		echo '<div class="mydl-p-head"><div><h2 class="mydl-p-title">' . esc_html__( 'Requests', 'myboardroomvault' ) . '</h2><p class="mydl-p-lead">' . esc_html__( 'Send a request to the board and follow its progress here.', 'myboardroomvault' ) . '</p></div></div>';
		echo '<ul class="mydl-p-tpls">';
		foreach ( self::definitions() as $key => $form ) {
			printf(
				'<li><a href="%1$s"><span class="mydl-p-strong">%2$s</span><span class="mydl-p-muted">%3$s</span></a></li>',
				esc_url(
					MYDL_Portal::url(
						array(
							'mydl_tab' => 'form',
							'type'     => $key,
						)
					)
				),
				esc_html( $form['name'] ),
				esc_html( $form['description'] )
			);
		}
		echo '</ul>';
		$mine = get_posts(
			array(
				'post_type'      => self::TYPE,
				'post_status'    => 'private',
				'author'         => get_current_user_id(),
				'posts_per_page' => 50,
			)
		);
		echo '<section class="mydl-p-panel"><h3 class="mydl-p-h3">' . esc_html__( 'My requests', 'myboardroomvault' ) . '</h3>';
		if ( ! $mine ) {
			echo '<p class="mydl-p-empty">' . esc_html__( 'You haven’t sent any requests yet.', 'myboardroomvault' ) . '</p></section>';
			return;
		}
		self::table( $mine, false );
		echo '</section>';
	}

	/**
	 * Inbox for reviewers.
	 *
	 * @param string $filter Status filter.
	 */
	public static function render_inbox( $filter ) {
		if ( ! MYDL_Permissions::can( 'mydl_review_forms' ) ) {
			echo '<p class="mydl-p-empty">' . esc_html__( 'You can’t review requests.', 'myboardroomvault' ) . '</p>';
			return;
		}
		echo '<div class="mydl-p-head"><div><h2 class="mydl-p-title">' . esc_html__( 'Inbox', 'myboardroomvault' ) . '</h2><p class="mydl-p-lead">' . esc_html__( 'Requests from members. Open one to reply or record a decision; the member is emailed each time you do.', 'myboardroomvault' ) . '</p></div></div>';
		$filters = array(
			'open'    => __( 'Open', 'myboardroomvault' ),
			'decided' => __( 'Decided', 'myboardroomvault' ),
			'all'     => __( 'All', 'myboardroomvault' ),
		);
		$filter  = isset( $filters[ $filter ] ) ? $filter : 'open';
		echo '<nav class="mydl-p-filters">';
		foreach ( $filters as $key => $label ) {
			printf(
				'<a href="%1$s"%2$s>%3$s</a>',
				esc_url(
					MYDL_Portal::url(
						array(
							'mydl_tab' => 'inbox',
							'status'   => $key,
						)
					)
				),
				$key === $filter ? ' class="is-active" aria-current="true"' : '',
				esc_html( $label )
			);
		}
		echo '</nav>';
		$args = array(
			'post_type'      => self::TYPE,
			'post_status'    => 'private',
			'posts_per_page' => 100,
		);
		if ( 'all' !== $filter ) {
			$args['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Small private list.
				array(
					'key'     => '_mydl_status',
					'value'   => 'open' === $filter ? array( 'new', 'review', 'info' ) : array( 'approved', 'conditions', 'denied', 'completed' ),
					'compare' => 'IN',
				),
			);
		}
		$posts = get_posts( $args );
		if ( ! $posts ) {
			echo '<p class="mydl-p-empty">' . esc_html__( 'Nothing here. New requests will appear in this list.', 'myboardroomvault' ) . '</p>';
			return;
		}
		self::table( $posts, true );
	}

	/**
	 * Request list.
	 *
	 * @param WP_Post[] $posts    Requests.
	 * @param bool      $reviewer Reviewer view.
	 */
	private static function table( $posts, $reviewer ) {
		$forms = self::definitions();
		echo '<table class="mydl-p-table"><thead><tr><th scope="col">' . esc_html__( 'Request', 'myboardroomvault' ) . '</th>' . ( $reviewer ? '<th scope="col">' . esc_html__( 'From', 'myboardroomvault' ) . '</th>' : '' ) . '<th scope="col">' . esc_html__( 'Sent', 'myboardroomvault' ) . '</th><th scope="col">' . esc_html__( 'Status', 'myboardroomvault' ) . '</th></tr></thead><tbody>';
		foreach ( $posts as $post ) {
			$type   = (string) get_post_meta( $post->ID, '_mydl_form', true );
			$status = (string) get_post_meta( $post->ID, '_mydl_status', true );
			$author = get_userdata( (int) $post->post_author );
			echo '<tr><td><a class="mydl-p-strong" href="' . esc_url(
				MYDL_Portal::url(
					array(
						'mydl_tab' => $reviewer ? 'submission' : 'request',
						'id'       => $post->ID,
					)
				)
			) . '">' . esc_html( $forms[ $type ]['name'] ?? __( 'Request', 'myboardroomvault' ) ) . '</a><span class="mydl-p-muted">' . esc_html( (string) get_post_meta( $post->ID, '_mydl_summary', true ) ) . '</span></td>';
			if ( $reviewer ) {
				echo '<td class="mydl-p-muted-cell">' . esc_html( $author ? $author->display_name : '' ) . '<span class="mydl-p-muted">' . esc_html( $author ? $author->user_email : '' ) . '</span></td>';
			}
			echo wp_kses( '<td class="mydl-p-muted-cell">' . esc_html( get_the_date( '', $post ) ) . '</td><td>' . self::pill( $status ) . '</td></tr>', MYDL_Plugin::allowed_html() );
		}
		echo '</tbody></table>';
	}

	/**
	 * A form to fill in.
	 *
	 * @param string $type Form key.
	 */
	public static function render_form( $type ) {
		$forms = self::definitions();
		if ( ! MYDL_Permissions::can( 'mydl_submit_forms' ) || ! isset( $forms[ $type ] ) ) {
			echo '<p class="mydl-p-empty">' . esc_html__( 'That form isn’t available.', 'myboardroomvault' ) . '</p>';
			return;
		}
		$form = $forms[ $type ];
		$user = wp_get_current_user();
		echo '<div class="mydl-p-head"><div><h2 class="mydl-p-title">' . esc_html( $form['name'] ) . '</h2><p class="mydl-p-lead">' . esc_html( $form['description'] ) . '</p></div><div class="mydl-p-actions"><a class="mydl-button mydl-button-ghost" href="' . esc_url( MYDL_Portal::url( array( 'mydl_tab' => 'forms' ) ) ) . '">' . esc_html__( 'Back to requests', 'myboardroomvault' ) . '</a></div></div>';
		echo wp_kses( MYDL_Portal::form( 'form_submit', true, 'mydl-p-panel mydl-p-webform' ), MYDL_Plugin::allowed_html() );
		echo '<input type="hidden" name="mydl_form" value="' . esc_attr( $type ) . '">';
		/* translators: 1: name, 2: email. */
		echo '<p class="mydl-p-sender">' . esc_html( sprintf( __( 'Sending as %1$s (%2$s).', 'myboardroomvault' ), $user->display_name, $user->user_email ) ) . ' <a href="' . esc_url( MYDL_Portal::url( array( 'mydl_tab' => 'profile' ) ) ) . '">' . esc_html__( 'Change', 'myboardroomvault' ) . '</a></p>';
		foreach ( $form['fields'] as $key => $field ) {
			$name = 'mydl_f_' . $key;
			$req  = ! empty( $field[2] );
			$star = $req ? ' <span class="mydl-p-req" aria-hidden="true">*</span>' : '';
			switch ( $field[1] ) {
				case 'textarea':
					echo wp_kses( '<p class="mydl-p-field"><label for="' . esc_attr( $name ) . '">' . esc_html( $field[0] ) . $star . '</label><textarea id="' . esc_attr( $name ) . '" name="' . esc_attr( $name ) . '" rows="4" maxlength="4000"' . ( $req ? ' required' : '' ) . '></textarea></p>', MYDL_Plugin::allowed_html() );
					break;
				case 'checks':
				case 'radio':
					echo wp_kses( '<fieldset class="mydl-p-choices"><legend>' . esc_html( $field[0] ) . $star . '</legend><div class="mydl-p-checklist mydl-p-checklist-wide">', MYDL_Plugin::allowed_html() );
					foreach ( $field[3] as $i => $option ) {
						printf( '<label class="mydl-p-check"><input type="%1$s" name="%2$s%3$s" value="%4$d"%5$s> %6$s</label>', 'radio' === $field[1] ? 'radio' : 'checkbox', esc_attr( $name ), 'radio' === $field[1] ? '' : '[]', (int) $i, 'radio' === $field[1] && $req && 0 === $i ? ' required' : '', esc_html( $option ) );
					}
					echo '</div></fieldset>';
					break;
				case 'files':
					echo '<p class="mydl-p-field"><label for="' . esc_attr( $name ) . '">' . esc_html( $field[0] ) . '</label><input type="file" id="' . esc_attr( $name ) . '" name="' . esc_attr( $name ) . '[]" multiple accept=".pdf,.jpg,.jpeg,.png,.gif,.webp,.doc,.docx"><span class="mydl-p-muted">' . esc_html__( 'Up to 5 files: PDF, photos or Word documents.', 'myboardroomvault' ) . '</span></p>';
					break;
				case 'agree':
					echo '<p class="mydl-p-agree"><label class="mydl-p-check"><input type="checkbox" name="' . esc_attr( $name ) . '" value="1" required> ' . esc_html( $field[0] ) . '</label></p>';
					break;
				default:
					$input = in_array( $field[1], array( 'tel', 'date' ), true ) ? $field[1] : 'text';
					echo wp_kses( '<p class="mydl-p-field"><label for="' . esc_attr( $name ) . '">' . esc_html( $field[0] ) . $star . '</label><input type="' . esc_attr( $input ) . '" id="' . esc_attr( $name ) . '" name="' . esc_attr( $name ) . '" maxlength="300"' . ( $req ? ' required' : '' ) . '></p>', MYDL_Plugin::allowed_html() );
			}
		}
		echo '<p class="mydl-p-save"><button type="submit" class="mydl-button">' . esc_html__( 'Send request', 'myboardroomvault' ) . '</button></p></form>';
	}

	/**
	 * One request, for its sender or a reviewer.
	 *
	 * @param int  $id        Request ID.
	 * @param bool $as_review Opened from the inbox.
	 */
	public static function render_submission( $id, $as_review ) {
		$post     = get_post( $id );
		$reviewer = false;
		if ( ! self::can_see( $post, $reviewer ) ) {
			echo '<p class="mydl-p-empty">' . esc_html__( 'That request isn’t available.', 'myboardroomvault' ) . '</p>';
			return;
		}
		$reviewer = $reviewer && $as_review;
		$forms    = self::definitions();
		$type     = (string) get_post_meta( $id, '_mydl_form', true );
		$status   = (string) get_post_meta( $id, '_mydl_status', true );
		$fields   = (array) get_post_meta( $id, '_mydl_fields', true );
		$files    = (array) get_post_meta( $id, '_mydl_files', true );
		$history  = (array) get_post_meta( $id, '_mydl_history', true );
		$author   = get_userdata( (int) $post->post_author );

		echo wp_kses( '<div class="mydl-p-head"><div><h2 class="mydl-p-title">' . esc_html( $forms[ $type ]['name'] ?? __( 'Request', 'myboardroomvault' ) ) . ' ' . self::pill( $status ) . '</h2>', MYDL_Plugin::allowed_html() );
		/* translators: 1: person, 2: date. */
		echo '<p class="mydl-p-lead">' . esc_html( sprintf( __( 'Sent by %1$s on %2$s', 'myboardroomvault' ), $author ? $author->display_name . ' (' . $author->user_email . ')' : '', get_the_date( '', $post ) ) ) . '</p></div>';
		echo '<div class="mydl-p-actions"><a class="mydl-button mydl-button-ghost" href="' . esc_url( MYDL_Portal::url( array( 'mydl_tab' => $reviewer ? 'inbox' : 'forms' ) ) ) . '">' . esc_html( $reviewer ? __( 'Back to inbox', 'myboardroomvault' ) : __( 'Back to requests', 'myboardroomvault' ) ) . '</a></div></div>';

		echo '<div class="mydl-p-grid"><div class="mydl-p-main"><section class="mydl-p-panel"><dl class="mydl-p-answers">';
		foreach ( $fields as $label => $value ) {
			if ( '' === trim( (string) $value ) ) {
				continue;
			}
			echo '<dt>' . esc_html( (string) $label ) . '</dt><dd>' . nl2br( esc_html( (string) $value ) ) . '</dd>';
		}
		echo '</dl>';
		if ( $files ) {
			echo '<h3 class="mydl-p-h3">' . esc_html__( 'Attachments', 'myboardroomvault' ) . '</h3><ul class="mydl-p-attach">';
			foreach ( $files as $n => $file ) {
				printf(
					'<li>%1$s<a href="%2$s">%3$s</a> <span class="mydl-p-muted">%4$s</span></li>',
					wp_kses( MYDL_Library::file_icon( MYDL_Storage::type_label( $file ), 22 ), MYDL_Plugin::allowed_html() ),
					esc_url(
						add_query_arg(
							array(
								'mydl_request_file' => $id,
								'n'                 => (int) $n,
								'mydl_rf'           => wp_create_nonce( 'mydl_request_file' ),
							),
							home_url( '/' )
						)
					),
					esc_html( (string) $file['name'] ),
					esc_html( size_format( (int) $file['size'] ) )
				);
			}
			echo '</ul>';
		}
		echo '</section>';

		echo '<section class="mydl-p-panel"><h3 class="mydl-p-h3">' . esc_html__( 'Messages and decisions', 'myboardroomvault' ) . '</h3>';
		if ( ! $history ) {
			echo '<p class="mydl-p-empty">' . esc_html__( 'No messages yet.', 'myboardroomvault' ) . '</p>';
		} else {
			echo '<ol class="mydl-p-thread">';
			foreach ( $history as $entry ) {
				$who = get_userdata( (int) ( $entry['user'] ?? 0 ) );
				echo wp_kses( '<li><div class="mydl-p-thread-head"><span class="mydl-p-strong">' . esc_html( $who ? $who->display_name : __( 'Someone', 'myboardroomvault' ) ) . '</span>' . ( $who && $reviewer ? '<span class="mydl-p-muted">' . esc_html( $who->user_email ) . '</span>' : '' ) . '<span class="mydl-p-muted">' . esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) ( $entry['time'] ?? 0 ) ) ) . '</span>' . ( ! empty( $entry['status'] ) ? self::pill( (string) $entry['status'] ) : '' ) . '</div>', MYDL_Plugin::allowed_html() );
				if ( '' !== (string) ( $entry['message'] ?? '' ) ) {
					echo '<p>' . nl2br( esc_html( (string) $entry['message'] ) ) . '</p>';
				}
				echo '</li>';
			}
			echo '</ol>';
		}
		echo wp_kses( MYDL_Portal::form( 'request_update', false, 'mydl-p-reply' ), MYDL_Plugin::allowed_html() );
		echo '<input type="hidden" name="mydl_request" value="' . esc_attr( (string) $id ) . '"><input type="hidden" name="mydl_as" value="' . ( $reviewer ? 'review' : 'owner' ) . '">';
		if ( $reviewer ) {
			echo '<p class="mydl-p-field"><label for="mydl-status">' . esc_html__( 'Status', 'myboardroomvault' ) . '</label><select id="mydl-status" name="mydl_status">';
			foreach ( self::statuses() as $key => $label ) {
				printf( '<option value="%1$s"%2$s>%3$s</option>', esc_attr( $key ), selected( $status, $key, false ), esc_html( $label ) );
			}
			echo '</select></p>';
		}
		echo '<p class="mydl-p-field"><label for="mydl-message">' . esc_html( $reviewer ? __( 'Message to the member (optional)', 'myboardroomvault' ) : __( 'Add a message for the board', 'myboardroomvault' ) ) . '</label><textarea id="mydl-message" name="mydl_message" rows="3" maxlength="4000"></textarea></p>';
		echo '<p class="mydl-p-save"><button type="submit" class="mydl-button">' . esc_html( $reviewer ? __( 'Save and notify member', 'myboardroomvault' ) : __( 'Send message', 'myboardroomvault' ) ) . '</button></p></form>';
		if ( $reviewer && current_user_can( 'manage_options' ) ) {
			echo '<details class="mydl-p-danger"><summary>' . esc_html__( 'Delete this request', 'myboardroomvault' ) . '</summary>';
			echo wp_kses( MYDL_Portal::form( 'request_delete' ), MYDL_Plugin::allowed_html() );
			echo '<input type="hidden" name="mydl_request" value="' . esc_attr( (string) $id ) . '">';
			echo '<p>' . esc_html__( 'The request, its messages and its attachments are deleted for good. Do this only when the association no longer needs the record, for example after a privacy request.', 'myboardroomvault' ) . '</p>';
			echo '<p><label class="mydl-p-check"><input type="checkbox" name="mydl_confirm" value="1" required> ' . esc_html__( 'Yes, delete it permanently', 'myboardroomvault' ) . '</label></p>';
			echo '<p><button type="submit" class="mydl-button mydl-button-danger">' . esc_html__( 'Delete request', 'myboardroomvault' ) . '</button></p></form></details>';
		}
		echo '</section></div></div>';
	}

	/*
	---------------------------------------------------------------------
	 * Handlers.
	 * ------------------------------------------------------------------- */

	/**
	 * Permanently delete a request (administrators only).
	 */
	public static function handle_delete() {
		if ( ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), 'mydl_portal_request_delete' ) ) {
			wp_die( esc_html__( 'This form has expired. Go back, reload the page and try again.', 'myboardroomvault' ), '', array( 'response' => 403 ) );
		}
		if ( ! is_user_logged_in() ) {
			wp_die( esc_html__( 'This form has expired. Go back, reload the page and try again.', 'myboardroomvault' ), '', array( 'response' => 403 ) );
		}
		$id = isset( $_POST['mydl_request'] ) ? absint( wp_unslash( $_POST['mydl_request'] ) ) : 0;
		if ( ! current_user_can( 'manage_options' ) || ! $id || self::TYPE !== get_post_type( $id ) || empty( $_POST['mydl_confirm'] ) ) {
			MYDL_Portal::go(
				array(
					'mydl_tab' => 'inbox',
					'mydl_err' => 'denied',
				)
			);
		}
		wp_delete_post( $id, true );
		MYDL_Portal::go(
			array(
				'mydl_tab' => 'inbox',
				'status'   => 'all',
				'mydl_msg' => 'deleted',
			)
		);
	}

	/**
	 * Save a submitted form.
	 */
	public static function handle_submit() {
		if ( ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), 'mydl_portal_form_submit' ) ) {
			wp_die( esc_html__( 'This form has expired. Go back, reload the page and try again.', 'myboardroomvault' ), '', array( 'response' => 403 ) );
		}
		if ( ! is_user_logged_in() ) {
			wp_die( esc_html__( 'This form has expired. Go back, reload the page and try again.', 'myboardroomvault' ), '', array( 'response' => 403 ) );
		}
		$forms = self::definitions();
		$type  = isset( $_POST['mydl_form'] ) ? sanitize_key( wp_unslash( $_POST['mydl_form'] ) ) : '';
		if ( ! MYDL_Permissions::can( 'mydl_submit_forms' ) || ! isset( $forms[ $type ] ) ) {
			MYDL_Portal::go(
				array(
					'mydl_tab' => 'forms',
					'mydl_err' => 'denied',
				)
			);
		}
		if ( ! self::within_limit( 'submit', 10 ) ) {
			MYDL_Portal::go(
				array(
					'mydl_tab' => 'forms',
					'mydl_err' => 'limit',
				)
			);
		}
		$form    = $forms[ $type ];
		$answers = array();
		$summary = '';
		foreach ( $form['fields'] as $key => $field ) {
			$name  = 'mydl_f_' . $key;
			$value = '';
			switch ( $field[1] ) {
				case 'files':
					continue 2;
				case 'checks':
					$picked = isset( $_POST[ $name ] ) ? array_map( 'absint', (array) wp_unslash( $_POST[ $name ] ) ) : array();
					$labels = array();
					foreach ( $picked as $i ) {
						if ( isset( $field[3][ $i ] ) ) {
							$labels[] = $field[3][ $i ];
						}
					}
					$value = implode( ', ', array_unique( $labels ) );
					break;
				case 'radio':
					$i     = isset( $_POST[ $name ] ) ? absint( wp_unslash( $_POST[ $name ] ) ) : -1;
					$value = $field[3][ $i ] ?? '';
					break;
				case 'agree':
					$value = empty( $_POST[ $name ] ) ? '' : __( 'Agreed', 'myboardroomvault' );
					break;
				case 'textarea':
					$value = isset( $_POST[ $name ] ) ? mb_substr( sanitize_textarea_field( wp_unslash( $_POST[ $name ] ) ), 0, 4000 ) : '';
					break;
				default:
					$value = isset( $_POST[ $name ] ) ? mb_substr( sanitize_text_field( wp_unslash( $_POST[ $name ] ) ), 0, 300 ) : '';
			}
			if ( ! empty( $field[2] ) && '' === trim( $value ) ) {
				MYDL_Portal::go(
					array(
						'mydl_tab' => 'form',
						'type'     => $type,
						'mydl_err' => 'required',
					)
				);
			}
			if ( 'agree' !== $field[1] ) {
				$answers[ $field[0] ] = $value;
			}
			if ( $key === $form['title'] ) {
				$summary = $value;
			}
		}

		// Attachments.
		$files = array();
		if ( isset( $_FILES['mydl_f_files']['name'] ) && is_array( $_FILES['mydl_f_files']['name'] ) ) {
			$count = min( 5, count( $_FILES['mydl_f_files']['name'] ) );
			for ( $i = 0; $i < $count; $i++ ) {
				$one = MYDL_Storage::upload_entry(
					isset( $_FILES['mydl_f_files']['name'][ $i ] ) ? sanitize_file_name( wp_unslash( $_FILES['mydl_f_files']['name'][ $i ] ) ) : '',
					isset( $_FILES['mydl_f_files']['tmp_name'][ $i ] ) ? sanitize_text_field( $_FILES['mydl_f_files']['tmp_name'][ $i ] ) : '',
					isset( $_FILES['mydl_f_files']['error'][ $i ] ) ? absint( $_FILES['mydl_f_files']['error'][ $i ] ) : UPLOAD_ERR_NO_FILE,
					isset( $_FILES['mydl_f_files']['size'][ $i ] ) ? absint( $_FILES['mydl_f_files']['size'][ $i ] ) : 0
				);
				if ( '' === $one['name'] || UPLOAD_ERR_NO_FILE === (int) $one['error'] ) {
					continue;
				}
				if ( (int) $one['size'] > 20 * MB_IN_BYTES ) {
					$record = new WP_Error( 'mydl_size', __( 'Each file must be 20 MB or smaller.', 'myboardroomvault' ) );
				} else {
					$record = MYDL_Storage::store_upload( $one, array( 'pdf', 'jpg|jpeg|jpe', 'png', 'gif', 'webp', 'doc', 'docx' ) );
				}
				if ( is_wp_error( $record ) ) {
					foreach ( $files as $saved ) {
						wp_delete_file( MYDL_Storage::path( $saved['file'] ) );
					}
					set_transient( 'mydl_upload_error_' . get_current_user_id(), $record->get_error_message(), 60 );
					MYDL_Portal::go(
						array(
							'mydl_tab' => 'form',
							'type'     => $type,
							'mydl_err' => 'upload',
						)
					);
				}
				$files[] = $record;
			}
		}

		$user = wp_get_current_user();
		$id   = wp_insert_post(
			array(
				'post_type'   => self::TYPE,
				'post_status' => 'private',
				'post_title'  => $form['name'] . ( '' !== $summary ? ': ' . $summary : '' ),
				'post_author' => $user->ID,
			)
		);
		if ( ! $id ) {
			MYDL_Portal::go(
				array(
					'mydl_tab' => 'form',
					'type'     => $type,
					'mydl_err' => 'required',
				)
			);
		}
		update_post_meta( $id, '_mydl_form', $type );
		update_post_meta( $id, '_mydl_status', 'new' );
		update_post_meta( $id, '_mydl_summary', $summary );
		update_post_meta( $id, '_mydl_fields', $answers );
		update_post_meta( $id, '_mydl_files', $files );
		update_post_meta( $id, '_mydl_history', array() );
		self::count_toward_limit( 'submit' );

		/* translators: 1: form name, 2: person. */
		$subject = sprintf( __( 'New %1$s from %2$s', 'myboardroomvault' ), strtolower( $form['name'] ), $user->display_name . ' <' . $user->user_email . '>' );
		$link    = MYDL_Portal::url(
			array(
				'mydl_tab' => 'submission',
				'id'       => $id,
			),
			MYDL_Portal::back()
		);
		foreach ( self::reviewers() as $reviewer ) {
			self::mail( $reviewer->user_email, $subject, $subject . "\n\n" . ( '' !== $summary ? $summary . "\n\n" : '' ) . __( 'Open it in the portal:', 'myboardroomvault' ) . "\n" . $link );
		}
		self::mail(
			$user->user_email,
			/* translators: %s: form name. */
			sprintf( __( 'We received your %s', 'myboardroomvault' ), strtolower( $form['name'] ) ),
			__( 'Thank you. The board has received your request and will reply in the portal. You will get an email when there is an update.', 'myboardroomvault' ) . "\n\n" . MYDL_Portal::url(
				array(
					'mydl_tab' => 'request',
					'id'       => $id,
				),
				MYDL_Portal::back()
			)
		);

		MYDL_Portal::go(
			array(
				'mydl_tab' => 'request',
				'id'       => $id,
				'mydl_msg' => 'sent',
			)
		);
	}

	/**
	 * Reply, or record a decision.
	 */
	public static function handle_update() {
		if ( ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), 'mydl_portal_request_update' ) ) {
			wp_die( esc_html__( 'This form has expired. Go back, reload the page and try again.', 'myboardroomvault' ), '', array( 'response' => 403 ) );
		}
		if ( ! is_user_logged_in() ) {
			wp_die( esc_html__( 'This form has expired. Go back, reload the page and try again.', 'myboardroomvault' ), '', array( 'response' => 403 ) );
		}
		$id       = isset( $_POST['mydl_request'] ) ? absint( wp_unslash( $_POST['mydl_request'] ) ) : 0;
		$post     = get_post( $id );
		$reviewer = false;
		if ( ! self::can_see( $post, $reviewer ) ) {
			MYDL_Portal::go(
				array(
					'mydl_tab' => 'forms',
					'mydl_err' => 'denied',
				)
			);
		}
		$as_review = $reviewer && isset( $_POST['mydl_as'] ) && 'review' === sanitize_key( wp_unslash( $_POST['mydl_as'] ) );
		if ( ! $as_review && ! MYDL_Permissions::can( 'mydl_submit_forms' ) ) {
			MYDL_Portal::go(
				array(
					'mydl_tab' => 'forms',
					'mydl_err' => 'denied',
				)
			);
		}
		if ( ! $as_review && ! self::within_limit( 'message', 30 ) ) {
			MYDL_Portal::go(
				array(
					'mydl_tab' => 'request',
					'id'       => $id,
					'mydl_err' => 'limit',
				)
			);
		}
		$message = isset( $_POST['mydl_message'] ) ? mb_substr( sanitize_textarea_field( wp_unslash( $_POST['mydl_message'] ) ), 0, 4000 ) : '';
		$status  = (string) get_post_meta( $id, '_mydl_status', true );
		$new     = $status;
		if ( $as_review && isset( $_POST['mydl_status'] ) ) {
			$want = sanitize_key( wp_unslash( $_POST['mydl_status'] ) );
			$new  = isset( self::statuses()[ $want ] ) ? $want : $status;
		}
		if ( '' === trim( $message ) && $new === $status ) {
			MYDL_Portal::go(
				array(
					'mydl_tab' => $as_review ? 'submission' : 'request',
					'id'       => $id,
				)
			);
		}
		$history   = array_slice( (array) get_post_meta( $id, '_mydl_history', true ), -199 );
		$history[] = array(
			'time'    => time(),
			'user'    => get_current_user_id(),
			'status'  => $new !== $status ? $new : '',
			'message' => $message,
		);
		update_post_meta( $id, '_mydl_history', $history );
		update_post_meta( $id, '_mydl_status', $new );
		if ( ! $as_review ) {
			self::count_toward_limit( 'message' );
		}

		$forms = self::definitions();
		$type  = (string) get_post_meta( $id, '_mydl_form', true );
		$name  = $forms[ $type ]['name'] ?? __( 'Request', 'myboardroomvault' );
		if ( $as_review ) {
			$owner = get_userdata( (int) $post->post_author );
			if ( $owner ) {
				/* translators: 1: form name, 2: status. */
				$subject = sprintf( __( 'Update on your %1$s: %2$s', 'myboardroomvault' ), strtolower( $name ), self::statuses()[ $new ] );
				self::mail(
					$owner->user_email,
					$subject,
					$subject . ( '' !== $message ? "\n\n" . $message : '' ) . "\n\n" . MYDL_Portal::url(
						array(
							'mydl_tab' => 'request',
							'id'       => $id,
						),
						MYDL_Portal::back()
					)
				);
			}
		} else {
			/* translators: %s: form name. */
			$subject = sprintf( __( 'New message on a %s', 'myboardroomvault' ), strtolower( $name ) );
			foreach ( self::reviewers() as $person ) {
				self::mail(
					$person->user_email,
					$subject,
					$message . "\n\n" . MYDL_Portal::url(
						array(
							'mydl_tab' => 'submission',
							'id'       => $id,
						),
						MYDL_Portal::back()
					)
				);
			}
		}
		MYDL_Portal::go(
			array(
				'mydl_tab' => $as_review ? 'submission' : 'request',
				'id'       => $id,
				'mydl_msg' => 'updated',
			)
		);
	}

	/**
	 * Whether this person is still under the hourly limit for requests or messages.
	 *
	 * @param string $what  submit|message.
	 * @param int    $limit Allowed per hour.
	 * @return bool
	 */
	private static function within_limit( $what, $limit ) {
		return MYDL_Permissions::can( 'mydl_review_forms' ) || (int) get_transient( 'mydl_rate_' . $what . '_' . get_current_user_id() ) < $limit;
	}

	/**
	 * Count one sent request or message toward the hourly limit.
	 *
	 * @param string $what submit|message.
	 */
	private static function count_toward_limit( $what ) {
		$key = 'mydl_rate_' . $what . '_' . get_current_user_id();
		set_transient( $key, (int) get_transient( $key ) + 1, HOUR_IN_SECONDS );
	}

	/**
	 * People who review requests.
	 *
	 * @return WP_User[]
	 */
	private static function reviewers() {
		// Everyone whose role (or own permissions) includes "Review forms", however many people the site has.
		return get_users(
			array(
				'capability' => 'mydl_review_forms',
				'fields'     => array( 'ID', 'user_email', 'display_name' ),
			)
		);
	}

	/**
	 * Send a plain-text email from the organization.
	 *
	 * @param string $to      Address.
	 * @param string $subject Subject.
	 * @param string $body    Body.
	 */
	public static function mail( $to, $subject, $body ) {
		if ( ! is_email( $to ) ) {
			return;
		}
		wp_mail( $to, '[' . MYDL_Plugin::org_name() . '] ' . $subject, $body . "\n\n— " . MYDL_Plugin::org_name() );
	}

	/**
	 * Serve a request attachment to its sender or a reviewer. The link carries a nonce for the
	 * signed-in person, and permission is checked on every request.
	 *
	 * @param WP $wp Current request.
	 */
	public static function maybe_serve( $wp ) {
		if ( empty( $wp->query_vars['mydl_request_file'] ) ) {
			return;
		}
		if ( ! isset( $_GET['mydl_rf'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['mydl_rf'] ) ), 'mydl_request_file' ) ) {
			wp_die( esc_html__( 'This link has expired. Go back to the request and open the file again.', 'myboardroomvault' ), '', array( 'response' => 403 ) );
		}
		$id = absint( $wp->query_vars['mydl_request_file'] );
		$n  = isset( $wp->query_vars['n'] ) && '' !== $wp->query_vars['n'] ? absint( $wp->query_vars['n'] ) : -1;
		$post     = get_post( $id );
		$reviewer = false;
		$files    = $post ? (array) get_post_meta( $id, '_mydl_files', true ) : array();
		if ( ! self::can_see( $post, $reviewer ) || ! isset( $files[ $n ] ) ) {
			wp_die( esc_html__( 'This file is not available.', 'myboardroomvault' ), '', array( 'response' => 404 ) );
		}
		$path = MYDL_Storage::path( (string) $files[ $n ]['file'] );
		if ( ! $path || ! is_file( $path ) ) {
			wp_die( esc_html__( 'This file is not available.', 'myboardroomvault' ), '', array( 'response' => 404 ) );
		}
		MYDL_Download::stream( $path, $files[ $n ], false );
	}

	/**
	 * Delete attachments when a request is deleted.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function delete_files( $post_id ) {
		if ( self::TYPE !== get_post_type( $post_id ) ) {
			return;
		}
		foreach ( (array) get_post_meta( $post_id, '_mydl_files', true ) as $file ) {
			$path = is_array( $file ) ? MYDL_Storage::path( (string) ( $file['file'] ?? '' ) ) : '';
			if ( $path && is_file( $path ) ) {
				wp_delete_file( $path );
			}
		}
	}
}
