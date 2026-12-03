<?php
/**
 * Access rules.
 *
 * @package MyBoardroomVault
 */

defined( 'ABSPATH' ) || exit;

/**
 * Decides who can see a document or meeting.
 *
 * Levels: public, members (any logged-in user), roles (listed WordPress roles).
 * A document set to "inherit" follows its meeting, then its categories, then the library default.
 * Editors and administrators can always see everything.
 */
class MYDL_Access {

	/**
	 * Allowed stored values.
	 *
	 * @var string[]
	 */
	const LEVELS = array( 'inherit', 'public', 'members', 'roles' );

	/**
	 * Human labels for levels.
	 *
	 * @return array<string,string>
	 */
	public static function labels() {
		return array(
			'inherit' => __( 'Same as library default', 'myboardroomvault' ),
			'public'  => __( 'Public (anyone)', 'myboardroomvault' ),
			'members' => __( 'Members only (logged-in users)', 'myboardroomvault' ),
			'roles'   => __( 'Specific roles only', 'myboardroomvault' ),
		);
	}

	/**
	 * Sanitize a level.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function sanitize_level( $value ) {
		$value = sanitize_key( (string) $value );
		return in_array( $value, self::LEVELS, true ) ? $value : 'inherit';
	}

	/**
	 * Sanitize a list of role slugs against registered roles.
	 *
	 * @param mixed $roles Raw roles.
	 * @return string[]
	 */
	public static function sanitize_roles( $roles ) {
		if ( ! is_array( $roles ) ) {
			return array();
		}
		$valid = array_keys( wp_roles()->get_names() );
		$roles = array_map( 'sanitize_key', $roles );
		return array_values( array_intersect( $roles, $valid ) );
	}

	/**
	 * Stored rule for a post (document or meeting).
	 *
	 * @param int $post_id Post ID.
	 * @return array{level:string,roles:string[]}
	 */
	public static function own_rule( $post_id ) {
		$level = self::sanitize_level( get_post_meta( $post_id, '_mydl_access', true ) );
		$roles = self::sanitize_roles( get_post_meta( $post_id, '_mydl_roles', true ) );
		return array(
			'level' => $level,
			'roles' => $roles,
		);
	}

	/**
	 * Combine rules, keeping the strictest. Two role lists are intersected.
	 *
	 * @param array $a Rule.
	 * @param array $b Rule.
	 * @return array
	 */
	private static function stricter( $a, $b ) {
		$rank = array(
			'public'  => 1,
			'members' => 2,
			'roles'   => 3,
		);
		if ( 'roles' === $a['level'] && 'roles' === $b['level'] ) {
			$a['roles'] = array_values( array_intersect( $a['roles'], $b['roles'] ) );
			return $a;
		}
		return $rank[ $b['level'] ] > $rank[ $a['level'] ] ? $b : $a;
	}

	/**
	 * Effective rule after inheritance.
	 *
	 * A document's own setting wins. A document set to "inherit" gets the STRICTEST of its
	 * meeting's setting and all its categories' settings, so a "Board Only" category can never be
	 * opened up by a more public meeting. If none of those are set, the library default applies.
	 *
	 * @param int $post_id Document or meeting ID.
	 * @return array{level:string,roles:string[],source:string}
	 */
	public static function effective_rule( $post_id ) {
		$rule = self::own_rule( $post_id );
		if ( 'inherit' !== $rule['level'] ) {
			$rule['source'] = 'self';
			return $rule;
		}

		$found = null;
		if ( MYDL_Post_Types::DOCUMENT === get_post_type( $post_id ) ) {
			$meeting_id = (int) get_post_meta( $post_id, '_mydl_meeting_id', true );
			if ( $meeting_id && MYDL_Post_Types::MEETING !== get_post_type( $meeting_id ) ) {
				// The meeting no longer exists: fail closed (managers only) rather than opening up.
				return array(
					'level'  => 'roles',
					'roles'  => array(),
					'source' => 'missing-meeting',
				);
			}
			if ( $meeting_id ) {
				$meeting_rule = self::own_rule( $meeting_id );
				if ( 'inherit' !== $meeting_rule['level'] ) {
					$meeting_rule['source'] = 'meeting';
					$found                  = $meeting_rule;
				}
			}

			$terms = get_the_terms( $post_id, MYDL_Post_Types::CATEGORY );
			if ( is_array( $terms ) ) {
				foreach ( $terms as $term ) {
					$level = self::sanitize_level( get_term_meta( $term->term_id, 'mydl_access', true ) );
					if ( 'inherit' === $level ) {
						continue;
					}
					$term_rule = array(
						'level'  => $level,
						'roles'  => self::sanitize_roles( get_term_meta( $term->term_id, 'mydl_roles', true ) ),
						'source' => 'category',
					);
					$found     = null === $found ? $term_rule : self::stricter( $found, $term_rule );
				}
			}
		}

		if ( null !== $found ) {
			return $found;
		}

		return array(
			'level'  => MYDL_Plugin::default_access(),
			'roles'  => array(),
			'source' => 'default',
		);
	}

	/**
	 * Whether the current user manages the library.
	 *
	 * @return bool
	 */
	public static function is_manager() {
		return current_user_can( 'edit_pages' ) || current_user_can( 'mydl_manage_documents' );
	}

	/**
	 * Whether the current visitor counts as a member of this site.
	 *
	 * On multisite, a network user must belong to this site.
	 *
	 * @return bool
	 */
	public static function is_member() {
		$member = is_user_logged_in() && ( ! is_multisite() || is_user_member_of_blog() );
		/**
		 * Filter whether the current visitor counts as a member.
		 *
		 * @param bool $member Member or not.
		 */
		return (bool) apply_filters( 'mydl_is_member', $member );
	}

	/**
	 * Snapshot inherited rules onto documents before a meeting or category they inherit from is deleted.
	 */
	public static function init() {
		add_action( 'before_delete_post', array( __CLASS__, 'before_delete_meeting' ) );
		add_action( 'pre_delete_term', array( __CLASS__, 'before_delete_term' ), 10, 2 );
	}

	/**
	 * Freeze each inheriting document's current effective rule as its own rule.
	 *
	 * @param int[] $doc_ids Document IDs.
	 */
	private static function freeze( $doc_ids ) {
		foreach ( $doc_ids as $doc_id ) {
			if ( 'inherit' !== self::own_rule( $doc_id )['level'] ) {
				continue;
			}
			$rule = self::effective_rule( $doc_id );
			update_post_meta( $doc_id, '_mydl_access', $rule['level'] );
			update_post_meta( $doc_id, '_mydl_roles', 'roles' === $rule['level'] ? $rule['roles'] : array() );
		}
	}

	/**
	 * Before a meeting is permanently deleted.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function before_delete_meeting( $post_id ) {
		if ( MYDL_Post_Types::MEETING !== get_post_type( $post_id ) ) {
			return;
		}
		$ids = MYDL_Library::meeting_document_ids( $post_id, true );
		self::freeze( $ids );
		foreach ( $ids as $id ) {
			update_post_meta( $id, '_mydl_meeting_id', 0 );
		}
	}

	/**
	 * Before a library category is deleted.
	 *
	 * @param int    $term_id  Term ID.
	 * @param string $taxonomy Taxonomy.
	 */
	public static function before_delete_term( $term_id, $taxonomy ) {
		if ( MYDL_Post_Types::CATEGORY !== $taxonomy ) {
			return;
		}
		$ids = get_posts(
			array(
				'post_type'      => MYDL_Post_Types::DOCUMENT,
				'post_status'    => array_keys( get_post_stati() ),
				'posts_per_page' => -1,
				'fields'         => 'ids',
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Runs only when a category is deleted.
				'tax_query'      => array(
					array(
						'taxonomy'         => MYDL_Post_Types::CATEGORY,
						'terms'            => (int) $term_id,
						'include_children' => false,
					),
				),
			)
		);
		self::freeze( array_map( 'intval', $ids ) );
	}

	/**
	 * Whether a rule lets the current user in.
	 *
	 * @param array $rule Rule from effective_rule().
	 * @return bool
	 */
	public static function rule_allows( $rule ) {
		if ( self::is_manager() ) {
			return true;
		}
		switch ( $rule['level'] ) {
			case 'public':
				return true;
			case 'members':
				return self::is_member();
			case 'roles':
				if ( ! is_user_logged_in() || empty( $rule['roles'] ) ) {
					return false;
				}
				$user = wp_get_current_user();
				return (bool) array_intersect( (array) $user->roles, $rule['roles'] );
		}
		return false;
	}

	/**
	 * Whether a document has passed its expiry date.
	 *
	 * @param int $post_id Document ID.
	 * @return bool
	 */
	public static function is_expired( $post_id ) {
		$expires = (string) get_post_meta( $post_id, '_mydl_expires', true );
		if ( '' === $expires ) {
			return false;
		}
		return $expires < wp_date( 'Y-m-d' );
	}

	/**
	 * Full visibility check for the current visitor.
	 *
	 * @param int $post_id Document or meeting ID.
	 * @return bool
	 */
	public static function can_view( $post_id ) {
		$post = get_post( $post_id );
		if ( ! $post || ! in_array( $post->post_type, array( MYDL_Post_Types::DOCUMENT, MYDL_Post_Types::MEETING ), true ) ) {
			return false;
		}
		if ( self::is_manager() ) {
			return true;
		}
		// People who add documents in the portal can always open their own, including drafts.
		if ( MYDL_Post_Types::DOCUMENT === $post->post_type && 'trash' !== $post->post_status && is_user_logged_in() && get_current_user_id() === (int) $post->post_author && current_user_can( 'mydl_upload_documents' ) ) {
			return true;
		}
		if ( 'publish' !== $post->post_status || '' !== (string) $post->post_password ) {
			return false;
		}
		if ( MYDL_Post_Types::DOCUMENT === $post->post_type && self::is_expired( $post->ID ) ) {
			return false;
		}
		return self::rule_allows( self::effective_rule( $post->ID ) );
	}
}
