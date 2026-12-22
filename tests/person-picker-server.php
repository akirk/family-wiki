<?php
/** Synthetic HTTP fixture for the person-picker browser regression. */
if ( 'cli-server' !== PHP_SAPI ) {
	exit;
}
require __DIR__ . '/relative-fixture.php';
require __DIR__ . '/../src/Family_Graph.php';

$GLOBALS['people'] = array();
for ( $i = 1; $i <= 30; ++$i ) {
	wp_insert_post( array( 'post_title' => 'Synthetic Person ' . $i ) );
}
\Family_Wiki\Person::update( 'birth_date', '1900-06-15', 1 );
\Family_Wiki\Person::update( 'sex', 'Male', 1 );
\Family_Wiki\Person::update( 'birth_date', '1923-05-06', 2 );
\Family_Wiki\Person::update( 'death_date', '2000-10-12', 2 );
// Selecting this child gives a real relationship conflict on save.
\Family_Wiki\Person::update( 'father', 3, 2 );
\Family_Wiki\Person::update( 'birth_date', '1940-01-01', 4 );
\Family_Wiki\Person::update( 'exact_birth_date_unknown', true, 4 );

$path = parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH );
$assets = array( '/person-search.js', '/family-entry.js', '/tree.css', '/app.css' );
if ( in_array( $path, $assets, true ) ) {
	header( 'Content-Type: ' . ( '.css' === substr( $path, -4 ) ? 'text/css' : 'application/javascript' ) );
	readfile( __DIR__ . '/../assets' . $path );
	exit;
}
if ( '/search' === $path ) {
	header( 'Content-Type: application/json' );
	echo json_encode( ( new \Family_Wiki\Editor() )->search_relatives( array(
		'search' => $_GET['search'], 'exclude' => (int) ( $_GET['exclude'] ?? 0 ),
		'relationship' => $_GET['relationship'] ?? '', 'birth_date' => $_GET['birth_date'] ?? '',
	) ) );
	exit;
}
if ( 'POST' === $_SERVER['REQUEST_METHOD'] ) {
	header( 'Content-Type: application/json' );
	try {
		( new \Family_Wiki\Editor() )->maybe_add_relative();
	} catch ( Json_Response $result ) {
		echo json_encode( array( 'success' => true, 'data' => $result->data ) );
	}
	exit;
}
?>
<!doctype html><html><head><link rel="stylesheet" href="/app.css"><link rel="stylesheet" href="/tree.css"></head><body>
<form class="familypedia-form" data-family-entry data-empty="Empty" data-partial="Review" data-failed="Failed" data-saving="Saving" data-saved="Saved">
	<input type="hidden" name="familypedia_action" value="familypedia_add_relative">
	<input type="hidden" name="person_id" value="1">
	<datalist id="relative-people" data-person-search="/search" data-person-exclude="1" data-person-birth="1900-06-15" data-person-nonce="fixture" data-person-error="Search failed"></datalist>
	<?php echo \Family_Wiki\Family_Graph::render( 1, true ); ?>
	<p data-family-status></p><button type="submit">Save</button>
</form>
<script src="/person-search.js"></script><script src="/family-entry.js"></script></body></html>
