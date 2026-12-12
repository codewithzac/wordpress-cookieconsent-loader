<?php

class CCLOAD_Assets {

    public function init() {
        add_action('wp_enqueue_scripts', [$this, 'enqueue_frontend_assets']);
    }

    public function enqueue_frontend_assets() {
        // Check if user should see the scripts
        if (!$this->should_load_for_current_user()) {
            return; // Don't enqueue if user doesn't match the criteria
        }
    
        foreach (['config.js', 'umd.js', 'css'] as $suffix) {
            $path = CCLOAD_ASSETS_DIR . 'cookieconsent.' . $suffix;
            if (!is_file($path) || !is_readable($path) || filesize($path) <= 10) {
                return;
            }
        }

        $version = get_option('ccload_cookieconsent_version', false);
        wp_enqueue_style('ccload-cookieconsent-css', CCLOAD_ASSETS_URL . 'cookieconsent.css', [], $version);
        wp_enqueue_script('ccload-cookieconsent-js', CCLOAD_ASSETS_URL . 'cookieconsent.umd.js', [], $version, true);
        wp_enqueue_script('ccload-cookieconsent-config', CCLOAD_ASSETS_URL . 'cookieconsent.config.js',
            ['ccload-cookieconsent-js'], filemtime(CCLOAD_ASSETS_DIR . 'cookieconsent.config.js'), true);

        $custom = CCLOAD_ASSETS_DIR . 'cookieconsent.custom.css';
        if (is_file($custom) && filesize($custom) > 0) {
            wp_enqueue_style('ccload-custom-css', CCLOAD_ASSETS_URL . 'cookieconsent.custom.css',
                ['ccload-cookieconsent-css'], filemtime($custom));
        }

        // Pass consent categories to the frontend
        $wp_consent_api = new CCLOAD_WP_Consent_API();
        if ($wp_consent_api->is_wp_consent_api_active()) {
            wp_localize_script(
                'ccload-cookieconsent-config',
                'ccload_consent_api_mapping',
                $wp_consent_api->get_category_mapping()
            );
        }

    }

    protected function should_load_for_current_user() {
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
