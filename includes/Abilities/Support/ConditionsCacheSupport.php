<?php
/**
 * Elementor Pro conditions cache: language-safe rebuild, health check and guard.
 *
 * @package McpAdapter
 */

declare( strict_types=1 );

namespace WP\MCP\Abilities\Support;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

/**
 * Class - ConditionsCacheSupport
 *
 * Elementor Pro decides which header, footer, popup and Custom Code snippet
 * prints on a request only from the `elementor_pro_theme_builder_conditions`
 * option, a map of location => post id => conditions. It never reads the
 * templates' own conditions at render time.
 *
 * That option is rebuilt with a plain WP_Query. When Polylang has a language
 * set at that moment (the Elementor editor on a translated template, wp-admin
 * with the language filter on, a REST call with a language), Polylang limits
 * the query to that language, so every template or snippet in another language
 * or with no language at all is dropped from the map and stops printing
 * site-wide, until someone re-saves a template with no language selected.
 * See https://github.com/elementor/elementor/issues/36453.
 *
 * This class:
 *
 * - rebuilds the map with Polylang's language filter lifted for that query;
 * - compares the map with the published templates and snippets that have
 *   conditions, to report what is missing;
 * - watches every write of the option, from wp-admin, the editor, cron or this
 *   plugin, and when the map has lost entries rebuilds it cleanly at the end
 *   of the same request, recording what happened.
 */
final class ConditionsCacheSupport {

	/**
	 * Elementor Pro's cache option.
	 */
	public const OPTION = 'elementor_pro_theme_builder_conditions';

	/**
	 * Where repairs made by the guard are recorded.
	 */
	public const LOG_OPTION = 'meta_mcp_conditions_cache_repairs';

	/**
	 * How many repair records to keep.
	 */
	private const LOG_LIMIT = 20;

	/**
	 * Post types whose conditions Elementor Pro caches.
	 */
	private const POST_TYPES = array( 'elementor_library', 'elementor_snippet' );

	/**
	 * Whether a rebuild started by this class is running.
	 *
	 * @var bool
	 */
	private static bool $rebuilding = false;

	/**
	 * Whether the guard hooks are registered.
	 *
	 * @var bool
	 */
	private static bool $registered = false;

	/**
	 * Option writes seen in this request, waiting for the shutdown check.
	 *
	 * @var string[]
	 */
	private static array $pending = array();

	/**
	 * Polylang language active when Elementor wrote the option.
	 *
	 * @var string
	 */
	private static string $write_language = '';

	/**
	 * Registers the guard on writes of the cache option.
	 *
	 * Runs on every request, MCP or not, since the writes that break the cache
	 * usually come from wp-admin or the Elementor editor.
	 *
	 * @return void
	 */
	public static function register(): void {
		if ( self::$registered ) {
			return;
		}

		self::$registered = true;

		add_action( 'add_option_' . self::OPTION, static function (): void { self::mark( 'add' ); }, 10, 0 );
		add_action( 'update_option_' . self::OPTION, static function (): void { self::mark( 'update' ); }, 10, 0 );
		add_action( 'delete_option_' . self::OPTION, static function (): void { self::mark( 'delete' ); }, 10, 0 );
	}

	/**
	 * Whether the guard is switched on.
	 *
	 * @return bool True when it should act.
	 */
	public static function guard_enabled(): bool {
		/**
		 * Filters whether Meta MCP repairs Elementor Pro's conditions cache when
		 * a write leaves templates or snippets out of it.
		 *
		 * @since 1.8.1
		 *
		 * @param bool $enabled Default true.
		 */
		return (bool) apply_filters( 'meta_mcp_conditions_cache_guard', true );
	}

	/**
	 * Notes a write of the cache option, to be checked at shutdown.
	 *
	 * @param string $trigger add, update or delete.
	 *
	 * @return void
	 */
	public static function mark( string $trigger ): void {
		if ( self::$rebuilding || ! self::guard_enabled() ) {
			return;
		}

		if ( empty( self::$pending ) ) {
			self::$write_language = self::current_language();
			add_action( 'shutdown', array( self::class, 'check_on_shutdown' ), 0 );
		}

		self::$pending[] = $trigger;
	}

	/**
	 * At the end of a request that wrote the option: rebuild it if it lost entries.
	 *
	 * @return void
	 */
	public static function check_on_shutdown(): void {
		$triggers      = array_values( array_unique( self::$pending ) );
		self::$pending = array();

		if ( empty( $triggers ) || ! ElementorSupport::is_pro_active() ) {
			return;
		}

		try {
			$before = self::inspect();

			if ( $before['healthy'] ) {
				return;
			}

			$rebuild = self::rebuild();
			$after   = self::inspect();

			self::log(
				array(
					'time'           => gmdate( 'Y-m-d H:i:s' ) . ' UTC',
					'triggers'       => $triggers,
					'language'       => self::$write_language,
					'request'        => self::describe_request(),
					'user_id'        => get_current_user_id(),
					'missing_before' => count( $before['missing'] ) + count( $before['wrong_location'] ),
					'missing_ids'    => array_slice( array_column( array_merge( $before['missing'], $before['wrong_location'] ), 'id' ), 0, 20 ),
					'repaired'       => $rebuild['rebuilt'] && $after['healthy'],
					'missing_after'  => count( $after['missing'] ) + count( $after['wrong_location'] ),
					'error'          => $rebuild['error'],
				)
			);
		} catch ( \Throwable $e ) {
			// Never break the end of someone else's request.
			return;
		}
	}

	/**
	 * Rebuilds Elementor Pro's conditions cache with Polylang's language filter lifted.
	 *
	 * @return array{rebuilt: bool, error: string} Outcome.
	 */
	public static function rebuild(): array {
		$manager = ElementorSupport::conditions_manager();

		if ( ! $manager || ! method_exists( $manager, 'get_cache' ) ) {
			return array(
				'rebuilt' => false,
				'error'   => 'Elementor Pro\'s Theme Builder conditions manager is not loaded.',
			);
		}

		$error = '';

		self::$rebuilding = true;
		add_action( 'pre_get_posts', array( self::class, 'lift_language_filter' ), PHP_INT_MAX );

		try {
			$cache = $manager->get_cache();

			if ( is_object( $cache ) && method_exists( $cache, 'regenerate' ) ) {
				$cache->regenerate();
			} else {
				$error = 'Elementor Pro\'s conditions cache cannot be regenerated on this version.';
			}
		} catch ( \Throwable $e ) {
			$error = 'Elementor Pro failed while rebuilding its conditions cache: ' . $e->getMessage();
		} finally {
			remove_action( 'pre_get_posts', array( self::class, 'lift_language_filter' ), PHP_INT_MAX );
			self::$rebuilding = false;
		}

		return array(
			'rebuilt' => '' === $error,
			'error'   => $error,
		);
	}

	/**
	 * Removes Polylang's language restriction from a query run during a rebuild.
	 *
	 * Polylang restricts a query through the `lang` query var and a `language`
	 * tax_query clause, both set before `pre_get_posts`. WP_Query builds its tax
	 * query again after this action, so clearing both here returns templates
	 * and snippets in every language, and those with none.
	 *
	 * @param \WP_Query $query The query.
	 *
	 * @return void
	 */
	public static function lift_language_filter( $query ): void {
		if ( ! self::$rebuilding || ! $query instanceof \WP_Query ) {
			return;
		}

		$query->set( 'lang', '' );

		$tax_query = $query->get( 'tax_query' );

		if ( is_array( $tax_query ) ) {
			$query->set( 'tax_query', self::strip_language_clauses( $tax_query ) );
		}
	}

	/**
	 * Removes `language` taxonomy clauses from a tax_query, at any depth.
	 *
	 * @param array<mixed> $tax_query The tax query.
	 *
	 * @return array<mixed> The tax query without them.
	 */
	private static function strip_language_clauses( array $tax_query ): array {
		$clean = array();

		foreach ( $tax_query as $key => $clause ) {
			if ( ! is_array( $clause ) ) {
				$clean[ $key ] = $clause;
				continue;
			}

			if ( isset( $clause['taxonomy'] ) ) {
				if ( 'language' !== $clause['taxonomy'] ) {
					$clean[ $key ] = $clause;
				}
				continue;
			}

			$nested = self::strip_language_clauses( $clause );

			if ( ! empty( array_diff_key( $nested, array( 'relation' => true ) ) ) ) {
				$clean[ $key ] = $nested;
			}
		}

		return $clean;
	}

	/**
	 * Compares the cache with the published templates and snippets that have conditions.
	 *
	 * @return array<string, mixed> The comparison.
	 */
	public static function inspect(): array {
		$raw    = get_option( self::OPTION, false );
		$cached = array();

		if ( is_array( $raw ) ) {
			foreach ( $raw as $location => $items ) {
				if ( ! is_array( $items ) ) {
					continue;
				}

				foreach ( array_keys( $items ) as $id ) {
					$cached[ (int) $id ][] = (string) $location;
				}
			}
		}

		$expected       = self::expected();
		$missing        = array();
		$wrong_location = array();

		foreach ( $expected as $id => $item ) {
			if ( ! isset( $cached[ $id ] ) ) {
				$missing[] = $item;
			} elseif ( ! in_array( $item['location'], $cached[ $id ], true ) ) {
				$item['cached_location'] = implode( ', ', $cached[ $id ] );
				$wrong_location[]        = $item;
			}
		}

		return array(
			'option_exists'  => false !== $raw,
			'healthy'        => empty( $missing ) && empty( $wrong_location ),
			'expected_count' => count( $expected ),
			'cached_count'   => count( $cached ),
			'missing'        => $missing,
			'wrong_location' => $wrong_location,
		);
	}

	/**
	 * The published templates and snippets Elementor Pro should have cached.
	 *
	 * Read straight from the database, so no language filter applies. Only
	 * documents Elementor Pro gives a location count: a page template with
	 * stray conditions meta is never cached by Elementor either.
	 *
	 * @return array<int, array<string, mixed>> Keyed by post id.
	 */
	private static function expected(): array {
		global $wpdb;

		$placeholders = implode( ', ', array_fill( 0, count( self::POST_TYPES ), '%s' ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- placeholders built above.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT p.ID, p.post_type, p.post_title, m.meta_value FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = %s WHERE p.post_status = 'publish' AND p.post_type IN ( {$placeholders} )",
				array_merge( array( '_elementor_conditions' ), self::POST_TYPES )
			)
		);

		$expected = array();

		foreach ( (array) $rows as $row ) {
			$id = (int) $row->ID;

			if ( isset( $expected[ $id ] ) ) {
				continue;
			}

			$conditions = maybe_unserialize( $row->meta_value );

			if ( ! is_array( $conditions ) || empty( $conditions ) ) {
				continue;
			}

			$location = self::location_for( $id );

			if ( '' === $location ) {
				continue;
			}

			$expected[ $id ] = array(
				'id'         => $id,
				'title'      => (string) $row->post_title,
				'kind'       => 'elementor_snippet' === $row->post_type ? 'custom_code' : 'template',
				'location'   => $location,
				'conditions' => array_values( array_map( 'strval', $conditions ) ),
			);
		}

		return $expected;
	}

	/**
	 * The Theme Builder location Elementor Pro files a document under.
	 *
	 * @param int $post_id Post ID.
	 *
	 * @return string The location, or '' when it is not a Theme Builder document.
	 */
	private static function location_for( int $post_id ): string {
		try {
			$module   = ElementorSupport::theme_builder_module();
			$document = null;

			if ( $module && method_exists( $module, 'get_document' ) ) {
				$document = $module->get_document( $post_id );
			} elseif ( class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance->documents ) ) {
				$document = \Elementor\Plugin::$instance->documents->get( $post_id );
			}

			if ( ! is_object( $document ) || ! method_exists( $document, 'get_location' ) ) {
				return '';
			}

			return (string) $document->get_location();
		} catch ( \Throwable $e ) {
			return '';
		}
	}

	/**
	 * The repairs the guard has made, newest first.
	 *
	 * @return array<int, array<string, mixed>> Repair records.
	 */
	public static function repairs(): array {
		$log = get_option( self::LOG_OPTION, array() );

		return is_array( $log ) ? array_values( $log ) : array();
	}

	/**
	 * Records a repair.
	 *
	 * @param array<string, mixed> $entry The record.
	 *
	 * @return void
	 */
	private static function log( array $entry ): void {
		$log = array_slice( array_merge( array( $entry ), self::repairs() ), 0, self::LOG_LIMIT );

		update_option( self::LOG_OPTION, $log, false );
	}

	/**
	 * The Polylang language active right now, if any.
	 *
	 * @return string E.g. "curlang:ar" or "filter_lang:fr", or '' when none.
	 */
	public static function current_language(): string {
		if ( ! function_exists( 'PLL' ) ) {
			return '';
		}

		$pll = PLL();

		if ( ! is_object( $pll ) ) {
			return '';
		}

		foreach ( array( 'curlang', 'filter_lang' ) as $property ) {
			if ( isset( $pll->$property ) && is_object( $pll->$property ) && isset( $pll->$property->slug ) ) {
				return $property . ':' . (string) $pll->$property->slug;
			}
		}

		return '';
	}

	/**
	 * A short description of the current request, for the repair log.
	 *
	 * @return string E.g. "ajax:elementor_ajax", "rest:/mcp/wp-content", "GET /wp-admin/post.php?post=12&action=edit".
	 */
	private static function describe_request(): string {
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			return 'cli';
		}

		if ( wp_doing_cron() ) {
			return 'cron';
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read for logging only.
		if ( wp_doing_ajax() ) {
			return 'ajax:' . ( isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : '' );
		}

		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '';
		$uri    = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$path   = (string) wp_parse_url( $uri, PHP_URL_PATH );
		$extra  = array();

		foreach ( array( 'post', 'action', 'lang' ) as $param ) {
			if ( isset( $_GET[ $param ] ) && is_string( $_GET[ $param ] ) ) {
				$extra[ $param ] = sanitize_key( wp_unslash( $_GET[ $param ] ) );
			}
		}
		// phpcs:enable

		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			$path = 'rest:' . $path;
		}

		$description = strtoupper( $method ) . ' ' . $path . ( $extra ? '?' . http_build_query( $extra ) : '' );

		return substr( trim( $description ), 0, 200 );
	}
}
