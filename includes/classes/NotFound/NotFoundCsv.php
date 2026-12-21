<?php
/**
 * CSV export of logged 404s
 *
 * @package  WordPressTools
 */

namespace WordPressTools\NotFound;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Formats and writes 404 report rows as CSV, shared by the admin export and the daily email.
 */
class NotFoundCsv {

	/**
	 * Max URLs in one export, to bound memory on a 30-day export.
	 *
	 * @var int
	 */
	const MAX_URLS = 10000;

	/**
	 * CSV rows for a report's URLs. Call while switched to the report's site so times use its timezone.
	 *
	 * @param array[] $urls Rows from NotFoundLog::get_report().
	 * @return array[] Each a list of cell values, without the Site column.
	 */
	public static function get_rows( $urls ) {
		$types = [
			'internal' => __( 'Broken link on this site', 'wordpress-tools' ),
			'external' => __( 'External site', 'wordpress-tools' ),
			'none'     => '',
		];

		return array_map(
			function ( $row ) use ( $types ) {
				return [
					$row['url'],
					$row['hits'],
					$row['referrer'],
					$types[ $row['referrer_type'] ],
					$row['first_seen'],
					get_date_from_gmt( $row['last_seen'], 'Y-m-d H:i' ),
				];
			},
			$urls
		);
	}

	/**
	 * Write the header row, preceded by a BOM so Excel reads non-ASCII paths as UTF-8.
	 *
	 * @param resource $handle    Writable handle.
	 * @param bool     $with_site Whether rows start with a Site column.
	 */
	public static function write_header( $handle, $with_site ) {
		$header = [
			__( 'URL', 'wordpress-tools' ),
			__( 'Hits', 'wordpress-tools' ),
			__( 'Linked From', 'wordpress-tools' ),
			__( 'Link Type', 'wordpress-tools' ),
			__( 'First Seen', 'wordpress-tools' ),
			__( 'Last Seen', 'wordpress-tools' ),
		];

		fwrite( $handle, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
		self::put( $handle, $with_site ? array_merge( [ __( 'Site', 'wordpress-tools' ) ], $header ) : $header );
	}

	/**
	 * Write rows from get_rows(), stopping once the file reaches $max_bytes.
	 *
	 * @param resource $handle    Writable handle.
	 * @param array[]  $rows      From get_rows().
	 * @param string   $site      Site column value, or '' for none.
	 * @param int      $max_bytes Size limit, or 0 for none. Needs a seekable handle.
	 * @return bool Whether every row was written.
	 */
	public static function write_rows( $handle, $rows, $site = '', $max_bytes = 0 ) {
		foreach ( $rows as $row ) {
			if ( $max_bytes && ftell( $handle ) >= $max_bytes ) {
				return false;
			}

			self::put( $handle, '' !== $site ? array_merge( [ $site ], $row ) : $row );
		}

		return true;
	}

	/**
	 * Write one line, neutralizing cells a spreadsheet would run as a formula.
	 *
	 * @param resource $handle Writable handle.
	 * @param array    $cells  Cell values.
	 */
	private static function put( $handle, $cells ) {
		$cells = array_map(
			function ( $cell ) {
				$cell = (string) $cell;

				// Logged paths and referrers come from visitors, so a cell could be "=HYPERLINK(...)".
				return preg_match( '/^[=+\-@\t\r]/', $cell ) ? "'" . $cell : $cell;
			},
			$cells
		);

		// Empty escape character gives RFC 4180 quoting and avoids PHP 8.4's deprecation of the default.
		fputcsv( $handle, $cells, ',', '"', '' );
	}
}
