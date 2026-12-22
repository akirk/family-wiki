<?php
/**
 * Editing a person's facts and relationships inside the app.
 *
 * The wiki text itself is written in the block editor in wp-admin. Everything
 * that is a fact rather than prose — dates, places, parents, children,
 * marriages — is edited here, next to the page it describes.
 *
 * People are referred to by name rather than picked from a list of every person
 * on the wiki: a name is what an editor knows, a select box with ten thousand
 * options is not. Unmatched relatives can be created as linked stub pages,
 * or kept as names when the editor opts out of creating pages.
 *
 * @package Familypedia
 */

namespace Family_Wiki;

class Editor {
	const ACTION = 'familypedia_save_person';
	const NOTICE_TRANSIENT = 'familypedia_notice_';

	public function __construct() {
		add_action( 'rest_api_init', array( $this, 'register_rest_routes' ) );
		add_action( 'wp_loaded', array( $this, 'maybe_save' ) );
		add_action( 'wp_loaded', array( $this, 'maybe_add_relative' ) );
	}

	/** Search only published people, with the same access gate as the app. */
	public function register_rest_routes() {
		register_rest_route(
			'familypedia/v1',
			'/relative-search',
			array(
				'methods'             => 'GET',
				'permission_callback' => function () {
					return current_user_can( 'edit_others_pages' );
				},
				'callback'            => array( $this, 'search_relatives' ),
				'args'                => array(
					'search'       => array(
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
						'required'          => true,
					),
					'relationship' => array(
						'type'    => 'string',
						'default' => '',
						'enum'    => array( '', 'parent', 'child' ),
					),
					'birth_date'   => array(
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => array( Person::class, 'normalize_date' ),
					),
					// phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- REST argument schema, not a query exclusion list.
					'exclude'      => array(
						'type'    => 'integer',
						'default' => 0,
						'minimum' => 0,
					),
				),
			)
		);
	}

	/** Return a bounded, title-only search rather than building the family index. */
	public function search_relatives( $request ) {
		$search = trim( $request['search'] );
		if ( 2 > strlen( $search ) || 100 < strlen( $search ) ) {
			return array();
		}
		$meta_query = array(
			array(
				'relation' => 'OR',
				array(
					'key'     => '_familypedia_page',
					'compare' => 'NOT EXISTS',
				),
				array(
					'key'     => '_familypedia_page',
					'value'   => '1',
					'compare' => '!=',
				),
			),
		);
		$birth_date = isset( $request['birth_date'] ) ? Person::normalize_date( $request['birth_date'] ) : '';
		$relationship = isset( $request['relationship'] ) ? $request['relationship'] : '';
		if ( $birth_date && in_array( $relationship, array( 'parent', 'child' ), true ) ) {
			// Apply chronology before LIMIT, so older matches cannot crowd valid
			// children out of the first twenty results (or vice versa).
			$meta_query[] = array(
				'relation' => 'OR',
				array(
					'key'     => 'birth_date',
					'compare' => 'NOT EXISTS',
				),
				array(
					'key'     => 'birth_date',
					'value'   => '',
					'compare' => '=',
				),
				array(
					'key'     => 'birth_date',
					'value'   => $birth_date,
					'compare' => 'child' === $relationship ? '>' : '<',
					'type'    => 'DATE',
				),
			);
		}
		$people = Person::get_all(
			array(
				's'              => $search,
				'search_columns' => array( 'post_title' ),
				'posts_per_page' => 20,
				// phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- Exclude only the current person's single ID from this bounded title search.
				'post__not_in'   => array( absint( $request['exclude'] ) ),
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Birth-date and wiki-page filters must run before LIMIT so valid people are not crowded out; only runs for explicit title searches.
				'meta_query'     => $meta_query,
			)
		);
		$out = array();
		foreach ( $people as $person ) {
			if ( ! Wiki_Page::is_page( $person ) && current_user_can( 'read_post', $person->ID ) ) {
				$out[] = array(
					'id'    => (int) $person->ID,
					'label' => self::label_for( $person->ID ),
					'dates' => self::relative_dates( $person->ID ),
				);
			}
		}
		return $out;
	}

	/** The birth/death field value, preserving recorded year-only precision. */
	private static function relative_dates( $post_id ) {
		$dates = array();
		foreach ( array( 'birth', 'death' ) as $event ) {
			$date = Person::normalize_date( Person::field( $event . '_date', $post_id ) );
			$dates[ $event ] = $date && Person::field( 'exact_' . $event . '_date_unknown', $post_id ) ? substr( $date, 0, 4 ) : $date;
		}
		return $dates['birth'] . ( $dates['death'] ? ' – ' . $dates['death'] : '' );
	}

	/** Enqueue the shared picker; templates provide its endpoint and REST nonce. */
	public static function enqueue_autocomplete() {
		wp_app_enqueue_script( 'familypedia-person-search', Assets::url( 'person-search.js' ), array(), Assets::version( 'person-search.js' ), true, App::URL_PATH );
	}

	/** Create a stub or link an existing relative, keeping both sides in sync. */
	public function maybe_add_relative() {
		if ( 'familypedia_add_relative' !== self::post_text( 'familypedia_action' ) ) {
			return;
		}
		$id = absint( self::post_text( 'person_id' ) );
		check_admin_referer( 'familypedia_add_relative_' . $id );
		$person = Person::to_post( $id );
		if ( ! $person || Wiki_Page::is_page( $person ) || ! self::can_edit( $id ) || ! self::can_create() ) {
			wp_die( esc_html__( 'You cannot add relatives to this person.', 'family-wiki' ), 403 );
		}
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each row is checked and sanitized below after nonce verification.
		$rows = isset( $_POST['relatives'] ) && is_array( $_POST['relatives'] ) ? wp_unslash( $_POST['relatives'] ) : array();
		$results = array();
		foreach ( $rows as $key => $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$name = isset( $row['name'] ) && is_string( $row['name'] ) ? sanitize_text_field( $row['name'] ) : '';
			$relationship = isset( $row['relationship'] ) && is_string( $row['relationship'] ) ? sanitize_text_field( $row['relationship'] ) : '';
			$years = isset( $row['years'] ) && is_string( $row['years'] ) ? sanitize_text_field( $row['years'] ) : '';
			if ( isset( $row['birth'] ) || isset( $row['death'] ) ) {
				$years = array();
				foreach ( array( 'birth', 'death' ) as $event ) {
					$years[ $event ] = isset( $row[ $event ] ) && is_string( $row[ $event ] ) ? sanitize_text_field( $row[ $event ] ) : '';
				}
			}
			if ( '' === trim( $name ) && ! array_filter( (array) $years ) ) {
				continue;
			}
			$result = self::add_relative( $id, $relationship, $name, $years );
			$results[] = array(
				'key'     => (string) $key,
				'saved'   => ! is_wp_error( $result ),
				'message' => is_wp_error( $result ) ? $result->get_error_message() : $name,
				'url'     => is_wp_error( $result ) ? '' : Person::url( $result ),
			);
		}
		if ( '1' === self::post_text( 'familypedia_ajax' ) ) {
			$response = array(
				'results' => $results,
				'graph'   => Family_Graph::render( $id, true ),
			);
			if ( '1' === self::post_text( 'familypedia_tree' ) ) {
				Tree::reset_expanded();
				$response['tree'] = Tree::render_list( $id );
			}
			wp_send_json_success( $response );
		}
		self::set_notice( __( 'Family entries processed. Review the family links before adding more.', 'family-wiki' ) );
		wp_safe_redirect( Person::url( $id ) );
		exit;
	}

	/** Validate all affected people before creating a relative or changing links. */
	public static function add_relative( $id, $relationship, $name, $years = '' ) {
		$dates = self::parse_relative_years( $years );
		if ( is_wp_error( $dates ) ) {
			return $dates;
		}
		if ( 'child' === $relationship ) {
			$sex = Person::field( 'sex', $id );
			if ( ! in_array( $sex, array( 'Male', 'Female' ), true ) ) {
				return new \WP_Error( 'relative', __( 'Choose whether this person is the child’s father or mother.', 'family-wiki' ) );
			}
			$relationship = 'Female' === $sex ? 'child_mother' : 'child_father';
		}
		$links = array();
		if ( in_array( $relationship, array( 'father', 'mother' ), true ) ) {
			$links[] = array( $id, $relationship, 0 );
		} elseif ( in_array( $relationship, array( 'child_father', 'child_mother' ), true ) ) {
			$links[] = array( 0, substr( $relationship, 6 ), $id );
		} elseif ( 'sibling' === $relationship ) {
			foreach ( Person::SINGLE_PERSON_FIELDS as $field ) {
				$parent = Person::field( $field, $id );
				if ( $parent ) {
					$links[] = array( 0, $field, $parent->ID );
				}
			}
		}
		$direct_sibling = 'sibling' === $relationship && ! $links;
		$name = trim( sanitize_text_field( $name ) );
		if ( ( ! $links && 'spouse' !== $relationship && ! $direct_sibling ) || '' === $name ) {
			return new \WP_Error( 'relative', __( 'Enter a name and relationship.', 'family-wiki' ) );
		}
		$relative = self::resolve_person( $name );
		if ( self::is_selection( $name ) && ! $relative ) {
			return new \WP_Error( 'relative', __( 'That person is no longer available. Search and select them again.', 'family-wiki' ) );
		}
		if ( ! $relative && Person::get_all(
			array(
				'title'          => $name,
				'posts_per_page' => 1,
			)
		) ) {
			return new \WP_Error( 'relative', __( 'That name matches existing people. Search and select the intended person.', 'family-wiki' ) );
		}
		if ( $relative === (int) $id || ( ! $relative && self::name_key( $name ) === self::name_key( get_the_title( $id ) ) ) || ( $relative && Wiki_Page::is_page( get_post( $relative ) ) ) ) {
			return new \WP_Error( 'relative', __( 'Choose a different person.', 'family-wiki' ) );
		}
		if ( 'spouse' === $relationship && ( ! self::can_edit( $id ) || ( $relative && ! self::can_edit( $relative ) ) ) ) {
			return new \WP_Error( 'relative', __( 'You cannot edit both spouses.', 'family-wiki' ) );
		}
		if ( $direct_sibling ) {
			if ( ! self::can_edit( $id ) || ( $relative && ! self::can_edit( $relative ) ) ) {
				return new \WP_Error( 'relative', __( 'You cannot edit both siblings.', 'family-wiki' ) );
			}
			// A direct sibling must not already be an ancestor or descendant.
			foreach ( array( array( $id, $relative ), array( $relative, $id ) ) as $pair ) {
				$pending = $pair[0] ? array( $pair[0] ) : array();
				$seen = array();
				while ( $pending ) {
					$ancestor = array_pop( $pending );
					if ( $pair[1] && (int) $ancestor === (int) $pair[1] ) {
						return new \WP_Error( 'relative', __( 'An ancestor or descendant cannot be added as a sibling.', 'family-wiki' ) );
					}
					if ( isset( $seen[ $ancestor ] ) ) {
						continue;
					}
					$seen[ $ancestor ] = true;
					foreach ( Person::SINGLE_PERSON_FIELDS as $field ) {
						$parent = Person::field( $field, $ancestor );
						if ( $parent ) {
							$pending[] = $parent->ID;
						}
					}
				}
			}
		}
		if ( $relative ) {
			foreach ( $dates as $event => $date ) {
				$existing_date = Person::field( $event . '_date', $relative );
				if ( $existing_date && ( substr( $existing_date, 0, 4 ) !== substr( $date, 0, 4 ) || ( 10 === strlen( $date ) && ! Person::field( 'exact_' . $event . '_date_unknown', $relative ) && $existing_date !== $date ) ) ) {
					return new \WP_Error( 'years', __( 'These dates conflict with recorded dates. Edit the person’s facts to change them.', 'family-wiki' ) );
				}
			}
		}
		if ( $relative && $dates ) {
			$combined = $dates;
			foreach ( array( 'birth', 'death' ) as $event ) {
				$existing = Person::normalize_date( Person::field( $event . '_date', $relative ) );
				if ( $existing && ! isset( $combined[ $event ] ) ) {
					$combined[ $event ] = Person::field( 'exact_' . $event . '_date_unknown', $relative ) ? substr( $existing, 0, 4 ) : $existing;
				}
			}
			$validated = self::parse_relative_years( $combined );
			if ( is_wp_error( $validated ) ) {
				return $validated;
			}
		}
		foreach ( $links as $link ) {
			list( $child, $field, $parent ) = $link;
			$child = $child ?: $relative;
			$parent = $parent ?: $relative;
			$existing = $child ? Person::field( $field, $child ) : false;
			$other = $child ? Person::field( 'father' === $field ? 'mother' : 'father', $child ) : false;
			if ( $parent && ( ( $other && (int) $other->ID === (int) $parent ) || ( $child && self::ancestry_reaches( $parent, $child ) ) ) ) {
				return new \WP_Error( 'relative', __( 'This relationship would duplicate a parent or create a loop in the family tree.', 'family-wiki' ) );
			}

			if ( ( $child && ! self::can_edit( $child ) ) || ( $parent && ! self::can_edit( $parent ) ) || ( $child && $child === $parent ) || ( $existing && (int) $existing->ID !== (int) $parent ) ) {
				return new \WP_Error( 'relative', __( 'This relationship conflicts with an existing parent or a person you cannot edit. Review their facts first.', 'family-wiki' ) );
			}
		}
		if ( ! $relative ) {
			$relative = wp_insert_post(
				wp_slash(
					array(
						'post_type'   => Person::POST_TYPE,
						'post_status' => 'publish',
						'post_title'  => $name,
					)
				),
				true
			);
			if ( is_wp_error( $relative ) ) {
				return $relative;
			}
			Person::update( 'is_stub', true, $relative );
		}
		foreach ( $links as $link ) {
			list( $child, $field, $parent ) = $link;
			$child = $child ?: $relative;
			$parent = $parent ?: $relative;
			if ( ! in_array( Person::field( 'sex', $parent ), array( 'Male', 'Female' ), true ) ) {
				Person::update( 'sex', 'father' === $field ? 'Male' : 'Female', $parent );
			}
			Person::update( $field, $parent, $child );
			Person::update( $field . '_name', '', $child );
			$children = Person::to_ids( Person::field( 'children', $parent ) );
			$children[] = $child;
			Person::update( 'children', $children, $parent );
			Main::flush_family_data_cache( $child );
			Main::flush_family_data_cache( $parent );
		}
		if ( $direct_sibling ) {
			foreach ( array( array( $id, $relative ), array( $relative, $id ) ) as $pair ) {
				$siblings = Person::to_ids( Person::field( 'siblings', $pair[0] ) );
				$siblings[] = $pair[1];
				Person::update( 'siblings', $siblings, $pair[0] );
				Main::flush_family_data_cache( $pair[0] );
			}
		}
		if ( 'spouse' === $relationship ) {
			self::record_spouse( $id, $relative );
			self::record_spouse( $relative, $id );
			Main::flush_family_data_cache( $id );
		}
		foreach ( $dates as $event => $date ) {
			$exact = 10 === strlen( $date );
			if ( ! Person::field( $event . '_date', $relative ) || ( $exact && Person::field( 'exact_' . $event . '_date_unknown', $relative ) ) ) {
				Person::update( $event . '_date', $exact ? $date : $date . '-01-01', $relative );
				Person::update( 'exact_' . $event . '_date_unknown', ! $exact, $relative );
			}
			if ( 'death' === $event ) {
				Person::update( 'alive', false, $relative );
			}
		}
		Main::flush_family_data_cache( $relative );
		return $relative;
	}

	/** Share edited marriage rows, including removals, with editable spouses. */
	private static function sync_marriages( $post_id, $previous, $marriages ) {
		$spouses = array();
		foreach ( array_merge( $previous, $marriages ) as $row ) {
			if ( ! empty( $row['spouse'] ) ) {
				$spouses[] = (int) $row['spouse'];
			}
		}
		foreach ( array_unique( $spouses ) as $spouse ) {
			if ( $spouse === $post_id || ! self::can_edit( $spouse ) ) {
				continue;
			}
			// Bring legacy relationships into the list before adding a new row.
			self::record_spouse( $spouse, $post_id );
			$reverse = array();
			foreach ( Person::field( 'marriages', $spouse ) as $row ) {
				if ( empty( $row['spouse'] ) || (int) $row['spouse'] !== $post_id ) {
					$reverse[] = $row;
				}
			}
			foreach ( $marriages as $row ) {
				if ( (int) $row['spouse'] === $spouse ) {
					$row['spouse'] = $post_id;
					$row['spouse_name'] = '';
					$reverse[] = $row;
				}
			}
			Person::update( 'marriages', $reverse, $spouse );
			Main::flush_family_data_cache( $spouse );
		}
	}

	/** Add a marriage without replacing details or hiding older spouse records. */
	private static function record_spouse( $id, $spouse ) {
		$rows = Person::field( 'marriages', $id );
		$known = array();
		$names = array();
		foreach ( $rows as $row ) {
			if ( ! empty( $row['spouse'] ) ) {
				$known[] = (int) $row['spouse'];
			} elseif ( ! empty( $row['spouse_name'] ) ) {
				$names[] = $row['spouse_name'];
			}
		}
		foreach ( Person::field( 'spouse', $id ) as $legacy ) {
			if ( ! in_array( (int) $legacy->ID, $known, true ) ) {
				$rows[] = array(
					'spouse'         => $legacy->ID,
					'marriage_date'  => Person::field( 'marriage_date', $id ),
					'marriage_place' => Person::field( 'marriage_place', $id ),
				);
				$known[] = (int) $legacy->ID;
			}
		}
		$legacy_name = Person::field( 'spouse_name', $id );
		if ( $legacy_name && ! in_array( $legacy_name, $names, true ) ) {
			$rows[] = array(
				'spouse_name'    => $legacy_name,
				'marriage_date'  => Person::field( 'marriage_date', $id ),
				'marriage_place' => Person::field( 'marriage_place', $id ),
			);
		}
		if ( ! in_array( (int) $spouse, $known, true ) ) {
			$rows[] = array( 'spouse' => $spouse );
		}
		Person::update( 'marriages', $rows, $id );
	}

	/** Accept a legacy range or separate birth/death fields with years or ISO dates. */
	public static function parse_relative_years( $years ) {
		if ( is_array( $years ) ) {
			$dates = array();
			foreach ( array( 'birth', 'death' ) as $event ) {
				if ( empty( $years[ $event ] ) ) {
					continue;
				}
				$parsed = self::parse_relative_years( $years[ $event ] );
				if ( is_wp_error( $parsed ) ) {
					return $parsed;
				}
				if ( 1 !== count( $parsed ) ) {
					return new \WP_Error( 'years', __( 'Enter a single year or date in each field.', 'family-wiki' ) );
				}
				$dates[ $event ] = $parsed['birth'];
			}
			return isset( $dates['birth'], $dates['death'] ) ? self::parse_relative_years( $dates['birth'] . ' – ' . $dates['death'] ) : $dates;
		}
		$years = trim( $years );
		if ( '' === $years ) {
			return array();
		}
		$error = new \WP_Error( 'years', __( 'Use YYYY or YYYY-MM-DD, optionally followed by a dash and a death year or date (for example, 1923-05-06 – 2000-10-12).', 'family-wiki' ) );
		if ( ! preg_match( '/^([0-9]{4}(?:-[0-9]{2}-[0-9]{2})?)(?:\s*[-–]\s*([0-9]{4}(?:-[0-9]{2}-[0-9]{2})?))?$/u', $years, $matches ) ) {
			return $error;
		}
		$dates = array( 'birth' => $matches[1] );
		if ( isset( $matches[2] ) ) {
			$dates['death'] = $matches[2];
		}
		foreach ( $dates as $date ) {
			if ( (int) substr( $date, 0, 4 ) < 1 || ( 10 === strlen( $date ) && ! checkdate( (int) substr( $date, 5, 2 ), (int) substr( $date, 8, 2 ), (int) substr( $date, 0, 4 ) ) ) ) {
				return $error;
			}
		}
		if ( isset( $dates['death'] ) && ( substr( $dates['death'], 0, 4 ) < substr( $dates['birth'], 0, 4 ) || ( 10 === strlen( $dates['birth'] ) && 10 === strlen( $dates['death'] ) && $dates['death'] < $dates['birth'] ) ) ) {
			return $error;
		}
		return $dates;
	}

	public static function can_edit( $post_id = 0 ) {
		if ( $post_id ) {
			return current_user_can( 'edit_post', $post_id );
		}

		return current_user_can( 'edit_pages' );
	}

	public static function can_create() {
		return current_user_can( 'publish_pages' );
	}

	/**
	 * Handle the edit form before any template output, so that saving can
	 * redirect back to the person.
	 */
	public function maybe_save() {
		if ( empty( $_POST['familypedia_action'] ) || self::ACTION !== $_POST['familypedia_action'] ) {
			return;
		}

		$post_id = isset( $_POST['person_id'] ) ? absint( $_POST['person_id'] ) : 0;

		check_admin_referer( self::ACTION . '_' . $post_id );

		if ( $post_id ) {
			if ( ! self::can_edit( $post_id ) ) {
				wp_die( esc_html__( 'Sorry, you are not allowed to edit this person.', 'family-wiki' ), 403 );
			}
		} elseif ( ! self::can_create() ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to add people.', 'family-wiki' ), 403 );
		}

		$title = isset( $_POST['post_title'] ) ? sanitize_text_field( wp_unslash( $_POST['post_title'] ) ) : '';
		if ( '' === $title ) {
			self::set_notice( __( 'A person needs a name.', 'family-wiki' ), 'error' );
			wp_safe_redirect( $post_id ? Person::edit_url( $post_id ) : home_url( '/' . App::URL_PATH . '/new/' ) );
			exit;
		}

		if ( self::invalid_form_relatives( $post_id ) ) {
			self::set_notice( __( 'Choose different people: a person cannot be their own relative, both parents, or an ancestor and descendant. No changes were saved.', 'family-wiki' ), 'error' );
			wp_safe_redirect( $post_id ? Person::edit_url( $post_id ) : home_url( '/' . App::URL_PATH . '/new/' ) );
			exit;
		}

		$data = array(
			'post_type'   => Person::POST_TYPE,
			'post_status' => 'publish',
			'post_title'  => $title,
		);

		if ( $post_id ) {
			$data['ID'] = $post_id;
			$result     = wp_update_post( wp_slash( $data ), true );
		} else {
			$result = wp_insert_post( wp_slash( $data ), true );
		}

		if ( is_wp_error( $result ) ) {
			self::set_notice( $result->get_error_message(), 'error' );
			wp_safe_redirect( $post_id ? Person::edit_url( $post_id ) : home_url( '/' . App::URL_PATH . '/new/' ) );
			exit;
		}

		$is_new = ! $post_id;
		$post_id  = (int) $result;
		$unmatched = self::save_fields( $post_id );

		Main::flush_family_data_cache( $post_id );

		// Only a newly created person can be claimed here; existing selections stay intact.
		if ( $is_new && '1' === self::post_text( 'this_is_me' ) && is_user_logged_in() && current_user_can( 'edit_others_pages' ) && ! My_Person::get() && My_Person::is_person( $post_id ) ) {
			update_user_option( get_current_user_id(), My_Person::OPTION, $post_id );
		}

		if ( $unmatched ) {
			self::set_notice(
				sprintf(
					// translators: %s is a comma-separated list of names.
					__( 'Saved. These relatives could not be linked: %s', 'family-wiki' ),
					implode( ', ', $unmatched )
				),
				'warning'
			);
		} else {
			self::set_notice( __( 'Saved.', 'family-wiki' ), 'success' );
		}

		wp_safe_redirect( Person::url( $post_id ) );
		exit;
	}

	/**
	 * Write every field of the form onto the person.
	 *
	 * @return string[] Names that matched nobody and could not be stored as a link.
	 */
	private static function save_fields( $post_id ) {
		$unmatched = array();
		$created = array();

		// Only change the photo when the media field was available in the form.
		if ( current_user_can( 'upload_files' ) && isset( $_POST['photo_id'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$photo_id = absint( $_POST['photo_id'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
			if ( ! $photo_id ) {
				delete_post_thumbnail( $post_id );
			} elseif ( wp_attachment_is_image( $photo_id ) && current_user_can( 'read_post', $photo_id ) ) {
				set_post_thumbnail( $post_id, $photo_id );
			}
		}

		Person::update( 'is_stub', ! empty( $_POST['is_stub'] ), $post_id ); // phpcs:ignore WordPress.Security.NonceVerification.Missing

		foreach ( array( 'born_as', 'birth_place', 'death_place', 'marriage_place' ) as $field ) {
			Person::update( $field, self::post_text( $field ), $post_id );
		}

		Person::update( 'sex', self::post_text( 'sex' ), $post_id );
		Person::update( 'citizenships', isset( $_POST['citizenships'] ) ? sanitize_textarea_field( wp_unslash( $_POST['citizenships'] ) ) : '', $post_id ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		Person::update( 'alive', ! empty( $_POST['alive'] ), $post_id ); // phpcs:ignore WordPress.Security.NonceVerification.Missing

		foreach ( array( 'birth', 'death' ) as $event ) {
			Person::update( $event . '_date', self::post_text( $event . '_date' ), $post_id );
			Person::update( 'exact_' . $event . '_date_unknown', ! empty( $_POST[ 'exact_' . $event . '_date_unknown' ] ), $post_id ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		}

		Person::update( 'marriage_date', self::post_text( 'marriage_date' ), $post_id );

		// A parent is either a person on the wiki or, failing that, a name.
		foreach ( array( 'father', 'mother' ) as $parent ) {
			$entered = self::post_text( $parent );
			$related = self::resolve_form_relative( $entered, $post_id, $created );

			Person::update( $parent, $related, $post_id );
			Person::update( $parent . '_name', $related ? '' : $entered, $post_id );
			if ( $entered && ! $related ) {
				$unmatched[] = $entered;
			}
		}

		$children = array();
		foreach ( self::post_list( 'children' ) as $entered ) {
			$child = self::resolve_form_relative( $entered, $post_id, $created );
			if ( $child ) {
				$children[] = $child;
			} else {
				$unmatched[] = $entered;
			}
		}
		Person::update( 'children', $children, $post_id );

		$previous_marriages = Person::field( 'marriages', $post_id );
		$marriages = array();
		foreach ( self::post_marriages() as $row ) {
			$spouse = self::resolve_form_relative( $row['spouse'], $post_id, $created );
			if ( $row['spouse'] && ! $spouse ) {
				$unmatched[] = $row['spouse'];
			}

			$marriages[] = array(
				'spouse'            => $spouse,
				'relationship_type' => isset( $row['relationship_type'] ) ? $row['relationship_type'] : 'marriage',
				'spouse_name'       => $spouse ? '' : $row['spouse'],
				'marriage_date'     => $row['marriage_date'],
				'marriage_year'     => $row['marriage_year'],
				'marriage_place'    => $row['marriage_place'],
				'ended_date'        => $row['ended_date'],
				'ended_year'        => $row['ended_year'],
				'ended_reason'      => $row['ended_reason'],
			);
		}
		Person::update( 'marriages', $marriages, $post_id );
		self::sync_marriages( $post_id, $previous_marriages, $marriages );

		// New parents and children also need reciprocal writes.
		foreach ( $created as $relative ) {
			foreach ( array(
				'father' => 'Male',
				'mother' => 'Female',
			) as $field => $sex ) {
				$parent = Person::field( $field, $post_id );
				if ( $parent && (int) $parent->ID === $relative ) {
					Person::update( 'sex', $sex, $relative );
					Person::update( 'children', array( $post_id ), $relative );
				}
			}
			if ( in_array( $relative, $children, true ) ) {
				$sex = Person::field( 'sex', $post_id );
				if ( in_array( $sex, array( 'Male', 'Female' ), true ) ) {
					Person::update( 'Male' === $sex ? 'father' : 'mother', $post_id, $relative );
				}
			}
			Main::flush_family_data_cache( $relative );
		}

		if ( '1' === self::post_text( 'children_of_both_partners' ) ) {
			$partners = array();
			foreach ( $marriages as $marriage ) {
				if ( $marriage['spouse'] || $marriage['spouse_name'] ) {
					$key = $marriage['spouse'] ? 'p' . $marriage['spouse'] : 'n' . $marriage['spouse_name'];
					$partners[ $key ] = $marriage['spouse'];
				}
			}
			$partners = array_values( $partners );
			// Multiple partners need an explicit choice of co-parent.
			if ( 1 === count( $partners ) && $partners[0] && self::can_edit( $partners[0] ) ) {
				$partner = $partners[0];
				$partner_children = Person::to_ids( Person::field( 'children', $partner ) );
				foreach ( array_unique( $children ) as $child ) {
					if ( $child === $partner || ! self::can_edit( $child ) || self::ancestry_reaches( $partner, $child ) ) {
						continue;
					}
					$sex = Person::field( 'sex', $partner );
					if ( in_array( $sex, array( 'Male', 'Female' ), true ) ) {
						$field = 'Male' === $sex ? 'father' : 'mother';
						$existing = Person::field( $field, $child );
						if ( $existing && ! in_array( (int) $existing->ID, array( $post_id, $partner ), true ) ) {
							$unmatched[] = get_the_title( $child );
							continue;
						}
						if ( ! $existing ) {
							Person::update( $field, $partner, $child );
							Person::update( $field . '_name', '', $child );
						}
					}
					$partner_children[] = $child;
					Main::flush_family_data_cache( $child );
				}
				Person::update( 'children', $partner_children, $partner );
				Main::flush_family_data_cache( $partner );
			}
		}

		return array_values( array_unique( $unmatched ) );
	}

	/** Resolve an entered relative, optionally creating a published stub. */
	private static function resolve_form_relative( $name, $post_id, &$created ) {
		if ( self::resolve_person( $name ) === (int) $post_id ) {
			return 0;
		}
		$relative = self::resolve_person( $name, $post_id );
		if ( $relative ) {
			return Wiki_Page::is_page( get_post( $relative ) ) ? 0 : $relative;
		}
		$name = trim( $name );
		if ( ! $name || '1' !== self::post_text( 'create_relative_stubs' ) || ! self::can_create() || ! self::can_edit( $post_id ) ) {
			return 0;
		}
		// Self references and ambiguous names must not silently create duplicates.
		foreach ( Person::get_all(
			array(
				'title'          => $name,
				'posts_per_page' => 1,
			)
		) as $person ) {
			if ( self::name_key( get_the_title( $person ) ) === self::name_key( $name ) ) {
				return 0;
			}
		}
		$relative = wp_insert_post(
			wp_slash(
				array(
					'post_type'   => Person::POST_TYPE,
					'post_status' => 'publish',
					'post_title'  => $name,
				)
			),
			true
		);
		if ( is_wp_error( $relative ) || ! $relative ) {
			return 0;
		}
		$relative = (int) $relative;
		Person::update( 'is_stub', true, $relative );
		$created[] = $relative;
		return $relative;
	}

	/** Check proposed parent links, including reciprocal child lists, for cycles. */
	private static function ancestry_reaches( $start, $target ) {
		$pending = array( $start );
		$seen = array();
		while ( $pending ) {
			$id = (int) array_pop( $pending );
			if ( $id === (int) $target ) {
				return true;
			}
			if ( isset( $seen[ $id ] ) ) {
				continue;
			}
			$seen[ $id ] = true;
			foreach ( Person::SINGLE_PERSON_FIELDS as $field ) {
				$parent = Person::field( $field, $id );
				if ( $parent ) {
					$pending[] = $parent->ID;
				}
			}
			foreach ( Person::get_all() as $person ) {
				if ( in_array( $id, Person::to_ids( Person::field( 'children', $person->ID ) ), true ) ) {
					$pending[] = $person->ID;
				}
			}
		}
		return false;
	}

	/** Reject invalid entries before any facts or relative stubs are written. */
	private static function invalid_form_relatives( $post_id ) {
		$invalid = array();
		$parents = array( self::post_text( 'father' ), self::post_text( 'mother' ) );
		$children = self::post_list( 'children' );
		$spouses = array_column( self::post_marriages(), 'spouse' );
		foreach ( array_merge( $parents, $children, $spouses ) as $name ) {
			if ( ! $name ) {
				continue;
			}
			$relative = self::resolve_person( $name );
			if ( self::is_selection( $name ) && ! $relative ) {
				$invalid[] = $name;
				continue;
			}
			$self = $relative ? $relative === (int) $post_id : self::name_key( $name ) === self::name_key( self::post_text( 'post_title' ) );
			if ( $self || ( $relative && in_array( $name, $parents, true ) && self::ancestry_reaches( $relative, $post_id ) ) || ( $relative && in_array( $name, $children, true ) && self::ancestry_reaches( $post_id, $relative ) ) ) {
				$invalid[] = $name;
			}
		}
		$father = self::resolve_person( $parents[0] );
		$mother = self::resolve_person( $parents[1] );
		if ( $parents[0] && ( ( $father && $father === $mother ) || self::name_key( $parents[0] ) === self::name_key( $parents[1] ) ) ) {
			$invalid[] = $parents[1];
		}
		foreach ( $children as $child ) {
			foreach ( $parents as $parent ) {
				if ( $child && ( self::name_key( $child ) === self::name_key( $parent ) || ( self::resolve_person( $child ) && self::resolve_person( $child ) === self::resolve_person( $parent ) ) ) ) {
					$invalid[] = $child;
				}
			}
		}
		return array_values( array_unique( $invalid ) );
	}

	private static function post_text( $key ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		return isset( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : '';
	}

	private static function post_list( $key ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( empty( $_POST[ $key ] ) || ! is_array( $_POST[ $key ] ) ) {
			return array();
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$values = array_map( 'sanitize_text_field', wp_unslash( $_POST[ $key ] ) );

		return array_values( array_filter( array_map( 'trim', $values ) ) );
	}

	private static function post_marriages() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( empty( $_POST['marriages'] ) || ! is_array( $_POST['marriages'] ) ) {
			return array();
		}

		$rows = array();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- The nonce was verified by maybe_save(); every field of every row is run through sanitize_text_field() below.
		foreach ( wp_unslash( $_POST['marriages'] ) as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			$row = array(
				'relationship_type' => isset( $row['relationship_type'] ) && 'partnership' === $row['relationship_type'] ? 'partnership' : '',
				'spouse'            => isset( $row['spouse'] ) ? sanitize_text_field( $row['spouse'] ) : '',
				'marriage_date'     => isset( $row['marriage_date'] ) ? sanitize_text_field( $row['marriage_date'] ) : '',
				'marriage_year'     => isset( $row['marriage_year'] ) ? sanitize_text_field( $row['marriage_year'] ) : '',
				'marriage_place'    => isset( $row['marriage_place'] ) ? sanitize_text_field( $row['marriage_place'] ) : '',
				'ended_date'        => isset( $row['ended_date'] ) ? sanitize_text_field( $row['ended_date'] ) : '',
				'ended_year'        => isset( $row['ended_year'] ) ? sanitize_text_field( $row['ended_year'] ) : '',
				'ended_reason'      => isset( $row['ended_reason'] ) ? sanitize_text_field( $row['ended_reason'] ) : '',
			);

			if ( array_filter( $row ) ) {
				$rows[] = $row;
			}
		}

		return $rows;
	}

	/**
	 * The person an entered name refers to, or 0 when it matches nobody.
	 *
	 * Accepts the plain name, the disambiguated "Name (1900)" the picker offers
	 * when a name is shared, and a slug.
	 *
	 * @param string $entered  What the editor typed.
	 * @param int    $exclude  A person who may not be their own relative.
	 */
	public static function resolve_person( $entered, $exclude = 0 ) {
		$entered = trim( (string) $entered );
		if ( '' === $entered ) {
			return 0;
		}

		// Selected IDs bypass all name indexes. Check type, status and read access
		// again on save; a browser-provided ID is never an authorization grant.
		if ( preg_match( '/^(?:#([1-9][0-9]*)|.* \(#([1-9][0-9]*)\))$/u', $entered, $match ) ) {
			$id = (int) ( ! empty( $match[1] ) ? $match[1] : $match[2] );
			$person = get_post( $id );
			if ( ! $person || Person::POST_TYPE !== $person->post_type || 'publish' !== $person->post_status || Wiki_Page::is_page( $person ) || ! current_user_can( 'read_post', $id ) || $id === (int) $exclude ) {
				return 0;
			}
			if ( '#' . $id === $entered || self::label_for( $id ) === $entered ) {
				return $id;
			}
			return 0;
		}

		// Plain names and old picker labels still work without JavaScript. Only
		// fetch their namesakes, never every person on the wiki.
		$people = Person::get_all( array( 'title' => $entered ) );
		$matches = array();
		foreach ( $people as $person ) {
			if ( ! Wiki_Page::is_page( $person ) && current_user_can( 'read_post', $person->ID ) && self::name_key( get_the_title( $person ) ) === self::name_key( $entered ) ) {
				$matches[] = (int) $person->ID;
			}
		}
		if ( $matches ) {
			return 1 === count( $matches ) && $matches[0] !== (int) $exclude ? $matches[0] : 0;
		}
		$title = preg_replace( '/ \([0-9]{4}[^)]*\).*$/u', '', $entered );
		$title = explode( ' · ', $title )[0];
		if ( $title !== $entered ) {
			foreach ( Person::get_all( array( 'title' => $title ) ) as $person ) {
				if ( ! Wiki_Page::is_page( $person ) && current_user_can( 'read_post', $person->ID ) && self::name_key( self::label_for( $person->ID ) ) === self::name_key( $entered ) ) {
					$matches[] = (int) $person->ID;
				}
			}
			if ( $matches ) {
				return 1 === count( $matches ) && $matches[0] !== (int) $exclude ? $matches[0] : 0;
			}
		}
		$posts = Person::get_all(
			array(
				'name'           => sanitize_title_with_dashes( $entered ),
				'posts_per_page' => 2,
			)
		);
		if ( 1 === count( $posts ) && (int) $posts[0]->ID !== (int) $exclude && ! Wiki_Page::is_page( $posts[0] ) && current_user_can( 'read_post', $posts[0]->ID ) ) {
			return (int) $posts[0]->ID;
		}
		return 0;
	}

	/** Recognize selected values so stale selections cannot become new people. */
	private static function is_selection( $name ) {
		return (bool) preg_match( '/^(?:#[1-9][0-9]*|.* \(#[1-9][0-9]*\))$/u', $name );
	}

	private static function name_key( $name ) {
		return strtolower( trim( preg_replace( '/\s+/', ' ', $name ) ) );
	}

	/**
	 * Every person by their picker label, plus unambiguous plain-name aliases.
	 *
	 * @return array Label => post ID.
	 */
	public static function name_index() {
		$by_name = array();
		foreach ( Person::get_all() as $person ) {
			$by_name[ self::name_key( get_the_title( $person ) ) ][] = $person;
		}

		$index = array();
		foreach ( $by_name as $key => $people ) {
			if ( 1 === count( $people ) ) {
				$index[ $key ] = (int) $people[0]->ID;
			}
			foreach ( $people as $person ) {
				$label = self::label_for( $person->ID );
				$index[ self::name_key( $label ) ] = (int) $person->ID;
			}
		}

		return $index;
	}

	/**
	 * The labels for the person picker's datalist, in name order.
	 *
	 * @return string[]
	 */
	public static function person_labels( $exclude = 0 ) {
		$labels = array();
		foreach ( self::name_index() as $key => $post_id ) {
			if ( (int) $post_id !== (int) $exclude ) {
				$labels[ $post_id ] = self::label_for( $post_id );
			}
		}

		natcasesort( $labels );

		return array_values( $labels );
	}

	/**
	 * Shared person-selection label for the family tree, forms and autocomplete.
	 *
	 * Reuse this formatter for person pickers. It adds facts only as needed to
	 * distinguish namesakes; an ID is the final fallback, not a default suffix.
	 * Submit the selected person's ID separately from this display label.
	 */
	public static function label_for( $post_id, $key = '' ) {
		$post_id = (int) $post_id;
		if ( ! $post_id ) {
			return '';
		}

		$people = array_filter(
			Person::get_all( array( 'title' => get_the_title( $post_id ) ) ),
			static function ( $person ) use ( $post_id ) {
				return (int) $person->ID !== $post_id && self::name_key( get_the_title( $person ) ) === self::name_key( get_the_title( $post_id ) );
			}
		);
		for ( $detail = 0; $detail <= 3; ++$detail ) {
			$label = self::picker_label( $post_id, $detail );
			$matches = array_filter(
				$people,
				static function ( $person ) use ( $label, $detail ) {
					return self::name_key( self::picker_label( $person->ID, $detail ) ) === self::name_key( $label );
				}
			);
			if ( ! $matches ) {
				return $label;
			}
		}
		return $label . ' (#' . $post_id . ')';
	}

	/** Add recorded facts only as needed to distinguish otherwise identical names. */
	private static function picker_label( $post_id, $detail ) {
		$label = get_the_title( $post_id );
		$birth = substr( (string) Person::field( 'birth_date', $post_id ), 0, 4 );
		$death = $detail >= 1 ? substr( (string) Person::field( 'death_date', $post_id ), 0, 4 ) : '';
		if ( $birth || $death ) {
			$label .= ' (' . $birth . ( $death ? '–' . $death : '' ) . ')';
		}
		$place = $detail >= 2 ? Person::field( 'birth_place', $post_id ) : '';
		if ( $place ) {
			$label .= ' · ' . $place;
		}
		if ( $detail >= 3 ) {
			$parents = array();
			foreach ( Person::SINGLE_PERSON_FIELDS as $field ) {
				$parent = Person::field( $field, $post_id );
				$name = $parent ? get_the_title( $parent ) : Person::field( $field . '_name', $post_id );
				if ( $name ) {
					$parents[] = $name;
				}
			}
			if ( $parents ) {
				// translators: %s is a list of the person's recorded parents.
				$label .= ' · ' . sprintf( __( 'Parents: %s', 'family-wiki' ), implode( ', ', $parents ) );
			}
		}
		return $label;
	}

	public static function set_notice( $message, $type = 'success' ) {
		set_transient(
			self::NOTICE_TRANSIENT . get_current_user_id(),
			array(
				'message' => $message,
				'type'    => $type,
			),
			MINUTE_IN_SECONDS
		);
	}

	/**
	 * Read and clear the notice left by the last save.
	 */
	public static function take_notice() {
		$key    = self::NOTICE_TRANSIENT . get_current_user_id();
		$notice = get_transient( $key );
		if ( ! is_array( $notice ) ) {
			return null;
		}

		delete_transient( $key );

		return $notice;
	}
}
