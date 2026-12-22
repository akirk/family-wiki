<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template partial variables are provided by the parent template.
/**
 * Opening markup for every app page.
 *
 * Templates set $familypedia_page_title before including this.
 *
 * @package Familypedia
 */

namespace Family_Wiki;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! isset( $familypedia_page_title ) ) {
	$familypedia_page_title = '';
}

Assets::enqueue_app_style();

/*
 * The app prints its own title and viewport below. wp_head() would print a
 * second set: which of the two title callbacks is in play depends on whether
 * the site runs a block theme, so both are removed.
 */
remove_action( 'wp_head', '_wp_render_title_tag', 1 );
remove_action( 'wp_head', '_block_template_render_title_tag', 1 );
remove_action( 'wp_head', '_block_template_viewport_meta_tag', 0 );

$familypedia_notice = Editor::take_notice();
global $wp_app_route;
$familypedia_breadcrumb_section = App::breadcrumb_section( $wp_app_route['template'] ?? '', $familypedia_person ?? null );
?>
<!DOCTYPE html>
<html <?php wp_app_language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title><?php wp_app_the_title( $familypedia_page_title ); ?></title>
	<?php wp_app_head(); ?>
</head>
<body class="familypedia<?php echo ! empty( $familypedia_tree_workspace ) ? ' familypedia--tree-workspace' : ''; ?>">
	<?php wp_app_body_open(); ?>

	<div class="familypedia-page">
		<header class="familypedia-masthead">
			<nav class="familypedia-breadcrumbs" aria-label="<?php esc_attr_e( 'Breadcrumb', 'family-wiki' ); ?>">
				<ol>
					<li><a class="familypedia-masthead__home" href="<?php echo esc_url( home_url( '/' . App::URL_PATH . '/' ) ); ?>"><?php esc_html_e( 'Familypedia', 'family-wiki' ); ?></a></li>
					<?php if ( $familypedia_breadcrumb_section ) : ?>
						<li><a href="<?php echo esc_url( $familypedia_breadcrumb_section['url'] ); ?>"><?php echo esc_html( $familypedia_breadcrumb_section['label'] ); ?></a></li>
					<?php endif; ?>
				</ol>
			</nav>
			<form class="familypedia-search" role="search" method="get" action="<?php echo esc_url( home_url( '/' . App::URL_PATH . '/all/' ) ); ?>">
				<label class="screen-reader-text" for="familypedia-search-field"><?php esc_html_e( 'Search your Familypedia', 'family-wiki' ); ?></label>
				<input id="familypedia-search-field" type="search" name="s" value="<?php echo esc_attr( isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>" placeholder="<?php esc_attr_e( 'Search your Familypedia', 'family-wiki' ); ?>" />
				<button type="submit" class="familypedia-button"><?php esc_html_e( 'Search', 'family-wiki' ); ?></button>
			</form>
		</header>

		<?php if ( class_exists( Shared_View::class ) && Shared_View::is_request() ) : ?>
			<nav aria-label="<?php esc_attr_e( 'Shared family view', 'family-wiki' ); ?>">
				<a href="<?php echo esc_url( home_url( '/' . App::URL_PATH . '/' ) ); ?>"><?php esc_html_e( 'Family Tree', 'family-wiki' ); ?></a> ·
				<a href="<?php echo esc_url( home_url( '/' . App::URL_PATH . '/all/' ) ); ?>"><?php esc_html_e( 'All Pages', 'family-wiki' ); ?></a> ·
				<a href="<?php echo esc_url( Contact::url() ); ?>"><?php esc_html_e( 'Contacts', 'family-wiki' ); ?></a> ·
				<a href="<?php echo esc_url( Reunion::url() ); ?>"><?php esc_html_e( 'Reunions and visits', 'family-wiki' ); ?></a>
				<?php if ( Calendar::is_calendar_enabled() ) : ?>
					· <a href="<?php echo esc_url( Calendar::get_calendar_url() ); ?>"><?php esc_html_e( 'Calendar', 'family-wiki' ); ?></a>
				<?php endif; ?>
				<?php if ( Calendar::is_birthdays_enabled() ) : ?>
					· <a href="<?php echo esc_url( Calendar::get_birthdays_url() ); ?>"><?php esc_html_e( 'Birthdays', 'family-wiki' ); ?></a>
				<?php endif; ?>
				<form method="post">
					<?php wp_nonce_field( 'familypedia_share_' . wp_app_get_route_var( 'share_key' ) ); ?>
					<button class="familypedia-button" name="familypedia_share_logout" value="1"><?php esc_html_e( 'Close shared view', 'family-wiki' ); ?></button>
				</form>
			</nav>
		<?php endif; ?>

		<?php if ( $familypedia_notice ) : ?>
			<p class="familypedia-notice familypedia-notice--<?php echo esc_attr( $familypedia_notice['type'] ); ?>"><?php echo esc_html( $familypedia_notice['message'] ); ?></p>
		<?php endif; ?>

		<main class="familypedia-main">
