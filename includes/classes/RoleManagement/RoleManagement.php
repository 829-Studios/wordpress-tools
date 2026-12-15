<?php
/**
 * Role Management
 *
 * @package  WordPressTools
 */

namespace WordPressTools\RoleManagement;

use WordPressTools\Singleton;
use WordPressTools\Settings\Settings;
use function WordPressTools\Utils\is_829_admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Grants additional capabilities to the Editor role:
 * - All Yoast SEO settings and capabilities
 * - Full create/edit/delete access to all custom post types (except
 *   post types locked to an admin capability)
 * - Editing the privacy policy page
 *
 * Optionally stops non-829 admins from changing the role of an 829 admin.
 */
class RoleManagement {

	use Singleton;

	/**
	 * Yoast SEO capabilities to grant editors.
	 *
	 * @var string[]
	 */
	private const YOAST_CAPS = [
		'wpseo_manage_options',
		'wpseo_bulk_edit',
		'wpseo_edit_advanced_metadata',
	];

	/**
	 * CPT capability keys that cover create/edit/delete.
	 *
	 * @var string[]
	 */
	private const CPT_CAP_KEYS = [
		'create_posts',
		'publish_posts',
		'edit_posts',
		'edit_others_posts',
		'edit_published_posts',
		'edit_private_posts',
		'delete_posts',
		'delete_others_posts',
		'delete_published_posts',
		'delete_private_posts',
		'read_private_posts',
	];

	/**
	 * Core admin-only capabilities never granted through a post type - plugins
	 * like ACF use manage_options to keep their internal post types admin-only.
	 *
	 * @var string[]
	 */
	private const ADMIN_ONLY_CAPS = [
		'manage_options',
		'activate_plugins',
		'install_plugins',
		'update_plugins',
		'delete_plugins',
		'edit_plugins',
		'switch_themes',
		'install_themes',
		'update_themes',
		'delete_themes',
		'edit_themes',
		'edit_theme_options',
		'customize',
		'edit_files',
		'update_core',
		'import',
		'export',
		'edit_dashboard',
		'list_users',
		'create_users',
		'add_users',
		'edit_users',
		'promote_users',
		'remove_users',
		'delete_users',
		'unfiltered_upload',
		'manage_network',
		'manage_sites',
		'manage_network_users',
		'manage_network_plugins',
		'manage_network_themes',
		'manage_network_options',
		'upgrade_network',
		'setup_network',
	];

	/**
	 * Only post-style capabilities are copied from post types; anything else
	 * (manage_woocommerce, wpcode_edit_snippets) is a plugin's own admin gate.
	 *
	 * @var string
	 */
	private const POST_CAP_PATTERN = '/^(create|edit|delete|publish|read)_/';

	/**
	 * Setup module.
	 */
	public function setup() {
		add_filter( 'user_has_cap', [ $this, 'grant_editor_caps' ], 10, 4 );

		// map_meta_cap also applies to super admins on multisite.
		add_filter( 'map_meta_cap', [ $this, 'protect_829_admin_roles' ], 10, 4 );
		add_filter( 'map_meta_cap', [ $this, 'allow_privacy_policy_editing' ], 10, 4 );
	}

	/**
	 * Block non-829 admins from changing the role of an 829 admin.
	 *
	 * @param string[] $caps    Required primitive capabilities.
	 * @param string   $cap     Capability being checked.
	 * @param int      $user_id User performing the action.
	 * @param array    $args    Context: [0] => target user ID.
	 * @return string[]
	 */
	public function protect_829_admin_roles( $caps, $cap, $user_id, $args ) {
		// remove_user strips the user's role on a multisite site.
		if ( ! in_array( $cap, [ 'promote_user', 'remove_user' ], true ) || empty( $args[0] ) ) {
			return $caps;
		}

		$settings = Settings::get_settings();

		if ( ! $settings['protect_829_admin_roles'] ) {
			return $caps;
		}

		if ( ! is_829_admin( (int) $args[0] ) || is_829_admin( $user_id ) ) {
			return $caps;
		}

		return [ 'do_not_allow' ];
	}

	/**
	 * Let anyone who can edit published pages edit the privacy policy page.
	 *
	 * Core also requires an admin capability for it. Deleting it and changing
	 * which page is used stay admin-only.
	 *
	 * @param string[] $caps    Required primitive capabilities.
	 * @param string   $cap     Capability being checked.
	 * @param int      $user_id User performing the action.
	 * @param array    $args    Context: [0] => post ID or object.
	 * @return string[]
	 */
	public function allow_privacy_policy_editing( $caps, $cap, $user_id, $args ) {
		// Quick Edit checks edit_page, the editor and REST API check edit_post.
		if ( ! in_array( $cap, [ 'edit_post', 'edit_page' ], true ) || empty( $args[0] ) ) {
			return $caps;
		}

		$policy_id = (int) get_option( 'wp_page_for_privacy_policy' );
		$post      = $policy_id ? get_post( $args[0] ) : null;

		if ( ! $post || $policy_id !== $post->ID ) {
			return $caps;
		}

		return array_values( array_diff( $caps, [ 'manage_options', 'manage_network' ] ) );
	}

	/**
	 * Dynamically grant extra capabilities to Editor users.
	 *
	 * @param bool[]   $allcaps All caps currently assigned to the user.
	 * @param string[] $caps    Required primitive capabilities for the check.
	 * @param array    $args    Context: [0] => cap requested, [1] => user ID, ...
	 * @param \WP_User $user    The user object.
	 * @return bool[]
	 */
	public function grant_editor_caps( $allcaps, $caps, $args, $user ) {
		if ( ! in_array( 'editor', (array) $user->roles, true ) ) {
			return $allcaps;
		}

		foreach ( self::YOAST_CAPS as $cap ) {
			$allcaps[ $cap ] = true;
		}

		foreach ( $this->get_custom_post_type_caps() as $cap ) {
			$allcaps[ $cap ] = true;
		}

		return $allcaps;
	}

	/**
	 * Collect the post-style capabilities of registered non-builtin post types.
	 *
	 * @return string[]
	 */
	private function get_custom_post_type_caps() {
		$caps       = [];
		$post_types = get_post_types( [ '_builtin' => false ], 'objects' );

		foreach ( $post_types as $post_type ) {
			$type_caps = (array) $post_type->cap;

			foreach ( self::CPT_CAP_KEYS as $key ) {
				if ( ! empty( $type_caps[ $key ] ) ) {
					$caps[] = $type_caps[ $key ];
				}
			}
		}

		$caps = array_diff( array_unique( $caps ), self::ADMIN_ONLY_CAPS );

		return array_values( preg_grep( self::POST_CAP_PATTERN, $caps ) );
	}
}
