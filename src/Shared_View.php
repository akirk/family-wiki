<?php
/**
 * Password-protected, read-only views of a section of the family.
 *
 * @package Familypedia
 */

namespace Family_Wiki;

class Shared_View {
	const OPTION = 'familypedia_shared_views';
	const ENABLED_OPTION = 'familypedia_sharing_enabled';
	const ACCESS_NONCE = 'familypedia_share_access';
	const COOKIE = 'familypedia_share';
	private static $key = '';
	private static $request = false;
	private static $legacy = false;
	private static $share;
	private static $ids;
	private static $authenticated = false;
	private static $path = '';
	private static $access_error = '';

	public function __construct() {
		add_action( 'wp_loaded', array( $this, 'save' ) );
		add_action( 'rest_api_init', array( $this, 'register_rest_routes' ) );
		if ( ! self::is_request() ) {
			return;
		}
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Standard WordPress cache-plugin opt-out constant.
		}
		// Sharing never gives a visitor WordPress editing capabilities, including
		// when an editor opens a shared URL in their existing browser session.
		add_filter( 'map_meta_cap', array( __CLASS__, 'read_only_caps' ), 10, 2 );
		add_action( 'wp_loaded', array( $this, 'authenticate' ), 1 );
		add_action( 'wp_app_login_landing_content', array( __CLASS__, 'password_form' ) );
		add_action( 'template_redirect', array( __CLASS__, 'dispatch' ), -100 );
		add_action( 'admin_bar_menu', array( __CLASS__, 'shared_masterbar' ), PHP_INT_MAX );
	}

	public static function management_url() {
		return home_url( '/' . App::URL_PATH . '/sharing/' );
	}

	public static function public_url( $path = '' ) {
		return home_url( '/' . App::URL_PATH . '/' . ltrim( $path, '/' ) );
	}

	public static function editor_url( $key = '' ) {
		return home_url( '/' . App::URL_PATH . '/sharing/' . ( $key ? $key . '/edit/' : 'new/' ) );
	}

	/** Overview rows contain membership and labels, never stored credentials. */
	public static function overview_rows( $shares, $people, $labels, $query = '' ) {
		$query = trim( $query );
		$matching = array();
		if ( '' !== $query ) {
			$exact = array_search( $query, $labels, true );
			if ( false !== $exact ) {
				$matching = array( (int) $exact );
			} else {
				foreach ( $labels as $id => $label ) {
					if ( preg_match( '/' . preg_quote( $query, '/' ) . '/iu', $label ) ) {
						$matching[] = (int) $id;
					}
				}
			}
		}
		$rows = array();
		foreach ( $shares as $key => $share ) {
			$selected = self::selected_people( $people, $share );
			$matches = array_values( array_intersect( $selected, $matching ) );
			if ( '' !== $query && ! $matches ) {
				continue;
			}
			$rows[] = array(
				'key'     => $key,
				'label'   => $share['label'],
				'people'  => $selected,
				'matches' => array_intersect_key( $labels, array_fill_keys( $matches, true ) ),
			);
		}
		usort(
			$rows,
			static function ( $a, $b ) {
				return strnatcasecmp( $a['label'], $b['label'] );
			}
		);
		return $rows;
	}

	/** Store a retrievable copy using authenticated encryption and the site secret. */
	public static function encrypt_password( $password, $secret ) {
		if ( ! function_exists( 'openssl_encrypt' ) ) {
			return false;
		}
		$iv = random_bytes( 12 );
		$tag = '';
		$ciphertext = openssl_encrypt( $password, 'aes-256-gcm', hash( 'sha256', $secret, true ), OPENSSL_RAW_DATA, $iv, $tag, 'familypedia-share-password', 16 );
		if ( false === $ciphertext ) {
			return false;
		}
		return 'v1:' . base64_encode( $iv . $tag . $ciphertext ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Encode authenticated ciphertext for option storage.
	}

	/** Old hash-only shares cannot display their password until it is entered once. */
	public static function decrypt_password( $encrypted, $secret ) {
		if ( ! is_string( $encrypted ) || 0 !== strpos( $encrypted, 'v1:' ) || ! function_exists( 'openssl_decrypt' ) ) {
			return '';
		}
		$data = base64_decode( substr( $encrypted, 3 ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Decode authenticated ciphertext, never executable data.
		if ( false === $data || strlen( $data ) < 28 ) {
			return '';
		}
		$password = openssl_decrypt( substr( $data, 28 ), 'aes-256-gcm', hash( 'sha256', $secret, true ), OPENSSL_RAW_DATA, substr( $data, 0, 12 ), substr( $data, 12, 16 ), 'familypedia-share-password' );
		return false === $password ? '' : $password;
	}

	public static function person_choices() {
		$labels = array();
		foreach ( Tree::get_people() as $id => $person ) {
			$labels[ $id ] = Editor::label_for( $id );
		}
		natcasesort( $labels );
		return $labels;
	}

	public static function shares() {
		$shares = get_option( self::OPTION, array() );
		return is_array( $shares ) ? $shares : array();
	}

	public static function is_enabled() {
		return (bool) get_option( self::ENABLED_OPTION, true );
	}

	/** Pausing sharing rejects previously issued sessions without deleting views. */
	public static function valid_session( $session, $key, $share ) {
		return self::is_enabled() && is_array( $session ) && isset( $session['key'], $session['password'] ) && $session['key'] === $key && $session['password'] === $share['password'];
	}

	/** Password-only visitors use the app URL; signed-in editors keep the full app. */
	public static function is_request() {
		if ( ! self::is_enabled() ) {
			return false;
		}
		if ( self::$request ) {
			return true;
		}
		if ( empty( $_SERVER['REQUEST_URI'] ) ) {
			return false;
		}
		$path = wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ), PHP_URL_PATH ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Compared with the exact app path.
		$base = rtrim( wp_parse_url( self::public_url(), PHP_URL_PATH ), '/' );
		if ( ! is_string( $path ) || ! preg_match( '#^' . preg_quote( $base, '#' ) . '(?:/(.*))?$#', $path, $match ) ) {
			return false;
		}
		$relative = trim( $match[1] ?? '', '/' );
		$shares = self::shares();
		if ( preg_match( '#^shared/([a-z0-9]+)(?:/(.*))?$#', $relative, $legacy ) ) {
			if ( ! isset( $shares[ $legacy[1] ] ) ) {
				return false;
			}
			self::$legacy = true;
			self::$key = $legacy[1];
			self::$share = $shares[ self::$key ];
			self::$path = $legacy[2] ?? '';
		} else {
			if ( ! $shares || current_user_can( 'edit_others_pages' ) ) {
				return false;
			}
			self::$path = $relative;
			$token = isset( $_COOKIE[ self::COOKIE ] ) && is_string( $_COOKIE[ self::COOKIE ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ self::COOKIE ] ) ) : '';
			$session = $token ? get_transient( 'fw_share_session_' . wp_hash( $token ) ) : false;
			$key = is_array( $session ) ? ( $session['key'] ?? '' ) : '';
			if ( isset( $shares[ $key ] ) && self::valid_session( $session, $key, $shares[ $key ] ) ) {
				self::$key = $key;
				self::$share = $shares[ $key ];
			}
		}
		self::$request = true;
		return true;
	}

	/** Compare using WordPress's existing password verifier, including older hashes. */
	public static function matching_passwords( $password, $shares, $exclude = '' ) {
		$matches = array();
		foreach ( $shares as $key => $share ) {
			if ( $key !== $exclude && isset( $share['password'] ) && wp_check_password( $password, $share['password'] ) ) {
				$matches[] = $key;
			}
		}
		return $matches;
	}

	public static function read_only_caps( $caps, $cap = '' ) {
		// Person::map_read_cap handles scoped reads; every other permission stays denied.
		return 'read_post' === $cap ? $caps : array( 'do_not_allow' );
	}

	public function authenticate() {
		nocache_headers();
		header( 'Cache-Control: private, no-store, max-age=0' );
		header( 'X-Robots-Tag: noindex, nofollow, noarchive' );
		if ( ! self::is_enabled() ) {
			self::$authenticated = false;
			return;
		}
		$cookie = self::COOKIE;
		$legacy_cookie = 'familypedia_share_' . self::$key;
		$token = isset( $_COOKIE[ $cookie ] ) && is_string( $_COOKIE[ $cookie ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ $cookie ] ) ) : '';
		if ( ! $token && self::$legacy && isset( $_COOKIE[ $legacy_cookie ] ) && is_string( $_COOKIE[ $legacy_cookie ] ) ) {
			$token = sanitize_text_field( wp_unslash( $_COOKIE[ $legacy_cookie ] ) );
		}
		$session_key = 'fw_share_session_' . wp_hash( $token );
		$session = $token ? get_transient( $session_key ) : false;
		self::$authenticated = self::$share && self::valid_session( $session, self::$key, self::$share );
		if ( isset( $_POST['familypedia_share_logout'] ) ) {
			check_admin_referer( 'familypedia_share_logout_' . self::$key );
			delete_transient( $session_key );
			$person_key = self::person_session_key();
			if ( $person_key ) {
				delete_transient( $person_key );
			}
			self::$authenticated = false;
			setcookie( $cookie, '', $this->cookie_options( time() - HOUR_IN_SECONDS ) );
			setcookie( $legacy_cookie, '', $this->cookie_options( time() - HOUR_IN_SECONDS ) );
			$legacy_options = $this->cookie_options( time() - HOUR_IN_SECONDS );
			$legacy_options['path'] .= 'shared/' . self::$key . '/';
			setcookie( $legacy_cookie, '', $legacy_options );
			wp_safe_redirect( self::public_url() );
			exit;
		}
		if ( isset( $_POST['familypedia_share_password'] ) ) {
			$nonce = isset( $_POST['_wpnonce'] ) && is_string( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '';
			if ( ! wp_verify_nonce( $nonce, self::ACCESS_NONCE ) ) {
				self::$authenticated = false;
				self::$access_error = __( 'This page has expired. Please enter the password again.', 'family-wiki' );
				return;
			}
			$remote_address = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
			$attempt_key = 'fw_share_attempt_' . wp_hash( 'app-entry:' . $remote_address );
			$attempts = (int) get_transient( $attempt_key );
			$password = is_string( $_POST['familypedia_share_password'] ) ? wp_unslash( $_POST['familypedia_share_password'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Passwords must be verified without modification.
			$matches = $attempts < 10 ? self::matching_passwords( $password, self::shares() ) : array();
			if ( 1 === count( $matches ) ) {
				self::$key = $matches[0];
				self::$share = self::shares()[ self::$key ];
				$token = wp_generate_password( 48, false );
				set_transient(
					'fw_share_session_' . wp_hash( $token ),
					array(
						'key'      => self::$key,
						'password' => self::$share['password'],
					),
					WEEK_IN_SECONDS
				);
				setcookie( $cookie, $token, $this->cookie_options( time() + WEEK_IN_SECONDS ) );
				delete_transient( $attempt_key );
				wp_safe_redirect( self::public_url() );
				exit;
			}
			set_transient( $attempt_key, $attempts + 1, 15 * MINUTE_IN_SECONDS );
			self::$access_error = __( 'Unable to open this view. Check the password or try again in 15 minutes.', 'family-wiki' );
		}
		if ( self::$legacy ) {
			if ( self::$authenticated ) {
				setcookie( $cookie, $token, $this->cookie_options( time() + WEEK_IN_SECONDS ) );
			}
			wp_safe_redirect( self::public_url( self::$authenticated ? self::$path : '' ) );
			exit;
		}
		if ( self::$authenticated ) {
			wp_app_enqueue_style( 'wp-app-menu-separators', wp_app_get_asset_url( 'wp-app-menu-separators.css' ), array(), WP_APP_VERSION, App::URL_PATH );
			$this->scope();
		}
	}

	/** A viewpoint belongs to one opaque sharing session, never to an account. */
	private static function person_session_key() {
		$token = isset( $_COOKIE[ self::COOKIE ] ) && is_string( $_COOKIE[ self::COOKIE ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ self::COOKIE ] ) ) : '';
		return $token ? 'fw_share_person_' . wp_hash( $token ) : '';
	}

	public static function my_person() {
		$key = self::person_session_key();
		$id = $key && self::can_read() ? (int) get_transient( $key ) : 0;
		return $id && self::can_read( $id ) && My_Person::is_person( $id ) ? $id : 0;
	}

	public static function set_my_person( $id ) {
		$id = (int) $id;
		$key = self::person_session_key();
		if ( ! $key || ! self::can_read() || ( $id && ( ! self::can_read( $id ) || ! My_Person::is_person( $id ) ) ) ) {
			return false;
		}
		if ( $id ) {
			set_transient( $key, $id, WEEK_IN_SECONDS );
		} else {
			delete_transient( $key );
		}
		return true;
	}

	/** The current nonce remains valid through the next WordPress nonce tick. */
	public static function password_form_expires_at() {
		$nonce_life = apply_filters( 'nonce_life', DAY_IN_SECONDS, self::ACCESS_NONCE ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Use the WordPress core nonce lifetime filter.
		return (int) ( ( wp_nonce_tick( self::ACCESS_NONCE ) + 1 ) * ( $nonce_life / 2 ) );
	}

	public static function access_error() {
		return self::$access_error;
	}

	private function cookie_options( $expires ) {
		return array(
			'expires'  => $expires,
			'path'     => wp_parse_url( home_url( '/' . App::URL_PATH . '/' ), PHP_URL_PATH ),
			'secure'   => is_ssl(),
			'httponly' => true,
			'samesite' => 'Lax',
		);
	}

	/** Ascend first, descend from those ancestors, then add partners once. */
	public static function select_people( $people, $roots, $generations, $excluded = array() ) {
		$excluded = array_fill_keys( array_map( 'intval', $excluded ), true );
		$ancestors = array();
		$frontier = array_map( 'intval', $roots );
		for ( $level = 0; $level <= $generations && $frontier; ++$level ) {
			$next = array();
			foreach ( $frontier as $id ) {
				if ( ! isset( $people[ $id ] ) || isset( $excluded[ $id ] ) || isset( $ancestors[ $id ] ) ) {
					continue;
				}
				$ancestors[ $id ] = true;
				$next = array_merge( $next, $people[ $id ]['parents'] );
			}
			$frontier = $next;
		}
		$selected = array();
		$pending = array_keys( $ancestors );
		while ( $pending ) {
			$id = array_pop( $pending );
			if ( ! isset( $people[ $id ] ) || isset( $excluded[ $id ] ) || isset( $selected[ $id ] ) ) {
				continue;
			}
			$selected[ $id ] = true;
			$pending = array_merge( $pending, $people[ $id ]['children'] );
		}
		// Partners do not bring in their ancestors or unrelated descendants.
		foreach ( array_keys( $selected ) as $id ) {
			foreach ( $people[ $id ]['partners'] as $partner ) {
				if ( isset( $people[ $partner['id'] ] ) && ! isset( $excluded[ $partner['id'] ] ) ) {
					$selected[ $partner['id'] ] = true;
				}
			}
		}
		return array_keys( $selected );
	}

	/** A saved origin takes precedence over the current editor's person page. */
	public static function origin( $share, $my_person = 0 ) {
		return (int) ( $share['base_person'] ?? ( $share['roots'][0] ?? $my_person ) );
	}

	/** An unshared base person positions the editor without becoming shared. */
	public static function shared_origin( $people, $share ) {
		$selected = self::selected_people( $people, $share );
		$origin = self::origin( $share );
		return in_array( $origin, $selected, true ) ? $origin : (int) ( $selected[0] ?? 0 );
	}

	/** Select a parent's ancestors and adjacent descendant branches, with the origin. */
	public static function family_side( $people, $origin, $parent_id ) {
		if ( ! isset( $people[ $origin ], $people[ $parent_id ] ) || ! in_array( $parent_id, $people[ $origin ]['parents'], true ) ) {
			return array();
		}
		$ids = self::select_people( $people, array( $parent_id ), count( $people ) );
		return array_values( array_unique( array_merge( array( $origin ), $ids ) ) );
	}

	/** Resolve the recorded parent by role, rather than guessing from sex or order. */
	public static function side_people( $people, $origin, $side ) {
		if ( ! in_array( $side, array( 'maternal', 'paternal' ), true ) || ! isset( $people[ $origin ] ) ) {
			return array();
		}
		$parent = Person::to_id( Person::field( 'maternal' === $side ? 'mother' : 'father', $origin ) );
		return self::family_side( $people, $origin, $parent );
	}

	/** Select a person's ancestors, descendants, or just that person. */
	public static function selection_branch( $people, $person_id, $mode ) {
		if ( ! isset( $people[ $person_id ] ) || ! in_array( $mode, array( 'parents', 'children', 'single' ), true ) ) {
			return array();
		}
		$selected = array();
		$pending = array( $person_id );
		while ( $pending ) {
			$id = array_pop( $pending );
			if ( isset( $selected[ $id ] ) || ! isset( $people[ $id ] ) ) {
				continue;
			}
			$selected[ $id ] = true;
			if ( 'single' !== $mode ) {
				$pending = array_merge( $pending, $people[ $id ][ $mode ] );
			}
		}
		return array_keys( $selected );
	}

	/** Saved checkboxes are authoritative; older shares still use their rules. */
	public static function selected_people( $people, $share ) {
		if ( isset( $share['people'] ) ) {
			return array_values( array_unique( array_intersect( array_map( 'intval', $share['people'] ), array_keys( $people ) ) ) );
		}
		return self::select_people( $people, $share['roots'], $share['generations'], $share['excluded'] );
	}

	public function register_rest_routes() {
		register_rest_route(
			'familypedia/v1',
			'/sharing/selection',
			array(
				'methods'             => 'POST',
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'callback'            => array( __CLASS__, 'selection' ),
			)
		);
	}

	/** Calculate the visible selection without saving or changing a share. */
	public static function selection( $request ) {
		if ( isset( $request['person_id'] ) ) {
			return self::selection_branch( Tree::get_people(), absint( $request['person_id'] ), sanitize_key( $request['mode'] ?? 'single' ) );
		}
		if ( isset( $request['base_person'] ) ) {
			$origin = absint( $request['base_person'] );
			$people = Tree::get_people();
			if ( ! isset( $people[ $origin ] ) ) {
				return new \WP_Error( 'invalid_base_person', __( 'Choose a base person from this tree.', 'family-wiki' ), array( 'status' => 400 ) );
			}
			if ( isset( $request['people'] ) ) {
				$ids = self::selected_people( $people, array( 'people' => (array) $request['people'] ) );
			} else {
				// Retain the earlier side-selection API for already-open editor pages.
				$ids = self::side_people( $people, $origin, sanitize_key( $request['side'] ?? '' ) );
				if ( ! $ids ) {
					return new \WP_Error( 'missing_family_side', __( 'Choose a base person with a recorded parent on that side.', 'family-wiki' ), array( 'status' => 400 ) );
				}
			}
			return array(
				'people'  => $ids,
				'origin'  => $origin,
				'outline' => Tree::render_checkboxes( 'people', $ids, self::person_choices(), $origin ),
			);
		}
		return self::select_people(
			Tree::get_people(),
			array_map( 'absint', (array) $request['roots'] ),
			min( 10, max( 0, (int) $request['generations'] ) ),
			array_map( 'absint', (array) $request['excluded'] )
		);
	}

	private function scope() {
		$people = Tree::get_people();
		self::$ids = array_fill_keys( self::selected_people( $people, self::$share ), true );
		// Include published related pages below selected people, at every depth.
		$pages = Person::get_all();
		foreach ( $pages as $page ) {
			if ( Reunion::is_reunion( $page ) && array_intersect( Reunion::data( $page->ID )['attendees'], array_keys( self::$ids ) ) ) {
				self::$ids[ $page->ID ] = true;
			}
		}
		do {
			$changed = false;
			foreach ( $pages as $page ) {
				if ( ! isset( self::$ids[ $page->ID ] ) && isset( self::$ids[ $page->post_parent ] ) ) {
					self::$ids[ $page->ID ] = true;
					$changed = true;
				}
			}
		} while ( $changed );
		add_action( 'pre_get_posts', array( __CLASS__, 'scope_query' ) );
		add_filter( 'familypedia_tree_people', array( __CLASS__, 'scope_tree' ) );
		add_filter( 'familypedia_cache_browsing_data', '__return_false' );
	}

	public static function can_read( $id = 0 ) {
		return self::is_enabled() && self::$authenticated && ( ! $id || isset( self::$ids[ $id ] ) );
	}

	public static function allows( $id ) {
		return ! self::is_request() || ( self::is_enabled() && self::$authenticated && isset( self::$ids[ $id ] ) );
	}

	public static function scope_query( $query ) {
		if ( ! in_array( Person::POST_TYPE, (array) $query->get( 'post_type' ), true ) ) {
			return;
		}
		$ids = array_keys( self::$ids );
		if ( $query->get( 'post__in' ) ) {
			$ids = array_intersect( $ids, $query->get( 'post__in' ) );
		}
		$query->set( 'post__in', $ids ? array_values( $ids ) : array( 0 ) );
		$query->set( 'post_status', 'publish' );
	}

	public static function scope_tree( $people ) {
		$people = array_intersect_key( $people, self::$ids );
		$ids = array_keys( $people );
		foreach ( $people as $id => &$person ) {
			$person['url'] = Person::url( $id );
			$person['parents'] = array_values( array_intersect( $person['parents'], $ids ) );
			$person['children'] = array_values( array_intersect( $person['children'], $ids ) );
			$person['partners'] = array_values(
				array_filter(
					$person['partners'],
					static function ( $partner ) use ( $people ) {
						return ! $partner['id'] || isset( $people[ $partner['id'] ] );
					}
				)
			);
		}
		return $people;
	}

	/** Use the existing WpApp toolbar, restricted to this shared app's read links. */
	public static function shared_masterbar( $bar ) {
		if ( ! self::can_read() ) {
			return;
		}
		foreach ( (array) $bar->get_nodes() as $node ) {
			$bar->remove_node( $node->id );
		}
		$apps = \WpApp\Settings::get_registered_apps();
		$icon = \WpApp\Masterbar::get_app_link_icon_html_for_app( App::URL_PATH, $apps[ App::URL_PATH ] ?? array(), __( 'Familypedia', 'family-wiki' ) );
		$bar->add_node(
			array(
				'id'    => 'wp-app-familypedia',
				'title' => '<span class="wp-app-link-title">' . $icon . '<span class="wp-app-link-text">' . esc_html__( 'Familypedia', 'family-wiki' ) . '</span></span>',
				'href'  => home_url( '/' . App::URL_PATH . '/' ),
				'meta'  => array( 'class' => 'wp-app-main-menu-item' ),
			)
		);
		$masterbar = \WpApp\Masterbar::get_instance_for_app( App::URL_PATH );
		$items = $masterbar ? $masterbar->get_preview_menu_items() : array();
		$groups = array(
			'all'              => 'pages',
			'contacts'         => 'pages',
			'reunions'         => 'pages',
			'interactive-tree' => 'tree',
			'calendar'         => 'dates',
			'birthdays'        => 'dates',
		);
		$previous_group = '';
		foreach ( array_intersect_key( $items, $groups ) as $id => $item ) {
			$class = 'wp-app-menu-item';
			if ( $previous_group && $previous_group !== $groups[ $id ] ) {
				$class .= ' wp-app-menu-separator-before';
			}
			$previous_group = $groups[ $id ];
			$bar->add_node(
				array(
					'id'     => 'familypedia-shared-' . $id,
					'parent' => 'wp-app-familypedia',
					'title'  => $item['title'],
					'href'   => $item['href'],
					'meta'   => array( 'class' => $class ),
				)
			);
		}
		$bar->add_node(
			array(
				'id'     => 'familypedia-shared-close',
				'parent' => 'wp-app-familypedia',
				'title'  => '<form method="post" class="familypedia-shared-close-form">' . wp_nonce_field( 'familypedia_share_logout_' . self::$key, '_wpnonce', false, false ) . '<button type="submit" class="familypedia-shared-close" name="familypedia_share_logout" value="1">' . esc_html__( 'Close shared view', 'family-wiki' ) . '</button></form>',
				'meta'   => array( 'class' => 'wp-app-menu-item wp-app-menu-separator-before' ),
			)
		);
	}

	/** Render only the shared dispatcher, regardless of query-string route overrides. */
	public static function dispatch() {
		if ( ! self::can_read() ) {
			return;
		}
		global $wp_app_route;
		set_query_var( 'wp_app_request', true );
		set_query_var( 'wp_app_path', App::URL_PATH );
		set_query_var( 'share_key', self::$key );
		set_query_var( 'shared_path', self::$path );
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.WP.GlobalVariablesOverride.Prohibited -- Provide WpApp's required template context.
		$wp_app_route = array(
			'app_path' => App::URL_PATH,
			'template' => 'shared.php',
		);
		if ( self::can_read() ) {
			$masterbar = \WpApp\Masterbar::get_instance_for_app( App::URL_PATH );
			if ( $masterbar ) {
				$masterbar->show_for_anonymous( true );
			}
		}
		// Shared dispatch runs before core initializes the admin bar at priority 0.
		_wp_admin_bar_init();
		self::render();
		exit;
	}

	/** Add only the sharing form to wp-app's native, theme-styled snippet page. */
	public static function password_form( $app_path ) {
		if ( App::URL_PATH === $app_path && self::is_request() && ! self::can_read() ) {
			require dirname( __DIR__ ) . '/templates/partials/share-password.php';
		}
	}

	public static function render() {
		if ( ! self::can_read() ) {
			status_header( 404 );
			return;
		}
		$path = trim( wp_app_get_route_var( 'shared_path', '' ), '/' );
		$routes = array(
			''                 => 'index',
			'all'              => 'all',
			'tree'             => 'tree',
			'interactive-tree' => 'interactive-tree',
			'contacts'         => 'contacts',
			'reunions'         => 'reunions',
		);
		if ( Calendar::is_calendar_enabled() ) {
			$routes['calendar'] = 'calendar';
		}
		if ( Calendar::is_birthdays_enabled() ) {
			$routes['birthdays'] = 'birthdays';
		}
		set_query_var( 'person', '' );
		set_query_var( 'related', '' );
		if ( isset( $routes[ $path ] ) ) {
			$template = $routes[ $path ];
			if ( 'interactive-tree' === $path || 'tree' === $path ) {
				$root = self::shared_origin( Tree::get_people(), self::$share );
				if ( self::allows( $root ) ) {
					set_query_var( 'person', Person::path( $root ) );
				}
			}
		} elseif ( preg_match( '#^(interactive-tree|tree)/(.+)$#', $path, $match ) ) {
			$template = $match[1];
			set_query_var( 'person', $match[2] );
			if ( ! App::routed_person() ) {
				$template = '404';
			}
		} elseif ( preg_match( '#^calendar/([0-9]{1,2})$#', $path, $match ) && isset( $routes['calendar'] ) ) {
			$template = 'calendar';
			set_query_var( 'calendar_month', $match[1] );
		} else {
			set_query_var( 'person', $path );
			$template = App::routed_person() ? 'person' : '404';
		}
		global $wp_app_route;
		$wp_app_route['template'] = $template . '.php'; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Update WpApp's required template context.
		require dirname( __DIR__ ) . '/templates/' . $template . '.php';
	}

	public function save() {
		if ( empty( $_POST['familypedia_manage_share'] ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to manage sharing.', 'family-wiki' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'familypedia_manage_share' );
		if ( isset( $_POST['sharing_enabled'] ) ) {
			// WordPress skips a missing option when its first saved value is false.
			update_option( self::ENABLED_OPTION, '1' === $_POST['sharing_enabled'] ? '1' : '0', false );
			wp_safe_redirect( self::management_url() );
			exit;
		}
		$shares = self::shares();
		$key = isset( $_POST['share_key'] ) ? sanitize_key( wp_unslash( $_POST['share_key'] ) ) : '';
		if ( $key && ! isset( $shares[ $key ] ) ) {
			wp_die( esc_html__( 'Shared view not found.', 'family-wiki' ), '', array( 'response' => 404 ) );
		}
		if ( isset( $_POST['delete_share'] ) ) {
			unset( $shares[ $key ] );
		} else {
			$people = Tree::get_people();
			$roots = isset( $_POST['roots'] ) ? array_values( array_intersect( array_map( 'absint', (array) $_POST['roots'] ), array_keys( $people ) ) ) : array();
			$excluded = isset( $_POST['excluded'] ) ? array_values( array_intersect( array_map( 'absint', (array) $_POST['excluded'] ), array_keys( $people ) ) ) : array();
			$selected = null;
			if ( isset( $_POST['familypedia_checked_people'] ) ) {
				$selected = isset( $_POST['people'] ) ? array_values( array_unique( array_intersect( array_map( 'absint', (array) $_POST['people'] ), array_keys( $people ) ) ) ) : array();
				$roots = array_values( array_intersect( $roots, $selected ) );
				if ( ! $roots && $selected ) {
					$roots = array( $selected[0] );
				}
			}
			$origin = isset( $_POST['base_person'] ) ? absint( $_POST['base_person'] ) : 0;
			if ( $origin ) {
				if ( ! isset( $people[ $origin ] ) ) {
					wp_die( esc_html__( 'Choose a base person from this tree.', 'family-wiki' ) );
				}
			}
			$password = isset( $_POST['share_password'] ) && is_string( $_POST['share_password'] ) ? wp_unslash( $_POST['share_password'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Preserve the password exactly before hashing.
			if ( ! $roots || '' === $password ) {
				wp_die( esc_html__( 'Choose at least one person and a password.', 'family-wiki' ) );
			}
			$label = isset( $_POST['share_label'] ) ? sanitize_text_field( wp_unslash( $_POST['share_label'] ) ) : '';
			if ( '' === $label ) {
				wp_die( esc_html__( 'Give the shared view a name.', 'family-wiki' ) );
			}
			if ( self::matching_passwords( $password, $shares, $key ) ) {
				wp_die( esc_html__( 'This password is already used by another shared view. Choose a different password.', 'family-wiki' ) );
			}
			$encrypted = self::encrypt_password( $password, wp_salt( 'auth' ) );
			if ( false === $encrypted ) {
				wp_die( esc_html__( 'Unable to save the share password. The shared view has not been changed.', 'family-wiki' ) );
			}
			$previous_hash = $shares[ $key ]['password'] ?? '';
			$password_hash = $previous_hash && wp_check_password( $password, $previous_hash ) ? $previous_hash : wp_hash_password( $password );
			$key = isset( $shares[ $key ] ) ? $key : strtolower( wp_generate_password( 20, false ) );
			$shares[ $key ] = array(
				'label'            => $label,
				'roots'            => $roots,
				'generations'      => min( 10, max( 0, isset( $_POST['generations'] ) ? (int) $_POST['generations'] : 2 ) ),
				'excluded'         => $excluded,
				'password'         => $password_hash,
				'password_display' => $encrypted,
			);
			if ( null !== $selected ) {
				$shares[ $key ]['people'] = $selected;
			}
			if ( $origin ) {
				$shares[ $key ]['base_person'] = $origin;
				if ( isset( $_POST['family_side'] ) ) {
					$side = sanitize_key( wp_unslash( $_POST['family_side'] ) );
					$shares[ $key ]['side'] = in_array( $side, array( 'maternal', 'paternal' ), true ) ? $side : '';
				}
			}
		}
		update_option( self::OPTION, $shares, false );
		wp_safe_redirect( self::management_url() );
		exit;
	}
}
