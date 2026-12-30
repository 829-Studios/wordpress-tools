<?php
/**
 * Counts checks, runs abilities as different users, and cleans up after the tests.
 *
 * @package  WordPressTools
 */

namespace WordPressTools\Tests;

use WordPressTools\Authentication\TwoFactor;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Harness class
 */
class Harness {

	const LOGIN = 'wpt-test-mcp';

	/**
	 * How many checks passed.
	 *
	 * @var int
	 */
	public static $passed = 0;

	/**
	 * What failed.
	 *
	 * @var string[]
	 */
	public static $failures = array();

	/**
	 * What could not be tested on this site.
	 *
	 * @var string[]
	 */
	public static $skipped = array();

	/**
	 * Record one check.
	 *
	 * @param string $label  What was checked.
	 * @param bool   $passed Whether it held.
	 * @param mixed  $detail What to show when it did not.
	 */
	public static function check( $label, $passed, $detail = '' ) {
		if ( $passed ) {
			++self::$passed;

			return;
		}

		if ( is_wp_error( $detail ) ) {
			$detail = $detail->get_error_code() . ': ' . $detail->get_error_message();
		}

		self::$failures[] = $label . "\n      " . substr( is_string( $detail ) ? $detail : (string) wp_json_encode( $detail ), 0, 500 );
	}

	/**
	 * Check two values are the same.
	 *
	 * @param string $label    What was checked.
	 * @param mixed  $expected What it should be.
	 * @param mixed  $actual   What it is.
	 */
	public static function same( $label, $expected, $actual ) {
		self::check( $label, $expected === $actual, 'expected ' . wp_json_encode( $expected ) . ' but got ' . wp_json_encode( $actual ) );
	}

	/**
	 * Check an ability was refused, with the given error.
	 *
	 * @param string $label  What was checked.
	 * @param string $code   Error code.
	 * @param mixed  $result What the ability returned.
	 */
	public static function refused( $label, $code, $result ) {
		// What it returned may be a protected value.
		self::check( $label, is_wp_error( $result ) && $code === $result->get_error_code(), is_wp_error( $result ) ? $result : 'It was not refused.' );
	}

	/**
	 * Check an ability was not refused.
	 *
	 * @param string $label  What was checked.
	 * @param mixed  $result What the ability returned.
	 */
	public static function allowed( $label, $result ) {
		self::check( $label, ! is_wp_error( $result ), $result );
	}

	/**
	 * Run one of the plugin's abilities.
	 *
	 * @param  string $name  Ability name, without its namespace.
	 * @param  array  $input Input.
	 * @return mixed
	 */
	public static function run( $name, $input = array() ) {
		$result = wp_get_ability( '829-tools/' . $name )->execute( $input );

		// The landing pages plugin stays on guard for the rest of a request, and the tests are many in one.
		if ( class_exists( '\LandingPages829\Content\Guard' ) ) {
			foreach ( array( 'depth', 'abilities' ) as $property ) {
				$property = new \ReflectionProperty( '\LandingPages829\Content\Guard', $property );

				$property->setAccessible( true );
				$property->setValue( \LandingPages829\Content\Guard::instance(), 0 );
			}
		}

		return $result;
	}

	/**
	 * Act as an administrator who may post unfiltered HTML.
	 */
	public static function be_admin() {
		foreach ( get_users( array( 'role' => 'administrator' ) ) as $user ) {
			if ( user_can( $user, 'unfiltered_html' ) ) {
				wp_set_current_user( $user->ID );

				return;
			}
		}

		\WP_CLI::error( 'No administrator here may post unfiltered HTML.' );
	}

	/**
	 * Act as an MCP role.
	 *
	 * @param string $role Role slug.
	 */
	public static function be_role( $role ) {
		$user    = get_user_by( 'login', self::LOGIN );
		$user_id = $user ? $user->ID : wp_insert_user(
			array(
				'user_login' => self::LOGIN,
				'user_pass'  => wp_generate_password( 32 ),
				'user_email' => self::LOGIN . '@example.test',
			)
		);

		wp_set_current_user( $user_id );
		wp_get_current_user()->set_role( $role );
	}

	/**
	 * Lift the two-factor rule, for this process only. It takes every capability from a user without it.
	 */
	public static function lift_two_factor() {
		remove_filter( 'map_meta_cap', array( TwoFactor::instance(), 'restrict_capabilities_without_2fa' ), 10 );
	}

	/**
	 * Save a post as a person who may post anything.
	 *
	 * @param  array $post Post fields.
	 * @return int
	 */
	public static function save_post( $post ) {
		kses_remove_filters();

		$post_id = wp_insert_post(
			wp_slash(
				array_merge(
					array(
						'post_type'   => 'page',
						'post_title'  => 'WPT Test',
						'post_status' => 'draft',
						'post_author' => get_current_user_id(),
					),
					$post
				)
			)
		);

		kses_init();

		return $post_id;
	}

	/**
	 * A post's column, as stored.
	 *
	 * @param  int    $post_id Post ID.
	 * @param  string $column  Column.
	 * @return string
	 */
	public static function stored( $post_id, $column = 'post_content' ) {
		clean_post_cache( $post_id );

		return get_post( $post_id )->$column;
	}

	/**
	 * Delete everything the tests make.
	 */
	public static function clean_up() {
		global $wpdb;

		self::be_admin();

		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Tests only: no API finds posts of every type, or options by prefix.
		foreach ( $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_title LIKE 'WPT Test%'" ) as $post_id ) {
			if ( 'attachment' === get_post_type( (int) $post_id ) ) {
				wp_delete_attachment( (int) $post_id, true );
			} else {
				wp_delete_post( (int) $post_id, true );
			}
		}

		foreach ( $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE '%mcptest\_%'" ) as $name ) {
			delete_option( $name );
		}
		// phpcs:enable

		foreach ( wp_get_nav_menus() as $menu ) {
			if ( 0 === strpos( $menu->name, 'WPT Test' ) ) {
				wp_delete_nav_menu( $menu->term_id );
			}
		}

		$user = get_user_by( 'login', self::LOGIN );

		if ( $user ) {
			require_once ABSPATH . 'wp-admin/includes/user.php';

			wp_delete_user( $user->ID );
		}
	}
}
