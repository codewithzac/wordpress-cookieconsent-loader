<?php

class CCLOAD_GitHub_Updater {
    protected $repo_url;
    protected $assets_dir;

    public function __construct( $args ) {
        $this->repo_url = rtrim($args['repo_url'], '/');
        $this->assets_dir = $args['assets_dir'];
    }

    /**
     * Fetch a list of all releases from GitHub.
     * Returns an array of associative arrays with 'tag_name', 'published_at', etc.
     */
    public function get_all_releases() {
        // Try caching
        $cached = get_transient('ccload_github_releases');
        if ( $cached !== false ) {
            return $cached;
        }

        // Get releases from GitHub
        $response = wp_remote_get($this->repo_url . '/releases', [
            'timeout' => 10,
            'headers' => ['Accept' => 'application/vnd.github.v3+json']
        ]);

        if ( is_wp_error($response) ) {
            return [];
        }

        $code = wp_remote_retrieve_response_code($response);
        if ($code !== 200) {
            return [];
        }
        $data = json_decode(wp_remote_retrieve_body($response), true);
        if (!is_array($data)) {
            return [];
        }
        $filtered = [];
        foreach ($data as $release) {
            if (self::valid_tag($release['tag_name'] ?? null)) {
                $filtered[] = $release;
            }
        }
        if ($filtered) {
            set_transient('ccload_github_releases', $filtered, 12 * HOUR_IN_SECONDS);
        }
        return $filtered;
    }

    public static function valid_tag($tag) {
        return is_string($tag) && preg_match('/^v?(?:[3-9]|[1-9][0-9]+)\.\d+\.\d+(?:[-+][a-zA-Z0-9.+-]+)?$/D', $tag);
    }

    // One GitHub directory response pins both files to the same release snapshot.
    private function get_dist_blobs($version) {
        $url = $this->repo_url . '/contents/dist?ref=' . rawurlencode($version);
        $response = wp_safe_remote_get($url, [
            'timeout' => 15, 'redirection' => 0, 'limit_response_size' => 524288,
            'headers' => ['Accept' => 'application/vnd.github+json'],
        ]);
        if (wp_remote_retrieve_response_code($response) !== 200) {
            return [];
        }
        $entries = json_decode(wp_remote_retrieve_body($response), true);
        $blobs = [];
        foreach ((array) $entries as $entry) {
            if (($entry['type'] ?? '') === 'file' && is_string($entry['name'] ?? null)
                && is_string($entry['sha'] ?? null) && preg_match('/^[a-f0-9]{40}$/D', $entry['sha'])) {
                $blobs[$entry['name']] = $entry['sha'];
            }
        }
        return $blobs;
    }

    public function download_files($version) {
        if (!self::valid_tag($version) || !in_array($version, array_column($this->get_all_releases(), 'tag_name'), true)) {
            return new WP_Error('release', 'Select an available CookieConsent release.');
        }

        $blobs = $this->get_dist_blobs($version);
        if (!isset($blobs['cookieconsent.umd.js'], $blobs['cookieconsent.css'])) {
            return new WP_Error('metadata', 'GitHub could not confirm both release files. Retry later. No files were changed.');
        }
        $base = 'https://cdn.jsdelivr.net/gh/orestbida/cookieconsent@' . $version . '/dist/';
        $files = [];
        foreach (['cookieconsent.umd.js' => 'CookieConsent', 'cookieconsent.css' => '{'] as $name => $marker) {
            $response = wp_safe_remote_get($base . $name, ['timeout' => 20, 'redirection' => 0, 'limit_response_size' => 2097152]);
            $body = wp_remote_retrieve_body($response);
            if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200 ||
                strlen($body) >= 2097152 || strpos($body, $marker) === false || substr(ltrim($body), 0, 1) === '<') {
                return new WP_Error('download', "Could not download valid $name. No files were changed.");
            }
            // Git hashes the blob header and the unmodified file bytes together.
            $actual = sha1('blob ' . strlen($body) . "\0" . $body);
            if (!hash_equals($blobs[$name], $actual)) {
                return new WP_Error('integrity', "Verification of $name against GitHub failed. No files were changed.");
            }
            $files[$name] = $body;
        }

        // Serialize installation and version updates, without locking during network requests.
        $lock = CCLOAD_Storage::lock();
        if (!$lock) {
            return new WP_Error('lock', 'Unable to lock the updater. Please retry.');
        }
        try {
            return $this->install_pair($files, $version);
        } finally {
            fclose($lock);
        }
    }

    const MANIFEST = 'ccload_library_manifest';

    private static function matches($dir, $hashes) {
        foreach (['cookieconsent.umd.js', 'cookieconsent.css'] as $name) {
            $path = $dir . $name;
            if (!is_file($path) || !is_readable($path) || !isset($hashes[$name]) ||
                hash_file('sha256', $path) !== $hashes[$name]) {
                return false;
            }
        }
        return true;
    }

    // No network requests or automatic downloads during manual verification.
    public static function verify_library() {
        $lock = CCLOAD_Storage::lock();
        if (!$lock) {
            return 'Library verification could not obtain the lock. Retry later.';
        }
        try {
            $manifest = get_option(self::MANIFEST);
            if (!$manifest) {
                return 'Generated assets checked. No library hashes recorded. Install or reselect a release to enable library verification.';
            }
            if (($manifest['version'] ?? '') !== get_option('ccload_cookieconsent_version') ||
                !self::matches(CCLOAD_ASSETS_DIR, $manifest['hashes'] ?? [])) {
                return 'CookieConsent library verification failed. Reinstall the intended release and clear caches.';
            }
            return '';
        } finally {
            fclose($lock);
        }
    }

    // WordPress also returns false for an unchanged option. Check the resulting value.
    private static function store($key, $value) {
        if ($value === null) {
            delete_option($key);
        } else {
            update_option($key, $value, false);
        }
        $actual = get_option($key, null);
        return $actual === $value || (is_int($value) && $actual === (string) $value);
    }

    private function install_pair($files, $version) {
        $hashes = [];
        $staged = [];
        $backups = [];
        $changed = [];
        $prior = [];
        $committed = false;
        $restored = true;
        try {
            foreach ($files as $name => $body) {
                $path = $this->assets_dir . $name;
                $hashes[$name] = hash('sha256', $body);
                $staged[$path] = CCLOAD_Asset_Writer::stage($path, $body);
                if (!$staged[$path]) {
                    return new WP_Error('stage', 'Cannot stage the library. Check available space and uploads permissions.');
                }
                if (file_exists($path)) {
                    $old = @file_get_contents($path);
                    if ($old === false || !($backups[$path] = CCLOAD_Asset_Writer::stage($path, $old))) {
                        return new WP_Error('backup', 'Cannot back up the current library. No files changed.');
                    }
                }
            }
            foreach ($staged as $path => $temp) {
                if (!@rename($temp, $path)) {
                    break;
                }
                $changed[] = $path;
            }
            if (count($changed) === count($files) && self::matches($this->assets_dir, $hashes)) {
                $metadata = [
                    self::MANIFEST => ['version' => $version, 'hashes' => $hashes],
                    'ccload_cookieconsent_last_updated' => time(),
                    'ccload_cookieconsent_version' => $version,
                    'ccload_preferred_version' => null,
                ];
                $saved = true;
                foreach ($metadata as $key => $value) {
                    $prior[$key] = get_option($key, null);
                    if (!self::store($key, $value)) {
                        $saved = false;
                        break;
                    }
                }
                $committed = $saved;
            }
        } finally {
            if (!$committed) {
                foreach (array_reverse($changed) as $path) {
                    $ok = isset($backups[$path]) ? @rename($backups[$path], $path) : @unlink($path);
                    if (!$ok) {
                        unset($backups[$path]); // Retain the recovery copy on disk.
                        $restored = false;
                    }
                }
                foreach (array_reverse($prior, true) as $key => $value) {
                    if (!self::store($key, $value)) {
                        $restored = false;
                    }
                }
            }
            foreach (array_merge(array_values($staged), array_values($backups)) as $temp) {
                if ($temp && file_exists($temp)) {
                    @unlink($temp);
                }
            }
        }
        if (!$restored) {
            return new WP_Error('rollback', 'Library rollback incomplete. Reinstall the intended release before use and clear caches.');
        }
        return $committed ? true : new WP_Error('install', 'Could not verify library files or save installation details. Previous installation restored.');
    }
}
