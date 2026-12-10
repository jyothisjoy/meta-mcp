<?php
/**
 * Ability for reporting which content integrations are available.
 *
 * @package McpAdapter
 */

declare( strict_types=1 );

namespace WP\MCP\Abilities\Content;

use WP\MCP\Abilities\Support\AbilityRegistrar;
use WP\MCP\Abilities\Support\ContentSupport;
use WP\MCP\Abilities\Support\ElementorSupport;
use WP\MCP\Abilities\Support\MenuSupport;
use WP\MCP\Abilities\Support\CustomCodeSupport;
use WP\MCP\Abilities\Support\PolylangSupport;
use WP\MCP\Abilities\Support\NotFoundLogSupport;
use WP\MCP\Abilities\Support\RankMathSupport;
use WP\MCP\Abilities\Support\RankMathRedirectsSupport;
use WP\MCP\Abilities\Support\RedirectionSupport;
use WP\MCP\Abilities\Support\RedirectsBackend;
use WP\MCP\Abilities\Support\SeoBackend;
use WP\MCP\Abilities\Support\Settings;
use WP\MCP\Abilities\Support\YoastRedirectsSupport;
use WP\MCP\Abilities\Support\YoastSupport;
use WP\MCP\Abilities\Support\UserSupport;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

/**
 * Integrations Status - Reports what this site supports before anything is attempted.
 *
 * Without this, a client discovers that Elementor or Polylang is missing only
 * by calling an ability and reading the failure. One cheap call up front tells
 * it which half of the toolset is actually usable here.
 */
final class IntegrationsStatusAbility {

	/**
	 * Registers the ability.
	 *
	 * @return void
	 */
	public static function register(): void {
		AbilityRegistrar::register(
			'content-integrations-status',
			array(
				'label'               => 'Content Integrations Status',
				'description'         => 'Report what this WordPress site supports: whether Elementor, Elementor Pro, Polylang and Polylang Pro are active and at which versions, whether MCP content writing is enabled, whether the user abilities are switched on and which roles exist, what navigation menus and theme menu locations exist, whether the site-wide tools are on and which of Rank Math SEO, the Redirection plugin, the Rank Math Redirections module, Yoast SEO Premium redirects (and which one the redirect abilities use), which 404 logs redirects-404-log can read, Elementor Custom Code and a page cache plugin are present, and what the current user is allowed to do. Call this first to find out which content abilities will work here.',
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'success'        => array( 'type' => 'boolean' ),
						'plugin_version' => array( 'type' => 'string' ),
						'wordpress'    => array( 'type' => 'object' ),
						'menus'        => array( 'type' => 'object' ),
						'users'        => array( 'type' => 'object' ),
						'elementor'    => array( 'type' => 'object' ),
						'polylang'     => array( 'type' => 'object' ),
						'site_tools'   => array( 'type' => 'object' ),
						'permissions'  => array( 'type' => 'object' ),
						'writes_enabled' => array( 'type' => 'boolean' ),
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
	 * @param array $input Input parameters (unused).
	 *
	 * @return array<string, mixed> The site capabilities report.
	 */
	// phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- Required by the ability callback.
	public static function execute( $input = array() ): array {
		$user = wp_get_current_user();

		return array(
			'success'        => true,
			'plugin_version' => defined( 'META_MCP_VERSION' ) ? (string) constant( 'META_MCP_VERSION' ) : 'unknown',
			'writes_enabled' => ! is_wp_error( ContentSupport::require_writes_enabled() ),
			'wordpress'      => array(
				'version'    => get_bloginfo( 'version' ),
				'site_name'  => get_bloginfo( 'name' ),
				'site_url'   => home_url(),
				'post_types' => ContentSupport::allowed_post_types(),
			),
			'menus'          => array(
				'menu_count'         => count( MenuSupport::all_menus() ),
				'theme_locations'    => MenuSupport::registered_locations(),
				'assigned_locations' => MenuSupport::stored_locations(),
				'block_theme'        => MenuSupport::is_block_theme(),
				'navigation_posts'   => MenuSupport::navigation_posts(),
				'can_manage'         => current_user_can( MenuSupport::MANAGE_CAPABILITY ),
			),
			'users'          => array(
				'enabled'        => Settings::users_enabled(),
				'roles'          => UserSupport::role_slugs(),
				'default_role'   => (string) get_option( 'default_role' ),
				'can_list'       => current_user_can( 'list_users' ),
				'can_create'     => current_user_can( 'create_users' ),
				'can_promote'    => current_user_can( 'promote_users' ),
				'can_delete'     => current_user_can( 'delete_users' ),
				'multisite'      => is_multisite(),
				'password_note'  => 'No ability reads or sets a password. A new or locked-out account is reached by emailing its owner a link to set their own.',
			),
			'elementor'      => array(
				'active'               => ElementorSupport::is_active(),
				'pro_active'           => ElementorSupport::is_pro_active(),
				'version'              => ElementorSupport::version(),
				'enabled_post_types'   => ElementorSupport::is_active() ? ElementorSupport::supported_post_types() : array(),
				'library_available'    => post_type_exists( 'elementor_library' ),
			),
			'polylang'       => array(
				'active'            => PolylangSupport::is_active(),
				'pro_active'        => PolylangSupport::is_pro(),
				'version'           => PolylangSupport::version(),
				'languages'         => PolylangSupport::language_slugs(),
				'default_language'  => function_exists( 'pll_default_language' ) ? (string) pll_default_language( 'slug' ) : '',
				'synchronised_fields' => PolylangSupport::sync_settings(),
			),
			'site_tools'     => array(
				'enabled'             => Settings::site_tools_enabled(),
				'rank_math'           => array(
					'active'  => RankMathSupport::is_active(),
					'version' => RankMathSupport::version(),
				),
				'yoast'               => array(
					'active'  => YoastSupport::is_active(),
					'version' => YoastSupport::version(),
				),
				// What the seo-* abilities use without a "provider" input (null: neither is active).
				'seo_provider'        => SeoBackend::active()[0] ?? null,
				'comments_enabled'    => Settings::comments_enabled(),
				'forms_enabled'       => Settings::forms_enabled(),
				'redirection'         => array(
					'active'  => RedirectionSupport::is_active(),
					'version' => RedirectionSupport::version(),
				),
				'rank_math_redirections' => array(
					'active' => RankMathRedirectsSupport::is_active(),
				),
				'yoast_redirects'     => array(
					'active'  => YoastRedirectsSupport::is_active(),
					'version' => YoastRedirectsSupport::version(),
				),
				// What the redirects-* abilities use without a "provider" input (null: none is active).
				'redirects_provider'  => RedirectsBackend::active()[0] ?? null,
				'redirects_providers' => RedirectsBackend::active(),
				// The 404 logs redirects-404-log reads: per source, logging on and table present.
				'not_found_logs'      => NotFoundLogSupport::status(),
				'custom_code'         => CustomCodeSupport::is_available(),
				'page_cache'          => self::page_caches(),
				'can_manage_options'  => current_user_can( 'manage_options' ),
				'can_unfiltered_html' => current_user_can( 'unfiltered_html' ),
			),
			'permissions'    => array(
				'user_id'         => (int) $user->ID,
				'user_login'      => $user->user_login,
				'roles'           => array_values( (array) $user->roles ),
				'can_edit_posts'  => current_user_can( 'edit_posts' ),
				'can_publish'     => current_user_can( 'publish_posts' ),
				'can_edit_pages'  => current_user_can( 'edit_pages' ),
				'can_upload'      => current_user_can( 'upload_files' ),
				'can_manage_terms' => current_user_can( 'manage_categories' ),
				'can_manage_menus' => current_user_can( MenuSupport::MANAGE_CAPABILITY ),
				'can_manage_users' => current_user_can( 'edit_users' ),
			),
		);
	}

	/**
	 * Lists the page cache plugins purge-cache knows how to clear.
	 *
	 * @return string[] Cache plugin slugs.
	 */
	private static function page_caches(): array {
		$caches = array(
			'litespeed'      => defined( 'LSCWP_V' ),
			'wp-rocket'      => function_exists( 'rocket_clean_domain' ),
			'w3-total-cache' => function_exists( 'w3tc_flush_all' ),
			'wp-super-cache' => function_exists( 'wp_cache_clear_cache' ),
			'siteground'     => function_exists( 'sg_cachepress_purge_cache' ),
		);

		return array_keys( array_filter( $caches ) );
	}
}
