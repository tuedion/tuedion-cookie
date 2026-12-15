=== Tuedion Cookie ===
Contributors: odinmarkov
Donate link: https://tuedion.com
Tags: cookie, consent, gdpr, privacy, cookieconsent
Requires at least: 6.9
Tested up to: 7.2
Requires PHP: 8.2
Stable tag: 1.6.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Fast, local-first cookie consent with Google Consent Mode v2, script & iframe blocking, WCAG accessible UI, and live preview.

== Description ==

Tuedion Cookie gives site owners and enterprise administrators complete control over visitor consent management on WordPress. Built on top of Orest Bida's lightweight and high-performance vanilla-cookieconsent (v3.3.1) and IframeManager (v1.3.0) libraries, it empowers sites to manage cookies, scripts, iframes, and privacy compliance without heavy dependencies, bloated cloud scripts, or third-party subscription lock-in.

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
  - What data is sent: The visitor's browser requests the image `https://i.ytimg.com/vi/<video id>/hqdefault.jpg` before the visitor gives consent. Google receives the visitor's IP address, browser user agent and the page address (referrer), as with any image request.
  - YouTube Terms of Service: https://www.youtube.com/t/terms
  - Google Privacy Policy: https://policies.google.com/privacy

= Cookie scanner requests =

The cookie scanner sends HTTP requests only to your own site: the home page, the posts and pages you select, and sitemap files on the same host. It does not follow links, sitemaps or redirects to other hosts and does not contact any external service. Only an administrator can start a scan or turn on the scheduled scan. One scheduled scan reads at most 20 pages in about 60 seconds; a scan from the Categories screen opens at most 100 pages.

A scan from the Categories screen opens the pages in a hidden frame of your browser, as a visitor who is not logged in. The third-party scripts of a page run there as on a normal visit, with the cookie consent that you gave on your own site. While the plugin status is "Draft", visitors have no consent banner, so the scripts of the page run without one. The frame is isolated: the page cannot reach the admin screen, your login cookies or the storage of your site. Scripts with type="module" and content that a page loads with AJAX from your own server do not run in this frame, so the scanner does not see what they add.

= Services this plugin recognizes and blocks =

The plugin contains a local catalogue of known third-party services: domain names, script patterns and cookie names. It uses this catalogue only to recognize these services on your site and to block them until the visitor gives consent. The plugin does not load these services, does not contact them and sends them no data. A service loads only if you added it to your site, and only after the visitor accepts the matching cookie category. The full catalogue is visible in the admin under Categories & Services.

Not blocked by default, because a map or form of the site would not work without its script: the Google Maps JavaScript API (maps.googleapis.com) and HubSpot forms (hsforms.net). To block such a script, add a service with this domain, or use the filter tuedion_cookie_script_category. A service that is not in the catalogue is blocked only when you add its domain.

Examples:

* **Intercom Messenger** (Intercom, Inc.; widget.intercom.io), category: functionality.
  - Terms of Service: https://www.intercom.com/legal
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
  - Privacy Statement: https://privacy.microsoft.com/privacystatement
* **Hotjar** (Hotjar Ltd, part of Contentsquare; hotjar.com), category: analytics.
  - Terms of Service: https://www.hotjar.com/legal/policies/terms-of-service/
  - Privacy Policy: https://www.hotjar.com/legal/policies/privacy/
* **YouTube** (Google LLC; youtube.com) and **Vimeo** (Vimeo.com, Inc.; vimeo.com) embedded videos. The plugin replaces the embed with a local placeholder card. The video player loads only after the visitor clicks the consent button on the card. By default the card loads no image from YouTube or Vimeo; see "YouTube thumbnail images" above for the optional YouTube cover image.
  - YouTube Terms of Service: https://www.youtube.com/t/terms
  - Google Privacy Policy: https://policies.google.com/privacy
  - Vimeo Terms of Service: https://vimeo.com/terms
  - Vimeo Privacy Policy: https://vimeo.com/legal/privacy/policy

== Source code and build ==

The two minified production files are built from readable files that ship with the plugin:

* `assets/public/js/tuedion-cookie.bundle.min.js` and `assets/public/css/tuedion-cookie.bundle.min.css` (loaded when debug mode is off).
* Sources: `assets/vendor/cookieconsent/` and `assets/vendor/iframemanager/` hold the unmodified upstream release files of CookieConsent (https://github.com/orestbida/cookieconsent) and IframeManager (https://github.com/orestbida/iframemanager). `assets/public/js/` and `assets/public/css/tuedion-cookie.css` hold the plugin's own unminified JavaScript and CSS.
* Build tool: `scripts/build-bundle.js` (esbuild) in the public development repository https://github.com/tuedion/tuedion-cookie. To rebuild, run `npm install` and then `npm run build`.

When the "Diagnostics / Debug" option is on (Settings, "Advanced & Data Governance") or `SCRIPT_DEBUG` is true, the plugin loads the unminified files instead of the bundles.

== Screenshots ==

1. **Dashboard & Quick Status:** Overview of consent settings, revision status, and quick links.
2. **Experience & Live Preview:** Real-time split-screen customization with desktop, tablet, and mobile viewports.
3. **Categories & Services Catalogue:** Granular category definitions, auto-cleared cookie patterns, and ecosystem adapter statuses.
4. **Consent Audit Logs:** Searchable audit trail with masked IPs, policy revision filters, and CSV export.
5. **Diagnostics & Developer Hub:** Runtime configuration inspector, script tracker inventory, and cache hints.

== Changelog ==

= 1.6.1 =
* Security: The consent log has a limit for the whole site (600 requests per minute) and a record limit (1,000,000), in addition to the limit per visitor. At the record limit the log stops and the Consent Logs screen shows a warning; it does not delete records. Filters: tuedion_cookie_log_site_limit, tuedion_cookie_log_max_rows.
* Security: The log marks records that do not come from the same browser as the first record of the consent ID. The server signs the consent ID once and the browser keeps this receipt in the consent cookie. The new column "Same Browser" is on the Consent Logs screen and in the CSV export.
* New: Settings for sites behind a proxy or CDN: select the header with the visitor IP address and enter the addresses of the proxies. The default is off. The header is used only for requests from these addresses. Filter: tuedion_cookie_trusted_proxies. Keep it off when the web server already corrects the visitor address (Apache mod_remoteip, nginx real_ip).
* New: "Records of One Visitor" on the Consent Logs screen exports or deletes the records of one consent ID. When logging is on, the [tuedion_cookie_declaration] shortcode shows visitors their own consent ID.
* Fix: The request limit of the log counts in fixed windows of one minute. Before this version, constant traffic from one address could keep the limit closed for longer than a minute.
* Fix: Scripts that depend on each other now start in the right order on the page where the visitor gives the first consent.
* Fix: Setup wizard: the Enter key opens the next step. Before this version it asked to reset the categories.
* Fix: After a withdrawal, the page reload waits up to one second for the log record. Before this version the reload after 0.2 seconds could cancel it.
* Fix: The CSV export reads the log in batches and has no limit of 50,000 records.
* Fix: When the server cannot take a log record, the browser sends it again later, up to five times. An unlock of single embeds is no longer recorded as "Accept all".
* New: The WordPress dashboard shows a notice when the consent log is nearly full, full, or at its request limit. A site that already has more records than the limit gets a higher limit and keeps logging.
* New: Diagnostics warns when the site is behind a proxy and the consent log sees only the address of the proxy.
* Fix: After an update, the log table changes only in a scheduled task, an admin screen or WP-CLI, and only once at a time. A visitor no longer waits for it, and the log keeps its records during the change.
* Security: The cookie scanner opens pages as a visitor who is not logged in. Scanned pages now run separately from the admin screen.
* Security: Scanner requests from the server stay on your own site also after a redirect, and have time and page limits.
* Security: "Update Cookie DB" downloads one fixed version of the Open Cookie Database and checks its SHA-256 checksum. The file is replaced in one step, so a broken download cannot damage it.
* Fix: A page that does not answer no longer stops the whole scan. The scanner skips it and shows the number of skipped pages.
* Fix: A scan error shows a general message. The details go to the debug log.
* Fix: The link in the scheduled scan e-mail opens the Categories & Services screen. Before this version it led to a page that does not exist.
* Security: Only the consent window and the placeholder buttons that the plugin builds record consent. Other buttons in the page with data-cc="accept-all", data-cc="accept-custom" or data-tdcc-unlock-category now open the preferences window. If your theme has its own accept button, set pageAcceptButtons to true with the filter tuedion_cookie_public_config.
* Privacy: Full-page blocking now also works when another plugin turns off the WordPress page buffer. Elementor does this on sites with WordPress 6.9 or later. On such a site, earlier versions did not block scripts and iframes that a theme or plugin prints directly into the page. If you use Elementor, update and check your site.
* Privacy: Elementor: the YouTube and Vimeo player scripts wait for consent. This covers the Video widget, background videos and the lightbox. A YouTube widget without a cover image shows the consent placeholder at once.
* Privacy: WooCommerce: the order attribution scripts and their cookies (sbjs_*) wait for marketing consent. An order from a visitor without this consent has no source in the order details. To change the category, add the service "WooCommerce Order Attribution" in Categories & Services.
* Privacy: The script blocker and the iframe blocker read the page with the WordPress HTML API, as the browser does. They find tags without quotes, in upper case, and with unusual attributes, and no longer change code or text that only looks like a tag.
* Behavior change: The script blocker no longer skips a tracking script because its tag contains "jquery", "cookieconsent" or "data-rocketignore". Tracking code that a plugin attaches to the WordPress handle "jquery" is blocked too. To exclude a script, use the filter tuedion_cookie_immune_script_handles or data-category="necessary".
* Behavior change: An iframe no longer skips the blocker because of the attribute data-service, the class tdcc-managed, or an element with the class "cll" around it.
* Privacy: Google Maps placeholders accept only the country domains that Google publishes. Filter: tuedion_cookie_google_maps_domains.
* Privacy: A video placeholder keeps only known YouTube and Vimeo player parameters. Others, for example the share ID "si", are removed.
* Privacy: The cookie table lists the cookies of the placeholders: im_youtube, im_vimeo and im_google-maps. Such a cookie alone no longer opens an embed.
* Privacy: The description of "Iframe / Video Blocking" now says what happens when it is off: the browser script still shows the placeholders, but an embed in the page contacts its provider before consent. The cookie table lists the cookies of the placeholders in both cases.
* Fix: A playing video no longer loads twice or stops when another embed is added to the page. Private Vimeo videos that a script adds keep their access parameter.
* Privacy: The plugin recognizes more tracking scripts: AdSense, Google Ads conversion, Google Publisher Tag, HubSpot, Tawk.to, self-hosted Matomo, and the inline code of LinkedIn, Microsoft Ads, X, Yandex Metrica, Criteo, Crisp and Intercom.
* Fix: Google services other than Maps are no longer blocked as "Google Maps": reCAPTCHA, Google Pay, Google sign-in, Programmable Search and Translate.
* New: A service that you add yourself can have domains. The plugin then blocks the scripts and iframes from these domains. The service list shows what is blocked.
* Fix: The placeholders of OpenStreetMap, Spotify and SoundCloud open after consent. YouTube playlists, live streams and clips, Vimeo showcases and events, and maps.google.com addresses without a path work too. A youtube-nocookie.com video stays on that domain.
* Behavior change: A script with data-category but without type="text/plain" now waits for consent when the category exists on your site and is optional.
* Developers: Recipes from Custom_Recipe_Manager::register_recipe() and the filter tuedion_cookie_recipes now take effect, also for iframes. The filters tuedion_cookie_iframe_category and tuedion_cookie_cache_exclusions had no effect and are removed from the documentation.
* Fix: Script_Enforcer::wrap_inline_script() also handles "</SCRIPT>" and "<script" in the code.
* Security: Every change of the settings is checked and saved in one place. Two changes at the same time no longer overwrite each other, and settings that are not valid are not saved.
* Privacy: A service whose category does not exist goes to Marketing, or to another optional category. Before this version it could go to "Strictly Necessary", which needs no consent.
* Privacy: An unknown cookie from the scanner is listed for review. Visitors see it in the cookie table after you have added it to a service. Before this version the table showed it as strictly necessary.
* New: "Save Draft" on a live site asks first, because visitors then see no banner and nothing is blocked. The Enter key no longer saves a live site as draft.
* New: Diagnostics lists tracking services that are in a category without consent.
* Fix: After you delete a category or service, the next form on the same screen is saved correctly.
* Fix: An entry that you remove from the Google service lists, the scan targets or the languages no longer comes back from the defaults.
* Fix: A service in your own category, for example "performance" or "ads", stays in this category.
* Security: The translation import has limits: 1 MB, 50 languages and 50 sections per language. Entries with an invalid language code or value are skipped.
* Security: The Categories & Services screen shows stored scan lines as plain text.
* Fix: On a multisite network, a new site gets the plugin data only when the plugin is active for the whole network.
* Removed: The export addresses inside the admin screens, which did not give a correct file. The export buttons work as before.
* Privacy: Deactivating the plugin deletes log records that are past their retention time. The uninstall setting now says that the log table stays when the cleanup option is off.
* Privacy: The Google Consent Mode default signals ("denied") now come before the first script of the page. Before this version, a Google tag that the theme printed above wp_head() could run before them. Pages that WordPress sends without its output buffer are not covered; Diagnostics then shows a warning.
* New: Setting "Google Tag Manager Container": block the inline Google Tag Manager snippet until the visitor gives consent. The default is off, as before: the container loads and its tags read the consent signals.
* New: The settings and Diagnostics warn when an ad, analytics or personalization signal is mapped to the "necessary" category, because it is then granted before consent.
* Behavior change: The dataLayer event tuedion_consent_update is sent once for each consent state. Before this version a returning visitor could cause three events on one page view. Its source_event for a returning visitor is "early_head_restore".

= 1.6.0 =
* Privacy fix: The "Accept Cookies & Watch" and "Always allow" buttons on a video or map placeholder now accept only that service, for example YouTube. Before this version such a click could accept the whole marketing category: other marketing services such as the Facebook Pixel loaded, and the Google Consent Mode signals ad_storage, ad_user_data and ad_personalization became granted. Embeds now load per accepted service, and the Google Consent Mode signals come from the accepted services: ad_storage, ad_user_data and ad_personalization are granted only when the visitor accepts a Google advertising service (google-ads by default) or every service of the marketing category. Consent for the Meta Pixel alone keeps them denied. In the same way, analytics_storage is granted only when the visitor accepts a Google analytics service (google-analytics by default) or every service of the analytics category. Consent for Hotjar alone keeps it denied. The update raises the consent revision by one, so every visitor sees the consent banner once again.
* Behavior change: A blocked script that names a category but no service (data-category without data-service) now runs only when the visitor accepts every service of that category, for example with "Accept all". A category that holds only video and map embeds counts as accepted for such scripts only when every category is accepted. Before this version the script ran as soon as one service of its category was accepted. To tie a script to one service, add data-service, or pass the service to Script_Enforcer::script_tag() or wrap_inline_script().
* Security fix: Video and map placeholders now take only plain text as title, a valid YouTube or Vimeo video ID or a Google Maps URL on google.com or a Google country domain, and no data-iframe-* attributes. A thumbnail loads only from i.ytimg.com and only when video thumbnails are on. Before this version, post content from a user without the unfiltered_html capability could run scripts through such a placeholder. The new file assets/public/js/placeholder-guard.js (handle tuedion-cookie-placeholder-guard) checks every placeholder before IframeManager runs.
* Privacy fix: The iframe blocker reads iframe attributes with the WordPress HTML API. Before this version, text in another attribute, for example a video title in an oEmbed iframe, could let the iframe load before consent.
* Behavior change: A script of a catalogue service that is not set up in Categories & Services no longer gets a data-service attribute. It is blocked at category level and runs only when the visitor accepts the whole category, and the preferences window shows no separate switch for it. Before this version such a switch could grant the Google Consent Mode signals of the whole category. Add the service in Categories & Services to give visitors a separate switch.
* Privacy fix: A Google tag with a Google Ads or Floodlight ID (AW-, DC-), for example gtag/js?id=AW-... or gtag('config', 'AW-...'), now counts as Google Ads (marketing), not as Google Analytics. A gtag block that configures both an Analytics and an Ads ID needs consent for Google Ads; put the two IDs in separate blocks to keep Analytics apart.
* Privacy: Video placeholders no longer load thumbnails from third parties by default. Before this version every YouTube placeholder loaded its cover from i3.ytimg.com and every Vimeo placeholder from vumbnail.com before consent, so visitor IP addresses reached Google and the vumbnail.com operator. A new setting, "YouTube Thumbnails Before Consent" (off by default), shows the YouTube cover from i.ytimg.com. Vimeo thumbnails are removed.
* WP Rocket: The plugin no longer writes its exclusion list into WP Rocket's saved settings (wp_rocket_settings). The rocket_delay_js_exclusions and rocket_exclude_js filters keep the plugin files out of delay and minification. A one-time upgrade step removes the 22 entries that earlier versions added; entries you added yourself stay. Earlier versions also removed matching entries from WP Rocket's "Excluded JavaScript Files" for defer; the upgrade cannot restore those, so check that list if you had added one of the plugin's own file names to it.
* Libraries: Updated CookieConsent from 3.1.0 to 3.3.1 and IframeManager from 1.2.5 to 1.3.0. The plugin always runs CookieConsent in opt-in mode, so the opt-out change in CookieConsent 3.2.1 does not apply.
* Fix: IframeManager 1.3 ignores a second run() call. The plugin now calls reset() before it runs IframeManager again for iframes added after page load (popups, AJAX content), so those iframes still get a consent placeholder.
* Compatibility: Tested up to WordPress 7.2.
* Admin: The About, Dashboard, Diagnostics and Wizard screens and the system report read the bundled library versions from one constant. The About screen now lists IframeManager.
* Licensing: The third-party notices file is now THIRD-PARTY-NOTICES.txt (Plugin Check accepts no other markdown file in the plugin root). It now covers IframeManager, and its LICENSE file ships with the plugin.
* Fix: The "theme switched" entry of the site change watcher recorded the previous theme name, because after_switch_theme passes the old theme. It now records the new theme.
* Compatibility: The consent log CSV export passes the CSV escape character explicitly, as PHP 8.4 requires. The file now follows RFC 4180: a backslash in a value is an ordinary character.
* Standards: The PHP code passes the full WordPress Coding Standards 3.4 ruleset (layout, naming, documentation, security, database, escaping, i18n and WordPress API rules) and PHPCompatibilityWP for PHP 8.2 and later. The plugin's own JavaScript and CSS pass @wordpress/eslint-plugin and @wordpress/stylelint-config. Unused hook arguments were removed, and every remaining phpcs:ignore, eslint-disable and stylelint-disable states its reason.
* Uninstall: "Delete all data on uninstall" now also removes the scanner options (scan history, manual overrides, unknown resources, change detection, known cookies), the activation redirect transient and both scheduled events. On multisite each site follows its own setting; before, the main site setting decided for every site.
* Multisite: Network activation, deactivation and uninstall now reach every site (the site list was limited to 100) and switch back to the original site after each one.
* Developers: The library script and style handles are renamed with the plugin prefix: cookieconsent-vendor is now tuedion-cookie-cookieconsent, iframemanager-vendor is now tuedion-cookie-iframemanager. In the default bundle mode they are empty aliases of the bundle; code that lists the old names as a dependency must use the new names.
* Developers: PHP classes follow the WordPress naming style: Iframe_Enforcer in includes/Consent/class-iframe-enforcer.php, and so on. Namespaces do not change. The old names Tuedion\CookieConsent\Consent\IframeEnforcer, Tuedion\CookieConsent\Consent\ScriptEnforcer and Tuedion\CookieConsent\Integrations\CustomRecipeManager still work through class_alias() with a deprecation notice. They will be removed in 2.0.0.
* Developers: PHP method names follow the WordPress naming style. The public helpers Script_Enforcer::scriptTag(), Script_Enforcer::wrapInlineScript() and Custom_Recipe_Manager::registerRecipe() are now script_tag(), wrap_inline_script() and register_recipe(). The old method names still work with a deprecation notice until 2.0.0.
* Google Consent Mode: New settings "Google Advertising Services" and "Google Analytics Services" (Settings, Google Consent Mode). They list the service IDs whose consent grants the three ad signals (default: google-ads) and analytics_storage (default: google-analytics). Diagnostics, Google Consent Mode now shows for each signal which consent grants it.
* Developers: The new file assets/public/js/consent-scope.js (handle tuedion-cookie-consent-scope) holds the consent rules for the bootstrap and Google Consent Mode. New helpers: window.TuedionCookie.isServiceAccepted(service, category) and window.TuedionCookie.isCategoryAllowed(category). The tuedion_consent_update dataLayer event now lists in tuedion_accepted_categories only the categories that the visitor accepted as a whole (the same rule as for scripts without data-service), and adds tuedion_accepted_services with the choice per service. New filters: tuedion_cookie_gcm_ad_services and tuedion_cookie_gcm_analytics_services.
* Developers: The filter tuedion_cookie_immune_script_handles, documented in the README, now takes effect. Before this version the plugin did not apply it. Each item passes through sanitize_key(), so use lowercase handles. A result that is not an array falls back to the built-in list, and the built-in handles always stay immune.
* Fix: Settings > Translations > "Reset to defaults" stopped with a fatal error (a class import was missing). It now removes the custom translations as intended.
* Fix: Diagnostics > Google Consent Mode showed "marketing" for every signal. It now shows the active mapping.
* Fix: The cookie scanner on the Categories screen now uses the scan targets saved in Settings. Before this version it always used the home page, pages and posts.
* Fix: The hidden Setup Wizard screen now has a browser tab title and no longer writes a strip_tags() deprecation notice to the debug log.
* Fix: The daily consent log cleanup is hooked through a callback that returns nothing, as WordPress actions expect.
* Fix: A newly added service row on the Categories screen now shows its short green highlight. Browsers ignored the animation, because its keyframes used !important.
* Fix: The message after adding or removing a service on the Categories screen showed HTML entities, for example &quot; around the service name. The AJAX messages are now plain text, and the screen escapes them once.
* Fix: The delete link of a service row added without a page reload had &amp; in its address, so when opened in a new tab it did not delete the service. The server now sends a plain URL, and the screen escapes it once.
* Fix: The "Last scan" line on the Categories screen always showed "1 second ago". The time since the scan is now computed each time the screen loads.
* Fix: TuedionCookie.unlockCategory() and unlock buttons without a service replaced the accepted categories of the visitor with the one category, so earlier choices were lost. The other choices now stay. A category with services is accepted with all its services. For a category without services, the preferences window opens when another category has a partial service choice.
* Fix: Two service changes on the Categories screen at the same time (add, remove, synchronize detected services) could remove each other's change. Each request now takes a short lock and reads the settings again. When the lock stays busy for 5 seconds, the screen asks to reload the page.
* Fix: The full-page script blocker no longer runs one regular expression over the whole page. A very large inline script could stop it and send an empty page. The iframe blocker keeps the page as it is when its regular expression fails.
* Fix: The draft banner is shown only to administrators. The tuedion_cookie_preview query parameter no longer opens it for other visitors.
* Fix: The consent entry in the admin bar escapes its title and shows the consent ID only when it is a UUID.
* Fix: The "Update Cookie DB" download reads at most 5 MB.
* Fix: The consent log rate limit now stops at 20 log requests (30 nonce requests) per minute. Before this version it allowed one more.
* Google Consent Mode: An expired consent record in localStorage no longer restores the signals early. When CookieConsent does not accept the stored record, the signals go back to denied.
* Wording: The suggested privacy policy text calls the consent log record pseudonymized, not anonymized, lists what the record holds, and uses the cookie name and lifetime from the settings. The readme now describes when the Google Consent Mode defaults come too late (a Google tag before wp_head, an inline Google Tag Manager snippet).
* Wording: The readme and admin screens no longer state compliance as a fact ("WCAG 2.2 AA compliant", "GDPR/ePrivacy ready"). They describe the tools and the criteria they are built to.
* Requirement: WordPress 6.9 or later is now required. Full-page script and iframe blocking uses the core template enhancement output buffer (wp_template_enhancement_output_buffer). The plugin no longer opens a page-wide output buffer with ob_start().
* Storage: The "Update Cookie DB" download is saved to wp-content/uploads/tuedion-cookie/ instead of the plugin folder, with index.php and .htaccess guards. The bundled seed file stays read-only and is used as the fallback.
* Fix: The cookie database is read with wp_json_file_decode(), so it no longer depends on WP_Filesystem credentials on the front end.
* Privacy: The cookie database download no longer sends the site URL in its user agent.
* Security: Client scanner payloads are sanitized before storage: discovered_urls with esc_url_raw() and an http/https check, settings with a typed key and value check (Cookie_Scanner and Scan_Model::from_array()).
* Security: Scanner page requests use wp_safe_remote_get(). The sitemap reader follows child sitemaps only on the site's own host.
* Fix: Scan run IDs are generated in lowercase and checked against a fixed pattern when loaded.
* Deprecation: Removed the deprecated libxml_disable_entity_loader() calls. Sitemap parsing keeps LIBXML_NONET.
* Deprecation: Made the nullable parameter of Unknown_Resource_Detector::get_all() explicit (implicit nullable types are deprecated in PHP 8.4).
* Standards: Google Consent Mode v2 defaults and Profiler telemetry are printed with wp_print_inline_script_tag().
* Uninstall: Removes the uploads/tuedion-cookie folder of every site on multisite when "clean on uninstall" is enabled.
* Build: Added scripts/build-bundle.js (esbuild) to rebuild the minified bundles from the shipped sources. Library files now enter the bundle byte for byte. This restores 9 CookieConsent and IframeManager CSS selectors that the previous minifier had changed (for example "#cc-main :after" had become "#cc-main:after").
* Documentation: Rewrote the "External services" section: services the plugin connects to, cookie scanner requests, and services it only recognizes and blocks, with corrected terms and privacy links.

= 1.5.1 =
* Fix: Resolved layout collapse on Google Maps and standalone iframes by restoring normal relative flow positioning on div[data-service].tdcc-managed outside Elementor video wrappers.
* Fix: Fixed iframe unlock cycle where dynamically created consented iframes were intercepted and converted back into placeholder DIVs by the prototype interceptor and MutationObserver.
* Fix: Updated syncIframes to properly support granular service acceptance (google-maps, youtube, vimeo) without rejecting unconsented services globally.
* Enhancement: Expanded Google Maps embed detection across all international domains (google.com/maps, maps.google.*, google.[cTLD]/maps).
* Cache Flush: Bumped plugin and asset version to 1.5.1 to force immediate cache renewal across browsers, CDNs, and WordPress cache plugins.

= 1.5.0 =
* Performance: Consolidated public frontend into unified, minified JS and CSS bundles (tuedion-cookie.bundle.min.js & .bundle.min.css), eliminating 1.6s+ PageSpeed render-blocking network waterfall.
* WordPress 7.1 Architecture: Implemented native dependency-aware script loading strategy (strategy => 'defer') with full backward and forward compatibility (WordPress 6.3 - 7.1+).
* Cache Compatibility: Refined speed optimizer integration across WP Rocket, LiteSpeed Cache, Perfmatters, and FlyingPress—preserving delay-until-interaction immunity while permitting non-blocking browser defer.
* Google Consent Mode v2: Introduced Zero-Latency Early Hydration in wp_head priority 0, restoring returning visitor consent immediately for Google Tag Manager and GA4 without external JS dependencies.
* WordPress Dev Tooling: Added official @wordpress/scripts toolchain with package.json (npm run build, lint, format) and standalone dual-runtime (Node.js & PHP CLI) production bundlers.

= 1.4.2 =
* Feature: Introduced Smart Scan with automated XML sitemap discovery and dynamic navigation link crawling.
* Feature: Added Full Website Scan mode with real-time multi-phase progress tracking.
* Performance: Optimized database queries when auditing large catalogs of posts and custom post types.
* Enhancement: Improved cookie expiration (duration) accuracy in public declaration tables across all languages.
* Security: Hardened internal crawler network requests and admin scan endpoints.
* Compatibility: Fully verified and updated for WordPress 6.x and VIP coding standards.

= 1.4.1 =
* Privacy: Ensured WordPress authentication and administrator UI cookies (wordpress_logged_in_*, wp-settings-*) are excluded from public visitor cookie tables.
* Feature: Added dynamic Custom Post Type (CPT) and Page scan scope selector with chips and multi-step progress bar.
* Feature: Added configurable scan scope for WP-Cron background crawler.
* Performance: Updated runtime configuration cache for instant asset synchronization.

= 1.4.0 =
* Feature: Scanner v2 Architecture decoupling Cookie Database, Service Registry (40+ global services), and Multi-Factor Confidence Scoring (Confirmed, Very Likely, Probable, Possible, Weak).
* Feature: Integrated offline Open Cookie Database with exact and wildcard matching, with fail-safe manual admin-triggered remote updater.
* Feature: Expanded client-side scanner to safely audit HTML5 localStorage and sessionStorage key names.
* UI: Added confidence badges, evidence breakdown trails, Open Cookie Database statistics, and verified cookie markers.
* Cache Busting: Incremented runtime transient cache keys to v140.

= 1.3.3 =
* Security: Hardened Cookie Scanner to extract non-sensitive cookie names only and isolate WordPress session/auth cookies.
* Security: Enforced strict origin verification on postMessage events and audit frame listeners.
* Security: Added comprehensive AJAX payload sanitization, HTTP POST validation, and payload size bounds.
* Standards: Migrated inline scripts and styles to modular assets via WordPress Enqueue API and replaced JS redirects with wp_safe_redirect().
* Hardening: Strengthened ScriptEnforcer attribute whitelist and RecipeRegistry domain matching against query string spoofing.
* Compliance: Documented local offline detection signatures and Open Cookie Database endpoint in readme.

= 1.3.2 =
* Bug Fixed.


= 1.3.1 =
* Scheduled Automated Scanner: Integrated continuous background site crawl with daily/weekly/monthly frequency via WP-Cron.
* Drift Detection & Email Alerts: Instant notification dispatched to security/admin contact upon discovering new unclassified cookies.
* Admin Quick Navigation: Added anchor jump menu on Settings page for instant access to Scheduled Scanner and compliance tools.
* Category Console Integration: Added Automated Scan status badge and configuration shortcut directly inside Categories & Services tracker hero.
* Auth Cookie Visibility Fix: Prevented WordPress login session cookies (wordpress_logged_in_*) from showing in public declaration table on cached pages for guest visitors.
* Cache Busting: Incremented runtime transient cache key to v131 for immediate opcache, object cache, and transient invalidation.

= 1.3.0 =
* Cookie Lifespan Disclosure: Added a cookie expiration (duration) column to CookieTableBuilder in all 9 supported languages (storage period information, see GDPR Art. 13 and EDPB guidance).
* Iframemanager 9-Language Dictionary: Expanded embed blocking notice and action buttons to tr, en, de, fr, es, it, nl, ar, ru.
* Live Declaration Shortcodes: Added [tuedion_cookie_declaration] and [tuedion_cookie_table] for automated compliance policy pages.
* Scheduled WP-Cron Cookie Scanner: Continuous automated background site crawl with instant email alerts when newly installed unclassified cookies are discovered.
* Global Output Buffer Inline Script Blocker: Intercepts and pauses hardcoded inline script tags in themes and headers prior to consent.
* Gettext i18n & Turkish Translation: Generated comprehensive 560+ string translation template tuedion-cookie.pot and Turkish tuedion-cookie-tr_TR.po.
* Fixed postMessage DOMException loop on unconsented embed frames. Added Window.prototype.postMessage shield.
* Resilient extraction of video URL from Elementor settings and iframe data attributes.
* Reordered stylesheet enqueues so public CSS cleanly overrides iframemanager defaults.
* Removed data-widget on video placeholders to preserve responsive aspect-ratio padding.

= 1.2.9 =
* Fixed IframeManager placeholder layout inside Elementor responsive wrappers by positioning the card absolutely and suppressing conflicting :before padding.
* Added prominent consent notice ("Bu videoyu izlemek için lütfen çerezleri kabul edin...") with modern primary and secondary action buttons matching Orest Bida demo.
* Added native data-thumbnail and data-title attributes to IframeEnforcer DIV output to display the YouTube cover preview immediately.
* Added single-video load button synchronization with CookieConsent service acceptance.

= 1.2.8 =
* Re-architected IframeEnforcer with Orest Bida Iframemanager DIV structure, so embeds stay blocked until consent.
* Added native support for WP Rocket lazyload attributes (data-lazy-src) and automatic rocket_lazyload_iframe exclusion.
* Implemented client-side HTMLIFrameElement prototype interception to prevent dynamic unconsented YouTube embeds.
* Added instant DOM scanner for static page-cached HTML and early MutationObserver for Elementor widgets.
* Fixed Elementor overlay click listener to prevent hijacking non-video page clicks and lightbox elements.
* Added full multilingual support and instant consent synchronization between CookieConsent and Iframemanager.

= 1.2.4 =
* Fix: Prevent Configured Categories from becoming empty during edge-case installations via robust self-heal mechanism.
* Fix: Prevent JSON translation export from opening as a page in browser by forcing octet-stream headers.
* Fix: CookieConsent library auto-detect language configuration now defaults to "document" instead of "browser" to accurately respect the WordPress site language.
* Tweak: Removed redundant translation fields for Privacy Policy and Terms titles from Settings; they now fully synchronize with the JSON translation dictionary.
* Minor code refinements in Admin pages and Repositories.

= 1.2.3 =
* Implemented reactive, asynchronous service catalogue: 1-click preset addition and deletion without full page reloads.
* Added real-time DOM synchronization across Detected Services and Supported Presets catalogue panes.
* Added non-intrusive floating Toast notifications for admin actions with auto-dismissal.
* Added catalogue active tab session persistence across navigation.
* Added asynchronous batch sync for discovered tracking services.
* Bumped runtime compilation cache version to v123.

= 1.2.2 =
* Added custom title/label management for Privacy Policy and Terms & Conditions across global defaults and per-language overrides.
* Dynamically connected localized legal titles to CookieConsent banner and modal footers.
* Fixed translation JSON export: eliminated raw page rendering by enforcing output buffer cleanup, binary download headers, and HTML5 download attribute.
* Fixed CSV and diagnostics JSON export handlers to support direct one-click browser download.
* Bumped runtime compilation cache version to v122.

= 1.2.1 =
* Fixed FormsAdapter fatal TypeError on WPForms and Fluent Forms by converting filters to type-safe action hooks.
* Fixed Contact Form 7 captcha consent notice placement before form submit button.
* Fixed Elementor iframe blocking during editor and preview modes, preserving builder usability.
* Fixed iframe enforcement to strictly respect both category and granular service acceptance.
* Fixed iframe re-blocking and reset on consent revocation.
* Fixed Google Consent Mode v2 cache safety: non-essential default signals are denied in HTML and restored early via client-side cookie validation with revision checks.
* Fixed script enforcer module preservation (type="module") and added immune handles for WooCommerce core scripts.
* Fixed RecipeRegistry to respect user-customized category assignments.
* Fixed consent logging rate limiting, UUID validation, allowlist category filtering, and 403 expired nonce auto-refresh retry.
* Fixed translation keys sanitization in TranslationManager to preserve camelCase for CookieConsent v3.
* Fixed CSV formula injection vulnerability and added dedicated admin-post export handlers for audit logs, translations, and diagnostics.
* Fixed Compiler transient caching to be locale-dependent and respect language settings.
* Fixed WooCommerce adapter essential cookie injection hook.
* Fixed CacheCompatibility to eliminate redundant admin_init database writes.
* Fixed CookieScanner to enforce SSL verification by default and accurately flag Google Fonts management.
* Enhanced multisite network activation, deactivation cron cleanup, and uninstall data purging.
* Added full unmodified GNU GPLv2 license documentation.

= 1.2.0 =
* Added Website Tracker & Cookie Scanner with active service crawl and cookie mapping inventory.
* Added 22 Global Service Recipes catalogue with one-click preferences synchronization.
* Added real-time Design Preset & Surface Color Customizer with zero-delay live frame synchronizer.
* Refactored admin styling architecture to fully eliminate template inline CSS and optimize Materio compatibility.
* Implemented dynamic asset cache-busting via file modification timestamps.

= 1.1.0 =
* Enhanced Polylang & WPML multi-language policy URL resolver.
* Added granular cookie inventory tables in visitor preferences modal.
* Upgraded privacy trigger icon library with native SVG cookie icons.

= 1.0.0 =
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

== Upgrade Notice ==

= 1.6.0 =
Security and privacy fixes; every visitor sees the consent banner once again. Requires WordPress 6.9. Updates CookieConsent to 3.3.1 and IframeManager to 1.3.0. Cookie DB downloads go to uploads/tuedion-cookie/. Developers: old PHP class and method names work with a deprecation notice until 2.0.0.

== Copyright & Credits ==

This plugin incorporates and bundles open-source software under separate copyright and license conditions:

* CookieConsent (vanilla-cookieconsent) v3.3.1
  * Author: Orest Bida
  * Source: https://github.com/orestbida/cookieconsent
  * License: MIT License (https://opensource.org/licenses/MIT)
  * Copyright (c) 2020-2025 Orest Bida
  * Bundled files: assets/vendor/cookieconsent/3.3.1/

* IframeManager v1.3.0
  * Author: Orest Bida
  * Source: https://github.com/orestbida/iframemanager
  * License: MIT License (https://opensource.org/licenses/MIT)
  * Copyright (c) 2021-2023 Orest Bida
  * Bundled files: assets/vendor/iframemanager/1.3.0/

* Open Cookie Database
  * Author: Jan Kwakman and contributors
  * Source: https://github.com/jkwakman/Open-Cookie-Database
  * License: Apache License 2.0 (https://www.apache.org/licenses/LICENSE-2.0)
  * Bundled files: data/cookies/open-cookie-database.json, data/cookies/metadata.json

