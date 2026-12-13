<?php

class CCLOAD_WP_Consent_API {

    private $assets;

    public function init($assets) {
        $this->assets = $assets;
        if ($this->is_wp_consent_api_active()) {
            $plugin = plugin_basename(CCLOAD_PLUGIN_DIR . 'cookieconsent-loader.php');
            add_filter("wp_consent_api_registered_{$plugin}", [$this, 'is_registered']);
            add_filter('wp_get_consent_type', [$this, 'set_consent_type'], 100);
        }
    }

    public function is_registered($registered) {
        return $registered || ($this->assets->should_load_for_current_user() && $this->assets->has_required_assets());
    }

    public function is_wp_consent_api_active() {
        return defined('WP_CONSENT_API_VERSION');
    }

    public function configured_mode() {
        return get_option('ccload_consent_mode', 'opt-in') === 'opt-out' ? 'opt-out' : 'opt-in';
    }

    public function set_consent_type($consent_type) {
        if (!$this->assets->should_load_for_current_user()) {
            return $consent_type;
        }
        // A missing banner must never grant implicit consent to included visitors.
        if (!$this->assets->has_required_assets()) {
            return 'optin';
        }
        return $this->configured_mode() === 'opt-out' ? 'optout' : 'optin';
    }

    /**
     * Get the available WP Consent API categories.
     *
     * @return array
     */
    public function get_wp_consent_api_categories() {
        return [
            'statistics' => __('Statistics', 'cookieconsent-loader'),
            'statistics-anonymous' => __('Statistics (Anonymous)', 'cookieconsent-loader'),
            'marketing' => __('Marketing', 'cookieconsent-loader'),
            'functional' => __('Functional', 'cookieconsent-loader'),
            'preferences' => __('Preferences', 'cookieconsent-loader'),
        ];
    }

    /**
     * Get the saved mapping between CookieConsent categories and WP Consent API categories.
     *
     * @return array
     */
    public function get_category_mapping() {
        return $this->sanitize_mapping(get_option('ccload_wp_consent_api_mapping', []));
    }

    public function sanitize_mapping($input) {
        $allowed = $this->get_wp_consent_api_categories();
        $mapping = [];
        foreach ((array) $input as $name => $value) {
            if (preg_match('/^[a-zA-Z0-9_.-]+$/D', $name) && is_string($value) && isset($allowed[$value])) {
                $mapping[$name] = $value;
            }
        }
        return $mapping;
    }
}
