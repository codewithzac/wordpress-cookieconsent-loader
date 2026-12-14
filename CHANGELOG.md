# Changelog

## 0.5.1 — 14 December 2026

- Added an optional startup block for GTM Consent for CookieConsent v0.4.0. Standard startup remains the default.
- Documented category mappings and [how to update each profile](README.md#gtm-readiness-notification). Existing saved scripts are preserved. GTM users need to enable the readiness notification in each active script unless already configured.
- Added regression checks for both startup options and WP Consent API synchronisation.

## 0.5.0 — 13 December 2026

CookieConsent Loader 0.5.0 brings regional profiles, Global Privacy Control and recoverable configuration storage to the stable branch. This entry covers changes since 0.3.1, including the 0.3.2 and 0.4.0 development builds.

### Before upgrading

- **From 0.3.x, capture your configuration before replacing the plugin.** WordPress can remove the old configuration files during an update. Follow the [migration instructions](README.md#upgrading-from-03x-including-the-regional-preview) with the separate ccload-migration.zip helper. Reinstall your chosen CookieConsent library after migration.
- From a 0.4.0 build or 0.5.0 release candidate, export JSON before replacing the loader ZIP. Keep the plugin installed. Check each script’s consent mode, especially if the previous global override differed from the script. Clear optimisation and page caches.
- Use cookieconsent-loader.zip for new installations. The loader supports single-site WordPress and downloads the selected CookieConsent library separately. GPC requires CookieConsent 3.2.0 or later.

### Regional profiles and administration

- Create, duplicate, edit, disable and delete named profiles. Each profile has its own JavaScript configuration. CSS and the installed CookieConsent library are shared.
- Choose Cloudflare or CloudFront headers, the WordPress location filter, a JavaScript object or existing cookies. Match provider names or codes case-insensitively. Qualified subdivisions take precedence over subdivisions and countries.
- Resolve the configuration per visitor through an uncached request. Use the default configuration when no match is found or lookup fails.
- Use the WordPress code editor or plain text editing. Preview a location and predict GPC actions in Diagnostics without saving a location override.

### Consent and integrations

- Set the initial PHP fallback to opt-in (default) or opt-out. CookieConsent now determines the final browser mode. The loader signals WP Consent API after initialisation.
- Enable optional WP Consent API synchronisation for profiles using native CookieConsent GPC support. Valid visitor decisions take priority. Each WP category supports Deny, Allow or Leave unchanged.
- Wait up to two seconds for delayed GPC integration scripts and verify required denials. If a denial cannot be confirmed, use a page-level opt-in fallback. The loader reports failures in the browser console.
- Keep multiple CookieConsent categories mapped to one WordPress destination. Warn when GPC actions target unmapped categories.
- Register JavaScript exclusions for Autoptimize, LiteSpeed Cache, WP Rocket, Perfmatters and SiteGround Speed Optimizer. Diagnostics shows detected integrations and registered exclusions.

### Storage, security and recovery

- Store settings in the WordPress database. Generate content-addressed configuration files under uploads and retain obsolete assets for cached pages before cleanup.
- Export and restore trusted JSON backups, rebuild missing or changed generated assets and verify library hashes on demand.
- Verify release downloads against GitHub, lock installations and attempt to restore both files and metadata if an update fails.
- Restrict executable configuration editing and imports to administrators with the required capabilities. Remove editor-side execution of configuration scripts for category discovery.

### Limitations

Earlier server processing cannot be reversed by a browser signal. The diagnostics preview does not test cookie persistence. See the [configuration guide](README.md) for category defaults, caching and recovery.
