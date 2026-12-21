<?php
/**
 * 829 Settings
 *
 * @package  WordPressTools
 */

namespace WordPressTools\Settings;

use WordPressTools\Singleton;
use WordPressTools\NoIndex\NoIndex;
use WordPressTools\RequireLogin\RequireLogin;
use WordPressTools\MCP\OAuth;
use WordPressTools\Updates;
use WordPressTools\SenderRewrite\SenderRewrite;
use function WordPressTools\Utils\is_local_environment;
use function WordPressTools\Utils\is_staging_or_dev;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Settings class
 */
class Settings {

	use Singleton;

	/**
	 * Slug of the top-level menu page, which is also the first tab.
	 */
	const PAGE_SLUG = 'wpt-829-settings';

	/**
	 * Setup module
	 *
	 * @since 1.0
	 */
	public function setup() {
		add_action( 'admin_init', [ $this, 'register_settings' ] );

		if ( WPT_IS_NETWORK ) {
			add_action( 'network_admin_menu', [ $this, 'register_settings_pages' ] );
			add_action( 'network_admin_edit_wpt_829_settings', [ $this, 'save_network_settings' ] );
		} else {
			add_action( 'admin_menu', [ $this, 'register_settings_pages' ] );
		}

		add_action( 'admin_post_wpt_regenerate_api_key', [ $this, 'handle_api_key_regenerate' ] );
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_settings_assets' ] );
		add_action( 'network_admin_enqueue_scripts', [ $this, 'enqueue_settings_assets' ] );
		add_action( 'wp_ajax_wpt_search_users', [ $this, 'ajax_search_users' ] );
		add_action( 'wp_ajax_wpt_noindex_disable', [ $this, 'ajax_noindex_disable' ] );
		add_action( 'wp_ajax_wpt_noindex_enable', [ $this, 'ajax_noindex_enable' ] );
	}

	/**
	 * Get all plugin settings with defaults.
	 *
	 * @since 1.0
	 * @return array Array of all settings with default values applied.
	 */
	public static function get_settings() {
		$defaults = [
			'allow_sso'                       => 1,
			'restrict_829_credential_login'   => 1,
			'credential_login_allow_list'     => [],
			'two_factor_allow_list'           => [],
			'disable_comments'                => 0,
			'require_strong_passwords'        => 1,
			'password_protect'                => 0,
			'restrict_plugin_management'      => 1,
			'plugin_management_allow_list'    => [],
			'restrict_theme_management'       => 1,
			'theme_management_allow_list'     => [],
			'protect_829_admin_roles'         => 1,
			'restrict_rest_api'               => 'users',
			'limit_login'                     => 1,
			'enable_mcp'                      => 1,
			'update_channel'                  => Updates::CHANNEL_STABLE,
			'wpe_cache_clear_users'           => [],
			'noindex_banner_enabled'          => 1,
			'noindex_banner_excluded_domains' => [],
			'require_login'                   => 0,
			'restrict_gf_recaptcha'           => 1,
			'log_404s'                        => 1,
			'digest_404_emails'               => [],
			'rewrite_829_sender'              => 1,
			'sender_rewrite_address'          => SenderRewrite::DEFAULT_ADDRESS,
			'sender_rewrite_domains'          => SenderRewrite::DEFAULT_DOMAINS,
		];

		// Get settings from single option
		if ( WPT_IS_NETWORK ) {
			$settings = get_site_option( 'wpt_settings', [] );
		} else {
			$settings = get_option( 'wpt_settings', [] );
		}

		// One-time migration: rename legacy *_whitelist keys to *_allow_list.
		$legacy_keys = [
			'credential_login_whitelist'  => 'credential_login_allow_list',
			'plugin_management_whitelist' => 'plugin_management_allow_list',
			'theme_management_whitelist'  => 'theme_management_allow_list',
		];
		$migrated    = false;
		foreach ( $legacy_keys as $old => $new ) {
			if ( array_key_exists( $old, $settings ) ) {
				$settings[ $new ] = $settings[ $old ];
				unset( $settings[ $old ] );
				$migrated = true;
			}
		}
		if ( $migrated ) {
			if ( WPT_IS_NETWORK ) {
				update_site_option( 'wpt_settings', $settings );
			} else {
				update_option( 'wpt_settings', $settings );
			}
		}

		// Merge with defaults to ensure all keys exist
		return wp_parse_args( $settings, $defaults );
	}

	/**
	 * Get the read API key. Constant takes priority over DB value.
	 *
	 * @return string
	 */
	public static function get_dashboard_api_key() {
		if ( defined( 'WPT_DASHBOARD_API_KEY' ) && ! empty( WPT_DASHBOARD_API_KEY ) ) {
			return WPT_DASHBOARD_API_KEY;
		}

		if ( WPT_IS_NETWORK ) {
			return (string) get_site_option( 'wpt_dashboard_api_key', '' );
		}

		return (string) get_option( 'wpt_dashboard_api_key', '' );
	}

	/**
	 * Check if the current user can access 829 Settings.
	 *
	 * @return bool
	 */
	public function can_access_settings() {
		// Check proper capability based on network activation
		if ( WPT_IS_NETWORK ) {
			if ( ! current_user_can( 'manage_network_options' ) ) {
				return false;
			}
		} elseif ( ! current_user_can( 'manage_options' ) ) {
				return false;
		}

		// If WPT_ALLOW_ADMIN_SETTINGS_ACCESS is true, allow any admin/super admin
		if ( defined( 'WPT_ALLOW_ADMIN_SETTINGS_ACCESS' ) && WPT_ALLOW_ADMIN_SETTINGS_ACCESS ) {
			return true;
		}

		// Check if we're on a local environment
		// phpcs:ignore WordPress.NamingConventions.ValidFunctionName.FunctionNameInvalid
		if ( is_local_environment() ) {
			return true;
		}

		// Get current user
		$current_user = wp_get_current_user();

		// Check if user has an 829llc.com email
		if ( $current_user && $current_user->user_email ) {
			$email_domain = substr( strrchr( $current_user->user_email, '@' ), 1 );
			if ( '829llc.com' === $email_domain ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Settings tabs, each with the fields it renders and the setting keys those fields own.
	 *
	 * @return array
	 */
	protected function get_tabs() {
		$tabs = [
			'security'     => [
				'title'  => __( 'Login & Security', 'wordpress-tools' ),
				'fields' => [
					'allow_sso'                     => [
						'label'    => __( 'Allow 829 Studios SSO', 'wordpress-tools' ),
						'callback' => 'sso_setting_callback',
						'keys'     => [ 'allow_sso' ],
					],
					'restrict_829_credential_login' => [
						'label'    => __( 'Restrict 829 Credential Login', 'wordpress-tools' ),
						'callback' => 'restrict_829_credential_login_setting_callback',
						'keys'     => [ 'restrict_829_credential_login', 'credential_login_allow_list' ],
					],
					'two_factor_allow_list'         => [
						'label'    => __( 'External Email Users', 'wordpress-tools' ),
						'callback' => 'two_factor_allow_list_setting_callback',
						'keys'     => [ 'two_factor_allow_list' ],
					],
					'require_strong_passwords'      => [
						'label'    => __( 'Require Strong Passwords', 'wordpress-tools' ),
						'callback' => 'passwords_setting_callback',
						'keys'     => [ 'require_strong_passwords' ],
					],
					'limit_login'                   => [
						'label'    => __( 'Limit Login Attempts', 'wordpress-tools' ),
						'callback' => 'limit_login_setting_callback',
						'keys'     => [ 'limit_login' ],
					],
					'restrict_rest_api'             => [
						'label'    => __( 'REST API Availability', 'wordpress-tools' ),
						'callback' => 'restrict_rest_api_setting_callback',
						'keys'     => [ 'restrict_rest_api' ],
					],
				],
			],
			'permissions'  => [
				'title'  => __( 'Permissions', 'wordpress-tools' ),
				'fields' => [
					'restrict_plugin_management' => [
						'label'    => __( 'Restrict Plugin Management', 'wordpress-tools' ),
						'callback' => 'restrict_plugin_management_setting_callback',
						'keys'     => [ 'restrict_plugin_management', 'plugin_management_allow_list' ],
					],
					'restrict_theme_management'  => [
						'label'    => __( 'Restrict Theme Management', 'wordpress-tools' ),
						'callback' => 'restrict_theme_management_setting_callback',
						'keys'     => [ 'restrict_theme_management', 'theme_management_allow_list' ],
					],
					'protect_829_admin_roles'    => [
						'label'    => __( 'Protect 829 Admin Roles', 'wordpress-tools' ),
						'callback' => 'protect_829_admin_roles_setting_callback',
						'keys'     => [ 'protect_829_admin_roles' ],
					],
					'restrict_gf_recaptcha'      => [
						'label'    => __( 'Restrict Gravity Forms reCAPTCHA Settings', 'wordpress-tools' ),
						'callback' => 'restrict_gf_recaptcha_setting_callback',
						'keys'     => [ 'restrict_gf_recaptcha' ],
					],
					'wpe_cache_clear_users'      => [
						'label'    => __( 'WPE Cache Clear Management', 'wordpress-tools' ),
						'callback' => 'wpe_cache_clear_users_setting_callback',
						'keys'     => [ 'wpe_cache_clear_users' ],
					],
				],
			],
			'content'      => [
				'title'  => __( 'Content', 'wordpress-tools' ),
				'fields' => [
					'disable_comments' => [
						'label'    => __( 'Disable Comments', 'wordpress-tools' ),
						'callback' => 'comments_setting_callback',
						'keys'     => [ 'disable_comments' ],
					],
					'password_protect' => [
						'label'    => __( 'Enable Password Protected Content', 'wordpress-tools' ),
						'callback' => 'password_protect_setting_callback',
						'keys'     => [ 'password_protect' ],
					],
				],
			],
			'visibility'   => [
				'title'  => __( 'Visibility', 'wordpress-tools' ),
				'fields' => [
					'require_login'  => [
						'label'    => __( 'Require Login to View Site', 'wordpress-tools' ),
						'callback' => 'require_login_setting_callback',
						'keys'     => [ 'require_login' ],
					],
					'noindex_status' => [
						'label'    => __( 'Force No-Index on Staging/Dev', 'wordpress-tools' ),
						'callback' => 'noindex_status_setting_callback',
						'keys'     => [],
					],
					'noindex_banner' => [
						'label'    => __( 'No-Index Banner', 'wordpress-tools' ),
						'callback' => 'noindex_banner_setting_callback',
						'keys'     => [ 'noindex_banner_enabled', 'noindex_banner_excluded_domains' ],
					],
				],
			],
			'404s'         => [
				'title'  => __( '404 Monitoring', 'wordpress-tools' ),
				'fields' => [
					'404_monitoring' => [
						'label'    => __( '404 Monitoring', 'wordpress-tools' ),
						'callback' => 'not_found_setting_callback',
						'keys'     => [ 'log_404s', 'digest_404_emails' ],
					],
				],
			],
			'email'        => [
				'title'  => __( 'Email', 'wordpress-tools' ),
				'fields' => [
					'sender_rewrite' => [
						'label'    => __( 'Rewrite 829 Sender Addresses', 'wordpress-tools' ),
						'callback' => 'sender_rewrite_setting_callback',
						'keys'     => [ 'rewrite_829_sender', 'sender_rewrite_address', 'sender_rewrite_domains' ],
					],
				],
			],
			'integrations' => [
				'title'  => __( 'Integrations', 'wordpress-tools' ),
				'fields' => [
					'enable_mcp'        => [
						'label'    => __( 'Enable MCP', 'wordpress-tools' ),
						'callback' => 'mcp_setting_callback',
						'keys'     => [ 'enable_mcp' ],
					],
					'dashboard_api_key' => [
						'label'    => __( 'Dashboard Read API Key', 'wordpress-tools' ),
						'callback' => 'api_key_setting_callback',
						'keys'     => [],
					],
				],
			],
			'updates'      => [
				'title'  => __( 'Updates', 'wordpress-tools' ),
				'fields' => [
					'update_channel' => [
						'label'    => __( 'Plugin Update Channel', 'wordpress-tools' ),
						'callback' => 'update_channel_setting_callback',
						'keys'     => [ 'update_channel' ],
					],
				],
			],
		];

		if ( ! WPT_IS_WPE && ! is_local_environment() ) {
			unset( $tabs['permissions']['fields']['wpe_cache_clear_users'] );
		}

		return $tabs;
	}

	/**
	 * Admin page slug for a tab. The first tab uses the top-level slug.
	 *
	 * @param string $tab Tab key.
	 * @return string
	 */
	protected function get_page_slug( $tab ) {
		return array_key_first( $this->get_tabs() ) === $tab ? self::PAGE_SLUG : self::PAGE_SLUG . '-' . $tab;
	}

	/**
	 * Admin URL for a tab.
	 *
	 * @param string $tab Tab key.
	 * @return string
	 */
	protected function get_tab_url( $tab ) {
		return add_query_arg(
			'page',
			$this->get_page_slug( $tab ),
			WPT_IS_NETWORK ? network_admin_url( 'admin.php' ) : admin_url( 'admin.php' )
		);
	}

	/**
	 * Tab for the current admin page, falling back to the first tab.
	 *
	 * @return string
	 */
	protected function get_current_tab() {
		$tabs = $this->get_tabs();
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		foreach ( array_keys( $tabs ) as $tab ) {
			if ( $this->get_page_slug( $tab ) === $page ) {
				return $tab;
			}
		}

		return array_key_first( $tabs );
	}

	/**
	 * Register the top-level settings menu with one submenu per tab.
	 */
	public function register_settings_pages() {
		// Only show menu if user can access settings
		if ( ! $this->can_access_settings() ) {
			return;
		}

		$capability = WPT_IS_NETWORK ? 'manage_network_options' : 'manage_options';

		add_menu_page(
			esc_html__( '829 Settings', 'wordpress-tools' ),
			esc_html__( '829 Settings', 'wordpress-tools' ),
			$capability,
			self::PAGE_SLUG,
			[ $this, 'render_settings_page' ],
			$this->get_menu_icon(),
			2.1 // After Dashboard (2) and before anything pushed into 3, such as Propel's Theme Blocks.
		);

		foreach ( $this->get_tabs() as $tab => $config ) {
			add_submenu_page(
				self::PAGE_SLUG,
				/* translators: %s: settings tab name */
				esc_html( sprintf( __( '%s ‹ 829 Settings', 'wordpress-tools' ), $config['title'] ) ),
				esc_html( $config['title'] ),
				$capability,
				$this->get_page_slug( $tab ),
				[ $this, 'render_settings_page' ]
			);
		}

		// Plugins that turn on custom_menu_order push unlisted items to the bottom, so reposition last.
		add_filter( 'menu_order', [ $this, 'place_menu_after_dashboard' ], PHP_INT_MAX );

		$this->maybe_redirect_legacy_url();
	}

	/**
	 * Put 829 Settings directly under Dashboard.
	 *
	 * @param array $menu_order Menu slugs in display order.
	 * @return array
	 */
	public function place_menu_after_dashboard( $menu_order ) {
		if ( ! is_array( $menu_order ) ) {
			return $menu_order;
		}

		$menu_order = array_values( array_diff( $menu_order, [ self::PAGE_SLUG ] ) );
		$dashboard  = array_search( 'index.php', $menu_order, true );

		array_splice( $menu_order, false === $dashboard ? 0 : $dashboard + 1, 0, [ self::PAGE_SLUG ] );

		return $menu_order;
	}

	/**
	 * Send bookmarks of the old Settings → 829 Settings URL to the new page.
	 */
	protected function maybe_redirect_legacy_url() {
		global $pagenow;

		$legacy_parent = WPT_IS_NETWORK ? 'settings.php' : 'options-general.php';

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( $legacy_parent !== $pagenow || ! isset( $_GET['page'] ) || self::PAGE_SLUG !== $_GET['page'] ) {
			return;
		}

		wp_safe_redirect( $this->get_tab_url( array_key_first( $this->get_tabs() ) ) );
		exit;
	}

	/**
	 * 829 logo as a data URI menu icon; WP recolors it to match the admin color scheme.
	 *
	 * @return string
	 */
	protected function get_menu_icon() {
		$svg = file_get_contents( WPT_PLUGIN_DIR . 'assets/svg/logo.svg' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents

		if ( ! $svg ) {
			return 'dashicons-admin-generic';
		}

		// Core's svg-painter only recolors existing fill attributes.
		$svg = preg_replace( '/<svg\b/', '<svg fill="black"', $svg, 1 );

		return 'data:image/svg+xml;base64,' . base64_encode( $svg ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}

	/**
	 * Register settings.
	 */
	public function register_settings() {
		// Network saves go through save_network_settings(); registering there would
		// re-run sanitize_settings() on every update_site_option().
		if ( ! WPT_IS_NETWORK ) {
			$this->register_setting();
		}

		foreach ( $this->get_tabs() as $tab => $config ) {
			$page    = $this->get_page_slug( $tab );
			$section = 'wpt_829_' . $tab . '_section';

			add_settings_section( $section, '', '__return_false', $page );

			foreach ( $config['fields'] as $id => $field ) {
				add_settings_field(
					'wpt_' . $id,
					esc_html( $field['label'] ),
					[ $this, $field['callback'] ],
					$page,
					$section
				);
			}
		}
	}

	/**
	 * Register the single wpt_settings option with the Settings API.
	 */
	protected function register_setting() {
		register_setting(
			'wpt_829_settings',
			'wpt_settings',
			[
				'type'              => 'array',
				'sanitize_callback' => [ $this, 'sanitize_settings' ],
				'default'           => [
					'allow_sso'                       => 1,
					'restrict_829_credential_login'   => 1,
					'credential_login_allow_list'     => [],
					'two_factor_allow_list'           => [],
					'disable_comments'                => 0,
					'require_strong_passwords'        => 1,
					'password_protect'                => 0,
					'restrict_plugin_management'      => 1,
					'plugin_management_allow_list'    => [],
					'restrict_theme_management'       => 1,
					'theme_management_allow_list'     => [],
					'protect_829_admin_roles'         => 1,
					'restrict_rest_api'               => 'users',
					'limit_login'                     => 1,
					'enable_mcp'                      => 1,
					'update_channel'                  => Updates::CHANNEL_STABLE,
					'wpe_cache_clear_users'           => [],
					'noindex_banner_enabled'          => 1,
					'noindex_banner_excluded_domains' => [],
					'require_login'                   => 0,
					'restrict_gf_recaptcha'           => 1,
					'log_404s'                        => 1,
					'digest_404_emails'               => [],
					'rewrite_829_sender'              => 1,
					'sender_rewrite_address'          => SenderRewrite::DEFAULT_ADDRESS,
					'sender_rewrite_domains'          => SenderRewrite::DEFAULT_DOMAINS,
				],
			]
		);
	}

	/**
	 * SSO setting callback.
	 */
	public function sso_setting_callback() {
		$settings  = self::get_settings();
		$allow_sso = $settings['allow_sso'];
		?>
		<fieldset>
			<input id="wpt-allow-sso-yes" name="wpt_settings[allow_sso]" type="radio" value="1"<?php checked( 1, $allow_sso ); ?> />
			<label for="wpt-allow-sso-yes">
				<?php esc_html_e( 'Yes', 'wordpress-tools' ); ?>
			</label><br>

			<input id="wpt-allow-sso-no" name="wpt_settings[allow_sso]" type="radio" value="0"<?php checked( 0, $allow_sso ); ?> />
			<label for="wpt-allow-sso-no">
				<?php esc_html_e( 'No', 'wordpress-tools' ); ?>
			</label>
			<p class="description"><?php esc_html_e( 'This allows members of 829 Studios to log in via SSO. This is extremely important to streamline maintenance of your website.', 'wordpress-tools' ); ?></p>
		</fieldset>
		<?php
	}

	/**
	 * Restrict 829 Credential Login setting callback.
	 */
	public function restrict_829_credential_login_setting_callback() {
		$settings   = self::get_settings();
		$restrict   = $settings['restrict_829_credential_login'];
		$allow_list = $settings['credential_login_allow_list'] ?? [];
		$this->render_credential_login_restriction_field( $restrict, $allow_list );
	}

	/**
	 * Shared fieldset for the Restrict 829 Credential Login setting.
	 *
	 * @param int   $restrict  1 if restriction is enabled.
	 * @param array $allow_list Currently saved user IDs.
	 */
	private function render_credential_login_restriction_field( int $restrict, array $allow_list ): void {
		?>
		<fieldset>
			<input id="wpt-restrict-829-credential-login-yes" name="wpt_settings[restrict_829_credential_login]" type="radio" value="1"<?php checked( 1, $restrict ); ?> />
			<label for="wpt-restrict-829-credential-login-yes">
				<?php esc_html_e( 'Yes', 'wordpress-tools' ); ?>
			</label><br>

			<input id="wpt-restrict-829-credential-login-no" name="wpt_settings[restrict_829_credential_login]" type="radio" value="0"<?php checked( 0, $restrict ); ?> />
			<label for="wpt-restrict-829-credential-login-no">
				<?php esc_html_e( 'No', 'wordpress-tools' ); ?>
			</label>
			<p class="description"><?php esc_html_e( 'Prevents users with @829llc.com or @829studios.com email addresses from logging in with username/password. They must use Okta SSO.', 'wordpress-tools' ); ?></p>
			<?php if ( defined( 'WPT_SSO_DISABLE' ) && WPT_SSO_DISABLE ) : ?>
				<p class="description" style="color:#d63638;margin-top:4px;"><?php esc_html_e( 'Warning: SSO is currently disabled (WPT_SSO_DISABLE). This restriction will not be enforced until SSO is re-enabled, to prevent lockout.', 'wordpress-tools' ); ?></p>
			<?php endif; ?>

			<div class="wpt-allow-list-container<?php echo $restrict ? '' : ' wpt-hidden'; ?>" data-restriction="restrict_829_credential_login">
				<p class="description" style="margin: 0 0 4px;"><strong><?php esc_html_e( 'Credential Login Exceptions', 'wordpress-tools' ); ?></strong></p>
				<p class="description" style="margin: 0 0 8px;"><?php esc_html_e( 'These users can still log in with credentials even when restriction is enabled.', 'wordpress-tools' ); ?></p>
				<?php $this->render_user_search_field( 'credential_login_allow_list', $allow_list ); ?>
			</div>
		</fieldset>
		<?php
	}

	/**
	 * External Email Users (2FA login exceptions) setting callback.
	 */
	public function two_factor_allow_list_setting_callback() {
		$settings   = self::get_settings();
		$allow_list = $settings['two_factor_allow_list'] ?? [];
		$this->render_two_factor_allow_list_field( $allow_list );
	}

	/**
	 * Shared fieldset for the 2FA login exceptions setting.
	 *
	 * @param array $allow_list Currently saved user IDs.
	 */
	private function render_two_factor_allow_list_field( array $allow_list ): void {
		?>
		<fieldset>
			<p class="description" style="margin: 0 0 4px;"><strong><?php esc_html_e( '2FA Login Exceptions', 'wordpress-tools' ); ?></strong></p>
			<p class="description" style="margin: 0 0 8px;"><?php esc_html_e( 'These users can still log in without using 2FA. Not recommended except for users with roles meant for third-party integrations.', 'wordpress-tools' ); ?></p>
			<?php $this->render_user_search_field( 'two_factor_allow_list', $allow_list ); ?>
		</fieldset>
		<?php
	}

	/**
	 * Render a user search field with tag-style selected users.
	 *
	 * @param string $setting_key Settings key for the allow list array.
	 * @param array  $user_ids    Currently saved user IDs.
	 */
	protected function render_user_search_field( $setting_key, $user_ids ) {
		$user_ids = array_filter( array_map( 'intval', (array) $user_ids ) );
		$users    = ! empty( $user_ids ) ? get_users( [ 'include' => $user_ids ] ) : [];
		?>
		<div class="wpt-user-search" data-setting-key="<?php echo esc_attr( $setting_key ); ?>">
			<div class="wpt-user-tags">
				<?php foreach ( $users as $user ) : ?>
					<span class="wpt-user-tag">
						<span class="wpt-user-tag-label"><?php echo esc_html( $user->display_name . ' (' . $user->user_email . ')' ); ?></span>
						<button type="button" class="wpt-user-tag-remove" data-user-id="<?php echo esc_attr( $user->ID ); ?>" aria-label="<?php echo esc_attr( sprintf( __( 'Remove %s', 'wordpress-tools' ), $user->display_name ) ); ?>">&times;</button>
					</span>
				<?php endforeach; ?>
			</div>
			<div class="wpt-user-ids">
				<?php foreach ( $user_ids as $uid ) : ?>
					<input type="hidden" name="wpt_settings[<?php echo esc_attr( $setting_key ); ?>][]" value="<?php echo esc_attr( $uid ); ?>" />
				<?php endforeach; ?>
			</div>
			<input type="text" class="wpt-user-search-input regular-text" placeholder="<?php esc_attr_e( 'Search users…', 'wordpress-tools' ); ?>" autocomplete="off" />
		</div>
		<?php
	}

	/**
	 * Comments setting callback.
	 */
	public function comments_setting_callback() {
		$settings         = self::get_settings();
		$disable_comments = $settings['disable_comments'];
		$is_disabled      = defined( 'WPT_DISABLE_COMMENTS' ) || has_filter( 'wpt_disable_comments' );
		?>
		<fieldset>
			<input id="wpt-disable-comments-yes" name="wpt_settings[disable_comments]" type="radio" value="1"<?php checked( 1, $disable_comments ); ?><?php disabled( $is_disabled ); ?> />
			<label for="wpt-disable-comments-yes">
				<?php esc_html_e( 'Yes', 'wordpress-tools' ); ?>
			</label><br>

			<input id="wpt-disable-comments-no" name="wpt_settings[disable_comments]" type="radio" value="0"<?php checked( 0, $disable_comments ); ?><?php disabled( $is_disabled ); ?> />
			<label for="wpt-disable-comments-no">
				<?php esc_html_e( 'No', 'wordpress-tools' ); ?>
			</label>
			<p class="description"><?php esc_html_e( 'This will remove all the comments related UI from the admin and frontend.', 'wordpress-tools' ); ?></p>
		</fieldset>
		<?php
	}

	/**
	 * Passwords setting callback.
	 */
	public function passwords_setting_callback() {
		$settings                 = self::get_settings();
		$require_strong_passwords = $settings['require_strong_passwords'];
		?>
		<fieldset>
			<input id="wpt-require-strong-passwords-yes" name="wpt_settings[require_strong_passwords]" type="radio" value="1"<?php checked( 1, $require_strong_passwords ); ?> />
			<label for="wpt-require-strong-passwords-yes">
				<?php esc_html_e( 'Yes', 'wordpress-tools' ); ?>
			</label><br>

			<input id="wpt-require-strong-passwords-no" name="wpt_settings[require_strong_passwords]" type="radio" value="0"<?php checked( 0, $require_strong_passwords ); ?> />
			<label for="wpt-require-strong-passwords-no">
				<?php esc_html_e( 'No', 'wordpress-tools' ); ?>
			</label>
			<p class="description"><?php esc_html_e( 'Require all users to use strong passwords.', 'wordpress-tools' ); ?></p>
		</fieldset>
		<?php
	}

	/**
	 * Password Protected Content setting callback.
	 */
	public function password_protect_setting_callback() {
		$settings         = self::get_settings();
		$password_protect = $settings['password_protect'];
		?>
		<fieldset>
			<input id="wpt-password-protect" name="wpt_settings[password_protect]" type="checkbox" value="1"<?php checked( 1, $password_protect ); ?> />
			<label for="wpt-password-protect">
				<?php esc_html_e( 'Enable password protected content', 'wordpress-tools' ); ?>
			</label>
			<p class="description"><?php esc_html_e( 'Enables password protected content. WordPress default password protected post functionality is insecure and does not work with page caching.', 'wordpress-tools' ); ?></p>
		</fieldset>
		<?php
	}

	/**
	 * Restrict Plugin Management setting callback.
	 */
	public function restrict_plugin_management_setting_callback() {
		$settings   = self::get_settings();
		$restrict   = $settings['restrict_plugin_management'];
		$allow_list = $settings['plugin_management_allow_list'] ?? [];
		$this->render_plugin_management_restriction_field( $restrict, $allow_list );
	}

	/**
	 * Shared fieldset for the Restrict Plugin Management setting.
	 *
	 * @param int   $restrict  1 if restriction is enabled.
	 * @param array $allow_list Currently saved user IDs.
	 */
	private function render_plugin_management_restriction_field( int $restrict, array $allow_list ): void {
		?>
		<fieldset>
			<input id="wpt-restrict-plugin-management-yes" name="wpt_settings[restrict_plugin_management]" type="radio" value="1"<?php checked( 1, $restrict ); ?> />
			<label for="wpt-restrict-plugin-management-yes">
				<?php esc_html_e( 'Yes', 'wordpress-tools' ); ?>
			</label><br>

			<input id="wpt-restrict-plugin-management-no" name="wpt_settings[restrict_plugin_management]" type="radio" value="0"<?php checked( 0, $restrict ); ?> />
			<label for="wpt-restrict-plugin-management-no">
				<?php esc_html_e( 'No', 'wordpress-tools' ); ?>
			</label>
			<p class="description"><?php esc_html_e( 'Only allows administrators with @829llc.com emails to install, update, or delete plugins.', 'wordpress-tools' ); ?></p>

			<div class="wpt-allow-list-container<?php echo $restrict ? '' : ' wpt-hidden'; ?>" data-restriction="restrict_plugin_management">
				<p class="description" style="margin: 0 0 4px;"><strong><?php esc_html_e( 'Allowed Users', 'wordpress-tools' ); ?></strong></p>
				<p class="description" style="margin: 0 0 8px;"><?php esc_html_e( 'These users can manage plugins even when restriction is enabled.', 'wordpress-tools' ); ?></p>
				<?php $this->render_user_search_field( 'plugin_management_allow_list', $allow_list ); ?>
			</div>
		</fieldset>
		<?php
	}

	/**
	 * Restrict Theme Management setting callback.
	 */
	public function restrict_theme_management_setting_callback() {
		$settings   = self::get_settings();
		$restrict   = $settings['restrict_theme_management'];
		$allow_list = $settings['theme_management_allow_list'] ?? [];
		$this->render_theme_management_restriction_field( $restrict, $allow_list );
	}

	/**
	 * Shared fieldset for the Restrict Theme Management setting.
	 *
	 * @param int   $restrict  1 if restriction is enabled.
	 * @param array $allow_list Currently saved user IDs.
	 */
	private function render_theme_management_restriction_field( int $restrict, array $allow_list ): void {
		?>
		<fieldset>
			<input id="wpt-restrict-theme-management-yes" name="wpt_settings[restrict_theme_management]" type="radio" value="1"<?php checked( 1, $restrict ); ?> />
			<label for="wpt-restrict-theme-management-yes">
				<?php esc_html_e( 'Yes', 'wordpress-tools' ); ?>
			</label><br>

			<input id="wpt-restrict-theme-management-no" name="wpt_settings[restrict_theme_management]" type="radio" value="0"<?php checked( 0, $restrict ); ?> />
			<label for="wpt-restrict-theme-management-no">
				<?php esc_html_e( 'No', 'wordpress-tools' ); ?>
			</label>
			<p class="description"><?php esc_html_e( 'Only allows administrators with @829llc.com emails to install, update, or delete themes.', 'wordpress-tools' ); ?></p>

			<div class="wpt-allow-list-container<?php echo $restrict ? '' : ' wpt-hidden'; ?>" data-restriction="restrict_theme_management">
				<p class="description" style="margin: 0 0 4px;"><strong><?php esc_html_e( 'Allowed Users', 'wordpress-tools' ); ?></strong></p>
				<p class="description" style="margin: 0 0 8px;"><?php esc_html_e( 'These users can manage themes even when restriction is enabled.', 'wordpress-tools' ); ?></p>
				<?php $this->render_user_search_field( 'theme_management_allow_list', $allow_list ); ?>
			</div>
		</fieldset>
		<?php
	}

	/**
	 * Protect 829 Admin Roles setting callback.
	 */
	public function protect_829_admin_roles_setting_callback() {
		$settings = self::get_settings();
		$this->render_protect_829_admin_roles_field( (int) $settings['protect_829_admin_roles'] );
	}

	/**
	 * Shared fieldset for the Protect 829 Admin Roles setting.
	 *
	 * @param int $protect 1 if protection is enabled.
	 */
	private function render_protect_829_admin_roles_field( int $protect ): void {
		?>
		<fieldset>
			<input id="wpt-protect-829-admin-roles-yes" name="wpt_settings[protect_829_admin_roles]" type="radio" value="1"<?php checked( 1, $protect ); ?> />
			<label for="wpt-protect-829-admin-roles-yes">
				<?php esc_html_e( 'Yes', 'wordpress-tools' ); ?>
			</label><br>

			<input id="wpt-protect-829-admin-roles-no" name="wpt_settings[protect_829_admin_roles]" type="radio" value="0"<?php checked( 0, $protect ); ?> />
			<label for="wpt-protect-829-admin-roles-no">
				<?php esc_html_e( 'No', 'wordpress-tools' ); ?>
			</label>
			<p class="description"><?php esc_html_e( 'Only allows administrators with @829llc.com emails to change the role of another administrator with an @829llc.com email.', 'wordpress-tools' ); ?></p>
		</fieldset>
		<?php
	}

	/**
	 * WPE Cache Clear Users setting callback.
	 */
	public function wpe_cache_clear_users_setting_callback() {
		$settings = self::get_settings();
		$user_ids = ! empty( $settings['wpe_cache_clear_users'] ) ? (array) $settings['wpe_cache_clear_users'] : [];
		$this->render_wpe_cache_clear_users_field( $user_ids );
	}

	/**
	 * Shared fieldset for the WPE Cache Clear Users setting.
	 *
	 * @param array $user_ids User IDs individually allowed to clear the WPE cache.
	 */
	private function render_wpe_cache_clear_users_field( array $user_ids ): void {
		?>
		<fieldset>
			<?php $this->render_user_search_field( 'wpe_cache_clear_users', $user_ids ); ?>
			<p class="description"><?php esc_html_e( 'Editors can always clear the WP Engine cache via the admin bar. Add individual users here to grant them the same access, without granting full administrator access.', 'wordpress-tools' ); ?></p>
		</fieldset>
		<?php
	}

	/**
	 * Render a user search field with tag-style selected users.
	 *
	 * @param string $setting_key Settings key for the allow list array.
	 * @param array  $user_ids    Currently saved user IDs.
	 */
	/**
	 * REST API Restriction setting callback.
	 */
	public function restrict_rest_api_setting_callback() {
		$settings = self::get_settings();
		$restrict = $settings['restrict_rest_api'];
		?>
		<fieldset>
			<p>
				<input id="wpt-restrict-rest-api-all" name="wpt_settings[restrict_rest_api]" type="radio" value="all"<?php checked( $restrict, 'all' ); ?> />
				<label for="wpt-restrict-rest-api-all">
					<?php esc_html_e( 'Restrict all access to authenticated users', 'wordpress-tools' ); ?>
				</label>
			</p>
			<p>
				<input id="wpt-restrict-rest-api-users" name="wpt_settings[restrict_rest_api]" type="radio" value="users"<?php checked( $restrict, 'users' ); ?> />
				<label for="wpt-restrict-rest-api-users">
					<?php
						echo wp_kses_post(
							sprintf(
								// translators: %s is a link to the developer reference for the users endpoint
								__( "Restrict access to the <code><a href='%s'>users</a></code> endpoint to authenticated users", 'wordpress-tools' ),
								esc_url( 'https://developer.wordpress.org/rest-api/reference/users/' )
							)
						);
					?>
				</label>
			</p>
			<p>
				<input id="wpt-restrict-rest-api-none" name="wpt_settings[restrict_rest_api]" type="radio" value="none"<?php checked( $restrict, 'none' ); ?> />
				<label for="wpt-restrict-rest-api-none">
					<?php esc_html_e( 'Publicly accessible', 'wordpress-tools' ); ?>
				</label>
			</p>
		</fieldset>
		<?php
	}

	/**
	 * Limit Login Attempts setting callback.
	 */
	public function limit_login_setting_callback() {
		$settings        = self::get_settings();
		$limit_login     = $settings['limit_login'];
		$attempt_limit   = defined( 'WPT_LOGIN_ATTEMPT_LIMIT' ) ? WPT_LOGIN_ATTEMPT_LIMIT : 10;
		$lockout_minutes = defined( 'WPT_LOGIN_LOCKOUT_DURATION' ) ? ceil( WPT_LOGIN_LOCKOUT_DURATION / 60 ) : 15;
		?>
		<fieldset>
			<input id="wpt-limit-login-yes" name="wpt_settings[limit_login]" type="radio" value="1"<?php checked( 1, $limit_login ); ?> />
			<label for="wpt-limit-login-yes">
				<?php esc_html_e( 'Yes', 'wordpress-tools' ); ?>
			</label><br>

			<input id="wpt-limit-login-no" name="wpt_settings[limit_login]" type="radio" value="0"<?php checked( 0, $limit_login ); ?> />
			<label for="wpt-limit-login-no">
				<?php esc_html_e( 'No', 'wordpress-tools' ); ?>
			</label>
			<p class="description">
				<?php
					echo esc_html(
						sprintf(
							/* translators: 1: attempt limit, 2: lockout minutes */
							__( 'Limits login attempts to %1$d per IP address within 5 minutes. After %1$d failed attempts, the IP is locked out for %2$d minutes.', 'wordpress-tools' ),
							$attempt_limit,
							$lockout_minutes
						)
					);
				?>
			</p>
		</fieldset>
		<?php
	}

	/**
	 * MCP setting callback.
	 */
	public function mcp_setting_callback() {
		$settings   = self::get_settings();
		$enable_mcp = $settings['enable_mcp'];
		$server_url = is_network_admin() ? '/wp-json' . OAuth::ROUTE : rest_url( ltrim( OAuth::ROUTE, '/' ) );
		?>
		<fieldset>
			<input id="wpt-enable-mcp-yes" name="wpt_settings[enable_mcp]" type="radio" value="1"<?php checked( 1, $enable_mcp ); ?> />
			<label for="wpt-enable-mcp-yes">
				<?php esc_html_e( 'Yes', 'wordpress-tools' ); ?>
			</label><br>

			<input id="wpt-enable-mcp-no" name="wpt_settings[enable_mcp]" type="radio" value="0"<?php checked( 0, $enable_mcp ); ?> />
			<label for="wpt-enable-mcp-no">
				<?php esc_html_e( 'No', 'wordpress-tools' ); ?>
			</label>
			<p class="description"><?php esc_html_e( 'Exposes site management tools (plugins, themes, users, system info) via the WordPress MCP Adapter.', 'wordpress-tools' ); ?></p>
			<p class="description"><?php esc_html_e( 'Claude and ChatGPT can connect by signing in to WordPress and approving access. Only administrators and users with an MCP role can approve. Each connection appears as an application password on the user\'s profile; delete it to revoke access.', 'wordpress-tools' ); ?></p>
			<p class="description">
				<?php esc_html_e( 'OAuth server URL:', 'wordpress-tools' ); ?>
				<code><?php echo esc_html( $server_url ); ?></code>
			</p>
		</fieldset>
		<?php
	}

	/**
	 * Restrict Gravity Forms reCAPTCHA Settings setting callback.
	 */
	public function restrict_gf_recaptcha_setting_callback() {
		$settings = self::get_settings();
		$restrict = $settings['restrict_gf_recaptcha'];
		?>
		<fieldset>
			<input id="wpt-restrict-gf-recaptcha-yes" name="wpt_settings[restrict_gf_recaptcha]" type="radio" value="1"<?php checked( 1, $restrict ); ?> />
			<label for="wpt-restrict-gf-recaptcha-yes">
				<?php esc_html_e( 'Yes', 'wordpress-tools' ); ?>
			</label><br>

			<input id="wpt-restrict-gf-recaptcha-no" name="wpt_settings[restrict_gf_recaptcha]" type="radio" value="0"<?php checked( 0, $restrict ); ?> />
			<label for="wpt-restrict-gf-recaptcha-no">
				<?php esc_html_e( 'No', 'wordpress-tools' ); ?>
			</label>
			<p class="description"><?php esc_html_e( 'Hides 829\'s reCAPTCHA projects and keys from non-829 users on the Gravity Forms reCAPTCHA settings page: v3 Enterprise only lists the saved project and site key, the v3 Classic and v2 secret key is masked and locked, and the setup can\'t be disconnected or replaced. Turn this off for clients who manage their own reCAPTCHA keys.', 'wordpress-tools' ); ?></p>
		</fieldset>
		<?php
	}

	/**
	 * 404 Monitoring setting callback.
	 */
	public function not_found_setting_callback() {
		$settings    = self::get_settings();
		$log_404s    = $settings['log_404s'];
		$emails_text = implode( "\n", (array) $settings['digest_404_emails'] );
		?>
		<fieldset>
			<input id="wpt-log-404s-yes" name="wpt_settings[log_404s]" type="radio" value="1"<?php checked( 1, $log_404s ); ?> />
			<label for="wpt-log-404s-yes"><?php esc_html_e( 'Yes', 'wordpress-tools' ); ?></label><br>

			<input id="wpt-log-404s-no" name="wpt_settings[log_404s]" type="radio" value="0"<?php checked( 0, $log_404s ); ?> />
			<label for="wpt-log-404s-no"><?php esc_html_e( 'No', 'wordpress-tools' ); ?></label>

			<p class="description"><?php esc_html_e( 'Counts visits to URLs that return a 404 (page not found) and the page that linked to them, for 30 days. Included in the Site Info endpoint for Apollo. Bot requests for files like .env or wp-admin scripts are skipped, and no IP addresses are stored.', 'wordpress-tools' ); ?></p>

			<p class="description" style="margin: 12px 0 4px;"><strong><?php esc_html_e( 'Daily Report Recipients', 'wordpress-tools' ); ?></strong></p>
			<p class="description" style="margin: 0 0 6px;">
				<?php
				if ( WPT_IS_NETWORK ) {
					esc_html_e( 'One email address per line. Just after midnight, these addresses get one email listing the 404s from the day that just ended, for every site in the network. Leave empty to send nothing. Never sent from staging or dev.', 'wordpress-tools' );
				} else {
					esc_html_e( 'One email address per line. Just after midnight, these addresses get a list of the 404s from the day that just ended. Leave empty to send nothing. Never sent from staging or dev.', 'wordpress-tools' );
				}
				?>
			</p>
			<textarea name="wpt_settings[digest_404_emails]" rows="3" class="large-text" style="max-width:400px;"><?php echo esc_textarea( $emails_text ); ?></textarea>
		</fieldset>
		<?php
	}

	/**
	 * Sender rewrite setting callback.
	 */
	public function sender_rewrite_setting_callback() {
		$settings       = self::get_settings();
		$enabled        = (int) $settings['rewrite_829_sender'];
		$address        = $settings['sender_rewrite_address'];
		$domains        = SenderRewrite::normalize_domains( $settings['sender_rewrite_domains'] );
		$domains_text   = implode( "\n", $domains );
		$own_domains    = array_diff( $domains, SenderRewrite::without_exempt_domains( $domains ) );
		$enabled_locked = defined( 'WPT_REWRITE_829_SENDER' ) || has_filter( 'wpt_rewrite_829_sender' );
		$address_locked = defined( 'WPT_SENDER_REWRITE_ADDRESS' ) || has_filter( 'wpt_sender_rewrite_address' );
		?>
		<fieldset>
			<input id="wpt-rewrite-829-sender-yes" name="wpt_settings[rewrite_829_sender]" type="radio" value="1"<?php checked( 1, $enabled ); ?><?php disabled( $enabled_locked ); ?> />
			<label for="wpt-rewrite-829-sender-yes"><?php esc_html_e( 'Yes', 'wordpress-tools' ); ?></label><br>

			<input id="wpt-rewrite-829-sender-no" name="wpt_settings[rewrite_829_sender]" type="radio" value="0"<?php checked( 0, $enabled ); ?><?php disabled( $enabled_locked ); ?> />
			<label for="wpt-rewrite-829-sender-no"><?php esc_html_e( 'No', 'wordpress-tools' ); ?></label>

			<p class="description"><?php esc_html_e( 'When this site sends an email from an address on one of the domains below, the From address is replaced with the replacement address. The From name and recipients are not changed. A Reply-To on one of these domains is replaced too; any other Reply-To, such as the person who filled out a form, is kept.', 'wordpress-tools' ); ?></p>
			<?php if ( $enabled_locked ) : ?>
				<p class="description">
					<?php
					echo esc_html(
						SenderRewrite::is_enabled()
							? __( 'Turned on in code (WPT_REWRITE_829_SENDER or the wpt_rewrite_829_sender filter).', 'wordpress-tools' )
							: __( 'Turned off in code (WPT_REWRITE_829_SENDER or the wpt_rewrite_829_sender filter).', 'wordpress-tools' )
					);
					?>
				</p>
			<?php endif; ?>

			<p class="description" style="margin: 12px 0 4px;"><strong><label for="wpt-sender-rewrite-address"><?php esc_html_e( 'Replacement Address', 'wordpress-tools' ); ?></label></strong></p>
			<input id="wpt-sender-rewrite-address" name="wpt_settings[sender_rewrite_address]" type="email" class="regular-text" value="<?php echo esc_attr( $address ); ?>"<?php disabled( $address_locked ); ?> />
			<p class="description">
				<?php
				if ( $address_locked ) {
					/* translators: %s: email address */
					echo esc_html( sprintf( __( 'Set in code (WPT_SENDER_REWRITE_ADDRESS or the wpt_sender_rewrite_address filter). Address in use: %s', 'wordpress-tools' ), SenderRewrite::get_replacement_address() ) );
				} else {
					/* translators: %s: email address */
					echo esc_html( sprintf( __( 'Cannot be on one of the domains below. Leave empty to use %s.', 'wordpress-tools' ), SenderRewrite::DEFAULT_ADDRESS ) );
				}
				?>
			</p>

			<p class="description" style="margin: 12px 0 4px;"><strong><label for="wpt-sender-rewrite-domains"><?php esc_html_e( 'Domains to Rewrite', 'wordpress-tools' ); ?></label></strong></p>
			<p class="description" style="margin: 0 0 6px;">
				<?php
				/* translators: %s: comma-separated list of domains */
				echo esc_html( sprintf( __( 'One domain per line. Subdomains are included. %s and the domain this site is on are never rewritten. Leave empty to restore the defaults.', 'wordpress-tools' ), implode( ', ', SenderRewrite::SENDING_DOMAINS ) ) );
				?>
			</p>
			<textarea id="wpt-sender-rewrite-domains" name="wpt_settings[sender_rewrite_domains]" rows="8" class="large-text" style="max-width:400px;"><?php echo esc_textarea( $domains_text ); ?></textarea>
			<?php if ( $own_domains ) : ?>
				<p class="description">
					<?php
					/* translators: %s: comma-separated list of domains */
					echo esc_html( sprintf( __( 'Not rewritten on this site: %s.', 'wordpress-tools' ), implode( ', ', $own_domains ) ) );
					?>
				</p>
			<?php endif; ?>
		</fieldset>
		<?php
	}

	/**
	 * Force No-Index on Staging/Dev setting callback.
	 */
	public function noindex_status_setting_callback() {
		$this->render_noindex_status_field();
	}

	/**
	 * Require Login setting callback.
	 */
	public function require_login_setting_callback() {
		$this->render_require_login_field();
	}

	/**
	 * Shared fieldset for the Require Login setting.
	 */
	private function render_require_login_field(): void {
		$settings      = self::get_settings();
		$is_locked     = RequireLogin::is_locked();
		$is_applicable = $is_locked || is_staging_or_dev();
		$value         = $is_locked ? (int) RequireLogin::is_active() : (int) $settings['require_login'];
		?>
		<fieldset>
			<?php if ( $is_locked ) : ?>
				<p class="description"><?php echo wp_kses_post( __( 'Set by the <code>WPT_REQUIRE_LOGIN</code> constant in <code>wp-config.php</code>, which overrides the setting below.', 'wordpress-tools' ) ); ?></p>
			<?php elseif ( ! $is_applicable ) : ?>
				<p class="description"><?php echo wp_kses_post( __( 'Not available in production, so a staging database pushed live can\'t lock the site. Define <code>WPT_REQUIRE_LOGIN</code> in <code>wp-config.php</code> to force it on.', 'wordpress-tools' ) ); ?></p>
			<?php endif; ?>

			<input id="wpt-require-login-yes" name="wpt_settings[require_login]" type="radio" value="1"<?php checked( 1, $value ); ?><?php disabled( ! $is_applicable || $is_locked ); ?> />
			<label for="wpt-require-login-yes">
				<?php esc_html_e( 'Yes', 'wordpress-tools' ); ?>
			</label><br>

			<input id="wpt-require-login-no" name="wpt_settings[require_login]" type="radio" value="0"<?php checked( 0, $value ); ?><?php disabled( ! $is_applicable || $is_locked ); ?> />
			<label for="wpt-require-login-no">
				<?php esc_html_e( 'No', 'wordpress-tools' ); ?>
			</label>
			<p class="description"><?php esc_html_e( 'Sends logged-out visitors to the login page, restricts the REST API to logged-in users, and turns off XML-RPC and user registration. Application passwords still work, so MCP is unaffected. Uploaded files are served directly by the web server and stay publicly accessible.', 'wordpress-tools' ); ?></p>
		</fieldset>
		<?php
	}

	/**
	 * Plugin Update Channel setting callback.
	 */
	public function update_channel_setting_callback() {
		$this->render_update_channel_field();
	}

	/**
	 * Shared fieldset for the Plugin Update Channel setting.
	 */
	private function render_update_channel_field(): void {
		$is_locked = Updates::is_channel_locked();
		$channel   = Updates::get_channel();
		$branch    = Updates::get_channel_branch( $channel );
		$type      = Updates::CHANNEL_STABLE;

		if ( Updates::CHANNEL_BETA === $channel ) {
			$type = Updates::CHANNEL_BETA;
		} elseif ( '' !== $branch ) {
			$type = 'branch';
		}

		$disabled = $is_locked ? ' disabled' : '';
		?>
		<fieldset>
			<?php if ( $is_locked ) : ?>
				<p class="description">
					<?php
						echo wp_kses_post(
							sprintf(
								/* translators: %s is the resolved update channel. */
								__( 'Set to <code>%s</code> by the <code>WPT_UPDATE_CHANNEL</code> constant in <code>wp-config.php</code>, which overrides the setting below.', 'wordpress-tools' ),
								esc_html( $channel )
							)
						);
					?>
				</p>
			<?php endif; ?>

			<input id="wpt-update-channel-stable" name="wpt_settings[update_channel_type]" type="radio" value="stable"<?php checked( Updates::CHANNEL_STABLE, $type ); ?><?php echo esc_attr( $disabled ); ?> />
			<label for="wpt-update-channel-stable">
				<?php esc_html_e( 'Stable — released versions only', 'wordpress-tools' ); ?>
			</label><br>

			<input id="wpt-update-channel-beta" name="wpt_settings[update_channel_type]" type="radio" value="beta"<?php checked( Updates::CHANNEL_BETA, $type ); ?><?php echo esc_attr( $disabled ); ?> />
			<label for="wpt-update-channel-beta">
				<?php esc_html_e( 'Beta — newest version including pre-releases', 'wordpress-tools' ); ?>
			</label><br>

			<input id="wpt-update-channel-branch" name="wpt_settings[update_channel_type]" type="radio" value="branch"<?php checked( 'branch', $type ); ?><?php echo esc_attr( $disabled ); ?> />
			<label for="wpt-update-channel-branch">
				<?php esc_html_e( 'Branch — pre-releases built from one branch only', 'wordpress-tools' ); ?>
			</label>
			<input
				id="wpt-update-channel-branch-slug"
				name="wpt_settings[update_channel_branch]"
				type="text"
				class="regular-text"
				value="<?php echo esc_attr( $branch ); ?>"
				placeholder="<?php esc_attr_e( 'e.g. feature/new-feature-name', 'wordpress-tools' ); ?>"
				<?php echo esc_attr( $disabled ); ?>
			/>
		</fieldset>
		<?php
	}

	/**
	 * Shared fieldset for the Force No-Index status setting.
	 */
	private function render_noindex_status_field(): void {
		$is_applicable  = is_staging_or_dev();
		$disabled_until = $is_applicable ? NoIndex::get_disabled_until() : 0;
		$is_disabled    = $disabled_until > 0;
		?>
		<fieldset>
			<?php if ( ! $is_applicable ) : ?>
				<p class="description"><?php esc_html_e( 'Not applicable — this site is running in a production environment.', 'wordpress-tools' ); ?></p>
			<?php elseif ( $is_disabled ) : ?>
				<?php
				$remaining_seconds = max( 0, $disabled_until - time() );
				$remaining_minutes = (int) ceil( $remaining_seconds / 60 );
				?>
				<p><span class="wpt-status-badge wpt-status-disabled"><?php esc_html_e( 'Temporarily Disabled', 'wordpress-tools' ); ?></span></p>
				<p class="description">
					<?php
					echo wp_kses(
						sprintf(
							/* translators: %s: number of minutes remaining */
							_n(
								'noindex enforcement is suspended. Resumes in %s minute.',
								'noindex enforcement is suspended. Resumes in %s minutes.',
								$remaining_minutes,
								'wordpress-tools'
							),
							'<strong>' . esc_html( $remaining_minutes ) . '</strong>'
						),
						[ 'strong' => [] ]
					);
					?>
				</p>
				<button type="button" id="wpt-noindex-enable-btn" class="button button-secondary"
					data-label="<?php esc_attr_e( 'Re-enable now', 'wordpress-tools' ); ?>"
					data-loading="<?php esc_attr_e( 'Re-enabling…', 'wordpress-tools' ); ?>">
					<?php esc_html_e( 'Re-enable now', 'wordpress-tools' ); ?>
				</button>
			<?php else : ?>
				<p><span class="wpt-status-badge wpt-status-active"><?php esc_html_e( 'Active', 'wordpress-tools' ); ?></span></p>
				<p class="description"><?php esc_html_e( 'noindex, nofollow is being injected on all frontend requests to this environment.', 'wordpress-tools' ); ?></p>
				<p style="margin-top:8px;display:flex;align-items:center;gap:6px;">
					<select id="wpt-noindex-duration">
						<option value="300"><?php esc_html_e( '5 minutes', 'wordpress-tools' ); ?></option>
						<option value="900"><?php esc_html_e( '15 minutes', 'wordpress-tools' ); ?></option>
						<option value="1800"><?php esc_html_e( '30 minutes', 'wordpress-tools' ); ?></option>
						<option value="3600"><?php esc_html_e( '1 hour', 'wordpress-tools' ); ?></option>
					</select>
					<button type="button" id="wpt-noindex-disable-btn" class="button button-secondary"
						data-label="<?php esc_attr_e( 'Temporarily Disable', 'wordpress-tools' ); ?>"
						data-loading="<?php esc_attr_e( 'Disabling…', 'wordpress-tools' ); ?>">
						<?php esc_html_e( 'Temporarily Disable', 'wordpress-tools' ); ?>
					</button>
				</p>
			<?php endif; ?>
		</fieldset>
		<?php
	}

	/**
	 * No-Index Banner setting callback.
	 */
	public function noindex_banner_setting_callback() {
		$settings         = self::get_settings();
		$enabled          = $settings['noindex_banner_enabled'];
		$excluded_domains = $settings['noindex_banner_excluded_domains'] ?? [];
		$domains_text     = implode( "\n", $excluded_domains );
		?>
		<fieldset>
			<input id="wpt-noindex-banner-yes" name="wpt_settings[noindex_banner_enabled]" type="radio" value="1"<?php checked( 1, $enabled ); ?> />
			<label for="wpt-noindex-banner-yes"><?php esc_html_e( 'Yes', 'wordpress-tools' ); ?></label><br>

			<input id="wpt-noindex-banner-no" name="wpt_settings[noindex_banner_enabled]" type="radio" value="0"<?php checked( 0, $enabled ); ?> />
			<label for="wpt-noindex-banner-no"><?php esc_html_e( 'No', 'wordpress-tools' ); ?></label>

			<p class="description"><?php esc_html_e( 'Show a warning banner to logged-in 829 users when a page is set to no-index on a production domain.', 'wordpress-tools' ); ?></p>

			<p class="description" style="margin: 12px 0 4px;"><strong><?php esc_html_e( 'Additional Excluded Domains', 'wordpress-tools' ); ?></strong></p>
			<p class="description" style="margin: 0 0 6px;"><?php esc_html_e( 'One domain per line. The banner will not appear on these domains or their subdomains.', 'wordpress-tools' ); ?></p>
			<textarea name="wpt_settings[noindex_banner_excluded_domains]" rows="4" class="large-text" style="max-width:400px;"><?php echo esc_textarea( $domains_text ); ?></textarea>
		</fieldset>
		<?php
	}

	/**
	 * AJAX handler: temporarily disable noindex enforcement.
	 */
	public function ajax_noindex_disable() {
		check_ajax_referer( 'wpt_noindex_toggle', 'nonce' );

		if ( ! $this->can_access_settings() ) {
			wp_send_json_error( esc_html__( 'Unauthorized.', 'wordpress-tools' ), 403 );
			return;
		}

		$allowed_durations = [ 300, 900, 1800, 3600 ];
		$duration          = isset( $_POST['duration'] ) ? intval( $_POST['duration'] ) : 300;
		if ( ! in_array( $duration, $allowed_durations, true ) ) {
			$duration = 300;
		}

		$disabled_until = NoIndex::set_timed_disable( $duration );
		wp_send_json_success( [ 'disabled_until' => $disabled_until ] );
	}

	/**
	 * AJAX handler: re-enable noindex enforcement immediately.
	 */
	public function ajax_noindex_enable() {
		check_ajax_referer( 'wpt_noindex_toggle', 'nonce' );

		if ( ! $this->can_access_settings() ) {
			wp_send_json_error( esc_html__( 'Unauthorized.', 'wordpress-tools' ), 403 );
			return;
		}

		NoIndex::clear_timed_disable();
		wp_send_json_success();
	}

	/**
	 * API Key setting callback.
	 */
	public function api_key_setting_callback() {
		if ( defined( 'WPT_DASHBOARD_API_KEY' ) && ! empty( WPT_DASHBOARD_API_KEY ) ) {
			?>
			<input type="text" value="<?php echo esc_attr( WPT_DASHBOARD_API_KEY ); ?>" class="regular-text" readonly />
			<p class="description"><?php esc_html_e( 'Defined in wp-config.php', 'wordpress-tools' ); ?></p>
			<?php
			return;
		}

		$key     = self::get_dashboard_api_key();
		$has_key = ! empty( $key );

		if ( $has_key ) {
			?>
			<input type="text" value="<?php echo esc_attr( $key ); ?>" class="regular-text" readonly />
			<?php
		} else {
			?>
			<input type="text" value="<?php esc_attr_e( 'No key generated', 'wordpress-tools' ); ?>" class="regular-text" disabled />
			<?php
		}
		?>
		<?php
		$regenerate_url = wp_nonce_url(
			admin_url( 'admin-post.php?action=wpt_regenerate_api_key' ),
			'wpt_regenerate_api_key'
		);
		?>
		<a href="<?php echo esc_url( $regenerate_url ); ?>" class="button button-secondary">
			<?php echo $has_key ? esc_html__( 'Regenerate Key', 'wordpress-tools' ) : esc_html__( 'Generate Key', 'wordpress-tools' ); ?>
		</a>
		<?php
	}

	/**
	 * Handle API key regeneration.
	 */
	public function handle_api_key_regenerate() {
		check_admin_referer( 'wpt_regenerate_api_key' );

		if ( WPT_IS_NETWORK ) {
			if ( ! current_user_can( 'manage_network_options' ) ) {
				wp_die( esc_html__( 'You do not have permission to perform this action.', 'wordpress-tools' ) );
			}
		} elseif ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'wordpress-tools' ) );
		}

		if ( defined( 'WPT_DASHBOARD_API_KEY' ) && ! empty( WPT_DASHBOARD_API_KEY ) ) {
			wp_die( esc_html__( 'API key is defined in wp-config.php and cannot be regenerated.', 'wordpress-tools' ) );
		}

		$key = wp_generate_password( 40, false );

		if ( WPT_IS_NETWORK ) {
			update_site_option( 'wpt_dashboard_api_key', $key );
		} else {
			update_option( 'wpt_dashboard_api_key', $key );
		}

		$redirect = $this->get_tab_url( 'integrations' );

		if ( WPT_IS_NETWORK ) {
			$redirect = add_query_arg( 'updated', 'true', $redirect );
		}

		wp_safe_redirect( $redirect );
		exit;
	}

	/**
	 * Ensure an API key exists in the database.
	 * Called on activation and plugin update.
	 */
	public static function maybe_generate_api_key() {
		if ( ! empty( self::get_dashboard_api_key() ) ) {
			return;
		}

		$key = wp_generate_password( 40, false );

		if ( WPT_IS_NETWORK ) {
			update_site_option( 'wpt_dashboard_api_key', $key );
		} else {
			update_option( 'wpt_dashboard_api_key', $key );
		}
	}

	/**
	 * Convert a raw list of user IDs to a clean array of ints, dropping any
	 * IDs that no longer correspond to an existing WordPress user.
	 *
	 * @param  mixed $ids Raw value from form input.
	 * @return array      Validated, re-indexed array of user IDs.
	 */
	private function sanitize_user_id_list( $ids ): array {
		$ids = array_values( array_filter( array_map( 'intval', (array) $ids ) ) );
		if ( empty( $ids ) ) {
			return [];
		}
		return array_map(
			'intval',
			get_users(
				[
					'include' => $ids,
					'fields'  => 'ID',
					'number'  => count( $ids ),
				]
			)
		);
	}

	/**
	 * Sanitize all settings.
	 *
	 * @param  array $input Raw input values.
	 * @return array Sanitized settings.
	 */
	public function sanitize_settings( $input ) {
		$sanitized = [];

		// Sanitize allow_sso
		$sanitized['allow_sso'] = isset( $input['allow_sso'] ) ? intval( $input['allow_sso'] ) : 1;

		// Sanitize restrict_829_credential_login (defaults to 1/on when missing)
		$sanitized['restrict_829_credential_login'] = isset( $input['restrict_829_credential_login'] ) ? intval( $input['restrict_829_credential_login'] ) : 1;

		// Sanitize credential_login_allow_list — drops IDs for deleted users
		$sanitized['credential_login_allow_list'] = isset( $input['credential_login_allow_list'] )
			? $this->sanitize_user_id_list( $input['credential_login_allow_list'] )
			: [];

		// Sanitize two_factor_allow_list — drops IDs for deleted users
		$sanitized['two_factor_allow_list'] = isset( $input['two_factor_allow_list'] )
			? $this->sanitize_user_id_list( $input['two_factor_allow_list'] )
			: [];

		// Sanitize disable_comments
		$sanitized['disable_comments'] = isset( $input['disable_comments'] ) ? intval( $input['disable_comments'] ) : 0;

		// Sanitize require_strong_passwords
		$sanitized['require_strong_passwords'] = isset( $input['require_strong_passwords'] ) ? intval( $input['require_strong_passwords'] ) : 1;

		// Sanitize password_protect
		$sanitized['password_protect'] = isset( $input['password_protect'] ) ? intval( $input['password_protect'] ) : 0;

		// Sanitize restrict_plugin_management
		$sanitized['restrict_plugin_management'] = isset( $input['restrict_plugin_management'] ) ? intval( $input['restrict_plugin_management'] ) : 0;

		// Sanitize plugin_management_allow_list — drops IDs for deleted users
		$sanitized['plugin_management_allow_list'] = isset( $input['plugin_management_allow_list'] )
			? $this->sanitize_user_id_list( $input['plugin_management_allow_list'] )
			: [];

		// Sanitize restrict_theme_management
		$sanitized['restrict_theme_management'] = isset( $input['restrict_theme_management'] ) ? intval( $input['restrict_theme_management'] ) : 0;

		// Sanitize theme_management_allow_list — drops IDs for deleted users
		$sanitized['theme_management_allow_list'] = isset( $input['theme_management_allow_list'] )
			? $this->sanitize_user_id_list( $input['theme_management_allow_list'] )
			: [];

		// Sanitize protect_829_admin_roles
		$sanitized['protect_829_admin_roles'] = isset( $input['protect_829_admin_roles'] ) ? intval( $input['protect_829_admin_roles'] ) : 1;

		// Sanitize restrict_rest_api
		if ( isset( $input['restrict_rest_api'] ) && in_array( $input['restrict_rest_api'], [ 'all', 'users', 'none' ], true ) ) {
			$sanitized['restrict_rest_api'] = $input['restrict_rest_api'];
		} else {
			$sanitized['restrict_rest_api'] = 'users';
		}

		// Sanitize limit_login
		$sanitized['limit_login'] = isset( $input['limit_login'] ) ? intval( $input['limit_login'] ) : 1;

		// Sanitize enable_mcp
		$sanitized['enable_mcp'] = isset( $input['enable_mcp'] ) ? intval( $input['enable_mcp'] ) : 1;

		// Sanitize restrict_gf_recaptcha
		$sanitized['restrict_gf_recaptcha'] = isset( $input['restrict_gf_recaptcha'] ) ? intval( $input['restrict_gf_recaptcha'] ) : 1;

		// Sanitize log_404s
		$sanitized['log_404s'] = isset( $input['log_404s'] ) ? intval( $input['log_404s'] ) : 1;

		// Sanitize digest_404_emails — split on newlines/commas, or an array when add_option()
		// re-sanitizes a site's first save. Drop invalid addresses.
		$emails = isset( $input['digest_404_emails'] ) ? $input['digest_404_emails'] : [];
		$emails = is_string( $emails ) ? preg_split( '/[\s,]+/', $emails, -1, PREG_SPLIT_NO_EMPTY ) : array_filter( (array) $emails, 'is_string' );

		$sanitized['digest_404_emails'] = array_values( array_unique( array_filter( array_map( 'sanitize_email', $emails ), 'is_email' ) ) );

		// Sanitize wpe_cache_clear_users — drops IDs for deleted users
		$sanitized['wpe_cache_clear_users'] = isset( $input['wpe_cache_clear_users'] )
			? $this->sanitize_user_id_list( $input['wpe_cache_clear_users'] )
			: [];

		// Sanitize update_channel — recombine the radio and branch input into a single value.
		// The fields are absent when the constant locks them, since disabled inputs aren't
		// submitted; keep the stored value rather than resetting it to stable.
		if ( isset( $input['update_channel_type'] ) ) {
			$channel_type   = $input['update_channel_type'];
			$channel_branch = isset( $input['update_channel_branch'] ) ? $input['update_channel_branch'] : '';

			if ( 'branch' === $channel_type ) {
				$channel_type = Updates::CHANNEL_BRANCH_PREFIX . $channel_branch;
			}

			$sanitized['update_channel'] = Updates::sanitize_channel( $channel_type );
		} elseif ( isset( $input['update_channel'] ) ) {
			// On a site's first save, add_option() re-sanitizes the already-combined value.
			$sanitized['update_channel'] = Updates::sanitize_channel( $input['update_channel'] );
		} else {
			$current_settings            = self::get_settings();
			$sanitized['update_channel'] = Updates::sanitize_channel( $current_settings['update_channel'] );
		}

		// Sanitize require_login — keep the stored value when the radios are disabled.
		if ( isset( $input['require_login'] ) ) {
			$sanitized['require_login'] = intval( $input['require_login'] );
		} else {
			$current_settings           = self::get_settings();
			$sanitized['require_login'] = intval( $current_settings['require_login'] );
		}

		// Sanitize noindex_banner_enabled
		$sanitized['noindex_banner_enabled'] = isset( $input['noindex_banner_enabled'] ) ? intval( $input['noindex_banner_enabled'] ) : 1;

		// Sanitize noindex_banner_excluded_domains — one per line from the textarea, or an
		// array when add_option() re-sanitizes a site's first save. Trim and drop empties.
		$domains = isset( $input['noindex_banner_excluded_domains'] ) ? $input['noindex_banner_excluded_domains'] : [];
		$domains = is_string( $domains ) ? explode( "\n", $domains ) : array_filter( (array) $domains, 'is_string' );

		$sanitized['noindex_banner_excluded_domains'] = array_values(
			array_filter( array_map( 'sanitize_text_field', array_map( 'trim', $domains ) ) )
		);

		// Sanitize the sender rewrite settings. Fields locked by a constant or filter aren't
		// submitted, so keep the stored value when one is missing.
		$current_settings = self::get_settings();

		$sanitized['rewrite_829_sender'] = isset( $input['rewrite_829_sender'] )
			? intval( $input['rewrite_829_sender'] )
			: intval( $current_settings['rewrite_829_sender'] );

		$domains = isset( $input['sender_rewrite_domains'] ) ? $input['sender_rewrite_domains'] : $current_settings['sender_rewrite_domains'];
		$domains = is_string( $domains ) ? preg_split( '/[\s,]+/', $domains, -1, PREG_SPLIT_NO_EMPTY ) : $domains;

		$sanitized['sender_rewrite_domains'] = SenderRewrite::normalize_domains( $domains );

		$address = isset( $input['sender_rewrite_address'] ) ? $input['sender_rewrite_address'] : $current_settings['sender_rewrite_address'];
		$address = is_string( $address ) ? trim( $address ) : '';

		if ( '' === $address ) {
			$address = SenderRewrite::DEFAULT_ADDRESS;
		} elseif ( ! SenderRewrite::is_valid_replacement( $address, SenderRewrite::without_exempt_domains( $sanitized['sender_rewrite_domains'] ) ) ) {
			add_settings_error(
				'wpt_settings',
				'wpt_sender_rewrite_address',
				sprintf(
					/* translators: 1: rejected email address, 2: default email address */
					__( '%1$s is not a valid replacement address, or is on a domain being rewritten. Using %2$s instead.', 'wordpress-tools' ),
					esc_html( $address ), // settings_errors() prints messages unescaped.
					SenderRewrite::DEFAULT_ADDRESS
				)
			);

			$address = SenderRewrite::DEFAULT_ADDRESS;
		}

		$sanitized['sender_rewrite_address'] = $address;

		// Each tab's form only submits its own fields, so keep the stored values for every other tab.
		$tabs = $this->get_tabs();
		$tab  = isset( $input['_tab'] ) ? sanitize_key( $input['_tab'] ) : '';

		if ( isset( $tabs[ $tab ] ) ) {
			$merged = array_intersect_key( self::get_settings(), $sanitized );

			foreach ( $tabs[ $tab ]['fields'] as $field ) {
				foreach ( $field['keys'] as $key ) {
					$merged[ $key ] = $sanitized[ $key ];
				}
			}

			return $merged;
		}

		return $sanitized;
	}

	/**
	 * Enqueue assets on the settings page.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public function enqueue_settings_assets( $hook ) {
		if ( false === strpos( $hook, 'wpt-829-settings' ) ) {
			return;
		}

		wp_enqueue_script(
			'wpt-settings-user-search',
			WPT_PLUGIN_URL . 'assets/js/settings-user-search.js',
			[],
			file_exists( WPT_PLUGIN_DIR . 'assets/js/settings-user-search.js' ) ? filemtime( WPT_PLUGIN_DIR . 'assets/js/settings-user-search.js' ) : WPT_VERSION,
			true
		);

		wp_enqueue_style(
			'wpt-settings-user-search',
			WPT_PLUGIN_URL . 'assets/css/settings-user-search.css',
			[],
			file_exists( WPT_PLUGIN_DIR . 'assets/css/settings-user-search.css' ) ? filemtime( WPT_PLUGIN_DIR . 'assets/css/settings-user-search.css' ) : WPT_VERSION
		);

		wp_localize_script(
			'wpt-settings-user-search',
			'wptUserSearch',
			[
				'ajaxUrl'     => admin_url( 'admin-ajax.php' ),
				'nonce'       => wp_create_nonce( 'wpt_search_users' ),
				'removeLabel' => __( 'Remove', 'wordpress-tools' ),
			]
		);

		wp_enqueue_script(
			'wpt-settings-noindex',
			WPT_PLUGIN_URL . 'assets/js/settings-noindex.js',
			[],
			file_exists( WPT_PLUGIN_DIR . 'assets/js/settings-noindex.js' ) ? filemtime( WPT_PLUGIN_DIR . 'assets/js/settings-noindex.js' ) : WPT_VERSION,
			true
		);

		wp_localize_script(
			'wpt-settings-noindex',
			'wptNoIndex',
			[
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'wpt_noindex_toggle' ),
			]
		);
	}

	/**
	 * AJAX handler: search users by name or email.
	 */
	public function ajax_search_users() {
		check_ajax_referer( 'wpt_search_users', 'nonce' );

		if ( ! $this->can_access_settings() ) {
			wp_send_json_error( 'Unauthorized' );
			return;
		}

		$search  = isset( $_POST['search'] ) ? sanitize_text_field( wp_unslash( $_POST['search'] ) ) : '';
		$exclude = isset( $_POST['exclude'] ) ? array_filter( array_map( 'intval', (array) wp_unslash( $_POST['exclude'] ) ) ) : [];

		$users = get_users(
			[
				'search'         => '*' . $search . '*',
				'search_columns' => [ 'user_login', 'user_email', 'display_name', 'user_nicename' ],
				'exclude'        => $exclude,
				'number'         => 10,
			]
		);

		$results = array_values(
			array_map(
				function ( $user ) {
					return [
						'id'    => $user->ID,
						'label' => $user->display_name . ' (' . $user->user_email . ')',
						'value' => $user->display_name,
					];
				},
				$users
			)
		);

		wp_send_json_success( $results );
	}

	/**
	 * Validate yes/no setting.
	 *
	 * @param  string $value Current value.
	 * @return string
	 */
	public function validate_yes_no_setting( $value ) {
		if ( in_array( $value, [ 'yes', 'no' ], true ) ) {
			return $value;
		}

		return 'yes';
	}

	/**
	 * Validate REST API restriction setting.
	 *
	 * @param  string $value Current restriction.
	 * @return string
	 */
	public function validate_rest_api_setting( $value ) {
		if ( in_array( $value, [ 'all', 'users', 'none' ], true ) ) {
			return $value;
		}

		// Default to 'users' in case something wrong gets sent
		return 'users';
	}

	/**
	 * Save network settings.
	 */
	public function save_network_settings() {
		if ( ! current_user_can( 'manage_network_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'wordpress-tools' ) );
		}

		// Check if user can access 829 Settings
		if ( ! $this->can_access_settings() ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'wordpress-tools' ) );
		}

		check_admin_referer( 'wpt_829_settings-options' );

		// Get settings from POST data
		$input = isset( $_POST['wpt_settings'] ) ? wp_unslash( $_POST['wpt_settings'] ) : []; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

		// Sanitize all settings
		$sanitized_settings = $this->sanitize_settings( $input );

		// Save settings as a single option
		update_site_option( 'wpt_settings', $sanitized_settings );

		$tab = isset( $input['_tab'] ) ? sanitize_key( $input['_tab'] ) : '';

		if ( ! array_key_exists( $tab, $this->get_tabs() ) ) {
			$tab = array_key_first( $this->get_tabs() );
		}

		wp_safe_redirect( add_query_arg( 'updated', 'true', $this->get_tab_url( $tab ) ) );
		exit;
	}

	/**
	 * Render the settings page for the current tab.
	 */
	public function render_settings_page() {
		if ( ! current_user_can( WPT_IS_NETWORK ? 'manage_network_options' : 'manage_options' ) ) {
			return;
		}

		// Check if user can access 829 Settings
		if ( ! $this->can_access_settings() ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'wordpress-tools' ) );
		}

		$current = $this->get_current_tab();
		$action  = WPT_IS_NETWORK ? network_admin_url( 'edit.php?action=wpt_829_settings' ) : admin_url( 'options.php' );
		?>
		<div class="wrap">
			<h1><?php echo esc_html( __( '829 Settings', 'wordpress-tools' ) . ' — v' . WPT_VERSION ); ?></h1>

			<nav class="nav-tab-wrapper wp-clearfix" aria-label="<?php esc_attr_e( '829 Settings sections', 'wordpress-tools' ); ?>">
				<?php foreach ( $this->get_tabs() as $tab => $config ) : ?>
					<a
						href="<?php echo esc_url( $this->get_tab_url( $tab ) ); ?>"
						class="nav-tab<?php echo $tab === $current ? ' nav-tab-active' : ''; ?>"
						<?php echo $tab === $current ? 'aria-current="page"' : ''; ?>
					><?php echo esc_html( $config['title'] ); ?></a>
				<?php endforeach; ?>
			</nav>

			<?php // Core moves admin notices below this marker, so they sit under the tabs. ?>
			<hr class="wp-header-end">

			<?php
			if ( WPT_IS_NETWORK ) {
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended
				if ( isset( $_GET['updated'] ) ) {
					?>
					<div class="notice notice-success is-dismissible">
						<p><?php esc_html_e( 'Settings saved.', 'wordpress-tools' ); ?></p>
					</div>
					<?php
				}
			} else {
				// Core only prints these on pages under Settings.
				settings_errors();
			}
			?>

			<form method="post" action="<?php echo esc_url( $action ); ?>">
				<?php
				if ( WPT_IS_NETWORK ) {
					wp_nonce_field( 'wpt_829_settings-options' );
				} else {
					settings_fields( 'wpt_829_settings' );
				}
				?>
				<input type="hidden" name="wpt_settings[_tab]" value="<?php echo esc_attr( $current ); ?>" />
				<?php
				do_settings_sections( $this->get_page_slug( $current ) );
				submit_button( esc_html__( 'Save Settings', 'wordpress-tools' ) );
				?>
			</form>

			<?php
			/**
			 * Fires after a settings tab's form, for content that isn't a setting.
			 *
			 * @param string $current Current tab key.
			 */
			do_action( 'wpt_settings_after_form', $current );
			?>
		</div>
		<?php
	}
}
