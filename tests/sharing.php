<?php
/** Run with php tests/sharing.php; selection has no WordPress dependencies. */
require_once __DIR__ . '/../src/Shared_View.php';

use Family_Wiki\Shared_View;

function check_shared_selection( $actual, $expected, $message ) {
	sort( $actual );
	if ( $actual !== $expected ) {
		throw new RuntimeException( $message . ': ' . json_encode( $actual ) );
	}
}

// 1 is the starting grandparent; 2 is their partner. 3/4 are their
// parents, 5 a sibling, 6 a niece, 7 a niece's partner. 8/9 belong
// exclusively to that partner's family and must not expand the selection.
$people = array(
	1 => array( 'parents' => array( 3, 4 ), 'children' => array( 10 ), 'partners' => array( array( 'id' => 2 ) ) ),
	2 => array( 'parents' => array(), 'children' => array( 10 ), 'partners' => array( array( 'id' => 1 ) ) ),
	3 => array( 'parents' => array( 11 ), 'children' => array( 1, 5 ), 'partners' => array( array( 'id' => 4 ) ) ),
	4 => array( 'parents' => array(), 'children' => array( 1, 5 ), 'partners' => array( array( 'id' => 3 ) ) ),
	5 => array( 'parents' => array( 3, 4 ), 'children' => array( 6 ), 'partners' => array() ),
	6 => array( 'parents' => array( 5 ), 'children' => array(), 'partners' => array( array( 'id' => 7 ) ) ),
	7 => array( 'parents' => array( 8 ), 'children' => array( 9 ), 'partners' => array( array( 'id' => 6 ) ) ),
	8 => array( 'parents' => array(), 'children' => array( 7 ), 'partners' => array() ),
	9 => array( 'parents' => array( 7 ), 'children' => array(), 'partners' => array() ),
	10 => array( 'parents' => array( 1, 2 ), 'children' => array(), 'partners' => array() ),
	11 => array( 'parents' => array(), 'children' => array( 3, 12 ), 'partners' => array() ),
	12 => array( 'parents' => array( 11 ), 'children' => array(), 'partners' => array() ),
);
check_shared_selection( Shared_View::select_people( $people, array( 1, 2 ), 1 ), array( 1, 2, 3, 4, 5, 6, 7, 10 ), 'One generation includes siblings, nieces and partners without expanding in-laws' );
check_shared_selection( Shared_View::select_people( $people, array( 1, 2 ), 2 ), array( 1, 2, 3, 4, 5, 6, 7, 10, 11, 12 ), 'Going upward another generation adds that ancestor and their other descendants' );
check_shared_selection( Shared_View::select_people( $people, array( 1, 2 ), 1, array( 5 ) ), array( 1, 2, 3, 4, 10 ), 'Excluding a sibling stops their descendant branch' );
check_shared_selection( Shared_View::select_people( $people, array( 1 ), 0 ), array( 1, 2, 10 ), 'Zero generations still includes descendants and partners' );
$share = array( 'roots' => array( 1 ), 'generations' => 1, 'excluded' => array( 5 ) );
check_shared_selection( Shared_View::selected_people( $people, $share ), array( 1, 2, 3, 4, 10 ), 'Older shares retain their rule-based scope until saved' );
$share['people'] = array( 1, 6 );
check_shared_selection( Shared_View::selected_people( $people, $share ), array( 1, 6 ), 'Saved checkbox selection does not silently re-include ancestors, descendants, or partners' );
$share['people'] = array();
check_shared_selection( Shared_View::selected_people( $people, $share ), array(), 'An empty explicit selection never falls back to broader branch rules' );
check_shared_selection( Shared_View::family_side( $people, 1, 3 ), array( 1, 2, 3, 4, 5, 6, 7, 10, 11, 12 ), 'A chosen parent includes their ancestors and cousins without following in-law ancestry' );
check_shared_selection( Shared_View::family_side( $people, 1, 4 ), array( 1, 2, 3, 4, 5, 6, 7, 10 ), 'The other parent does not bring in their partner’s ancestors or cousin branches' );
check_shared_selection( Shared_View::family_side( $people, 1, 8 ), array(), 'An unrelated person cannot become the selected parental side' );
if ( 7 !== Shared_View::origin( array( 'roots' => array() ), 7 ) || 1 !== Shared_View::origin( array( 'base_person' => 1, 'roots' => array( 3 ) ), 7 ) ) {
	throw new RuntimeException( 'New shares start from your person page; saved shares keep their explicit origin.' );
}
check_shared_selection( Shared_View::selection_branch( $people, 1, 'parents' ), array( 1, 3, 4, 11 ), 'Parent selection follows ancestors without adding descendants or partners' );
check_shared_selection( Shared_View::selection_branch( $people, 3, 'children' ), array( 1, 3, 5, 6, 10 ), 'Child selection follows every descendant branch' );
check_shared_selection( Shared_View::selection_branch( $people, 1, 'single' ), array( 1 ), 'Single selection affects only that person' );
$navigation_share = array( 'base_person' => 1, 'people' => array( 3, 4 ), 'roots' => array( 3 ) );
check_shared_selection( Shared_View::selected_people( $people, $navigation_share ), array( 3, 4 ), 'An unchecked base remains outside the shared scope' );
if ( 1 !== Shared_View::origin( $navigation_share ) || 3 !== Shared_View::shared_origin( $people, $navigation_share ) ) {
	throw new RuntimeException( 'The selector can use an unshared base while the shared view starts from a selected person.' );
}
// Password display is reversible without replacing the hash used for visitor login.
$share_secret = 'isolated-fixture-site-secret';
$share_password = "orchard river lantern ’ \"quoted\"";
$encrypted_password = Shared_View::encrypt_password( $share_password, $share_secret );
if ( false === $encrypted_password || $encrypted_password === $share_password || Shared_View::decrypt_password( $encrypted_password, $share_secret ) !== $share_password ) {
	throw new RuntimeException( 'A saved share password must be displayed exactly, including quotes and Unicode.' );
}
if ( '' !== Shared_View::decrypt_password( $encrypted_password, 'another-site-secret' ) || '' !== Shared_View::decrypt_password( '', $share_secret ) ) {
	throw new RuntimeException( 'Unavailable and legacy hash-only passwords must not be displayed as another value.' );
}
$overview_shares = array(
	'ancestors' => array( 'label' => 'Ancestors', 'base_person' => 1, 'people' => array( 3, 4 ), 'password_display' => $encrypted_password ),
	'children' => array( 'label' => 'Children', 'base_person' => 1, 'people' => array( 1, 10 ) ),
);
$overview_labels = array( 1 => 'Base person', 3 => 'Ancestor one', 4 => 'Ancestor two', 10 => 'Child' );
$overview_rows = Shared_View::overview_rows( $overview_shares, $people, $overview_labels, 'Base person' );
if ( array_column( $overview_rows, 'key' ) !== array( 'children' ) || $overview_rows[0]['people'] !== array( 1, 10 ) || $overview_rows[0]['matches'] !== array( 1 => 'Base person' ) ) {
	throw new RuntimeException( 'Person search must use saved membership, never an unchecked navigation origin.' );
}
if ( array() !== Shared_View::overview_rows( $overview_shares, $people, $overview_labels, 'Nobody' ) ) {
	throw new RuntimeException( 'An unmatched person query must return no shared views.' );
}
$overview_rows = Shared_View::overview_rows( $overview_shares, $people, $overview_labels );
if ( array_key_exists( 'password_display', $overview_rows[0] ) ) {
	throw new RuntimeException( 'Overview rows must not carry retrievable credentials.' );
}
$people[10]['children'] = array( 1 );
check_shared_selection( Shared_View::select_people( $people, array( 1 ), 0 ), array( 1, 2, 10 ), 'Cyclic genealogy terminates and does not duplicate people' );
if ( array( 'do_not_allow' ) !== Shared_View::read_only_caps( array( 'edit_pages' ) ) ) {
	throw new RuntimeException( 'Shared requests must deny capabilities even for multisite super administrators.' );
}
echo "Shared selection, overview, password display and read-only checks passed.\n";
