# Pollido — WordPress.org Submission Checklist

> Date: 26 December 2026 · Version: 0.3.4
> Slug: `pollido` (available on wordpress.org) · Account: `@pollido` (exists)

## Completed blockers

| Item | Status | Notes |
|------|--------|-------|
| English `readme.txt` | ✅ | WordPress.org directory format; `Contributors: pollido`, `Tested up to: 7.2` (current WP version), 5 tags, 3 screenshot captions. It is the only readme in the repository; no locale-specific readmes are bundled. |
| External Services disclosure | ✅ | Pollido API (`https://api.pollido.com`) and Google Fonts are documented with the service, when it is used, what data is sent, why, and privacy policy/terms links. It states clearly that no external request is made until an API key is saved. |
| Privacy policy content | ✅ | `Pollido_Plugin::add_privacy_policy_content()` (on `admin_init`) adds a suggested section to **Settings > Privacy**. |
| Translations | ✅ | All 185 strings translated in both catalogs (en_US mirrors the English source, tr_TR contains the Turkish translations). POT/PO/MO regenerated. |
| Package hygiene | ✅ | `assets/screenshots` is excluded from the runtime package and from the SVN `trunk`/`tags` copies; screenshots are copied only to the repository-level SVN `assets/` folder. |
| Automated checks | ✅ | PHP 7.4 + 8.2 lint, PHPCS 0 errors/warnings, PHPCompatibilityWP clean, PHPUnit 23 tests / 73 assertions, JS syntax, translation verification. |
| Plugin Check (PCP) | ✅ 0 errors | 31 warnings: direct atomic queries against the `wp_pollido_guards` table (intentional, prepared SQL) and `load_plugin_textdomain()` kept for the self-hosted package. Not errors; intentionally excluded in the PHPCS configuration with rationale. |
| Packages | ✅ | `build/pollido.zip` (38 files, top-level `pollido/` folder), `build/svn/pollido/{assets,trunk,tags/0.3.4}`. |

## User action required before submission

1. **Publish the Privacy Policy and Terms of Use pages.**
   The External Services section of the readme links to these URLs; as of 26 December 2026 both return 404:
   - https://pollido.com/gizlilik-politikasi
   - https://pollido.com/kullanim-sartlari

   The review team checks that these links are live. If you use different URLs, update `readme.txt` (External Services), `includes/class-pollido-plugin.php` (privacy text URL), `tools/build-translations.php` (Turkish translation URL) and regenerate the translations and packages.
   (The site footer links currently use `href="#"`; publishing the privacy notice and cookie policy pages as well is recommended.)

2. **Final clean-install smoke test** (recommended): install `build/pollido.zip` on a fresh WordPress 7.2 + PHP 7.4/8.2 site; activate it, confirm the Pollido suggestion appears on **Settings > Privacy**, verify that no external request is made on the front end without an API key, and that the table/settings are deleted on uninstall.

## Submission steps

1. Go to https://wordpress.org/plugins/developers/ and fill in the **Submit a plugin** form:
   - Plugin name: **Pollido**
   - Description: use the English short description from the readme
   - WordPress.org username: `pollido`
   - ZIP: `build/pollido.zip` — regenerate with `tools/build-package.sh` if needed.
2. Wait for the review email; if there is feedback, reply with a corrected ZIP.
3. After approval, set the SVN password from your wordpress.org account:
   ```bash
   tools/build-svn-release.sh
   svn import build/svn/pollido/trunk  https://plugins.svn.wordpress.org/pollido/trunk/ -m 'Pollido 0.3.4'
   svn import build/svn/pollido/assets https://plugins.svn.wordpress.org/pollido/assets/ -m 'Pollido 0.3.4 assets'
   svn cp https://plugins.svn.wordpress.org/pollido/trunk \
       https://plugins.svn.wordpress.org/pollido/tags/0.3.4 -m 'Tag 0.3.4'
   ```
   If `svn` is not installed on the machine, run `brew install subversion`.
4. After the first sync (~15 minutes), the plugin is published in the directory. For later releases, bump `Stable tag` + `Version`, update `trunk` and create a new `tags/<version>`.
