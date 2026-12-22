<?php
/**
 * Shared views matched by the overview's person search.
 *
 * @package Familypedia
 */
namespace Family_Wiki;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<?php if ( ! $familypedia_sharing_rows ) : ?>
	<p role="status"><?php echo esc_html( '' === $familypedia_query ? __( 'No shared views yet. Create one to give relatives a read-only view of your family.', 'family-wiki' ) : __( 'No shared views contain a matching person.', 'family-wiki' ) ); ?></p>
<?php else : ?>
	<div class="familypedia-sharing-table-wrap">
		<table class="familypedia-sharing-table" role="table">
			<caption class="screen-reader-text"><?php echo esc_html( __( 'Shared family views', 'family-wiki' ) ); ?></caption>
			<thead><tr>
				<th scope="col"><?php echo esc_html( __( 'Name', 'family-wiki' ) ); ?></th>
				<th scope="col"><?php echo esc_html( __( 'People', 'family-wiki' ) ); ?></th>
				<?php if ( '' !== $familypedia_query ) : ?>
					<th scope="col"><?php echo esc_html( __( 'Matching people', 'family-wiki' ) ); ?></th>
				<?php endif; ?>
				<th scope="col"><?php echo esc_html( __( 'Share link', 'family-wiki' ) ); ?></th>
				<th scope="col"><?php echo esc_html( __( 'Password', 'family-wiki' ) ); ?></th>
			</tr></thead>
			<tbody>
				<?php foreach ( $familypedia_sharing_rows as $familypedia_row ) : ?>
					<tr data-sharing-key="<?php echo esc_attr( $familypedia_row['key'] ); ?>">
						<th scope="row"><a href="<?php echo esc_url( Shared_View::editor_url( $familypedia_row['key'] ) ); ?>"><?php echo esc_html( $familypedia_row['label'] ); ?></a></th>
						<td class="familypedia-sharing-table-people"><span class="familypedia-sharing-mobile-label" aria-hidden="true"><?php echo esc_html( __( 'People:', 'family-wiki' ) ); ?> </span><?php echo esc_html( count( $familypedia_row['people'] ) ); ?></td>
						<?php if ( '' !== $familypedia_query ) : ?>
							<td class="familypedia-sharing-table-matches"><?php echo esc_html( implode( ', ', $familypedia_row['matches'] ) ); ?></td>
						<?php endif; ?>
						<td><a href="<?php echo esc_url( home_url( '/' . App::URL_PATH . '/shared/' . $familypedia_row['key'] . '/' ) ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( __( 'Open shared view', 'family-wiki' ) ); ?></a></td>
						<td><button class="familypedia-sharing-copy" type="button" data-sharing-copy="<?php echo esc_attr( $familypedia_row['key'] ); ?>" data-sharing-password="<?php echo esc_attr( $familypedia_share_passwords[ $familypedia_row['key'] ] ?? '' ); ?>"><?php echo esc_html( __( 'Copy password', 'family-wiki' ) ); ?></button></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</div>
	<p data-sharing-copy-status role="status" aria-live="polite"></p>
<?php endif; ?>
