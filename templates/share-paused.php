<?php
/**
 * A shared link while the administrator has paused sharing.
 *
 * @package Familypedia
 */
namespace Family_Wiki;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$familypedia_page_title = __( 'Sharing is paused', 'family-wiki' );
require __DIR__ . '/partials/header.php';
?>
<h1><?php esc_html_e( 'Sharing is paused', 'family-wiki' ); ?></h1>
<p><?php esc_html_e( 'The owner has temporarily disabled shared family views.', 'family-wiki' ); ?></p>
<?php require __DIR__ . '/partials/footer.php'; ?>
