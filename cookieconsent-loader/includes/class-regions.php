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
        return CCLOAD_Storage::read()['regions'];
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
                return wp_unslash([$_SERVER['HTTP_CF_IPCOUNTRY'] ?? '', $_SERVER['HTTP_CF_REGION_CODE'] ?? '']);
            case 'cloudfront':
                return wp_unslash([$_SERVER['HTTP_CLOUDFRONT_VIEWER_COUNTRY'] ?? '', $_SERVER['HTTP_CLOUDFRONT_VIEWER_COUNTRY_REGION'] ?? '']);
            case 'filter':
                $value = apply_filters('ccload_location', ['country' => '', 'region' => '']);
                return [$value['country'] ?? '', $value['region'] ?? ''];
            case 'javascript':
                $value = $request->get_json_params();
                return [$value['country'] ?? '', $value['region'] ?? ''];
            case 'cookie':
                return wp_unslash([$_COOKIE[$settings['country']] ?? '', $_COOKIE[$settings['region']] ?? '']);
            default:
                return ['', ''];
        }
    }

    // Commas separate values in the editor. Location text never forms an asset path.
    public static function location_value($value) {
        if (!is_string($value) && !is_int($value)) {
            return '';
        }
        $value = preg_replace('/^\s+|\s+$/u', '', (string) $value);
        if ($value === null || strlen($value) > 1024 || preg_match('/[,\p{Cc}<>]|(?:^|[\\\\\/])\.\.(?:[\\\\\/]|$)/u', $value)) {
            return '';
        }
        return $value;
    }

    // Unicode-aware literal matching, including hosts without mbstring.
    public static function contains($values, $needle) {
        $pattern = '~\\A' . preg_quote($needle, '~') . '\\z~iu';
        foreach ($values as $value) {
            if (preg_match($pattern, $value)) {
                return true;
            }
        }
        return false;
    }

    public static function match_profile($profiles, $country, $region) {
        $country = self::location_value($country);
        $region = self::location_value($region);
        $candidates = [];
        if ($country !== '' && $region !== '' && !preg_match('~^' . preg_quote($country, '~') . '-~iu', $region)) {
            $candidates[] = $country . '-' . $region;
        }
        $candidates[] = $region;
        $candidates[] = $country;
        foreach ($candidates as $value) {
            if ($value === '') {
                continue;
            }
            foreach ($profiles as $profile) {
                if (($profile['enabled'] ?? true) && self::contains($profile['codes'], $value)) {
                    return $profile['id'];
                }
            }
        }
        return '';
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
            'fallback' => CCLOAD_ASSETS_URL . CCLOAD_Storage::name('js'),
        ];
        if ($settings['source'] === 'javascript') {
            $data['paths'] = array_intersect_key($settings, array_flip(['object', 'country', 'region']));
        }
        wp_enqueue_script('ccload-cookieconsent-config', CCLOAD_STATIC_URL . 'regions.js',
            ['ccload-cookieconsent-js'], filemtime(CCLOAD_STATIC_DIR . 'regions.js'), true);
        wp_localize_script('ccload-cookieconsent-config', 'ccloadRegions', $data);
    }
}
