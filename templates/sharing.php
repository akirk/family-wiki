<?php
/**
 * Manage read-only shared family views.
 *
 * @package Familypedia
 */
namespace Family_Wiki;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
if ( ! current_user_can( 'manage_options' ) ) {
	wp_die( esc_html__( 'You do not have permission to manage sharing.', 'family-wiki' ), '', array( 'response' => 403 ) );
}
$familypedia_page_title = __( 'Sharing', 'family-wiki' );
wp_app_enqueue_style( 'familypedia-settings', Assets::url( 'settings.css' ), array(), Assets::version( 'settings.css' ), App::URL_PATH );
wp_app_enqueue_script( 'familypedia-sharing', Assets::url( 'sharing.js' ), array(), Assets::version( 'sharing.js' ), true, App::URL_PATH );
require __DIR__ . '/partials/header.php';
$familypedia_shares = Shared_View::shares();
$familypedia_people = Tree::get_people();
$familypedia_labels = Shared_View::person_choices();
$familypedia_shares[''] = array(
	'label'       => '',
	'roots'       => array(),
	'generations' => 0,
	'excluded'    => array(),
);
?>
<h1><?php esc_html_e( 'Sharing', 'family-wiki' ); ?></h1>
<p><?php esc_html_e( 'Checked people are included in this shared view. Check a person to include their branch; uncheck a person to leave out their branch.', 'family-wiki' ); ?></p>
<?php foreach ( $familypedia_shares as $familypedia_key => $familypedia_share ) : ?>
	<?php $familypedia_selected = Shared_View::selected_people( $familypedia_people, $familypedia_share ); ?>
<section class="familypedia-settings__section">
	<h2><?php echo esc_html( $familypedia_key ? $familypedia_share['label'] : __( 'New shared view', 'family-wiki' ) ); ?></h2>
	<?php if ( $familypedia_key ) : ?>
		<p><a href="<?php echo esc_url( home_url( '/' . App::URL_PATH . '/shared/' . $familypedia_key . '/' ) ); ?>"><?php echo esc_html( home_url( '/' . App::URL_PATH . '/shared/' . $familypedia_key . '/' ) ); ?></a></p>
	<?php endif; ?>
	<form method="post" action="<?php echo esc_url( Shared_View::management_url() ); ?>" data-sharing-selection data-selection-url="<?php echo esc_url( rest_url( 'familypedia/v1/sharing/selection' ) ); ?>" data-selection-nonce="<?php echo esc_attr( wp_create_nonce( 'wp_rest' ) ); ?>" data-selection-count="<?php /* translators: %d is the number of people selected for sharing. */ esc_attr_e( '%d people included', 'family-wiki' ); ?>" data-selection-loading="<?php esc_attr_e( 'Updating selection…', 'family-wiki' ); ?>" data-selection-error="<?php esc_attr_e( 'Unable to update the selection. Please try again.', 'family-wiki' ); ?>">
		<?php wp_nonce_field( 'familypedia_manage_share' ); ?>
		<input type="hidden" name="familypedia_manage_share" value="1" />
		<input type="hidden" name="familypedia_checked_people" value="1" />
		<div data-sharing-rules>
			<?php foreach ( $familypedia_share['roots'] as $familypedia_id ) : ?>
				<input type="hidden" name="roots[]" value="<?php echo esc_attr( $familypedia_id ); ?>" />
			<?php endforeach; ?>
		</div>
		<input type="hidden" name="share_key" value="<?php echo esc_attr( $familypedia_key ); ?>" />
		<p><label><?php esc_html_e( 'Name', 'family-wiki' ); ?> <input name="share_label" value="<?php echo esc_attr( $familypedia_share['label'] ); ?>" required /></label></p>
		<p><label><?php esc_html_e( 'Ancestor generations', 'family-wiki' ); ?> <input type="number" name="generations" min="0" max="10" value="<?php echo esc_attr( $familypedia_share['generations'] ); ?>" /></label></p>
		<p><?php esc_html_e( 'When checking a person, also include this many generations above them. Use zero to include just their descendants and partners.', 'family-wiki' ); ?></p>
		<fieldset>
			<legend><?php esc_html_e( 'People to share', 'family-wiki' ); ?></legend>
			<p><?php esc_html_e( 'Parents are indented beneath their children.', 'family-wiki' ); ?></p>
			<?php echo Tree::render_checkboxes( 'people', $familypedia_selected, $familypedia_labels ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by the shared tree renderer. ?>
		</fieldset>
		<p data-sharing-count aria-live="polite"><?php echo esc_html( sprintf( /* translators: %d is the number of people selected for sharing. */ __( '%d people included', 'family-wiki' ), count( $familypedia_selected ) ) ); ?></p>
		<p data-sharing-status role="status" aria-live="polite"></p>
		<noscript><p><?php esc_html_e( 'Check each person individually. Automatic branch selection requires JavaScript.', 'family-wiki' ); ?></p></noscript>
		<p><label><?php esc_html_e( 'Password (leave blank to keep the current password)', 'family-wiki' ); ?> <input type="password" name="share_password" autocomplete="new-password" /></label></p>
		<p><button class="familypedia-button familypedia-button--primary" type="submit"><?php esc_html_e( 'Save shared view', 'family-wiki' ); ?></button>
		<?php if ( $familypedia_key ) : ?>
			<button class="familypedia-button" name="delete_share" value="1" type="submit" formnovalidate><?php esc_html_e( 'Revoke shared view', 'family-wiki' ); ?></button>
		<?php endif; ?></p>
	</form>
</section>
<?php endforeach; ?>
<?php require __DIR__ . '/partials/footer.php'; ?>
