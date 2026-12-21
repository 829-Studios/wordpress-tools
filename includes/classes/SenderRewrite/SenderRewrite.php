<?php
/**
 * Rewrites 829-owned From and Reply-To addresses on outgoing mail.
 *
 * @package wordpress-tools
 */

namespace WordPressTools\SenderRewrite;

use WordPressTools\Singleton;
use WordPressTools\Settings\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class SenderRewrite
 */
class SenderRewrite {

	use Singleton;

	/**
	 * Default replacement From address. The only place it is defined.
	 */
	const DEFAULT_ADDRESS = 'no-reply@emailby829.com';

	/**
	 * Default domains whose From addresses are rewritten.
	 */
	const DEFAULT_DOMAINS = [
		'829analytics.com',
		'829.dev',
		'829digital.com',
		'829inc.com',
		'829llc.com',
		'829studio.co',
		'829studios.co',
		'829-studios.com',
		'829studios.com',
		'829studios.org',
		'829worldwide.com',
		'sbscomms.com',
		'sbscomms.net',
		'strangebrewstrategies.com',
	];

	/**
	 * 829's dedicated sending domains. Never rewritten, whatever the settings say.
	 */
	const SENDING_DOMAINS = [ 'emailby829.com', '829email.com' ];

	/**
	 * Listed domains a site may still send as, keyed by the domain it runs on (subdomains included).
	 */
	const SITE_EXEMPTIONS = [
		'829studios.com' => [ '829llc.com' ],
	];

	/**
	 * Setup module
	 */
	public function setup() {
		add_filter( 'wp_mail', [ $this, 'filter_wp_mail' ], PHP_INT_MAX );
		add_filter( 'wp_mail_from', [ $this, 'filter_wp_mail_from' ], PHP_INT_MAX );

		// Other plugins also filter wp_mail_from at PHP_INT_MAX, so check the final address too.
		add_action( 'phpmailer_init', [ $this, 'filter_phpmailer' ], PHP_INT_MAX );
	}

	/**
	 * Whether the rewrite is on. Constant, then filter, then setting.
	 *
	 * @return bool
	 */
	public static function is_enabled() {
		if ( defined( 'WPT_REWRITE_829_SENDER' ) ) {
			return boolval( constant( 'WPT_REWRITE_829_SENDER' ) );
		}

		$settings = Settings::get_settings();

		/**
		 * Filters whether 829-owned From addresses are rewritten.
		 *
		 * @param bool $enabled Whether the rewrite is on.
		 */
		return (bool) apply_filters( 'wpt_rewrite_829_sender', (bool) $settings['rewrite_829_sender'] );
	}

	/**
	 * The address that replaces a matched From. Constant, then filter, then setting.
	 *
	 * @return string
	 */
	public static function get_replacement_address() {
		if ( defined( 'WPT_SENDER_REWRITE_ADDRESS' ) ) {
			$address = constant( 'WPT_SENDER_REWRITE_ADDRESS' );
		} else {
			$settings = Settings::get_settings();

			/**
			 * Filters the address that replaces an 829-owned From address.
			 *
			 * @param string $address Replacement address.
			 */
			$address = apply_filters( 'wpt_sender_rewrite_address', $settings['sender_rewrite_address'] );
		}

		$address = is_string( $address ) ? trim( $address ) : '';

		if ( ! self::is_valid_replacement( $address, self::get_matched_domains() ) ) {
			return self::DEFAULT_ADDRESS;
		}

		return $address;
	}

	/**
	 * Whether an address can be used as the replacement.
	 *
	 * @param string $address Address to check.
	 * @param array  $domains Matched domains.
	 * @return bool
	 */
	public static function is_valid_replacement( $address, $domains ) {
		return is_email( $address ) && ! self::domain_in_list( self::get_domain( $address ), $domains );
	}

	/**
	 * The domains whose From addresses are rewritten on this site.
	 *
	 * @return array
	 */
	public static function get_matched_domains() {
		$settings = Settings::get_settings();

		return self::without_exempt_domains( self::normalize_domains( $settings['sender_rewrite_domains'] ) );
	}

	/**
	 * This site's lowercased host.
	 *
	 * @return string
	 */
	public static function get_site_host() {
		return strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
	}

	/**
	 * Drop the domains this site may send as: the one it is on, plus its SITE_EXEMPTIONS.
	 *
	 * @param array $domains Normalized domains.
	 * @return array
	 */
	public static function without_exempt_domains( $domains ) {
		$host   = self::get_site_host();
		$exempt = [];

		foreach ( self::SITE_EXEMPTIONS as $site => $allowed ) {
			if ( self::domain_in_list( $host, [ $site ] ) ) {
				$exempt = array_merge( $exempt, $allowed );
			}
		}

		return array_values(
			array_filter(
				$domains,
				function ( $domain ) use ( $host, $exempt ) {
					return ! self::domain_in_list( $host, [ $domain ] ) && ! in_array( $domain, $exempt, true );
				}
			)
		);
	}

	/**
	 * Lowercase and de-duplicate a domain list, dropping the sending domains.
	 *
	 * @param mixed $domains Domains.
	 * @return array Normalized domains, or the defaults when none are left.
	 */
	public static function normalize_domains( $domains ) {
		$normalized = [];

		foreach ( (array) $domains as $domain ) {
			if ( ! is_string( $domain ) ) {
				continue;
			}

			$domain = strtolower( trim( $domain, " \t\n\r\0\x0B@." ) );

			// At least one dot, so a bare TLD like "net" can't match every address under it.
			if ( '' === $domain || ! preg_match( '/^[a-z0-9-]+(\.[a-z0-9-]+)+$/', $domain ) || self::domain_in_list( $domain, self::SENDING_DOMAINS ) ) {
				continue;
			}

			$normalized[] = $domain;
		}

		$normalized = array_values( array_unique( $normalized ) );

		return $normalized ? $normalized : self::DEFAULT_DOMAINS;
	}

	/**
	 * The lowercased domain of an email address.
	 *
	 * @param string $address Email address.
	 * @return string
	 */
	protected static function get_domain( $address ) {
		$at = strrpos( $address, '@' );

		return false === $at ? '' : strtolower( trim( substr( $address, $at + 1 ) ) );
	}

	/**
	 * Whether a domain equals, or is a subdomain of, one in the list.
	 *
	 * @param string $domain  Lowercased domain.
	 * @param array  $domains Lowercased domains.
	 * @return bool
	 */
	protected static function domain_in_list( $domain, $domains ) {
		if ( '' === $domain ) {
			return false;
		}

		foreach ( $domains as $listed ) {
			if ( $domain === $listed || substr( $domain, -strlen( '.' . $listed ) ) === '.' . $listed ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether a From address should be rewritten.
	 *
	 * @param string $address     From address.
	 * @param string $replacement Replacement address.
	 * @return bool
	 */
	protected static function matches( $address, $replacement ) {
		$domain = self::get_domain( $address );

		// The replacement's own domain never matches, so a rewrite can't loop.
		if ( self::domain_in_list( $domain, array_merge( self::SENDING_DOMAINS, [ self::get_domain( $replacement ) ] ) ) ) {
			return false;
		}

		return self::domain_in_list( $domain, self::get_matched_domains() );
	}

	/**
	 * Rewrite a From header in the wp_mail() arguments.
	 *
	 * @param array $args wp_mail() arguments.
	 * @return array
	 */
	public function filter_wp_mail( $args ) {
		if ( ! is_array( $args ) || empty( $args['headers'] ) || ! self::is_enabled() ) {
			return $args;
		}

		if ( is_string( $args['headers'] ) ) {
			$args['headers'] = $this->rewrite_headers( $args['headers'] );
		} elseif ( is_array( $args['headers'] ) ) {
			foreach ( $args['headers'] as $key => $header ) {
				if ( is_string( $header ) ) {
					$args['headers'][ $key ] = $this->rewrite_headers( $header );
				}
			}
		}

		return $args;
	}

	/**
	 * Rewrite the From address when it didn't come from a header.
	 *
	 * @param string $from From address.
	 * @return string
	 */
	public function filter_wp_mail_from( $from ) {
		if ( ! is_string( $from ) || ! self::is_enabled() ) {
			return $from;
		}

		$replacement = self::get_replacement_address();

		return self::matches( $from, $replacement ) ? $replacement : $from;
	}

	/**
	 * Rewrite the From address PHPMailer is about to send with.
	 *
	 * @param \PHPMailer\PHPMailer\PHPMailer $phpmailer PHPMailer instance.
	 */
	public function filter_phpmailer( $phpmailer ) {
		// phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
		if ( ! is_object( $phpmailer ) || ! isset( $phpmailer->From ) || ! is_string( $phpmailer->From ) || ! self::is_enabled() ) {
			return;
		}

		$replacement = self::get_replacement_address();

		// phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
		if ( self::matches( $phpmailer->From, $replacement ) ) {
			$phpmailer->From = $replacement; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
		}

		if ( ! is_callable( [ $phpmailer, 'getReplyToAddresses' ] ) ) {
			return;
		}

		$reply_tos = [];
		$changed   = false;

		foreach ( (array) $phpmailer->getReplyToAddresses() as $reply_to ) {
			if ( self::matches( $reply_to[0], $replacement ) ) {
				$reply_to[0] = $replacement;
				$changed     = true;
			}

			$reply_tos[] = $reply_to;
		}

		if ( ! $changed ) {
			return;
		}

		try {
			$phpmailer->clearReplyTos();

			foreach ( $reply_tos as $reply_to ) {
				$phpmailer->addReplyTo( $reply_to[0], $reply_to[1] );
			}
		} catch ( \Exception $e ) {
			return;
		}
	}

	/**
	 * Rewrite the addresses of every From and Reply-To line in a header string, leaving the rest untouched.
	 *
	 * @param string $headers One or more header lines.
	 * @return string
	 */
	protected function rewrite_headers( $headers ) {
		$rewritten = preg_replace_callback(
			'/^([ \t]*(from|reply-to)[ \t]*:)([^\r\n]*)/mi',
			function ( $matches ) {
				$value = 'from' === strtolower( $matches[2] )
					? $this->rewrite_from_value( $matches[3] )
					: $this->rewrite_reply_to_value( $matches[3] );

				return $matches[1] . $value;
			},
			$headers
		);

		return is_string( $rewritten ) ? $rewritten : $headers;
	}

	/**
	 * Swap every matched address in a Reply-To header value, which can list several.
	 *
	 * @param string $value Header value.
	 * @return string
	 */
	protected function rewrite_reply_to_value( $value ) {
		$replacement = self::get_replacement_address();

		$rewritten = preg_replace_callback(
			'/[^\s<>,;"]+@[^\s<>,;"]+/',
			function ( $matches ) use ( $replacement ) {
				return self::matches( $matches[0], $replacement ) ? $replacement : $matches[0];
			},
			$value
		);

		return is_string( $rewritten ) ? $rewritten : $value;
	}

	/**
	 * Swap the address in a From header value, keeping the name and spacing.
	 *
	 * @param string $value Header value: `email` or `Name <email>`.
	 * @return string
	 */
	protected function rewrite_from_value( $value ) {
		if ( preg_match( '/<([^<>]*)>[ \t]*$/', $value, $found, PREG_OFFSET_CAPTURE ) ) {
			$address = $found[1][0];
			$offset  = $found[1][1];
		} else {
			$address = trim( $value );
			$offset  = strlen( $value ) - strlen( ltrim( $value ) );
		}

		$replacement = self::get_replacement_address();

		if ( '' === trim( $address ) || ! self::matches( trim( $address ), $replacement ) ) {
			return $value;
		}

		return substr_replace( $value, $replacement, $offset, strlen( $address ) );
	}
}
