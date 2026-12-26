# Pollido Plugin — Sprint Plan

> Date: 22 December 2026 · Version: 0.3.4 · Status: All sprints completed — 0.3.4 ready for release
> Scope: `wpPluginPollido` plugin — `docs/sprint-plan.md`

This document collects the remaining work from the security audit and integration tests in sprint order. Each sprint ends with a verification condition; the next sprint depends on closing the previous one.

---

## Sprint 0 — Completed work (history)

| Work | Commit | Status |
|------|--------|--------|
| Standard event tracking module (`Coupon Applied`, `Login`, `Sign Up` always; when autoTrack is off, `Product Viewed`, `Add To Cart`, `Remove From Cart`, `Search`, `Category Viewed`, `Begin Checkout`) | `81bec94` | ✅ |
| `add_to_cart` parameter order fix (`product_id`, `quantity` order) | `3d9c7e4` | ✅ |
| `cart_item_removed` changed to read from `WC_Cart::removed_cart_contents` | `3d9c7e4` | ✅ |
| `purchase` fallback on the block checkout `order-received` page (works when disabled as well, with key verification) | `3d9c7e4` | ✅ |
| `identify`/`reset` — reconciliation with the server `userId` in JS | `3d9c7e4` | ✅ |
| `purchase` is sent only once on classic checkout (`$purchase_queued` early return) | `1336b2b` | ✅ |
| Event queue `$_COOKIE` synchronization | `1336b2b` | ✅ |
| Translations regenerated (181/181 preserved), version 0.3.3 | `2148085` | ✅ |

**Verification (as of 0.3.3):** 19 PHPUnit tests / 61 assertions ✅ · PHPCS 0 errors ✅ · `node --check` ✅ · `build/pollido.zip` built as 0.3.3 ✅

---

## Sprint 1 — Security hardening: userId trust ✅ (completed in 0.3.4)

**Goal:** For logged-in users, prefer the server-calculated `wp_<id>` instead of the `userId` sent by the client (browser/script). The client `userId` should only be honoured for **anonymous** visitors (and an explicit manual `Pollido.identify()` call).

### Identified weakness (low-medium)

The `/context`, `/page` and `/event` routes accepted the client-provided `userId` without verification. `create_page_context()` only fell back to `get_pollido_user_id()` when the value was **empty**; otherwise it used the client value. A visitor could attribute events to a different user in their own Analytics (e.g. impersonate an admin).

### Tasks

1. `includes/class-pollido-plugin.php` — ignore the client `userId` for logged-in users inside `create_page_context()`:
   ```php
   $user_id = $logged_in ? $this->get_pollido_user_id() : $this->sanitize_user_id( $user_id );
   ```
   Replace the existing `if ( '' === $user_id && $logged_in )` block with the server preference.
2. `includes/class-pollido-rest.php` — same pattern in the `event()` method:
   if `userId` is empty use `get_pollido_user_id()`; if it is **non-empty while the user is logged in**, prefer `get_pollido_user_id()` as well.
3. Version 0.3.3 → 0.3.4: `pollido.php`, `package.json`, `README.md`, `readme.txt`, `tools/build-translations.php`, translations regenerated.
4. Add a unit test (`create_page_context()` behavior) under `tests/`, compatible with the PHPUnit bootstrap.
5. Repeat PHPCS + PHPUnit + `node --check` + package build.

### Verification condition
- If a logged-out visitor sends `userId` → anonymous + client `userId` (manual identify behavior preserved).
- If a logged-in user makes the same call → server preference (`wp_<id>`), the client value is ignored.
- `purchase` is sent once on the block confirmation page; standard events are still sent once each (reaction regression).

### Completion note (22 December 2026)
- Server preference implemented in `create_page_context()` and REST `event()` (`includes/class-pollido-plugin.php`, `includes/class-pollido-rest.php`).
- `tests/UserIdentityTest.php` added: 4 tests (anonymous → client `userId`, logged-in → `wp_<id>`, empty `userId` regression, anonymous stays anonymous).
- Version bumped to 0.3.4; translations regenerated (181/181), POT/PO/MO up to date.
- Verification: 23 PHPUnit tests / 73 assertions ✅ · PHPCS 0 errors ✅ · `php -l` ✅ · `node --check` ✅ · `build/pollido.zip` 0.3.4, 43 files ✅.

---

## Sprint 2 — Test environment cleanup ✅ (completed on 22 December 2026)

**Goal:** Clean test leftovers (users, products, orders, coupons) from the environment; make sure no test data traces remain in the codebase/package.

### Identified leftovers (MAMP localhost:8888, `testWP` DB)

| Entity | Details |
|--------|---------|
| Users | `muster` (ID 2, customer), `yeni_kullanici` (ID 3, customer) |
| Product | `Test Product` (ID 31) |
| Coupon | `INDIRIM10` (ID 32, 10%) |
| Order | `#33` (customer ID 2) |
| Mock API | `node mock-pollido-api.js` — :9001 (API) + :9002 (log) |

### Tasks

1. Stop the mock API (`ps aux | grep mock-pollido-api`, SIGTERM).
2. Delete the `yeni_kullanici` and `muster` users (`WP user delete`).
3. Delete the test order and coupon; remove the test product or set it to "draft" (`WP wc shop_order delete`, `wc shop_coupon delete`, `wc product delete`).
4. Restore the `pollido_settings` value used during testing to a production-like state (e.g. `debug:0`).
5. `git status` — verify there are no test template traces (excluding `docs/`, `build/`).
6. Package check: search `unzip -l build/pollido.zip` for `muster`/`yeni_kullanici`/`localhost:8888`/`127.0.0.1:9001`/`pk_test_1234567890` — none of them may be in the package.

### Verification condition
- No test data remains on `/Applications/MAMP/htdocs/wordpress`.
- The package is rebuilt as 0.3.x and is clean; no test data is included in the zip.

### Completion note (22 December 2026)
- The mock API process was already stopped; `mock-pollido-api.js` does not exist in the project, nothing is listening on :9001/:9002.
- Users `muster` (2) and `yeni_kullanici` (3) deleted; only the administrator `ozan` (1) remains.
- Order #33 (including comments), coupon #32 (`indirim10`) and product #31 (`Test Product`) deleted; no orphaned postmeta/usermeta/term relationships remain.
- `pollido_settings` restored to a production-like state: `api_base_url=https://api.pollido.com`, `api_key=""`, `debug=0`.
- Test email and fatal-error logs in `wc-logs` deleted.
- `git status` clean; `build/pollido.zip` (0.3.4, 43 files) passed the `muster`/`yeni_kullanici`/`localhost:8888`/`127.0.0.1:9001`/`pk_test_1234567890` scan — no traces.
- Note: the MAMP MySQL process was kept running during the script and restored to its previous (stopped) state at the end.

---

## Sprint 3 — Release preparation and final report ✅ (completed on 22 December 2026)

**Goal:** Build the package from a clean test environment + version 0.3.4 and complete the final verification.

### Tasks

1. After Sprint 1 + 2 are complete: run `php -l`, `phpcs` (0 errors), `phpunit` (≥19 tests), `node --check`, `msgfmt` + `build-translations.php` again.
2. Build the package with `tools/build-package.sh build/pollido.zip` (verify 43 files with `unzip -l`).
3. `git add -A && git commit` — for version 0.3.4 with "fix: ..." + "chore: bump version to 0.3.4".
4. `.gitignore` — `build/` is already ignored; make sure the package does not go into the repository.
5. Final report: changed files, event list, server-preference userId status, test results, upload path for `build/pollido.zip` (WordPress Admin → Plugins → Upload dialog).

### Completion note (22 December 2026)
- Verification chain repeated: `php -l` ✅ · PHPCS 0 errors ✅ · PHPUnit 23 tests / 73 assertions ✅ · `node --check` ✅ · translations regenerated (181/181, no diff) ✅.
- Final `build/pollido.zip` built from the final code: 43 files, `Version: 0.3.4`; `build/` is in gitignore.
- Commits present: `27aade9` (fix) + `2b7447d` (chore: bump version to 0.3.4).
- Final report: `docs/final-report.md`.

---

## Handover notes

- **Sprint 1 → 2:** Changes added in Sprint 1 remain valid; security work must be completed before test data is deleted (otherwise manual testing may be removed).
- **Sprint 2 → 3:** The Sprint 3 package must be built from the **last** clean environment + final code; remember the packages built before Sprint 1/2.
- **Package distribution:** The package is `build/pollido.zip` (in gitignore, not committed). Installation path: WordPress Admin → Plugins → Add New → Upload.
