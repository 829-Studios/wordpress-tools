# Changelog
All notable changes to 829 Studios WordPress Tools are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this
project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Added

- Filters for other plugins to protect their own data from the `829-tools` MCP abilities: `wpt_mcp_blocked_options` and `wpt_mcp_blocked_option_prefixes` add option names that can't be read, written or deleted, and `wpt_mcp_post_type_allowed` opens or closes a post type. The built-in option names can't be taken off the list.

### Changed

- The post and ACF field abilities now work only with post types that are public or have an admin screen. Internal ones, such as `customize_changeset`, `user_request` or another plugin's private storage, are refused. `get-post` still reads a revision of a post it can read.

### Security

- The `829-tools` abilities now follow WordPress's `unfiltered_html` rule in everything they save. Users without that capability, which includes every MCP role, could save scripts in post meta, ACF fields, options, menus and media captions, where WordPress doesn't filter them. Scripts, iframes, forms, inline SVG, event handlers and `javascript:` links are now refused there, and in post content they are refused with an error instead of being stripped without notice. Users who have the capability, such as administrators, can still save them, as in the editor. To refuse them from everyone, along with HTML file uploads, add `add_filter( 'wpt_mcp_restrict_html', '__return_true' );`.
- An MCP role that edited a post holding a script or iframe, such as a form embed a person added, removed it without notice, because WordPress strips it when such a user saves. `update-post` and `insert-block` now refuse to save those posts for users without `unfiltered_html`. Changing only meta or terms still works.
- The protected option names could be reached by writing them differently, such as `SiteURL` for `siteurl`, because the database ignores case and accents. `search-options` also listed `theme_mods_*`, and the user roles option wasn't protected on sites with a custom table prefix.

## [1.20.0] - 2026-12-21

### Added

- Sender rewrite, on by default. When a site sends mail from an address on an 829-owned domain such as `829llc.com` or `829studios.com` (or a subdomain), the From address is replaced with `no-reply@emailby829.com`. A site's own domain is never rewritten, so `829studios.com` still sends as itself, and it may also send as `829llc.com`. The From name, recipients and the site's admin email are untouched. A Reply-To on one of those domains is replaced as well; any other Reply-To, such as the person who filled out a form, is kept. Set the replacement address and the domains under **829 Settings → Email**, or override with `WPT_REWRITE_829_SENDER` / `WPT_SENDER_REWRITE_ADDRESS` or the `wpt_rewrite_829_sender` / `wpt_sender_rewrite_address` filters.
- **Export CSV** button on **829 Settings → 404 Monitoring**, which downloads every logged 404 for the selected period and site, not just the 100 shown in the table.
- When the daily 404 report email has more URLs than it lists (50 per site), it now attaches a CSV with the full list.
- Editors can now edit the privacy policy page, including with Quick Edit. WordPress normally limits this to administrators (super admins on multisite). Deleting the page and choosing which page is the privacy policy are still admin-only.
- `829-tools/insert-block` MCP ability: adds blocks to a post at a top-level position without resending the rest of its content. The existing blocks are kept as written, not rebuilt from parsed blocks (users without the `unfiltered_html` capability still get WordPress's usual filtering on save, as in the editor). Uses the same permissions as `update-post`.
- `829-tools/flush-rewrite-rules` MCP ability: rebuilds the rewrite rules, the same as saving **Settings → Permalinks**. For deploys that add or change post types, taxonomies, slugs or rewrites. Administrators and the MCP site manager role only.

### Fixed

- The `get-media` and `upload-media` MCP abilities gave local uploads-folder links for an image's resized versions. On sites that offload media to a CDN those links returned 404. They now match the links WordPress itself uses.
- 829 Settings now sits directly under Dashboard in the admin menu on every site. On sites where another plugin or theme reorders the menu it was pushed to the bottom, and elsewhere it sat above Dashboard.

## [1.19.0] - 2026-12-11

### Added

- MCP OAuth sign-in, on wherever **Enable MCP** is on. Claude and ChatGPT can connect by signing in to WordPress and approving access, instead of with an application password, and it works with Require Login. Only administrators and users with an MCP role can approve a connection, and only Claude and ChatGPT are accepted as clients. Deleting the connection's application password on the user's profile revokes access. The server URL is shown under **829 Settings → Integrations → Enable MCP**. Turn it off on a site with `add_filter( 'wpt_mcp_oauth_enabled', '__return_false' );`. Other plugins that bundle the same library, such as Imagify, follow this too.

### Fixed

- MCP abilities removed backslashes from what they saved, which broke block markup with escaped quotes or characters like `\u2192` in its attributes. Fixed in `create-post` and `update-post` (title, content, excerpt and meta), `update-acf-fields` (post and options page fields), media uploads (title, caption, description and alt text), menus and menu items, and `create-term`.

## [1.18.0] - 2026-12-03

### Added

- Gravity Forms reCAPTCHA: in v3 Enterprise settings, users without an @829llc.com email now only see the project and site key already saved on the site in the Project ID and Enterprise Site Key dropdowns, not every project and key on the connected Google account. Site-key lookups for other projects are blocked for them too, and they can't change the saved project or site key.
- Gravity Forms reCAPTCHA: in v3 Classic and v2 settings, users without an @829llc.com email now see the secret key as a masked, disabled field and can't change it. A site with no saved secret can still have one entered.
- Gravity Forms reCAPTCHA: once reCAPTCHA is set up, users without an @829llc.com email can't disconnect it, change the connection type or connect another Google account.
- **Restrict Gravity Forms reCAPTCHA Settings** setting (on by default) controls all of the Gravity Forms reCAPTCHA restrictions above. Turn it off for clients who manage their own reCAPTCHA keys.
- 404 monitoring, on by default. Counts visits to missing URLs per day with the last page that linked to them, skips common bot probes, and stores no IP addresses. Kept for 30 days and included in the Site Info endpoint for Apollo.
- The **829 Settings → 404 Monitoring** tab lists the most-visited 404s for today, the last 7 days or the last 30 days, with the page that linked to each. In Network Admin, pick the site to view.
- Optional daily 404 report email, set under **829 Settings → 404 Monitoring**. Network installs send one email covering every site, and staging/dev never send.
- `wp 829-tools 404s` and `wp 829-tools 404-digest` commands.

### Changed

- 829 Settings is now the first item in the admin menu instead of living under Settings, and its options are split into tabs (Login & Security, Permissions, Content, Visibility, 404 Monitoring, Integrations, Updates), each with its own submenu link. Old Settings → 829 Settings links redirect to the new page.
- Two-Factor Authentication is no longer required for member-only accounts: users whose only roles are `subscriber` or `customer` (WooCommerce) and who can do nothing beyond `read`. Every other role still requires it, including a staff role on another site in a multisite network. Members who choose to set up 2FA still confirm it by email. Sites can add their own member roles with the `wpt_two_factor_exempt_roles` filter, and extra member capabilities with `wpt_two_factor_exempt_capabilities`.

### Fixed

- Editors picked up admin capabilities from plugins that lock their own post types to one: `manage_options` from ACF (Settings screens, field groups and other admin-only pages), `manage_woocommerce` from WooCommerce (all WooCommerce settings, including payment gateways) and `wpcode_edit_snippets` from WPCode (PHP snippets and the file editor). Editors still get full access to custom post types, but only through post-style capabilities such as `edit_events` — never a plugin's admin capability.
- On single-site installs, the first save of 829 Settings reset a chosen update channel to Stable and cleared the No-Index Banner's excluded domains.
- On network-activated multisite installs, saving 829 Settings added a backslash before quotes and backslashes, such as in excluded domains.

## [1.17.0] - 2026-11-25

### Added

- Add a Protect 829 Admin Roles setting, on by default. Administrators without an @829llc.com email can no longer change the role of an 829 administrator, or remove them from a multisite site.
- Turn off the `/random/` redirect to a random post added in WordPress 7.2. Each visit runs an uncacheable `ORDER BY RAND()` query, and it can surface posts meant to stay out of search.
- `list-redirect-groups` and `create-redirect-group` MCP abilities, and `create-redirect` now accepts a `group` name as well as `group_id`.

### Fixed

- The `create-redirect` and `update-redirect` MCP abilities failed on every call because they wrote to columns the Redirection plugin doesn't have. They now save through Redirection itself, so new redirects get the match data Redirection needs to fire. 404/410 and other error codes are saved as error responses instead of being turned into 301s, and `hits` now shows the real hit count.

## [1.16.0] - 2026-11-16

### Fixed

- On WooCommerce sites, non-829 users who still need to set up Two-Factor Authentication were redirected out of wp-admin to My Account (or the homepage) and could never reach their profile to set it up. They are now sent to their profile page as intended.

## [1.15.0] - 2026-11-05

### Added

- Add option to require login to view sites (staging/dev only). When on, logged-out visitors are sent to the login page and REST requires login. Application passwords still work, so MCP works without basic auth. Uploads stay public. `WPT_REQUIRE_LOGIN` overrides the setting on any environment.

### Changed

- One staging domain list (829dev, 829stage, pec-dev, pec-stage, WP Engine) now drives the environment type, Force No-Index, Require Login and the No-Index Banner.

### Fixed

- `.dev` domains are no longer treated as local.
- Unrecognized `WP_ENVIRONMENT_TYPE` values such as `live` now count as production, as in core.
- Sites on the beta and branch update channels now get the newest pre-release build, and move to the stable release once it ships. Pre-releases are versioned `<version>-beta.<run>.<branch>`, so rebuilding a branch doesn't need a version bump.

## [1.14.0] - 2026-10-26

### Added

- `upload-media` MCP ability for adding files to the media library from a URL or base64 data; images require alt text.
- `list-terms`, `create-term`, and `assign-terms` MCP abilities for managing taxonomy terms on any post type.

### Changed

- The `terms` input on `create-post`, `update-post`, and `list-posts` now also accepts term names.

## [1.13.0] - 2026-10-22

### Changed

- **WPE Cache Clear Management** now always grants the **editor** role access to clear the WP Engine cache, and the setting is now a user picker instead of a role picker — add individual users to grant them the same access alongside editors. The editor role is automatically added to WP Engine's admin-bar visibility option, and configured users are also allowed to see the cache-clear toolbar link.

### Fixed

- **WPE Cache Clear Management** now works on multisite. WP Engine gates its cache-clear admin-bar link and network admin page on `manage_network` (not `manage_options`) on multisite, so qualifying users could see but not use the link; the scoped capability grant now covers whichever capability WP Engine checks.

## [1.12.0] - 2026-10-22

### Added

- **No-Index Banner**: a red warning banner on the frontend for logged-in 829 users when a page is set to no-index on what looks like a production domain. Known dev/staging domains (829dev, 829stage, WP Engine, `.local`) are skipped, and more can be excluded on the 829 Settings page.

## [1.11.2] - 2026-10-22

### Fixed

- Fixed the 2FA email confirmation form failing on WP Engine (Cloudflare 520). The form now posts to core's login form action, which WP Engine tags with `?wpe-login=true`.

## [1.11.1] - 2026-10-09

### Added

- **WPE Cache Clear Management** setting on the 829 Settings page (WP Engine hosts only): select existing user roles that can clear the WP Engine cache via the admin bar, without granting them `manage_options` or any other administrator-level access.

## [1.11.0] - 2026-09-21

Tooling and code style only. No functional changes.

### Added

- Added Husky and lint checks on pre-commit, pre-push, and a GitHub action to ensure code follows the PHP and JS linting rules.
- Added CLAUDE.md file for AI-assisted development guidelines.
- Added CHANGELOG.md file documenting current and all previous releases.

### Changed

- Bumped `@wordpress/scripts` `^31.4.0` → `^33.0.0`, the tooling behind `npm run zip`.

### Fixed
- Fixed all PHPCS errors including formatting and code style adjustments and a few minor adjustments.
- Fixed all JS linting errors - all just formatting inconsistencies.

## [1.10.0] - 2026-09-21

### Added

- 2FA activation now requires confirming the account's email address.
- Interstitial page blocking access until required 2FA setup is complete.
- **2FA Login Exceptions** setting, for integration accounts that authenticate with an
  application password and can't complete a 2FA challenge.

### Fixed

- Closed 2FA bypass routes: blocked `edit_users`/`edit_user`, restricted `admin-ajax`, and
  locked `user_email` changes until 2FA is enabled.

## [1.9.0] - 2026-09-15

### Added

- Opt-in release channels (`stable`, `beta`, `branch:<slug>`) via the **Plugin Update Channel**
  setting or the `WPT_UPDATE_CHANNEL` constant.

### Fixed

- Release channel edge cases: preserve the stored channel when the constant locks settings, tag
  the commit actually built, and lowercase channel values.

## [1.8.2] - 2026-08-13

### Added

- `Roles` class registering four dedicated MCP roles.

### Changed

- Only MCP Editor and MCP Site Manager can access every post; other MCP roles see only their own.

## [1.8.1] - 2026-07-27

### Added

- `get-block-info` MCP ability for core and custom React blocks.
- `allowed_blocks` attribute on MCP responses for ACF and `core/react` blocks.
- `wpt_mcp_block_list_entry` filter on `list-allowed-blocks`, plus `description`, `icon`, and
  `keywords` as default fields.
- Filter on `list-acf-blocks` so themes can attach extra data.

### Fixed

- PHPCS errors in the MCP class, including caching repeated queries on a property.

## [1.8.0] - 2026-06-22

### Added

- **Force No-Index on Staging and Dev Domains**.
- **Restrict 829 Credential Login**.
- Plugin version shown on the settings screen.

### Changed

- Renamed whitelist/blacklist to allow list / deny list.
- Sign-in redirects to wp-admin rather than the front-end homepage.
- `X-Robots-Tag` is sent on front-end requests only, skipping wp-admin, `admin-ajax`, and REST.

### Fixed

- No-index AJAX handlers return 403 with a translated message instead of 200 with a hardcoded
  string.

## [1.7.1] - 2026-06-08

### Added

- Smart Plugin Manager status in the Site Info API.
- Staging deploy workflow and `.wpe-push-ignore` rules.

## [1.7.0] - 2026-06-03

### Added

- `docs/WISHLIST.md`.

### Changed

- Split Plugin Management and Theme Management into separate settings.
- Dropped jQuery from the settings user-search assets.
- Cache-bust enqueued assets with `filemtime()` instead of the plugin version.

### Fixed

- Guard asset existence before calling `filemtime()`.

## [1.6.3] - 2026-05-13

### Added

- `RoleManagement` module extending Editor capabilities.

### Changed

- Anonymized user data in the activity log.

## [1.6.2] - 2026-04-17

### Changed

- **Restrict Plugin/Theme Management** enabled by default again.

### Fixed

- 2FA capability filter no longer assumes the capability argument is a string.

## [1.6.1] - 2026-04-09

### Added

- MCP support for posts.

## [1.6.0] - 2026-04-09

### Added

- MCP integration, exposing site content and abilities to MCP clients.

## [1.5.1] - 2026-03-18

### Fixed

- Multisite-aware API response shape.

## [1.5.0] - 2026-03-18

### Added

- Site Info API and Activity Log.
- Dashboard API key generation, storage, and read support.
- WP-CLI command for setting the API key.

## [1.4.6] - 2026-03-12

### Removed

- The `Headers` module and its settings.

## [1.4.5] - 2026-03-10

### Added

- Support for custom login URLs and post-login redirects in SSO.

## [1.4.4] - 2026-03-09

### Fixed

- PHP 7.4 compatibility.

## [1.4.3] - 2026-03-05

### Fixed

- On multisite, 829 users signing into a child site are added to it even when their account
  already exists network-wide.

## [1.4.2] - 2026-02-17

### Fixed

- Re-added `vendor/` so sites on older versions could still update.

## [1.4.1] - 2026-02-17

### Changed

- Update checker pulls the built release asset rather than repository source.

## [1.4.0] - 2026-02-11

### Added

- GitHub Actions workflow building the plugin zip, with `composer install` as part of the build.
- `package.json` with a `plugin-zip` script.

### Changed

- Renamed `plugin.php` to `wordpress-tools.php`.
- Version included in the zip filename.
- `vendor/` no longer committed; installed at build time.

### Fixed

- Linting: `wp_safe_redirect()` in place of `wp_redirect()`, and a suppressed
  `file_get_contents()` warning for a plugin-internal file.

## [1.3.2] - 2026-02-05

### Changed

- On multisite, users granted administrator are also granted super admin.

## [1.3.1] - 2025-12-23

### Changed

- Reverted 1.2.0's blanket block. Manually created @829llc.com accounts can use a password
  again; only SSO-created accounts are SSO-only.

## [1.3.0] - 2025-12-09

### Added

- 2FA required for non-829 users when the
  [Two-Factor plugin](https://wordpress.org/plugins/two-factor/) is active. Users without it are
  restricted to `read`.

## [1.2.0] - 2025-12-05

### Changed

- Password login blocked for all @829llc.com addresses. (Partially reverted in 1.3.1.)

## [1.1.0] - 2025-12-02

### Added

- Plugin Management module restricting plugin and theme management to 829 administrators, via
  capability filters so it works on WP Engine.

## [1.0.1] - 2025-11-24

### Fixed

- Settings checks and WP Engine environment detection.
- Update checker.

## [1.0.0] - 2025-11-17

Initial release.

### Added

- **SSO** with JIT user provisioning and dynamic role assignment. SSO-created accounts can't
  fall back to password login.
- **Strong password enforcement** via Zxcvbn and Have I Been Pwned, with a forced reset for weak
  passwords.
- **Reserved username protection** blocking generic usernames (`admin`, `root`, `test`).
- **Login attempt limiting** — per-IP cap and lockout window, configurable via
  `WPT_LOGIN_ATTEMPT_LIMIT` and `WPT_LOGIN_LOCKOUT_DURATION`, with a `clear-login-attempts`
  WP-CLI command.
- **REST API restriction**: authenticated-only, users-endpoint-only (default), or public.
- **Comment control**, **post password control**, and **author archive control**.
- **Security headers** module.
- **Admin customizations**: color-coded environment indicator and custom footer text.
- **829 Settings page**, restricted to @829llc.com in production, with multisite support.
- Self-updating from GitHub releases.

[1.20.0]: https://github.com/829-Studios/wordpress-tools/releases/tag/1.20.0
[1.19.0]: https://github.com/829-Studios/wordpress-tools/releases/tag/1.19.0
[1.18.0]: https://github.com/829-Studios/wordpress-tools/releases/tag/1.18.0
[1.17.0]: https://github.com/829-Studios/wordpress-tools/releases/tag/1.17.0
[1.16.0]: https://github.com/829-Studios/wordpress-tools/releases/tag/1.16.0
[1.15.0]: https://github.com/829-Studios/wordpress-tools/releases/tag/1.15.0
[1.14.0]: https://github.com/829-Studios/wordpress-tools/releases/tag/1.14.0
[1.13.0]: https://github.com/829-Studios/wordpress-tools/releases/tag/1.13.0
[1.12.0]: https://github.com/829-Studios/wordpress-tools/releases/tag/1.12.0
[1.11.2]: https://github.com/829-Studios/wordpress-tools/releases/tag/1.11.2
[1.11.1]: https://github.com/829-Studios/wordpress-tools/releases/tag/1.11.1
[1.11.0]: https://github.com/829-Studios/wordpress-tools/releases/tag/1.11.0
[1.10.0]: https://github.com/829-Studios/wordpress-tools/releases/tag/1.10.0
[1.9.0]: https://github.com/829-Studios/wordpress-tools/releases/tag/1.9.0
[1.8.2]: https://github.com/829-Studios/wordpress-tools/releases/tag/1.8.2
[1.8.1]: https://github.com/829-Studios/wordpress-tools/releases/tag/1.8.1
[1.8.0]: https://github.com/829-Studios/wordpress-tools/releases/tag/1.8.0
[1.7.1]: https://github.com/829-Studios/wordpress-tools/releases/tag/1.7.1
[1.7.0]: https://github.com/829-Studios/wordpress-tools/releases/tag/1.7.0
[1.6.3]: https://github.com/829-Studios/wordpress-tools/releases/tag/1.6.3
[1.6.2]: https://github.com/829-Studios/wordpress-tools/releases/tag/1.6.2
[1.6.1]: https://github.com/829-Studios/wordpress-tools/releases/tag/1.6.1
[1.6.0]: https://github.com/829-Studios/wordpress-tools/releases/tag/1.6.0
[1.5.1]: https://github.com/829-Studios/wordpress-tools/releases/tag/1.5.1
[1.5.0]: https://github.com/829-Studios/wordpress-tools/releases/tag/1.5.0
[1.4.6]: https://github.com/829-Studios/wordpress-tools/releases/tag/1.4.6
[1.4.5]: https://github.com/829-Studios/wordpress-tools/releases/tag/1.4.5
[1.4.4]: https://github.com/829-Studios/wordpress-tools/releases/tag/1.4.4
[1.4.3]: https://github.com/829-Studios/wordpress-tools/releases/tag/1.4.3
[1.4.2]: https://github.com/829-Studios/wordpress-tools/releases/tag/1.4.2
[1.4.1]: https://github.com/829-Studios/wordpress-tools/releases/tag/1.4.1
[1.4.0]: https://github.com/829-Studios/wordpress-tools/releases/tag/1.4.0
[1.3.2]: https://github.com/829-Studios/wordpress-tools/releases/tag/1.3.2
[1.3.1]: https://github.com/829-Studios/wordpress-tools/releases/tag/1.3.1
[1.3.0]: https://github.com/829-Studios/wordpress-tools/releases/tag/1.3.0
[1.2.0]: https://github.com/829-Studios/wordpress-tools/releases/tag/1.2.0
[1.1.0]: https://github.com/829-Studios/wordpress-tools/releases/tag/1.1.0
[1.0.1]: https://github.com/829-Studios/wordpress-tools/releases/tag/1.0.1
[1.0.0]: https://github.com/829-Studios/wordpress-tools/releases/tag/1.0.0
