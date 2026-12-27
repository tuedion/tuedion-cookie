# Tuedion Cookie — Enterprise WordPress Consent Management & Cookie Banner

[![WordPress.org](https://img.shields.io/badge/WordPress.org-Tuedion%20Cookie-21759b.svg?style=flat-square&logo=wordpress)](https://wordpress.org/plugins/tuedion-cookie/)
[![WordPress Version](https://img.shields.io/badge/WordPress-%3E%3D%206.9-blue.svg?style=flat-square&logo=wordpress)](https://wordpress.org)
[![PHP Version](https://img.shields.io/badge/PHP-%3E%3D%208.2-777bb4.svg?style=flat-square&logo=php)](https://php.net)
[![Stable Release](https://img.shields.io/badge/version-1.6.4-success.svg?style=flat-square)](https://github.com/tuedion/tuedion-cookie)
[![Accessibility](https://img.shields.io/badge/WCAG-2.2%20AA%20criteria-green.svg?style=flat-square)](https://www.w3.org/WAI/standards-guidelines/wcag/)
[![Google Consent Mode](https://img.shields.io/badge/Google%20Consent%20Mode-v2%20Ready-F4B400.svg?style=flat-square&logo=google)](https://developers.google.com/tag-platform/security/guides/consent)
[![License](https://img.shields.io/badge/License-GPLv2%20or%20later-orange.svg?style=flat-square)](https://www.gnu.org/licenses/gpl-2.0.html)

**Now on WordPress.org:** [install Tuedion Cookie from the plugin directory](https://wordpress.org/plugins/tuedion-cookie/). It is free, and updates arrive in your WordPress admin.

**Tuedion Cookie** is an enterprise-grade, privacy-first WordPress plugin that gives site owners, agencies, and developers complete control over visitor consent management and tracker blocking. It gives you tools for GDPR, ePrivacy and CCPA consent requirements; it does not by itself make a site legally compliant.

Built natively on top of Orest Bida’s high-performance [vanilla-cookieconsent](https://github.com/orestbida/cookieconsent) (v3.3.1) and [iframemanager](https://github.com/orestbida/iframemanager) (v1.3.0), Tuedion Cookie adds about **35 KB** to a page (gzip: 25 KB of JavaScript and 10 KB of CSS), with zero external cloud subscriptions or vendor lock-in.

---

## Table of Contents

- [Key Features](#-key-features)
- [Why Tuedion Cookie?](#-why-tuedion-cookie)
- [Supported Ecosystem & Compatibility](#-supported-ecosystem--compatibility)
- [Architecture & Directory Structure](#-architecture--directory-structure)
- [Building the Bundles and the Release Zip](#-building-the-bundles-and-the-release-zip)
- [Installation & Quick Start](#-installation--quick-start)
- [Developer API & Hooks](#-developer-api--hooks)
- [Changelog](#-changelog)
- [Credits & Licenses](#-credits--licenses)

---

## 🚀 Key Features

### 1. Local-First & Zero Cloud Lock-In
- All JavaScript bundles, stylesheets, and assets are hosted locally on your WordPress server.
- No remote external CDNs, tracking telemetry, or third-party monthly subscriptions.

### 2. Granular Category & Service Controls
- 4 default categories out-of-the-box: **Strictly Necessary**, **Functionality**, **Analytics**, and **Marketing**.
- Granular service-level toggles (e.g. YouTube, Google Maps, Hotjar, Facebook Pixel) allowing visitors to accept or reject individual services independently.
- One source for each cookie (`Consent\Cookie_Rules`): the category in the cookie table, the category that lets the script run and the category whose withdrawal deletes the cookie are the same. A browser does not let a script delete `HttpOnly` cookies or cookies of another domain. The plugin has a list of known login, session, cart, security and consent cookies (`Cookie_Rules::PROTECTED_NAMES`), and it never deletes the cookies on this list.

### 3. Dynamic Iframe Enforcement & Placeholder Cards
- Deny-before-consent blocking for **YouTube**, **Vimeo**, **Google Maps**, and generic iframes.
- Automatic transformation of blocked embeds into interactive, responsive Orest Bida placeholder cards featuring custom notices, an optional YouTube cover thumbnail (off by default, because the image loads from Google before consent), and single-click unlock buttons (*"Çerezleri Kabul Et ve İzle"*, *"Her Zaman İzin Ver"*).
- Includes an integrated `Window.prototype.postMessage` shield that absorbs polling loops from Elementor and YouTube API on blocked frames, eliminating console origin errors.

### 4. Google Consent Mode v2 (CoExists with Site Kit & GTM)
- Places the default signals ("denied") before the first script of the page, also when the theme prints a Google tag above `wp_head()`.
- Known limits: on a page that WordPress sends without its output buffer, the defaults stay at the start of `wp_head` (Diagnostics shows such a page). The inline Google Tag Manager container loads before consent and its tags read the signals, unless you turn on the setting "Google Tag Manager Container".
- Native gtag updates for `ad_storage`, `analytics_storage`, `ad_user_data`, and `ad_personalization`.
- Fires custom GTM dataLayer event: `tuedion_consent_update`.
- Signals follow the accepted services. `ad_storage`, `ad_user_data` and `ad_personalization` are granted only by a Google advertising service (`google-ads` by default, setting "Google Advertising Services", filter `tuedion_cookie_gcm_ad_services`) or by consent for the whole marketing category. Consent for the Meta Pixel or for a YouTube, Vimeo or Google Maps embed leaves them denied. `analytics_storage` is granted only by a Google analytics service (`google-analytics` by default, setting "Google Analytics Services", filter `tuedion_cookie_gcm_analytics_services`) or by consent for the whole analytics category. Consent for Hotjar alone leaves it denied.

| Signal | Granted after consent when |
|---|---|
| `ad_storage`, `ad_user_data`, `ad_personalization` | a Google advertising service is accepted, or every service of the mapped category (default: marketing) |
| `analytics_storage` | a Google analytics service is accepted, or every service of the mapped category (default: analytics) |
| `functionality_storage`, `personalization_storage` | a service of the mapped category (default: functionality) that is not a video or map embed is accepted, or the category has no services |
| `security_storage` | always |

- Automatic detection and collision warning if Google Site Kit or other plugins inject redundant consent defaults.

### 5. Persistent Floating Privacy Trigger (built to WCAG 2.2 AA criteria)
- Allows visitors to easily reopen and adjust their consent preferences anytime.
- Customizable corner positions (bottom-left, bottom-right, top-left, top-right), offsets, and mobile safe-area insets (`env(safe-area-inset-bottom)`).
- Full keyboard navigation accessibility (`Tab`, `Enter`, `Escape`) with high-contrast visible focus rings.

### 6. Consent Records for Audits (GDPR Art. 7(1))
- Zero database writes when logging is disabled.
- Full IP anonymization via `wp_privacy_anonymize_ip()`, non-reversible User Agent hashing, and unique consent UUIDs.
- Automatic retention cleanup via daily WP-Cron and one-click CSV audit trail export.

### 7. 9 Built-in Languages & True RTL Mirroring
- Out-of-the-box support for: **English**, **Turkish**, **German**, **French**, **Spanish**, **Italian**, **Dutch**, **Arabic**, and **Russian**.
- Automatic language detection based on document locale (`document.documentElement.lang`).
- Full Right-to-Left (RTL) layout mirroring for Arabic and Hebrew locales.

---

## ⚡ Why Tuedion Cookie?

| Capability | Tuedion Cookie | Traditional SaaS Cloud Plugins |
|---|---|---|
| **Data Privacy** | Self-hosted: settings, consent logs and scan data stay in your WordPress database | Visitor IPs routed through US/EU SaaS servers |
| **Pricing** | Free & Open Source (GPLv2+) | Recurring monthly subscription per domain/pageviews |
| **Frontend Weight** | About 25 KB JS + 10 KB CSS gzipped (vanilla JS, no framework) | 80KB – 250KB heavy bundled frameworks |
| **PageSpeed Impact** | Low: the script loads with `defer` | High (delaying LCP, CLS shifts) |
| **Iframe Handling** | Local placeholders; optional YouTube cover image | Empty white boxes or broken layouts |
| **Cache Compatibility** | Native bypass rules for 12+ caching engines | Prone to serving stale cached consent state |

---

## 🧩 Supported Ecosystem & Compatibility

### Page Builders & Themes
- **Elementor & Elementor Pro:** Full support for Video widgets, Google Maps embeds, dynamic popups, and custom image overlays.
- **Gutenberg / Block Editor:** Embed block filtering, custom HTML block isolation.
- **WooCommerce:** Essential cart, session and checkout cookies are never blocked. The order attribution cookies (`sbjs_*`) wait for marketing consent.

### Caching & Speed Engines
- **WP Rocket:** Automatically excludes iframes from `rocket_lazyload_iframe`, bypasses Delay JS for consent controllers, and flushes cache on version update.
- **LiteSpeed Cache:** Excludes the consent script from JS optimization and delay, and flushes the cache when the settings change.
- **Autoptimize, SiteGround Optimizer, Perfmatters, FlyingPress, WP-Optimize, W3 Total Cache, WP Super Cache, Cache Enabler, Cloudflare Rocket Loader.**

### Form & Anti-Spam Plugins
- **Contact Form 7**, **WPForms**, **Gravity Forms**, **Fluent Forms** (reCAPTCHA and hCaptcha challenge notices).

---

## 📂 Architecture & Directory Structure

```text
tuedion-cookie/
├── assets/
│   ├── admin/             # Scripts and styles of the admin screens
│   ├── public/
│   │   ├── css/           # tuedion-cookie.css (theme overrides & Elementor rules) + built bundle
│   │   └── js/            # bootstrap.js, event-bridge.js, google-consent-mode.js, cookie-cleaner.js, persistent-trigger.js + built files (*.min.js)
│   └── vendor/
│       ├── cookieconsent/ # Upstream Orest Bida CookieConsent v3.3.1 (unmodified release files)
│       └── iframemanager/ # Upstream Orest Bida IframeManager v1.3.0 (unmodified release files)
├── includes/
│   ├── Admin/             # Admin menus, dashboard pages, wizard, settings
│   ├── Consent/           # Frontend controller, Iframe_Enforcer, Script_Enforcer, Cookie_Rules (class-*.php files)
│   ├── Core/              # Plugin bootstrap, autoloader, lifecycle hooks
│   ├── Diagnostics/       # Scanner, system profiler, debugger
│   ├── I18n/              # Language dictionaries, translation manager
│   ├── Integrations/      # Adapters (Elementor, WooCommerce, Forms, Cache_Compatibility)
│   │   └── Google/        # Consent_Mode_V2 implementation
│   ├── Logs/              # Audit logger, CSV exporter, retention cleaner
│   └── Settings/          # Repository, defaults, validator
├── languages/             # .po/.mo localization files
├── scripts/
│   └── build-bundle.js    # Builds the minified bundles from assets/vendor and assets/public (npm run build)
├── package.json           # Build tooling (esbuild); not shipped in the WordPress.org zip
├── readme.txt             # WordPress.org standard metadata
├── README.md              # GitHub documentation
└── tuedion-cookie.php     # Main entrypoint
```

---

## 🧱 Building the Bundles and the Release Zip

Requirements: Node.js 18 or later and Git.

```sh
npm install            # installs esbuild, ESLint and stylelint (dev only)
npm run build          # rebuilds the two bundles and assets/public/js/consent-mode-head.min.js
npm run check:bundle   # fails if the committed bundles differ from a fresh build
npm run zip            # writes tuedion-cookie.zip from the last commit (HEAD)
npm test               # tests of the browser scripts (tests/js)
npm run lint           # lint:js and lint:css (Node.js 22.13 or later)
npm run lint:js        # @wordpress/eslint-plugin "recommended" (with Prettier) for assets/**/*.js
npm run lint:css       # @wordpress/stylelint-config for assets/**/*.css
```

- The linters check only the plugin's own files. `assets/vendor/` (third-party code) and the minified bundles are excluded. `npx eslint --fix assets` applies the WordPress JavaScript format; run `npm run build` afterwards, because the bundles contain the files from `assets/public/`.

- The bundles contain the CookieConsent and IframeManager release files from `assets/vendor/` byte for byte, plus the minified plugin files from `assets/public/`.
- `npm run zip` uses `git archive`, so only committed files enter the zip. `.gitattributes` (`export-ignore`) leaves out development files: `README.md`, `package*.json`, `scripts/`, the Composer, PHPCS, PHPStan, ESLint and stylelint files, and `.git*`. `THIRD-PARTY-NOTICES.txt` and every `LICENSE` file stay in the zip.
- The zip has a top-level `tuedion-cookie/` folder, as the WordPress.org plugin uploader expects.

PHP checks (Composer, PHP 8.2 or later):

```sh
composer install       # PHP_CodeSniffer, WordPress Coding Standards, PHPCompatibilityWP, PHPStan (dev only)
composer lint:phpcs    # rules in phpcs.xml.dist
composer lint:compat   # PHP 8.2 and later compatibility only
composer lint:phpstan  # static analysis, level 3 (phpstan.neon.dist)
composer test          # tests of the cookie rules (tests/php), without WordPress
```

Behaviour baseline (Node.js 20 or later, Docker, [wp-env](https://www.npmjs.com/package/@wordpress/env)). It records the front-end output, every admin screen, every AJAX action, the exports, every admin form and the data left after uninstall, so that a refactor can be checked against the output from before it:

```sh
npx @wordpress/env start                       # WordPress 7.2 on http://localhost:8895 (.wp-env.json)
node scripts/baseline.js capture before        # resets the test site, writes scripts/baseline/out/before/
# ... change the code, stage new files with git add ...
node scripts/baseline.js capture after
node scripts/baseline.js compare before after  # exit code 1 and a diff when the output changed
npx @wordpress/env stop
```

The test site loads `scripts/baseline/mu-plugins/`, which adds test trackers and embeds. It never ships with the plugin.

---

## 📥 Installation & Quick Start

1. **Install from WordPress.org (recommended):**
   Go to **WP Admin -> Plugins -> Add New Plugin**, search for **Tuedion Cookie** and click **Install Now**. You can also download it from the [plugin page on WordPress.org](https://wordpress.org/plugins/tuedion-cookie/).

   For development, clone this repository into your WordPress plugins directory:
   ```bash
   cd wp-content/plugins
   git clone https://github.com/tuedion/tuedion-cookie.git
   ```
2. **Activate:**
   Go to **WP Admin -> Plugins** and activate **Tuedion Cookie**.
3. **Configure:**
   - Navigate to **Tuedion Cookie** in the admin sidebar.
   - Run the initial Quick Setup Wizard to select your legal jurisdiction and categories.
   - Choose or customize your color palette with the real-time Split-Screen Preview Sandbox.
   - Enable **Google Consent Mode v2** if you are running Google Analytics 4 or Google Ads.

---

## 🛠 Developer API & Hooks

### Client-Side JavaScript API
```javascript
// Check if a category is accepted
window.CookieConsent.acceptedCategory('analytics');

// Open the Preferences Modal programmatically
window.CookieConsent.showPreferences();

// Re-synchronize managed iframes after dynamic DOM injection
window.TuedionCookie.activateIframes();

// Consent is per service: one accepted video service does not open the category
window.TuedionCookie.isServiceAccepted('youtube');
window.TuedionCookie.isCategoryAllowed('marketing'); // every service of the category accepted

// Listen for consent changes via Tuedion Event Bridge
window.addEventListener('tuedion:consent', function(event) {
    console.log('Consent saved:', event.detail);
});
```

### Server-Side PHP Filters
```php
// Enforce custom iframes in any custom post type or template
$safe_html = \Tuedion\CookieConsent\Consent\Iframe_Enforcer::enforce($custom_html);

// Add custom bypass handles to Script_Enforcer
add_filter('tuedion_cookie_immune_script_handles', function(array $handles): array {
    $handles[] = 'my-essential-script';
    return $handles;
});

// A custom service that is a Google advertising product: its consent grants
// ad_storage, ad_user_data and ad_personalization
add_filter('tuedion_cookie_gcm_ad_services', function(array $services): array {
    $services[] = 'my-google-ads-recipe';
    return $services;
});

// The same for analytics_storage and a custom Google analytics service
add_filter('tuedion_cookie_gcm_analytics_services', function(array $services): array {
    $services[] = 'my-ga4-recipe';
    return $services;
});

// Consent log limits: requests per minute for the whole site, and stored records (0 = no limit)
add_filter('tuedion_cookie_log_site_limit', fn(): int => 1200);
add_filter('tuedion_cookie_log_max_rows', fn(): int => 2000000);

// Proxies whose client IP header is trusted (needs a header selected in the settings)
add_filter('tuedion_cookie_trusted_proxies', function(array $proxies): array {
    $proxies[] = '198.51.100.0/24';
    return $proxies;
});

// Google domains that a map placeholder may load. www. and maps. are allowed for each domain.
// Default: the country domains that Google publishes.
add_filter('tuedion_cookie_google_maps_domains', function(array $domains): array {
    return ['google.com', 'google.de'];
});

// Let your own page buttons record consent: data-cc="accept-all", data-cc="accept-custom".
// By default they open the preferences window. Post authors can write such a button too.
add_filter('tuedion_cookie_public_config', function(array $config): array {
    $config['pageAcceptButtons'] = true;
    return $config;
});
```

More filters:

| Filter | Value |
|---|---|
| `tuedion_cookie_should_load` | Whether the banner and its scripts load on this page. Arguments: bool, plugin status |
| `tuedion_cookie_current_language` | Language code of the current page |
| `tuedion_cookie_active_languages` | List of the site languages |
| `tuedion_cookie_translations` | Texts of the banner per language |
| `tuedion_cookie_table_body` | Rows of a cookie table. Arguments: rows, category ID, language code |
| `tuedion_cookie_gcm_mapping` | Google Consent Mode signal => category ID |
| `tuedion_cookie_scanner_target_urls` | Pages that the cookie scanner opens |

The action `tuedion_cookie_settings_saved` runs after the settings are saved.

### Policy Page Shortcodes
Tuedion Cookie includes ready-to-use shortcodes for your Cookie Policy and Privacy Policy pages:
- `[tuedion_cookie_declaration]` — Renders a complete, responsive declaration of all active cookies and tracking services categorized by purpose, with localized Cookie name, Domain, Duration (lifespan), Description, and a "Change your consent" trigger button.
- `[tuedion_cookie_table category="analytics"]` — Renders an isolated cookie table for a specific category (`necessary`, `functionality`, `analytics`, `marketing`).
- `[tuedion_cookie_policy_link]` — Outputs an inline button to open the Cookie Preferences center from anywhere in your content.

---

## 📝 Changelog

### = 1.6.4 =
* **Fix:** The cookie table and the list of cookies to delete come from one class, `Consent\Cookie_Rules`. Before, the table showed cookies that no withdrawal deleted: cookies of the site owner's services, and cookies that only the cookie database knows.
* **Fix:** Turning off one service deletes its cookies. Before, the page got the names in a format that CookieConsent ignores.
* **Fix:** The table shows a cookie in the category that lets its script run. The HubSpot cookies (`__hstc`, `__hssc`, `__hssrc`) moved from analytics to marketing. With Google Consent Mode, `_gcl_*` cookies follow the category of `ad_storage`.
* **Fix:** The new file `cookie-cleaner.js` also deletes cookies on parent domains (`_ga` on example.com for a page on shop.example.com). After a withdrawal it runs once more on the next page, because a script can write its cookie again while the page closes.
* **Fix:** The plugin has a list of known login, session (`PHPSESSID` or the name that the server uses), cart, form security, firewall, load balancer, embed choice and consent cookies. It never deletes the cookies on this list, also when the settings or updated definitions put them in another category. The table lists them as necessary, and says that WordPress sets `comment_author_*` only when the visitor ticks the checkbox in the comment form.
* **Fix:** An embed that the site does not use no longer claims cookie names such as `player` or `PREF`. Embeds store their cookies on their own domain.
* **Fix:** Names with a changing end in the Open Cookie Database, such as `_ga_`, match again after an update of the definitions. The update also refreshes the cookie table.
* **Fix:** The table shows the Facebook cookie as `fr`, not as `fr$`.
* **Fix:** With "Equal Button Weight" on, the live preview shows the reject button in the color of the accept button, as the banner on the site does. The toolbar of the preview no longer runs off a screen that is 1280 pixels wide.
* **Fix:** The live preview shows the English and Turkish banner texts of the site: the language pack with the imported texts and the filter `tuedion_cookie_translations`. Before, it showed fixed texts. It places the buttons in the rows of the selected layout, and below each other in the mobile view.
* **Fix:** YouTube, Vimeo and Google Maps wait for the category that the site owner gives them (Categories & Services). Before, the page opened them only with marketing: a visitor who accepted Functionality with "Google Maps" in it still saw the placeholder, and the preferences listed the service twice. Without a setting they stay in marketing. The placeholder, the consent, the cookie table, the deletion rules and the Elementor players read the same category. In "necessary" they load without consent, as the other embeds do. Consent for an embed grants no Google signal, as before.
* **Consent again:** When one of the three has another category than marketing, the update raises the consent revision once, so that CookieConsent asks every visitor again. The format of the consent record is the same.
* **Fix:** The form "Add Tracking Service" has no preselected category, and the server refuses a service without a category of the site. Before, "necessary" was the first choice. The three embeds waited for marketing in spite of it, so the update moves them from a category without consent to marketing. A later choice of "necessary" counts. The step also runs in the request of a visitor, before the page is built. Clear the page cache of the site after the update.
* **Fix:** In block themes, the placeholder of a plain iframe keeps the distance of the theme to the block above. The reset of IframeManager removed it.
* **Wording:** Headings in the admin screens and the e-mail of the scheduled scan speak of consent and cookies, not of compliance.
* **Developers:** `Recipe_Registry::get_auto_clear_for_category()` is removed. Use `Cookie_Rules::get_category_rules()`. The `auto_clear` patterns of the `tuedion_cookie_recipes` filter work as before.
* **Developers:** `TuedionCookie.isServiceAccepted(service)` without a category uses the category of the service. Before, it always used marketing.
* **Developers:** New tests: `composer test` (cookie rules, embeds, update steps, preview texts), and `cookie-cleaner.test.js`, `embed-category.test.js` and `admin-preview.test.js` in `npm test`.

### = 1.6.3 =
* **Fix:** The plugin stores the schema version only after the table of the consent log is found in the database. Before, a new installation stored the newest version also when the database refused to create the table, and the plugin never tried again. Now it tries again after one hour, in an admin screen, a scheduled task or WP-CLI. Schema 1.0.5 checks the table once on every site and repairs affected sites.
* **Fix:** While the table is missing, administrators see a notice and the plugin sends no query to the table. A consent record is answered with the status 503, and the browser sends it again later.
* **Fix:** The activation prints no database errors. They go to the error log only.
* **Fix:** A migration step that cannot save the settings is tried again. Before, it counted as done.
* **Fix:** The scheduled scan is planned again after the plugin is deactivated and activated.
* **Fix:** The redirect to the setup wizard does not run in WP-CLI. Before, it ended the first "wp plugin" command after an activation without a message.
* **Fix:** The scanner checks for the PHP extension SimpleXML before it reads a sitemap.
* **Developers:** Admin_Bar_Debugger::enqueue_reset_script() is removed. It was empty.

### = 1.6.2 =
* **Behavior change:** The translation export writes letters such as "ş" or "é" as \u codes. The import reads old and new files.
* **Behavior change:** If you use the monthly scheduled scan, one scan runs about one hour after the update. After that it runs monthly again. The WP-Cron interval has the new name tdcc_monthly (before: monthly), and the plugin no longer registers "weekly", which WordPress has itself.
* **Behavior change:** The scanner finds the sitemaps of SEO plugins through the "Sitemap:" lines of robots.txt and does not guess file names. It skips the admin, login, REST API, XML-RPC and WP-Cron addresses that WordPress reports for the site.
* **Behavior change:** The plugin no longer reads or changes the settings of WP Rocket (wp_rocket_settings). The cleanup of entries from before 1.6.0 ran in 1.6.0 and 1.6.1. On a site that skipped these versions, old entries can stay in the WP Rocket exclusion lists; they do no harm.
* **Standards:** The scan data and the translation import have one sanitizer each, and it runs where the input is read. JSON, CSS and script output is escaped where it is printed.
* **Standards:** Script elements are built with WordPress functions. The attributes for cache plugins come from the filter wp_script_attributes and the HTML API, not from text replacement.
* **Standards:** The admin scripts have no fallback address for admin-ajax.php.
* **Standards:** Every query of the consent log goes through $wpdb->prepare(), with %i for the table name.
* **Developers:** The head script of Google Consent Mode is in consent-mode-head.js (built: consent-mode-head.min.js, replaces consent-scope.min.js). The console report of the debug mode is in debug-report.js (handle tuedion-cookie-debug-report).
* **Developers:** Script_Enforcer::script_tag() and Script_Enforcer::wrap_inline_script() use wp_get_script_tag() and wp_get_inline_script_tag(). Their result ends with a line break.
* **Developers:** Translation_Manager::export_to_json() and import_from_json() are replaced by get_export_data(), sanitize_import() and save_import().
* **Fix:** The links to the terms and privacy pages of the external services in readme.txt open the right pages.

### = 1.6.1 =
* **Security:** The consent log has a limit for the whole site (600 requests per minute) and a record limit (1,000,000), in addition to the limit per visitor. At the record limit the log stops and the Consent Logs screen shows a warning; it does not delete records. Filters: tuedion_cookie_log_site_limit, tuedion_cookie_log_max_rows.
* **Security:** The log marks records that do not come from the same browser as the first record of the consent ID. The server signs the consent ID once and the browser keeps this receipt in the consent cookie. The new column "Same Browser" is on the Consent Logs screen and in the CSV export.
* **New:** Settings for sites behind a proxy or CDN: select the header with the visitor IP address and enter the addresses of the proxies. The default is off. The header is used only for requests from these addresses. Filter: tuedion_cookie_trusted_proxies. Keep it off when the web server already corrects the visitor address (Apache mod_remoteip, nginx real_ip).
* **New:** "Records of One Visitor" on the Consent Logs screen exports or deletes the records of one consent ID. When logging is on, the [tuedion_cookie_declaration] shortcode shows visitors their own consent ID.
* **Fix:** The request limit of the log counts in fixed windows of one minute. Before this version, constant traffic from one address could keep the limit closed for longer than a minute.
* **Fix:** Scripts that depend on each other now start in the right order on the page where the visitor gives the first consent.
* **Fix:** Setup wizard: the Enter key opens the next step. Before this version it asked to reset the categories.
* **Fix:** After a withdrawal, the page reload waits up to one second for the log record. Before this version the reload after 0.2 seconds could cancel it.
* **Fix:** The CSV export reads the log in batches and has no limit of 50,000 records.
* **Fix:** When the server cannot take a log record, the browser sends it again later, up to five times. An unlock of single embeds is no longer recorded as "Accept all".
* **New:** The WordPress dashboard shows a notice when the consent log is nearly full, full, or at its request limit. A site that already has more records than the limit gets a higher limit and keeps logging.
* **New:** Diagnostics warns when the site is behind a proxy and the consent log sees only the address of the proxy.
* **Fix:** After an update, the log table changes only in a scheduled task, an admin screen or WP-CLI, and only once at a time. A visitor no longer waits for it, and the log keeps its records during the change.
* **Security:** The cookie scanner opens pages as a visitor who is not logged in. Scanned pages now run separately from the admin screen.
* **Security:** Scanner requests from the server stay on your own site also after a redirect, and have time and page limits.
* **Security:** "Update Cookie DB" downloads one fixed version of the Open Cookie Database and checks its SHA-256 checksum. The file is replaced in one step, so a broken download cannot damage it.
* **Fix:** A page that does not answer no longer stops the whole scan. The scanner skips it and shows the number of skipped pages.
* **Fix:** A scan error shows a general message. The details go to the debug log.
* **Fix:** The link in the scheduled scan e-mail opens the Categories & Services screen. Before this version it led to a page that does not exist.
* **Security:** Only the consent window and the placeholder buttons that the plugin builds record consent. Other buttons in the page with data-cc="accept-all", data-cc="accept-custom" or data-tdcc-unlock-category now open the preferences window. If your theme has its own accept button, set pageAcceptButtons to true with the filter tuedion_cookie_public_config.
* **Privacy:** Full-page blocking now also works when another plugin turns off the WordPress page buffer. Elementor does this on sites with WordPress 6.9 or later. On such a site, earlier versions did not block scripts and iframes that a theme or plugin prints directly into the page. If you use Elementor, update and check your site.
* **Privacy:** Elementor: the YouTube and Vimeo player scripts wait for consent. This covers the Video widget, background videos and the lightbox. A YouTube widget without a cover image shows the consent placeholder at once.
* **Privacy:** WooCommerce: the order attribution scripts and their cookies (sbjs_*) wait for marketing consent. An order from a visitor without this consent has no source in the order details. To change the category, add the service "WooCommerce Order Attribution" in Categories & Services.
* **Privacy:** The script blocker and the iframe blocker read the page with the WordPress HTML API, as the browser does. They find tags without quotes, in upper case, and with unusual attributes, and no longer change code or text that only looks like a tag.
* **Behavior change:** The script blocker no longer skips a tracking script because its tag contains "jquery", "cookieconsent" or "data-rocketignore". Tracking code that a plugin attaches to the WordPress handle "jquery" is blocked too. To exclude a script, use the filter tuedion_cookie_immune_script_handles or data-category="necessary".
* **Behavior change:** An iframe no longer skips the blocker because of the attribute data-service, the class tdcc-managed, or an element with the class "cll" around it.
* **Privacy:** Google Maps placeholders accept only the country domains that Google publishes. Filter: tuedion_cookie_google_maps_domains.
* **Privacy:** A video placeholder keeps only known YouTube and Vimeo player parameters. Others, for example the share ID "si", are removed.
* **Privacy:** The cookie table lists the cookies of the placeholders: im_youtube, im_vimeo and im_google-maps. Such a cookie alone no longer opens an embed.
* **Privacy:** The description of "Iframe / Video Blocking" now says what happens when it is off: the browser script still shows the placeholders, but an embed in the page contacts its provider before consent. The cookie table lists the cookies of the placeholders in both cases.
* **Fix:** A playing video no longer loads twice or stops when another embed is added to the page. Private Vimeo videos that a script adds keep their access parameter.
* **Privacy:** The plugin recognizes more tracking scripts: AdSense, Google Ads conversion, Google Publisher Tag, HubSpot, Tawk.to, self-hosted Matomo, and the inline code of LinkedIn, Microsoft Ads, X, Yandex Metrica, Criteo, Crisp and Intercom.
* **Fix:** Google services other than Maps are no longer blocked as "Google Maps": reCAPTCHA, Google Pay, Google sign-in, Programmable Search and Translate.
* **New:** A service that you add yourself can have domains. The plugin then blocks the scripts and iframes from these domains. The service list shows what is blocked.
* **Fix:** The placeholder of a video in the WordPress embed block, in the Vimeo embed code and in similar theme wrappers has no empty space above it. On phones, its text and both buttons are visible, also in Elementor. In block themes, a map or iframe in the content is as wide as the text column.
* **Fix:** The placeholders of OpenStreetMap, Spotify and SoundCloud open after consent. YouTube playlists, live streams and clips, Vimeo showcases and events, and maps.google.com addresses without a path work too. A youtube-nocookie.com video stays on that domain.
* **Behavior change:** A script with data-category but without type="text/plain" now waits for consent when the category exists on your site and is optional.
* **Developers:** Recipes from Custom_Recipe_Manager::register_recipe() and the filter tuedion_cookie_recipes now take effect, also for iframes. The filters tuedion_cookie_iframe_category and tuedion_cookie_cache_exclusions had no effect and are removed from the documentation.
* **Fix:** Script_Enforcer::wrap_inline_script() also handles "</SCRIPT>" and "<script" in the code.
* **Security:** Every change of the settings is checked and saved in one place. Two changes at the same time no longer overwrite each other, and settings that are not valid are not saved.
* **Privacy:** A service whose category does not exist goes to Marketing, or to another optional category. Before this version it could go to "Strictly Necessary", which needs no consent.
* **Privacy:** An unknown cookie from the scanner is listed for review. Visitors see it in the cookie table after you have added it to a service. Before this version the table showed it as strictly necessary.
* **New:** "Save Draft" on a live site asks first, because visitors then see no banner and nothing is blocked. The Enter key no longer saves a live site as draft.
* **New:** Diagnostics lists tracking services that are in a category without consent.
* **Fix:** After you delete a category or service, the next form on the same screen is saved correctly.
* **Fix:** An entry that you remove from the Google service lists, the scan targets or the languages no longer comes back from the defaults.
* **Fix:** A service in your own category, for example "performance" or "ads", stays in this category.
* **Security:** The translation import has limits: 1 MB, 50 languages and 50 sections per language. Entries with an invalid language code or value are skipped.
* **Security:** The Categories & Services screen shows stored scan lines as plain text.
* **Fix:** On a multisite network, a new site gets the plugin data only when the plugin is active for the whole network.
* **Removed:** The export addresses inside the admin screens, which did not give a correct file. The export buttons work as before.
* **Privacy:** Deactivating the plugin deletes log records that are past their retention time. The uninstall setting now says that the log table stays when the cleanup option is off.
* **Privacy:** The Google Consent Mode default signals ("denied") now come before the first script of the page. Before this version, a Google tag that the theme printed above wp_head() could run before them. Pages that WordPress sends without its output buffer are not covered; Diagnostics then shows a warning.
* **New:** Setting "Google Tag Manager Container": block the inline Google Tag Manager snippet until the visitor gives consent. The default is off, as before: the container loads and its tags read the consent signals.
* **New:** The settings and Diagnostics warn when an ad, analytics or personalization signal is mapped to the "necessary" category, because it is then granted before consent.
* **Behavior change:** The dataLayer event tuedion_consent_update is sent once for each consent state. Before this version a returning visitor could cause three events on one page view. Its source_event for a returning visitor is "early_head_restore".

### = 1.6.0 =
* **Privacy fix:** The "Accept Cookies & Watch" and "Always allow" buttons on a video or map placeholder now accept only that service, for example YouTube. Before this version such a click could accept the whole marketing category: other marketing services such as the Facebook Pixel loaded, and the Google Consent Mode signals ad_storage, ad_user_data and ad_personalization became granted. Embeds now load per accepted service, and the Google Consent Mode signals come from the accepted services: ad_storage, ad_user_data and ad_personalization are granted only when the visitor accepts a Google advertising service (google-ads by default) or every service of the marketing category. Consent for the Meta Pixel alone keeps them denied. In the same way, analytics_storage is granted only when the visitor accepts a Google analytics service (google-analytics by default) or every service of the analytics category. Consent for Hotjar alone keeps it denied. The update raises the consent revision by one, so every visitor sees the consent banner once again.
* **Behavior change:** A blocked script that names a category but no service (data-category without data-service) now runs only when the visitor accepts every service of that category, for example with "Accept all". A category that holds only video and map embeds counts as accepted for such scripts only when every category is accepted. Before this version the script ran as soon as one service of its category was accepted. To tie a script to one service, add data-service, or pass the service to Script_Enforcer::script_tag() or wrap_inline_script().
* **Security fix:** Video and map placeholders now take only plain text as title, a valid YouTube or Vimeo video ID or a Google Maps URL on google.com or a Google country domain, and no data-iframe-* attributes. A thumbnail loads only from i.ytimg.com and only when video thumbnails are on. Before this version, post content from a user without the unfiltered_html capability could run scripts through such a placeholder. The new file assets/public/js/placeholder-guard.js (handle tuedion-cookie-placeholder-guard) checks every placeholder before IframeManager runs.
* **Privacy fix:** The iframe blocker reads iframe attributes with the WordPress HTML API. Before this version, text in another attribute, for example a video title in an oEmbed iframe, could let the iframe load before consent.
* **Behavior change:** A script of a catalogue service that is not set up in Categories & Services no longer gets a data-service attribute. It is blocked at category level and runs only when the visitor accepts the whole category, and the preferences window shows no separate switch for it. Before this version such a switch could grant the Google Consent Mode signals of the whole category. Add the service in Categories & Services to give visitors a separate switch.
* **Privacy fix:** A Google tag with a Google Ads or Floodlight ID (AW-, DC-), for example gtag/js?id=AW-... or gtag('config', 'AW-...'), now counts as Google Ads (marketing), not as Google Analytics. A gtag block that configures both an Analytics and an Ads ID needs consent for Google Ads; put the two IDs in separate blocks to keep Analytics apart.
* **Privacy:** Video placeholders no longer load thumbnails from third parties by default. Before this version every YouTube placeholder loaded its cover from i3.ytimg.com and every Vimeo placeholder from vumbnail.com before consent, so visitor IP addresses reached Google and the vumbnail.com operator. A new setting, "YouTube Thumbnails Before Consent" (off by default), shows the YouTube cover from i.ytimg.com. Vimeo thumbnails are removed.
* **WP Rocket:** The plugin no longer writes its exclusion list into WP Rocket's saved settings (wp_rocket_settings). The rocket_delay_js_exclusions and rocket_exclude_js filters keep the plugin files out of delay and minification. A one-time upgrade step removes the 22 entries that earlier versions added; entries you added yourself stay. Earlier versions also removed matching entries from WP Rocket's "Excluded JavaScript Files" for defer; the upgrade cannot restore those, so check that list if you had added one of the plugin's own file names to it.
* **Libraries:** Updated CookieConsent from 3.1.0 to 3.3.1 and IframeManager from 1.2.5 to 1.3.0. The plugin always runs CookieConsent in opt-in mode, so the opt-out change in CookieConsent 3.2.1 does not apply.
* **Fix:** IframeManager 1.3 ignores a second run() call. The plugin now calls reset() before it runs IframeManager again for iframes added after page load (popups, AJAX content), so those iframes still get a consent placeholder.
* **Compatibility:** Tested up to WordPress 7.2.
* **Admin:** The About, Dashboard, Diagnostics and Wizard screens and the system report read the bundled library versions from one constant. The About screen now lists IframeManager.
* **Licensing:** The third-party notices file is now THIRD-PARTY-NOTICES.txt (Plugin Check accepts no other markdown file in the plugin root). It now covers IframeManager, and its LICENSE file ships with the plugin.
* **Fix:** The "theme switched" entry of the site change watcher recorded the previous theme name, because after_switch_theme passes the old theme. It now records the new theme.
* **Compatibility:** The consent log CSV export passes the CSV escape character explicitly, as PHP 8.4 requires. The file now follows RFC 4180: a backslash in a value is an ordinary character.
* **Standards:** The PHP code passes the full WordPress Coding Standards 3.4 ruleset (layout, naming, documentation, security, database, escaping, i18n and WordPress API rules) and PHPCompatibilityWP for PHP 8.2 and later. The plugin's own JavaScript and CSS pass @wordpress/eslint-plugin and @wordpress/stylelint-config. Unused hook arguments were removed, and every remaining phpcs:ignore, eslint-disable and stylelint-disable states its reason.
* **Uninstall:** "Delete all data on uninstall" now also removes the scanner options (scan history, manual overrides, unknown resources, change detection, known cookies), the activation redirect transient and both scheduled events. On multisite each site follows its own setting; before, the main site setting decided for every site.
* **Multisite:** Network activation, deactivation and uninstall now reach every site (the site list was limited to 100) and switch back to the original site after each one.
* **Developers:** The library script and style handles are renamed with the plugin prefix: cookieconsent-vendor is now tuedion-cookie-cookieconsent, iframemanager-vendor is now tuedion-cookie-iframemanager. In the default bundle mode they are empty aliases of the bundle; code that lists the old names as a dependency must use the new names.
* **Developers:** PHP classes follow the WordPress naming style: `Iframe_Enforcer` in `includes/Consent/class-iframe-enforcer.php`, and so on. Namespaces do not change. The old names `Tuedion\CookieConsent\Consent\IframeEnforcer`, `Tuedion\CookieConsent\Consent\ScriptEnforcer` and `Tuedion\CookieConsent\Integrations\CustomRecipeManager` still work through `class_alias()` with a deprecation notice. They will be removed in 2.0.0.
* **Developers:** PHP method names follow the WordPress naming style. The public helpers `Script_Enforcer::scriptTag()`, `Script_Enforcer::wrapInlineScript()` and `Custom_Recipe_Manager::registerRecipe()` are now `script_tag()`, `wrap_inline_script()` and `register_recipe()`. The old method names still work with a deprecation notice until 2.0.0.
* **Google Consent Mode:** New settings "Google Advertising Services" and "Google Analytics Services" (Settings, Google Consent Mode). They list the service IDs whose consent grants the three ad signals (default: google-ads) and analytics_storage (default: google-analytics). Diagnostics, Google Consent Mode now shows for each signal which consent grants it.
* **Developers:** The new file assets/public/js/consent-scope.js (handle tuedion-cookie-consent-scope) holds the consent rules for the bootstrap and Google Consent Mode. New helpers: window.TuedionCookie.isServiceAccepted(service, category) and window.TuedionCookie.isCategoryAllowed(category). The tuedion_consent_update dataLayer event now lists in tuedion_accepted_categories only the categories that the visitor accepted as a whole (the same rule as for scripts without data-service), and adds tuedion_accepted_services with the choice per service. New filters: tuedion_cookie_gcm_ad_services and tuedion_cookie_gcm_analytics_services.
* **Developers:** The filter tuedion_cookie_immune_script_handles, documented in the README, now takes effect. Before this version the plugin did not apply it. Each item passes through sanitize_key(), so use lowercase handles. A result that is not an array falls back to the built-in list, and the built-in handles always stay immune.
* **Fix:** Settings > Translations > "Reset to defaults" stopped with a fatal error (a class import was missing). It now removes the custom translations as intended.
* **Fix:** Diagnostics > Google Consent Mode showed "marketing" for every signal. It now shows the active mapping.
* **Fix:** The cookie scanner on the Categories screen now uses the scan targets saved in Settings. Before this version it always used the home page, pages and posts.
* **Fix:** The hidden Setup Wizard screen now has a browser tab title and no longer writes a strip_tags() deprecation notice to the debug log.
* **Fix:** The daily consent log cleanup is hooked through a callback that returns nothing, as WordPress actions expect.
* **Fix:** A newly added service row on the Categories screen now shows its short green highlight. Browsers ignored the animation, because its keyframes used !important.
* **Fix:** The message after adding or removing a service on the Categories screen showed HTML entities, for example &quot; around the service name. The AJAX messages are now plain text, and the screen escapes them once.
* **Fix:** The delete link of a service row added without a page reload had &amp; in its address, so when opened in a new tab it did not delete the service. The server now sends a plain URL, and the screen escapes it once.
* **Fix:** The "Last scan" line on the Categories screen always showed "1 second ago". The time since the scan is now computed each time the screen loads.
* **Fix:** TuedionCookie.unlockCategory() and unlock buttons without a service replaced the accepted categories of the visitor with the one category, so earlier choices were lost. The other choices now stay. A category with services is accepted with all its services. For a category without services, the preferences window opens when another category has a partial service choice.
* **Fix:** Two service changes on the Categories screen at the same time (add, remove, synchronize detected services) could remove each other's change. Each request now takes a short lock and reads the settings again. When the lock stays busy for 5 seconds, the screen asks to reload the page.
* **Fix:** The full-page script blocker no longer runs one regular expression over the whole page. A very large inline script could stop it and send an empty page. The iframe blocker keeps the page as it is when its regular expression fails.
* **Fix:** The draft banner is shown only to administrators. The tuedion_cookie_preview query parameter no longer opens it for other visitors.
* **Fix:** The consent entry in the admin bar escapes its title and shows the consent ID only when it is a UUID.
* **Fix:** The "Update Cookie DB" download reads at most 5 MB.
* **Fix:** The consent log rate limit now stops at 20 log requests (30 nonce requests) per minute. Before this version it allowed one more.
* **Google Consent Mode:** An expired consent record in localStorage no longer restores the signals early. When CookieConsent does not accept the stored record, the signals go back to denied.
* **Wording:** The suggested privacy policy text calls the consent log record pseudonymized, not anonymized, lists what the record holds, and uses the cookie name and lifetime from the settings. The readme now describes when the Google Consent Mode defaults come too late (a Google tag before wp_head, an inline Google Tag Manager snippet).
* **Wording:** The readme and admin screens no longer state compliance as a fact ("WCAG 2.2 AA compliant", "GDPR/ePrivacy ready"). They describe the tools and the criteria they are built to.
* **Requirement:** WordPress 6.9 or later is now required. Full-page script and iframe blocking uses the core template enhancement output buffer (wp_template_enhancement_output_buffer). The plugin no longer opens a page-wide output buffer with ob_start().
* **Storage:** The "Update Cookie DB" download is saved to wp-content/uploads/tuedion-cookie/ instead of the plugin folder, with index.php and .htaccess guards. The bundled seed file stays read-only and is used as the fallback.
* **Fix:** The cookie database is read with wp_json_file_decode(), so it no longer depends on WP_Filesystem credentials on the front end.
* **Privacy:** The cookie database download no longer sends the site URL in its user agent.
* **Security:** Client scanner payloads are sanitized before storage: discovered_urls with esc_url_raw() and an http/https check, settings with a typed key and value check (Cookie_Scanner and Scan_Model::from_array()).
* **Security:** Scanner page requests use wp_safe_remote_get(). The sitemap reader follows child sitemaps only on the site's own host.
* **Fix:** Scan run IDs are generated in lowercase and checked against a fixed pattern when loaded.
* **Deprecation:** Removed the deprecated libxml_disable_entity_loader() calls. Sitemap parsing keeps LIBXML_NONET.
* **Deprecation:** Made the nullable parameter of Unknown_Resource_Detector::get_all() explicit (implicit nullable types are deprecated in PHP 8.4).
* **Standards:** Google Consent Mode v2 defaults and Profiler telemetry are printed with wp_print_inline_script_tag().
* **Uninstall:** Removes the uploads/tuedion-cookie folder of every site on multisite when "clean on uninstall" is enabled.
* **Build:** Added scripts/build-bundle.js (esbuild) to rebuild the minified bundles from the shipped sources. Library files now enter the bundle byte for byte. This restores 9 CookieConsent and IframeManager CSS selectors that the previous minifier had changed (for example "#cc-main :after" had become "#cc-main:after").
* **Documentation:** Rewrote the "External services" section: services the plugin connects to, cookie scanner requests, and services it only recognizes and blocks, with corrected terms and privacy links.

### = 1.5.1 =
* **Iframe & Google Maps Layout Fix:** Resolved layout collapse on Google Maps and standalone iframes by restoring normal relative flow positioning on `div[data-service].tdcc-managed` outside Elementor video wrappers.
* **Iframe Consent Unlock Cycle Fix:** Fixed lifecycle bug where dynamically created consented iframes were intercepted and converted back into placeholder DIVs by the prototype interceptor and MutationObserver.
* **Granular Service Acceptance:** Updated `syncIframes` to properly support granular service acceptance (`google-maps`, `youtube`, `vimeo`) without rejecting unconsented services globally.
* **International Embed Detection:** Expanded Google Maps embed detection across all international domains (`google.com/maps`, `maps.google.*`, `google.[cTLD]/maps`).
* **Cache Flush:** Bumped plugin and asset version to 1.5.1 to force immediate cache renewal across browsers, CDNs, and WordPress cache plugins.

### = 1.5.0 =
* **Performance & Asset Consolidation:** Consolidated public frontend into unified, minified JS and CSS bundles (`tuedion-cookie.bundle.min.js` & `.bundle.min.css`), eliminating 1.6s+ PageSpeed render-blocking network waterfalls.
* **WordPress 7.1 Architecture:** Implemented native dependency-aware script loading strategy (`strategy => 'defer'`) with full backward and forward compatibility (WordPress 6.3 - 7.1+).
* **Cache Compatibility Layer:** Refined speed optimizer integration across WP Rocket, LiteSpeed Cache, Perfmatters, and FlyingPress—preserving delay-until-interaction immunity while permitting non-blocking browser defer.
* **Google Consent Mode v2 Early Hydration:** Introduced Zero-Latency Early Hydration in `wp_head` priority 0, restoring returning visitor consent immediately for Google Tag Manager and GA4 without external JS dependencies.
* **WordPress Dev Tooling:** Added official `@wordpress/scripts` toolchain with `package.json` (`npm run build`, `lint`, `format`) and standalone dual-runtime (Node.js & PHP CLI) production bundlers.

### = 1.4.2 =
* **Smart Scan & Full Scan:** Added Smart Scan (XML sitemap & dynamic menu link discovery) and Full Website Scan alongside the Quick Sampler, complete with real-time multi-phase progress telemetry.
* **Database Performance:** Optimized queries when auditing large post and custom post type catalogs, preventing database query slowdowns.
* **Cookie Lifespan Accuracy:** Improved duration calculation across all 9 languages in public tables and declaration shortcodes.
* **Security & Hardening:** Enhanced crawler network security with secure-by-default SSL verification and strictly sanitized administrative endpoints.
* **WordPress Standards:** Fully verified against the latest WordPress 6.x and VIP coding standards.

### = 1.4.1 =
* **Privacy & Isolation:** Ensured internal WordPress authentication and UI state cookies (`wordpress_logged_in_*`, `wp-settings-*`) are isolated from public visitor preferences.
* **Scan Scope & CPT Discovery:** Added dynamic Custom Post Type (CPT), Page, and Post scope selector with interactive chips and multi-step animated progress bar.
* **Scheduled Background Crawl Scope:** Added configurable content type scope for WP-Cron background automated scanning.
* **Performance:** Updated runtime configuration cache for instant asset synchronization.

### = 1.4.0 =
* **Scanner v2 Enterprise Architecture:** Decoupled cookie intelligence into three distinct, extensible layers: Cookie Database, Service Registry (40+ enterprise services), and Detection Engine.
* **Open Cookie Database Integration:** Integrated offline community-curated cookie catalogue with exact $O(1)$ lookup and wildcard matching, supported by an optional manual admin updater.
* **Multi-Factor Confidence Scoring:** Introduced deterministic scoring (0-100%) and 5 confidence tiers (`Confirmed`, `Very Likely`, `Probable`, `Possible`, `Weak`) with comprehensive evidence trails.
* **Storage Key Auditing:** Expanded client-side DOM audit to safely detect `localStorage` and `sessionStorage` tracker keys without accessing or storing values.
* **UI & Transparency:** Added dynamic confidence badges, verified Open Cookie DB markers, and refined admin UI styling.
* **Cache Busting:** Incremented runtime transient cache keys to `v140`.

### = 1.3.3 =
* **Security & Isolation:** Hardened Cookie Scanner to extract non-sensitive cookie names only; isolated WordPress authentication and session cookies.
* **postMessage Validation:** Enforced strict `window.location.origin` target and receiver verification, eliminating wildcard targets.
* **AJAX Hardening:** Added strict HTTP method verification, 200KB payload limit, and granular type-based sanitization for scanner data.
* **WordPress Standards:** Replaced inline scripts, styles, and redirects with WordPress Enqueue API and `wp_safe_redirect()`.
* **Enforcer & Registry Hardening:** Implemented strict attribute whitelist in `ScriptEnforcer` and host-aware domain matching in `RecipeRegistry`.
* **Transparency:** Added detailed offline signature disclosures in documentation.

### = 1.3.2 =
* **Cache Busting:** Incremented runtime transient cache key to `v132`.

### = 1.3.1 =
* **Scheduled Automated Scanner:** Integrated continuous background site crawl with daily/weekly/monthly frequency via WP-Cron.
* **Drift Detection & Email Alerts:** Instant notification dispatched to security/admin contact upon discovering new unclassified cookies.
* **Admin Quick Navigation:** Added anchor jump menu on Settings page for instant access to Scheduled Scanner and compliance tools.
* **Category Console Integration:** Added Automated Scan status badge and configuration shortcut directly inside Categories & Services tracker hero.
* **Auth Cookie Visibility Fix:** Prevented WordPress login session cookies (`wordpress_logged_in_*`) from showing in public declaration table on cached pages for guest visitors.
* **Cache Busting:** Incremented runtime transient cache key to `v131` for immediate opcache, object cache, and transient invalidation.

### = 1.3.0 =
* **Cookie Lifespan Disclosure:** Added a cookie expiration (`duration`) column to `CookieTableBuilder` in all 9 supported languages (storage period information, see GDPR Art. 13 and EDPB guidance).
* **Iframemanager 9-Language Dictionary:** Expanded embed blocking notice and action buttons to `tr`, `en`, `de`, `fr`, `es`, `it`, `nl`, `ar`, `ru`.
* **Live Declaration Shortcodes:** Added `[tuedion_cookie_declaration]` and `[tuedion_cookie_table]` for automated compliance policy pages.
* **Scheduled WP-Cron Cookie Scanner:** Added continuous automated background site crawl with instant email alerts when newly installed unclassified cookies are discovered.
* **Global Output Buffer Inline Script Blocker:** Intercepts and pauses hardcoded inline `<script>` tags pasted directly in themes or headers prior to consent.
* **Gettext i18n & Turkish Translation:** Generated comprehensive 560+ string translation template `tuedion-cookie.pot` and Turkish `tuedion-cookie-tr_TR.po`.
* **Fixed postMessage DOMException loop** on unconsented embed frames by introducing a `Window.prototype.postMessage` shield.
* **Resilient video URL extraction** from Elementor widget metadata and iframe data attributes.
* **Reordered stylesheet enqueues** so public CSS cleanly overrides iframemanager defaults.
* **Removed data-widget attribute** on video placeholders to preserve responsive 16:9 aspect-ratio padding.

### = 1.2.9 =
* **Fixed IframeManager placeholder layout** inside Elementor responsive wrappers by positioning the card absolutely and suppressing conflicting `:before` padding.
* **Added prominent consent notice** (*"Bu videoyu izlemek için lütfen çerezleri kabul edin..."*) with modern primary and secondary action buttons matching Orest Bida demo.
* **Added native data-thumbnail and data-title attributes** to IframeEnforcer DIV output to display YouTube cover preview immediately.
* **Added single-video load button synchronization** with CookieConsent service acceptance.

### = 1.2.8 =
* **Re-architected IframeEnforcer** with Orest Bida Iframemanager DIV structure, so embeds stay blocked until consent.
* **Added native support for WP Rocket lazyload attributes** (`data-lazy-src`) and automatic `rocket_lazyload_iframe` exclusion.
* **Implemented client-side HTMLIFrameElement prototype interception** to prevent dynamic unconsented YouTube embeds.
* **Added instant DOM scanner** for static page-cached HTML and early MutationObserver for Elementor widgets.
* **Fixed Elementor overlay click listener** to prevent hijacking non-video page clicks and lightbox elements.
* **Added full multilingual support** and instant consent synchronization between CookieConsent and Iframemanager.

### = 1.2.4 =
* **Fix:** Prevent Configured Categories from becoming empty during edge-case installations via robust self-heal mechanism.
* **Fix:** Prevent JSON translation export from opening as a page in browser by forcing octet-stream headers.
* **Fix:** CookieConsent library auto-detect language configuration now defaults to `"document"` instead of `"browser"` to accurately respect the WordPress site language.
* **Tweak:** Removed redundant translation fields for Privacy Policy and Terms titles from Settings; they now fully synchronize with the JSON translation dictionary.
* Minor code refinements in Admin pages and Repositories.

### = 1.2.3 =
* Implemented reactive, asynchronous service catalogue: 1-click preset addition and deletion without full page reloads.
* Added real-time DOM synchronization across Detected Services and Supported Presets catalogue panes.
* Added non-intrusive floating Toast notifications for admin actions with auto-dismissal.
* Added catalogue active tab session persistence across navigation.
* Added asynchronous batch sync for discovered tracking services.
* Bumped runtime compilation cache version to v123.

### = 1.2.2 =
* Added custom title/label management for Privacy Policy and Terms & Conditions across global defaults and per-language overrides.
* Dynamically connected localized legal titles to CookieConsent banner and modal footers.
* Fixed translation JSON export: eliminated raw page rendering by enforcing output buffer cleanup, binary download headers, and HTML5 download attribute.
* Fixed CSV and diagnostics JSON export handlers to support direct one-click browser download.
* Bumped runtime compilation cache version to v122.

### = 1.2.1 =
* Fixed FormsAdapter fatal TypeError on WPForms and Fluent Forms by converting filters to type-safe action hooks.
* Fixed Contact Form 7 captcha consent notice placement before form submit button.
* Fixed Elementor iframe blocking during editor and preview modes, preserving builder usability.
* Fixed iframe enforcement to strictly respect both category and granular service acceptance.
* Fixed iframe re-blocking and reset on consent revocation.
* Fixed Google Consent Mode v2 cache safety: non-essential default signals are denied in HTML and restored early via client-side cookie validation with revision checks.
* Fixed script enforcer module preservation (`type="module"`) and added immune handles for WooCommerce core scripts.
* Fixed RecipeRegistry to respect user-customized category assignments.
* Fixed consent logging rate limiting, UUID validation, allowlist category filtering, and 403 expired nonce auto-refresh retry.
* Fixed translation keys sanitization in TranslationManager to preserve camelCase for CookieConsent v3.
* Fixed CSV formula injection vulnerability and added dedicated admin-post export handlers for audit logs, translations, and diagnostics.
* Fixed Compiler transient caching to be locale-dependent and respect language settings.
* Fixed WooCommerce adapter essential cookie injection hook.
* Fixed CacheCompatibility to eliminate redundant `admin_init` database writes.
* Fixed CookieScanner to enforce SSL verification by default and accurately flag Google Fonts management.
* Enhanced multisite network activation, deactivation cron cleanup, and uninstall data purging.
* Added full unmodified GNU GPLv2 license documentation.

### = 1.2.0 =
* Added Website Tracker & Cookie Scanner with active service crawl and cookie mapping inventory.
* Added 22 Global Service Recipes catalogue with one-click preferences synchronization.
* Added real-time Design Preset & Surface Color Customizer with zero-delay live frame synchronizer.
* Refactored admin styling architecture to fully eliminate template inline CSS and optimize Materio compatibility.
* Implemented dynamic asset cache-busting via file modification timestamps.

### = 1.1.0 =
* Enhanced Polylang & WPML multi-language policy URL resolver.
* Added granular cookie inventory tables in visitor preferences modal.
* Upgraded privacy trigger icon library with native SVG cookie icons.

### = 1.0.0 =
* Official production 1.0.0 release.
* Upstream Orest Bida vanilla-cookieconsent bundled and pinned at v3.1.0.
* Enterprise admin interface with tabbed navigation, live sandbox preview, and responsive viewport toggles.
* Persistent privacy trigger built to WCAG 2.2 AA criteria, with collision avoidance.
* Native script rewriting and accessible iframe placeholder cards.
* Google Consent Mode v2 integration with early default state injection and Google Site Kit conflict detection.
* 9 built-in language dictionaries with automatic locale detection and RTL mirroring.
* Consent audit logging with strict IP anonymization, daily cleanup cron, and CSV export.
* Ecosystem adapters for WooCommerce, Elementor, Contact Form 7, WPForms, Gravity Forms, and Fluent Forms.
* Universal caching compatibility across 12 WordPress performance plugins and Cloudflare Rocket Loader.
* Diagnostics platform featuring Config Inspector, Script Tracker Inventory, and Support Report Exporter.

---

## ⚖ Credits & Licenses

- **Tuedion Cookie** is licensed under the [GNU General Public License v2.0 or later](LICENSE).
- Powered by [Orest Bida's CookieConsent](https://github.com/orestbida/cookieconsent) (MIT License) and [IframeManager](https://github.com/orestbida/iframemanager) (MIT License).
- Cookie definitions dataset provided by [Open Cookie Database](https://github.com/jkwakman/Open-Cookie-Database) by Jan Kwakman and contributors (Apache License 2.0).
- Detailed third-party notices and full license texts available in [THIRD-PARTY-NOTICES.txt](THIRD-PARTY-NOTICES.txt).
- Designed and maintained by [Tuedion](https://tuedion.com).
