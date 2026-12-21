<?php
/**
 * Plugin Name: 829 Studios - WordPress Tools
 * Plugin URI: https://www.829studios.com/
 * Description: WordPress tools for 829 Studios.
 * Version: 1.20.0
 * Author: 829 Studios
 * Author URI: https://www.829studios.com/
 * Text Domain: 829-wordpress-tools
 * Requires PHP: 7.4
 *
 * @package wordpress-tools
 */

namespace WordPressTools;

use WordPressTools\SSO\SSO;
use WordPressTools\PostPasswords\PostPasswords;
use WordPressTools\Comments\Comments;
use WordPressTools\Settings\Settings;
use WordPressTools\Authentication\Passwords;
use WordPressTools\Authentication\Usernames;
use WordPressTools\Authentication\LimitLogin;
use WordPressTools\Authentication\TwoFactor;
use WordPressTools\AdminCustomizations\AdminCustomizations;
use WordPressTools\PluginManagement\PluginManagement;
use YahnisElsts\PluginUpdateChecker\v5\PucFactory;
use WordPressTools\API\API;
use WordPressTools\SiteInfo\ActivityLog;
use WordPressTools\SiteInfo\SiteInfo;
use WordPressTools\MCP\MCP;
use WordPressTools\MCP\OAuth;
use WordPressTools\Roles;
use WordPressTools\Updates;
use WordPressTools\RoleManagement\RoleManagement;
use WordPressTools\NoIndex\NoIndex;
use WordPressTools\WpeCacheAccess\WpeCacheAccess;
use WordPressTools\NoIndexBanner\NoIndexBanner;
use WordPressTools\RequireLogin\RequireLogin;
use WordPressTools\NotFound\NotFoundLog;
use WordPressTools\NotFound\NotFoundDigest;
use WordPressTools\NotFound\NotFoundAdmin;
use WordPressTools\RandomContent\RandomContent;
use WordPressTools\GravityFormsRecaptcha\GravityFormsRecaptcha;
use WordPressTools\SenderRewrite\SenderRewrite;
use WP_CLI;

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'WPT_VERSION', '1.20.0' );
define( 'WPT_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'WPT_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

// Load utility functions
require_once __DIR__ . '/includes/utils.php';

if ( ! defined( 'WPT_IS_WPE' ) ) {
	$is_wpe = ( defined( 'WPE_APIKEY' ) || defined( 'WPE_FORCE_SSL_LOGIN' ) || defined( 'WPE_WHITELABEL' ) );

	define( 'WPT_IS_WPE', $is_wpe );
}

if ( ! defined( 'WPT_SSO_PROXY_URL' ) ) {
	define( 'WPT_SSO_PROXY_URL', 'https://x829-sso-proxy-ee756094fea9.herokuapp.com' );
}

if ( ! defined( 'DISALLOW_FILE_EDIT' ) ) {
	define( 'DISALLOW_FILE_EDIT', true );
}

if ( ! defined( 'WPT_SSO_DEFAULT_ROLE' ) ) {
	define( 'WPT_SSO_DEFAULT_ROLE', 'subscriber' );
}

if ( ! defined( 'WPT_SSO_DISABLE' ) ) {
	define( 'WPT_SSO_DISABLE', false );
}

if ( ! defined( 'WPT_SSO_GRANT_SUPER_ADMIN' ) ) {
	define( 'WPT_SSO_GRANT_SUPER_ADMIN', true );
}

if ( ! defined( 'WPT_SSO_DISALLOW_ALL_DIRECT_LOGIN' ) ) {
	define( 'WPT_SSO_DISALLOW_ALL_DIRECT_LOGIN', false );
}

if ( ! defined( 'WPT_ALLOW_ADMIN_SETTINGS_ACCESS' ) ) {
	define( 'WPT_ALLOW_ADMIN_SETTINGS_ACCESS', false );
}

if ( ! defined( 'WPT_LOGIN_ATTEMPT_LIMIT' ) ) {
	define( 'WPT_LOGIN_ATTEMPT_LIMIT', 10 );
}

if ( ! defined( 'WPT_LOGIN_LOCKOUT_DURATION' ) ) {
	define( 'WPT_LOGIN_LOCKOUT_DURATION', 900 ); // 15 minutes in seconds
}

if ( file_exists( __DIR__ . '/vendor/autoload.php' ) ) {
	require_once __DIR__ . '/vendor/autoload.php';
}

if ( ! defined( 'WP_ENVIRONMENT_TYPE' ) ) {
	if ( Utils\is_staging_domain() ) {
		define( 'WP_ENVIRONMENT_TYPE', 'staging' );
	} elseif ( Utils\is_local_environment() ) {
		define( 'WP_ENVIRONMENT_TYPE', 'development' );
	}
}

// Define a constant if we're network activated to allow plugin to respond accordingly.
$network_activated = Utils\is_network_activated( plugin_basename( __FILE__ ) );

if ( ! defined( 'WPT_IS_NETWORK' ) ) {
	define( 'WPT_IS_NETWORK', (bool) $network_activated );
}

spl_autoload_register(
	function ( $class_name ) {
		$path_parts = explode( '\\', $class_name );

		if ( ! empty( $path_parts ) ) {
			$package = $path_parts[0];

			unset( $path_parts[0] );

			if ( 'WordPressTools' === $package ) {
				require_once __DIR__ . '/includes/classes/' . implode( '/', $path_parts ) . '.php';
			} elseif ( 'ZxcvbnPhp' === $package ) {
				require_once __DIR__ . '/vendor/bjeavons/zxcvbn-php/src/' . implode( '/', $path_parts ) . '.php';
			}
		}
	}
);

require_once __DIR__ . '/vendor/yahnis-elsts/plugin-update-checker/plugin-update-checker.php';

$plugin_updater = PucFactory::buildUpdateChecker(
	'https://github.com/829-studios/wordpress-tools/',
	__FILE__,
	'wordpress-tools'
);

Updates::apply_channel( $plugin_updater );

PluginManagement::instance();

add_action(
	'plugins_loaded',
	function () {
		SSO::instance();
		PostPasswords::instance();
		Comments::instance();
		Settings::instance();
		Passwords::instance();
		Usernames::instance();
		LimitLogin::instance();
		TwoFactor::instance();
		AdminCustomizations::instance();
		ActivityLog::instance();
		SiteInfo::instance();
		API::instance();
		MCP::instance();
		OAuth::instance();
		RoleManagement::instance();
		NoIndex::instance();
		WpeCacheAccess::instance();
		NoIndexBanner::instance();
		RequireLogin::instance();
		NotFoundLog::instance();
		NotFoundDigest::instance();
		NotFoundAdmin::instance();
		RandomContent::instance();
		GravityFormsRecaptcha::instance();
		SenderRewrite::instance();
	}
);

// Generate an API key on activation if one doesn't exist.
register_activation_hook( __FILE__, [ Settings::class, 'maybe_generate_api_key' ] );

// Create the MCP roles on activation.
register_activation_hook( __FILE__, [ Roles::class, 'register_roles' ] );

// Stop the 404 cron events, which would otherwise keep firing with no handler.
register_deactivation_hook( __FILE__, [ NotFoundLog::class, 'deactivate' ] );
register_deactivation_hook( __FILE__, [ NotFoundDigest::class, 'deactivate' ] );

// On admin load, ensure an API key exists (covers plugin updates).
add_action(
	'admin_init',
	[ Settings::class, 'maybe_generate_api_key' ]
);

// On admin load, ensure the MCP roles exist and are current (covers plugin updates).
add_action(
	'admin_init',
	[ Roles::class, 'maybe_register_roles' ]
);

// Register WP-CLI commands
if ( defined( 'WP_CLI' ) && WP_CLI ) {
	\WP_CLI::add_command( '829-tools', 'WordPressTools\Commands' );
}
