=== Tuedion Cookie ===
Contributors: odinmarkov
Tags: cookie, consent, gdpr, privacy, cookie banner
Requires at least: 6.9
Tested up to: 7.2
Requires PHP: 8.2
Stable tag: 1.6.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Fast, local-first cookie consent with Google Consent Mode v2, script & iframe blocking, WCAG accessible UI, and live preview.

== Description ==

Tuedion Cookie gives site owners and enterprise administrators complete control over visitor consent management on WordPress. Built on top of Orest Bida's lightweight and high-performance vanilla-cookieconsent (v3.3.1) and IframeManager (v1.3.0) libraries, it lets sites manage cookies, scripts, iframes, and consent records without heavy dependencies, external cloud scripts, or a third-party subscription.

= Key Features =

* **Local-First & Zero Cloud Lock-In:** Core banner assets and styles are bundled locally. No mandatory external CDN calls or remote runtime dependencies.
* **Granular Category & Service Controls:** Out-of-the-box support for Strictly Necessary, Functionality, Analytics, and Marketing categories, plus individual service toggles.
* **Interactive Live Preview Sandbox:** Real-time split-screen preview in the admin with desktop, tablet, and mobile viewport simulation.
* **Persistent Privacy Trigger (built to WCAG 2.2 AA criteria):** Reversible consent made accessible via a floating trigger button with customizable positions, offsets, and mobile collision avoidance.
* **Script & Iframe Enforcement:** Native deny-before-consent script blocking (`type="text/plain"` and `data-category`) and accessible placeholder cards for YouTube, Vimeo, Google Maps, OpenStreetMap, Spotify, and SoundCloud iframes.
* **Google Consent Mode v2 First-Class Support:** Early `<head>` default state injection (priority 0) with automatic gtag updates and GTM custom event (`tuedion_consent_update`). Includes Site Kit duplicate detector.
* **Internationalization & RTL Support:** Built-in translations for 9 languages (English, Turkish, German, French, Spanish, Italian, Dutch, Arabic, Russian) with automatic document language detection, long-word hyphenation, and true RTL mirroring.
* **Consent Records for Audits (GDPR Art. 7(1)):** Minimal, privacy-first consent logging with zero DB writes when disabled, strict IP anonymization (`wp_privacy_anonymize_ip()`), non-reversible User Agent hashing, automated retention cleanup, and CSV export.
* **WordPress Ecosystem Adapters:**
  - **WooCommerce:** Essential cart and session cookies are never blocked. The order attribution cookies (sbjs_*) wait for marketing consent.
  - **Elementor:** Automatic transformation of Video and Google Maps widgets into consent cards with dynamic popup reactivation.
  - **Form Plugins (CF7, WPForms, Gravity Forms, Fluent Forms):** Anti-spam CAPTCHA challenge protection with accessible consent notices.
  - **Speed & Cache Optimizers:** Built-in delay/defer exclusions and cache flushing for WP Rocket, LiteSpeed, Autoptimize, SiteGround, Perfmatters, FlyingPress, and 6 more engines.
* **Developer Platform & Diagnostics:** Live configuration inspector, enqueued script tracker scanner, developer hooks reference, and one-click sanitized support report export.

== Installation ==

1. Upload the `tuedion-cookie` folder to the `/wp-content/plugins/` directory, or install via WordPress Plugins screen.
2. Activate the plugin through the **Plugins** screen in WordPress.
3. Access **Tuedion Cookie** in the admin sidebar to customize your banner theme, enable Google Consent Mode, or inspect active trackers.

== Frequently Asked Questions ==

= Does this plugin guarantee 100% legal compliance? =
No plugin can guarantee 100% legal compliance automatically. Tuedion Cookie provides the technical tools to implement granular consent, Google Consent Mode v2, and script blocking. Legal compliance depends on your site's specific cookies, accurate disclosures, privacy policy, and applicable laws in your jurisdiction.

= Does Tuedion Cookie slow down my website? =
The plugin adds about 35 KB to a page (gzip: 25 KB of JavaScript and 10 KB of CSS). The script is plain JavaScript without a framework and loads with "defer", so it does not stop the page from rendering.

= Which cookies does the plugin delete when a visitor withdraws consent? =
The cookies that the cookie table shows in the withdrawn category, and the cookies of a service that the visitor turns off. A cookie belongs to the category that lets its script run. The plugin deletes them for the current host name and for its parent domains.

It cannot delete every cookie:

* A browser does not let a script delete cookies with the HttpOnly attribute, or cookies of another domain, for example the cookies of youtube.com. The visitor can delete them in the browser settings.
* A cookie with an unknown purpose is not deleted. The scan shows it as unclassified. Add it to a service on the Categories screen, then the table shows it and the plugin deletes it.
* Necessary cookies stay, also when the cookie database or your settings put them in another category: login, session, shopping cart, form security, firewall, load balancer and the consent choice.

= How do I reopen cookie preferences from a link in my Privacy Policy? =
You can use the shortcode `[tuedion_cookie_policy_link]` or add the attribute `data-cc="show-preferencesModal"` to any button or link on your site.

= Does it work with Google Tag Manager? =
Yes. GTM integration is supported either by managing tags with Google Consent Mode v2 built-in checks, or by listening for the custom event `tuedion_consent_update`.

= Which consent grants which Google Consent Mode signal? =
Before consent, every signal except security_storage is denied. After consent, with the default mapping:

* ad_storage, ad_user_data, ad_personalization: the visitor accepts a Google advertising service (google-ads by default; Settings, Google Consent Mode, "Google Advertising Services"), or accepts every service of the marketing category ("Accept all" or the category switch). Consent for the Meta Pixel, or for a YouTube, Vimeo or Google Maps embed, keeps them denied.
* analytics_storage: the visitor accepts a Google analytics service (google-analytics by default; Settings, Google Consent Mode, "Google Analytics Services"), or accepts every service of the analytics category. Consent for another analytics tool, for example Hotjar, keeps it denied.
* functionality_storage, personalization_storage: the visitor accepts a service of the functionality category that is not a video or map embed, or the category has no services.
* security_storage: always granted.

Diagnostics, Google Consent Mode shows these rules with the mapping and the service list of your site.

= What happens to my data when I delete the plugin? =
By default nothing is deleted: settings, scan results and the consent log table stay in the database. The consent log can be your record of when and how visitors gave consent, so the plugin does not remove it without an explicit choice. To delete everything on uninstall, turn on "Uninstall Cleanup" (Settings, "Advanced & Data Governance") before you delete the plugin. On multisite, each site follows its own setting.

= Why does the plugin require WordPress 6.9 or later? =
To block scripts and iframes that a theme or another plugin prints directly into the page, Tuedion Cookie filters the final page HTML. Since version 1.6.0 it does this only through the template enhancement output buffer that WordPress 6.9 added to core. The plugin no longer opens an output buffer of its own. On older WordPress versions this blocking could not work, so the plugin does not start there and shows a notice to administrators instead.

== External services ==

Tuedion Cookie runs on your own WordPress server. It contacts an external service only in the cases listed under "Services this plugin connects to". With the default settings, no visitor data goes to an external service before consent. Three settings change this: the optional "YouTube Thumbnails Before Consent" (see below), and "Script Enforcement" and "Iframe / Video Blocking" when you turn them off. Without "Iframe / Video Blocking", the browser script still shows the placeholders, but an embed in the page has then already contacted its provider.

= Services this plugin connects to =

* **Open Cookie Database** (hosted on GitHub, Inc.)
  - What it is: A public, community-maintained JSON dataset of cookie names and descriptions (Apache-2.0 license), maintained by Jan Kwakman and contributors.
  - What it is used for: The plugin ships a small seed list. An administrator can download the full dataset to improve cookie classification in the cookie scanner. The file is saved to `wp-content/uploads/tuedion-cookie/`.
  - When it is used: Only when an administrator clicks "Update Cookie DB" in the cookie scanner. Nothing is downloaded automatically.
  - What data is sent: One HTTP GET request from your web server. The request contains no visitor data, no user data and no site URL (user agent: `TuedionCookie/<version>`). Like any HTTP request, it shows your server's IP address to GitHub.
  - Which version: One fixed version of the dataset (2026-12-11). The plugin checks the SHA-256 checksum of the file and refuses a file that is different. A plugin update can bring a newer version.
  - Endpoint: https://raw.githubusercontent.com/jkwakman/Open-Cookie-Database/3a5d178025e9bb1fa357a3042bf7c60a8b21f6fc/open-cookie-database.json
  - Dataset source: https://github.com/jkwakman/Open-Cookie-Database
  - GitHub Terms of Service: https://docs.github.com/en/site-policy/github-terms/github-terms-of-service
  - GitHub Privacy Statement: https://docs.github.com/en/site-policy/privacy-policies/github-general-privacy-statement

* **YouTube thumbnail images** (Google LLC; i.ytimg.com), optional
  - What it is used for: Shows the video's cover image inside the consent placeholder of a blocked YouTube embed.
  - When it is used: Only when the site owner turns on "YouTube Thumbnails Before Consent" (Settings, "Advanced & Data Governance"). It is off by default. No other embed shows a thumbnail before consent.
  - What data is sent: The visitor's browser requests the cover image (`hqdefault.jpg`) of the video from i.ytimg.com before the visitor gives consent. Google receives the visitor's IP address, browser user agent and the page address (referrer), as with any image request.
  - YouTube Terms of Service: https://www.youtube.com/t/terms
  - Google Privacy Policy: https://policies.google.com/privacy

= Cookie scanner requests =

The cookie scanner sends HTTP requests only to your own site: the home page, the posts and pages you select, robots.txt, and sitemap files on the same host. It does not follow links, sitemaps or redirects to other hosts and does not contact any external service. Only an administrator can start a scan or turn on the scheduled scan. One scheduled scan reads at most 20 pages in about 60 seconds; a scan from the Categories screen opens at most 100 pages.

A scan from the Categories screen opens the pages in a hidden frame of your browser, as a visitor who is not logged in. The third-party scripts of a page run there as on a normal visit, with the cookie consent that you gave on your own site. While the plugin status is "Draft", visitors have no consent banner, so the scripts of the page run without one. The frame is isolated: the page cannot reach the admin screen, your login cookies or the storage of your site. Scripts with type="module" and content that a page loads with AJAX from your own server do not run in this frame, so the scanner does not see what they add.

= Services this plugin recognizes and blocks =

The plugin contains a local catalogue of known third-party services: domain names, script patterns and cookie names. It uses this catalogue only to recognize these services on your site and to block them until the visitor gives consent. The plugin does not load these services, does not contact them and sends them no data. A service loads only if you added it to your site, and only after the visitor accepts the matching cookie category. The full catalogue is visible in the admin under Categories & Services.

Not blocked by default, because a map or form of the site would not work without its script: the Google Maps JavaScript API (maps.googleapis.com) and HubSpot forms (hsforms.net). To block such a script, add a service with this domain, or use the filter tuedion_cookie_script_category. A service that is not in the catalogue is blocked only when you add its domain.

Examples:

* **Intercom Messenger** (Intercom, Inc.; widget.intercom.io), category: functionality.
  - Terms of Service: https://www.intercom.com/legal/terms-and-policies
  - Privacy Policy: https://www.intercom.com/legal/privacy
* **Tawk.to Live Chat** (Tawk.to Inc.; embed.tawk.to), category: functionality.
  - Terms of Service: https://www.tawk.to/terms-of-service/
  - Privacy Policy: https://www.tawk.to/privacy-policy/
* **Crisp Live Chat** (Crisp IM SARL; client.crisp.chat), category: functionality.
  - Terms of Service: https://crisp.chat/en/terms/
  - Privacy Policy: https://crisp.chat/en/privacy/
* **Google Analytics and Google Tag Manager** (Google LLC; google-analytics.com, googletagmanager.com), category: analytics.
  - With Google Consent Mode v2 enabled, the plugin places the default consent signals ("denied") before the first script of the page, and updates them to "granted" only for the services and categories the visitor accepts. These signals are written to the page's `dataLayer`; the plugin itself sends nothing to Google.
  - Known limits: when WordPress sends a page without its output buffer (another plugin can turn it off), the default signals stay at the start of wp_head, and a Google tag that the theme prints above wp_head() runs before them. Diagnostics shows such a page. The inline Google Tag Manager container snippet is not blocked unless you turn on "Google Tag Manager Container" in the settings: the browser then loads the container from Google before consent, and its tags read the consent signals.
  - Terms of Service: https://marketingplatform.google.com/about/analytics/terms/us/
  - Privacy Policy: https://policies.google.com/privacy
* **Meta Pixel** (Meta Platforms, Inc.; connect.facebook.net), category: marketing.
  - Terms of Service: https://www.facebook.com/legal/terms
  - Privacy Policy: https://www.facebook.com/privacy/policy/
* **Microsoft Clarity** (Microsoft Corporation; clarity.ms), category: analytics.
  - Terms of Use: https://clarity.microsoft.com/terms
  - Privacy Statement: https://www.microsoft.com/en-us/privacy/privacystatement
* **Hotjar** (Hotjar Ltd, part of Contentsquare; hotjar.com), category: analytics.
  - Terms of Service: https://contentsquare.com/legal/terms-conditions/
  - Privacy Policy: https://contentsquare.com/privacy-policy/
* **YouTube** (Google LLC; youtube.com) and **Vimeo** (Vimeo.com, Inc.; vimeo.com) embedded videos. The plugin replaces the embed with a local placeholder card. The video player loads only after the visitor clicks the consent button on the card. By default the card loads no image from YouTube or Vimeo; see "YouTube thumbnail images" above for the optional YouTube cover image.
  - YouTube Terms of Service: https://www.youtube.com/t/terms
  - Google Privacy Policy: https://policies.google.com/privacy
  - Vimeo Terms of Service: https://vimeo.com/legal/
  - Vimeo Privacy Policy: https://vimeo.com/legal/privacy/policy

== Source code and build ==

The three minified production files are built from readable files that ship with the plugin:

* `assets/public/js/tuedion-cookie.bundle.min.js` and `assets/public/css/tuedion-cookie.bundle.min.css` (loaded when debug mode is off).
* `assets/public/js/consent-mode-head.min.js` (printed in the page head when Google Consent Mode is on), from `consent-scope.js` and `consent-mode-head.js`.
* Sources: `assets/vendor/cookieconsent/` and `assets/vendor/iframemanager/` hold the unmodified upstream release files of CookieConsent (https://github.com/orestbida/cookieconsent) and IframeManager (https://github.com/orestbida/iframemanager). `assets/public/js/` and `assets/public/css/tuedion-cookie.css` hold the plugin's own unminified JavaScript and CSS.
* Build tool: `scripts/build-bundle.js` (esbuild) in the public development repository https://github.com/tuedion/tuedion-cookie. To rebuild, run `npm install` and then `npm run build`.

When the "Diagnostics / Debug" option is on (Settings, "Advanced & Data Governance") or `SCRIPT_DEBUG` is true, the plugin loads the unminified files instead of the bundles.

== Screenshots ==

1. The consent banner on a site, with equal buttons to accept, to reject or to choose.
2. Cookie preferences: a switch for each category and a table of its cookies.
3. An embedded video waits behind a placeholder until the visitor allows it.
4. Dashboard: the state of the consent banner, its revision, categories and services.
5. Banner editor with a live preview for desktop, tablet and mobile.
6. Categories and services: which cookies belong to a service, and how it is blocked.
7. Optional consent log with anonymized IP addresses, filters and CSV export.
8. Diagnostics: the consent that each Google Consent Mode signal waits for.

== Changelog ==

The full list of changes of every version: https://github.com/tuedion/tuedion-cookie#readme

= 1.6.4 =
* Fix: After a withdrawal, the plugin deletes every cookie that the cookie table shows in this category. Before, cookies of your own services and cookies that only the cookie database knows stayed in the browser.
* Fix: Turning off one service deletes the cookies of this service.
* Fix: Cookies on a parent domain are deleted too, and cookies that a script writes again while the page closes.
* Fix: The table shows a cookie in the category that lets its script run. The HubSpot cookies moved from analytics to marketing.
* Fix: After an update of the cookie database, the scan knows names with a changing end, such as "_ga_ABC123".
* Fix: With "Equal Button Weight" on, the live preview shows the reject button in the color of the accept button, as on your site.
* Fix: The live preview shows the banner texts of your site, and the buttons in the rows of the selected layout.
* Fix: YouTube, Vimeo and Google Maps wait for the category that you give them. Before, only marketing opened them, and the preferences could list them twice. If one of them is not in marketing, visitors are asked for consent once again.
* Fix: "Add Tracking Service" asks for a category. Before, the necessary category was selected first. The update moves YouTube, Vimeo and Google Maps from necessary to marketing, so that they still wait for consent.
* Fix: In block themes, the placeholder of a plain iframe keeps its distance to the block above.
* The plugin has a list of known login, session, cart, security and consent cookies. It never deletes the cookies on this list.

= 1.6.3 =
* Fix: When the database refuses to create the table of the consent log, the plugin tries again every hour and shows a notice. Before, it never tried again. The update repairs affected sites.
* Fix: The activation prints no database errors. They go to the error log only.
* Fix: The scheduled scan is planned again after you deactivate and activate the plugin.
* Fix: With WP-CLI, the first "wp plugin" command after an activation works.
* Fix: The scan also works on servers without the PHP extension SimpleXML. It then reads no sitemap.

= 1.6.2 =
* Changes for the WordPress.org plugin review: input is sanitized where it is read, output is escaped where it is printed, and script elements are built with WordPress functions.
* Behavior change: The translation export writes letters such as "ş" or "é" as \u codes. The import reads old and new files.
* Behavior change: If you use the monthly scheduled scan, one scan runs about one hour after the update. After that it runs monthly again.
* Behavior change: The scanner finds the sitemaps of SEO plugins through the "Sitemap:" lines of robots.txt.
* The plugin no longer reads or changes the settings of WP Rocket.
* Fix: The links to the terms and privacy pages of the external services open the right pages.

= 1.6.1 =
* Privacy: Blocking also works when another plugin turns off the WordPress page buffer, as Elementor does. If you use Elementor, update and check your site.
* Privacy: The YouTube and Vimeo player scripts of Elementor wait for consent.
* Privacy: WooCommerce order attribution (sbjs_* cookies) waits for marketing consent. Orders without this consent have no source.
* Privacy: The script and iframe blockers read the page as the browser does and find more tags. The plugin recognizes more tracking services.
* Privacy: The Google Consent Mode defaults come before the first script of the page.
* Privacy: A cookie that the scanner does not know is listed for review, not as strictly necessary. A service without a valid category goes to Marketing.
* Security: The consent log has a limit for the whole site and a record limit, and marks records that come from another browser.
* Security: The scanner opens pages as a visitor who is not logged in and stays on your own site. "Update Cookie DB" checks the downloaded file.
* Security: Only the consent window and the placeholders of the plugin record consent. If your theme has its own accept button, set pageAcceptButtons to true with the filter tuedion_cookie_public_config.
* Security: Every change of the settings is checked and saved in one place. The translation import has limits.
* New: Settings for sites behind a proxy or CDN. Export or delete the records of one visitor. Notices when the log is nearly full.
* New: Your own service can have domains; the plugin blocks their scripts and iframes.
* New: Setting to block the Google Tag Manager container until consent (default: off).
* New: "Save Draft" on a live site asks first. Diagnostics lists tracking services in a category without consent.
* Behavior change: Tracking code that a plugin attaches to the WordPress handle "jquery" is blocked too. To exclude a script, use the filter tuedion_cookie_immune_script_handles or data-category="necessary".
* Behavior change: A script with data-category but without type="text/plain" waits for consent when the category is optional.
* Behavior change: The dataLayer event tuedion_consent_update is sent once for each consent state.
* Fix: Scripts that depend on each other start in the right order after the first consent.
* Fix: No empty space above the placeholder of a video block. Its text and buttons fit on phones.
* Fix: reCAPTCHA, Google Pay and Google sign-in are no longer blocked as "Google Maps". OpenStreetMap, Spotify, SoundCloud and YouTube playlists open after consent.
* Fix: The browser sends a log record again when the server is busy. The CSV export has no limit of 50,000 records.
* Fix: A page that does not answer no longer stops the scan. Saving works after a deletion on the same screen.

= 1.6.0 =
* Security and privacy fixes. Consent for embeds is per service. Every visitor sees the banner once again.
* Requires WordPress 6.9. CookieConsent 3.3.1 and IframeManager 1.3.0.

== Upgrade Notice ==

= 1.6.4 =
Fixes the deletion of cookies after a withdrawal. Check the cookie table: the HubSpot cookies moved to marketing; known session, cart, form security and firewall cookies are necessary. If YouTube, Vimeo or Google Maps is not in your marketing category, visitors are asked for consent once again.

= 1.6.3 =
Fixes the activation when the database refuses to create the table of the consent log. If you use consent logging, open the Consent Logs screen once after the update and check that there is no error notice.

= 1.6.2 =
Changes for the WordPress.org plugin review. If you use the monthly scheduled scan, one scan runs about one hour after the update.

= 1.6.1 =
Privacy and security fixes. Important for sites with Elementor: scripts and embeds now wait for consent there too. Check your site after the update. Tracking code attached to "jquery" and WooCommerce order attribution now wait for consent.

= 1.6.0 =
Security and privacy fixes; every visitor sees the consent banner once again. Requires WordPress 6.9. Updates CookieConsent to 3.3.1 and IframeManager to 1.3.0. Cookie DB downloads go to uploads/tuedion-cookie/. Developers: old PHP class and method names work with a deprecation notice until 2.0.0.

== Copyright & Credits ==

This plugin incorporates and bundles open-source software under separate copyright and license conditions:

* CookieConsent (vanilla-cookieconsent) v3.3.1
  * Author: Orest Bida
  * Source: https://github.com/orestbida/cookieconsent
  * License: MIT License (https://opensource.org/license/mit)
  * Copyright (c) 2020-2025 Orest Bida
  * Bundled files: assets/vendor/cookieconsent/3.3.1/

* IframeManager v1.3.0
  * Author: Orest Bida
  * Source: https://github.com/orestbida/iframemanager
  * License: MIT License (https://opensource.org/license/mit)
  * Copyright (c) 2021-2023 Orest Bida
  * Bundled files: assets/vendor/iframemanager/1.3.0/

* Open Cookie Database
  * Author: Jan Kwakman and contributors
  * Source: https://github.com/jkwakman/Open-Cookie-Database
  * License: Apache License 2.0 (https://www.apache.org/licenses/LICENSE-2.0)
  * Bundled files: data/cookies/open-cookie-database.json, data/cookies/metadata.json

