<?php
/**
 * Dedicated interactive tree view.
 *
 * @package Familypedia
 */
namespace Family_Wiki;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$familypedia_root = App::routed_person();
if ( ! $familypedia_root ) {
	$familypedia_me = My_Person::get();
	if ( $familypedia_me && isset( Tree::get_people()[ $familypedia_me ] ) ) {
		$familypedia_root = get_post( $familypedia_me );
	}
}
$familypedia_root_id = $familypedia_root ? $familypedia_root->ID : Tree::default_root();
$familypedia_page_title = __( 'Interactive family tree', 'family-wiki' );
$familypedia_tree_workspace = true;
require __DIR__ . '/partials/header.php';
?>
<div class="familypedia-tree-heading">
<h1><?php echo esc_html( $familypedia_page_title ); ?></h1>
<p><a href="<?php echo esc_url( home_url( '/' . App::URL_PATH . '/tree/' . ( $familypedia_root ? Person::path( $familypedia_root ) . '/' : '' ) ) ); ?>"><?php esc_html_e( 'Descendant outline', 'family-wiki' ); ?></a></p>
</div>
<?php
if ( $familypedia_root_id ) {
	$familypedia_mode = isset( $_GET['mode'] ) ? sanitize_key( wp_unslash( $_GET['mode'] ) ) : null; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only view selection.
	$familypedia_legacy_mode = isset( $_GET['tree_mode'] ) ? sanitize_key( wp_unslash( $_GET['tree_mode'] ) ) : ( Shared_View::can_read() ? 'parents' : '' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only view selection.
	$familypedia_mode = 'parents' === ( $familypedia_mode ?? $familypedia_legacy_mode ) ? 'parents' : 'children';
	echo Interactive_Tree::render( $familypedia_root_id, true, $familypedia_mode ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by renderer.
} else {
	echo Interactive_Tree::render_example(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by renderer.
}
require __DIR__ . '/partials/footer.php';
