# wordpress-cookieconsent-loader
A Wordpress plugin to load CookieConsent by Orest Bida.

## 0.5.0-rc.6 · release candidate

Use on staging. See [regional selection](REGIONS.md) and [tests](TESTING.md). Upgrading from an earlier 0.4.0 build? Export JSON first and replace the loader ZIP directly. The migration helper is only for 0.3.x.

### Settings → CookieConsent

| Tab | What to test |
| --- | --- |
| General | Install a verified release and choose the audience. |
| Default configuration | Edit the fallback configuration, including its CookieConsent mode. |
| Regional profiles | Add, edit, duplicate, disable or delete a profile. |
| Geolocation | Select one of the four location sources. |
| Appearance | Edit shared CSS without changing JavaScript. |
| Integrations | Map categories from saved configurations, including many-to-one mappings. |
| Diagnostics | Inspect actual location or test a one-page location override and predict GPC updates. |
| Backup & recovery | Export or restore trusted JSON, or verify generated assets. |

The editor uses WordPress’s native code editor. Turn off syntax highlighting in your user profile for plain text. On the Integrations tab use Add category for names that cannot be detected automatically. Saved mappings remain visible until explicitly unmapped. Save changes before switching tabs.

### Upgrading from 0.3.x (including the regional preview)

1. Back up your site. Keep the old loader installed. Install and activate [ccload-migration.zip](ccload-migration.zip) alongside it.
2. Open **Tools → CookieConsent backup**. Click **Capture before upgrading** and verify the profile count. If it fails, stop before replacing the loader. This helper expects the standard cookieconsent-loader plugin directory and stores the pending snapshot in this site's database.
3. Upload [cookieconsent-loader.zip](cookieconsent-loader.zip) and replace the current version. Do not delete or uninstall the loader. WordPress can remove old files before the new plugin runs. Without a capture, only legacy files still present on disk can be migrated.
4. Open **Settings → CookieConsent**, check the restored configuration, reinstall the selected library release and clear page caches. A successful migration consumes the pending snapshot. Deactivate and remove the helper, then export a JSON backup.

### Storage and recovery

New installations need only the loader ZIP. The database holds a versioned, non-autoloaded configuration snapshot with default and regional JavaScript, stable regional profile IDs, source settings and CSS. Existing display and mapping options remain separate. Generated assets and downloaded libraries use the site's uploads directory under cookieconsent-loader. Local writable storage and public delivery of JS and CSS are required. Never put secrets in those files.

Missing generated files are recreated on subsequent loads. Use **Verify and rebuild assets** to repair corrupt generated files. Reinstall missing library files manually using the version selector. **Generated files are public.** Never put credentials, private API keys or secrets in JavaScript or CSS. Old files remain accessible to cached pages for at least seven days, until scheduled cleanup runs. Disabling a profile does not delete its files. Clear HTML caches after changes. Deactivation preserves data. Uninstall removes plugin-owned settings and assets.

**Export JSON** includes display settings, mapping, GPC settings, PHP fallback, profiles, CSS and the preferred library version. Only restore backups from trusted sources. Imports replace configuration and can publish executable JS. Restoring never downloads the library or changes its installed version. Select the desired release separately. The configuration snapshot is limited to 4 MiB in JSON form, with an 8 MiB file upload ceiling subject to host limits.

## Introduction
This plugin is designed to make it very easy to integrate [CookieConsent by Orest Bida](https://cookieconsent.orestbida.com/) into a Wordpress website.

## Download Plugin ZIP
- Click the **cookieconsent-loader.zip** file above, or navigate to [cookieconsent-loader.zip](cookieconsent-loader.zip)
- Click the download button at the top-right (next to the pencil icon)

## Installation
1. Go to your Wordpress site, log in as Admin
2. Go to the **Plugins** > **Add New Plugin** section
3. Click the **Upload Plugin** button
4. Select the `cookieconsent-loader.zip` file per above

## Configuration
There are three steps to configure the plugin. In Wordpress Admin, go to **Settings** > **CookieConsent**, then..:

### 1. Download CookieConsent files
This plugin is distributed *without* the CookieConsent JS and CSS files. Select the version you want to use from the dropdown, and click the **Install selected release** button. This downloads the `cookieconsent.umd.js` and `cookieconsent.css` files for the selected release from jsDelivr using the GitHub release tag you select, and serves them from your webserver.

> [!WARNING]
> See [JavaScript optimisation and runtime checks](#javascript-optimisation-and-runtime-checks) before testing a cached page.

### 2. Choose Display options
Choose who sees the CookieConsent banner. By default, the banner is displayed to all users. While you are refining what the banner looks like, you may want to limit it to specific (logged in) users. Once ready to publish, you can set this back to all users. After making a selection, click the **Save display settings** button.

### 3. Create Configuration files
A boilerplate Configuration JS file is included to get you up and running quickly, however this file has to be saved at least once before it will load. There are a huge number of [configuration options](https://cookieconsent.orestbida.com/reference/configuration-reference.html) available; you should try them out to see what works for you!

To reset, copy the bundled assets/cookieconsent.config.dist.js template into the editor and save.

The Custom CSS box can be left empty, *unless* you want to customise the colours etc.. You can find examples of custom CSS in the [CookieConsent Playground](https://playground.cookieconsent.orestbida.com/) - scroll to the Themes section.

### 4. Optional integrations
This plugin optionally integrates with Google Tag Manager and the WP Consent API. There are additional recommended plugins to enable these features in Wordpress:
* [GTM4WP](https://gtm4wp.com/)
* [WP Consent API](https://wpconsentapi.org/)

To integrate the consent banner with these services, the boilerplate configuration contains two callback functions that trigger: a) when the user first saves their consent preferences, and b) on every consent change.

If you are using Google Tag Manager to load analytics and marketing pixels, there are two `dataLayer.push()` commands in these callback functions that will help with integrating consent signals in your GTM container.

If you are using the WP Consent API to send consent signals to WP Consent API-aware Wordpress plugins (among others: Google Site Kit, WooCommerce, WP Statistics), there are two `updateWPConsent()` commands that will help with integrating consent signals in Wordpress. Note that this integration does *not* enable bi-directional sync of consent signals; the plugin assumes it is the only thing setting consent. 

## Permissions and consent behaviour

This build supports single-site WordPress only. Multisite activation is blocked and existing network installations remain inactive because the generated files are shared.

Settings require `manage_options`. Downloading a release also requires `update_plugins` and permission to modify files. CSS editing requires `edit_plugins`. JavaScript editing additionally requires `unfiltered_html`. WordPress file editing restrictions apply.

On each requested install the loader checks the Git blob IDs for both CDN files against GitHub's distribution directory for the selected tag. If GitHub is unavailable or rate-limits verification, the loader stops before replacing either file, even if jsDelivr is available. Retry later. Existing local files continue to work. A mismatch also stops installation. This verifies agreement between sources and still relies on the upstream repository and GitHub. Before reporting success the installer checks both files on disk and confirms the stored version, timestamp and SHA-256 hashes. If a write fails it attempts to restore both files and the previous metadata. If rollback is incomplete, reinstall the intended release and clear caches before using it.

**Backup & recovery → Verify and rebuild assets** also checks the installed library against its saved hashes without contacting GitHub. A mismatch requires a manual reinstall. For installations predating rc.4, reselect the release once to establish verified hashes. There is no periodic integrity scan.

**Upgrading with WP Consent API active** — Review the JavaScript in every profile and the default configuration before deploying rc.5. The old global override is ignored, including on backup restore. An existing script specifying `opt-out` now takes effect even if the old selector was set to opt-in. Saved scripts are left intact. Keep a pre-upgrade backup for rollback and clear all page and script caches.

**Integrations → Initial PHP fallback** controls the server-side WP Consent API mode and the initial browser fallback. The default is Opt-in. Selecting Opt-out can allow processing before the browser resolves a region or applies GPC. If required files are missing, the loader requests opt-in. Older backups without this setting restore Opt-in. The old global override is ignored.

The loaded CookieConsent configuration always determines the final browser mode. With the required assets present, the loader asks compatible integrations to wait. After CookieConsent initialises, the loader reads `CookieConsent.getConfig('mode')`, applies any eligible GPC updates, sets `window.wp_consent_type` to `optin` or `optout` and dispatches `wp_consent_type_defined` on the document. Server-side processing cannot be changed retroactively. Previously stored category decisions can still apply.

### Mapping categories and revisiting consent

Multiple CookieConsent categories can share a WP Consent API destination. The supplied JavaScript writes each mapped decision separately in mapping iteration order. If two decisions differ, the last write determines the stored value and listeners may receive both changes. Test mixed choices. If you need a particular aggregation rule, customise `updateWPConsent()` to calculate a single decision per destination before sending it.

The supplied configuration sends preferences on first consent and changes. Editing mappings alone does not resynchronise returning visitors. To prompt visitors again after a policy change, set a new non-zero CookieConsent [revision](https://cookieconsent.orestbida.com/reference/configuration-reference.html#revision) in your configuration. Updating the library version is a separate operation.

Visitors excluded by display settings keep the site's existing consent handling. For included visitors with missing, unreadable or very short required files the loader skips the banner and requests opt-in from WP Consent API. This does not revoke prior choices or detect browser-side script errors. Exclude these scripts from optimisations that change execution order, and clear page caches after changing settings.

### Global Privacy Control (GPC)

Install CookieConsent 3.2.0 or later. Set [respectGpc](https://cookieconsent.orestbida.com/reference/configuration-reference.html#respectgpc) to the boolean `true` in each default or regional configuration where it should apply. Existing configuration scripts are preserved. CookieConsent itself controls the banner and categories. The loader leaves GTM callbacks alone.

Under **Integrations → Global Privacy Control**, enable synchronisation and choose Deny, Allow or Leave unchanged per WP category. Synchronisation starts off and all five choices default to Deny. A library downgrade suspends synchronisation and retains the settings. A pre-0.5 JSON restore resets these settings to their defaults.

Once the loaded configuration finishes initialising, a valid CookieConsent choice takes priority. Otherwise, if both GPC settings are enabled and the browser sends a true GPC signal, the loader sends the configured values through WP Consent API, skipping unchanged categories. Without an applicable signal, the usual consent mode applies. Review which categories should be allowed for your site and jurisdictions.

WP Consent API can retain its category cookies after GPC disappears or the visitor moves regions. The loader does not automatically reverse them or create a separate decision cookie. Map categories that later explicit choices should update. Browser updates cannot prevent earlier server processing or tags that have already run.

### Diagnostics

On staging, sign in as an administrator and open **Diagnostics**. Leave both fields blank for a live lookup, or try country `US` and subdivision `California` to test a name-based rule. Entering either field replaces both inputs for one page, even when geolocation is disabled. The preview bypasses role restrictions and uses the saved profiles. The public resolver returns only an asset identifier. Exclude authenticated requests and the resolver from caching.

The preview predicts WordPress GPC updates. It never sends those updates or fabricates a browser signal. The real configuration, existing consent, banner, custom callbacks and site scripts remain active. Use a separate browser profile for clean tests. End preview by following the link or closing the tab.

### JavaScript optimisation and runtime checks

The loader adds script exclusions at runtime for its own assets, generated consent files, WP Consent API and associated inline settings. Existing plugin settings, CSS and full-page caching policies stay intact. After upgrading, clear the optimiser’s cache and then your full-page cache. Check a logged-out page as well as the administrator preview, since caching rules can differ.

| Plugin | JavaScript exclusions |
| --- | --- |
| Autoptimize | Aggregation, deferral and separate file minification |
| LiteSpeed Cache | File optimisation, deferred or delayed execution and Guest Mode |
| WP Rocket | File minification and combination, inline combination, defer and delay |
| Perfmatters | Minification, defer and delay |
| SiteGround Speed Optimizer | Minification, asynchronous loading and combination by handle, path or inline content |

Open **Diagnostics → JavaScript optimisation** and expand a detected plugin to inspect registered filters and their entries. Registration shows the loader’s configuration. The optimiser may have individual features disabled, another filter may override exclusions, or a cache may serve older HTML.

The Diagnostics preview checks browser globals independently of PHP activation. If a script is missing, check browser errors, optimisation settings and cached pages. The preview reports the effective WordPress mode, including any JavaScript override.

Integrations lists saved GPC actions without a matching WP destination. This is informational. Leave unchanged skips a category during GPC sync and does not clear a previous cookie.
