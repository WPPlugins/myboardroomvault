<?php
/**
 * Full-screen portal page. Used instead of the theme's page template so the portal looks
 * the same, and like an app, on every website.
 *
 * @package MyBoardroomVault
 */

defined( 'ABSPATH' ) || exit;
?><!doctype html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<?php if ( ! current_theme_supports( 'title-tag' ) ) : ?>
<title><?php echo esc_html( wp_get_document_title() ); ?></title>
<?php endif; ?>
<?php wp_head(); ?>
</head>
<body <?php body_class( 'mydl-app-body' ); ?>>
<?php
wp_body_open();
echo wp_kses( MYDL_Portal::render( array( 'app' => true ) ), MYDL_Plugin::allowed_html() );
wp_footer();
?>
</body>
</html>
