<?php
/**
 * Free-form contact details, shared by person pages and the contact directory.
 *
 * @package Familypedia
 */

namespace Family_Wiki;

class Contact {
	const BLOCK_NAME = 'family-wiki/contact';

	public function __construct() {
		add_action( 'init', array( $this, 'register_block' ) );
	}

	public function register_block() {
		wp_register_script(
			'familypedia-contact-block',
			Assets::url( 'contact-block.js' ),
			array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-i18n' ),
			Assets::version( 'contact-block.js' ),
			true
		);
		wp_set_script_translations( 'familypedia-contact-block', 'family-wiki' );
		register_block_type(
			self::BLOCK_NAME,
			array(
				'api_version'     => 3,
				'title'           => __( 'Contact', 'family-wiki' ),
				'description'     => __( 'Addresses, phone numbers, links and notes, written freely.', 'family-wiki' ),
				'category'        => 'widgets',
				'icon'            => 'id-alt',
				'editor_script'   => 'familypedia-contact-block',
				'supports'        => array( 'html' => false ),
				'render_callback' => array( __CLASS__, 'render' ),
			)
		);
	}

	public static function url() {
		return home_url( '/' . App::URL_PATH . '/contacts/' );
	}

	/** Keep contact output behind the same capability as the family app. */
	public static function render( $attributes, $content ) {
		unset( $attributes );
		return ( current_user_can( 'edit_others_pages' ) || ( class_exists( Shared_View::class ) && Shared_View::can_read() ) ) ? $content : '';
	}

	/** Find contact blocks even when placed inside a Group or Columns block. */
	public static function blocks( $blocks ) {
		$contacts = array();
		foreach ( $blocks as $block ) {
			if ( self::BLOCK_NAME === $block['blockName'] ) {
				$contacts[] = $block;
			} elseif ( ! empty( $block['innerBlocks'] ) ) {
				$contacts = array_merge( $contacts, self::blocks( $block['innerBlocks'] ) );
			}
		}
		return $contacts;
	}

	/**
	 * Wrap explicitly labelled legacy sections without rewriting their contents.
	 * Unlabelled prose and sections already using a Contact block stay untouched.
	 */
	public static function convert_legacy( $content ) {
		if ( false !== strpos( $content, '<!-- wp:family-wiki/contact' ) ) {
			return $content;
		}
		return preg_replace_callback(
			'~(<!-- wp:heading\b[^>]*-->.*?<!-- /wp:heading -->)((?:\s*<!-- wp:paragraph\b[^>]*-->.*?<!-- /wp:paragraph -->)+)~s',
			function ( $section ) {
				if ( ! preg_match( '~^<!-- wp:heading\b[^>]*-->\s*<h([1-6])\b[^>]*>\s*(Contact Details|Kontaktdaten)\s*</h\1>\s*<!-- /wp:heading -->$~iu', $section[1] ) ) {
					return $section[0];
				}
				return '<!-- wp:family-wiki/contact -->' . "\n" . '<div class="wp-block-family-wiki-contact">' . $section[0] . '</div>' . "\n" . '<!-- /wp:family-wiki/contact -->';
			},
			$content
		);
	}

	/** Published, readable people with contact details, in name order. */
	public static function entries( $search = '' ) {
		if ( ! current_user_can( 'edit_others_pages' ) && ! ( class_exists( Shared_View::class ) && Shared_View::can_read() ) ) {
			return array();
		}
		$entries = array();
		foreach ( Person::get_all() as $person ) {
			if ( Wiki_Page::is_page( $person ) || post_password_required( $person ) || ( ! current_user_can( 'read_post', $person->ID ) && ! ( class_exists( Shared_View::class ) && Shared_View::can_read( $person->ID ) ) ) ) {
				continue;
			}
			$blocks = self::blocks( parse_blocks( $person->post_content ) );
			$html = '';
			foreach ( $blocks as $block ) {
				$html .= render_block( $block );
			}
			if ( '' === trim( wp_strip_all_tags( $html ) ) ) {
				continue;
			}
			$text = html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' );
			if ( '' !== $search && false === mb_stripos( get_the_title( $person ) . ' ' . $text, $search ) ) {
				continue;
			}
			$entries[] = array(
				'person' => $person,
				'html'   => $html,
			);
		}
		return $entries;
	}
}
