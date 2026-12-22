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
$assets = array( '/person-search.js', '/family-entry.js', '/sharing.js', '/sharing-overview.js', '/settings.css', '/interactive-tree.js', '/related-model.js', '/related-view.js', '/lib/agentree/agentree.js', '/lib/agentree/fan.js', '/tree.css', '/app.css' );
if ( in_array( $path, $assets, true ) ) {
	header( 'Content-Type: ' . ( '.css' === substr( $path, -4 ) ? 'text/css' : 'application/javascript' ) );
	readfile( __DIR__ . '/../assets' . $path );
	exit;
}
if ( in_array( $path, array( '/sharing', '/sharing/new', '/sharing/demo/edit', '/sharing/selection' ), true ) ) {
	require_once __DIR__ . '/../src/Shared_View.php';
	\Family_Wiki\Person::update( 'father', 5, 1 );
	\Family_Wiki\Person::update( 'mother', 2, 1 );
	\Family_Wiki\Person::update( 'father', 1, 3 );
	$GLOBALS['fixture_tree'] = array(
		1 => array( 'parents' => array( 5, 2 ), 'children' => array( 3, 4 ), 'partners' => array() ),
		2 => array( 'parents' => array(), 'children' => array( 1 ), 'partners' => array( array( 'id' => 5 ) ) ),
		3 => array( 'parents' => array( 1 ), 'children' => array(), 'partners' => array() ),
		4 => array( 'parents' => array( 1 ), 'children' => array(), 'partners' => array() ),
		5 => array( 'parents' => array(), 'children' => array( 1, 6 ), 'partners' => array( array( 'id' => 2 ) ) ),
		6 => array( 'parents' => array( 5 ), 'children' => array(), 'partners' => array() ),
	);
	$fixture_password = 'orchard river lantern';
	$fixture_shares = array(
		'demo' => array( 'label' => 'First family', 'base_person' => 1, 'people' => array( 1, 3 ), 'password_display' => \Family_Wiki\Shared_View::encrypt_password( $fixture_password, 'fixture-site-secret' ) ),
		'other' => array( 'label' => 'Other family', 'base_person' => 1, 'people' => array( 5, 6 ) ),
	);
	if ( '/sharing' === $path && isset( $_POST['copy_share'] ) ) {
		header( 'Content-Type: application/json' );
		if ( 'fixture' !== ( $_POST['_wpnonce'] ?? '' ) ) {
			http_response_code( 403 );
			echo json_encode( array( 'success' => false, 'data' => array( 'message' => 'Invalid nonce' ) ) );
		} else {
			$fixture_copy_key = $_POST['share_key'] ?? '';
			$fixture_copy_password = \Family_Wiki\Shared_View::decrypt_password( $fixture_shares[ $fixture_copy_key ]['password_display'] ?? '', 'fixture-site-secret' );
			echo json_encode( array( 'success' => true, 'data' => array( 'password' => $fixture_copy_password ) ) );
		}
		exit;
	}
	if ( '/sharing' === $path ) {
		define( 'ABSPATH', __DIR__ . '/' );
		$familypedia_query = isset( $_GET['q'] ) ? (string) $_GET['q'] : '';
		$fixture_labels = \Family_Wiki\Shared_View::person_choices();
		$familypedia_sharing_rows = \Family_Wiki\Shared_View::overview_rows( $fixture_shares, $GLOBALS['fixture_tree'], $fixture_labels, $familypedia_query );
		?><!doctype html><html><head><link rel="stylesheet" href="/app.css"><link rel="stylesheet" href="/settings.css"></head><body class="familypedia">
		<div class="familypedia-page"><main class="familypedia-main">
		<form class="familypedia-sharing-search" method="get" action="/sharing"><label for="sharing-person">Find shares containing a person</label><div><input type="search" id="sharing-person" name="q" list="sharing-people" value="<?php echo esc_attr( $familypedia_query ); ?>"><button type="submit">Search</button></div>
		<datalist id="sharing-people"><?php foreach ( $fixture_labels as $id => $label ) { ?><option value="<?php echo esc_attr( $label ); ?>" data-person-id="<?php echo $id; ?>"></option><?php } ?></datalist></form>
		<div data-sharing-overview data-copy-url="/sharing" data-copy-nonce="fixture" data-copy-label="Copy password" data-copied="Copied" data-copy-loading="Copying" data-copy-error="Copy failed" data-copy-manual="Copy this password:">
		<?php require __DIR__ . '/../templates/partials/sharing-table.php'; ?>
		</div></main></div><script src="/sharing-overview.js"></script>
		</body></html><?php
		exit;
	}
	$fixture_selected = '/sharing/demo/edit' === $path ? $fixture_shares['demo']['people'] : array();
	$fixture_current_password = '/sharing/demo/edit' === $path ? \Family_Wiki\Shared_View::decrypt_password( $fixture_shares['demo']['password_display'], 'fixture-site-secret' ) : '';
	$outline = static function ( $selected, $origin ) {
		$seen = array();
		$render = static function ( $id ) use ( &$render, &$seen, $selected ) {
			if ( isset( $seen[ $id ] ) ) { return '<li><span class="familypedia-sharing-row" data-sharing-row data-person-id="' . $id . '" data-person-label="' . esc_attr( \Family_Wiki\Editor::label_for( $id ) ) . '">' . esc_html( \Family_Wiki\Editor::label_for( $id ) ) . ' (see above)</span></li>'; }
			$seen[ $id ] = true;
			$label = esc_attr( \Family_Wiki\Editor::label_for( $id ) );
			$html = '<li><span class="familypedia-sharing-row" data-sharing-row data-person-id="' . $id . '" data-person-label="' . $label . '"><label><input name="people[]" type="checkbox" value="' . $id . '"' . ( in_array( $id, $selected, true ) ? ' checked' : '' ) . '>' . $label . '</label></span>';
			$children = '';
			foreach ( $GLOBALS['fixture_tree'][ $id ]['parents'] as $parent ) { $children .= $render( $parent ); }
			return $html . ( $children ? '<ul>' . $children . '</ul>' : '' ) . '</li>';
		};
		$html = '';
		foreach ( array_unique( array_merge( array( $origin ), array_keys( $GLOBALS['fixture_tree'] ) ) ) as $id ) { $html .= $render( $id ); }
		return '<div class="familypedia-tree--checkboxes"><ul class="familypedia-tree__list">' . $html . '</ul></div>';
	};
	if ( '/sharing/selection' === $path ) {
		header( 'Content-Type: application/json' );
		$request = json_decode( file_get_contents( 'php://input' ), true );
		if ( isset( $request['person_id'] ) ) {
			echo json_encode( \Family_Wiki\Shared_View::selection_branch( $GLOBALS['fixture_tree'], (int) $request['person_id'], $request['mode'] ) );
			exit;
		}
		$origin = (int) $request['base_person'];
		$ids = \Family_Wiki\Shared_View::selected_people( $GLOBALS['fixture_tree'], array( 'people' => $request['people'] ) );
		if ( isset( $_GET['fail'] ) || ! isset( $GLOBALS['fixture_tree'][ $origin ] ) ) {
			http_response_code( 400 );
			echo json_encode( array( 'message' => 'Selection failed' ) );
		} else {
			echo json_encode( array( 'people' => $ids, 'origin' => $origin, 'outline' => $outline( $ids, $origin ) ) );
		}
		exit;
	}
	?>
	<!doctype html><html><head><link rel="stylesheet" href="/app.css"><link rel="stylesheet" href="/tree.css"><link rel="stylesheet" href="/settings.css"></head><body class="familypedia">
	<form data-sharing-selection data-selection-url="/sharing/selection" data-selection-nonce="fixture" data-selection-count="%d people selected to share" data-selection-one="%d person selected to share" data-selection-loading="Updating" data-selection-error="Selection failed" data-selection-required="Select at least one person to share.">
		<select name="base_person" required>
			<?php foreach ( array_keys( $GLOBALS['fixture_tree'] ) as $id ) : ?>
				<option value="<?php echo $id; ?>" <?php selected( $id, \Family_Wiki\Shared_View::origin( array( 'roots' => array() ), 1 ) ); ?>><?php echo \Family_Wiki\Editor::label_for( $id ); ?></option>
			<?php endforeach; ?>
		</select>
		<div class="familypedia-sharing-tools" data-sharing-tools data-actions="Selection actions" data-add-children="Add all children and beyond" data-remove-children="Remove all children and beyond" data-add-parents="Add parents and beyond" data-remove-parents="Remove parents and beyond" data-collapse="Collapse branch" data-expand="Expand branch">
			<input type="checkbox" data-sharing-only>
			<input type="search" data-sharing-filter>
			<button type="button" data-sharing-undo disabled>Undo</button>
		</div>
		<div data-sharing-outline><?php echo $outline( $fixture_selected, 1 ); ?></div>
		<p data-sharing-empty hidden>No matching people.</p><p data-sharing-count>0 people selected to share</p><p data-sharing-status role="status"></p>
		<section class="familypedia-sharing-preview">
			<p data-sharing-preview-empty>Select people above to preview their tree.</p>
			<div data-sharing-preview-tree hidden>
				<?php
				$data = array();
				foreach ( $GLOBALS['fixture_tree'] as $id => $person ) {
					$data[ $id ] = array_merge( $person, array(
						'title' => get_the_title( $id ), 'picker_label' => \Family_Wiki\Editor::label_for( $id ),
						'years' => '', 'sex' => '', 'story' => '', 'url' => '/person/' . $id, 'tree_url' => '/tree/' . $id,
						'partners' => array_column( $person['partners'], 'id' ), 'relationships' => $person['partners'],
					) );
				}
				?>
				<div class="familypedia-explorer" data-tree-explorer data-tree-preview="true" data-root="1" data-mode="parents">
					<script type="application/json" data-tree-data><?php echo json_encode( $data ); ?></script>
					<div class="familypedia-explorer__tools" hidden>
						<select data-tree-view><option value="cards">Cards</option><option value="fan">Fan</option></select>
						<select data-tree-search><option value="">Find person</option></select>
						<div class="familypedia-explorer__zoom"><button type="button" data-tree-zoom="-1">−</button><button type="button" data-tree-zoom="1">+</button></div>
						<button type="button" data-tree-related>Related</button><button type="button" data-tree-reset>Reset</button>
					</div>
					<div class="familypedia-explorer__body" hidden>
						<div class="familypedia-explorer__display-controls"><button type="button" data-tree-toggle-tools data-show="Show controls" data-hide="Hide controls">Tools</button><button type="button" data-tree-fullscreen data-enter="Fullscreen" data-exit="Exit"><svg><path data-tree-fullscreen-icon></path></svg></button></div>
						<div class="familypedia-explorer__viewport"><div class="familypedia-explorer__canvas"></div></div><aside class="familypedia-explorer__details" hidden></aside>
					</div>
					<template data-tree-labels data-close="Close" data-center="Center tree here" data-open="Read profile" data-story="Story" data-family="Family" data-parents="Parents" data-children="Children" data-partners="Partners" data-unknown="Unknown parent"></template>
					<div data-tree-fallback>Tree</div>
				</div>
			</div>
		</section>
		<div class="familypedia-settings__fields familypedia-sharing-details"><div class="familypedia-settings__field">
			<label for="fixture-share-password">Password</label>
			<div class="familypedia-sharing-password">
				<input type="text" id="fixture-share-password" name="share_password" value="<?php echo esc_attr( $fixture_current_password ); ?>" autocomplete="new-password" spellcheck="false" required>
				<button type="button" class="familypedia-button" data-sharing-password-toggle data-show="Show" data-hide="Hide" data-show-label="Show password" data-hide-label="Hide password" hidden>Hide</button>
			</div>
			<div class="familypedia-sharing-password-feedback" data-sharing-password-feedback data-short="Short — try several unrelated words (15+ characters)." data-long="Good length — prefer several unrelated words.">
				<progress data-sharing-password-length max="24" value="0" aria-label="Password length" hidden></progress>
				<p class="familypedia-settings__help" data-sharing-password-hint aria-live="polite">Try several unrelated words (15+ characters).</p>
			</div>
		</div></div><button type="submit">Save</button>
		<?php if ( '/sharing/demo/edit' === $path ) { ?><button type="submit" name="delete_share" value="1" formnovalidate>Delete shared view</button><?php } ?>
	</form>
	<script src="/lib/agentree/agentree.js"></script><script src="/related-model.js"></script><script src="/related-view.js"></script><script src="/lib/agentree/fan.js"></script><script src="/interactive-tree.js"></script><script src="/sharing.js"></script></body></html>
	<?php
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
