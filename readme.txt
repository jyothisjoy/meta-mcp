=== Meta MCP ===
Contributors:      jyothisjoy
Tags:              mcp, ai, abilities-api, model-context-protocol, menus, elementor, polylang
Requires at least: 6.9
Tested up to:      7.0
Requires PHP:      7.4
Stable tag:        1.8.3
License:           GPL-2.0-or-later
License URI:       https://spdx.org/licenses/GPL-2.0-or-later.html

Model Context Protocol server for WordPress, with tools for editing and publishing content, navigation menus, Elementor layouts and Polylang translations.

== Description ==

Meta MCP bridges WordPress's Abilities API with the [Model Context Protocol (MCP)](https://modelcontextprotocol.io) specification, so AI agents can work with a WordPress site through a standard interface. It is a fork of the [WordPress MCP Adapter](https://github.com/WordPress/mcp-adapter) 0.6.1, extended with a second MCP server dedicated to content editing.

This plugin is not distributed through WordPress.org. Its `Update URI` points at [its own GitHub repository](https://github.com/jyothisjoy/meta-mcp), and updates are pulled from the releases published there, so WordPress.org can never overwrite it.

**Adapter features (from upstream):**

* **Ability-to-MCP Conversion** – Automatically converts WordPress abilities into MCP tools, resources, and prompts.
* **Multi-Server Management** – Create and manage multiple MCP servers with unique configurations.
* **Extensible Transport Layer** – Built-in HTTP and STDIO transports, plus support for custom transport protocols.
* **Flexible Error Handling** – Default WordPress-compatible error logging with support for custom, server-specific handlers.
* **Observability** – Zero-overhead metrics tracking with configurable handlers.
* **Permission Control** – Granular, configurable permission checking for all exposed functionality.

**Content editing (added in this fork):**

A second MCP server at `/wp-json/mcp/wp-content` exposes up to 85 first-class tools:

* **Content** – Query, read, create, update, publish, schedule and delete posts of any post type, plus custom fields (including underscore-prefixed fields an administrator allowlists), media uploads, in-place media file replacement that keeps the attachment id and URL, and media alt text, titles and captions (with a "missing alt text" listing). Resolve page URLs to post ids.
* **Taxonomy terms** – List, read, create, rename, move and delete categories, tags and custom taxonomy terms, with their Polylang language and translations.
* **Revisions** – List a post's revisions, compare one with the current version, and restore it; the current state is saved as a revision first, so a restore can itself be undone.
* **Comments** – List, approve, unapprove, spam, trash, edit, reply to and delete comments. Commenter IP addresses and browser details are never returned.
* **Find and replace** – Find text wherever it is stored - post fields, Elementor widgets on pages and in shared header/footer templates, Custom Code snippets, menu items - and replace it in one call, with a dry run and a phone-number mode that matches every formatting, including `tel:` links.
* **Users** – List, read, create, edit and delete user accounts, with roles and profile fields. Switched off by default, and no tool ever reads or sets a password.
* **Navigation menus** – List and read the site's menus as a nested tree, create and rename them, add, edit, move and remove individual items, write a whole menu structure in one call, and assign menus to the theme's locations. Items may point at a page, post, category, tag, post type archive or a custom URL, and every target is checked before it is written.
* **Elementor** – Read a layout as a flat, id-addressable list; patch individual widgets by element id; or read and replace the whole element tree. Writes route through Elementor's document API so the generated CSS and companion metas stay consistent. Read and edit the global kit's colours and typography.
* **Polylang and Polylang Pro** – Languages, per-post language assignment, linking translations, creating a translation that carries over terms, meta and the Elementor layout, term translations, on-demand structure sync, and string translations (Strings translations screen).
* **SEO (Rank Math or Yoast SEO)** – Read and write per-page SEO titles, descriptions, focus keywords, canonicals, robots and social fields on up to 100 posts in one call, find pages whose own robots or canonical override the site defaults, change the plugin's settings, and regenerate the XML sitemaps. With Yoast, each post's indexable is rebuilt after a write so the front end shows the change immediately.
* **Redirects** – List, create (singly or in bulk, exact or regex, 301/302/307/308 or 410), edit, enable, disable and delete redirect rules, in the Redirection plugin or Rank Math's Redirections module, whichever the site uses.
* **Elementor Custom Code** – List, read, create and edit Elementor Pro Custom Code snippets, including their code, location, priority and display conditions. Check and rebuild Elementor Pro's conditions cache, which is repaired automatically when a save in another language leaves snippets or templates out of it.
* **Site** – Read and change the Site Title, Tagline, homepage and other General/Reading settings from a fixed allowlist, and purge the page cache (LiteSpeed, WP Rocket, W3 Total Cache, WP Super Cache, SiteGround) and Elementor's CSS. Read a site health summary (versions, available updates, plugins, search engine visibility, cron, caching), and read and change LiteSpeed Cache settings, with credentials always redacted.
* **Form submissions** – Read Elementor Pro form submissions. Switched off by default, because submissions hold visitors' personal details.

Elementor, Polylang, Rank Math, Yoast SEO, LiteSpeed Cache and Redirection are optional (the redirect tools work with either Redirection or Rank Math → Redirections). When they are inactive, the relevant tools report that plainly instead of failing. The Rank Math, Redirection, Custom Code and site tools share a "Site-wide tools" switch on the settings screen.

Menu editing is gated on the same `edit_theme_options` capability WordPress uses for Appearance → Menus, and can be switched off entirely on the settings screen. On a block theme, the menu tools also report the Navigation blocks the theme uses, which are ordinary `wp_navigation` posts the content tools can already read and write.

== Installation ==

Copy the `meta-mcp` directory into `wp-content/plugins/` and activate it from the Plugins screen.

Requires WordPress 6.9 or newer (the Abilities API is included in core).

== Frequently Asked Questions ==

= Will this be overwritten by updates to the WordPress MCP Adapter? =

No. It uses its own plugin slug, so WordPress.org has nothing to match it against, and its `Update URI` header points at its own GitHub repository, which tells WordPress never to accept an update for it from WordPress.org.

= Where do updates come from, then? =

From the releases at [github.com/jyothisjoy/meta-mcp](https://github.com/jyothisjoy/meta-mcp). The plugin checks for a newer release roughly twice a day and, when it finds one, offers the update on Plugins → Installed Plugins exactly like any other plugin. There is nothing to configure.

To turn updates off on a particular site, add `define( 'META_MCP_DISABLE_UPDATE_CHECKER', true );` to its `wp-config.php`.

= Does this work with the menus under Appearance → Menus? =

Yes. Those classic menus have their own set of tools, because a menu item stores what it points at in post meta rather than in its title and content, so editing one as an ordinary post would corrupt it. Block themes that use Navigation blocks instead are reported by the same tools, and those blocks are readable and writable through the normal content tools.

= Do I need Elementor or Polylang? =

No. The content tools work on any WordPress site. The Elementor and Polylang tools activate only when those plugins are present; call the `content-integrations-status` tool to see what a given site supports.

== Changelog ==

= 1.8.3 =
* `update-media`: after an alt text change, clears Elementor's element cache on every page that shows the image (the page served the old alt text until the cache expired) and lists those pages as `used_in`.
* Rank Math post type archive titles and descriptions (`pt_<type>_archive_title`, `pt_<type>_archive_description`) are registered as Polylang strings in the group "Rank Math", so each language's archive can have its own (set with `polylang-set-string-translations` or Languages → Translations); the front end shows the current language's text.
* `content-integrations-status` / `redirects-404-log`: a 404 log that is on but has no table (Rank Math's 404 Monitor switched on without its installer running) now says how to fix it.

= 1.8.2 =
* Added `redirects-404-log`: the URLs that answered "page not found", read from Rank Math → 404 Monitor and the Redirection plugin's 404 log (both merged when the site keeps both). One row per URL with its hits, first and last time seen and the latest referrer and user agent; each row says whether a redirect rule already covers it. `unredirected_only` leaves those out, and files, attack probes (wp-login.php, .env...) and wp-admin / wp-content paths are left out unless `include_assets` is true. Read-only.
* The redirect tools (`redirects-list`, `redirects-create`, `redirects-update`, `redirects-delete`) now also work with Yoast SEO Premium → Redirects: `provider` takes `"yoast"`, and without it the active manager is used (Redirection, then Rank Math, then Yoast). Writes go through Yoast's own redirect manager, so its .htaccess / nginx export stays in step. Yoast rules have no id, hit count or on/off switch: each gets an id derived from its source (it changes when the source changes), and they cannot be created disabled or disabled.
* `content-integrations-status` reports Yoast SEO Premium redirects, every active redirect manager (`redirects_providers`) and which 404 logs can be read (`not_found_logs`).

= 1.8.1 =
* Fixed: Elementor Custom Code snippets, headers, footers and popups could stop printing site-wide a day or two after being published, although their settings were unchanged. Elementor Pro prints them only from a saved list (the conditions cache), and rebuilds that list with a query Polylang limits to the current language. Saving any template while a language was selected (the Elementor editor on a translated template, wp-admin with the language filter on) left out every template and snippet in other languages or with no language. Rebuilds made by this plugin now lift that filter.
* Added a guard that runs on every request, not only MCP ones: when anything writes the conditions cache and leaves out published templates or snippets that have display conditions, the cache is rebuilt in every language at the end of that request. Each repair is recorded with the time, the Polylang language active at the write, the request and the user. Turn it off with the `meta_mcp_conditions_cache_guard` filter.
* Added `elementor-conditions-cache`: lists the templates and snippets missing from the cache and the recent repairs, and with `rebuild` true rebuilds it and purges the page cache.
* `site-health` reports the state of the conditions cache and warns when anything is missing from it.

= 1.8.0 =
* The SEO abilities (`seo-get-posts`, `seo-update-posts`, `seo-get-settings`, `seo-update-settings`, `seo-regenerate-sitemap`) now also work with Yoast SEO. Without a `provider` input they use whichever is active (Rank Math when both are); every result says which `provider` it used. Yoast's robots, canonical, social and cornerstone fields are written to its own meta keys and the post's indexable is rebuilt, so the page head changes straight away; settings go through Yoast's own option validation.
* Added term tools: `list-terms`, `get-term`, `create-term`, `update-term`, `delete-term`. A tag created by `set-post-terms` could not be removed before.
* Added revision tools: `list-revisions`, `get-revision` (with a comparison against the current version), `restore-revision`.
* Added comment tools: `list-comments`, `update-comment`, `reply-comment`, `delete-comment`, with their own switch on the settings screen (on by default).
* Added `replace-media`: replaces an attachment's file and regenerates its sizes while keeping the attachment id and, by default, the URL, so every page that uses it shows the new image.
* Added `site-health`, `litespeed-get-settings` and `litespeed-update-settings`, `elementor-get-kit` and `elementor-update-kit`, `polylang-list-strings` and `polylang-set-string-translations`.
* Added read-only Elementor form submission tools (`elementor-list-form-submissions`, `elementor-get-form-submission`), off by default.
* `get-post` takes `include_protected_meta`, listing underscore-prefixed fields and whether each is writable. Settings → Meta MCP has a new list of protected fields the meta tools may write (exact keys, or prefixes ending in `*`). Fields owned by Elementor, Rank Math, Yoast and Polylang stay blocked.
* `set-post-meta` now fails, with the reason for each key, when none of the keys could be written; it used to report success.
* Fixed: the menu tools refused the numeric menu id that `list-menus` and `create-menu` return; `menu` now takes a number or a string.
* Fixed: `elementor-get-conditions` failed on a template with no Polylang language.
* Fixed: restoring a trashed draft that had no slug left its slug as `__trashed`.
* Fixed: a Rank Math regex redirect containing a backslash (`\d`, `\w`, `\.`) never matched, because Rank Math strips one level of backslashes before matching. Backslashes are now stored doubled so the pattern matches as written; `redirects-list` shows rules saved the old way with a `warning`.
* Fixed: an invalid canonical or social image URL such as "not a url" was stored as `http://not%20a%20url`. SEO URLs must now be http(s) URLs with a valid host; a path such as `/page/` is taken as a URL on the site.
* Rank Math: added `twitter_use_facebook`. Rank Math prints a post's own X (Twitter) title and description only when that is off, and it is on by default, so `twitter_title` and `twitter_description` used to have no visible effect. Setting either now switches it off; clearing both switches it back on.
* `replace-media` with `keep_filename: false` failed; fixed.
* `delete-term` on a taxonomy's default term now says why it is refused.
* Site settings now also cover search engine visibility (`blog_public`), permalinks (`permalink_structure`, `category_base`, `tag_base`, with the rewrite rules rebuilt), Discussion, Media image sizes, the site language (`WPLANG`, installed languages only) and the privacy policy page. `update-site-settings` takes `dry_run` and returns `warnings` for consequential changes.
* Smaller responses and tool list, for fewer tokens per session: Meta MCP's tools no longer list their output schemas, so each result is sent once (as text) instead of twice; results are encoded without escaped slashes or escaped Arabic, Russian and Chinese characters; tools of inactive plugins are no longer listed (filter `mcp_adapter_register_inactive_integrations` to list them); LiteSpeed tools are listed only with LiteSpeed active; `list-posts` and `list-terms` give translations as {lang: id} and leave out edit_link and date_gmt; `seo-get-posts` gives each post type's defaults once instead of on every post; long tool descriptions were shortened.
* Security: `list-posts` no longer shows other authors' drafts, pending or private posts to contributors and authors; published posts of non-public post types (form entries, bookings) need edit permission to read; password-protected content, rendered content and Elementor layouts are withheld from users who cannot edit the post, and cannot be copied into a translation; role changes are limited to the roles the user may assign (`editable_roles`) and need `promote_user` on that user; Elementor writes by users without `unfiltered_html` have their text run through kses and their custom CSS and attributes removed, and cannot add or change HTML, shortcode or code widgets; SEO settings reads hide credentials (OAuth tokens, API and licence keys) and writes refuse them; user meta reads hide login sessions, capabilities and credential-like keys; `set-post-meta` honours registered meta auth callbacks; the Elementor kit needs edit rights to read.
* Fixed: a second copy of the plugin, or the official MCP Adapter beside it, no longer causes a fatal error (`WP\MCP\constants()` was declared twice).
* Fixed: `list-revisions` loaded every revision with its Elementor layout and could run out of memory; it now loads one page without meta.
* Fixed: restoring a post from the trash brought it back as a draft; it now gets back the status it had.
* Fixed: `seo-regenerate-sitemap` with `flush_rewrites` rebuilt the rewrite rules inside the REST request, which can drop Polylang's rules and 404 archives; it now rebuilds them through a front-end request, as `update-site-settings` does. Sitemap warming stops after 45 seconds.
* Fixed: URL downloads for `upload-media` and `replace-media` time out after 60 seconds and are refused above the site's upload size limit.
* Fixed: an Elementor save that Elementor silently refused was reported as a success.
* Fixed: redirects that would loop (A to B with B to A, in one batch or with an existing rule) are refused.
* Fixed: a failed `set-menu-items` removes the items it had already added; a page cannot be made a child of its own descendant; `list-posts` and the template list include every language; `list-comments` totals are right for non-moderators; translations no longer copy the source page's canonical URL; phone matching treats "+971 (0)2" as "+971 2"; `replace-media` lists resized copies whose file names changed and purges the whole page cache; Site Health tests load the admin helpers they need; very large Elementor structures with settings are capped at about 300 KB.

= 1.7.0 =
* The redirect abilities (`redirects-list`, `redirects-create`, `redirects-update`, `redirects-delete`) now also work with Rank Math's Redirections module, not only the Redirection plugin. Without a `provider` input they use whichever is active (Redirection when both are); `provider: "rank_math"` or `"redirection"` picks one. Inputs and outputs are the same for both; every rule now says which `provider` it lives in.
* Rank Math rules are written through Rank Math's own `Redirection` model and `DB` class, so its source sanitiser and redirection cache run as they do in its admin screen. Exact sources are taken as paths or full URLs on the site; a regex starting `^/` is adjusted to `^` because Rank Math matches the path without its leading slash. Rank Math's extra comparisons are available as `match`: `contains`, `start` or `end`. Codes 301, 302, 307, 410 and 451 (a 303, 308 or 404 is refused with the code to use instead); Redirection-only options (group, position, query handling, trailing slash, title) are ignored there with a note. A rule whose target is its own source is refused as a loop.
* `redirects-create` now also returns `ids`, the ids of the rules it created.
* Added `elementor-insert-element`: adds a widget (or a container with widgets) before or after an existing element, as the first or last child of a container, or at the start or end of the page, without rewriting the rest of the layout. A widget at the top level is wrapped in a container or a section and column, the way the page is built. Returns the new element id; undo with `elementor-update-element`, operation `delete`. Text a page doesn't have yet (an intro under the H1, a lead paragraph) could not be added before: find / replace needs something to find.
* Fixed: a result field the output schema calls an object (`applied`, `translations`, `errors`, `changed`...) was sent as an empty JSON list `[]` whenever it was empty, and MCP clients that check results against the schema (the Python SDK does) rejected the whole response. `create-post` and `update-post` failed this way whenever nothing extra was applied, even though the post was saved. Every ability's result is now shaped to its output schema on the way out.
* `content-integrations-status` reports whether Rank Math's Redirections module is on, and which provider the redirect abilities use (`redirects_provider`). The redirect abilities are registered when either redirect manager is active.

= 1.6.0 =
* Added `find-text` and `replace-text`, which find and replace text wherever it is stored: post titles, excerpts and content; every text, link and repeater setting of every Elementor widget, on pages and in Elementor templates (headers, footers, global widgets, popups); Elementor Custom Code snippets; and menu item labels and custom link URLs. Each match reports the post, field, Elementor element id, widget type and setting path (e.g. `icon_list.2.text`), with context, and flags matches in templates, snippets and menus as shared by many pages. `update-post` could not do this, because on an Elementor page the visible text is not in `post_content`, and `elementor-update-element` needed the element id first.
* `match_mode: "phone"` matches a phone number however it is written - spaces, dashes, dots, non-breaking spaces, a "(0)" trunk prefix, "00" or "+", URL-encoded - including inside `tel:` and WhatsApp links. Compact matches (links, schema) are rewritten in compact form, formatted ones as the replacement is written. A partial number is never matched inside a longer one.
* `replace-text` has a dry run, can be limited by post ids, post types or Polylang language, changes at most 200 posts per call and says when more remain, and purges the page cache afterwards (the whole site, plus Elementor's element cache, when a shared template, snippet or menu changed). Elementor data is written through Elementor's document API, post fields through `wp_update_post`, so revisions are kept. Posts switched back from Elementor to the WordPress editor are left alone. Custom Code and menus follow the site-wide tools and menu tools switches, and their capabilities.
* Added `resolve-url`, which turns up to 100 page URLs or paths into post ids, post types, languages and the Elementor display condition that targets each page. Matches are confirmed against the post's own permalink, which also fixes Polylang sites where `url_to_postid()` returns the same slug in another language.
* Display conditions in `elementor-set-custom-code` and `elementor-set-conditions` may now be given as page URLs or paths, optionally prefixed `include:` or `exclude:`; they are resolved to `include/singular/<post_type>/<id>`. A URL that matches no post is refused with an explanation instead of a "malformed condition" error.
* Added `seo-regenerate-sitemap`, which clears Rank Math's sitemap cache (all sitemaps or given types), fetches the index and sitemaps so they are rebuilt at once, reports how many URLs each lists, and checks whether given URLs are, or are no longer, listed. Optionally flushes rewrite rules.
* Added `list-media`, which pages through the media library with a `missing_alt` filter, returning each image's URL, file name, title, caption, size and the post it was uploaded to: the input for bulk alt text with `update-media`.
* Fixed: saving an Elementor template through MCP (`elementor-set-data`, `elementor-update-element`, `replace-text`) could leave a header or footer without its display conditions or template type, because Elementor Pro's theme documents drop conditions not in the save payload. Both are now restored after every save when they were lost.
* `update-post` and `elementor-get-structure` now point to `replace-text` and `find-text` for text inside Elementor layouts and templates.

= 1.5.0 =
* Added Rank Math abilities. `seo-get-posts` reads a post's SEO title, description, focus keyword, canonical, robots and social fields, plus what Rank Math will actually print and where it comes from; its filters find posts whose own robots or canonical override the site default. `seo-update-posts` writes those fields on up to 100 posts in one call, with a dry run, and never half-updates a post. Clearing `canonical_url` makes a page canonical to itself; clearing `robots` hands it back to the post type default. `seo-get-settings` and `seo-update-settings` read and change the Titles & Meta, Sitemap and General screens, refuse unknown keys so typos are caught, and save nothing if any key is refused.
* Added Redirection abilities: `redirects-list`, `redirects-create` (bulk, exact or regex, 301/302/303/307/308, 404/410, with duplicate detection and an option to retarget the existing rule), `redirects-update` and `redirects-delete`. They go through Redirection's own models, so its validation and cache flush apply.
* Added Elementor Pro Custom Code abilities: `elementor-list-custom-code`, `elementor-get-custom-code` and `elementor-set-custom-code` read and write a snippet's code, location, priority, "always load jQuery" option and display conditions. Writing code requires `unfiltered_html`, as in wp-admin.
* Added `get-site-settings` and `update-site-settings` for Site Title, Tagline, homepage and other General/Reading settings. Only a fixed list is writable (extendable with `mcp_adapter_site_settings`); the site URL, admin email, registration and default role never are.
* Added `update-media` to set alt text, title, caption and description on existing media, by attachment id or by file URL (resized and "-scaled" variants are resolved), up to 100 at a time.
* Added `purge-cache`, which purges LiteSpeed Cache, WP Rocket, W3 Total Cache, WP Super Cache or SiteGround Optimizer for the whole site or specific posts, and clears Elementor's generated CSS on a full purge.
* New "Site-wide tools" switch on the settings screen (on by default) and `mcp_adapter_site_abilities_enabled` filter covering all of the above except `update-media`.
* Fixed: changing Elementor display conditions (`elementor-set-conditions`, and copying a header or footer in `polylang-create-post-translation`) deleted Elementor Pro's conditions cache. Elementor Pro never rebuilds that cache on its own, so every Elementor header, footer and conditioned Custom Code snippet stopped rendering until a template was next saved in wp-admin. The cache is now regenerated through Elementor Pro, as its own conditions editor does.
* `set-post-meta` now points `rank_math_*` keys to `seo-update-posts`, alt text to `update-media`, and Custom Code fields to `elementor-set-custom-code`, instead of a generic "protected" error. Keys a site has allowlisted with `mcp_adapter_content_writable_protected_meta` are still written directly.
* `content-integrations-status` now reports the site-wide tools, Rank Math, Redirection, Custom Code and any page cache plugin.
* Fixed a fatal error that took the whole site down when Meta MCP and the official MCP Adapter plugin were both active: both declared `WP\MCP\Autoloader`. Meta MCP's loader is now `WP\MCP\MetaMcpAutoloader`, and the two run side by side on the official plugin's adapter when it is newer.
* Fixed lost MCP sessions on sites running Rank Math. Rank Math bundles adapter 0.5.0 behind a plain Composer autoloader that jumps ahead of Meta MCP's, so the handlers, transport and session storage of every MCP server on the site came from 0.5.0, which lacks 0.6.0's fix for concurrent session writes. When two clients connected at once (for example a content server and an Elementor server for the same site starting together), about half of their sessions were dropped with "Session not found". A new guard keeps `WP\MCP` classes on the newest bundled copy chosen by the Jetpack autoloader. It only touches that namespace, and can be switched off with `META_MCP_DISABLE_ADAPTER_GUARD` or the `mcp_adapter_prefer_newest_adapter` filter. Elementor's, Rank Math's and WooCommerce's own MCP servers were tested against the result and keep working.

= 1.4.1 =
* Added `elementor-get-conditions` and `elementor-set-conditions`, which read and write an Elementor Pro Theme Builder template's display conditions. Elementor picks the header, footer or archive template for a request purely from these, so a template with none is never rendered and whichever template does match takes its place.
* On a multilingual site that is what leaves a translated page wearing the source language's header, with every link in its navigation pointing back at the source language. There was no way to repair it through MCP: `MetaSupport` blocks every `_elementor*` key, and the one code path that did copy conditions also overwrote the whole translated layout.
* `elementor-set-conditions` takes `copy_from_post_id` to lift the conditions off another template, rewriting any post or term ids they name to the target's language and reporting the ones with no translation in `untranslated_ids`. A condition naming a specific post, such as `include/singular/page/12`, would otherwise be copied onto a translation it can never match.

= 1.4.0 =
* Added user abilities: list users, get user, create user, update user and delete user, covering roles and every profile field.
* The user tools are **off by default** and have their own switch on the settings screen, alongside a `mcp_adapter_user_abilities_enabled` filter. Managing accounts is a different kind of power from editing content, so a site opts into it rather than inheriting it from an update.
* No ability reads or sets a password, and `user_pass` and `user_activation_key` never appear in a response. A new account gets a random password that is discarded; its owner reaches it through a password-set link emailed to them, either with `notify` on create or `send_password_reset` on update. Neither is sent unless it is asked for.
* Every call is checked against the real WordPress capability for the specific user being touched, and the things core's own user screens refuse are refused here too: deleting your own account, changing your own role, and an ordinary administrator modifying a network super admin.
* `delete-user` requires an explicit `confirm`, takes a `reassign` target for the deleted user's content, and says plainly that on multisite the account is only removed from the current site.
* `content-integrations-status` now reports whether the user tools are enabled, which roles exist, the site's default role, and what the current user may do with accounts.

= 1.3.1 =
* Fixed copied Elementor headers and footers losing their template type and display conditions. `copy_document()` wrote both before saving the elements, but Elementor's document API rewrites `_elementor_template_type` from the document it just saved, and Elementor Pro's theme documents drop conditions that are not part of the save payload. Both are now written afterwards.
* This is what made a translated header or footer inert: it was stored as a plain document with no conditions, so Elementor never rendered it, while the language it belonged to stopped falling back to the source template — leaving that language with no header at all.

= 1.3.0 =
* Added automatic updates from the plugin's GitHub releases, using Plugin Update Checker 5.7. Updates appear on Plugins → Installed Plugins like any other plugin, and nothing needs configuring on the site.
* `Update URI` now points at the plugin's GitHub repository rather than `false`. WordPress.org still cannot claim the slug or overwrite the plugin.
* Update checks are skipped on front-end requests, and can be turned off entirely with `define( 'META_MCP_DISABLE_UPDATE_CHECKER', true );`.

= 1.2.0 =
* Added navigation menu abilities: list menus, get menu, create, update and delete a menu, add, update and delete menu items, set a whole menu structure from a nested tree, list theme menu locations and assign menus to them.
* Menu targets (pages, posts, terms, archives and custom URLs) are validated before anything is written, and a bulk structure write is refused in full rather than leaving a half-built menu behind.
* Menu writing requires the `edit_theme_options` capability and can be turned off on the settings screen, or with the `mcp_adapter_menu_abilities_enabled` filter.
* `content-integrations-status` now reports the menu count, the theme's menu locations and their assignments, whether the theme is a block theme, and any Navigation block menus.
* Polylang sites: menu locations can be assigned per language, and the per-language assignments are reported alongside the site-wide ones.

= 1.0.0 =
* Forked from WordPress MCP Adapter 0.6.1 under its own plugin identity, with updates from WordPress.org disabled.
* Added a content MCP server at `/wp-json/mcp/wp-content` with 23 tools.
* Added content abilities: list post types, list posts, get, create, update, set status, delete, set terms, set meta, upload media, integrations status.
* Added Elementor abilities: get structure, get data, set data, update element, list templates.
* Added Polylang abilities: list languages, get post translations, set post language, link translations, create translation, set term language, sync to translations.
