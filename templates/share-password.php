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
$familypedia_page_title = __( 'Shared Familypedia', 'family-wiki' );
$familypedia_login_intro = apply_filters( 'wp_app_logged_out_intro', '', App::URL_PATH ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- This public hook belongs to the wp-app framework.
require __DIR__ . '/partials/header.php';
?>
<?php echo $familypedia_login_intro; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Trusted app introduction supplied by wp-app and site filters. ?>
<h1><?php esc_html_e( 'Shared Familypedia', 'family-wiki' ); ?></h1>
<p><?php esc_html_e( 'Enter the password you received to explore this part of the family.', 'family-wiki' ); ?></p>
<?php if ( isset( $_POST['familypedia_share_password'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Password handling already verified the nonce. ?>
	<p role="alert"><?php esc_html_e( 'Unable to open this view. Check the password or try again in 15 minutes.', 'family-wiki' ); ?></p>
<?php endif; ?>
<form method="post" action="<?php echo esc_url( Shared_View::public_url() ); ?>">
	<?php wp_nonce_field( Shared_View::ACCESS_NONCE ); ?>
	<p><label><?php esc_html_e( 'Password', 'family-wiki' ); ?> <input type="password" name="familypedia_share_password" autocomplete="current-password" required /></label></p>
	<button class="familypedia-button familypedia-button--primary" type="submit"><?php esc_html_e( 'Open Familypedia', 'family-wiki' ); ?></button>
</form>
<?php require __DIR__ . '/partials/footer.php'; ?>
