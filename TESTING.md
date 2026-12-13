# CookieConsent Loader 0.4.0-rc.2 review

Build both packages with `python3 build.py`. With the npm package `@wp-playground/cli` installed and wp-playground-cli on PATH, run `python3 tests/run-storage.py`. The tests use disposable sites. Follow the README migration instructions for any existing site.

1. Upload the branch's cookieconsent-loader.zip through WordPress. Check that the plugin version is 0.4.0-rc.2 and the missing library notice appears on a clean install.
2. Select a CookieConsent release and install it. Save the default configuration and confirm the banner appears in a fresh private window. Verify the library URLs use the selected version and the configuration URL contains a content hash.
3. Enable WP Consent API. Limit display to administrators, map analytics to statistics and save the mapping. Reload and check the display restriction. Change the restriction and confirm the mapping survives. Check both a logged-in administrator and a logged-out visitor with page caching disabled.
4. On Integrations, map two categories to the same destination and save. Verify both persist. Turn off syntax highlighting in your user profile. Verify plain text editing and manual category entry work. Turn highlighting back on.
5. Save a visible CSS change and edit a banner label. Check both changes in a fresh visitor session and verify the changed assets have new URLs. Clear custom CSS and verify it stops loading.
6. On a disposable test site, simulate a failed CSS download after a successful JS download. Both installed files and the recorded version should remain unchanged. Check that a failed save leaves the previous configuration active.
7. Uninstall on the disposable site and verify that the display, mapping and library options have been removed.

## Security regression checks

- Compare a full administrator with an account limited to managing options. Only the former should have library and file editing controls. With file editing disabled, confirm display and mapping settings remain usable. Check that a CSS-only editor cannot change JS or consent mode.
- Confirm activation is refused on a disposable Multisite installation.
- Install a release, then simulate missing GitHub metadata and changed CDN bytes separately. Check that each failure preserves both installed files and the recorded version.
- With WP Consent API enabled, check the initial opt-in mode. Try each selector setting with a conflicting JS mode and confirm CookieConsent.getConfig('mode') and wp_get_consent_type() agree. Repeat without WP Consent API and confirm JS controls the mode.
- Check an excluded visitor retains the prior consent provider's result. For an included visitor, remove a required library file on staging and confirm no banner scripts load and WP Consent API returns optin. Restore the file afterwards.

## Regional branch

1. Start with selection disabled and verify that the original default script loads with no selector request.
2. Create US and US-CA profiles using different banner titles. Use the staging filter in REGIONS.md. Confirm California wins, then remove the region to test US and change the country to AU to test default.
3. Repeat with both proxy presets, existing cookies and a delayed nested JavaScript object. Inspect the selector POST for no-store and verify only the JavaScript source submits location fields.
4. Test a blocked selector, missing region script and duplicate codes. Confirm fallback or a save error as appropriate. Use clean browser sessions for new prompts.
5. Warm the page cache and switch the source values between visitors. Confirm the HTML stays generic and the chosen JS changes. Verify CSS is shared and an existing consent choice is retained.


## Release candidate acceptance

- Upgrade an alpha installation after exporting JSON. Confirm existing profiles remain editable, including ones without names in the older format.
- Create a named profile from the default and duplicate it. Give the copy a new code. Check the original is unaffected. Disable the copy, then confirm deletion is required.
- Edit one profile in two tabs. Save the first, then try to save the second. Confirm a stale edit is rejected.
- Export a backup containing disabled profiles and many-to-one mappings. Change the settings, restore the backup and check each tab.
- Remove a generated profile file. Request a new page and verify recovery. Alter its contents on staging and run Verify and rebuild assets to repair it.

Run `node tests/locations.cjs` to check JavaScript field selection. The storage suite also checks full names and matching priority for every source.
