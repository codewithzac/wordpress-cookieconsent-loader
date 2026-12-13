<?php
defined('ABSPATH') || exit;

final class CCLOAD_Optimization {
    private const INLINE_MARKERS = ['ccloadRegions', 'ccloadConsent', 'ccload_consent_api_mapping', 'var consent_api ='];
    private const HANDLES = ['ccload-cookieconsent-js', 'ccload-cookieconsent-config', 'ccload-consent', 'ccload-diagnostics', 'wp-consent-api'];

    // Each filter consumes a different kind of exclusion list.
    private const PLUGINS = [
        'Autoptimize' => ['AUTOPTIMIZE_PLUGIN_VERSION', [
            'autoptimize_filter_js_dontmove' => 'scripts',
            'autoptimize_filter_js_consider_minified' => 'paths',
        ]],
        'LiteSpeed Cache' => ['LSCWP_V', [
            'litespeed_optimize_js_excludes' => 'scripts',
            'litespeed_optm_js_defer_exc' => 'scripts',
            'litespeed_optm_gm_js_exc' => 'scripts',
        ]],
        'WP Rocket' => ['WP_ROCKET_VERSION', [
            'rocket_exclude_js' => 'patterns',
            'rocket_exclude_defer_js' => 'patterns',
            'rocket_delay_js_exclusions' => 'delay_patterns',
            'rocket_excluded_inline_js_content' => 'inline',
            'rocket_defer_inline_exclusions' => 'inline',
        ]],
        'Perfmatters' => ['PERFMATTERS_VERSION', [
            'perfmatters_defer_js_exclusions' => 'scripts',
            'perfmatters_delay_js_exclusions' => 'scripts',
            'perfmatters_minify_js_exclusions' => 'paths',
        ]],
        'SiteGround Speed Optimizer' => ['SiteGround_Optimizer\\VERSION', [
            'sgo_js_minify_exclude' => 'handles',
            'sgo_js_async_exclude' => 'handles',
            'sgo_javascript_combine_exclude' => 'handles',
            'sgo_javascript_combine_excluded_inline_content' => 'inline',
            'sgo_javascript_combine_excluded_internal_paths' => 'paths',
            'sgo_javascript_combine_excluded_external_paths' => 'paths',
        ]],
    ];

    public static function register() {
        foreach (self::PLUGINS as [, $hooks]) {
            foreach ($hooks as $hook => $type) {
                add_filter($hook, [self::class, 'exclude'], 20);
            }
        }
    }

    private static function paths() {
        $urls = [CCLOAD_STATIC_URL, CCLOAD_ASSETS_URL];
        if (defined('WP_CONSENT_API_URL')) {
            $urls[] = WP_CONSENT_API_URL;
        }
        $paths = [];
        foreach ($urls as $url) {
            $path = trim((string) wp_parse_url($url, PHP_URL_PATH), '/');
            if ($path !== '') {
                $paths[] = $path . '/';
            }
        }
        return $paths;
    }

    private static function entries($type) {
        switch ($type) {
            case 'handles':
                return self::HANDLES;
            case 'inline':
                return self::INLINE_MARKERS;
            case 'paths':
                return self::paths();
            case 'scripts':
                return array_merge(self::paths(), self::INLINE_MARKERS);
            case 'patterns':
            case 'delay_patterns':
                // Rocket supplies the regex delimiters and escapes # itself.
                $patterns = array_map('preg_quote', self::paths());
                if ($type === 'delay_patterns') {
                    // Delay JS also escapes literal plus signs.
                    return array_merge(str_replace('\\+', '+', $patterns), self::INLINE_MARKERS);
                }
                return $patterns;
        }
        return [];
    }

    public static function exclude($existing) {
        $hook = current_filter();
        if ($hook === 'rocket_defer_inline_exclusions' && is_string($existing)) {
            $existing = $existing === '' ? [] : explode('|', $existing);
        }
        if ($hook === 'autoptimize_filter_js_consider_minified' && $existing === false) {
            $existing = [];
        }
        if (!is_array($existing)) {
            return $existing;
        }
        foreach (self::PLUGINS as [, $hooks]) {
            if (isset($hooks[$hook])) {
                foreach (self::entries($hooks[$hook]) as $entry) {
                    if (!in_array($entry, $existing, true)) {
                        $existing[] = $entry;
                    }
                }
                break;
            }
        }
        return $existing;
    }

    public static function diagnostics() {
        echo '<h2>JavaScript optimisation</h2>';
        $found = false;
        foreach (self::PLUGINS as $name => [$constant, $hooks]) {
            if (!defined($constant)) {
                continue;
            }
            $found = true;
            $registered = 0;
            $lines = [];
            foreach ($hooks as $hook => $type) {
                $active = has_filter($hook, [self::class, 'exclude']) !== false;
                $registered += (int) $active;
                $lines[] = '<li><code>' . esc_html($hook) . '</code> — ' .
                    ($active ? esc_html(implode(', ', self::entries($type))) : 'Filter missing') . '</li>';
            }
            echo '<details><summary>' . esc_html($name . ' ' . constant($constant)) . ' — ' .
                (int) $registered . ' of ' . count($hooks) . ' exclusion filters registered</summary><ul>' .
                implode('', $lines) . '</ul></details>';
        }
        echo $found ? '<p>Registration does not confirm that an optimiser used the exclusions. Check a logged-out page after clearing caches.</p>'
            : '<p>No supported JavaScript optimisation plugins detected.</p>';
    }
}
