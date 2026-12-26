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
		if ( Family_Wiki\Shared_View::is_request() || false !== has_action( 'template_redirect', array( Family_Wiki\Shared_View::class, 'dispatch' ) ) ) {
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
