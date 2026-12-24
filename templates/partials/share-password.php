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
?>
<p><?php esc_html_e( 'If you have a password, you can enter it here.', 'family-wiki' ); ?></p>
<?php if ( isset( $_POST['familypedia_share_password'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Password handling already verified the nonce. ?>
	<p role="alert"><?php esc_html_e( 'Unable to open this view. Check the password or try again in 15 minutes.', 'family-wiki' ); ?></p>
<?php endif; ?>
<form method="post" action="<?php echo esc_url( Shared_View::public_url() ); ?>">
	<?php wp_nonce_field( Shared_View::ACCESS_NONCE ); ?>
	<p><label><?php esc_html_e( 'Password', 'family-wiki' ); ?> <input type="password" name="familypedia_share_password" autocomplete="current-password" required /></label></p>
	<button type="submit"><?php esc_html_e( 'Open Familypedia', 'family-wiki' ); ?></button>
</form>
