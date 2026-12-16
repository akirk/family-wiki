<?php
/**
 * Interactive family exploration using the shared relationship index.
 *
 * @package Familypedia
 */
namespace Family_Wiki;

class Interactive_Tree {
	public static function render( $root, $show_dates = true, $mode = 'children' ) {
		$people = Tree::get_people();
		if ( ! isset( $people[ $root ] ) ) {
			return '';
		}
		$mode = 'parents' === $mode || empty( $people[ $root ]['children'] ) ? 'parents' : 'children';
		$data = array();
		foreach ( $people as $id => $person ) {
			$data[ $id ] = array(
				'title'    => $person['title'],
				'story'    => wp_trim_words( wp_strip_all_tags( strip_shortcodes( get_post_field( 'post_content', $id ) ) ), 90 ),
				'url'      => $person['url'],
				'tree_url' => home_url( '/' . App::URL_PATH . '/interactive-tree/' . Person::path( $id ) . '/' ),
				'years'    => $show_dates ? trim( $person['birth'] . ( $person['death'] ? '–' . $person['death'] : '' ) ) : '',
				'parents'  => $person['parents'],
				'children' => $person['children'],
				'partners' => array_values( array_filter( array_column( $person['partners'], 'id' ) ) ),
			);
		}
		Tree::reset_expanded();
		return self::render_data( $data, $root, $mode, Tree::render_list( $root ) );
	}

	/** Render generic relationships with the same explorer as saved people. */
	public static function render_example() {
		$family = array(
			'father'        => array( __( 'Father', 'family-wiki' ), array(), array( 'you' ), array( 'mother' ) ),
			'mother'        => array( __( 'Mother', 'family-wiki' ), array(), array( 'you' ), array( 'father' ) ),
			'you'           => array( __( 'You', 'family-wiki' ), array( 'father', 'mother' ), array( 'daughter', 'son' ), array() ),
			'daughter'      => array( __( 'Daughter', 'family-wiki' ), array( 'you' ), array( 'granddaughter' ), array() ),
			'son'           => array( __( 'Son', 'family-wiki' ), array( 'you' ), array( 'grandson' ), array() ),
			'granddaughter' => array( __( 'Granddaughter', 'family-wiki' ), array( 'daughter' ), array(), array() ),
			'grandson'      => array( __( 'Grandson', 'family-wiki' ), array( 'son' ), array(), array() ),
		);
		$data = array();
		$fallback = '<ul>';
		foreach ( $family as $id => $person ) {
			$data[ $id ] = array(
				'title'     => $person[0],
				'parents'   => $person[1],
				'children'  => $person[2],
				'partners'  => $person[3],
				'years'     => '',
				'story'     => '',
				'url'       => '',
				'tree_url'  => '',
			);
			$fallback .= '<li>' . esc_html( $person[0] ) . '</li>';
		}
		return self::render_data( $data, 'you', 'children', $fallback . '</ul>', true );
	}

	/** Shared markup and assets for real and example trees. */
	private static function render_data( $data, $root, $mode, $fallback, $example = false ) {
		wp_enqueue_script( 'familypedia-interactive-tree', Assets::url( 'interactive-tree.js' ), array(), Assets::version( 'interactive-tree.js' ), true );
		wp_app_enqueue_script( 'familypedia-interactive-tree', Assets::url( 'interactive-tree.js' ), array(), Assets::version( 'interactive-tree.js' ), true, App::URL_PATH );
		ob_start();
		?>
		<div class="familypedia-explorer" data-tree-explorer data-example="<?php echo $example ? 'true' : 'false'; ?>" data-root="<?php echo esc_attr( $root ); ?>" data-mode="<?php echo esc_attr( $mode ); ?>">
			<script type="application/json" data-tree-data><?php echo wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ); ?></script>
			<div class="familypedia-explorer__tools" hidden>
				<label><?php esc_html_e( 'Find a person', 'family-wiki' ); ?> <select data-tree-search><option value=""><?php esc_html_e( 'Choose a person', 'family-wiki' ); ?></option></select></label>
				<button type="button" data-tree-zoom="-1" aria-label="<?php esc_attr_e( 'Zoom out', 'family-wiki' ); ?>">−</button>
				<button type="button" data-tree-zoom="1" aria-label="<?php esc_attr_e( 'Zoom in', 'family-wiki' ); ?>">+</button>
				<button type="button" data-tree-reset><?php esc_html_e( 'Reset view', 'family-wiki' ); ?></button>
			</div>
			<div class="familypedia-explorer__body" hidden>
				<div class="familypedia-explorer__viewport" tabindex="0" aria-label="<?php esc_attr_e( 'Family tree. Scroll to explore; select a card for details.', 'family-wiki' ); ?>"><div class="familypedia-explorer__canvas"></div></div>
				<aside class="familypedia-explorer__details" aria-label="<?php esc_attr_e( 'Person details', 'family-wiki' ); ?>" hidden></aside>
			</div>
			<template data-tree-labels data-parents="<?php esc_attr_e( 'Parents', 'family-wiki' ); ?>" data-children="<?php esc_attr_e( 'Children', 'family-wiki' ); ?>" data-partners="<?php esc_attr_e( 'Partners', 'family-wiki' ); ?>" data-center="<?php esc_attr_e( 'Center tree here', 'family-wiki' ); ?>" data-open="<?php esc_attr_e( 'Read story and full profile', 'family-wiki' ); ?>" data-close="<?php esc_attr_e( 'Close details', 'family-wiki' ); ?>" data-story="<?php esc_attr_e( 'Story', 'family-wiki' ); ?>" data-family="<?php esc_attr_e( 'Family', 'family-wiki' ); ?>"></template>
			<div data-tree-fallback><?php
			echo $fallback; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by renderer.
			?></div>
		</div>
		<?php
		return ob_get_clean();
	}
}
