<?php

class CCLOAD_Admin_Page {

    protected $github_updater;

    public function __construct() {
        $this->github_updater = new CCLOAD_GitHub_Updater([
            'repo_url' => 'https://api.github.com/repos/orestbida/cookieconsent',
            'assets_dir' => CCLOAD_ASSETS_DIR
        ]);
    }

    public function init() {
        add_action('admin_menu', [$this, 'add_options_page']);
        add_action('admin_init', [$this, 'register_settings']);
        add_action('admin_init', [$this, 'handle_form_submission']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_admin_assets']);
    }

    public function add_options_page() {
        add_options_page(
            'CookieConsent Loader',
            'CookieConsent',
            'manage_options',
            'ccload-admin',
            [$this, 'render_admin_page']
        );
    }

    public function register_settings() {
        // Register a setting for role-based loading
        register_setting('ccload_display_group', 'ccload_display_for_roles', [
            'type' => 'array',
            'sanitize_callback' => [$this, 'sanitize_roles_setting'],
            'default' => [
                'mode' => 'all',
                'roles' => []
            ]
        ]);


        // Register a setting for the WP Consent API mapping
        register_setting('ccload_mapping_group', 'ccload_wp_consent_api_mapping', [
            'type' => 'array',
            'sanitize_callback' => [new CCLOAD_WP_Consent_API(), 'sanitize_mapping'],
            'default' => []
        ]);

        add_settings_section(
            'ccload_display_section',
            'Display Settings',
            function() {
                echo '<p>Configure who should see the CookieConsent banner - useful for testing.</p>';
            },
            'ccload-admin'
        );
    
        add_settings_field(
            'ccload_roles_field',
            'Display for:',
            [$this, 'roles_field_callback'],
            'ccload-admin',
            'ccload_display_section'
        );

    }

    public function sanitize_roles_setting($input) {
        // Ensure we always have 'mode' and 'roles'
        $mode = isset($input['mode']) ? $input['mode'] : 'all';
        $roles = isset($input['roles']) && is_array($input['roles']) ? array_map('sanitize_text_field', $input['roles']) : [];
    
        return [
            'mode' => ($mode === 'roles' ? 'roles' : 'all'),
            'roles' => $roles
        ];
    }
    
    public function roles_field_callback() {
        $options = get_option('ccload_display_for_roles', ['mode'=>'all','roles'=>[]]);
        $mode = $options['mode'];
        $selected_roles = $options['roles'];
    
        // Fetch all roles
        global $wp_roles;
        $all_roles = $wp_roles->roles;
        $roles_names = array_keys($all_roles);
    
        ?>
        <label>
            <input type="radio" name="ccload_display_for_roles[mode]" value="all" <?php checked($mode, 'all'); ?>> 
            Display for all users
        </label>
        <br>
        <label>
            <input type="radio" name="ccload_display_for_roles[mode]" value="roles" <?php checked($mode, 'roles'); ?>>
            Display only for selected user roles
        </label>
        <div style="margin-left:20px;">
            <?php foreach($roles_names as $role_slug): ?>
                <label style="display:block;">
                    <input type="checkbox" name="ccload_display_for_roles[roles][]" value="<?php echo esc_attr($role_slug); ?>" 
                           <?php checked(in_array($role_slug, $selected_roles), true); ?>>
                    <?php echo esc_html($all_roles[$role_slug]['name']); ?>
                </label>
            <?php endforeach; ?>
        </div>
        <?php
    }


    private function can_update_library() {
        return current_user_can('manage_options') && current_user_can('update_plugins')
            && wp_is_file_mod_allowed('ccload_update_library');
    }

    private function can_edit_css() {
        return current_user_can('manage_options') && current_user_can('edit_plugins');
    }

    private function can_edit_js() {
        return $this->can_edit_css() && current_user_can('unfiltered_html');
    }

    private function tab() {
        return isset($_GET['tab']) && is_string($_GET['tab']) ? sanitize_key($_GET['tab']) : 'general';
    }

    public static function url($tab, $params = []) {
        return add_query_arg(['page' => 'ccload-admin', 'tab' => $tab] + $params, admin_url('options-general.php'));
    }

    public function enqueue_admin_assets($hook) {
        if ($hook !== 'settings_page_ccload-admin') {
            return;
        }
        $tab = $this->tab();
        $editor = false;
        if (in_array($tab, ['default', 'appearance', 'integrations'], true) || ($tab === 'profiles' && isset($_GET['edit']))) {
            $editor = wp_enqueue_code_editor(['type' => $tab === 'appearance' ? 'text/css' : 'text/javascript']);
        }
        wp_enqueue_style('ccload-admin', CCLOAD_STATIC_URL . 'admin.css', [], filemtime(CCLOAD_STATIC_DIR . 'admin.css'));
        wp_enqueue_script('ccload-admin', CCLOAD_STATIC_URL . 'admin.js', $editor ? ['code-editor'] : [],
            filemtime(CCLOAD_STATIC_DIR . 'admin.js'), true);
        $settings = ['editor' => $editor];
        if ($tab === 'integrations') {
            $api = new CCLOAD_WP_Consent_API();
            $settings['mapping'] = $api->get_category_mapping();
            $settings['categories'] = $api->get_wp_consent_api_categories();
        }
        wp_add_inline_script('ccload-admin', 'window.ccloadEditor = ' .
            wp_json_encode($settings, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';', 'before');
    }

    public function render_admin_page() {
        $tabs = ['general' => 'General', 'default' => 'Default configuration', 'profiles' => 'Regional profiles',
            'location' => 'Geolocation', 'appearance' => 'Appearance', 'integrations' => 'Integrations', 'diagnostics' => 'Diagnostics'];
        if ($this->can_edit_js()) {
            $tabs['backup'] = 'Backup & recovery';
        }
        $tab = isset($tabs[$this->tab()]) ? $this->tab() : 'general';
        $state = CCLOAD_Storage::read();
        $regions = $state['regions'];
        $count = count(array_filter($regions['profiles'], static function ($p) { return $p['enabled'] ?? true; }));
        ?>
        <div class="wrap" id="ccload">
            <h1>CookieConsent Loader</h1>
            <nav class="nav-tab-wrapper" aria-label="CookieConsent settings">
                <?php foreach ($tabs as $key => $title) : ?>
                    <a class="nav-tab <?php if ($key === $tab) { echo 'nav-tab-active'; } ?>" <?php if ($key === $tab) { echo 'aria-current="page"'; } ?>
                       href="<?php echo esc_url(self::url($key)); ?>"><?php echo esc_html($title); ?></a>
                <?php endforeach; ?>
            </nav>
            <?php if (isset($_GET['saved']) && $_GET['saved'] === 'profile') : ?>
                <div class="notice notice-success inline"><p>Regional profiles updated.</p></div>
            <?php endif; ?>
            <section class="ccload-panel">
            <?php
            switch ($tab) {
                case 'general':
                    $this->general($state, $count);
                    break;
                case 'default':
                case 'appearance':
                    $this->editor($state, $tab === 'appearance');
                    break;
                case 'profiles':
                    CCLOAD_Region_Editor::profiles($state, $this->can_edit_js());
                    break;
                case 'location':
                    CCLOAD_Region_Editor::location($regions, $this->can_edit_js());
                    break;
                case 'diagnostics':
                    $this->diagnostics($state);
                    break;
                case 'integrations':
                    $this->integrations($state);
                    break;
                case 'backup':
                    CCLOAD_Backup::render();
                    break;
            }
            ?>
            </section>
        </div>
        <?php
    }

    private function general($state, $count) {
        $installed = is_readable(CCLOAD_ASSETS_DIR . 'cookieconsent.umd.js') && is_readable(CCLOAD_ASSETS_DIR . 'cookieconsent.css');
        $version = get_option('ccload_cookieconsent_version', '');
        $preferred = get_option('ccload_preferred_version') ?: $version;
        $source = $state['regions']['source'];
        $ready = (new CCLOAD_Assets())->has_required_assets();
        ?>
        <h2>Library and configuration</h2>
        <dl class="ccload-summary">
            <div><dt>CookieConsent</dt><dd><?php echo esc_html($installed ? ($version ?: 'Installed') : 'Not installed'); ?></dd></div>
            <div><dt>Default assets</dt><dd><?php echo $ready ? 'Available' : 'Incomplete'; ?></dd></div>
            <div><dt>Enabled profiles</dt><dd><?php echo (int) $count; ?></dd></div>
            <div><dt>Location source</dt><dd><?php echo esc_html(CCLOAD_Regions::SOURCES[$source]); ?></dd></div>
        </dl>
        <?php if (strlen(trim($state['js'])) <= 10) : ?>
            <p>To enable the banner, <a href="<?php echo esc_url(self::url('default')); ?>">save a default configuration</a> after installing the library.</p>
        <?php endif; ?>
        <?php if ($count && $source === 'off') : ?>
            <p>Only the default configuration will load until you <a href="<?php echo esc_url(self::url('location')); ?>">select a location source</a>.</p>
        <?php endif; ?>
        <?php if ($this->can_update_library()) :
            $releases = $this->github_updater->get_all_releases(); ?>
            <form method="post">
                <?php wp_nonce_field('ccload_update_version', 'ccload_update_nonce'); ?>
                <label for="ccload_selected_version">Available releases</label>
                <select id="ccload_selected_version" name="ccload_selected_version">
                    <?php foreach ($releases as $release) : ?>
                        <option value="<?php echo esc_attr($release['tag_name']); ?>" <?php selected($release['tag_name'], $preferred); ?>><?php echo esc_html($release['tag_name']); ?></option>
                    <?php endforeach; ?>
                </select>
                <button class="button" <?php disabled(!$releases); ?>>Install selected release</button>
                <p class="description"><?php echo $releases ? 'Both files are verified against GitHub before installation.' : 'No releases available. Check GitHub connectivity and retry.'; ?></p>
            </form>
        <?php endif; ?>
        <hr>
        <form method="post" action="options.php">
            <?php settings_fields('ccload_display_group'); do_settings_sections('ccload-admin'); submit_button('Save display settings'); ?>
        </form>
        <?php
    }

    public static function template_js($state) {
        return $state['js'] !== '' ? $state['js'] : file_get_contents(CCLOAD_STATIC_DIR . 'cookieconsent.config.dist.js');
    }

    private function editor($state, $css) {
        $allowed = $css ? $this->can_edit_css() : $this->can_edit_js();
        ?>
        <h2><?php echo $css ? 'Shared custom CSS' : 'Default JavaScript'; ?></h2>
        <p><?php echo $css ? 'Applies to every profile. Clear the editor to remove custom styling.' : 'Used when geolocation is off, no profile matches or a lookup fails.'; ?></p>
        <form method="post">
            <?php if ($allowed) { wp_nonce_field('ccload_save_files', 'ccload_nonce'); } ?>
            <input type="hidden" name="asset" value="<?php echo $css ? 'css' : 'js'; ?>">
            <textarea class="large-text code" rows="24" data-editor id="ccload-code" name="code" aria-label="<?php echo $css ? 'Custom CSS' : 'Default JavaScript'; ?>" <?php wp_readonly(!$allowed); ?>><?php echo esc_textarea($css ? $state['css'] : self::template_js($state)); ?></textarea>
            <?php if ($allowed) { submit_button($css ? 'Save CSS' : 'Save configuration'); } else { echo '<p>Read-only for this account.</p>'; } ?>
        </form>
        <?php
    }

    private function diagnostics($state) {
        $api = new CCLOAD_WP_Consent_API();
        ?>
        <?php CCLOAD_Optimization::diagnostics(); ?>
        <h2>Test location and consent</h2>
        <p>Source — <?php echo esc_html(CCLOAD_Regions::SOURCES[$state['regions']['source']]); ?><br>
        CookieConsent — <?php echo esc_html(get_option('ccload_cookieconsent_version') ?: 'missing'); ?>
        (<?php echo $api::supports_gpc() ? 'supports GPC' : 'GPC unavailable'; ?>)<br>
        Required files — <?php echo (new CCLOAD_Assets())->has_required_assets() ? 'ready' : 'missing'; ?><br>
        WP Consent API — <?php echo $api->is_wp_consent_api_active() ? 'active' : 'inactive'; ?><br>
        GPC sync — <?php echo $state['gpc']['enabled'] ? 'enabled' : 'disabled'; ?></p>
        <form method="post" action="<?php echo esc_url(home_url('/')); ?>" target="_blank" rel="noopener">
            <?php wp_nonce_field('ccload_preview', 'ccload_preview_nonce'); ?>
            <p>Leave both fields empty to inspect your actual location. Enter either field to replace both location values for this page only.</p>
            <label>Country <input name="ccload_country" placeholder="US"></label>
            <label>Subdivision <input name="ccload_region" placeholder="California"></label>
            <p><label><input type="checkbox" name="ccload_simulate" value="1"> Predict WP updates with GPC on</label></p>
            <p>The preview bypasses role restrictions. GPC sync is a dry run. CookieConsent sees your real browser signal and existing choice. Site scripts and banner interactions still run normally and may set cookies. Use a fresh browser profile on staging.</p>
            <?php submit_button('Open one-page preview'); ?>
        </form>
        <?php
    }

    private function integrations($state) {
        $api = new CCLOAD_WP_Consent_API();
        ?>
        <h2>WP Consent API</h2>
        <p><?php echo $api->is_wp_consent_api_active() ? 'Active. The browser follows the loaded CookieConsent configuration.' : 'Inactive. Mappings can be prepared now and will apply when WP Consent API is active.'; ?></p>
        <form method="post">
            <?php wp_nonce_field('ccload_fallback', 'ccload_fallback_nonce'); ?>
            <label for="ccload-fallback"><strong>Initial PHP fallback</strong></label>
            <select id="ccload-fallback" name="php_fallback" aria-describedby="ccload-fallback-help">
                <option value="optin" <?php selected($state['php_fallback'], 'optin'); ?>>Opt-in (default)</option>
                <option value="optout" <?php selected($state['php_fallback'], 'optout'); ?>>Opt-out</option>
            </select>
            <p class="description" id="ccload-fallback-help">WordPress uses this mode on the server and until CookieConsent sets the browser mode.
            Opt-out can allow tracking before a regional profile or GPC signal is processed. If required files are missing, WordPress uses opt-in.</p>
            <?php submit_button('Save fallback'); ?>
        </form>
        <h3>Category mappings</h3>
        <p>Mappings are shared across profiles. Multiple categories can use the same destination. With the supplied callbacks the last mapped choice wins, so test mixed choices.</p>
        <p class="description">Use consistent category names in all configurations. Remove obsolete mappings by choosing “Do not map”.</p>
        <?php foreach (array_merge([self::template_js($state)], array_column($state['regions']['profiles'], 'js')) as $code) : ?>
            <textarea hidden data-category-source><?php echo esc_textarea($code); ?></textarea>
        <?php endforeach; ?>
        <form method="post" action="options.php">
            <?php settings_fields('ccload_mapping_group'); ?>
            <table class="form-table"><tbody id="ccload-mappings"></tbody></table>
            <label for="ccload-category">Additional category</label>
            <input id="ccload-category" placeholder="analytics">
            <button type="button" class="button" id="ccload-add">Add category</button>
            <p role="status" id="ccload-feedback"></p>
            <?php submit_button('Save mappings', 'primary', 'ccload-save-mapping', true, ['disabled' => 'disabled']); ?>
        </form>
        <?php
        $api->render_gpc($state['gpc']);
    }

    public function handle_form_submission() {
        if (!current_user_can('manage_options')) {
            return;
        }
        if (isset($_POST['ccload_fallback_nonce'])) {
            check_admin_referer('ccload_fallback', 'ccload_fallback_nonce');
            $fallback = $_POST['php_fallback'] ?? '';
            $error = in_array($fallback, ['optin', 'optout'], true)
                ? CCLOAD_Storage::save(['php_fallback' => $fallback]) : 'Invalid PHP fallback.';
            $this->notice($error ?: 'Initial PHP fallback saved. Clear any page caches.', !$error);
            return;
        }
        if (isset($_POST['ccload_gpc_nonce'])) {
            check_admin_referer('ccload_gpc', 'ccload_gpc_nonce');
            $settings = ['enabled' => ($_POST['gpc_enabled'] ?? '') === '1', 'categories' => wp_unslash($_POST['gpc'] ?? [])];
            $error = CCLOAD_WP_Consent_API::supports_gpc() && CCLOAD_WP_Consent_API::valid_gpc($settings)
                ? CCLOAD_Storage::save(['gpc' => $settings]) : 'Invalid settings or incompatible CookieConsent version.';
            $this->notice($error ?: 'GPC settings saved. Clear any page caches.', !$error);
            return;
        }
        if (isset($_POST['ccload_regions_nonce'])) {
            check_admin_referer('ccload_save_regions', 'ccload_regions_nonce');
            if (!$this->can_edit_js()) {
                wp_die('You cannot edit regional configurations.', '', ['response' => 403]);
            }
            $error = CCLOAD_Region_Editor::save(wp_unslash($_POST));
            if (!$error && isset($_POST['profile_action'])) {
                wp_safe_redirect(self::url('profiles', ['saved' => 'profile']));
                exit;
            }
            $this->notice($error ?: 'Location settings saved. Clear any page caches.', !$error);
            return;
        }
        if (isset($_POST['ccload_update_nonce'])) {
            check_admin_referer('ccload_update_version', 'ccload_update_nonce');
            if (!$this->can_update_library()) {
                wp_die('You cannot update the library.', '', ['response' => 403]);
            }
            $version = wp_unslash($_POST['ccload_selected_version'] ?? '');
            $result = $this->github_updater->download_files($version);
            if (is_wp_error($result)) {
                $this->notice($result->get_error_message(), false);
            } else {
                $this->notice("Updated to version $version successfully.", true);
            }
        }

        if (isset($_POST['ccload_nonce'])) {
            check_admin_referer('ccload_save_files', 'ccload_nonce');
            $key = $_POST['asset'] ?? '';
            if (!in_array($key, ['css', 'js'], true) || !$this->can_edit_css() || ($key === 'js' && !$this->can_edit_js())) {
                wp_die('You cannot edit these files.', '', ['response' => 403]);
            }
            $code = wp_unslash($_POST['code'] ?? null);
            if (!is_string($code) || ($key === 'js' && strlen(trim($code)) <= 10)) {
                $this->notice('Enter a complete configuration. The previous settings remain active.', false);
                return;
            }
            $changes = [$key => $code];
            $error = CCLOAD_Storage::save($changes);
            $this->notice($error ?: 'Changes saved. Clear any page caches.', !$error);
        }
    }

    private function notice($message, $success) {
        add_action('admin_notices', function () use ($message, $success) {
            $class = $success ? 'notice-success' : 'notice-error';
            echo '<div class="notice ' . esc_attr($class) . ' is-dismissible"><p>' . esc_html($message) . '</p></div>';
        });
    }
}
