<?php
/*
 * adfm_theme.inc
 *
 * Funções de gestão e reversão segura dos temas visuais ADFM NextGen
 * (Dark & Light) e do preset de Dashboard estilo FortiOS 7.4.
 */

if (!defined('ADFM_THEME_VERSION')) {
    define('ADFM_THEME_VERSION', '1.1.1');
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
        'ADFM-NextGen-Light.css' => [
            'file' => 'ADFM-NextGen-Light.css',
            'label' => 'ADFM NextGen Light (FortiOS 7.4)',
            'description' => 'Sidebar fixa cinza-carvão à esquerda, topo fino e cards planos brancos iguais ao FortiGate 7.4.',
            'swatch_bg' => '#f3f4f6',
            'swatch_card' => '#ffffff',
            'swatch_accent' => '#2f3338',
        ],
        'ADFM-NextGen-Dark.css' => [
            'file' => 'ADFM-NextGen-Dark.css',
            'label' => 'ADFM NextGen Dark (FortiOS 7.4)',
            'description' => 'Variante escura com o mesmo layout FortiOS 7.4 (sidebar fixa, topo fino e gráficos SVG nítidos).',
            'swatch_bg' => '#12151a',
            'swatch_card' => '#1a1e25',
            'swatch_accent' => '#2b82d4',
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

function adfm_theme_list_interfaces(): array
{
    $ifdescrs = function_exists('get_configured_interface_with_descr') ? get_configured_interface_with_descr() : [];
    if (!is_array($ifdescrs)) {
        $ifdescrs = [];
    }
    if (function_exists('ipsec_enabled') && ipsec_enabled()) {
        $ifdescrs['enc0'] = 'IPsec';
    }
    return $ifdescrs;
}

function adfm_theme_has_saved_dashboard(): bool
{
    $prev = adfm_cfg_get(ADFM_THEME_CONFIG_PATH . '/previous_dashboard', null);
    return is_array($prev) && array_key_exists('sequence', $prev);
}

/*
 * Aplica preset de Dashboard estilo FortiOS 7.4 com cards separados:
 * System Information compacto, CPU, Memory, SD-WAN (opcional) e 1 card Bandwidth
 * por interface selecionada. Preserva o layout anterior para rollback em 1 clique.
 */
function adfm_theme_apply_dashboard_preset(array $options = []): array
{
    $columns = isset($options['columns']) ? (int)$options['columns'] : 3;
    $columns = max(2, min(4, $columns));

    $includeSysinfo = array_key_exists('include_sysinfo', $options) ? (bool)$options['include_sysinfo'] : true;
    $includeCpu = array_key_exists('include_cpu', $options) ? (bool)$options['include_cpu'] : true;
    $includeMemory = array_key_exists('include_memory', $options) ? (bool)$options['include_memory'] : true;
    $includeSdwan = array_key_exists('include_sdwan', $options) ? (bool)$options['include_sdwan'] : false;

    $availableIfs = adfm_theme_list_interfaces();
    $selectedIfs = [];
    if (isset($options['bandwidth_interfaces']) && is_array($options['bandwidth_interfaces'])) {
        foreach ($options['bandwidth_interfaces'] as $ifKey) {
            $cleanKey = preg_replace('/[^a-zA-Z0-9_]/', '', (string)$ifKey);
            if ($cleanKey === '') {
                continue;
            }
            if (empty($availableIfs) || isset($availableIfs[$cleanKey])) {
                $selectedIfs[] = $cleanKey;
            }
        }
        $selectedIfs = array_values(array_unique($selectedIfs));
    }

    // Salva snapshot do Dashboard anterior apenas uma vez (preserva o original real)
    if (!adfm_theme_has_saved_dashboard()) {
        $prevSequence = (string)adfm_cfg_get('widgets/sequence', '');
        $prevColumns = (int)adfm_cfg_get('system/webgui/dashboardcolumns', 2);
        adfm_cfg_set(ADFM_THEME_CONFIG_PATH . '/previous_dashboard', [
            'sequence' => $prevSequence,
            'dashboardcolumns' => $prevColumns > 0 ? $prevColumns : 2,
        ]);
    }

    $entries = [];
    if ($includeSysinfo) {
        $entries[] = 'adfm_sysinfo:col1:open:0';
    }
    if ($includeCpu) {
        $col = $columns >= 2 ? 'col2' : 'col1';
        $entries[] = "adfm_cpu:{$col}:open:0";
    }
    if ($includeMemory) {
        $col = $columns >= 3 ? 'col3' : ($columns >= 2 ? 'col2' : 'col1');
        $entries[] = "adfm_memory:{$col}:open:0";
    }
    if ($includeSdwan) {
        $entries[] = 'adfm_sdwan:col1:open:0';
    }

    $widgetsCfg = adfm_cfg_get('widgets', []);
    if (!is_array($widgetsCfg)) {
        $widgetsCfg = [];
    }

    // Remove instâncias antigas adfm_bandwidth-* antes de recriar as selecionadas
    foreach (array_keys($widgetsCfg) as $key) {
        if (str_starts_with((string)$key, 'adfm_bandwidth-')) {
            unset($widgetsCfg[$key]);
        }
    }

    foreach ($selectedIfs as $idx => $ifKey) {
        $colNum = ($idx % $columns) + 1;
        $ifDescr = (string)($availableIfs[$ifKey] ?? strtoupper($ifKey));
        $widgetsCfg["adfm_bandwidth-{$idx}"] = [
            'interface' => $ifKey,
            'descr' => "Bandwidth - {$ifDescr}",
        ];
        $entries[] = "adfm_bandwidth:col{$colNum}:open:{$idx}";
    }

    $sequence = implode(',', $entries);
    $widgetsCfg['sequence'] = $sequence;

    adfm_cfg_set('widgets', $widgetsCfg);
    adfm_cfg_set('system/webgui/dashboardcolumns', $columns);

    if (function_exists('save_widget_settings') && !empty($_SESSION['Username'])) {
        global $user_settings;
        if (!is_array($user_settings)) {
            $user_settings = [];
        }
        $user_settings['widgets'] = $widgetsCfg;
        save_widget_settings($_SESSION['Username'], $user_settings['widgets'], 'ADFM Theme NextGen: preset FortiOS aplicado.');
    }

    if (function_exists('write_config')) {
        write_config("ADFM Theme NextGen: preset de Dashboard FortiOS aplicado ({$columns} colunas, " . count($selectedIfs) . " gráfico(s) Bandwidth).");
    }

    return [
        'ok' => true,
        'columns' => $columns,
        'sequence' => $sequence,
        'bandwidth_interfaces' => $selectedIfs,
    ];
}

function adfm_theme_restore_dashboard(): array
{
    $prev = adfm_cfg_get(ADFM_THEME_CONFIG_PATH . '/previous_dashboard', null);
    $widgetsCfg = adfm_cfg_get('widgets', []);
    if (!is_array($widgetsCfg)) {
        $widgetsCfg = [];
    }

    // Limpa instâncias adfm_bandwidth-*
    foreach (array_keys($widgetsCfg) as $key) {
        if (str_starts_with((string)$key, 'adfm_bandwidth-')) {
            unset($widgetsCfg[$key]);
        }
    }

    if (is_array($prev) && array_key_exists('sequence', $prev)) {
        $restoredSeq = (string)$prev['sequence'];
        $restoredCols = max(1, (int)($prev['dashboardcolumns'] ?? 2));
        $widgetsCfg['sequence'] = $restoredSeq;
        adfm_cfg_set('widgets', $widgetsCfg);
        adfm_cfg_set('system/webgui/dashboardcolumns', $restoredCols);
    } else {
        // Sem backup prévio: remove apenas entradas adfm_* preservando widgets nativos
        $currentSeq = (string)($widgetsCfg['sequence'] ?? '');
        $parts = array_filter(explode(',', $currentSeq), function ($item) {
            $item = trim($item);
            if ($item === '') {
                return false;
            }
            return !str_starts_with($item, 'adfm_sysinfo:')
                && !str_starts_with($item, 'adfm_cpu:')
                && !str_starts_with($item, 'adfm_memory:')
                && !str_starts_with($item, 'adfm_bandwidth:');
        });
        $restoredSeq = implode(',', $parts);
        $restoredCols = (int)adfm_cfg_get('system/webgui/dashboardcolumns', 2);
        $widgetsCfg['sequence'] = $restoredSeq;
        adfm_cfg_set('widgets', $widgetsCfg);
    }

    if (function_exists('save_widget_settings') && !empty($_SESSION['Username'])) {
        global $user_settings;
        if (!is_array($user_settings)) {
            $user_settings = [];
        }
        $user_settings['widgets'] = $widgetsCfg;
        save_widget_settings($_SESSION['Username'], $user_settings['widgets'], 'ADFM Theme NextGen: dashboard restaurado.');
    }

    if (function_exists('write_config')) {
        write_config('ADFM Theme NextGen: layout de Dashboard restaurado.');
    }

    return ['ok' => true, 'sequence' => $restoredSeq, 'columns' => $restoredCols];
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
        'tooltiptext' => 'Ativar temas ADFM NextGen (Dark / Light) e configurar Dashboard estilo FortiOS',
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
