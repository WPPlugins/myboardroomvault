<?php
/**
 * Post types and taxonomies.
 *
 * @package MyBoardroomVault
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers documents, meetings, categories and meeting types.
 */
class MYDL_Post_Types {

	const DOCUMENT     = 'mydl_document';
	const MEETING      = 'mydl_meeting';
	const CATEGORY     = 'mydl_category';
	const MEETING_TYPE = 'mydl_meeting_type';

	/**
	 * Hook in.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
	}

	/**
	 * Register everything.
	 */
	public static function register() {
		register_post_type(
			self::DOCUMENT,
			array(
				'labels'              => array(
					'name'               => __( 'Documents', 'myboardroomvault' ),
					'singular_name'      => __( 'Document', 'myboardroomvault' ),
					// The invisible break lets the narrow admin sidebar wrap it as "MyBoardroom / Vault".
					'menu_name'          => "MyBoardroom\u{200B}Vault",
					'all_items'          => __( 'All Documents', 'myboardroomvault' ),
					'add_new'            => __( 'Add Document', 'myboardroomvault' ),
					'add_new_item'       => __( 'Add New Document', 'myboardroomvault' ),
					'edit_item'          => __( 'Edit Document', 'myboardroomvault' ),
					'new_item'           => __( 'New Document', 'myboardroomvault' ),
					'search_items'       => __( 'Search Documents', 'myboardroomvault' ),
					'not_found'          => __( 'No documents yet. Click "Add Document" to upload your first one.', 'myboardroomvault' ),
					'not_found_in_trash' => __( 'No documents in the trash.', 'myboardroomvault' ),
				),
				'public'              => false,
				'publicly_queryable'  => false,
				'exclude_from_search' => true,
				'show_ui'             => true,
				'show_in_menu'        => true,
				'show_in_rest'        => false,
				'menu_icon'           => 'dashicons-media-document',
				'menu_position'       => 21,
				'capability_type'     => 'page',
				'map_meta_cap'        => true,
				'supports'            => array( 'title' ),
				'has_archive'         => false,
				'rewrite'             => false,
				'query_var'           => false,
			)
		);

		register_post_type(
			self::MEETING,
			array(
				'labels'              => array(
					'name'               => __( 'Meetings', 'myboardroomvault' ),
					'singular_name'      => __( 'Meeting', 'myboardroomvault' ),
					'all_items'          => __( 'Meetings', 'myboardroomvault' ),
					'add_new'            => __( 'Add Meeting', 'myboardroomvault' ),
					'add_new_item'       => __( 'Add New Meeting', 'myboardroomvault' ),
					'edit_item'          => __( 'Edit Meeting', 'myboardroomvault' ),
					'new_item'           => __( 'New Meeting', 'myboardroomvault' ),
					'search_items'       => __( 'Search Meetings', 'myboardroomvault' ),
					'not_found'          => __( 'No meetings yet.', 'myboardroomvault' ),
					'not_found_in_trash' => __( 'No meetings in the trash.', 'myboardroomvault' ),
				),
				'public'              => false,
				'publicly_queryable'  => false,
				'exclude_from_search' => true,
				'show_ui'             => true,
				'show_in_menu'        => 'edit.php?post_type=' . self::DOCUMENT,
				'show_in_rest'        => false,
				'capability_type'     => 'page',
				'map_meta_cap'        => true,
				'supports'            => array( 'title' ),
				'has_archive'         => false,
				'rewrite'             => false,
				'query_var'           => false,
			)
		);

		register_taxonomy(
			self::CATEGORY,
			array( self::DOCUMENT ),
			array(
				'labels'            => array(
					'name'          => __( 'Categories', 'myboardroomvault' ),
					'singular_name' => __( 'Category', 'myboardroomvault' ),
					'add_new_item'  => __( 'Add New Category', 'myboardroomvault' ),
					'edit_item'     => __( 'Edit Category', 'myboardroomvault' ),
					'search_items'  => __( 'Search Categories', 'myboardroomvault' ),
				),
				'hierarchical'      => true,
				'public'            => false,
				'show_ui'           => true,
				'show_admin_column' => true,
				'show_in_rest'      => false,
				'rewrite'           => false,
				'query_var'         => false,
				'capabilities'      => array(
					'manage_terms' => 'edit_pages',
					'edit_terms'   => 'edit_pages',
					'delete_terms' => 'edit_pages',
					'assign_terms' => 'edit_pages',
				),
			)
		);

		register_taxonomy(
			self::MEETING_TYPE,
			array( self::MEETING ),
			array(
				'labels'            => array(
					'name'          => __( 'Meeting Types', 'myboardroomvault' ),
					'singular_name' => __( 'Meeting Type', 'myboardroomvault' ),
					'add_new_item'  => __( 'Add New Meeting Type', 'myboardroomvault' ),
					'edit_item'     => __( 'Edit Meeting Type', 'myboardroomvault' ),
				),
				'hierarchical'      => true,
				'public'            => false,
				'show_ui'           => true,
				'show_admin_column' => true,
				'show_in_rest'      => false,
				'rewrite'           => false,
				'query_var'         => false,
				'capabilities'      => array(
					'manage_terms' => 'edit_pages',
					'edit_terms'   => 'edit_pages',
					'delete_terms' => 'edit_pages',
					'assign_terms' => 'edit_pages',
				),
			)
		);
	}
}
