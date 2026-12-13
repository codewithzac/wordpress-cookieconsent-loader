<?php

class CCLOAD_Assets {

    public function init() {
        add_action('wp_enqueue_scripts', [$this, 'enqueue_frontend_assets']);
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
        if (!$this->should_load_for_current_user() || !$this->has_required_assets()) {
            return;
        }

        $version = get_option('ccload_cookieconsent_version', false);
        wp_enqueue_style('ccload-cookieconsent-css', CCLOAD_ASSETS_URL . 'cookieconsent.css', [], $version);
        wp_enqueue_script('ccload-cookieconsent-js', CCLOAD_ASSETS_URL . 'cookieconsent.umd.js', [], $version, true);
        $regions = CCLOAD_Regions::settings();
        if ($regions['source'] !== 'off' && array_filter($regions['profiles'], static function ($row) { return $row['enabled'] ?? true; })) {
            CCLOAD_Regions::enqueue($regions);
        } else {
            wp_enqueue_script('ccload-cookieconsent-config', CCLOAD_ASSETS_URL . CCLOAD_Storage::name('js'),
                ['ccload-cookieconsent-js'], filemtime(CCLOAD_ASSETS_DIR . CCLOAD_Storage::name('js')), true);
        }

        $custom = CCLOAD_ASSETS_DIR . CCLOAD_Storage::name('css');
        if (is_file($custom) && filesize($custom) > 0) {
            wp_enqueue_style('ccload-custom-css', CCLOAD_ASSETS_URL . CCLOAD_Storage::name('css'),
                ['ccload-cookieconsent-css'], filemtime($custom));
        }

        // Pass consent categories to the frontend
        $wp_consent_api = new CCLOAD_WP_Consent_API();
        if ($wp_consent_api->is_wp_consent_api_active()) {
            // Apply the same mode as PHP even to legacy configurations with a literal mode.
            wp_add_inline_script('ccload-cookieconsent-js', '(function (api, mode) {
                if (!api || typeof api.run !== "function") return;
                const run = api.run;
                api.run = function (config, ...args) {
                    return run.call(this, Object.assign({}, config, {mode: mode}), ...args);
                };
            })(window.CookieConsent, ' . wp_json_encode($wp_consent_api->configured_mode()) . ');');
            wp_localize_script(
                'ccload-cookieconsent-config',
                'ccload_consent_api_mapping',
                $wp_consent_api->get_category_mapping()
            );
        }

    }

    public function should_load_for_current_user() {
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
