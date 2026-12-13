# CookieConsent Loader 0.5.0 review

Build both packages with `python3 build.py`. With the npm package `@wp-playground/cli` installed and wp-playground-cli on PATH, run `python3 tests/run-storage.py`. The tests use disposable sites. Follow the README migration instructions for any existing site.

1. Upload the branch's cookieconsent-loader.zip through WordPress. Check that the plugin version is 0.5.0 and the missing library notice appears on a clean install.
2. Select a CookieConsent release and install it. Save the default configuration and confirm the banner appears in a fresh private window. Verify the library URLs use the selected version and the configuration URL contains a content hash.
3. Enable WP Consent API. Limit display to administrators, map analytics to statistics and save the mapping. Reload and check the display restriction. Change the restriction and confirm the mapping survives. Check both a logged-in administrator and a logged-out visitor with page caching disabled.
4. On Integrations, map two categories to the same destination and save. Verify both persist. Turn off syntax highlighting in your user profile. Verify plain text editing and manual category entry work. Turn highlighting back on.
5. Save a visible CSS change and edit a banner label. Check both changes in a fresh visitor session and verify the changed assets have new URLs. Clear custom CSS and verify it stops loading.
6. On a disposable test site, simulate a failed CSS download after a successful JS download. Both installed files and the recorded version should remain unchanged. Check that a failed save leaves the previous configuration active.
7. Uninstall on the disposable site and verify that the display, mapping and library options have been removed.

## Security regression checks

- Compare a full administrator with an account limited to managing options. Only the former should have library and file editing controls. With file editing disabled, confirm display and mapping settings remain usable. Check that a CSS-only editor cannot edit configuration JavaScript. The initial PHP fallback requires manage_options and a valid form nonce.
- Confirm activation is refused on a disposable Multisite installation.
- Install a release, then simulate missing GitHub metadata and changed CDN bytes separately. Check that each failure preserves both installed files and the recorded version.
- With WP Consent API enabled, set the default configuration to opt-in and a regional script to opt-out. Check both profiles with GPC on and off. Repeat with both initial PHP fallback settings. PHP should retain the selected fallback. Browser diagnostics should show optin or optout matching the loaded script. Confirm the mode event fires once, after any GPC updates. Repeat with WP Consent API disabled.
- Restore an older backup with an override that conflicts with its script. Check that the script wins and the new export omits the old global override.
- Check an excluded visitor retains the prior consent provider's result. For an included visitor, remove a required library file on staging and confirm no banner scripts load and WP Consent API returns optin. Restore the file afterwards.

## Regional profiles

1. Start with selection disabled and verify that the original default script loads with no selector request.
2. Create US and US-CA profiles using different banner titles. Use the staging filter in REGIONS.md. Confirm California wins, then remove the region to test US and change the country to AU to test default.
3. Repeat with both proxy presets, existing cookies and a delayed nested JavaScript object. Inspect the selector POST for no-store and verify only the JavaScript source submits location fields.
4. Test a blocked selector, missing region script and duplicate codes. Confirm fallback or a save error as appropriate. Use clean browser sessions for new prompts.
5. Warm the page cache and switch the source values between visitors. Confirm the HTML stays generic and the chosen JS changes. Verify CSS is shared and an existing consent choice is retained.


## Installation and migration

- Upgrade an alpha installation after exporting JSON. Confirm existing profiles remain editable, including ones without names in the older format.
- Create a named profile from the default and duplicate it. Give the copy a new code. Check the original is unaffected. Disable the copy, then confirm deletion is required.
- Edit one profile in two tabs. Save the first, then try to save the second. Confirm a stale edit is rejected.
- Export a backup containing disabled profiles and many-to-one mappings. Change the settings, restore the backup and check each tab.
- Remove a generated profile file. Request a new page and verify recovery. Alter its contents on staging and run Verify and rebuild assets to repair it.

Run `node tests/locations.cjs` to check JavaScript field selection. The storage suite also checks full names and matching priority for every source.

## GPC and Diagnostics

1. Export a 0.4 backup and upgrade. Check that existing scripts are unchanged, sync is off and each category defaults to Deny. Save a mix of all three actions and round-trip the backup.
2. Enable WP Consent API, enable sync and set `respectGpc: true` only in a profile matching California. In Diagnostics use US and California with predicted GPC. Compare with AU and Victoria and with both fields blank. Check the real signal stays unchanged and the preview sends no GPC updates.
3. In a clean browser with real GPC enabled, use the normal site with a matching profile. Check the WP category cookies and confirm no CookieConsent decision was manufactured. Make an explicit choice through preferences, reload and verify it wins. Clear site data between independent scenarios.
4. Check downgrade to 3.1 disables GPC settings and 3.2 restores them. Check ordinary mappings and the loaded mode with sync off.

For the JavaScript integration test install jsdom separately and run `node tests/gpc.cjs /path/to/cookieconsent.umd.js /path/to/wp-consent-api.js` with each supported library version under test. Neither external script is distributed here.

## Layout and integration warnings

- With Autoptimize active and manual consent exclusions removed on staging, test aggregation and deferred JavaScript separately. Purge both caches between tests. Verify a logged-out page still exposes the WP functions, loader settings and regional configuration.
- In the administrator preview, block the WP Consent API script in browser developer tools and reload. Check the missing functions are listed. Unblock and verify the effective WP mode.
- Map analytics to Statistics, functionality to Functional and two categories to Marketing. Save with GPC enabled and all five actions set to Deny. The warning should list only Statistics (Anonymous) and Preferences. Set Preferences to Leave unchanged and save. Only Statistics (Anonymous) should remain.
- Use long location lists and check Enabled and Disabled stay on one line at desktop and mobile widths.

## Optimisation plugins

1. Activate one optimiser at a time on staging. Check Diagnostics with no optimiser and again with each plugin active. Expand the detected plugin and compare the registered hooks with the enabled features.
2. Test Autoptimize aggregation and deferral, LiteSpeed Guest Mode and JS delay, WP Rocket combination and delay separately, Perfmatters defer and delay, and SiteGround combination and async loading. Preserve an unrelated manual exclusion. Check that unrelated scripts can still be optimised.
3. Clear optimiser and page caches. Test the logged-out page before interacting, including a second cached visit. Verify the default and regional profiles, WP Consent API functions, GPC and a prior explicit choice. Compare with the administrator preview.
4. Confirm the optimiser settings and CSS are unchanged. Deactivate the optimiser and confirm the corresponding Diagnostics entry disappears.

## Library integrity and rollback

The storage suite mocks GitHub and CDN responses and blocks individual database writes. It checks first-install cleanup, reinstalling the same release, rollback of both files and metadata, changed CSS detection and a successful retry.

On staging, use **Verify and rebuild assets** before reinstalling an older installation. Confirm it explains the missing hashes. Reinstall the selected library once and repeat verification. No library download should occur during verification.


## Consent regression checks

Run `node tests/diagnostics.cjs`, `node tests/locations.cjs` and the jsdom integration test above. Repeat with CookieConsent 3.2.0 and 3.3.1. The integration test checks both PHP fallbacks, both profile modes and three prior cookie states for Leave unchanged. It also checks an explicit choice after GPC.

### Delayed API and storage failure tests

The jsdom integration test includes these regression cases automatically. Test a normal page on staging as well. The Diagnostics preview skips consent writes. Use an opt-out profile with respectGpc enabled, no existing CookieConsent decision, GPC on and Marketing set to Deny. Observe the mode event, the WP category cookie and `wp_has_consent('marketing')`.

1. With normal storage, expect an explicit denial before the opt-out mode event.
2. Delay the API until after CookieConsent initialises but within two seconds. Expect one mode event after the denial. Repeat while making an explicit choice during the wait and confirm that GPC does not overwrite it.
3. Delay the API past two seconds. Expect a single opt-in event and a warning. Check the category again after the delayed script loads.
4. Simulate cookie writes being discarded or throwing. Expect opt-in and a denied category. Repeat with a stale Marketing Allow cookie and confirm unrelated stored choices are preserved. Make an explicit decision and check that the page-only safeguard yields to it.
5. Repeat without an applicable GPC signal. The profile mode should apply normally.
