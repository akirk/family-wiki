<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variables are render-local state.
/**
 * The app's home page: whatever the front page post holds.
 *
 * @package Familypedia
 */

namespace Family_Wiki;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$familypedia_page_title = __( 'Familypedia', 'family-wiki' );

// A tree block on this page starts from nobody having been drawn yet.
Tree::reset_expanded();

$familypedia_content = Front_Page::render();

// Block assets must be queued before WordPress prints styles and module imports.
require __DIR__ . '/partials/header.php';

$familypedia_edit_url = Front_Page::can_edit() ? Front_Page::edit_url() : '';
?>

<h1 class="screen-reader-text"><?php esc_html_e( 'Familypedia', 'family-wiki' ); ?></h1>

<?php if ( Front_Page::has_people() ) : ?>
<p class="familypedia-link-legend">
	<span class="familypedia-link--stub"><?php esc_html_e( 'Dashed underline', 'family-wiki' ); ?></span>
	<?php esc_html_e( 'marks a stub: a person’s page that still needs stories or details.', 'family-wiki' ); ?>
</p>
<?php endif; ?>

<div class="familypedia-front-page">
	<?php
	// Already through the_content filters, as in any theme template.
	echo $familypedia_content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	?>
</div>

<?php if ( $familypedia_edit_url ) : ?>
	<p class="familypedia-front-page__actions">
		<a href="<?php echo esc_url( $familypedia_edit_url ); ?>"><?php esc_html_e( 'Edit this page', 'family-wiki' ); ?></a>
	</p>
<?php endif; ?>

<?php
require __DIR__ . '/partials/footer.php';
