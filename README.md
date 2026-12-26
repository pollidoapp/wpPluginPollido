# Pollido WordPress Plugin

A hybrid integration plugin for displaying Pollido campaigns on WordPress sites. Campaign management stays in the existing [Pollido dashboard](https://pollido.com/app/dashboard); the WordPress side covers the connection, automatic display and basic audience scope settings.

## Features

- Storing the `pk_` public API key in the WordPress database, on the server side
- `pollido/v1` REST proxy endpoints running on the same origin
- `context` flow producing a fresh HMAC-signed context after the page has loaded
- `evaluate`, `impression`, `click` and `close` flows
- `Pollido.init`, `Pollido.track`, `Pollido.purchase`, `Pollido.identify`, `Pollido.reset`, `Pollido.page`, `Pollido.close` JavaScript API and call queue (`window.Pollido._q`)
- Window events for consent-manager integrations: the SDK dispatches `pollido:ready` after init and listens for `pollido:open`
- Automatic page view and campaign evaluation on SPA route changes
- Automatic `$purchase` reporting on the WooCommerce thank-you page
- GA4 / Meta Pixel event bridge and JSON-LD Product Viewed fallback (optional `auto_track`)
- `/pollido/v1/page` and `/pollido/v1/event` REST proxy endpoints
- Rate limiting, replay and idempotency checks in an atomic database table
- Accurate client IP resolution with a trusted reverse proxy CIDR list
- Automatic campaign evaluation and display
- Manual display with the `[pollido_button]` shortcode
- Logged-in / logged-out audience scope
- Wildcard path exclusions
- Delay and snooze settings
- Sandboxed iframe, CSS isolation and HTML sanitization
- Signed `HttpOnly` anonymous visitor cookie; `wp_<id>` identity for logged-in users

## Requirements

- WordPress 6.4 or later
- PHP 7.4 or later
- A published Pollido web application and a `pk_` public API key

## Installation

1. Copy this folder to the WordPress `wp-content/plugins/pollido` location.
2. Activate the **Pollido** plugin from the WordPress admin screen.
3. Enter the HTTPS API address and the `pk_` key under **Pollido > Settings**.
4. Run the **Test connection** button.
5. Save the automatic display, audience scope and exclusion settings.
6. If your site runs behind a reverse proxy, add only the proxy's CIDR ranges to the **Trusted proxy CIDR list** field.

### Manual display

```text
[pollido_button text="Show campaign"]
```

### Event, purchase and user tracking

```js
Pollido.track("Add To Cart", {
  productId: "12345",
  productName: "AirPods Pro",
  brand: "Apple",
  category: "Headphones",
  price: 8999,
  quantity: 1
});

Pollido.purchase({ orderId: "ORDER-2026-000123", itemCount: 1 });

Pollido.identify("USER-123"); // after login
Pollido.reset();              // after logout
Pollido.page();               // on SPA route changes or when track_page_views is off
```

All calls can be made through `window.Pollido` and are queued into `window.Pollido._q` before the script loads. When WooCommerce is in use, the order is automatically reported with its `orderId` on the thank-you page. Logged-in WordPress users are automatically identified with the `wp_<id>` identity.

### Usage with cookie consent

The SDK dispatches a `pollido:ready` event on `window` once it has initialized, so your consent manager can hook into the SDK lifecycle. You can turn automatic display off and evaluate the campaign when your consent manager records approval:

```js
window.addEventListener('pollido:ready', function () {
  // The SDK is ready; wait for consent before opening the campaign.
});

window.dispatchEvent(new CustomEvent('pollido:open'));
```

To add a theme class:

```text
[pollido_button text="Discover the offer" class="my-button"]
```

## Architecture

```text
WordPress frontend
  └─ assets/js/pollido.js
       ├─ POST /wp-json/pollido/v1/context
       ├─ POST /wp-json/pollido/v1/page
       ├─ POST /wp-json/pollido/v1/evaluate
       ├─ POST /wp-json/pollido/v1/impression
       ├─ POST /wp-json/pollido/v1/track
       └─ POST /wp-json/pollido/v1/event
            └─ WordPress REST proxy (PHP)
                 └─ https://api.pollido.com/sdk/v1/...
```

The browser never sees the API key. The `pk_` key is kept on the PHP side only and sent to the backend with the `X-Api-Key` header. The value placed on the page is the site token, used solely to restrict proxy requests coming from the same origin; it is not the API key.

The time-limited signed context is not embedded in cached HTML. After the page loads, the frontend fetches a fresh HMAC-signed context from the same-origin `context` endpoint; this endpoint includes the audience scope, path exclusions and the signed anonymous visitor cookie. The full-page cache duration therefore does not affect the context validity time.

Only one backend evaluation is performed per context; the result is stored in a short-lived atomic store and repeated requests return the same campaign/tracking permissions. A deterministically signed tracking permission is created for each campaign in the `evaluate` response. Impression/click/close requests are marked atomically in a dedicated WordPress database table; the same interaction, or conflicting click/close events, is not written to the backend again.

Campaign HTML is first stripped of scripts, event handler attributes and dangerous URLs. It is then displayed inside an iframe with an `allow-scripts allow-popups allow-popups-to-escape-sandbox` sandbox and a strict CSP. The campaign iframe stays sandboxed; only a verified CTA redirect may open in a normal new tab. The content does not clash with the WordPress theme's CSS.

## Supported campaign HTML

The sanitization layer uses an allowlist; every tag and attribute not on the list is removed.

**Tags:** `html`, `head`, `body`, `title`, `meta`, `link`, `style`, `div`, `span`, `main`, `section`, `article`, `header`, `footer`, `nav`, `aside`, `figure`, `figcaption`, `address`, `h1`-`h6`, `p`, `a`, `button`, `img`, `br`, `hr`, `ul`, `ol`, `li`, `dl`, `dt`, `dd`, `blockquote`, `cite`, `q`, `strong`, `b`, `em`, `i`, `u`, `s`, `small`, `mark`, `sub`, `sup`, `code`, `pre`, `kbd`, `samp`, `var`, `table`, `thead`, `tbody`, `tfoot`, `tr`, `th`, `td`, `caption`, `colgroup`, `col`, `details`, `summary`, `label`, `time`.

**Attributes:** `charset`, `name`, `content`, `class`, `id`, `title`, `alt`, `src`, `href`, `width`, `height`, `loading`, `decoding`, `data-href`, `data-end`, `style`, `role`, `type`, `tabindex`, `lang`, `dir`, `rel`, `crossorigin`, `cite`, `datetime`, `colspan`, `rowspan`, `scope`, `headers`, `start`, `reversed`, `value`, `open`; plus the `aria-*`, `data-pollido-*` and `data-mh-*` attributes.

**Deliberately not supported:** `script`, `iframe`, `object`, `embed`, `form`, `input`, `svg`, `video`, `audio`, `source` and `srcset`. These elements are not required for campaign images, so they are removed during sanitization to keep the attack surface small. Only `http`, `https` and `data:image/*` sources are accepted for images; `url()` expressions in `style` attributes follow the same rules. The single exception among links is `<link rel="stylesheet">` pointing at `https://fonts.googleapis.com`, which is kept so campaign creatives can load Google Fonts; every other `<link>` target is removed.

## Backend contract

| WordPress endpoint | Pollido endpoint |
|---|---|
| `POST /pollido/v1/context` | — (mints a signed context for the rendered page) |
| `POST /pollido/v1/page` | — (mints a signed context for an SPA navigation) |
| `POST /pollido/v1/evaluate` | `POST /sdk/v1/campaigns/evaluate` |
| `POST /pollido/v1/impression` | `POST /sdk/v1/campaigns/{campaignId}/impression` |
| `POST /pollido/v1/track` | `POST /sdk/v1/campaigns/{campaignId}/{click\|close}` |
| `POST /pollido/v1/event` | `POST /sdk/v1/campaigns/evaluate` (forwards events and purchases) |

If an evaluation returns more than one eligible campaign, the plugin shows a single popup at a time; the connection test runs through `/sdk/v1/config` and does not generate analytics data.

## Filters

```php
// To change the API base URL.
add_filter(
    'pollido_wp_api_base_url',
    function (string $baseUrl): string {
        return $baseUrl;
    }
);

// To change the effective settings.
add_filter(
    'pollido_wp_settings',
    function (array $settings): array {
        $settings['delay_ms'] = 1500;
        return $settings;
    }
);

// Trusted reverse proxy CIDR list.
add_filter(
    'pollido_wp_trusted_proxy_cidrs',
    function (array $cidrs): array {
        $cidrs[] = '10.0.0.0/8';
        return $cidrs;
    }
);

// User identifier sent for logged-in WordPress users (default: wp_<id>).
// Use your own customer identifier instead of the WordPress user ID.
add_filter(
    'pollido_wp_user_id',
    function (string $pollido_id, int $user_id): string {
        return 'customer_' . $user_id;
    },
    10,
    2
);

// Standard events sent by the plugin (Coupon Applied, Login, Sign Up and,
// when automatic tracking is off, the e-commerce events).
add_filter(
    'pollido_standard_events',
    function (array $events, bool $auto_track): array {
        return $events;
    },
    10,
    2
);
```

## Development

```bash
# PHP dependencies (PHPCS, PHPUnit, PHPCompatibility).
composer install

# Syntax check, coding standards, PHP compatibility and tests.
composer lint
composer phpcs
composer phpcbf   # fixes violations that can be fixed automatically
composer compat   # PHP 7.4+ compatibility audit
composer test

# Builds the minified JavaScript files.
npm install
npm run build
npm run check

# Regenerates the plugin icons (requires headless Chrome).
node tools/generate-icon.js

# Builds the translation catalogs (requires msgfmt).
php tools/build-translations.php
msgfmt -o languages/pollido-en_US.mo languages/pollido-en_US.po
msgfmt -o languages/pollido-tr_TR.mo languages/pollido-tr_TR.po

# Builds the installable ZIP (top-level folder: pollido/) to build/pollido.zip.
tools/build-package.sh

# Builds the WordPress.org SVN distribution tree (assets/, trunk/, tags/).
# The English readme.txt is shipped as the plugin readme.
tools/build-svn-release.sh
```

The CI configuration lives in `.github/workflows/ci.yml`; it runs lint, PHPCS, compatibility and unit tests on PHP 7.4, 8.2 and 8.3, verifies that the translation catalogs and the generated icons are up to date, checks the JavaScript syntax and the minified files, and validates the package layout (everything under a top-level `pollido/` folder).

## Assets

| File | Usage |
|---|---|
| `assets/images/pollido-mark.svg` | The brand mark itself (same as `fePollidoApp/public/pollido-mark.svg` in the app) |
| `assets/images/icon-128x128.png` | WordPress.org plugin icon (standard size) |
| `assets/images/icon-256x256.png` | WordPress.org high-resolution icon (Retina) |
| `assets/images/icon.svg` | WordPress.org vector icon (a PNG fallback is required) |
| `assets/images/icon-20.png` | WordPress admin menu icon |
| `assets/images/icon-40.png` | WordPress admin menu icon (Retina, 2× of 20px) |
| `assets/images/icon-32.png` | WordPress admin menu icon (legacy fallback) |
| `assets/screenshots/screenshot-1.png` | Overview panel (WordPress.org repository asset) |
| `assets/screenshots/screenshot-2.png` | Settings screen (WordPress.org repository asset) |
| `assets/screenshots/screenshot-3.png` | Plugins screen (WordPress.org repository asset) |

The `assets/screenshots` folder is a source folder for the WordPress.org repository assets. It is excluded from installable ZIP packages and from the SVN `trunk`/`tags` copies; the images are uploaded to the repository-level `assets/` directory by `tools/build-svn-release.sh`.

Icons are generated with `tools/generate-icon.js`: the mark is centered on a dark rounded-corner background that follows the WordPress plugin icon layout, and the PNG outputs are rasterized from the vector source with headless Chrome. This keeps the SVG and PNG files consistent at all times.

Screenshots are produced via headless Chrome with `tools/capture-screenshots.js` (1200×900 @2x over CDP).

## WordPress.org distribution

The `tools/build-svn-release.sh` command produces the SVN layout expected by the plugin repository:

```text
build/svn/pollido/
  assets/            <- repository-level assets (next to trunk)
    icon-128x128.png
    icon-256x256.png
    icon.svg
    screenshot-1.png
    screenshot-2.png
    screenshot-3.png
  trunk/             <- development version
  tags/0.3.4/        <- released version
```

WordPress.org reads the icon and screenshots from the **repository-root `assets/`** folder, not from `trunk/assets`. The script copies the icons from `assets/images` and the screenshots from `assets/screenshots` into the distribution tree with the names above, and removes the `assets/screenshots` folder from the `trunk`/`tags` copies.

After uploading, MIME types must be set once:

```bash
svn propset svn:mime-type image/png assets/*.png
svn propset svn:mime-type image/svg+xml assets/*.svg
```

Release:

```bash
tools/build-svn-release.sh
svn import build/svn/pollido/trunk  https://plugins.svn.wordpress.org/pollido/trunk/ -m 'Pollido 0.3.4'
svn import build/svn/pollido/assets  https://plugins.svn.wordpress.org/pollido/assets/ -m 'Pollido 0.3.4 assets'
svn cp https://plugins.svn.wordpress.org/pollido/trunk \
    https://plugins.svn.wordpress.org/pollido/tags/0.3.4 -m 'Tag 0.3.4'
```

### Plugin header decisions

- **No `Icon URI`.** WordPress.org serves the icon from `assets/icon-256x256.png` and `assets/icon.svg` at the repository root; adding a remote `Icon URI` risks broken links and is unnecessary.
- **No `Update URI`.** This header lets the plugin announce its own update server. When defined for plugins hosted in the WordPress.org directory, directory updates are disabled.
- **`Stable tag: 0.3.4`** in the `readme.txt` header matches the `Version` value in `pollido.php` and the SVN `tags/0.3.4` tag.

### Readme language

`readme.txt` is the **English** WordPress.org readme used for the directory submission, the installable package and the SVN distribution tree. WordPress.org serves localized readmes through translate.wordpress.org, so no localized readme files are bundled in the repository or the package.

The **External Services** section of `readme.txt` links to `https://pollido.com/gizlilik-politikasi` and `https://pollido.com/kullanim-sartlari`. Those pages must be published before the plugin is submitted to WordPress.org; the plugin review team checks that the service's privacy policy and terms links are live.

## Translations

The source strings and the `pollido.pot` template are in English. The `pollido-en_US` catalog mirrors the source strings, and the `pollido-tr_TR` catalog contains the Turkish translations from `tools/build-translations.php`; both are compiled to `.mo` files. When you add new strings, add the Turkish translation to `tools/build-translations.php` and regenerate the catalogs:

```bash
xgettext --language=PHP --from-code=UTF-8 --package-name=Pollido --package-version=0.3.4 \
  --add-comments=translators --keyword=__ --keyword=_e --keyword=esc_html__ \
  --keyword=esc_html_e --keyword=esc_attr__ --keyword=esc_attr_e \
  -o languages/pollido.pot pollido.php includes/*.php uninstall.php
```

## Packaging

```bash
tools/build-package.sh                 # writes build/pollido.zip
tools/build-package.sh /tmp/pollido.zip
```

The archive must contain a top-level `pollido/` folder; otherwise WordPress derives the folder name from the ZIP file name and the plugin is installed under the wrong name. The package contains only runtime files (`tools/`, `vendor/`, `node_modules/` and `assets/screenshots/` are not distributed). For WordPress.org, screenshots and the plugin icon are uploaded to the repository-level `assets/` folder; the GPL-2.0 license text is included in the package.

## Privacy

- A random, signed `pollido_anonymous_id` cookie is created for anonymous visitors; the cookie is kept `HttpOnly`.
- Rate limit counters, replay records and short-lived evaluation results are stored in the `wp_pollido_guards` table of the WordPress database; key values are kept hashed and records are removed once they expire.
- For logged-in WordPress users, a stable pseudonym (`wp_<id>`) identity is sent. Although this value is not direct personal data, it can be associated with the account holder.
- The page URL/path, language, session state and interaction type are sent to the Pollido backend.
- No email address, name, phone number or other personal contact information is transmitted.
- The site owner is responsible for providing valid consent and a privacy notice when visitor data is transferred to a third-party processor.
- The plugin adds a suggested privacy policy section to **Settings > Privacy** through `wp_add_privacy_policy_content()`.
- When the plugin is removed, the settings, site token, guards table and anonymous cookie are deleted.
