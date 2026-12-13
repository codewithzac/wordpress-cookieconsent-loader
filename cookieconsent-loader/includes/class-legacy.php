<?php
defined('ABSPATH') || exit;

if (!class_exists('CCLOAD_Legacy')) {
    final class CCLOAD_Legacy {
        public static function capture($dir) {
            $defaults = ['source' => 'off', 'object' => '', 'country' => '', 'region' => '', 'profiles' => []];
            $regions = array_replace($defaults, get_option('ccload_regions', []));
            $data = [
                'schema' => 1, 'js' => '', 'css' => '', 'regions' => $regions,
                'mode' => get_option('ccload_consent_mode', 'opt-in'),
            ];
            foreach (['js' => 'config.js', 'css' => 'custom.css'] as $key => $suffix) {
                $path = $dir . 'cookieconsent.' . $suffix;
                if (is_file($path)) {
                    $data[$key] = file_get_contents($path);
                    if ($data[$key] === false) {
                        return false;
                    }
                }
            }
            foreach ($regions['profiles'] as $index => $row) {
                if (!preg_match('/^[a-f0-9]{64}$/D', $row['id'])) {
                    return false;
                }
                $path = $dir . 'cookieconsent.region.' . $row['id'] . '.js';
                if (!is_readable($path) || ($js = file_get_contents($path)) === false) {
                    return false;
                }
                $data['regions']['profiles'][$index] = [
                    'uuid' => wp_generate_uuid4(), 'id' => hash('sha256', $js),
                    'codes' => $row['codes'], 'js' => $js,
                ];
            }
            return $data;
        }
    }
}
