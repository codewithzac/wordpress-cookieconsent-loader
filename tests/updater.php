<?php
defined('CCLOAD_TEST_SITE') || exit;
$updater = new CCLOAD_GitHub_Updater(['repo_url' => 'https://api.github.com/repos/orestbida/cookieconsent', 'assets_dir' => CCLOAD_ASSETS_DIR]);
$library = ['cookieconsent.umd.js' => 'window.CookieConsent = {};', 'cookieconsent.css' => '.cc{color:red}'];
$mock = static function ($pre, $args, $url) use (&$library) {
    $entries = [];
    foreach ($library as $name => $body) {
        $entries[] = ['name' => $name, 'type' => 'file', 'sha' => sha1('blob ' . strlen($body) . "\0" . $body)];
    }
    return ['response' => ['code' => 200], 'body' => $library[basename($url)] ?? wp_json_encode($entries)];
};
set_transient('ccload_github_releases', [['tag_name' => 'v3.3.1'], ['tag_name' => 'v3.2.0']], 300);
add_filter('pre_http_request', $mock, 10, 3);
$block = static function ($value, $old) { return $old; };
$version_key = 'ccload_cookieconsent_version';
$manifest_key = CCLOAD_GitHub_Updater::MANIFEST;
$time_key = 'ccload_cookieconsent_last_updated';
delete_option($version_key);
add_filter('pre_update_option_' . $version_key, $block, 10, 2);
check_storage(is_wp_error($updater->download_files('v3.2.0')) && !get_option($manifest_key) && !get_option($time_key)
    && !file_exists(CCLOAD_ASSETS_DIR . 'cookieconsent.umd.js') && !file_exists(CCLOAD_ASSETS_DIR . 'cookieconsent.css'), 'failed initial install cleans files and metadata');
remove_filter('pre_update_option_' . $version_key, $block, 10);
check_storage($updater->download_files('v3.2.0') === true && CCLOAD_GitHub_Updater::verify_library() === '', 'install and verify library');
check_storage($updater->download_files('v3.2.0') === true, 'same release reinstall');
update_option('ccload_preferred_version', 'v3.3.1');
$manifest = get_option($manifest_key);
$library = array_map(static function ($body) { return $body . ' /* changed */'; }, $library);
foreach ([$manifest_key, $time_key, $version_key] as $key) {
    update_option($time_key, 123);
    add_filter('pre_update_option_' . $key, $block, 10, 2);
    $result = $updater->download_files('v3.3.1');
    remove_filter('pre_update_option_' . $key, $block, 10);
    check_storage(is_wp_error($result) && get_option($manifest_key) === $manifest &&
        get_option($version_key) === 'v3.2.0' && (int) get_option($time_key) === 123 &&
        get_option('ccload_preferred_version') === 'v3.3.1' && CCLOAD_GitHub_Updater::verify_library() === '', 'restore both files and options after failed ' . $key);
}
file_put_contents(CCLOAD_ASSETS_DIR . 'cookieconsent.css', 'changed');
check_storage(CCLOAD_GitHub_Updater::verify_library() !== '', 'manual check catches changed CSS');
check_storage($updater->download_files('v3.3.1') === true && get_option($version_key) === 'v3.3.1' &&
    !get_option('ccload_preferred_version') && CCLOAD_GitHub_Updater::verify_library() === '', 'successful update after rollback');
remove_filter('pre_http_request', $mock, 10);
