<?php
/**
 * 3-minute setup wizard with presets.
 *
 * @package MyBoardroomVault
 */

defined( 'ABSPATH' ) || exit;

/**
 * One-screen setup: pick who the library is for, default visibility, and create the page.
 */
class MYDL_Wizard {

	const BOARD_ROLE = 'mydl_board';

	/**
	 * Hook in.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 20 );
		add_action( 'admin_post_mydl_wizard', array( __CLASS__, 'handle' ) );
	}

	/**
	 * Submenu page.
	 */
	public static function menu() {
		add_submenu_page( MYDL_Admin::MENU, __( 'Setup', 'myboardroomvault' ), __( 'Setup', 'myboardroomvault' ), 'manage_options', 'mydl-wizard', array( __CLASS__, 'render' ) );
	}

	/**
	 * Presets.
	 *
	 * @return array<string,array>
	 */
	public static function presets() {
		return array(
			'hoa'        => array(
				'label'      => __( 'HOA or condo association', 'myboardroomvault' ),
				'hint'       => __( 'Bylaws, rules, minutes, budgets, forms', 'myboardroomvault' ),
				'access'     => 'members',
				'board_role' => true,
				'categories' => array(
					__( 'Governing Documents', 'myboardroomvault' ),
					__( 'Rules & Regulations', 'myboardroomvault' ),
					__( 'Financials & Budgets', 'myboardroomvault' ),
					__( 'Forms & Applications', 'myboardroomvault' ),
					__( 'Newsletters & Notices', 'myboardroomvault' ),
				),
				'types'      => array( __( 'Board Meeting', 'myboardroomvault' ), __( 'Annual Meeting', 'myboardroomvault' ), __( 'Committee Meeting', 'myboardroomvault' ) ),
			),
			'board'      => array(
				'label'      => __( 'Nonprofit or association board', 'myboardroomvault' ),
				'hint'       => __( 'Board packets, minutes, policies, reports', 'myboardroomvault' ),
				'access'     => 'members',
				'board_role' => true,
				'categories' => array(
					__( 'Governance & Bylaws', 'myboardroomvault' ),
					__( 'Policies', 'myboardroomvault' ),
					__( 'Financial Reports', 'myboardroomvault' ),
					__( 'Annual Reports', 'myboardroomvault' ),
					__( 'Forms', 'myboardroomvault' ),
				),
				'types'      => array( __( 'Board Meeting', 'myboardroomvault' ), __( 'Committee Meeting', 'myboardroomvault' ), __( 'Annual Meeting', 'myboardroomvault' ) ),
			),
			'government' => array(
				'label'      => __( 'Town, school board or public district', 'myboardroomvault' ),
				'hint'       => __( 'Agendas, minutes, ordinances, notices', 'myboardroomvault' ),
				'access'     => 'public',
				'board_role' => false,
				'categories' => array(
					__( 'Ordinances & Resolutions', 'myboardroomvault' ),
					__( 'Budgets & Finance', 'myboardroomvault' ),
					__( 'Public Notices', 'myboardroomvault' ),
					__( 'Reports & Plans', 'myboardroomvault' ),
					__( 'Forms & Permits', 'myboardroomvault' ),
				),
				'types'      => array( __( 'Regular Meeting', 'myboardroomvault' ), __( 'Special Meeting', 'myboardroomvault' ), __( 'Public Hearing', 'myboardroomvault' ), __( 'Work Session', 'myboardroomvault' ) ),
			),
			'church'     => array(
				'label'      => __( 'Church or faith community', 'myboardroomvault' ),
				'hint'       => __( 'Bulletins, newsletters, forms', 'myboardroomvault' ),
				'access'     => 'public',
				'board_role' => false,
				'categories' => array(
					__( 'Bulletins', 'myboardroomvault' ),
					__( 'Newsletters', 'myboardroomvault' ),
					__( 'Ministry Resources', 'myboardroomvault' ),
					__( 'Forms', 'myboardroomvault' ),
				),
				'types'      => array( __( 'Council Meeting', 'myboardroomvault' ), __( 'Committee Meeting', 'myboardroomvault' ) ),
			),
			'club'       => array(
				'label'      => __( 'Club, league or member group', 'myboardroomvault' ),
				'hint'       => __( 'Member resources, waivers, schedules', 'myboardroomvault' ),
				'access'     => 'members',
				'board_role' => false,
				'categories' => array(
					__( 'Member Resources', 'myboardroomvault' ),
					__( 'Forms & Waivers', 'myboardroomvault' ),
					__( 'Schedules', 'myboardroomvault' ),
					__( 'Newsletters', 'myboardroomvault' ),
				),
				'types'      => array( __( 'General Meeting', 'myboardroomvault' ), __( 'Board Meeting', 'myboardroomvault' ) ),
			),
			'general'    => array(
				'label'      => __( 'Something else', 'myboardroomvault' ),
				'hint'       => __( 'A general document library', 'myboardroomvault' ),
				'access'     => 'public',
				'board_role' => false,
				'categories' => array(
					__( 'Documents', 'myboardroomvault' ),
					__( 'Forms', 'myboardroomvault' ),
					__( 'Resources', 'myboardroomvault' ),
				),
				'types'      => array( __( 'Meeting', 'myboardroomvault' ) ),
			),
		);
	}

	/**
	 * Render the wizard or the "done" screen.
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$result = MYDL_Admin::signed_args( array( 'mydl_done' ) );
		$done   = '' !== $result['mydl_done'];
		echo '<div class="wrap mydl-wizard">';
		echo '<h1>' . esc_html__( 'Set up your document library', 'myboardroomvault' ) . '</h1>';
		if ( $done ) {
			self::render_done();
		} else {
			self::render_form();
		}
		echo '</div>';
	}

	/**
	 * The form.
	 */
	private static function render_form() {
		$saved_preset = (string) get_option( 'mydl_preset', '' );
		echo '<p class="mydl-lead">' . esc_html__( 'Three quick choices and your library is live. You can change everything later.', 'myboardroomvault' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="mydl-wizard-form">';
		wp_nonce_field( 'mydl_wizard', 'mydl_wizard_nonce' );
		echo '<input type="hidden" name="action" value="mydl_wizard">';

		echo '<h2><span class="mydl-step">1</span> ' . esc_html__( 'Who is this library for?', 'myboardroomvault' ) . '</h2>';
		echo '<div class="mydl-cards" role="radiogroup">';
		$first = true;
		foreach ( self::presets() as $key => $preset ) {
			$checked = $saved_preset ? ( $saved_preset === $key ) : $first;
			printf(
				'<label class="mydl-card"><input type="radio" name="mydl_preset" value="%1$s" data-access="%2$s" data-board="%3$d"%4$s><span class="mydl-card-title">%5$s</span><span class="mydl-card-hint">%6$s</span></label>',
				esc_attr( $key ),
				esc_attr( $preset['access'] ),
				$preset['board_role'] ? 1 : 0,
				checked( $checked, true, false ),
				esc_html( $preset['label'] ),
				esc_html( $preset['hint'] )
			);
			$first = false;
		}
		echo '</div>';
		echo '<p class="description">' . esc_html__( 'This adds starter categories and meeting types that fit. Rename or delete any of them later.', 'myboardroomvault' ) . '</p>';

		echo '<h2><span class="mydl-step">2</span> ' . esc_html__( 'Who should see documents unless you say otherwise?', 'myboardroomvault' ) . '</h2>';
		$access = MYDL_Plugin::default_access();
		echo '<fieldset class="mydl-radios">';
		printf( '<label><input type="radio" name="mydl_default_access" value="public"%1$s> <strong>%2$s</strong> &mdash; %3$s</label>', checked( $access, 'public', false ), esc_html__( 'Everyone', 'myboardroomvault' ), esc_html__( 'anyone visiting the website', 'myboardroomvault' ) );
		printf( '<label><input type="radio" name="mydl_default_access" value="members"%1$s> <strong>%2$s</strong> &mdash; %3$s</label>', checked( $access, 'members', false ), esc_html__( 'Members only', 'myboardroomvault' ), esc_html__( 'people who log in to this website', 'myboardroomvault' ) );
		echo '</fieldset>';
		echo '<p class="description">' . esc_html__( 'You can still make any category, meeting or document public or private on its own.', 'myboardroomvault' ) . '</p>';
		printf(
			'<label class="mydl-check" data-mydl-board><input type="checkbox" name="mydl_board_role" value="1"%1$s> %2$s</label>',
			checked( (bool) get_role( self::BOARD_ROLE ), true, false ),
			esc_html__( 'Add a "Board Member" user role and a "Board Only" category that only board members can see', 'myboardroomvault' )
		);

		echo '<h2><span class="mydl-step">3</span> ' . esc_html__( 'Your portal page', 'myboardroomvault' ) . '</h2>';
		$portal = MYDL_Portal::page_id();
		if ( $portal ) {
			printf(
				'<p>%1$s <a href="%2$s" target="_blank" rel="noopener">%3$s</a></p>',
				esc_html__( 'Your portal page already exists:', 'myboardroomvault' ),
				esc_url( get_permalink( $portal ) ),
				esc_html( get_the_title( $portal ) )
			);
		} else {
			echo '<label class="mydl-check"><input type="checkbox" name="mydl_create_page" value="1" checked> ' . esc_html__( 'Create the portal page', 'myboardroomvault' ) . '</label>';
			echo '<p class="description">' . esc_html__( 'One page for everything: visitors see the documents anyone can view, members sign in to see the rest and send requests, and your board manages documents and meetings there.', 'myboardroomvault' ) . '</p>';
		}
		echo '<p><label for="mydl_org_name">' . esc_html__( 'Organization name', 'myboardroomvault' ) . '</label><br><input type="text" class="regular-text" id="mydl_org_name" name="mydl_org_name" value="' . esc_attr( (string) get_option( 'mydl_org_name', '' ) ) . '" placeholder="' . esc_attr( get_bloginfo( 'name' ) ) . '"></p>';
		echo '<p class="description">' . esc_html__( 'For example Willow Creek Homeowners Association. The portal is named after it, and it goes at the top of agendas, minutes and letters.', 'myboardroomvault' ) . '</p>';

		$style = MYDL_Plugin::style();
		echo '<fieldset class="mydl-radios"><legend><strong>' . esc_html__( 'Look', 'myboardroomvault' ) . '</strong></legend>';
		printf( '<label><input type="radio" name="mydl_style" value="branded"%1$s> %2$s</label>', checked( $style, 'branded', false ), esc_html__( 'MyBoardroomVault look (recommended)', 'myboardroomvault' ) );
		printf( '<label><input type="radio" name="mydl_style" value="theme"%1$s> %2$s</label>', checked( $style, 'theme', false ), esc_html__( 'Match my website\'s colors and fonts', 'myboardroomvault' ) );
		echo '</fieldset>';

		submit_button( __( 'Create my library', 'myboardroomvault' ), 'primary hero', 'submit', true );
		echo '</form>';
	}

	/**
	 * The "done" screen.
	 */
	private static function render_done() {
		$page_id = (int) get_option( 'mydl_page_id' );
		echo '<div class="mydl-done">';
		echo '<p class="mydl-lead"><span class="dashicons dashicons-yes-alt"></span> ' . esc_html__( 'Your library is ready. Next steps:', 'myboardroomvault' ) . '</p>';
		echo '<ol class="mydl-next">';
		printf( '<li><a class="button button-primary" href="%1$s">%2$s</a> %3$s</li>', esc_url( admin_url( 'post-new.php?post_type=' . MYDL_Post_Types::DOCUMENT ) ), esc_html__( 'Add your first document', 'myboardroomvault' ), esc_html__( 'Upload a file, pick a category, publish.', 'myboardroomvault' ) );
		printf( '<li><a class="button" href="%1$s">%2$s</a> %3$s</li>', esc_url( admin_url( 'post-new.php?post_type=' . MYDL_Post_Types::MEETING ) ), esc_html__( 'Add a meeting', 'myboardroomvault' ), esc_html__( 'Keep its agenda, minutes and packet together.', 'myboardroomvault' ) );
		if ( $page_id && get_post( $page_id ) ) {
			printf( '<li><a class="button" href="%1$s" target="_blank" rel="noopener">%2$s</a> %3$s</li>', esc_url( get_permalink( $page_id ) ), esc_html__( 'View your library page', 'myboardroomvault' ), 'draft' === get_post_status( $page_id ) ? esc_html__( '(it is a draft until you publish it)', 'myboardroomvault' ) : '' );
		}
		printf( '<li><a class="button" href="%1$s">%2$s</a> %3$s</li>', esc_url( admin_url( MYDL_Admin::MENU . '&page=mydl-health' ) ), esc_html__( 'Check library health', 'myboardroomvault' ), esc_html__( 'Confirms your files are protected on this server.', 'myboardroomvault' ) );
		echo '</ol>';
		if ( 'members' === MYDL_Plugin::default_access() || get_role( self::BOARD_ROLE ) ) {
			echo '<div class="mydl-tip"><strong>' . esc_html__( 'Tip:', 'myboardroomvault' ) . '</strong> ' . esc_html__( 'Members-only documents are shown to people who log in. Add members under Users, Add New (give board members the "Board Member" role).', 'myboardroomvault' ) . '</div>';
		}
		printf( '<p><a href="%1$s">%2$s</a></p>', esc_url( admin_url( MYDL_Admin::MENU . '&page=mydl-wizard' ) ), esc_html__( 'Run setup again', 'myboardroomvault' ) );
		echo '</div>';
	}

	/**
	 * Create a term if it does not exist.
	 *
	 * @param string $name     Name.
	 * @param string $taxonomy Taxonomy.
	 * @return int Term ID or 0.
	 */
	private static function ensure_term( $name, $taxonomy ) {
		$existing = term_exists( $name, $taxonomy );
		if ( $existing ) {
			return (int) ( is_array( $existing ) ? $existing['term_id'] : $existing );
		}
		$created = wp_insert_term( $name, $taxonomy );
		return is_wp_error( $created ) ? 0 : (int) $created['term_id'];
	}

	/**
	 * Handle the form.
	 */
	public static function handle() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'myboardroomvault' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'mydl_wizard', 'mydl_wizard_nonce' );

		$presets = self::presets();
		$key     = isset( $_POST['mydl_preset'] ) ? sanitize_key( wp_unslash( $_POST['mydl_preset'] ) ) : 'general';
		$preset  = $presets[ $key ] ?? $presets['general'];
		$key     = isset( $presets[ $key ] ) ? $key : 'general';

		$access = isset( $_POST['mydl_default_access'] ) ? sanitize_key( wp_unslash( $_POST['mydl_default_access'] ) ) : $preset['access'];
		update_option( 'mydl_default_access', in_array( $access, array( 'public', 'members' ), true ) ? $access : 'public' );
		update_option( 'mydl_preset', $key );
		update_option( 'mydl_style', ( isset( $_POST['mydl_style'] ) && 'theme' === sanitize_key( wp_unslash( $_POST['mydl_style'] ) ) ) ? 'theme' : 'branded' );

		foreach ( $preset['categories'] as $name ) {
			self::ensure_term( $name, MYDL_Post_Types::CATEGORY );
		}
		foreach ( $preset['types'] as $name ) {
			self::ensure_term( $name, MYDL_Post_Types::MEETING_TYPE );
		}

		if ( ! empty( $_POST['mydl_board_role'] ) ) {
			if ( ! get_role( self::BOARD_ROLE ) ) {
				add_role( self::BOARD_ROLE, __( 'Board Member', 'myboardroomvault' ), array( 'read' => true ) );
			}
			$term_id = self::ensure_term( __( 'Board Only', 'myboardroomvault' ), MYDL_Post_Types::CATEGORY );
			if ( $term_id ) {
				update_term_meta( $term_id, 'mydl_access', 'roles' );
				update_term_meta( $term_id, 'mydl_roles', array( self::BOARD_ROLE ) );
			}
		}

		if ( isset( $_POST['mydl_org_name'] ) ) {
			update_option( 'mydl_org_name', mb_substr( sanitize_text_field( wp_unslash( $_POST['mydl_org_name'] ) ), 0, 120 ) );
		}
		if ( ! empty( $_POST['mydl_create_page'] ) ) {
			MYDL_Portal::create_page();
		}

		MYDL_Storage::ensure_storage();
		delete_transient( 'mydl_protection_test' );
		update_option( 'mydl_wizard_done', 1 );

		wp_safe_redirect( MYDL_Admin::signed_url( array( 'mydl_done' => 1 ), admin_url( MYDL_Admin::MENU . '&page=mydl-wizard' ) ) );
		exit;
	}
}
