<?php

class CCLOAD_Regions {
    const OPTION = 'ccload_regions';
    const ROUTE = 'ccload/v1';
    const SOURCES = [
        'off' => 'Disabled — default configuration only',
        'cloudflare' => 'HTTP headers — Cloudflare',
        'cloudfront' => 'HTTP headers — CloudFront',
        'filter' => 'WordPress filter',
        'javascript' => 'JavaScript object',
        'cookie' => 'Cookies',
    ];

    public static function settings() {
        return get_option(self::OPTION, []) + [
            'source' => 'off', 'object' => '', 'country' => '', 'region' => '', 'profiles' => [],
        ];
    }

    public static function register() {
        register_rest_route(self::ROUTE, '/resolve', [
            'methods' => 'POST',
            'callback' => [self::class, 'resolve'],
            // Anonymous visitors only receive a public static asset identifier.
            'permission_callback' => '__return_true',
        ]);
    }

    private static function location($settings, $request) {
        switch ($settings['source']) {
            case 'cloudflare':
                return [$_SERVER['HTTP_CF_IPCOUNTRY'] ?? '', $_SERVER['HTTP_CF_REGION_CODE'] ?? ''];
            case 'cloudfront':
                return [$_SERVER['HTTP_CLOUDFRONT_VIEWER_COUNTRY'] ?? '', $_SERVER['HTTP_CLOUDFRONT_VIEWER_COUNTRY_REGION'] ?? ''];
            case 'filter':
                $value = apply_filters('ccload_location', ['country' => '', 'region' => '']);
                return [$value['country'] ?? '', $value['region'] ?? ''];
            case 'javascript':
                $value = $request->get_json_params();
                return [$value['country'] ?? '', $value['region'] ?? ''];
            case 'cookie':
                return [$_COOKIE[$settings['country']] ?? '', $_COOKIE[$settings['region']] ?? ''];
            default:
                return ['', ''];
        }
    }

    public static function match_profile($profiles, $country, $region) {
        $country = is_string($country) ? strtoupper(trim($country)) : '';
        $region = is_string($region) ? strtoupper(trim($region)) : '';
        if (!preg_match('/^[A-Z]{2}$/D', $country) || in_array($country, ['XX', 'ZZ'], true)) {
            return '';
        }
        if (strpos($region, $country . '-') === 0) {
            $region = substr($region, 3);
        }
        $fallback = '';
        foreach ($profiles as $profile) {
            if (preg_match('/^[A-Z0-9]{1,3}$/D', $region) && in_array("$country-$region", $profile['codes'], true)) {
                return $profile['id'];
            }
            if (in_array($country, $profile['codes'], true)) {
                $fallback = $profile['id'];
            }
        }
        return $fallback;
    }

    public static function path($id) {
        return CCLOAD_ASSETS_DIR . 'cookieconsent.region.' . $id . '.js';
    }

    public static function resolve($request) {
        $settings = self::settings();
        [$country, $region] = self::location($settings, $request);
        $id = self::match_profile($settings['profiles'], $country, $region);
        if (!preg_match('/^[a-f0-9]{64}$/D', $id) || !is_readable(self::path($id))) {
            $id = '';
        }
        $response = new WP_REST_Response(['id' => $id]);
        $response->header('Cache-Control', 'private, no-store, max-age=0');
        return $response;
    }

    public static function enqueue($settings) {
        $data = [
            'endpoint' => rest_url(self::ROUTE . '/resolve'),
            'base' => CCLOAD_ASSETS_URL,
            'fallback' => CCLOAD_ASSETS_URL . 'cookieconsent.config.js?ver=' . filemtime(CCLOAD_ASSETS_DIR . 'cookieconsent.config.js'),
        ];
        if ($settings['source'] === 'javascript') {
            $data['paths'] = array_intersect_key($settings, array_flip(['object', 'country', 'region']));
        }
        wp_enqueue_script('ccload-cookieconsent-config', CCLOAD_ASSETS_URL . 'regions.js',
            ['ccload-cookieconsent-js'], filemtime(CCLOAD_ASSETS_DIR . 'regions.js'), true);
        wp_localize_script('ccload-cookieconsent-config', 'ccloadRegions', $data);
    }
}
