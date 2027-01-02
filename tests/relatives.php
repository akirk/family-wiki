<?php
/** Run with php tests/relatives.php; isolated relationship checks. */
namespace {
	require __DIR__ . '/relative-fixture.php';
	use Family_Wiki\Editor;
	use Family_Wiki\Person;
	$GLOBALS['people'] = array();
	$id = wp_insert_post( array( 'post_title' => 'Alex' ) );
	$direct_sibling = Editor::add_relative( $id, 'sibling', 'Sam' );
	check( ! is_wp_error( $direct_sibling ), 'Sibling can be added without a recorded parent' );
	check( Person::to_ids( Person::field( 'siblings', $id ) ) === array( $direct_sibling ), 'Direct sibling saved' );
	check( Person::to_ids( Person::field( 'siblings', $direct_sibling ) ) === array( $id ), 'Sibling links back' );
	check( ! Person::field( 'father', $direct_sibling ) && ! Person::field( 'mother', $direct_sibling ), 'No parent invented' );
	Editor::add_relative( $id, 'sibling', 'Sam' );
	check( count( Person::field( 'siblings', $id ) ) === 1, 'Repeated sibling addition is idempotent' );
	check( Family_Wiki\Relationships::siblings( $id )[0]->ID === $direct_sibling, 'Direct sibling appears in relationships' );
	check( Family_Wiki\Relationships::siblings( $direct_sibling )[0]->ID === $id, 'Sibling visible from both people' );
	check( is_wp_error( Editor::add_relative( $id, 'sibling', 'Alex' ) ), 'Self sibling rejected' );
	$descendant = Editor::add_relative( $direct_sibling, 'child_father', 'Descendant' );
	check( is_wp_error( Editor::add_relative( $direct_sibling, 'sibling', 'Descendant' ) ), 'Descendant cannot become a sibling' );
	$before_siblings = Person::field( 'siblings', $direct_sibling );
	$GLOBALS['people'][99] = clone $GLOBALS['people'][$id];
	$GLOBALS['people'][99]->ID = 99;
	$GLOBALS['people'][99]->post_title = 'Restricted';
	check( is_wp_error( Editor::add_relative( 99, 'sibling', 'Sam' ) ), 'Direct sibling respects edit permissions' );
	unset( $GLOBALS['people'][99] );
	check( Person::field( 'siblings', $direct_sibling ) === $before_siblings, 'Rejected sibling leaves existing links unchanged' );
	$parent = Editor::add_relative( $id, 'father', 'Pat' );
	check( Person::field( 'father', $id )->ID === $parent, 'Father linked' );
	check( Person::to_ids( Person::field( 'children', $parent ) ) === array( $id ), 'Reciprocal child linked' );
	check( (bool) Person::field( 'is_stub', $parent ), 'Created person is a stub' );
	$sibling = Editor::add_relative( $id, 'sibling', 'Sam' );
	check( Person::field( 'father', $sibling )->ID === $parent, 'Sibling shares father' );
	check( Family_Wiki\Relationships::siblings( $id )[0]->ID === $sibling, 'Sibling appears in derived relationships' );
	$child = Editor::add_relative( $id, 'child_mother', 'Robin' );
	check( Person::field( 'mother', $child )->ID === $id, 'Child uses selected parent role' );
	check( is_wp_error( Editor::add_relative( $id, 'child_father', 'Pat' ) ), 'Ancestor cannot become a child' );
	$count = count( $GLOBALS['people'] );
	check( is_wp_error( Editor::add_relative( $id, 'father', 'Other' ) ), 'Existing parent protected' );
	check( count( $GLOBALS['people'] ) === $count, 'No orphan stub on failure' );
	check( is_wp_error( Editor::add_relative( $id, 'mother', 'Alex' ) ), 'Self relationship rejected' );
	$dated = Editor::add_relative( $id, 'child_father', 'Taylor', '1923-2000' );
	check( Person::field( 'birth_date', $dated ) === '1923-01-01', 'Birth year saved' );
	check( Person::field( 'death_date', $dated ) === '2000-01-01', 'Death year saved' );
	check( Person::field( 'exact_birth_date_unknown', $dated ) && Person::field( 'exact_death_date_unknown', $dated ), 'Years are not exact dates' );
	Person::update( 'birth_date', '1923-05-06', $dated );
	check( ! is_wp_error( Editor::add_relative( $id, 'child_father', 'Taylor', '1923' ) ), 'Existing person linked again safely' );
	check( Person::field( 'birth_date', $dated ) === '1923-05-06', 'Exact date preserved' );
	check( is_wp_error( Editor::add_relative( $id, 'child_father', 'Taylor', '1924' ) ), 'Conflicting year rejected' );
	foreach ( array( '2000-1923', '0000', '1923-0000', '23', '1923-02-29', '2000-13-01', '2000-05-06 – 2000-05-05', 'nonsense' ) as $years ) {
		check( is_wp_error( Editor::parse_relative_years( $years ) ), 'Invalid years rejected: ' . $years );
	}
	check( Editor::parse_relative_years( '1923–2000' ) === array( 'birth' => '1923', 'death' => '2000' ), 'En dash supported' );
	check( Editor::parse_relative_years( '' ) === array(), 'Years optional' );
	check( Editor::parse_relative_years( '1923-05-06 – 2000-10-12' ) === array( 'birth' => '1923-05-06', 'death' => '2000-10-12' ), 'Exact date range supported' );
	check( Editor::parse_relative_years( '1923-2000-10-12' ) === array( 'birth' => '1923', 'death' => '2000-10-12' ), 'Mixed precision supported' );
	$exact = Editor::add_relative( $id, 'child_father', 'Exact dates', '1923-05-06 – 2000-10-12' );
	check( Person::field( 'birth_date', $exact ) === '1923-05-06' && Person::field( 'death_date', $exact ) === '2000-10-12', 'Exact dates saved' );
	check( ! Person::field( 'exact_birth_date_unknown', $exact ) && ! Person::field( 'exact_death_date_unknown', $exact ), 'Exact date flags saved' );
	check( is_wp_error( Editor::add_relative( $id, 'child_father', 'Exact dates', '1923-05-07' ) ), 'Conflicting exact date rejected' );
	check( ! is_wp_error( Editor::add_relative( $id, 'child_father', 'Taylor', '1923-05-06' ) ), 'Year-only date can gain precision' );
	check( ! Person::field( 'exact_birth_date_unknown', $dated ), 'Adding precision clears unknown flag' );


	check( Person::field( 'sex', $parent ) === 'Male', 'New father gets male sex' );
	check( Person::field( 'sex', $id ) === 'Female', 'A recorded sex is not overwritten by a different parent role' );
	Person::update( 'sex', 'Unknown', $parent );
	Editor::add_relative( $id, 'father', 'Pat' );
	check( Person::field( 'sex', $parent ) === 'Male', 'Linking an existing unknown father fills sex' );
	$partnership_rows = Person::sanitize_marriages( array( array( 'spouse' => $parent, 'relationship_type' => 'partnership' ), array( 'relationship_type' => 'partnership' ) ) );
	check( count( $partnership_rows ) === 1, 'Empty partnership row is discarded' );
	check( $partnership_rows[0]['relationship_type'] === 'partnership', 'Unmarried relationship type survives sanitization' );
	check( ! isset( Person::sanitize_marriages( array( array( 'spouse' => $parent ) ) )[0]['relationship_type'] ), 'Legacy marriages keep their default meaning' );
	$spouse = Editor::add_relative( $id, 'spouse', 'Avery', '1920-1990' );
	check( ! is_wp_error( $spouse ) && Person::field( 'is_stub', $spouse ), 'New spouse is a stub' );
	check( Person::field( 'marriages', $id )[0]['spouse'] === $spouse, 'Person links spouse' );
	check( Person::field( 'marriages', $spouse )[0]['spouse'] === $id, 'Spouse links back to person' );
	$marriages = Person::field( 'marriages', $id );
	$marriages[0]['marriage_date'] = '1940-06-07';
	Person::update( 'marriages', $marriages, $id );
	Editor::add_relative( $id, 'spouse', 'Avery' );
	check( count( Person::field( 'marriages', $id ) ) === 1, 'Retry does not duplicate spouse' );
	check( Person::field( 'marriages', $id )[0]['marriage_date'] === '1940-06-07', 'Marriage details preserved' );
	check( is_wp_error( Editor::add_relative( $id, 'spouse', 'Alex' ) ), 'Self marriage rejected' );
	$legacy_spouse = wp_insert_post( array( 'post_title' => 'Legacy spouse' ) );
	Person::update( 'spouse', array( $legacy_spouse ), $spouse );
	Person::update( 'marriage_date', '1960-01-02', $spouse );
	Editor::add_relative( $id, 'spouse', 'Avery' );
	check( count( Person::field( 'marriages', $spouse ) ) === 2, 'Legacy spouse remains visible with modern marriages' );
	check( Person::field( 'marriages', $spouse )[1]['marriage_date'] === '1960-01-02', 'Legacy marriage date preserved' );
	require __DIR__ . '/../src/Family_Graph.php';
	$editable_graph = Family_Wiki\Family_Graph::render( $id, true );
	check( substr_count( $editable_graph, 'data-family-add' ) === 4, 'One plus control for each family group' );
	check( strpos( $editable_graph, '1923–2000' ) !== false, 'Saved years appear in graph' );
	$readonly_graph = Family_Wiki\Family_Graph::render( $id, false, false );
	check( strpos( $readonly_graph, 'data-family-add' ) === false, 'Block display has no editing controls' );
	check( strpos( $readonly_graph, 'Avery' ) !== false, 'Spouse visible in shared graph' );
	check( strpos( $readonly_graph, '1923' ) === false, 'Show dates setting respected' );
	check( strpos( $readonly_graph, 'Sam' ) !== false, 'Sibling appears in shared graph' );

	foreach ( array( 'Male' => 'father', 'Female' => 'mother' ) as $sex => $role ) {
		Person::update( 'sex', $sex, $id );
		$inferred = Editor::add_relative( $id, 'child', 'Child of ' . $sex );
		check( ! is_wp_error( $inferred ) && Person::field( $role, $inferred )->ID === $id, 'Parent role inferred for ' . $sex );
		$graph = Family_Wiki\Family_Graph::render( $id, true );
		check( strpos( $graph, 'value="child"' ) !== false && strpos( $graph, 'value="child_father"' ) === false, 'Known sex hides child role selector' );
	}
	foreach ( array( '', 'Unknown' ) as $sex ) {
		Person::update( 'sex', $sex, $id );
		check( is_wp_error( Editor::add_relative( $id, 'child', 'Needs role' ) ), 'Unknown sex requires explicit parent role' );
		check( strpos( Family_Wiki\Family_Graph::render( $id, true ), 'value="child_father"' ) !== false, 'Unknown sex shows child role selector' );
	}


	Person::update( 'sex', 'Unknown', $id );
	$another_child = Editor::add_relative( $id, 'child_mother', 'Another child' );
	check( Person::field( 'sex', $id ) === 'Female', 'Unknown sex filled when linking an existing person as mother' );
	$_POST = array(
		'familypedia_action' => 'familypedia_add_relative',
		'familypedia_ajax' => '1',
		'familypedia_tree' => '1',
		'person_id' => $id,
		'relatives' => array(
			'7' => array( 'relationship' => 'mother', 'name' => 'Dana', 'years' => '1900-1980' ),
			'8' => array( 'relationship' => 'sibling', 'name' => 'Lee', 'years' => '1925' ),
			'9' => array( 'relationship' => 'child_father', 'name' => 'Invalid years', 'years' => 'bad' ),
		),
	);
	try {
		( new Editor() )->maybe_add_relative();
		throw new Exception( 'Expected AJAX response' );
	} catch ( Json_Response $response ) {
		check( ! empty( $GLOBALS['tree_reset'] ), 'Descendant rendering starts with a fresh expansion state' );
		check( $response->data['tree'] === '<ul data-root="' . $id . '"><li>Updated descendants</li></ul>', 'Tree-page batch response includes the updated root outline' );
		check( $GLOBALS['nonce_action'] === 'familypedia_add_relative_' . $id, 'Batch nonce tied to person' );
		check( count( $response->data['results'] ) === 3, 'Every batch row has a result' );
		check( substr_count( $response->data['graph'], 'data-family-add' ) === 3, 'Parents plus disappears after both parents are saved; siblings and children remain available' );
		check( array_column( $response->data['results'], 'saved' ) === array( true, true, false ), 'Batch reports individual failures' );
		check( array_column( $response->data['results'], 'key' ) === array( '7', '8', '9' ), 'Client row keys preserved' );
		check( strpos( $response->data['graph'], 'Dana' ) !== false && strpos( $response->data['graph'], 'Lee' ) !== false, 'Response graph includes saved family' );
		$lee = Editor::resolve_person( 'Lee' );
		check( Person::field( 'mother', $lee )->ID === Person::field( 'mother', $id )->ID, 'Sibling uses parent created earlier in the batch' );
		check( Editor::resolve_person( 'Invalid years' ) === 0, 'Invalid years do not create an orphan stub' );
	}
	$_POST = array();

	// Exercise the Add Person submission, including the default stub option.
	class Saved_Person_Redirect extends \Exception {}
	function wp_safe_redirect( $url ) { throw new Saved_Person_Redirect( $url ); }
	function sanitize_textarea_field( $value ) { return trim( strip_tags( $value ) ); }
	function get_current_user_id() { return 1; }
	function set_transient( $key, $value, $expiration ) { $GLOBALS['notices'][$key] = $value; }
	define( 'MINUTE_IN_SECONDS', 60 );
	function submit_person( $values ) {
		$_POST = array_merge( array( 'familypedia_action' => Editor::ACTION, 'post_title' => 'Alex Kirk', 'sex' => 'Male' ), $values );
		try {
			( new Editor() )->maybe_save();
			throw new \Exception( 'Expected a saved-person redirect' );
		} catch ( Saved_Person_Redirect $redirect ) {
			check( $GLOBALS['nonce_action'] === Editor::ACTION . '_0', 'New person nonce verified' );
		}
		$_POST = array();
	}
	$GLOBALS['people'] = array();
	$GLOBALS['meta'] = array();
	submit_person( array(
		'create_relative_stubs' => '1',
		'father' => 'Father Kirk',
		'mother' => 'Mother Kirk',
		'children' => array( 'Child One', 'Child Two', 'Child One', '' ),
		'marriages' => array( array( 'spouse' => 'Partner Kirk', 'relationship_type' => 'partnership', 'marriage_year' => '2000' ) ),
	) );
	check( count( $GLOBALS['people'] ) === 6, 'Add Person creates exactly one page per named relative' );
	check( ! Person::field( 'is_stub', 1 ), 'Main person is not marked as a stub' );
	foreach ( array( 2, 3, 4, 5, 6 ) as $relative ) {
		check( Person::field( 'is_stub', $relative ), 'Each new relative is a stub' );
	}
	check( Person::field( 'father', 1 )->ID === 2 && Person::field( 'mother', 1 )->ID === 3, 'Main person links both parents' );
	check( Person::to_ids( Person::field( 'children', 2 ) ) === array( 1 ) && Person::to_ids( Person::field( 'children', 3 ) ) === array( 1 ), 'Both parents link their child' );
	check( Person::to_ids( Person::field( 'children', 1 ) ) === array( 4, 5 ), 'Children linked without duplicates' );
	check( Person::field( 'father', 4 )->ID === 1 && Person::field( 'father', 5 )->ID === 1, 'Child stubs link their known father' );
	check( ! Person::field( 'mother', 4 ) && ! Person::field( 'children', 6 ), 'Unchecked co-parent option links children only to this person' );
	check( Person::field( 'marriages', 1 )[0]['spouse'] === 6 && Person::field( 'marriages', 6 )[0]['spouse'] === 1, 'Partner linked in both directions' );
	check( Person::field( 'marriages', 6 )[0]['relationship_type'] === 'partnership' && Person::field( 'marriages', 6 )[0]['marriage_year'] === '2000', 'Reciprocal partnership keeps details' );
	check( $GLOBALS['notices'][Editor::NOTICE_TRANSIENT . '1']['type'] === 'success', 'All entered relatives saved successfully' );
	// Both-partners option links the child list even when the partner's sex is unknown.
	$GLOBALS['people'] = array();
	$GLOBALS['meta'] = array();
	submit_person( array( 'create_relative_stubs' => '1', 'children_of_both_partners' => '1', 'children' => array( 'Shared child' ), 'marriages' => array( array( 'spouse' => 'Co-parent' ) ) ) );
	check( Person::to_ids( Person::field( 'children', 3 ) ) === array( 2 ), 'Checked co-parent option links new partner to child' );
	check( Person::field( 'father', 2 )->ID === 1 && ! Person::field( 'mother', 2 ), 'Unknown-sex co-parent does not invent a mother or overwrite father' );
	$GLOBALS['people'] = array();
	$GLOBALS['meta'] = array();
	$coparent = wp_insert_post( array( 'post_title' => 'Known Co-parent' ) );
	Person::update( 'sex', 'Female', $coparent );
	submit_person( array( 'create_relative_stubs' => '1', 'children_of_both_partners' => '1', 'children' => array( 'Shared child' ), 'marriages' => array( array( 'spouse' => 'Known Co-parent' ) ) ) );
	check( Person::field( 'mother', 3 )->ID === $coparent && Person::field( 'father', 3 )->ID === 2, 'Known co-parent fills the correct parent field' );
	check( Person::to_ids( Person::field( 'children', $coparent ) ) === array( 3 ), 'Existing co-parent also links the child' );
	$GLOBALS['people'] = array();
	$GLOBALS['meta'] = array();
	submit_person( array( 'create_relative_stubs' => '1', 'children_of_both_partners' => '1', 'children' => array( 'Child' ), 'marriages' => array( array( 'spouse' => 'First partner' ), array( 'spouse' => 'Second partner' ) ) ) );
	check( ! Person::field( 'children', 3 ) && ! Person::field( 'children', 4 ), 'Multiple partners do not silently become co-parents' );
	$GLOBALS['people'] = array();
	$GLOBALS['meta'] = array();
	submit_person( array( 'father' => 'Father Kirk', 'children' => array( 'Child One' ), 'marriages' => array( array( 'spouse' => 'Partner Kirk' ) ) ) );
	check( count( $GLOBALS['people'] ) === 1, 'Unchecked option creates no relative pages' );
	check( Person::field( 'father_name', 1 ) === 'Father Kirk' && Person::field( 'marriages', 1 )[0]['spouse_name'] === 'Partner Kirk', 'Opt-out preserves plain names' );
	check( $GLOBALS['notices'][Editor::NOTICE_TRANSIENT . '1']['type'] === 'warning', 'Unlinked names reported to the editor' );
	$GLOBALS['people'] = array();
	$GLOBALS['meta'] = array();
	$existing = wp_insert_post( array( 'post_title' => 'Existing Parent' ) );
	submit_person( array( 'create_relative_stubs' => '1', 'father' => 'Existing Parent' ) );
	check( count( $GLOBALS['people'] ) === 2 && Person::field( 'father', 2 )->ID === $existing, 'Existing person reused without creating a duplicate' );
	check( ! Person::field( 'is_stub', $existing ), 'Existing person is not changed to a stub' );

	// Invalid edits must be rejected before the title, facts, or stubs change.
	foreach ( array( 'father', 'mother', 'children', 'spouse' ) as $field ) {
		$values = array( 'person_id' => 2, 'post_title' => 'Alex Kirk', 'create_relative_stubs' => '1' );
		$label = Editor::label_for( 2 );
		if ( 'spouse' === $field ) {
			$values['marriages'] = array( array( 'spouse' => $label ) );
		} else {
			$values[ $field ] = 'children' === $field ? array( $label ) : $label;
		}
		$_POST = array_merge( array( 'familypedia_action' => Editor::ACTION ), $values );
		$before = $GLOBALS['meta'];
		try {
			( new Editor() )->maybe_save();
			throw new \Exception( 'Expected invalid relationship redirect' );
		} catch ( Saved_Person_Redirect $redirect ) {
			check( $GLOBALS['notices'][Editor::NOTICE_TRANSIENT . '1']['type'] === 'error', 'Self relationship rejected: ' . $field );
		}
		check( $GLOBALS['meta'] === $before && count( $GLOBALS['people'] ) === 2, 'Invalid edit leaves facts and people unchanged' );
	}
	$_POST = array();
	// A shared name and birth year must never overwrite another picker entry.
	$first = wp_insert_post( array( 'post_title' => 'Namesake' ) );
	$second = wp_insert_post( array( 'post_title' => 'Namesake' ) );
	Person::update( 'birth_date', '1900-01-01', $first );
	Person::update( 'birth_date', '1900-01-01', $second );
	check( Editor::label_for( $first ) === 'Namesake (1900) (#3)', 'ID distinguishes otherwise identical facts' );
	check( Editor::resolve_person( Editor::label_for( $first ) ) === $first && Editor::resolve_person( Editor::label_for( $second ) ) === $second, 'Both namesakes resolve independently' );
	Person::update( 'death_date', '1980-01-01', $first );
	check( Editor::label_for( $first ) === 'Namesake (1900–1980)', 'Death year distinguishes names before IDs' );
	Person::update( 'death_date', '1980-01-01', $second );
	Person::update( 'birth_place', 'Vienna', $first );
	check( Editor::label_for( $first ) === 'Namesake (1900–1980) · Vienna', 'Birthplace distinguishes names before IDs' );
	Person::update( 'birth_place', 'Vienna', $second );
	Person::update( 'father_name', 'Pat', $first );
	check( Editor::label_for( $first ) === 'Namesake (1900–1980) · Vienna · Parents: Pat', 'Parents distinguish names before IDs' );
	check( ! in_array( Editor::label_for( $first ), Editor::person_labels( $first ), true ), 'Picker excludes current person' );
	require_once __DIR__ . '/../src/Shared_View.php';
	$share_labels = Family_Wiki\Shared_View::person_choices();
	check( $share_labels[ $first ] === 'Namesake (1900–1980) · Vienna · Parents: Pat' && $share_labels[ $second ] === 'Namesake (1900–1980) · Vienna', 'Sharing uses the shared labels and keeps selected IDs separate' );

	$overview_namesakes = array(
		'first' => array( 'label' => 'First share', 'people' => array( $first ) ),
		'second' => array( 'label' => 'Second share', 'people' => array( $second ) ),
	);
	$overview_matches = Family_Wiki\Shared_View::overview_rows( $overview_namesakes, Family_Wiki\Tree::get_people(), $share_labels, 'Namesake (1900–1980) · Vienna' );
	check( array_column( $overview_matches, 'key' ) === array( 'second' ), 'An exact shared person label finds the intended namesake even when another label contains it' );
	check( $overview_matches[0]['matches'] === array( $second => 'Namesake (1900–1980) · Vienna' ), 'Overview results reuse the shared person label and keep its ID separate' );

	// Selected IDs bypass the global name index, even with identical names.
	$GLOBALS['people_queries'] = array();
	check( Editor::resolve_person( '#' . $second ) === $second, 'Selected ID resolves the intended namesake' );
	check( $GLOBALS['people_queries'] === array(), 'Selected people resolve without querying the people collection' );
	check( Editor::resolve_person( Editor::label_for( $first ) ) === $first, 'Existing picker label works without JavaScript' );
	check( Editor::resolve_person( 'Namesake' ) === 0, 'Ambiguous plain name cannot silently select a namesake' );
	$namesakes = ( new Editor() )->search_relatives( array( 'search' => 'Namesake', 'exclude' => 0 ) );
	check( $namesakes === array(
		array( 'id' => $first, 'label' => 'Namesake (1900–1980) · Vienna · Parents: Pat', 'dates' => '1900-01-01 – 1980-01-01' ),
		array( 'id' => $second, 'label' => 'Namesake (1900–1980) · Vienna', 'dates' => '1900-01-01 – 1980-01-01' ),
	), 'Autocomplete uses the existing family-tree labels rather than always showing IDs' );

	check( is_wp_error( Editor::add_relative( 2, 'father', 'Namesake' ) ), 'Ambiguous name cannot create a duplicate in family entry' );
	check( is_wp_error( Editor::add_relative( 2, 'father', '#99999' ) ), 'Deleted selection cannot create a stub' );

	// A large import produces bounded title matches, not a full family index.
	$before_search_people = $GLOBALS['people'];
	$before_search_meta = $GLOBALS['meta'];
	$GLOBALS['people'] = array();
	$GLOBALS['meta'] = array();
	for ( $i = 1; $i <= 30; ++$i ) {
		wp_insert_post( array( 'post_title' => 'Search Person ' . $i ) );
	}
	Person::update( 'birth_date', '1923-01-01', 2 );
	Person::update( 'exact_birth_date_unknown', true, 2 );
	$GLOBALS['people'][3]->post_status = 'draft';
	update_post_meta( 4, '_familypedia_page', 1 );
	$GLOBALS['people'][5]->post_title = 'Unrelated';
	$GLOBALS['people'][5]->post_content = 'Search';
	$editor = new Editor();
	$editor->register_rest_routes();
	$permission = $GLOBALS['fixture_rest_routes']['familypedia/v1/relative-search']['permission_callback'];
	$GLOBALS['denied_caps']['edit_others_pages'] = true;
	check( false === $permission(), 'Search requires the same capability as the private app' );
	unset( $GLOBALS['denied_caps']['edit_others_pages'] );
	check( true === $permission(), 'App editors can search relatives' );
	check( $editor->search_relatives( array( 'search' => 'S', 'exclude' => 1 ) ) === array(), 'One character does not enumerate people' );
	$GLOBALS['people_queries'] = array();
	$matches = $editor->search_relatives( array( 'search' => 'Search', 'exclude' => 1 ) );
	check( count( $matches ) === 20 && $matches[0] === array( 'id' => 2, 'label' => 'Search Person 2 (1923)', 'dates' => '1923' ), 'Search returns at most twenty useful, stable suggestions' );
	check( array_intersect( array( 1, 3, 4, 5 ), array_column( $matches, 'id' ) ) === array(), 'Search excludes self, drafts, wiki pages and content-only matches' );
	check( $GLOBALS['people_queries'][0]['posts_per_page'] === 20, 'Search bounds the initial people query' );
	foreach ( array_slice( $GLOBALS['people_queries'], 1 ) as $query ) {
		check( ! empty( $query['title'] ), 'Disambiguation queries only namesakes, not the whole family' );
	}
	// Chronology is a filter, including exact-day boundaries; unknown dates stay.
	for ( $i = 1; $i <= 30; ++$i ) {
		Person::update( 'birth_date', '1890-01-01', $i );
	}
	Person::update( 'birth_date', '1923-01-01', 2 );
	delete_post_meta( 25, 'birth_date' );
	Person::update( 'birth_date', '', 26 );
	Person::update( 'birth_date', '1900-06-15', 27 );
	Person::update( 'birth_date', '1900-06-14', 28 );
	Person::update( 'birth_date', '1900-06-16', 29 );
	Person::update( 'birth_date', '2000-01-01', 30 );
	$context = array( 'search' => 'Search', 'exclude' => 1, 'birth_date' => '1900-06-15', 'relationship' => 'child' );
	check( array_column( $editor->search_relatives( $context ), 'id' ) === array( 2, 25, 26, 29, 30 ), 'Child search excludes earlier and same-day births before limiting results, retaining unknown dates' );
	$context['relationship'] = 'parent';
	$context['search'] = 'Search Person 2';
	check( array_column( $editor->search_relatives( $context ), 'id' ) === array( 20, 21, 22, 23, 24, 25, 26, 28 ), 'Parent search requires an earlier birth date or an unknown date' );
	$context['birth_date'] = '';
	check( count( $editor->search_relatives( $context ) ) === 11, 'Missing reference birth date leaves suggestions unfiltered' );
	check( Editor::resolve_person( '#3' ) === 0 && Editor::resolve_person( '#4' ) === 0, 'Forged IDs cannot select drafts or wiki pages' );
	$GLOBALS['people'][99] = clone $GLOBALS['people'][2];
	$GLOBALS['people'][99]->ID = 99;
	check( Editor::resolve_person( '#99' ) === 0, 'Selected IDs still require read permission' );
	$GLOBALS['people'] = $before_search_people;
	$GLOBALS['meta'] = $before_search_meta;
	$before_selected_save = count( $GLOBALS['people'] );
	submit_person( array( 'post_title' => 'Selected child', 'father' => '#' . $second, 'create_relative_stubs' => '1' ) );
	check( count( $GLOBALS['people'] ) === $before_selected_save + 1 && Person::field( 'father', $before_selected_save + 1 )->ID === $second, 'Facts form saves the selected namesake without creating a duplicate' );
	$before_invalid_save = $GLOBALS['meta'];
	submit_person( array( 'post_title' => 'Invalid selection', 'father' => '#99999', 'create_relative_stubs' => '1' ) );
	check( count( $GLOBALS['people'] ) === $before_selected_save + 1 && $GLOBALS['meta'] === $before_invalid_save, 'Invalid selected ID is rejected before creating people or changing facts' );


	echo "Relative creation and stub checks passed.\n";
	// Linking an existing spouse must share the details and keep other marriages.
	$GLOBALS['people'] = array();
	$GLOBALS['meta'] = array();
	$partner = wp_insert_post( array( 'post_title' => 'Existing partner' ) );
	$other = wp_insert_post( array( 'post_title' => 'Earlier spouse' ) );
	Person::update( 'marriages', array( array( 'spouse' => $other, 'marriage_year' => '1980' ) ), $partner );
	submit_person( array( 'marriages' => array( array( 'spouse' => 'Existing partner', 'relationship_type' => 'partnership', 'marriage_year' => '2000', 'ended_reason' => 'separated' ) ) ) );
	$reverse = Person::field( 'marriages', $partner );
	check( count( $reverse ) === 2, 'Existing spouse gains reciprocal marriage without losing earlier marriage' );
	check( $reverse[0]['spouse'] === $other && $reverse[0]['marriage_year'] === '1980', 'Unrelated marriage details preserved' );
	check( $reverse[1]['spouse'] === 3 && $reverse[1]['relationship_type'] === 'partnership' && $reverse[1]['marriage_year'] === '2000' && $reverse[1]['ended_reason'] === 'separated', 'Existing spouse receives shared relationship details' );
	// Separate date fields can complete an existing record, never overwrite it.
	$GLOBALS['people'] = array();
	$GLOBALS['meta'] = array();
	$source = wp_insert_post( array( 'post_title' => 'Synthetic source' ) );
	$existing = wp_insert_post( array( 'post_title' => 'Synthetic partner' ) );
	Person::update( 'birth_date', '1923-05-06', $existing );
	check( is_wp_error( Editor::add_relative( $source, 'spouse', '#' . $existing, array( 'death' => '1900' ) ) ), 'Missing death cannot precede recorded birth' );
	check( ! Person::field( 'death_date', $existing ) && ! Person::field( 'marriages', $existing ), 'Invalid missing date leaves dates and relationships unchanged' );
	check( Editor::add_relative( $source, 'spouse', '#' . $existing, array( 'death' => '2000-10-12' ) ) === $existing, 'An editable missing death date completes the selected person' );
	check( Person::field( 'birth_date', $existing ) === '1923-05-06' && Person::field( 'death_date', $existing ) === '2000-10-12', 'Existing birth is preserved and exact death is recorded' );
	check( is_wp_error( Editor::add_relative( $source, 'spouse', '#' . $existing, array( 'birth' => '1924' ) ) ), 'Submitted conflicting known date is still rejected' );
	$death_only = Editor::add_relative( $source, 'spouse', 'Synthetic death only', array( 'birth' => '', 'death' => '1980' ) );
	check( ! is_wp_error( $death_only ) && ! Person::field( 'birth_date', $death_only ) && Person::field( 'death_date', $death_only ) === '1980-01-01', 'Separate fields allow a death year without inventing a birth date' );
	check( (bool) Person::field( 'exact_death_date_unknown', $death_only ), 'Death year retains year-only precision' );
	check( is_wp_error( Editor::parse_relative_years( array( 'birth' => '1923-2000' ) ) ), 'A single field must not contain a date range' );

}
