<?php
/** Shared in-memory WordPress fixture; loading this file runs no assertions. */
namespace Family_Wiki {
	class App { const URL_PATH = 'familypedia'; }
	class Tree {
		public static function reset_expanded() { $GLOBALS['tree_reset'] = true; }
		public static function render_list( $id ) { return '<ul data-root="' . $id . '"><li>Updated descendants</li></ul>'; }
		public static function get_people() {
			if ( isset( $GLOBALS['fixture_tree'] ) ) { return $GLOBALS['fixture_tree']; }
			$people = array();
			foreach ( $GLOBALS['people'] as $id => $person ) {
				$people[ $id ] = array( 'parents' => array(), 'children' => Person::to_ids( Person::field( 'children', $id ) ) );
				foreach ( Person::SINGLE_PERSON_FIELDS as $field ) {
					$parent = Person::field( $field, $id );
					if ( $parent ) { $people[ $id ]['parents'][] = $parent->ID; }
				}
			}
			return $people;
		}
	}
	class Main { public static function flush_family_data_cache( $id ) {} }
	class Wiki_Page { public static function is_page( $post ) { return (bool) get_post_meta( get_post( $post )->ID, '_familypedia_page', true ); } }
	class Links { public static function path_index() { return array(); } }
}
namespace {
	class WP_Post {
		public $ID;
		public $post_type = 'familypedia_person';
		public $post_title;
		public $post_content = '';
		public $post_status = 'publish';
		public $post_parent = 0;
		public $post_name;
	}
	class WP_Error {
		private $message;
		public function __construct( $code, $message ) { $this->message = $message; }
		public function get_error_message() { return $this->message; }
	}
	class Json_Response extends Exception {
		public $data;
		public function __construct( $data ) { $this->data = $data; }
	}
	function add_action( $hook, $callback, $priority = 10, $accepted_args = 1 ) { $GLOBALS['fixture_actions'][ $hook ][] = $callback; }
	function register_rest_route( $namespace, $route, $args ) { $GLOBALS['fixture_rest_routes'][ $namespace . $route ] = $args; }
	function absint( $value ) { return abs( (int) $value ); }
	function wp_unslash( $value ) { return $value; }
	function check_admin_referer( $action ) { $GLOBALS['nonce_action'] = $action; }
	function wp_send_json_success( $data ) { throw new Json_Response( $data ); }
	function esc_attr( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES ); }
	function esc_attr__( $text, $domain ) { return esc_attr( $text ); }
	function esc_html( $text ) { return esc_attr( $text ); }
	function esc_url( $text ) { return esc_attr( $text ); }
	function esc_html__( $text, $domain ) { return esc_html( $text ); }
	function esc_html_e( $text, $domain ) { echo esc_html( $text ); }
	function selected( $a, $b ) { if ( $a === $b ) { echo 'selected'; } }
	function home_url( $path ) { return 'https://example.org' . $path; }
	function __( $text, $domain ) { return $text; }
	function sanitize_text_field( $text ) { return trim( strip_tags( $text ) ); }
	function sanitize_title_with_dashes( $text ) { return strtolower( str_replace( ' ', '-', $text ) ); }
	function current_user_can( $cap, $id = 0 ) { return empty( $GLOBALS['denied_caps'][ $cap ] ) && 99 !== $id; }
	function get_post( $id ) { return $id instanceof WP_Post ? $id : ( $GLOBALS['people'][ $id ] ?? null ); }
	function get_the_title( $id ) { return get_post( $id )->post_title; }
	function get_posts( $args ) {
		$GLOBALS['people_queries'][] = $args;
		$matches_meta = static function ( $query, $id ) use ( &$matches_meta ) {
			$matches = array();
			foreach ( $query as $key => $clause ) {
				if ( 'relation' === $key ) { continue; }
				if ( ! isset( $clause['key'] ) ) { $matches[] = $matches_meta( $clause, $id ); continue; }
				$exists = isset( $GLOBALS['meta'][$id][$clause['key']] );
				$value = get_post_meta( $id, $clause['key'], true );
				switch ( $clause['compare'] ?? '=' ) {
					case 'NOT EXISTS': $matches[] = ! $exists; break;
					case '!=': $matches[] = $exists && (string) $value !== (string) $clause['value']; break;
					case '>': $matches[] = $exists && $value > $clause['value']; break;
					case '<': $matches[] = $exists && $value < $clause['value']; break;
					default: $matches[] = $exists && (string) $value === (string) $clause['value'];
				}
			}
			return 'OR' === ( $query['relation'] ?? 'AND' ) ? in_array( true, $matches, true ) : ! in_array( false, $matches, true );
		};
		$posts = array_values( array_filter( $GLOBALS['people'], function ( $post ) use ( $args, $matches_meta ) {
			if ( isset( $args['post_type'] ) && $post->post_type !== $args['post_type'] ) { return false; }
			if ( isset( $args['post_status'] ) && $post->post_status !== $args['post_status'] ) { return false; }
			if ( isset( $args['title'] ) && 0 !== strcasecmp( $post->post_title, $args['title'] ) ) { return false; }
			if ( isset( $args['name'] ) && $post->post_name !== $args['name'] ) { return false; }
			if ( in_array( $post->ID, $args['post__not_in'] ?? array(), true ) ) { return false; }
			if ( isset( $args['meta_query'] ) && ! $matches_meta( $args['meta_query'], $post->ID ) ) { return false; }
			if ( ! empty( $args['s'] ) && false === stripos( isset( $args['search_columns'] ) ? $post->post_title : $post->post_title . ' ' . $post->post_content, $args['s'] ) ) { return false; }
			if ( isset( $args['meta_key'] ) && (string) get_post_meta( $post->ID, $args['meta_key'], true ) !== (string) $args['meta_value'] ) { return false; }
			return true;
		} ) );
		return ! empty( $args['posts_per_page'] ) && $args['posts_per_page'] > 0 ? array_slice( $posts, 0, $args['posts_per_page'] ) : $posts;
	}
	function get_post_meta( $id, $key, $single ) { return $GLOBALS['meta'][ $id ][ $key ] ?? ''; }
	function update_post_meta( $id, $key, $value ) { $GLOBALS['meta'][ $id ][ $key ] = $value; }
	function delete_post_meta( $id, $key ) { unset( $GLOBALS['meta'][ $id ][ $key ] ); }
	function wp_slash( $data ) { return $data; }
	function wp_insert_post( $data, $error = false ) {
		$id = count( $GLOBALS['people'] ) + 1;
		$post = new WP_Post();
		$post->ID = $id;
		$post->post_title = $data['post_title'];
		$post->post_name = sanitize_title_with_dashes( $post->post_title );
		$GLOBALS['people'][ $id ] = $post;
		return $id;
	}
	function is_wp_error( $result ) { return $result instanceof WP_Error; }
	require __DIR__ . '/../src/Person.php';
	require __DIR__ . '/../src/Editor.php';
	require __DIR__ . '/../src/Relationships.php';
	function check( $ok, $message ) { if ( ! $ok ) { throw new Exception( $message ); } }
	define( 'ABSPATH', __DIR__ . '/' );
}
