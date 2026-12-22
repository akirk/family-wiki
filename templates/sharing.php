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
require __DIR__ . '/partials/header.php';
$familypedia_shares = Shared_View::shares();
$familypedia_people = Tree::get_people();
$familypedia_labels = Shared_View::person_choices();
$familypedia_shares[''] = array(
	'label'       => '',
	'roots'       => array(),
	'generations' => 2,
	'excluded'    => array(),
);
?>
<h1><?php esc_html_e( 'Sharing', 'family-wiki' ); ?></h1>
<p><?php esc_html_e( 'Share the usual Familypedia pages without editing or WordPress accounts. Choose starting people, go upward through their ancestors, and include descendants and partners from those branches.', 'family-wiki' ); ?></p>
<?php foreach ( $familypedia_shares as $familypedia_key => $familypedia_share ) : ?>
<section class="familypedia-settings__section">
	<h2><?php echo esc_html( $familypedia_key ? $familypedia_share['label'] : __( 'New shared view', 'family-wiki' ) ); ?></h2>
	<?php if ( $familypedia_key ) : ?>
		<p><a href="<?php echo esc_url( home_url( '/' . App::URL_PATH . '/shared/' . $familypedia_key . '/' ) ); ?>"><?php echo esc_html( home_url( '/' . App::URL_PATH . '/shared/' . $familypedia_key . '/' ) ); ?></a></p>
		<p><?php echo esc_html( sprintf( /* translators: %d is the number of people selected for sharing. */ __( '%d people included', 'family-wiki' ), count( Shared_View::select_people( $familypedia_people, $familypedia_share['roots'], $familypedia_share['generations'], $familypedia_share['excluded'] ) ) ) ); ?></p>
	<?php endif; ?>
	<form method="post" action="<?php echo esc_url( Shared_View::management_url() ); ?>">
		<?php wp_nonce_field( 'familypedia_manage_share' ); ?>
		<input type="hidden" name="familypedia_manage_share" value="1" />
		<input type="hidden" name="share_key" value="<?php echo esc_attr( $familypedia_key ); ?>" />
		<p><label><?php esc_html_e( 'Name', 'family-wiki' ); ?> <input name="share_label" value="<?php echo esc_attr( $familypedia_share['label'] ); ?>" required /></label></p>
		<p><label><?php esc_html_e( 'Starting people (choose a person or couple)', 'family-wiki' ); ?><br />
		<select name="roots[]" multiple size="8">
			<?php foreach ( $familypedia_labels as $familypedia_id => $familypedia_label ) : ?>
				<option value="<?php echo esc_attr( $familypedia_id ); ?>" <?php selected( in_array( $familypedia_id, $familypedia_share['roots'], true ) ); ?>><?php echo esc_html( $familypedia_label ); ?></option>
			<?php endforeach; ?>
		</select></label></p>
		<p><label><?php esc_html_e( 'Generations upward', 'family-wiki' ); ?> <input type="number" name="generations" min="0" max="10" value="<?php echo esc_attr( $familypedia_share['generations'] ); ?>" /></label></p>
		<details><summary><?php esc_html_e( 'Exclude branches', 'family-wiki' ); ?></summary>
		<p><?php esc_html_e( 'Excluded people stop traversal through that branch. Descendants connected through another included branch can still appear.', 'family-wiki' ); ?></p>
		<select name="excluded[]" multiple size="8" aria-label="<?php esc_attr_e( 'Excluded people', 'family-wiki' ); ?>">
			<?php foreach ( $familypedia_labels as $familypedia_id => $familypedia_label ) : ?>
				<option value="<?php echo esc_attr( $familypedia_id ); ?>" <?php selected( in_array( $familypedia_id, $familypedia_share['excluded'], true ) ); ?>><?php echo esc_html( $familypedia_label ); ?></option>
			<?php endforeach; ?>
		</select></details>
		<p><label><?php esc_html_e( 'Password (leave blank to keep the current password)', 'family-wiki' ); ?> <input type="password" name="share_password" autocomplete="new-password" /></label></p>
		<p><button class="familypedia-button familypedia-button--primary" type="submit"><?php esc_html_e( 'Save shared view', 'family-wiki' ); ?></button>
		<?php if ( $familypedia_key ) : ?>
			<button class="familypedia-button" name="delete_share" value="1" type="submit" formnovalidate><?php esc_html_e( 'Revoke shared view', 'family-wiki' ); ?></button>
		<?php endif; ?></p>
	</form>
</section>
<?php endforeach; ?>
<?php require __DIR__ . '/partials/footer.php'; ?>
