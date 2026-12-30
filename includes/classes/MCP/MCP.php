<?php
/**
 * MCP integration
 *
 * Registers 829 Tools abilities via the WordPress MCP Adapter.
 *
 * @package  WordPressTools
 */

namespace WordPressTools\MCP;

use WordPressTools\Singleton;
use WordPressTools\Roles;
use WordPressTools\Settings\Settings;
use WP\MCP\Core\McpAdapter;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * MCP class
 */
class MCP {

	use Singleton;

	/**
	 * Setup module
	 */
	public function setup() {
		if ( ! class_exists( McpAdapter::class ) ) {
			return;
		}

		// The Abilities API (wp_register_ability etc.) is added in WordPress 6.9.
		// Bail gracefully on older versions so we don't trigger fatal errors.
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return;
		}

		McpAdapter::instance();

		add_action( 'wp_abilities_api_categories_init', [ $this, 'register_category' ] );
		add_action( 'wp_abilities_api_init', [ $this, 'register_abilities' ] );
	}

	/**
	 * Whether MCP is enabled via settings.
	 *
	 * @return bool
	 */
	private function is_enabled() {
		$settings = Settings::get_settings();
		return ! empty( $settings['enable_mcp'] );
	}

	/**
	 * Register the 829 Tools ability category.
	 */
	public function register_category() {
		if ( ! $this->is_enabled() ) {
			return;
		}

		wp_register_ability_category(
			'829-tools',
			array(
				'label'       => '829 Studios',
				'description' => 'Abilities for managing, writing content, and configuring WordPress sites built by 829 Studios.',
			)
		);
	}

	/**
	 * Register all MCP abilities.
	 */
	public function register_abilities() {
		if ( ! $this->is_enabled() ) {
			return;
		}

		wp_register_ability(
			'829-tools/get-site-info',
			array(
				'category'            => '829-tools',
				'label'               => 'Get Site Info',
				'description'         => 'Returns system information including WordPress version, PHP version, database version, and environment details.',
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'site_info' => array( 'type' => 'object' ),
					),
				),
				'permission_callback' => [ $this, 'check_admin_permission' ],
				'execute_callback'    => [ $this, 'get_site_info' ],
				'meta'                => array(
					'mcp'         => array( 'public' => true ),
					'annotations' => array(
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					),
				),
			)
		);

		wp_register_ability(
			'829-tools/list-plugins',
			array(
				'category'            => '829-tools',
				'label'               => 'List Plugins',
				'description'         => 'Returns installed plugins with their name, version, and activation status. Filter by status to see only active plugins.',
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'status' => array(
							'type'        => 'string',
							'description' => 'Filter by activation status: "active" (site-activated), "active-network" (network-activated), "inactive", or omit for all.',
							'enum'        => array( 'active', 'active-network', 'inactive' ),
						),
					),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'plugins' => array( 'type' => 'array' ),
					),
				),
				'permission_callback' => [ $this, 'check_admin_permission' ],
				'execute_callback'    => [ $this, 'list_plugins' ],
				'meta'                => array(
					'mcp'         => array( 'public' => true ),
					'annotations' => array(
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					),
				),
			)
		);

		wp_register_ability(
			'829-tools/list-themes',
			array(
				'category'            => '829-tools',
				'label'               => 'List Themes',
				'description'         => 'Returns all installed themes with their name, version, and activation status.',
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'themes' => array( 'type' => 'array' ),
					),
				),
				'permission_callback' => [ $this, 'check_admin_permission' ],
				'execute_callback'    => [ $this, 'list_themes' ],
				'meta'                => array(
					'mcp'         => array( 'public' => true ),
					'annotations' => array(
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					),
				),
			)
		);

		wp_register_ability(
			'829-tools/list-users',
			array(
				'category'            => '829-tools',
				'label'               => 'List Users',
				'description'         => 'Returns all users with their display name, email, and role.',
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'users' => array( 'type' => 'array' ),
					),
				),
				'permission_callback' => [ $this, 'check_admin_permission' ],
				'execute_callback'    => [ $this, 'list_users' ],
				'meta'                => array(
					'mcp'         => array( 'public' => true ),
					'annotations' => array(
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					),
				),
			)
		);

		wp_register_ability(
			'829-tools/list-menus',
			array(
				'category'            => '829-tools',
				'label'               => 'List Menus',
				'description'         => 'Returns all registered WordPress menus with their assigned theme locations.',
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array( 'menus' => array( 'type' => 'array' ) ),
				),
				'permission_callback' => [ $this, 'check_admin_permission' ],
				'execute_callback'    => [ $this, 'list_menus' ],
				'meta'                => array(
					'mcp'         => array( 'public' => true ),
					'annotations' => array(
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					),
				),
			)
		);

		wp_register_ability(
			'829-tools/get-menu',
			array(
				'category'            => '829-tools',
				'label'               => 'Get Menu',
				'description'         => 'Returns a single menu with all its items, including hierarchy (parent_id), URLs, types, and link targets.',
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'id' => array(
							'type'        => 'integer',
							'description' => 'The menu term ID.',
						),
					),
					'required'   => array( 'id' ),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array( 'menu' => array( 'type' => 'object' ) ),
				),
				'permission_callback' => [ $this, 'check_admin_permission' ],
				'execute_callback'    => [ $this, 'get_menu' ],
				'meta'                => array(
					'mcp'         => array( 'public' => true ),
					'annotations' => array(
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					),
				),
			)
		);

		wp_register_ability(
			'829-tools/create-menu',
			array(
				'category'            => '829-tools',
				'label'               => 'Create Menu',
				'description'         => 'Creates a new WordPress navigation menu. Optionally assigns it to a theme location and populates it with items.',
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'name'     => array(
							'type'        => 'string',
							'description' => 'The menu name.',
						),
						'location' => array(
							'type'        => 'string',
							'description' => 'Theme location slug to assign this menu to (e.g. "primary", "footer").',
						),
						'items'    => array(
							'type'        => 'array',
							'description' => 'Menu items to add.',
							'items'       => array( 'type' => 'object' ),
						),
					),
					'required'   => array( 'name' ),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array( 'menu_id' => array( 'type' => 'integer' ) ),
				),
				'permission_callback' => [ $this, 'check_admin_permission' ],
				'execute_callback'    => [ $this, 'create_menu' ],
				'meta'                => array(
					'mcp'         => array( 'public' => true ),
					'annotations' => array(
						'destructive' => false,
						'idempotent'  => false,
					),
				),
			)
		);

		wp_register_ability(
			'829-tools/update-menu',
			array(
				'category'            => '829-tools',
				'label'               => 'Update Menu',
				'description'         => 'Updates a menu\'s name or location assignment. If items are provided they replace all existing items — call get-menu first, and send back each item to keep with its id.',
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'id'       => array(
							'type'        => 'integer',
							'description' => 'The menu term ID.',
						),
						'name'     => array(
							'type'        => 'string',
							'description' => 'New menu name.',
						),
						'location' => array(
							'type'        => 'string',
							'description' => 'Theme location slug to assign this menu to.',
						),
						'items'    => array(
							'type'        => 'array',
							'description' => 'Full replacement item list. Each item: id (from get-menu, to keep that item and any field not sent), title, url, type (custom/post_type/taxonomy), object, object_id, parent_id, position, target, classes.',
							'items'       => array( 'type' => 'object' ),
						),
					),
					'required'   => array( 'id' ),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array( 'updated' => array( 'type' => 'boolean' ) ),
				),
				'permission_callback' => [ $this, 'check_admin_permission' ],
				'execute_callback'    => [ $this, 'update_menu' ],
				'meta'                => array(
					'mcp'         => array( 'public' => true ),
					'annotations' => array(
						'destructive' => true,
						'idempotent'  => true,
					),
				),
			)
		);

		wp_register_ability(
			'829-tools/delete-menu',
			array(
				'category'            => '829-tools',
				'label'               => 'Delete Menu',
				'description'         => 'Permanently deletes a WordPress navigation menu and all its items.',
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'id' => array(
							'type'        => 'integer',
							'description' => 'The menu term ID.',
						),
					),
					'required'   => array( 'id' ),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array( 'deleted' => array( 'type' => 'boolean' ) ),
				),
				'permission_callback' => [ $this, 'check_admin_permission' ],
				'execute_callback'    => [ $this, 'delete_menu' ],
				'meta'                => array(
					'mcp'         => array( 'public' => true ),
					'annotations' => array(
						'destructive' => true,
						'idempotent'  => false,
					),
				),
			)
		);

		wp_register_ability(
			'829-tools/search-options',
			array(
				'category'            => '829-tools',
				'label'               => 'Search Options',
				'description'         => 'Searches the wp_options table by option name. Transients are excluded by default. Security keys and salts are always blocked.',
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'search'             => array(
							'type'        => 'string',
							'description' => 'Option name pattern to search for. Supports % as wildcard (e.g. "wpt_%").',
						),
						'autoload'           => array(
							'type'        => 'string',
							'description' => 'Filter by autoload: "yes", "no", or omit for all.',
						),
						'include_transients' => array(
							'type'        => 'boolean',
							'description' => 'Include transient options (those prefixed with _transient_ or _site_transient_). Default false.',
							'default'     => false,
						),
						'per_page'           => array(
							'type'        => 'integer',
							'description' => 'Results per page. Default 50, max 200.',
							'default'     => 50,
						),
						'page'               => array(
							'type'        => 'integer',
							'description' => 'Page number. Default 1.',
							'default'     => 1,
						),
					),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'options' => array( 'type' => 'array' ),
						'total'   => array( 'type' => 'integer' ),
						'pages'   => array( 'type' => 'integer' ),
					),
				),
				'permission_callback' => [ $this, 'check_admin_permission' ],
				'execute_callback'    => [ $this, 'search_options' ],
				'meta'                => array(
					'mcp'         => array( 'public' => true ),
					'annotations' => array(
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					),
				),
			)
		);

		wp_register_ability(
			'829-tools/get-option',
			array(
				'category'            => '829-tools',
				'label'               => 'Get Option',
				'description'         => 'Returns a single WordPress option by exact name. Serialized values are automatically decoded.',
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'name' => array(
							'type'        => 'string',
							'description' => 'The option name.',
						),
					),
					'required'   => array( 'name' ),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'option' => array( 'type' => 'object' ),
					),
				),
				'permission_callback' => [ $this, 'check_admin_permission' ],
				'execute_callback'    => [ $this, 'get_option' ],
				'meta'                => array(
					'mcp'         => array( 'public' => true ),
					'annotations' => array(
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					),
				),
			)
		);

		wp_register_ability(
			'829-tools/create-option',
			array(
				'category'            => '829-tools',
				'label'               => 'Create Option',
				'description'         => 'Adds a new WordPress option. Fails if the option already exists — use update-option to overwrite.',
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'name'     => array(
							'type'        => 'string',
							'description' => 'The option name.',
						),
						'value'    => array( 'description' => 'The option value. Objects and arrays will be serialized automatically.' ),
						'autoload' => array(
							'type'        => 'string',
							'description' => 'Whether to autoload on every page load: "yes" or "no". Default "yes".',
							'default'     => 'yes',
						),
					),
					'required'   => array( 'name', 'value' ),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'created' => array( 'type' => 'boolean' ),
					),
				),
				'permission_callback' => [ $this, 'check_admin_permission' ],
				'execute_callback'    => [ $this, 'create_option' ],
				'meta'                => array(
					'mcp'         => array( 'public' => true ),
					'annotations' => array(
						'destructive' => false,
						'idempotent'  => false,
					),
				),
			)
		);

		wp_register_ability(
			'829-tools/update-option',
			array(
				'category'            => '829-tools',
				'label'               => 'Update Option',
				'description'         => 'Creates or updates a WordPress option. If the option does not exist it will be created.',
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'name'     => array(
							'type'        => 'string',
							'description' => 'The option name.',
						),
						'value'    => array( 'description' => 'The new option value. Objects and arrays will be serialized automatically.' ),
						'autoload' => array(
							'type'        => 'string',
							'description' => 'Whether to autoload: "yes" or "no". Omit to keep the existing autoload value.',
						),
					),
					'required'   => array( 'name', 'value' ),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'updated' => array( 'type' => 'boolean' ),
					),
				),
				'permission_callback' => [ $this, 'check_admin_permission' ],
				'execute_callback'    => [ $this, 'update_option' ],
				'meta'                => array(
					'mcp'         => array( 'public' => true ),
					'annotations' => array(
						'destructive' => true,
						'idempotent'  => true,
					),
				),
			)
		);

		wp_register_ability(
			'829-tools/delete-option',
			array(
				'category'            => '829-tools',
				'label'               => 'Delete Option',
				'description'         => 'Permanently deletes a WordPress option. This cannot be undone.',
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'name' => array(
							'type'        => 'string',
							'description' => 'The option name to delete.',
						),
					),
					'required'   => array( 'name' ),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'deleted' => array( 'type' => 'boolean' ),
					),
				),
				'permission_callback' => [ $this, 'check_admin_permission' ],
				'execute_callback'    => [ $this, 'delete_option' ],
				'meta'                => array(
					'mcp'         => array( 'public' => true ),
					'annotations' => array(
						'destructive' => true,
						'idempotent'  => false,
					),
				),
			)
		);

		wp_register_ability(
			'829-tools/search-media',
			array(
				'category'            => '829-tools',
				'label'               => 'Search Media',
				'description'         => 'Searches the media library by keyword (title, caption, alt text, description, filename), MIME type, and date range. Returns URLs for all registered image sizes.',
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'search'    => array(
							'type'        => 'string',
							'description' => 'Keyword to search across title, caption, alt text, description, and filename.',
						),
						'mime_type' => array(
							'type'        => 'string',
							'description' => 'Filter by MIME type or prefix: "image", "image/jpeg", "image/png", "image/gif", "image/webp", "image/svg+xml", "video", "application/pdf", etc.',
						),
						'after'     => array(
							'type'        => 'string',
							'description' => 'Return items uploaded after this date (YYYY-MM-DD).',
						),
						'before'    => array(
							'type'        => 'string',
							'description' => 'Return items uploaded before this date (YYYY-MM-DD).',
						),
						'per_page'  => array(
							'type'        => 'integer',
							'description' => 'Results per page. Default 20, max 100.',
							'default'     => 20,
						),
						'page'      => array(
							'type'        => 'integer',
							'description' => 'Page number. Default 1.',
							'default'     => 1,
						),
					),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'media' => array( 'type' => 'array' ),
						'total' => array( 'type' => 'integer' ),
						'pages' => array( 'type' => 'integer' ),
					),
				),
				'permission_callback' => [ $this, 'check_admin_permission' ],
				'execute_callback'    => [ $this, 'search_media' ],
				'meta'                => array(
					'mcp'         => array( 'public' => true ),
					'annotations' => array(
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					),
				),
			)
		);

		wp_register_ability(
			'829-tools/get-media',
			array(
				'category'            => '829-tools',
				'label'               => 'Get Media',
				'description'         => 'Returns full detail for a single media attachment: alt text, caption, description, dimensions, file size, MIME type, and URLs for every registered image size.',
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'id' => array(
							'type'        => 'integer',
							'description' => 'The attachment post ID.',
						),
					),
					'required'   => array( 'id' ),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'media' => array( 'type' => 'object' ),
					),
				),
				'permission_callback' => [ $this, 'check_admin_permission' ],
				'execute_callback'    => [ $this, 'get_media' ],
				'meta'                => array(
					'mcp'         => array( 'public' => true ),
					'annotations' => array(
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					),
				),
			)
		);

		wp_register_ability(
			'829-tools/upload-media',
			array(
				'category'            => '829-tools',
				'label'               => 'Upload Media',
				'description'         => 'Uploads a new file to the media library, either downloaded from a public URL or passed as base64-encoded data. Only file types the site allows are accepted. Images require alt text. Optionally sets title, caption, description, and the post it is attached to.',
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'url'         => array(
							'type'        => 'string',
							'description' => 'Public URL to download the file from. Preferred: the site fetches the file directly, so no bytes pass through the tool call. Provide either url or data, not both.',
						),
						'data'        => array(
							'type'        => 'string',
							'description' => 'Base64-encoded file contents (a "data:<mime>;base64," prefix is allowed). Requires filename. Only for small files with no public URL: long base64 strings are easily truncated when written out in a tool call.',
						),
						'filename'    => array(
							'type'        => 'string',
							'description' => 'File name including extension (e.g. "hero.jpg"). Required with data; defaults to the URL\'s file name.',
						),
						'title'       => array(
							'type'        => 'string',
							'description' => 'Attachment title. Defaults to the file name.',
						),
						'alt'         => array(
							'type'        => 'string',
							'description' => 'Alt text describing the image. Required for image uploads.',
						),
						'caption'     => array(
							'type'        => 'string',
							'description' => 'Attachment caption.',
						),
						'description' => array(
							'type'        => 'string',
							'description' => 'Attachment description.',
						),
						'post_id'     => array(
							'type'        => 'integer',
							'description' => 'ID of the post to attach the upload to. Omit to leave it unattached.',
						),
					),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'media' => array( 'type' => 'object' ),
					),
				),
				'permission_callback' => [ $this, 'check_media_upload_permission' ],
				'execute_callback'    => [ $this, 'upload_media' ],
				'meta'                => array(
					'mcp'         => array( 'public' => true ),
					'annotations' => array(
						'readonly'    => false,
						'destructive' => false,
						'idempotent'  => false,
					),
				),
			)
		);

		wp_register_ability(
			'829-tools/list-allowed-blocks',
			array(
				'category'            => '829-tools',
				'label'               => 'List Allowed Blocks',
				'description'         => 'Returns all block types permitted in the block editor on this site, with their slug, title, category, description, icon, and keywords. Reflects any theme or plugin restrictions. Use get-block-info for full attributes/supports detail on a specific block.',
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'blocks' => array( 'type' => 'array' ),
						'total'  => array( 'type' => 'integer' ),
					),
				),
				'permission_callback' => [ $this, 'check_admin_permission' ],
				'execute_callback'    => [ $this, 'list_allowed_blocks' ],
				'meta'                => array(
					'mcp'         => array( 'public' => true ),
					'annotations' => array(
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					),
				),
			)
		);

		wp_register_ability(
			'829-tools/get-block-info',
			array(
				'category'            => '829-tools',
				'label'               => 'Get Block Info',
				'description'         => 'Returns full registration detail for a single block type (description, icon, keywords, supports, attributes, styles, example, etc). Use list-allowed-blocks first to find the slug.',
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'slug' => array(
							'type'        => 'string',
							'description' => 'Block name/slug, e.g. "core/paragraph".',
						),
					),
					'required'   => array( 'slug' ),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'block' => array( 'type' => 'object' ),
					),
				),
				'permission_callback' => [ $this, 'check_admin_permission' ],
				'execute_callback'    => [ $this, 'get_block_info' ],
				'meta'                => array(
					'mcp'         => array( 'public' => true ),
					'annotations' => array(
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					),
				),
			)
		);

		// ── ACF ─────────────────────────────────────────────────────────────

		wp_register_ability(
			'829-tools/list-acf-blocks',
			array(
				'category'            => '829-tools',
				'label'               => 'List ACF Blocks',
				'description'         => 'Returns all registered ACF block types with their field definitions. Use this to understand what blocks are available and what data they accept before inserting block markup into post content.',
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array( 'blocks' => array( 'type' => 'array' ) ),
				),
				'permission_callback' => [ $this, 'check_admin_permission' ],
				'execute_callback'    => [ $this, 'list_acf_blocks' ],
				'meta'                => array(
					'mcp'         => array( 'public' => true ),
					'annotations' => array(
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					),
				),
			)
		);

		wp_register_ability(
			'829-tools/get-acf-fields',
			array(
				'category'            => '829-tools',
				'label'               => 'Get ACF Fields',
				'description'         => 'Returns all ACF field values for a post, page, or custom post type. Also accepts "options" to read from the ACF options page.',
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'post_id' => array(
							'type'        => array( 'integer', 'string' ),
							'description' => 'Post ID, or "options" for the ACF options page.',
						),
					),
					'required'   => array( 'post_id' ),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array( 'fields' => array( 'type' => 'object' ) ),
				),
				'permission_callback' => [ $this, 'check_admin_permission' ],
				'execute_callback'    => [ $this, 'get_acf_fields' ],
				'meta'                => array(
					'mcp'         => array( 'public' => true ),
					'annotations' => array(
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					),
				),
			)
		);

		wp_register_ability(
			'829-tools/update-acf-fields',
			array(
				'category'            => '829-tools',
				'label'               => 'Update ACF Fields',
				'description'         => 'Updates one or more ACF fields on a post. Also accepts "options" to write to the ACF options page. Only the provided fields are changed.',
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'post_id' => array(
							'type'        => array( 'integer', 'string' ),
							'description' => 'Post ID, or "options" for the ACF options page.',
						),
						'fields'  => array(
							'type'        => 'object',
							'description' => 'Key/value map of field names to their new values.',
						),
					),
					'required'   => array( 'post_id', 'fields' ),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array( 'updated' => array( 'type' => 'boolean' ) ),
				),
				'permission_callback' => [ $this, 'check_admin_permission' ],
				'execute_callback'    => [ $this, 'update_acf_fields' ],
				'meta'                => array(
					'mcp'         => array( 'public' => true ),
					'annotations' => array(
						'destructive' => true,
						'idempotent'  => true,
					),
				),
			)
		);

		// ── Redirection plugin ───────────────────────────────────────────────

		wp_register_ability(
			'829-tools/search-redirects',
			array(
				'category'            => '829-tools',
				'label'               => 'Search Redirects',
				'description'         => 'Searches redirects managed by the Redirection plugin. Requires the Redirection plugin to be installed and active.',
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'search'   => array(
							'type'        => 'string',
							'description' => 'Filter by source URL, target URL, or title.',
						),
						'status'   => array(
							'type'        => 'string',
							'description' => 'Filter by status: "enabled" or "disabled". Omit for all.',
						),
						'per_page' => array(
							'type'        => 'integer',
							'description' => 'Results per page. Default 50, max 200.',
							'default'     => 50,
						),
						'page'     => array(
							'type'        => 'integer',
							'description' => 'Page number. Default 1.',
							'default'     => 1,
						),
					),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'redirects' => array( 'type' => 'array' ),
						'total'     => array( 'type' => 'integer' ),
						'pages'     => array( 'type' => 'integer' ),
					),
				),
				'permission_callback' => [ $this, 'check_admin_permission' ],
				'execute_callback'    => [ $this, 'search_redirects' ],
				'meta'                => array(
					'mcp'         => array( 'public' => true ),
					'annotations' => array(
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					),
				),
			)
		);

		wp_register_ability(
			'829-tools/get-redirect',
			array(
				'category'            => '829-tools',
				'label'               => 'Get Redirect',
				'description'         => 'Returns a single redirect by ID.',
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'id' => array(
							'type'        => 'integer',
							'description' => 'Redirect ID.',
						),
					),
					'required'   => array( 'id' ),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array( 'redirect' => array( 'type' => 'object' ) ),
				),
				'permission_callback' => [ $this, 'check_admin_permission' ],
				'execute_callback'    => [ $this, 'get_redirect' ],
				'meta'                => array(
					'mcp'         => array( 'public' => true ),
					'annotations' => array(
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					),
				),
			)
		);

		wp_register_ability(
			'829-tools/create-redirect',
			array(
				'category'            => '829-tools',
				'label'               => 'Create Redirect',
				'description'         => 'Creates a new redirect in the Redirection plugin.',
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'source_url' => array(
							'type'        => 'string',
							'description' => 'Source URL path (e.g. "/old-page").',
						),
						'target_url' => array(
							'type'        => 'string',
							'description' => 'Target URL or path the redirect points to. Required for 3xx codes, ignored for 4xx/5xx.',
						),
						'code'       => array(
							'type'        => 'integer',
							'description' => 'HTTP status code. 301, 302, 303, 304, 307, 308 redirect to target_url; 400, 401, 403, 404, 410, 418, 451, 500-504 return that error instead. Default 301.',
							'default'     => 301,
						),
						'regex'      => array(
							'type'        => 'boolean',
							'description' => 'Whether source_url is a regular expression. Default false.',
							'default'     => false,
						),
						'title'      => array(
							'type'        => 'string',
							'description' => 'Optional label for this redirect.',
						),
						'group_id'   => array(
							'type'        => 'integer',
							'description' => 'Redirection group ID. Default 1.',
							'default'     => 1,
						),
						'group'      => array(
							'type'        => 'string',
							'description' => 'Group name (case-insensitive), instead of group_id. Takes precedence over group_id. Must already exist; see list-redirect-groups / create-redirect-group.',
						),
					),
					'required'   => array( 'source_url' ),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'id'       => array( 'type' => 'integer' ),
						'redirect' => array( 'type' => 'object' ),
					),
				),
				'permission_callback' => [ $this, 'check_admin_permission' ],
				'execute_callback'    => [ $this, 'create_redirect' ],
				'meta'                => array(
					'mcp'         => array( 'public' => true ),
					'annotations' => array(
						'destructive' => false,
						'idempotent'  => false,
					),
				),
			)
		);

		wp_register_ability(
			'829-tools/update-redirect',
			array(
				'category'            => '829-tools',
				'label'               => 'Update Redirect',
				'description'         => 'Updates an existing redirect. Only provided fields are changed.',
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'id'         => array(
							'type'        => 'integer',
							'description' => 'Redirect ID.',
						),
						'source_url' => array(
							'type'        => 'string',
							'description' => 'New source URL.',
						),
						'target_url' => array(
							'type'        => 'string',
							'description' => 'New target URL.',
						),
						'code'       => array(
							'type'        => 'integer',
							'description' => 'New HTTP status code (same values as create-redirect).',
						),
						'regex'      => array(
							'type'        => 'boolean',
							'description' => 'Whether source_url is a regex.',
						),
						'title'      => array(
							'type'        => 'string',
							'description' => 'New title/label.',
						),
						'status'     => array(
							'type'        => 'string',
							'description' => '"enabled" or "disabled".',
						),
					),
					'required'   => array( 'id' ),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array( 'updated' => array( 'type' => 'boolean' ) ),
				),
				'permission_callback' => [ $this, 'check_admin_permission' ],
				'execute_callback'    => [ $this, 'update_redirect' ],
				'meta'                => array(
					'mcp'         => array( 'public' => true ),
					'annotations' => array(
						'destructive' => true,
						'idempotent'  => true,
					),
				),
			)
		);

		wp_register_ability(
			'829-tools/delete-redirect',
			array(
				'category'            => '829-tools',
				'label'               => 'Delete Redirect',
				'description'         => 'Permanently deletes a redirect from the Redirection plugin.',
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'id' => array(
							'type'        => 'integer',
							'description' => 'Redirect ID.',
						),
					),
					'required'   => array( 'id' ),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array( 'deleted' => array( 'type' => 'boolean' ) ),
				),
				'permission_callback' => [ $this, 'check_admin_permission' ],
				'execute_callback'    => [ $this, 'delete_redirect' ],
				'meta'                => array(
					'mcp'         => array( 'public' => true ),
					'annotations' => array(
						'destructive' => true,
						'idempotent'  => false,
					),
				),
			)
		);

		wp_register_ability(
			'829-tools/list-redirect-groups',
			array(
				'category'            => '829-tools',
				'label'               => 'List Redirect Groups',
				'description'         => 'Lists the Redirection plugin\'s groups with their IDs and redirect counts.',
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array( 'groups' => array( 'type' => 'array' ) ),
				),
				'permission_callback' => [ $this, 'check_admin_permission' ],
				'execute_callback'    => [ $this, 'list_redirect_groups' ],
				'meta'                => array(
					'mcp'         => array( 'public' => true ),
					'annotations' => array(
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					),
				),
			)
		);

		wp_register_ability(
			'829-tools/create-redirect-group',
			array(
				'category'            => '829-tools',
				'label'               => 'Create Redirect Group',
				'description'         => 'Creates a Redirection group. If a group with this name already exists, returns it instead (created: false).',
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'name' => array(
							'type'        => 'string',
							'description' => 'Group name (max 50 characters).',
						),
					),
					'required'   => array( 'name' ),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'created' => array( 'type' => 'boolean' ),
						'group'   => array( 'type' => 'object' ),
					),
				),
				'permission_callback' => [ $this, 'check_admin_permission' ],
				'execute_callback'    => [ $this, 'create_redirect_group' ],
				'meta'                => array(
					'mcp'         => array( 'public' => true ),
					'annotations' => array(
						'destructive' => false,
						'idempotent'  => true,
					),
				),
			)
		);

		wp_register_ability(
			'829-tools/list-posts',
			array(
				'category'            => '829-tools',
				'label'               => 'List Posts',
				'description'         => 'Returns posts of any public post type, or one with an admin screen. Supports filtering by status, search, taxonomy terms, and pagination.',
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'post_type' => array(
							'type'        => 'string',
							'description' => 'Post type slug (e.g. "post", "page", "event"). Defaults to "post".',
						),
						'status'    => array(
							'type'        => 'string',
							'description' => 'Post status filter. Accepts "publish", "draft", "pending", "private", "trash", or "any". Defaults to "any".',
						),
						'search'    => array(
							'type'        => 'string',
							'description' => 'Keyword search across title and content.',
						),
						'per_page'  => array(
							'type'        => 'integer',
							'description' => 'Number of results per page (1–100). Defaults to 20.',
						),
						'page'      => array(
							'type'        => 'integer',
							'description' => 'Page number (1-based). Defaults to 1.',
						),
						'orderby'   => array(
							'type'        => 'string',
							'description' => 'Sort field. Accepts "date", "modified", "title", "ID", "menu_order". Defaults to "date".',
							'enum'        => array( 'date', 'modified', 'title', 'ID', 'menu_order' ),
						),
						'order'     => array(
							'type'        => 'string',
							'description' => 'Sort direction: "ASC" or "DESC". Defaults to "DESC".',
							'enum'        => array( 'ASC', 'DESC' ),
						),
						'author'    => array(
							'type'        => 'integer',
							'description' => 'Filter by author user ID.',
						),
						'terms'     => array(
							'type'        => 'object',
							'description' => 'Filter by taxonomy terms. Keys are taxonomy slugs, values are arrays of term slugs or IDs. E.g. {"category": ["news"], "post_tag": [1, 2]}.',
						),
					),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'posts' => array( 'type' => 'array' ),
						'total' => array( 'type' => 'integer' ),
						'pages' => array( 'type' => 'integer' ),
					),
				),
				'permission_callback' => [ $this, 'check_posts_read_permission' ],
				'execute_callback'    => [ $this, 'list_posts' ],
				'meta'                => array(
					'mcp'         => array( 'public' => true ),
					'annotations' => array(
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					),
				),
			)
		);

		wp_register_ability(
			'829-tools/get-post',
			array(
				'category'            => '829-tools',
				'label'               => 'Get Post',
				'description'         => 'Returns full detail for a single post of any public post type, or one with an admin screen, including all meta fields and taxonomy terms.',
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'id' => array(
							'type'        => 'integer',
							'description' => 'Post ID.',
						),
					),
					'required'   => array( 'id' ),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'post' => array( 'type' => 'object' ),
					),
				),
				'permission_callback' => [ $this, 'check_posts_read_permission' ],
				'execute_callback'    => [ $this, 'get_post_item' ],
				'meta'                => array(
					'mcp'         => array( 'public' => true ),
					'annotations' => array(
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					),
				),
			)
		);

		wp_register_ability(
			'829-tools/create-post',
			array(
				'category'            => '829-tools',
				'label'               => 'Create Post',
				'description'         => 'Creates a new post of any public post type, or one with an admin screen. Supports setting title, content, excerpt, status, slug, date, author, parent, menu_order, meta fields, and taxonomy terms. Scripts, iframes, forms, inline SVG and event handlers are refused unless the user may post unfiltered HTML. For a video, use an embed block with its URL.',
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'post_type'  => array(
							'type'        => 'string',
							'description' => 'Post type slug (e.g. "post", "page"). Defaults to "post".',
						),
						'title'      => array(
							'type'        => 'string',
							'description' => 'Post title.',
						),
						'content'    => array(
							'type'        => 'string',
							'description' => 'Post content (HTML or block markup).',
						),
						'excerpt'    => array(
							'type'        => 'string',
							'description' => 'Post excerpt.',
						),
						'status'     => array(
							'type'        => 'string',
							'description' => 'Post status. Accepts "publish", "draft", "pending", "private". Defaults to "draft".',
							'enum'        => array( 'publish', 'draft', 'pending', 'private' ),
						),
						'slug'       => array(
							'type'        => 'string',
							'description' => 'Post slug (URL-friendly name).',
						),
						'date'       => array(
							'type'        => 'string',
							'description' => 'Publish date in YYYY-MM-DD HH:MM:SS format.',
						),
						'author'     => array(
							'type'        => 'integer',
							'description' => 'Author user ID. Defaults to the current user.',
						),
						'parent'     => array(
							'type'        => 'integer',
							'description' => 'Parent post ID (used for pages and hierarchical post types).',
						),
						'menu_order' => array(
							'type'        => 'integer',
							'description' => 'Menu order for ordering posts.',
						),
						'meta'       => array(
							'type'        => 'object',
							'description' => 'Key-value pairs of post meta fields to set.',
						),
						'terms'      => array(
							'type'        => 'object',
							'description' => 'Taxonomy terms to assign. Keys are taxonomy slugs, values are arrays of term slugs or IDs. E.g. {"category": ["news"], "post_tag": ["featured"]}.',
						),
					),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'post_id' => array( 'type' => 'integer' ),
					),
				),
				'permission_callback' => [ $this, 'check_posts_create_permission' ],
				'execute_callback'    => [ $this, 'create_post_item' ],
				'meta'                => array(
					'mcp'         => array( 'public' => true ),
					'annotations' => array(
						'readonly'    => false,
						'destructive' => false,
						'idempotent'  => false,
					),
				),
			)
		);

		wp_register_ability(
			'829-tools/update-post',
			array(
				'category'            => '829-tools',
				'label'               => 'Update Post',
				'description'         => 'Updates an existing post. Only provided fields are changed. Supports updating title, content, excerpt, status, slug, date, author, parent, menu_order, meta fields, and taxonomy terms. Scripts, iframes, forms, inline SVG and event handlers are refused unless the user may post unfiltered HTML. For a video, use an embed block with its URL.',
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'id'         => array(
							'type'        => 'integer',
							'description' => 'Post ID to update.',
						),
						'title'      => array(
							'type'        => 'string',
							'description' => 'New post title.',
						),
						'content'    => array(
							'type'        => 'string',
							'description' => 'New post content (HTML or block markup).',
						),
						'excerpt'    => array(
							'type'        => 'string',
							'description' => 'New post excerpt.',
						),
						'status'     => array(
							'type'        => 'string',
							'description' => 'New post status.',
							'enum'        => array( 'publish', 'draft', 'pending', 'private', 'trash' ),
						),
						'slug'       => array(
							'type'        => 'string',
							'description' => 'New post slug.',
						),
						'date'       => array(
							'type'        => 'string',
							'description' => 'New publish date in YYYY-MM-DD HH:MM:SS format.',
						),
						'author'     => array(
							'type'        => 'integer',
							'description' => 'New author user ID.',
						),
						'parent'     => array(
							'type'        => 'integer',
							'description' => 'New parent post ID.',
						),
						'menu_order' => array(
							'type'        => 'integer',
							'description' => 'New menu order.',
						),
						'meta'       => array(
							'type'        => 'object',
							'description' => 'Meta fields to update. Only provided keys are changed.',
						),
						'terms'      => array(
							'type'        => 'object',
							'description' => 'Taxonomy terms to set. Keys are taxonomy slugs, values are arrays of term slugs or IDs. Replaces all existing terms for each provided taxonomy.',
						),
					),
					'required'   => array( 'id' ),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'updated' => array( 'type' => 'boolean' ),
					),
				),
				'permission_callback' => [ $this, 'check_posts_edit_permission' ],
				'execute_callback'    => [ $this, 'update_post_item' ],
				'meta'                => array(
					'mcp'         => array( 'public' => true ),
					'annotations' => array(
						'readonly'    => false,
						'destructive' => true,
						'idempotent'  => true,
					),
				),
			)
		);

		wp_register_ability(
			'829-tools/insert-block',
			array(
				'category'            => '829-tools',
				'label'               => 'Insert Block',
				'description'         => 'Inserts block markup into a post at a top-level position without resending the rest of its content. The existing blocks are kept as written, not rebuilt. Read the post with 829-tools/get-post to find the position. To replace the whole content, use 829-tools/update-post.',
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'post_id'      => array(
							'type'        => 'integer',
							'description' => 'Post ID to edit.',
						),
						'block_markup' => array(
							'type'        => 'string',
							'description' => 'Serialized block markup: one or more complete blocks.',
						),
						'position'     => array(
							'type'        => 'integer',
							'minimum'     => 0,
							'description' => 'Zero-based index among the top-level blocks to insert before. Omit, or pass a number past the last block, to append.',
						),
					),
					'required'   => array( 'post_id', 'block_markup' ),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'post_id'          => array( 'type' => 'integer' ),
						'title'            => array( 'type' => 'string' ),
						'inserted_at'      => array( 'type' => 'integer' ),
						'top_level_blocks' => array(
							'type'  => 'array',
							'items' => array( 'type' => 'string' ),
						),
						'matches_sent'     => array( 'type' => 'boolean' ),
					),
				),
				'permission_callback' => [ $this, 'check_posts_edit_permission' ],
				'execute_callback'    => [ $this, 'insert_block' ],
				'meta'                => array(
					'mcp'         => array( 'public' => true ),
					'annotations' => array(
						'readonly'    => false,
						'destructive' => false,
						'idempotent'  => false,
					),
				),
			)
		);

		wp_register_ability(
			'829-tools/delete-post',
			array(
				'category'            => '829-tools',
				'label'               => 'Delete Post',
				'description'         => 'Deletes or trashes a post. By default moves the post to trash. Set force to true for permanent deletion.',
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'id'    => array(
							'type'        => 'integer',
							'description' => 'Post ID to delete.',
						),
						'force' => array(
							'type'        => 'boolean',
							'description' => 'Set to true to permanently delete. Defaults to false (moves to trash).',
						),
					),
					'required'   => array( 'id' ),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'deleted' => array( 'type' => 'boolean' ),
					),
				),
				'permission_callback' => [ $this, 'check_posts_delete_permission' ],
				'execute_callback'    => [ $this, 'delete_post_item' ],
				'meta'                => array(
					'mcp'         => array( 'public' => true ),
					'annotations' => array(
						'readonly'    => false,
						'destructive' => true,
						'idempotent'  => false,
					),
				),
			)
		);

		wp_register_ability(
			'829-tools/list-terms',
			array(
				'category'            => '829-tools',
				'label'               => 'List Terms',
				'description'         => 'Lists terms in a taxonomy (e.g. categories, tags, or custom taxonomies), with optional keyword search, slug, and parent filters. Use get-content-schema to see which taxonomies each post type supports.',
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'taxonomy'   => array(
							'type'        => 'string',
							'description' => 'Taxonomy slug (e.g. "category", "post_tag").',
						),
						'search'     => array(
							'type'        => 'string',
							'description' => 'Keyword to search term names and slugs.',
						),
						'slug'       => array(
							'type'        => 'string',
							'description' => 'Return only the term with this exact slug.',
						),
						'parent'     => array(
							'type'        => 'integer',
							'description' => 'Return only direct children of this term ID. Use 0 for top-level terms.',
						),
						'hide_empty' => array(
							'type'        => 'boolean',
							'description' => 'Exclude terms not assigned to any posts. Defaults to false.',
						),
						'per_page'   => array(
							'type'        => 'integer',
							'description' => 'Results per page. Default 50, max 100.',
							'default'     => 50,
						),
						'page'       => array(
							'type'        => 'integer',
							'description' => 'Page number. Default 1.',
							'default'     => 1,
						),
					),
					'required'   => array( 'taxonomy' ),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'terms' => array( 'type' => 'array' ),
						'total' => array( 'type' => 'integer' ),
						'pages' => array( 'type' => 'integer' ),
					),
				),
				'permission_callback' => [ $this, 'check_posts_read_permission' ],
				'execute_callback'    => [ $this, 'list_terms' ],
				'meta'                => array(
					'mcp'         => array( 'public' => true ),
					'annotations' => array(
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					),
				),
			)
		);

		wp_register_ability(
			'829-tools/create-term',
			array(
				'category'            => '829-tools',
				'label'               => 'Create Term',
				'description'         => 'Creates a new term in a taxonomy. Fails if a term with the same name already exists at that level, returning the existing term ID. Creating terms in hierarchical taxonomies (like categories) requires editor-level access.',
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'taxonomy'    => array(
							'type'        => 'string',
							'description' => 'Taxonomy slug (e.g. "category", "post_tag").',
						),
						'name'        => array(
							'type'        => 'string',
							'description' => 'Term name.',
						),
						'slug'        => array(
							'type'        => 'string',
							'description' => 'Term slug. Defaults to a slug generated from the name.',
						),
						'description' => array(
							'type'        => 'string',
							'description' => 'Term description.',
						),
						'parent'      => array(
							'type'        => 'integer',
							'description' => 'Parent term ID. Hierarchical taxonomies only.',
						),
					),
					'required'   => array( 'taxonomy', 'name' ),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'term' => array( 'type' => 'object' ),
					),
				),
				'permission_callback' => [ $this, 'check_terms_create_permission' ],
				'execute_callback'    => [ $this, 'create_term' ],
				'meta'                => array(
					'mcp'         => array( 'public' => true ),
					'annotations' => array(
						'readonly'    => false,
						'destructive' => false,
						'idempotent'  => false,
					),
				),
			)
		);

		wp_register_ability(
			'829-tools/assign-terms',
			array(
				'category'            => '829-tools',
				'label'               => 'Assign Terms',
				'description'         => 'Assigns existing taxonomy terms to a post of any post type. By default adds to the post\'s current terms; set append to false to replace them. The taxonomy must be registered for the post\'s type. Use create-term first for terms that do not exist yet.',
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'post_id'  => array(
							'type'        => 'integer',
							'description' => 'ID of the post to assign terms to.',
						),
						'taxonomy' => array(
							'type'        => 'string',
							'description' => 'Taxonomy slug (e.g. "category", "post_tag").',
						),
						'terms'    => array(
							'type'        => 'array',
							'items'       => array( 'type' => array( 'string', 'integer' ) ),
							'description' => 'Terms to assign, as term IDs, slugs, or names. Pass an empty array with append false to remove all terms in this taxonomy.',
						),
						'append'   => array(
							'type'        => 'boolean',
							'description' => 'Add to the existing terms (true, default) or replace them (false).',
						),
					),
					'required'   => array( 'post_id', 'taxonomy', 'terms' ),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'post_id' => array( 'type' => 'integer' ),
						'terms'   => array( 'type' => 'array' ),
					),
				),
				'permission_callback' => [ $this, 'check_posts_edit_permission' ],
				'execute_callback'    => [ $this, 'assign_terms' ],
				'meta'                => array(
					'mcp'         => array( 'public' => true ),
					'annotations' => array(
						'readonly'    => false,
						'destructive' => false,
						'idempotent'  => true,
					),
				),
			)
		);

		wp_register_ability(
			'829-tools/get-content-schema',
			array(
				'category'            => '829-tools',
				'label'               => 'Get Content Schema',
				'description'         => 'Returns the content model for this site: registered post types with their supported features and taxonomies, all public taxonomies, ACF field groups per post type (when ACF is active), and block markup syntax with examples. Use this before creating or editing content to understand the available fields and block format. Optionally filter to a single post type.',
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'post_type' => array(
							'type'        => 'string',
							'description' => 'Limit the response to a single post type slug (e.g. "post", "page", "event"). Omit for all public post types.',
						),
					),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'post_types'   => array( 'type' => 'array' ),
						'taxonomies'   => array( 'type' => 'array' ),
						'block_markup' => array( 'type' => 'object' ),
					),
				),
				'permission_callback' => [ $this, 'check_admin_permission' ],
				'execute_callback'    => [ $this, 'get_content_schema' ],
				'meta'                => array(
					'mcp'         => array( 'public' => true ),
					'annotations' => array(
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					),
				),
			)
		);

		wp_register_ability(
			'829-tools/flush-rewrite-rules',
			array(
				'category'            => '829-tools',
				'label'               => 'Flush Rewrite Rules',
				'description'         => 'Rebuilds the rewrite rules, the same as saving Settings → Permalinks. Deploys do not do this: run it after a deploy that adds or changes post types, taxonomies, slugs or custom rewrites, or when new URLs return 404.',
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'flushed' => array( 'type' => 'boolean' ),
						'rules'   => array( 'type' => 'integer' ),
					),
				),
				'permission_callback' => [ $this, 'check_admin_permission' ],
				'execute_callback'    => [ $this, 'flush_rewrite_rules' ],
				'meta'                => array(
					'mcp'         => array( 'public' => true ),
					'annotations' => array(
						'readonly'    => false,
						'destructive' => false,
						'idempotent'  => true,
					),
				),
			)
		);
	}

	/**
	 * Permission callback: site administration tools (plugins, themes, users,
	 * menus, options, media, redirects, ACF, blocks). Requires manage_options
	 * or the MCP site management capability.
	 *
	 * @return true|WP_Error
	 */
	public function check_admin_permission() {
		return $this->check_permission( array( '829_mcp_manage_site' ) );
	}

	/**
	 * Permission callback: read posts and terms (list-posts, get-post, list-terms). Execute
	 * callbacks scope non-managers to their own posts only.
	 *
	 * @return true|WP_Error
	 */
	public function check_posts_read_permission() {
		return $this->check_permission(
			array(
				'829_mcp_manage_site',
				'829_mcp_create_posts',
				'829_mcp_edit_posts',
				'829_mcp_publish_posts',
				'829_mcp_delete_posts',
			)
		);
	}

	/**
	 * Permission callback: create new posts. A user with only this capability
	 * can create drafts but not publish, edit existing posts, or delete.
	 *
	 * @return true|WP_Error
	 */
	public function check_posts_create_permission() {
		return $this->check_permission( array( '829_mcp_manage_site', '829_mcp_create_posts' ) );
	}

	/**
	 * Permission callback: edit existing posts. Non-managers may only edit
	 * their own posts.
	 *
	 * @return true|WP_Error
	 */
	public function check_posts_edit_permission() {
		return $this->check_permission( array( '829_mcp_manage_site', '829_mcp_edit_posts' ) );
	}

	/**
	 * Permission callback: upload media. Open to post writers so they can
	 * add images to their own content.
	 *
	 * @return true|WP_Error
	 */
	public function check_media_upload_permission() {
		return $this->check_permission( array( '829_mcp_manage_site', '829_mcp_create_posts', '829_mcp_edit_posts' ) );
	}

	/**
	 * Permission callback: create taxonomy terms. Like core, post writers may
	 * add flat terms (tags); create_term() limits hierarchical ones to editors.
	 *
	 * @return true|WP_Error
	 */
	public function check_terms_create_permission() {
		return $this->check_permission( array( '829_mcp_manage_site', '829_mcp_create_posts', '829_mcp_edit_posts' ) );
	}

	/**
	 * Permission callback: delete or trash posts.
	 *
	 * @return true|WP_Error
	 */
	public function check_posts_delete_permission() {
		return $this->check_permission( array( '829_mcp_manage_site', '829_mcp_delete_posts' ) );
	}

	/**
	 * Checks that the current user is logged in and holds at least one of the
	 * given capabilities. Administrators (manage_options) always pass.
	 *
	 * @param  string[] $capabilities Capabilities, any one of which grants access.
	 * @return true|WP_Error
	 */
	private function check_permission( array $capabilities ) {
		if ( ! is_user_logged_in() ) {
			return new WP_Error( 'not_authenticated', 'Authentication required.' );
		}

		if ( $this->current_user_can_any( $capabilities ) ) {
			return true;
		}

		return new WP_Error( 'insufficient_permission', 'You do not have permission to use this tool.' );
	}

	/**
	 * Whether the current user is an administrator or holds at least one of
	 * the given capabilities.
	 *
	 * @param  string[] $capabilities Capabilities to check.
	 * @return bool
	 */
	private function current_user_can_any( array $capabilities ) {
		if ( current_user_can( 'manage_options' ) ) {
			return true;
		}

		foreach ( $capabilities as $capability ) {
			if ( current_user_can( $capability ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether the current user can use any MCP tool: an administrator or a holder of an 829_mcp_* capability.
	 *
	 * @return bool
	 */
	public static function current_user_can_use_mcp() {
		if ( current_user_can( 'manage_options' ) ) {
			return true;
		}

		foreach ( Roles::get_role_definitions() as $role ) {
			foreach ( $role['capabilities'] as $capability ) {
				if ( current_user_can( $capability ) ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Whether the current user may publish posts (set status to "publish"
	 * or "future") via MCP.
	 *
	 * @return bool
	 */
	private function current_user_can_publish_posts() {
		return $this->current_user_can_any( array( '829_mcp_manage_site', '829_mcp_publish_posts' ) );
	}

	/**
	 * Whether the current user may delete or trash posts via MCP.
	 *
	 * @return bool
	 */
	private function current_user_can_delete_posts() {
		return $this->current_user_can_any( array( '829_mcp_manage_site', '829_mcp_delete_posts' ) );
	}

	/**
	 * Whether the current user may act on posts belonging to other users.
	 *
	 * @return bool
	 */
	private function current_user_can_manage_any_post() {
		return $this->current_user_can_any( array( '829_mcp_manage_site', '829_mcp_delete_posts' ) );
	}

	/**
	 * Whether MCP may read and write posts of a type: those with a page or an admin screen, not internal storage.
	 *
	 * @param  string $post_type Post type slug.
	 * @param  bool   $is_acf    Whether only ACF fields are used. Menu items take them on the Menus screen.
	 * @return bool
	 */
	private function is_allowed_post_type( $post_type, $is_acf = false ) {
		$object  = get_post_type_object( $post_type );
		$allowed = $object && ( $object->public || $object->show_ui || ( $is_acf && 'nav_menu_item' === $post_type ) );

		/**
		 * Filters whether MCP abilities may read and write posts of a type.
		 *
		 * @param bool   $allowed   Whether the type is allowed. Default true for types that are public or have an admin screen.
		 * @param string $post_type Post type slug.
		 */
		return (bool) apply_filters( 'wpt_mcp_post_type_allowed', $allowed, $post_type );
	}

	/**
	 * Get a post that MCP may use.
	 *
	 * @param  int  $id      Post ID.
	 * @param  bool $is_read Whether it is only read. A revision can be read where its post can.
	 * @param  bool $is_acf  Whether only ACF fields are used.
	 * @return \WP_Post|WP_Error
	 */
	private function get_allowed_post( $id, $is_read = false, $is_acf = false ) {
		$post = $id ? get_post( $id ) : null;

		if ( ! $post ) {
			return new WP_Error( 'not_found', "Post {$id} not found." );
		}

		$post_type = $is_read && 'revision' === $post->post_type ? (string) get_post_type( $post->post_parent ) : $post->post_type;

		return $this->is_allowed_post_type( $post_type, $is_acf ) ? $post : $this->get_post_type_error( $post_type );
	}

	/**
	 * The error for a post type MCP may not use.
	 *
	 * @param  string $post_type Post type slug.
	 * @return WP_Error
	 */
	private function get_post_type_error( $post_type ) {
		return new WP_Error( 'blocked_post_type', "Posts of the type '{$post_type}' cannot be read or changed via MCP." );
	}

	/**
	 * Execute callback: get site info.
	 *
	 * @return array
	 */
	public function get_site_info() {
		global $wp_version, $wpdb;

		return array(
			'site_info' => array(
				'blog_id'               => get_current_blog_id(),
				'site_url'              => site_url(),
				'home_url'              => home_url(),
				'site_name'             => get_bloginfo( 'name' ),
				'wp_version'            => $wp_version,
				'php_version'           => PHP_VERSION,
				'db_version'            => $wpdb->db_version(),
				'is_multisite'          => is_multisite(),
				'external_object_cache' => wp_using_ext_object_cache(),
				'php_memory_limit'      => ini_get( 'memory_limit' ),
				'php_max_exec_time'     => (int) ini_get( 'max_execution_time' ),
				'environment'           => defined( 'WP_ENVIRONMENT_TYPE' ) ? WP_ENVIRONMENT_TYPE : 'production',
			),
		);
	}

	/**
	 * Execute callback: list plugins.
	 *
	 * @param  array $input Ability input.
	 * @return array
	 */
	public function list_plugins( $input = array() ) {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$all_plugins    = get_plugins();
		$active_plugins = (array) get_option( 'active_plugins', [] );
		$status_filter  = $input['status'] ?? null;

		$network_active = [];
		if ( is_multisite() ) {
			$network_active = array_keys( (array) get_site_option( 'active_sitewide_plugins', [] ) );
		}

		$plugins = [];

		foreach ( $all_plugins as $basename => $plugin_data ) {
			if ( in_array( $basename, $network_active, true ) ) {
				$status = 'active-network';
			} elseif ( in_array( $basename, $active_plugins, true ) ) {
				$status = 'active';
			} else {
				$status = 'inactive';
			}

			if ( $status_filter && $status !== $status_filter ) {
				continue;
			}

			$slug = dirname( $basename );
			if ( '.' === $slug ) {
				$slug = basename( $basename, '.php' );
			}

			$plugins[] = array(
				'slug'    => $slug,
				'name'    => $plugin_data['Name'],
				'version' => $plugin_data['Version'],
				'status'  => $status,
			);
		}

		return array( 'plugins' => $plugins );
	}

	/**
	 * Execute callback: list themes.
	 *
	 * @return array
	 */
	public function list_themes() {
		$all_themes   = wp_get_themes();
		$active_theme = get_stylesheet();

		$themes = [];

		foreach ( $all_themes as $slug => $theme ) {
			$themes[] = array(
				'slug'    => $slug,
				'name'    => $theme->get( 'Name' ),
				'version' => $theme->get( 'Version' ),
				'status'  => ( $slug === $active_theme ) ? 'active' : 'inactive',
			);
		}

		return array( 'themes' => $themes );
	}

	/**
	 * Execute callback: list users.
	 *
	 * @return array
	 */
	public function list_users() {
		$users     = get_users( [ 'number' => -1 ] );
		$user_list = [];

		foreach ( $users as $user ) {
			$user_list[] = array(
				'id'    => $user->ID,
				'name'  => $user->display_name,
				'email' => $user->user_email,
				'role'  => ! empty( $user->roles ) ? implode( ', ', $user->roles ) : 'none',
			);
		}

		return array( 'users' => $user_list );
	}

	/**
	 * Execute callback: list all menus.
	 *
	 * @return array
	 */
	public function list_menus() {
		$menus                = wp_get_nav_menus();
		$locations            = get_nav_menu_locations();
		$registered_locations = get_registered_nav_menus();

		// Build term_id => assigned locations map.
		$menu_locations = array();
		foreach ( $locations as $slug => $term_id ) {
			$menu_locations[ $term_id ][] = array(
				'slug'  => $slug,
				'label' => $registered_locations[ $slug ] ?? $slug,
			);
		}

		$result = array();
		foreach ( $menus as $menu ) {
			$result[] = array(
				'id'        => $menu->term_id,
				'name'      => $menu->name,
				'slug'      => $menu->slug,
				'count'     => $menu->count,
				'locations' => $menu_locations[ $menu->term_id ] ?? array(),
			);
		}

		return array( 'menus' => $result );
	}

	/**
	 * Execute callback: get a single menu with items.
	 *
	 * @param  array $input Ability input.
	 * @return array|WP_Error
	 */
	public function get_menu( $input = array() ) {
		$id   = intval( $input['id'] ?? 0 );
		$menu = wp_get_nav_menu_object( $id );

		if ( ! $menu ) {
			return new WP_Error( 'not_found', 'Menu not found.' );
		}

		return array( 'menu' => $this->format_menu( $menu ) );
	}

	/**
	 * Execute callback: create a menu.
	 *
	 * @param  array $input Ability input.
	 * @return array|WP_Error
	 */
	public function create_menu( $input = array() ) {
		$name = $input['name'] ?? '';

		if ( empty( $name ) ) {
			return new WP_Error( 'missing_name', 'Menu name is required.' );
		}

		$items = $this->clean_menu_items( $input['items'] ?? array() );

		if ( is_wp_error( $items ) ) {
			return $items;
		}

		$menu_id = wp_create_nav_menu( wp_slash( $name ) );

		if ( is_wp_error( $menu_id ) ) {
			return $menu_id;
		}

		if ( ! empty( $input['location'] ) ) {
			$this->assign_menu_location( $menu_id, $input['location'] );
		}

		if ( ! empty( $items ) && is_array( $items ) ) {
			$saved = $this->save_menu_items( $menu_id, $items );

			if ( is_wp_error( $saved ) ) {
				wp_delete_nav_menu( $menu_id );

				return $saved;
			}
		}

		return array( 'menu_id' => $menu_id );
	}

	/**
	 * Execute callback: update a menu.
	 *
	 * @param  array $input Ability input.
	 * @return array|WP_Error
	 */
	public function update_menu( $input = array() ) {
		$id   = intval( $input['id'] ?? 0 );
		$menu = wp_get_nav_menu_object( $id );

		if ( ! $menu ) {
			return new WP_Error( 'not_found', 'Menu not found.' );
		}

		$current = array_column( wp_get_nav_menu_items( $id ) ?: array(), null, 'ID' );
		$items   = isset( $input['items'] ) ? $this->clean_menu_items( $input['items'], $current ) : null;

		if ( is_wp_error( $items ) ) {
			return $items;
		}

		if ( isset( $input['name'] ) ) {
			$result = wp_update_nav_menu_object( $id, wp_slash( array( 'menu-name' => $input['name'] ) ) );

			if ( is_wp_error( $result ) ) {
				return $result;
			}
		}

		if ( isset( $input['location'] ) ) {
			$this->assign_menu_location( $id, $input['location'] );
		}

		if ( is_array( $items ) ) {
			$saved = $this->save_menu_items( $id, $items, $current );

			if ( is_wp_error( $saved ) ) {
				return $saved;
			}

			// Last, so a failed save never leaves the menu without its items.
			foreach ( array_diff( array_keys( $current ), $saved ) as $item_id ) {
				wp_delete_post( $item_id, true );
			}
		}

		return array( 'updated' => true );
	}

	/**
	 * Execute callback: delete a menu.
	 *
	 * @param  array $input Ability input.
	 * @return array|WP_Error
	 */
	public function delete_menu( $input = array() ) {
		$id   = intval( $input['id'] ?? 0 );
		$menu = wp_get_nav_menu_object( $id );

		if ( ! $menu ) {
			return new WP_Error( 'not_found', 'Menu not found.' );
		}

		$result = wp_delete_nav_menu( $id );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return array( 'deleted' => (bool) $result );
	}

	/**
	 * Build a structured menu array including items.
	 *
	 * @param  object $menu WP_Term menu object.
	 * @return array
	 */
	private function format_menu( $menu ) {
		$locations            = get_nav_menu_locations();
		$registered_locations = get_registered_nav_menus();

		$assigned = array();
		foreach ( $locations as $slug => $term_id ) {
			if ( (int) $term_id === (int) $menu->term_id ) {
				$assigned[] = array(
					'slug'  => $slug,
					'label' => $registered_locations[ $slug ] ?? $slug,
				);
			}
		}

		$raw_items = wp_get_nav_menu_items( $menu->term_id ) ?: array();
		$items     = array();

		foreach ( $raw_items as $item ) {
			$items[] = $this->format_menu_item( $item );
		}

		return array(
			'id'        => $menu->term_id,
			'name'      => $menu->name,
			'slug'      => $menu->slug,
			'count'     => $menu->count,
			'locations' => $assigned,
			'items'     => $items,
		);
	}

	/**
	 * Format a menu item as update-menu takes it.
	 *
	 * @param  \WP_Post $item Menu item.
	 * @return array
	 */
	private function format_menu_item( $item ) {
		return array(
			'id'          => $item->ID,
			'title'       => $item->title,
			'url'         => $item->url,
			'type'        => $item->type,
			'object'      => $item->object,
			'object_id'   => (int) $item->object_id,
			'parent_id'   => (int) $item->menu_item_parent,
			'position'    => (int) $item->menu_order,
			'target'      => $item->target,
			'classes'     => array_filter( (array) $item->classes ),
			// Not $item->description, which is cut short and stripped of its markup.
			'description' => trim( $item->post_content ),
			'attr_title'  => $item->attr_title,
		);
	}

	/**
	 * Assign a menu to a theme location.
	 *
	 * @param int    $menu_id       Menu term ID.
	 * @param string $location_slug Theme location slug.
	 */
	private function assign_menu_location( $menu_id, $location_slug ) {
		$locations                   = get_nav_menu_locations();
		$locations[ $location_slug ] = $menu_id;
		set_theme_mod( 'nav_menu_locations', $locations );
	}

	/**
	 * Check the text of menu items, before any of them is saved.
	 *
	 * @param  mixed      $items   Item definitions.
	 * @param  \WP_Post[] $current The menu's current items, keyed by ID.
	 * @return array|WP_Error
	 */
	private function clean_menu_items( $items, $current = array() ) {
		$columns = array(
			'title'       => 'post_title',
			'description' => 'post_content',
			'attr_title'  => 'post_excerpt',
		);
		$clean   = array();

		foreach ( (array) $items as $item ) {
			$item = (array) $item;
			$kept = $current[ intval( $item['id'] ?? 0 ) ] ?? null;

			// What isn't sent stays as it is, apart from the position, which follows the list.
			if ( $kept ) {
				$item += array_diff_key( $this->format_menu_item( $kept ), array( 'position' => 0 ) );
			}

			// An item with no title of its own shows its page's title. Keep it that way.
			if ( $kept && '' === $kept->post_title && ( $item['title'] ?? '' ) === $kept->title && intval( $item['object_id'] ?? 0 ) === (int) $kept->object_id ) {
				$item['title'] = '';
			}

			foreach ( $columns as $field => $column ) {
				$text           = is_scalar( $item[ $field ] ?? null ) ? $item[ $field ] : '';
				$item[ $field ] = Markup::clean_content( $text, $kept ? $kept->$column : '', 'title' === $field ? Markup::TITLE : Markup::POST );

				if ( is_wp_error( $item[ $field ] ) ) {
					return $item[ $field ];
				}
			}

			$clean[] = $item;
		}

		return $clean;
	}

	/**
	 * Save menu items from an input array. An item with the ID of a current item updates it, which keeps its custom fields.
	 *
	 * Each item supports: id, title, url, type (custom/post_type/taxonomy),
	 * object, object_id, parent_id, position, target, classes, description, attr_title.
	 *
	 * @param  int        $menu_id Menu term ID.
	 * @param  array      $items   Items from clean_menu_items().
	 * @param  \WP_Post[] $current The menu's current items, keyed by ID.
	 * @return int[]|WP_Error IDs of the saved items, keyed by the ID each was sent with where it had one.
	 */
	private function save_menu_items( $menu_id, $items, $current = array() ) {
		$saved = array();

		foreach ( $items as $index => $item ) {
			$sent_id = intval( $item['id'] ?? 0 );
			$parent  = intval( $item['parent_id'] ?? 0 );
			$kept    = isset( $saved[ $sent_id ] ) ? null : ( $current[ $sent_id ] ?? null );
			$classes = $item['classes'] ?? '';
			$item_id = wp_update_nav_menu_item(
				$menu_id,
				$kept ? $sent_id : 0,
				wp_slash(
					array(
						'menu-item-title'       => $item['title'],
						'menu-item-url'         => (string) ( $item['url'] ?? '' ),
						'menu-item-type'        => $item['type'] ?? 'custom',
						'menu-item-object'      => $item['object'] ?? '',
						'menu-item-object-id'   => intval( $item['object_id'] ?? 0 ),
						// Items copied from another menu name a parent there.
						'menu-item-parent-id'   => $saved[ $parent ] ?? $parent,
						'menu-item-position'    => intval( $item['position'] ?? ( $index + 1 ) ),
						'menu-item-target'      => $item['target'] ?? '',
						// get-menu gives a list, WordPress takes a string.
						'menu-item-classes'     => implode( ' ', array_filter( (array) $classes, 'is_string' ) ),
						'menu-item-xfn'         => $kept ? (string) $kept->xfn : '',
						'menu-item-description' => $item['description'],
						'menu-item-attr-title'  => $item['attr_title'],
						'menu-item-status'      => 'publish',
					)
				)
			);

			if ( is_wp_error( $item_id ) ) {
				return $item_id;
			}

			if ( $sent_id && ! isset( $saved[ $sent_id ] ) ) {
				$saved[ $sent_id ] = $item_id;
			} else {
				$saved[ 'new-' . $index ] = $item_id;
			}
		}

		return $saved;
	}

	/**
	 * Option names that are never readable or writable via MCP.
	 *
	 * @return string[]
	 */
	private function blocked_option_names() {
		global $wpdb;

		$names = array(
			// Auth keys and salts — never expose these.
			'auth_key',
			'secure_auth_key',
			'logged_in_key',
			'nonce_key',
			'auth_salt',
			'secure_auth_salt',
			'logged_in_salt',
			'nonce_salt',

			// Core site URLs — changing these breaks the entire site immediately.
			'siteurl',
			'home',

			// Plugin and theme activation — changes take effect instantly.
			'active_plugins',
			'active_sitewide_plugins',
			'template',
			'stylesheet',
			'current_theme',

			// User roles and capabilities — security critical.
			$wpdb->get_blog_prefix() . 'user_roles',
			'default_role',

			// URL routing — breaks all page URLs if changed.
			'permalink_structure',
			'rewrite_rules',

			// Database version flags — could trigger unwanted upgrade routines.
			'db_version',
			'wp_db_version',
			'initial_db_version',

			// Upload configuration — breaks all media if changed.
			'upload_path',
			'upload_url_path',

			// Admin email — receives password resets and system alerts.
			'admin_email',

			// Multisite critical.
			'site_admins',

			// Not options but cache keys, which get_option() answers with every autoloaded option.
			'alloptions',
			'notoptions',

			// Read access to this site's data in the 829 dashboard.
			'wpt_dashboard_api_key',
		);

		/**
		 * Filters extra option names that MCP abilities can't read, write or delete. The built-in names always stay blocked.
		 *
		 * @param string[] $names Option names. For an ACF options page field, "options_{field name}".
		 */
		return $this->add_blocked_names( $names, apply_filters( 'wpt_mcp_blocked_options', array() ) );
	}

	/**
	 * Add names from a filter to a built-in list.
	 *
	 * @param  string[] $names Built-in names.
	 * @param  mixed    $extra What the filter returned.
	 * @return string[]
	 */
	private function add_blocked_names( $names, $extra ) {
		// An empty prefix would block every option.
		$extra = array_filter( array_map( 'trim', array_filter( (array) $extra, 'is_string' ) ), 'strlen' );

		return array_values( array_unique( array_map( 'strtolower', array_merge( $names, $extra ) ) ) );
	}

	/**
	 * Option name prefixes that are never readable or writable via MCP.
	 *
	 * @return string[]
	 */
	private function blocked_option_prefixes() {
		$prefixes = array(
			'theme_mods_', // Per-theme customizer settings.
			'wpt_mcp_', // Cached results, which may be another user's.
		);

		// This plugin's settings hold login and update rules, so the rule for the 829 Settings screen applies.
		if ( ! Settings::instance()->can_access_settings() ) {
			$prefixes[] = 'wpt_';
		}

		/**
		 * Filters extra option name prefixes that MCP abilities can't read, write or delete.
		 *
		 * @param string[] $prefixes Option name prefixes.
		 */
		return $this->add_blocked_names( $prefixes, apply_filters( 'wpt_mcp_blocked_option_prefixes', array() ) );
	}

	/**
	 * Check whether an option name is blocked.
	 *
	 * @param  string $name Option name.
	 * @return bool
	 */
	private function is_blocked_option( $name ) {
		// The database ignores case, accents and invisible characters, so "SiteURL" is siteurl.
		$name = strtolower( trim( (string) $name ) );

		if ( preg_match( '/[^\x20-\x7e]/', $name ) ) {
			return true;
		}

		if ( in_array( $name, $this->blocked_option_names(), true ) ) {
			return true;
		}

		foreach ( $this->blocked_option_prefixes() as $prefix ) {
			if ( strncmp( $name, $prefix, strlen( $prefix ) ) === 0 ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether an ACF options page field is stored under a blocked option name, or holds one that is.
	 *
	 * @param  string $key Field name or key.
	 * @return bool
	 */
	private function is_blocked_acf_option( $key ) {
		$field  = function_exists( 'acf_get_field' ) ? \acf_get_field( $key ) : false;
		$option = strtolower( 'options_' . ( $field ? $field['name'] : $key ) );

		if ( $this->is_blocked_option( $option ) ) {
			return true;
		}

		// A group or repeater holds its sub fields too.
		foreach ( array_merge( $this->blocked_option_names(), $this->blocked_option_prefixes() ) as $name ) {
			if ( 0 === strpos( $name, $option . '_' ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Execute callback: search options.
	 *
	 * @param  array $input Ability input.
	 * @return array
	 */
	public function search_options( $input = array() ) {
		global $wpdb;

		$per_page = min( intval( $input['per_page'] ?? 50 ), 200 );
		$page     = max( intval( $input['page'] ?? 1 ), 1 );
		$offset   = ( $page - 1 ) * $per_page;

		$where  = array( 'option_name NOT IN (' . implode( ', ', array_fill( 0, count( $this->blocked_option_names() ), '%s' ) ) . ')' );
		$params = $this->blocked_option_names();

		foreach ( $this->blocked_option_prefixes() as $prefix ) {
			$where[]  = 'option_name NOT LIKE %s';
			$params[] = $wpdb->esc_like( $prefix ) . '%';
		}

		if ( ! empty( $input['search'] ) ) {
			$where[]  = 'option_name LIKE %s';
			$params[] = '%' . $wpdb->esc_like( $input['search'] ) . '%';
		}

		if ( empty( $input['include_transients'] ) ) {
			$where[]  = 'option_name NOT LIKE %s';
			$params[] = '\_transient\_%';
			$where[]  = 'option_name NOT LIKE %s';
			$params[] = '\_site\_transient\_%';
		}

		if ( isset( $input['autoload'] ) && in_array( $input['autoload'], array( 'yes', 'no' ), true ) ) {
			$where[]  = 'autoload = %s';
			$params[] = $input['autoload'];
		}

		$where_sql = 'WHERE ' . implode( ' AND ', $where );

		$cache_key = 'wpt_mcp_search_options_' . md5( wp_json_encode( array( $where_sql, $params, $per_page, $offset ) ) );
		$result    = wp_cache_get( $cache_key, 'options' );

		if ( false === $result ) {
			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- no core API for pattern search; $where_sql is already prepared correctly.
			$total = (int) $wpdb->get_var(
				$wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->options} {$where_sql}", $params )
			);

			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT option_name, option_value, autoload FROM {$wpdb->options} {$where_sql} ORDER BY option_name ASC LIMIT %d OFFSET %d",
					array_merge( $params, array( $per_page, $offset ) )
				)
			);
			// phpcs:enable

			$options = array();
			foreach ( $rows as $row ) {
				$options[] = array(
					'name'     => $row->option_name,
					'value'    => maybe_unserialize( $row->option_value ),
					'autoload' => $row->autoload,
				);
			}

			$result = array(
				'options' => $options,
				'total'   => $total,
				'pages'   => $per_page > 0 ? (int) ceil( $total / $per_page ) : 1,
			);

			wp_cache_set( $cache_key, $result, 'options', MINUTE_IN_SECONDS );
		}

		return $result;
	}

	/**
	 * Execute callback: get a single option.
	 *
	 * @param  array $input Ability input.
	 * @return array|WP_Error
	 */
	public function get_option( $input = array() ) {
		$name = $input['name'] ?? '';

		if ( empty( $name ) ) {
			return new WP_Error( 'missing_name', 'Option name is required.' );
		}

		if ( $this->is_blocked_option( $name ) ) {
			return new WP_Error( 'blocked', "The option '{$name}' cannot be read via MCP." );
		}

		$value = get_option( $name, null );

		if ( null === $value ) {
			return new WP_Error( 'not_found', "Option '{$name}' does not exist." );
		}

		$cache_key = 'wpt_mcp_option_autoload_' . $name;
		$autoload  = wp_cache_get( $cache_key, 'options' );

		if ( false === $autoload ) {
			global $wpdb;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- no core API for the autoload column.
			$autoload = $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", $name ) );
			wp_cache_set( $cache_key, $autoload, 'options', 5 * MINUTE_IN_SECONDS );
		}

		return array(
			'option' => array(
				'name'     => $name,
				'value'    => $value,
				'autoload' => $autoload,
			),
		);
	}

	/**
	 * Execute callback: create an option (add_option — fails if already exists).
	 *
	 * @param  array $input Ability input.
	 * @return array|WP_Error
	 */
	public function create_option( $input = array() ) {
		$name = $input['name'] ?? '';

		if ( empty( $name ) ) {
			return new WP_Error( 'missing_name', 'Option name is required.' );
		}

		if ( $this->is_blocked_option( $name ) ) {
			return new WP_Error( 'blocked', "The option '{$name}' cannot be written via MCP." );
		}

		if ( get_option( $name, null ) !== null ) {
			return new WP_Error( 'already_exists', "Option '{$name}' already exists. Use update-option to overwrite it." );
		}

		$value = Markup::clean_value( $input['value'] ?? '' );

		if ( is_wp_error( $value ) ) {
			return $value;
		}

		$autoload = isset( $input['autoload'] ) && 'no' === $input['autoload'] ? 'no' : 'yes';
		$result   = add_option( $name, $value, '', $autoload );

		if ( $result ) {
			wp_cache_delete( 'wpt_mcp_option_autoload_' . $name, 'options' );
		}

		return array( 'created' => (bool) $result );
	}

	/**
	 * Execute callback: update (or create) an option.
	 *
	 * @param  array $input Ability input.
	 * @return array|WP_Error
	 */
	public function update_option( $input = array() ) {
		$name = $input['name'] ?? '';

		if ( empty( $name ) ) {
			return new WP_Error( 'missing_name', 'Option name is required.' );
		}

		if ( $this->is_blocked_option( $name ) ) {
			return new WP_Error( 'blocked', "The option '{$name}' cannot be written via MCP." );
		}

		$value = Markup::clean_value( $input['value'] ?? '', get_option( $name, null ) );

		if ( is_wp_error( $value ) ) {
			return $value;
		}

		$args = array( $name, $value );

		if ( isset( $input['autoload'] ) && in_array( $input['autoload'], array( 'yes', 'no' ), true ) ) {
			$args[] = $input['autoload'];
		}

		$result = update_option( ...$args );

		wp_cache_delete( 'wpt_mcp_option_autoload_' . $name, 'options' );

		return array( 'updated' => (bool) $result );
	}

	/**
	 * Execute callback: delete an option.
	 *
	 * @param  array $input Ability input.
	 * @return array|WP_Error
	 */
	public function delete_option( $input = array() ) {
		$name = $input['name'] ?? '';

		if ( empty( $name ) ) {
			return new WP_Error( 'missing_name', 'Option name is required.' );
		}

		if ( $this->is_blocked_option( $name ) ) {
			return new WP_Error( 'blocked', "The option '{$name}' cannot be deleted via MCP." );
		}

		if ( get_option( $name, null ) === null ) {
			return new WP_Error( 'not_found', "Option '{$name}' does not exist." );
		}

		$result = delete_option( $name );

		if ( $result ) {
			wp_cache_delete( 'wpt_mcp_option_autoload_' . $name, 'options' );
		}

		return array( 'deleted' => (bool) $result );
	}

	/**
	 * Execute callback: search media library.
	 *
	 * @param  array $input Ability input.
	 * @return array
	 */
	public function search_media( $input = array() ) {
		$per_page = min( intval( $input['per_page'] ?? 20 ), 100 );
		$page     = max( intval( $input['page'] ?? 1 ), 1 );

		$args = array(
			'post_type'      => 'attachment',
			'post_status'    => 'inherit',
			'posts_per_page' => $per_page,
			'paged'          => $page,
			'orderby'        => 'date',
			'order'          => 'DESC',
		);

		if ( ! empty( $input['search'] ) ) {
			$args['s'] = $input['search'];
		}

		if ( ! empty( $input['mime_type'] ) ) {
			$args['post_mime_type'] = $input['mime_type'];
		}

		if ( ! empty( $input['after'] ) || ! empty( $input['before'] ) ) {
			$args['date_query'] = array();

			if ( ! empty( $input['after'] ) ) {
				$args['date_query']['after'] = $input['after'];
			}

			if ( ! empty( $input['before'] ) ) {
				$args['date_query']['before'] = $input['before'];
			}
		}

		$query = new \WP_Query( $args );
		$media = array();

		foreach ( $query->posts as $post ) {
			$media[] = $this->format_attachment( $post );
		}

		return array(
			'media' => $media,
			'total' => $query->found_posts,
			'pages' => $query->max_num_pages ?: 1,
		);
	}

	/**
	 * Execute callback: get a single media attachment.
	 *
	 * @param  array $input Ability input.
	 * @return array|WP_Error
	 */
	public function get_media( $input = array() ) {
		$id   = intval( $input['id'] ?? 0 );
		$post = get_post( $id );

		if ( ! $post || 'attachment' !== $post->post_type ) {
			return new WP_Error( 'not_found', 'Attachment not found.' );
		}

		return array( 'media' => $this->format_attachment( $post, true ) );
	}

	/**
	 * Execute callback: upload a file to the media library from a URL or base64 data.
	 *
	 * @param  array $input Ability input.
	 * @return array|WP_Error
	 */
	public function upload_media( $input = array() ) {
		$url      = $input['url'] ?? '';
		$data     = $input['data'] ?? '';
		$filename = sanitize_file_name( $input['filename'] ?? '' );
		$parent   = intval( $input['post_id'] ?? 0 );

		if ( empty( $url ) === empty( $data ) ) {
			return new WP_Error( 'invalid_input', 'Provide exactly one of url or data.' );
		}

		if ( $parent ) {
			$parent_post = $this->get_allowed_post( $parent );

			if ( is_wp_error( $parent_post ) ) {
				return $parent_post;
			}

			if ( ! $this->current_user_can_manage_any_post() && get_current_user_id() !== (int) $parent_post->post_author ) {
				return new WP_Error( 'insufficient_permission', 'You do not have permission to attach media to this post.' );
			}
		}

		foreach ( array( 'title', 'caption', 'description' ) as $field ) {
			if ( ! isset( $input[ $field ] ) ) {
				continue;
			}

			$input[ $field ] = Markup::clean_content( $input[ $field ], '', 'title' === $field ? Markup::TITLE : Markup::POST );

			if ( is_wp_error( $input[ $field ] ) ) {
				return $input[ $field ];
			}
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		if ( $url ) {
			if ( ! wp_http_validate_url( $url ) ) {
				return new WP_Error( 'invalid_url', 'The URL is not valid or points to a disallowed host.' );
			}

			// download_url() uses wp_safe_remote_get(), which blocks requests to local/private hosts.
			$tmp = download_url( $url );

			if ( is_wp_error( $tmp ) ) {
				return $tmp;
			}

			if ( ! $filename ) {
				$filename = sanitize_file_name( wp_basename( (string) wp_parse_url( $url, PHP_URL_PATH ) ) );
			}
		} else {
			if ( ! $filename ) {
				return new WP_Error( 'missing_filename', 'A filename is required when uploading base64 data.' );
			}

			$decoded = base64_decode( preg_replace( '/^data:[^,]*;base64,/', '', $data ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- decoding an uploaded file, not obfuscated code.

			if ( false === $decoded || '' === $decoded ) {
				return new WP_Error( 'invalid_data', 'The data is not valid base64.' );
			}

			$tmp = wp_tempnam( $filename );

			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- writing to our own temp file; WP_Filesystem may need credentials.
			if ( ! $tmp || false === file_put_contents( $tmp, $decoded ) ) {
				return new WP_Error( 'write_failed', 'Could not write the temporary upload file.' );
			}
		}

		// Sideloads bypass PHP's upload limits, so enforce the site's max upload size here.
		if ( filesize( $tmp ) > wp_max_upload_size() ) {
			wp_delete_file( $tmp );
			return new WP_Error( 'file_too_large', 'The file exceeds the maximum upload size of ' . size_format( wp_max_upload_size() ) . '.' );
		}

		$image_mime = wp_get_image_mime( $tmp );

		// URLs from image CDNs often have no extension, which the file type check would reject.
		if ( ! pathinfo( $filename, PATHINFO_EXTENSION ) ) {
			$exts = $image_mime ? array_search( $image_mime, wp_get_mime_types(), true ) : false;

			if ( $exts ) {
				$filename = ( $filename ? $filename : 'upload' ) . '.' . strtok( $exts, '|' );
			}
		}

		// wp_get_image_mime() can't sniff SVGs, so fall back to the extension.
		$filetype = wp_check_filetype( $filename );
		$is_image = $image_mime || 0 === strpos( (string) $filetype['type'], 'image/' );
		$alt      = sanitize_text_field( $input['alt'] ?? '' );

		if ( $is_image && '' === $alt ) {
			wp_delete_file( $tmp );
			return new WP_Error( 'missing_alt', 'Alt text is required when uploading an image.' );
		}

		if ( $image_mime ) {
			$editor = wp_get_image_editor( $tmp );

			if ( is_wp_error( $editor ) && 'image_no_editor' !== $editor->get_error_code() ) {
				wp_delete_file( $tmp );
				return new WP_Error( 'corrupt_image', 'The image is incomplete or corrupt and could not be decoded. If it was sent as data, retry with url instead.' );
			}

			unset( $editor );
		}

		$post_data = array();

		if ( isset( $input['caption'] ) ) {
			$post_data['post_excerpt'] = $input['caption'];
		}

		if ( isset( $input['description'] ) ) {
			$post_data['post_content'] = $input['description'];
		}

		$file_array = array(
			'name'     => $filename,
			'tmp_name' => $tmp,
		);

		$title = isset( $input['title'] ) ? $input['title'] : null;

		// Covers a site that restricts unfiltered HTML for every user; WordPress handles the rest.
		if ( ! Markup::is_unfiltered() ) {
			add_filter( 'map_meta_cap', [ $this, 'refuse_unfiltered_uploads' ], PHP_INT_MAX, 2 );
		}

		$attachment_id = media_handle_sideload( $file_array, $parent, wp_slash( $title ), wp_slash( $post_data ) );
		remove_filter( 'map_meta_cap', [ $this, 'refuse_unfiltered_uploads' ], PHP_INT_MAX );

		if ( is_wp_error( $attachment_id ) ) {
			wp_delete_file( $tmp );
			return $attachment_id;
		}

		if ( '' !== $alt ) {
			update_post_meta( $attachment_id, '_wp_attachment_image_alt', wp_slash( $alt ) );
		}

		return array( 'media' => $this->format_attachment( get_post( $attachment_id ), true ) );
	}

	/**
	 * Limit uploads to the file types an author may add.
	 *
	 * @param  string[] $caps Primitive capabilities required.
	 * @param  string   $cap  Capability being checked.
	 * @return string[]
	 */
	public function refuse_unfiltered_uploads( $caps, $cap ) {
		return in_array( $cap, array( 'unfiltered_html', 'unfiltered_upload' ), true ) ? array( 'do_not_allow' ) : $caps;
	}

	/**
	 * Build a structured attachment array.
	 *
	 * @param  \WP_Post $post    The attachment post.
	 * @param  bool     $full    When true, include full metadata (dimensions, file size, all sizes).
	 * @return array
	 */
	private function format_attachment( $post, $full = false ) {
		$url       = wp_get_attachment_url( $post->ID );
		$mime_type = $post->post_mime_type;
		$is_image  = strpos( $mime_type, 'image/' ) === 0;
		$alt       = get_post_meta( $post->ID, '_wp_attachment_image_alt', true );

		$data = array(
			'id'          => $post->ID,
			'title'       => $post->post_title,
			'filename'    => basename( get_attached_file( $post->ID ) ),
			'url'         => $url,
			'mime_type'   => $mime_type,
			'alt'         => $alt,
			'caption'     => $post->post_excerpt,
			'description' => $post->post_content,
			'date'        => $post->post_date,
		);

		if ( $is_image ) {
			// Always include a thumbnail and the medium size for quick preview.
			$thumbnail = wp_get_attachment_image_src( $post->ID, 'thumbnail' );
			$medium    = wp_get_attachment_image_src( $post->ID, 'medium' );

			$data['thumbnail_url'] = $thumbnail ? $thumbnail[0] : $url;
			$data['medium_url']    = $medium ? $medium[0] : $url;
		}

		if ( $full ) {
			$meta = wp_get_attachment_metadata( $post->ID );

			if ( $is_image && $meta ) {
				$data['width']     = $meta['width'] ?? null;
				$data['height']    = $meta['height'] ?? null;
				$data['file_size'] = $meta['filesize'] ?? ( file_exists( get_attached_file( $post->ID ) ) ? filesize( get_attached_file( $post->ID ) ) : null );

				$sizes = $meta['sizes'] ?? array();

				$data['sizes'] = array(
					'full' => array(
						'url'    => $url,
						'width'  => $meta['width'] ?? null,
						'height' => $meta['height'] ?? null,
					),
				);

				foreach ( $sizes as $size_name => $size_data ) {
					// Ask core for the URL so offload/CDN plugins can filter it.
					$src = wp_get_attachment_image_src( $post->ID, $size_name );

					$data['sizes'][ $size_name ] = array(
						'url'    => $src ? $src[0] : str_replace( wp_basename( $url ), $size_data['file'], $url ),
						'width'  => $size_data['width'],
						'height' => $size_data['height'],
					);
				}
			} elseif ( $meta ) {
				$data['file_size'] = $meta['filesize'] ?? null;
			}
		}

		return $data;
	}

	/**
	 * Execute callback: get content schema.
	 *
	 * Returns the full content model: post types, taxonomies, ACF fields (when available),
	 * and block markup syntax guidance.
	 *
	 * @param  array $input Ability input.
	 * @return array
	 */
	public function get_content_schema( $input = array() ) {
		$filter_post_type = $input['post_type'] ?? null;

		// Post types.
		$post_type_objects = get_post_types( array( 'public' => true ), 'objects' );
		$post_types        = array();

		foreach ( $post_type_objects as $type ) {
			if ( $filter_post_type && $type->name !== $filter_post_type ) {
				continue;
			}

			$supports = array_keys( get_all_post_type_supports( $type->name ) );

			$entry = array(
				'slug'           => $type->name,
				'label'          => $type->label,
				'singular_label' => $type->labels->singular_name ?? $type->label,
				'hierarchical'   => (bool) $type->hierarchical,
				'supports'       => $supports,
				'taxonomies'     => get_object_taxonomies( $type->name ),
			);

			// ACF field groups per post type.
			if ( function_exists( 'acf_get_field_groups' ) && function_exists( 'acf_get_fields' ) ) {
				$groups     = \acf_get_field_groups( array( 'post_type' => $type->name ) );
				$acf_groups = array();

				foreach ( $groups as $group ) {
					$fields     = \acf_get_fields( $group['key'] );
					$field_list = array();

					if ( $fields ) {
						foreach ( $fields as $field ) {
							$field_entry = array(
								'name'     => $field['name'],
								'label'    => $field['label'],
								'type'     => $field['type'],
								'required' => ! empty( $field['required'] ),
							);

							// For group/repeater fields, include sub-fields.
							if ( ! empty( $field['sub_fields'] ) ) {
								$field_entry['sub_fields'] = array_map(
									function ( $sf ) {
										return array(
											'name'     => $sf['name'],
											'label'    => $sf['label'],
											'type'     => $sf['type'],
											'required' => ! empty( $sf['required'] ),
										);
									},
									$field['sub_fields']
								);
							}

							$field_list[] = $field_entry;
						}
					}

					$acf_groups[] = array(
						'title'  => $group['title'],
						'key'    => $group['key'],
						'fields' => $field_list,
					);
				}

				if ( $acf_groups ) {
					$entry['acf_field_groups'] = $acf_groups;
				}
			}

			$post_types[] = $entry;
		}

		// Taxonomies.
		$taxonomy_objects = get_taxonomies( array( 'public' => true ), 'objects' );
		$taxonomies       = array();

		foreach ( $taxonomy_objects as $tax ) {
			if ( $filter_post_type && ! in_array( $filter_post_type, $tax->object_type, true ) ) {
				continue;
			}

			$taxonomies[] = array(
				'slug'         => $tax->name,
				'label'        => $tax->label,
				'hierarchical' => (bool) $tax->hierarchical,
				'post_types'   => $tax->object_type,
			);
		}

		// Block markup guidance.
		$block_markup = array(
			'description'     => 'WordPress block content is stored as HTML with special block comment delimiters. Attributes are JSON encoded in the opening comment.',
			'block_format'    => '<!-- wp:block-slug {"attr":"value"} --> optional inner HTML <!-- /wp:block-slug -->',
			'self_closing'    => '<!-- wp:block-slug {"attr":"value"} /-->',
			'core_example'    => '<!-- wp:paragraph --><p>Hello world</p><!-- /wp:paragraph -->',
			'acf_example'     => '<!-- wp:acf/my-block {"name":"acf/my-block","data":{"field_key":"value"},"mode":"preview"} /-->',
			'heading_example' => '<!-- wp:heading {"level":2} --><h2 class="wp-block-heading">My Heading</h2><!-- /wp:heading -->',
			'note'            => 'Use the list-allowed-blocks ability to see all blocks available on this site.',
		);

		return array(
			'post_types'   => $post_types,
			'taxonomies'   => $taxonomies,
			'block_markup' => $block_markup,
		);
	}

	/**
	 * Execute callback: list allowed blocks.
	 *
	 * Applies the allowed_block_types_all filter (which Propel and other themes/plugins hook into)
	 * then enriches each slug with its registered title and category.
	 *
	 * @return array
	 */
	public function list_allowed_blocks() {
		$registry       = \WP_Block_Type_Registry::get_instance();
		$all_registered = $registry->get_all_registered();
		$all_slugs      = array_keys( $all_registered );

		// Run through the filter so theme/plugin allowlists are respected.
		$allowed = apply_filters( 'allowed_block_types_all', $all_slugs, null );

		// If a filter returned true (all allowed) or something unexpected, use everything registered.
		if ( ! is_array( $allowed ) ) {
			$allowed = $all_slugs;
		}

		$blocks = array();

		foreach ( $allowed as $slug ) {
			$block_type = $all_registered[ $slug ] ?? $registry->get_registered( $slug );
			$entry      = array(
				'slug'           => $slug,
				'title'          => $block_type ? ( $block_type->title ?? $slug ) : $slug,
				'category'       => $block_type ? ( $block_type->category ?? '' ) : '',
				'description'    => $block_type ? ( $block_type->description ?? '' ) : '',
				'keywords'       => $block_type ? ( $block_type->keywords ?? array() ) : array(),
				'allowed_blocks' => $block_type ? ( $block_type->allowed_blocks ?? array() ) : array(),
			);

			/**
			 * Filters the lightweight entry returned for a single block via list-allowed-blocks.
			 *
			 * @param array              $entry      slug, title, category, description, icon, keywords.
			 * @param WP_Block_Type|null $block_type The registered block type, or null if unregistered.
			 */
			$filtered = apply_filters( 'wpt_mcp_block_list_entry', $entry, $block_type );

			$blocks[] = is_array( $filtered ) ? $filtered : $entry;
		}

		usort(
			$blocks,
			function ( $a, $b ) {
				$cat = strcmp( $a['category'], $b['category'] );
				return 0 !== $cat ? $cat : strcmp( $a['slug'], $b['slug'] );
			}
		);

		return array(
			'blocks' => $blocks,
			'total'  => count( $blocks ),
		);
	}

	/**
	 * Execute callback: get full detail for a single registered block type.
	 *
	 * @param  array $input Ability input.
	 * @return array|WP_Error
	 */
	public function get_block_info( $input = array() ) {
		$slug = sanitize_text_field( $input['slug'] ?? '' );

		if ( empty( $slug ) ) {
			return new WP_Error( 'missing_slug', 'slug is required.' );
		}

		$registry   = \WP_Block_Type_Registry::get_instance();
		$block_type = $registry->get_registered( $slug );

		if ( ! $block_type ) {
			return new WP_Error( 'not_found', "Block '{$slug}' is not registered." );
		}

		// Respect the same allowed_block_types_all restrictions as list_allowed_blocks(),
		// so this ability can't be used to read detail on a block a theme has hidden.
		$all_slugs = array_keys( $registry->get_all_registered() );
		$allowed   = apply_filters( 'allowed_block_types_all', $all_slugs, null );
		$allowed   = is_array( $allowed ) ? $allowed : $all_slugs;

		if ( ! in_array( $slug, $allowed, true ) ) {
			return new WP_Error( 'not_found', "Block '{$slug}' is not registered." );
		}

		$block = array(
			'name'                => $block_type->name,
			'title'               => $block_type->title ?? '',
			'description'         => $block_type->description ?? '',
			'category'            => $block_type->category ?? '',
			'icon'                => is_string( $block_type->icon ?? null ) ? $block_type->icon : '',
			'keywords'            => $block_type->keywords ?? array(),
			'allowed_blocks'      => $block_type->allowed_blocks ?? array(),
			'parent'              => $block_type->parent ?? array(),
			'ancestor'            => $block_type->ancestor ?? array(),
			'api_version'         => $block_type->api_version ?? 1,
			'textdomain'          => $block_type->textdomain ?? '',
			'attributes'          => $block_type->attributes ?? array(),
			'supports'            => $block_type->supports ?? array(),
			'styles'              => $block_type->styles ?? array(),
			'variations'          => $block_type->variations ?? array(),
			'example'             => $block_type->example ?? null,
			'provides_context'    => $block_type->provides_context ?? array(),
			'uses_context'        => $block_type->uses_context ?? array(),
			'has_render_callback' => is_callable( $block_type->render_callback ?? null ),
		);

		/**
		 * Filters the detailed data returned for a single block via the get-block-info MCP ability.
		 *
		 * @param array         $block      The serialized block detail.
		 * @param WP_Block_Type $block_type The raw registered block type object.
		 */
		$block = apply_filters( 'wpt_mcp_block_info_data', $block, $block_type );

		return array( 'block' => $block );
	}

	// ── ACF ──────────────────────────────────────────────────────────────────

	/**
	 * Execute callback: list ACF block types with their fields.
	 *
	 * @return array|WP_Error
	 */
	public function list_acf_blocks() {
		if ( ! function_exists( 'acf_get_block_types' ) ) {
			return new WP_Error( 'acf_missing', 'ACF is not active or does not support blocks on this site.' );
		}

		$block_types = \acf_get_block_types();
		$blocks      = array();

		foreach ( $block_types as $block ) {
			$entry = array(
				'name'           => $block['name'],
				'title'          => $block['title'],
				'description'    => $block['description'] ?? '',
				'category'       => $block['category'] ?? '',
				'keywords'       => $block['keywords'] ?? array(),
				'allowed_blocks' => $block['allowed_blocks'] ?? array(),
				'fields'         => array(),
			);

			// Fetch the field group attached to this block.
			if ( function_exists( 'acf_get_field_groups' ) && function_exists( 'acf_get_fields' ) ) {
				$groups = \acf_get_field_groups( array( 'block' => $block['name'] ) );
				foreach ( $groups as $group ) {
					$fields = \acf_get_fields( $group['key'] );
					if ( $fields ) {
						foreach ( $fields as $field ) {
							$field_entry = array(
								'name'     => $field['name'],
								'label'    => $field['label'],
								'type'     => $field['type'],
								'required' => ! empty( $field['required'] ),
							);

							if ( ! empty( $field['sub_fields'] ) ) {
								$field_entry['sub_fields'] = array_map(
									function ( $sf ) {
										return array(
											'name'     => $sf['name'],
											'label'    => $sf['label'],
											'type'     => $sf['type'],
											'required' => ! empty( $sf['required'] ),
										);
									},
									$field['sub_fields']
								);
							}

							$entry['fields'][] = $field_entry;
						}
					}
				}
			}

			/**
			 * Filters the data returned for a single ACF block via the list-acf-blocks MCP ability.
			 *
			 * Allows a theme or plugin to append additional information (e.g. usage notes,
			 * example markup, or custom metadata) to each block entry before it's returned.
			 *
			 * @param array $entry The block entry (name, title, description, category, icon, keywords, fields).
			 * @param array $block The raw ACF block type definition from acf_get_block_types().
			 */
			$entry = apply_filters( 'wpt_mcp_acf_block_data', $entry, $block );

			$blocks[] = $entry;
		}

		usort(
			$blocks,
			function ( $a, $b ) {
				return strcmp( $a['name'], $b['name'] );
			}
		);

		return array( 'blocks' => $blocks );
	}

	/**
	 * Execute callback: get all ACF field values for a post.
	 *
	 * @param  array $input Ability input.
	 * @return array|WP_Error
	 */
	public function get_acf_fields( $input = array() ) {
		if ( ! function_exists( 'get_fields' ) ) {
			return new WP_Error( 'acf_missing', 'ACF is not active.' );
		}

		$post_id = $input['post_id'] ?? null;

		if ( null === $post_id ) {
			return new WP_Error( 'missing_post_id', 'post_id is required.' );
		}

		// Accept "options" string or integer post IDs.
		if ( 'options' !== $post_id ) {
			$post_id = intval( $post_id );
			$post    = $this->get_allowed_post( $post_id, true, true );

			if ( is_wp_error( $post ) ) {
				return $post;
			}
		}

		$fields = \get_fields( $post_id );

		if ( 'options' === $post_id && $fields ) {
			$fields = array_filter(
				$fields,
				function ( $name ) {
					return ! $this->is_blocked_acf_option( $name );
				},
				ARRAY_FILTER_USE_KEY
			);
		}

		return array( 'fields' => $fields ?: array() );
	}

	/**
	 * Execute callback: update ACF field values on a post.
	 *
	 * @param  array $input Ability input.
	 * @return array|WP_Error
	 */
	public function update_acf_fields( $input = array() ) {
		if ( ! function_exists( 'update_field' ) ) {
			return new WP_Error( 'acf_missing', 'ACF is not active.' );
		}

		$post_id = $input['post_id'] ?? null;
		$fields  = $input['fields'] ?? array();

		if ( null === $post_id ) {
			return new WP_Error( 'missing_post_id', 'post_id is required.' );
		}

		if ( empty( $fields ) || ! is_array( $fields ) ) {
			return new WP_Error( 'missing_fields', 'fields must be a non-empty object.' );
		}

		if ( 'options' !== $post_id ) {
			$post_id = intval( $post_id );
			$post    = $this->get_allowed_post( $post_id, false, true );

			if ( is_wp_error( $post ) ) {
				return $post;
			}
		}

		// Check every field before saving any.
		foreach ( $fields as $key => $value ) {
			if ( 'options' === $post_id && $this->is_blocked_acf_option( $key ) ) {
				return new WP_Error( 'blocked', "The option '{$key}' cannot be written via MCP." );
			}

			// An agent sends back either form: get-acf-fields gives it formatted values.
			$fields[ $key ] = Markup::clean_value( $value, array( \get_field( $key, $post_id, false ), \get_field( $key, $post_id ) ) );

			if ( is_wp_error( $fields[ $key ] ) ) {
				return $fields[ $key ];
			}
		}

		foreach ( $fields as $key => $value ) {
			// ACF unslashes values for every location, options included.
			\update_field( $key, wp_slash( $value ), $post_id );
		}

		return array( 'updated' => true );
	}

	// ── Redirection plugin ───────────────────────────────────────────────────

	/**
	 * Return the Redirection items table name, or WP_Error if it doesn't exist.
	 *
	 * @return string|WP_Error
	 */
	private function redirection_table() {
		global $wpdb;
		$table = $wpdb->prefix . 'redirection_items';

		$exists = wp_cache_get( 'wpt_mcp_redirection_table_exists', 'wpt_mcp', false, $found );

		if ( ! $found ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- third-party table, no core API.
			$exists = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table );
			wp_cache_set( 'wpt_mcp_redirection_table_exists', $exists, 'wpt_mcp', HOUR_IN_SECONDS );
		}

		if ( ! $exists ) {
			return new WP_Error( 'redirection_missing', 'The Redirection plugin is not installed or has not been set up yet.' );
		}

		return $table;
	}

	/**
	 * Like redirection_table(), but also requires Redirection to be active so we can use its classes.
	 *
	 * @return string|WP_Error
	 */
	private function redirection_api_table() {
		if ( ! class_exists( 'Red_Item' ) || ! class_exists( 'Red_Group' ) ) {
			return new WP_Error( 'redirection_inactive', 'The Redirection plugin must be active for this ability.' );
		}

		return $this->redirection_table();
	}

	/**
	 * All Redirection groups, formatted.
	 *
	 * @return array
	 */
	private function redirect_groups() {
		return array_map(
			function ( $group ) {
				return array(
					'id'        => (int) $group['id'],
					'name'      => $group['name'],
					'redirects' => (int) $group['redirects'],
					'module'    => $group['moduleName'],
					'enabled'   => (bool) $group['enabled'],
				);
			},
			\Red_Group::get_all()
		);
	}

	/**
	 * Groups whose name matches case-insensitively.
	 *
	 * @param  string $name Group name.
	 * @return array
	 */
	private function redirect_groups_named( $name ) {
		return array_values(
			array_filter(
				$this->redirect_groups(),
				function ( $group ) use ( $name ) {
					return 0 === strcasecmp( trim( $group['name'] ), $name );
				}
			)
		);
	}

	/**
	 * Resolve the group ID from a `group` name or `group_id`.
	 *
	 * @param  array $input Ability input.
	 * @return int|WP_Error
	 */
	private function redirect_group_id( $input ) {
		$name = trim( (string) ( $input['group'] ?? '' ) );

		if ( '' === $name ) {
			return intval( $input['group_id'] ?? 1 );
		}

		$matches = $this->redirect_groups_named( $name );

		if ( 1 === count( $matches ) ) {
			return $matches[0]['id'];
		}

		if ( count( $matches ) > 1 ) {
			return new WP_Error( 'ambiguous_group', "More than one group is named \"{$name}\" (IDs " . implode( ', ', wp_list_pluck( $matches, 'id' ) ) . '). Pass group_id instead.' );
		}

		$existing = array_map(
			function ( $group ) {
				return "{$group['name']} ({$group['id']})";
			},
			$this->redirect_groups()
		);

		return new WP_Error( 'group_not_found', "No redirect group named \"{$name}\". Existing groups: " . implode( ', ', $existing ) . '. Use create-redirect-group to add it.' );
	}

	/**
	 * Map a status code and target to Redirection's action fields.
	 *
	 * @param  int    $code   HTTP status code.
	 * @param  string $target Target URL (3xx codes only).
	 * @return array|WP_Error
	 */
	private function redirect_action( $code, $target ) {
		// Red_Item silently swaps codes outside these lists for 301/404, so reject them here.
		if ( in_array( $code, array( 301, 302, 303, 304, 307, 308 ), true ) ) {
			$target = trim( (string) $target );

			if ( '' === $target ) {
				return new WP_Error( 'missing_target', "target_url is required for a {$code} redirect." );
			}

			return array(
				'action_type' => 'url',
				'action_code' => $code,
				'action_data' => array( 'url' => $target ),
			);
		}

		if ( in_array( $code, array( 400, 401, 403, 404, 410, 418, 451, 500, 501, 502, 503, 504 ), true ) ) {
			return array(
				'action_type' => 'error',
				'action_code' => $code,
				'action_data' => array( 'url' => '' ),
			);
		}

		return new WP_Error( 'invalid_code', "Unsupported status code {$code}." );
	}

	/**
	 * Format a redirection_items DB row as an array.
	 *
	 * @param  object $row DB row.
	 * @return array
	 */
	private function format_redirect( $row ) {
		return array(
			'id'          => (int) $row->id,
			'source_url'  => $row->url,
			'target_url'  => $row->action_data,
			'code'        => (int) $row->action_code,
			'status'      => $row->status,
			'regex'       => (bool) $row->regex,
			'group_id'    => (int) $row->group_id,
			'title'       => $row->title,
			'hits'        => (int) $row->last_count,
			'last_access' => $row->last_access,
		);
	}

	/**
	 * Bust the Redirection plugin's redirect cache after a write operation, and our own
	 * per-redirect cache entry if an $id is given.
	 *
	 * @param int|null $id Redirect ID whose cached get_redirect() entry should be cleared.
	 */
	private function flush_redirection_cache( $id = null ) {
		// Use Red_Item::flush() if available (plugin is active).
		if ( class_exists( 'Red_Item' ) && method_exists( 'Red_Item', 'flush' ) ) {
			\Red_Item::flush();
		} else {
			// Fallback: delete transients with the red_ prefix.
			global $wpdb;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- write, nothing to cache.
			$wpdb->query(
				$wpdb->prepare(
					"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
					'\_transient\_red\_%',
					'\_transient\_timeout\_red\_%'
				)
			);
		}

		if ( null !== $id ) {
			wp_cache_delete( 'wpt_mcp_redirect_' . $id, 'wpt_mcp' );
		}
	}

	/**
	 * Execute callback: search redirects.
	 *
	 * @param  array $input Ability input.
	 * @return array|WP_Error
	 */
	public function search_redirects( $input = array() ) {
		global $wpdb;

		$table = $this->redirection_table();
		if ( is_wp_error( $table ) ) {
			return $table;
		}

		$per_page = min( intval( $input['per_page'] ?? 50 ), 200 );
		$page     = max( intval( $input['page'] ?? 1 ), 1 );
		$offset   = ( $page - 1 ) * $per_page;

		$where  = array( '1=1' );
		$params = array();

		if ( ! empty( $input['search'] ) ) {
			$like     = '%' . $wpdb->esc_like( $input['search'] ) . '%';
			$where[]  = '( url LIKE %s OR action_data LIKE %s OR title LIKE %s )';
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
		}

		if ( ! empty( $input['status'] ) && in_array( $input['status'], array( 'enabled', 'disabled' ), true ) ) {
			$where[]  = 'status = %s';
			$params[] = $input['status'];
		}

		$where_sql = implode( ' AND ', $where );

		$cache_key = 'wpt_mcp_search_redirects_' . md5( wp_json_encode( array( $where_sql, $params, $per_page, $offset ) ) );
		$result    = wp_cache_get( $cache_key, 'wpt_mcp' );

		if ( false === $result ) {
			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- third-party table, no core API; $where_sql is already prepared correctly.
			if ( $params ) {
				$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE {$where_sql}", $params ) );
				$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE {$where_sql} ORDER BY id DESC LIMIT %d OFFSET %d", array_merge( $params, array( $per_page, $offset ) ) ) );
			} else {
				$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );
				$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} ORDER BY id DESC LIMIT %d OFFSET %d", array( $per_page, $offset ) ) );
			}
			// phpcs:enable

			$result = array(
				'redirects' => array_map( array( $this, 'format_redirect' ), $rows ),
				'total'     => $total,
				'pages'     => $per_page > 0 ? (int) ceil( $total / $per_page ) : 1,
			);

			wp_cache_set( $cache_key, $result, 'wpt_mcp', MINUTE_IN_SECONDS );
		}

		return $result;
	}

	/**
	 * Execute callback: get a single redirect.
	 *
	 * @param  array $input Ability input.
	 * @return array|WP_Error
	 */
	public function get_redirect( $input = array() ) {
		global $wpdb;

		$table = $this->redirection_table();
		if ( is_wp_error( $table ) ) {
			return $table;
		}

		$id        = intval( $input['id'] ?? 0 );
		$cache_key = 'wpt_mcp_redirect_' . $id;
		$row       = wp_cache_get( $cache_key, 'wpt_mcp' );

		if ( false === $row ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- third-party table, no core API.
			$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ) );

			if ( $row ) {
				wp_cache_set( $cache_key, $row, 'wpt_mcp', 5 * MINUTE_IN_SECONDS );
			}
		}

		if ( ! $row ) {
			return new WP_Error( 'not_found', "Redirect {$id} not found." );
		}

		return array( 'redirect' => $this->format_redirect( $row ) );
	}

	/**
	 * Execute callback: create a redirect.
	 *
	 * @param  array $input Ability input.
	 * @return array|WP_Error
	 */
	public function create_redirect( $input = array() ) {
		global $wpdb;

		$table = $this->redirection_api_table();
		if ( is_wp_error( $table ) ) {
			return $table;
		}

		$source = trim( (string) ( $input['source_url'] ?? '' ) );

		if ( '' === $source ) {
			return new WP_Error( 'missing_source', 'source_url is required.' );
		}

		$action = $this->redirect_action( intval( $input['code'] ?? 301 ), $input['target_url'] ?? '' );
		if ( is_wp_error( $action ) ) {
			return $action;
		}

		$group_id = $this->redirect_group_id( $input );
		if ( is_wp_error( $group_id ) ) {
			return $group_id;
		}

		// Red_Item builds match_url/match_data, validates the group and appends to its position order.
		$item = \Red_Item::create(
			array_merge(
				$action,
				array(
					'url'        => $source,
					'match_type' => 'url',
					'regex'      => ! empty( $input['regex'] ) ? 1 : 0,
					'group_id'   => $group_id,
					'title'      => (string) ( $input['title'] ?? '' ),
				)
			)
		);

		if ( is_wp_error( $item ) ) {
			return $item;
		}

		$new_id = $item->get_id();
		$this->flush_redirection_cache( $new_id );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- just inserted, nothing to cache yet.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $new_id ) );

		wp_cache_set( 'wpt_mcp_redirect_' . $new_id, $row, 'wpt_mcp', 5 * MINUTE_IN_SECONDS );

		return array(
			'id'       => $new_id,
			'redirect' => $this->format_redirect( $row ),
		);
	}

	/**
	 * Execute callback: update a redirect.
	 *
	 * @param  array $input Ability input.
	 * @return array|WP_Error
	 */
	public function update_redirect( $input = array() ) {
		$table = $this->redirection_api_table();
		if ( is_wp_error( $table ) ) {
			return $table;
		}

		$id   = intval( $input['id'] ?? 0 );
		$item = \Red_Item::get_by_id( $id );

		if ( ! $item ) {
			return new WP_Error( 'not_found', "Redirect {$id} not found." );
		}

		// Red_Item::update() re-sanitizes a full record, so start from the current one.
		$details = $item->to_json();
		$changed = false;

		// to_json() formats last_access for display; passing it back would overwrite the stored time.
		unset( $details['hits'], $details['last_access'] );

		if ( isset( $input['source_url'] ) ) {
			$details['url'] = trim( (string) $input['source_url'] );
			$changed        = true;
		}

		if ( isset( $input['regex'] ) ) {
			// The sanitizer reads flag_regex over the regex column when match_data is present.
			$details['regex']                              = ! empty( $input['regex'] ) ? 1 : 0;
			$details['match_data']['source']['flag_regex'] = ! empty( $input['regex'] );
			$changed                                       = true;
		}

		if ( isset( $input['code'] ) || isset( $input['target_url'] ) ) {
			if ( 'url' !== $details['match_type'] ) {
				return new WP_Error( 'unsupported_match', "Redirect {$id} uses the \"{$details['match_type']}\" match type; edit its code and target in the Redirection admin." );
			}

			$action = $this->redirect_action(
				isset( $input['code'] ) ? intval( $input['code'] ) : (int) $details['action_code'],
				$input['target_url'] ?? ( $details['action_data']['url'] ?? '' )
			);

			if ( is_wp_error( $action ) ) {
				return $action;
			}

			$details = array_merge( $details, $action );
			$changed = true;
		}

		if ( isset( $input['title'] ) ) {
			$details['title'] = (string) $input['title'];
			$changed          = true;
		}

		$status = $input['status'] ?? null;

		if ( ! $changed && ! in_array( $status, array( 'enabled', 'disabled' ), true ) ) {
			return array( 'updated' => false );
		}

		if ( $changed ) {
			$result = $item->update( $details );

			if ( is_wp_error( $result ) ) {
				return $result;
			}
		}

		if ( 'enabled' === $status ) {
			$item->enable();
		} elseif ( 'disabled' === $status ) {
			$item->disable();
		}

		$this->flush_redirection_cache( $id );

		return array( 'updated' => true );
	}

	/**
	 * Execute callback: delete a redirect.
	 *
	 * @param  array $input Ability input.
	 * @return array|WP_Error
	 */
	public function delete_redirect( $input = array() ) {
		global $wpdb;

		$table = $this->redirection_table();
		if ( is_wp_error( $table ) ) {
			return $table;
		}

		$id        = intval( $input['id'] ?? 0 );
		$cache_key = 'wpt_mcp_redirect_' . $id;
		$existing  = wp_cache_get( $cache_key, 'wpt_mcp' );

		if ( false === $existing ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- id-only row, about to be deleted; don't cache it.
			$existing = $wpdb->get_row( $wpdb->prepare( "SELECT id FROM {$table} WHERE id = %d", $id ) );
		}

		if ( ! $existing ) {
			return new WP_Error( 'not_found', "Redirect {$id} not found." );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- write, nothing to cache.
		$result = $wpdb->delete( $table, array( 'id' => $id ), array( '%d' ) );
		$this->flush_redirection_cache( $id );

		return array( 'deleted' => (bool) $result );
	}

	/**
	 * Execute callback: list redirect groups.
	 *
	 * @return array|WP_Error
	 */
	public function list_redirect_groups() {
		$table = $this->redirection_api_table();
		if ( is_wp_error( $table ) ) {
			return $table;
		}

		return array( 'groups' => $this->redirect_groups() );
	}

	/**
	 * Execute callback: create a redirect group, or return the existing one with that name.
	 *
	 * @param  array $input Ability input.
	 * @return array|WP_Error
	 */
	public function create_redirect_group( $input = array() ) {
		$table = $this->redirection_api_table();
		if ( is_wp_error( $table ) ) {
			return $table;
		}

		$name = trim( (string) ( $input['name'] ?? '' ) );

		if ( '' === $name ) {
			return new WP_Error( 'missing_name', 'name is required.' );
		}

		// Redirection truncates longer names, which would defeat the existing-group check on retries.
		if ( strlen( $name ) > 50 ) {
			return new WP_Error( 'name_too_long', 'Group names can be at most 50 characters.' );
		}

		$existing = $this->redirect_groups_named( $name );

		if ( $existing ) {
			return array(
				'created' => false,
				'group'   => $existing[0],
			);
		}

		// Module 1 is Redirection's WordPress module; Apache/Nginx groups are managed in its admin.
		$group = \Red_Group::create( $name, 1 );

		if ( ! $group ) {
			return new WP_Error( 'create_failed', 'Failed to create redirect group.' );
		}

		$created = wp_list_filter( $this->redirect_groups(), array( 'id' => $group->get_id() ) );

		return array(
			'created' => true,
			'group'   => reset( $created ),
		);
	}

	/**
	 * Execute callback: list posts.
	 *
	 * @param  array $input Ability input.
	 * @return array|WP_Error
	 */
	public function list_posts( $input = array() ) {
		$post_type = ! empty( $input['post_type'] ) ? sanitize_key( $input['post_type'] ) : 'post';
		$status    = ! empty( $input['status'] ) ? $input['status'] : 'any';
		$per_page  = min( max( intval( $input['per_page'] ?? 20 ), 1 ), 100 );
		$page      = max( intval( $input['page'] ?? 1 ), 1 );
		$orderby   = $input['orderby'] ?? 'date';
		$order     = strtoupper( $input['order'] ?? 'DESC' );

		$valid_orderby = array( 'date', 'modified', 'title', 'ID', 'menu_order' );
		if ( ! in_array( $orderby, $valid_orderby, true ) ) {
			$orderby = 'date';
		}

		if ( ! in_array( $order, array( 'ASC', 'DESC' ), true ) ) {
			$order = 'DESC';
		}

		if ( 'any' === $post_type ) {
			$post_type = array_values( array_filter( get_post_types( array( 'exclude_from_search' => false ) ), [ $this, 'is_allowed_post_type' ] ) );

			// WP_Query reads an empty list as "post".
			if ( ! $post_type ) {
				return $this->get_post_type_error( 'any' );
			}
		} elseif ( ! $this->is_allowed_post_type( $post_type ) ) {
			return $this->get_post_type_error( $post_type );
		}

		$args = array(
			'post_type'      => $post_type,
			'post_status'    => $status,
			'posts_per_page' => $per_page,
			'paged'          => $page,
			'orderby'        => $orderby,
			'order'          => $order,
			'no_found_rows'  => false,
		);

		if ( ! empty( $input['search'] ) ) {
			$args['s'] = sanitize_text_field( $input['search'] );
		}

		if ( ! empty( $input['author'] ) ) {
			$args['author'] = intval( $input['author'] );
		}

		// Non-managers may only list their own posts.
		if ( ! $this->current_user_can_manage_any_post() ) {
			$args['author'] = get_current_user_id();
		}

		if ( ! empty( $input['terms'] ) && is_array( $input['terms'] ) ) {
			$tax_query = array( 'relation' => 'AND' );
			foreach ( $input['terms'] as $taxonomy => $term_values ) {
				$taxonomy = sanitize_key( $taxonomy );
				if ( ! taxonomy_exists( $taxonomy ) ) {
					continue;
				}
				$term_ids = $this->resolve_term_ids( $taxonomy, (array) $term_values );
				if ( ! empty( $term_ids ) ) {
					$tax_query[] = array(
						'taxonomy' => $taxonomy,
						'field'    => 'term_id',
						'terms'    => $term_ids,
					);
				}
			}
			if ( count( $tax_query ) > 1 ) {
				$args['tax_query'] = $tax_query; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
			}
		}

		$query = new \WP_Query( $args );

		$posts = array();
		foreach ( $query->posts as $post ) {
			$posts[] = $this->format_post_summary( $post );
		}

		return array(
			'posts' => $posts,
			'total' => (int) $query->found_posts,
			'pages' => (int) $query->max_num_pages,
		);
	}

	/**
	 * Execute callback: get a single post.
	 *
	 * @param  array $input Ability input.
	 * @return array|WP_Error
	 */
	public function get_post_item( $input = array() ) {
		$id   = intval( $input['id'] ?? 0 );
		$post = $this->get_allowed_post( $id, true );

		if ( is_wp_error( $post ) ) {
			return $post;
		}

		if ( ! $this->current_user_can_manage_any_post() && get_current_user_id() !== (int) $post->post_author ) {
			return new WP_Error( 'insufficient_permission', 'You do not have permission to view this post.' );
		}

		return array( 'post' => $this->format_post_detail( $post ) );
	}

	/**
	 * Execute callback: create a post.
	 *
	 * @param  array $input Ability input.
	 * @return array|WP_Error
	 */
	public function create_post_item( $input = array() ) {
		$status = ! empty( $input['status'] ) ? $input['status'] : 'draft';

		if ( in_array( $status, array( 'publish', 'future' ), true ) && ! $this->current_user_can_publish_posts() ) {
			return new WP_Error( 'insufficient_permission', 'You do not have permission to publish posts.' );
		}

		$post_type = ! empty( $input['post_type'] ) ? sanitize_key( $input['post_type'] ) : 'post';

		if ( ! $this->is_allowed_post_type( $post_type ) ) {
			return $this->get_post_type_error( $post_type );
		}

		$input = $this->clean_post_input( $input );

		if ( is_wp_error( $input ) ) {
			return $input;
		}

		$postarr = array(
			'post_type'   => $post_type,
			'post_status' => $status,
		);

		if ( isset( $input['title'] ) ) {
			$postarr['post_title'] = $input['title'];
		}

		if ( isset( $input['content'] ) ) {
			$postarr['post_content'] = $input['content'];
		}

		if ( isset( $input['excerpt'] ) ) {
			$postarr['post_excerpt'] = $input['excerpt'];
		}

		if ( ! empty( $input['slug'] ) ) {
			$postarr['post_name'] = sanitize_title( $input['slug'] );
		}

		if ( ! empty( $input['date'] ) ) {
			$postarr['post_date'] = $input['date'];
		}

		if ( ! empty( $input['author'] ) ) {
			$postarr['post_author'] = intval( $input['author'] );
		}

		if ( isset( $input['parent'] ) ) {
			$postarr['post_parent'] = intval( $input['parent'] );
		}

		if ( isset( $input['menu_order'] ) ) {
			$postarr['menu_order'] = intval( $input['menu_order'] );
		}

		// Core write functions unslash their input, as if it came from $_POST; slash it so backslashes survive.
		$post_id = wp_insert_post( wp_slash( $postarr ), true );

		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}

		if ( ! empty( $input['meta'] ) && is_array( $input['meta'] ) ) {
			foreach ( $input['meta'] as $key => $value ) {
				update_post_meta( $post_id, sanitize_key( $key ), wp_slash( $value ) );
			}
		}

		if ( ! empty( $input['terms'] ) && is_array( $input['terms'] ) ) {
			$this->set_post_terms( $post_id, $input['terms'] );
		}

		return array( 'post_id' => $post_id );
	}

	/**
	 * Execute callback: update a post.
	 *
	 * @param  array $input Ability input.
	 * @return array|WP_Error
	 */
	public function update_post_item( $input = array() ) {
		$id   = intval( $input['id'] ?? 0 );
		$post = $this->get_allowed_post( $id );

		if ( is_wp_error( $post ) ) {
			return $post;
		}

		if ( ! $this->current_user_can_manage_any_post() && get_current_user_id() !== (int) $post->post_author ) {
			return new WP_Error( 'insufficient_permission', 'You do not have permission to edit this post.' );
		}

		$input = $this->clean_post_input( $input, $post );

		if ( is_wp_error( $input ) ) {
			return $input;
		}

		$postarr = array( 'ID' => $id );

		if ( isset( $input['title'] ) ) {
			$postarr['post_title'] = $input['title'];
		}

		if ( isset( $input['content'] ) ) {
			$postarr['post_content'] = $input['content'];
		}

		if ( isset( $input['excerpt'] ) ) {
			$postarr['post_excerpt'] = $input['excerpt'];
		}

		if ( isset( $input['status'] ) ) {
			if ( in_array( $input['status'], array( 'publish', 'future' ), true ) && ! $this->current_user_can_publish_posts() ) {
				return new WP_Error( 'insufficient_permission', 'You do not have permission to publish posts.' );
			}

			if ( 'trash' === $input['status'] && ! $this->current_user_can_delete_posts() ) {
				return new WP_Error( 'insufficient_permission', 'You do not have permission to delete posts.' );
			}

			$postarr['post_status'] = $input['status'];
		}

		if ( isset( $input['slug'] ) ) {
			$postarr['post_name'] = sanitize_title( $input['slug'] );
		}

		if ( isset( $input['date'] ) ) {
			$postarr['post_date'] = $input['date'];
		}

		if ( isset( $input['author'] ) ) {
			$postarr['post_author'] = intval( $input['author'] );
		}

		if ( isset( $input['parent'] ) ) {
			$postarr['post_parent'] = intval( $input['parent'] );
		}

		if ( isset( $input['menu_order'] ) ) {
			$postarr['menu_order'] = intval( $input['menu_order'] );
		}

		if ( count( $postarr ) > 1 ) {
			$can_save = Markup::check_resave( $post );

			if ( is_wp_error( $can_save ) ) {
				return $can_save;
			}

			$result = wp_update_post( wp_slash( $postarr ), true );

			if ( is_wp_error( $result ) ) {
				return $result;
			}
		}

		if ( isset( $input['meta'] ) && is_array( $input['meta'] ) ) {
			foreach ( $input['meta'] as $key => $value ) {
				update_post_meta( $id, sanitize_key( $key ), wp_slash( $value ) );
			}
		}

		if ( isset( $input['terms'] ) && is_array( $input['terms'] ) ) {
			$this->set_post_terms( $id, $input['terms'] );
		}

		return array( 'updated' => true );
	}

	/**
	 * Check the text and meta sent for a post, before any of it is saved.
	 *
	 * @param  array         $input Ability input.
	 * @param  \WP_Post|null $post  Post being changed, if there is one.
	 * @return array|WP_Error
	 */
	private function clean_post_input( $input, $post = null ) {
		$fields = array(
			'title'   => 'post_title',
			'content' => 'post_content',
			'excerpt' => 'post_excerpt',
		);

		foreach ( $fields as $name => $column ) {
			if ( ! isset( $input[ $name ] ) ) {
				continue;
			}

			$input[ $name ] = Markup::clean_content( $input[ $name ], $post ? $post->$column : '', 'title' === $name ? Markup::TITLE : Markup::POST );

			if ( is_wp_error( $input[ $name ] ) ) {
				return $input[ $name ];
			}
		}

		if ( ! empty( $input['meta'] ) && is_array( $input['meta'] ) ) {
			foreach ( $input['meta'] as $key => $value ) {
				$existing              = $post ? get_post_meta( $post->ID, sanitize_key( $key ), false ) : null;
				$input['meta'][ $key ] = Markup::clean_value( $value, $existing );

				if ( is_wp_error( $input['meta'][ $key ] ) ) {
					return $input['meta'][ $key ];
				}
			}
		}

		return $input;
	}

	/**
	 * Execute callback: insert block markup into a post at a top-level position.
	 *
	 * @param  array $input Ability input.
	 * @return array|WP_Error
	 */
	public function insert_block( $input = array() ) {
		$id     = intval( $input['post_id'] ?? 0 );
		$post   = $this->get_allowed_post( $id );
		$markup = trim( (string) ( $input['block_markup'] ?? '' ) );

		if ( is_wp_error( $post ) ) {
			return $post;
		}

		if ( ! $this->current_user_can_manage_any_post() && get_current_user_id() !== (int) $post->post_author ) {
			return new WP_Error( 'insufficient_permission', 'You do not have permission to edit this post.' );
		}

		$can_save = Markup::check_resave( $post );

		if ( is_wp_error( $can_save ) ) {
			return $can_save;
		}

		$valid = $this->validate_block_markup( $markup );

		if ( is_wp_error( $valid ) ) {
			return $valid;
		}

		$sent   = parse_blocks( $markup );
		$markup = Markup::clean_content( $markup );

		if ( is_wp_error( $markup ) ) {
			return $markup;
		}

		$content = $post->post_content;
		$ranges  = Markup::get_block_ranges( $content );

		if ( '' !== trim( $content ) && empty( $ranges ) ) {
			return new WP_Error( 'unreadable_content', 'The post has no blocks, or its block comments are not balanced, so a position can\'t be found. Use 829-tools/update-post instead.' );
		}

		$position = isset( $input['position'] ) ? intval( $input['position'] ) : count( $ranges );

		if ( $position < 0 || $position >= count( $ranges ) ) {
			$position = count( $ranges );
			$content  = '' === trim( $content ) ? $markup : rtrim( $content ) . "\n\n" . $markup;
		} else {
			$offset  = $ranges[ $position ][0];
			$content = substr( $content, 0, $offset ) . $markup . "\n\n" . substr( $content, $offset );
		}

		$result = wp_update_post(
			wp_slash(
				array(
					'ID'           => $id,
					'post_content' => $content,
				)
			),
			true
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$saved = parse_blocks( get_post_field( 'post_content', $id, 'raw' ) );

		return array(
			'post_id'          => $id,
			'title'            => get_the_title( $id ),
			'inserted_at'      => $position,
			'top_level_blocks' => array_values( array_filter( array_column( $saved, 'blockName' ) ) ),
			// Compare parsed blocks, not bytes: kses or ACF can re-encode markup on save without changing it.
			'matches_sent'     => parse_blocks( $markup ) === $sent && parse_blocks( $content ) === $saved,
		);
	}

	/**
	 * Execute callback: flush rewrite rules.
	 *
	 * @return array
	 */
	public function flush_rewrite_rules() {
		flush_rewrite_rules( false );

		return array(
			'flushed' => true,
			'rules'   => count( (array) get_option( 'rewrite_rules', array() ) ),
		);
	}

	/**
	 * Checks that markup is made of complete, balanced blocks only.
	 *
	 * @param  string $markup Serialized block markup.
	 * @return true|WP_Error
	 */
	private function validate_block_markup( $markup ) {
		if ( '' === $markup || ! has_blocks( $markup ) ) {
			return new WP_Error( 'no_blocks', 'The markup contains no blocks.' );
		}

		foreach ( parse_blocks( $markup ) as $block ) {
			// Text outside a block means a delimiter is missing or malformed.
			if ( empty( $block['blockName'] ) && '' !== trim( $block['innerHTML'] ) ) {
				return new WP_Error( 'invalid_markup', 'The markup has content outside a block. Check the block comments.' );
			}
		}

		if ( empty( Markup::get_block_ranges( $markup ) ) ) {
			return new WP_Error( 'invalid_markup', 'The block comments are not balanced.' );
		}

		return true;
	}

	/**
	 * Execute callback: delete a post.
	 *
	 * @param  array $input Ability input.
	 * @return array|WP_Error
	 */
	public function delete_post_item( $input = array() ) {
		$id    = intval( $input['id'] ?? 0 );
		$force = ! empty( $input['force'] );
		$post  = $this->get_allowed_post( $id );

		if ( is_wp_error( $post ) ) {
			return $post;
		}

		$result = wp_delete_post( $id, $force );

		if ( ! $result ) {
			return new WP_Error( 'delete_failed', "Failed to delete post {$id}." );
		}

		return array( 'deleted' => true );
	}

	/**
	 * Execute callback: list terms in a taxonomy.
	 *
	 * @param  array $input Ability input.
	 * @return array|WP_Error
	 */
	public function list_terms( $input = array() ) {
		$taxonomy = $this->get_editable_taxonomy( $input['taxonomy'] ?? '' );

		if ( is_wp_error( $taxonomy ) ) {
			return $taxonomy;
		}

		$per_page = min( max( intval( $input['per_page'] ?? 50 ), 1 ), 100 );
		$page     = max( intval( $input['page'] ?? 1 ), 1 );

		$args = array(
			'taxonomy'   => $taxonomy->name,
			'hide_empty' => ! empty( $input['hide_empty'] ),
		);

		if ( ! empty( $input['search'] ) ) {
			$args['search'] = sanitize_text_field( $input['search'] );
		}

		if ( ! empty( $input['slug'] ) ) {
			$args['slug'] = sanitize_title( $input['slug'] );
		}

		if ( isset( $input['parent'] ) ) {
			$args['parent'] = intval( $input['parent'] );
		}

		$total = wp_count_terms( $args );
		$total = is_wp_error( $total ) ? 0 : (int) $total;

		$terms = get_terms(
			array_merge(
				$args,
				array(
					'orderby' => 'name',
					'order'   => 'ASC',
					'number'  => $per_page,
					'offset'  => ( $page - 1 ) * $per_page,
				)
			)
		);

		if ( is_wp_error( $terms ) ) {
			return $terms;
		}

		$results = array();

		foreach ( $terms as $term ) {
			$results[] = $this->format_term( $term );
		}

		return array(
			'terms' => $results,
			'total' => $total,
			'pages' => max( (int) ceil( $total / $per_page ), 1 ),
		);
	}

	/**
	 * Execute callback: create a term.
	 *
	 * @param  array $input Ability input.
	 * @return array|WP_Error
	 */
	public function create_term( $input = array() ) {
		$taxonomy = $this->get_editable_taxonomy( $input['taxonomy'] ?? '' );

		if ( is_wp_error( $taxonomy ) ) {
			return $taxonomy;
		}

		$name = trim( (string) ( $input['name'] ?? '' ) );

		if ( '' === $name ) {
			return new WP_Error( 'missing_name', 'Term name is required.' );
		}

		// Mirrors core: authors can add tags, but only editors can add categories.
		if ( $taxonomy->hierarchical && ! $this->current_user_can_manage_any_post() ) {
			return new WP_Error( 'insufficient_permission', "You do not have permission to create terms in {$taxonomy->name}." );
		}

		$args = array();

		if ( ! empty( $input['slug'] ) ) {
			$args['slug'] = sanitize_title( $input['slug'] );
		}

		if ( isset( $input['description'] ) ) {
			$args['description'] = $input['description'];
		}

		if ( ! empty( $input['parent'] ) ) {
			if ( ! $taxonomy->hierarchical ) {
				return new WP_Error( 'invalid_parent', "The {$taxonomy->name} taxonomy is not hierarchical, so terms cannot have a parent." );
			}

			$parent = get_term( intval( $input['parent'] ), $taxonomy->name );

			if ( ! $parent instanceof \WP_Term ) {
				return new WP_Error( 'not_found', 'Parent term not found.' );
			}

			$args['parent'] = $parent->term_id;
		}

		$result = wp_insert_term( wp_slash( $name ), $taxonomy->name, wp_slash( $args ) );

		if ( is_wp_error( $result ) ) {
			if ( 'term_exists' === $result->get_error_code() ) {
				$existing = (int) $result->get_error_data();
				return new WP_Error( 'term_exists', "A term named '{$name}' already exists in {$taxonomy->name} (ID {$existing}). Assign it with assign-terms instead." );
			}

			return $result;
		}

		return array( 'term' => $this->format_term( get_term( $result['term_id'], $taxonomy->name ) ) );
	}

	/**
	 * Execute callback: assign terms to a post.
	 *
	 * @param  array $input Ability input.
	 * @return array|WP_Error
	 */
	public function assign_terms( $input = array() ) {
		$post_id = intval( $input['post_id'] ?? 0 );
		$post    = $this->get_allowed_post( $post_id );

		if ( is_wp_error( $post ) ) {
			return $post;
		}

		if ( ! $this->current_user_can_manage_any_post() && get_current_user_id() !== (int) $post->post_author ) {
			return new WP_Error( 'insufficient_permission', 'You do not have permission to edit this post.' );
		}

		$taxonomy = $this->get_editable_taxonomy( $input['taxonomy'] ?? '' );

		if ( is_wp_error( $taxonomy ) ) {
			return $taxonomy;
		}

		if ( ! is_object_in_taxonomy( $post->post_type, $taxonomy->name ) ) {
			return new WP_Error( 'invalid_taxonomy', "The {$taxonomy->name} taxonomy is not registered for the {$post->post_type} post type." );
		}

		$term_ids = array();
		$missing  = array();

		foreach ( (array) ( $input['terms'] ?? array() ) as $value ) {
			$term = $this->find_term( $taxonomy->name, $value );

			if ( $term ) {
				$term_ids[] = $term->term_id;
			} else {
				$missing[] = is_scalar( $value ) ? (string) $value : wp_json_encode( $value );
			}
		}

		// Fail rather than silently assign a partial set.
		if ( $missing ) {
			return new WP_Error( 'terms_not_found', "Terms not found in {$taxonomy->name}: " . implode( ', ', $missing ) . '. Create them with create-term first.' );
		}

		$append = ! isset( $input['append'] ) || ! empty( $input['append'] );
		$result = wp_set_post_terms( $post_id, $term_ids, $taxonomy->name, $append );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$post_terms = wp_get_post_terms( $post_id, $taxonomy->name );

		if ( is_wp_error( $post_terms ) ) {
			return $post_terms;
		}

		$assigned = array();

		foreach ( $post_terms as $term ) {
			$assigned[] = $this->format_term( $term );
		}

		return array(
			'post_id' => $post_id,
			'terms'   => $assigned,
		);
	}

	/**
	 * Look up a taxonomy that MCP may read and write.
	 *
	 * @param  string $taxonomy Taxonomy slug.
	 * @return \WP_Taxonomy|WP_Error
	 */
	private function get_editable_taxonomy( $taxonomy ) {
		$taxonomy = sanitize_key( $taxonomy );
		$object   = get_taxonomy( $taxonomy );

		// show_ui matches what's editable in wp-admin and excludes internal taxonomies like nav_menu and wp_theme.
		if ( ! $object || ! $object->show_ui ) {
			return new WP_Error( 'invalid_taxonomy', "Taxonomy '{$taxonomy}' does not exist or cannot be managed via MCP." );
		}

		return $object;
	}

	/**
	 * Find a term by ID, slug, or name.
	 *
	 * @param  string     $taxonomy Taxonomy slug.
	 * @param  string|int $value    Term ID, slug, or name.
	 * @return \WP_Term|null
	 */
	private function find_term( $taxonomy, $value ) {
		if ( ! is_scalar( $value ) || '' === (string) $value ) {
			return null;
		}

		$term = is_numeric( $value ) ? get_term( intval( $value ), $taxonomy ) : null;

		// Numeric values fall through too, for terms named like "2026".
		if ( ! $term instanceof \WP_Term ) {
			$term = get_term_by( 'slug', (string) $value, $taxonomy ) ?: get_term_by( 'name', (string) $value, $taxonomy );
		}

		return $term instanceof \WP_Term ? $term : null;
	}

	/**
	 * Build a structured term array.
	 *
	 * @param  \WP_Term $term Term object.
	 * @return array
	 */
	private function format_term( $term ) {
		$link = get_term_link( $term );

		return array(
			'id'          => $term->term_id,
			'name'        => $term->name,
			'slug'        => $term->slug,
			'taxonomy'    => $term->taxonomy,
			'description' => $term->description,
			'parent'      => $term->parent,
			'count'       => $term->count,
			'link'        => is_wp_error( $link ) ? null : $link,
		);
	}

	/**
	 * Format a post for summary listing.
	 *
	 * @param  \WP_Post $post Post object.
	 * @return array
	 */
	private function format_post_summary( $post ) {
		return array(
			'id'         => $post->ID,
			'post_type'  => $post->post_type,
			'status'     => $post->post_status,
			'title'      => $post->post_title,
			'slug'       => $post->post_name,
			'date'       => $post->post_date,
			'modified'   => $post->post_modified,
			'author'     => (int) $post->post_author,
			'parent'     => (int) $post->post_parent,
			'menu_order' => (int) $post->menu_order,
			'permalink'  => get_permalink( $post->ID ),
		);
	}

	/**
	 * Format a post with full detail including meta and terms.
	 *
	 * @param  \WP_Post $post Post object.
	 * @return array
	 */
	private function format_post_detail( $post ) {
		$data            = $this->format_post_summary( $post );
		$data['excerpt'] = $post->post_excerpt;
		$data['content'] = $post->post_content;

		// Meta.
		$raw_meta = get_post_meta( $post->ID );
		$meta     = array();
		foreach ( $raw_meta as $key => $values ) {
			$meta[ $key ] = count( $values ) === 1 ? maybe_unserialize( $values[0] ) : array_map( 'maybe_unserialize', $values );
		}
		$data['meta'] = $meta;

		// Taxonomy terms.
		$taxonomies = get_object_taxonomies( $post->post_type );
		$terms      = array();
		foreach ( $taxonomies as $taxonomy ) {
			$post_terms = wp_get_post_terms( $post->ID, $taxonomy );
			if ( ! is_wp_error( $post_terms ) ) {
				$terms[ $taxonomy ] = array_map(
					function ( $term ) {
						return array(
							'id'   => $term->term_id,
							'slug' => $term->slug,
							'name' => $term->name,
						);
					},
					$post_terms
				);
			}
		}
		$data['terms'] = $terms;

		return $data;
	}

	/**
	 * Set taxonomy terms on a post.
	 *
	 * @param  int   $post_id Post ID.
	 * @param  array $terms   Taxonomy => term slugs/IDs map.
	 */
	private function set_post_terms( $post_id, $terms ) {
		foreach ( $terms as $taxonomy => $term_values ) {
			$taxonomy = sanitize_key( $taxonomy );
			if ( ! taxonomy_exists( $taxonomy ) ) {
				continue;
			}
			$term_ids = $this->resolve_term_ids( $taxonomy, (array) $term_values );
			wp_set_post_terms( $post_id, $term_ids, $taxonomy );
		}
	}

	/**
	 * Resolve an array of term IDs, slugs, and/or names to term IDs, skipping unknown terms.
	 *
	 * @param  string $taxonomy    Taxonomy slug.
	 * @param  array  $term_values Mix of term IDs, slugs, and names.
	 * @return int[]
	 */
	private function resolve_term_ids( $taxonomy, $term_values ) {
		$ids = array();
		foreach ( $term_values as $value ) {
			$term = $this->find_term( $taxonomy, $value );
			if ( $term ) {
				$ids[] = $term->term_id;
			}
		}
		return $ids;
	}
}
