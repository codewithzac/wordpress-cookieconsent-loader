<?php

class CCLOAD_Admin_Page {

    protected $github_updater;
    protected $releases;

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

    public function enqueue_admin_assets($hook) {
        if ($hook !== 'settings_page_ccload-admin') {
            return;
        }

        // Codemirror 5
        wp_enqueue_style('codemirror-css', 'https://cdn.jsdelivr.net/npm/codemirror@5.65.18/lib/codemirror.css', [], null);
        wp_enqueue_script('codemirror-js', 'https://cdn.jsdelivr.net/npm/codemirror@5.65.18/lib/codemirror.js', [], null, true);
        wp_enqueue_script('codemirror-mode-css', 'https://cdn.jsdelivr.net/npm/codemirror@5.65.18/mode/css/css.js', ['codemirror-js'], null, true);
        wp_enqueue_script('codemirror-mode-js', 'https://cdn.jsdelivr.net/npm/codemirror@5.65.18/mode/javascript/javascript.js', ['codemirror-js'], null, true);

        // Codemirror 5 linting - disable CSS linting for now
        wp_enqueue_style('codemirror-lint-css', 'https://cdn.jsdelivr.net/npm/codemirror@5.65.18/addon/lint/lint.css', [], null);
        wp_enqueue_script('codemirror-lint-js', 'https://cdn.jsdelivr.net/npm/codemirror@5.65.18/addon/lint/lint.js', ['codemirror-js'], null, true);
        wp_enqueue_script('jshint', 'https://cdn.jsdelivr.net/npm/jshint@2.13.6/dist/jshint.js', [], null, true);
        wp_enqueue_script('codemirror-js-lint', 'https://cdn.jsdelivr.net/npm/codemirror@5.65.18/addon/lint/javascript-lint.js', ['codemirror-mode-js', 'codemirror-lint-js', 'jshint'], null, true);
        wp_enqueue_script('ccload-admin', CCLOAD_STATIC_URL . 'admin.js',
            ['jquery', 'codemirror-js-lint', 'codemirror-mode-css'], filemtime(CCLOAD_STATIC_DIR . 'admin.js'), true);
        $api = new CCLOAD_WP_Consent_API();
        wp_localize_script('ccload-admin', 'ccloadEditor', [
            'editJS' => $this->can_edit_js(),
            'editCSS' => $this->can_edit_css(),
            'mapping' => $api->get_category_mapping(),
            'categories' => $api->get_wp_consent_api_categories(),
        ]);
    }

    public function render_admin_page() {
        $state = CCLOAD_Storage::read();
        $config_js = $state['js'] !== '' ? $state['js'] : file_get_contents(CCLOAD_STATIC_DIR . 'cookieconsent.config.dist.js');
        $custom_css = $state['css'];

        $current_version = get_option('ccload_cookieconsent_version', 'Not Installed');
        $selected_version = get_option('ccload_preferred_version') ?: $current_version;
        $last_updated    = get_option('ccload_cookieconsent_last_updated', 'Never');
        if ($last_updated != 'Never') {
            $last_updated = date('Y-m-d H:i:s e', $last_updated);
        }
        
        // Paths of local files
        $js_path = CCLOAD_ASSETS_DIR . 'cookieconsent.umd.js';
        $css_path = CCLOAD_ASSETS_DIR . 'cookieconsent.css';

        // Check if files exist locally
        $js_exists = file_exists($js_path);
        $css_exists = file_exists($css_path);
        
        if (!$js_exists || !$css_exists) {
            $current_version = 'Not installed';
            $last_updated = 'N/A';
        }
        $js_filetime = $js_exists ? date('Y-m-d H:i:s e', filemtime($js_path)) : 'N/A';
        $css_filetime = $css_exists ? date('Y-m-d H:i:s e', filemtime($css_path)) : 'N/A';

        // Fetch all releases
        $can_update = $this->can_update_library();
        $can_js = $this->can_edit_js();
        $can_css = $this->can_edit_css();
        $api = new CCLOAD_WP_Consent_API();
        $this->releases = $can_update ? $this->github_updater->get_all_releases() : [];

        ?>
        <div class="wrap">
            <h1>CookieConsent Loader</h1>
            
            <?php if ($can_js) { CCLOAD_Backup::render(); } ?>
            <h2>Current Version Info</h2>
            <table class="form-table">
                <tr>
                    <th>Current Version:</th>
                    <td><?php echo esc_html($current_version); ?></td>
                </tr>
                <tr>
                    <th>Last Updated:</th>
                    <td><?php echo esc_html($last_updated); ?></td>
                </tr>
                <tr>
                    <th>JS File Path:</th>
                    <td><?php echo esc_html($js_path); ?> <?php echo $js_exists ? '<br>(Exists, last modified: ' . esc_html($js_filetime) . ')' : '(Not found)'; ?></td>
                </tr>
                <tr>
                    <th>CSS File Path:</th>
                    <td><?php echo esc_html($css_path); ?> <?php echo $css_exists ? '<br>(Exists, last modified: ' . esc_html($css_filetime) . ')' : '(Not found)'; ?></td>
                </tr>
            </table>

            <hr>
            <?php if ($can_update) : ?>
            <h2>Select a Version to Update</h2>
            <p class="description">Select a release and click "Update to Selected Release" to download JS and CSS files for that version.</p>
            <form method="post">
                <?php wp_nonce_field('ccload_update_version','ccload_update_nonce'); ?>
                <table class="form-table">
                    <tr>
                        <th><label for="ccload_selected_version">Available Releases:</label></th>
                        <td>
                            <select id="ccload_selected_version" name="ccload_selected_version">
                                <?php
                                if (!empty($this->releases)) {
                                    foreach ($this->releases as $release) {
                                        $tag = $release['tag_name'] ?? '';
                                        echo '<option value="' . esc_attr($tag) . '"' . selected($tag, $selected_version, false) . '>' . esc_html($tag) . ' - ' . esc_html($release['name'] ?? '') . '</option>';
                                    }
                                } else {
                                    echo '<option value="">No releases found.</option>';
                                }
                                ?>
                            </select>
                        </td>
                    </tr>
                </table>
                <p><input type="submit" class="button button-primary" name="ccload_update_version_action" value="Update to Selected Release"></p>
            </form>

            <?php else : ?>
                <p>Library updates require permission to update plugins.</p>
            <?php endif; ?>
            <hr>
            <form method="post" action="options.php">
                <?php
                settings_fields('ccload_display_group');
                do_settings_sections('ccload-admin');
                submit_button('Save Display Settings');
                ?>
            </form>

            <hr>
            <h2>Configuration JS</h2>
            <form method="post">
                <?php if ($can_css) { wp_nonce_field('ccload_save_files', 'ccload_nonce'); } ?>
                <?php if (!$can_js) : ?>
                    <p>JavaScript is read-only. Editing requires plugin editing and unfiltered HTML permissions.</p>
                <?php endif; ?>
                <?php if ($api->is_wp_consent_api_active()) : ?>
                    <label for="ccload-mode">Consent mode</label>
                    <select id="ccload-mode" name="ccload_mode" <?php disabled(!$can_js); ?>>
                        <option value="opt-in" <?php selected($api->configured_mode(), 'opt-in'); ?>>Opt-in</option>
                        <option value="opt-out" <?php selected($api->configured_mode(), 'opt-out'); ?>>Opt-out</option>
                    </select>
                    <p class="description">While WP Consent API is active, this overrides the JavaScript mode for both systems. Defaults to opt-in. Use Save Files to apply.</p>
                <?php endif; ?>
                <textarea id="ccload_config_js" name="ccload_config_js" <?php disabled(!$can_js); ?> style="width:100%; height:300px;"><?php echo esc_textarea($config_js); ?></textarea>

                <h2>Custom CSS</h2>
                <textarea id="ccload_custom_css" name="ccload_custom_css" <?php disabled(!$can_css); ?> style="width:100%; height:300px;"><?php echo esc_textarea($custom_css); ?></textarea>

                <?php if ($can_css) : ?>
                    <p><input type="submit" class="button button-primary" value="Save Files"></p>
                <?php else : ?>
                    <p>File editing is disabled or unavailable for your account.</p>
                <?php endif; ?>
            </form>

            <hr>
            <form method="post" action="options.php">
                <?php settings_fields('ccload_mapping_group'); ?>
                <h2>WP Consent API Integration</h2>
                <p class="description">Map the categories from your Configuration JS to the standard WP Consent API categories. Categories with the 'readOnly' flag will be ignored.</p>
                <?php
                $consent_api = new CCLOAD_WP_Consent_API();
                $config_path = CCLOAD_ASSETS_DIR . CCLOAD_Storage::name('js');
                $config_exists = file_exists($config_path);

                if (!$consent_api->is_wp_consent_api_active()) {
                    echo '<p style="color:red;">WP Consent API is not active. Please install and activate the <a href="https://wordpress.org/plugins/wp-consent-api/" target="_blank">WP Consent API plugin</a> to use this feature.</p>';
                } elseif (!$config_exists) {
                    echo '<p style="color:red;">The <code>cookieconsent.config.js</code> file does not exist. Please save the Configuration JS file above to create it.</p>';
                } else {
                    echo '<p style="color:green;">WP Consent API is installed and active.</p>';
                }
                ?>
                <table id="ccload-consent-api-mapping-table" class="form-table">
                    <tbody>
                        <!-- Rows will be populated by JavaScript -->
                    </tbody>
                </table>
                <?php submit_button('Save WP Consent API Mapping', 'primary', 'ccload-save-mapping', true, ['disabled' => 'disabled']); ?>
            </form>
            <?php if ($can_js) { CCLOAD_Region_Editor::render(); } ?>
        </div>
        <?php
    }

    public function handle_form_submission() {
        if (!current_user_can('manage_options')) {
            return;
        }
        if (isset($_POST['ccload_regions_nonce'])) {
            check_admin_referer('ccload_save_regions', 'ccload_regions_nonce');
            if (!$this->can_edit_js()) {
                wp_die('You cannot edit regional configurations.', '', ['response' => 403]);
            }
            $error = CCLOAD_Region_Editor::save(wp_unslash($_POST));
            $this->notice($error ?: 'Regional settings saved.', !$error);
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
            $can_js = $this->can_edit_js();
            if (!$this->can_edit_css() || (!$can_js && (isset($_POST['ccload_config_js']) || isset($_POST['ccload_mode'])))) {
                wp_die('You cannot edit these files.', '', ['response' => 403]);
            }
            $mode = $_POST['ccload_mode'] ?? null;
            if ($mode !== null && !in_array($mode, ['opt-in', 'opt-out'], true)) {
                $this->notice('Invalid consent mode. No files were saved.', false);
                return;
            }
            $changes = ['css' => wp_unslash($_POST['ccload_custom_css'] ?? null)];
            if ($can_js) {
                $changes['js'] = wp_unslash($_POST['ccload_config_js'] ?? null);
                if ($mode !== null) {
                    $changes['mode'] = $mode;
                }
            }
            if (!is_string($changes['css']) || ($can_js && !is_string($changes['js']))) {
                $this->notice('Incomplete configuration. No files were saved.', false);
                return;
            }
            $error = CCLOAD_Storage::save($changes);
            $this->notice($error ?: 'Files saved successfully.', !$error);
        }
    }

    private function notice($message, $success) {
        add_action('admin_notices', function () use ($message, $success) {
            $class = $success ? 'notice-success' : 'notice-error';
            echo '<div class="notice ' . esc_attr($class) . ' is-dismissible"><p>' . esc_html($message) . '</p></div>';
        });
    }
}
