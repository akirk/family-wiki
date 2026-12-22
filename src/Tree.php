<?php
/**
 * The descendant outline: a block for a person's text, and the /tree route.
 *
 * @package Familypedia
 */

namespace Family_Wiki;

class Tree {
	const BLOCK_NAME = 'family-wiki/tree';
	const CACHE_GROUP = 'family-wiki';

	/**
	 * People already expanded in this request, so that a later tree on the same
	 * page links back instead of repeating a subtree.
	 *
	 * @var array
	 */
	private static $expanded = array();

	/**
	 * The index for this request, so it is built once. Held on the class rather
	 * than inside get_people() so that flush_cache() can drop it: an import
	 * changes the family and then asks about it in the same request.
	 *
	 * @var array|null
	 */
	private static $people;

	public function __construct() {
		add_action( 'init', array( $this, 'register_block' ) );
		add_action( 'rest_api_init', array( $this, 'register_rest_routes' ) );
	}

	public function register_block() {
		wp_register_script(
			'familypedia-tree-block',
			Assets::url( 'tree-block.js' ),
			array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-server-side-render', 'wp-api-fetch', 'wp-i18n' ),
			Assets::version( 'tree-block.js' ),
			true
		);

		if ( function_exists( 'wp_set_script_translations' ) ) {
			wp_set_script_translations( 'familypedia-tree-block', 'family-wiki' );
		}

		wp_register_style(
			'familypedia-tree-block',
			Assets::url( 'tree.css' ),
			array(),
			Assets::version( 'tree.css' )
		);

		register_block_type(
			self::BLOCK_NAME,
			array(
				'api_version'     => 3,
				'title'           => __( 'Family Tree', 'family-wiki' ),
				'description'     => __( 'A descendant outline, family cards or an interactive family tree.', 'family-wiki' ),
				'category'        => 'widgets',
				'icon'            => 'networking',
				'editor_script'   => 'familypedia-tree-block',
				'style'           => 'familypedia-tree-block',
				'attributes'      => array(
					'automatic'   => array(
						'type'    => 'boolean',
						'default' => false,
					),
					'view'        => array(
						'type'    => 'string',
						'default' => 'outline',
					),
					'root'        => array(
						'type'    => 'number',
						'default' => 0,
					),
					'maxDepth'    => array(
						'type'    => 'number',
						'default' => 0,
					),
					'expandFully' => array(
						'type'    => 'boolean',
						'default' => false,
					),
					'showDates'   => array(
						'type'    => 'boolean',
						'default' => false,
					),
				),
				'render_callback' => array( $this, 'render' ),
			)
		);
	}

	public function register_rest_routes() {
		register_rest_route(
			'familypedia/v1',
			'/people',
			array(
				'methods'             => 'GET',
				'permission_callback' => function () {
					return current_user_can( 'edit_others_pages' );
				},
				'callback'            => array( $this, 'rest_people' ),
			)
		);
	}

	/**
	 * People that can root a tree, most descendants first so likely branch
	 * starting points surface at the top of the picker.
	 */
	public function rest_people() {
		$people = self::get_people();
		$out    = array();

		foreach ( $people as $id => $person ) {
			if ( ! self::has_family_data( $person ) ) {
				continue;
			}

			$out[] = array(
				'id'          => $id,
				'title'       => $person['title'],
				'years'       => self::year_range( $person ),
				'descendants' => self::count_descendants( $id ) - 1,
				'rootish'     => empty( $person['parents'] ) && ! $person['father_name'] && ! $person['mother_name'],
			);
		}

		usort(
			$out,
			function ( $a, $b ) {
				if ( $a['descendants'] === $b['descendants'] ) {
					return strcasecmp( $a['title'], $b['title'] );
				}

				return $b['descendants'] - $a['descendants'];
			}
		);

		return $out;
	}

	public function render( $attributes ) {
		$attributes = wp_parse_args(
			is_array( $attributes ) ? $attributes : array(),
			array(
				'automatic'   => false,
				'view'        => 'outline',
				'root'        => 0,
				'maxDepth'    => 0,
				'expandFully' => false,
				'showDates'   => false,
			)
		);

		$root   = (int) $attributes['root'];
		$people = self::get_people();

		if ( $attributes['automatic'] && ! $root && Front_Page::has_tree() ) {
			return '';
		}

		if ( $attributes['automatic'] && ! isset( $people[ $root ] ) ) {
			$root = self::default_root();
			if ( ! $root ) {
				return Front_Page::render_people();
			}
		}

		if ( ! $root || ! isset( $people[ $root ] ) ) {
			if ( ! current_user_can( 'edit_pages' ) ) {
				return '';
			}

			return '<div ' . get_block_wrapper_attributes( array( 'class' => 'familypedia-tree' ) ) . '><p class="familypedia-tree__notice">'
				. esc_html__( 'Family Tree: pick the person to start this branch from.', 'family-wiki' )
				. '</p></div>';
		}

		if ( 'interactive' === $attributes['view'] ) {
			return Interactive_Tree::render( $root, (bool) $attributes['showDates'] );
		}

		if ( 'cards' === $attributes['view'] ) {
			return '<div ' . get_block_wrapper_attributes( array( 'class' => 'familypedia-tree' ) ) . '>'
				. Family_Graph::render( $root, false, (bool) $attributes['showDates'] ) . '</div>';
		}

		return '<div ' . get_block_wrapper_attributes( array( 'class' => 'familypedia-tree' ) ) . '>' . self::render_list(
			$root,
			array(
				'max_depth'    => max( 0, (int) $attributes['maxDepth'] ),
				'expand_fully' => (bool) $attributes['expandFully'],
				'show_dates'   => (bool) $attributes['showDates'],
			)
		) . '</div>';
	}

	/**
	 * The outline for one person, for the block and for the /tree route.
	 */
	public static function render_list( $root, $options = array() ) {
		$options = wp_parse_args(
			$options,
			array(
				'max_depth'    => 0,
				'expand_fully' => false,
				'show_dates'   => true,
			)
		);

		$people = self::get_people();
		if ( ! isset( $people[ $root ] ) ) {
			return '';
		}

		return '<ul class="familypedia-tree__list">' . self::render_person( $root, 1, $options ) . '</ul>';
	}

	/**
	 * An ancestor outline, with one checkbox per person for selection forms.
	 *
	 * @param string $name     Submitted field name, without array brackets.
	 * @param array  $selected Selected person IDs.
	 * @param array  $labels   Person IDs mapped to Editor::label_for() labels.
	 * @param int    $origin   Person to show at the start of the outline.
	 * @return string Escaped checkbox outline.
	 */
	public static function render_checkboxes( $name, $selected, $labels, $origin = 0 ) {
		$people = self::get_people();
		$seen   = array();
		$options = array(
			'direction'      => 'parents',
			'person_control' => static function ( $id ) use ( $name, $selected, $labels, &$seen ) {
				$text = $labels[ $id ] ?? Editor::label_for( $id );
				$label = esc_html( $text );
				$row = '<span class="familypedia-sharing-row" data-sharing-row data-person-id="' . esc_attr( $id ) . '" data-person-label="' . esc_attr( $text ) . '">';
				if ( isset( $seen[ $id ] ) ) {
					return $row . $label . ' <em class="familypedia-tree__seen">' . esc_html__( '(see above)', 'family-wiki' ) . '</em></span>';
				}
				$seen[ $id ] = true;
				return $row . '<label><input type="checkbox" name="' . esc_attr( $name ) . '[]" value="' . esc_attr( $id ) . '"'
					. ( in_array( (int) $id, $selected, true ) ? ' checked' : '' ) . ' /> ' . $label . '</label></span>';
			},
		);
		// Start from the youngest generation and indent parents beneath their
		// children, then cover disconnected people and cycles.
		$roots = array_keys(
			array_filter(
				$people,
				static function ( $person ) {
					return empty( $person['children'] );
				}
			)
		);
		self::reset_expanded();
		$out = '';
		foreach ( array_merge( isset( $people[ $origin ] ) ? array( $origin ) : array(), $roots, array_keys( $people ) ) as $id ) {
			if ( ! isset( $seen[ $id ] ) ) {
				$out .= self::render_list( $id, $options );
			}
		}
		self::reset_expanded();
		return '<div class="familypedia-tree familypedia-tree--checkboxes">' . $out . '</div>';
	}

	/**
	 * Forget which people were already drawn, so a second tree in the same
	 * request starts fresh.
	 */
	public static function reset_expanded() {
		self::$expanded = array();
	}

	private static function render_person( $id, $depth, $options ) {
		$people = self::get_people();
		if ( ! isset( $people[ $id ] ) ) {
			return '';
		}

		$person = $people[ $id ];

		if ( ! $options['expand_fully'] && isset( self::$expanded[ $id ] ) ) {
			if ( isset( $options['person_control'] ) ) {
				return '<li class="familypedia-tree__repeat">' . self::person_link( $id, $options ) . '</li>';
			}
			return '<li class="familypedia-tree__repeat">' . self::person_link( $id, $options )
				. ' <em class="familypedia-tree__seen">' . esc_html__( '(see above)', 'family-wiki' ) . '</em></li>';
		}

		self::$expanded[ $id ] = true;

		if ( isset( $options['direction'] ) && 'parents' === $options['direction'] ) {
			$line = self::person_link( $id, $options );
			if ( ! $person['parents'] ) {
				return '<li>' . $line . '</li>';
			}
			$out = '<li>' . $line . '<ul>';
			foreach ( $person['parents'] as $parent_id ) {
				$out .= self::render_person( $parent_id, $depth + 1, $options );
			}
			return $out . '</ul></li>';
		}

		$partner_ids = array();
		foreach ( $person['partners'] as $partner ) {
			if ( $partner['id'] ) {
				$partner_ids[ $partner['id'] ]    = true;
				self::$expanded[ $partner['id'] ] = true;
			}
		}

		$line = self::person_link( $id, $options ) . self::partner_suffix( $id, $options );

		$children = self::household_children( $id, array_keys( $partner_ids ) );

		if ( empty( $children ) ) {
			return '<li>' . $line . '</li>';
		}

		if ( $options['max_depth'] && $depth >= $options['max_depth'] ) {
			$remaining = self::count_descendants( $id ) - 1;

			return '<li>' . $line . ' <a class="familypedia-tree__more" href="' . esc_url( $person['url'] ) . '">'
				. esc_html(
					sprintf(
						// translators: %d is a number of descendants.
						_n( '… %d more', '… %d more', $remaining, 'family-wiki' ),
						$remaining
					)
				)
				. '</a></li>';
		}

		$out = '<li>' . $line . '<ul>';
		foreach ( $children as $child_id ) {
			$out .= self::render_person( $child_id, $depth + 1, $options );
		}
		$out .= '</ul></li>';

		return $out;
	}

	/**
	 * Children of a person and of their partners, deduplicated and oldest first.
	 */
	private static function household_children( $id, $partner_ids ) {
		$people   = self::get_people();
		$children = $people[ $id ]['children'];

		foreach ( $partner_ids as $partner_id ) {
			if ( isset( $people[ $partner_id ] ) ) {
				$children = array_merge( $children, $people[ $partner_id ]['children'] );
			}
		}

		$children = array_values(
			array_unique(
				array_filter(
					$children,
					function ( $child_id ) use ( $people ) {
						return isset( $people[ $child_id ] );
					}
				)
			)
		);

		usort(
			$children,
			function ( $a, $b ) use ( $people ) {
				$birth_a = $people[ $a ]['birth'] ? $people[ $a ]['birth'] : '9999';
				$birth_b = $people[ $b ]['birth'] ? $people[ $b ]['birth'] : '9999';
				if ( $birth_a === $birth_b ) {
					return strcasecmp( $people[ $a ]['title'], $people[ $b ]['title'] );
				}

				return strcmp( $birth_a, $birth_b );
			}
		);

		return $children;
	}

	private static function partner_suffix( $id, $options ) {
		$people  = self::get_people();
		$current = array();
		$past    = array();

		foreach ( $people[ $id ]['partners'] as $partner ) {
			$label = $partner['id'] && isset( $people[ $partner['id'] ] )
				? self::person_link( $partner['id'], $options )
				: esc_html( $partner['name'] );

			if ( ! $label ) {
				continue;
			}

			if ( $partner['ended'] ) {
				$past[] = $label;
			} else {
				$current[] = ( $partner['wed'] ? '⚭ ' : '&amp; ' ) . $label;
			}
		}

		$suffix = $current ? ' ' . implode( ' ', $current ) : '';

		if ( $past ) {
			$suffix .= ' (⚮ ' . implode( ', ', $past ) . ')';
		}

		return $suffix;
	}

	private static function person_link( $id, $options ) {
		if ( isset( $options['person_control'] ) && is_callable( $options['person_control'] ) ) {
			return call_user_func( $options['person_control'], $id );
		}

		$people = self::get_people();
		$person = $people[ $id ];
		$stub   = (bool) Person::field( 'is_stub', $id );
		$remote = $stub ? Cross_Wiki::get_remote_page( Person::path( $id ) ) : false;
		$url    = $remote ? $remote['url'] : $person['url'];
		$class  = $stub && ! $remote ? ' class="familypedia-link--stub" title="' . esc_attr__( 'Stub: this person’s page still needs stories or details.', 'family-wiki' ) . '"' : '';
		if ( ! $stub ) {
			$class = ' class="familypedia-link--complete"';
		}
		$label = '<a' . $class . ' href="' . esc_url( $url ) . '">' . esc_html( $person['title'] ) . '</a>';

		if ( $options['show_dates'] ) {
			$years = self::year_range( $person );
			if ( $years ) {
				$label .= ' <span class="familypedia-tree__years">(' . esc_html( $years ) . ')</span>';
			}
		}

		return $label;
	}

	private static function year_range( $person ) {
		if ( $person['birth'] && $person['death'] ) {
			return $person['birth'] . '–' . $person['death'];
		}
		if ( $person['birth'] ) {
			return '*' . $person['birth'];
		}
		if ( $person['death'] ) {
			return '†' . $person['death'];
		}

		return '';
	}

	private static function count_descendants( $id, &$seen = array() ) {
		$people = self::get_people();
		if ( isset( $seen[ $id ] ) || ! isset( $people[ $id ] ) ) {
			return 0;
		}

		$seen[ $id ] = true;
		$count       = 1;

		foreach ( $people[ $id ]['children'] as $child_id ) {
			$count += self::count_descendants( $child_id, $seen );
		}

		return $count;
	}

	/** Choose the descendant outline containing the most linked relatives. */
	public static function default_root() {
		$people = self::get_people();
		$best = 0;
		$largest = 0;
		foreach ( $people as $id => $person ) {
			$seen = array();
			$pending = array( $id );
			while ( $pending ) {
				$current = array_pop( $pending );
				if ( isset( $seen[ $current ] ) || ! isset( $people[ $current ] ) ) {
					continue;
				}
				$seen[ $current ] = true;
				foreach ( $people[ $current ]['partners'] as $partner ) {
					if ( isset( $people[ $partner['id'] ] ) ) {
						$seen[ $partner['id'] ] = true;
					}
				}
				$pending = array_merge( $pending, self::household_children( $current, array_column( $people[ $current ]['partners'], 'id' ) ) );
			}
			$count = count( $seen );
			if ( $count > 1 && ( $count > $largest || ( $count === $largest && strcasecmp( $person['title'], $people[ $best ]['title'] ) < 0 ) ) ) {
				$best = $id;
				$largest = $count;
			}
		}
		return $best;
	}

	private static function has_family_data( $person ) {
		return $person['parents'] || $person['children'] || $person['partners']
			|| $person['father_name'] || $person['mother_name']
			|| $person['birth'] || $person['death'] || $person['sex'];
	}

	/**
	 * Index of every person on this site, with relationships made symmetric.
	 */
	public static function get_people() {
		return apply_filters( 'familypedia_tree_people', self::unfiltered_people() );
	}

	private static function unfiltered_people() {
		if ( isset( self::$people ) ) {
			return self::$people;
		}

		$cache_key = self::get_cache_key();
		$cached    = wp_cache_get( $cache_key, self::CACHE_GROUP );
		if ( false === $cached ) {
			$cached = get_transient( $cache_key );
			if ( false !== $cached ) {
				wp_cache_set( $cache_key, $cached, self::CACHE_GROUP, HOUR_IN_SECONDS );
			}
		}

		if ( is_array( $cached ) ) {
			self::$people = $cached;
			return self::$people;
		}

		self::$people = self::build_people();

		wp_cache_set( $cache_key, self::$people, self::CACHE_GROUP, HOUR_IN_SECONDS );
		set_transient( $cache_key, self::$people, HOUR_IN_SECONDS );

		return self::$people;
	}

	public static function flush_cache() {
		self::$people = null;

		$cache_key = self::get_cache_key();
		wp_cache_delete( $cache_key, self::CACHE_GROUP );
		delete_transient( $cache_key );
	}

	private static function get_cache_key() {
		return 'familypedia_people_index_' . get_current_blog_id();
	}

	private static function build_people() {
		$posts = Person::get_all( array( 'post_parent' => 0 ) );

		$people = array();
		$raw    = array();

		foreach ( $posts as $post ) {
			// A standalone wiki page has no facts to draw into the tree, and
			// nothing else here checks for that the way Highlights does with
			// its birth/death meta_query.
			if ( Wiki_Page::is_page( $post ) ) {
				continue;
			}

			$id = $post->ID;

			$people[ $id ] = array(
				'title'       => get_the_title( $id ),
				'url'         => Person::url( $post ),
				'sex'         => (string) Person::field( 'sex', $id ),
				'birth'       => self::year( Person::field( 'birth_date', $id ) ),
				'death'       => self::year( Person::field( 'death_date', $id ) ),
				'father_name' => (string) Person::field( 'father_name', $id ),
				'mother_name' => (string) Person::field( 'mother_name', $id ),
				'parents'     => array(),
				'children'    => array(),
				'partners'    => array(),
			);

			$raw[ $id ] = array(
				'father'    => Person::to_id( Person::field( 'father', $id ) ),
				'mother'    => Person::to_id( Person::field( 'mother', $id ) ),
				'children'  => Person::to_ids( Person::field( 'children', $id ) ),
				'marriages' => Person::field( 'marriages', $id ),
				// The legacy spouse field allows multiple selections.
				'spouse'    => Person::to_ids( Person::field( 'spouse', $id ) ),
				'spouse_nm' => (string) Person::field( 'spouse_name', $id ),
			);
		}

		// Parent/child links are recorded from either end; make them symmetric.
		foreach ( $raw as $id => $fields ) {
			foreach ( array( $fields['father'], $fields['mother'] ) as $parent_id ) {
				if ( $parent_id && isset( $people[ $parent_id ] ) ) {
					$people[ $id ]['parents'][]         = $parent_id;
					$people[ $parent_id ]['children'][] = $id;
				}
			}

			foreach ( $fields['children'] as $child_id ) {
				if ( isset( $people[ $child_id ] ) ) {
					$people[ $id ]['children'][]      = $child_id;
					$people[ $child_id ]['parents'][] = $id;
				}
			}
		}

		foreach ( $people as $id => $person ) {
			$people[ $id ]['parents']  = array_values( array_unique( $person['parents'] ) );
			$people[ $id ]['children'] = array_values( array_unique( $person['children'] ) );
		}

		// Partners, from the marriages list and the legacy spouse fields.
		$partners = array();
		foreach ( $raw as $id => $fields ) {
			$partners[ $id ] = array();

			foreach ( $fields['marriages'] as $marriage ) {
				$spouse_id   = isset( $marriage['spouse'] ) ? (int) $marriage['spouse'] : 0;
				$spouse_name = isset( $marriage['spouse_name'] ) ? (string) $marriage['spouse_name'] : '';

				if ( ! $spouse_id && ! $spouse_name ) {
					continue;
				}

				$key = $spouse_id ? 'p' . $spouse_id : 'n' . $spouse_name;

				$partners[ $id ][ $key ] = array(
					'id'    => $spouse_id,
					'name'  => $spouse_name,
					'wed'   => empty( $marriage['relationship_type'] ) || 'partnership' !== $marriage['relationship_type'],
					'ended' => self::marriage_ended( $marriage ),
				);
			}

			foreach ( $fields['spouse'] as $spouse_id ) {
				if ( isset( $partners[ $id ][ 'p' . $spouse_id ] ) ) {
					continue;
				}

				$partners[ $id ][ 'p' . $spouse_id ] = array(
					'id'    => $spouse_id,
					'name'  => '',
					'wed'   => true,
					'ended' => false,
				);
			}

			if ( $fields['spouse_nm'] && ! isset( $partners[ $id ][ 'n' . $fields['spouse_nm'] ] ) ) {
				$partners[ $id ][ 'n' . $fields['spouse_nm'] ] = array(
					'id'    => 0,
					'name'  => $fields['spouse_nm'],
					'wed'   => true,
					'ended' => false,
				);
			}
		}

		// A marriage recorded on one page counts for the spouse too.
		foreach ( $partners as $id => $rows ) {
			foreach ( $rows as $row ) {
				if ( ! $row['id'] || ! isset( $partners[ $row['id'] ] ) ) {
					continue;
				}
				if ( ! isset( $partners[ $row['id'] ][ 'p' . $id ] ) ) {
					$partners[ $row['id'] ][ 'p' . $id ] = array(
						'id'    => $id,
						'name'  => '',
						'wed'   => $row['wed'],
						'ended' => $row['ended'],
					);
				}
			}
		}

		// Co-parents without a recorded marriage still belong on the same line.
		foreach ( $people as $id => $person ) {
			foreach ( $person['children'] as $child_id ) {
				foreach ( $people[ $child_id ]['parents'] as $co_parent ) {
					if ( $co_parent === $id || isset( $partners[ $id ][ 'p' . $co_parent ] ) ) {
						continue;
					}

					$partners[ $id ][ 'p' . $co_parent ] = array(
						'id'    => $co_parent,
						'name'  => '',
						'wed'   => false,
						'ended' => false,
					);
				}
			}
		}

		foreach ( $partners as $id => $rows ) {
			$people[ $id ]['partners'] = array_values( $rows );
		}

		return $people;
	}

	private static function marriage_ended( $marriage ) {
		$reason = isset( $marriage['ended_reason'] ) ? $marriage['ended_reason'] : '';

		// A widowed spouse still belongs on the marriage line.
		return in_array( $reason, array( 'divorced', 'annulled', 'separated', 'ended' ), true );
	}

	private static function year( $value ) {
		$digits = preg_replace( '/\D/', '', (string) $value );

		return strlen( $digits ) >= 4 ? substr( $digits, 0, 4 ) : '';
	}
}
