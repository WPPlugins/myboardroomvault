<?php
/**
 * Settings screen.
 *
 * @package MyBoardroomVault
 */

defined( 'ABSPATH' ) || exit;

/**
 * Settings API page.
 */
class MYDL_Settings {

	/**
	 * Hook in.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 22 );
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
	}

	/**
	 * Submenu page.
	 */
	public static function menu() {
		add_submenu_page( MYDL_Admin::MENU, __( 'Settings', 'myboardroomvault' ), __( 'Settings', 'myboardroomvault' ), 'manage_options', 'mydl-settings', array( __CLASS__, 'render' ) );
	}

	/**
	 * Register settings.
	 */
	public static function register() {
		register_setting(
			'mydl_settings',
			'mydl_default_access',
			array(
				'type'              => 'string',
				'default'           => 'public',
				'sanitize_callback' => static function ( $value ) {
					$value = sanitize_key( (string) $value );
					return in_array( $value, array( 'public', 'members' ), true ) ? $value : 'public';
				},
			)
		);
		register_setting(
			'mydl_settings',
			'mydl_remove_data',
			array(
				'type'              => 'integer',
				'default'           => 0,
				'sanitize_callback' => static function ( $value ) {
					return empty( $value ) ? 0 : 1;
				},
			)
		);

		register_setting(
			'mydl_settings',
			'mydl_style',
			array(
				'type'              => 'string',
				'default'           => 'branded',
				'sanitize_callback' => static function ( $value ) {
					return 'theme' === $value ? 'theme' : 'branded';
				},
			)
		);
		register_setting(
			'mydl_settings',
			'mydl_accent',
			array(
				'type'              => 'string',
				'default'           => '#2563EB',
				'sanitize_callback' => static function ( $value ) {
					$color = sanitize_hex_color( (string) $value );
					return $color ? $color : '#2563EB';
				},
			)
		);

		register_setting(
			'mydl_settings',
			'mydl_org_name',
			array(
				'type'              => 'string',
				'default'           => '',
				'sanitize_callback' => static function ( $value ) {
					return mb_substr( sanitize_text_field( (string) $value ), 0, 120 );
				},
			)
		);

		register_setting(
			'mydl_settings',
			'mydl_portal_layout',
			array(
				'type'              => 'string',
				'default'           => 'app',
				'sanitize_callback' => static function ( $value ) {
					return 'theme' === $value ? 'theme' : 'app';
				},
			)
		);

		add_settings_section( 'mydl_main', '', '__return_false', 'mydl-settings' );
		add_settings_field( 'mydl_org_name', __( 'Organization name', 'myboardroomvault' ), array( __CLASS__, 'field_org' ), 'mydl-settings', 'mydl_main', array( 'label_for' => 'mydl_org_name' ) );
		add_settings_field( 'mydl_default_access', __( 'Default visibility', 'myboardroomvault' ), array( __CLASS__, 'field_access' ), 'mydl-settings', 'mydl_main' );
		add_settings_field( 'mydl_style', __( 'Library look', 'myboardroomvault' ), array( __CLASS__, 'field_style' ), 'mydl-settings', 'mydl_main' );
		add_settings_field( 'mydl_portal_layout', __( 'Portal page', 'myboardroomvault' ), array( __CLASS__, 'field_portal' ), 'mydl-settings', 'mydl_main' );
		add_settings_field( 'mydl_remove_data', __( 'When the plugin is deleted', 'myboardroomvault' ), array( __CLASS__, 'field_remove' ), 'mydl-settings', 'mydl_main' );
	}

	/**
	 * Organization name field.
	 */
	public static function field_org() {
		printf(
			'<input type="text" class="regular-text" name="mydl_org_name" id="mydl_org_name" value="%1$s" placeholder="%2$s"><p class="description">%3$s</p>',
			esc_attr( (string) get_option( 'mydl_org_name', '' ) ),
			esc_attr( get_bloginfo( 'name' ) ),
			esc_html__( 'Used for the portal\'s name and at the top of agendas, minutes and notices made from the templates. For example: Willow Creek Homeowners Association.', 'myboardroomvault' )
		);
	}

	/**
	 * Portal layout field.
	 */
	public static function field_portal() {
		$value = MYDL_Portal::layout();
		printf( '<label><input type="radio" name="mydl_portal_layout" value="app"%1$s> %2$s</label><br>', checked( $value, 'app', false ), esc_html__( 'Full screen, with the portal\'s own top bar (recommended)', 'myboardroomvault' ) );
		printf( '<label><input type="radio" name="mydl_portal_layout" value="theme"%1$s> %2$s</label>', checked( $value, 'theme', false ), esc_html__( 'Inside my website\'s header and footer', 'myboardroomvault' ) );
		$id = MYDL_Portal::page_id();
		if ( $id ) {
			printf( '<p class="description">%1$s <a href="%2$s" target="_blank" rel="noopener">%3$s</a></p>', esc_html__( 'Your portal:', 'myboardroomvault' ), esc_url( get_permalink( $id ) ), esc_html( get_the_title( $id ) ) );
		}
	}

	/**
	 * Default access field.
	 */
	public static function field_access() {
		$value = MYDL_Plugin::default_access();
		printf( '<label><input type="radio" name="mydl_default_access" value="public"%1$s> %2$s</label><br>', checked( $value, 'public', false ), esc_html__( 'Everyone', 'myboardroomvault' ) );
		printf( '<label><input type="radio" name="mydl_default_access" value="members"%1$s> %2$s</label>', checked( $value, 'members', false ), esc_html__( 'Members only (logged-in users)', 'myboardroomvault' ) );
		echo '<p class="description">' . esc_html__( 'Applies to documents, meetings and categories set to "Same as library default".', 'myboardroomvault' ) . '</p>';
	}

	/**
	 * Style + accent field.
	 */
	public static function field_style() {
		$style = MYDL_Plugin::style();
		printf( '<label><input type="radio" name="mydl_style" value="branded"%1$s> <strong>%2$s</strong> &mdash; %3$s</label><br>', checked( $style, 'branded', false ), esc_html__( 'MyBoardroomVault look', 'myboardroomvault' ), esc_html__( 'clean cards, rounded buttons, colored file-type badges', 'myboardroomvault' ) );
		printf( '<label><input type="radio" name="mydl_style" value="theme"%1$s> <strong>%2$s</strong> &mdash; %3$s</label>', checked( $style, 'theme', false ), esc_html__( 'Match my website', 'myboardroomvault' ), esc_html__( 'use your theme\'s fonts and colors', 'myboardroomvault' ) );
		printf(
			'<p><label for="mydl_accent">%1$s</label> <input type="color" id="mydl_accent" name="mydl_accent" value="%2$s"></p>',
			esc_html__( 'Button color (MyBoardroomVault look):', 'myboardroomvault' ),
			esc_attr( MYDL_Plugin::accent() )
		);
		echo '<p class="description">' . esc_html__( 'Button text switches to dark automatically if you pick a light color, so it stays readable. Table or card layout is chosen on each library block or shortcode.', 'myboardroomvault' ) . '</p>';
	}

	/**
	 * Remove data field.
	 */
	public static function field_remove() {
		printf(
			'<label><input type="checkbox" name="mydl_remove_data" value="1"%1$s> %2$s</label>',
			checked( (int) get_option( 'mydl_remove_data', 0 ), 1, false ),
			esc_html__( 'Also delete all documents, meetings and uploaded files', 'myboardroomvault' )
		);
		echo '<p class="description">' . esc_html__( 'Leave unticked to keep everything if you ever reinstall.', 'myboardroomvault' ) . '</p>';
	}

	/**
	 * Render.
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		echo '<div class="wrap mydl-settings"><h1>' . esc_html__( 'MyBoardroomVault Settings', 'myboardroomvault' ) . '</h1>';
		// WordPress only prints save messages on its own Settings screens, so print them here too
		// (including its "Settings saved." confirmation).
		settings_errors();
		echo '<form method="post" action="options.php">';
		echo '<p class="mydl-template-tip">' . esc_html__( 'Choose what each role can do in the portal, such as adding documents or reviewing forms.', 'myboardroomvault' ) . ' <a href="' . esc_url( admin_url( MYDL_Admin::MENU . '&page=mydl-roles' ) ) . '">' . esc_html__( 'Roles and permissions', 'myboardroomvault' ) . '</a></p>';
		settings_fields( 'mydl_settings' );
		do_settings_sections( 'mydl-settings' );
		submit_button();
		echo '</form></div>';
	}
}
