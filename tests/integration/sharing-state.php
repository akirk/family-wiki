<?php
/**
 * Exercise sharing persistence with real WordPress options and admin requests.
 *
 * Run only in the disposable WordPress site created by the Tests workflow.
 */
if ( '1' !== getenv( 'FAMILYPEDIA_ISOLATED_TESTS' ) || ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	throw new RuntimeException( 'This test requires an explicitly isolated WordPress site.' );
}
if ( ! class_exists( Family_Wiki\Shared_View::class ) ) {
	require_once dirname( __DIR__, 2 ) . '/vendor/autoload.php';
}

$share = array( 'password' => 'isolated-sharing-state-fixture', 'people' => array( 1 ) );
$session = array( 'key' => 'fixture', 'password' => $share['password'] );
$operation = $args[0] ?? '';

switch ( $operation ) {
	case 'setup':
		delete_option( Family_Wiki\Shared_View::ENABLED_OPTION );
		update_option( Family_Wiki\Shared_View::OPTION, array( 'fixture' => $share ) );
		if ( ! Family_Wiki\Shared_View::valid_session( $session, 'fixture', $share ) ) {
			throw new RuntimeException( 'Sharing must start enabled when its option has never been saved.' );
		}
		break;
	case 'pause':
	case 'resume':
		$_POST = array(
			'familypedia_manage_share' => '1',
			'sharing_enabled' => 'pause' === $operation ? '0' : '1',
		);
		$_REQUEST['_wpnonce'] = wp_create_nonce( 'familypedia_manage_share' );
		$sharing = new Family_Wiki\Shared_View();
		$sharing->save();
		throw new RuntimeException( 'The sharing handler must redirect after saving.' );
	case 'assert-paused':
		if ( Family_Wiki\Shared_View::is_enabled() || Family_Wiki\Shared_View::valid_session( $session, 'fixture', $share ) ) {
			throw new RuntimeException( 'The first pause must persist and reject an existing visitor session on the next request.' );
		}
		wp_set_current_user( 0 );
		$_SERVER['REQUEST_URI'] = '/familypedia/';
		$sharing = new Family_Wiki\Shared_View();
		if ( Family_Wiki\Shared_View::is_request() || false !== has_action( 'wp_app_before_access_check', array( Family_Wiki\Shared_View::class, 'dispatch' ) ) ) {
			throw new RuntimeException( 'Paused sharing must leave routing to wp-app without installing the shared dispatcher.' );
		}
		break;
	case 'setup-landing':
		update_option( 'blog_public', -1 );
		update_option( Family_Wiki\Shared_View::ENABLED_OPTION, '0', false );
		update_option( WpApp\Settings::OPTION, WpApp\Settings::sanitize_settings( array( 'login_behavior' => 'landing' ) ) );
		break;
	case 'enable-landing':
		update_option( Family_Wiki\Shared_View::ENABLED_OPTION, '1', false );
		break;
	case 'assert-sharing-form':
		$response = wp_remote_get( 'http://localhost:8888/familypedia/', array( 'redirection' => 0 ) );
		$html = wp_remote_retrieve_body( $response );
		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) || false === strpos( $html, 'wp-app-login-intro' ) || false === strpos( $html, 'name="familypedia_share_password"' ) ) {
			throw new RuntimeException( 'Enabled sharing must add its password form inside the native wp-app snippet page.' );
		}
		if ( false !== strpos( $html, 'class="familypedia-page"' ) || false !== strpos( $html, 'familypedia-app-css' ) ) {
			throw new RuntimeException( 'The snippet page must use the theme presentation, not Familypedia layout or styles.' );
		}
		if ( preg_match( '/<(?:div|nav)[^>]+(?:id="wpadminbar"|class="[^"]*wp-app-masterbar\b)/', $html ) ) {
			throw new RuntimeException( 'The logged-out snippet page must not display a masterbar before sharing authentication.' );
		}
		break;
	case 'assert-expired-form':
		$response = wp_remote_post(
			'http://localhost:8888/familypedia/',
			array( 'redirection' => 0, 'body' => array( 'familypedia_share_password' => 'retry-fixture', '_wpnonce' => 'expired-form-fixture' ) )
		);
		$html = wp_remote_retrieve_body( $response );
		if ( 200 !== wp_remote_retrieve_response_code( $response ) || false === strpos( $html, 'This page has expired. Please enter the password again.' ) || ! preg_match( '/name="_wpnonce" value="([^"]+)"/', $html, $nonce ) || ! wp_verify_nonce( $nonce[1], Family_Wiki\Shared_View::ACCESS_NONCE ) ) {
			throw new RuntimeException( 'An expired password form must render a clear retry message and a fresh valid form instead of the WordPress error page.' );
		}
		$response = wp_remote_post(
			'http://localhost:8888/familypedia/',
			array( 'redirection' => 0, 'body' => array( 'familypedia_share_password' => 'retry-fixture', '_wpnonce' => $nonce[1] ) )
		);
		if ( 200 !== wp_remote_retrieve_response_code( $response ) || false === strpos( wp_remote_retrieve_body( $response ), 'Unable to open this view.' ) || false !== strpos( wp_remote_retrieve_body( $response ), 'This page has expired. Please enter the password again.' ) ) {
			throw new RuntimeException( 'The fresh form must allow the visitor to retry normal password verification.' );
		}
		break;
	case 'assert-shared-menu':
		wp_set_current_user( 0 );
		$_SERVER['REQUEST_URI'] = '/familypedia/';
		$_COOKIE[ Family_Wiki\Shared_View::COOKIE ] = 'isolated-shared-menu-session';
		set_transient( 'fw_share_session_' . wp_hash( 'isolated-shared-menu-session' ), $session, 60 );
		$sharing = new Family_Wiki\Shared_View();
		$sharing->authenticate();
		require_once ABSPATH . WPINC . '/class-wp-admin-bar.php';
		$bar = new WP_Admin_Bar();
		Family_Wiki\Shared_View::shared_masterbar( $bar );
		$tree = $bar->get_node( 'familypedia-shared-interactive-tree' );
		$close = $bar->get_node( 'familypedia-shared-close' );
		if ( ! $tree || ! $close || false === strpos( $tree->meta['class'], 'wp-app-menu-separator-before' ) || false === strpos( $close->meta['class'], 'wp-app-menu-separator-before' ) ) {
			throw new RuntimeException( 'Shared menu links must separate the tree and closing action into visual groups.' );
		}
		break;
	case 'assert-shared-identity':
		$first = wp_insert_post( array( 'post_type' => Family_Wiki\Person::POST_TYPE, 'post_status' => 'publish', 'post_title' => 'Shared child' ) );
		$second = wp_insert_post( array( 'post_type' => Family_Wiki\Person::POST_TYPE, 'post_status' => 'publish', 'post_title' => 'Shared parent' ) );
		$outside = wp_insert_post( array( 'post_type' => Family_Wiki\Person::POST_TYPE, 'post_status' => 'publish', 'post_title' => 'Outside person' ) );
		Family_Wiki\Person::update( 'father', $second, $first );
		$share['people'] = array( $first, $second );
		update_option( Family_Wiki\Shared_View::OPTION, array( 'fixture' => $share ) );
		Family_Wiki\Tree::flush_cache();
		$admin = get_user_by( 'login', 'admin' );
		update_user_option( $admin->ID, Family_Wiki\My_Person::OPTION, $first );
		require_once ABSPATH . WPINC . '/class-wp-http-cookie.php';
		$cookies = array();
		foreach ( array( 'visitor-a', 'visitor-b' ) as $visitor ) {
			set_transient( 'fw_share_session_' . wp_hash( $visitor ), $session, 60 );
			$cookies[ $visitor ] = array( new WP_Http_Cookie( array( 'name' => Family_Wiki\Shared_View::COOKIE, 'value' => $visitor ) ) );
		}
		$get_page = function ( $id, $visitor ) use ( $cookies ) {
			$response = wp_remote_get( Family_Wiki\Person::url( $id ), array( 'cookies' => $cookies[ $visitor ], 'redirection' => 0 ) );
			if ( 200 !== wp_remote_retrieve_response_code( $response ) ) {
				throw new RuntimeException( 'A shared person page must remain readable.' );
			}
			$html = wp_remote_retrieve_body( $response );
			if ( false === strpos( $html, 'id="wpadminbar"' ) ) {
				throw new RuntimeException( 'Authenticated shared pages must retain their masterbar.' );
			}
			return $html;
		};
		$choose = function ( $id, $remove = false ) use ( $cookies, $get_page ) {
			$html = $get_page( $id, 'visitor-a' );
			if ( ! preg_match( '/<form class="familypedia-identity-form"[^>]*>(.*?)<\/form>/s', $html, $form ) || ! preg_match( '/name="_wpnonce" value="([^"]+)"/', $form[1], $nonce ) ) {
				throw new RuntimeException( 'Shared visitors must be offered a nonce-protected identity action.' );
			}
			$response = wp_remote_post( Family_Wiki\Person::url( $id ), array( 'redirection' => 0, 'cookies' => $cookies['visitor-a'], 'body' => array( 'familypedia_action' => Family_Wiki\My_Person::ACTION, 'person_id' => $id, '_wpnonce' => $nonce[1], 'remove_identity' => $remove ? '1' : '' ) ) );
			if ( 302 !== wp_remote_retrieve_response_code( $response ) ) {
				throw new RuntimeException( 'A shared visitor must be able to choose or clear a temporary viewpoint.' );
			}
		};
		$choose( $first );
		if ( false === strpos( $get_page( $second, 'visitor-a' ), 'Your parent' ) || false !== strpos( $get_page( $second, 'visitor-b' ), 'data-relationship-summary' ) ) {
			throw new RuntimeException( 'Relationships must use the chosen shared viewpoint and stay isolated between visitors.' );
		}
		$choose( $second );
		$response = wp_remote_post( Family_Wiki\Person::url( $first ), array( 'redirection' => 0, 'cookies' => $cookies['visitor-a'], 'body' => array( 'familypedia_action' => Family_Wiki\My_Person::ACTION, 'person_id' => $outside, '_wpnonce' => wp_create_nonce( Family_Wiki\My_Person::ACTION . '_' . $outside ) ) ) );
		if ( 403 !== wp_remote_retrieve_response_code( $response ) || false === strpos( $get_page( $second, 'visitor-a' ), 'familypedia-you-badge' ) ) {
			throw new RuntimeException( 'Choosing someone outside the share must fail without changing the existing viewpoint.' );
		}
		$choose( $second, true );
		if ( false !== strpos( $get_page( $second, 'visitor-a' ), 'familypedia-you-badge' ) || (int) get_user_option( Family_Wiki\My_Person::OPTION, $admin->ID ) !== $first ) {
			throw new RuntimeException( 'Clearing the shared viewpoint must not change the account identity.' );
		}
		$choose( $first );
		$response = wp_remote_post( Family_Wiki\Person::url( $first ), array( 'redirection' => 0, 'cookies' => $cookies['visitor-a'], 'body' => array( 'familypedia_share_logout' => '1', '_wpnonce' => wp_create_nonce( 'familypedia_share_logout_fixture' ) ) ) );
		if ( 302 !== wp_remote_retrieve_response_code( $response ) || false !== get_transient( 'fw_share_person_' . wp_hash( 'visitor-a' ) ) ) {
			throw new RuntimeException( 'Closing the shared view must discard its temporary identity.' );
		}
		$response = wp_remote_get( Family_Wiki\Shared_View::public_url(), array( 'redirection' => 0, 'cookies' => $cookies['visitor-a'] ) );
		if ( preg_match( '/<(?:div|nav)[^>]+(?:id="wpadminbar"|class="[^"]*wp-app-masterbar\b)/', wp_remote_retrieve_body( $response ) ) ) {
			throw new RuntimeException( 'Closing the shared view must hide its masterbar again.' );
		}
		break;
	case 'assert-person-read-permissions':
		$contact = '<!-- wp:family-wiki/contact --><div class="wp-block-family-wiki-contact"><p>Private contact fixture</p></div><!-- /wp:family-wiki/contact -->';
		$allowed = wp_insert_post( array( 'post_type' => Family_Wiki\Person::POST_TYPE, 'post_status' => 'publish', 'post_title' => 'Readable person', 'post_content' => $contact ) );
		$excluded = wp_insert_post( array( 'post_type' => Family_Wiki\Person::POST_TYPE, 'post_status' => 'publish', 'post_title' => 'Excluded person', 'post_content' => $contact ) );
		$ordinary = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'Ordinary public post' ) );
		foreach ( array( $allowed, $excluded ) as $id ) {
			Family_Wiki\Person::update( 'birth_date', '2000-' . wp_date( 'm-d' ), $id );
			Family_Wiki\Person::update( 'alive', true, $id );
		}
		$subscriber = wp_insert_user( array( 'user_login' => 'read-cap-subscriber', 'user_pass' => 'isolated-user-password', 'role' => 'subscriber' ) );
		$editor = wp_insert_user( array( 'user_login' => 'read-cap-editor', 'user_pass' => 'isolated-user-password', 'role' => 'editor' ) );
		if ( ! user_can( $editor, 'read_post', $allowed ) || user_can( $subscriber, 'read_post', $allowed ) || current_user_can( 'read_post', $allowed ) || ! user_can( $subscriber, 'read_post', $ordinary ) ) {
			throw new RuntimeException( 'Person read permissions must require app access outside sharing and leave ordinary posts unchanged.' );
		}
		// Warm the date list as an editor before entering the restricted share.
		wp_set_current_user( $editor );
		Family_Wiki\Highlights::upcoming_birthdays( array() );
		wp_set_current_user( 0 );
		$share['people'] = array( $allowed );
		update_option( Family_Wiki\Shared_View::OPTION, array( 'fixture' => $share ) );
		Family_Wiki\Tree::flush_cache();
		wp_set_current_user( 0 );
		$_SERVER['REQUEST_URI'] = '/familypedia/';
		$_COOKIE[ Family_Wiki\Shared_View::COOKIE ] = 'isolated-read-cap-session';
		set_transient( 'fw_share_session_' . wp_hash( 'isolated-read-cap-session' ), $session, 60 );
		$sharing = new Family_Wiki\Shared_View();
		$sharing->authenticate();
		if ( ! current_user_can( 'read_post', $allowed ) || current_user_can( 'read_post', $excluded ) || current_user_can( 'edit_post', $allowed ) || current_user_can( 'delete_post', $allowed ) || user_can( $editor, 'read_post', $allowed ) ) {
			throw new RuntimeException( 'Shared read_post must grant only this visitor the selected posts while retaining read-only access.' );
		}
		$block_data = parse_blocks( $contact )[0];
		foreach ( array( $allowed => true, $excluded => false ) as $id => $readable ) {
			$block = new WP_Block( $block_data, array( 'postId' => $id ) );
			if ( ( '' !== $block->render() ) !== $readable ) {
				throw new RuntimeException( 'Contact rendering must use the block person context and its read_post permission.' );
			}
		}
		if ( array( $allowed ) !== array_map( function ( $entry ) { return $entry['person']->ID; }, Family_Wiki\Contact::entries() ) ) {
			throw new RuntimeException( 'The contact directory must render only readable people using each entry context.' );
		}
		$rejected = Family_Wiki\Shared_View::selection( array( 'base_person' => $allowed, 'side' => 'paternal' ) );
		if ( ! is_wp_error( $rejected ) || 'invalid_selection_request' !== $rejected->get_error_code() ) {
			throw new RuntimeException( 'Retired editor request formats must return a clear error without changing the saved selection.' );
		}
		$legacy_token = 'isolated-legacy-link-session';
		set_transient( 'fw_share_session_' . wp_hash( $legacy_token ), $session, 60 );
		$legacy_cookie = new WP_Http_Cookie( array( 'name' => 'familypedia_share_fixture', 'value' => $legacy_token ) );
		$response = wp_remote_get( Family_Wiki\Shared_View::public_url( 'shared/fixture/' ), array( 'redirection' => 0, 'cookies' => array( $legacy_cookie ) ) );
		$migrated = array_filter( wp_remote_retrieve_cookies( $response ), function ( $cookie ) use ( $legacy_token ) { return Family_Wiki\Shared_View::COOKIE === $cookie->name && $legacy_token === $cookie->value; } );
		if ( 302 !== wp_remote_retrieve_response_code( $response ) || Family_Wiki\Shared_View::public_url() !== wp_remote_retrieve_header( $response, 'location' ) || ! $migrated ) {
			throw new RuntimeException( 'Older links and cookies must still move visitors to the current shared URL.' );
		}
		$options = Family_Wiki\Highlights::family_history_person_options();
		$random_card = Family_Wiki\Highlights::family_history_widget( array( 'images_only' => 'no', 'exclude_self' => 'no' ) );
		$selected_card = Family_Wiki\Highlights::family_history_widget( array( 'person' => (string) $allowed ) );
		$hidden_card = Family_Wiki\Highlights::family_history_widget( array( 'person' => (string) $excluded ) );
		$birthdays = Family_Wiki\Highlights::upcoming_birthdays( array() );
		if ( array( 'random', $allowed ) !== array_keys( $options ) || $allowed !== ( $random_card['current'] ?? 0 ) || $allowed !== ( $selected_card['current'] ?? 0 ) || isset( $hidden_card['current'] ) || array( Family_Wiki\Person::url( $allowed ) ) !== array_column( $birthdays, 'url' ) ) {
			throw new RuntimeException( 'Highlights must use per-person read access for choices, cards and cached birthday events without revealing excluded people.' );
		}
		break;
	case 'save-explicit-share':
		$person = wp_insert_post( array( 'post_type' => Family_Wiki\Person::POST_TYPE, 'post_status' => 'publish', 'post_title' => 'Explicit share fixture', 'post_name' => 'explicit-share-fixture' ) );
		Family_Wiki\Tree::flush_cache();
		$shares = Family_Wiki\Shared_View::shares();
		$shares['legacy-fixture'] = array( 'label' => 'Legacy fixture', 'roots' => array( $person ), 'generations' => 0, 'excluded' => array(), 'password' => 'unused-legacy-fixture' );
		update_option( Family_Wiki\Shared_View::OPTION, $shares );
		$_POST = array( 'familypedia_manage_share' => '1', 'share_label' => 'Explicit fixture', 'base_person' => $person, 'people' => array( $person ), 'share_password' => 'isolated explicit share password' );
		$_REQUEST['_wpnonce'] = wp_create_nonce( 'familypedia_manage_share' );
		$sharing = new Family_Wiki\Shared_View();
		$sharing->save();
		throw new RuntimeException( 'Saving a share must redirect.' );
	case 'assert-explicit-share':
		$person = get_page_by_path( 'explicit-share-fixture', OBJECT, Family_Wiki\Person::POST_TYPE );
		$shares = Family_Wiki\Shared_View::shares();
		$saved = null;
		foreach ( $shares as $record ) {
			if ( 'Explicit fixture' === $record['label'] ) {
				$saved = $record;
			}
		}
		if ( ! $person || ! $saved || array( $person->ID ) !== $saved['people'] || $person->ID !== $saved['base_person'] || array_intersect( array( 'roots', 'generations', 'excluded', 'side' ), array_keys( $saved ) ) ) {
			throw new RuntimeException( 'New shares must save explicit people and their base without obsolete selection fields.' );
		}
		if ( array( $person->ID ) !== Family_Wiki\Shared_View::selected_people( Family_Wiki\Tree::get_people(), $shares['legacy-fixture'] ) ) {
			throw new RuntimeException( 'Existing rule-based shares must remain readable.' );
		}
		update_option( Family_Wiki\Shared_View::OPTION, array( 'fixture' => $share ) );
		break;
	case 'assert-landing':
		$response = wp_remote_get( 'http://localhost:8888/familypedia/', array( 'redirection' => 0 ) );
		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) || false === strpos( wp_remote_retrieve_body( $response ), 'wp-app-login-intro' ) ) {
			throw new RuntimeException( 'Paused sharing must show the configured wp-app snippet page without redirecting to login. Response: ' . ( is_wp_error( $response ) ? $response->get_error_message() : wp_remote_retrieve_response_code( $response ) . ' ' . wp_remote_retrieve_header( $response, 'location' ) ) );
		}
		if ( false !== strpos( wp_remote_retrieve_body( $response ), 'familypedia_share_password' ) ) {
			throw new RuntimeException( 'Paused sharing must not add its password form to the snippet page.' );
		}
		$response = wp_remote_get( 'http://localhost:8888/legacy-private-page/', array( 'redirection' => 0 ) );
		if ( is_wp_error( $response ) || 302 !== wp_remote_retrieve_response_code( $response ) || false === strpos( wp_remote_retrieve_header( $response, 'location' ), 'wp-login.php' ) ) {
			throw new RuntimeException( 'Ordinary private pages must retain their legacy login redirect.' );
		}
		break;
	case 'assert-enabled':
		if ( ! Family_Wiki\Shared_View::valid_session( $session, 'fixture', $share ) ) {
			throw new RuntimeException( 'Resuming must restore access using the unchanged share and session.' );
		}
		break;
	default:
		throw new RuntimeException( 'Unknown sharing persistence test operation.' );
}
if ( array( 'fixture' => $share ) !== Family_Wiki\Shared_View::shares() ) {
	throw new RuntimeException( 'Pausing and resuming must preserve saved views.' );
}
echo "Sharing persistence: {$operation} passed.\n";
