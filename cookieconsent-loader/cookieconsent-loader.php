<?php
/**
 * Plugin Name: CookieConsent Loader
 * Description: A Wordpress plugin to load <a href="https://cookieconsent.orestbida.com/" target="_blank">CookieConsent by Orest Bida</a>. Syncs the main JS and CSS files from GitHub, and provides editors for the configuration JS and optional custom CSS files. Integrates with the <a href="https://wpconsentapi.org/" target="_blank">WP Consent API</a>.
 * Version: 0.5.0-rc.7
 * Author: <a href="https://github.com/codewithzac" target="_blank">codewithzac</a>
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly
}

// Generated assets are shared across a network until per-site storage is available.
if (is_multisite()) {
    register_activation_hook(__FILE__, function () {
        wp_die('CookieConsent Loader requires a single-site WordPress installation.', '', ['back_link' => true]);
    });
    $notice = function () {
        echo '<div class="notice notice-error"><p>CookieConsent Loader is disabled on Multisite. Deactivate the plugin.</p></div>';
    };
    add_action('admin_notices', $notice);
    add_action('network_admin_notices', $notice);
    return;
}

// Define constants
define( 'CCLOAD_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'CCLOAD_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'CCLOAD_STATIC_DIR', CCLOAD_PLUGIN_DIR . 'assets/' );
define( 'CCLOAD_STATIC_URL', CCLOAD_PLUGIN_URL . 'assets/' );

$ccload_uploads = wp_get_upload_dir();
define('CCLOAD_ASSETS_DIR', trailingslashit($ccload_uploads['basedir']) . 'cookieconsent-loader/');
define('CCLOAD_ASSETS_URL', trailingslashit($ccload_uploads['baseurl']) . 'cookieconsent-loader/');

require_once CCLOAD_PLUGIN_DIR . 'includes/class-storage.php';
require_once CCLOAD_PLUGIN_DIR . 'includes/class-legacy.php';
require_once CCLOAD_PLUGIN_DIR . 'includes/class-backup.php';
// Load dependencies
require_once CCLOAD_PLUGIN_DIR . 'includes/class-asset-writer.php';
require_once CCLOAD_PLUGIN_DIR . 'includes/class-github-updater.php';
require_once CCLOAD_PLUGIN_DIR . 'includes/class-assets.php';
require_once CCLOAD_PLUGIN_DIR . 'includes/class-optimization.php';
CCLOAD_Optimization::register();

require_once CCLOAD_PLUGIN_DIR . 'includes/class-wp-consent-api.php';
require_once CCLOAD_PLUGIN_DIR . 'includes/class-admin-page.php';

require_once CCLOAD_PLUGIN_DIR . 'includes/class-regions.php';
require_once CCLOAD_PLUGIN_DIR . 'includes/class-region-editor.php';
add_action('rest_api_init', ['CCLOAD_Regions', 'register']);

add_action('ccload_cleanup', ['CCLOAD_Storage', 'cleanup']);
register_deactivation_hook(__FILE__, function () {
    wp_clear_scheduled_hook('ccload_cleanup');
});
add_action('admin_post_ccload_backup', ['CCLOAD_Backup', 'handle']);
add_action('admin_init', function () {
    if (current_user_can('manage_options') && !wp_next_scheduled('ccload_cleanup')) {
        wp_schedule_event(time() + DAY_IN_SECONDS, 'daily', 'ccload_cleanup');
    }
});

// Initialize classes
add_action( 'plugins_loaded', function() {
    CCLOAD_Backup::migrate();
    if (!CCLOAD_Storage::recover()) {
        add_action('admin_notices', function () {
            if (current_user_can('manage_options')) {
                echo '<div class="notice notice-error"><p>CookieConsent could not recover generated assets. Check uploads permissions and use Verify and rebuild assets.</p></div>';
            }
        });
    }
    $assets = new CCLOAD_Assets();
    $assets->init();

    $admin_page = new CCLOAD_Admin_Page();
    $admin_page->init();

    $wp_consent_api = new CCLOAD_WP_Consent_API();
    $wp_consent_api->init($assets);
}, 20);

// Show an admin notice if JS and CSS haven't been downloaded yet.
add_action( 'admin_notices', function() {
    if ( current_user_can('manage_options') ) {
        $js_path  = CCLOAD_ASSETS_DIR . 'cookieconsent.umd.js';
        $css_path = CCLOAD_ASSETS_DIR . 'cookieconsent.css';

        $js_exists = file_exists($js_path);
        $css_exists = file_exists($css_path);

        if ( ! $js_exists || ! $css_exists ) {
            // Display a dismissible admin notice
            echo '<div class="notice notice-warning is-dismissible">';
            echo '<p><strong>CookieConsent Loader:</strong> The CookieConsent JS and CSS files have not been downloaded yet. Please go to the <a href="'.esc_url(admin_url('options-general.php?page=ccload-admin')).'">CookieConsent Loader settings page</a> and select a version to download.</p>';
            echo '</div>';
        }
    }
});

// Add settings link to installed plugins page
add_filter( 'plugin_action_links_' . plugin_basename(__FILE__), 'ccload_add_action_links' );

function ccload_add_action_links ( $links ) {
    $mylinks[] = '<a href="' . admin_url( 'options-general.php?page=ccload-admin' ) . '">Settings</a>';
    return array_merge( $mylinks, $links );
}

// Clean up on uninstall
register_uninstall_hook( __FILE__, 'ccload_uninstall' );

function ccload_uninstall() {
    wp_clear_scheduled_hook('ccload_cleanup');
    CCLOAD_Storage::cleanup(true);
    delete_option(CCLOAD_Storage::KEY);
    delete_option('ccload_pending_upgrade');
    delete_option('ccload_preferred_version');
    delete_option(CCLOAD_Regions::OPTION);
    // Remove stored options
    delete_option('ccload_cookieconsent_version');
    delete_option(CCLOAD_GitHub_Updater::MANIFEST);
    delete_option('ccload_cookieconsent_last_updated');

    // Remove transients
    delete_transient('ccload_github_releases');

    delete_option('ccload_consent_mode');
    delete_option('ccload_display_for_roles');
    delete_option('ccload_wp_consent_api_mapping');
}
