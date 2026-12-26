# Pollido 0.3.4 — Final Report (Sprint 3)

> Date: 22 December 2026 · Version: 0.3.4 · Status: Ready for release
> Scope: `wpPluginPollido` plugin — Sprint 1 (security), Sprint 2 (test environment cleanup), Sprint 3 (release preparation)

---

## 1. Summary

A single workstream was carried out from 0.3.3 to 0.3.4: the **server-preferred `userId` for logged-in users** security hardening. In addition, the test environment was cleaned and the package was rebuilt as 0.3.4. There are no other functional changes in the codebase.

## 2. Changed Files (0.3.3 → 0.3.4)

| File | Change |
|------|--------|
| `includes/class-pollido-plugin.php` | `create_page_context()`: the client `userId` is ignored while logged in, the server identity (`wp_<id>`) is preferred + PHPCS style cleanup |
| `includes/class-pollido-admin.php` | PHPCS style cleanup (`phpcbf` alignment fixes + `render_test_form()` parameter rename) |
| `includes/class-pollido-rest.php` | `event()` endpoint: same server-preference pattern |
| `tests/UserIdentityTest.php` | **New** — 4 unit tests (anonymous/logged-in × non-empty/empty `userId`) |
| `pollido.php` | `Version: 0.3.4` + `POLLIDO_WP_VERSION` |
| `package.json` | `version: 0.3.4` |
| `README.md` | SVN release references 0.3.4 + translated to English |
| `readme.txt` | `Stable tag: 0.3.4`, Upgrade Notice + Changelog entries |
| `tools/build-translations.php` | `Project-Id-Version: Pollido 0.3.4` |
| `languages/pollido.pot`, `*.po`, `*.mo` | Regenerated (181/181 strings, version headers updated) |

Commits: `27aade9` (fix) → `2b7447d` (chore: version) → `716eddc` + `9baa02c` (docs) → `b3515a7` (report) → style cleanup → readme languages (README.md EN).

> Note (26 December 2026): The plugin sources were later converted to English and the readmes were consolidated into a single English `readme.txt` for the WordPress.org submission; see `docs/wp-org-submission.md`.

## 3. userId Server Preference (Security Fix)

**Previous state (weakness, low-medium):** The `/context`, `/page` and `/event` routes accepted the client-provided `userId` without verification. A visitor could attribute events to another user (e.g. an administrator) in their own analytics.

**New state:**

- **Logged-in user:** The identity is always the server-calculated `wp_<id>` value (`get_pollido_user_id()`); the client-provided `userId` is ignored. The `pollido_wp_user_id` filter or `Pollido.identify()` can be used for a custom identity.
- **Anonymous visitor:** The client `userId` is honoured — the manual `Pollido.identify()` flow is preserved.
- Applied in: `Pollido_Plugin::create_page_context()` and `Pollido_REST::event()`.

**Verification:** `tests/UserIdentityTest.php` — all 4 scenarios green:

1. Anonymous + client `userId` → client value preserved (`loginState: 0`).
2. Logged-in + client `userId` → server identity `wp_<id>` (`loginState: 1`), client value ignored.
3. Logged-in + empty `userId` → `wp_<id>` again (regression guard).
4. Anonymous + empty `userId` → remains anonymous.

## 4. Event List

**Server-side standard events** (`Pollido_Standard_Events`):

- Always: `Coupon Applied`, `Login`, `Sign Up`
- Only when automatic event tracking (GA4/Meta Pixel) is **off**: `Product Viewed`, `Add To Cart`, `Remove From Cart`, `Search`, `Category Viewed`, `Begin Checkout`

**Client/SDK side:** `page_view` (when page view tracking is enabled), `purchase` (classic checkout, block checkout `order-received` fallback and `woocommerce_thankyou` — guaranteed once across all three), `view_item`, `add_to_cart`, `remove_from_cart`, `begin_checkout`, `search`; the `identify`/`reset` identity flow reconciles with the server `userId`.

Because the event queue is synchronized with `$_COOKIE`, events queued within the same request are not dropped (0.3.3 fix, protected by a regression test).

## 5. Test and Quality Results

| Check | Result |
|-------|--------|
| PHPUnit | ✅ 23 tests / 73 assertions (19 existing + 4 new) |
| PHPCS | ✅ 0 errors / 0 warnings (completely clean) |
| `php -l` (all PHP files) | ✅ clean |
| `node --check` (4 JS files) | ✅ |
| Translation build | ✅ 181/181 (en_US + tr_TR), `.mo` compiled with `msgfmt`, no diff on regeneration |
| Package | ✅ `build/pollido.zip` — 43 files, `Version: 0.3.4` |

## 6. Test Environment Cleanup (Sprint 2 summary)

- Test users (`muster`, `yeni_kullanici`), order #33, coupon `INDIRIM10` and product `Test Product` were deleted from the database; no orphaned meta/records remain. Only the administrator account is left.
- `pollido_settings` restored to a production-like state: `api_base_url=https://api.pollido.com`, `api_key=""`, `debug=0`.
- No mock API process/file remains; test logs in `wc-logs` were deleted.
- Package scan: `muster` / `yeni_kullanici` / `localhost:8888` / `127.0.0.1:9001` / `pk_test_1234567890` → **zero traces**.

## 7. Package and Installation

Package: `build/pollido.zip` (covered by `.gitignore`, not committed; contains only runtime files — `docs/`, `tests/`, `tools/`, `vendor/` are not included).

Installation path:

1. WordPress Admin → **Plugins → Add New → Upload Plugin**
2. "Choose File" → `build/pollido.zip` → **Install Now**
3. **Activate** the plugin → enter the API key under **Pollido > Settings** and run the connection test.

Note: If the test site (`/Applications/MAMP/htdocs/wordpress`) has 0.3.1 installed, this zip will update it.

## 8. Known Non-Blocking Items

- ~~52 PHPCS style warnings~~ **resolved:** The 50 alignment warnings present since 0.3.3 were fixed with `phpcbf`, and the remaining 2 ReservedKeywordParameter warnings were cleared by renaming the `render_test_form()` parameters (`$class`, `$return` → `$button_class`, `$return_page`). PHPCS now reports no errors **or** warnings; the changes are purely cosmetic (`git diff -w` is empty).
- The `wp-plugin-test/` directory (outside the repository, empty `docker-compose.yml` skeleton) is out of scope for Sprint 2 and was not deleted.

---

**Conclusion:** 0.3.4 is ready for release with the security hardening, a clean test environment and a complete verification chain.
