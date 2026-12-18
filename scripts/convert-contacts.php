<?php
/**
 * Convert labelled contact sections on the selected site.
 *
 * Preview: wp --url=https://family.example eval-file scripts/convert-contacts.php
 * Apply:   wp --url=https://family.example eval-file scripts/convert-contacts.php apply
 *
 * @package Familypedia
 */

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit( 1 );
}

$familypedia_apply = isset( $args[0] ) && 'apply' === $args[0];
$familypedia_changes = array();
foreach ( get_posts(
	array(
		'post_type'      => Family_Wiki\Person::POST_TYPE,
		'posts_per_page' => -1,
		'post_status'    => array( 'publish', 'private', 'draft', 'pending', 'future' ),
	)
) as $familypedia_post ) {
	if ( Family_Wiki\Wiki_Page::is_page( $familypedia_post ) ) {
		continue;
	}
	$familypedia_converted = Family_Wiki\Contact::convert_legacy( $familypedia_post->post_content );
	if ( $familypedia_converted === $familypedia_post->post_content ) {
		continue;
	}
	// Removing only the new wrapper must give back the exact original bytes.
	$familypedia_unwrapped = str_replace(
		array( '<!-- wp:family-wiki/contact -->' . "\n" . '<div class="wp-block-family-wiki-contact">', '</div>' . "\n" . '<!-- /wp:family-wiki/contact -->' ),
		'',
		$familypedia_converted
	);
	if ( $familypedia_unwrapped !== $familypedia_post->post_content ) {
		WP_CLI::error( 'Content preservation check failed for ' . $familypedia_post->ID );
	}
	$familypedia_changes[] = array(
		'id'     => $familypedia_post->ID,
		'title'  => $familypedia_post->post_title,
		'before' => $familypedia_post->post_content,
		'after'  => $familypedia_converted,
	);
	WP_CLI::log( ( $familypedia_apply ? 'Convert ' : 'Would convert ' ) . $familypedia_post->ID . ': ' . $familypedia_post->post_title );
}
if ( ! $familypedia_apply || ! $familypedia_changes ) {
	WP_CLI::success( count( $familypedia_changes ) . ' contact sections; ' . ( $familypedia_apply ? 'nothing to convert.' : 'no changes made.' ) );
	return;
}

$familypedia_backup = sys_get_temp_dir() . '/familypedia-contacts-' . get_current_blog_id() . '-' . gmdate( 'Ymd-His' ) . '-' . bin2hex( random_bytes( 4 ) ) . '.json';
$familypedia_umask = umask( 0077 );
// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- CLI-only private backup outside the web root.
$familypedia_saved = file_put_contents(
	$familypedia_backup,
	wp_json_encode(
		array(
			'site'    => home_url(),
			'changes' => $familypedia_changes,
		),
		JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
	),
	LOCK_EX
);
umask( $familypedia_umask );
if ( false === $familypedia_saved ) {
	WP_CLI::error( 'Could not back up contact sections; no posts changed.' );
}
WP_CLI::log( 'Backup: ' . $familypedia_backup );
foreach ( $familypedia_changes as $familypedia_change ) {
	$familypedia_current = get_post( $familypedia_change['id'] );
	if ( $familypedia_current->post_content !== $familypedia_change['before'] ) {
		WP_CLI::error( 'Content changed during conversion; stopped at ' . $familypedia_change['id'] );
	}
	wp_save_post_revision( $familypedia_change['id'] );
	$familypedia_result = wp_update_post(
		wp_slash(
			array(
				'ID'           => $familypedia_change['id'],
				'post_content' => $familypedia_change['after'],
			)
		),
		true
	);
	if ( is_wp_error( $familypedia_result ) || get_post( $familypedia_change['id'] )->post_content !== $familypedia_change['after'] ) {
		WP_CLI::error( 'Conversion failed for ' . $familypedia_change['id'] . '; use the backup to inspect or restore.' );
	}
}
WP_CLI::success( count( $familypedia_changes ) . ' contact sections converted and verified.' );
