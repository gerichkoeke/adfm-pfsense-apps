<?php
/*
 * adfm_dashboard_api.php
 *
 * Endpoint JSON autenticado (somente leitura) para alimentar em tempo real
 * os widgets ADFM estilo FortiOS: System Information, CPU, Memory e Bandwidth.
 * NÃO expõe credenciais, senhas, PSKs ou tokens.
 */

require_once('guiconfig.inc');
if (file_exists('/usr/local/www/includes/functions.inc.php')) {
    require_once('/usr/local/www/includes/functions.inc.php');
}

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

$cpuTotal = null;
$cpuIdle = null;
if (function_exists('cpu_usage')) {
    $rawCpu = (string)cpu_usage();
    if (str_contains($rawCpu, '|')) {
        [$t, $i] = explode('|', $rawCpu, 2);
        if (is_numeric($t) && is_numeric($i)) {
            $cpuTotal = (float)$t;
            $cpuIdle = (float)$i;
        }
    }
}

$loadAvg = function_exists('get_load_average') ? (string)get_load_average() : '';
$memPercent = null;
if (function_exists('mem_usage')) {
    $rawMem = mem_usage();
    if (is_numeric($rawMem)) {
        $memPercent = (int)$rawMem;
    }
}

$statesText = function_exists('get_pfstate') ? (string)get_pfstate(false) : '';
$statesPct = null;
if (function_exists('get_pfstate')) {
    $rawPct = get_pfstate(true);
    if (is_numeric($rawPct)) {
        $statesPct = (int)$rawPct;
    }
}

$uptime = function_exists('get_uptime') ? (string)get_uptime() : '';

$ifdescrs = function_exists('get_configured_interface_with_descr') ? get_configured_interface_with_descr() : [];
if (!is_array($ifdescrs)) {
    $ifdescrs = [];
}
if (function_exists('ipsec_enabled') && ipsec_enabled()) {
    $ifdescrs['enc0'] = 'IPsec';
}

$interfaces = [];
foreach ($ifdescrs as $ifKey => $ifDescr) {
    $realif = function_exists('get_real_interface') ? (string)get_real_interface($ifKey) : (string)$ifKey;
    if ($realif === '') {
        $realif = (string)$ifKey;
    }
    $stats = (function_exists('pfSense_get_interface_stats')) ? @pfSense_get_interface_stats($realif) : null;
    $ip = (function_exists('get_interface_ip') && $ifKey !== 'enc0') ? (string)get_interface_ip($ifKey) : '';

    $interfaces[$ifKey] = [
        'descr' => (string)$ifDescr,
        'realif' => $realif,
        'inbytes' => is_array($stats) ? (float)($stats['inbytes'] ?? 0) : 0.0,
        'outbytes' => is_array($stats) ? (float)($stats['outbytes'] ?? 0) : 0.0,
        'ip' => $ip,
    ];
}

echo json_encode([
    'ts' => microtime(true),
    'system_time' => date('Y/m/d H:i:s'),
    'uptime' => $uptime,
    'cpu' => [
        'total' => $cpuTotal,
        'idle' => $cpuIdle,
        'load_avg' => $loadAvg,
    ],
    'memory' => [
        'percent' => $memPercent,
    ],
    'states' => [
        'text' => $statesText,
        'percent' => $statesPct,
    ],
    'interfaces' => $interfaces,
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
