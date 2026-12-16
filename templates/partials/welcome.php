<?php
/**
 * First steps for a wiki without people.
 *
 * @package Familypedia
 */

namespace Family_Wiki;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<section class="familypedia-welcome">
	<h2><?php
		if ( ! empty( $familypedia_welcome_tree ) ) {
			esc_html_e( 'Your family tree starts with one person.', 'family-wiki' );
		} else {
			esc_html_e( 'Every family has stories. Start yours here.', 'family-wiki' );
		}
		?></h2>
	<p><?php esc_html_e( 'Bring together the people, memories and connections that make up your family’s history.', 'family-wiki' ); ?></p>
	<?php if ( Gedcom::can_import() || Editor::can_create() ) : ?>
		<div class="familypedia-welcome__options">
			<?php if ( Gedcom::can_import() ) : ?>
				<div class="familypedia-welcome__option">
					<h3><?php esc_html_e( 'Already have a family tree?', 'family-wiki' ); ?></h3>
					<p><?php esc_html_e( 'Bring it with you. Export a GEDCOM file from Ancestry, MyHeritage, FamilySearch, Gramps or another family tree app.', 'family-wiki' ); ?></p>
					<a class="familypedia-button familypedia-button--primary" href="<?php echo esc_url( Gedcom::get_page_url() ); ?>"><?php esc_html_e( 'Import your family tree', 'family-wiki' ); ?></a>
				</div>
			<?php endif; ?>
			<?php if ( Editor::can_create() ) : ?>
				<div class="familypedia-welcome__option">
					<h3><?php esc_html_e( 'Start with someone you know', 'family-wiki' ); ?></h3>
					<p><?php esc_html_e( 'Add yourself, a parent or a grandparent. A name is enough to begin; stories, dates and relatives can come later.', 'family-wiki' ); ?></p>
					<a class="familypedia-button<?php echo Gedcom::can_import() ? '' : ' familypedia-button--primary'; ?>" href="<?php echo esc_url( home_url( '/' . App::URL_PATH . '/new/' ) ); ?>"><?php esc_html_e( 'Add the first person', 'family-wiki' ); ?></a>
				</div>
			<?php endif; ?>
		</div>
	<?php else : ?>
		<p><?php esc_html_e( 'Your family’s story will appear here once a wiki member adds the first person.', 'family-wiki' ); ?></p>
	<?php endif; ?>
</section>
