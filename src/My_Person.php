<?php
/**
 * A user's personal starting point in the family wiki.
 *
 * @package Familypedia
 */

namespace Family_Wiki;

class My_Person {
	const OPTION = 'familypedia_my_person';
	const ACTION = 'familypedia_identify_person';

	public function __construct() {
		add_action( 'wp_loaded', array( $this, 'maybe_save' ) );
	}

	/** Only published, actual people can be used as personal reference points. */
	public static function is_person( $id ) {
		$person = get_post( $id );
		return $person && Person::POST_TYPE === $person->post_type && 'publish' === $person->post_status
			&& ! $person->post_parent && ! Wiki_Page::is_page( $person ) && ! Reunion::is_reunion( $person ) && ! Interview::is_session( $person );
	}

	public static function get() {
		$id = class_exists( Shared_View::class ) && Shared_View::is_request() ? Shared_View::my_person() : (int) get_user_option( self::OPTION );
		return $id && self::is_person( $id ) ? $id : 0;
	}

	/** Handle a nonce-protected preference change, without changing page permissions. */
	public function maybe_save() {
		if ( empty( $_POST['familypedia_action'] ) || self::ACTION !== $_POST['familypedia_action'] ) {
			return;
		}
		$id = isset( $_POST['person_id'] ) ? absint( $_POST['person_id'] ) : 0;
		check_admin_referer( self::ACTION . '_' . $id );
		if ( class_exists( Shared_View::class ) && Shared_View::is_request() ) {
			if ( ! current_user_can( 'read_post', $id ) || ! self::is_person( $id ) || ! Shared_View::set_my_person( empty( $_POST['remove_identity'] ) ? $id : 0 ) ) {
				wp_die( esc_html__( 'You cannot select this person.', 'family-wiki' ), '', array( 'response' => 403 ) );
			}
			wp_safe_redirect( Person::url( $id ) );
			exit;
		}
		if ( ! is_user_logged_in() || ! current_user_can( 'edit_others_pages' ) ) {
			wp_die( esc_html__( 'You cannot select this person.', 'family-wiki' ), 403 );
		}
		if ( ! empty( $_POST['remove_identity'] ) ) {
			delete_user_option( get_current_user_id(), self::OPTION );
			Editor::set_notice( __( 'Your personal connection has been removed.', 'family-wiki' ) );
			wp_safe_redirect( Settings::url() );
			exit;
		} else {
			if ( ! self::is_person( $id ) || self::get() ) {
				wp_die( esc_html__( 'Remove your current person selection in Settings before choosing another person.', 'family-wiki' ), 403 );
			}
			global $wpdb;
			$users = get_users(
				array(
					// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Only runs on explicit identity selection; checks one matching account, never on page views.
					'meta_key'   => $wpdb->get_blog_prefix() . self::OPTION,
					// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- The selected person ID is required to detect an existing account connection; limited to one ID.
					'meta_value' => $id,
					'exclude'    => array( get_current_user_id() ),
					'number'     => 1,
					'fields'     => 'ID',
				)
			);
			if ( $users ) {
				Editor::set_notice( __( 'This person is already connected to another account. Ask a wiki administrator to help resolve this.', 'family-wiki' ), 'error' );
			} else {
				update_user_option( get_current_user_id(), self::OPTION, $id );
				Editor::set_notice( __( 'This is now your person page. You can explore how other people relate to you.', 'family-wiki' ) );
			}
		}
		wp_safe_redirect( Person::url( $id ) );
		exit;
	}

	/**
	 * Find a shortest recorded connection. Edges describe the next person's
	 * relationship to the previous person, including partners and direct siblings.
	 * Unpublished and non-person pages never become intermediate steps.
	 *
	 * @return array Each step has an id and, except the starting point, a relationship.
	 */
	public static function connection( $from, $to ) {
		$graph = array();
		foreach ( Person::get_all( array( 'post_parent' => 0 ) ) as $person ) {
			if ( self::is_person( $person->ID ) ) {
				$graph[ $person->ID ] = array();
			}
		}
		if ( ! isset( $graph[ $from ], $graph[ $to ] ) ) {
			return array();
		}
		foreach ( array_keys( $graph ) as $id ) {
			foreach ( array( 'father', 'mother', 'children', 'siblings', 'spouse', 'marriages' ) as $field ) {
				if ( 'marriages' === $field ) {
					$ids = array_column( Person::field( $field, $id ), 'spouse' );
				} elseif ( in_array( $field, array( 'father', 'mother' ), true ) ) {
					$ids = array( Person::to_id( Person::field( $field, $id ) ) );
				} else {
					$ids = Person::to_ids( Person::field( $field, $id ) );
				}
				$type    = in_array( $field, array( 'father', 'mother' ), true ) ? 'parent' : $field;
				$type    = array(
					'children'  => 'child',
					'siblings'  => 'sibling',
					'spouse'    => 'partner',
					'marriages' => 'partner',
				)[ $type ] ?? $type;
				$reverse = array(
					'parent'  => 'child',
					'child'   => 'parent',
					'sibling' => 'sibling',
					'partner' => 'partner',
				)[ $type ];
				foreach ( $ids as $relative ) {
					$relative = Person::to_id( $relative );
					if ( $relative !== (int) $id && isset( $graph[ $relative ] ) ) {
						$graph[ $id ][ $relative ] = $type;
						$graph[ $relative ][ $id ] = $reverse;
					}
				}
			}
		}
		$queue   = array( (int) $from );
		$visited = array( $from => null );
		for ( $i = 0; $i < count( $queue ); ++$i ) {
			$id = $queue[ $i ];
			if ( $id === (int) $to ) {
				$path = array();
				while ( null !== $id ) {
					$step   = $visited[ $id ];
					$path[] = array(
						'id'           => $id,
						'relationship' => $step['relationship'] ?? '',
					);
					$id     = $step['previous'] ?? null;
				}
				return array_reverse( $path );
			}
			foreach ( $graph[ $id ] as $next => $type ) {
				if ( ! array_key_exists( $next, $visited ) ) {
					$visited[ $next ] = array(
						'previous'     => $id,
						'relationship' => $type,
					);
					$queue[]          = (int) $next;
				}
			}
		}
		return array();
	}

	/** Open the existing interactive relationship view with both people selected. */
	public static function connection_url( $from, $to ) {
		$people = Tree::get_people();
		if ( ! isset( $people[ $from ], $people[ $to ] ) ) {
			return '';
		}
		return home_url( '/' . App::URL_PATH . '/interactive-tree/' . Person::path( $to ) . '/' )
			. '#related/' . absint( $from ) . '/' . absint( $to );
	}

	/** Reverse a recorded path while preserving the same family connection. */
	public static function reverse_connection( $path ) {
		$reverse = array();
		$types   = array(
			'parent'  => 'child',
			'child'   => 'parent',
			'sibling' => 'sibling',
			'partner' => 'partner',
		);
		for ( $i = count( $path ) - 1; $i >= 0; --$i ) {
			$reverse[] = array(
				'id'           => $path[ $i ]['id'],
				'relationship' => count( $path ) - 1 === $i ? '' : $types[ $path[ $i + 1 ]['relationship'] ],
			);
		}
		return $reverse;
	}

	/** Describe direct ancestry beyond grandparents from the personal perspective. */
	private static function ancestry_sentence( $path, $reverse_perspective ) {
		$steps = array_column( array_slice( $path, 1 ), 'relationship' );
		$depth = count( $steps );
		if ( $depth < 3 || 1 !== count( array_unique( $steps ) ) || ! in_array( $steps[0], array( 'parent', 'child' ), true ) ) {
			return '';
		}
		$subject = $path[ count( $path ) - 1 ]['id'];
		$sex = Person::field( 'sex', $subject );
		$key = $steps[0] . '/' . ( in_array( $sex, array( 'Male', 'Female' ), true ) ? $sex : 'Unknown' );
		$sentences = array(
			'parent/Male'    => array(
				/* translators: %s: number of greats, when numbered. */
				__( 'great-grandfather', 'family-wiki' ),
				/* translators: %s: number of greats, when numbered. */
				__( 'great-great-grandfather', 'family-wiki' ),
				/* translators: %s: number of greats, when numbered. */
				__( '%s-times-great-grandfather', 'family-wiki' ),
			),
			'parent/Female'  => array(
				/* translators: %s: number of greats, when numbered. */
				__( 'great-grandmother', 'family-wiki' ),
				/* translators: %s: number of greats, when numbered. */
				__( 'great-great-grandmother', 'family-wiki' ),
				/* translators: %s: number of greats, when numbered. */
				__( '%s-times-great-grandmother', 'family-wiki' ),
			),
			'parent/Unknown' => array(
				/* translators: %s: number of greats, when numbered. */
				__( 'great-grandparent', 'family-wiki' ),
				/* translators: %s: number of greats, when numbered. */
				__( 'great-great-grandparent', 'family-wiki' ),
				/* translators: %s: number of greats, when numbered. */
				__( '%s-times-great-grandparent', 'family-wiki' ),
			),
			'child/Male'     => array(
				/* translators: %s: number of greats, when numbered. */
				__( 'great-grandson', 'family-wiki' ),
				/* translators: %s: number of greats, when numbered. */
				__( 'great-great-grandson', 'family-wiki' ),
				/* translators: %s: number of greats, when numbered. */
				__( '%s-times-great-grandson', 'family-wiki' ),
			),
			'child/Female'   => array(
				/* translators: %s: number of greats, when numbered. */
				__( 'great-granddaughter', 'family-wiki' ),
				/* translators: %s: number of greats, when numbered. */
				__( 'great-great-granddaughter', 'family-wiki' ),
				/* translators: %s: number of greats, when numbered. */
				__( '%s-times-great-granddaughter', 'family-wiki' ),
			),
			'child/Unknown'  => array(
				/* translators: %s: number of greats, when numbered. */
				__( 'great-grandchild', 'family-wiki' ),
				/* translators: %s: number of greats, when numbered. */
				__( 'great-great-grandchild', 'family-wiki' ),
				/* translators: %s: number of greats, when numbered. */
				__( '%s-times-great-grandchild', 'family-wiki' ),
			),
		);
		$term = sprintf( $sentences[ $key ][ min( $depth - 3, 2 ) ], $depth - 2 );
		if ( ! $reverse_perspective ) {
			/* translators: %s: ancestry relationship, such as great-grandfather. */
			return sprintf( __( 'Your %s', 'family-wiki' ), $term );
		}
		$reference_sex = Person::field( 'sex', $path[0]['id'] );
		if ( 'Male' === $reference_sex ) {
			/* translators: %s: ancestry relationship, such as great-grandfather. */
			return sprintf( __( 'You are his %s', 'family-wiki' ), $term );
		}
		if ( 'Female' === $reference_sex ) {
			/* translators: %s: ancestry relationship, such as great-grandfather. */
			return sprintf( __( 'You are her %s', 'family-wiki' ), $term );
		}
		/* translators: %s: ancestry relationship, such as great-grandfather. */
		return sprintf( __( 'You are their %s', 'family-wiki' ), $term );
	}

	/** Check either person's recorded relationship for an explicit ending. */
	private static function is_former_partner( $from, $to ) {
		$ended = false;
		foreach ( array( array( $from, $to ), array( $to, $from ) ) as $pair ) {
			foreach ( Person::field( 'marriages', $pair[0] ) as $row ) {
				if ( Person::to_id( $row['spouse'] ) !== (int) $pair[1] ) {
					continue;
				}
				if ( 'widowed' === ( $row['ended_reason'] ?? '' ) ) {
					continue;
				}
				if ( ! empty( $row['ended_reason'] ) || ! empty( $row['ended_date'] ) || ! empty( $row['ended_year'] ) ) {
					$ended = true;
				} else {
					// A subsequent relationship between the same people can be ongoing.
					return false;
				}
			}
		}
		return $ended;
	}

	/** A concise label when the path unambiguously describes a common relationship. */
	public static function description( $path, $reverse_perspective = false ) {
		$ancestry = self::ancestry_sentence( $path, $reverse_perspective );
		if ( $ancestry ) {
			return $ancestry;
		}
		$types = implode( '/', array_column( array_slice( $path, 1 ), 'relationship' ) );
		if ( 'partner' === $types && self::is_former_partner( $path[0]['id'], $path[1]['id'] ) ) {
			if ( ! $reverse_perspective ) {
				return __( 'Your former partner', 'family-wiki' );
			}
			$reference_sex = Person::field( 'sex', $path[0]['id'] );
			if ( 'Male' === $reference_sex ) {
				return __( 'You are his former partner', 'family-wiki' );
			}
			if ( 'Female' === $reference_sex ) {
				return __( 'You are her former partner', 'family-wiki' );
			}
			return __( 'You are their former partner', 'family-wiki' );
		}
		$labels = array(
			'parent'                    => __( 'Your parent', 'family-wiki' ),
			'child'                     => __( 'Your child', 'family-wiki' ),
			'sibling'                   => __( 'Your sibling', 'family-wiki' ),
			'partner'                   => __( 'Your partner', 'family-wiki' ),
			'parent/child'              => __( 'Your sibling', 'family-wiki' ),
			'parent/parent'             => __( 'Your grandparent', 'family-wiki' ),
			'child/child'               => __( 'Your grandchild', 'family-wiki' ),
			'parent/sibling'            => __( 'Your aunt or uncle', 'family-wiki' ),
			'sibling/child'             => __( 'Your niece or nephew', 'family-wiki' ),
			'parent/child/child'        => __( 'Your niece or nephew', 'family-wiki' ),
			'parent/parent/child'       => __( 'Your aunt or uncle', 'family-wiki' ),
			'parent/sibling/child'      => __( 'Your first cousin', 'family-wiki' ),
			'parent/parent/child/child' => __( 'Your first cousin', 'family-wiki' ),
		);
		// A sibling step abbreviates going up to a shared parent and down again.
		if ( ! isset( $labels[ $types ] ) && preg_match( '~^((?:parent/)+)(sibling/)?((?:child/)*child)$~', $types, $matches ) ) {
			$up   = substr_count( $matches[1], 'parent' ) + ( empty( $matches[2] ) ? 0 : 1 );
			$down = substr_count( $matches[3], 'child' ) + ( empty( $matches[2] ) ? 0 : 1 );
			if ( min( $up, $down ) > 1 ) {
				$degree = min( $up, $down ) - 1;
				$names  = array(
					1 => __( 'first cousin', 'family-wiki' ),
					2 => __( 'second cousin', 'family-wiki' ),
					3 => __( 'third cousin', 'family-wiki' ),
					4 => __( 'fourth cousin', 'family-wiki' ),
				);
				/* translators: %s: cousin degree as a number. */
				$term = $names[ $degree ] ?? sprintf( __( 'cousin of degree %s', 'family-wiki' ), $degree );
				$removed = abs( $up - $down );
				if ( 1 === $removed ) {
					/* translators: %s: cousin relationship, such as first cousin. */
					$term = sprintf( __( '%s once removed', 'family-wiki' ), $term );
				} elseif ( 2 === $removed ) {
					/* translators: %s: cousin relationship, such as first cousin. */
					$term = sprintf( __( '%s twice removed', 'family-wiki' ), $term );
				} elseif ( $removed ) {
					/* translators: %1$s: cousin relationship, %2$s: generation difference. */
					$term = sprintf( __( '%1$s %2$s times removed', 'family-wiki' ), $term, $removed );
				}
				if ( ! $reverse_perspective ) {
					/* translators: %s: cousin relationship. */
					return sprintf( __( 'Your %s', 'family-wiki' ), $term );
				}
				$reference_sex = Person::field( 'sex', $path[0]['id'] );
				if ( 'Male' === $reference_sex ) {
					/* translators: %s: cousin relationship. */
					return sprintf( __( 'You are his %s', 'family-wiki' ), $term );
				}
				if ( 'Female' === $reference_sex ) {
					/* translators: %s: cousin relationship. */
					return sprintf( __( 'You are her %s', 'family-wiki' ), $term );
				}
				/* translators: %s: cousin relationship. */
				return sprintf( __( 'You are their %s', 'family-wiki' ), $term );
			}
		}
		$last       = $path ? $path[ count( $path ) - 1 ] : null;
		$sex        = $last ? Person::field( 'sex', $last['id'] ) : '';
		$sex_labels = array();
		if ( 'Male' === $sex ) {
			$sex_labels = array(
				'parent'              => __( 'Your father', 'family-wiki' ),
				'child'               => __( 'Your son', 'family-wiki' ),
				'sibling'             => __( 'Your brother', 'family-wiki' ),
				'parent/child'        => __( 'Your brother', 'family-wiki' ),
				'parent/parent'       => __( 'Your grandfather', 'family-wiki' ),
				'child/child'         => __( 'Your grandson', 'family-wiki' ),
				'parent/sibling'      => __( 'Your uncle', 'family-wiki' ),
				'parent/parent/child' => __( 'Your uncle', 'family-wiki' ),
				'sibling/child'       => __( 'Your nephew', 'family-wiki' ),
				'parent/child/child'  => __( 'Your nephew', 'family-wiki' ),
			);
		} elseif ( 'Female' === $sex ) {
			$sex_labels = array(
				'parent'              => __( 'Your mother', 'family-wiki' ),
				'child'               => __( 'Your daughter', 'family-wiki' ),
				'sibling'             => __( 'Your sister', 'family-wiki' ),
				'parent/child'        => __( 'Your sister', 'family-wiki' ),
				'parent/parent'       => __( 'Your grandmother', 'family-wiki' ),
				'child/child'         => __( 'Your granddaughter', 'family-wiki' ),
				'parent/sibling'      => __( 'Your aunt', 'family-wiki' ),
				'parent/parent/child' => __( 'Your aunt', 'family-wiki' ),
				'sibling/child'       => __( 'Your niece', 'family-wiki' ),
				'parent/child/child'  => __( 'Your niece', 'family-wiki' ),
			);
		}
		$description = $sex_labels[ $types ] ?? $labels[ $types ] ?? '';
		if ( ! $reverse_perspective ) {
			return $description;
		}
		$reference_sex = $path ? Person::field( 'sex', $path[0]['id'] ) : '';
		if ( 'Male' === $reference_sex ) {
			$reverse_labels = array(
				__( 'Your parent', 'family-wiki' )        => __( 'You are his parent', 'family-wiki' ),
				__( 'Your child', 'family-wiki' )         => __( 'You are his child', 'family-wiki' ),
				__( 'Your sibling', 'family-wiki' )       => __( 'You are his sibling', 'family-wiki' ),
				__( 'Your partner', 'family-wiki' )       => __( 'You are his partner', 'family-wiki' ),
				__( 'Your grandparent', 'family-wiki' )   => __( 'You are his grandparent', 'family-wiki' ),
				__( 'Your grandchild', 'family-wiki' )    => __( 'You are his grandchild', 'family-wiki' ),
				__( 'Your aunt or uncle', 'family-wiki' ) => __( 'You are his aunt or uncle', 'family-wiki' ),
				__( 'Your niece or nephew', 'family-wiki' ) => __( 'You are his niece or nephew', 'family-wiki' ),
				__( 'Your first cousin', 'family-wiki' )  => __( 'You are his first cousin', 'family-wiki' ),
				__( 'Your father', 'family-wiki' )        => __( 'You are his father', 'family-wiki' ),
				__( 'Your son', 'family-wiki' )           => __( 'You are his son', 'family-wiki' ),
				__( 'Your brother', 'family-wiki' )       => __( 'You are his brother', 'family-wiki' ),
				__( 'Your grandfather', 'family-wiki' )   => __( 'You are his grandfather', 'family-wiki' ),
				__( 'Your grandson', 'family-wiki' )      => __( 'You are his grandson', 'family-wiki' ),
				__( 'Your uncle', 'family-wiki' )         => __( 'You are his uncle', 'family-wiki' ),
				__( 'Your nephew', 'family-wiki' )        => __( 'You are his nephew', 'family-wiki' ),
				__( 'Your mother', 'family-wiki' )        => __( 'You are his mother', 'family-wiki' ),
				__( 'Your daughter', 'family-wiki' )      => __( 'You are his daughter', 'family-wiki' ),
				__( 'Your sister', 'family-wiki' )        => __( 'You are his sister', 'family-wiki' ),
				__( 'Your grandmother', 'family-wiki' )   => __( 'You are his grandmother', 'family-wiki' ),
				__( 'Your granddaughter', 'family-wiki' ) => __( 'You are his granddaughter', 'family-wiki' ),
				__( 'Your aunt', 'family-wiki' )          => __( 'You are his aunt', 'family-wiki' ),
				__( 'Your niece', 'family-wiki' )         => __( 'You are his niece', 'family-wiki' ),
			);
		} elseif ( 'Female' === $reference_sex ) {
			$reverse_labels = array(
				__( 'Your parent', 'family-wiki' )        => __( 'You are her parent', 'family-wiki' ),
				__( 'Your child', 'family-wiki' )         => __( 'You are her child', 'family-wiki' ),
				__( 'Your sibling', 'family-wiki' )       => __( 'You are her sibling', 'family-wiki' ),
				__( 'Your partner', 'family-wiki' )       => __( 'You are her partner', 'family-wiki' ),
				__( 'Your grandparent', 'family-wiki' )   => __( 'You are her grandparent', 'family-wiki' ),
				__( 'Your grandchild', 'family-wiki' )    => __( 'You are her grandchild', 'family-wiki' ),
				__( 'Your aunt or uncle', 'family-wiki' ) => __( 'You are her aunt or uncle', 'family-wiki' ),
				__( 'Your niece or nephew', 'family-wiki' ) => __( 'You are her niece or nephew', 'family-wiki' ),
				__( 'Your first cousin', 'family-wiki' )  => __( 'You are her first cousin', 'family-wiki' ),
				__( 'Your father', 'family-wiki' )        => __( 'You are her father', 'family-wiki' ),
				__( 'Your son', 'family-wiki' )           => __( 'You are her son', 'family-wiki' ),
				__( 'Your brother', 'family-wiki' )       => __( 'You are her brother', 'family-wiki' ),
				__( 'Your grandfather', 'family-wiki' )   => __( 'You are her grandfather', 'family-wiki' ),
				__( 'Your grandson', 'family-wiki' )      => __( 'You are her grandson', 'family-wiki' ),
				__( 'Your uncle', 'family-wiki' )         => __( 'You are her uncle', 'family-wiki' ),
				__( 'Your nephew', 'family-wiki' )        => __( 'You are her nephew', 'family-wiki' ),
				__( 'Your mother', 'family-wiki' )        => __( 'You are her mother', 'family-wiki' ),
				__( 'Your daughter', 'family-wiki' )      => __( 'You are her daughter', 'family-wiki' ),
				__( 'Your sister', 'family-wiki' )        => __( 'You are her sister', 'family-wiki' ),
				__( 'Your grandmother', 'family-wiki' )   => __( 'You are her grandmother', 'family-wiki' ),
				__( 'Your granddaughter', 'family-wiki' ) => __( 'You are her granddaughter', 'family-wiki' ),
				__( 'Your aunt', 'family-wiki' )          => __( 'You are her aunt', 'family-wiki' ),
				__( 'Your niece', 'family-wiki' )         => __( 'You are her niece', 'family-wiki' ),
			);
		} else {
			$reverse_labels = array(
				__( 'Your parent', 'family-wiki' )        => __( 'You are their parent', 'family-wiki' ),
				__( 'Your child', 'family-wiki' )         => __( 'You are their child', 'family-wiki' ),
				__( 'Your sibling', 'family-wiki' )       => __( 'You are their sibling', 'family-wiki' ),
				__( 'Your partner', 'family-wiki' )       => __( 'You are their partner', 'family-wiki' ),
				__( 'Your grandparent', 'family-wiki' )   => __( 'You are their grandparent', 'family-wiki' ),
				__( 'Your grandchild', 'family-wiki' )    => __( 'You are their grandchild', 'family-wiki' ),
				__( 'Your aunt or uncle', 'family-wiki' ) => __( 'You are their aunt or uncle', 'family-wiki' ),
				__( 'Your niece or nephew', 'family-wiki' ) => __( 'You are their niece or nephew', 'family-wiki' ),
				__( 'Your first cousin', 'family-wiki' )  => __( 'You are their first cousin', 'family-wiki' ),
				__( 'Your father', 'family-wiki' )        => __( 'You are their father', 'family-wiki' ),
				__( 'Your son', 'family-wiki' )           => __( 'You are their son', 'family-wiki' ),
				__( 'Your brother', 'family-wiki' )       => __( 'You are their brother', 'family-wiki' ),
				__( 'Your grandfather', 'family-wiki' )   => __( 'You are their grandfather', 'family-wiki' ),
				__( 'Your grandson', 'family-wiki' )      => __( 'You are their grandson', 'family-wiki' ),
				__( 'Your uncle', 'family-wiki' )         => __( 'You are their uncle', 'family-wiki' ),
				__( 'Your nephew', 'family-wiki' )        => __( 'You are their nephew', 'family-wiki' ),
				__( 'Your mother', 'family-wiki' )        => __( 'You are their mother', 'family-wiki' ),
				__( 'Your daughter', 'family-wiki' )      => __( 'You are their daughter', 'family-wiki' ),
				__( 'Your sister', 'family-wiki' )        => __( 'You are their sister', 'family-wiki' ),
				__( 'Your grandmother', 'family-wiki' )   => __( 'You are their grandmother', 'family-wiki' ),
				__( 'Your granddaughter', 'family-wiki' ) => __( 'You are their granddaughter', 'family-wiki' ),
				__( 'Your aunt', 'family-wiki' )          => __( 'You are their aunt', 'family-wiki' ),
				__( 'Your niece', 'family-wiki' )         => __( 'You are their niece', 'family-wiki' ),
			);
		}
		return $reverse_labels[ $description ] ?? $description;
	}
}
