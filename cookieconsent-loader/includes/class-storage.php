<?php
defined('ABSPATH') || exit;

final class CCLOAD_Storage {
    const KEY = 'ccload_storage_v1';
    const LIMIT = 4194304;

    public static function defaults() {
        return [
            'schema' => 1, 'php_fallback' => 'optin', 'js' => '', 'css' => '',
            'gpc' => ['enabled' => false, 'categories' => array_fill_keys(['functional', 'preferences', 'statistics-anonymous', 'statistics', 'marketing'], 'deny')],
            'regions' => ['source' => 'off', 'object' => '', 'country' => '', 'region' => '', 'profiles' => []],
        ];
    }

    public static function read() {
        $state = get_option(self::KEY, []) + self::defaults();
        unset($state['mode']); // Ignore the pre-rc.5 global override.
        return $state;
    }

    public static function name($type, $state = null) {
        $state = $state ?? self::read();
        $prefix = $type === 'js' ? 'config' : 'custom';
        return 'cookieconsent.' . $prefix . '.' . hash('sha256', $state[$type]) . '.' . $type;
    }

    // The database is authoritative. Generate paths exclusively from content.
    private static function manifest($state) {
        $files = [];
        foreach (['js', 'css'] as $type) {
            if ($state[$type] !== '') {
                $files[self::name($type, $state)] = $state[$type];
            }
        }
        foreach ($state['regions']['profiles'] as $row) {
            $files['cookieconsent.region.' . hash('sha256', $row['js']) . '.js'] = $row['js'];
        }
        return $files;
    }

    public static function lock() {
        if (!is_dir(CCLOAD_ASSETS_DIR) && !wp_mkdir_p(CCLOAD_ASSETS_DIR)) {
            return false;
        }
        $lock = @fopen(CCLOAD_ASSETS_DIR . '.ccload.lock', 'c');
        if ($lock && flock($lock, LOCK_EX | LOCK_NB)) {
            return $lock;
        }
        if ($lock) {
            fclose($lock);
        }
        return false;
    }

    private static function generate($state, $verify) {
        foreach (self::manifest($state) as $name => $body) {
            $path = CCLOAD_ASSETS_DIR . $name;
            if (is_readable($path) && (!$verify || hash_file('sha256', $path) === hash('sha256', $body))) {
                continue;
            }
            if (!CCLOAD_Asset_Writer::save($path, $body)) {
                return false;
            }
        }
        return true;
    }

    public static function recover($verify = false) {
        $state = self::read();
        if (!$verify) {
            $missing = false;
            foreach (self::manifest($state) as $name => $body) {
                if (!is_readable(CCLOAD_ASSETS_DIR . $name)) {
                    $missing = true;
                    break;
                }
            }
            if (!$missing) {
                return true;
            }
        }
        $lock = self::lock();
        if (!$lock) {
            return false;
        }
        try {
            return self::generate(self::read(), $verify);
        } finally {
            fclose($lock);
        }
    }

    // Stage immutable assets before switching the database snapshot. Retain
    // superseded files for cached pages until the next scheduled cleanup.
    public static function save($changes, $options = []) {
        $lock = self::lock();
        if (!$lock) {
            return 'Storage is busy or unwritable. Retry or check the uploads folder.';
        }
        try {
            $old = self::read();
            $state = array_replace($old, $changes);
            unset($state['mode']); // Older migration helpers can still supply this key.
            $encoded = json_encode($state);
            if (!$encoded || strlen($encoded) > self::LIMIT) {
                return 'Configuration must be valid UTF-8 and fit within 4 MiB.';
            }
            if (!self::generate($state, true)) {
                return 'Could not generate assets. The previous configuration remains active.';
            }
            $options[self::KEY] = $state;
            $prior = [];
            foreach ($options as $key => $value) {
                $before = get_option($key, null);
                if ($before === $value || ($before === null && get_option($key) === $value)) {
                    continue;
                }
                if (!update_option($key, $value, false) && get_option($key) !== $value) {
                    foreach ($prior as $restore => $original) {
                        if ($original === null) {
                            delete_option($restore);
                        } else {
                            update_option($restore, $original, false);
                        }
                    }
                    return 'Database write failed. Check the saved settings before retrying.';
                }
                $prior[$key] = $before;
            }
            foreach (array_diff_key(self::manifest($old), self::manifest($state)) as $name => $unused) {
                @touch(CCLOAD_ASSETS_DIR . $name);
            }
            return '';
        } finally {
            fclose($lock);
        }
    }

    public static function cleanup($uninstall = false) {
        $lock = self::lock();
        if (!$lock) {
            return;
        }
        try {
            $current = self::manifest(self::read());
            foreach (glob(CCLOAD_ASSETS_DIR . 'cookieconsent.*') ?: [] as $file) {
                $name = basename($file);
                if (!preg_match('/^cookieconsent\.(?:(?:config|region)\.[a-f0-9]{64}\.js|custom\.[a-f0-9]{64}\.css|umd\.js|css)(?:\.[A-Za-z0-9]{24}\.tmp)?$/D', $name)) {
                    continue;
                }
                if (!$uninstall && (isset($current[$name]) || in_array($name, ['cookieconsent.umd.js', 'cookieconsent.css'], true)
                    || filemtime($file) > time() - 7 * DAY_IN_SECONDS)) {
                    continue;
                }
                wp_delete_file($file);
            }
        } finally {
            fclose($lock);
        }
        if ($uninstall) {
            wp_delete_file(CCLOAD_ASSETS_DIR . '.ccload.lock');
        }
    }
}
