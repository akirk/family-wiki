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
wp_app_enqueue_script( 'familypedia-sharing', Assets::url( 'sharing.js' ), array( 'familypedia-interactive-tree' ), Assets::version( 'sharing.js' ), true, App::URL_PATH );
require __DIR__ . '/partials/header.php';
$familypedia_shares = Shared_View::shares();
$familypedia_people = Tree::get_people();
$familypedia_labels = Shared_View::person_choices();
$familypedia_me = My_Person::get();
$familypedia_shares[''] = array(
	'label'       => '',
	'roots'       => array(),
	'generations' => 0,
	'excluded'    => array(),
);
?>
<h1><?php esc_html_e( 'Sharing', 'family-wiki' ); ?></h1>
<p><?php esc_html_e( 'Choose a base person, then their maternal or paternal tree. Their ancestors and adjacent family branches will be selected, with the base person as the origin.', 'family-wiki' ); ?></p>
<?php foreach ( $familypedia_shares as $familypedia_key => $familypedia_share ) : ?>
	<?php
	$familypedia_selected = Shared_View::selected_people( $familypedia_people, $familypedia_share );
	$familypedia_origin = Shared_View::origin( $familypedia_share, $familypedia_me );
	$familypedia_side = $familypedia_share['side'] ?? '';
	?>
<section class="familypedia-settings__section">
	<h2><?php echo esc_html( $familypedia_key ? $familypedia_share['label'] : __( 'New shared view', 'family-wiki' ) ); ?></h2>
	<?php if ( $familypedia_key ) : ?>
		<p><a href="<?php echo esc_url( home_url( '/' . App::URL_PATH . '/shared/' . $familypedia_key . '/' ) ); ?>"><?php echo esc_html( home_url( '/' . App::URL_PATH . '/shared/' . $familypedia_key . '/' ) ); ?></a></p>
	<?php endif; ?>
	<form method="post" action="<?php echo esc_url( Shared_View::management_url() ); ?>" data-sharing-selection data-selection-url="<?php echo esc_url( rest_url( 'familypedia/v1/sharing/selection' ) ); ?>" data-selection-nonce="<?php echo esc_attr( wp_create_nonce( 'wp_rest' ) ); ?>" data-selection-count="<?php /* translators: %d is the number of people selected for sharing. */ esc_attr_e( '%d people included', 'family-wiki' ); ?>" data-selection-loading="<?php esc_attr_e( 'Updating selection…', 'family-wiki' ); ?>" data-selection-error="<?php esc_attr_e( 'Unable to update the selection. Please try again.', 'family-wiki' ); ?>">
		<?php wp_nonce_field( 'familypedia_manage_share' ); ?>
		<input type="hidden" name="familypedia_manage_share" value="1" />
		<input type="hidden" name="familypedia_checked_people" value="1" />
		<input type="hidden" name="family_side" value="<?php echo esc_attr( $familypedia_side ); ?>" />
		<input type="hidden" name="share_key" value="<?php echo esc_attr( $familypedia_key ); ?>" />
		<p><label><?php esc_html_e( 'Name', 'family-wiki' ); ?> <input name="share_label" value="<?php echo esc_attr( $familypedia_share['label'] ); ?>" required /></label></p>
		<p><label><?php esc_html_e( 'Base person', 'family-wiki' ); ?>
			<select name="base_person" required>
				<option value=""><?php esc_html_e( 'Choose a person', 'family-wiki' ); ?></option>
				<?php foreach ( $familypedia_labels as $familypedia_id => $familypedia_label ) : ?>
					<option value="<?php echo esc_attr( $familypedia_id ); ?>" <?php selected( $familypedia_origin, $familypedia_id ); ?>><?php echo esc_html( $familypedia_label ); ?></option>
				<?php endforeach; ?>
			</select>
		</label></p>
		<p role="group" aria-label="<?php esc_attr_e( 'Family side', 'family-wiki' ); ?>">
			<button class="familypedia-button" type="button" data-sharing-side="maternal" aria-pressed="<?php echo 'maternal' === $familypedia_side ? 'true' : 'false'; ?>"><?php esc_html_e( 'Maternal tree', 'family-wiki' ); ?></button>
			<button class="familypedia-button" type="button" data-sharing-side="paternal" aria-pressed="<?php echo 'paternal' === $familypedia_side ? 'true' : 'false'; ?>"><?php esc_html_e( 'Paternal tree', 'family-wiki' ); ?></button>
		</p>
		<fieldset>
			<legend><?php esc_html_e( 'People to share', 'family-wiki' ); ?></legend>
			<p><?php esc_html_e( 'Checked people are shared. You can adjust individual people after choosing a side.', 'family-wiki' ); ?></p>
			<div class="familypedia-sharing-tools" data-sharing-tools data-actions="<?php esc_attr_e( 'Selection actions', 'family-wiki' ); ?>" data-parents="<?php esc_attr_e( 'Toggle parent tree', 'family-wiki' ); ?>" data-children="<?php esc_attr_e( 'Toggle child tree', 'family-wiki' ); ?>" data-collapse="<?php esc_attr_e( 'Collapse branch', 'family-wiki' ); ?>" data-expand="<?php esc_attr_e( 'Expand branch', 'family-wiki' ); ?>">
				<label><input type="checkbox" data-sharing-only <?php checked( ! empty( $familypedia_selected ) ); ?> /> <?php esc_html_e( 'Show selected people only', 'family-wiki' ); ?></label>
				<label><?php esc_html_e( 'Filter people', 'family-wiki' ); ?> <input type="search" data-sharing-filter /></label>
				<button class="familypedia-button" type="button" data-sharing-undo disabled><?php esc_html_e( 'Undo', 'family-wiki' ); ?></button>
			</div>
			<div data-sharing-outline><?php echo Tree::render_checkboxes( 'people', $familypedia_selected, $familypedia_labels, $familypedia_origin ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by the shared tree renderer. ?></div>
			<p data-sharing-empty hidden><?php esc_html_e( 'No matching people.', 'family-wiki' ); ?></p>
		</fieldset>
		<p data-sharing-count aria-live="polite"><?php echo esc_html( sprintf( /* translators: %d is the number of people selected for sharing. */ __( '%d people included', 'family-wiki' ), count( $familypedia_selected ) ) ); ?></p>
		<p data-sharing-status role="status" aria-live="polite"></p>
		<section class="familypedia-sharing-preview" data-sharing-preview>
			<h3><?php esc_html_e( 'Selected tree', 'family-wiki' ); ?></h3>
			<p class="familypedia-settings__help"><?php esc_html_e( 'Pan, zoom or find a person to explore the selected family.', 'family-wiki' ); ?></p>
			<p data-sharing-preview-empty><?php esc_html_e( 'Select people above to preview their tree.', 'family-wiki' ); ?></p>
			<div data-sharing-preview-tree hidden>
				<?php echo Interactive_Tree::render( isset( $familypedia_people[ $familypedia_origin ] ) ? $familypedia_origin : (int) array_key_first( $familypedia_people ), true, 'parents', true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by the shared interactive tree renderer. ?>
			</div>
		</section>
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
