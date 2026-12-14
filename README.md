# CookieConsent Loader for WordPress

Load [CookieConsent by Orest Bida](https://cookieconsent.orestbida.com/) with a default configuration, optional regional profiles and optional WP Consent API synchronisation.

**Version 0.5.1** · [Changelog](CHANGELOG.md) · [Regional configuration](REGIONS.md) · [Testing](TESTING.md)

> [!WARNING]
> **Upgrading from 0.3.x?** Capture your configuration **before** replacing the plugin. Follow the [migration steps](#upgrading-from-03x-including-the-regional-preview) below. WordPress can delete the old configuration files during an update.

[Download cookieconsent-loader.zip](https://github.com/codewithzac/wordpress-cookieconsent-loader/raw/refs/heads/main/cookieconsent-loader.zip)

Use the installation ZIP above. GitHub’s automatic source archives contain the entire development repository. The loader requires a single-site WordPress installation with writable, web-accessible uploads. CookieConsent is downloaded separately during setup.

**Upgrading from a 0.4.0 build or a 0.5.0 release candidate?** Export JSON first, replace the loader ZIP directly and clear your caches. Skip the migration helper. Check each profile’s JavaScript mode and your initial PHP fallback.

**Upgrading from 0.5.0?** Export a JSON backup, install the new ZIP over the existing plugin and clear page and optimisation caches. Saved scripts are preserved. If you use GTM Consent for CookieConsent v0.4.0, [check each profile](#gtm-readiness-notification).

### New installation

1. Download the installation ZIP above. In WordPress go to **Plugins → Add New Plugin → Upload Plugin**, select the ZIP, install and activate it.
2. Open **Settings → CookieConsent → General**. Choose a CookieConsent version and click **Install selected release**. The ZIP excludes the upstream JS and CSS. WordPress downloads the selected files from jsDelivr and serves verified copies locally.
3. Open **Default configuration**. Review the [configuration options](https://cookieconsent.orestbida.com/reference/configuration-reference.html), customise the template and save it at least once. To reset it, copy the [bundled template](cookieconsent-loader/assets/cookieconsent.config.dist.js) into the editor. Custom CSS under **Appearance** is optional.
4. Check the audience under **General**. All visitors are included by default. On staging, test the default and regional profiles, clear caches and confirm the results in a fresh logged-out session.

The template sends first consent and later changes to the GTM data layer and updates mapped categories when [WP Consent API](https://wordpress.org/plugins/wp-consent-api/) is active. These integrations are optional. Changes in WordPress do not update CookieConsent.

### Settings → CookieConsent

| Tab | What you can do |
| --- | --- |
| General | Install a verified release and choose the audience. |
| Default configuration | Edit the fallback configuration, including its CookieConsent mode. |
| Regional profiles | Add, edit, duplicate, disable or delete a profile. |
| Geolocation | Use Cloudflare, CloudFront, a WordPress filter, a JavaScript object or cookies. |
| Appearance | Edit shared CSS without changing JavaScript. |
| Integrations | Set the initial PHP fallback, map categories and configure GPC actions. |
| Diagnostics | Inspect actual location or test a one-page location override and predict GPC updates. |
| Backup & recovery | Export or restore trusted JSON, or verify generated assets. |

The editor uses WordPress’s native code editor. Turn off syntax highlighting in your user profile for plain text. On the Integrations tab use Add category for names that cannot be detected automatically. Saved mappings remain visible until explicitly unmapped. Save changes before switching tabs.

### Upgrading from 0.3.x (including the regional preview)

1. Back up your site. Keep the old loader installed. Install and activate [ccload-migration.zip](https://github.com/codewithzac/wordpress-cookieconsent-loader/raw/refs/heads/main/ccload-migration.zip) alongside it.
2. Open **Tools → CookieConsent backup**. Click **Capture before upgrading** and verify the profile count. If it fails, stop before replacing the loader. This helper expects the standard cookieconsent-loader plugin directory and stores the pending snapshot in this site's database.
3. Upload [cookieconsent-loader.zip](cookieconsent-loader.zip) and replace the current version. Do not delete or uninstall the loader. WordPress can remove old files before the new plugin runs. Without a capture, only legacy files still present on disk can be migrated.
4. Open **Settings → CookieConsent**, check the restored configuration, reinstall the selected library release and clear page caches. A successful migration consumes the pending snapshot. Deactivate and remove the helper, then export a JSON backup.

### Storage and recovery

New installations need only the loader ZIP. The database holds a versioned, non-autoloaded configuration snapshot with default and regional JavaScript, stable regional profile IDs, source settings and CSS. Existing display and mapping options remain separate. Generated assets and downloaded libraries use the site's uploads directory under cookieconsent-loader. Local writable storage and public delivery of JS and CSS are required. Never put secrets in those files.

Missing generated files are recreated on subsequent loads. Use **Verify and rebuild assets** to repair corrupt generated files. Reinstall missing library files manually using the version selector. **Generated files are public.** Never put credentials, private API keys or secrets in JavaScript or CSS. Old files remain accessible to cached pages for at least seven days, until scheduled cleanup runs. Disabling a profile does not delete its files. Clear HTML caches after changes. Deactivation preserves data. Uninstall removes plugin-owned settings and assets.

**Export JSON** includes display settings, mapping, GPC settings, PHP fallback, profiles, CSS and the preferred library version. Only restore backups from trusted sources. Imports replace configuration and can publish executable JS. Restoring never downloads the library or changes its installed version. Select the desired release separately. The configuration snapshot is limited to 4 MiB in JSON form, with an 8 MiB file upload ceiling subject to host limits.

## Permissions and consent behaviour

This build supports single-site WordPress only. Multisite activation is blocked and existing network installations remain inactive because the generated files are shared.

Settings require `manage_options`. Downloading a release also requires `update_plugins` and permission to modify files. CSS editing requires `edit_plugins`. JavaScript editing additionally requires `unfiltered_html`. WordPress file editing restrictions apply.

On each requested install the loader checks the Git blob IDs for both CDN files against GitHub's distribution directory for the selected tag. If GitHub is unavailable or rate-limits verification, the loader stops before replacing either file, even if jsDelivr is available. Retry later. Existing local files continue to work. A mismatch also stops installation. This verifies agreement between sources and still relies on the upstream repository and GitHub. Before reporting success the installer checks both files on disk and confirms the stored version, timestamp and SHA-256 hashes. If a write fails it attempts to restore both files and the previous metadata. If rollback is incomplete, reinstall the intended release and clear caches before using it.

**Backup & recovery → Verify and rebuild assets** also checks the installed library against its saved hashes without contacting GitHub. A mismatch requires a manual reinstall. If no hashes are available, reselect the release once to establish verified hashes. There is no periodic integrity scan.

**Upgrading with WP Consent API active** — Review the JavaScript in every profile and the default configuration when upgrading from a build with a global mode selector. The old global override is ignored, including on backup restore. An existing script specifying `opt-out` now takes effect even if the old selector was set to opt-in. Saved scripts are left intact. Keep a pre-upgrade backup for rollback and clear all page and script caches.

**Integrations → Initial PHP fallback** controls the server-side WP Consent API mode and the initial browser fallback. The default is Opt-in. Selecting Opt-out can allow processing before the browser resolves a region or applies GPC. If required files are missing, the loader requests opt-in. Older backups without this setting restore Opt-in. The old global override is ignored.

The loaded CookieConsent configuration determines the browser mode unless a required GPC denial cannot be verified. With the required assets present, the loader asks compatible integrations to wait. After CookieConsent initialises, the loader reads `CookieConsent.getConfig('mode')`, applies any eligible GPC updates, sets `window.wp_consent_type` to `optin` or `optout` and dispatches `wp_consent_type_defined` on the document. Server-side processing cannot be changed retroactively. Previously stored category decisions can still apply.

### Mapping categories and revisiting consent

Multiple CookieConsent categories can share a WP Consent API destination. The supplied JavaScript writes each mapped decision separately in mapping iteration order. If two decisions differ, the last write determines the stored value and listeners may receive both changes. Test mixed choices. If you need a particular aggregation rule, customise `updateWPConsent()` to calculate a single decision per destination before sending it.

The supplied configuration sends preferences on first consent and changes. Editing mappings alone does not resynchronise returning visitors. To prompt visitors again after a policy change, set a new non-zero CookieConsent [revision](https://cookieconsent.orestbida.com/reference/configuration-reference.html#revision) in your configuration. Updating the library version is a separate operation.

Visitors excluded by display settings keep the site's existing consent handling. For included visitors with missing, unreadable or very short required files the loader skips the banner and requests opt-in from WP Consent API. This does not revoke prior choices or detect browser-side script errors. Exclude these scripts from optimisations that change execution order, and clear page caches after changing settings.

### Global Privacy Control (GPC)

Install CookieConsent 3.2.0 or later. Set [respectGpc](https://cookieconsent.orestbida.com/reference/configuration-reference.html#respectgpc) to the boolean `true` in each default or regional configuration where it should apply. Existing configuration scripts are preserved. CookieConsent itself controls the banner and categories. The loader leaves GTM callbacks alone.

Under **Integrations → Global Privacy Control**, enable synchronisation and choose Deny, Allow or Leave unchanged per WP category. Synchronisation starts off and all five choices default to Deny. A library downgrade suspends synchronisation and retains the settings. A pre-0.5 JSON restore resets these settings to their defaults.

Once the loaded configuration finishes initialising, a valid CookieConsent choice takes priority. Otherwise, if both GPC settings are enabled and the browser sends a true GPC signal, the loader sends the configured values through WP Consent API, skipping unchanged categories. Without an applicable signal, the usual consent mode applies. Review which categories should be allowed for your site and jurisdictions.

#### What does Leave unchanged do?

**Leave unchanged** skips the WordPress update for that category. It preserves an existing WP category cookie. With no cookie, the effective browser mode determines what `wp_has_consent()` returns after initialisation.

| GPC action | Opt-in profile | Opt-out profile |
| --- | --- | --- |
| Deny, successfully saved | Denied | Denied |
| Allow, successfully saved | Allowed | Allowed |
| Leave unchanged, no category cookie | Denied | Allowed |
| Leave unchanged, existing Allow | Allowed | Allowed |
| Leave unchanged, existing Deny | Denied | Denied |

For example, a visitor with GPC enabled and no previous choice loads an opt-out profile. If the GPC actions deny Functional, Statistics and Marketing and leave Preferences and Statistics (Anonymous) unchanged, WordPress allows the latter two. This can happen even when the initial PHP fallback is opt-in. Compare `window.wp_fallback_consent_type` with `window.wp_consent_type` after the profile loads.

GPC actions are independent of the ordinary mappings. A later explicit choice updates mapped categories through the supplied callbacks. Unmapped categories can retain a previous GPC value.

#### If WordPress cannot apply a GPC denial

When a GPC action is due and the WP Consent API functions are unavailable, the loader waits up to two seconds after CookieConsent initialises. It checks again for a visitor choice before sending any updates. If a denial is required, the loader uses opt-in while waiting and checks both the stored WP denial and the category result before announcing opt-out.

If the API times out or a denial cannot be verified, the browser stays in opt-in for that page. This can also affect categories set to **Leave unchanged** when they have no stored choice. No extra decision cookie is created. If an old Allow cookie still grants a denied category, the loader temporarily guards calls to `window.wp_has_consent` for the denied categories until CookieConsent records a valid choice. This cannot change an earlier server response, calls already made, saved function references or third-party code reading cookies directly.

Check `window.ccloadConsent.syncError` and the browser console on the affected page. Diagnostics can flag missing APIs and disabled cookies. Its dry run does not write or verify category cookies. Test the actual result on a normal page after clearing caches.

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

## GTM readiness notification

Choose one startup option in each active profile. The [bundled configuration](cookieconsent-loader/assets/cookieconsent.config.dist.js) uses Option 1 by default.

- **Option 1** runs CookieConsent without setting a readiness flag or sending a readiness event.
- **Option 2** supports the updated GTM Consent for CookieConsent template. Comment out the single run call in Option 1 and remove the surrounding `/*` and `*/` lines from Option 2. It sets `window.cookieConsentReady` and pushes `cookieconsent_ready` after initialisation.

Both options keep WP Consent API synchronisation and the existing `onFirstConsent` and `onChange` dataLayer events. Saved configurations are unchanged. If you already use the GTM startup block, keep it as your only run call.

### Using GTM Consent for CookieConsent v0.4.0

Install CookieConsent 3.2.0 or later. In **Default configuration** and each enabled **Regional profile**, replace only the original `CookieConsent.run(ccConfig);` line with the following block. Keep your existing configuration object name, callbacks and WP Consent API calls. Skip profiles that already have this block.

```js
CookieConsent.run(ccConfig).then(function (result) {
  if (result === false) return;
  window.cookieConsentReady = true;
  window.dataLayer = window.dataLayer || [];
  window.dataLayer.push({ event: 'cookieconsent_ready' });
});
```

Save each edited profile and clear caches. In GTM, follow the [v0.4.0 installation guide](https://github.com/codewithzac/gtm-consent-for-cookieconsent/blob/v0.4.0/README.md). Use Consent Initialisation and a Custom Event trigger matching `^(cookieconsent_ready|onFirstConsent|onChange)$` with regex enabled. Set the consent tag to **Once per event**. GTM publishes `consent_ready` and `consent_update`. Leave those events out of the consent tag triggers.

| Google consent type | CookieConsent category |
| --- | --- |
| `security_storage` | `necessary` |
| `analytics_storage` | `analytics` |
| `ad_storage`, `ad_user_data`, `ad_personalization` | `marketing` (one row per type) |
| `functionality_storage` | `functionality` (custom profiles) |
| `personalization_storage` | `personalisation` (custom profiles) |

Match the exact keys used in your scripts. The bundled profile includes only the first three categories. A mapped category missing from the active profile stays denied. The legacy Strictly Necessary row does not set `security_storage`.

In Tag Assistant, check for one `cookieconsent_ready` and one `consent_ready` per page. Change a preference and look for `consent_update`. Reload to verify the saved choice is reflected in `consent_ready`.
