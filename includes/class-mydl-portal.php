<?php
/**
 * The portal: a page where members log in, and managers run the library without WordPress admin.
 *
 * @package MyBoardroomVault
 */

defined( 'ABSPATH' ) || exit;

/**
 * Portal page (block and shortcode), its views and its form handlers.
 */
class MYDL_Portal {

	/**
	 * Address of the portal page while it is being rendered.
	 *
	 * @var string
	 */
	private static $here = '';

	/**
	 * The portal page found during this request (null until looked up).
	 *
	 * @var int|null
	 */
	private static $page_cache = null;

	/**
	 * Hook in.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_filter( 'show_admin_bar', array( __CLASS__, 'admin_bar' ) );
		add_filter( 'login_redirect', array( __CLASS__, 'login_redirect' ), 10, 3 );
		add_action( 'template_redirect', array( __CLASS__, 'no_cache' ) );
		add_action( 'template_redirect', array( __CLASS__, 'confirm_email' ) );
		add_filter( 'template_include', array( __CLASS__, 'app_template' ), 99 );
		add_action( 'save_post_page', array( __CLASS__, 'forget_page' ) );
		add_action( 'deleted_post', array( __CLASS__, 'forget_page' ) );
		add_filter( 'document_title_parts', array( __CLASS__, 'document_title' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'hide_page_title' ) );
		add_action( 'update_option_mydl_org_name', array( __CLASS__, 'org_renamed' ), 10, 2 );
		add_action(
			'add_option_mydl_org_name',
			static function ( $option, $value ) {
				self::org_renamed( '', $value );
			},
			10,
			2
		);
		add_action( 'admin_post_nopriv_mydl_portal_login', array( __CLASS__, 'handle_login' ) );
		add_action( 'admin_post_mydl_portal_login', array( __CLASS__, 'handle_login' ) );
		foreach ( array( 'doc_save', 'doc_status', 'doc_trash', 'from_template', 'meeting_save', 'profile', 'password_link' ) as $action ) {
			add_action( 'admin_post_mydl_portal_' . $action, array( __CLASS__, 'handle_' . $action ) );
		}
	}

	/**
	 * Register the block, shortcode and assets.
	 */
	public static function register() {
		$css = MYDL_DIR . 'assets/css/portal.css';
		$js  = MYDL_DIR . 'assets/js/portal.js';
		wp_register_style( 'mydl-portal', MYDL_URL . 'assets/css/portal.css', array( 'mydl-front' ), MYDL_VERSION . '.' . filemtime( $css ) );
		wp_register_script( 'mydl-portal', MYDL_URL . 'assets/js/portal.js', array(), MYDL_VERSION . '.' . filemtime( $js ), true );
		wp_register_script( 'mydl-portal-editor', MYDL_URL . 'blocks/portal/editor.js', array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n' ), MYDL_VERSION . '.' . filemtime( MYDL_DIR . 'blocks/portal/editor.js' ), true );
		wp_set_script_translations( 'mydl-portal-editor', 'myboardroomvault' );
		register_block_type( MYDL_DIR . 'blocks/portal', array( 'render_callback' => array( __CLASS__, 'render_block' ) ) );
		add_shortcode( 'myboardroomvault', array( __CLASS__, 'shortcode' ) );
		// Pages made before the plugin was renamed (MyDocLibrary) keep working.
		add_shortcode( 'mydoclibrary_portal', array( __CLASS__, 'shortcode' ) );
		MYDL_Plugin::register_legacy_block( 'mydoclibrary/portal', MYDL_DIR . 'blocks/portal/block.json', array( __CLASS__, 'render_block' ) );
	}

	/**
	 * Block render callback.
	 *
	 * @param array $attributes Attributes.
	 * @return string
	 */
	public static function render_block( $attributes ) {
		return sprintf( '<div %1$s>%2$s</div>', get_block_wrapper_attributes(), self::render( (array) $attributes ) );
	}

	/**
	 * Shortcode callback.
	 *
	 * @param array|string $atts Attributes.
	 * @return string
	 */
	public static function shortcode( $atts ) {
		$atts = shortcode_atts( array( 'title' => '' ), (array) $atts, 'myboardroomvault' );
		return self::render( array( 'title' => $atts['title'] ) );
	}

	/**
	 * The portal is personal: tell browsers, servers and CDNs not to cache it.
	 */
	public static function no_cache() {
		$id = self::page_id();
		if ( $id && is_page( $id ) ) {
			nocache_headers();
			if ( ! defined( 'DONOTCACHEPAGE' ) ) {
				define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Standard constant read by caching plugins.
			}
		}
	}

	/**
	 * Members who sign in on the standard WordPress sign-in page (for example right after choosing
	 * their password) land in the portal instead of the WordPress dashboard.
	 *
	 * @param string           $to        Where WordPress would send them.
	 * @param string           $requested Where they asked to go.
	 * @param WP_User|WP_Error $user      Person.
	 * @return string
	 */
	public static function login_redirect( $to, $requested, $user ) {
		if ( ! $user instanceof WP_User || user_can( $user, 'edit_posts' ) || ! self::page_id() ) {
			return $to;
		}
		if ( '' === (string) $requested || 0 === strpos( (string) $to, admin_url() ) ) {
			return (string) get_permalink( self::page_id() );
		}
		return $to;
	}

	/**
	 * Members use the portal, so they don't need the WordPress toolbar on the website.
	 *
	 * @param bool $show Show the toolbar.
	 * @return bool
	 */
	public static function admin_bar( $show ) {
		if ( $show && is_user_logged_in() && ! current_user_can( 'edit_posts' ) && self::page_id() ) {
			return false;
		}
		return $show;
	}

	/**
	 * The portal's name: "Willow Creek HOA Portal".
	 *
	 * @param string $org Organization name (defaults to the saved one).
	 * @return string
	 */
	public static function portal_name( $org = '' ) {
		/* translators: %s: organization name. */
		return sprintf( __( '%s Portal', 'myboardroomvault' ), '' !== $org ? $org : MYDL_Plugin::org_name() );
	}

	/**
	 * Full screen (the portal's own layout) or inside the website's theme.
	 *
	 * @return string app|theme
	 */
	public static function layout() {
		return 'theme' === get_option( 'mydl_portal_layout', 'app' ) ? 'theme' : 'app';
	}

	/**
	 * Whether this request is the portal page shown full screen.
	 *
	 * @return bool
	 */
	public static function is_app_page() {
		$id = self::page_id();
		return $id && 'app' === self::layout() && is_page( $id ) && ! is_preview();
	}

	/**
	 * Use the portal's own full-screen page layout instead of the theme's.
	 *
	 * @param string $template Template the theme chose.
	 * @return string
	 */
	public static function app_template( $template ) {
		if ( ! self::is_app_page() ) {
			return $template;
		}
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'strip_theme_styles' ), 9999 );
		add_action( 'wp_print_styles', array( __CLASS__, 'strip_theme_styles' ), 0 );
		remove_action( 'wp_head', 'wp_custom_css_cb', 101 );
		// Block themes queue their own title tag when they pick a template; the portal page prints one title.
		remove_action( 'wp_head', '_block_template_render_title_tag', 1 );
		wp_enqueue_style( 'mydl-portal' );
		wp_enqueue_script( 'mydl-portal' );
		wp_enqueue_script( 'mydl-front' );
		return MYDL_DIR . 'templates/portal-app.php';
	}

	/**
	 * On the full-screen portal, leave out the theme's and page builder's styles so they can't
	 * restyle the portal. Other plugins' styles and all scripts (for example a CAPTCHA) still load.
	 */
	public static function strip_theme_styles() {
		/**
		 * Whether the full-screen portal leaves out the theme's and page builder's styles.
		 *
		 * @param bool $strip True to leave them out (default).
		 */
		if ( ! apply_filters( 'mydl_portal_strip_theme_styles', true ) ) {
			return;
		}
		$styles = wp_styles();
		$theme  = wp_normalize_path( get_theme_root_uri() );
		foreach ( (array) $styles->queue as $handle ) {
			$src = isset( $styles->registered[ $handle ] ) ? (string) $styles->registered[ $handle ]->src : '';
			if ( in_array( $handle, array( 'global-styles', 'classic-theme-styles', 'wp-block-library-theme' ), true )
				|| 0 === strpos( $handle, 'elementor' )
				|| ( '' !== $src && ( 0 === strpos( wp_normalize_path( $src ), $theme ) || false !== strpos( $src, '/elementor/' ) ) ) ) {
				wp_dequeue_style( $handle );
			}
		}
	}

	/**
	 * Browser tab title on the portal page.
	 *
	 * @param array $parts Title parts.
	 * @return array
	 */
	public static function document_title( $parts ) {
		$id = self::page_id();
		if ( $id && is_page( $id ) ) {
			$parts['title'] = self::portal_name();
			unset( $parts['site'] );
		}
		return $parts;
	}

	/**
	 * Inside the theme, the portal's own bar already shows its name, so hide the theme's big page title
	 * (the usual title areas of classic themes, block themes and Elementor).
	 */
	public static function hide_page_title() {
		$id = self::page_id();
		if ( ! $id || 'theme' !== self::layout() || ! is_page( $id ) ) {
			return;
		}
		$p = '.page-id-' . (int) $id . ' ';
		wp_register_style( 'mydl-portal-title', false, array(), MYDL_VERSION );
		wp_enqueue_style( 'mydl-portal-title' );
		wp_add_inline_style( 'mydl-portal-title', $p . '.entry-header, ' . $p . '.page-header, ' . $p . 'h1.entry-title, ' . $p . '.wp-block-post-title, ' . $p . '.elementor-page-title { display: none !important; }' );
	}

	/**
	 * Keep the portal page's title in step with the organization name, unless someone renamed the page.
	 *
	 * @param mixed $old Previous name.
	 * @param mixed $new New name.
	 */
	public static function org_renamed( $old, $new ) {
		$id = self::page_id();
		if ( ! $id ) {
			return;
		}
		$site    = wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
		$current = wp_specialchars_decode( get_the_title( $id ), ENT_QUOTES );
		$autos   = array( __( 'Portal', 'myboardroomvault' ), self::portal_name( '' !== trim( (string) $old ) ? trim( (string) $old ) : $site ) );
		if ( in_array( $current, $autos, true ) ) {
			wp_update_post(
				array(
					'ID'         => $id,
					'post_title' => self::portal_name( '' !== trim( (string) $new ) ? trim( (string) $new ) : $site ),
				)
			);
		}
	}

	/**
	 * Create the portal page, or return the one that already exists. There is only ever one.
	 *
	 * @param string $title Page title (defaults to "[Organization] Portal").
	 * @return int Page ID, or 0.
	 */
	public static function create_page( $title = '' ) {
		$id = self::page_id();
		if ( $id ) {
			return $id;
		}
		// A second click while the first is still working must not make a second page.
		if ( get_transient( 'mydl_creating_portal' ) ) {
			return 0;
		}
		set_transient( 'mydl_creating_portal', 1, 30 );
		$id = wp_insert_post(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => '' !== trim( $title ) ? $title : self::portal_name(),
				'post_name'    => 'portal',
				'post_content' => '<!-- wp:myboardroomvault/portal /-->',
			)
		);
		delete_transient( 'mydl_creating_portal' );
		if ( ! $id || is_wp_error( $id ) ) {
			return 0;
		}
		update_option( 'mydl_portal_page_id', (int) $id );
		self::forget_page();
		return (int) $id;
	}

	/**
	 * Whether page content contains the portal block or shortcode (including the names used before the rename).
	 *
	 * @param string $content Page content.
	 * @return bool
	 */
	public static function has_portal( $content ) {
		foreach ( array( 'wp:myboardroomvault/portal', '[myboardroomvault]', '[myboardroomvault ', 'wp:mydoclibrary/portal', '[mydoclibrary_portal' ) as $needle ) {
			if ( false !== strpos( (string) $content, $needle ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Every published page that has the portal on it (normally one).
	 *
	 * @return int[]
	 */
	public static function all_pages() {
		global $wpdb;
		// One small, read-only query; no WordPress API searches post content for a block or shortcode.
		$ids = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type = 'page' AND ( post_content LIKE %s OR post_content LIKE %s OR post_content LIKE %s OR post_content LIKE %s OR post_content LIKE %s ) ORDER BY ID ASC LIMIT 20",
				'%' . $wpdb->esc_like( 'wp:myboardroomvault/portal' ) . '%',
				'%' . $wpdb->esc_like( '[myboardroomvault]' ) . '%',
				'%' . $wpdb->esc_like( '[myboardroomvault ' ) . '%',
				'%' . $wpdb->esc_like( 'wp:mydoclibrary/portal' ) . '%',
				'%' . $wpdb->esc_like( '[mydoclibrary_portal' ) . '%'
			)
		);
		if ( ! $ids ) {
			// Page builders such as Elementor keep their content in post meta.
			$ids = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->prepare(
					"SELECT p.ID FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID WHERE p.post_status = 'publish' AND p.post_type = 'page' AND m.meta_key = '_elementor_data' AND ( m.meta_value LIKE %s OR m.meta_value LIKE %s OR m.meta_value LIKE %s ) ORDER BY p.ID ASC LIMIT 20",
					'%' . $wpdb->esc_like( '[myboardroomvault]' ) . '%',
					'%' . $wpdb->esc_like( '[myboardroomvault ' ) . '%',
					'%' . $wpdb->esc_like( 'mydoclibrary_portal' ) . '%'
				)
			);
		}
		return array_map( 'intval', (array) $ids );
	}

	/*
	---------------------------------------------------------------------
	 * Addresses and request helpers.
	 * ------------------------------------------------------------------- */

	/**
	 * The published portal page, found by its block or shortcode.
	 *
	 * @return int
	 */
	public static function page_id() {
		if ( null !== self::$page_cache ) {
			return self::$page_cache;
		}
		$saved = (int) get_option( 'mydl_portal_page_id' );
		if ( $saved && 'publish' === get_post_status( $saved ) ) {
			$content = (string) get_post_field( 'post_content', $saved ) . (string) get_post_meta( $saved, '_elementor_data', true );
			if ( self::has_portal( $content ) ) {
				self::$page_cache = $saved;
				return self::$page_cache;
			}
		}
		// Searching page content is only done when something changed (see forget_page()), not on every visit.
		if ( ! $saved && get_transient( 'mydl_no_portal' ) ) {
			self::$page_cache = 0;
			return self::$page_cache;
		}
		$found = self::all_pages();
		$id    = $found ? (int) $found[0] : 0;
		if ( $id !== $saved ) {
			update_option( 'mydl_portal_page_id', $id );
		}
		if ( ! $id ) {
			set_transient( 'mydl_no_portal', 1, DAY_IN_SECONDS );
		}
		self::$page_cache = $id;
		return self::$page_cache;
	}

	/**
	 * A page was saved or deleted: look for the portal again next time.
	 */
	public static function forget_page() {
		delete_transient( 'mydl_no_portal' );
		self::$page_cache = null;
	}

	/**
	 * Portal address with view arguments.
	 *
	 * @param array  $args Query arguments.
	 * @param string $base Base address (defaults to the page being rendered, then the portal page).
	 * @return string
	 */
	public static function url( $args = array(), $base = '' ) {
		if ( '' === $base ) {
			$base = '' !== self::$here ? self::$here : ( self::page_id() ? (string) get_permalink( self::page_id() ) : home_url( '/' ) );
		}
		$base = remove_query_arg( array( 'mydl_tab', 'mydl_msg', 'mydl_err', 'doc', 'meeting', 'use', 'role', 'type', 'id', 'status', 'mine', 'mydl_login', 'user', 'mydl_s', 'mydl_role' ), $base );
		return add_query_arg( $args, $base );
	}

	/**
	 * A view choice from the address (a registered query variable; display only).
	 *
	 * @param string $key Key.
	 * @return string
	 */
	private static function q( $key ) {
		return MYDL_Plugin::query_var( $key );
	}

	/**
	 * Where to send the person after a form: the portal page the form was on (same site only).
	 *
	 * @return string
	 */
	public static function back() {
		$url = wp_validate_redirect( (string) wp_get_referer(), '' );
		return '' !== $url ? $url : self::url();
	}

	/**
	 * Redirect back to the portal.
	 *
	 * @param array $args Query arguments.
	 */
	public static function go( $args ) {
		wp_safe_redirect( self::url( $args, self::back() ) );
		exit;
	}

	/**
	 * Opening tag and hidden fields for a portal form.
	 *
	 * @param string $action    Action name.
	 * @param bool   $multipart Has a file field.
	 * @param string $class     Extra class.
	 * @return string
	 */
	public static function form( $action, $multipart = false, $class = '' ) {
		return '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"' . ( $multipart ? ' enctype="multipart/form-data"' : '' ) . ( $class ? ' class="' . esc_attr( $class ) . '"' : '' ) . '>'
			. '<input type="hidden" name="action" value="mydl_portal_' . esc_attr( $action ) . '">'
			. wp_nonce_field( 'mydl_portal_' . $action, '_wpnonce', true, false );
	}

	/*
	---------------------------------------------------------------------
	 * Rendering.
	 * ------------------------------------------------------------------- */

	/**
	 * Render the portal.
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	public static function render( $atts ) {
		wp_enqueue_style( 'mydl-portal' );
		wp_enqueue_script( 'mydl-portal' );
		wp_enqueue_script( 'mydl-front' );
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Standard constant read by caching plugins.
		}
		$app = ! empty( $atts['app'] );

		// Only one portal: anywhere else, point people to it.
		$main      = self::page_id();
		$this_page = (int) get_queried_object_id();
		if ( ! $app && $main && $this_page && $this_page !== $main && is_page( $this_page ) ) {
			return '<div class="mydl-library mydl-portal mydl-style-branded"><p class="mydl-p-moved">' . esc_html__( 'The portal has its own page.', 'myboardroomvault' ) . ' <a class="mydl-button" href="' . esc_url( get_permalink( $main ) ) . '">' . esc_html( sprintf( /* translators: %s: portal name. */ __( 'Go to the %s', 'myboardroomvault' ), self::portal_name() ) ) . '</a></p></div>';
		}

		self::$here = $app && $main ? (string) get_permalink( $main ) : (string) get_permalink();
		if ( '' === self::$here ) {
			self::$here = home_url( add_query_arg( array() ) );
		}
		$name  = isset( $atts['title'] ) && '' !== trim( (string) $atts['title'] ) ? wp_strip_all_tags( (string) $atts['title'] ) : self::portal_name();
		$style = $app ? 'branded' : MYDL_Plugin::style();
		$attrs = 'branded' === $style ? ' style="--mydl-brand-accent:' . esc_attr( MYDL_Plugin::accent() ) . ';--mydl-on-accent:' . esc_attr( MYDL_Plugin::on_accent() ) . '"' : '';

		ob_start();
		echo wp_kses( '<div class="mydl-library mydl-portal mydl-style-' . esc_attr( $style ) . ( $app ? ' mydl-portal-app' : ' mydl-portal-embed' ) . '"' . $attrs . '>', MYDL_Plugin::allowed_html() );
		self::shell( $name, $app );
		echo '</div>';
		return (string) ob_get_clean();
	}

	/**
	 * The organization's mark: the site logo, the site icon, or its initials.
	 *
	 * @return string HTML.
	 */
	private static function mark() {
		$logo = (int) get_theme_mod( 'custom_logo' );
		$url  = $logo ? wp_get_attachment_image_url( $logo, 'medium' ) : '';
		if ( ! $url && has_site_icon() ) {
			$url = get_site_icon_url( 96 );
		}
		if ( $url ) {
			return '<span class="mydl-a-mark mydl-a-mark-img"><img src="' . esc_url( $url ) . '" alt=""></span>';
		}
		$words    = preg_split( '/\s+/', trim( MYDL_Plugin::org_name() ) );
		$initials = '';
		foreach ( array_slice( array_filter( (array) $words ), 0, 2 ) as $word ) {
			$initials .= mb_strtoupper( mb_substr( $word, 0, 1 ) );
		}
		return '<span class="mydl-a-mark" aria-hidden="true">' . esc_html( '' !== $initials ? $initials : 'P' ) . '</span>';
	}

	/**
	 * Sign-in card.
	 *
	 * @param string $title Organization name.
	 */
	private static function login_view( $title ) {
		$failed  = 'failed' === self::q( 'mydl_login' );
		$locked  = 'locked' === self::q( 'mydl_login' );
		$expired = 'expired' === self::q( 'mydl_login' );
		echo '<div class="mydl-p-login"><div class="mydl-p-login-card">';
		echo '<h2 class="mydl-p-login-title">' . esc_html__( 'Sign in', 'myboardroomvault' ) . '</h2>';
		/* translators: %s: organization name. */
		echo '<p class="mydl-p-login-lead">' . esc_html( sprintf( __( 'Members of %s can see member documents and meetings and send requests. Board members manage the library here too.', 'myboardroomvault' ), $title ) ) . '</p>';
		if ( $failed ) {
			echo '<p class="mydl-p-alert mydl-p-alert-error" role="alert">' . esc_html__( 'That email or password didn’t match. Try again, or reset your password.', 'myboardroomvault' ) . '</p>';
		}
		if ( $locked ) {
			echo '<p class="mydl-p-alert mydl-p-alert-error" role="alert">' . esc_html__( 'Too many attempts. Please wait 15 minutes and try again, or reset your password.', 'myboardroomvault' ) . '</p>';
		}
		if ( $expired ) {
			echo '<p class="mydl-p-alert mydl-p-alert-error" role="alert">' . esc_html__( 'This page had been open too long. Please sign in again.', 'myboardroomvault' ) . '</p>';
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="mydl-p-form">';
		echo '<input type="hidden" name="action" value="mydl_portal_login">';
		wp_nonce_field( 'mydl_portal_login', 'mydl_login_nonce' );
		echo '<p class="mydl-p-field"><label for="mydl-user">' . esc_html__( 'Email or username', 'myboardroomvault' ) . '</label><input type="text" id="mydl-user" name="log" autocomplete="username" required></p>';
		echo '<p class="mydl-p-field"><label for="mydl-pass">' . esc_html__( 'Password', 'myboardroomvault' ) . '</label><input type="password" id="mydl-pass" name="pwd" autocomplete="current-password" required></p>';
		/** This action is documented in wp-login.php: lets security plugins add their fields (for example a CAPTCHA). */
		do_action( 'login_form' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core hook.
		echo '<p class="mydl-p-row"><label class="mydl-p-check"><input type="checkbox" name="rememberme" value="1"> ' . esc_html__( 'Keep me signed in', 'myboardroomvault' ) . '</label><a href="' . esc_url( wp_lostpassword_url( self::url() ) ) . '">' . esc_html__( 'Forgot password?', 'myboardroomvault' ) . '</a></p>';
		echo '<p><button type="submit" class="mydl-button mydl-p-wide">' . esc_html__( 'Sign in', 'myboardroomvault' ) . '</button></p></form>';
		echo '<p class="mydl-p-login-foot">' . esc_html__( 'Need an account? Ask your board or community manager to add you.', 'myboardroomvault' ) . '</p>';
		echo '</div><p class="mydl-p-login-back"><a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Browse public documents without signing in', 'myboardroomvault' ) . '</a></p></div>';
	}

	/**
	 * Tabs the current user can open.
	 *
	 * @return array<string,string>
	 */
	private static function tabs() {
		$tabs = array(
			'documents' => __( 'Documents', 'myboardroomvault' ),
			'meetings'  => __( 'Meetings', 'myboardroomvault' ),
		);
		if ( ! is_user_logged_in() ) {
			return $tabs;
		}
		if ( MYDL_Permissions::can( 'mydl_submit_forms' ) ) {
			$tabs['forms'] = __( 'Requests', 'myboardroomvault' );
		}
		if ( MYDL_Permissions::can( 'mydl_review_forms' ) ) {
			$tabs['inbox'] = __( 'Inbox', 'myboardroomvault' );
		}
		if ( MYDL_Permissions::can( 'mydl_upload_documents' ) || MYDL_Permissions::can( 'mydl_manage_documents' ) ) {
			$tabs['manage'] = __( 'Manage documents', 'myboardroomvault' );
		}
		if ( MYDL_Members::can_manage() ) {
			$tabs['members'] = __( 'Members', 'myboardroomvault' );
		}
		return $tabs;
	}

	/**
	 * Which tab a view belongs to.
	 *
	 * @param string $view View.
	 * @return string
	 */
	private static function tab_of( $view ) {
		$map = array(
			'doc-new'      => 'manage',
			'doc-edit'     => 'manage',
			'templates'    => 'manage',
			'template'     => 'manage',
			'meeting-new'  => 'meetings',
			'meeting-edit' => 'meetings',
			'form'         => 'forms',
			'request'      => 'forms',
			'submission'   => 'inbox',
			'member-new'   => 'members',
			'member-edit'  => 'members',
		);
		return $map[ $view ] ?? $view;
	}

	/**
	 * The portal: top bar, tabs and the current view. Visitors who aren't signed in see public
	 * documents and meetings, and can sign in.
	 *
	 * @param string $name Portal name.
	 * @param bool   $app  Full-screen layout.
	 */
	private static function shell( $name, $app ) {
		$user   = wp_get_current_user();
		$guest  = ! is_user_logged_in();
		$tabs   = self::tabs();
		$view   = sanitize_key( self::q( 'mydl_tab' ) );
		$view   = '' !== $view ? $view : 'documents';
		$tab    = self::tab_of( $view );
		$signin = $guest && ( 'signin' === $view || '' !== self::q( 'mydl_login' ) || ( ! isset( $tabs[ $tab ] ) ) );
		if ( ! $signin && ! isset( $tabs[ $tab ] ) && 'profile' !== $view ) {
			$view = 'documents';
			$tab  = 'documents';
		}
		$site = wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );

		echo '<header class="mydl-a-bar"><div class="mydl-a-wrap mydl-a-bar-in">';
		echo wp_kses( '<a class="mydl-a-brand" href="' . esc_url( self::url() ) . '">' . self::mark() . '<span class="mydl-a-name">' . esc_html( $name ) . '</span></a>', MYDL_Plugin::allowed_html() );
		echo '<div class="mydl-a-side">';
		if ( $guest ) {
			if ( ! $signin ) {
				echo '<a class="mydl-a-signin" href="' . esc_url( self::url( array( 'mydl_tab' => 'signin' ) ) ) . '">' . esc_html__( 'Sign in', 'myboardroomvault' ) . '</a>';
			}
		} else {
			$first = '' !== trim( (string) $user->first_name ) ? $user->first_name : $user->display_name;
			echo '<details class="mydl-a-menu"><summary>' . get_avatar( $user->ID, 32, '', '', array( 'class' => 'mydl-a-avatar' ) ) . '<span class="mydl-a-who">' . esc_html( $first ) . '</span><svg width="12" height="12" viewBox="0 0 12 12" aria-hidden="true"><path d="M2.5 4.5 6 8l3.5-3.5" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg></summary>';
			echo '<div class="mydl-a-pop"><p class="mydl-a-pop-head"><span class="mydl-a-pop-name">' . esc_html( $user->display_name ) . '</span><span class="mydl-a-pop-mail">' . esc_html( $user->user_email ) . '</span></p>';
			echo '<a href="' . esc_url( self::url( array( 'mydl_tab' => 'profile' ) ) ) . '"' . ( 'profile' === $view ? ' aria-current="page"' : '' ) . '>' . esc_html__( 'My profile', 'myboardroomvault' ) . '</a>';
			if ( current_user_can( 'edit_posts' ) ) {
				echo '<a href="' . esc_url( admin_url() ) . '">' . esc_html__( 'WordPress dashboard', 'myboardroomvault' ) . '</a>';
			}
			/* translators: %s: website name. */
			echo '<a href="' . esc_url( home_url( '/' ) ) . '">' . esc_html( sprintf( __( 'Back to %s', 'myboardroomvault' ), $site ) ) . '</a>';
			echo '<a class="mydl-a-out" href="' . esc_url( wp_logout_url( self::url() ) ) . '">' . esc_html__( 'Sign out', 'myboardroomvault' ) . '</a></div></details>';
		}
		echo '</div></div></header>';

		if ( ! $signin ) {
			echo '<nav class="mydl-a-tabs" aria-label="' . esc_attr( $name ) . '"><div class="mydl-a-wrap mydl-a-tabs-in">';
			$inbox_count = ! $guest && MYDL_Permissions::can( 'mydl_review_forms' ) ? MYDL_Forms::count_new() : 0;
			foreach ( $tabs as $key => $label ) {
				$badge = 'inbox' === $key && $inbox_count ? '<span class="mydl-p-badge">' . esc_html( number_format_i18n( $inbox_count ) ) . '</span>' : '';
				printf( '<a href="%1$s"%2$s>%3$s%4$s</a>', esc_url( self::url( array( 'mydl_tab' => $key ) ) ), $key === $tab ? ' class="is-active" aria-current="page"' : '', esc_html( $label ), wp_kses( $badge, MYDL_Plugin::allowed_html() ) );
			}
			echo '</div></nav>';
		}

		echo '<main class="mydl-a-main"><div class="mydl-a-wrap">';
		if ( $signin ) {
			self::login_view( MYDL_Plugin::org_name() );
			echo '</div></main>';
			self::foot( $app, $site );
			return;
		}
		if ( $guest ) {
			/* translators: %s: organization name. */
			echo '<div class="mydl-a-guest"><p>' . esc_html( sprintf( __( 'You’re seeing documents anyone can view. Members of %s can sign in to see member documents and send requests.', 'myboardroomvault' ), MYDL_Plugin::org_name() ) ) . '</p><a class="mydl-button" href="' . esc_url( self::url( array( 'mydl_tab' => 'signin' ) ) ) . '">' . esc_html__( 'Sign in', 'myboardroomvault' ) . '</a></div>';
		}
		self::notices();
		echo '<div class="mydl-p-body">';
		switch ( $view ) {
			case 'meetings':
				self::meetings_view();
				break;
			case 'meeting-new':
			case 'meeting-edit':
				self::meeting_form( 'meeting-edit' === $view ? absint( self::q( 'meeting' ) ) : 0 );
				break;
			case 'manage':
				self::manage_view();
				break;
			case 'doc-new':
			case 'doc-edit':
				self::doc_form( 'doc-edit' === $view ? absint( self::q( 'doc' ) ) : 0 );
				break;
			case 'templates':
			case 'template':
				self::templates_view( 'template' === $view ? self::q( 'use' ) : '' );
				break;
			case 'forms':
				MYDL_Forms::render_requests();
				break;
			case 'form':
				MYDL_Forms::render_form( sanitize_key( self::q( 'type' ) ) );
				break;
			case 'request':
			case 'submission':
				MYDL_Forms::render_submission( absint( self::q( 'id' ) ), 'submission' === $view );
				break;
			case 'inbox':
				MYDL_Forms::render_inbox( sanitize_key( self::q( 'status' ) ) );
				break;
			case 'profile':
				self::profile_view();
				break;
			case 'members':
				MYDL_Members::render_list();
				break;
			case 'member-new':
				MYDL_Members::render_invite();
				break;
			case 'member-edit':
				MYDL_Members::render_edit( absint( self::q( 'user' ) ) );
				break;
			default:
				self::documents_view();
		}
		echo '</div></div></main>';
		self::foot( $app, $site );
	}

	/**
	 * Footer with the way back to the website.
	 *
	 * @param bool   $app  Full-screen layout.
	 * @param string $site Website name.
	 */
	private static function foot( $app, $site ) {
		if ( ! $app ) {
			return;
		}
		/* translators: %s: website name. */
		echo '<footer class="mydl-a-foot"><div class="mydl-a-wrap mydl-a-foot-in"><a href="' . esc_url( home_url( '/' ) ) . '">' . esc_html( sprintf( __( '← Back to %s', 'myboardroomvault' ), $site ) ) . '</a><span>' . esc_html( MYDL_Plugin::org_name() ) . '</span></div></footer>';
	}

	/**
	 * Messages after an action.
	 */
	private static function notices() {
		$ok  = array(
			'saved'          => __( 'Saved.', 'myboardroomvault' ),
			'published'      => __( 'Published. It now shows in the library for everyone allowed to see it.', 'myboardroomvault' ),
			'draft'          => __( 'Saved as a draft. It isn’t shown in the library until you publish it.', 'myboardroomvault' ),
			'nofile'         => __( 'Saved as a draft because it has no file yet. Add a file, then publish.', 'myboardroomvault' ),
			'hidden'         => __( 'Unpublished. It is hidden from the library.', 'myboardroomvault' ),
			'removed'        => __( 'Moved to the trash. An administrator can restore it.', 'myboardroomvault' ),
			'restored'       => __( 'That version is now the current file.', 'myboardroomvault' ),
			'created'        => __( 'Your draft is ready. Click “Edit in Word”, make your changes and save, then upload the file here and publish.', 'myboardroomvault' ),
			'meeting'        => __( 'Meeting saved.', 'myboardroomvault' ),
			'profile'        => __( 'Your profile was updated.', 'myboardroomvault' ),
			'emailpending'   => __( 'Your profile was updated. To change your email, click the link we just sent to your new address. Until then, your current email stays in use.', 'myboardroomvault' ),
			'emailchanged'   => __( 'Your email address was changed.', 'myboardroomvault' ),
			'resetsent'      => __( 'We emailed you a link to choose a new password.', 'myboardroomvault' ),
			'sent'           => __( 'Your request was sent. You will get an email when the board responds.', 'myboardroomvault' ),
			'updated'        => __( 'Request updated.', 'myboardroomvault' ),
			'deleted'        => __( 'The request was deleted.', 'myboardroomvault' ),
			'invited'        => __( 'Invitation sent. They’ll get an email with a link to choose their password.', 'myboardroomvault' ),
			'member'         => __( 'Role saved. It applies the next time they open a page.', 'myboardroomvault' ),
			'resent'         => __( 'A new sign-in link was emailed.', 'myboardroomvault' ),
			'removed-member' => __( 'Access removed. Their documents and requests were kept.', 'myboardroomvault' ),
		);
		$err = array(
			'denied'       => __( 'You don’t have permission to do that.', 'myboardroomvault' ),
			'upload'       => __( 'The file could not be uploaded.', 'myboardroomvault' ),
			'title'        => __( 'Give it a title.', 'myboardroomvault' ),
			'meeting'      => __( 'Give the meeting a name and a date.', 'myboardroomvault' ),
			'emaillink'    => __( 'That email confirmation link has expired or was already used. Change your email again to get a new link.', 'myboardroomvault' ),
			'email'        => __( 'That email address can’t be used.', 'myboardroomvault' ),
			'notsaved'     => __( 'Your profile couldn’t be saved. Please try again.', 'myboardroomvault' ),
			'memberexists' => __( 'Someone with that email already has an account. Find them in the list to change their role.', 'myboardroomvault' ),
			'memberrole'   => __( 'Choose a role you’re allowed to give.', 'myboardroomvault' ),
			'memberemail'  => __( 'The account couldn’t be created. Check the email address and try again.', 'myboardroomvault' ),
			'required'     => __( 'Please fill in the required fields.', 'myboardroomvault' ),
			'template'     => __( 'The document could not be created from that template.', 'myboardroomvault' ),
			'limit'        => __( 'You’ve sent a lot in the last hour. Please try again later.', 'myboardroomvault' ),
		);
		$msg = sanitize_key( self::q( 'mydl_msg' ) );
		$bad = sanitize_key( self::q( 'mydl_err' ) );
		if ( isset( $ok[ $msg ] ) ) {
			echo '<p class="mydl-p-alert mydl-p-alert-ok" role="status">' . esc_html( $ok[ $msg ] ) . '</p>';
		}
		if ( isset( $err[ $bad ] ) ) {
			$detail = 'upload' === $bad ? get_transient( 'mydl_upload_error_' . get_current_user_id() ) : '';
			echo '<p class="mydl-p-alert mydl-p-alert-error" role="alert">' . esc_html( $err[ $bad ] . ( $detail ? ' ' . $detail : '' ) ) . '</p>';
		}
	}

	/**
	 * Section heading with optional actions.
	 *
	 * @param string $title   Title.
	 * @param string $lead    Lead text.
	 * @param array  $actions Label => [url, primary].
	 */
	public static function head( $title, $lead = '', $actions = array() ) {
		echo '<div class="mydl-p-head"><div><h2 class="mydl-p-title">' . esc_html( $title ) . '</h2>' . ( '' !== $lead ? '<p class="mydl-p-lead">' . esc_html( $lead ) . '</p>' : '' ) . '</div>';
		if ( $actions ) {
			echo '<div class="mydl-p-actions">';
			foreach ( $actions as $label => $action ) {
				printf( '<a class="mydl-button%1$s" href="%2$s">%3$s</a>', empty( $action[1] ) ? ' mydl-button-ghost' : '', esc_url( $action[0] ), esc_html( $label ) );
			}
			echo '</div>';
		}
		echo '</div>';
	}

	/**
	 * Documents tab: the library, plus add buttons for people who can add documents.
	 */
	private static function documents_view() {
		if ( MYDL_Permissions::can( 'mydl_upload_documents' ) || MYDL_Permissions::can( 'mydl_manage_documents' ) ) {
			echo '<div class="mydl-p-toolbar"><a class="mydl-button" href="' . esc_url( self::url( array( 'mydl_tab' => 'doc-new' ) ) ) . '">' . esc_html__( 'Upload document', 'myboardroomvault' ) . '</a><a class="mydl-button mydl-button-ghost" href="' . esc_url( self::url( array( 'mydl_tab' => 'templates' ) ) ) . '">' . esc_html__( 'New from template', 'myboardroomvault' ) . '</a></div>';
		}
		$html = MYDL_Library::render(
			array(
				'view'  => 'documents',
				'title' => __( 'Documents', 'myboardroomvault' ),
			)
		);
		echo wp_kses( $html, MYDL_Plugin::allowed_html() );
	}

	/**
	 * Meetings tab.
	 */
	private static function meetings_view() {
		$manage = MYDL_Permissions::can( 'mydl_manage_meetings' );
		if ( $manage ) {
			echo '<div class="mydl-p-toolbar"><a class="mydl-button" href="' . esc_url( self::url( array( 'mydl_tab' => 'meeting-new' ) ) ) . '">' . esc_html__( 'New meeting', 'myboardroomvault' ) . '</a></div>';
		}
		$html = MYDL_Library::render(
			array(
				'view'  => 'meetings',
				'title' => __( 'Meetings', 'myboardroomvault' ),
			)
		);
		echo wp_kses( $html, MYDL_Plugin::allowed_html() );
		if ( ! $manage ) {
			return;
		}
		$meetings = get_posts(
			array(
				'post_type'      => MYDL_Post_Types::MEETING,
				'post_status'    => array( 'publish', 'draft' ),
				'posts_per_page' => 30,
				'meta_key'       => '_mydl_meeting_date', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Sort by meeting date.
				'orderby'        => 'meta_value',
				'order'          => 'DESC',
			)
		);
		echo '<section class="mydl-p-panel"><h3 class="mydl-p-h3">' . esc_html__( 'Edit meetings', 'myboardroomvault' ) . '</h3>';
		if ( ! $meetings ) {
			echo '<p class="mydl-p-empty">' . esc_html__( 'No meetings yet. Add the next meeting to post its notice, agenda and minutes.', 'myboardroomvault' ) . '</p></section>';
			return;
		}
		echo '<table class="mydl-p-table"><thead><tr><th scope="col">' . esc_html__( 'Meeting', 'myboardroomvault' ) . '</th><th scope="col">' . esc_html__( 'Paperwork', 'myboardroomvault' ) . '</th><th scope="col"><span class="screen-reader-text">' . esc_html__( 'Actions', 'myboardroomvault' ) . '</span></th></tr></thead><tbody>';
		foreach ( $meetings as $meeting ) {
			$date  = (string) get_post_meta( $meeting->ID, '_mydl_meeting_date', true );
			$found = MYDL_Templates::found_documents( $meeting->ID );
			echo '<tr><td><span class="mydl-p-strong">' . esc_html( get_the_title( $meeting ) ) . '</span>' . ( 'publish' !== $meeting->post_status ? ' <span class="mydl-p-pill">' . esc_html__( 'Draft', 'myboardroomvault' ) . '</span>' : '' ) . '<span class="mydl-p-muted">' . esc_html( $date ? MYDL_Library::format_date( $date ) : '' ) . '</span></td><td class="mydl-p-paper">';
			foreach ( array(
				'agenda'  => __( 'Agenda', 'myboardroomvault' ),
				'minutes' => __( 'Minutes', 'myboardroomvault' ),
			) as $role => $label ) {
				printf( '<span class="mydl-p-chip%1$s">%2$s</span>', isset( $found[ $role ] ) ? ' is-done' : '', esc_html( $label ) );
			}
			echo '</td><td class="mydl-p-right"><a class="mydl-button mydl-button-ghost mydl-button-sm" href="' . esc_url(
				self::url(
					array(
						'mydl_tab' => 'meeting-edit',
						'meeting'  => $meeting->ID,
					)
				)
			) . '">' . esc_html__( 'Edit', 'myboardroomvault' ) . '</a></td></tr>';
		}
		echo '</tbody></table></section>';
	}

	/**
	 * Manage documents tab.
	 */
	private static function manage_view() {
		$all    = MYDL_Permissions::can( 'mydl_manage_documents' );
		$status = sanitize_key( self::q( 'status' ) );
		$args   = array(
			'post_type'      => MYDL_Post_Types::DOCUMENT,
			'post_status'    => in_array( $status, array( 'draft', 'publish' ), true ) ? $status : array( 'publish', 'draft', 'pending', 'future', 'private' ),
			'posts_per_page' => 100,
			'orderby'        => 'modified',
			'order'          => 'DESC',
		);
		if ( ! $all || '1' === self::q( 'mine' ) ) {
			$args['author'] = get_current_user_id();
		}
		self::head(
			__( 'Manage documents', 'myboardroomvault' ),
			$all ? __( 'Every document, including drafts. Drafts are only visible here.', 'myboardroomvault' ) : __( 'The documents you have added, including drafts.', 'myboardroomvault' ),
			array(
				__( 'Upload document', 'myboardroomvault' )   => array( self::url( array( 'mydl_tab' => 'doc-new' ) ), true ),
				__( 'New from template', 'myboardroomvault' ) => array( self::url( array( 'mydl_tab' => 'templates' ) ), false ),
			)
		);
		$filters = array(
			''        => __( 'All', 'myboardroomvault' ),
			'draft'   => __( 'Drafts', 'myboardroomvault' ),
			'publish' => __( 'Published', 'myboardroomvault' ),
		);
		echo '<nav class="mydl-p-filters" aria-label="' . esc_attr__( 'Filter', 'myboardroomvault' ) . '">';
		foreach ( $filters as $key => $label ) {
			printf(
				'<a href="%1$s"%2$s>%3$s</a>',
				esc_url(
					self::url(
						array_filter(
							array(
								'mydl_tab' => 'manage',
								'status'   => $key,
							)
						)
					)
				),
				$key === $status ? ' class="is-active" aria-current="true"' : '',
				esc_html( $label )
			);
		}
		echo '</nav>';
		$docs = get_posts( $args );
		if ( ! $docs ) {
			echo '<p class="mydl-p-empty">' . esc_html__( 'No documents here yet.', 'myboardroomvault' ) . '</p>';
			return;
		}
		echo '<table class="mydl-p-table"><thead><tr><th scope="col">' . esc_html__( 'Document', 'myboardroomvault' ) . '</th><th scope="col">' . esc_html__( 'Status', 'myboardroomvault' ) . '</th><th scope="col">' . esc_html__( 'Who can see it', 'myboardroomvault' ) . '</th><th scope="col">' . esc_html__( 'Updated', 'myboardroomvault' ) . '</th><th scope="col"><span class="screen-reader-text">' . esc_html__( 'Actions', 'myboardroomvault' ) . '</span></th></tr></thead><tbody>';
		foreach ( $docs as $doc ) {
			$current = MYDL_Storage::current( $doc->ID );
			$type    = $current ? MYDL_Storage::type_label( $current ) : '';
			$live    = 'publish' === $doc->post_status;
			$icon    = $type ? MYDL_Library::file_icon( $type, 26 ) : '';
			echo '<tr><td><div class="mydl-p-doc">' . wp_kses( $icon, MYDL_Plugin::allowed_html() ) . '<div><a class="mydl-p-strong" href="' . esc_url(
				self::url(
					array(
						'mydl_tab' => 'doc-edit',
						'doc'      => $doc->ID,
					)
				)
			) . '">' . esc_html( get_the_title( $doc ) ) . '</a>';
			echo '<span class="mydl-p-muted">' . esc_html( $current ? size_format( (int) $current['size'] ) : __( 'No file yet', 'myboardroomvault' ) ) . '</span></div></div></td>';
			printf( '<td><span class="mydl-p-pill %1$s">%2$s</span></td>', $live ? 'is-live' : 'is-draft', esc_html( $live ? __( 'Published', 'myboardroomvault' ) : __( 'Draft', 'myboardroomvault' ) ) );
			echo '<td class="mydl-p-muted-cell">' . esc_html( MYDL_Admin::access_summary( $doc->ID ) ) . '</td>';
			echo '<td class="mydl-p-muted-cell">' . esc_html( get_the_modified_date( '', $doc ) ) . '</td>';
			echo '<td class="mydl-p-right"><a class="mydl-button mydl-button-ghost mydl-button-sm" href="' . esc_url(
				self::url(
					array(
						'mydl_tab' => 'doc-edit',
						'doc'      => $doc->ID,
					)
				)
			) . '">' . esc_html__( 'Edit', 'myboardroomvault' ) . '</a></td></tr>';
		}
		echo '</tbody></table>';
	}

	/**
	 * Visibility choices.
	 *
	 * @param string   $level   Current level.
	 * @param string[] $roles   Current roles.
	 * @param string   $inherit Inherit label.
	 * @param string   $prefix  Field prefix.
	 */
	private static function visibility_fields( $level, $roles, $inherit, $prefix = 'mydl' ) {
		$choices = array(
			'inherit' => array( $inherit, '' ),
			'public'  => array( __( 'Everyone', 'myboardroomvault' ), __( 'Anyone visiting the website', 'myboardroomvault' ) ),
			'members' => array( __( 'Members', 'myboardroomvault' ), __( 'People who sign in', 'myboardroomvault' ) ),
			'roles'   => array( __( 'Specific roles', 'myboardroomvault' ), __( 'Only the roles you tick', 'myboardroomvault' ) ),
		);
		echo '<fieldset class="mydl-p-choices" data-mydl-access><legend>' . esc_html__( 'Who can see it', 'myboardroomvault' ) . '</legend>';
		foreach ( $choices as $value => $choice ) {
			printf(
				'<label class="mydl-p-choice"><input type="radio" name="%1$s_access" value="%2$s"%3$s><span><span class="mydl-p-choice-label">%4$s</span>%5$s</span></label>',
				esc_attr( $prefix ),
				esc_attr( $value ),
				checked( $level, $value, false ),
				esc_html( $choice[0] ),
				'' !== $choice[1] ? '<span class="mydl-p-choice-hint">' . esc_html( $choice[1] ) . '</span>' : ''
			);
		}
		echo '<div class="mydl-p-roles"' . ( 'roles' === $level ? '' : ' hidden' ) . '>';
		foreach ( wp_roles()->get_names() as $slug => $name ) {
			printf( '<label class="mydl-p-check"><input type="checkbox" name="%1$s_roles[]" value="%2$s"%3$s> %4$s</label>', esc_attr( $prefix ), esc_attr( $slug ), checked( in_array( $slug, $roles, true ), true, false ), esc_html( translate_user_role( $name ) ) );
		}
		echo '</div></fieldset>';
	}

	/**
	 * Add or edit a document.
	 *
	 * @param int $doc_id Document ID or 0.
	 */
	private static function doc_form( $doc_id ) {
		if ( $doc_id && ! MYDL_Permissions::can_edit_document( $doc_id ) ) {
			echo '<p class="mydl-p-empty">' . esc_html__( 'You can’t edit this document.', 'myboardroomvault' ) . '</p>';
			return;
		}
		if ( ! $doc_id && ! MYDL_Permissions::can( 'mydl_upload_documents' ) && ! MYDL_Permissions::can( 'mydl_manage_documents' ) ) {
			echo '<p class="mydl-p-empty">' . esc_html__( 'You can’t add documents.', 'myboardroomvault' ) . '</p>';
			return;
		}
		$post     = $doc_id ? get_post( $doc_id ) : null;
		$rule     = $doc_id ? MYDL_Access::own_rule( $doc_id ) : array(
			'level' => 'inherit',
			'roles' => array(),
		);
		$versions = $doc_id ? MYDL_Storage::versions( $doc_id ) : array();
		$current  = $doc_id ? MYDL_Storage::current_index( $doc_id ) : -1;
		$meeting  = $doc_id ? (int) get_post_meta( $doc_id, '_mydl_meeting_id', true ) : absint( self::q( 'meeting' ) );
		$role     = $doc_id ? (string) get_post_meta( $doc_id, '_mydl_meeting_role', true ) : sanitize_key( self::q( 'role' ) );
		$cats     = $doc_id ? wp_get_object_terms( $doc_id, MYDL_Post_Types::CATEGORY, array( 'fields' => 'ids' ) ) : array();
		$cats     = is_array( $cats ) ? array_map( 'intval', $cats ) : array();
		$live     = $post && 'publish' === $post->post_status;

		self::head( $doc_id ? __( 'Edit document', 'myboardroomvault' ) : __( 'Upload a document', 'myboardroomvault' ), '', array( __( 'Back to documents', 'myboardroomvault' ) => array( self::url( array( 'mydl_tab' => 'manage' ) ), false ) ) );
		echo wp_kses( self::form( 'doc_save', true, 'mydl-p-docform' ), MYDL_Plugin::allowed_html() );
		echo '<input type="hidden" name="mydl_doc" value="' . esc_attr( (string) $doc_id ) . '">';
		echo '<div class="mydl-p-grid"><div class="mydl-p-main">';
		echo '<p class="mydl-p-field"><label for="mydl-title">' . esc_html__( 'Title', 'myboardroomvault' ) . '</label><input type="text" id="mydl-title" name="mydl_title" maxlength="200" value="' . esc_attr( $post ? $post->post_title : '' ) . '" placeholder="' . esc_attr__( 'Leave blank to use the file name', 'myboardroomvault' ) . '"></p>';

		if ( $current >= 0 ) {
			$record = $versions[ $current ];
			echo wp_kses( '<div class="mydl-p-file">' . MYDL_Library::file_icon( MYDL_Storage::type_label( $record ), 34 ) . '<div><span class="mydl-p-strong">' . esc_html( $record['name'] ) . '</span>', MYDL_Plugin::allowed_html() );
			/* translators: 1: size, 2: version number. */
			echo '<span class="mydl-p-muted">' . esc_html( sprintf( __( '%1$s, version %2$d', 'myboardroomvault' ), size_format( (int) $record['size'] ), $current + 1 ) ) . '</span></div>';
			$docx = 'docx' === MYDL_Storage::preview_kind( $record );
			printf( '<a class="mydl-button mydl-button-sm%1$s" href="%2$s">%3$s</a>', $docx ? '' : ' mydl-button-ghost', esc_url( MYDL_Download::url( $doc_id ) ), esc_html( $docx ? __( 'Edit in Word', 'myboardroomvault' ) : __( 'Download', 'myboardroomvault' ) ) );
			echo '</div>';
		}
		echo '<div class="mydl-p-drop" data-mydl-drop><span class="mydl-p-strong">' . esc_html( $current >= 0 ? __( 'Upload a new version', 'myboardroomvault' ) : __( 'Choose the file', 'myboardroomvault' ) ) . '</span>';
		/* translators: %s: maximum upload size. */
		echo '<span class="mydl-p-muted" data-mydl-drop-hint>' . esc_html( sprintf( __( 'PDF, Word, Excel, PowerPoint or images, up to %s. The link stays the same when you replace a file.', 'myboardroomvault' ), size_format( wp_max_upload_size() ) ) ) . '</span>';
		echo '<input type="file" name="mydl_file" id="mydl-file"' . ( $current < 0 ? '' : '' ) . '></div>';
		if ( $current >= 0 ) {
			echo '<p class="mydl-p-field"><label for="mydl-note">' . esc_html__( 'What changed? (optional)', 'myboardroomvault' ) . '</label><input type="text" id="mydl-note" name="mydl_note" maxlength="200"></p>';
		}
		echo '<p class="mydl-p-field"><label for="mydl-excerpt">' . esc_html__( 'Description (optional)', 'myboardroomvault' ) . '</label><textarea id="mydl-excerpt" name="mydl_excerpt" rows="2" maxlength="300">' . esc_textarea( $post ? $post->post_excerpt : '' ) . '</textarea></p>';

		if ( count( $versions ) > 1 ) {
			echo '<h3 class="mydl-p-h3">' . esc_html__( 'Version history', 'myboardroomvault' ) . '</h3><ol class="mydl-p-versions">';
			for ( $i = count( $versions ) - 1; $i >= 0; $i-- ) {
				$v = $versions[ $i ];
				/* translators: 1: version number, 2: date. */
				echo '<li><span>' . esc_html( sprintf( __( 'Version %1$d, %2$s', 'myboardroomvault' ), $i + 1, wp_date( get_option( 'date_format' ), (int) $v['uploaded'] ) ) ) . ( ! empty( $v['note'] ) ? ' <span class="mydl-p-muted">' . esc_html( (string) $v['note'] ) . '</span>' : '' ) . '</span>';
				if ( $i === $current ) {
					echo '<span class="mydl-p-pill is-live">' . esc_html__( 'Current', 'myboardroomvault' ) . '</span>';
				} else {
					printf( '<button type="submit" class="mydl-p-link" name="mydl_restore" value="%1$d">%2$s</button>', (int) $i, esc_html__( 'Make current', 'myboardroomvault' ) );
				}
				echo '</li>';
			}
			echo '</ol>';
		}
		echo '</div><aside class="mydl-p-side">';
		self::visibility_fields( $rule['level'], $rule['roles'], __( 'Same as its category or meeting', 'myboardroomvault' ) );

		$terms = get_terms(
			array(
				'taxonomy'   => MYDL_Post_Types::CATEGORY,
				'hide_empty' => false,
			)
		);
		if ( is_array( $terms ) && $terms ) {
			echo '<fieldset class="mydl-p-choices"><legend>' . esc_html__( 'Categories', 'myboardroomvault' ) . '</legend><div class="mydl-p-checklist">';
			foreach ( $terms as $term ) {
				printf( '<label class="mydl-p-check"><input type="checkbox" name="mydl_cats[]" value="%1$d"%2$s> %3$s</label>', (int) $term->term_id, checked( in_array( (int) $term->term_id, $cats, true ), true, false ), esc_html( $term->name ) );
			}
			echo '</div></fieldset>';
		}
		$meetings = MYDL_Permissions::attachable_meetings();
		echo '<p class="mydl-p-field"><label for="mydl-meeting">' . esc_html__( 'Meeting (optional)', 'myboardroomvault' ) . '</label><select id="mydl-meeting" name="mydl_meeting_id"><option value="0">' . esc_html__( 'Not part of a meeting', 'myboardroomvault' ) . '</option>';
		foreach ( $meetings as $item ) {
			$date = (string) get_post_meta( $item->ID, '_mydl_meeting_date', true );
			printf( '<option value="%1$d"%2$s>%3$s</option>', (int) $item->ID, selected( $meeting, $item->ID, false ), esc_html( ( $date ? MYDL_Library::format_date( $date ) . ' – ' : '' ) . get_the_title( $item ) ) );
		}
		echo '</select></p>';
		$all_roles = array(
			''        => __( 'Work it out from the title', 'myboardroomvault' ),
			'agenda'  => __( 'Agenda', 'myboardroomvault' ),
			'minutes' => __( 'Minutes', 'myboardroomvault' ),
			'packet'  => __( 'Board packet', 'myboardroomvault' ),
			'other'   => __( 'Other meeting document', 'myboardroomvault' ),
		);
		if ( MYDL_Permissions::can_set_official_role() ) {
			$roles_list = $all_roles;
		} elseif ( in_array( $role, array( 'agenda', 'minutes', 'packet' ), true ) ) {
			$roles_list = array( $role => $all_roles[ $role ] ); // Set by a manager; kept as it is.
		} else {
			$roles_list = array( 'other' => $all_roles['other'] );
		}
		echo '<p class="mydl-p-field"><label for="mydl-role">' . esc_html__( 'In the meeting this is the', 'myboardroomvault' ) . '</label><select id="mydl-role" name="mydl_meeting_role">';
		foreach ( $roles_list as $value => $label ) {
			printf( '<option value="%1$s"%2$s>%3$s</option>', esc_attr( $value ), selected( $role, $value, false ), esc_html( $label ) );
		}
		echo '</select></p>';

		echo '<div class="mydl-p-save">';
		if ( $live ) {
			echo '<button type="submit" class="mydl-button" name="mydl_status" value="publish">' . esc_html__( 'Update', 'myboardroomvault' ) . '</button>';
			echo '<button type="submit" class="mydl-button mydl-button-ghost" name="mydl_status" value="draft">' . esc_html__( 'Unpublish', 'myboardroomvault' ) . '</button>';
		} else {
			echo '<button type="submit" class="mydl-button" name="mydl_status" value="publish">' . esc_html__( 'Publish', 'myboardroomvault' ) . '</button>';
			echo '<button type="submit" class="mydl-button mydl-button-ghost" name="mydl_status" value="draft">' . esc_html__( 'Save draft', 'myboardroomvault' ) . '</button>';
		}
		echo '</div>';
		echo '</aside></div></form>';

		if ( $doc_id ) {
			echo wp_kses( '<div class="mydl-p-danger" data-mydl-confirm>' . self::form( 'doc_trash' ) . '<input type="hidden" name="mydl_doc" value="' . esc_attr( (string) $doc_id ) . '">', MYDL_Plugin::allowed_html() );
			echo '<button type="button" class="mydl-p-link mydl-p-link-danger" data-mydl-confirm-open>' . esc_html__( 'Remove this document', 'myboardroomvault' ) . '</button>';
			echo '<span class="mydl-p-confirm" hidden>' . esc_html__( 'Move it to the trash?', 'myboardroomvault' ) . ' <button type="submit" class="mydl-button mydl-button-danger mydl-button-sm">' . esc_html__( 'Yes, remove it', 'myboardroomvault' ) . '</button> <button type="button" class="mydl-p-link" data-mydl-confirm-cancel>' . esc_html__( 'Cancel', 'myboardroomvault' ) . '</button></span></form></div>';
		}
	}

	/**
	 * Template gallery and form.
	 *
	 * @param string $use Chosen template ('builtin:key' or 'custom:id').
	 */
	private static function templates_view( $use ) {
		if ( ! MYDL_Permissions::can( 'mydl_upload_documents' ) && ! MYDL_Permissions::can( 'mydl_manage_documents' ) ) {
			echo '<p class="mydl-p-empty">' . esc_html__( 'You can’t add documents.', 'myboardroomvault' ) . '</p>';
			return;
		}
		$all                = MYDL_Templates::registry();
		$custom             = MYDL_Templates::custom();
		list( $type, $key ) = array_pad( explode( ':', $use, 2 ), 2, '' );
		if ( ( 'builtin' === $type && isset( $all[ $key ] ) ) || ( 'custom' === $type && isset( $custom[ $key ] ) ) ) {
			$name       = 'builtin' === $type ? $all[ $key ]['name'] : $custom[ $key ]['name'];
			$is_meeting = 'custom' === $type || $all[ $key ]['meeting'];
			$preset     = absint( self::q( 'meeting' ) );
			/* translators: %s: template name. */
			self::head( sprintf( __( 'New document from the %s template', 'myboardroomvault' ), $name ), __( 'You’ll get a draft with the filled-in Word file. Edit it in Word, upload the saved file and publish.', 'myboardroomvault' ), array( __( 'All templates', 'myboardroomvault' ) => array( self::url( array( 'mydl_tab' => 'templates' ) ), false ) ) );
			echo wp_kses( self::form( 'from_template', false, 'mydl-p-panel mydl-p-tplform' ), MYDL_Plugin::allowed_html() );
			echo '<input type="hidden" name="mydl_source" value="' . esc_attr( $type . ':' . $key ) . '"><div class="mydl-p-cols">';
			if ( $is_meeting ) {
				$meetings = MYDL_Permissions::attachable_meetings();
				$can_new  = MYDL_Permissions::can( 'mydl_manage_meetings' );
				echo '<p class="mydl-p-field"><label for="mydl-pick">' . esc_html__( 'Meeting', 'myboardroomvault' ) . '</label><select id="mydl-pick" name="mydl_meeting_id" data-mydl-meeting-pick data-mydl-template-name="' . esc_attr( $name ) . '"><option value="0">' . esc_html__( 'Not for a particular meeting', 'myboardroomvault' ) . '</option>';
				foreach ( $meetings as $item ) {
					$date = (string) get_post_meta( $item->ID, '_mydl_meeting_date', true );
					printf( '<option value="%1$d" data-title="%4$s"%2$s>%3$s</option>', (int) $item->ID, selected( $preset, $item->ID, false ), esc_html( ( $date ? MYDL_Library::format_date( $date ) . ' – ' : '' ) . get_the_title( $item ) ), esc_attr( get_the_title( $item ) ) );
				}
				if ( $can_new ) {
					echo '<option value="new"' . selected( ! $meetings && 'builtin' === $type, true, false ) . '>' . esc_html__( '+ New meeting…', 'myboardroomvault' ) . '</option>';
				}
				echo '</select></p>';
			}
			$default = $preset && MYDL_Post_Types::MEETING === get_post_type( $preset ) ? get_the_title( $preset ) . ' ' . $name : $name;
			echo '<p class="mydl-p-field"><label for="mydl-tpl-title">' . esc_html__( 'Document title', 'myboardroomvault' ) . '</label><input type="text" id="mydl-tpl-title" name="mydl_title" maxlength="200" value="' . esc_attr( $default ) . '" required data-mydl-title-target></p>';
			echo '</div>';
			if ( $is_meeting && MYDL_Permissions::can( 'mydl_manage_meetings' ) ) {
				echo '<fieldset class="mydl-p-subform" data-mydl-new-meeting hidden><legend>' . esc_html__( 'New meeting', 'myboardroomvault' ) . '</legend><div class="mydl-p-cols">';
				self::meeting_inputs( 'mydl_new_', null );
				echo '</div></fieldset>';
			}
			echo '<p class="mydl-p-save"><button type="submit" class="mydl-button">' . esc_html__( 'Create draft', 'myboardroomvault' ) . '</button></p>';
			echo '<p class="mydl-p-muted">' . esc_html__( 'Templates are a starting point. Check your governing documents and state law for any requirements.', 'myboardroomvault' ) . '</p></form>';
			return;
		}

		self::head( __( 'New from template', 'myboardroomvault' ), __( 'Professional templates filled in with your organization’s details. Pick one to create a draft.', 'myboardroomvault' ) );
		foreach ( MYDL_Templates::groups() as $group => $label ) {
			echo '<h3 class="mydl-p-h3">' . esc_html( $label ) . '</h3><ul class="mydl-p-tpls">';
			foreach ( $all as $tkey => $template ) {
				if ( $group === $template['group'] ) {
					printf(
						'<li><a href="%1$s"><span class="mydl-p-strong">%2$s</span><span class="mydl-p-muted">%3$s</span></a></li>',
						esc_url(
							self::url(
								array_filter(
									array(
										'mydl_tab' => 'template',
										'use'      => 'builtin:' . $tkey,
										'meeting'  => absint( self::q( 'meeting' ) ),
									)
								)
							)
						),
						esc_html( $template['name'] ),
						esc_html( $template['description'] )
					);
				}
			}
			echo '</ul>';
		}
		if ( $custom ) {
			echo '<h3 class="mydl-p-h3">' . esc_html__( 'Your templates', 'myboardroomvault' ) . '</h3><ul class="mydl-p-tpls">';
			foreach ( $custom as $id => $template ) {
				printf(
					'<li><a href="%1$s"><span class="mydl-p-strong">%2$s</span><span class="mydl-p-muted">%3$s</span></a></li>',
					esc_url(
						self::url(
							array(
								'mydl_tab' => 'template',
								'use'      => 'custom:' . $id,
							)
						)
					),
					esc_html( $template['name'] ),
					esc_html( '' !== $template['description'] ? $template['description'] : __( 'Your own Word template.', 'myboardroomvault' ) )
				);
			}
			echo '</ul>';
		}
	}

	/**
	 * Meeting fields.
	 *
	 * @param string       $prefix Name prefix.
	 * @param WP_Post|null $post   Meeting being edited.
	 */
	private static function meeting_inputs( $prefix, $post ) {
		$id    = $post ? $post->ID : 0;
		$types = MYDL_Meetings::types();
		$cur   = $id ? wp_get_object_terms( $id, MYDL_Post_Types::MEETING_TYPE, array( 'fields' => 'ids' ) ) : array();
		$cur   = is_array( $cur ) && $cur ? (int) $cur[0] : 0;
		echo '<p class="mydl-p-field"><label for="' . esc_attr( $prefix ) . 'title">' . esc_html__( 'Meeting name', 'myboardroomvault' ) . '</label><input type="text" id="' . esc_attr( $prefix ) . 'title" name="' . esc_attr( $prefix ) . 'title" maxlength="200" value="' . esc_attr( $post ? $post->post_title : '' ) . '" placeholder="' . esc_attr__( 'For example: November Board Meeting', 'myboardroomvault' ) . '"' . ( $post ? ' required' : '' ) . '></p>';
		echo '<p class="mydl-p-field"><label for="' . esc_attr( $prefix ) . 'date">' . esc_html__( 'Date', 'myboardroomvault' ) . '</label><input type="date" id="' . esc_attr( $prefix ) . 'date" name="' . esc_attr( $prefix ) . 'date" value="' . esc_attr( $id ? (string) get_post_meta( $id, '_mydl_meeting_date', true ) : '' ) . '"' . ( $post ? ' required' : '' ) . '></p>';
		echo '<p class="mydl-p-field"><label for="' . esc_attr( $prefix ) . 'time">' . esc_html__( 'Start time', 'myboardroomvault' ) . '</label><input type="time" id="' . esc_attr( $prefix ) . 'time" name="' . esc_attr( $prefix ) . 'time" value="' . esc_attr( $id ? (string) get_post_meta( $id, '_mydl_meeting_time', true ) : '' ) . '"></p>';
		echo '<p class="mydl-p-field"><label for="' . esc_attr( $prefix ) . 'location">' . esc_html__( 'Location', 'myboardroomvault' ) . '</label><input type="text" id="' . esc_attr( $prefix ) . 'location" name="' . esc_attr( $prefix ) . 'location" maxlength="200" value="' . esc_attr( $id ? (string) get_post_meta( $id, '_mydl_meeting_location', true ) : '' ) . '" placeholder="' . esc_attr__( 'Clubhouse, address, or video link', 'myboardroomvault' ) . '"></p>';
		if ( $types ) {
			echo '<p class="mydl-p-field"><label for="' . esc_attr( $prefix ) . 'type">' . esc_html__( 'Type of meeting', 'myboardroomvault' ) . '</label><select id="' . esc_attr( $prefix ) . 'type" name="' . esc_attr( $prefix ) . 'type"><option value="0">' . esc_html__( 'None', 'myboardroomvault' ) . '</option>';
			foreach ( $types as $term ) {
				printf( '<option value="%1$d"%2$s>%3$s</option>', (int) $term->term_id, selected( $cur, $term->term_id, false ), esc_html( $term->name ) );
			}
			echo '</select></p>';
		}
	}

	/**
	 * Add or edit a meeting.
	 *
	 * @param int $meeting_id Meeting ID or 0.
	 */
	private static function meeting_form( $meeting_id ) {
		if ( ! MYDL_Permissions::can( 'mydl_manage_meetings' ) ) {
			echo '<p class="mydl-p-empty">' . esc_html__( 'You can’t manage meetings.', 'myboardroomvault' ) . '</p>';
			return;
		}
		$post = $meeting_id ? get_post( $meeting_id ) : null;
		if ( $meeting_id && ( ! $post || MYDL_Post_Types::MEETING !== $post->post_type ) ) {
			echo '<p class="mydl-p-empty">' . esc_html__( 'That meeting was not found.', 'myboardroomvault' ) . '</p>';
			return;
		}
		$rule = $meeting_id ? MYDL_Access::own_rule( $meeting_id ) : array(
			'level' => 'inherit',
			'roles' => array(),
		);
		self::head( $meeting_id ? __( 'Edit meeting', 'myboardroomvault' ) : __( 'New meeting', 'myboardroomvault' ), '', array( __( 'Back to meetings', 'myboardroomvault' ) => array( self::url( array( 'mydl_tab' => 'meetings' ) ), false ) ) );
		echo wp_kses( self::form( 'meeting_save' ), MYDL_Plugin::allowed_html() );
		echo '<input type="hidden" name="mydl_meeting" value="' . esc_attr( (string) $meeting_id ) . '"><div class="mydl-p-grid"><div class="mydl-p-main"><div class="mydl-p-cols">';
		self::meeting_inputs(
			'mydl_meeting_',
			$post ? $post : new WP_Post(
				(object) array(
					'ID'         => 0,
					'post_title' => '',
				)
			)
		);
		echo '</div>';

		if ( $meeting_id ) {
			$found = MYDL_Templates::found_documents( $meeting_id );
			echo '<h3 class="mydl-p-h3">' . esc_html__( 'Paperwork', 'myboardroomvault' ) . '</h3><ul class="mydl-p-paperlist">';
			foreach ( array(
				'notice'  => array( __( 'Notice of meeting', 'myboardroomvault' ), 'other' ),
				'agenda'  => array( __( 'Agenda', 'myboardroomvault' ), 'agenda' ),
				'packet'  => array( __( 'Board packet', 'myboardroomvault' ), 'packet' ),
				'minutes' => array( __( 'Minutes', 'myboardroomvault' ), 'minutes' ),
			) as $key => $item ) {
				echo '<li><span class="mydl-p-strong">' . esc_html( $item[0] ) . '</span>';
				if ( isset( $found[ $key ] ) ) {
					$doc = (int) $found[ $key ];
					printf( '<span class="mydl-p-pill %1$s">%2$s</span>', 'publish' === get_post_status( $doc ) ? 'is-live' : 'is-draft', esc_html( 'publish' === get_post_status( $doc ) ? __( 'Posted', 'myboardroomvault' ) : __( 'Draft', 'myboardroomvault' ) ) );
					if ( MYDL_Permissions::can_edit_document( $doc ) ) {
						printf(
							'<a class="mydl-button mydl-button-ghost mydl-button-sm" href="%1$s">%2$s</a>',
							esc_url(
								self::url(
									array(
										'mydl_tab' => 'doc-edit',
										'doc'      => $doc,
									)
								)
							),
							esc_html__( 'Open', 'myboardroomvault' )
						);
					}
				} else {
					echo '<span class="mydl-p-pill">' . esc_html__( 'Not added', 'myboardroomvault' ) . '</span>';
					if ( 'packet' !== $key ) {
						printf(
							'<a class="mydl-button mydl-button-ghost mydl-button-sm" href="%1$s">%2$s</a>',
							esc_url(
								self::url(
									array(
										'mydl_tab' => 'template',
										'use'      => 'builtin:' . $key,
										'meeting'  => $meeting_id,
									)
								)
							),
							esc_html__( 'Start from template', 'myboardroomvault' )
						);
					}
					printf(
						'<a class="mydl-button mydl-button-ghost mydl-button-sm" href="%1$s">%2$s</a>',
						esc_url(
							self::url(
								array(
									'mydl_tab' => 'doc-new',
									'meeting'  => $meeting_id,
									'role'     => $item[1],
								)
							)
						),
						esc_html__( 'Upload', 'myboardroomvault' )
					);
				}
				echo '</li>';
			}
			echo '</ul>';
		}
		echo '</div><aside class="mydl-p-side">';
		self::visibility_fields( $rule['level'], $rule['roles'], __( 'Same as library default', 'myboardroomvault' ), 'mydl_meeting' );
		$draft = $post && 'publish' !== $post->post_status;
		echo '<div class="mydl-p-save"><button type="submit" class="mydl-button" name="mydl_meeting_status" value="publish">' . esc_html( $post && ! $draft ? __( 'Update', 'myboardroomvault' ) : __( 'Publish meeting', 'myboardroomvault' ) ) . '</button><button type="submit" class="mydl-button mydl-button-ghost" name="mydl_meeting_status" value="draft">' . esc_html( $post && ! $draft ? __( 'Hide meeting', 'myboardroomvault' ) : __( 'Save draft', 'myboardroomvault' ) ) . '</button></div>';
		echo '</aside></div></form>';
	}

	/**
	 * My profile.
	 */
	private static function profile_view() {
		$user = wp_get_current_user();
		self::head( __( 'My profile', 'myboardroomvault' ), __( 'Your name and email are used on requests you send and on emails from the portal.', 'myboardroomvault' ) );
		echo wp_kses( self::form( 'profile', false, 'mydl-p-panel mydl-p-profile' ), MYDL_Plugin::allowed_html() );
		echo '<div class="mydl-p-cols">';
		echo '<p class="mydl-p-field"><label for="mydl-first">' . esc_html__( 'First name', 'myboardroomvault' ) . '</label><input type="text" id="mydl-first" name="mydl_first" maxlength="60" value="' . esc_attr( $user->first_name ) . '" autocomplete="given-name"></p>';
		echo '<p class="mydl-p-field"><label for="mydl-last">' . esc_html__( 'Last name', 'myboardroomvault' ) . '</label><input type="text" id="mydl-last" name="mydl_last" maxlength="60" value="' . esc_attr( $user->last_name ) . '" autocomplete="family-name"></p>';
		echo '<p class="mydl-p-field"><label for="mydl-email">' . esc_html__( 'Email', 'myboardroomvault' ) . '</label><input type="email" id="mydl-email" name="mydl_email" value="' . esc_attr( $user->user_email ) . '" autocomplete="email" required><span class="mydl-p-muted">' . esc_html__( 'If you change it, we’ll email a link to the new address to confirm.', 'myboardroomvault' ) . '</span></p>';
		echo '</div>';
		if ( MYDL_Permissions::can( 'mydl_get_alerts' ) ) {
			echo '<fieldset class="mydl-p-choices"><legend>' . esc_html__( 'Email alerts', 'myboardroomvault' ) . '</legend><label class="mydl-p-check"><input type="checkbox" name="mydl_alerts" value="1"' . checked( (bool) get_user_meta( $user->ID, 'mydl_alerts', true ), true, false ) . '> ' . esc_html__( 'Email me when new documents or meeting papers I can see are posted', 'myboardroomvault' ) . '</label></fieldset>';
		}
		$pending = self::pending_email( $user->ID );
		if ( $pending ) {
			/* translators: %s: new email address. */
			echo '<p class="mydl-p-alert" role="status">' . esc_html( sprintf( __( 'Waiting for you to confirm %s. Click the link we emailed to that address.', 'myboardroomvault' ), $pending ) ) . '</p>';
		}
		echo '<p class="mydl-p-save"><button type="submit" class="mydl-button">' . esc_html__( 'Save profile', 'myboardroomvault' ) . '</button></p></form>';
		echo wp_kses( self::form( 'password_link', false, 'mydl-p-panel mydl-p-profile' ), MYDL_Plugin::allowed_html() );
		echo '<fieldset class="mydl-p-choices"><legend>' . esc_html__( 'Password', 'myboardroomvault' ) . '</legend>';
		echo '<p class="mydl-p-muted">' . esc_html__( 'We’ll email you a secure link to choose a new password.', 'myboardroomvault' ) . '</p>';
		echo '<p><button type="submit" class="mydl-button mydl-button-ghost">' . esc_html__( 'Email me a password reset link', 'myboardroomvault' ) . '</button></p></fieldset></form>';
	}

	/**
	 * The new email address waiting for confirmation, if any.
	 *
	 * @param int $user_id User ID.
	 * @return string
	 */
	private static function pending_email( $user_id ) {
		$pending = get_user_meta( $user_id, '_mydl_new_email', true );
		if ( ! is_array( $pending ) || empty( $pending['email'] ) || empty( $pending['time'] ) || (int) $pending['time'] < time() - DAY_IN_SECONDS ) {
			return '';
		}
		return (string) $pending['email'];
	}

	/**
	 * Apply an email change when its confirmation link is opened (like WordPress's own profile screen).
	 * The person must be signed in to the account; the link's key is compared with the stored hash.
	 */
	public static function confirm_email() {
		$key = MYDL_Plugin::query_var( 'mydl_email_key' );
		if ( '' === $key || ! is_user_logged_in() ) {
			return; // Signed-out visitors see the sign-in form, which comes back to this link.
		}
		$user    = wp_get_current_user();
		$pending = get_user_meta( $user->ID, '_mydl_new_email', true );
		$base    = self::page_id() ? (string) get_permalink( self::page_id() ) : home_url( '/' );
		$email   = self::pending_email( $user->ID );
		if ( '' === $email || empty( $pending['hash'] ) || ! hash_equals( (string) $pending['hash'], hash( 'sha256', $key ) ) ) {
			wp_safe_redirect(
				self::url(
					array(
						'mydl_tab' => 'profile',
						'mydl_err' => 'emaillink',
					),
					$base
				)
			);
			exit;
		}
		delete_user_meta( $user->ID, '_mydl_new_email' );
		$owner = email_exists( $email );
		if ( ! is_email( $email ) || ( $owner && (int) $owner !== $user->ID ) ) {
			wp_safe_redirect(
				self::url(
					array(
						'mydl_tab' => 'profile',
						'mydl_err' => 'email',
					),
					$base
				)
			);
			exit;
		}
		// WordPress emails the old address to say the email was changed.
		$done = wp_update_user(
			array(
				'ID'         => $user->ID,
				'user_email' => $email,
			)
		);
		wp_safe_redirect(
			self::url(
				array(
					'mydl_tab' => 'profile',
					is_wp_error( $done ) ? 'mydl_err' : 'mydl_msg' => is_wp_error( $done ) ? 'notsaved' : 'emailchanged',
				),
				$base
			)
		);
		exit;
	}

	/*
	---------------------------------------------------------------------
	 * Handlers.
	 * ------------------------------------------------------------------- */

	/**
	 * Sign in.
	 */
	public static function handle_login() {
		if ( ! isset( $_POST['mydl_login_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['mydl_login_nonce'] ) ), 'mydl_portal_login' ) ) {
			wp_safe_redirect( self::url( array( 'mydl_login' => 'expired' ), self::back() ) );
			exit;
		}
		$ip    = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$login = isset( $_POST['log'] ) ? strtolower( sanitize_user( wp_unslash( $_POST['log'] ) ) ) : '';
		// Counted per connection and account, so one person's mistakes behind a shared network can't lock everyone out.
		$key   = 'mydl_login_fail_' . md5( $ip . '|' . $login );
		$tries = (int) get_transient( $key );
		if ( $tries >= 10 ) {
			self::go( array( 'mydl_login' => 'locked' ) );
		}
		// WordPress reads the username, password and "keep me signed in" from the form itself,
		// exactly as on wp-login.php, so the password never passes through this plugin.
		$user = wp_signon( array(), is_ssl() );
		if ( is_wp_error( $user ) ) {
			set_transient( $key, $tries + 1, 15 * MINUTE_IN_SECONDS );
			self::go( array( 'mydl_login' => 'failed' ) );
		}
		delete_transient( $key );
		self::go( array() );
	}

	/**
	 * Save a document from the portal.
	 */
	public static function handle_doc_save() {
		if ( ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), 'mydl_portal_doc_save' ) ) {
			wp_die( esc_html__( 'This form has expired. Go back, reload the page and try again.', 'myboardroomvault' ), '', array( 'response' => 403 ) );
		}
		if ( ! is_user_logged_in() ) {
			wp_die( esc_html__( 'This form has expired. Go back, reload the page and try again.', 'myboardroomvault' ), '', array( 'response' => 403 ) );
		}
		$doc_id = isset( $_POST['mydl_doc'] ) ? absint( wp_unslash( $_POST['mydl_doc'] ) ) : 0;
		if ( $doc_id ? ! MYDL_Permissions::can_edit_document( $doc_id ) : ( ! MYDL_Permissions::can( 'mydl_upload_documents' ) && ! MYDL_Permissions::can( 'mydl_manage_documents' ) ) ) {
			self::go(
				array(
					'mydl_tab' => 'manage',
					'mydl_err' => 'denied',
				)
			);
		}
		if ( $doc_id && isset( $_POST['mydl_restore'] ) ) {
			$index    = absint( wp_unslash( $_POST['mydl_restore'] ) );
			$versions = MYDL_Storage::versions( $doc_id );
			if ( isset( $versions[ $index ] ) ) {
				update_post_meta( $doc_id, '_mydl_current', $index );
			}
			self::go(
				array(
					'mydl_tab' => 'doc-edit',
					'doc'      => $doc_id,
					'mydl_msg' => 'restored',
				)
			);
		}
		$title  = isset( $_POST['mydl_title'] ) ? sanitize_text_field( wp_unslash( $_POST['mydl_title'] ) ) : '';
		$want   = isset( $_POST['mydl_status'] ) && 'publish' === sanitize_key( wp_unslash( $_POST['mydl_status'] ) ) ? 'publish' : 'draft';
		$record = null;
		$file   = null;
		if ( isset( $_FILES['mydl_file']['name'], $_FILES['mydl_file']['tmp_name'] ) && is_string( $_FILES['mydl_file']['name'] ) ) {
			$file = MYDL_Storage::upload_entry(
				sanitize_file_name( wp_unslash( $_FILES['mydl_file']['name'] ) ),
				sanitize_text_field( $_FILES['mydl_file']['tmp_name'] ),
				isset( $_FILES['mydl_file']['error'] ) ? absint( $_FILES['mydl_file']['error'] ) : UPLOAD_ERR_NO_FILE,
				isset( $_FILES['mydl_file']['size'] ) ? absint( $_FILES['mydl_file']['size'] ) : 0
			);
		}
		if ( $file && ! empty( $file['name'] ) ) {
			$record = MYDL_Storage::store_upload( $file );
			if ( is_wp_error( $record ) ) {
				set_transient( 'mydl_upload_error_' . get_current_user_id(), $record->get_error_message(), 60 );
				self::go(
					array_filter(
						array(
							'mydl_tab' => $doc_id ? 'doc-edit' : 'doc-new',
							'doc'      => $doc_id ?: null,
							'mydl_err' => 'upload',
						)
					)
				);
			}
		}
		if ( '' === $title && $record ) {
			$title = ucwords( str_replace( array( '-', '_' ), ' ', pathinfo( $record['name'], PATHINFO_FILENAME ) ) );
		}
		if ( '' === $title && ! $doc_id ) {
			self::go(
				array(
					'mydl_tab' => 'doc-new',
					'mydl_err' => 'title',
				)
			);
		}
		$args = array(
			'post_type'    => MYDL_Post_Types::DOCUMENT,
			'post_excerpt' => isset( $_POST['mydl_excerpt'] ) ? sanitize_textarea_field( wp_unslash( $_POST['mydl_excerpt'] ) ) : '',
		);
		if ( '' !== $title ) {
			$args['post_title'] = $title;
		}
		if ( $doc_id ) {
			$args['ID'] = $doc_id;
			wp_update_post( $args );
		} else {
			$args['post_status'] = 'draft';
			$doc_id              = (int) wp_insert_post( $args );
			if ( ! $doc_id ) {
				self::go(
					array(
						'mydl_tab' => 'doc-new',
						'mydl_err' => 'upload',
					)
				);
			}
			update_post_meta( $doc_id, '_mydl_downloads', 0 );
		}
		if ( $record ) {
			MYDL_Storage::add_version( $doc_id, $record, isset( $_POST['mydl_note'] ) ? sanitize_text_field( wp_unslash( $_POST['mydl_note'] ) ) : '' );
		}
		$level = isset( $_POST['mydl_access'] ) ? MYDL_Access::sanitize_level( sanitize_key( wp_unslash( $_POST['mydl_access'] ) ) ) : 'inherit';
		$roles = isset( $_POST['mydl_roles'] ) ? MYDL_Access::sanitize_roles( array_map( 'sanitize_key', (array) wp_unslash( $_POST['mydl_roles'] ) ) ) : array();
		update_post_meta( $doc_id, '_mydl_access', $level );
		update_post_meta( $doc_id, '_mydl_roles', 'roles' === $level ? $roles : array() );
		$cats = isset( $_POST['mydl_cats'] ) ? array_filter( array_map( 'absint', (array) wp_unslash( $_POST['mydl_cats'] ) ) ) : array();
		$cats = array_values( array_filter( $cats, static fn( $id ) => (bool) term_exists( $id, MYDL_Post_Types::CATEGORY ) ) );
		wp_set_object_terms( $doc_id, $cats, MYDL_Post_Types::CATEGORY );
		$meeting  = isset( $_POST['mydl_meeting_id'] ) ? absint( wp_unslash( $_POST['mydl_meeting_id'] ) ) : 0;
		$previous = (int) get_post_meta( $doc_id, '_mydl_meeting_id', true );
		if ( $meeting && $meeting !== $previous && ! MYDL_Permissions::can_attach_meeting( $meeting ) ) {
			$meeting = $previous;
		}
		update_post_meta( $doc_id, '_mydl_meeting_id', $meeting );
		$role     = isset( $_POST['mydl_meeting_role'] ) ? sanitize_key( wp_unslash( $_POST['mydl_meeting_role'] ) ) : '';
		$had_role = (string) get_post_meta( $doc_id, '_mydl_meeting_role', true );
		// People who can't name official paperwork can't change it either: a manager's choice stays as it is.
		if ( ! MYDL_Permissions::can_set_official_role() && $role !== $had_role && in_array( $role, array( '', 'agenda', 'minutes', 'packet' ), true ) ) {
			$role = $meeting === $previous && in_array( $had_role, array( 'agenda', 'minutes', 'packet' ), true ) ? $had_role : 'other';
		}
		update_post_meta( $doc_id, '_mydl_meeting_role', in_array( $role, array( 'agenda', 'minutes', 'packet', 'other' ), true ) ? $role : '' );

		$msg = 'draft';
		if ( 'publish' === $want ) {
			if ( MYDL_Storage::current( $doc_id ) ) {
				$msg = 'published';
			} else {
				$want = 'draft';
				$msg  = 'nofile';
			}
		}
		if ( get_post_status( $doc_id ) !== $want ) {
			wp_update_post(
				array(
					'ID'          => $doc_id,
					'post_status' => $want,
				)
			);
		}
		self::go(
			array(
				'mydl_tab' => 'doc-edit',
				'doc'      => $doc_id,
				'mydl_msg' => $msg,
			)
		);
	}

	/**
	 * Publish or unpublish (kept for direct links from lists).
	 */
	public static function handle_doc_status() {
		if ( ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), 'mydl_portal_doc_status' ) ) {
			wp_die( esc_html__( 'This form has expired. Go back, reload the page and try again.', 'myboardroomvault' ), '', array( 'response' => 403 ) );
		}
		if ( ! is_user_logged_in() ) {
			wp_die( esc_html__( 'This form has expired. Go back, reload the page and try again.', 'myboardroomvault' ), '', array( 'response' => 403 ) );
		}
		$doc_id = isset( $_POST['mydl_doc'] ) ? absint( wp_unslash( $_POST['mydl_doc'] ) ) : 0;
		if ( ! MYDL_Permissions::can_edit_document( $doc_id ) ) {
			self::go(
				array(
					'mydl_tab' => 'manage',
					'mydl_err' => 'denied',
				)
			);
		}
		$publish = isset( $_POST['mydl_status'] ) && 'publish' === sanitize_key( wp_unslash( $_POST['mydl_status'] ) ) && MYDL_Storage::current( $doc_id );
		wp_update_post(
			array(
				'ID'          => $doc_id,
				'post_status' => $publish ? 'publish' : 'draft',
			)
		);
		self::go(
			array(
				'mydl_tab' => 'manage',
				'mydl_msg' => $publish ? 'published' : 'hidden',
			)
		);
	}

	/**
	 * Move a document to the trash.
	 */
	public static function handle_doc_trash() {
		if ( ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), 'mydl_portal_doc_trash' ) ) {
			wp_die( esc_html__( 'This form has expired. Go back, reload the page and try again.', 'myboardroomvault' ), '', array( 'response' => 403 ) );
		}
		if ( ! is_user_logged_in() ) {
			wp_die( esc_html__( 'This form has expired. Go back, reload the page and try again.', 'myboardroomvault' ), '', array( 'response' => 403 ) );
		}
		$doc_id = isset( $_POST['mydl_doc'] ) ? absint( wp_unslash( $_POST['mydl_doc'] ) ) : 0;
		if ( ! MYDL_Permissions::can_edit_document( $doc_id ) ) {
			self::go(
				array(
					'mydl_tab' => 'manage',
					'mydl_err' => 'denied',
				)
			);
		}
		wp_trash_post( $doc_id );
		self::go(
			array(
				'mydl_tab' => 'manage',
				'mydl_msg' => 'removed',
			)
		);
	}

	/**
	 * Create a draft from a template.
	 */
	public static function handle_from_template() {
		if ( ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), 'mydl_portal_from_template' ) ) {
			wp_die( esc_html__( 'This form has expired. Go back, reload the page and try again.', 'myboardroomvault' ), '', array( 'response' => 403 ) );
		}
		if ( ! is_user_logged_in() ) {
			wp_die( esc_html__( 'This form has expired. Go back, reload the page and try again.', 'myboardroomvault' ), '', array( 'response' => 403 ) );
		}
		if ( ! MYDL_Permissions::can( 'mydl_upload_documents' ) && ! MYDL_Permissions::can( 'mydl_manage_documents' ) ) {
			self::go(
				array(
					'mydl_tab' => 'manage',
					'mydl_err' => 'denied',
				)
			);
		}
		$source  = isset( $_POST['mydl_source'] ) ? sanitize_text_field( wp_unslash( $_POST['mydl_source'] ) ) : '';
		$pick    = isset( $_POST['mydl_meeting_id'] ) ? sanitize_key( wp_unslash( $_POST['mydl_meeting_id'] ) ) : '0';
		$meeting = absint( $pick );
		if ( 'new' === $pick ) {
			if ( ! MYDL_Permissions::can( 'mydl_manage_meetings' ) ) {
				self::go(
					array(
						'mydl_tab' => 'templates',
						'mydl_err' => 'denied',
					)
				);
			}
			$meeting = MYDL_Meetings::save( MYDL_Meetings::fields_from_post( 'mydl_new_', 'mydl_portal_from_template' ) );
			if ( is_wp_error( $meeting ) ) {
				self::go(
					array(
						'mydl_tab' => 'template',
						'use'      => $source,
						'mydl_err' => 'meeting',
					)
				);
			}
		}
		$title = isset( $_POST['mydl_title'] ) ? sanitize_text_field( wp_unslash( $_POST['mydl_title'] ) ) : '';
		$id    = MYDL_Templates::create( $source, $title, $meeting, 0 );
		if ( is_wp_error( $id ) ) {
			self::go(
				array(
					'mydl_tab' => 'templates',
					'mydl_err' => 'template',
				)
			);
		}
		self::go(
			array(
				'mydl_tab' => 'doc-edit',
				'doc'      => $id,
				'mydl_msg' => 'created',
			)
		);
	}

	/**
	 * Save a meeting.
	 */
	public static function handle_meeting_save() {
		if ( ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), 'mydl_portal_meeting_save' ) ) {
			wp_die( esc_html__( 'This form has expired. Go back, reload the page and try again.', 'myboardroomvault' ), '', array( 'response' => 403 ) );
		}
		if ( ! is_user_logged_in() ) {
			wp_die( esc_html__( 'This form has expired. Go back, reload the page and try again.', 'myboardroomvault' ), '', array( 'response' => 403 ) );
		}
		if ( ! MYDL_Permissions::can( 'mydl_manage_meetings' ) ) {
			self::go(
				array(
					'mydl_tab' => 'meetings',
					'mydl_err' => 'denied',
				)
			);
		}
		$id = isset( $_POST['mydl_meeting'] ) ? absint( wp_unslash( $_POST['mydl_meeting'] ) ) : 0;
		if ( $id && MYDL_Post_Types::MEETING !== get_post_type( $id ) ) {
			self::go(
				array(
					'mydl_tab' => 'meetings',
					'mydl_err' => 'denied',
				)
			);
		}
		$fields = MYDL_Meetings::fields_from_post( 'mydl_meeting_', 'mydl_portal_meeting_save' );
		$result = MYDL_Meetings::save( $fields, $id );
		if ( is_wp_error( $result ) ) {
			self::go(
				array_filter(
					array(
						'mydl_tab' => $id ? 'meeting-edit' : 'meeting-new',
						'meeting'  => $id ?: null,
						'mydl_err' => 'meeting',
					)
				)
			);
		}
		self::go(
			array(
				'mydl_tab' => 'meeting-edit',
				'meeting'  => $result,
				'mydl_msg' => 'meeting',
			)
		);
	}

	/**
	 * Update my profile.
	 */
	public static function handle_profile() {
		if ( ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), 'mydl_portal_profile' ) ) {
			wp_die( esc_html__( 'This form has expired. Go back, reload the page and try again.', 'myboardroomvault' ), '', array( 'response' => 403 ) );
		}
		if ( ! is_user_logged_in() ) {
			wp_die( esc_html__( 'This form has expired. Go back, reload the page and try again.', 'myboardroomvault' ), '', array( 'response' => 403 ) );
		}
		$user  = wp_get_current_user();
		$email = isset( $_POST['mydl_email'] ) ? sanitize_email( wp_unslash( $_POST['mydl_email'] ) ) : $user->user_email;
		$args  = array(
			'ID'         => $user->ID,
			'first_name' => isset( $_POST['mydl_first'] ) ? sanitize_text_field( wp_unslash( $_POST['mydl_first'] ) ) : $user->first_name,
			'last_name'  => isset( $_POST['mydl_last'] ) ? sanitize_text_field( wp_unslash( $_POST['mydl_last'] ) ) : $user->last_name,
		);
		$name  = trim( $args['first_name'] . ' ' . $args['last_name'] );
		if ( '' !== $name ) {
			$args['display_name'] = $name;
		}
		$pending = false;
		if ( strtolower( $email ) !== strtolower( $user->user_email ) ) {
			$owner = email_exists( $email );
			if ( ! is_email( $email ) || ( $owner && (int) $owner !== $user->ID ) ) {
				self::go(
					array(
						'mydl_tab' => 'profile',
						'mydl_err' => 'email',
					)
				);
			}
			if ( ! MYDL_Members::under_limit( 'email_' . $user->ID, 5 ) ) {
				self::go(
					array(
						'mydl_tab' => 'profile',
						'mydl_err' => 'limit',
					)
				);
			}
			// The change waits until the link sent to the new address is opened.
			$key = wp_generate_password( 32, false, false );
			update_user_meta(
				$user->ID,
				'_mydl_new_email',
				array(
					'email' => $email,
					'hash'  => hash( 'sha256', $key ),
					'time'  => time(),
				)
			);
			$link = self::url(
				array(
					'mydl_tab'       => 'profile',
					'mydl_email_key' => $key,
				),
				self::page_id() ? (string) get_permalink( self::page_id() ) : home_url( '/' )
			);
			$name = '' !== trim( (string) $user->first_name ) ? $user->first_name : $user->display_name;
			/* translators: %s: person's first name. */
			$body  = sprintf( __( 'Hello %s,', 'myboardroomvault' ), $name ) . "\n\n";
			$body .= __( 'To use this address for the portal, open this link within 24 hours (you may need to sign in first):', 'myboardroomvault' ) . "\n" . $link . "\n\n";
			$body .= __( 'If you didn’t ask for this, ignore this email and nothing will change.', 'myboardroomvault' );
			MYDL_Forms::mail( $email, __( 'Confirm your new email address', 'myboardroomvault' ), $body );
			$pending = true;
		}
		if ( is_wp_error( wp_update_user( $args ) ) ) {
			self::go(
				array(
					'mydl_tab' => 'profile',
					'mydl_err' => 'notsaved',
				)
			);
		}
		if ( MYDL_Permissions::can( 'mydl_get_alerts' ) ) {
			update_user_meta( $user->ID, 'mydl_alerts', empty( $_POST['mydl_alerts'] ) ? 0 : 1 );
		}
		self::go(
			array(
				'mydl_tab' => 'profile',
				'mydl_msg' => $pending ? 'emailpending' : 'profile',
			)
		);
	}

	/**
	 * Email me a password reset link (WordPress's own reset screen sets the new password).
	 */
	public static function handle_password_link() {
		if ( ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), 'mydl_portal_password_link' ) ) {
			wp_die( esc_html__( 'This form has expired. Go back, reload the page and try again.', 'myboardroomvault' ), '', array( 'response' => 403 ) );
		}
		if ( ! is_user_logged_in() ) {
			wp_die( esc_html__( 'This form has expired. Go back, reload the page and try again.', 'myboardroomvault' ), '', array( 'response' => 403 ) );
		}
		$sent = MYDL_Members::send_password_link( get_current_user_id() );
		self::go(
			array(
				'mydl_tab'                      => 'profile',
				$sent ? 'mydl_msg' : 'mydl_err' => $sent ? 'resetsent' : 'limit',
			)
		);
	}
}
