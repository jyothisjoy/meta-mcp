<?php
/**
 * Ability for checking and rebuilding Elementor Pro's conditions cache.
 *
 * @package McpAdapter
 */

declare( strict_types=1 );

namespace WP\MCP\Abilities\Elementor;

use WP\MCP\Abilities\Support\AbilityRegistrar;
use WP\MCP\Abilities\Support\ConditionsCacheSupport;
use WP\MCP\Abilities\Support\ContentSupport;
use WP\MCP\Abilities\Support\ElementorSupport;
use WP\MCP\Abilities\Support\SiteSupport;
use WP_Error;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

/**
 * Elementor Conditions Cache - Reports templates and Custom Code snippets missing
 * from Elementor Pro's conditions cache, and rebuilds it.
 */
final class ElementorConditionsCacheAbility {

	/**
	 * Registers the ability.
	 *
	 * @return void
	 */
	public static function register(): void {
		AbilityRegistrar::register(
			'elementor-conditions-cache',
			array(
				'label'               => 'Elementor Conditions Cache',
				'description'         => 'Check Elementor Pro\'s conditions cache, the saved list Elementor reads to decide which headers, footers, popups and Custom Code snippets print where. Lists published templates and snippets that have display conditions but are missing from it (they silently stop printing), and the automatic repairs this plugin has made. Use when Custom Code or a header/footer stopped showing although its settings look right. rebuild true rebuilds the list in every language and purges the page cache. Requires "manage_options".',
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'rebuild'     => array(
							'type'        => 'boolean',
							'description' => 'Rebuild the cache. Default false (report only).',
						),
						'purge_cache' => array(
							'type'        => 'boolean',
							'description' => 'With rebuild, also purge the page cache so cached pages pick up the snippets again. Default true.',
						),
					),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'success'          => array( 'type' => 'boolean' ),
						'healthy'          => array( 'type' => 'boolean' ),
						'option_exists'    => array( 'type' => 'boolean' ),
						'expected_count'   => array( 'type' => 'integer' ),
						'cached_count'     => array( 'type' => 'integer' ),
						'missing'          => array( 'type' => 'array' ),
						'wrong_location'   => array( 'type' => 'array' ),
						'polylang_context' => array( 'type' => 'string' ),
						'guard_enabled'    => array( 'type' => 'boolean' ),
						'recent_repairs'   => array( 'type' => 'array' ),
						'rebuilt'          => array( 'type' => 'boolean' ),
						'before'           => array( 'type' => 'object' ),
						'purged'           => array( 'type' => 'array' ),
						'note'             => array( 'type' => 'string' ),
						'error'            => array( 'type' => 'string' ),
						'error_code'       => array( 'type' => 'string' ),
					),
					'required'   => array( 'success' ),
				),
				'permission_callback' => array( AbilityRegistrar::class, 'allow_read' ),
				'execute_callback'    => array( self::class, 'execute' ),
				'readonly'            => false,
				'destructive'         => false,
				'idempotent'          => true,
			)
		);
	}

	/**
	 * Executes the ability.
	 *
	 * @param array $input Input parameters.
	 *
	 * @return array<string, mixed> The cache report.
	 */
	public static function execute( $input = array() ): array {
		if ( ! ElementorSupport::is_pro_active() ) {
			return AbilityRegistrar::failure(
				new WP_Error( 'elementor_pro_not_active', 'Elementor Pro is not active, so there is no conditions cache on this site.' )
			);
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			return AbilityRegistrar::failure(
				new WP_Error( 'insufficient_capability', 'The Elementor conditions cache requires the "manage_options" capability.' )
			);
		}

		$input   = is_array( $input ) ? $input : array();
		$rebuild = ContentSupport::to_bool( $input['rebuild'] ?? null, false );

		if ( ! $rebuild ) {
			return self::report( ConditionsCacheSupport::inspect() );
		}

		$writable = AbilityRegistrar::allow_write();

		if ( is_wp_error( $writable ) ) {
			return AbilityRegistrar::failure( $writable );
		}

		$before = ConditionsCacheSupport::inspect();
		$result = ConditionsCacheSupport::rebuild();

		if ( ! $result['rebuilt'] ) {
			return AbilityRegistrar::failure( new WP_Error( 'rebuild_failed', $result['error'] ) );
		}

		$response            = self::report( ConditionsCacheSupport::inspect() );
		$response['rebuilt'] = true;
		$response['before']  = array(
			'healthy'        => $before['healthy'],
			'option_exists'  => $before['option_exists'],
			'cached_count'   => $before['cached_count'],
			'missing'        => count( $before['missing'] ),
			'wrong_location' => count( $before['wrong_location'] ),
		);

		if ( ContentSupport::to_bool( $input['purge_cache'] ?? null, true ) ) {
			$purge              = SiteSupport::purge_caches( array() );
			$response['purged'] = $purge['purged'];
		}

		if ( ! $response['healthy'] ) {
			$response['note'] = 'Still missing after the rebuild, so Elementor Pro itself leaves these out: check each one opens in Elementor and has a valid template type and conditions.';
		}

		return $response;
	}

	/**
	 * Shapes an inspection for the response.
	 *
	 * @param array<string, mixed> $inspection From ConditionsCacheSupport::inspect().
	 *
	 * @return array<string, mixed> The response.
	 */
	private static function report( array $inspection ): array {
		return array(
			'success'          => true,
			'healthy'          => $inspection['healthy'],
			'option_exists'    => $inspection['option_exists'],
			'expected_count'   => $inspection['expected_count'],
			'cached_count'     => $inspection['cached_count'],
			'missing'          => $inspection['missing'],
			'wrong_location'   => $inspection['wrong_location'],
			'polylang_context' => ConditionsCacheSupport::current_language(),
			'guard_enabled'    => ConditionsCacheSupport::guard_enabled(),
			'recent_repairs'   => array_slice( ConditionsCacheSupport::repairs(), 0, 5 ),
			'rebuilt'          => false,
		);
	}
}
