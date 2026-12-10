# Luhnify Connector

WordPress plugin to connect a WordPress site with **Luhnify**, manage organization onboarding, verification, and automatic API key synchronization, and validate identity documents in real time via AJAX without exposing API credentials in the browser.

## Features

* **Guided Onboarding & Verification:** Request a registration token (`/wordpress/token`), register the organization (`/wordpress/register`), and complete email/token verification (`/wordpress/verify`).
* **Automatic Key Rotation & Retry:** Authenticates requests using `X-API-KEY`, `X-INSTALL-TOKEN`, and `X-SITE-URL`. Automatically calls `/wordpress/sync-key` and retries once on `401 Unauthorized` responses.
* **Subscription & Usage Visibility:** Displays the active plan, subscription status, scan quota usage, and overlimit status from `/wordpress/subscription`, and supports one-click panel access via `/wordpress/panel-link`.
* **Dynamic Document Validator (`[luhnify_validator]`):** Loads supported countries (`GET /api/v1/countries`) and document types per country (`GET /api/v1/countries/{country_code}/documents`) with example placeholders (`document_number_example`), and validates document numbers (`POST /api/v1/validate`) through WordPress AJAX handlers.
* **Transient Caching:** Caches countries and per-country document metadata in WordPress transients to reduce external API calls and improve frontend responsiveness.
* **Modular Architecture:** Separates API communication (`Luhnify_Client`), admin UI/connection lifecycle (`Luhnify_Admin`), and frontend scanning/shortcodes (`Luhnify_Scanner`).

## Requirements

* **WordPress:** 6.5 or higher
* **PHP:** 8.0 or higher
* **Outbound HTTP Access:** Ability for the WordPress server to reach the Luhnify API base URL (default: `https://luhnify.com`)

## Directory Structure

```text
luhnify-connector/
├── luhnify-connector.php
├── README.md
├── uninstall.php
├── readme.txt
├── assets/
│   ├── css/luhnify-scan.css
│   └── js/luhnify-scan.js
└── includes/
    ├── class-luhnify-client.php
    ├── class-luhnify-admin.php
    └── class-luhnify-scanner.php
```

## Installation & Connection

1. Upload the `luhnify-connector` directory to `/wp-content/plugins/` (and ensure `assets/js/luhnify-scan.js` is present).
2. Activate **Luhnify Connector** from **Plugins** in the WordPress admin dashboard.
3. Open **Luhnify** in the WordPress admin menu.
4. Confirm the prefilled site email and site URL, enter your **Name** and **Company / Legal Name**, and submit the registration form.
5. Open the verification link sent to your email—or enter the verification token directly in the plugin screen—to activate the installation and receive your initial `X-API-KEY` and `X-INSTALL-TOKEN`.
6. Once connected, you can inspect your current plan and scan usage, generate a direct sign-in link to open the Luhnify panel in a new tab, or reset the connection if needed.

## Using the Document Validator Shortcode

Insert the `[luhnify_validator]` shortcode into any post, page, widget, or template:

```text
[luhnify_validator]
```

### Shortcode Attributes

* `country`: Default ISO country code in lowercase or uppercase (for example, `es`, `us`, `fr`).
* `doc_type`: Default document identifier for that country (for example, `dni`, `nie`, `nif`).
* `name`: HTML `name` attribute for the document number `<input>` (default: `luhnify_document_number`).
* `id`: Base ID prefix used for the generated form elements.
* `required`: Set to `1` to add the HTML `required` attribute to the document input (`0` by default).
* `lock_country`: Set to `1` to disable the country `<select>` (`0` by default).
* `lock_doc_type`: Set to `1` to disable the document type `<select>` (`0` by default).

### Usage Examples

Default validator with country and document type loaded dynamically:

```text
[luhnify_validator country="es"]
```

Locked Spanish DNI field inside a custom form:

```text
[luhnify_validator country="es" doc_type="dni" lock_country="1" lock_doc_type="1" name="customer_dni" required="1"]
```

Embedding from a PHP theme template or custom form handler:

```php
<?php
echo do_shortcode('[luhnify_validator country="es" name="document_number" required="1"]');
?>
```

## How It Works Internally

### Authentication & Automatic Sync
* Outbound requests to Luhnify include `X-API-KEY`, `X-INSTALL-TOKEN`, and `X-SITE-URL`.
* When a request returns HTTP `401`, `Luhnify_Client` requests a refreshed key via `/wordpress/sync-key`, persists the updated credentials in WordPress options, and retries the original request transparently.

### AJAX Proxy & Caching
* Browsers never receive the `X-API-KEY` or `X-INSTALL-TOKEN`. Instead, `assets/js/luhnify-scan.js` talks to WordPress `admin-ajax.php` actions:
    * `luhnify_get_countries` -> calls `GET /api/v1/countries` (cached via WordPress transient).
    * `luhnify_get_country_documents` -> calls `GET /api/v1/countries/{country_code}/documents` (cached via WordPress transient per country code).
    * `luhnify_validate` -> calls `POST /api/v1/validate` with `country_code`, `document_type`, and `document_number`, returning `{"valid": bool, "message": string}`.

### Configuration & Hooks
* **Base URL Override:** The default base URL is `https://luhnify.com` (`LUHNIFY_API_BASE_URL`). You can override it for local or containerized environments using the `luhnify_api_base_url` WordPress filter or defining `LUHNIFY_API_BASE_URL` before the plugin loads.

```php
<?php
add_filter('luhnify_api_base_url', static function (): string {
    return 'http://host.docker.internal:8000';
});
```

## Troubleshooting

* **404 Not Found when connecting:** Verify `LUHNIFY_API_BASE_URL` (or `luhnify_api_base_url`) points to the right host/port and that `/wordpress/*` and `/api/v1/*` routes match your backend configuration.
* **Connection issues between Docker containers:** Avoid using `localhost` inside a WordPress container when targeting another service. Use a shared external Docker network with the target service name or `host.docker.internal` (with `host-gateway` configured if needed).
* **Stale countries or document types:** Clear or wait out the WordPress transients (`luhnify_countries_v1` and `luhnify_country_docs_*`) if country or document configurations change on the backend.