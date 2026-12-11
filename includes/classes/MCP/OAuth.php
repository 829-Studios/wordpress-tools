<?php
/**
 * MCP OAuth sign-in
 *
 * Lets MCP clients connect by signing in to WordPress, using the wp-media/mcp-oauth library.
 *
 * @package  WordPressTools
 */

namespace WordPressTools\MCP;

use WordPressTools\Singleton;
use WordPressTools\Settings\Settings;
use WordPressTools\RequireLogin\RequireLogin;
use WPMedia\MCP\OAuth\Bootstrap;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * OAuth class
 */
class OAuth {

	use Singleton;

	/**
	 * REST route of the library's MCP server.
	 */
	const ROUTE = '/mcp/mcp-oauth-server';

	/**
	 * Paths the MCP client calls directly, with the query var and value their rewrite rule sets.
	 * The other OAuth endpoints are browser pages and stay behind Require Login.
	 */
	const CLIENT_PATHS = [
		'.well-known/oauth-protected-resource'   => [ 'mcp_oauth_discovery', 'protected-resource' ],
		'.well-known/oauth-authorization-server' => [ 'mcp_oauth_discovery', 'authorization-server' ],
		'oauth/token'                            => [ 'mcp_oauth_endpoint', 'token' ],
		'oauth/revoke'                           => [ 'mcp_oauth_endpoint', 'revoke' ],
	];

	/**
	 * MCP clients trusted beyond the library's built-in Claude clients, by publisher.
	 * Each must publish a client ID metadata document; the library has no dynamic client registration.
	 */
	const TRUSTED_PUBLISHERS = [
		'chatgpt' => [
			'client_ids' => [ 'https://chatgpt.com/oauth/client.json' ],
			'host'       => 'chatgpt.com',
		],
	];

	/**
	 * Setup module
	 */
	public function setup() {
		// The library is shared with other plugins (e.g. Imagify), so this filter governs their copy too.
		// Runs last so no other filter can switch the server back on.
		add_filter( 'wpmedia_mcp_oauth_server_enabled', [ $this, 'filter_server_enabled' ], PHP_INT_MAX );

		// Same Abilities API check other plugins use before booting the library.
		if ( ! class_exists( Bootstrap::class ) || ! function_exists( 'wp_register_ability' ) ) {
			return;
		}

		Bootstrap::instance();

		add_filter( 'redirect_canonical', [ $this, 'skip_canonical_redirect' ] );
		add_filter( 'wpmedia_mcp_oauth_trusted_publishers', [ $this, 'add_trusted_publishers' ] );
		add_filter( 'http_response', [ $this, 'use_public_client_auth' ], 10, 3 );
		add_action( 'set_current_user', [ $this, 'enforce_site_access' ] );
		// Before the library's own handlers at the default priority.
		add_action( 'template_redirect', [ $this, 'require_mcp_access' ], 9 );
		add_action( 'update_option_wpt_settings', [ $this, 'on_settings_update' ], 10, 2 );
		add_action( 'update_site_option_wpt_settings', [ $this, 'on_network_settings_update' ], 10, 3 );
	}

	/**
	 * Whether OAuth sign-in is on: it follows Enable MCP unless a site turns it off with the filter.
	 *
	 * @return bool
	 */
	public static function is_enabled(): bool {
		return self::is_enabled_in( Settings::get_settings() );
	}

	/**
	 * Whether the given settings turn OAuth sign-in on.
	 *
	 * @param mixed $settings Settings array.
	 * @return bool
	 */
	private static function is_enabled_in( $settings ): bool {
		if ( ! is_array( $settings ) || empty( $settings['enable_mcp'] ) ) {
			return false;
		}

		/**
		 * Filters whether MCP OAuth sign-in is on while Enable MCP is on.
		 *
		 * @param bool $enabled Whether OAuth sign-in is on. Default true.
		 */
		return (bool) apply_filters( 'wpt_mcp_oauth_enabled', true );
	}

	/**
	 * Whether this front-end request is for an endpoint the MCP client calls without a browser login.
	 *
	 * @param \WP $wp Current WordPress environment.
	 * @return bool
	 */
	public static function is_client_request( $wp ): bool {
		// Match the path, not just the query vars, which any URL can carry in its query string.
		if ( ! self::is_enabled() || ! isset( self::CLIENT_PATHS[ $wp->request ] ) ) {
			return false;
		}

		list( $var, $value ) = self::CLIENT_PATHS[ $wp->request ];

		// The query string can also override the value the rewrite rule set.
		return isset( $wp->query_vars[ $var ] ) && $value === $wp->query_vars[ $var ];
	}

	/**
	 * Whether a REST route is the OAuth MCP server, which authenticates its own bearer tokens.
	 *
	 * @param string $route REST route.
	 * @return bool
	 */
	public static function is_server_route( $route ): bool {
		return self::is_enabled() && self::ROUTE === '/' . trim( (string) $route, '/' );
	}

	/**
	 * Keep the library's server off unless this site turns it on.
	 *
	 * @param bool $enabled Whether the OAuth server is enabled.
	 * @return bool
	 */
	public function filter_server_enabled( $enabled ) {
		return self::is_enabled() ? $enabled : false;
	}

	/**
	 * Trust the extra MCP clients, alongside the library's own.
	 *
	 * @param array $publishers Trusted publishers, keyed by slug.
	 * @return array
	 */
	public function add_trusted_publishers( $publishers ) {
		return array_merge( (array) $publishers, self::TRUSTED_PUBLISHERS );
	}

	/**
	 * Fetch a trusted client's metadata document as a public client when it supports that.
	 *
	 * ChatGPT's document defaults to private_key_jwt but lists "none" as supported. The library
	 * only accepts public clients, and advertises only "none", which is what ChatGPT then uses.
	 *
	 * @param array|\WP_Error $response HTTP response.
	 * @param array           $args     Request arguments.
	 * @param string          $url      Request URL.
	 * @return array|\WP_Error
	 */
	public function use_public_client_auth( $response, $args, $url ) {
		if ( is_wp_error( $response ) || ! in_array( $url, array_merge( ...array_column( self::TRUSTED_PUBLISHERS, 'client_ids' ) ), true ) ) {
			return $response;
		}

		$doc = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( ! is_array( $doc ) || 'none' === ( $doc['token_endpoint_auth_method'] ?? 'none' ) ) {
			return $response;
		}

		if ( ! in_array( 'none', (array) ( $doc['token_endpoint_auth_methods_supported'] ?? [] ), true ) ) {
			return $response;
		}

		$doc['token_endpoint_auth_method'] = 'none';
		$response['body']                  = wp_json_encode( $doc );

		return $response;
	}

	/**
	 * Skip WordPress's trailing-slash redirect on OAuth URLs, which strict clients may not follow.
	 *
	 * @param string|false $redirect_url Redirect target.
	 * @return string|false
	 */
	public function skip_canonical_redirect( $redirect_url ) {
		if ( get_query_var( 'mcp_oauth_endpoint' ) || get_query_var( 'mcp_oauth_discovery' ) ) {
			return false;
		}

		return $redirect_url;
	}

	/**
	 * Drop a token's user who can no longer use MCP, or, under Require Login, can no longer view this site.
	 *
	 * The library sets the user inside its REST callback, after API's membership check has run.
	 */
	public function enforce_site_access() {
		global $wp;

		if ( ! get_current_user_id() ) {
			return;
		}

		$route = isset( $wp->query_vars['rest_route'] ) ? $wp->query_vars['rest_route'] : '';

		if ( ! self::is_server_route( $route ) ) {
			return;
		}

		if ( MCP::current_user_can_use_mcp() && ( ! RequireLogin::is_active() || RequireLogin::can_view() ) ) {
			return;
		}

		wp_set_current_user( 0 );
	}

	/**
	 * Only users who can use MCP may approve a connection; the library allows any logged-in user.
	 */
	public function require_mcp_access() {
		if ( ! in_array( get_query_var( 'mcp_oauth_endpoint' ), [ 'authorize', 'authorize-callback', 'consent' ], true ) ) {
			return;
		}

		if ( ! self::is_enabled() || ! is_user_logged_in() || MCP::current_user_can_use_mcp() ) {
			return;
		}

		wp_die(
			esc_html__( 'Your account can\'t use MCP on this site, so it can\'t connect Claude. Ask an administrator to give you an MCP role.', 'wordpress-tools' ),
			esc_html__( 'MCP access required', 'wordpress-tools' ),
			[ 'response' => 403 ]
		);
	}

	/**
	 * Re-persist the library's rewrite rules when Enable MCP changes.
	 *
	 * @param mixed $old_value Previous settings.
	 * @param mixed $value     New settings.
	 */
	public function on_settings_update( $old_value, $value ) {
		if ( self::is_enabled_in( $old_value ) === self::is_enabled_in( $value ) ) {
			return;
		}

		if ( method_exists( Bootstrap::class, 'schedule_rewrite_flush' ) ) {
			Bootstrap::schedule_rewrite_flush();
		}
	}

	/**
	 * Network save: only this site is flushed, but the library re-adds missing rules on other sites itself.
	 *
	 * @param string $option    Option name.
	 * @param mixed  $value     New settings.
	 * @param mixed  $old_value Previous settings.
	 */
	public function on_network_settings_update( $option, $value, $old_value ) {
		$this->on_settings_update( $old_value, $value );
	}
}
