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
	 * Check post content. Blocks the post already has, written the same, are kept where WordPress would keep them.
	 *
	 * @param  string $content  New content.
	 * @param  string $existing The post's current content.
	 * @return string|WP_Error Content that is safe to save.
	 */
	public static function clean_content( $content, $existing = '' ) {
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

		$removed = array();
		$clean   = '';
		$offset  = 0;

		// Each piece is filtered alone, so markup left open in one can't change what the next one means.
		foreach ( self::get_block_ranges( $content ) as $range ) {
			$block  = substr( $content, $range[0], $range[1] - $range[0] );
			$clean .= self::filter( substr( $content, $offset, $range[0] - $offset ), $removed );
			$clean .= isset( $known[ $block ] ) ? $block : self::filter( $block, $removed );
			$offset = $range[1];
		}

		$clean .= self::filter( substr( $content, $offset ), $removed );

		return $removed ? self::get_error( $removed, $can_keep ) : $clean;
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

		$removed = array();

		self::filter( $post->post_content, $removed );
		self::filter( $post->post_excerpt, $removed );

		if ( ! $removed ) {
			return true;
		}

		return new WP_Error( 'would_lose_markup', "Nothing was saved. Post {$post->ID} has markup that this user can't save, so WordPress would remove it: " . implode( ', ', array_keys( $removed ) ) . '. Ask a person to make this edit in WordPress.' );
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

		$known   = array();
		$removed = array();

		// As plain data: a stored object may be of a class that is not loaded, which can't be walked.
		self::walk(
			json_decode( (string) wp_json_encode( $existing ) ),
			function ( $text ) use ( &$known ) {
				$known[ $text ] = true;

				return $text;
			}
		);

		$clean = self::walk(
			$value,
			function ( $text ) use ( $known, &$removed ) {
				if ( isset( $known[ $text ] ) ) {
					return $text;
				}

				// A script address needs no tag around it. The end of the pattern spares a title like "JavaScript: The Basics".
				if ( preg_match( '/^(?:javascript|vbscript):.*[(=`%]/is', preg_replace( '/[\x00-\x20]+/', '', $text ) ) ) {
					$removed['javascript: link'] = true;
				}

				return self::filter( $text, $removed );
			}
		);

		return $removed ? self::get_error( $removed, true ) : $clean;
	}

	/**
	 * Run a callback on every string in a value, keys included, and on those inside a JSON string.
	 *
	 * @param  mixed    $value    Value.
	 * @param  callable $callback Takes a string and returns one.
	 * @return mixed
	 */
	private static function walk( $value, $callback ) {
		if ( is_array( $value ) || $value instanceof \stdClass ) {
			$result = array();

			foreach ( (array) $value as $key => $item ) {
				$result[ is_string( $key ) ? $callback( $key ) : $key ] = self::walk( $item, $callback );
			}

			return is_array( $value ) ? $result : (object) $result;
		}

		if ( ! is_string( $value ) ) {
			return $value;
		}

		$json = preg_match( '/^\s*[\[{]/', $value ) ? json_decode( $value ) : null;

		if ( ! is_array( $json ) && ! is_object( $json ) ) {
			return $callback( $value );
		}

		$clean = wp_json_encode( self::walk( $json, $callback ) );

		return wp_json_encode( $json ) === $clean ? $value : $clean;
	}

	/**
	 * Filter a string as WordPress does for an author.
	 *
	 * @param  string $text    Text.
	 * @param  array  $removed Collects the names of unsafe things taken out.
	 * @return string
	 */
	private static function filter( $text, &$removed ) {
		// Only these start a tag in a browser, so anything else is stored as sent.
		if ( ! preg_match( '#<[a-z/!?]#i', $text ) ) {
			return $text;
		}

		$clean = wp_kses_post( $text );

		// Encoding every & is harmless but would change titles and links in block attributes.
		if ( self::decode_ampersands( $clean ) === self::decode_ampersands( has_blocks( $text ) ? serialize_blocks( parse_blocks( $text ) ) : $text ) ) {
			return $text;
		}

		$before = self::count_unsafe( $text );
		$after  = self::count_unsafe( $clean );

		foreach ( $before as $name => $count ) {
			if ( $count > ( $after[ $name ] ?? 0 ) ) {
				$removed[ $name ] = true;
			}
		}

		return $clean;
	}

	/**
	 * Undo the encoding of ampersands, in markup and in block attributes.
	 *
	 * @param  string $text Text.
	 * @return string
	 */
	private static function decode_ampersands( $text ) {
		return str_replace( array( '&amp;', '\u0026amp;' ), array( '&', '\u0026' ), $text );
	}

	/**
	 * Count elements, event handlers and script links. Only names what was removed: wp_kses_post() does the removing.
	 *
	 * @param  string $text Markup.
	 * @return int[] Keyed by name.
	 */
	private static function count_unsafe( $text ) {
		// Block attributes hold markup with these characters escaped.
		$text  = str_ireplace( array( '\u003c', '\u003e', '\u0022' ), array( '<', '>', '"' ), $text );
		$names = array();

		preg_match_all( '#<([a-z][a-z0-9:-]*)#i', $text, $elements );
		preg_match_all( '#<[a-z][^>]*?[\s/"\'](on[a-z]+)\s*=#i', $text, $handlers );
		preg_match_all( '#(?:javascript|vbscript)\s*:#i', $text, $links );

		foreach ( $elements[1] as $element ) {
			$names[] = '<' . strtolower( $element ) . '>';
		}

		foreach ( $handlers[1] as $handler ) {
			$names[] = strtolower( $handler ) . ' attribute';
		}

		return array_count_values( array_merge( $names, array_fill( 0, count( $links[0] ), 'javascript: link' ) ) );
	}

	/**
	 * Refuse the save rather than drop markup without anyone noticing.
	 *
	 * @param  array $removed  What would be removed, as keys.
	 * @param  bool  $can_keep Whether existing markup is kept when it is sent back unchanged.
	 * @return WP_Error
	 */
	private static function get_error( $removed, $can_keep ) {
		$message = 'Nothing was saved. This user can\'t save unfiltered HTML via MCP: ' . implode( ', ', array_keys( $removed ) ) . '. Leave it out, or ask a person to add it in WordPress.';

		if ( $can_keep ) {
			$message .= ' A block or value that already has it is kept if it is sent back unchanged.';
		} else {
			$message .= ' If the post already has it, a person who may save it has to make this edit.';
		}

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
