<?php
/**
 * Reads the 404 logs kept by Rank Math's 404 Monitor and the Redirection plugin.
 *
 * @package McpAdapter
 */

declare( strict_types=1 );

namespace WP\MCP\Abilities\Support;

use WP_Error;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

/**
 * Class - NotFoundLogSupport
 *
 * Two plugins log the requests that ended in "page not found":
 *
 *   rank_math    Rank Math → 404 Monitor, table {prefix}rank_math_404_logs
 *                (uri, accessed, times_accessed, referer, user_agent). In its
 *                "simple" mode one row per URL counts the hits; in "advanced"
 *                mode each hit is a row.
 *   redirection  Redirection → 404s, table {prefix}redirection_404
 *                (url, created, referrer, agent), one row per hit.
 *
 * Both are read the same way: grouped by URL, with the number of hits, the
 * first and last time seen, and the most recent referrer and user agent. Reads
 * only, straight from the tables (neither plugin has an API for its log), and
 * the columns are checked first, so a plugin version that renamed one gives a
 * clear error instead of an SQL one.
 */
final class NotFoundLogSupport {

	/**
	 * Per source: table suffix, URL column, time column, hits expression, referrer and user agent columns.
	 */
	private const SOURCES = array(
		'rank_math'   => array(
			'table'   => 'rank_math_404_logs',
			'url'     => 'uri',
			'time'    => 'accessed',
			'hits'    => 'times_accessed',
			'referer' => 'referer',
			'agent'   => 'user_agent',
		),
		'redirection' => array(
			'table'   => 'redirection_404',
			'url'     => 'url',
			'time'    => 'created',
			'hits'    => '',
			'referer' => 'referrer',
			'agent'   => 'agent',
		),
	);

	/**
	 * Source names.
	 *
	 * @return string[] Names.
	 */
	public static function names(): array {
		return array_keys( self::SOURCES );
	}

	/**
	 * Whether a source's plugin is active and logging is on.
	 *
	 * @param string $source "rank_math" or "redirection".
	 *
	 * @return bool True when the plugin is active and its log is switched on.
	 */
	public static function is_enabled( string $source ): bool {
		if ( 'rank_math' === $source ) {
			return class_exists( '\RankMath\Helper' ) && is_callable( array( '\RankMath\Helper', 'is_module_active' ) )
				&& (bool) \RankMath\Helper::is_module_active( '404-monitor' );
		}

		if ( 'redirection' === $source ) {
			if ( ! RedirectionSupport::is_active() ) {
				return false;
			}

			// Redirection keeps 404s for "expire_404" days; -1 means logging is off.
			$options = function_exists( 'red_get_options' ) ? \red_get_options() : get_option( 'redirection_options' );

			return ! is_array( $options ) || ! isset( $options['expire_404'] ) || -1 !== (int) $options['expire_404'];
		}

		return false;
	}

	/**
	 * Whether a source's table exists (logged data can outlive the setting).
	 *
	 * @param string $source Source name.
	 *
	 * @return bool True when the table is there.
	 */
	public static function has_table( string $source ): bool {
		global $wpdb;

		if ( ! isset( self::SOURCES[ $source ] ) ) {
			return false;
		}

		$table = $wpdb->prefix . self::SOURCES[ $source ]['table'];

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Read-only schema check.
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
	}

	/**
	 * The sources with a log to read: logging on, or a table with rows left from before.
	 *
	 * @return string[] Names.
	 */
	public static function available(): array {
		return array_values(
			array_filter(
				self::names(),
				static fn( string $name ): bool => self::is_enabled( $name ) || self::has_table( $name )
			)
		);
	}

	/**
	 * Whether any 404 log can be read.
	 *
	 * @return bool True when one is.
	 */
	public static function any_available(): bool {
		foreach ( self::names() as $name ) {
			if ( self::is_enabled( $name ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Status of each source, for content-integrations-status and the ability's output.
	 *
	 * @return array<string, array<string, bool>> Per source: enabled, table.
	 */
	public static function status(): array {
		$out = array();

		foreach ( self::names() as $name ) {
			$enabled      = self::is_enabled( $name );
			$table        = self::has_table( $name );
			$out[ $name ] = array(
				'enabled' => $enabled,
				'table'   => $table,
			);
			if ( $enabled && ! $table ) {
				// Logging is on but the plugin never created its table (the module was switched on without its
				// installer running), so nothing is being logged.
				$out[ $name ]['hint'] = 'rank_math' === $name
					? 'The 404 Monitor module is on but its table is missing, so nothing is logged: in Rank Math > Dashboard > Modules turn 404 Monitor off and on again (that creates the table).'
					: 'Redirection logs 404s but its table is missing: open Tools > Redirection once (it finishes its database setup) or run its "Upgrade database".';
			}
		}

		return $out;
	}

	/**
	 * Checks the user may read the log.
	 *
	 * @param string $source Source name.
	 *
	 * @return true|\WP_Error True when permitted.
	 */
	public static function require_cap( string $source ) {
		if ( current_user_can( 'manage_options' ) ) {
			return true;
		}

		if ( 'rank_math' === $source && current_user_can( 'rank_math_404_monitor' ) ) {
			return true;
		}

		if ( 'redirection' === $source && class_exists( 'Redirection_Capabilities' ) && defined( 'Redirection_Capabilities::CAP_404_MANAGE' )
			&& is_callable( array( 'Redirection_Capabilities', 'has_access' ) )
			&& \Redirection_Capabilities::has_access( constant( 'Redirection_Capabilities::CAP_404_MANAGE' ) ) ) {
			return true;
		}

		return new WP_Error( 'insufficient_capability', sprintf( 'User is not allowed to read the %s 404 log.', 'rank_math' === $source ? 'Rank Math' : 'Redirection' ) );
	}

	/**
	 * Reads one source's log, grouped by URL.
	 *
	 * @param string               $source Source name.
	 * @param array<string, mixed> $args   since (Y-m-d), search, min_hits, order ("hits" or "last_seen"), limit, offset.
	 *
	 * @return array{items: array<int, array<string, mixed>>, total: int}|\WP_Error The URLs.
	 */
	public static function read( string $source, array $args ) {
		global $wpdb;

		if ( ! isset( self::SOURCES[ $source ] ) ) {
			return new WP_Error( 'invalid_source', sprintf( 'source must be one of: %s.', implode( ', ', self::names() ) ) );
		}

		if ( ! self::has_table( $source ) ) {
			return new WP_Error(
				'no_404_log',
				'rank_math' === $source
					? 'Rank Math has no 404 log on this site: turn on Rank Math → Dashboard → Modules → 404 Monitor.'
					: 'The Redirection plugin has no 404 log on this site: turn on logging in Tools → Redirection → Options (404 Logs).'
			);
		}

		$s       = self::SOURCES[ $source ];
		$table   = $wpdb->prefix . $s['table'];
		$columns = self::columns( $table );
		$needed  = array_filter( array( $s['url'], $s['time'], $s['hits'] ) );
		$missing = array_diff( $needed, $columns );

		if ( ! empty( $missing ) ) {
			return new WP_Error(
				'unexpected_404_table',
				sprintf( 'The %s table has no %s column: this plugin version stores its 404 log differently.', $table, implode( ', ', $missing ) )
			);
		}

		$url    = $s['url'];
		$time   = $s['time'];
		$hits   = '' !== $s['hits'] ? "SUM(GREATEST({$s['hits']}, 1))" : 'COUNT(*)';
		$where  = array( '1=1' );
		$values = array();

		if ( ! empty( $args['since'] ) ) {
			$where[]  = "{$time} >= %s";
			$values[] = (string) $args['since'] . ' 00:00:00';
		}

		if ( isset( $args['search'] ) && '' !== (string) $args['search'] ) {
			$where[]  = "{$url} LIKE %s";
			$values[] = '%' . $wpdb->esc_like( (string) $args['search'] ) . '%';
		}

		$min_hits = max( 1, (int) ( $args['min_hits'] ?? 1 ) );
		$order    = 'last_seen' === ( $args['order'] ?? '' ) ? 'last_seen DESC, hits DESC' : 'hits DESC, last_seen DESC';
		$limit    = max( 1, min( 1000, (int) ( $args['limit'] ?? 100 ) ) );
		$offset   = max( 0, (int) ( $args['offset'] ?? 0 ) );
		$clause   = implode( ' AND ', $where );
		$extra    = array();

		foreach ( array( 'referer', 'agent' ) as $key ) {
			if ( in_array( $s[ $key ], $columns, true ) ) {
				// The value of the most recent hit: MAX of "time<0x01>value" keeps it to one query (the
				// time sorts as text; 0x01 never occurs in a URL or user agent).
				$extra[] = "SUBSTRING_INDEX(MAX(CONCAT({$time}, CHAR(1), COALESCE({$s[ $key ]}, ''))), CHAR(1), -1) AS {$key}";
			}
		}

		$select = implode( ', ', array_merge( array( "{$url} AS url", "{$hits} AS hits", "MIN({$time}) AS first_seen", "MAX({$time}) AS last_seen" ), $extra ) );

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- Table and column names are constants of this class; values are prepared.
		$group_sql = "SELECT {$select} FROM {$table} WHERE {$clause} GROUP BY {$url} HAVING hits >= %d";
		$count_sql = "SELECT COUNT(*) FROM ({$group_sql}) AS grouped";
		$rows_sql  = "{$group_sql} ORDER BY {$order} LIMIT %d OFFSET %d";
		$total     = (int) $wpdb->get_var( $wpdb->prepare( $count_sql, array_merge( $values, array( $min_hits ) ) ) );
		$rows      = $wpdb->get_results( $wpdb->prepare( $rows_sql, array_merge( $values, array( $min_hits, $limit, $offset ) ) ), ARRAY_A );
		// phpcs:enable

		$items = array();

		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$items[] = array(
				'url'        => self::path( (string) $row['url'] ),
				'hits'       => (int) $row['hits'],
				'first_seen' => (string) $row['first_seen'],
				'last_seen'  => (string) $row['last_seen'],
				'referer'    => (string) ( $row['referer'] ?? '' ),
				'user_agent' => (string) ( $row['agent'] ?? '' ),
				'source'     => $source,
			);
		}

		return array(
			'items' => $items,
			'total' => $total,
		);
	}

	/**
	 * A logged URL as a path with its query ("https://site.com/a/?b=1" -> "/a/?b=1"; "a/" -> "/a/").
	 *
	 * @param string $url Logged value.
	 *
	 * @return string The path.
	 */
	public static function path( string $url ): string {
		$url = trim( $url );

		if ( preg_match( '#^https?://#i', $url ) ) {
			$parts = wp_parse_url( $url );
			$url   = (string) ( $parts['path'] ?? '/' ) . ( isset( $parts['query'] ) ? '?' . $parts['query'] : '' );
		}

		return '/' . ltrim( $url, '/' );
	}

	/**
	 * Column names of a table.
	 *
	 * @param string $table Full table name.
	 *
	 * @return string[] Names.
	 */
	private static function columns( string $table ): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- Table name built from $wpdb->prefix and a constant.
		$cols = $wpdb->get_col( "SHOW COLUMNS FROM {$table}" );

		return is_array( $cols ) ? array_map( 'strval', $cols ) : array();
	}
}
