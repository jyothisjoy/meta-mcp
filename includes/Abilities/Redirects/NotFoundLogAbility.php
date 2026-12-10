<?php
/**
 * Ability for reading the 404 log (Rank Math 404 Monitor, Redirection 404s).
 *
 * @package McpAdapter
 */

declare( strict_types=1 );

namespace WP\MCP\Abilities\Redirects;

use WP\MCP\Abilities\Support\AbilityRegistrar;
use WP\MCP\Abilities\Support\ContentSupport;
use WP\MCP\Abilities\Support\NotFoundLogSupport;
use WP\MCP\Abilities\Support\RedirectsBackend;
use WP_Error;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

/**
 * 404 Log - The URLs visitors and crawlers asked for that ended in "page not found".
 */
final class NotFoundLogAbility {

	/**
	 * Most URLs scanned when only unredirected ones are wanted.
	 */
	private const SCAN_LIMIT = 5000;

	/**
	 * Registers the ability.
	 *
	 * @return void
	 */
	public static function register(): void {
		AbilityRegistrar::register(
			'redirects-404-log',
			array(
				'label'               => '404 Log',
				'description'         => 'Read the 404 log: the URLs that answered "page not found", from Rank Math → 404 Monitor or the Redirection plugin\'s 404 log (source picks one; by default every log the site keeps, merged). One row per URL with its hits, first and last time seen, and the latest referrer and user agent, most hits first. Each row says whether a redirect rule already covers it (redirect: id, target, code, provider). Use unredirected_only to get just the ones still to fix, then redirects-create to redirect them. Read-only.',
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'source'            => array(
							'type'        => 'string',
							'enum'        => NotFoundLogSupport::names(),
							'description' => '"rank_math" (404 Monitor) or "redirection" (Redirection 404s). Default: every log the site keeps.',
						),
						'days'              => array(
							'type'        => 'integer',
							'description' => 'Only hits from the last this many days. Default 90; 0 for the whole log.',
						),
						'min_hits'          => array(
							'type'        => 'integer',
							'description' => 'Only URLs hit at least this often. Default 1.',
						),
						'search'            => array(
							'type'        => 'string',
							'description' => 'Only URLs containing this text.',
						),
						'unredirected_only' => array(
							'type'        => 'boolean',
							'description' => 'Leave out URLs a redirect rule already covers (an exact source). Default false.',
						),
						'include_assets'    => array(
							'type'        => 'boolean',
							'description' => 'Keep requests for files (images, scripts, fonts, documents), known attack probes (wp-login.php, xmlrpc.php, .env...) and wp-admin / wp-content paths. Default false.',
						),
						'order'             => array(
							'type'        => 'string',
							'enum'        => array( 'hits', 'last_seen' ),
							'description' => 'Most hits first (default) or most recently seen first.',
						),
						'per_page'          => array(
							'type'        => 'integer',
							'description' => 'URLs per page, 1 to 500. Default 100.',
						),
						'page'              => array(
							'type'        => 'integer',
							'description' => 'Page number. Default 1.',
						),
						'provider'          => RedirectsBackend::provider_schema(),
					),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'success'           => array( 'type' => 'boolean' ),
						'sources'           => array( 'type' => 'array' ),
						'status'            => array( 'type' => 'object' ),
						'redirect_provider' => array( 'type' => array( 'string', 'null' ) ),
						'since'             => array( 'type' => 'string' ),
						'urls'              => array( 'type' => 'array' ),
						'total'             => array( 'type' => 'integer' ),
						'notes'             => array( 'type' => 'array' ),
						'error'             => array( 'type' => 'string' ),
						'error_code'        => array( 'type' => 'string' ),
					),
					'required'   => array( 'success' ),
				),
				'permission_callback' => array( AbilityRegistrar::class, 'allow_read' ),
				'execute_callback'    => array( self::class, 'execute' ),
				'readonly'            => true,
				'idempotent'          => true,
			)
		);
	}

	/**
	 * Executes the ability.
	 *
	 * @param array $input Input parameters.
	 *
	 * @return array<string, mixed> The 404 URLs.
	 */
	public static function execute( $input = array() ): array {
		$input  = is_array( $input ) ? $input : array();
		$wanted = isset( $input['source'] ) ? strtolower( trim( (string) $input['source'] ) ) : '';

		if ( '' !== $wanted && ! in_array( $wanted, NotFoundLogSupport::names(), true ) ) {
			return AbilityRegistrar::failure( new WP_Error( 'invalid_source', sprintf( 'source must be one of: %s.', implode( ', ', NotFoundLogSupport::names() ) ) ) );
		}

		$sources = '' !== $wanted ? array( $wanted ) : NotFoundLogSupport::available();

		if ( empty( $sources ) ) {
			return AbilityRegistrar::failure_with_details(
				'This site keeps no 404 log. Turn on Rank Math → Dashboard → Modules → 404 Monitor, or 404 logging in Tools → Redirection → Options.',
				'no_404_log',
				array( 'status' => NotFoundLogSupport::status() )
			);
		}

		foreach ( $sources as $source ) {
			$allowed = NotFoundLogSupport::require_cap( $source );

			if ( is_wp_error( $allowed ) ) {
				return AbilityRegistrar::failure( $allowed );
			}
		}

		$days     = array_key_exists( 'days', $input ) ? max( 0, (int) $input['days'] ) : 90;
		$since    = $days > 0 ? gmdate( 'Y-m-d', time() - $days * DAY_IN_SECONDS ) : '';
		$per_page = isset( $input['per_page'] ) ? max( 1, min( 500, (int) $input['per_page'] ) ) : 100;
		$page     = isset( $input['page'] ) ? max( 1, (int) $input['page'] ) : 1;
		$only_new = ContentSupport::to_bool( $input['unredirected_only'] ?? false, false );
		$assets   = ContentSupport::to_bool( $input['include_assets'] ?? false, false );
		$order    = 'last_seen' === ( $input['order'] ?? '' ) ? 'last_seen' : 'hits';
		$notes    = array();
		$backend  = null;

		if ( RedirectsBackend::any_active() ) {
			$backend = RedirectsBackend::resolve( $input );

			if ( is_wp_error( $backend ) ) {
				return AbilityRegistrar::failure( $backend );
			}
		} else {
			$notes[] = 'No redirect manager is active, so no row says whether it is redirected.';
		}

		// Read every log to the scan limit, merge rows for the same URL, filter, then page:
		// filters that need PHP (assets, existing redirects) would otherwise break the paging.
		$merged = array();

		foreach ( $sources as $source ) {
			$read = NotFoundLogSupport::read(
				$source,
				array(
					'since'    => $since,
					'search'   => (string) ( $input['search'] ?? '' ),
					'min_hits' => 1,
					'order'    => $order,
					'limit'    => self::SCAN_LIMIT,
				)
			);

			if ( is_wp_error( $read ) ) {
				if ( '' !== $wanted ) {
					return AbilityRegistrar::failure( $read );
				}

				$notes[] = $read->get_error_message();
				continue;
			}

			if ( $read['total'] > self::SCAN_LIMIT ) {
				$notes[] = sprintf( 'The %s log has %d URLs; the %d with the most %s were read.', $source, $read['total'], self::SCAN_LIMIT, 'hits' === $order ? 'hits' : 'recent hits' );
			}

			foreach ( $read['items'] as $row ) {
				$key = strtolower( $row['url'] );

				if ( ! isset( $merged[ $key ] ) ) {
					$row['sources'] = array( $source );
					unset( $row['source'] );
					$merged[ $key ] = $row;
					continue;
				}

				$m               = &$merged[ $key ];
				$m['hits']      += $row['hits'];
				$m['sources'][]  = $source;
				$m['first_seen'] = min( $m['first_seen'], $row['first_seen'] );

				if ( $row['last_seen'] > $m['last_seen'] ) {
					$m['last_seen']  = $row['last_seen'];
					$m['referer']    = $row['referer'] ?: $m['referer'];
					$m['user_agent'] = $row['user_agent'] ?: $m['user_agent'];
				}

				unset( $m );
			}
		}

		$min_hits = max( 1, (int) ( $input['min_hits'] ?? 1 ) );
		$rows     = array();

		foreach ( $merged as $row ) {
			if ( $row['hits'] < $min_hits || ( ! $assets && self::is_asset( $row['url'] ) ) ) {
				continue;
			}

			$rows[] = $row;
		}

		usort(
			$rows,
			'last_seen' === $order
				? static fn( array $a, array $b ): int => array( $b['last_seen'], $b['hits'] ) <=> array( $a['last_seen'], $a['hits'] )
				: static fn( array $a, array $b ): int => array( $b['hits'], $b['last_seen'] ) <=> array( $a['hits'], $a['last_seen'] )
		);

		$out   = array();
		$total = 0;
		$skip  = ( $page - 1 ) * $per_page;

		foreach ( $rows as $row ) {
			$row['redirect'] = null;

			// Only rows that may be returned are looked up, unless the filter needs every one.
			if ( null !== $backend && ( $only_new || ( $total >= $skip && count( $out ) < $per_page ) ) ) {
				$found = $backend::find_by_source( strtok( $row['url'], '?' ) );

				if ( ! empty( $found ) ) {
					$row['redirect'] = array(
						'id'       => (int) $found[0]['id'],
						'target'   => (string) $found[0]['target'],
						'code'     => (int) $found[0]['code'],
						'enabled'  => (bool) $found[0]['enabled'],
						'provider' => $backend::provider(),
					);
				}
			}

			if ( $only_new && null !== $row['redirect'] && $row['redirect']['enabled'] ) {
				continue;
			}

			if ( $total >= $skip && count( $out ) < $per_page ) {
				$out[] = $row;
			}

			++$total;
		}

		return array(
			'success'           => true,
			'sources'           => $sources,
			'status'            => NotFoundLogSupport::status(),
			'redirect_provider' => null !== $backend ? $backend::provider() : null,
			'since'             => $since,
			'urls'              => $out,
			'total'             => $total,
			'notes'             => $notes,
		);
	}

	/**
	 * Whether a logged URL is a file or a WordPress system path rather than a page.
	 *
	 * @param string $url Logged path.
	 *
	 * @return bool True for a file or system request.
	 */
	private static function is_asset( string $url ): bool {
		$path = strtolower( (string) strtok( $url, '?' ) );

		// Old sites often had real .php / .asp pages, so only known probes of those are left out.
		return (bool) preg_match( '#\.(jpe?g|png|gif|webp|avif|svg|ico|bmp|css|js|map|json|xml|txt|woff2?|ttf|eot|otf|mp4|webm|mp3|pdf|zip|gz|env|ini|log|sql|bak|yml|yaml)$#', $path )
			|| (bool) preg_match( '#/(wp-login|xmlrpc|wp-config|wp-cron|phpinfo|info|setup-config|install|adminer|shell|eval-stdin|wlwmanifest|alfa|wso|c99|r57)\.php$#', $path )
			|| (bool) preg_match( '#^/(wp-admin|wp-content|wp-includes|wp-json|cgi-bin|\.well-known|\.git|xmlrpc|vendor|node_modules)(/|$)#', $path );
	}
}
