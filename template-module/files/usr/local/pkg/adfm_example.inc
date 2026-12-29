<?php
/*
 * adfm_example.inc
 *
 * Template base de biblioteca de módulo ADFM para pfSense.
 * Compatível com pfSense CE 2.7.2 / 2.8.x / 2.9.x e Plus 24.03 / 24.11 / 25.x.
 */

if (!function_exists('adfm_example_cfg_get')) {
    function adfm_example_cfg_get(string $path, $default = null)
    {
        if (function_exists('config_get_path')) {
            return config_get_path($path, $default);
        }

        global $config;
        $parts = explode('/', trim($path, '/'));
        $cursor = $config ?? [];
        foreach ($parts as $part) {
            if (!is_array($cursor) || !array_key_exists($part, $cursor)) {
                return $default;
            }
            $cursor = $cursor[$part];
        }
        return $cursor;
    }
}

if (!function_exists('adfm_example_cfg_set')) {
    function adfm_example_cfg_set(string $path, $value): void
    {
        if (function_exists('config_set_path')) {
            config_set_path($path, $value);
            return;
        }

        global $config;
        $parts = explode('/', trim($path, '/'));
        $cursor = &$config;
        foreach ($parts as $part) {
            if (!isset($cursor[$part]) || !is_array($cursor[$part])) {
                $cursor[$part] = [];
            }
            $cursor = &$cursor[$part];
        }
        $cursor = $value;
    }
}

if (!function_exists('adfm_example_status')) {
    function adfm_example_status(): array
    {
        return [
            'module' => 'adfm-example',
            'version' => '1.0.0',
            'hostname' => (string)adfm_example_cfg_get('system/hostname', 'unknown'),
            'domain' => (string)adfm_example_cfg_get('system/domain', 'localdomain'),
            'php_version' => PHP_VERSION,
            'timestamp' => gmdate('c'),
        ];
    }
}
