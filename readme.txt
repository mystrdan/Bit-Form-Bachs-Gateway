=== Bit Form – Bachs Gateway ===
Contributors: mystrdan
Tags: bit-form, bachs, payments, checkout
Requires at least: 6.5
Tested up to: 6.9
Requires PHP: 8.0
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Sandbox-first Bachs checkout for WordPress with optional Bit Form and Fluent Forms integrations.

== Description ==

This plugin is an early development build. It is not yet ready to process customer payments.

Current foundation:
* Sandbox-only Bachs API credentials in WordPress admin.
* Bachs sandbox connection test.
* Payment transaction and webhook event tables.
* Server-side embedded checkout session client and orchestration service.
* Bachs V2 webhook signature verification and event deduplication.
* A guarded adapter for Bit Form Pro's documented custom-payment webhook lifecycle.  
* Fluent Forms Pro payment API capability detection; its payment processor is not yet implemented.

The standalone shortcode and embedded checkout UI are implemented, including same-site HTTPS return validation and server-authoritative status polling, but full WordPress/Bachs sandbox end-to-end QA remains outstanding. The Bit Form frontend/payment-field bridge and Fluent Forms Pro processor are also outstanding. The native Bit Form gateway selector integration is not confirmed by Bit Apps' public extension documentation.

== Installation ==

1. Upload the plugin folder to /wp-content/plugins/ or install its ZIP through WordPress.
2. Activate the plugin.
3. Open Settings → Bit Form Bachs.
4. Enter a Bachs sandbox secret key and webhook signing secret.
5. Use the displayed webhook endpoint in your Bachs sandbox webhook configuration.
6. Run the sandbox connection test.

Do not use production credentials or real payments with this development build.

== Requirements ==

* WordPress 6.5 or newer.
* PHP 8.0 or newer.
* A Bachs sandbox account with the required API permissions.
* A publicly reachable success URL. Local development may require an HTTPS tunnel.

== Usage ==

After configuring your Bachs sandbox API key and webhook signing secret under Settings → Bit Form Bachs, add the shortcode to a WordPress page:

[bfbg_checkout amount="25.00" currency="NGN"]

The amount and currency are configured by the site administrator in the shortcode. The public checkout endpoint verifies a signed configuration and does not trust a price sent by the browser. Configure the Bachs webhook destination to the endpoint shown on the settings page. Use a public HTTPS site or tunnel for Bachs success URLs.

== Frequently Asked Questions ==

= Does this add Bachs to Bit Form's native gateway selector? =

Not yet. The current implementation uses Bit Form Pro's documented custom-payment webhook lifecycle. A public native gateway registration API has not been confirmed.

= Can I accept live payments? =

No. Live mode is intentionally unavailable.

= Is the plugin ready for production? =

No. The standalone checkout flow, Bit Form frontend/payment-field initiation, Fluent Forms Pro processor and real end-to-end sandbox testing are still outstanding.

== Changelog ==

= 0.1.0 =
* Initial sandbox foundation and compatibility work.
