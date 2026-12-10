=== Luhnify Connector ===
Contributors: josebermejoluhnify
Tags: identity validation, document validation, luhn, kyc, shortcode
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 0.2.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Connects WordPress with Luhnify to validate identity documents in real time via AJAX without exposing API credentials in the browser.

== Description ==

**Luhnify Connector** links your WordPress site with **Luhnify**, handles organization onboarding, email/token verification, and automatic API key synchronization, and provides real-time identity document validation through the `[luhnify_validator]` shortcode.

= Key Features =

* **Guided Onboarding & Verification:** Register the organization and complete verification from the plugin screen. Nothing is sent to Luhnify until you accept the data transfer in the registration form.
* **Automatic Key Rotation & Retry:** Authenticated requests are retried once after refreshing the API key when the service answers `401 Unauthorized`.
* **Subscription & Usage Visibility:** View active plan, subscription status, scan usage, and overlimit allowance, or generate a direct link to the Luhnify panel.
* **Dynamic Document Validator (`[luhnify_validator]`):** Loads supported countries and document types per country, with example placeholders, and validates entries through WordPress AJAX handlers. Your API key never reaches the browser.
* **Appearance Settings:** Choose the border, focus, valid and invalid colors and the corner radius of the validator from the plugin screen.
* **Caching & Translation Ready:** Countries and document metadata are cached in WordPress transients. The plugin is fully internationalized (text domain `luhnify-connector`).

== External services ==

This plugin connects to the **Luhnify** API (https://luhnify.com), operated by the plugin author, which is required for the plugin to work: it creates your Luhnify account, authenticates the site and validates identity document numbers.

**Registration and verification (administrators only).** When an administrator submits the registration form (after ticking the consent checkbox), the plugin sends the WordPress administrator email, the site URL, and the name and company name typed in the form to `/wordpress/token` and `/wordpress/register`. When the administrator verifies the connection, the verification token is sent to `/wordpress/verify`. Nothing is sent before the form is submitted.

**Connected site.** Once connected, requests from the site include the API key, the install token and the site URL. The administrator screen requests the subscription and usage data (`/wordpress/subscription`) each time it is opened, and the panel link (`/wordpress/panel-link`) when the administrator clicks "Generate panel access". If the API key is rejected, the plugin requests a refreshed key (`/wordpress/sync-key`).

**Document validator (visitors).** When a visitor uses a `[luhnify_validator]` field, the country, document type and document number they enter are sent from your server to `/api/v1/validate`. The lists of supported countries and document types are requested from `/api/v1/countries` and cached for 12 hours.

This service is provided by Luhnify: [Terms of Service](https://luhnify.com/legal/terms) | [Privacy Policy](https://luhnify.com/legal/privacy).

== Installation ==

1. Upload the `luhnify-connector` directory to `/wp-content/plugins/` or install the plugin ZIP package from the WordPress admin dashboard.
2. Activate **Luhnify Connector** through the **Plugins** menu in WordPress.
3. Open **Luhnify** in the WordPress admin menu.
4. Confirm your prefilled site email and site URL, fill in **Name** and **Company / Legal Name**, accept the data transfer, and submit the registration form.
5. Open the verification link sent to your email, or enter the validation token directly in the plugin screen, and click **Verify connection**.
6. Once connected, review your plan and usage, open the Luhnify panel in a new tab, or adjust the validator appearance from the admin screen.

== Shortcode Usage ==

Insert `[luhnify_validator]` into any post, page, widget, or template:

`[luhnify_validator]`

Available attributes:

* `country`: Default ISO country code (for example, `es`, `us`, `fr`).
* `doc_type`: Default document type identifier for that country (for example, `dni`, `nie`, `nif`).
* `name`: HTML `name` attribute for the document number input (default: `luhnify_document_number`).
* `id`: Base ID prefix for generated form elements.
* `required`: Set to `1` to mark the document input as `required` (`0` by default).
* `lock_country`: Set to `1` to lock the country selection (`0` by default).
* `lock_doc_type`: Set to `1` to lock the document type selection (`0` by default).

Examples:

`[luhnify_validator country="es"]`

`[luhnify_validator country="es" doc_type="dni" lock_country="1" lock_doc_type="1" name="customer_dni" required="1"]`

== Frequently Asked Questions ==

= Does the validator expose my Luhnify API key in the frontend? =

No. Browser requests go through WordPress `admin-ajax.php` (`luhnify_get_countries`, `luhnify_get_country_documents`, and `luhnify_validate`), while the plugin sends the authenticated requests from your server.

= Can visitors abuse the validator? =

Validation requests are limited per IP address (20 per minute). Every validation counts against your Luhnify plan.

= Can I override the Luhnify API base URL for local or containerized testing? =

Yes. You can define `LUHNIFY_API_BASE_URL` in `wp-config.php` or use the `luhnify_api_base_url` WordPress filter hook.

= Why are countries or document types not reflecting recent backend changes immediately? =

Countries and per-country document types are cached in WordPress transients (`luhnify_countries_v1` and `luhnify_country_docs_*`). Clear or wait for those transients to expire after updating backend configurations.

== Changelog ==

= 0.2.1 =
* Replaced the free-form CSS editor with an appearance form (colors and radius).
* Nothing is sent to Luhnify until the administrator accepts the data transfer in the registration form.
* The email verification link now pre-fills the token; verification is confirmed with a nonce-protected form.
* Added per-IP rate limiting to the public validation endpoint.
* Fixed usage display in the admin screen, a PHP 8.0 fatal error (`array_is_list`), and several validator front-end issues.
* Documented the external service and removed bundled translation files (use translate.wordpress.org).

= 0.2.0 =
* Added loading spinner, visual input states, and hidden locked fields support in `[luhnify_validator]`.
* Added automatic `401` key sync and retry handling, plus transient caching for countries and document types.

= 0.1.0 =
* Initial release with onboarding, verification, subscription status, and `[luhnify_validator]` AJAX validation.
