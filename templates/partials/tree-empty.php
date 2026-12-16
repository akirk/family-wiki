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
	$familypedia_welcome_tree = true;
	require __DIR__ . '/welcome.php';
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
