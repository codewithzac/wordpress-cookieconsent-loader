<?php

class CCLOAD_Region_Editor {
    public static function render() {
        $settings = CCLOAD_Regions::settings();
        ?>
        <hr>
        <h2>Regional configurations</h2>
        <p>The default is the saved Configuration JS above. All regions share CSS and, when active, WP Consent API mode and mappings.</p>
        <form method="post">
            <?php wp_nonce_field('ccload_save_regions', 'ccload_regions_nonce'); ?>
            <label>Location source
                <select name="source">
                    <?php foreach (CCLOAD_Regions::SOURCES as $key => $label) : ?>
                        <option value="<?php echo esc_attr($key); ?>" <?php selected($key, $settings['source']); ?>><?php echo esc_html($label); ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <p class="description">Only use headers behind a trusted proxy. Forward location headers or cookies to the uncached REST route. The WordPress filter is ccload_location.</p>
            <details <?php if (in_array($settings['source'], ['javascript', 'cookie'], true)) { echo 'open'; } ?>>
                <summary>JavaScript object or cookie settings</summary>
                <p>For JavaScript, enter a global object name without window. Use dot paths relative to the object, e.g. visitorData, location.country and location.state. For cookies, leave the object blank and enter cookie names instead.</p>
                <?php foreach (['object' => 'Global object', 'country' => 'Country path or cookie', 'region' => 'Subdivision path or cookie (optional)'] as $key => $label) : ?>
                    <p><label><?php echo esc_html($label); ?>
                        <input class="regular-text" name="<?php echo esc_attr($key); ?>" value="<?php echo esc_attr($settings[$key]); ?>">
                    </label></p>
                <?php endforeach; ?>
            </details>
            <p>Enter country or subdivision codes separated by commas. Subdivisions take priority. Save to add another profile. Leave the last row blank to skip it.</p>
            <?php
            $rows = $settings['profiles'];
            $rows[] = ['codes' => [], 'id' => ''];
            foreach ($rows as $index => $profile) :
                $codes = implode(', ', $profile['codes']);
                $path = CCLOAD_Regions::path($profile['id']);
                $js = $codes && is_readable($path) ? file_get_contents($path) : '';
                ?>
                <details <?php if (!$codes) { echo 'open'; } ?>>
                    <summary><strong><?php echo esc_html($codes ?: 'Add configuration'); ?></strong></summary>
                    <p><label>Locations <input class="regular-text" name="profiles[<?php echo (int) $index; ?>][codes]" placeholder="AU, NZ, US-CA" value="<?php echo esc_attr($codes); ?>"></label>
                    <?php if ($codes) : ?>
                        <label><input type="checkbox" name="profiles[<?php echo (int) $index; ?>][remove]" value="1"> Remove profile on save</label>
                    <?php endif; ?></p>
                    <label>Configuration JS
                        <textarea class="large-text code" rows="10" name="profiles[<?php echo (int) $index; ?>][js]"><?php echo esc_textarea($js); ?></textarea>
                    </label>
                </details>
            <?php endforeach; ?>
            <input type="hidden" name="regions_complete" value="1">
            <?php submit_button('Save regional settings'); ?>
        </form>
        <?php
    }

    public static function save($input) {
        $source = $input['source'] ?? null;
        if (!is_string($source) || !isset(CCLOAD_Regions::SOURCES[$source]) ||
            empty($input['regions_complete']) || !is_array($input['profiles'] ?? null)) {
            return 'Incomplete regional settings. Please reload and try again.';
        }
        $next = ['source' => $source, 'profiles' => []];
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

        $files = [];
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
            $codes = array_map('trim', explode(',', strtoupper($row['codes'])));
            foreach ($codes as $code) {
                if (!preg_match('/^[A-Z]{2}(?:-[A-Z0-9]{1,3})?$/D', $code) || isset($used[$code])
                    || in_array(substr($code, 0, 2), ['XX', 'ZZ'], true)) {
                    return 'Use unique location codes such as AU, US or US-CA.';
                }
                $used[$code] = true;
            }
            if (strlen(trim($row['js'])) <= 10) {
                return 'Each profile needs a complete JavaScript configuration.';
            }
            $id = hash('sha256', $row['js']);
            $files[$id] = $row['js'];
            $next['profiles'][] = ['id' => $id, 'codes' => $codes];
        }

        $previous = CCLOAD_Regions::settings();
        foreach ($files as $id => $js) {
            $path = CCLOAD_Regions::path($id);
            if (is_readable($path) && hash_file('sha256', $path) === $id) {
                continue;
            }
            if (!CCLOAD_Asset_Writer::save($path, $js)) {
                return 'Could not write a regional configuration. Existing selections remain active.';
            }
        }
        if ($previous !== $next && !update_option(CCLOAD_Regions::OPTION, $next)) {
            return 'Could not save regional settings.';
        }
        foreach ($previous['profiles'] as $profile) {
            if (!isset($files[$profile['id']]) && preg_match('/^[a-f0-9]{64}$/D', $profile['id'])) {
                wp_delete_file(CCLOAD_Regions::path($profile['id']));
            }
        }
        return '';
    }
}
