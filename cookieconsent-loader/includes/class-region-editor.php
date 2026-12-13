<?php
defined('ABSPATH') || exit;

class CCLOAD_Region_Editor {
    private static function fields($regions) {
        wp_nonce_field('ccload_save_regions', 'ccload_regions_nonce');
        echo '<input type="hidden" name="revision" value="' . esc_attr(hash('sha256', serialize($regions))) . '">';
    }

    public static function location($settings, $allowed) {
        ?>
        <h2>Location source</h2>
        <p>Select one source. The loader checks country-qualified subdivisions first, then subdivision, country and finally the default configuration.</p>
        <form method="post">
            <fieldset <?php disabled(!$allowed); ?>>
                <?php self::fields($settings); ?>
                <label for="ccload-source">Resolve location using</label>
                <select name="source" id="ccload-source">
                    <?php foreach (CCLOAD_Regions::SOURCES as $key => $label) : ?>
                        <option value="<?php echo esc_attr($key); ?>" <?php selected($key, $settings['source']); ?>><?php echo esc_html($label); ?></option>
                    <?php endforeach; ?>
                </select>
                <p data-source="off">Only the default configuration loads. Existing profiles are retained.</p>
                <p data-source="cloudflare">Enable visitor location headers for <code>CF-IPCountry</code> and <code>CF-Region-Code</code>.</p>
                <p data-source="cloudfront">Forward <code>CloudFront-Viewer-Country</code> and <code>CloudFront-Viewer-Country-Region</code> in the origin request policy.</p>
                <p data-source="cloudfront cloudflare">Only trust these headers if your proxy strips client-supplied values and direct origin access is restricted.</p>
                <p data-source="filter">Return an array with country and region keys from the <code>ccload_location</code> WordPress filter. It runs during the selector request.</p>
                <p data-source="javascript">For <code>window.visitor.geo.country</code> enter <code>visitor</code> and <code>geo.country</code>. The browser waits up to 500 ms.</p>
                <p data-source="cookie">Enter the names of existing cookies sent to the selector URL. Each cookie must contain a single name or code.</p>
                <?php foreach (['object' => 'Global object', 'country' => 'Country', 'region' => 'Subdivision (optional)'] as $key => $label) : ?>
                    <p data-source="<?php echo $key === 'object' ? 'javascript' : 'javascript cookie'; ?>">
                        <label><?php echo esc_html($label); ?><br>
                            <input class="regular-text" name="<?php echo esc_attr($key); ?>" value="<?php echo esc_attr($settings[$key]); ?>">
                        </label>
                    </p>
                <?php endforeach; ?>
                <p class="description">Keep POST requests to <code><?php echo esc_html(rest_url('ccload/v1/resolve')); ?></code> accessible and uncached. Clear cached pages after source changes.</p>
                <?php if ($allowed) { submit_button('Save location source'); } ?>
            </fieldset>
        </form>
        <?php
    }

    public static function profiles($state, $allowed) {
        $settings = $state['regions'];
        $profiles = array_column($settings['profiles'], null, 'uuid');
        $key = isset($_GET['edit']) && is_string($_GET['edit']) ? sanitize_key($_GET['edit']) : '';
        $url = CCLOAD_Admin_Page::url('profiles');
        if ($allowed && ($key === 'new' || isset($profiles[$key]))) {
            $profile = $profiles[$key] ?? [];
            $copy = $profile && isset($_GET['copy']);
            $new = !$profile || $copy;
            $name = $profile['name'] ?? implode(', ', $profile['codes'] ?? []);
            $values = [
                'name' => $copy ? $name . ' copy' : $name,
                'codes' => $new ? '' : implode(', ', $profile['codes']),
                'js' => $profile['js'] ?? CCLOAD_Admin_Page::template_js($state),
                'enabled' => $profile['enabled'] ?? true,
            ];
            if (isset($_POST['profile_action'], $_POST['profile']) && is_array($_POST['profile'])) {
                $posted = wp_unslash($_POST['profile']);
                foreach (['name', 'codes', 'js'] as $field) {
                    if (is_string($posted[$field] ?? null)) {
                        $values[$field] = $posted[$field];
                    }
                }
                $values['enabled'] = isset($posted['enabled']);
            }
            ?>
            <a href="<?php echo esc_url($url); ?>">← All profiles</a>
            <h2><?php echo $new ? 'Add regional profile' : 'Edit regional profile'; ?></h2>
            <form method="post">
                <?php self::fields($settings); ?>
                <input type="hidden" name="profile_id" value="<?php echo $new ? '' : esc_attr($key); ?>">
                <p><label>Profile name<br><input class="regular-text" name="profile[name]" maxlength="100" required value="<?php echo esc_attr($values['name']); ?>"></label></p>
                <p><label for="ccload-locations">Countries or subdivisions</label></p>
                <textarea id="ccload-locations" class="large-text" rows="3" name="profile[codes]" required aria-describedby="ccload-location-help ccload-location-warning" placeholder="AU, New Zealand, California, New Hampshire, US-TX"><?php echo esc_textarea($values['codes']); ?></textarea>
                <p class="description" id="ccload-location-help">Enter the country or subdivision names or codes returned by your geolocation service, separated by commas. Matching is case-insensitive. Use AU-Victoria to limit Victoria to Australia when the country value is AU.</p>
                <div class="notice notice-warning inline" id="ccload-location-warning"><p><strong>Check your provider’s values.</strong> The loader does not translate names into codes. CA could match Canada or California. You are responsible for verifying that these values match the visitors you intend to reach.</p></div>
                <p><label><input type="checkbox" name="profile[enabled]" value="1" <?php checked($values['enabled']); ?>> Enabled</label></p>
                <label for="ccload-code">Configuration JavaScript</label>
                <p class="description">Save a complete CookieConsent configuration. CSS is shared. Set the mode in this configuration. WP Consent API follows it in the browser. Category mappings are shared.</p>
                <textarea id="ccload-code" data-editor class="large-text code" rows="24" name="profile[js]"><?php echo esc_textarea($values['js']); ?></textarea>
                <p><button class="button button-primary" name="profile_action" value="save">Save profile</button></p>
                <?php if (!$new) : ?>
                    <details><summary>Delete profile</summary>
                        <label><input type="checkbox" name="confirm_delete" value="1"> Delete this profile and its location assignments</label>
                        <button class="button" formnovalidate name="profile_action" value="delete">Confirm deletion</button>
                    </details>
                <?php endif; ?>
            </form>
            <?php
            return;
        }
        ?>
        <h2>Regional profiles</h2>
        <p>Source: <a href="<?php echo esc_url(CCLOAD_Admin_Page::url('location')); ?>"><?php echo esc_html(CCLOAD_Regions::SOURCES[$settings['source']]); ?></a>. The default configuration covers all unmatched locations.</p>
        <?php if ($allowed) : ?>
            <p><a class="button button-primary" href="<?php echo esc_url(add_query_arg('edit', 'new', $url)); ?>">Add profile</a></p>
        <?php endif; ?>
        <table class="widefat striped ccload-profiles"><thead><tr><th>Profile</th><th>Locations</th><th>Status</th><th>Actions</th></tr></thead><tbody>
        <?php if (!$profiles) : ?><tr><td colspan="4">No regional profiles yet. New profiles start with a copy of the default configuration.</td></tr><?php endif; ?>
        <?php foreach ($profiles as $uuid => $row) :
            $edit = add_query_arg('edit', $uuid, $url); ?>
            <tr><td><strong><?php echo esc_html($row['name'] ?? implode(', ', $row['codes'])); ?></strong></td>
                <td><?php echo esc_html(implode(', ', $row['codes'])); ?></td>
                <td><?php echo ($row['enabled'] ?? true) ? 'Enabled' : 'Disabled'; ?></td>
                <td><?php if ($allowed) : ?>
                    <a href="<?php echo esc_url($edit); ?>">Edit</a> · <a href="<?php echo esc_url(add_query_arg('copy', '1', $edit)); ?>">Duplicate</a>
                <?php else : ?>Read-only<?php endif; ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody></table>
        <?php
    }

    public static function save($input) {
        $current = CCLOAD_Regions::settings();
        if (($input['revision'] ?? '') !== hash('sha256', serialize($current))) {
            return 'Regional settings changed in another tab. Reload before saving.';
        }
        $next = $current;
        $rows = array_column($current['profiles'], null, 'uuid');
        foreach ($rows as $id => $row) {
            $rows[$id]['codes'] = implode(',', $row['codes']);
        }
        if (isset($input['profile_action'])) {
            $id = $input['profile_id'] ?? null;
            if (!is_string($id) || ($id !== '' && !isset($rows[$id]))) {
                return 'Unknown profile.';
            }
            if ($input['profile_action'] === 'delete') {
                if ($id === '' || ($input['confirm_delete'] ?? '') !== '1') {
                    return 'Confirm deletion before removing a profile.';
                }
                unset($rows[$id]);
            } elseif ($input['profile_action'] === 'save') {
                $row = $input['profile'] ?? [];
                if (!is_array($row) || !is_string($row['name'] ?? null) || !trim(sanitize_text_field($row['name'])) ||
                    !is_string($row['codes'] ?? null) || !trim($row['codes']) || !is_string($row['js'] ?? null)) {
                    return 'Provide a profile name, locations and configuration.';
                }
                $rows[$id] = ['uuid' => $id, 'name' => sanitize_text_field($row['name']), 'enabled' => isset($row['enabled']),
                    'codes' => $row['codes'], 'js' => $row['js']];
            } else {
                return 'Unknown profile operation.';
            }
        } else {
            foreach (['source', 'country', 'region', 'object'] as $field) {
                $next[$field] = $input[$field] ?? '';
            }
        }
        $next['profiles'] = array_values($rows);
        $next['regions_complete'] = 1;
        $valid = self::validate($next);
        return is_string($valid) ? $valid : CCLOAD_Storage::save(['regions' => $valid]);
    }

    public static function validate($input) {
        $source = $input['source'] ?? null;
        if (!is_string($source) || !isset(CCLOAD_Regions::SOURCES[$source]) ||
            empty($input['regions_complete']) || !is_array($input['profiles'] ?? null)) {
            return 'Incomplete regional settings. Please reload and try again.';
        }
        $next = ['source' => $source, 'object' => '', 'country' => '', 'region' => '', 'profiles' => []];
        foreach (['object', 'country', 'region'] as $key) {
            $value = $input[$key] ?? '';
            if (!is_string($value) || strlen($value) > 160) {
                return 'Invalid location field.';
            }
            $next[$key] = trim($value);
        }
        if ($source === 'javascript') {
            foreach (['object', 'country', 'region'] as $key) {
                if ($key === 'region' && $next[$key] === '') {
                    continue;
                }
                if (!preg_match('/^[a-zA-Z_$][a-zA-Z0-9_$]*(?:\.[a-zA-Z0-9_$-]+)*$/D', $next[$key])
                    || array_intersect(explode('.', $next[$key]), ['__proto__', 'prototype', 'constructor'])) {
                    return 'Enter a global object and valid dot-separated field paths.';
                }
            }
        } elseif ($source === 'cookie') {
            if (!preg_match('/^[a-zA-Z0-9_-]+$/D', $next['country']) || !preg_match('/^[a-zA-Z0-9_-]*$/D', $next['region'])) {
                return 'Enter cookie names using letters, digits, underscores or hyphens.';
            }
        }

        $ids = [];
        $used = [];
        foreach ($input['profiles'] as $row) {
            if (!empty($row['remove'])) {
                continue;
            }
            if (!is_string($row['codes'] ?? null) || !is_string($row['js'] ?? null)) {
                return 'Incomplete regional configuration.';
            }
            if (trim($row['codes']) === '' && trim($row['js']) === '') {
                continue;
            }
            $codes = [];
            foreach (explode(',', $row['codes']) as $raw) {
                if (preg_match('/^\s*$/u', $raw)) {
                    continue;
                }
                $value = CCLOAD_Regions::location_value($raw);
                if ($value === '') {
                    return 'Invalid location value. Use plain names or codes up to 1,024 bytes each.';
                }
                if (CCLOAD_Regions::contains($codes, $value)) {
                    continue;
                }
                if (CCLOAD_Regions::contains($used, $value)) {
                    return sprintf('“%s” is assigned to more than one profile. Assign it to one profile only.', $value);
                }
                $codes[] = $value;
            }
            if (!$codes) {
                return 'Enter at least one country or subdivision name or code.';
            }
            $used = array_merge($used, $codes);
            if (strlen(trim($row['js'])) <= 10) {
                return 'Each profile needs a complete JavaScript configuration.';
            }
            $uuid = $row['uuid'] ?? '';
            if ($uuid === '') {
                $uuid = wp_generate_uuid4();
            }
            if (!is_string($uuid) || !wp_is_uuid($uuid, 4) || isset($ids[$uuid])) {
                return 'Invalid or duplicate profile identifier.';
            }
            $ids[$uuid] = true;
            $meta = [];
            if (array_key_exists('name', $row)) {
                if (!is_string($row['name']) || strlen($row['name']) > 400 || sanitize_text_field($row['name']) === '') {
                    return 'Invalid profile name.';
                }
                $meta['name'] = sanitize_text_field($row['name']);
            }
            if (array_key_exists('enabled', $row)) {
                if (!is_bool($row['enabled'])) {
                    return 'Invalid profile status.';
                }
                $meta['enabled'] = $row['enabled'];
            }
            $next['profiles'][] = [
                'uuid' => $uuid, 'id' => hash('sha256', $row['js']),
                'codes' => $codes, 'js' => $row['js'],
            ] + $meta;
        }
        return $next;
    }
}
