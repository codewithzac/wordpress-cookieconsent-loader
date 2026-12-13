<?php
defined('ABSPATH') || exit;

final class CCLOAD_Backup {
    public static function migrate() {
        if (get_option(CCLOAD_Storage::KEY, false) !== false) {
            return;
        }
        $state = get_option('ccload_pending_upgrade', false);
        if (!$state) {
            $state = CCLOAD_Legacy::capture(CCLOAD_STATIC_DIR);
        }
        if (!$state || CCLOAD_Storage::save($state) !== '') {
            add_action('admin_notices', function () {
                echo '<div class="notice notice-error"><p>CookieConsent migration incomplete. Check uploads permissions and restore missing legacy files or import a trusted backup.</p></div>';
            });
            return;
        }
        delete_option('ccload_pending_upgrade');
        delete_option('ccload_regions');
        delete_option('ccload_consent_mode');
    }

    public static function render() {
        $done = $_GET['ccload_done'] ?? '';
        if (in_array($done, ['repair', 'generated', 'import'], true)) {
            $message = $done === 'repair' ? 'Generated assets checked and rebuilt where necessary. Library files verified.' : 'Configuration restored. Clear page caches and confirm the installed library version.';
            if ($done === 'generated') {
                $message = 'Generated assets checked. Library verification skipped because no installation hashes were recorded.';
            }
            echo '<div class="notice notice-success"><p>' . esc_html($message) . '</p></div>';
        }
        $preferred = get_option('ccload_preferred_version', '');
        ?>
        <h2>Storage and recovery</h2>
        <p>Settings live in the WordPress database. Generated assets are served from uploads. Backups contain executable JavaScript and exclude the library.</p>
        <?php if ($preferred) : ?>
            <p>Backup requested CookieConsent <?php echo esc_html($preferred); ?>. Select and install that release separately if needed.</p>
        <?php endif; ?>
        <form action="<?php echo esc_url(admin_url('admin-post.php')); ?>" method="post" enctype="multipart/form-data">
            <input type="hidden" name="action" value="ccload_backup">
            <?php wp_nonce_field('ccload_backup'); ?>
            <button type="submit" name="operation" value="export" class="button">Export JSON</button>
            <?php if (!get_option(CCLOAD_GitHub_Updater::MANIFEST)) : ?>
                <p>Library verification requires a release installed with Loader 0.5.0-rc.4 or later. Reselect your release under General to record verified hashes.</p>
            <?php endif; ?>
            <button type="submit" name="operation" value="repair" class="button">Verify and rebuild assets</button>
            <details>
                <summary>Restore configuration</summary>
                <p><input type="file" name="backup" accept="application/json,.json"></p>
                <label><input type="checkbox" name="confirm" value="1"> I trust this JavaScript and want to replace all configuration, mappings and display settings.</label>
                <p><button class="button" type="submit" name="operation" value="import">Restore JSON</button></p>
            </details>
        </form>
        <?php
    }

    public static function export() {
        return [
            'format' => 'cookieconsent-loader',
            'configuration' => CCLOAD_Storage::read(),
            'display' => get_option('ccload_display_for_roles', ['mode' => 'all', 'roles' => []]),
            'mapping' => (new CCLOAD_WP_Consent_API())->get_category_mapping(),
            'library' => get_option('ccload_preferred_version', get_option('ccload_cookieconsent_version', '')),
        ];
    }

    public static function restore($data) {
        if (!is_array($data) || ($data['format'] ?? '') !== 'cookieconsent-loader') {
            return 'Invalid CookieConsent backup.';
        }
        $state = $data['configuration'] ?? null;
        $display = $data['display'] ?? null;
        $mapping = $data['mapping'] ?? null;
        $version = $data['library'] ?? null;
        if (!is_array($state) ||
            (array_key_exists('php_fallback', $state) && !in_array($state['php_fallback'], ['optin', 'optout'], true)) || (array_key_exists('gpc', $state) && !CCLOAD_WP_Consent_API::valid_gpc($state['gpc'])) || ($state['schema'] ?? null) !== 1 ||
            !is_string($state['js'] ?? null) || !is_string($state['css'] ?? null) ||
            !is_array($state['regions']['profiles'] ?? null) ||
            !in_array($display['mode'] ?? null, ['all', 'roles'], true) || !is_array($display['roles'] ?? null) ||
            !is_array($mapping) || (new CCLOAD_WP_Consent_API())->sanitize_mapping($mapping) !== $mapping ||
            !is_string($version) || ($version !== '' && !CCLOAD_GitHub_Updater::valid_tag($version))) {
            return 'Unsupported schema or invalid backup fields.';
        }
        foreach ($display['roles'] as $role) {
            if (!is_string($role) || $role === '' || sanitize_text_field($role) !== $role) {
                return 'Invalid display roles.';
            }
        }
        $regions = $state['regions'];
        $regions['regions_complete'] = 1;
        foreach ($regions['profiles'] as $i => $row) {
            if (!is_array($row['codes'] ?? null) || !$row['codes'] || !is_string($row['js'] ?? null) ||
                !is_string($row['uuid'] ?? null) || !wp_is_uuid($row['uuid'], 4) ||
                count(array_filter($row['codes'], 'is_string')) !== count($row['codes'])) {
                return 'Invalid profile in backup.';
            }
            $regions['profiles'][$i] = [
                'uuid' => $row['uuid'], 'codes' => implode(',', $row['codes']), 'js' => $row['js'],
            ] + array_intersect_key($row, ['name' => true, 'enabled' => true]);
        }
        $validated = CCLOAD_Region_Editor::validate($regions);
        if (is_string($validated)) {
            return $validated;
        }
        return CCLOAD_Storage::save([
            'js' => $state['js'], 'css' => $state['css'], 'regions' => $validated,
            'php_fallback' => $state['php_fallback'] ?? 'optin',
            'gpc' => $state['gpc'] ?? CCLOAD_Storage::defaults()['gpc'],
        ], [
            'ccload_display_for_roles' => ['mode' => $display['mode'], 'roles' => array_values($display['roles'])],
            'ccload_wp_consent_api_mapping' => $mapping,
            'ccload_preferred_version' => $version,
        ]);
    }

    public static function handle() {
        if (!current_user_can('manage_options') || !current_user_can('edit_plugins') || !current_user_can('unfiltered_html')) {
            wp_die('Access denied.', '', ['response' => 403]);
        }
        check_admin_referer('ccload_backup');
        $operation = $_POST['operation'] ?? '';
        if ($operation === 'export') {
            nocache_headers();
            header('Content-Type: application/json; charset=utf-8');
            header('Content-Disposition: attachment; filename="cookieconsent-loader.json"');
            echo wp_json_encode(self::export(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($operation === 'repair') {
            if (!CCLOAD_Storage::recover(true)) {
                $error = 'Asset verification failed. Check upload permissions.';
            } elseif (!get_option(CCLOAD_GitHub_Updater::MANIFEST)) {
                $operation = 'generated';
                $error = '';
            } else {
                $error = CCLOAD_GitHub_Updater::verify_library();
            }
        } elseif ($operation === 'import' && ($_POST['confirm'] ?? '') === '1') {
            $file = $_FILES['backup'] ?? [];
            if (($file['error'] ?? null) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name']) ||
                filesize($file['tmp_name']) > 2 * CCLOAD_Storage::LIMIT) {
                wp_die('Choose a JSON backup up to 8 MiB, subject to your site upload limit.', '', ['back_link' => true]);
            }
            $error = self::restore(json_decode(file_get_contents($file['tmp_name']), true, 32));
        } else {
            wp_die('Select an operation and confirm any import.', '', ['back_link' => true]);
        }
        if ($error) {
            wp_die(esc_html($error), '', ['back_link' => true]);
        }
        wp_safe_redirect(admin_url('options-general.php?page=ccload-admin&tab=backup&ccload_done=' . $operation));
        exit;
    }
}
