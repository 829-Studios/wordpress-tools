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
	 * OAuth endpoints the MCP client calls directly; the rest are browser pages.
	 */
	const CLIENT_ENDPOINTS = [ 'token', 'revoke' ];

	/**
	 * Setup module
	 */
	public function setup() {
		// The library is shared with other plugins (e.g. Imagify), so this filter governs their copy too.
		add_filter( 'wpmedia_mcp_oauth_server_enabled', [ $this, 'filter_server_enabled' ] );

		// Same Abilities API check other plugins use before booting the library.
		if ( ! class_exists( Bootstrap::class ) || ! function_exists( 'wp_register_ability' ) ) {
			return;
		}

		Bootstrap::instance();

		add_filter( 'redirect_canonical', [ $this, 'skip_canonical_redirect' ] );
		add_action( 'set_current_user', [ $this, 'enforce_site_access' ] );
		add_action( 'update_option_wpt_settings', [ $this, 'on_settings_update' ], 10, 2 );
		add_action( 'update_site_option_wpt_settings', [ $this, 'on_network_settings_update' ], 10, 3 );
	}

	/**
	 * Whether OAuth sign-in is turned on.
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
		return is_array( $settings ) && ! empty( $settings['enable_mcp'] ) && ! empty( $settings['enable_mcp_oauth'] );
	}

	/**
	 * Whether this front-end request is for an endpoint the MCP client calls without a browser login.
	 *
	 * @param \WP $wp Current WordPress environment.
	 * @return bool
	 */
	public static function is_client_request( $wp ): bool {
		if ( ! self::is_enabled() ) {
			return false;
		}

		if ( ! empty( $wp->query_vars['mcp_oauth_discovery'] ) ) {
			return true;
		}

		$endpoint = isset( $wp->query_vars['mcp_oauth_endpoint'] ) ? $wp->query_vars['mcp_oauth_endpoint'] : '';

		return in_array( $endpoint, self::CLIENT_ENDPOINTS, true );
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
	 * Under Require Login, drop a token's user who can no longer view this site.
	 *
	 * The library sets the user inside its REST callback, after API's membership check has run.
	 */
	public function enforce_site_access() {
		global $wp;

		if ( ! get_current_user_id() || ! RequireLogin::is_active() ) {
			return;
		}

		$route = isset( $wp->query_vars['rest_route'] ) ? $wp->query_vars['rest_route'] : '';

		if ( ! self::is_server_route( $route ) || RequireLogin::can_view() ) {
			return;
		}

		wp_set_current_user( 0 );
	}

	/**
	 * Re-persist the library's rewrite rules when the setting changes.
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
