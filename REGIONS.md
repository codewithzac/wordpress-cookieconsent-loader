# Regional configurations

Use a staging site. Back up all generated JavaScript and CSS before replacing this plugin. Use the [pre-upgrade capture procedure](README.md) before replacing a 0.3.x build.

> **Check your fallback policy.** Visitors can receive the default configuration when location data is missing, the resolver times out or a regional file fails to load. Check that the default consent mode and GPC settings are appropriate for visitors whose location is unknown.

Save **Default configuration** first. In **Regional profiles**, select **Add profile** to start with the default script, or **Duplicate** to start from another profile. Give it a name and a comma-separated list of locations. Keep the CookieConsent.run call. Save, then choose a source under **Geolocation**. A disabled profile retains its assigned values but cannot match. Disabling the source turns off the lookup and keeps all profiles.

**Edit** preserves the profile identifier even when the script changes. Duplicates receive a new ID and start without assigned locations. Confirm deletion inside the profile editor. If two tabs edit regional settings, reload the stale one before saving again.

## Match the values your service returns

Enter comma-separated names or codes. Matching ignores case and surrounding whitespace. Internal spaces, accents and hyphens matter. Repeated values in one profile are collapsed. A value assigned to another profile is rejected, even if that profile is disabled.

For a visitor with country `AU` and region `Victoria`, the loader tries `AU-Victoria`, then `Victoria`, then `AU`, then the default. It does not infer `VIC`. Already-qualified values such as `US-CA` also work.

**Check ambiguous values.** A bare `CA` can match a Canadian country code or a California subdivision code. Use `US-CA` for California if the service supplies `US` and `CA`. If it supplies `US` and `California`, use `US-California` or `California`. Verify the intended audience with your own service.

Keep the default conservative. All profiles use the same CSS and library. Set the consent mode in each script. WP Consent API follows the loaded configuration in the browser. Category mappings remain shared. Keep category identifiers, cookie name, scope and consent revision consistent across configurations. The loader stores no visitor location or previous profile and does not reset consent on travel.

## Choose one source

- **Cloudflare** reads CF-IPCountry and CF-Region-Code. Enable [Add visitor location headers](https://developers.cloudflare.com/rules/transform/managed-transforms/reference/) for subdivision data.
- **CloudFront** reads CloudFront-Viewer-Country and CloudFront-Viewer-Country-Region. Include both in the [origin request policy](https://docs.aws.amazon.com/AmazonCloudFront/latest/DeveloperGuide/adding-cloudfront-headers.html) and allow POST for the selector.
- **Cookies** reads an existing country cookie and optional subdivision cookie by name. Use simple names such as geo_country and geo_region. Cookies must reach the same-origin REST route, including its path. HttpOnly is fine. The loader creates no location cookies.
- **JavaScript object** reads a named global and relative dot paths. For window.visitor.geo.country and window.visitor.geo.subdivision enter visitor, geo.country and geo.subdivision. The object must be available within 500 ms of the loader starting. Only the two configured location values are sent, never the full object. This happens after the initial PHP page request.
- **WordPress filter** runs during the public REST request. For a staging test select this source and add the following to a test plugin. It affects every request using that source. Remove it after testing.

```php
add_filter('ccload_location', static function ($location) {
    return ['country' => 'US', 'region' => 'CA'];
});
```

## Caching and trust

With a source and at least one profile enabled, the shared loader POSTs to /wp-json/ccload/v1/resolve (or the WordPress equivalent). The response contains only the public asset hash or an empty ID. Keep the route same-origin, uncached, and accessible to anonymous visitors. The loader falls back to the default on a failed lookup, a 2.5 second request timeout or a regional script load error. A syntax error inside downloaded JS is not a load error. Exclude the loader and CookieConsent scripts from reordering or delay. Purge HTML caches after settings or default asset changes, and bypass shared HTML caching for role-specific previews.

For header sources, restrict origin traffic to your trusted proxy and ensure it overwrites or strips client-supplied location headers. Treat all sources as presentation hints, never access controls. All profile scripts are public. JavaScript and cookie values are visitor-controlled. Location values are not proof of residence. The plugin does not add a geolocation service.
