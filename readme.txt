=== Pollido ===
Contributors: pollido
Tags: popup, marketing, campaign, personalization, analytics
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.3.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Display Pollido popup campaigns on your WordPress site and measure impressions, clicks and interactions.

== Description ==

Pollido connects popup campaigns published in the Pollido dashboard to your WordPress site.

Campaign content, A/B tests, approvals and publishing workflows are managed in the existing Pollido dashboard. On the WordPress side you control the API connection, automatic display rules, audience scope, delay, snooze and path exclusions.

Features:

* Stores the public (`pk_`) API key securely on the WordPress server
* Produces a fresh HMAC-signed page context after the page loads
* Sends page views, impressions, clicks and close events to the backend
* `Pollido.track`, `Pollido.purchase`, `Pollido.identify`, `Pollido.reset`, `Pollido.page` and `Pollido.close` JavaScript API
* Automatic page view tracking on SPA route changes
* Reports WooCommerce orders on the thank-you page as purchase events
* Optional Google Analytics 4 / Meta Pixel event bridge and JSON-LD Product Viewed fallback
* Rate limiting and replay protection in an atomic database table
* Client IP resolution with a trusted reverse proxy CIDR list
* Displays campaign HTML inside a sandboxed iframe with a strict CSP, isolated from theme CSS
* Separate targeting for logged-in and logged-out visitors
* Path exclusions with URL wildcards
* Signed `HttpOnly` anonymous visitor cookie
* Shortcode for manual campaign triggers
* Programmatically generated plugin icon and WordPress admin menu icon

== External Services ==

This plugin relies on the Pollido service (https://pollido.com) and connects to the Pollido API at https://api.pollido.com. No request is sent to Pollido until a Pollido API key has been entered and saved under **Pollido > Settings**.

= Pollido API =
* Service: Pollido (https://pollido.com)
* Endpoint: https://api.pollido.com
* When: When the connection test is run, and on page views, campaign evaluations, impressions, clicks, closes, custom events and purchases while a Pollido API key is configured.
* What is sent: Anonymous visitor identifier, page URL and path, page title, page language, session state, campaign and experience IDs, event names and properties, WooCommerce order IDs, and — for logged-in WordPress users — a pseudonymous user identifier (`wp_<id>` by default, or a custom identifier supplied through the `pollido_wp_user_id` filter or `Pollido.identify()`). Email addresses, names and phone numbers are not transmitted.
* Why: To evaluate which campaigns should be displayed, apply frequency capping, report interactions and attribute events and purchases.
* Privacy policy: https://pollido.com/gizlilik-politikasi
* Terms of use: https://pollido.com/kullanim-sartlari

If **Automatic event tracking** is enabled, e-commerce events from Google Analytics 4 or Meta Pixel (and JSON-LD product data) are also forwarded to Pollido as Pollido events.

= Google Fonts =
* Service: Google Fonts (https://fonts.google.com)
* When: When a campaign's HTML includes a Google Fonts stylesheet link and the campaign is displayed.
* What is sent: The visitor's IP address and browser information as part of the font request.
* Privacy policy: https://policies.google.com/privacy
* Terms of use: https://policies.google.com/terms

Site owners are responsible for providing valid consent, a privacy notice and appropriate cookie management when visitor data is transferred to a third-party processor. Review Pollido's current privacy and cookie policies for details.

Rate limit counters, replay records and short-lived evaluation results are stored in the `wp_pollido_guards` table of the WordPress database. Key values are stored hashed and records are removed once they expire. The table is deleted when the plugin is uninstalled.

== Installation ==

1. Upload the `pollido` folder to the `/wp-content/plugins/` directory, or install the ZIP file from the WordPress admin screen.
2. Open **Pollido > Settings**.
3. Confirm the API address (default: `https://api.pollido.com`).
4. Enter the **public (`pk_`)** API key you created in the Pollido dashboard.
5. Use the **Test connection** button to verify the API key.
6. Save the automatic display and audience scope options.
7. If your site runs behind a reverse proxy, add only the real proxy CIDR ranges to the trusted proxy list.
8. In the Pollido dashboard (`https://pollido.com/app/dashboard`), create a web application and publish a test campaign in the development environment; visit a page that matches the page rule and verify that the popup is displayed and the impression counter increases.
9. After testing, switch to the live `pk_live_` key. Enable **Automatic event tracking** or **WooCommerce purchase tracking** if you need event and purchase attribution.

Campaigns are created and published in the Pollido dashboard at `https://pollido.com/app/dashboard`. Logged-in WordPress users are automatically identified with `wp_<id>`. From your own code you can call `Pollido.track("Add To Cart", { productId: "123" })`, `Pollido.purchase({ orderId: "ORDER-123" })`, `Pollido.identify("CUSTOMER-123")`, `Pollido.reset()` or `Pollido.page()`. Calls can be queued through `window.Pollido._q` before the script loads.

== Frequently Asked Questions ==

= Can I display a campaign with a WordPress shortcode? =

Yes. Add `[pollido_button text="Show campaign"]` to your content. You can use the `class` parameter to style the button for your theme:

`[pollido_button text="Discover the offer" class="my-button"]`

= Does the shortcode trigger automatic evaluation? =

When automatic display is disabled, a campaign is evaluated only after the shortcode button is clicked.

= Is the API key exposed to the browser? =

No. The `pk_` key is stored on the server and only used through the WordPress REST proxy endpoints. The site-specific request token only restricts proxy requests to the same origin.

= Does the plugin collect personal data from visitors? =

A random, signed and `HttpOnly` anonymous identifier is created for visitors. If a WordPress user is logged in, a pseudonymous identifier (`wp_<id>`) that can be associated with the account is sent to the backend. The page URL/path, language, session state and interaction type are sent as well; email address, name and phone number are not transmitted. When visitor data is shared with a third-party processor, the site owner is responsible for providing valid consent and a privacy notice.

= Which HTML tags are supported in campaign content? =

Campaign HTML is sanitized on the client side with an allowlist, and only the listed tags and attributes are kept. Supported tags: text and heading tags (`p`, `h1`-`h6`, `strong`, `em`, `ul`, `ol`, `li`, `dl`, `blockquote`, `code`, `pre`, etc.), table tags (`table`, `thead`, `tbody`, `tr`, `th`, `td`), `figure`, `details`/`summary`, `img`, `a`, `button` and `time`. `aria-*` and `data-pollido-*` / `data-mh-*` attributes are also kept.

Deliberately **not supported**: `script`, `iframe`, `object`, `embed`, `form` and `input`, `svg`, `video`, `audio`, `source` and the `srcset` attribute. These elements are removed during sanitization because they are not required for campaign images and keeping them out reduces the attack surface. Only `https`, `http` and `data:image/*` sources are accepted for images. Google Fonts stylesheets (`https://fonts.googleapis.com`) are supported through `<link rel="stylesheet">`.

== Screenshots ==

1. Pollido overview screen: campaign management and manual trigger shortcode.
2. Pollido settings: API address, public API key, audience scope, path exclusions, trusted proxy CIDR list and connection test.
3. Pollido listed as active on the Plugins screen.

== Changelog ==

= 0.3.4 =
* Security: For logged-in users, the server-calculated `userId` is preferred in `create_page_context()` and the REST `event()` endpoint. The `userId` sent by the browser is only honoured for anonymous visitors (manual `Pollido.identify()` flow), so events can never be attributed to an identity the server did not calculate.
* Added unit tests for the identity behaviour of `create_page_context()` (`tests/UserIdentityTest.php`).

= 0.3.3 =
* `purchase` is now sent exactly once on classic checkout: `render_woocommerce_purchase` is skipped when the `maybe_render_order_received_purchase` fallback and the `woocommerce_thankyou` hook have already marked it.
* Fixed the event queue so it stays in sync with the cookie value updated by `setcookie` in the same request; events queued in the same request are no longer dropped.

= 0.3.2 =
* Fixed `woocommerce_add_to_cart` parameter order: `product_id` now comes before quantity, so `Add To Cart` events are sent with the correct product ID and quantity.
* `woocommerce_cart_item_removed` now reads from `WC_Cart::removed_cart_contents`; `Remove From Cart` events are triggered.
* Purchase events are now sent on the block checkout order confirmation page (`order-received`): the `purchase` event is emitted after the order key is verified. Protection against duplicate sending with the classic thank-you template was added.
* Fixed the `identify`/`reset` flow: the server-provided `userId` is now read by the SDK. Users are automatically identified on login and the identity is cleared on logout (the anonymous visitor identity is preserved).
* Added `userId` to the `PollidoWP` configuration.

= 0.3.1 =
* Added the `Pollido_Standard_Events` module: standard events (`Coupon Applied`, `Login`, `Sign Up`) that GA4 and Meta Pixel do not send are reported automatically.
* When automatic event tracking is off, `Product Viewed`, `Add To Cart`, `Remove From Cart`, `Search`, `Category Viewed` and `Begin Checkout` events are sent by the plugin as well.
* Events triggered during AJAX, REST and login requests are queued in a short-lived cookie and delivered to the SDK on the next page load.
* New setting: **Pollido > Settings > Standard events** (enabled by default). The event list can be customised with the `pollido_standard_events` filter.

= 0.3.0 =
* Added the `Pollido` JavaScript API: `init`, `identify`, `reset`, `track`, `purchase`, `page` and `close`; calls made before the script loads are queued.
* Added `/page` and `/event` endpoints to the public REST proxy; event names and attributes are validated against backend SDK limits.
* `$purchase` events are sent with `orderId`; WooCommerce orders are reported automatically on the thank-you page.
* Page views and campaign evaluation run on SPA route changes and can be disabled with the `track_page_views` setting.
* The Google Analytics 4 / Meta Pixel event bridge and the JSON-LD Product Viewed fallback can be enabled with the `auto_track` setting.
* Added custom user identification with `Pollido.identify()` in addition to the automatic `wp_<id>` identity for logged-in WordPress users.
* Google Fonts stylesheet links are preserved safely inside the popup iframe.
* Redesigned the Overview screen: status summary, setup progress, step-by-step checklist, dynamic "Next step" guidance and integration status cards.
* Added documentation-aligned test/live key warnings, copyable event/purchase examples and a CSP guide to the admin screens.

= 0.2.4 =
* Fixed popup images: CSS `url()` sanitization now allows `http`, `https` and safe `data:image/*` sources.
* Background images were not displayed in the previous version because HTTPS image URLs were replaced with `none`.

= 0.2.3 =
* Admin menu icon opacity fix — inline style via `admin_head` (works on every admin page).
* The previous version loaded the CSS only on plugin screens; the menu is rendered on every page.

= 0.2.2 =
* Admin menu icon stays fully opaque in the passive state (WP core `opacity: 0.6` overridden).
* Removed the glow filter `flood-opacity` to make it fully opaque.
* Added an `opacity: 1` override for the menu icon to the admin CSS.

= 0.2.1 =
* Plugin icon completely redesigned with the Pollido brand (`pollido-mark.svg`).
* Icon background made transparent; the glyph stays crisp in the passive menu state.
* Menu icon dimensions reduced to WordPress standards: 20px (normal) / 40px (retina).
* Brand logo (20x20) added to admin page titles.
* Added `icon-20.png` and `icon-40.png`; kept `icon-32.png` for backward compatibility.
* Icon generation from the vector source with headless Chrome + CDP (repeatable).
* Screenshots captured again with the new icon.

= 0.2.0 =
* Fixed a PHP syntax error that blocked activation (`isset()` had been applied to a function call).
* API key removed from the settings page HTML; only a masked hint is shown.
* Removed the dead "legacy context" REST branch.
* Hardened origin checks for REST proxy requests (`Sec-Fetch-Site: same-origin` is required).
* Storage schema check moved from every request to activation and admin screens only.
* Concurrent evaluation wait limited with exponential backoff polling.
* Impression and track requests retry automatically on transient errors.
* Added translation support (`load_plugin_textdomain`, `languages/pollido.pot`, Turkish and English catalogs).
* Connection test result stored server-side instead of the URL; request-derived text is no longer printed.
* Added WordPress coding standards compliance, PHPCS/PHPUnit/CI infrastructure.
* Expanded the campaign HTML allowlist and documented the supported tags.
* Added minified JavaScript files and a repeatable build script.
* Added a programmatically generated plugin icon and started using it as the admin menu icon.
* Added distribution screenshots, WordPress.org icon/screenshot assets and a repeatable packaging script.
* Plugin icon changed to the Pollido brand; icons are now generated from a vector source (headless Chrome).
* Added an English readme and an SVN distribution tree script for the WordPress.org directory submission.

= 0.1.1 =
* Initial hybrid WordPress integration.
* Added API key and connection settings.
* Added automatic and shortcode-based campaign display.
* Added impression, click and close tracking.
* Added sandboxed iframe, strict CSP and HTML sanitization.
* Added a cache-friendly fresh page context bootstrap endpoint.
* Added atomic rate limiting, evaluation idempotency and tracking event protections.
* Added trusted reverse proxy CIDR configuration.

== Upgrade Notice ==

= 0.3.4 =
Events for logged-in users are now always marked with the server-calculated identity (wp_<id>); the userId sent by the browser is ignored.

= 0.3.3 =
Order purchases on classic checkout are now sent exactly once. The event queue was synchronized so events queued in the same request are not lost.

= 0.3.2 =
WooCommerce event handling was fixed and order purchases are now sent on the block payment confirmation page. User identification (identify) and logout (reset) flows now work in sync with the server identity.

= 0.3.1 =
Standard event tracking was added. If you use GA4 or Meta Pixel, remember to enable the **Automatic event tracking** setting.

= 0.3.0 =
Event, purchase, user identification and SPA page tracking were added. Check the **Pollido > Settings** screen for the new settings.

= 0.2.4 =
Image `url()` values with `http`/`https` in `style` attributes and `<style>` tags are now preserved; popup images are visible.

= 0.2.3 =
The admin menu icon is now fully opaque on **every admin page** (inline style via `admin_head`). The previous version loaded the CSS only on plugin screens; the menu is rendered on every page.

= 0.2.2 =
The admin menu icon stays fully opaque in the passive state (WP core `opacity: 0.6` overridden). The glow effect is fully opaque.

= 0.2.1 =
The plugin icon was refreshed with the Pollido brand (transparent background + bright glyph), menu icon dimensions were reduced to WordPress standards (20/40px), and a brand logo was added to admin titles.

= 0.2.0 =
Security and reliability improvements, translation support and WordPress coding standards compliance were added. After upgrading, run the connection test once from the **Pollido > Settings** screen.
