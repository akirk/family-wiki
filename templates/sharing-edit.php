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
if ( ! defined( 'DONOTCACHEPAGE' ) ) {
	define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Standard WordPress cache-plugin opt-out constant.
}
nocache_headers();
header( 'Cache-Control: private, no-store, max-age=0' );
$familypedia_key = sanitize_key( wp_app_get_route_var( 'share_key', '' ) );
$familypedia_shares = Shared_View::shares();
$familypedia_page_title = $familypedia_key ? __( 'Edit shared view', 'family-wiki' ) : __( 'New shared view', 'family-wiki' );
if ( $familypedia_key && ! isset( $familypedia_shares[ $familypedia_key ] ) ) {
	status_header( 404 );
	require __DIR__ . '/partials/header.php';
	?><h1><?php esc_html_e( 'Shared view not found', 'family-wiki' ); ?></h1>
	<p><a href="<?php echo esc_url( Shared_View::management_url() ); ?>"><?php esc_html_e( 'Back to Sharing', 'family-wiki' ); ?></a></p>
	<?php
	require __DIR__ . '/partials/footer.php';
	return;
}
$familypedia_share = $familypedia_key ? $familypedia_shares[ $familypedia_key ] : array(
	'label'       => '',
	'roots'       => array(),
	'generations' => 0,
	'excluded'    => array(),
);
$familypedia_password = Shared_View::decrypt_password( $familypedia_share['password_display'] ?? '', wp_salt( 'auth' ) );
$familypedia_other_passwords = array();
foreach ( $familypedia_shares as $familypedia_other_key => $familypedia_other_share ) {
	if ( $familypedia_other_key !== $familypedia_key ) {
		$familypedia_other_password = Shared_View::decrypt_password( $familypedia_other_share['password_display'] ?? '', wp_salt( 'auth' ) );
		if ( '' !== $familypedia_other_password ) {
			$familypedia_other_passwords[] = $familypedia_other_password;
		}
	}
}
$familypedia_people = Tree::get_people();
$familypedia_labels = Shared_View::person_choices();
$familypedia_selected = Shared_View::selected_people( $familypedia_people, $familypedia_share );
$familypedia_origin = Shared_View::origin( $familypedia_share, My_Person::get() );
wp_app_enqueue_style( 'familypedia-settings', Assets::url( 'settings.css' ), array(), Assets::version( 'settings.css' ), App::URL_PATH );
wp_app_enqueue_script( 'familypedia-sharing', Assets::url( 'sharing.js' ), array( 'familypedia-interactive-tree' ), Assets::version( 'sharing.js' ), true, App::URL_PATH );
require __DIR__ . '/partials/header.php';
?>
<h1><?php echo esc_html( $familypedia_page_title ); ?></h1>
<p><?php esc_html_e( 'Choose a base person to position the tree, then check the people you want to share.', 'family-wiki' ); ?></p>
<section class="familypedia-settings__section familypedia-sharing-editor">
	<?php if ( $familypedia_key ) : ?>
		<p><a href="<?php echo esc_url( Shared_View::public_url() ); ?>"><?php echo esc_html( Shared_View::public_url() ); ?></a></p>
	<?php endif; ?>
	<form method="post" action="<?php echo esc_url( Shared_View::management_url() ); ?>" data-sharing-selection data-sharing-other-passwords="<?php echo esc_attr( wp_json_encode( $familypedia_other_passwords ) ); ?>" data-sharing-duplicate="<?php esc_attr_e( 'This password is already used by another shared view. Choose a different password.', 'family-wiki' ); ?>" data-selection-url="<?php echo esc_url( rest_url( 'familypedia/v1/sharing/selection' ) ); ?>" data-selection-nonce="<?php echo esc_attr( wp_create_nonce( 'wp_rest' ) ); ?>" data-selection-count="<?php /* translators: %d is the number of people selected for sharing. */ esc_attr_e( '%d people selected to share', 'family-wiki' ); ?>" data-selection-one="<?php esc_attr_e( '%d person selected to share', 'family-wiki' ); ?>" data-selection-loading="<?php esc_attr_e( 'Updating selection…', 'family-wiki' ); ?>" data-selection-required="<?php esc_attr_e( 'Select at least one person to share.', 'family-wiki' ); ?>" data-selection-error="<?php esc_attr_e( 'Unable to update the selection. Please try again.', 'family-wiki' ); ?>">
		<?php wp_nonce_field( 'familypedia_manage_share' ); ?>
		<input type="hidden" name="familypedia_manage_share" value="1" />
		<input type="hidden" name="familypedia_checked_people" value="1" />
		<input type="hidden" name="share_key" value="<?php echo esc_attr( $familypedia_key ); ?>" />
		<div class="familypedia-settings__fields familypedia-sharing-details">
			<div class="familypedia-settings__field">
				<label><?php esc_html_e( 'Name', 'family-wiki' ); ?> <input type="text" name="share_label" placeholder="<?php esc_attr_e( 'A name to help you recognize this shared view', 'family-wiki' ); ?>" value="<?php echo esc_attr( $familypedia_share['label'] ); ?>" required /></label>
			</div>
			<div class="familypedia-settings__field">
				<label for="familypedia-share-password-<?php echo esc_attr( $familypedia_key ? $familypedia_key : 'new' ); ?>"><?php esc_html_e( 'Password', 'family-wiki' ); ?></label>
				<div class="familypedia-sharing-password">
					<input type="text" id="familypedia-share-password-<?php echo esc_attr( $familypedia_key ? $familypedia_key : 'new' ); ?>" name="share_password" value="<?php echo esc_attr( $familypedia_password ); ?>" placeholder="<?php esc_attr_e( 'A password relatives use to open this shared view', 'family-wiki' ); ?>" autocomplete="new-password" spellcheck="false" autocapitalize="none" aria-describedby="familypedia-share-password-hint-<?php echo esc_attr( $familypedia_key ? $familypedia_key : 'new' ); ?>" required />
					<button type="button" class="familypedia-button" data-sharing-password-toggle data-show="<?php esc_attr_e( 'Show', 'family-wiki' ); ?>" data-hide="<?php esc_attr_e( 'Hide', 'family-wiki' ); ?>" data-show-label="<?php esc_attr_e( 'Show password', 'family-wiki' ); ?>" data-hide-label="<?php esc_attr_e( 'Hide password', 'family-wiki' ); ?>" hidden><?php esc_html_e( 'Hide', 'family-wiki' ); ?></button>
				</div>
				<div class="familypedia-sharing-password-feedback" data-sharing-password-feedback data-short="<?php esc_attr_e( 'Short — try several unrelated words (15+ characters).', 'family-wiki' ); ?>" data-long="<?php esc_attr_e( 'Good length — prefer several unrelated words.', 'family-wiki' ); ?>">
					<progress data-sharing-password-length max="24" value="0" aria-label="<?php esc_attr_e( 'Password length', 'family-wiki' ); ?>" hidden></progress>
					<p class="familypedia-settings__help" data-sharing-password-hint id="familypedia-share-password-hint-<?php echo esc_attr( $familypedia_key ? $familypedia_key : 'new' ); ?>" aria-live="polite"><?php esc_html_e( 'Try several unrelated words (15+ characters).', 'family-wiki' ); ?></p>
				</div>
				<?php if ( $familypedia_key && '' === $familypedia_password ) : ?>
					<p class="familypedia-settings__help"><?php esc_html_e( 'Enter the current password once, or choose a new one, so it can be shown here.', 'family-wiki' ); ?></p>
				<?php endif; ?>
			</div>
		</div>
		<p><label><?php esc_html_e( 'Base person', 'family-wiki' ); ?>
			<select name="base_person" required>
				<option value=""><?php esc_html_e( 'Choose a person', 'family-wiki' ); ?></option>
				<?php foreach ( $familypedia_labels as $familypedia_id => $familypedia_label ) : ?>
					<option value="<?php echo esc_attr( $familypedia_id ); ?>" <?php selected( $familypedia_origin, $familypedia_id ); ?>><?php echo esc_html( $familypedia_label ); ?></option>
				<?php endforeach; ?>
			</select>
		</label></p>
		<fieldset>
			<legend data-sharing-count aria-live="polite"><?php echo esc_html( sprintf( /* translators: %d is the number of people selected for sharing. */ _n( '%d person selected to share', '%d people selected to share', count( $familypedia_selected ), 'family-wiki' ), count( $familypedia_selected ) ) ); ?></legend>
			<div class="familypedia-sharing-tools" data-sharing-tools data-actions="<?php esc_attr_e( 'Selection actions', 'family-wiki' ); ?>" data-add-children="<?php esc_attr_e( 'Add all children and beyond', 'family-wiki' ); ?>" data-remove-children="<?php esc_attr_e( 'Remove all children and beyond', 'family-wiki' ); ?>" data-add-parents="<?php esc_attr_e( 'Add parents and beyond', 'family-wiki' ); ?>" data-remove-parents="<?php esc_attr_e( 'Remove parents and beyond', 'family-wiki' ); ?>" data-collapse="<?php esc_attr_e( 'Collapse branch', 'family-wiki' ); ?>" data-expand="<?php esc_attr_e( 'Expand branch', 'family-wiki' ); ?>">
				<label><input type="checkbox" data-sharing-only <?php checked( ! empty( $familypedia_selected ) ); ?> /> <?php esc_html_e( 'Show selected people only', 'family-wiki' ); ?></label>
				<label><?php esc_html_e( 'Filter people', 'family-wiki' ); ?> <input type="search" data-sharing-filter /></label>
				<button class="familypedia-button" type="button" data-sharing-undo disabled><?php esc_html_e( 'Undo', 'family-wiki' ); ?></button>
			</div>
			<div data-sharing-outline><?php echo Tree::render_checkboxes( 'people', $familypedia_selected, $familypedia_labels, $familypedia_origin ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by the shared tree renderer. ?></div>
			<p data-sharing-empty hidden><?php esc_html_e( 'No matching people.', 'family-wiki' ); ?></p>
		</fieldset>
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
		<p><button class="familypedia-button familypedia-button--primary" type="submit"><?php echo esc_html( $familypedia_key ? __( 'Save shared view', 'family-wiki' ) : __( 'Create shared view', 'family-wiki' ) ); ?></button>
		<a class="familypedia-button" href="<?php echo esc_url( Shared_View::management_url() ); ?>"><?php esc_html_e( 'Cancel', 'family-wiki' ); ?></a>
		</p>
		<?php if ( $familypedia_key ) : ?>
			<div class="familypedia-sharing-delete">
				<button class="familypedia-button" name="delete_share" value="1" type="submit" formnovalidate><?php esc_html_e( 'Delete shared view', 'family-wiki' ); ?></button>
				<p class="familypedia-settings__help"><?php esc_html_e( 'Delete this link and its sharing settings.', 'family-wiki' ); ?></p>
			</div>
		<?php endif; ?>
	</form>
</section>
<?php require __DIR__ . '/partials/footer.php'; ?>
