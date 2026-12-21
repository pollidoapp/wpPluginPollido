=== Pollido ===
Contributors: pollido
Tags: popup, marketing, campaign, personalization, analytics
Requires at least: 6.4
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 0.3.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Display Pollido popup campaigns on WordPress sites and measure impressions and interactions.

== Description ==

The Pollido plugin connects popup campaigns published in the Pollido dashboard to your WordPress site.

Campaign content, A/B tests, the approval and publishing workflow are handled in the existing Pollido dashboard. On the WordPress side you manage the API connection, automatic display rules, audience scope, delay, snooze and path exclusions.

Features:

* Stores the public API key securely on the WordPress server
* Generates a fresh HMAC signed page context after the page has loaded
* Reports page views, impressions, clicks and close events to the backend
* `Pollido.track`, `Pollido.purchase`, `Pollido.identify`, `Pollido.reset`, `Pollido.page` and `Pollido.close` JavaScript API
* Automatic page view tracking on SPA route changes
* Automatic WooCommerce order reporting as a purchase event on the thank-you page
* Optional Google Analytics 4 / Meta Pixel event bridge and JSON-LD Product Viewed fallback
* Rate limiting and replay protection in an atomic database table
* Client IP resolution with a trusted reverse proxy CIDR list
* Renders campaign HTML inside a sandboxed iframe with a strict CSP, isolated from theme CSS
* Targets logged-in and logged-out visitors separately
* URL wildcard path exclusions
* Signed and `HttpOnly` anonymous visitor cookie
* Shortcode for manual campaign triggering
* Programmatically generated plugin icon and WordPress admin menu icon

== Screenshots ==

1. Pollido overview page: campaign management and the manual trigger shortcode.
2. Pollido settings: API address, public API key, audience scope, path exclusions, trusted proxy CIDR list and the connection test.
3. The Pollido plugin listed as active on the plugins screen.

== Installation ==

1. Upload the `pollido` folder to `/wp-content/plugins/` or install the ZIP file from the WordPress admin screen.
2. Open **Pollido > Settings**.
3. Verify the API address (default: `https://api.pollido.com`).
4. Enter the **public (`pk_`)** API key that you created in the Pollido dashboard.
5. Use the **Test connection** button to validate the API key.
6. Save the automatic display and audience scope options.
7. If your site runs behind a reverse proxy, add only the real proxy CIDR ranges to the trusted proxy list.
8. In the Pollido dashboard (`https://pollido.com/app/dashboard`), create a web application and publish a test campaign in the development environment; visit a matching page to verify that the popup appears and the impression counter increases.
9. Switch to the live `pk_live_` key after testing. Enable **Automatic event tracking** or **WooCommerce purchase tracking** if you need event and purchase attribution.

Campaigns are created and published in the Pollido dashboard at `https://pollido.com/app/dashboard`. Logged-in WordPress users are automatically identified with `wp_<id>`. From your own code you can call `Pollido.track("Add To Cart", { productId: "123" })`, `Pollido.purchase({ orderId: "ORDER-123" })`, `Pollido.identify("CUSTOMER-123")`, `Pollido.reset()` or `Pollido.page()`. Calls can be queued before the script loads through `window.Pollido._q`.

== External Services ==

This plugin connects to `https://api.pollido.com` by default. The connection test uses the `/sdk/v1/config` endpoint and does not generate analytics data. During campaign evaluation, event tracking and interaction tracking, an anonymous visitor identifier, the page URL/path, the page language, the session state, campaign/experiment identifiers, custom event names/properties, purchase order identifiers and the impression/click/close event type are sent to the Pollido backend. For logged-in users the WordPress user identity may be sent as `wp_<id>`, or the pseudonymous identifier you provide through `Pollido.identify()`. If automatic event tracking is enabled, e-commerce events from Google Analytics 4 or Meta Pixel (and JSON-LD product data) are also forwarded as Pollido events. This data is used for campaign targeting, frequency capping, attribution and interaction analytics.

The site owner is responsible for obtaining valid consent, providing a privacy notice and applying appropriate cookie management when visitor data is shared with a third-party processor. Please review Pollido's current privacy and cookie policies for privacy and cookie practices.

Rate limit counters, replay records and short-lived evaluation results are stored in the `wp_pollido_guards` table of the WordPress database. Key values are kept hashed and records are removed once they expire. The table is deleted when the plugin is uninstalled.

== Frequently Asked Questions ==

= Can I show a campaign with a WordPress shortcode? =

Yes. Add `[pollido_button text="Show campaign"]` to your content. You can use the `class` parameter to match your theme:

`[pollido_button text="Discover the offer" class="my-button"]`

= Does the shortcode trigger an automatic evaluation? =

When automatic display is disabled, the campaign is only evaluated after the shortcode button is pressed.

= Is the API key exposed to the browser? =

No. The `pk_` key is stored on the server and only used through the WordPress REST proxy endpoints. The site-specific request token is used solely to restrict proxy requests to the same origin.

= Does the plugin collect visitor personal data? =

A random, signed and `HttpOnly` anonymous identifier is created for visitors. When a WordPress user is logged in, a pseudonym that can be linked to the account (`wp_<id>`) is sent to the backend. The page URL/path, language, session state and interaction type are sent as well; no email address, name or phone number is transmitted. The site owner is responsible for valid consent and a privacy notice when visitor data is shared with a third-party processor.

= Which HTML tags are supported in campaign content? =

Campaign HTML is sanitized on the client side with an allowlist, and only listed tags and attributes are kept. Supported: text and heading tags (`p`, `h1`-`h6`, `strong`, `em`, `ul`, `ol`, `li`, `dl`, `blockquote`, `code`, `pre`, etc.), table tags (`table`, `thead`, `tbody`, `tr`, `th`, `td`), `figure`, `details`/`summary`, `img`, `a`, `button` and `time`. The `aria-*` and `data-pollido-*` / `data-mh-*` attributes are kept as well.

Deliberately **not supported**: `script`, `iframe`, `object`, `embed`, `form` and `input`, `svg`, `video`, `audio`, `source` and the `srcset` attribute. These elements are not required for campaign images, so they are removed during sanitization to keep the attack surface small. Only `https`, `http` and `data:image/*` sources are accepted for images. Google Fonts stylesheets (`https://fonts.googleapis.com`) are supported via `<link rel="stylesheet">`.

== Upgrade Notice ==

= 0.3.4 =
For logged-in users, events are now always attributed to the server-computed identity (wp_<id>); the browser-sent userId is ignored.

= 0.3.3 =
On classic checkout, the purchase event is now sent exactly once. The event queue was synchronized so events queued within the same request are not lost.

= 0.3.2 =
WooCommerce event handling was fixed and the purchase event is now sent on the block checkout order confirmation page. User identification (identify) and logout (reset) flows are now synchronized with the server-provided identity.

= 0.3.1 =
Standard event tracking was added. If you use GA4 or Meta Pixel, turn on the **Automatic event tracking** setting.

= 0.3.0 =
Events, purchases, user identification and SPA page tracking were added. Review the **Pollido > Settings** screen for the new options.

= 0.2.4 =
`http`/`https` image `url()` values in `style` attributes and `<style>` tags are now preserved; popup images are visible.

= 0.2.3 =
Admin menu icon now fully opaque on **every admin page** (inline style via `admin_head`). Previous version only loaded CSS on plugin pages; menu renders everywhere.

= 0.2.2 =
Admin menu icon stays fully opaque in passive state (WP core `opacity: 0.6` overridden). Glow effect made fully opaque.

= 0.2.1 =
Plugin icon refreshed with the Pollido mark (transparent background + light glyph), menu icon sizes reduced to WordPress standards (20/40px). Brand logo added to admin screen titles.

= 0.2.0 =
Security and reliability improvements, translation support and WordPress coding standards compliance were added. After updating, run the connection test once from the **Pollido > Settings** screen.

== Changelog ==

= 0.3.4 =
* Security: for logged-in users, the server-computed `userId` is preferred in `create_page_context()` and the REST `event()` endpoint. The browser-sent `userId` is only honoured for anonymous visitors (the manual `Pollido.identify()` flow), so events can never be attributed to an identity the server did not compute.
* Added unit tests for the `create_page_context()` identity rules (`tests/UserIdentityTest.php`).

= 0.3.3 =
* On classic checkout, `purchase` is now sent exactly once: `render_woocommerce_purchase` is skipped once flagged by the `maybe_render_order_received_purchase` fallback and the `woocommerce_thankyou` hook.
* Fixed the event queue to stay synchronized with the `setcookie` cookie value (`$_COOKIE`), so events queued within the same request are no longer dropped.

= 0.3.2 =
* Fixed the `woocommerce_add_to_cart` parameter order: `product_id` now precedes the quantity, so `Add To Cart` events are sent with the correct product ID and quantity.
* `woocommerce_cart_item_removed` now reads from `WC_Cart::removed_cart_contents`; `Remove From Cart` events are fired.
* The purchase event is now sent on the block checkout order confirmation page (`order-received`): once the order key is validated, the `purchase` event is emitted. Protection added against double-sending with the classic thank-you template.
* Fixed the `identify`/`reset` flow: the server-provided `userId` is now read by the SDK. Users are automatically identified on login and the identity is cleared on logout (anonymous visitor identity is preserved).
* Added `userId` to the `PollidoWP` configuration.

= 0.3.1 =
* Added the `Pollido_Standard_Events` module: standard events that GA4 and Meta Pixel never send (`Coupon Applied`, `Login`, `Sign Up`) are reported automatically.
* When automatic event tracking is off, `Product Viewed`, `Add To Cart`, `Remove From Cart`, `Search`, `Category Viewed` and `Begin Checkout` are also sent by the plugin.
* Events triggered during AJAX, REST and login requests are queued in a short-lived cookie and flushed on the next page load.
* New setting: **Pollido > Settings > Standard events** (on by default). The event list can be customized with the `pollido_standard_events` filter.

= 0.3.0 =
* Added the `Pollido` JavaScript API: `init`, `identify`, `reset`, `track`, `purchase`, `page` and `close`; calls made before the script loads are queued.
* Added `/page` and `/event` endpoints to the public REST proxy; event names and properties are validated against backend SDK limits.
* `$purchase` events are sent with `orderId`; WooCommerce orders are reported automatically on the thank-you page.
* Page views and campaign evaluation run on SPA route changes and can be disabled with the `track_page_views` setting.
* Google Analytics 4 / Meta Pixel event bridge and JSON-LD Product Viewed fallback can be enabled with the `auto_track` setting.
* Added custom user identification via `Pollido.identify()` alongside the automatic `wp_<id>` identity for logged-in WordPress users.
* Google Fonts stylesheet links are safely preserved inside the popup iframe.
* Redesigned the Overview screen with a status summary, setup progress, step-by-step checklist, dynamic "Next step" guidance and integration status cards.
* Added a docs-aligned test/live key notice, copyable event/purchase examples and CSP guidance to the admin screens.

= 0.2.4 =
* Fixed popup images: CSS `url()` sanitization now allows `http`, `https` and safe `data:image/*` sources.
* Previously HTTPS image URLs were replaced with `none`, so background images were not displayed.

= 0.2.3 =
* Admin menu icon opacity fix — inline style via `admin_head` (works on every admin page).
* Previous version only loaded CSS on plugin pages; menu renders on every page.

= 0.2.2 =
* Admin menu icon stays fully opaque in passive state (WP core `opacity: 0.6` overridden).
* Glow filter `flood-opacity` removed, made fully opaque.
* Admin CSS override added for menu icon `opacity: 1`.

= 0.2.1 =
* Plugin icon completely refreshed with the Pollido mark (`pollido-mark.svg`).
* Icon background made transparent; glyph stays visible in passive menu state.
* Menu icon sizes reduced to WP standards: 20px (normal) / 40px (retina).
* Brand logo (20x20) added to admin page titles.
* Added `icon-20.png`, `icon-40.png`; `icon-32.png` kept for backwards compatibility.
* Icon generation via headless Chrome + CDP from vector source (reproducible).
* Screenshots retaken with the new icon.

= 0.2.0 =
* Fixed a PHP syntax error that blocked activation (`isset()` had been applied to a function call).
* Removed the API key from the settings page HTML; only a masked hint is shown.
* Removed the dead "legacy context" REST branch.
* Hardened origin checks for REST proxy requests (`Sec-Fetch-Site: same-origin` is required).
* The storage schema check no longer runs on every request; it runs on activation and on admin screens only.
* Concurrent evaluation waiting is bounded by exponential backoff polling.
* Impression and track requests retry automatically on transient errors.
* Added translation support (`load_plugin_textdomain`, `languages/pollido.pot`, Turkish and English catalogs).
* The connection test result is stored server-side instead of in the URL; request supplied texts are no longer printed.
* Complies with the WordPress coding standards; added the PHPCS/PHPUnit/CI infrastructure.
* Expanded the campaign HTML allowlist and documented the supported tags.
* Added minified JavaScript files and a reproducible build script.
* Added a programmatically generated plugin icon and started using it as the admin menu icon.
* Added distribution screenshots, WordPress.org icon/screenshot assets and a reproducible packaging script.
* Replaced the plugin icon with the Pollido mark; the icons are now generated from the vector source (headless Chrome).
* Added an English readme (`readme.en_US.txt`) for the WordPress.org directory submission and the SVN release tree script.

= 0.1.1 =
* Initial hybrid WordPress integration.
* Added the API key and connection settings.
* Added automatic and shortcode based campaign display.
* Added impression, click and close tracking.
* Added the sandboxed iframe, strict CSP and HTML sanitization.
* Added the cache friendly fresh page context bootstrap endpoint.
* Added atomic rate limiting, evaluation idempotency and tracking event guards.
* Added the trusted reverse proxy CIDR configuration.
