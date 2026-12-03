<?php
/**
 * Front-end library: block, shortcode and rendering.
 *
 * @package MyBoardroomVault
 */

defined( 'ABSPATH' ) || exit;

/**
 * Renders the searchable document list and the meetings view.
 */
class MYDL_Library {

	/**
	 * Counter so several libraries on one page get unique IDs.
	 *
	 * @var int
	 */
	private static $instance_count = 0;

	/**
	 * Hook in.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'editor_data' ) );
	}

	/**
	 * Category choices for the block's settings panel.
	 */
	public static function editor_data() {
		if ( ! current_user_can( 'edit_pages' ) ) {
			wp_localize_script( 'mydl-block-editor', 'mydlBlock', array( 'categories' => array() ) );
			return;
		}
		$categories = array(
			array(
				'label' => __( 'All categories', 'myboardroomvault' ),
				'value' => '',
			),
		);
		$terms      = get_terms(
			array(
				'taxonomy'   => MYDL_Post_Types::CATEGORY,
				'hide_empty' => false,
			)
		);
		if ( is_array( $terms ) ) {
			foreach ( $terms as $term ) {
				$categories[] = array(
					'label' => html_entity_decode( $term->name, ENT_QUOTES, 'UTF-8' ),
					'value' => $term->slug,
				);
			}
		}
		wp_localize_script( 'mydl-block-editor', 'mydlBlock', array( 'categories' => $categories ) );
	}

	/**
	 * Register assets, block and shortcode.
	 */
	public static function register() {
		$css = MYDL_DIR . 'assets/css/front.css';
		$js  = MYDL_DIR . 'assets/js/front.js';
		$ed  = MYDL_DIR . 'blocks/library/editor.js';
		wp_register_style( 'mydl-front', MYDL_URL . 'assets/css/front.css', array(), MYDL_VERSION . '.' . filemtime( $css ) );
		wp_register_script( 'mydl-front', MYDL_URL . 'assets/js/front.js', array(), MYDL_VERSION . '.' . filemtime( $js ), true );
		wp_localize_script(
			'mydl-front',
			'mydlFront',
			array(
				'close'   => __( 'Close preview', 'myboardroomvault' ),
				/* translators: 1: number of documents shown, 2: total number of documents. */
				'counted' => __( 'Showing %1$d of %2$d documents', 'myboardroomvault' ),
				'none'    => __( 'No documents match your search.', 'myboardroomvault' ),
				'loading' => __( 'Opening the document…', 'myboardroomvault' ),
				'failed'  => __( 'This document could not be shown here.', 'myboardroomvault' ),
				'getIt'   => __( 'Download it instead', 'myboardroomvault' ),
				'empty'   => __( 'This sheet is empty.', 'myboardroomvault' ),
				/* translators: 1: rows shown, 2: columns shown. */
				'cut'     => __( 'Showing the first %1$d rows and %2$d columns. Download the file to see everything.', 'myboardroomvault' ),
				'libs'    => MYDL_Plugin::viewer_libs(),
			)
		);
		wp_register_script(
			'mydl-block-editor',
			MYDL_URL . 'blocks/library/editor.js',
			array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-server-side-render', 'wp-i18n' ),
			MYDL_VERSION . '.' . filemtime( $ed ),
			true
		);
		wp_set_script_translations( 'mydl-block-editor', 'myboardroomvault' );

		register_block_type(
			MYDL_DIR . 'blocks/library',
			array( 'render_callback' => array( __CLASS__, 'render_block' ) )
		);
		add_shortcode( 'myboardroomvault_library', array( __CLASS__, 'shortcode' ) );
		// Pages made before the plugin was renamed (MyDocLibrary) keep working.
		add_shortcode( 'mydoclibrary', array( __CLASS__, 'shortcode' ) );
		MYDL_Plugin::register_legacy_block( 'mydoclibrary/library', MYDL_DIR . 'blocks/library/block.json', array( __CLASS__, 'render_block' ) );
	}

	/**
	 * Block render callback.
	 *
	 * @param array $attributes Attributes.
	 * @return string
	 */
	public static function render_block( $attributes ) {
		$html = self::render( (array) $attributes );
		return sprintf( '<div %1$s>%2$s</div>', get_block_wrapper_attributes(), $html );
	}

	/**
	 * Shortcode callback.
	 *
	 * @param array|string $atts Attributes.
	 * @return string
	 */
	public static function shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'title'    => '',
				'category' => '',
				'view'     => 'both',
				'layout'   => 'table',
				'search'   => 'yes',
			),
			(array) $atts,
			'myboardroomvault_library'
		);
		return self::render(
			array(
				'title'      => $atts['title'],
				'category'   => $atts['category'],
				'view'       => $atts['view'],
				'layout'     => $atts['layout'],
				'showSearch' => 'no' !== strtolower( (string) $atts['search'] ),
			)
		);
	}

	/**
	 * Format a Y-m-d date with the site's date format.
	 *
	 * @param string $ymd Date.
	 * @return string
	 */
	public static function format_date( $ymd ) {
		$ts = strtotime( $ymd . ' 12:00:00' );
		return $ts ? date_i18n( get_option( 'date_format' ), $ts ) : $ymd;
	}

	/**
	 * Document IDs attached to a meeting.
	 *
	 * @param int  $meeting_id Meeting ID.
	 * @param bool $any_status Include unpublished (admin use).
	 * @return int[]
	 */
	public static function meeting_document_ids( $meeting_id, $any_status = false ) {
		return array_map(
			'intval',
			get_posts(
				array(
					'post_type'      => MYDL_Post_Types::DOCUMENT,
					'post_status'    => $any_status ? array( 'publish', 'draft', 'pending', 'future', 'private' ) : 'publish',
					'posts_per_page' => 100,
					'fields'         => 'ids',
					'orderby'        => 'title',
					'order'          => 'ASC',
					'meta_key'       => '_mydl_meeting_id', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Indexed postmeta lookup, small result.
					'meta_value'     => (int) $meeting_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- See above.
				)
			)
		);
	}

	/**
	 * A library search or filter value from the address (a registered query variable; display only).
	 *
	 * @param string $key Key.
	 * @return string
	 */
	private static function param( $key ) {
		return MYDL_Plugin::query_var( $key );
	}

	/**
	 * Gather visible documents.
	 *
	 * @param string $category_slug Optional category slug limit.
	 * @return array{docs:array[],hidden:int}
	 */
	private static function visible_documents( $category_slug ) {
		$args = array(
			'post_type'      => MYDL_Post_Types::DOCUMENT,
			'post_status'    => 'publish',
			'posts_per_page' => 2000,
			'orderby'        => 'title',
			'order'          => 'ASC',
		);
		if ( '' !== $category_slug ) {
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Single taxonomy filter chosen by the site owner.
			$args['tax_query'] = array(
				array(
					'taxonomy'         => MYDL_Post_Types::CATEGORY,
					'field'            => 'slug',
					'terms'            => sanitize_title( $category_slug ),
					'include_children' => true,
				),
			);
		}
		$posts  = get_posts( $args );
		$docs   = array();
		$hidden = 0;
		foreach ( $posts as $post ) {
			$current = MYDL_Storage::current_available( $post->ID );
			if ( ! $current || MYDL_Access::is_expired( $post->ID ) ) {
				continue;
			}
			if ( ! MYDL_Access::can_view( $post->ID ) ) {
				++$hidden;
				continue;
			}
			$terms    = get_the_terms( $post->ID, MYDL_Post_Types::CATEGORY );
			$term_ids = array();
			$names    = array();
			if ( is_array( $terms ) ) {
				foreach ( $terms as $term ) {
					$names[]  = $term->name;
					$term_ids = array_merge( $term_ids, array( $term->term_id ), get_ancestors( $term->term_id, MYDL_Post_Types::CATEGORY, 'taxonomy' ) );
				}
			}
			$docs[] = array(
				'id'          => $post->ID,
				'title'       => get_the_title( $post ),
				'description' => $post->post_excerpt,
				'categories'  => $names,
				'term_ids'    => array_values( array_unique( array_map( 'intval', $term_ids ) ) ),
				'version'     => $current,
				'type'        => MYDL_Storage::type_label( $current ),
				'meeting'     => (int) get_post_meta( $post->ID, '_mydl_meeting_id', true ),
			);
			// Agendas and minutes without a category live under Meetings; search still finds them.
			$docs[ count( $docs ) - 1 ]['meeting_only'] = $docs[ count( $docs ) - 1 ]['meeting'] && ! $names;
		}
		return array(
			'docs'   => $docs,
			'hidden' => $hidden,
		);
	}

	/**
	 * Render the library.
	 *
	 * @param array $atts Attributes (category, view, layout, showSearch).
	 * @return string
	 */
	public static function render( $atts ) {
		wp_enqueue_style( 'mydl-front' );
		wp_enqueue_script( 'mydl-front' );

		// Personalised output: tell page-cache plugins not to cache it for other visitors.
		if ( is_user_logged_in() && ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Standard constant read by caching plugins.
		}

		$category = isset( $atts['category'] ) ? sanitize_title( (string) $atts['category'] ) : '';
		$view     = isset( $atts['view'] ) && in_array( $atts['view'], array( 'both', 'documents', 'meetings' ), true ) ? $atts['view'] : 'both';
		$layout   = isset( $atts['layout'] ) && 'grid' === $atts['layout'] ? 'grid' : 'table';
		$search   = ! isset( $atts['showSearch'] ) || (bool) $atts['showSearch'];
		$title    = isset( $atts['title'] ) ? trim( wp_strip_all_tags( (string) $atts['title'] ) ) : '';
		if ( '' === $title ) {
			/* translators: %s: site name. */
			$title = sprintf( __( '%s documents', 'myboardroomvault' ), html_entity_decode( get_bloginfo( 'name' ), ENT_QUOTES, 'UTF-8' ) );
		}

		++self::$instance_count;
		$uid = 'mydl-' . self::$instance_count;

		$data  = self::visible_documents( $category );
		$docs  = $data['docs'];
		$panel = self::param( 'mydl_view' );
		$panel = in_array( $panel, array( 'documents', 'meetings' ), true ) ? $panel : 'documents';
		if ( 'both' !== $view ) {
			$panel = $view;
		}
		$cat_filter = absint( self::param( 'mydl_cat' ) );

		// Category list with counts, from the documents this visitor can see.
		$counts = array();
		foreach ( $docs as $doc ) {
			foreach ( $doc['term_ids'] as $term_id ) {
				$counts[ $term_id ] = ( $counts[ $term_id ] ?? 0 ) + 1;
			}
		}
		$terms = $counts ? get_terms(
			array(
				'taxonomy'   => MYDL_Post_Types::CATEGORY,
				'include'    => array_keys( $counts ),
				'hide_empty' => false,
				'orderby'    => 'name',
			)
		) : array();
		$terms = is_array( $terms ) ? self::sort_terms( $terms ) : array();

		$meetings      = 'documents' !== $view ? self::visible_meetings( $docs ) : array();
		$meeting_count = 0;
		foreach ( $meetings as $items ) {
			$meeting_count += count( $items );
		}

		$latest = 0;
		foreach ( $docs as $doc ) {
			$latest = max( $latest, (int) $doc['version']['uploaded'] );
		}
		$cat_name = __( 'All documents', 'myboardroomvault' );
		foreach ( $terms as $term ) {
			if ( (int) $term->term_id === $cat_filter ) {
				$cat_name = $term->name;
			}
		}

		$style = MYDL_Plugin::style();
		ob_start();
		printf(
			'<div class="mydl-library mydl-style-%1$s mydl-layout-%2$s" id="%3$s" data-mydl-library data-mydl-panel-active="%4$s"%5$s>',
			esc_attr( $style ),
			esc_attr( $layout ),
			esc_attr( $uid ),
			esc_attr( $panel ),
			'branded' === $style ? ' style="--mydl-brand-accent:' . esc_attr( MYDL_Plugin::accent() ) . ';--mydl-on-accent:' . esc_attr( MYDL_Plugin::on_accent() ) . '"' : ''
		);

		// The frame is the container-query box; the preview window sits outside it so it can cover the whole screen.
		echo '<div class="mydl-frame">';

		// Header: title, summary and search.
		echo '<header class="mydl-head"><div class="mydl-head-text">';
		echo '<h2 class="mydl-head-title">' . esc_html( $title ) . '</h2>';
		$listed = count(
			array_filter(
				$docs,
				static function ( $d ) {
					return ! $d['meeting_only'];
				}
			)
		);
		if ( 'meetings' === $view ) {
			$all_meetings = $meetings ? array_merge( ...array_values( $meetings ) ) : array();
			if ( $all_meetings ) {
				$today = wp_date( 'Y-m-d' );
				$next  = '';
				foreach ( $all_meetings as $m ) {
					if ( $m['date'] >= $today && ( '' === $next || $m['date'] < $next ) ) {
						$next = $m['date'];
					}
				}
				/* translators: %s: number of meetings. */
				$summary = sprintf( _n( '%s meeting', '%s meetings', count( $all_meetings ), 'myboardroomvault' ), number_format_i18n( count( $all_meetings ) ) );
				if ( '' !== $next ) {
					/* translators: 1: "3 meetings", 2: date. */
					$summary = sprintf( __( '%1$s, next on %2$s', 'myboardroomvault' ), $summary, wp_date( get_option( 'date_format' ), strtotime( $next . ' 12:00:00' ) ) );
				}
				echo '<p class="mydl-head-meta">' . esc_html( $summary ) . '</p>';
			}
		} elseif ( $docs ) {
			$summary = $latest
				/* translators: 1: number of documents, 2: date. */
				? sprintf( _n( '%1$s document, last updated %2$s', '%1$s documents, last updated %2$s', $listed, 'myboardroomvault' ), number_format_i18n( $listed ), wp_date( get_option( 'date_format' ), $latest ) )
				/* translators: %s: number of documents. */
				: sprintf( _n( '%s document', '%s documents', $listed, 'myboardroomvault' ), number_format_i18n( $listed ) );
			echo '<p class="mydl-head-meta">' . esc_html( $summary ) . '</p>';
		}
		echo '</div>';
		if ( $search && 'meetings' !== $view ) {
			echo '<form class="mydl-search" method="get" role="search" data-mydl-search>';
			echo '<input type="hidden" name="mydl_view" value="documents">';
			if ( $cat_filter ) {
				echo '<input type="hidden" name="mydl_cat" value="' . esc_attr( (string) $cat_filter ) . '" data-mydl-search-cat>';
			}
			printf(
				'<label class="mydl-search-field"><span class="mydl-sr">%1$s</span>%2$s<input type="search" name="mydl_q" value="%3$s" placeholder="%4$s" autocomplete="off" data-mydl-q></label>',
				esc_html__( 'Search documents', 'myboardroomvault' ),
				wp_kses( self::icon( 'search' ), MYDL_Plugin::allowed_html() ),
				esc_attr( self::param( 'mydl_q' ) ),
				esc_attr__( 'Search by title, category or file name', 'myboardroomvault' )
			);
			echo '<noscript><button type="submit" class="mydl-button">' . esc_html__( 'Search', 'myboardroomvault' ) . '</button></noscript>';
			echo '</form>';
		}
		echo '</header>';

		echo '<div class="mydl-body">';

		// Browse navigation (sidebar on wide screens, a menu on narrow ones).
		$show_nav = 'meetings' !== $view && ( $terms || 'both' === $view );
		if ( $show_nav ) {
			echo '<nav class="mydl-side" aria-label="' . esc_attr__( 'Browse documents', 'myboardroomvault' ) . '">';
			echo '<span class="mydl-side-label">' . esc_html__( 'Browse', 'myboardroomvault' ) . '</span>';
			self::side_link(
				__( 'All documents', 'myboardroomvault' ),
				$listed,
				add_query_arg(
					array(
						'mydl_view' => 'documents',
						'mydl_cat'  => false,
					)
				),
				'documents' === $panel && ! $cat_filter,
				array( 'data-mydl-cat' => '' ),
				0
			);
			foreach ( $terms as $term ) {
				self::side_link(
					$term->name,
					$counts[ $term->term_id ] ?? 0,
					add_query_arg(
						array(
							'mydl_view' => 'documents',
							'mydl_cat'  => $term->term_id,
						)
					),
					'documents' === $panel && (int) $term->term_id === $cat_filter,
					array( 'data-mydl-cat' => (string) $term->term_id ),
					(int) $term->mydl_depth
				);
			}
			if ( 'both' === $view ) {
				echo '<span class="mydl-side-rule" aria-hidden="true"></span>';
				self::side_link( __( 'Meetings', 'myboardroomvault' ), $meeting_count, add_query_arg( array( 'mydl_view' => 'meetings' ) ), 'meetings' === $panel, array( 'data-mydl-view' => 'meetings' ), 0, 'calendar' );
			}
			echo '</nav>';

			echo '<div class="mydl-side-select"><label><span class="mydl-side-label">' . esc_html__( 'Browse', 'myboardroomvault' ) . '</span><select data-mydl-browse>';
			printf( '<option value="cat:"%2$s>%1$s</option>', esc_html( sprintf( '%s (%d)', __( 'All documents', 'myboardroomvault' ), $listed ) ), selected( 'documents' === $panel && ! $cat_filter, true, false ) );
			foreach ( $terms as $term ) {
				printf(
					'<option value="cat:%1$d"%3$s>%2$s</option>',
					(int) $term->term_id,
					esc_html( str_repeat( '– ', (int) $term->mydl_depth ) . sprintf( '%s (%d)', $term->name, $counts[ $term->term_id ] ?? 0 ) ),
					selected( 'documents' === $panel && (int) $term->term_id === $cat_filter, true, false )
				);
			}
			if ( 'both' === $view ) {
				printf( '<option value="view:meetings"%2$s>%1$s</option>', esc_html( sprintf( '%s (%d)', __( 'Meetings', 'myboardroomvault' ), $meeting_count ) ), selected( 'meetings' === $panel, true, false ) );
			}
			echo '</select></label></div>';
		}

		echo '<div class="mydl-main">';
		if ( 'meetings' !== $view ) {
			printf( '<section class="mydl-panel" data-mydl-panel="documents"%s>', 'documents' === $panel ? '' : ' hidden' );
			self::render_documents( $docs, $layout, $cat_name, $cat_filter, $uid );
			echo '</section>';
		}
		if ( 'documents' !== $view ) {
			printf( '<section class="mydl-panel" data-mydl-panel="meetings"%s>', 'meetings' === $panel ? '' : ' hidden' );
			self::render_meetings( $meetings );
			echo '</section>';
		}
		if ( $data['hidden'] > 0 && ! is_user_logged_in() ) {
			printf(
				'<p class="mydl-login-note">%1$s<span>%2$s <a href="%3$s">%4$s</a></span></p>',
				wp_kses( self::icon( 'lock' ), MYDL_Plugin::allowed_html() ),
				esc_html(
					sprintf(
						/* translators: %d: number of documents. */
						_n( '%d more document is for members only.', '%d more documents are for members only.', $data['hidden'], 'myboardroomvault' ),
						$data['hidden']
					)
				),
				esc_url( MYDL_Portal::page_id() ? MYDL_Portal::url( array( 'mydl_tab' => 'signin' ), (string) get_permalink( MYDL_Portal::page_id() ) ) : wp_login_url( get_permalink() ? get_permalink() : home_url( '/' ) ) ),
				esc_html( MYDL_Portal::page_id() ? __( 'Sign in to see them.', 'myboardroomvault' ) : __( 'Log in to see them.', 'myboardroomvault' ) )
			);
		}
		echo '</div></div></div>';

		echo '<div class="mydl-modal" hidden data-mydl-modal role="dialog" aria-modal="true" aria-labelledby="' . esc_attr( $uid ) . '-modal-title">';
		echo '<div class="mydl-modal-bar"><span class="mydl-modal-title" id="' . esc_attr( $uid ) . '-modal-title"></span>';
		echo wp_kses( '<button type="button" class="mydl-modal-action mydl-modal-print" data-mydl-print>' . self::icon( 'print' ) . '<span>' . esc_html__( 'Print', 'myboardroomvault' ) . '</span></button>', MYDL_Plugin::allowed_html() );
		echo wp_kses( '<a class="mydl-modal-action mydl-modal-download" href="#">' . self::icon( 'download' ) . '<span>' . esc_html__( 'Download', 'myboardroomvault' ) . '</span></a>', MYDL_Plugin::allowed_html() );
		echo wp_kses( '<button type="button" class="mydl-modal-close" aria-label="' . esc_attr__( 'Close', 'myboardroomvault' ) . '">' . self::icon( 'close' ) . '</button></div>', MYDL_Plugin::allowed_html() );
		echo '<div class="mydl-modal-tabs" hidden data-mydl-sheets role="tablist" aria-label="' . esc_attr__( 'Sheets', 'myboardroomvault' ) . '"></div>';
		echo '<div class="mydl-modal-body"></div></div>';
		echo '</div>';
		return (string) ob_get_clean();
	}

	/**
	 * Order terms parent-first and record each term's depth (as mydl_depth).
	 *
	 * @param WP_Term[] $terms Terms.
	 * @return WP_Term[]
	 */
	private static function sort_terms( $terms ) {
		$by_parent = array();
		$ids       = wp_list_pluck( $terms, 'term_id' );
		foreach ( $terms as $term ) {
			$parent                 = in_array( (int) $term->parent, array_map( 'intval', $ids ), true ) ? (int) $term->parent : 0;
			$by_parent[ $parent ][] = $term;
		}
		$out  = array();
		$walk = static function ( $parent, $depth ) use ( &$walk, &$out, $by_parent ) {
			foreach ( $by_parent[ $parent ] ?? array() as $term ) {
				$term->mydl_depth = $depth;
				$out[]            = $term;
				$walk( (int) $term->term_id, $depth + 1 );
			}
		};
		$walk( 0, 0 );
		return $out;
	}

	/**
	 * One link in the browse list.
	 *
	 * @param string $label  Label.
	 * @param int    $count  Count.
	 * @param string $url    No-JS URL.
	 * @param bool   $active Current.
	 * @param array  $attrs  Data attributes.
	 * @param int    $depth  Indent level.
	 * @param string $icon   Optional icon name.
	 */
	private static function side_link( $label, $count, $url, $active, $attrs, $depth, $icon = '' ) {
		$extra = '';
		foreach ( $attrs as $key => $value ) {
			$extra .= ' ' . esc_attr( $key ) . '="' . esc_attr( $value ) . '"';
		}
		printf(
			'<a class="mydl-side-link%1$s" href="%2$s"%3$s%4$s style="--mydl-depth:%5$d"><span class="mydl-side-name">%6$s%7$s</span><span class="mydl-side-count">%8$s</span></a>',
			$active ? ' is-active' : '',
			esc_url( $url ),
			$active ? ' aria-current="true"' : '',
			wp_kses( $extra, MYDL_Plugin::allowed_html() ),
			(int) $depth,
			wp_kses( $icon ? self::icon( $icon ) : '', MYDL_Plugin::allowed_html() ),
			esc_html( $label ),
			esc_html( number_format_i18n( $count ) )
		);
	}

	/**
	 * Small inline icons (decorative).
	 *
	 * @param string $name Icon name.
	 * @return string SVG markup.
	 */
	public static function icon( $name ) {
		$paths = array(
			'search'   => '<circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/>',
			'eye'      => '<path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>',
			'download' => '<path d="M12 4v11M7 10l5 5 5-5M5 20h14"/>',
			'calendar' => '<rect x="3" y="4.5" width="18" height="16" rx="2"/><path d="M3 9.5h18M8 2.5v4M16 2.5v4"/>',
			'lock'     => '<rect x="4" y="10" width="16" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/>',
			'close'    => '<path d="M6 6l12 12M18 6L6 18"/>',
			'print'    => '<path d="M7 9V3h10v6"/><rect x="3" y="9" width="18" height="8" rx="2"/><path d="M7 14h10v7H7z"/>',
		);
		if ( ! isset( $paths[ $name ] ) ) {
			return '';
		}
		return '<svg class="mydl-icon mydl-icon-' . esc_attr( $name ) . '" aria-hidden="true" focusable="false" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' . $paths[ $name ] . '</svg>';
	}

	/**
	 * Color for a file-type label.
	 *
	 * @param string $type Upper-case extension.
	 * @return string Hex color.
	 */
	public static function type_color( $type ) {
		$map = array(
			'#B42318' => array( 'PDF' ),
			'#1D4ED8' => array( 'DOC', 'DOCX', 'ODT', 'RTF' ),
			'#067647' => array( 'XLS', 'XLSX', 'ODS', 'CSV' ),
			'#C4320A' => array( 'PPT', 'PPTX', 'ODP' ),
			'#6941C6' => array( 'JPG', 'JPEG', 'JPE', 'PNG', 'GIF', 'WEBP' ),
			'#0E7490' => array( 'MP3', 'M4A', 'MP4', 'M4V' ),
		);
		foreach ( $map as $color => $types ) {
			if ( in_array( $type, $types, true ) ) {
				return $color;
			}
		}
		return '#475467';
	}

	/**
	 * File icon: a page with a folded corner and the file type on a colored label.
	 *
	 * @param string $type  Upper-case extension.
	 * @param int    $width Width in px.
	 * @return string SVG markup.
	 */
	public static function file_icon( $type, $width = 32 ) {
		$type   = substr( preg_replace( '/[^A-Z0-9]/', '', strtoupper( (string) $type ) ), 0, 4 );
		$height = (int) round( $width * 42 / 34 );
		return sprintf(
			'<svg class="mydl-file-icon" aria-hidden="true" focusable="false" width="%1$d" height="%2$d" viewBox="0 0 34 42"><path d="M3 1h20l10 10v28a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V3a2 2 0 0 1 2-2z" fill="#FFFFFF" stroke="#C9D2DD"/><path d="M23 1v8a2 2 0 0 0 2 2h8" fill="none" stroke="#C9D2DD"/><rect x="0" y="22" width="%3$d" height="13" rx="2" fill="%4$s"/><text x="%5$s" y="31.5" text-anchor="middle" font-size="8" font-weight="700" fill="#FFFFFF" font-family="Arial, Helvetica, sans-serif">%6$s</text></svg>',
			(int) $width,
			(int) $height,
			strlen( $type ) > 3 ? 28 : 24,
			esc_attr( self::type_color( $type ) ),
			strlen( $type ) > 3 ? '14' : '12',
			esc_html( $type )
		);
	}

	/**
	 * Action buttons for one document.
	 *
	 * @param array $doc     Document data.
	 * @param bool  $compact Icon-only download (narrow layouts).
	 * @return string
	 */
	private static function actions( $doc, $compact = false ) {
		$out = '';
		if ( '' !== MYDL_Storage::preview_kind( $doc['version'] ) ) {
			$out .= sprintf(
				'<a class="mydl-button mydl-button-view%1$s" href="%2$s"%3$s>%4$s<span class="mydl-button-text">%5$s</span><span class="mydl-sr"> %6$s</span></a>',
				$compact ? ' is-compact' : '',
				esc_url( self::view_url( $doc ) ),
				self::viewer_attrs( $doc ),
				self::icon( 'eye' ),
				esc_html__( 'View', 'myboardroomvault' ),
				esc_html( $doc['title'] )
			);
		}
		$out .= sprintf(
			'<a class="mydl-button mydl-button-download%1$s" href="%2$s" rel="nofollow">%3$s<span class="mydl-button-text">%4$s</span><span class="mydl-sr"> %5$s</span></a>',
			$compact ? ' is-compact' : '',
			esc_url( MYDL_Download::url( $doc['id'] ) ),
			self::icon( 'download' ),
			esc_html__( 'Download', 'myboardroomvault' ),
			esc_html( $doc['title'] )
		);
		return $out;
	}

	/**
	 * Address the viewer opens: the inline view for PDFs and images, the file itself for Word and Excel.
	 *
	 * @param array $doc Document.
	 * @return string
	 */
	private static function view_url( $doc ) {
		$kind = MYDL_Storage::preview_kind( $doc['version'] );
		return MYDL_Download::url( $doc['id'], in_array( $kind, array( 'pdf', 'image' ), true ) );
	}

	/**
	 * Attributes that let the viewer open a document.
	 *
	 * @param array $doc Document.
	 * @return string Escaped attributes.
	 */
	private static function viewer_attrs( $doc ) {
		$kind = MYDL_Storage::preview_kind( $doc['version'] );
		if ( '' === $kind ) {
			return ' rel="nofollow"';
		}
		return sprintf(
			' target="_blank" rel="noopener nofollow" data-mydl-preview="%1$s" data-mydl-download="%2$s" data-mydl-title="%3$s"',
			esc_attr( $kind ),
			esc_url( MYDL_Download::url( $doc['id'] ) ),
			esc_attr( $doc['title'] )
		);
	}

	/**
	 * Documents panel.
	 *
	 * @param array[] $docs       Documents.
	 * @param string  $layout     table|grid.
	 * @param string  $cat_name   Heading for the current category.
	 * @param int     $cat_filter Current category ID.
	 * @param string  $uid        Instance ID.
	 */
	private static function render_documents( $docs, $layout, $cat_name, $cat_filter, $uid ) {
		$q        = self::param( 'mydl_q' );
		$total    = 0;
		$filtered = array();
		foreach ( $docs as $doc ) {
			if ( ! $doc['meeting_only'] ) {
				++$total;
			}
			if ( '' === $q && $doc['meeting_only'] ) {
				continue;
			}
			if ( '' !== $q && false === strpos( self::haystack( $doc ), strtolower( $q ) ) ) {
				continue;
			}
			if ( $cat_filter && ! in_array( $cat_filter, $doc['term_ids'], true ) ) {
				continue;
			}
			$filtered[] = $doc;
		}

		echo '<div class="mydl-main-head"><div>';
		echo '<h3 class="mydl-main-title" data-mydl-heading>' . esc_html( $cat_name ) . '</h3>';
		/* translators: 1: shown count, 2: total count. */
		echo '<p class="mydl-count" aria-live="polite" data-mydl-count>' . esc_html( sprintf( __( 'Showing %1$d of %2$d documents', 'myboardroomvault' ), count( $filtered ), $total ) ) . '</p>';
		echo '</div>';
		if ( $total > 1 ) {
			echo '<label class="mydl-sort">' . esc_html__( 'Sort by', 'myboardroomvault' ) . ' <select data-mydl-sort><option value="date">' . esc_html__( 'Recently updated', 'myboardroomvault' ) . '</option><option value="title">' . esc_html__( 'Name (A to Z)', 'myboardroomvault' ) . '</option></select></label>';
		}
		echo '</div>';

		if ( ! $docs ) {
			echo '<div class="mydl-empty"><p class="mydl-empty-title">' . esc_html__( 'No documents yet', 'myboardroomvault' ) . '</p><p>' . esc_html__( 'Documents will appear here as soon as they are published.', 'myboardroomvault' ) . '</p></div>';
			return;
		}

		// Newest first by default.
		usort(
			$docs,
			static function ( $a, $b ) {
				return (int) $b['version']['uploaded'] <=> (int) $a['version']['uploaded'];
			}
		);
		$shown = array_flip( wp_list_pluck( $filtered, 'id' ) );

		if ( 'grid' === $layout ) {
			echo '<ul class="mydl-grid" data-mydl-items>';
			foreach ( $docs as $doc ) {
				self::item_open( 'li', 'mydl-card', $doc, isset( $shown[ $doc['id'] ] ) );
				echo wp_kses( '<div class="mydl-card-top">' . self::file_icon( $doc['type'], 34 ) . '<div class="mydl-card-text">' . self::title_link( $doc ) . '<span class="mydl-sub">' . esc_html( self::subline( $doc ) ) . '</span></div></div>', MYDL_Plugin::allowed_html() );
				echo '<div class="mydl-card-meta"><span>' . esc_html( size_format( (int) $doc['version']['size'] ) ) . '</span><span>' . esc_html( wp_date( get_option( 'date_format' ), (int) $doc['version']['uploaded'] ) ) . '</span></div>';
				echo wp_kses( '<div class="mydl-actions">' . self::actions( $doc ) . '</div>', MYDL_Plugin::allowed_html() );
				echo '</li>';
			}
			echo '</ul>';
		} else {
			echo '<table class="mydl-table"><thead><tr>';
			echo '<th scope="col" class="mydl-c-name">' . esc_html__( 'Name', 'myboardroomvault' ) . '</th>';
			echo '<th scope="col" class="mydl-c-size">' . esc_html__( 'Size', 'myboardroomvault' ) . '</th>';
			echo '<th scope="col" class="mydl-c-date">' . esc_html__( 'Updated', 'myboardroomvault' ) . '</th>';
			echo '<th scope="col" class="mydl-c-act"><span class="mydl-sr">' . esc_html__( 'Actions', 'myboardroomvault' ) . '</span></th>';
			echo '</tr></thead><tbody data-mydl-items>';
			foreach ( $docs as $doc ) {
				self::item_open( 'tr', 'mydl-row', $doc, isset( $shown[ $doc['id'] ] ) );
				echo wp_kses( '<td class="mydl-c-name"><div class="mydl-name">' . self::file_icon( $doc['type'], 30 ) . '<div class="mydl-name-text">' . self::title_link( $doc ) . '<span class="mydl-sub">' . esc_html( self::subline( $doc ) ) . '</span></div></div></td>', MYDL_Plugin::allowed_html() );
				echo '<td class="mydl-c-size">' . esc_html( size_format( (int) $doc['version']['size'] ) ) . '</td>';
				echo '<td class="mydl-c-date">' . esc_html( wp_date( get_option( 'date_format' ), (int) $doc['version']['uploaded'] ) ) . '</td>';
				echo wp_kses( '<td class="mydl-c-act"><div class="mydl-actions">' . self::actions( $doc ) . '</div></td>', MYDL_Plugin::allowed_html() );
				echo '</tr>';
			}
			echo '</tbody></table>';
		}
		echo '<div class="mydl-empty" data-mydl-empty' . ( $filtered ? ' hidden' : '' ) . '><p class="mydl-empty-title">' . esc_html__( 'No documents match', 'myboardroomvault' ) . '</p><p>' . esc_html__( 'Try a different word, or browse all documents.', 'myboardroomvault' ) . '</p></div>';
	}

	/**
	 * Document title as a link: opens the preview when the file can be previewed, else downloads.
	 *
	 * @param array $doc Document.
	 * @return string
	 */
	private static function title_link( $doc ) {
		$kind = MYDL_Storage::preview_kind( $doc['version'] );
		return sprintf(
			'<a class="mydl-title mydl-title-link" href="%1$s"%2$s>%3$s</a>',
			esc_url( '' !== $kind ? self::view_url( $doc ) : MYDL_Download::url( $doc['id'] ) ),
			self::viewer_attrs( $doc ),
			esc_html( $doc['title'] )
		);
	}

	/**
	 * Second line under a document title: its description, else its categories.
	 *
	 * @param array $doc Document.
	 * @return string
	 */
	private static function subline( $doc ) {
		if ( '' !== trim( (string) $doc['description'] ) ) {
			return (string) $doc['description'];
		}
		return implode( ', ', $doc['categories'] );
	}

	/**
	 * Lower-case text the search looks through.
	 *
	 * @param array $doc Document.
	 * @return string
	 */
	private static function haystack( $doc ) {
		return strtolower( $doc['title'] . ' ' . $doc['description'] . ' ' . implode( ' ', $doc['categories'] ) . ' ' . $doc['version']['name'] );
	}

	/**
	 * Opening tag of a list item with filter data.
	 *
	 * @param string $tag       Tag name.
	 * @param string $css_class Class.
	 * @param array  $doc       Document.
	 * @param bool   $visible   Whether it passes server-side filters.
	 */
	private static function item_open( $tag, $css_class, $doc, $visible ) {
		printf(
			'<%1$s class="%2$s" data-search="%3$s" data-cats="%4$s" data-title="%5$s" data-date="%6$d"%8$s%7$s>',
			tag_escape( $tag ),
			esc_attr( $css_class ),
			esc_attr( self::haystack( $doc ) ),
			esc_attr( implode( ' ', $doc['term_ids'] ) ),
			esc_attr( strtolower( $doc['title'] ) ),
			(int) $doc['version']['uploaded'],
			$visible ? '' : ' hidden',
			$doc['meeting_only'] ? ' data-meeting-only="1"' : ''
		);
	}

	/**
	 * The role a document plays in its meeting: agenda, minutes, packet or other.
	 *
	 * @param array $doc Document.
	 * @return string
	 */
	public static function meeting_role( $doc ) {
		$role = (string) get_post_meta( $doc['id'], '_mydl_meeting_role', true );
		if ( in_array( $role, array( 'agenda', 'minutes', 'packet', 'other' ), true ) ) {
			return $role;
		}
		$title = strtolower( $doc['title'] . ' ' . $doc['version']['name'] );
		foreach ( array( 'minutes', 'agenda', 'packet' ) as $guess ) {
			if ( false !== strpos( $title, $guess ) ) {
				return $guess;
			}
		}
		return 'other';
	}

	/**
	 * Meetings this visitor can see, grouped by year, with their documents sorted into slots.
	 *
	 * @param array[] $docs Visible documents.
	 * @return array<string,array[]>
	 */
	private static function visible_meetings( $docs ) {
		$by_meeting = array();
		foreach ( $docs as $doc ) {
			if ( $doc['meeting'] ) {
				$by_meeting[ $doc['meeting'] ][] = $doc;
			}
		}
		$posts = get_posts(
			array(
				'post_type'      => MYDL_Post_Types::MEETING,
				'post_status'    => 'publish',
				'posts_per_page' => 1000,
				'meta_key'       => '_mydl_meeting_date', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Sort by meeting date.
				'orderby'        => 'meta_value',
				'order'          => 'DESC',
			)
		);
		$years = array();
		foreach ( $posts as $meeting ) {
			if ( ! MYDL_Access::can_view( $meeting->ID ) ) {
				continue;
			}
			// A meeting without its own rule whose documents are all hidden from this visitor
			// stays hidden too, so its title doesn't give away a closed session.
			$own = MYDL_Access::own_rule( $meeting->ID );
			if ( 'inherit' === $own['level'] && empty( $by_meeting[ $meeting->ID ] ) && self::meeting_document_ids( $meeting->ID ) ) {
				continue;
			}
			$slots = array(
				'agenda'  => null,
				'minutes' => null,
				'packet'  => null,
			);
			$other = array();
			foreach ( $by_meeting[ $meeting->ID ] ?? array() as $doc ) {
				$role = self::meeting_role( $doc );
				if ( 'other' !== $role && null === $slots[ $role ] ) {
					$slots[ $role ] = $doc;
				} else {
					$other[] = $doc;
				}
			}
			$date             = (string) get_post_meta( $meeting->ID, '_mydl_meeting_date', true );
			$year             = $date ? substr( $date, 0, 4 ) : __( 'Undated', 'myboardroomvault' );
			$types            = get_the_terms( $meeting->ID, MYDL_Post_Types::MEETING_TYPE );
			$years[ $year ][] = array(
				'post'  => $meeting,
				'date'  => $date,
				'type'  => is_array( $types ) ? implode( ', ', wp_list_pluck( $types, 'name' ) ) : '',
				'slots' => $slots,
				'other' => $other,
			);
		}
		return $years;
	}

	/**
	 * Meetings panel: a register with agenda, minutes and packet columns.
	 *
	 * @param array<string,array[]> $years Meetings by year.
	 */
	private static function render_meetings( $years ) {
		$keys     = array_keys( $years );
		$selected = self::param( 'mydl_year' );
		if ( ! isset( $years[ $selected ] ) ) {
			$selected = $keys ? (string) $keys[0] : '';
		}

		echo '<div class="mydl-main-head"><div><h3 class="mydl-main-title">' . esc_html__( 'Meetings', 'myboardroomvault' ) . '</h3></div>';
		if ( count( $keys ) > 1 ) {
			echo '<div class="mydl-years" role="group" aria-label="' . esc_attr__( 'Year', 'myboardroomvault' ) . '">';
			foreach ( $keys as $year ) {
				printf(
					'<a href="%1$s" class="mydl-year%2$s" data-mydl-year="%3$s"%4$s>%5$s</a>',
					esc_url(
						add_query_arg(
							array(
								'mydl_view' => 'meetings',
								'mydl_year' => $year,
							)
						)
					),
					(string) $year === $selected ? ' is-active' : '',
					esc_attr( (string) $year ),
					(string) $year === $selected ? ' aria-current="true"' : '',
					esc_html( (string) $year )
				);
			}
			echo '</div>';
		}
		echo '</div>';

		if ( ! $years ) {
			echo '<div class="mydl-empty"><p class="mydl-empty-title">' . esc_html__( 'No meetings yet', 'myboardroomvault' ) . '</p><p>' . esc_html__( 'Agendas and minutes will appear here once meetings are added.', 'myboardroomvault' ) . '</p></div>';
			return;
		}

		$labels = array(
			'agenda'  => __( 'Agenda', 'myboardroomvault' ),
			'minutes' => __( 'Minutes', 'myboardroomvault' ),
			'packet'  => __( 'Packet', 'myboardroomvault' ),
		);
		foreach ( $years as $year => $items ) {
			// Only show the packet column when this year uses packets.
			$columns = array( 'agenda', 'minutes' );
			foreach ( $items as $item ) {
				if ( $item['slots']['packet'] ) {
					$columns[] = 'packet';
					break;
				}
			}
			printf( '<div class="mydl-year-group" data-mydl-year-group="%1$s"%2$s>', esc_attr( (string) $year ), (string) $year === $selected ? '' : ' hidden' );
			echo '<table class="mydl-register mydl-cols-' . count( $columns ) . '"><thead><tr><th scope="col" class="mydl-r-date">' . esc_html__( 'Date', 'myboardroomvault' ) . '</th><th scope="col" class="mydl-r-meeting">' . esc_html__( 'Meeting', 'myboardroomvault' ) . '</th>';
			foreach ( $columns as $col ) {
				echo '<th scope="col" class="mydl-r-slot">' . esc_html( $labels[ $col ] ) . '</th>';
			}
			echo '</tr></thead><tbody>';
			foreach ( $items as $item ) {
				$ts = $item['date'] ? strtotime( $item['date'] . ' 12:00:00' ) : 0;
				echo '<tr>';
				echo '<td class="mydl-r-date">';
				if ( $ts ) {
					echo '<span class="mydl-r-day">' . esc_html( date_i18n( 'M j', $ts ) ) . '</span><span class="mydl-r-weekday">' . esc_html( date_i18n( 'l', $ts ) ) . '</span>';
				}
				echo '</td><td class="mydl-r-meeting"><span class="mydl-title">' . esc_html( get_the_title( $item['post'] ) ) . '</span>';
				if ( '' !== $item['type'] ) {
					echo '<span class="mydl-sub">' . esc_html( $item['type'] ) . '</span>';
				}
				if ( $item['other'] ) {
					echo '<span class="mydl-r-other">';
					foreach ( $item['other'] as $doc ) {
						echo wp_kses( self::slot_link( $doc, $doc['title'] ), MYDL_Plugin::allowed_html() );
					}
					echo '</span>';
				}
				echo '</td>';
				foreach ( $columns as $col ) {
					echo '<td class="mydl-r-slot" data-label="' . esc_attr( $labels[ $col ] ) . '">';
					if ( $item['slots'][ $col ] ) {
						echo wp_kses( self::slot_link( $item['slots'][ $col ], $labels[ $col ] ), MYDL_Plugin::allowed_html() );
					} else {
						echo '<span class="mydl-r-missing">' . esc_html__( 'Not yet posted', 'myboardroomvault' ) . '</span>';
					}
					echo '</td>';
				}
				echo '</tr>';
			}
			echo '</tbody></table></div>';
		}
	}

	/**
	 * A compact document link used in the meetings register.
	 *
	 * @param array  $doc   Document.
	 * @param string $label Link text.
	 * @return string
	 */
	private static function slot_link( $doc, $label ) {
		// Same rules as the View button: PDFs, images, Word and Excel open in the viewer.
		$viewable = '' !== MYDL_Storage::preview_kind( $doc['version'] );
		return sprintf(
			'<a class="mydl-slot-link" href="%1$s"%2$s>%3$s<span>%4$s</span><span class="mydl-sr"> (%5$s)</span></a>',
			esc_url( $viewable ? self::view_url( $doc ) : MYDL_Download::url( $doc['id'] ) ),
			self::viewer_attrs( $doc ),
			self::file_icon( $doc['type'], 16 ),
			esc_html( $label ),
			esc_html( $doc['title'] )
		);
	}
}
