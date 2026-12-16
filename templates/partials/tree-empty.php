<?php
/**
 * Starting points when there is no connected family tree to explore.
 *
 * @package Familypedia
 */

namespace Family_Wiki;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! Tree::get_people() ) {
	?>
	<section class="familypedia-tree-example">
		<h2><?php esc_html_e( 'Picture your family here', 'family-wiki' ); ?></h2>
		<p><?php esc_html_e( 'An example tree — add your own people to make it yours.', 'family-wiki' ); ?></p>
		<?php
		echo Interactive_Tree::render_example(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by renderer.
		?>
		<div class="familypedia-tree-example__actions">
			<?php if ( Editor::can_create() ) : ?>
				<a class="familypedia-button familypedia-button--primary" href="<?php echo esc_url( home_url( '/' . App::URL_PATH . '/new/' ) ); ?>"><?php esc_html_e( 'Add the first person', 'family-wiki' ); ?></a>
			<?php endif; ?>
			<?php if ( Gedcom::can_import() ) : ?>
				<a class="familypedia-button" href="<?php echo esc_url( Gedcom::get_page_url() ); ?>"><?php esc_html_e( 'Import your family tree', 'family-wiki' ); ?></a>
			<?php endif; ?>
		</div>
	</section>
	<?php
} else {
	?>
	<section class="familypedia-welcome">
		<h2><?php esc_html_e( 'Bring your family connections to life.', 'family-wiki' ); ?></h2>
		<p><?php esc_html_e( 'The people are here. Their connections are the next step: parents, partners and children turn individual pages into a family tree.', 'family-wiki' ); ?></p>
		<?php
		echo Front_Page::render_people(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by renderer.
		?>
	</section>
	<?php
}
