<?php
/**
 * Makes Rank Math's archive titles and descriptions translatable with Polylang.
 *
 * @package McpAdapter
 */

declare( strict_types=1 );

namespace WP\MCP\Abilities\Support;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

/**
 * Class - RankMathPolylangStrings
 *
 * Rank Math keeps the SEO title and description of each post type archive
 * (/offer/, /room/) in one option, `rank-math-options-titles`, under keys such
 * as `pt_offer_archive_title`. Polylang does not know them, so a multilingual
 * site shows the main language's text on every language's archive and the
 * strings cannot be set with polylang-set-string-translations.
 *
 * This registers those values as Polylang strings (group "Rank Math"), so they
 * appear in Languages > Translations and in polylang-list-strings, and on the
 * front end returns the current language's translation in their place.
 */
final class RankMathPolylangStrings {

	private const OPTION = 'rank-math-options-titles';
	private const GROUP  = 'Rank Math';
	private const KEYS   = '/^pt_[a-z0-9_-]+_archive_(title|description)$/';

	/**
	 * Adds the hooks. Nothing happens unless Polylang and Rank Math are both active.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'init', array( self::class, 'register_strings' ), 30 );
		add_filter( 'option_' . self::OPTION, array( self::class, 'translate' ) );
	}

	/**
	 * The archive title and description values, by key.
	 *
	 * @param mixed $opts The option value.
	 *
	 * @return array<string, string>
	 */
	private static function values( $opts ): array {
		$out = array();
		if ( ! is_array( $opts ) ) {
			return $out;
		}
		foreach ( $opts as $key => $value ) {
			if ( is_string( $key ) && is_string( $value ) && '' !== trim( $value ) && preg_match( self::KEYS, $key ) ) {
				$out[ $key ] = $value;
			}
		}
		return $out;
	}

	/**
	 * Registers each archive title and description with Polylang.
	 *
	 * @return void
	 */
	public static function register_strings(): void {
		if ( ! function_exists( 'pll_register_string' ) ) {
			return;
		}
		remove_filter( 'option_' . self::OPTION, array( self::class, 'translate' ) );
		$values = self::values( get_option( self::OPTION ) );
		add_filter( 'option_' . self::OPTION, array( self::class, 'translate' ) );
		foreach ( $values as $key => $value ) {
			pll_register_string( $key, $value, self::GROUP, false !== strpos( $key, 'description' ) );
		}
	}

	/**
	 * On the front end, the current language's translation of each archive title and description.
	 *
	 * @param mixed $opts The option value.
	 *
	 * @return mixed The option, translated.
	 */
	public static function translate( $opts ) {
		if ( is_admin() || ! function_exists( 'pll__' ) || ! is_array( $opts ) ) {
			return $opts;
		}
		foreach ( self::values( $opts ) as $key => $value ) {
			$opts[ $key ] = pll__( $value );
		}
		return $opts;
	}
}
