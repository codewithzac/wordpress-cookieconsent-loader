# CookieConsent Loader 0.3.2 review

Use a staging site. Back up the configuration JS and custom CSS before replacing an existing installation. The plugin directory is still replaced during upgrades.

1. Upload the branch's cookieconsent-loader.zip through WordPress. Check that the plugin version is 0.3.2 and the missing library notice appears on a clean install.
2. Select a CookieConsent release and install it. Save the default configuration and confirm the banner appears in a fresh private window. Verify the library URLs use the selected version and the configuration URL has a timestamp.
3. Enable WP Consent API. Limit display to administrators, map analytics to statistics and save the mapping. Reload and check the display restriction. Change the restriction and confirm the mapping survives. Check both a logged-in administrator and a logged-out visitor with page caching disabled.
4. Edit a mapping without saving, then edit a comment in the configuration. Check the selection survives. Read-only categories should be absent. The mapping table supports literal category objects with simple names (letters, digits, dot, underscore or hyphen). Incomplete definitions should disable mapping saves.
5. Save a visible CSS change and edit a banner label. Check both changes in a fresh visitor session and verify the changed assets have new URLs. Clear custom CSS and verify it stops loading.
6. On a disposable test site, simulate a failed CSS download after a successful JS download. Both installed files and the recorded version should remain unchanged. Check that a failed editor write names the affected file.
7. Uninstall on the disposable site and verify that the display, mapping and library options have been removed.
