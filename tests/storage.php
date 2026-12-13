<?php
// Run only inside an isolated WordPress Playground database.
if (!defined('CCLOAD_TEST_SITE')) {
    exit;
}
require '/wordpress/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';
wp_set_current_user(1);
function check_storage($result, $message) {
    file_put_contents('/out/report', ($result ? 'PASS ' : 'FAIL ') . $message . "\n", FILE_APPEND);
    if (!$result) {
        throw new RuntimeException($message);
    }
}
$plugin = 'cookieconsent-loader/cookieconsent-loader.php';
$dir = WP_PLUGIN_DIR . '/cookieconsent-loader/assets/';
$js = "CookieConsent.run({mode:'opt-in'});";
$css = 'body {color: green;}';
$regional = 'CookieConsent.run({language: {}});';
$hash = hash('sha256', $regional);
file_put_contents($dir . 'cookieconsent.config.js', $js);
file_put_contents($dir . 'cookieconsent.custom.css', $css);
file_put_contents($dir . 'cookieconsent.region.' . $hash . '.js', $regional);
update_option('ccload_regions', ['source' => 'cloudflare', 'profiles' => [['id' => $hash, 'codes' => ['AU']]]]);
update_option('ccload_consent_mode', 'opt-out');
update_option('ccload_cookieconsent_version', 'v3.1.0');
update_option('ccload_wp_consent_api_mapping', ['analytics' => 'statistics', 'extra' => 'statistics']);
update_option('ccload_display_for_roles', ['mode' => 'roles', 'roles' => ['administrator']]);
if (defined('CCLOAD_TEST_CAPTURE')) {
    require_once WP_PLUGIN_DIR . '/cookieconsent-loader/includes/class-legacy.php';
    update_option('ccload_pending_upgrade', CCLOAD_Legacy::capture($dir), false);
    foreach (glob($dir . 'cookieconsent.*') as $path) {
        if (strpos($path, '.dist.') === false) {
            unlink($path);
        }
    }
}
check_storage(!is_wp_error(activate_plugin($plugin)), 'activation');
CCLOAD_Backup::migrate();
$state = CCLOAD_Storage::read();
check_storage($state['js'] === $js && $state['css'] === $css && !isset($state['mode']), 'legacy migration');
check_storage($state['regions']['profiles'][0]['js'] === $regional, 'regional migration');
check_storage(strpos(CCLOAD_ASSETS_DIR, wp_get_upload_dir()['basedir']) === 0, 'uploads');
$backup = json_decode(wp_json_encode(CCLOAD_Backup::export()), true);
check_storage(count($backup['mapping']) === 2 && $backup['library'] === 'v3.1.0', 'mappings and version');
check_storage(CCLOAD_Storage::save(['css' => '', 'js' => $js . ' // changed']) === '', 'save');
$legacy = $backup;
$legacy['configuration']['mode'] = 'opt-out';
unset($legacy['configuration']['gpc'], $legacy['configuration']['php_fallback']);
$custom = $backup;
$custom['configuration']['gpc']['enabled'] = true;
$custom['configuration']['gpc']['categories']['preferences'] = 'unchanged';
check_storage(CCLOAD_Backup::restore($custom) === '' && CCLOAD_Backup::export() === $custom, 'GPC round trip');
$custom['configuration']['gpc']['categories']['functional'] = 'yes';
check_storage(CCLOAD_Backup::restore($custom) !== '', 'invalid GPC value');
check_storage(CCLOAD_Backup::restore($legacy) === '' && CCLOAD_Backup::export() === $backup, 'legacy GPC defaults');
CCLOAD_Storage::save(['css' => '']);
$bad = $backup;
$bad['configuration']['regions']['profiles'][0]['codes'] = ['../invalid'];
check_storage(CCLOAD_Backup::restore($bad) !== '' && CCLOAD_Storage::read()['css'] === '', 'reject invalid profile');
check_storage(CCLOAD_Backup::restore($backup) === '', 'restore');
check_storage(CCLOAD_Backup::export() === $backup, 'exact round trip');
foreach ([CCLOAD_Storage::name('js'), CCLOAD_Storage::name('css'), 'cookieconsent.region.' . $hash . '.js'] as $file) {
    unlink(CCLOAD_ASSETS_DIR . $file);
}
check_storage(CCLOAD_Storage::recover() && file_get_contents(CCLOAD_ASSETS_DIR . CCLOAD_Storage::name('js')) === $js &&
    file_get_contents(CCLOAD_Regions::path($hash)) === $regional && file_get_contents(CCLOAD_ASSETS_DIR . CCLOAD_Storage::name('css')) === $css, 'regenerate all');
file_put_contents(CCLOAD_Regions::path($hash), 'corrupt');
check_storage(CCLOAD_Storage::recover(true) && file_get_contents(CCLOAD_Regions::path($hash)) === $regional, 'repair corrupt asset');
check_storage(!isset(wp_load_alloptions()[CCLOAD_Storage::KEY]), 'no autoload');
$regions = CCLOAD_Regions::settings();
$revision = hash('sha256', serialize($regions));
$input = [
    'revision' => $revision, 'profile_action' => 'save', 'profile_id' => '',
    'profile' => ['name' => 'California', 'codes' => 'US-CA', 'js' => $js, 'enabled' => '1'],
];
check_storage(CCLOAD_Region_Editor::save($input) === '', 'create named profile');
check_storage(CCLOAD_Region_Editor::save($input) !== '', 'reject stale edit');
$regions = CCLOAD_Regions::settings();
$input['revision'] = hash('sha256', serialize($regions));
check_storage(CCLOAD_Region_Editor::save($input) !== '', 'reject duplicate code');
$input['profile_id'] = $regions['profiles'][1]['uuid'];
unset($input['profile']['enabled']);
check_storage(CCLOAD_Region_Editor::save($input) === '', 'disable profile');
$disabled = CCLOAD_Regions::settings();
check_storage($disabled['profiles'][1]['uuid'] === $input['profile_id'] &&
    CCLOAD_Regions::match_profile($disabled['profiles'], 'US', 'CA') === '', 'disabled match and stable ID');
$named = CCLOAD_Backup::export();
check_storage(CCLOAD_Backup::restore($named) === '' && CCLOAD_Backup::export() === $named, 'profile metadata round trip');
$input['revision'] = hash('sha256', serialize($disabled));
$input['profile_action'] = 'delete';
check_storage(CCLOAD_Region_Editor::save($input) !== '', 'require confirmation');
$input['confirm_delete'] = '1';
check_storage(CCLOAD_Region_Editor::save($input) === '' && CCLOAD_Regions::settings() === $state['regions'], 'delete selected profile');
require_once ABSPATH . 'wp-admin/includes/admin.php';
$admin = new CCLOAD_Admin_Page();
$admin->register_settings();
delete_option('ccload_display_for_roles');
delete_option('ccload_wp_consent_api_mapping');
$clean = CCLOAD_Backup::export();
check_storage(CCLOAD_Backup::restore($clean) === '', 'restore registered defaults with no stored option');
check_storage(CCLOAD_Backup::restore($backup) === '', 'restore assigned roles and mappings');
$forged = $backup;
$forged['configuration']['regions']['profiles'][0]['enabled'] = 'false';
check_storage(CCLOAD_Backup::restore($forged) !== '' && CCLOAD_Storage::read() === $state, 'reject invalid enabled flag');
$unsafe = $state['regions'];
$unsafe['regions_complete'] = 1;
$unsafe['source'] = 'javascript';
$unsafe['object'] = 'visitor';
$unsafe['country'] = 'geo.constructor';
check_storage(is_string(CCLOAD_Region_Editor::validate($unsafe)), 'reject unsafe property path');
$_GET['tab'] = 'default';
update_user_option(1, 'syntax_highlighting', 'false', true);
$admin->enqueue_admin_assets('settings_page_ccload-admin');
ob_start();
$admin->render_admin_page();
$html = ob_get_clean();
check_storage(!wp_script_is('code-editor', 'enqueued') && strpos($html, 'data-editor') !== false, 'plain editor fallback');
$limited = wp_create_user('settings_only', wp_generate_password());
$user = new WP_User($limited);
$user->add_cap('manage_options');
wp_set_current_user($limited);
ob_start();
$admin->render_admin_page();
$readonly = ob_get_clean();
check_storage(strpos($readonly, 'readonly=') !== false && strpos($readonly, 'ccload_nonce') === false &&
    strpos($readonly, 'tab=backup') === false, 'settings-only user cannot edit code or see backups');
wp_set_current_user(1);
check_storage(!CCLOAD_WP_Consent_API::supports_gpc(), '3.1 does not support GPC');
update_option('ccload_cookieconsent_version', 'v3.2.0');
check_storage(CCLOAD_WP_Consent_API::supports_gpc(), '3.2 supports GPC');
$_GET['tab'] = 'integrations';
ob_start();
$admin->render_admin_page();
$integration_html = ob_get_clean();
check_storage(substr_count($integration_html, 'name="gpc[') === 5 && strpos($integration_html, 'ccload_gpc_nonce') !== false, 'GPC controls');
$_POST = ['ccload_gpc_nonce' => wp_create_nonce('ccload_gpc'), 'gpc_enabled' => '1', 'gpc' => $state['gpc']['categories']];
$_REQUEST['ccload_gpc_nonce'] = $_POST['ccload_gpc_nonce'];
$admin->handle_form_submission();
check_storage(CCLOAD_Storage::read()['gpc']['enabled'], 'GPC settings save');
$api = new CCLOAD_WP_Consent_API();
$gpc = CCLOAD_Storage::read()['gpc'];
$gpc['categories']['marketing'] = 'unchanged';
ob_start();
$api->render_gpc($gpc);
$notice = ob_get_clean();
check_storage(strpos($notice, 'Statistics (Anonymous), Functional, Preferences</p>') !== false, 'warn only for written unmapped categories');
check_storage(strpos($integration_html, 'Unmapped GPC categories') === false, 'no warning with sync off');
define('WP_CONSENT_API_URL', 'https://example.org/custom/plugins/wp-consent-api/');
$protected = apply_filters('autoptimize_filter_js_dontmove', ['existing']);
check_storage(in_array('existing', $protected, true) && in_array('custom/plugins/wp-consent-api/', $protected, true) &&
    in_array('ccloadConsent', $protected, true) && apply_filters('autoptimize_filter_js_dontmove', $protected) === $protected, 'preserve Autoptimize exclusions');
check_storage(in_array('custom/plugins/wp-consent-api/', apply_filters('autoptimize_filter_js_consider_minified', false), true), 'Autoptimize false default');
foreach (['litespeed_optimize_js_excludes', 'litespeed_optm_js_defer_exc', 'litespeed_optm_gm_js_exc',
    'perfmatters_defer_js_exclusions', 'perfmatters_delay_js_exclusions'] as $hook) {
    $items = apply_filters($hook, ['existing']);
    check_storage(in_array('ccloadRegions', $items, true) && in_array('custom/plugins/wp-consent-api/', $items, true) &&
        $items === apply_filters($hook, $items) && $items[0] === 'existing', $hook);
}
foreach (['rocket_exclude_js', 'rocket_exclude_defer_js', 'rocket_delay_js_exclusions'] as $hook) {
    $pattern = '#' . implode('|', apply_filters($hook, [])) . '#';
    check_storage(preg_match($pattern, CCLOAD_STATIC_URL . 'consent.js') && preg_match($pattern, WP_CONSENT_API_URL . 'assets/js/wp-consent-api.js')
        && !preg_match($pattern, '/assets/other.js'), $hook);
}
check_storage(in_array('ccloadConsent', apply_filters('rocket_defer_inline_exclusions', 'one|two'), true), 'Rocket pipe list');
foreach (['sgo_js_async_exclude', 'sgo_js_minify_exclude', 'sgo_javascript_combine_exclude'] as $hook) {
    $items = apply_filters($hook, []);
    check_storage(in_array('wp-consent-api', $items, true) && in_array('ccload-cookieconsent-config', $items, true), $hook);
}
check_storage(in_array('ccloadConsent', apply_filters('sgo_javascript_combine_excluded_inline_content', []), true), 'SG inline');
define('LSCWP_V', 'test');
ob_start();
CCLOAD_Optimization::diagnostics();
$report = ob_get_clean();
check_storage(strpos($report, 'LiteSpeed Cache test') !== false && strpos($report, '3 of 3') !== false && strpos($report, 'WP Rocket') === false, 'detected plugins and registered filters');
update_option('ccload_cookieconsent_version', 'v3.1.0');
unset($_POST['gpc_enabled']);
$admin->handle_form_submission();
check_storage(CCLOAD_Storage::read()['gpc']['enabled'], 'downgrade preserves GPC');
$_POST = [];
CCLOAD_Storage::save(['gpc' => $state['gpc']]);
$_GET['tab'] = 'diagnostics';
ob_start();
$admin->render_admin_page();
check_storage(strpos(ob_get_clean(), 'ccload_preview_nonce') !== false, 'diagnostics form');
require __DIR__ . '/locations.php';
require __DIR__ . '/updater.php';
$bridge = new CCLOAD_WP_Consent_API();
$bridge->init(new CCLOAD_Assets());
check_storage($bridge->set_consent_type('optout') === 'optin' && $bridge->wait_for_mode(false), 'initial PHP mode and wait with working assets');
check_storage(strpos($integration_html, 'name="php_fallback"') !== false, 'fallback selector');
$_REQUEST['ccload_fallback_nonce'] = wp_create_nonce('ccload_fallback');
$_POST = ['ccload_fallback_nonce' => $_REQUEST['ccload_fallback_nonce'], 'php_fallback' => 'optout'];
$admin->handle_form_submission();
check_storage($bridge->set_consent_type('optin') === 'optout' && $bridge->wait_for_mode(false), 'opt-out fallback with wait');
$_POST['php_fallback'] = 'invalid';
$admin->handle_form_submission();
$_POST = [];
check_storage(CCLOAD_Storage::read()['php_fallback'] === 'optout', 'invalid setting ignored');
$snapshot = CCLOAD_Backup::export();
$invalid = $snapshot;
$invalid['configuration']['php_fallback'] = null;
check_storage(CCLOAD_Backup::restore($invalid) !== '', 'invalid fallback backup rejected');
check_storage(CCLOAD_Backup::restore($legacy) === '' && $bridge->set_consent_type('optout') === 'optin', 'legacy override ignored');
check_storage(CCLOAD_Backup::restore($snapshot) === '' && $bridge->set_consent_type('optin') === 'optout', 'fallback round trip');
unlink(CCLOAD_ASSETS_DIR . 'cookieconsent.css');
check_storage($bridge->set_consent_type('optout') === 'optin', 'missing assets force opt-in');
CCLOAD_Storage::save(['php_fallback' => 'optin']);
wp_set_current_user(0);
check_storage($bridge->set_consent_type('optout') === 'optout' && !$bridge->wait_for_mode(false) && $bridge->wait_for_mode(true), 'excluded visitors keep existing filters');
wp_set_current_user(1);
deactivate_plugins($plugin);
check_storage(!is_plugin_active($plugin) && CCLOAD_Storage::read() === $state, 'deactivate preserves state');
