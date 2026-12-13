# Regional configurations · experimental branch

Use a staging site. Back up all generated JavaScript and CSS before replacing this plugin. Files still live inside the plugin directory. After upgrading, reinstall the library and restore your default configuration first.

Open **Settings → CookieConsent → Regional configurations**. Choose one source. Enter a comma-separated list of countries or subdivisions and paste a complete configuration, including the CookieConsent.run call. Save, then repeat for additional profiles. Use the main Configuration JS editor for the default. Disabling selection preserves your profiles.

An exact subdivision such as US-CA wins over US, then the default applies. Use ISO two-letter countries and subdivision codes such as CA, VIC or US-CA. Codes are case-insensitive. Keep the default conservative. All profiles use the same CSS and library. When WP Consent API is active, the original global mode and category mappings still apply to every profile. Keep category identifiers, cookie name, scope and consent revision consistent across configurations. The loader stores no visitor location or previous profile and does not reset consent on travel.

## Choose one source

- **Cloudflare** reads CF-IPCountry and CF-Region-Code. Enable [Add visitor location headers](https://developers.cloudflare.com/rules/transform/managed-transforms/reference/) for subdivision data.
- **CloudFront** reads CloudFront-Viewer-Country and CloudFront-Viewer-Country-Region. Include both in the [origin request policy](https://docs.aws.amazon.com/AmazonCloudFront/latest/DeveloperGuide/adding-cloudfront-headers.html) and allow POST for the selector.
- **Cookies** reads an existing country cookie and optional subdivision cookie by name. Use simple names such as geo_country and geo_region. Cookies must reach the same-origin REST route, including its path. HttpOnly is fine. The loader creates no location cookies.
- **JavaScript object** reads a named global and relative dot paths. For window.visitor.geo.country and window.visitor.geo.subdivision enter visitor, geo.country and geo.subdivision. The object must be available within 500 ms of the loader starting. Only the two validated codes are sent, never the full object. This happens after the initial PHP page request.
- **WordPress filter** runs during the public REST request. For a staging test select this source and add the following to a test plugin. It affects every request using that source. Remove it after testing.

```php
add_filter('ccload_location', static function ($location) {
    return ['country' => 'US', 'region' => 'CA'];
});
```

## Caching and trust

With a source and at least one profile enabled, the shared loader POSTs to /wp-json/ccload/v1/resolve (or the WordPress equivalent). The response contains only the public asset hash or an empty ID. Keep the route same-origin, uncached, and accessible to anonymous visitors. The loader falls back to the default on a failed lookup, a 2.5 second request timeout or a regional script load error. A syntax error inside downloaded JS is not a load error. Exclude the loader and CookieConsent scripts from reordering or delay. Purge HTML caches after settings or default asset changes, and bypass shared HTML caching for role-specific previews.

For header sources, restrict origin traffic to your trusted proxy and ensure it overwrites or strips client-supplied location headers. Treat all sources as presentation hints, never access controls. All profile scripts are public. JavaScript and cookie values are visitor-controlled. Location codes are not proof of residence. The plugin does not add a geolocation service.
