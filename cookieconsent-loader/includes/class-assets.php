<?php

class CCLOAD_Assets {

    private $preview = false;

    public function preview() {
        if (!isset($_POST['ccload_preview_nonce'])) {
            return;
        }
        if (!current_user_can('manage_options') || !is_string($_POST['ccload_preview_nonce']) ||
            !wp_verify_nonce(wp_unslash($_POST['ccload_preview_nonce']), 'ccload_preview')) {
            wp_die('Invalid preview request.', '', ['response' => 403]);
        }
        if (!defined('DONOTCACHEPAGE')) {
            define('DONOTCACHEPAGE', true);
        }
        nocache_headers();
        $this->preview = true;
        add_action('wp_footer', static function () {
            ?>
            <aside style="position:fixed;top:40px;left:1%;max-width:90%;max-height:70vh;overflow:auto;padding:12px;background:white;color:black;z-index:2147483647;font:14px/1.5 sans-serif">
                <strong>CookieConsent preview · GPC dry run</strong>
                <a href="<?php echo esc_url(home_url('/')); ?>">End preview</a>
                <div id="ccload-runtime" role="status" data-active="<?php echo defined('WP_CONSENT_API_VERSION') ? '1' : '0'; ?>">Waiting for browser checks…</div>
                <div id="ccload-location">Waiting for location and assets…</div>
                <div id="ccload-result">Waiting for CookieConsent…</div>
            </aside>
            <?php
        }, 1);
    }

    // Autoptimize uses this list for both aggregation and inline script deferral.
    public static function protect_scripts($excluded) {
        $excluded = $excluded === false ? [] : (array) $excluded;
        $paths = [CCLOAD_STATIC_URL, CCLOAD_ASSETS_URL];
        if (defined('WP_CONSENT_API_URL')) {
            $paths[] = WP_CONSENT_API_URL;
        }
        foreach ($paths as $url) {
            $path = trim((string) wp_parse_url($url, PHP_URL_PATH), '/');
            if ($path !== '') {
                $excluded[] = $path . '/';
            }
        }
        return array_values(array_unique(array_merge($excluded, [
            'ccloadRegions', 'ccloadConsent', 'ccload_consent_api_mapping', 'var consent_api =',
        ])));
    }

    public function init() {
        add_filter('autoptimize_filter_js_dontmove', [self::class, 'protect_scripts']);
        add_filter('autoptimize_filter_js_consider_minified', [self::class, 'protect_scripts']);
        add_action('template_redirect', [$this, 'preview'], 0);
        add_action('wp_enqueue_scripts', [$this, 'enqueue_frontend_assets'], PHP_INT_MAX - 50);
    }

    public function has_required_assets() {
        foreach ([CCLOAD_Storage::name('js'), 'cookieconsent.umd.js', 'cookieconsent.css'] as $name) {
            $path = CCLOAD_ASSETS_DIR . $name;
            if (!is_file($path) || !is_readable($path) || filesize($path) <= 10) {
                return false;
            }
        }

        return true;
    }

    public function enqueue_frontend_assets() {
        if ($this->preview) {
            // Keep this independent so it runs even if a consent dependency fails.
            wp_enqueue_script('ccload-diagnostics', CCLOAD_STATIC_URL . 'diagnostics.js', [],
                filemtime(CCLOAD_STATIC_DIR . 'diagnostics.js'), true);
        }
        if (!$this->should_load_for_current_user() || !$this->has_required_assets()) {
            return;
        }

        $version = get_option('ccload_cookieconsent_version', false);
        wp_enqueue_style('ccload-cookieconsent-css', CCLOAD_ASSETS_URL . 'cookieconsent.css', [], $version);
        wp_enqueue_script('ccload-cookieconsent-js', CCLOAD_ASSETS_URL . 'cookieconsent.umd.js', [], $version, true);
        $regions = CCLOAD_Regions::settings();
        $wp_consent_api = new CCLOAD_WP_Consent_API();
        $active = $wp_consent_api->is_wp_consent_api_active();
        $dependency = 'ccload-cookieconsent-js';
        if ($active || $this->preview) {
            $deps = [$dependency];
            if ($active && wp_script_is('wp-consent-api', 'enqueued')) {
                $deps[] = 'wp-consent-api';
            }
            $dependency = 'ccload-consent';
            wp_enqueue_script($dependency, CCLOAD_STATIC_URL . 'consent.js', $deps, filemtime(CCLOAD_STATIC_DIR . 'consent.js'), true);
            wp_add_inline_script($dependency, 'window.ccloadConsent = ' . wp_json_encode(['mode' => $active ? $wp_consent_api->configured_mode() : '',
                'gpc' => CCLOAD_Storage::read()['gpc'], 'preview' => $this->preview,
                'simulate' => $this->preview && isset($_POST['ccload_simulate']),
                'supported' => CCLOAD_WP_Consent_API::supports_gpc()]) . ';', 'before');
        }
        if ($this->preview || $regions['source'] !== 'off' && array_filter($regions['profiles'], static function ($row) { return $row['enabled'] ?? true; })) {
            CCLOAD_Regions::enqueue($regions, $dependency, $this->preview);
        } else {
            wp_enqueue_script('ccload-cookieconsent-config', CCLOAD_ASSETS_URL . CCLOAD_Storage::name('js'),
                [$dependency], filemtime(CCLOAD_ASSETS_DIR . CCLOAD_Storage::name('js')), true);
        }

        $custom = CCLOAD_ASSETS_DIR . CCLOAD_Storage::name('css');
        if (is_file($custom) && filesize($custom) > 0) {
            wp_enqueue_style('ccload-custom-css', CCLOAD_ASSETS_URL . CCLOAD_Storage::name('css'),
                ['ccload-cookieconsent-css'], filemtime($custom));
        }

        if ($active) {
            wp_localize_script(
                'ccload-cookieconsent-config',
                'ccload_consent_api_mapping',
                $wp_consent_api->get_category_mapping()
            );
        }

    }

    public function should_load_for_current_user() {
        if ($this->preview) {
            return true;
        }
        $options = get_option('ccload_display_for_roles', ['mode'=>'all','roles'=>[]]);
        $mode = $options['mode'];
        $roles = $options['roles'];
    
        if ($mode === 'all') {
            return true;
        }
    
        // mode === 'roles'
        if (empty($roles)) {
            // If no roles selected, default to not loading
            return false;
        }
    
        $current_user = wp_get_current_user();
        if (empty($current_user->roles)) {
            // User not logged in or has no roles => Don't load
            return false;
        }
    
        // Check if any of the user's roles match the configured roles
        foreach ($current_user->roles as $user_role) {
            if (in_array($user_role, $roles)) {
                return true;
            }
        }
    
        return false;
    }
}
