# wordpress-cookieconsent-loader
A Wordpress plugin to load CookieConsent by Orest Bida.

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

> [!CAUTION]
> If you are using this process to upgrade from an earlier version, you need to make a copy of your configuration files and take note of your settings _before_ you upgrade! The upgrade process resets your configuration to defaults.

## Configuration
There are three steps to configure the plugin. In Wordpress Admin, go to **Settings** > **CookieConsent**, then..:

### 1. Download CookieConsent files
This plugin is distributed *without* the CookieConsent JS and CSS files. Select the version you want to use from the dropdown, and click the **Update to Selected Release** button. This downloads the `cookieconsent.umd.js` and `cookieconsent.css` files for the selected release from jsDelivr using the GitHub release tag you select, and serves them from your webserver.

> [!WARNING]
> This plugin may not play well with optimisation plugins, such as [Autoptimize](https://wordpress.org/plugins/autoptimize/). You may wish to exclude all files beginning with `cookieconsent.` from any optimisations if you run into problems.

### 2. Choose Display options
Choose who sees the CookieConsent banner. By default, the banner is displayed to all users. While you are refining what the banner looks like, you may want to limit it to specific (logged in) users. Once ready to publish, you can set this back to all users. After making a selection, click the **Save Display Settings** button.

### 3. Create Configuration files
A boilerplate Configuration JS file is included to get you up and running quickly, however this file has to be saved at least once before it will load. There are a huge number of [configuration options](https://cookieconsent.orestbida.com/reference/configuration-reference.html) available; you should try them out to see what works for you!

If you want to reset this back to defaults, simply delete the `cookieconsent.config.js` file from the plugin assets folder.

The Custom CSS box can be left empty, *unless* you want to customise the colours etc.. You can find examples of custom CSS in the [CookieConsent Playground](https://playground.cookieconsent.orestbida.com/) - scroll to the Themes section.

### 4. Optional integrations
This plugin optionally integrates with Google Tag Manager and the WP Consent API. There are additional recommended plugins to enable these features in Wordpress:
* [GTM4WP](https://gtm4wp.com/)
* [WP Consent API](https://wpconsentapi.org/)

To integrate the consent banner with these services, the boilerplate configuration contains two callback functions that trigger: a) when the user first saves their consent preferences, and b) on every consent change.

If you are using Google Tag Manager to load analytics and marketing pixels, there are two `dataLayer.push()` commands in these callback functions that will help with integrating consent signals in your GTM container.

If you are using the WP Consent API to send consent signals to WP Consent API-aware Wordpress plugins (among others: Google Site Kit, WooCommerce, WP Statistics), there are two `updateWPConsent()` commands that will help with integrating consent signals in Wordpress. Note that this integration does *not* enable bi-directional sync of consent signals; the plugin assumes it is the only thing setting consent. 

## Permissions and consent behaviour in 0.3.2

This build supports single-site WordPress only. Multisite activation is blocked and existing network installations remain inactive because the generated files are shared.

Settings require `manage_options`. Downloading a release also requires `update_plugins` and permission to modify files. CSS editing requires `edit_plugins`. JavaScript and consent mode editing additionally require `unfiltered_html`. WordPress file editing restrictions apply.

On each requested install the loader checks the Git blob IDs for both CDN files against GitHub's distribution directory for the selected tag. If GitHub is unavailable or rate-limits verification, the loader stops before replacing either file, even if jsDelivr is available. Retry later. Existing local files continue to work. A mismatch also stops installation. This verifies agreement between sources and still relies on the upstream repository and GitHub. Previously downloaded files are not retroactively verified. Select the release again to verify and reinstall it.

**Upgrading with WP Consent API active** — Check the Consent mode selector above the JavaScript editor. It defaults to opt-in, even if your previous JavaScript specified opt-out. Select the intended mode and click **Save Files**. The loader applies that mode to the WP Consent API and overrides the mode passed to CookieConsent.run before the configuration script runs. Without WP Consent API, your JavaScript controls the mode. Deactivating WP Consent API immediately returns control to the JavaScript configuration. For example, a site using opt-in in the selector and opt-out in JavaScript will switch to opt-out. Review both settings before activating or deactivating the integration and clear cached pages.

### Mapping categories and revisiting consent

Multiple CookieConsent categories can share a WP Consent API destination. The supplied JavaScript writes each mapped decision separately in mapping iteration order. If two decisions differ, the last write determines the stored value and listeners may receive both changes. Test mixed choices. If you need a particular aggregation rule, customise `updateWPConsent()` to calculate a single decision per destination before sending it.

The supplied configuration sends preferences on first consent and changes. Editing mappings alone does not resynchronise returning visitors. To prompt visitors again after a policy change, set a new non-zero CookieConsent [revision](https://cookieconsent.orestbida.com/reference/configuration-reference.html#revision) in your configuration. Updating the library version is a separate operation.

Visitors excluded by display settings keep the site's existing consent handling. For included visitors with missing, unreadable or very short required files the loader skips the banner and requests opt-in from WP Consent API. This does not revoke prior choices or detect browser-side script errors. Exclude these scripts from optimisations that change execution order, and clear page caches after changing settings.
