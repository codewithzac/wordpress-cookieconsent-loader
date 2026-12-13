<?php
/**
 * Plugin Name: CookieConsent Loader — pre-upgrade capture
 * Description: Use Tools → CookieConsent backup before replacing CookieConsent Loader 0.3.x.
 * Version: 1.0
 */
defined('ABSPATH') || exit;

add_action('admin_menu', function () {
    add_management_page('CookieConsent backup', 'CookieConsent backup', 'edit_plugins', 'ccload-backup', function () {
        if (is_multisite() || !current_user_can('manage_options') || !current_user_can('edit_plugins') || !current_user_can('unfiltered_html')) {
            wp_die('This tool requires a single-site administrator with plugin editing and unfiltered HTML permissions.');
        }
        if (get_option('ccload_storage_v1', false) !== false) {
            echo '<p>0.4.0 storage already exists. Use the loader’s own backup controls.</p>';
            return;
        }
        if (isset($_POST['capture'])) {
            check_admin_referer('ccload_capture');
            require_once __DIR__ . '/class-legacy.php';
            $state = CCLOAD_Legacy::capture(WP_PLUGIN_DIR . '/cookieconsent-loader/assets/');
            if (!$state || !$state['js'] || !json_encode($state) || strlen(json_encode($state)) > 4194304) {
                wp_die('Capture failed. Check the default and regional files before upgrading.');
            }
            update_option('ccload_pending_upgrade', $state, false);
            if (get_option('ccload_pending_upgrade') !== $state) {
                wp_die('Database capture failed. Do not upgrade yet.');
            }
            echo '<div class="notice notice-success"><p>Captured default JS, custom CSS and ' . count($state['regions']['profiles']) . ' regional profiles. Replace the loader ZIP without uninstalling. Reinstall your selected library release afterwards.</p></div>';
        }
        echo '<div class="wrap"><h1>CookieConsent backup</h1><p>Capture the current 0.3.x configuration in this site’s database. Repeating this replaces the pending capture.</p><form method="post">';
        wp_nonce_field('ccload_capture');
        submit_button('Capture before upgrading', 'primary', 'capture');
        echo '</form></div>';
    });
});
