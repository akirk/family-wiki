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
$familypedia_sharing_rows = Shared_View::overview_rows( Shared_View::shares(), $familypedia_people, $familypedia_labels, $familypedia_query );
wp_app_enqueue_style( 'familypedia-settings', Assets::url( 'settings.css' ), array(), Assets::version( 'settings.css' ), App::URL_PATH );
require __DIR__ . '/partials/header.php';
?>
<div class="familypedia-sharing-heading">
	<h1><?php esc_html_e( 'Sharing', 'family-wiki' ); ?></h1>
	<a class="familypedia-button familypedia-button--primary" href="<?php echo esc_url( Shared_View::editor_url() ); ?>"><?php esc_html_e( 'New shared view', 'family-wiki' ); ?></a>
</div>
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
<?php
require __DIR__ . '/partials/sharing-table.php';
require __DIR__ . '/partials/footer.php';
