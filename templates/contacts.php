<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template state.
/**
 * The contact directory, derived from Contact blocks on person pages.
 *
 * @package Familypedia
 */
namespace Family_Wiki;
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$familypedia_page_title = __( 'Contacts', 'family-wiki' );
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only directory search.
$familypedia_contact_search = isset( $_GET['q'] ) && is_string( $_GET['q'] ) ? sanitize_text_field( wp_unslash( $_GET['q'] ) ) : '';
$familypedia_contacts = Contact::entries( $familypedia_contact_search );
require __DIR__ . '/partials/header.php';
?>
<h1><?php echo esc_html( $familypedia_page_title ); ?></h1>
<form method="get" action="<?php echo esc_url( Contact::url() ); ?>">
	<label for="contact-search"><?php esc_html_e( 'Search names and contact details', 'family-wiki' ); ?></label>
	<input type="search" id="contact-search" name="q" value="<?php echo esc_attr( $familypedia_contact_search ); ?>" />
	<button type="submit" class="familypedia-button"><?php esc_html_e( 'Search', 'family-wiki' ); ?></button>
	<?php if ( $familypedia_contact_search ) : ?>
		<a href="<?php echo esc_url( Contact::url() ); ?>"><?php esc_html_e( 'Clear', 'family-wiki' ); ?></a>
	<?php endif; ?>
</form>
<?php if ( ! $familypedia_contacts ) : ?>
	<p><?php esc_html_e( 'No contacts found. Add a Contact block to a person’s page to include them here.', 'family-wiki' ); ?></p>
<?php else : ?>
	<div class="familypedia-contacts">
		<?php foreach ( $familypedia_contacts as $familypedia_contact ) : ?>
			<section class="familypedia-contact-entry">
				<h2><a href="<?php echo esc_url( Person::url( $familypedia_contact['person'] ) ); ?>"><?php echo esc_html( get_the_title( $familypedia_contact['person'] ) ); ?></a></h2>
				<?php echo $familypedia_contact['html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Rendered WordPress blocks. ?>
			</section>
		<?php endforeach; ?>
	</div>
<?php endif; ?>
<?php require __DIR__ . '/partials/footer.php'; ?>
