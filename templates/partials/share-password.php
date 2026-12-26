<?php
/**
 * Password form for a shared family view.
 *
 * @package Familypedia
 */
namespace Family_Wiki;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$familypedia_form_expires = Shared_View::password_form_expires_at();
wp_enqueue_script( 'familypedia-sharing-access', Assets::url( 'sharing-access.js' ), array(), Assets::version( 'sharing-access.js' ), true );
?>
<p><?php esc_html_e( 'If you have a password, you can enter it here.', 'family-wiki' ); ?></p>
<?php if ( Shared_View::access_error() ) : ?>
	<p role="alert"><?php echo esc_html( Shared_View::access_error() ); ?></p>
<?php endif; ?>
<form data-sharing-access data-sharing-expires="<?php echo esc_attr( $familypedia_form_expires ); ?>" method="post" action="<?php echo esc_url( Shared_View::public_url() ); ?>">
	<p data-sharing-expired role="alert" hidden><?php esc_html_e( 'This page has expired.', 'family-wiki' ); ?> <a href="<?php echo esc_url( Shared_View::public_url() ); ?>"><?php esc_html_e( 'Reload this page to enter your password.', 'family-wiki' ); ?></a></p>
	<?php wp_nonce_field( Shared_View::ACCESS_NONCE ); ?>
	<p><label><?php esc_html_e( 'Password', 'family-wiki' ); ?> <input type="password" name="familypedia_share_password" autocomplete="current-password" required /></label></p>
	<button type="submit"><?php esc_html_e( 'Open Familypedia', 'family-wiki' ); ?></button>
</form>
