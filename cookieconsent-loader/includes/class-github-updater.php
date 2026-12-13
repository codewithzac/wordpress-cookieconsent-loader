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

    private static function valid_tag($tag) {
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
            $files[] = $body;
        }

        // Serialize installation and version updates, without locking during network requests.
        $lock = @fopen(__FILE__, 'r');
        if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
            if ($lock) {
                fclose($lock);
            }
            return new WP_Error('lock', 'Unable to lock the updater. Please retry.');
        }
        try {
            $result = $this->install_pair($files[0], $files[1]);
            if (is_wp_error($result)) {
                return $result;
            }
            update_option('ccload_cookieconsent_version', $version);
            update_option('ccload_cookieconsent_last_updated', current_time('timestamp', true));
            return true;
        } finally {
            fclose($lock);
        }
    }

    private function install_pair($js, $css) {
        $script = $this->assets_dir . 'cookieconsent.umd.js';
        $style = $this->assets_dir . 'cookieconsent.css';
        $new_js = CCLOAD_Asset_Writer::stage($script, $js);
        $new_css = CCLOAD_Asset_Writer::stage($style, $css);
        $backup = false;
        $error = new WP_Error('write', 'Could not install CookieConsent. Check available space and asset directory permissions.');
        try {
            if (!$new_js || !$new_css) {
                return $error;
            }
            if (file_exists($script)) {
                $old = @file_get_contents($script);
                if ($old === false || !($backup = CCLOAD_Asset_Writer::stage($script, $old))) {
                    return $error;
                }
            }
            if (!@rename($new_js, $script)) {
                return $error;
            }
            if (!@rename($new_css, $style)) {
                $restored = $backup ? @rename($backup, $script) : @unlink($script);
                if (!$restored) {
                    $backup = false; // Preserve any recovery copy.
                    return new WP_Error('rollback', 'Could not restore the previous JavaScript. Reinstall the library before use.');
                }
                return $error;
            }
            return true;
        } finally {
            foreach ([$new_js, $new_css, $backup] as $temp) {
                if ($temp && file_exists($temp)) {
                    @unlink($temp);
                }
            }
        }
    }
}
