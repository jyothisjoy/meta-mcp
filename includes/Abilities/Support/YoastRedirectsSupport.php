<?php
/**
 * Yoast SEO Premium redirect manager integration helpers.
 *
 * @package McpAdapter
 */

declare( strict_types=1 );

namespace WP\MCP\Abilities\Support;

use WP_Error;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

/**
 * Class - YoastRedirectsSupport
 *
 * The redirect backend for sites that keep their redirects in Yoast SEO
 * Premium (Yoast SEO → Redirects). Free Yoast SEO has no redirect manager.
 *
 * Writes go through Yoast's own `WPSEO_Redirect_Manager`, the class its
 * Redirects screen uses, so the stored list, its per-format copies and the
 * .htaccess / nginx export Yoast may keep are all updated together. Reads come
 * from the option Yoast keeps every redirect in ("wpseo-premium-redirects-base":
 * origin, url, type, format).
 *
 * Yoast redirects have no numeric id, no hit count and cannot be disabled. So
 * that update and delete work the same as for the other providers, each rule
 * gets an id derived from its format and source: it stays the same while the
 * source does, and changes when the source changes.
 */
final class YoastRedirectsSupport {

	/**
	 * Status codes Yoast supports.
	 */
	public const CODES = array( 301, 302, 307, 410, 451 );

	/**
	 * Codes that take no target.
	 */
	private const NO_TARGET = array( 410, 451 );

	/**
	 * The option holding every redirect.
	 */
	private const OPTION = 'wpseo-premium-redirects-base';

	/**
	 * Provider name.
	 *
	 * @return string The name.
	 */
	public static function provider(): string {
		return 'yoast';
	}

	/**
	 * Whether Yoast SEO Premium's redirect manager can be used.
	 *
	 * @return bool True when its classes are loaded.
	 */
	public static function is_active(): bool {
		return class_exists( '\WPSEO_Redirect_Manager' ) && class_exists( '\WPSEO_Redirect' );
	}

	/**
	 * Yoast SEO Premium's version string, if known.
	 *
	 * @return string Version, or an empty string.
	 */
	public static function version(): string {
		return defined( 'WPSEO_PREMIUM_VERSION' ) ? (string) constant( 'WPSEO_PREMIUM_VERSION' ) : '';
	}

	/**
	 * Guard used by every redirect ability.
	 *
	 * @return true|\WP_Error True when the redirect manager is usable.
	 */
	public static function require_active() {
		if ( self::is_active() ) {
			return true;
		}

		return new WP_Error(
			'yoast_redirects_not_active',
			YoastSupport::is_active()
				? 'Yoast SEO is active, but its redirect manager comes with Yoast SEO Premium, which is not active on this site.'
				: 'Yoast SEO Premium is not active on this site.'
		);
	}

	/**
	 * Checks Yoast's redirect capability.
	 *
	 * @param string $action "manage", "add" or "delete" (Yoast has one capability for all three).
	 *
	 * @return true|\WP_Error True when permitted.
	 */
	public static function require_cap( string $action ) {
		if ( current_user_can( 'wpseo_manage_redirects' ) || current_user_can( 'manage_options' ) ) {
			return true;
		}

		return new WP_Error(
			'insufficient_capability',
			sprintf( 'User is not allowed to %s redirects (Yoast requires its "wpseo_manage_redirects" capability).', $action )
		);
	}

	/**
	 * Yoast has no redirect groups.
	 *
	 * @return array<int, array<string, mixed>> Always empty.
	 */
	public static function groups(): array {
		return array();
	}

	/**
	 * Lists redirects.
	 *
	 * @param array<string, mixed> $args Filters: source, target, status, regex, code, page, per_page.
	 *
	 * @return array{items: array<int, array<string, mixed>>, total: int} The page of redirects.
	 */
	public static function list( array $args ): array {
		$items = array();

		foreach ( self::all() as $raw ) {
			$item = self::format( $raw );

			if ( isset( $args['source'] ) && '' !== (string) $args['source'] && false === stripos( $item['source'], trim( (string) $args['source'], '/' ) ) ) {
				continue;
			}

			if ( isset( $args['target'] ) && '' !== (string) $args['target'] && false === stripos( $item['target'], (string) $args['target'] ) ) {
				continue;
			}

			// Yoast rules are always enabled.
			if ( isset( $args['status'] ) && 'disabled' === $args['status'] ) {
				continue;
			}

			if ( isset( $args['regex'] ) && null !== $args['regex'] && ContentSupport::to_bool( $args['regex'], false ) !== $item['regex'] ) {
				continue;
			}

			if ( ! empty( $args['code'] ) && (int) $args['code'] !== $item['code'] ) {
				continue;
			}

			$items[] = $item;
		}

		$per_page = isset( $args['per_page'] ) ? max( 5, min( 200, (int) $args['per_page'] ) ) : 50;
		$page     = isset( $args['page'] ) ? max( 1, (int) $args['page'] ) : 1;

		return array(
			'items' => array_slice( $items, ( $page - 1 ) * $per_page, $per_page ),
			'total' => count( $items ),
		);
	}

	/**
	 * Finds existing plain rules with exactly this source.
	 *
	 * @param string $source Source path or URL.
	 *
	 * @return array<int, array<string, mixed>> Matching redirects.
	 */
	public static function find_by_source( string $source ): array {
		$want = self::normalise( $source );

		if ( '' === $want ) {
			return array();
		}

		$matches = array();

		foreach ( self::all() as $raw ) {
			if ( 'plain' === $raw['format'] && self::normalise( $raw['origin'] ) === $want ) {
				$matches[] = self::format( $raw );
			}
		}

		return $matches;
	}

	/**
	 * Loads one rule as the abilities show it.
	 *
	 * @param int $id Redirect id (see the class comment).
	 *
	 * @return array<string, mixed>|\WP_Error The redirect.
	 */
	public static function get_formatted( int $id ) {
		$raw = self::raw_by_id( $id );

		return is_wp_error( $raw ) ? $raw : self::format( $raw );
	}

	/**
	 * Validates a rule and builds the redirect Yoast stores.
	 *
	 * @param array<string, mixed> $rule        Rule fields: source, target, code, regex (others are other providers' options and ignored).
	 * @param int                  $existing_id The rule being changed, or 0 for a new one.
	 *
	 * @return array{data: array<string, mixed>, notes: string[]}|\WP_Error The prepared rule.
	 */
	public static function prepare( array $rule, int $existing_id = 0 ) {
		$existing = null;

		if ( $existing_id > 0 ) {
			$existing = self::raw_by_id( $existing_id );

			if ( is_wp_error( $existing ) ) {
				return $existing;
			}
		}

		$notes   = array();
		$ignored = array_intersect( array_keys( $rule ), array( 'ignore_case', 'ignore_trailing_slash', 'query', 'group_id', 'position', 'title', 'match' ) );

		if ( ! empty( $ignored ) ) {
			$notes[] = sprintf( 'Yoast redirects have no %s option: ignored.', implode( ', ', $ignored ) );
		}

		$code = array_key_exists( 'code', $rule ) ? (int) $rule['code'] : (int) ( $existing['type'] ?? 301 );

		if ( ! in_array( $code, self::CODES, true ) ) {
			$hint = array( 303 => 302, 308 => 301, 404 => 410 );

			return new WP_Error(
				'invalid_code',
				sprintf(
					'Yoast redirects use %s.%s',
					implode( ', ', self::CODES ),
					isset( $hint[ $code ] ) ? sprintf( ' Use %d instead of %d.', $hint[ $code ], $code ) : ''
				)
			);
		}

		$regex = array_key_exists( 'regex', $rule )
			? ContentSupport::to_bool( $rule['regex'], false )
			: 'regex' === ( $existing['format'] ?? 'plain' );

		$source = array_key_exists( 'source', $rule ) ? trim( (string) $rule['source'] ) : (string) ( $existing['origin'] ?? '' );

		if ( '' === $source || '/' === $source ) {
			return new WP_Error( 'missing_source', 'source is required, e.g. "/old-page/" or a regex such as "^bookingstep1\\.en\\.html.*" (with regex true).' );
		}

		if ( $regex ) {
			if ( false === @preg_match( '@' . str_replace( '@', '\\@', $source ) . '@', '' ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Validating a user-supplied pattern.
				return new WP_Error( 'invalid_regex', sprintf( 'source "%s" is not a valid regular expression.', $source ) );
			}
		} else {
			$path = self::relative( $source );

			if ( '' === trim( $path, '/' ) ) {
				return new WP_Error( 'invalid_source', sprintf( 'source "%s" is the homepage or another site: Yoast redirects a path on this site.', $source ) );
			}

			// Yoast's Redirects screen stores a plain source without its leading slash.
			$source = ltrim( $path, '/' );
		}

		$target = array_key_exists( 'target', $rule ) ? trim( (string) $rule['target'] ) : (string) ( $existing['url'] ?? '' );

		if ( in_array( $code, self::NO_TARGET, true ) ) {
			$target = '';
		} elseif ( '' === $target ) {
			return new WP_Error( 'missing_target', 'target is required for a redirect, e.g. "/rooms-suites/" or a full URL.' );
		} elseif ( ! $regex && self::normalise( $target ) === self::normalise( $source ) ) {
			return new WP_Error( 'redirect_loop', sprintf( 'source and target are the same page ("%s"): that would loop.', $target ) );
		}

		return array(
			'data'  => array(
				'origin' => $source,
				'url'    => $target,
				'type'   => $code,
				'format' => $regex ? 'regex' : 'plain',
			),
			'notes' => $notes,
		);
	}

	/**
	 * Creates a rule.
	 *
	 * @param array{data: array<string, mixed>, notes: string[]} $prepared From prepare().
	 * @param bool                                               $enabled  Must be true: Yoast rules cannot be disabled.
	 *
	 * @return array<string, mixed>|\WP_Error The new rule.
	 */
	public static function create( array $prepared, bool $enabled ) {
		if ( ! $enabled ) {
			return new WP_Error( 'cannot_disable', 'Yoast redirects cannot be disabled: create the rule enabled, or leave it out.' );
		}

		$data    = $prepared['data'];
		$manager = new \WPSEO_Redirect_Manager( $data['format'] );

		if ( ! $manager->create_redirect( self::to_object( $data ) ) ) {
			return new WP_Error( 'redirect_not_saved', 'Yoast did not save the redirect (it refuses a source that already has one).' );
		}

		return self::get_formatted( self::id_of( $data ) );
	}

	/**
	 * Changes a rule.
	 *
	 * @param int                                                $id       Rule id.
	 * @param array{data: array<string, mixed>, notes: string[]} $prepared From prepare( $rule, $id ).
	 *
	 * @return array<string, mixed>|\WP_Error The rule after the change (with its new id when the source changed).
	 */
	public static function update( int $id, array $prepared ) {
		$current = self::raw_by_id( $id );

		if ( is_wp_error( $current ) ) {
			return $current;
		}

		$data = $prepared['data'];

		if ( $current['format'] === $data['format'] ) {
			$manager = new \WPSEO_Redirect_Manager( $data['format'] );
			$saved   = $manager->update_redirect( self::to_object( $current ), self::to_object( $data ) );
		} else {
			// Plain <-> regex: each format has its own list, so move the rule.
			$saved = ( new \WPSEO_Redirect_Manager( $current['format'] ) )->delete_redirects( array( self::to_object( $current ) ) )
				&& ( new \WPSEO_Redirect_Manager( $data['format'] ) )->create_redirect( self::to_object( $data ) );
		}

		if ( ! $saved ) {
			return new WP_Error( 'redirect_not_saved', 'Yoast did not save the change.' );
		}

		return self::get_formatted( self::id_of( $data ) );
	}

	/**
	 * Yoast rules are always enabled: enabling is a no-op, disabling is refused.
	 *
	 * @param int  $id      Rule id.
	 * @param bool $enabled Wanted state.
	 *
	 * @return true|\WP_Error True when the rule is (still) enabled.
	 */
	public static function set_enabled( int $id, bool $enabled ) {
		$raw = self::raw_by_id( $id );

		if ( is_wp_error( $raw ) ) {
			// After an update that changed the source the id changed too; nothing to toggle.
			return $enabled ? true : $raw;
		}

		return $enabled ? true : new WP_Error( 'cannot_disable', 'Yoast redirects cannot be disabled: delete the rule with redirects-delete instead.' );
	}

	/**
	 * Deletes a rule.
	 *
	 * @param int $id Rule id.
	 *
	 * @return true|\WP_Error True on success.
	 */
	public static function delete( int $id ) {
		$raw = self::raw_by_id( $id );

		if ( is_wp_error( $raw ) ) {
			return $raw;
		}

		$manager = new \WPSEO_Redirect_Manager( $raw['format'] );

		return $manager->delete_redirects( array( self::to_object( $raw ) ) )
			? true
			: new WP_Error( 'redirect_not_deleted', 'Yoast did not delete the redirect.' );
	}

	/**
	 * Shapes a rule for the response, in the same fields Redirection rules have.
	 *
	 * @param array<string, mixed> $raw Stored redirect: origin, url, type, format.
	 *
	 * @return array<string, mixed> The redirect.
	 */
	public static function format( array $raw ): array {
		$code  = (int) $raw['type'];
		$regex = 'regex' === $raw['format'];

		return array(
			'id'          => self::id_of( $raw ),
			'provider'    => 'yoast',
			// Shown the way the abilities take it: a plain source as a path with its leading slash.
			'source'      => $regex ? (string) $raw['origin'] : '/' . ltrim( (string) $raw['origin'], '/' ),
			'target'      => (string) $raw['url'],
			'code'        => $code,
			'action_type' => in_array( $code, self::NO_TARGET, true ) ? 'error' : 'url',
			'match_type'  => 'url',
			'match'       => $regex ? 'regex' : 'exact',
			'regex'       => $regex,
			'flags'       => array(),
			'title'       => '',
			'group_id'    => 0,
			'position'    => 0,
			'enabled'     => true,
			'status'      => 'active',
			'hits'        => null,
			'last_access' => '',
		);
	}

	/**
	 * Every stored redirect, as plain arrays.
	 *
	 * @return array<int, array{origin: string, url: string, type: int, format: string}> Redirects.
	 */
	private static function all(): array {
		$stored = get_option( self::OPTION, array() );
		$out    = array();

		foreach ( is_array( $stored ) ? $stored : array() as $row ) {
			if ( is_object( $row ) && method_exists( $row, 'get_origin' ) ) {
				$row = array(
					'origin' => $row->get_origin(),
					'url'    => $row->get_target(),
					'type'   => $row->get_type(),
					'format' => $row->get_format(),
				);
			}

			if ( ! is_array( $row ) || ! isset( $row['origin'] ) ) {
				continue;
			}

			$out[] = array(
				'origin' => (string) $row['origin'],
				'url'    => (string) ( $row['url'] ?? '' ),
				'type'   => (int) ( $row['type'] ?? 301 ),
				'format' => 'regex' === ( $row['format'] ?? 'plain' ) ? 'regex' : 'plain',
			);
		}

		return $out;
	}

	/**
	 * One stored redirect by id.
	 *
	 * @param int $id Rule id.
	 *
	 * @return array<string, mixed>|\WP_Error The redirect.
	 */
	private static function raw_by_id( int $id ) {
		foreach ( self::all() as $raw ) {
			if ( self::id_of( $raw ) === $id ) {
				return $raw;
			}
		}

		return new WP_Error( 'redirect_not_found', sprintf( 'No Yoast redirect found with ID %d (an id changes when the rule\'s source changes; list the rules again).', $id ) );
	}

	/**
	 * The id of a rule: a positive number derived from its format and source.
	 *
	 * @param array<string, mixed> $raw Stored redirect.
	 *
	 * @return int The id.
	 */
	private static function id_of( array $raw ): int {
		return (int) sprintf( '%u', crc32( $raw['format'] . '|' . strtolower( trim( (string) $raw['origin'], '/' ) ) ) );
	}

	/**
	 * Yoast's redirect object for a stored redirect.
	 *
	 * @param array<string, mixed> $raw Stored redirect.
	 *
	 * @return \WPSEO_Redirect The object.
	 */
	private static function to_object( array $raw ) {
		return new \WPSEO_Redirect( (string) $raw['origin'], (string) $raw['url'], (int) $raw['type'], (string) $raw['format'] );
	}

	/**
	 * A source as a path on this site ("https://site.com/old/" -> "/old/"); '' for another site.
	 *
	 * @param string $source Source path or URL.
	 *
	 * @return string The path.
	 */
	private static function relative( string $source ): string {
		$source = trim( $source );
		$host   = (string) wp_parse_url( $source, PHP_URL_HOST );

		if ( '' === $host ) {
			return $source;
		}

		$home = (string) wp_parse_url( home_url(), PHP_URL_HOST );

		if ( strtolower( preg_replace( '/^www\./i', '', $host ) ) !== strtolower( preg_replace( '/^www\./i', '', $home ) ) ) {
			return '';
		}

		$query = (string) wp_parse_url( $source, PHP_URL_QUERY );

		return '/' . ltrim( (string) wp_parse_url( $source, PHP_URL_PATH ), '/' ) . ( '' !== $query ? '?' . $query : '' );
	}

	/**
	 * A source or target for comparison: the path, lower-cased, without slashes at either end.
	 *
	 * @param string $url Path or URL.
	 *
	 * @return string The normalised path.
	 */
	private static function normalise( string $url ): string {
		return strtolower( trim( self::relative( $url ), '/' ) );
	}
}
