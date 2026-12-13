<?php
defined('CCLOAD_TEST_SITE') || exit;
$states = 'California, Colorado, Connecticut, Delaware, Florida, Indiana, Iowa, Kentucky, Maryland, Minnesota, Montana, Nebraska, New Hampshire, New Jersey, Oregon, Rhode Island, Tennessee, Texas, Utah, Virginia';
$rules = [
    'source' => 'cloudflare', 'regions_complete' => 1,
    'profiles' => [
        ['codes' => 'AU, US, New Zealand', 'js' => 'CookieConsent.run({}); // country'],
        ['codes' => $states . ', California, new hampshire, ', 'js' => 'CookieConsent.run({}); // states'],
        ['codes' => 'Victoria, São Paulo, Côte-d’Or, 01', 'js' => 'CookieConsent.run({}); // names'],
        ['codes' => 'AU-Victoria, US-CA', 'js' => 'CookieConsent.run({}); // qualified'],
    ],
];
$tested = CCLOAD_Region_Editor::validate($rules);
check_storage(is_array($tested) && count($tested['profiles'][1]['codes']) === 20, '20 names and local duplicate removal');
$rules['profiles'][0]['codes'] .= ', SÃO PAULO';
check_storage(is_string(CCLOAD_Region_Editor::validate($rules)), 'duplicate across profiles');
$p = $tested['profiles'];
$namesOnly = array_slice($p, 0, 3);
check_storage(CCLOAD_Regions::match_profile($namesOnly, 'AU', ' Victoria ') === $p[2]['id'], 'Melbourne bare name outranks country');
check_storage(CCLOAD_Regions::match_profile($namesOnly, 'AU', 'VIC') === $p[0]['id'], 'no name conversion');
check_storage(CCLOAD_Regions::match_profile($p, 'AU', 'au-victoria') === $p[3]['id'], 'already qualified');
check_storage(CCLOAD_Regions::match_profile($p, ' new ZEALAND ', '') === $p[0]['id'], 'full country name');
check_storage(CCLOAD_Regions::match_profile($p, 'BR', 'SÃO PAULO') === $p[2]['id'] && CCLOAD_Regions::match_profile($p, 'BR', 'Sao Paulo') === '', 'Unicode case and accent preservation');
check_storage(CCLOAD_Regions::match_profile($p, 'FR', 'CÔTE-D’OR') === $p[2]['id'], 'hyphens and apostrophes');
check_storage(CCLOAD_Regions::match_profile($p, 'US', 'New  Hampshire') === $p[0]['id'], 'internal spaces preserved');
$fixture = [];
$callback = static function () use (&$fixture) { return $fixture; };
add_filter('ccload_location', $callback);
foreach (['cloudflare', 'cloudfront', 'filter', 'cookie', 'javascript'] as $source) {
    $tested['source'] = $source;
    $tested['country'] = 'test_country';
    $tested['region'] = 'test_region';
    $tested['object'] = 'visitor';
    check_storage(CCLOAD_Storage::save(['regions' => $tested]) === '', 'configure ' . $source);
    $cases = [['AU', 'Victoria', 3], ['New Zealand', '', 0], ['US', 'CA', 3], ['UK', 'Unknown', null]];
    foreach (explode(', ', $states) as $name) {
        $cases[] = ['US', strtolower($name), 1];
    }
    foreach ($cases as [$country, $region, $expected]) {
        $_SERVER['HTTP_CF_IPCOUNTRY'] = $_SERVER['HTTP_CLOUDFRONT_VIEWER_COUNTRY'] = $_COOKIE['test_country'] = $country;
        $_SERVER['HTTP_CF_REGION_CODE'] = $_SERVER['HTTP_CLOUDFRONT_VIEWER_COUNTRY_REGION'] = $_COOKIE['test_region'] = $region;
        $fixture = compact('country', 'region');
        $request = new WP_REST_Request('POST', '/ccload/v1/resolve');
        $request->set_header('Content-Type', 'application/json');
        $request->set_body(wp_json_encode($fixture));
        $response = CCLOAD_Regions::resolve($request);
        if ($response->get_data()['id'] !== ($p[$expected]['id'] ?? '')) {
            check_storage(false, "$source $country $region");
        }
    }
    check_storage(true, "$source resolution");
}
remove_filter('ccload_location', $callback);
$tested['source'] = 'cloudflare';
CCLOAD_Storage::save(['regions' => $tested]);
$_SERVER['HTTP_CF_IPCOUNTRY'] = 'AU';
$_SERVER['HTTP_CF_REGION_CODE'] = 'Victoria';
$preview = new WP_REST_Request('POST', '/ccload/v1/resolve');
$preview->set_body_params(['ccload_preview' => true, 'simulate_location' => true, 'country' => 'US', 'region' => 'California']);
wp_set_current_user(0);
check_storage(CCLOAD_Regions::resolve($preview)->get_data() === ['id' => $p[3]['id']], 'anonymous preview ignored and metadata private');
wp_set_current_user(1);
$result = CCLOAD_Regions::resolve($preview)->get_data();
check_storage($result['id'] === $p[1]['id'] && $result['details'][2] === 'California', 'admin location simulation');
check_storage(CCLOAD_Backup::restore($backup) === '', 'restore settings after matching checks');
