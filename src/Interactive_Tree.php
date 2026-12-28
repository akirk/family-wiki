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
				'title'         => html_entity_decode( $person['title'], ENT_QUOTES, 'UTF-8' ),
				'picker_label'  => html_entity_decode( Editor::label_for( $id ), ENT_QUOTES, 'UTF-8' ),
				'sex'           => $person['sex'],
				'relationships' => $person['partners'],
				'story'         => wp_trim_words( wp_strip_all_tags( strip_shortcodes( get_post_field( 'post_content', $id ) ) ), 90 ),
				'url'           => $person['url'],
				'tree_url'      => home_url( '/' . App::URL_PATH . '/interactive-tree/' . Person::path( $id ) . '/' ),
				'years'         => $show_dates ? trim( $person['birth'] . ( $person['death'] ? '–' . $person['death'] : '' ) ) : '',
				'parents'       => $person['parents'],
				'children'      => $person['children'],
				'partners'      => array_values( array_filter( array_column( $person['partners'], 'id' ) ) ),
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
				'title'         => $person[0],
				'parents'       => $person[1],
				'children'      => $person[2],
				'partners'      => $person[3],
				'sex'           => '',
				'relationships' => array_map(
					static function ( $id ) {
						return array(
							'id'  => $id,
							'wed' => false,
						);
					},
					$person[3]
				),
				'years'         => '',
				'story'         => '',
				'url'           => '',
				'tree_url'      => '',
			);
			$fallback .= '<li>' . esc_html( $person[0] ) . '</li>';
		}
		return self::render_data( $data, 'you', 'children', $fallback . '</ul>', true );
	}

	/** Shared markup and assets for real and example trees. */
	private static function render_data( $data, $root, $mode, $fallback, $example = false ) {
		$scripts = array(
			'familypedia-kinship'          => array( 'lib/agentree/agentree.js', array() ),
			'familypedia-related-model'    => array( 'related-model.js', array( 'familypedia-kinship' ) ),
			'familypedia-related-view'     => array( 'related-view.js', array( 'familypedia-related-model' ) ),
			'familypedia-fan'              => array( 'lib/agentree/fan.js', array( 'familypedia-related-model' ) ),
			'familypedia-horizontal'       => array( 'lib/donncha/horizontal.js', array() ),
			'familypedia-interactive-tree' => array( 'interactive-tree.js', array( 'familypedia-related-view', 'familypedia-fan', 'familypedia-horizontal' ) ),
		);
		foreach ( $scripts as $handle => $script ) {
			wp_enqueue_script( $handle, Assets::url( $script[0] ), $script[1], Assets::version( $script[0] ), true );
			wp_app_enqueue_script( $handle, Assets::url( $script[0] ), $script[1], Assets::version( $script[0] ), true, App::URL_PATH );
		}
		$related_labels = array(
			'title'                                 => __( 'How are they related?', 'family-wiki' ),
			'me'                                    => __( 'Me', 'family-wiki' ),
			'use_me'                                => __( 'Use my person page', 'family-wiki' ),
			'first'                                 => __( 'First person', 'family-wiki' ),
			'second'                                => __( 'Second person', 'family-wiki' ),
			'choose_tree'                           => __( 'Choose in tree', 'family-wiki' ),
			'pick_tree'                             => __( 'Select the second person in the tree.', 'family-wiki' ),
			'cancel'                                => __( 'Cancel', 'family-wiki' ),
			'swap'                                  => __( 'Swap people', 'family-wiki' ),
			'choose'                                => __( 'Choose a person', 'family-wiki' ),
			'close'                                 => __( 'Close', 'family-wiki' ),
			'copy'                                  => __( 'Copy link', 'family-wiki' ),
			'copied'                                => __( 'Link copied', 'family-wiki' ),
			'link'                                  => __( 'Link to these two people:', 'family-wiki' ),
			'pick'                                  => __( 'Choose two people to see how they are connected.', 'family-wiki' ),
			'none'                                  => __( 'No connection in the recorded family tree.', 'family-wiki' ),
			'same'                                  => __( 'This is the same person.', 'family-wiki' ),
			// translators: %s: names of the recorded shared ancestors.
			'ancestor'                              => __( 'Shared ancestor: %s', 'family-wiki' ),
			// translators: 1: generations from the first person, 2: generations from the second.
			'generations'                           => __( 'Generations to the shared ancestor: %1$s / %2$s.', 'family-wiki' ),
			// translators: 1: name of the father, 2: name of the other person.
			'father_sentence'                       => __( '%1$s is a father of %2$s.', 'family-wiki' ),
			// translators: 1: name of the mother, 2: name of the other person.
			'mother_sentence'                       => __( '%1$s is a mother of %2$s.', 'family-wiki' ),
			// translators: 1: name of the parent, 2: name of the other person.
			'parent_sentence'                       => __( '%1$s is a parent of %2$s.', 'family-wiki' ),
			// translators: 1: name of the son, 2: name of the other person.
			'son_sentence'                          => __( '%1$s is a son of %2$s.', 'family-wiki' ),
			// translators: 1: name of the daughter, 2: name of the other person.
			'daughter_sentence'                     => __( '%1$s is a daughter of %2$s.', 'family-wiki' ),
			// translators: 1: name of the child, 2: name of the other person.
			'child_sentence'                        => __( '%1$s is a child of %2$s.', 'family-wiki' ),
			// translators: 1: name of the grandfather, 2: name of the other person.
			'grandfather_sentence'                  => __( '%1$s is a grandfather of %2$s.', 'family-wiki' ),
			// translators: 1: name of the grandmother, 2: name of the other person.
			'grandmother_sentence'                  => __( '%1$s is a grandmother of %2$s.', 'family-wiki' ),
			// translators: 1: name of the grandparent, 2: name of the other person.
			'grandparent_sentence'                  => __( '%1$s is a grandparent of %2$s.', 'family-wiki' ),
			// translators: 1: name of the grandson, 2: name of the other person.
			'grandson_sentence'                     => __( '%1$s is a grandson of %2$s.', 'family-wiki' ),
			// translators: 1: name of the granddaughter, 2: name of the other person.
			'granddaughter_sentence'                => __( '%1$s is a granddaughter of %2$s.', 'family-wiki' ),
			// translators: 1: name of the grandchild, 2: name of the other person.
			'grandchild_sentence'                   => __( '%1$s is a grandchild of %2$s.', 'family-wiki' ),
			// translators: 1: name of the great-grandfather, 2: name of the other person.
			'great_grandfather_sentence'            => __( '%1$s is a great-grandfather of %2$s.', 'family-wiki' ),
			// translators: 1: name of the great-grandmother, 2: name of the other person.
			'great_grandmother_sentence'            => __( '%1$s is a great-grandmother of %2$s.', 'family-wiki' ),
			// translators: 1: name of the great-grandparent, 2: name of the other person.
			'great_grandparent_sentence'            => __( '%1$s is a great-grandparent of %2$s.', 'family-wiki' ),
			// translators: 1: name of the great-grandson, 2: name of the other person.
			'great_grandson_sentence'               => __( '%1$s is a great-grandson of %2$s.', 'family-wiki' ),
			// translators: 1: name of the great-granddaughter, 2: name of the other person.
			'great_granddaughter_sentence'          => __( '%1$s is a great-granddaughter of %2$s.', 'family-wiki' ),
			// translators: 1: name of the great-grandchild, 2: name of the other person.
			'great_grandchild_sentence'             => __( '%1$s is a great-grandchild of %2$s.', 'family-wiki' ),
			// translators: 1: name of the great-great-grandfather, 2: name of the other person.
			'great_great_grandfather_sentence'      => __( '%1$s is a great-great-grandfather of %2$s.', 'family-wiki' ),
			// translators: 1: name of the great-great-grandmother, 2: name of the other person.
			'great_great_grandmother_sentence'      => __( '%1$s is a great-great-grandmother of %2$s.', 'family-wiki' ),
			// translators: 1: name of the great-great-grandparent, 2: name of the other person.
			'great_great_grandparent_sentence'      => __( '%1$s is a great-great-grandparent of %2$s.', 'family-wiki' ),
			// translators: 1: name of the great-great-grandson, 2: name of the other person.
			'great_great_grandson_sentence'         => __( '%1$s is a great-great-grandson of %2$s.', 'family-wiki' ),
			// translators: 1: name of the great-great-granddaughter, 2: name of the other person.
			'great_great_granddaughter_sentence'    => __( '%1$s is a great-great-granddaughter of %2$s.', 'family-wiki' ),
			// translators: 1: name of the great-great-grandchild, 2: name of the other person.
			'great_great_grandchild_sentence'       => __( '%1$s is a great-great-grandchild of %2$s.', 'family-wiki' ),
			// translators: 1 and 2: names, 3: number of greats in the relationship (three or more).
			'numbered_great_grandfather_sentence'   => __( '%1$s is a %3$s-times-great-grandfather of %2$s.', 'family-wiki' ),
			// translators: 1 and 2: names, 3: number of greats in the relationship (three or more).
			'numbered_great_grandmother_sentence'   => __( '%1$s is a %3$s-times-great-grandmother of %2$s.', 'family-wiki' ),
			// translators: 1 and 2: names, 3: number of greats in the relationship (three or more).
			'numbered_great_grandparent_sentence'   => __( '%1$s is a %3$s-times-great-grandparent of %2$s.', 'family-wiki' ),
			// translators: 1 and 2: names, 3: number of greats in the relationship (three or more).
			'numbered_great_grandson_sentence'      => __( '%1$s is a %3$s-times-great-grandson of %2$s.', 'family-wiki' ),
			// translators: 1 and 2: names, 3: number of greats in the relationship (three or more).
			'numbered_great_granddaughter_sentence' => __( '%1$s is a %3$s-times-great-granddaughter of %2$s.', 'family-wiki' ),
			// translators: 1 and 2: names, 3: number of greats in the relationship (three or more).
			'numbered_great_grandchild_sentence'    => __( '%1$s is a %3$s-times-great-grandchild of %2$s.', 'family-wiki' ),
			// translators: 1: uncle name, 2: niece or nephew name.
			'uncle_sentence'                        => __( '%1$s is an uncle of %2$s.', 'family-wiki' ),
			// translators: 1: aunt name, 2: niece or nephew name.
			'aunt_sentence'                         => __( '%1$s is an aunt of %2$s.', 'family-wiki' ),
			// translators: 1: aunt or uncle name (sex not recorded), 2: niece or nephew name.
			'avuncular_sentence'                    => __( '%1$s is an aunt or uncle of %2$s.', 'family-wiki' ),
			// translators: 1 and 2: names of the two siblings.
			'sibling_sentence'                      => __( '%1$s and %2$s are siblings.', 'family-wiki' ),
			// translators: 1 and 2: names, 3: cousin phrase such as "first cousins", 4: generations removed.
			'cousin_sentence'                       => __( '%1$s and %2$s are %3$s.', 'family-wiki' ),
			// translators: 1 and 2: names, 3: cousin phrase such as "first cousins", 4: generations removed.
			'cousin_once_sentence'                  => __( '%1$s and %2$s are %3$s once removed.', 'family-wiki' ),
			// translators: 1 and 2: names, 3: cousin phrase such as "first cousins", 4: generations removed.
			'cousin_twice_sentence'                 => __( '%1$s and %2$s are %3$s twice removed.', 'family-wiki' ),
			// translators: 1 and 2: names, 3: cousin phrase such as "first cousins", 4: generations removed.
			'cousin_removed_sentence'               => __( '%1$s and %2$s are %3$s, %4$s generations removed.', 'family-wiki' ),
			'cousin_degree_1'                       => __( 'first cousins', 'family-wiki' ),
			'cousin_degree_2'                       => __( 'second cousins', 'family-wiki' ),
			'cousin_degree_3'                       => __( 'third cousins', 'family-wiki' ),
			'cousin_degree_4'                       => __( 'fourth cousins', 'family-wiki' ),
			'cousin_degree_5'                       => __( 'fifth cousins', 'family-wiki' ),
			'cousin_degree_6'                       => __( 'sixth cousins', 'family-wiki' ),
			'cousin_degree_7'                       => __( 'seventh cousins', 'family-wiki' ),
			'cousin_degree_8'                       => __( 'eighth cousins', 'family-wiki' ),
			'cousin_degree_9'                       => __( 'ninth cousins', 'family-wiki' ),
			'cousin_degree_10'                      => __( 'tenth cousins', 'family-wiki' ),
			// translators: %s: cousin degree beyond tenth cousins.
			'cousin_degree'                         => __( 'cousins of degree %s', 'family-wiki' ),
			'married'                               => __( 'Married', 'family-wiki' ),
			'partner'                               => __( 'Partners / co-parents', 'family-wiki' ),
			'connected'                             => __( 'Connected through partners or marriages', 'family-wiki' ),
		);
		$me = ! $example && is_user_logged_in() && current_user_can( 'edit_others_pages' ) ? My_Person::get() : 0;
		$me = $me && isset( $data[ $me ] ) ? $me : 0;
		ob_start();
		?>
		<div class="familypedia-explorer" data-tree-explorer data-tree-view-default="<?php echo esc_attr( Settings::get_tree_view() ); ?>" data-me="<?php echo esc_attr( $me ); ?>" data-example="<?php echo $example ? 'true' : 'false'; ?>" data-root="<?php echo esc_attr( $root ); ?>" data-mode="<?php echo esc_attr( $mode ); ?>">
			<script type="application/json" data-related-labels><?php echo wp_json_encode( $related_labels, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ); ?></script>
			<script type="application/json" data-tree-data><?php echo wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ); ?></script>

			<div class="familypedia-explorer__tools" hidden>
				<label><?php esc_html_e( 'View', 'family-wiki' ); ?> <select data-tree-view><option value="cards"><?php esc_html_e( 'Cards', 'family-wiki' ); ?></option><option value="horizontal"><?php esc_html_e( 'Horizontal ancestors', 'family-wiki' ); ?></option><option value="fan"><?php esc_html_e( 'Fan chart', 'family-wiki' ); ?></option></select></label>
				<label><?php esc_html_e( 'Find a person', 'family-wiki' ); ?> <select data-tree-search><option value=""><?php esc_html_e( 'Choose a person', 'family-wiki' ); ?></option></select></label>
				<div class="familypedia-explorer__zoom" role="group" aria-label="<?php esc_attr_e( 'Zoom', 'family-wiki' ); ?>">
				<span><?php esc_html_e( 'Zoom:', 'family-wiki' ); ?></span>
				<button type="button" class="familypedia-button" data-tree-zoom="-1" aria-label="<?php esc_attr_e( 'Zoom out', 'family-wiki' ); ?>">−</button>
				<button type="button" class="familypedia-button" data-tree-zoom="1" aria-label="<?php esc_attr_e( 'Zoom in', 'family-wiki' ); ?>">+</button>
				</div>
				<button type="button" class="familypedia-button" data-tree-related><?php esc_html_e( 'How are they related?', 'family-wiki' ); ?></button>
				<button type="button" class="familypedia-button" data-tree-reset aria-label="<?php esc_attr_e( 'Reset view', 'family-wiki' ); ?>" title="<?php esc_attr_e( 'Reset view', 'family-wiki' ); ?>"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M4 10a8 8 0 1 1 1 8M4 4v6h6" /></svg><span><?php esc_html_e( 'Reset view', 'family-wiki' ); ?></span></button>
			</div>
			<div class="familypedia-explorer__body" hidden>
				<div class="familypedia-explorer__display-controls" hidden>
					<button type="button" class="familypedia-button" data-tree-toggle-tools aria-expanded="true" aria-label="<?php esc_attr_e( 'Hide controls', 'family-wiki' ); ?>" title="<?php esc_attr_e( 'Hide controls', 'family-wiki' ); ?>" data-show="<?php esc_attr_e( 'Show controls', 'family-wiki' ); ?>" data-hide="<?php esc_attr_e( 'Hide controls', 'family-wiki' ); ?>"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="m6 15 6-6 6 6" /></svg></button>
					<button type="button" class="familypedia-button" data-tree-fullscreen aria-pressed="false" aria-label="<?php esc_attr_e( 'Fullscreen', 'family-wiki' ); ?>" title="<?php esc_attr_e( 'Fullscreen', 'family-wiki' ); ?>" data-enter="<?php esc_attr_e( 'Fullscreen', 'family-wiki' ); ?>" data-exit="<?php esc_attr_e( 'Exit fullscreen', 'family-wiki' ); ?>"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path data-tree-fullscreen-icon d="M8 3H3v5m13-5h5v5M3 16v5h5m13-5v5h-5" /></svg></button>
				</div>
				<div class="familypedia-explorer__viewport" tabindex="0" aria-label="<?php esc_attr_e( 'Family tree. Scroll to explore; select a card for details.', 'family-wiki' ); ?>"><div class="familypedia-explorer__canvas"></div></div>
				<aside class="familypedia-explorer__details" aria-label="<?php esc_attr_e( 'Person details', 'family-wiki' ); ?>" hidden></aside>
			</div>
			<template data-tree-labels data-connection="<?php esc_attr_e( 'Connected through', 'family-wiki' ); ?>" data-no-connection="<?php esc_attr_e( 'No connection to the ancestors shown on this map.', 'family-wiki' ); ?>" data-unknown="<?php esc_attr_e( 'Parent not yet found', 'family-wiki' ); ?>" data-parents="<?php esc_attr_e( 'Parents', 'family-wiki' ); ?>" data-children="<?php esc_attr_e( 'Children', 'family-wiki' ); ?>" data-partners="<?php esc_attr_e( 'Partners', 'family-wiki' ); ?>" data-center="<?php esc_attr_e( 'Center tree here', 'family-wiki' ); ?>" data-open="<?php esc_attr_e( 'Read story and full profile', 'family-wiki' ); ?>" data-close="<?php esc_attr_e( 'Close details', 'family-wiki' ); ?>" data-story="<?php esc_attr_e( 'Story', 'family-wiki' ); ?>" data-family="<?php esc_attr_e( 'Family', 'family-wiki' ); ?>"></template>
			<div data-tree-fallback>
			<?php
			echo $fallback; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by renderer.
			?>
			</div>
		</div>
		<?php
		return ob_get_clean();
	}
}
