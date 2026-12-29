<?php
/*
 * adfm_theme.inc
 *
 * Funções de gestão e reversão segura dos temas visuais ADFM NextGen
 * (Dark & Light) compatíveis com o sistema nativo de temas do pfSense.
 */

if (!defined('ADFM_THEME_VERSION')) {
    define('ADFM_THEME_VERSION', '1.0.0');
}

if (!defined('ADFM_THEME_CONFIG_PATH')) {
    define('ADFM_THEME_CONFIG_PATH', 'installedpackages/adfm_theme/config/0');
}

if (!function_exists('adfm_cfg_get')) {
    function adfm_cfg_get(string $path, $default = null)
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

if (!function_exists('adfm_cfg_set')) {
    function adfm_cfg_set(string $path, $value): void
    {
        if (function_exists('config_set_path')) {
            config_set_path($path, $value);
            return;
        }

        global $config;
        if (!is_array($config)) {
            $config = [];
        }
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

function adfm_theme_available_themes(): array
{
    return [
        'ADFM-NextGen-Dark.css' => [
            'file' => 'ADFM-NextGen-Dark.css',
            'label' => 'ADFM NextGen Dark',
            'description' => 'Console escuro inspirado em Sophos/Fortinet, com alto contraste e acentos ciano/esmeralda.',
            'swatch_bg' => '#111318',
            'swatch_card' => '#1a1d26',
            'swatch_accent' => '#06b6d4',
        ],
        'ADFM-NextGen-Light.css' => [
            'file' => 'ADFM-NextGen-Light.css',
            'label' => 'ADFM NextGen Light',
            'description' => 'Interface clara limpa com barra superior navy sólida e bordas suaves para uso diurno.',
            'swatch_bg' => '#f3f5f9',
            'swatch_card' => '#ffffff',
            'swatch_accent' => '#182235',
        ],
    ];
}

function adfm_theme_current_css(): string
{
    return (string)adfm_cfg_get('system/webgui/webguicss', 'pfSense.css');
}

function adfm_theme_saved_original_css(): string
{
    return (string)adfm_cfg_get(ADFM_THEME_CONFIG_PATH . '/previous_webguicss', 'pfSense.css');
}

function adfm_theme_activate(string $cssFile): array
{
    $available = adfm_theme_available_themes();
    if (!isset($available[$cssFile])) {
        return ['ok' => false, 'error' => 'Tema inválido selecionado.'];
    }

    $current = adfm_theme_current_css();
    if (!isset($available[$current])) {
        adfm_cfg_set(ADFM_THEME_CONFIG_PATH . '/previous_webguicss', $current !== '' ? $current : 'pfSense.css');
    }

    adfm_cfg_set('system/webgui/webguicss', $cssFile);
    if (function_exists('write_config')) {
        write_config("ADFM Theme NextGen: tema ativado para '{$cssFile}'.");
    }

    return ['ok' => true, 'active' => $cssFile, 'previous' => adfm_theme_saved_original_css()];
}

function adfm_theme_restore_original(): array
{
    $original = adfm_theme_saved_original_css();
    if ($original === '' || str_starts_with($original, 'ADFM-NextGen-')) {
        $original = 'pfSense.css';
    }

    adfm_cfg_set('system/webgui/webguicss', $original);
    if (function_exists('write_config')) {
        write_config("ADFM Theme NextGen: tema restaurado para '{$original}'.");
    }

    return ['ok' => true, 'restored' => $original];
}

function adfm_theme_register_menu(): void
{
    $menus = adfm_cfg_get('installedpackages/menu', []);
    if (!is_array($menus)) {
        $menus = [];
    }
    foreach ($menus as $menu) {
        if (is_array($menu) && (($menu['url'] ?? '') === '/adfm_theme_settings.php')) {
            return;
        }
    }
    $menus[] = [
        'name' => 'ADFM NextGen Theme',
        'tooltiptext' => 'Ativar ou restaurar os temas visuais ADFM NextGen (Dark / Light)',
        'section' => 'System',
        'url' => '/adfm_theme_settings.php',
    ];
    adfm_cfg_set('installedpackages/menu', array_values($menus));
    if (function_exists('write_config')) {
        write_config('ADFM Theme NextGen: menu registrado em System.');
    }
}

function adfm_theme_unregister_menu(): void
{
    $menus = adfm_cfg_get('installedpackages/menu', []);
    if (!is_array($menus)) {
        return;
    }
    $filtered = array_values(array_filter($menus, function ($menu) {
        return !(is_array($menu) && (($menu['url'] ?? '') === '/adfm_theme_settings.php'));
    }));
    if (count($filtered) !== count($menus)) {
        adfm_cfg_set('installedpackages/menu', $filtered);
        if (function_exists('write_config')) {
            write_config('ADFM Theme NextGen: menu removido.');
        }
    }
}
