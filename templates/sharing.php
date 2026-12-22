<?php
/**
 * Overview of read-only shared family views.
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
$familypedia_page_title = __( 'Sharing', 'family-wiki' );
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only person search, not a settings change.
$familypedia_query = isset( $_GET['q'] ) && is_string( $_GET['q'] ) ? sanitize_text_field( wp_unslash( $_GET['q'] ) ) : '';
$familypedia_people = Tree::get_people();
$familypedia_labels = Shared_View::person_choices();
$familypedia_shares = Shared_View::shares();
$familypedia_sharing_rows = Shared_View::overview_rows( $familypedia_shares, $familypedia_people, $familypedia_labels, $familypedia_query );
$familypedia_share_passwords = array();
foreach ( $familypedia_sharing_rows as $familypedia_row ) {
	$familypedia_share_passwords[ $familypedia_row['key'] ] = Shared_View::decrypt_password( $familypedia_shares[ $familypedia_row['key'] ]['password_display'] ?? '', wp_salt( 'auth' ) );
}
$familypedia_sharing_enabled = Shared_View::is_enabled();
wp_app_enqueue_script( 'familypedia-sharing-overview', Assets::url( 'sharing-overview.js' ), array(), Assets::version( 'sharing-overview.js' ), true, App::URL_PATH );
wp_app_enqueue_style( 'familypedia-settings', Assets::url( 'settings.css' ), array(), Assets::version( 'settings.css' ), App::URL_PATH );
require __DIR__ . '/partials/header.php';
?>
<div class="familypedia-sharing-heading">
	<h1><?php esc_html_e( 'Sharing', 'family-wiki' ); ?></h1>
	<a class="familypedia-button familypedia-button--primary" href="<?php echo esc_url( Shared_View::editor_url() ); ?>"><?php esc_html_e( 'New shared view', 'family-wiki' ); ?></a>
</div>
<section class="familypedia-sharing-state">
	<div>
		<h2><?php echo esc_html( $familypedia_sharing_enabled ? __( 'Sharing is enabled', 'family-wiki' ) : __( 'All sharing is paused', 'family-wiki' ) ); ?></h2>
		<p><?php echo esc_html( $familypedia_sharing_enabled ? __( 'Pause sharing to block every shared link while keeping your saved views.', 'family-wiki' ) : __( 'Shared links are blocked. Enable sharing to make your saved views available again.', 'family-wiki' ) ); ?></p>
	</div>
	<form method="post" action="<?php echo esc_url( Shared_View::management_url() ); ?>">
		<?php wp_nonce_field( 'familypedia_manage_share' ); ?>
		<input type="hidden" name="familypedia_manage_share" value="1" />
		<input type="hidden" name="sharing_enabled" value="<?php echo $familypedia_sharing_enabled ? '0' : '1'; ?>" />
		<button class="familypedia-button" type="submit"><?php echo esc_html( $familypedia_sharing_enabled ? __( 'Pause all sharing', 'family-wiki' ) : __( 'Enable sharing', 'family-wiki' ) ); ?></button>
	</form>
</section>
<form class="familypedia-sharing-search" method="get" action="<?php echo esc_url( Shared_View::management_url() ); ?>">
	<label for="sharing-person"><?php esc_html_e( 'Find shares containing a person', 'family-wiki' ); ?></label>
	<div>
		<input type="search" id="sharing-person" name="q" list="sharing-people" value="<?php echo esc_attr( $familypedia_query ); ?>" placeholder="<?php esc_attr_e( 'Search for a person…', 'family-wiki' ); ?>" autocomplete="off" />
		<datalist id="sharing-people">
			<?php foreach ( $familypedia_labels as $familypedia_id => $familypedia_label ) : ?>
				<option value="<?php echo esc_attr( $familypedia_label ); ?>" data-person-id="<?php echo esc_attr( $familypedia_id ); ?>"></option>
			<?php endforeach; ?>
		</datalist>
		<button class="familypedia-button" type="submit"><?php esc_html_e( 'Search', 'family-wiki' ); ?></button>
		<?php if ( '' !== $familypedia_query ) : ?>
			<a href="<?php echo esc_url( Shared_View::management_url() ); ?>"><?php esc_html_e( 'Clear', 'family-wiki' ); ?></a>
		<?php endif; ?>
	</div>
</form>
<div data-sharing-overview data-copy-label="<?php esc_attr_e( 'Copy password', 'family-wiki' ); ?>" data-copied="<?php esc_attr_e( 'Copied', 'family-wiki' ); ?>" data-copy-error="<?php esc_attr_e( 'Unable to copy the password. Open the editor to select and copy it.', 'family-wiki' ); ?>" data-copy-unavailable="<?php esc_attr_e( 'Enter this password once in the editor before copying it.', 'family-wiki' ); ?>">
	<?php require __DIR__ . '/partials/sharing-table.php'; ?>
</div>
<?php require __DIR__ . '/partials/footer.php'; ?>
