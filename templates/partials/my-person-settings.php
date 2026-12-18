<?php
/**
 * Personal settings, available to every wiki member.
 *
 * @package Familypedia
 */

namespace Family_Wiki;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template-local variables.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$familypedia_me = My_Person::get();
?>
<section class="familypedia-settings__section">
	<h2><?php esc_html_e( 'My person page', 'family-wiki' ); ?></h2>
	<?php if ( $familypedia_me ) : ?>
		<p><a href="<?php echo esc_url( Person::url( $familypedia_me ) ); ?>"><?php echo esc_html( get_the_title( $familypedia_me ) ); ?></a></p>
		<p class="familypedia-settings__help"><?php esc_html_e( 'Your starting point for family connections. Remove this selection to choose a different person.', 'family-wiki' ); ?></p>
		<form method="post" action="<?php echo esc_url( Settings::url() ); ?>">
			<?php wp_nonce_field( My_Person::ACTION . '_0' ); ?>
			<input type="hidden" name="familypedia_action" value="<?php echo esc_attr( My_Person::ACTION ); ?>">
			<button class="familypedia-button" type="submit" name="remove_identity" value="1"><?php esc_html_e( 'Remove my selection', 'family-wiki' ); ?></button>
		</form>
	<?php else : ?>
		<p><?php esc_html_e( 'Open your person page and select “This is me” to see how other people relate to you.', 'family-wiki' ); ?></p>
	<?php endif; ?>
</section>
