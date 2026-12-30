<?php
/**
 * What the MCP abilities refuse, keep and return, for administrators and for each MCP role.
 *
 * @package  WordPressTools
 */

namespace WordPressTools\Tests;

use WordPressTools\Settings\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- One-line inputs keep each check readable.
// phpcs:disable WordPress.WP.EnqueuedResources.NonEnqueuedScript -- Attack strings, never printed.

/**
 * McpTest class
 */
class McpTest {

	/**
	 * An ordinary block, with an ampersand in its text and in a link.
	 */
	const GOOD = '<!-- wp:paragraph --><p>R&amp;D <strong>bold</strong> <a href="https://example.com/?a=1&amp;b=2">x</a></p><!-- /wp:paragraph -->';

	/**
	 * A block a person added, with a script.
	 */
	const PERSON = "<!-- wp:html -->\n<script src=\"https://js.example.com/v2.js\"></script><script>forms.create({a:\"<b>\"});</script>\n<!-- /wp:html -->";

	const SCRIPT = '<script>attack()</script>';

	/**
	 * Post content that would run a script or load another site.
	 */
	const ATTACKS = array(
		'script'                  => '<!-- wp:html --><script>attack()</script><!-- /wp:html -->',
		'event handler'           => '<!-- wp:html --><img src="x" onerror="attack()"><!-- /wp:html -->',
		'handler after a slash'   => '<!-- wp:html --><img/src="x"/onerror=attack()><!-- /wp:html -->',
		'script link'             => '<!-- wp:html --><a href="javascript:attack()">x</a><!-- /wp:html -->',
		'encoded script link'     => '<!-- wp:html --><a href="java&#115;cript&#58;attack()">x</a><!-- /wp:html -->',
		'iframe'                  => '<!-- wp:html --><iframe src="https://evil.example/"></iframe><!-- /wp:html -->',
		'inline SVG'              => '<!-- wp:html --><svg onload=attack()></svg><!-- /wp:html -->',
		'unclosed tag'            => '<!-- wp:html --><script src=//evil.example/x.js <!-- /wp:html -->',
		'block attribute'         => '<!-- wp:acf/hero {"data":{"text":"\u003cscript\u003eattack()\u003c/script\u003e"}} /-->',
		'malformed block comment' => '<!-- wp:x {--><script>attack()</script>} /-->',
		'repeated attribute'      => '<!-- wp:x {"a":"--><script>attack()</script>","a":"x"} /-->',
		'no blocks'               => '<p>Hi</p><script>attack()</script>',
	);

	/**
	 * Values for meta, fields and options that would run a script where a theme prints them.
	 *
	 * @return array
	 */
	protected static function get_bad_values() {
		return array(
			'script'                    => self::SCRIPT,
			'nested'                    => array( 'a' => array( 'b' => '<img src=x onerror=attack()>' ) ),
			'array key'                 => array( self::SCRIPT => 1 ),
			'JSON'                      => wp_json_encode( array( 'h' => self::SCRIPT ), JSON_HEX_TAG ),
			'JSON inside JSON'          => wp_json_encode( array( 'a' => wp_json_encode( array( 'b' => '<svg onload=attack()>' ) ) ) ),
			'JSON key'                  => '{"<script>attack()</script>":1}',
			'JSON nested too deep'      => str_repeat( '[', 600 ) . '"\u003cscript\u003eattack()\u003c/script\u003e"' . str_repeat( ']', 600 ),
			'JSON with a null key'      => '[{"\u0000a":1,"h":"\u003cscript\u003eattack()\u003c/script\u003e"}]',
			'JSON string'               => '"\u003cscript\u003eattack()\u003c/script\u003e"',
			'JSON split over strings'   => '["<img src=x ","onerror=attack()>"]',
			'malformed block comment'   => '<!-- wp:x {--><script>attack()</script>} /-->',
			'repeated block attribute'  => '<!-- wp:x {"a":"--><script>attack()</script>","a":"x"} /-->',
			'script link'               => 'javascript:attack()',
			'script link, broken up'    => " java\nscript:attack()",
			'script link, encoded'      => 'javascript&#58;attack()',
			'script link, named entity' => 'javascript&colon;attack()',
			'script link, no semicolon' => '&#106avascript:attack()',
			'HTML data link'            => 'data:text/html;base64,PHNjcmlwdD4=',
			'tag joined by an address'  => '<<a@b.co>script>attack()</script>',
		);
	}

	/**
	 * Values with nothing wrong in them, which are stored exactly as sent.
	 *
	 * @return array
	 */
	protected static function get_good_values() {
		return array(
			'address with &'   => 'https://example.com/?a=1&b=2',
			'code-like text'   => 'a < b && c > d \u2192',
			'email sender'     => 'Acme & Co <info@acme.com>',
			'two senders'      => 'A <a@acme.com>, B <b.c+d@mail.acme.co.uk>',
			'JSON'             => '{"a":{},"b":[],"n":1,"u":"https:\/\/example.com\/?a=1&b=2","h":"\u003cp\u003eHi\u003c\/p\u003e"}',
			'quoted text'      => '"Hello" he said',
			'markup'           => '<p class="a">Hi <a href="https://example.com/">there</a></p>',
			'JavaScript title' => 'JavaScript: The Basics',
			'image data'       => 'data:image/png;base64,iVBORw0KGgo=',
			'array'            => array( 'a' => 1, 'b' => true, 'c' => array( 'd' => 'e' ) ),
		);
	}

	/**
	 * Run everything.
	 */
	public static function run() {
		if ( ! function_exists( 'wp_get_ability' ) || ! wp_get_ability( '829-tools/get-post' ) ) {
			\WP_CLI::error( 'Turn on Enable MCP in 829 Settings, on WordPress 6.9 or later, to run these tests.' );
		}

		Harness::lift_two_factor();
		Harness::clean_up();

		register_post_type( 'wpt_test_hidden', array( 'public' => false, 'show_ui' => false ) );
		register_post_type( 'wpt_test_shown', array( 'public' => false, 'show_ui' => true ) );
		self::register_fields();

		$tests = array( 'test_administrator', 'test_roles', 'test_existing_markup', 'test_restricted', 'test_values', 'test_media', 'test_menus', 'test_post_types', 'test_options', 'test_acf_options', 'test_landing_pages' );

		try {
			foreach ( $tests as $test ) {
				Harness::be_admin();

				try {
					self::$test();
				} catch ( \Throwable $error ) {
					Harness::check( "$test ran to the end", false, $error->getMessage() );
				}
			}
		} finally {
			Harness::clean_up();
		}
	}

	/**
	 * Fields the tests write.
	 */
	protected static function register_fields() {
		if ( ! function_exists( 'acf_add_local_field_group' ) ) {
			Harness::$skipped[] = 'ACF is not active, so its abilities were not tested.';

			return;
		}

		acf_add_local_field_group(
			array(
				'key'      => 'group_mcptest',
				'title'    => 'WPT Test',
				'location' => array( array( array( 'param' => 'post_type', 'operator' => '==', 'value' => 'page' ) ) ),
				'fields'   => array(
					array( 'key' => 'field_mcptest_text', 'name' => 'mcptest_text', 'label' => 'Text', 'type' => 'textarea' ),
					array(
						'key'        => 'field_mcptest_group',
						'name'       => 'mcptest_group',
						'label'      => 'Group',
						'type'       => 'group',
						'sub_fields' => array( array( 'key' => 'field_mcptest_key', 'name' => 'api_key', 'label' => 'Key', 'type' => 'text' ) ),
					),
				),
			)
		);
	}

	/**
	 * A user who may post unfiltered HTML may do it here too.
	 */
	protected static function test_administrator() {
		$page = Harness::save_post( array( 'post_content' => self::GOOD ) );

		foreach ( self::ATTACKS as $name => $content ) {
			Harness::allowed( "Administrator: update-post saves $name", Harness::run( 'update-post', array( 'id' => $page, 'content' => $content ) ) );
			Harness::same( "Administrator: $name is stored as sent", $content, Harness::stored( $page ) );
		}

		Harness::allowed( 'Administrator: script in meta', Harness::run( 'update-post', array( 'id' => $page, 'meta' => array( 'mcptest' => self::SCRIPT ) ) ) );
		Harness::same( 'Administrator: meta is stored as sent', self::SCRIPT, get_post_meta( $page, 'mcptest', true ) );

		$page   = Harness::save_post( array( 'post_content' => self::PERSON ) );
		$result = Harness::run( 'insert-block', array( 'post_id' => $page, 'block_markup' => self::GOOD ) );

		Harness::check( 'Administrator: a block is inserted beside a script', ! is_wp_error( $result ) && $result['matches_sent'], $result );
		Harness::same( 'Administrator: the script stays', self::PERSON . "\n\n" . self::GOOD, Harness::stored( $page ) );
		Harness::check( 'An ability leaves the capability alone', current_user_can( 'unfiltered_html' ) );
	}

	/**
	 * No MCP role may save unsafe content, and ordinary content is not touched.
	 */
	protected static function test_roles() {
		foreach ( array( '829_mcp_author', '829_mcp_editor', '829_mcp_manager' ) as $role ) {
			Harness::be_role( $role );

			$result = Harness::run( 'create-post', array( 'post_type' => 'page', 'title' => 'WPT Test R&D', 'content' => self::GOOD ) );

			Harness::allowed( "$role: create-post", $result );

			if ( is_wp_error( $result ) ) {
				continue;
			}

			$page = $result['post_id'];

			Harness::same( "$role: ordinary content is stored as sent", self::GOOD, Harness::stored( $page ) );

			foreach ( self::ATTACKS as $name => $content ) {
				Harness::refused( "$role: create-post refuses $name", 'unsafe_markup', Harness::run( 'create-post', array( 'post_type' => 'page', 'title' => 'WPT Test', 'content' => $content ) ) );
				Harness::refused( "$role: update-post refuses $name", 'unsafe_markup', Harness::run( 'update-post', array( 'id' => $page, 'content' => self::GOOD . $content ) ) );
				Harness::check( "$role: insert-block refuses $name", is_wp_error( Harness::run( 'insert-block', array( 'post_id' => $page, 'block_markup' => $content ) ) ) );
			}

			Harness::same( "$role: refused content changes nothing", self::GOOD, Harness::stored( $page ) );

			foreach ( array( 'title', 'excerpt' ) as $field ) {
				Harness::refused( "$role: script in the $field", 'unsafe_markup', Harness::run( 'update-post', array( 'id' => $page, $field => 'WPT Test ' . self::SCRIPT ) ) );
			}

			Harness::refused( "$role: a title tag WordPress would strip", 'unsafe_markup', Harness::run( 'update-post', array( 'id' => $page, 'title' => 'WPT Test<br>two' ) ) );
			Harness::refused( "$role: an attribute WordPress would strip", 'unsafe_markup', Harness::run( 'update-post', array( 'id' => $page, 'content' => '<p itemscope>x</p>' ) ) );

			$embed = "<!-- wp:embed {\"url\":\"https://www.youtube.com/watch?v=abc\",\"type\":\"video\"} -->\n<figure class=\"wp-block-embed\"><div class=\"wp-block-embed__wrapper\">\nhttps://www.youtube.com/watch?v=abc\n</div></figure>\n<!-- /wp:embed -->";
			$about = 'JavaScript: The Basics (2026)';

			Harness::allowed( "$role: a video embed", Harness::run( 'insert-block', array( 'post_id' => $page, 'block_markup' => $embed ) ) );
			Harness::allowed( "$role: writing about JavaScript", Harness::run( 'update-post', array( 'id' => $page, 'content' => $about, 'excerpt' => $about ) ) );
			Harness::same( "$role: that is stored as sent", $about, Harness::stored( $page ) );
		}
	}

	/**
	 * An edit by a role never strips what a person put in the post.
	 */
	protected static function test_existing_markup() {
		$posts = array(
			'script'         => array( 'post_content' => self::GOOD . self::PERSON ),
			'iframe'         => array( 'post_content' => '<!-- wp:html --><iframe src="https://maps.example/"></iframe><!-- /wp:html -->' ),
			'lost attribute' => array( 'post_content' => '<!-- wp:html --><div x-data="menu" itemscope>x</div><!-- /wp:html -->' ),
			'title markup'   => array( 'post_title' => 'WPT Test<br>two' ),
			'excerpt markup' => array( 'post_excerpt' => '<iframe src="https://maps.example/"></iframe>' ),
		);
		$edits = array( 'title' => 'WPT Test new', 'slug' => 'wpt-test-x', 'status' => 'draft', 'excerpt' => 'x', 'menu_order' => 3, 'content' => self::GOOD );

		foreach ( array( '829_mcp_editor', '829_mcp_manager' ) as $role ) {
			foreach ( $posts as $name => $post ) {
				Harness::be_role( $role );

				$page   = Harness::save_post( $post );
				$column = key( $post );

				foreach ( $edits as $field => $value ) {
					Harness::refused( "$role: changing the $field of a post with $name", 'would_lose_markup', Harness::run( 'update-post', array( 'id' => $page, $field => $value ) ) );
				}

				Harness::refused( "$role: insert-block in a post with $name", 'would_lose_markup', Harness::run( 'insert-block', array( 'post_id' => $page, 'block_markup' => self::GOOD ) ) );
				Harness::allowed( "$role: changing only the meta of a post with $name", Harness::run( 'update-post', array( 'id' => $page, 'meta' => array( 'mcptest' => 'x' ) ) ) );
				Harness::same( "$role: $name is still there", $post[ $column ], Harness::stored( $page, $column ) );
			}
		}
	}

	/**
	 * With wpt_mcp_restrict_html, an administrator's agent is held to the same rule.
	 */
	protected static function test_restricted() {
		add_filter( 'wpt_mcp_restrict_html', '__return_true' );

		$page = Harness::save_post( array( 'post_content' => self::GOOD . "\n\n" . self::PERSON ) );
		$new  = str_replace( 'bold', 'changed', self::GOOD ) . "\n\n" . self::PERSON;

		foreach ( self::ATTACKS as $name => $content ) {
			Harness::refused( "Restricted: update-post refuses $name", 'unsafe_markup', Harness::run( 'update-post', array( 'id' => $page, 'content' => $content ) ) );
		}

		Harness::allowed( 'Restricted: a block sent back unchanged', Harness::run( 'update-post', array( 'id' => $page, 'content' => $new ) ) );
		Harness::same( 'Restricted: its script is kept', $new, Harness::stored( $page ) );
		Harness::refused( 'Restricted: the script can\'t be edited', 'unsafe_markup', Harness::run( 'update-post', array( 'id' => $page, 'content' => str_replace( 'forms.create', 'attack', $new ) ) ) );
		Harness::check( 'Restricted: a block hidden in an attribute', is_wp_error( Harness::run( 'update-post', array( 'id' => $page, 'content' => $new . '<p title="' . self::ATTACKS['script'] . '">' ) ) ) );
		Harness::allowed( 'Restricted: insert-block beside a script', Harness::run( 'insert-block', array( 'post_id' => $page, 'block_markup' => self::GOOD ) ) );
		Harness::same( 'Restricted: the script stays', $new . "\n\n" . self::GOOD, Harness::stored( $page ) );
		Harness::check( 'Restricted: an HTML upload', is_wp_error( self::upload( 'wpt-test.html', '<html></html>' ) ) );
		Harness::refused( 'Restricted: script in an option', 'unsafe_markup', Harness::run( 'update-option', array( 'name' => 'mcptest_a', 'value' => self::SCRIPT ) ) );

		remove_filter( 'wpt_mcp_restrict_html', '__return_true' );

		Harness::be_role( '829_mcp_author' );
		add_filter( 'wpt_mcp_restrict_html', '__return_false' );
		Harness::refused( 'The filter can\'t give a role more than it has', 'unsafe_markup', Harness::run( 'create-post', array( 'title' => 'WPT Test', 'content' => self::SCRIPT ) ) );
		remove_filter( 'wpt_mcp_restrict_html', '__return_false' );
	}

	/**
	 * Meta, ACF fields and options, which WordPress does not filter.
	 */
	protected static function test_values() {
		Harness::be_role( '829_mcp_manager' );

		$page    = Harness::save_post( array( 'post_content' => self::GOOD ) );
		$has_acf = function_exists( 'acf_add_local_field_group' );

		foreach ( self::get_bad_values() as $name => $value ) {
			Harness::refused( "Meta: $name", 'unsafe_markup', Harness::run( 'update-post', array( 'id' => $page, 'meta' => array( 'mcptest' => $value ) ) ) );
			Harness::same( "Meta: $name is not stored", '', get_post_meta( $page, 'mcptest', true ) );
			Harness::refused( "create-option: $name", 'unsafe_markup', Harness::run( 'create-option', array( 'name' => 'mcptest_bad', 'value' => $value ) ) );
			Harness::refused( "update-option: $name", 'unsafe_markup', Harness::run( 'update-option', array( 'name' => 'mcptest_bad', 'value' => $value ) ) );
			Harness::same( "Option: $name is not stored", null, get_option( 'mcptest_bad', null ) );

			if ( $has_acf ) {
				Harness::refused( "ACF field: $name", 'unsafe_markup', Harness::run( 'update-acf-fields', array( 'post_id' => $page, 'fields' => array( 'field_mcptest_text' => $value ) ) ) );
				Harness::refused( "ACF options page: $name", 'unsafe_markup', Harness::run( 'update-acf-fields', array( 'post_id' => 'options', 'fields' => array( 'field_mcptest_text' => $value ) ) ) );
			}
		}

		foreach ( self::get_good_values() as $name => $value ) {
			Harness::allowed( "Meta takes $name", Harness::run( 'update-post', array( 'id' => $page, 'meta' => array( 'mcptest' => $value ) ) ) );
			Harness::same( "Meta: $name is stored as sent", $value, get_post_meta( $page, 'mcptest', true ) );
			Harness::run( 'update-option', array( 'name' => 'mcptest_good', 'value' => $value ) );
			Harness::same( "Option: $name is stored as sent", $value, get_option( 'mcptest_good' ) );
		}

		// Markup in JSON may be written again, and still says the same.
		$json = '{"a":"<p class=\"x\">Hi<\/p>","b":{},"c":[]}';

		Harness::run( 'update-option', array( 'name' => 'mcptest_good', 'value' => $json ) );
		Harness::check( 'Markup in JSON is kept', json_decode( $json ) == json_decode( get_option( 'mcptest_good' ) ), get_option( 'mcptest_good' ) ); // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual -- Objects of equal content.

		// PHP reads only the last of a repeated key, so the first is dropped rather than refused.
		Harness::run( 'update-option', array( 'name' => 'mcptest_good', 'value' => '{"a":"<script>attack()</script>","a":"x"}' ) );
		Harness::same( 'A script under a repeated JSON key is not stored', '{"a":"x"}', get_option( 'mcptest_good' ) );

		// What a person saved is kept when the agent sends the rest back changed.
		$theme = array( 'head' => self::SCRIPT, 'color' => 'red', '<script src="/a.js"></script>' => 1 );

		update_option( 'mcptest_theme', $theme );

		$theme['color'] = 'blue';

		Harness::allowed( 'An option that already holds a script can be changed', Harness::run( 'update-option', array( 'name' => 'mcptest_theme', 'value' => $theme ) ) );
		Harness::same( 'Its script is kept', $theme, get_option( 'mcptest_theme' ) );

		$count = count( get_posts( array( 'post_type' => 'page', 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids' ) ) );

		Harness::run( 'create-post', array( 'post_type' => 'page', 'title' => 'WPT Test', 'meta' => array( 'mcptest' => self::SCRIPT ) ) );
		Harness::same( 'Refused meta leaves no half-made post', $count, count( get_posts( array( 'post_type' => 'page', 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids' ) ) ) );
	}

	/**
	 * Upload a file through the ability.
	 *
	 * @param  string $filename File name.
	 * @param  string $data     Contents.
	 * @param  array  $more     More input.
	 * @return mixed
	 */
	protected static function upload( $filename, $data, $more = array() ) {
		return Harness::run( 'upload-media', array( 'filename' => $filename, 'title' => 'WPT Test', 'data' => base64_encode( $data ) ) + $more ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- How the ability takes a file.
	}

	/**
	 * Uploads.
	 */
	protected static function test_media() {
		ob_start();
		imagepng( imagecreatetruecolor( 20, 20 ) );

		$image = ob_get_clean();

		foreach ( array( '829_mcp_author', '829_mcp_manager' ) as $role ) {
			Harness::be_role( $role );

			Harness::check( "$role: an HTML upload", is_wp_error( self::upload( 'wpt-test.html', '<html></html>' ) ) );
			Harness::check( "$role: a JavaScript upload", is_wp_error( self::upload( 'wpt-test.js', 'attack()' ) ) );
			Harness::refused( "$role: script in a caption", 'unsafe_markup', self::upload( 'wpt-test.png', $image, array( 'alt' => 'x', 'caption' => self::SCRIPT ) ) );
			Harness::allowed( "$role: an ordinary image", self::upload( 'wpt-test.png', $image, array( 'alt' => 'x', 'caption' => 'Fine & <em>ok</em>' ) ) );
		}
	}

	/**
	 * A menu's items, as stored.
	 *
	 * @param  int $menu_id Menu ID.
	 * @return array[]
	 */
	protected static function get_items( $menu_id ) {
		$items = array();

		foreach ( wp_get_nav_menu_items( $menu_id ) as $item ) {
			$items[] = array( $item->ID, $item->post_title, trim( $item->post_content ), $item->url, (int) $item->menu_item_parent, array_values( array_filter( $item->classes ) ), $item->xfn );
		}

		return $items;
	}

	/**
	 * Menus: a menu sent back as it was read is the same menu.
	 */
	protected static function test_menus() {
		$menu_id = wp_create_nav_menu( 'WPT Test Menu' );
		$linked  = Harness::save_post( array( 'post_title' => 'WPT Test Linked', 'post_status' => 'publish' ) );
		$first   = wp_update_nav_menu_item( $menu_id, 0, array( 'menu-item-title' => 'One', 'menu-item-url' => 'https://example.com/?a=1&b=2', 'menu-item-classes' => 'big red', 'menu-item-xfn' => 'nofollow', 'menu-item-status' => 'publish' ) );

		wp_update_nav_menu_item( $menu_id, 0, array( 'menu-item-title' => 'Two', 'menu-item-url' => '/two', 'menu-item-parent-id' => $first, 'menu-item-status' => 'publish' ) );
		wp_update_nav_menu_item( $menu_id, 0, array( 'menu-item-type' => 'post_type', 'menu-item-object' => 'page', 'menu-item-object-id' => $linked, 'menu-item-status' => 'publish' ) );
		update_post_meta( $first, 'mcptest', 'kept' );

		$before = self::get_items( $menu_id );
		$items  = Harness::run( 'get-menu', array( 'id' => $menu_id ) )['menu']['items'];

		foreach ( array( 'administrator', '829_mcp_manager' ) as $role ) {
			if ( 'administrator' !== $role ) {
				Harness::be_role( $role );
			}

			Harness::allowed( "$role: update-menu takes what get-menu gives", Harness::run( 'update-menu', array( 'id' => $menu_id, 'items' => $items ) ) );
			Harness::same( "$role: the menu is the same", $before, self::get_items( $menu_id ) );
			Harness::same( "$role: a custom field of an item is kept", 'kept', get_post_meta( $first, 'mcptest', true ) );
		}

		// As a manager from here on.
		$ids = array();

		foreach ( $items as $item ) {
			$ids[] = array( 'id' => $item['id'] );
		}

		Harness::allowed( 'update-menu takes items by ID alone', Harness::run( 'update-menu', array( 'id' => $menu_id, 'items' => $ids ) ) );
		Harness::same( 'Items sent by ID alone stay as they are', $before, self::get_items( $menu_id ) );

		$bad = $items;

		$bad[1]['title'] = 'Two ' . self::SCRIPT;

		Harness::refused( 'Script in a menu item', 'unsafe_markup', Harness::run( 'update-menu', array( 'id' => $menu_id, 'items' => $bad ) ) );
		Harness::refused( 'Script in a new menu', 'unsafe_markup', Harness::run( 'create-menu', array( 'name' => 'WPT Test Bad', 'items' => $bad ) ) );
		Harness::same( 'A refused menu is not made', false, wp_get_nav_menu_object( 'WPT Test Bad' ) );
		Harness::same( 'A refused update changes nothing', $before, self::get_items( $menu_id ) );

		// A copy in another menu keeps its shape.
		$copy = Harness::run( 'create-menu', array( 'name' => 'WPT Test Copy', 'items' => $items ) );

		Harness::allowed( 'create-menu takes what get-menu gives', $copy );

		if ( ! is_wp_error( $copy ) ) {
			$copied = self::get_items( $copy['menu_id'] );

			Harness::same( 'A copied submenu stays under its parent', $copied[0][0], $copied[1][4] );
			Harness::same( 'The menu it was copied from is the same', $before, self::get_items( $menu_id ) );
		}

		Harness::run( 'update-menu', array( 'id' => $menu_id, 'items' => array( $items[0], array( 'title' => 'New', 'url' => '/new' ) ) ) );

		$after = self::get_items( $menu_id );

		Harness::same( 'Items left out are deleted, and new ones added', array( 'One', 'New' ), array_column( $after, 1 ) );
		Harness::same( 'The item sent with its ID is the same one', $first, $after[0][0] );

		// Markup WordPress would strip from a role's save.
		kses_remove_filters();
		wp_update_nav_menu_item( $menu_id, $first, array( 'menu-item-title' => 'One<br>', 'menu-item-description' => '<iframe src="https://maps.example/"></iframe>', 'menu-item-url' => '/', 'menu-item-position' => 1, 'menu-item-status' => 'publish' ) );
		kses_init();

		$before = self::get_items( $menu_id );
		$items  = Harness::run( 'get-menu', array( 'id' => $menu_id ) )['menu']['items'];

		Harness::same( 'get-menu gives a description whole', '<iframe src="https://maps.example/"></iframe>', $items[0]['description'] );
		Harness::refused( 'A role can\'t strip a person\'s menu item', 'unsafe_markup', Harness::run( 'update-menu', array( 'id' => $menu_id, 'items' => $items ) ) );
		Harness::same( 'The menu item is still there', $before, self::get_items( $menu_id ) );

		if ( function_exists( 'acf_add_local_field_group' ) ) {
			Harness::allowed( 'ACF fields of a menu item can be changed', Harness::run( 'update-acf-fields', array( 'post_id' => $first, 'fields' => array( 'field_mcptest_text' => 'star' ) ) ) );
			Harness::same( 'And read', 'star', Harness::run( 'get-acf-fields', array( 'post_id' => $first ) )['fields']['mcptest_text'] ?? null );
		}

		Harness::refused( 'A menu item is no post for the post abilities', 'blocked_post_type', Harness::run( 'get-post', array( 'id' => $first ) ) );
	}

	/**
	 * Internal post types are out of reach.
	 */
	protected static function test_post_types() {
		$hidden = Harness::save_post( array( 'post_type' => 'wpt_test_hidden', 'post_content' => 'secret' ) );
		$shown  = Harness::save_post( array( 'post_type' => 'wpt_test_shown' ) );
		$page   = Harness::save_post( array( 'post_content' => self::GOOD, 'post_status' => 'private' ) );
		$calls  = array(
			'get-post'     => array( 'id' => $hidden ),
			'list-posts'   => array( 'post_type' => 'wpt_test_hidden' ),
			'update-post'  => array( 'id' => $hidden, 'title' => 'WPT Test new' ),
			'insert-block' => array( 'post_id' => $hidden, 'block_markup' => self::GOOD ),
			'assign-terms' => array( 'post_id' => $hidden, 'taxonomy' => 'category', 'terms' => array() ),
			'create-post'  => array( 'post_type' => 'wpt_test_hidden', 'title' => 'WPT Test' ),
			'delete-post'  => array( 'id' => $hidden, 'force' => true ),
		);

		if ( function_exists( 'acf_add_local_field_group' ) ) {
			$calls['get-acf-fields']    = array( 'post_id' => $hidden );
			$calls['update-acf-fields'] = array( 'post_id' => $hidden, 'fields' => array( 'field_mcptest_text' => 'x' ) );
		}

		foreach ( array( 'administrator', '829_mcp_manager' ) as $role ) {
			if ( 'administrator' !== $role ) {
				Harness::be_role( $role );
			}

			foreach ( $calls as $name => $input ) {
				Harness::refused( "$role: $name on an internal post type", 'blocked_post_type', Harness::run( $name, $input ) );
			}

			Harness::allowed( "$role: get-post on a type with an admin screen", Harness::run( 'get-post', array( 'id' => $shown ) ) );
			Harness::allowed( "$role: get-post on a private page", Harness::run( 'get-post', array( 'id' => $page ) ) );
			Harness::allowed( "$role: update-post on a private page", Harness::run( 'update-post', array( 'id' => $page, 'title' => "WPT Test $role" ) ) );
		}

		Harness::refused( 'create-post with a type that does not exist', 'blocked_post_type', Harness::run( 'create-post', array( 'post_type' => 'wpt_test_none', 'title' => 'WPT Test' ) ) );
		Harness::check( 'The internal post is untouched', 'secret' === Harness::stored( $hidden ) && 'WPT Test' === Harness::stored( $hidden, 'post_title' ) );

		$revision = wp_save_post_revision( $page );
		$revision = $revision ? $revision : key( wp_get_post_revisions( $page ) );

		if ( $revision ) {
			Harness::allowed( 'A revision can be read where its post can', Harness::run( 'get-post', array( 'id' => $revision ) ) );
			Harness::refused( 'A revision can\'t be changed', 'blocked_post_type', Harness::run( 'update-post', array( 'id' => $revision, 'title' => 'x' ) ) );
		}

		$swap = function ( $allowed, $type ) {
			return 'wpt_test_shown' === $type ? false : ( 'wpt_test_hidden' === $type ? true : $allowed );
		};

		add_filter( 'wpt_mcp_post_type_allowed', $swap, 10, 2 );
		Harness::refused( 'The filter closes a type', 'blocked_post_type', Harness::run( 'get-post', array( 'id' => $shown ) ) );
		Harness::allowed( 'The filter opens a type', Harness::run( 'get-post', array( 'id' => $hidden ) ) );
		remove_filter( 'wpt_mcp_post_type_allowed', $swap, 10 );

		add_filter( 'wpt_mcp_post_type_allowed', '__return_false' );
		Harness::refused( 'list-posts with "any" when every type is closed', 'blocked_post_type', Harness::run( 'list-posts', array( 'post_type' => 'any' ) ) );
		remove_filter( 'wpt_mcp_post_type_allowed', '__return_false' );
		Harness::allowed( 'list-posts with "any"', Harness::run( 'list-posts', array( 'post_type' => 'any', 'per_page' => 1 ) ) );
	}

	/**
	 * Protected options, however their names are written.
	 */
	protected static function test_options() {
		global $wpdb;

		$site_url = get_option( 'siteurl' );
		$built_in = array( 'siteurl', 'SiteURL', ' siteurl ', 'sitéurl', "site\x01url", $wpdb->get_blog_prefix() . 'user_roles', strtoupper( $wpdb->get_blog_prefix() . 'user_roles' ), 'theme_mods_x', 'Theme_Mods_x', 'alloptions', 'AllOptions', 'notoptions', 'wpt_dashboard_api_key', 'wpt_mcp_search_options_x' );

		foreach ( array( 'administrator', '829_mcp_manager' ) as $role ) {
			if ( 'administrator' !== $role ) {
				Harness::be_role( $role );
			}

			foreach ( $built_in as $name ) {
				Harness::refused( "$role: get-option " . wp_json_encode( $name ), 'blocked', Harness::run( 'get-option', array( 'name' => $name ) ) );

				// With the value it has, so a broken rule does the site no harm.
				$value = false === stripos( $name, 'options' ) ? get_option( $name, null ) : null;

				if ( null !== $value ) {
					Harness::refused( "$role: update-option " . wp_json_encode( $name ), 'blocked', Harness::run( 'update-option', array( 'name' => $name, 'value' => $value ) ) );
				}
			}

			// The rule for the 829 Settings screen. Read only: these are the site's own settings.
			$result = Harness::run( 'get-option', array( 'name' => 'wpt_settings' ) );

			Harness::same( "$role: 829 settings follow access to their screen", Settings::instance()->can_access_settings(), ! is_wp_error( $result ) || 'blocked' !== $result->get_error_code() );
		}

		Harness::check( 'An MCP manager has no access to 829 settings', ! Settings::instance()->can_access_settings() );
		Harness::same( 'The site URL is untouched', $site_url, get_option( 'siteurl' ) );

		foreach ( array( 'theme_mods_', 'user_roles', 'wpt_' ) as $search ) {
			$names = wp_list_pluck( Harness::run( 'search-options', array( 'search' => $search, 'per_page' => 200 ) )['options'], 'name' );
			$found = array_filter(
				$names,
				function ( $name ) use ( $wpdb ) {
					return 0 === strpos( $name, 'theme_mods_' ) || 0 === strpos( $name, 'wpt_' ) || $wpdb->get_blog_prefix() . 'user_roles' === $name;
				}
			);

			Harness::same( "search-options for $search leaves protected names out", array(), array_values( $found ) );
		}

		update_option( 'mcptest_held', 'person', true );
		update_option( 'mcptest_pre_x', 'person', true );

		$names    = function () {
			return array( 'mcptest_held' );
		};
		$prefixes = function () {
			return array( 'mcptest_pre_', '' );
		};

		add_filter( 'wpt_mcp_blocked_options', $names );
		add_filter( 'wpt_mcp_blocked_option_prefixes', $prefixes );

		foreach ( array( 'mcptest_held', 'McpTest_Held', 'mcptest_hèld', 'mcptest_pre_x', 'MCPTEST_pre_X' ) as $name ) {
			foreach ( array( 'get-option', 'create-option', 'update-option', 'delete-option' ) as $ability ) {
				Harness::refused( "$ability on a plugin's option $name", 'blocked', Harness::run( $ability, array( 'name' => $name ) + ( in_array( $ability, array( 'create-option', 'update-option' ), true ) ? array( 'value' => 'agent' ) : array() ) ) );
			}
		}

		$found = wp_list_pluck( Harness::run( 'search-options', array( 'search' => 'mcptest_' ) )['options'], 'name' );

		Harness::same( 'search-options leaves a plugin\'s names out', array(), array_values( array_intersect( array( 'mcptest_held', 'mcptest_pre_x' ), $found ) ) );
		Harness::same( 'A plugin\'s options are untouched', array( 'person', 'person' ), array( get_option( 'mcptest_held' ), get_option( 'mcptest_pre_x' ) ) );
		Harness::allowed( 'An empty prefix does not block everything', Harness::run( 'get-option', array( 'name' => 'blogname' ) ) );
		remove_filter( 'wpt_mcp_blocked_options', $names );
		remove_filter( 'wpt_mcp_blocked_option_prefixes', $prefixes );
	}

	/**
	 * Protected options reached through an ACF options page.
	 */
	protected static function test_acf_options() {
		if ( ! function_exists( 'acf_add_local_field_group' ) ) {
			return;
		}

		update_field( 'field_mcptest_text', 'person', 'options' );
		update_field( 'field_mcptest_group', array( 'field_mcptest_key' => 'person' ), 'options' );
		Harness::be_role( '829_mcp_manager' );

		$rules = array(
			array( 'wpt_mcp_blocked_options', 'options_mcptest_text', 'mcptest_text', 'person' ),
			array( 'wpt_mcp_blocked_options', 'options_mcptest_group_api_key', 'mcptest_group', array( 'api_key' => 'agent' ) ),
			array( 'wpt_mcp_blocked_option_prefixes', 'options_mcptest_group_', 'mcptest_group', array( 'api_key' => 'agent' ) ),
			array( 'wpt_mcp_blocked_option_prefixes', 'options_mcptest_group_api_', 'mcptest_group', array( 'api_key' => 'agent' ) ),
		);

		foreach ( $rules as list( $hook, $blocked, $field, $value ) ) {
			$rule = function () use ( $blocked ) {
				return array( $blocked );
			};

			Harness::check( "$field can be read with no rule", array_key_exists( $field, Harness::run( 'get-acf-fields', array( 'post_id' => 'options' ) )['fields'] ) );
			add_filter( $hook, $rule );
			Harness::check( "$hook $blocked: $field is not read", ! array_key_exists( $field, Harness::run( 'get-acf-fields', array( 'post_id' => 'options' ) )['fields'] ) );

			foreach ( array( $field, str_replace( 'mcptest_', 'field_mcptest_', $field ) ) as $key ) {
				Harness::refused( "$hook $blocked: $key is not written", 'blocked', Harness::run( 'update-acf-fields', array( 'post_id' => 'options', 'fields' => array( $key => $value ) ) ) );
			}

			remove_filter( $hook, $rule );
		}

		Harness::same( 'The fields are untouched', array( 'person', 'person' ), array( get_option( 'options_mcptest_text' ), get_option( 'options_mcptest_group_api_key' ) ) );
	}

	/**
	 * Working beside the 829 Landing Pages plugin.
	 */
	protected static function test_landing_pages() {
		if ( ! post_type_exists( 'lp829_page' ) || ! class_exists( '\LandingPages829\Theme\Detector' ) ) {
			Harness::$skipped[] = '829 Landing Pages is not active, so working beside it was not tested.';

			return;
		}

		$settings = get_option( 'lp829_settings' );
		$rule     = function () {
			return array( 'lp829_' );
		};

		add_filter( 'wpt_mcp_blocked_option_prefixes', $rule );
		Harness::refused( 'Landing page settings can be protected', 'blocked', Harness::run( 'update-option', array( 'name' => 'lp829_settings', 'value' => $settings ) ) );
		remove_filter( 'wpt_mcp_blocked_option_prefixes', $rule );
		Harness::same( 'Landing page settings are untouched', $settings, get_option( 'lp829_settings' ) );
		Harness::check( 'Saved embeds are not listed', is_wp_error( Harness::run( 'list-posts', array( 'post_type' => 'lp829_embed' ) ) ) );

		$template = \LandingPages829\Theme\Detector::instance()->get_adapter()->get_starter_template();
		$template = is_array( $template ) ? (string) ( $template['content'] ?? reset( $template ) ) : (string) $template;

		foreach ( array( 'administrator', '829_mcp_editor' ) as $role ) {
			if ( 'administrator' !== $role ) {
				Harness::be_role( $role );
			}

			$result = Harness::run( 'create-post', array( 'post_type' => 'lp829_page', 'title' => 'WPT Test Landing', 'content' => $template ) );

			Harness::allowed( "$role: a page from the starter template", $result );

			if ( ! is_wp_error( $result ) ) {
				Harness::allowed( "$role: it can be read", Harness::run( 'get-post', array( 'id' => $result['post_id'] ) ) );
				Harness::run( 'update-post', array( 'id' => $result['post_id'], 'content' => $template . self::ATTACKS['script'] ) );

				$stored = Harness::stored( $result['post_id'] );

				Harness::check( "$role: a landing page takes no script", false === stripos( $stored, '<script' ), substr( $stored, -300 ) );
			}
		}
	}
}
