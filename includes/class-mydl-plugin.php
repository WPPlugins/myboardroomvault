<?php
/**
 * Main plugin orchestrator.
 *
 * @package MyBoardroomVault
 */

defined( 'ABSPATH' ) || exit;

/**
 * Wires every component together.
 */
final class MYDL_Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var MYDL_Plugin|null
	 */
	private static $instance = null;

	/**
	 * Get the instance.
	 *
	 * @return MYDL_Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Register hooks.
	 */
	private function __construct() {
		self::maybe_upgrade();
		add_filter( 'query_vars', array( __CLASS__, 'query_vars' ) );

		MYDL_Post_Types::init();
		MYDL_Access::init();
		MYDL_Download::init();
		MYDL_Library::init();
		MYDL_Privacy::init();
		MYDL_Storage::init();
		MYDL_Portal::init();
		MYDL_Forms::init();
		MYDL_Alerts::init();
		MYDL_Members::init();

		if ( is_admin() ) {
			MYDL_Admin::init();
			MYDL_Overview::init();
			MYDL_Templates::init();
			MYDL_Template_Page::init();
			MYDL_Roles_Page::init();
			MYDL_Metaboxes::init();
			MYDL_Wizard::init();
			MYDL_Health::init();
			MYDL_Settings::init();
		}
	}

	/**
	 * One-time upgrade steps when the stored version is older than this release.
	 */
	private static function maybe_upgrade() {
		$stored = (string) get_option( 'mydl_version', '0' );
		if ( version_compare( $stored, MYDL_VERSION, '>=' ) ) {
			return;
		}
		// Sites from before 0.2.0 keep the look they had (their theme's colors).
		if ( version_compare( $stored, '0.2.0', '<' ) && false !== get_option( 'mydl_wizard_done', false ) ) {
			add_option( 'mydl_style', 'theme' );
		}
		// 0.6.0 adds portal roles and permissions.
		if ( version_compare( $stored, '0.6.0', '<' ) ) {
			// After translations load (init), before anything checks permissions.
			add_action( 'init', array( 'MYDL_Permissions', 'install' ), 1, 0 );
		}
		// 0.7.0 names the portal after the organization ("Willow Creek HOA Portal").
		if ( version_compare( $stored, '0.7.0', '<' ) ) {
			add_action(
				'init',
				static function () {
					MYDL_Portal::org_renamed( '', (string) get_option( 'mydl_org_name', '' ) );
				},
				20
			);
		}
		// 0.8.0 adds "Manage members"; give it to the roles that get it on a new install.
		if ( version_compare( $stored, '0.8.0', '<' ) ) {
			add_action( 'init', array( 'MYDL_Permissions', 'add_new_caps' ), 1, 0 );
		}
		update_option( 'mydl_version', MYDL_VERSION );
	}

	/**
	 * Front-end style: 'branded' (MyBoardroomVault look) or 'theme' (match the website).
	 *
	 * @return string
	 */
	public static function style() {
		return 'theme' === get_option( 'mydl_style', 'branded' ) ? 'theme' : 'branded';
	}

	/**
	 * Accent color for the MyBoardroomVault look.
	 *
	 * @return string Hex color.
	 */
	public static function accent() {
		$color = sanitize_hex_color( (string) get_option( 'mydl_accent', '#2563EB' ) );
		return $color ? $color : '#2563EB';
	}

	/**
	 * Text color that stays readable on the accent color (white, or dark ink for light accents).
	 *
	 * @return string Hex color.
	 */
	public static function on_accent() {
		$hex = ltrim( self::accent(), '#' );
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}
		$lum = 0;
		foreach ( array( 0.2126, 0.7152, 0.0722 ) as $i => $weight ) {
			$c    = hexdec( substr( $hex, $i * 2, 2 ) ) / 255;
			$c    = $c <= 0.03928 ? $c / 12.92 : pow( ( $c + 0.055 ) / 1.055, 2.4 );
			$lum += $weight * $c;
		}
		// White text needs a 4.5:1 contrast ratio; otherwise use dark ink.
		return ( 1.05 / ( $lum + 0.05 ) ) >= 4.5 ? '#FFFFFF' : '#0F172A';
	}

	/**
	 * The Word viewer's libraries. They are registered with WordPress like any script, and the viewer
	 * loads them only when someone opens a Word or Excel file, so pages stay light.
	 *
	 * @return array{jszip:string,docx:string} Script addresses.
	 */
	public static function viewer_libs() {
		if ( ! wp_script_is( 'mydl-jszip', 'registered' ) ) {
			wp_register_script( 'mydl-jszip', MYDL_URL . 'assets/vendor/jszip.js', array(), '3.10.2', true );
			wp_register_script( 'mydl-docx-preview', MYDL_URL . 'assets/vendor/docx-preview.js', array( 'mydl-jszip' ), '0.4.1', true );
		}
		$out     = array();
		$scripts = wp_scripts();
		foreach ( array(
			'jszip' => 'mydl-jszip',
			'docx'  => 'mydl-docx-preview',
		) as $key => $handle ) {
			$item        = $scripts->registered[ $handle ];
			$out[ $key ] = add_query_arg( 'ver', $item->ver, $item->src );
		}
		return $out;
	}

	/**
	 * Keep a block from before the rename (MyDocLibrary) rendering on existing pages. It is hidden
	 * from the block inserter; new pages use the MyBoardroomVault blocks.
	 *
	 * @param string   $name     Old block name.
	 * @param string   $metadata Path to the current block's block.json (for its attributes).
	 * @param callable $render   Render callback.
	 */
	public static function register_legacy_block( $name, $metadata, $render ) {
		if ( WP_Block_Type_Registry::get_instance()->is_registered( $name ) || ! is_readable( $metadata ) ) {
			return;
		}
		$meta = wp_json_file_decode( $metadata, array( 'associative' => true ) );
		register_block_type(
			$name,
			array(
				'render_callback' => $render,
				'attributes'      => isset( $meta['attributes'] ) ? (array) $meta['attributes'] : array(),
				'supports'        => array( 'inserter' => false ),
			)
		);
	}

	/**
	 * Organization name used on templates.
	 *
	 * @return string
	 */
	public static function org_name() {
		$name = trim( (string) get_option( 'mydl_org_name', '' ) );
		return '' !== $name ? $name : wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
	}

	/**
	 * Library-wide default access ('public' or 'members').
	 *
	 * @return string
	 */
	public static function default_access() {
		$value = get_option( 'mydl_default_access', 'public' );
		return in_array( $value, array( 'public', 'members' ), true ) ? $value : 'public';
	}

	/**
	 * Address parameters the library and portal read. They are registered query variables, so they
	 * are read with get_query_var() after WordPress has parsed the request.
	 */
	const QUERY_VARS = array( 'mydl_file', 'mydl_v', 'mydl_request_file', 'n', 'mydl_tab', 'mydl_msg', 'mydl_err', 'mydl_login', 'doc', 'meeting', 'use', 'role', 'type', 'id', 'status', 'mine', 'user', 'mydl_s', 'mydl_role', 'mydl_view', 'mydl_cat', 'mydl_q', 'mydl_year', 'mydl_email_key' );

	/**
	 * Register the plugin's query variables.
	 *
	 * @param string[] $vars Public query variables.
	 * @return string[]
	 */
	public static function query_vars( $vars ) {
		return array_merge( $vars, self::QUERY_VARS );
	}

	/**
	 * A plugin query variable as plain text ('' when missing or not a single value).
	 *
	 * @param string $key Query variable.
	 * @return string
	 */
	public static function query_var( $key ) {
		$value = get_query_var( $key, '' );
		return is_scalar( $value ) ? sanitize_text_field( (string) $value ) : '';
	}

	/**
	 * Tags and attributes the plugin's own markup uses: post HTML plus form fields and inline SVG icons.
	 *
	 * @return array
	 */
	public static function allowed_html() {
		static $allowed = null;
		if ( null !== $allowed ) {
			return $allowed;
		}
		$field   = array(
			'id'           => true,
			'name'         => true,
			'class'        => true,
			'value'        => true,
			'type'         => true,
			'form'         => true,
			'disabled'     => true,
			'required'     => true,
			'readonly'     => true,
			'placeholder'  => true,
			'autocomplete' => true,
			'inputmode'    => true,
			'spellcheck'   => true,
			'maxlength'    => true,
			'minlength'    => true,
			'size'         => true,
			'min'          => true,
			'max'          => true,
			'step'         => true,
			'pattern'      => true,
			'accept'       => true,
			'multiple'     => true,
			'checked'      => true,
			'selected'     => true,
			'rows'         => true,
			'cols'         => true,
			'label'        => true,
		);
		$paint   = array(
			'fill'            => true,
			'fill-opacity'    => true,
			'fill-rule'       => true,
			'clip-rule'       => true,
			'stroke'          => true,
			'stroke-width'    => true,
			'stroke-linecap'  => true,
			'stroke-linejoin' => true,
			'opacity'         => true,
			'mask'            => true,
			'transform'       => true,
		);
		$allowed = array_merge(
			wp_kses_allowed_html( 'post' ),
			array(
				'form'     => array(
					'action'     => true,
					'method'     => true,
					'enctype'    => true,
					'id'         => true,
					'class'      => true,
					'name'       => true,
					'novalidate' => true,
				),
				'input'    => $field,
				'select'   => $field,
				'option'   => $field,
				'optgroup' => array( 'label' => true ),
				'textarea' => $field,
				'button'   => $field,
				'fieldset' => array(
					'id'    => true,
					'class' => true,
				),
				'legend'   => array(
					'id'    => true,
					'class' => true,
				),
				'svg'      => array_merge(
					$paint,
					array(
						'class'     => true,
						'width'     => true,
						'height'    => true,
						'viewbox'   => true,
						'focusable' => true,
						'role'      => true,
						'xmlns'     => true,
					)
				),
				'g'        => $paint,
				'path'     => array_merge( $paint, array( 'd' => true ) ),
				'rect'     => array_merge(
					$paint,
					array(
						'x'      => true,
						'y'      => true,
						'width'  => true,
						'height' => true,
						'rx'     => true,
						'ry'     => true,
					)
				),
				'circle'   => array_merge(
					$paint,
					array(
						'cx' => true,
						'cy' => true,
						'r'  => true,
					)
				),
				'line'     => array_merge(
					$paint,
					array(
						'x1' => true,
						'y1' => true,
						'x2' => true,
						'y2' => true,
					)
				),
				'polyline' => array_merge( $paint, array( 'points' => true ) ),
				'polygon'  => array_merge( $paint, array( 'points' => true ) ),
				'text'     => array_merge(
					$paint,
					array(
						'x'           => true,
						'y'           => true,
						'text-anchor' => true,
						'font-size'   => true,
						'font-weight' => true,
						'font-family' => true,
					)
				),
				'defs'     => array(),
				'mask'     => array(
					'id'        => true,
					'x'         => true,
					'y'         => true,
					'width'     => true,
					'height'    => true,
					'maskunits' => true,
				),
			)
		);
		// Gradients used by the MyBoardroomVault mark in the admin header.
		$allowed['lineargradient'] = array(
			'x1' => true,
			'y1' => true,
			'x2' => true,
			'y2' => true,
		);
		$allowed['stop']           = array(
			'offset'     => true,
			'stop-color' => true,
		);
		// Attributes the plugin's markup uses on any element.
		foreach ( $allowed as $tag => $attrs ) {
			$allowed[ $tag ] = array_merge(
				(array) $attrs,
				array(
					'id'               => true,
					'class'            => true,
					'style'            => true,
					'role'             => true,
					'hidden'           => true,
					'tabindex'         => true,
					'title'            => true,
					'popover'          => true,
					'aria-current'     => true,
					'aria-disabled'    => true,
					'aria-hidden'      => true,
					'aria-label'       => true,
					'aria-labelledby'  => true,
					'aria-describedby' => true,
					'aria-live'        => true,
					'aria-modal'       => true,
					'aria-selected'    => true,
					'aria-expanded'    => true,
					'aria-controls'    => true,
					'data-*'           => true,
				)
			);
		}
		$allowed['img']      = array_merge(
			$allowed['img'],
			array(
				'srcset'        => true,
				'sizes'         => true,
				'decoding'      => true,
				'loading'       => true,
				'fetchpriority' => true,
			)
		);
		$allowed['noscript'] = array();
		$allowed['a'] = array_merge(
			$allowed['a'],
			array(
				'href'     => true,
				'target'   => true,
				'rel'      => true,
				'download' => true,
			)
		);
		return $allowed;
	}

	/**
	 * Escape markup built by the plugin before output, keeping only the tags and attributes in allowed_html().
	 *
	 * @param string $html Markup.
	 * @return string
	 */
	public static function kses( $html ) {
		return wp_kses( (string) $html, self::allowed_html() );
	}
}
