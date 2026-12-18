<?php
/**
 * A quiet person-page action for identity and family connections.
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
<?php if ( ! $familypedia_me ) : ?>
	<form class="familypedia-identity-form" method="post" action="<?php echo esc_url( Person::url( $familypedia_person ) ); ?>">
		<?php wp_nonce_field( My_Person::ACTION . '_' . $familypedia_person->ID ); ?>
		<input type="hidden" name="familypedia_action" value="<?php echo esc_attr( My_Person::ACTION ); ?>">
		<input type="hidden" name="person_id" value="<?php echo esc_attr( $familypedia_person->ID ); ?>">
		<button class="familypedia-text-action" type="submit"><?php esc_html_e( 'This is me', 'family-wiki' ); ?></button>
		<span class="familypedia-identity-help" data-identity-help>
			<button class="familypedia-identity-help__trigger" type="button" aria-label="<?php esc_attr_e( 'About choosing your person page', 'family-wiki' ); ?>" aria-describedby="familypedia-identity-tip" aria-expanded="false">?</button>
			<span class="familypedia-identity-help__tip" id="familypedia-identity-tip" role="tooltip" hidden><?php esc_html_e( 'Choose this person as yourself to see how other people in the family wiki relate to you. You can undo this in Settings.', 'family-wiki' ); ?></span>
		</span>
	</form>
<?php elseif ( $familypedia_me === (int) $familypedia_person->ID ) : ?>
	<span class="familypedia-you-badge"><?php esc_html_e( 'You', 'family-wiki' ); ?></span>
<?php endif; ?>
