<?php
/** Run with php tests/my-person.php; uses the existing isolated person fixture. */
require __DIR__ . '/relative-fixture.php';
require __DIR__ . '/../src/Reunion.php';
require __DIR__ . '/../src/Interview.php';
require __DIR__ . '/../src/My_Person.php';

use Family_Wiki\My_Person;
use Family_Wiki\Person;

$GLOBALS['people'] = array();
$me = wp_insert_post( array( 'post_title' => 'Me' ) );
$parent = wp_insert_post( array( 'post_title' => 'Parent' ) );
$aunt = wp_insert_post( array( 'post_title' => 'Aunt' ) );
$cousin = wp_insert_post( array( 'post_title' => 'Cousin' ) );
$partner = wp_insert_post( array( 'post_title' => 'Partner' ) );
$stranger = wp_insert_post( array( 'post_title' => 'Unconnected person' ) );
Person::update( 'father', $parent, $me );
Person::update( 'siblings', array( $aunt ), $parent );
Person::update( 'mother', $aunt, $cousin );
Person::update( 'marriages', array( array( 'spouse' => $partner, 'relationship_type' => 'partnership' ) ), $cousin );

// A one-sided relationship record supplies the status in either direction.
check( My_Person::description( My_Person::connection( $cousin, $partner ) ) === 'Your partner', 'Ongoing partnership has a concise label' );
foreach ( array( array( 'ended_reason' => 'divorced' ), array( 'ended_reason' => 'separated' ), array( 'ended_year' => '2020' ), array( 'ended_date' => '2020-06-01' ) ) as $ending ) {
	Person::update( 'marriages', array( array_merge( array( 'spouse' => $partner ), $ending ) ), $cousin );
	check( My_Person::description( My_Person::connection( $partner, $cousin ) ) === 'Your former partner', 'Ended relationship is recognized from the other person’s record' );
	check( My_Person::description( My_Person::connection( $cousin, $partner ), true ) === 'You are their former partner', 'Reverse perspective also describes a former partner' );
}
Person::update( 'marriages', array( array( 'spouse' => $partner, 'ended_reason' => 'widowed', 'ended_year' => '2020' ) ), $cousin );
check( My_Person::description( My_Person::connection( $cousin, $partner ) ) === 'Your partner', 'Widowhood is not described as a former partnership' );
Person::update( 'marriages', array( array( 'spouse' => $partner, 'ended_reason' => 'divorced' ), array( 'spouse' => $partner ) ), $cousin );
check( My_Person::description( My_Person::connection( $cousin, $partner ) ) === 'Your partner', 'An ongoing renewed relationship takes precedence over its earlier ending' );
Person::update( 'marriages', array( array( 'spouse' => $partner, 'relationship_type' => 'partnership' ) ), $cousin );

check( My_Person::connection_url( $me, $cousin ) === 'https://example.org/familypedia/interactive-tree/cousin/#related/1/4', 'Fact-box link opens the existing tree relationship view with both people selected' );
check( My_Person::connection_url( $me, 9999 ) === '', 'No tree link is offered for a missing person' );
$path = My_Person::connection( $me, $cousin );
check( array_column( $path, 'id' ) === array( $me, $parent, $aunt, $cousin ), 'Cousin connection follows recorded family links' );
check( array_column( $path, 'relationship' ) === array( '', 'parent', 'sibling', 'child' ), 'Each step describes its direction from the viewer' );
check( My_Person::description( $path ) === 'Your first cousin', 'Cousin path has a useful summary' );
check( array_column( My_Person::connection( $partner, $me ), 'id' ) === array( $partner, $cousin, $aunt, $parent, $me ), 'One-sided parent, sibling and unmarried partner records work in reverse' );
check( My_Person::connection( $me, $stranger ) === array(), 'Disconnected people return no connection despite graph cycles' );

$cousin_child = wp_insert_post( array( 'post_title' => 'Cousin’s child' ) );
Person::update( 'mother', $cousin, $cousin_child );
$removed_path = My_Person::connection( $me, $cousin_child );
check( My_Person::description( $removed_path ) === 'Your first cousin once removed', 'Cousin’s child is described as a first cousin once removed' );
check( My_Person::description( My_Person::reverse_connection( $removed_path ) ) === 'Your first cousin once removed', 'Removal works in both generation directions' );
Person::update( 'sex', 'Female', $cousin_child );
check( My_Person::description( My_Person::reverse_connection( $removed_path ), true ) === 'You are her first cousin once removed', 'Removed cousin summary supports the reversed perspective' );

// The label must use the destination person's sex, including on reverse paths.
Person::update( 'sex', 'Female', $me );
foreach ( array(
	array( 'Male', 'Your father', 'Your uncle', 'You are his daughter' ),
	array( 'Female', 'Your mother', 'Your aunt', 'You are her daughter' ),
	array( 'Unknown', 'Your parent', 'Your aunt or uncle', 'You are their daughter' ),
) as $case ) {
	Person::update( 'sex', $case[0], $parent );
	Person::update( 'sex', $case[0], $aunt );
	check( My_Person::description( My_Person::connection( $me, $parent ) ) === $case[1], 'Parent label uses recorded sex with a neutral fallback' );
	check( My_Person::description( My_Person::connection( $me, $aunt ) ) === $case[2], 'Aunt or uncle label uses the destination person’s sex' );
	check( My_Person::description( My_Person::reverse_connection( My_Person::connection( $me, $parent ) ), true ) === $case[3], 'Swapping perspective uses the viewer’s sex for the relationship and the other person’s sex for the pronoun' );
	check( My_Person::description( My_Person::connection( $parent, $me ) ) === 'Your daughter', 'Reverse connection uses the child’s sex rather than the parent’s' );
	check( My_Person::description( My_Person::connection( $aunt, $me ) ) === 'Your niece', 'Reverse avuncular connection uses the niece’s sex' );
}

Person::update( 'spouse', array( $partner ), $me );
check( My_Person::connection( $me, $partner ) === array( array( 'id' => $me, 'relationship' => '' ), array( 'id' => $partner, 'relationship' => 'partner' ) ), 'Shortest path wins over a longer connection' );
$GLOBALS['people'][$aunt]->post_status = 'draft';
check( My_Person::connection( $me, $aunt ) === array(), 'Unpublished targets are excluded' );
Person::update( 'spouse', array(), $me );
check( My_Person::connection( $me, $cousin ) === array(), 'Unpublished people cannot be used as intermediate steps' );
$GLOBALS['people'][$aunt]->post_status = 'publish';
update_post_meta( $aunt, '_familypedia_page', true );
check( My_Person::connection( $me, $cousin ) === array(), 'Wiki pages cannot connect otherwise separate people' );
echo "Personal relationship checks passed.\n";
