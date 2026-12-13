<?php

class CCLOAD_WP_Consent_API {

    private $assets;

    public static function supports_gpc() {
        $tag = get_option('ccload_cookieconsent_version', '');
        return CCLOAD_GitHub_Updater::valid_tag($tag) &&
            version_compare(explode('+', ltrim($tag, 'v'))[0], '3.2.0', '>=');
    }

    public static function valid_gpc($settings) {
        $defaults = CCLOAD_Storage::defaults()['gpc']['categories'];
        return is_array($settings) && count($settings) === 2 && is_bool($settings['enabled'] ?? null)
            && is_array($settings['categories'] ?? null) && count($settings['categories']) === count($defaults)
            && !array_diff_key($defaults, $settings['categories'])
            && !array_filter($settings['categories'], static function ($value) {
                return !in_array($value, ['allow', 'deny', 'unchanged'], true);
            });
    }

    public function render_gpc($settings) {
        $supported = self::supports_gpc();
        $unmapped = [];
        if ($supported && $settings['enabled']) {
            $mapped = $this->get_category_mapping();
            foreach ($this->get_wp_consent_api_categories() as $key => $label) {
                if ($settings['categories'][$key] !== 'unchanged' && !in_array($key, $mapped, true)) {
                    $unmapped[] = $label;
                }
            }
        }
        ?>
        <h2>Global Privacy Control</h2>
        <p>Requires WP Consent API and CookieConsent 3.2.0 or later. Set
        <a href="https://cookieconsent.orestbida.com/reference/configuration-reference.html#respectgpc"><code>respectGpc: true</code></a>
        in each configuration that should honour GPC. A valid visitor choice takes priority.</p>
        <p><strong>Leave unchanged</strong> keeps any existing WP category choice. Without a stored choice,
        WP Consent API denies the category in opt-in mode and allows it in opt-out mode. Choose Deny to request a denial in both modes.</p>
        <p>These settings affect WordPress only. WP Consent API cookies can persist after the browser signal disappears. Map categories above so later choices can update them.</p>
        <?php if ($unmapped) : ?>
            <div class="notice notice-info inline"><p><strong>Unmapped GPC categories</strong> — <?php echo esc_html(implode(', ', $unmapped)); ?></p>
            <p>These categories may retain their GPC values after a visitor makes a choice. Add a mapping above if you want that choice to update them.</p></div>
        <?php endif; ?>
        <?php if (!$supported) : ?><p>Install a compatible CookieConsent version to edit these settings. Saved choices are retained.</p><?php endif; ?>
        <form method="post">
            <?php wp_nonce_field('ccload_gpc', 'ccload_gpc_nonce'); ?>
            <fieldset <?php disabled(!$supported); ?>>
                <label><input type="checkbox" name="gpc_enabled" value="1" <?php checked($settings['enabled']); ?>>
                Synchronise Global Privacy Control signals with WP Consent API</label>
                <table class="form-table">
                <?php foreach ($this->get_wp_consent_api_categories() as $key => $label) : ?>
                    <tr><th><label for="gpc-<?php echo esc_attr($key); ?>"><?php echo esc_html($label); ?></label></th>
                    <td><select id="gpc-<?php echo esc_attr($key); ?>" name="gpc[<?php echo esc_attr($key); ?>]">
                    <?php foreach (['deny' => 'Deny', 'allow' => 'Allow', 'unchanged' => 'Leave unchanged'] as $value => $text) : ?>
                        <option value="<?php echo esc_attr($value); ?>" <?php selected($settings['categories'][$key], $value); ?>><?php echo esc_html($text); ?></option>
                    <?php endforeach; ?>
                    </select></td></tr>
                <?php endforeach; ?>
                </table>
                <?php submit_button('Save GPC settings'); ?>
            </fieldset>
        </form>
        <?php
    }



    public function init($assets) {
        $this->assets = $assets;
        if ($this->is_wp_consent_api_active()) {
            $plugin = plugin_basename(CCLOAD_PLUGIN_DIR . 'cookieconsent-loader.php');
            add_filter("wp_consent_api_registered_{$plugin}", [$this, 'is_registered']);
            add_filter('wp_consent_api_waitfor_consent_hook', [$this, 'wait_for_mode']);
            add_filter('wp_get_consent_type', [$this, 'set_consent_type'], 100);
        }
    }

    public function is_registered($registered) {
        return $registered || ($this->assets->should_load_for_current_user() && $this->assets->has_required_assets());
    }

    public function is_wp_consent_api_active() {
        return defined('WP_CONSENT_API_VERSION');
    }

    public function wait_for_mode($wait) {
        return $wait || ($this->assets->should_load_for_current_user() && $this->assets->has_required_assets());
    }

    public function set_consent_type($consent_type) {
        // PHP cannot know which script the browser will ultimately initialise.
        if (!$this->assets->should_load_for_current_user()) {
            return $consent_type;
        }
        // Keep the conservative default if WordPress cannot load the banner.
        return CCLOAD_Storage::read()['php_fallback'] === 'optout' && $this->assets->has_required_assets()
            ? 'optout' : 'optin';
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
