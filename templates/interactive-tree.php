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
$familypedia_root_id = $familypedia_root ? $familypedia_root->ID : Tree::default_root();
$familypedia_page_title = __( 'Interactive family tree', 'family-wiki' );
$familypedia_tree_workspace = (bool) $familypedia_root_id;
require __DIR__ . '/partials/header.php';
?>
<div<?php echo $familypedia_root_id ? ' class="familypedia-tree-heading"' : ''; ?>>
<h1><?php echo esc_html( $familypedia_page_title ); ?></h1>
<?php if ( $familypedia_root_id ) : ?>
<p><a href="<?php echo esc_url( home_url( '/' . App::URL_PATH . '/tree/' . ( $familypedia_root ? Person::path( $familypedia_root ) . '/' : '' ) ) ); ?>"><?php esc_html_e( 'Descendant outline', 'family-wiki' ); ?></a></p>
<?php endif; ?>
</div>
<?php
if ( $familypedia_root_id ) {
	$familypedia_mode = isset( $_GET['tree_mode'] ) && 'parents' === $_GET['tree_mode'] ? 'parents' : 'children'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only view selection.
	echo Interactive_Tree::render( $familypedia_root_id, true, $familypedia_mode ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by renderer.
} else {
	require __DIR__ . '/partials/tree-empty.php';
}
require __DIR__ . '/partials/footer.php';
