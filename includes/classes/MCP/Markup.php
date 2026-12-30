<?php
/**
 * Keeps scripts out of what MCP abilities save.
 *
 * Follows WordPress's own rule, the unfiltered_html capability, and applies it to meta, fields and options too.
 *
 * @package  WordPressTools
 */

namespace WordPressTools\MCP;

use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Markup class
 */
class Markup {

	/**
	 * Rules for content, excerpts and descriptions.
	 */
	const POST = 'post';

	/**
	 * Rules for titles, which WordPress filters more strictly. Core's own filter name, so extra allowed tags apply.
	 */
	const TITLE = 'title_save_pre';

	/**
	 * Whether agents may save unfiltered HTML for this user, as the user may in the editor.
	 *
	 * @return bool
	 */
	public static function is_unfiltered() {
		/**
		 * Filters whether MCP abilities refuse scripts, iframes and other unfiltered HTML from every user.
		 *
		 * There is no setting for this, because an agent could change one.
		 *
		 * @param bool $restricted Whether users with the unfiltered_html capability are restricted too. Default false.
		 */
		return current_user_can( 'unfiltered_html' ) && ! apply_filters( 'wpt_mcp_restrict_html', false );
	}

	/**
	 * Check text for a post column. Blocks the post already has, written the same, are kept where WordPress would keep them.
	 *
	 * @param  string $content  New text.
	 * @param  string $existing The post's current text.
	 * @param  string $context  Rules to filter by: self::POST or self::TITLE.
	 * @return string|WP_Error Text that is safe to save.
	 */
	public static function clean_content( $content, $existing = '', $context = self::POST ) {
		$content = (string) $content;

		if ( self::is_unfiltered() ) {
			return $content;
		}

		// Without this capability WordPress strips the whole post on save, so refuse instead of losing a person's script.
		$can_keep = current_user_can( 'unfiltered_html' );
		$existing = $can_keep ? (string) $existing : '';

		if ( $can_keep && $content === $existing ) {
			return $content;
		}

		$known = array();

		foreach ( self::get_block_ranges( $existing ) as $range ) {
			$known[ substr( $existing, $range[0], $range[1] - $range[0] ) ] = true;
		}

		$lost   = array();
		$clean  = '';
		$offset = 0;

		// Each piece is filtered alone, so markup left open in one can't change what the next one means.
		foreach ( self::get_block_ranges( $content ) as $range ) {
			$block  = substr( $content, $range[0], $range[1] - $range[0] );
			$clean .= self::filter( substr( $content, $offset, $range[0] - $offset ), $lost, $context );
			$clean .= isset( $known[ $block ] ) ? $block : self::filter( $block, $lost, $context );
			$offset = $range[1];
		}

		$clean .= self::filter( substr( $content, $offset ), $lost, $context );

		return $lost ? self::get_error( $lost, $can_keep ) : $clean;
	}

	/**
	 * Refuse to save a post again where WordPress would strip markup it already has, whichever field is changing.
	 *
	 * @param  \WP_Post $post Post about to be saved.
	 * @return true|WP_Error
	 */
	public static function check_resave( $post ) {
		if ( current_user_can( 'unfiltered_html' ) ) {
			return true;
		}

		$lost = array();

		self::filter( $post->post_title, $lost, self::TITLE );
		self::filter( $post->post_content, $lost );
		self::filter( $post->post_excerpt, $lost );

		if ( ! $lost ) {
			return true;
		}

		return new WP_Error( 'would_lose_markup', "Nothing was saved. Post {$post->ID} has markup that this user can't save, so WordPress would remove it: " . implode( ', ', array_keys( $lost ) ) . '. Ask a person to make this edit in WordPress.' );
	}

	/**
	 * Check a value for a field, meta key or option, however deep. Strings the current value holds are kept.
	 *
	 * @param  mixed $value    New value.
	 * @param  mixed $existing Current value.
	 * @return mixed|WP_Error Value that is safe to save.
	 */
	public static function clean_value( $value, $existing = null ) {
		if ( self::is_unfiltered() ) {
			return $value;
		}

		$lost  = array();
		$clean = self::walk( $value, self::get_strings( $existing ), $lost );

		return $lost ? self::get_error( $lost, true ) : $clean;
	}

	/**
	 * Every string in a value, and in the JSON it holds, as keys.
	 *
	 * @param  mixed $value Value.
	 * @return array
	 */
	private static function get_strings( $value ) {
		$strings = array();

		if ( is_string( $value ) ) {
			$strings[ $value ] = true;
			$value             = self::is_json( $value ) ? json_decode( $value, true ) : null;
		}

		if ( is_array( $value ) || is_object( $value ) ) {
			foreach ( (array) $value as $key => $item ) {
				$strings += array( $key => true ) + self::get_strings( $item );
			}
		}

		return $strings;
	}

	/**
	 * Filter every string in a value, keys included, and those inside a JSON string.
	 *
	 * @param  mixed $value Value.
	 * @param  array $known Strings to keep, as keys.
	 * @param  array $lost  Collects the names of what was taken out.
	 * @return mixed
	 */
	private static function walk( $value, $known, &$lost ) {
		if ( is_array( $value ) || $value instanceof \stdClass ) {
			$result = array();

			foreach ( (array) $value as $key => $item ) {
				$result[ self::walk( $key, $known, $lost ) ] = self::walk( $item, $known, $lost );
			}

			return is_array( $value ) ? $result : (object) $result;
		}

		if ( ! is_string( $value ) || isset( $known[ $value ] ) ) {
			return $value;
		}

		if ( ! self::is_json( $value ) ) {
			return self::filter_value( $value, $lost );
		}

		$json = json_decode( $value );

		// Readable as an array but not as an object, so its strings can't be checked and written back.
		if ( null === $json ) {
			$lost['JSON with an invalid key'] = true;

			return '';
		}

		$clean = wp_json_encode( self::walk( $json, $known, $lost ) );

		// Plain text in quotes is JSON too. Its content has been checked, so leave its form alone.
		if ( is_string( $json ) ) {
			return self::filter_value( $value, $lost );
		}

		// Decoding drops the first of a repeated key, so markup in the original may not have been checked.
		return self::has_tag( $value ) || wp_json_encode( $json ) !== $clean ? $clean : $value;
	}

	/**
	 * Whether a string is JSON that holds other strings.
	 *
	 * @param  string $text Text.
	 * @return bool
	 */
	private static function is_json( $text ) {
		return preg_match( '/^\s*[\[{"]/', $text ) && null !== json_decode( $text, true );
	}

	/**
	 * Whether a browser would see a tag, comment or declaration in some text.
	 *
	 * @param  string $text Text.
	 * @return bool
	 */
	private static function has_tag( $text ) {
		return 1 === preg_match( '#<[a-z/!?]#i', $text );
	}

	/**
	 * Filter a string that is not post content, which a theme may print anywhere.
	 *
	 * @param  string $text Text.
	 * @param  array  $lost Collects the names of what was taken out.
	 * @return string
	 */
	private static function filter_value( $text, &$lost ) {
		// As a browser reads an address: entities decoded, spaces and line breaks ignored.
		$url = preg_replace( '/[\x00-\x20]+/', '', \WP_HTML_Decoder::decode_attribute( $text ) );

		// The end of the first pattern spares a title like "JavaScript: The Basics".
		if ( preg_match( '#^(?:javascript|vbscript):.*[(=`%]|^data:text/html#is', $url ) ) {
			$lost['script link'] = true;
		}

		// JSON nested too deep to decode here can still be read by a script.
		if ( false !== stripos( $text, '\u003c' ) && ! self::is_json( $text ) && ! has_blocks( $text ) ) {
			self::filter( str_ireplace( array( '\u003c', '\u003e', '\u0022' ), array( '<', '>', '"' ), $text ), $lost );
		}

		// A sender like "Name <me@example.com>" is not markup.
		if ( ! self::has_tag( preg_replace( '/<[\w.+-]+@[\w-]+(?:\.[\w-]+)+>/', ' ', $text ) ) ) {
			return $text;
		}

		return self::filter( $text, $lost );
	}

	/**
	 * Filter a string as WordPress does for an author.
	 *
	 * @param  string $text    Text.
	 * @param  array  $lost    Collects the names of what was taken out.
	 * @param  string $context Rules to filter by: self::POST or self::TITLE.
	 * @return string
	 */
	private static function filter( $text, &$lost, $context = self::POST ) {
		if ( ! self::has_tag( $text ) ) {
			return $text;
		}

		$clean = wp_kses( $text, $context );
		$after = array_count_values( self::list_markup( $clean ) );

		foreach ( array_count_values( self::list_markup( $text ) ) as $name => $count ) {
			// An element is listed before its attributes, and its name says enough.
			if ( $count > ( $after[ $name ] ?? 0 ) && ! isset( $lost[ strtok( $name, ' ' ) . '>' ] ) ) {
				$lost[ $name ] = true;
			}
		}

		return $clean;
	}

	/**
	 * List the elements, attributes and styles in some markup, to tell what filtering took out.
	 *
	 * Only names what was lost: the filtered text is what gets saved.
	 *
	 * @param  string $text Markup.
	 * @return string[]
	 */
	private static function list_markup( $text ) {
		$names = array();
		$tags  = new \WP_HTML_Tag_Processor( $text );

		while ( $tags->next_tag() ) {
			$tag     = '<' . strtolower( $tags->get_tag() );
			$names[] = $tag . '>';

			foreach ( (array) $tags->get_attribute_names_with_prefix( '' ) as $attribute ) {
				$value   = $tags->get_attribute( $attribute );
				$names[] = "{$tag} {$attribute}>";

				if ( ! is_string( $value ) ) {
					continue;
				}

				if ( 'style' === $attribute ) {
					foreach ( array_filter( array_map( 'trim', explode( ';', $value ) ) ) as $style ) {
						$names[] = "{$tag} style=\"" . strtolower( trim( strtok( $style, ':' ) ) ) . '">';
					}
				} elseif ( in_array( $attribute, wp_kses_uri_attributes(), true ) && self::has_blocked_protocol( $value ) ) {
					$names[] = "{$tag} {$attribute}=\"" . strtok( trim( $value ), ':' ) . ':">';
				}
			}
		}

		if ( $tags->paused_at_incomplete_token() ) {
			$names[] = 'an unfinished tag';
		}

		return has_blocks( $text ) ? array_merge( $names, self::list_block_markup( parse_blocks( $text ) ) ) : $names;
	}

	/**
	 * List the markup held in block attributes.
	 *
	 * @param  array[] $blocks Parsed blocks.
	 * @return string[]
	 */
	private static function list_block_markup( $blocks ) {
		$names = array();

		foreach ( $blocks as $block ) {
			$attributes = (array) $block['attrs'];

			array_walk_recursive(
				$attributes,
				function ( $value ) use ( &$names ) {
					if ( is_string( $value ) && self::has_tag( $value ) ) {
						$names = array_merge( $names, self::list_markup( $value ) );
					}
				}
			);

			$names = array_merge( $names, self::list_block_markup( $block['innerBlocks'] ) );
		}

		return $names;
	}

	/**
	 * Whether WordPress would take the protocol off an address.
	 *
	 * @param  string $url Address.
	 * @return bool
	 */
	private static function has_blocked_protocol( $url ) {
		$allowed = wp_kses_bad_protocol( $url, wp_allowed_protocols() );

		// Tidying up the case or spaces is no loss.
		return 0 !== strcasecmp( preg_replace( '/\s+/', '', $allowed ), preg_replace( '/\s+/', '', $url ) );
	}

	/**
	 * Refuse the save rather than drop markup without anyone noticing.
	 *
	 * @param  array $lost     What would be removed, as keys.
	 * @param  bool  $can_keep Whether existing markup is kept when it is sent back unchanged.
	 * @return WP_Error
	 */
	private static function get_error( $lost, $can_keep ) {
		$message  = 'Nothing was saved. This user can\'t save unfiltered HTML via MCP: ' . implode( ', ', array_keys( $lost ) ) . '. Leave it out, or ask a person to add it in WordPress. ';
		$message .= $can_keep ? 'A block or value that already has it is kept if it is sent back unchanged.' : 'If it is there already, a person who may save it has to make this edit.';

		return new WP_Error( 'unsafe_markup', $message );
	}

	/**
	 * Finds each top-level block's byte range, so content can be spliced without re-serializing it.
	 *
	 * @param  string $content Serialized block markup.
	 * @return array[] Start and end offsets per top-level block; empty when the delimiters don't balance.
	 */
	public static function get_block_ranges( $content ) {
		// Core's block delimiter pattern, from WP_Block_Parser::next_token().
		$pattern = '/<!--\s+(?P<closer>\/)?wp:(?P<namespace>[a-z][a-z0-9_-]*\/)?(?P<name>[a-z][a-z0-9_-]*)\s+(?P<attrs>{(?:(?:[^}]+|}+(?=})|(?!}\s+\/?-->).)*+)?}\s+)?(?P<void>\/)?-->/s';
		$ranges  = array();
		$depth   = 0;
		$start   = 0;

		if ( ! preg_match_all( $pattern, $content, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE ) ) {
			return array();
		}

		foreach ( $matches as $match ) {
			$offset    = $match[0][1];
			$end       = $offset + strlen( $match[0][0] );
			$is_closer = isset( $match['closer'] ) && '/' === $match['closer'][0];
			$is_void   = isset( $match['void'] ) && '/' === $match['void'][0];

			if ( $is_closer ) {
				--$depth;

				if ( $depth < 0 ) {
					return array();
				}

				if ( 0 === $depth ) {
					$ranges[] = array( $start, $end );
				}

				continue;
			}

			if ( 0 === $depth ) {
				$start = $offset;

				if ( $is_void ) {
					$ranges[] = array( $start, $end );
				}
			}

			if ( ! $is_void ) {
				++$depth;
			}
		}

		return 0 === $depth ? $ranges : array();
	}
}
