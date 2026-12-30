# 829 Studios WordPress Tools

A comprehensive WordPress security and management plugin designed to enhance site security, streamline authentication, and provide centralized control over critical WordPress features.

## Features

- Single Sign-On (SSO) with 829 Studios authentication
- Centralized 829 Settings page for all plugin configurations
- Just-in-Time (JIT) user provisioning
- Dynamic role assignment
- Ability to disable comments
- Ability to disable post passwords
- Security hardening features
- Environment indicator in admin toolbar
- Automatic environment detection (Production/Staging/Development)
- 404 monitoring, with an optional daily email report


## Security

This plugin provides multiple layers of security protection:

### Authentication & Access Control
- **829 Studios SSO**: Secure single sign-on integration for 829 Studios team members
  - Users created via SSO can only login through SSO, preventing password-based attacks
  - Manually created @829llc.com accounts can still use password login
- **Two-Factor Authentication Enforcement**: Requires 2FA for non-829 users (when [Two-Factor plugin](https://wordpress.org/plugins/two-factor/) is active)
  - Non-SSO users without 2FA enabled have all capabilities restricted to read-only
  - Users are redirected to their profile page to set up 2FA
  - Only `read` capability is allowed until 2FA is configured
  - 829 Studios accounts (@829llc.com) are exempt as they use SSO
  - Member-only accounts are exempt: users whose only roles are `subscriber` or `customer` (WooCommerce), as long as those roles grant nothing beyond `read`. Any other role, a directly granted capability, or super admin still requires 2FA — on multisite, a staff role on any site in the network counts. Add a site's own member roles with the `wpt_two_factor_exempt_roles` filter (and any extra capabilities those roles carry with `wpt_two_factor_exempt_capabilities`):
    ```php
    add_filter( 'wpt_two_factor_exempt_roles', function ( $roles ) {
    	$roles[] = 'student';
    	return $roles;
    } );
    ```
  - Exempt members who choose to set up 2FA still confirm it by email, the same as required users
  - Individual accounts can be exempted via **External Email Users → 2FA Login Exceptions** on the 829 Settings page (intended for third-party integration accounts that can't complete a 2FA challenge)
- **Strong Password Enforcement**:
  - Validates password strength using the Zxcvbn library (medium strength or greater required)
  - Checks passwords against the Have I Been Pwned API to prevent compromised passwords
  - Prevents use of common weak passwords (123456, password, etc.)
  - Forces users with weak passwords to reset before accessing the site
- **Reserved Username Protection**: Blocks authentication with common/generic usernames (admin, root, test, etc.) to prevent brute force attacks
- **Login Attempt Limiting**: Prevents brute force attacks by:
  - Limiting login attempts (default: 10) per IP address within a 5-minute window
  - Locking out IP addresses (default: 15 minutes) after exceeding the limit
  - Using transients for performance (no permanent database bloat)
  - Automatically clearing limits after successful login
  - Configurable via `WPT_LOGIN_ATTEMPT_LIMIT` and `WPT_LOGIN_LOCKOUT_DURATION` constants

### Site Hardening
- **Restrict Plugin/Theme Management**: Optional setting to limit plugin and theme management to 829 administrators only:
  - Only users with @829llc.com email addresses can install, update, or delete plugins/themes
  - Works on all hosts including WP Engine (uses WordPress capabilities, not constants)
  - Restricts: install, activate, delete, update, edit, and upload for both plugins and themes
- **Protect 829 Admin Roles**: Optional setting (on by default) that stops anyone who isn't an 829 administrator from changing the role of an 829 administrator, or removing them from a multisite site.
- **Privacy Policy Editing**: Editors can edit the privacy policy page, which WordPress normally limits to administrators. Deleting it and choosing which page is used are still admin-only.
- **Password Protection Control**: Disallow post passwords which inherently don't work with caching.
- **REST API Restriction**: Configurable REST API access control with three levels:
  - Restrict all REST API access to authenticated users only
  - Restrict only the users endpoint to authenticated users (default)
  - Allow public access to all REST API endpoints
- **Require Login to View Site**: Optional, staging/dev only. Sends logged-out visitors to the login page and restricts REST to logged-in users, so a site can stay private without basic auth (which blocks MCP). Application passwords still work.
  - Uploads and other static files stay public
  - Allow REST login endpoints (e.g. JWT) with the `wpt_rest_api_allowlist` filter
  - `WPT_REQUIRE_LOGIN` overrides the setting, including in production
- **MCP OAuth Sign-In**: On whenever Enable MCP is on. Claude and ChatGPT can connect by signing in to WordPress and approving access, instead of with an application password. Only administrators and users with an MCP role can approve a connection, and only Claude and ChatGPT are accepted as clients (Cursor and Gemini don't yet support client ID metadata documents, which the library requires). Works with Require Login. Turn it off with the `wpt_mcp_oauth_enabled` filter. Uses [wp-media/mcp-oauth](https://github.com/wp-media/mcp-oauth).
- **MCP Safeguards**: Limits on what an AI agent can do through the `829-tools` abilities.
  - Unfiltered HTML follows WordPress's own rule. Users with the `unfiltered_html` capability can save scripts and iframes, as in the editor. From anyone else, including every MCP role, scripts, iframes, forms, inline SVG, event handlers and `javascript:` links are refused in post content, meta, ACF fields, options, menus and media captions. Embed blocks work for everyone. The allowed HTML is WordPress's list for posts, so `wp_kses_allowed_html` extends it.
  - A post that already holds such markup, for example a form embed, can't be edited by a user without `unfiltered_html`, because WordPress would strip it on save. The abilities refuse the edit and say so. Changing only its meta or terms still works.
  - For a site where an administrator's agent reads untrusted content, the `wpt_mcp_restrict_html` filter refuses unfiltered HTML from every user. There is no setting, because an agent could change one.
  - Give agents an MCP role for everyday content work. An administrator's application password can also use WordPress's own REST API, which these limits don't cover.
  - Only post types that are public or have an admin screen can be read or changed. Change that per type with `wpt_mcp_post_type_allowed`.
  - Site URLs, roles, keys and other critical options can't be read or changed. A plugin can protect its own:

    ```php
    add_filter( 'wpt_mcp_blocked_options', function ( $names ) {
    	$names[] = 'my_plugin_settings';
    	$names[] = 'options_my_field'; // An ACF options page field.

    	return $names;
    } );

    add_filter( 'wpt_mcp_blocked_option_prefixes', function ( $prefixes ) {
    	$prefixes[] = 'my_plugin_';

    	return $prefixes;
    } );
    ```
- **Random Post Redirect Disabled**: Turns off the `/random/` URLs added in WordPress 7.2, which redirect to a random post. Each visit runs an uncacheable `ORDER BY RAND()` query that bots can hammer, and it can surface posts meant to stay out of search.
- **Gravity Forms reCAPTCHA Project Privacy**: When the Gravity Forms reCAPTCHA add-on uses v3 Enterprise, non-829 users only see the project and site key already saved on the site in the Project ID and Enterprise Site Key dropdowns, so other clients' projects and keys on the connected Google account stay hidden. Site-key lookups for any other project are blocked for them as well, and they can't change the saved project or site key, so v3 Enterprise must be set up by an 829 user. In v3 Classic and v2 modes, a saved secret key is shown to them as a masked, disabled field and can't be changed; the real key is never sent to their browser. A site with no saved secret can still have one entered. Once reCAPTCHA is set up, they can't disconnect it, change the connection type or connect another Google account. Controlled by **Restrict Gravity Forms reCAPTCHA Settings** (on by default); turn it off for clients who manage their own reCAPTCHA keys.


### Access Management
- **Restricted Settings Access**: 829 Settings page only accessible to:
  - Users with @829llc.com email addresses (production)
  - Any administrator (local development environments)
- **Network/Multisite Support**: All settings work seamlessly in both single-site and network-activated configurations


## Admin Customizations

### Environment Indicator
The plugin automatically adds a color-coded environment indicator to the WordPress admin toolbar, making it easy to identify which environment you're working in:

- **🔴 Production** (Red): Live production sites
- **🟡 Staging** (Orange): Staging environments (automatically detected for 829dev.com, 829stage.com, pec-dev.com, pec-stage.com, wpengine.com and wpenginepowered.com domains and their subdomains)
- **🟢 Development** (Green): Local development environments

The environment type is automatically detected based on domain or can be set via the `WP_ENVIRONMENT_TYPE` constant in `wp-config.php`. The same domain list decides where Force No-Index and Require Login apply and where the No-Index Banner is skipped, so a staging site on its own domain should set `WP_ENVIRONMENT_TYPE` to `staging`.

### Other Customizations
- Custom admin footer text crediting WordPress and 829 Studios


## 404 Monitoring

Every front-end 404 is counted per URL per day, along with the last page that linked to it. Rows are kept for 30 days (max 10,000 per site) in the `{base_prefix}wpt_404_log` table. Once a site logs 10,000 different URLs in one day, new URLs aren't added until the next day, though hits on URLs already logged still count.

- **Skipped:** non-GET requests, requests with no user agent, 404 pages served with another status (e.g. Redirection's "410 Gone" rules), and common bot probes (dotfiles like `.env`, `.php` and backup/config extensions, `wp-admin`/`wp-includes`/plugin/theme paths, `ads.txt`, `apple-touch-icon` and similar). Add your own with the `wpt_404_ignore_patterns` filter.
- **Not stored:** IP addresses, user agents and query strings.
- **In the admin:** **829 Settings → 404 Monitoring** lists the top 100 URLs for today, the last 7 days or the last 30 days, with hits, the page that linked to each, and first/last seen. In Network Admin, pick the site to view. **Export CSV** downloads every URL for the selected period and site (up to 10,000, most-visited first).
- **Apollo:** the Site Info endpoint returns the top 100 URLs from the last 30 days under `not_found`.
- **Daily report:** add addresses under **829 Settings → 404 Monitoring** to get each calendar day's 404s by email just after midnight site time. Network installs send one email covering every site. The email lists up to 50 URLs per site; when a site has more, the full list for every site is attached as a CSV (up to 5 MB; if the mail server refuses it, the email is resent without it). Staging and dev never send.

```php
add_filter(
	'wpt_404_ignore_patterns',
	function ( $patterns ) {
		$patterns[] = '#^/legacy-feed/#';
		return $patterns;
	}
);
```

> Counts only include requests that reach WordPress. 404s served from the host's page cache, or missing static files the web server answers directly, aren't counted.

## Sender Rewrite

Many sites have `dev@829llc.com` as the admin email, and form plugins use it as the From address when a notification has none. When WordPress sends mail whose From address is on an 829-owned domain, the address is replaced with `no-reply@emailby829.com`. On by default.

- **Matched:** these domains and their subdomains, case-insensitively. The list is editable: `829analytics.com`, `829.dev`, `829digital.com`, `829inc.com`, `829llc.com`, `829studio.co`, `829studios.co`, `829-studios.com`, `829studios.com`, `829studios.org`, `829worldwide.com`, `sbscomms.com`, `sbscomms.net`, `strangebrewstrategies.com`.
- **The site's own domain:** a listed domain is skipped on a site that runs on it (or on a subdomain of it), so `829studios.com` still sends as `829studios.com`. The other listed domains are still rewritten there, except that `829studios.com` may also send as `829llc.com`.
- **Never matched:** 829's sending domains, `emailby829.com` and `829email.com`, and the replacement address's own domain, even if added to the list.
- **Changed:** only the From email address. The From name, To, Cc, Bcc, subject, body and attachments are left alone, and so is the site's admin email.
- **Replies:** a Reply-To on a matched domain is replaced with the replacement address too, whatever the From address is. Any other Reply-To (for example the person who filled out a form) is kept, and no Reply-To is ever added, so a message without one is answered to its From address.
- **Where:** the `wp_mail` arguments (a `From:` header), the `wp_mail_from` filter and `phpmailer_init`, all at the latest priority. A mailer plugin that forces its own From address still wins.
- **Settings:** **829 Settings → Email**. An empty or invalid replacement address, or one on a matched domain, falls back to the default.

A constant wins over a filter, which wins over the saved setting:

| | Constant | Filter |
|---|---|---|
| On/off | `WPT_REWRITE_829_SENDER` | `wpt_rewrite_829_sender` |
| Replacement address | `WPT_SENDER_REWRITE_ADDRESS` | `wpt_sender_rewrite_address` |

```php
define( 'WPT_REWRITE_829_SENDER', false );
add_filter( 'wpt_sender_rewrite_address', fn() => 'no-reply@example.com' );
```

> The mail service must be allowed to send for the replacement domain. That is DNS and mail-service setup outside this plugin.

## Requirements

- PHP 7.4 or higher
- WordPress 5.0 or higher
- Composer for dependency management

### Optional
- [Two-Factor plugin](https://wordpress.org/plugins/two-factor/) - Required to enforce 2FA for non-SSO users

## Installation

1. Install dependencies: `composer install`
2. Activate the plugin through WordPress admin or network admin (for multisite)
3. Configure settings under the top-level **829 Settings** menu (in Network Admin for network-activated multisite)

## Configuration

All settings are managed through the **829 Settings** menu, split into tabs (Login & Security, Permissions, Content, Visibility, 404 Monitoring, Email, Integrations, Updates):

- **Allow 829 Studios SSO**: Enable/disable SSO authentication
- **Disable Comments**: Remove comment functionality site-wide
- **Require Strong Passwords**: Enforce strong password requirements for all users
- **Enable Password Protected Content**: Allow password protected posts/pages
- **Restrict Plugin/Theme Management**: Limit plugin and theme management to 829 administrators only
- **Protect 829 Admin Roles**: Only 829 administrators can change the role of another 829 administrator
- **REST API Availability**: Control access to WordPress REST API endpoints
- **Require Login to View Site**: Require a WordPress login to view the site (staging/dev only)
- **Limit Login Attempts**: Enable/disable login attempt limiting (enabled by default)
- **404 Monitoring**: Log 404s (enabled by default) and choose who gets the daily 404 report email
- **Rewrite 829 Sender Addresses**: Replace 829-owned From addresses on outgoing mail (enabled by default; see [Sender Rewrite](#sender-rewrite))
- **Plugin Update Channel**: Which builds this site updates to — Stable, Beta, or a single branch (see [Releases](#releases))

## Constants

The following constants can be defined in `wp-config.php` to customize plugin behavior:

### Login Limiting
- `WPT_LOGIN_ATTEMPT_LIMIT` (default: `10`) - Maximum number of failed login attempts per IP address within the time window
- `WPT_LOGIN_LOCKOUT_DURATION` (default: `900`) - Lockout duration in seconds (default is 15 minutes)

### Settings Access
- `WPT_ALLOW_ADMIN_SETTINGS_ACCESS` (default: `false`) - If set to `true`, allows any administrator (or super admin on multisite) to access the 829 Settings page

### Require Login
- `WPT_REQUIRE_LOGIN` (default: not set) - `true` requires login to view the site on any environment, including production; `false` turns it off. Overrides the settings page, and survives staging refreshes from production. Purge the page cache after turning it on so previously cached pages aren't served

### Sender Rewrite
- `WPT_REWRITE_829_SENDER` (default: not set) - `true` or `false` turns the sender rewrite on or off. Overrides the settings page
- `WPT_SENDER_REWRITE_ADDRESS` (default: not set) - The replacement From address. Overrides the settings page. See [Sender Rewrite](#sender-rewrite)

### Updates
- `WPT_UPDATE_CHANNEL` (default: `stable`) - Which builds this site updates to. Overrides the settings page. See [Releases](#releases)

## WP-CLI Commands

This plugin provides WP-CLI commands for managing various features:

### Clear Login Attempts

Clear all login attempt transients, effectively unlocking any IP addresses that are currently locked out.

```bash
wp 829-tools clear-login-attempts
```

**Example output:**
```
Clearing login attempt transients...
Success: Cleared 5 login attempt transient(s).
```

### 404s

List the most-visited 404 URLs. `--days` (default 7, max 30), `--limit` (default 50), `--format=table|csv|json`.

```bash
wp 829-tools 404s --days=1
```

### Send the 404 Report

Send yesterday's 404 report now, to `--to` or the configured recipients. Unlike the daily email, this also sends from staging and dev.

```bash
wp 829-tools 404-digest --to=you@example.com
```

## Releases

Sites update themselves from GitHub releases. Which release a site sees depends on its **update channel**.

### Update channels

Set per site, either in `wp-config.php` (wins, and survives staging refreshes) or under **829 Settings → Plugin Update Channel**:

| Channel | Site updates to |
| --- | --- |
| `stable` *(default)* | Normal releases only. **Use this on production.** |
| `beta` | Newest pre-release, whichever branch it came from |
| `branch:<slug>` | Pre-releases from one branch only |

```php
define( 'WPT_UPDATE_CHANNEL', 'beta' );
```

> Settings-page values live in the database, so refreshing a staging site from production wipes them. Use the constant for anything permanent.

### Testing a branch on a staging site

1. **Actions → Publish pre-release → Run workflow**, pick your branch.
2. Add the `define()` from the release notes to the staging site's `wp-config.php`.
3. **Dashboard → Updates → Check again**, then update as normal.

The pre-release is built from your branch, published as `<version>-beta.<run>.<branch-slug>`, and deleted automatically when the branch merges or is deleted. After a fix, re-run the workflow; sites on that channel get the new build without a version bump.

> If `package.json` isn't above the latest release, the build uses the next patch version (`1.14.1-beta.…` after `1.14.0`).

### Release cycle

`main` is the next version in progress. Merging to it ships nothing; sites only update when a release is published.

1. **Start the cycle** with a PR that bumps `main` right after the previous release and adds an empty `## [Unreleased]` heading to the CHANGELOG, so feature PRs don't each add it. Pre-release builds are numbered from the bump.
   ```bash
   npm run set-version 1.15.0    # updates the plugin header, WPT_VERSION and package.json
   ```
2. **Merge feature PRs into `main`.** Each adds its CHANGELOG entry under `## [Unreleased]` and leaves the version alone. Merge only finished work, since anything on `main` ships with the next tag.
3. **Test the combined build** (optional): run **Publish pre-release** on `main`. Delete these builds after the release; they aren't cleaned up automatically.
4. **Release:** rename `## [Unreleased]` to `## [1.15.0] - <date>`, merge that, then tag `main`:
   ```bash
   gh release create 1.15.0 --target main --generate-notes
   ```
   Actions builds the zip and attaches it. Sites on `stable` pick it up within a day.

**Hotfix while `main` has unreleased work:** branch from the last release tag, release `1.14.1` from that branch, then merge it into `main`, keeping `main`'s version.

### When a branch merges

Move any site pinned to `branch:<slug>` back to `beta` or `stable`. Its pre-releases are deleted on merge, and a site left pinned silently stops seeing updates.

## Changelog

See [CHANGELOG.md](CHANGELOG.md) for the release history.

## License

MIT
