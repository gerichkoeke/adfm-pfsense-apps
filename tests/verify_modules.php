<?php
/*
 * verify_modules.php
 *
 * Suíte automatizada de verificação estática, segurança, testes unitários
 * (com mocks do pfSense/gwlb.inc) e integridade dos pacotes publicados.
 */

$root = realpath(__DIR__ . '/..');
$repoDir = '/var/www/admixcentral/public/pfsense-repo';
$passed = 0;
$failed = 0;

function check(bool $condition, string $label, string $detail = ''): void
{
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "[PASS] {$label}\n";
    } else {
        $failed++;
        echo "[FAIL] {$label}" . ($detail !== '' ? " — {$detail}" : '') . "\n";
    }
}

/* =====================================================================
 * 1. Sintaxe PHP (.php e .inc)
 * ===================================================================== */
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
$phpFiles = [];
$xmlFiles = [];
$jsonFiles = [];
$cssFiles = [];
$shFiles = [];

foreach ($it as $file) {
    /** @var SplFileInfo $file */
    $path = $file->getPathname();
    if (str_contains($path, '/dist/')) {
        continue;
    }
    $ext = strtolower($file->getExtension());
    if ($ext === 'php' || $ext === 'inc') {
        $phpFiles[] = $path;
    } elseif ($ext === 'xml') {
        $xmlFiles[] = $path;
    } elseif ($ext === 'json') {
        $jsonFiles[] = $path;
    } elseif ($ext === 'css') {
        $cssFiles[] = $path;
    } elseif ($ext === 'sh') {
        $shFiles[] = $path;
    }
}

sort($phpFiles);
foreach ($phpFiles as $f) {
    $out = [];
    $code = 0;
    exec('php -l ' . escapeshellarg($f) . ' 2>&1', $out, $code);
    check($code === 0, 'php -l ' . str_replace($root . '/', '', $f), implode(' ', $out));
}

/* =====================================================================
 * 2. XML, JSON e Shell syntax
 * ===================================================================== */
sort($xmlFiles);
libxml_use_internal_errors(true);
foreach ($xmlFiles as $f) {
    libxml_clear_errors();
    $xml = simplexml_load_file($f);
    $errs = array_map(fn($e) => trim($e->message), libxml_get_errors());
    check($xml !== false, 'XML válido ' . str_replace($root . '/', '', $f), implode('; ', $errs));
}

sort($jsonFiles);
foreach ($jsonFiles as $f) {
    $data = json_decode(file_get_contents($f), true);
    check(is_array($data) && json_last_error() === JSON_ERROR_NONE, 'JSON válido ' . str_replace($root . '/', '', $f), json_last_error_msg());
}

sort($shFiles);
foreach ($shFiles as $f) {
    $out = [];
    $code = 0;
    exec('sh -n ' . escapeshellarg($f) . ' 2>&1', $out, $code);
    check($code === 0, 'sh -n ' . str_replace($root . '/', '', $f), implode(' ', $out));
}

/* =====================================================================
 * 3. Validação CSS (Dark & Light)
 * ===================================================================== */
sort($cssFiles);
foreach ($cssFiles as $f) {
    $css = file_get_contents($f);
    $rel = str_replace($root . '/', '', $f);
    $open = substr_count($css, '{');
    $close = substr_count($css, '}');
    check(str_contains($css, '@import url("/css/pfSense.css");') || str_contains($css, '@import url("/css/pfSense-dark.css");'), "CSS importa base pfSense ({$rel})");
    check($open === $close && $open > 10, "CSS chaves balanceadas ({$rel})", "open={$open} close={$close}");
    check(str_contains($css, '@media (max-width: 991px)') && str_contains($css, '@media (max-width: 767px)'), "CSS responsivo ({$rel})");
    foreach (['svg text', '.nav-tabs', '.header', '.widget-heading-icon', 'ul.context-links', '#topmenu', 'padding-left: 224px'] as $sel) {
        check(str_contains($css, $sel), "CSS cobre seletor crítico '{$sel}' ({$rel})");
    }
}

/* =====================================================================
 * 4. Varredura simples contra segredos/credenciais expostas
 * ===================================================================== */
$secretPatterns = [
    '/BEGIN (RSA|OPENSSH|EC|PRIVATE) KEY/i',
    '/(api_key|api_secret|password|psksecret)\s*[:=]\s*["\'][A-Za-z0-9_\-\/+]{12,}["\']/i',
];
$secretFound = [];
foreach (array_merge($phpFiles, $cssFiles, $shFiles) as $f) {
    if ($f === __FILE__) {
        continue;
    }
    $content = file_get_contents($f);
    foreach ($secretPatterns as $pat) {
        if (preg_match($pat, $content)) {
            $secretFound[] = str_replace($root . '/', '', $f);
        }
    }
}
check(empty($secretFound), 'Nenhuma credencial/chave hardcoded encontrada', implode(', ', $secretFound));

/* =====================================================================
 * 5. Testes unitários com mocks de pfSense/gwlb.inc
 * ===================================================================== */
$GLOBALS['__mock_config'] = [
    'system' => [
        'hostname' => 'lab-fw',
        'domain' => 'local.test',
        'webgui' => ['webguicss' => 'pfSense-dark.css'],
    ],
    'gateways' => [
        'gateway_item' => [
            ['name' => 'WAN1_GW', 'interface' => 'wan', 'gateway' => '192.0.2.1', 'weight' => '2'],
            ['name' => 'WAN2_GW', 'interface' => 'opt1', 'gateway' => '198.51.100.1', 'weight' => '1'],
        ],
        'gateway_group' => [],
    ],
    'filter' => [
        'rule' => [
            ['type' => 'pass', 'interface' => 'lan', 'descr' => 'Regra preexistente', 'source' => ['any' => ''], 'destination' => ['any' => '']],
        ],
    ],
    'installedpackages' => [
        'menu' => [],
    ],
];
$GLOBALS['__write_config_calls'] = 0;
$GLOBALS['__filter_configure_calls'] = 0;
$GLOBALS['__setup_monitor_calls'] = 0;

function config_get_path(string $path, $default = null)
{
    $cursor = $GLOBALS['__mock_config'];
    foreach (explode('/', trim($path, '/')) as $part) {
        if (!is_array($cursor) || !array_key_exists($part, $cursor)) {
            return $default;
        }
        $cursor = $cursor[$part];
    }
    return $cursor;
}

function config_set_path(string $path, $value): void
{
    $cursor = &$GLOBALS['__mock_config'];
    foreach (explode('/', trim($path, '/')) as $part) {
        if (!isset($cursor[$part]) || !is_array($cursor[$part])) {
            $cursor[$part] = [];
        }
        $cursor = &$cursor[$part];
    }
    $cursor = $value;
}

function write_config(string $descr = ''): void
{
    $GLOBALS['__write_config_calls']++;
}

function filter_configure(): void
{
    $GLOBALS['__filter_configure_calls']++;
}

function setup_gateways_monitor(): void
{
    $GLOBALS['__setup_monitor_calls']++;
}

function return_gateways_array(bool $disabled = false, bool $localhost = false): array
{
    return [
        'WAN1_GW' => ['name' => 'WAN1_GW', 'interface' => 'em0', 'friendlyiface' => 'wan', 'gateway' => '192.0.2.1', 'monitor' => '1.1.1.1', 'weight' => 2, 'defaultgw' => true],
        'WAN2_GW' => ['name' => 'WAN2_GW', 'interface' => 'em1', 'friendlyiface' => 'opt1', 'gateway' => '198.51.100.1', 'monitor' => '8.8.8.8', 'weight' => 1],
        'WAN3_GW' => ['name' => 'WAN3_GW', 'interface' => 'em2', 'friendlyiface' => 'opt2', 'gateway' => '203.0.113.1', 'monitor' => '9.9.9.9', 'weight' => 1],
    ];
}

function return_gateways_status(bool $byName = false): array
{
    return [
        'WAN1_GW' => ['name' => 'WAN1_GW', 'monitorip' => '1.1.1.1', 'delay' => '12.4ms', 'stddev' => '2.1ms', 'loss' => '0.0%', 'status' => 'online'],
        'WAN2_GW' => ['name' => 'WAN2_GW', 'monitorip' => '8.8.8.8', 'delay' => '180.0ms', 'stddev' => '45.0ms', 'loss' => '4.5%', 'status' => 'highloss'],
        'WAN3_GW' => ['name' => 'WAN3_GW', 'monitorip' => '9.9.9.9', 'delay' => '0ms', 'stddev' => '0ms', 'loss' => '100.0%', 'status' => 'down'],
    ];
}

function return_gateway_groups_array(): array
{
    $groups = config_get_path('gateways/gateway_group', []);
    $out = [];
    foreach ($groups as $g) {
        $out[$g['name']] = $g;
    }
    return $out;
}

require_once $root . '/modules/sdwan/files/usr/local/pkg/adfm_sdwan.inc';
require_once $root . '/modules/theme-nextgen/files/usr/local/pkg/adfm_theme.inc';

// SD-WAN metrics
$metrics = adfm_sdwan_collect_metrics('corporate_erp');
check($metrics['summary']['total_gateways'] === 3, 'SD-WAN coleta 3 gateways');
check($metrics['summary']['ok'] === 1, 'SD-WAN classifica WAN1_GW como OK');
check($metrics['summary']['violated'] === 1, 'SD-WAN classifica WAN2_GW como Violado');
check($metrics['summary']['offline'] === 1, 'SD-WAN classifica WAN3_GW como Offline');
check($metrics['gateways'][0]['health_score'] === 100, 'SD-WAN score WAN1_GW = 100');
check($metrics['gateways'][2]['health_score'] === 0, 'SD-WAN score WAN3_GW = 0');

// SD-WAN Gateway Group
$grpRes = adfm_sdwan_save_gateway_group([
    'name' => 'SDWAN_FAILOVER',
    'trigger' => 'downlosslatency',
    'descr' => 'Teste Lab',
    'items' => ['WAN1_GW|1', 'WAN2_GW|2'],
]);
check($grpRes['ok'] === true, 'SD-WAN cria Gateway Group de failover');
check(count(config_get_path('gateways/gateway_group', [])) === 1, 'Gateway Group persistido em config.xml');

// SD-WAN thresholds validation
$badTh = adfm_sdwan_save_gateway_thresholds('WAN1_GW', ['latencylow' => 500, 'latencyhigh' => 200]);
check($badTh['ok'] === false, 'SD-WAN rejeita latencylow >= latencyhigh');
$goodTh = adfm_sdwan_save_gateway_thresholds('WAN1_GW', ['latencylow' => 100, 'latencyhigh' => 300, 'losslow' => 5, 'losshigh' => 15, 'weight' => 3]);
check($goodTh['ok'] === true && $GLOBALS['__setup_monitor_calls'] === 1, 'SD-WAN atualiza thresholds e recarrega dpinger');

// SD-WAN PBR explicit confirmation enforcement
$writesBefore = $GLOBALS['__write_config_calls'];
$filtersBefore = $GLOBALS['__filter_configure_calls'];
$rulesBefore = count(config_get_path('filter/rule', []));

$denied = adfm_sdwan_apply_pbr_rule([
    'interface' => 'lan',
    'gateway' => 'SDWAN_FAILOVER',
    'protocol' => 'tcp',
    'source' => 'any',
    'destination' => 'any',
    'dst_port' => '443',
], false);
check($denied['ok'] === false && ($denied['confirmation_required'] ?? false) === true, 'PBR bloqueia alteração sem confirmação explícita');
check($GLOBALS['__write_config_calls'] === $writesBefore, 'PBR negado não chamou write_config()');
check($GLOBALS['__filter_configure_calls'] === $filtersBefore, 'PBR negado não chamou filter_configure()');
check(count(config_get_path('filter/rule', [])) === $rulesBefore, 'PBR negado não modificou filter/rule');

$allowed = adfm_sdwan_apply_pbr_rule([
    'interface' => 'lan',
    'gateway' => 'SDWAN_FAILOVER',
    'protocol' => 'tcp',
    'source' => '10.0.0.0/24',
    'destination' => 'any',
    'dst_port' => '443',
    'descr' => 'ERP via SD-WAN',
], true);
check($allowed['ok'] === true && $allowed['mode'] === 'created', 'PBR permite criação com confirmação explícita');
check($GLOBALS['__write_config_calls'] === $writesBefore + 1, 'PBR confirmado chamou write_config()');
check($GLOBALS['__filter_configure_calls'] === $filtersBefore + 1, 'PBR confirmado chamou filter_configure()');
check(count(adfm_sdwan_list_pbr_rules()) === 1, 'adfm_sdwan_list_pbr_rules() lista regra criada');

// Menus SD-WAN
adfm_sdwan_register_menu();
adfm_sdwan_register_menu();
$sdwanMenus = array_filter(config_get_path('installedpackages/menu', []), fn($m) => ($m['url'] ?? '') === '/adfm_sdwan.php');
check(count($sdwanMenus) === 1, 'Menu SD-WAN registrado sem duplicidade');
adfm_sdwan_unregister_menu();
$sdwanMenusAfter = array_filter(config_get_path('installedpackages/menu', []), fn($m) => ($m['url'] ?? '') === '/adfm_sdwan.php');
check(count($sdwanMenusAfter) === 0, 'Menu SD-WAN removido no unregister');

// Classificação de links (WAN, MPLS, IPsec VTI, OpenVPN, WireGuard)
check(adfm_sdwan_classify_link(['interface' => 'em0', 'name' => 'WAN_FIBRA'])['link_type'] === 'wan', 'Classifica WAN Internet');
check(adfm_sdwan_classify_link(['interface' => 'em3', 'name' => 'LINK_MPLS_DC'])['link_type'] === 'mpls', 'Classifica MPLS');
check(adfm_sdwan_classify_link(['interface' => 'ipsec1000', 'name' => 'VTI_MATRIZ'])['link_type'] === 'ipsec_vti', 'Classifica IPsec VTI');
check(adfm_sdwan_classify_link(['interface' => 'ovpnc1', 'name' => 'OVPN_SP'])['link_type'] === 'openvpn', 'Classifica OpenVPN');
check(adfm_sdwan_classify_link(['interface' => 'tun_wg0', 'name' => 'WG_CLOUD'])['link_type'] === 'wireguard', 'Classifica WireGuard');

// Descoberta VPN (garantindo ZERO vazamento de PSK/privatekey)
$GLOBALS['__mock_config']['interfaces'] = [
    'opt3' => ['if' => 'ipsec1000', 'descr' => 'VTI_DC1'],
    'opt4' => ['if' => 'ovpnc1', 'descr' => 'OVPN_DC2'],
];
$GLOBALS['__mock_config']['gateways']['gateway_item'][] = ['name' => 'GW_VTI_DC1', 'interface' => 'opt3', 'gateway' => '169.254.1.1', 'weight' => '1'];
$GLOBALS['__mock_config']['gateways']['gateway_item'][] = ['name' => 'GW_OVPN_DC2', 'interface' => 'opt4', 'gateway' => '10.250.0.1', 'weight' => '1'];
$GLOBALS['__mock_config']['ipsec'] = [
    'phase1' => [
        ['ikeid' => '1', 'descr' => 'DC1 VTI', 'remote-gateway' => '198.51.100.10', 'pre-shared-key' => 'SUPER_SECRET_PSK_12345'],
        ['ikeid' => '2', 'descr' => 'DC2 Policy', 'remote-gateway' => '203.0.113.20', 'pre-shared-key' => 'ANOTHER_SECRET_99999'],
    ],
    'phase2' => [
        ['ikeid' => '1', 'mode' => 'vti'],
        ['ikeid' => '2', 'mode' => 'tunnel'],
    ],
];
$GLOBALS['__mock_config']['openvpn'] = [
    'openvpn-client' => [
        ['vpnid' => '1', 'description' => 'Backup OVPN', 'server_addr' => 'vpn.example.net', 'auth_pass' => 'OVPN_SECRET_PASS'],
    ],
];
$GLOBALS['__mock_config']['installedpackages']['wireguard'] = [
    'tunnels' => [
        'item' => [
            ['name' => 'tun_wg0', 'descr' => 'WG Cloud', 'enabled' => 'yes', 'privatekey' => 'WG_SUPER_PRIVATE_KEY'],
        ],
    ],
];
$discovered = adfm_sdwan_discover_vpn_tunnels();
$discJson = json_encode($discovered);
check(count($discovered) === 4, 'Descoberta VPN encontra IPsec VTI, Policy-Based, OpenVPN e WireGuard');
check($discovered[0]['sdwan_ready'] === true && $discovered[0]['gateway'] === 'GW_VTI_DC1', 'IPsec VTI com interface e gateway marcado como Pronto');
check($discovered[1]['sdwan_ready'] === false, 'IPsec Policy-Based marcado como Pendente');
check($discovered[2]['sdwan_ready'] === true && $discovered[2]['gateway'] === 'GW_OVPN_DC2', 'OpenVPN com interface e gateway marcado como Pronto');
check(!str_contains($discJson, 'SUPER_SECRET_PSK') && !str_contains($discJson, 'OVPN_SECRET_PASS') && !str_contains($discJson, 'WG_SUPER_PRIVATE_KEY'), 'Descoberta VPN não vaza PSK/senhas/chaves privadas');

// Zonas SD-WAN (load_balance + hybrid) e exclusão protegida
$zoneRes = adfm_sdwan_save_zone([
    'name' => 'SDWAN_OVERLAY_DC',
    'zone_type' => 'hybrid',
    'strategy' => 'load_balance',
    'trigger' => 'downlosslatency',
    'sla_profile' => 'overlay_vpn',
    'descr' => 'Balanceamento MPLS + VPNs',
    'members' => [
        ['gateway' => 'GW_VTI_DC1', 'tier' => '2', 'weight' => 3],
        ['gateway' => 'GW_OVPN_DC2', 'tier' => '3', 'weight' => 2],
        ['gateway' => 'WAN1_GW', 'tier' => '1', 'weight' => 1],
    ],
]);
check($zoneRes['ok'] === true, 'Zona SD-WAN salva com sucesso');
check($zoneRes['zone']['members'][0]['tier'] === 1 && $zoneRes['zone']['members'][1]['tier'] === 1, 'Estratégia load_balance força todos os membros em Tier 1');
$gwVti = array_values(array_filter(config_get_path('gateways/gateway_item', []), fn($g) => ($g['name'] ?? '') === 'GW_VTI_DC1'))[0] ?? [];
check(($gwVti['weight'] ?? '') === '3', 'Zona SD-WAN sincronizou peso no gateway_item');
$metricsWithZone = adfm_sdwan_collect_metrics('overlay_vpn');
check(($metricsWithZone['summary']['total_zones'] ?? 0) === 1, 'collect_metrics() reporta 1 Zona SD-WAN');

// Bloquear exclusão de gateway group em uso por regra PBR
$GLOBALS['__mock_config']['filter']['rule'][] = ['type' => 'pass', 'interface' => 'lan', 'gateway' => 'SDWAN_OVERLAY_DC', 'descr' => 'PBR Zona'];
$delBlocked = adfm_sdwan_delete_zone('SDWAN_OVERLAY_DC', true);
check($delBlocked['ok'] === false && ($delBlocked['in_use'] ?? false) === true, 'delete_zone() bloqueia remoção de grupo em uso por regra');
$delZoneOnly = adfm_sdwan_delete_zone('SDWAN_OVERLAY_DC', false);
check($delZoneOnly['ok'] === true && count(adfm_sdwan_get_zones()) === 0, 'delete_zone() remove zona preservando grupo em uso');

// Theme activate & restore
$badTheme = adfm_theme_activate('../../etc/passwd');
check($badTheme['ok'] === false, 'Tema rejeita arquivo inválido / path traversal');
$actDark = adfm_theme_activate('ADFM-NextGen-Dark.css');
check($actDark['ok'] === true && adfm_theme_current_css() === 'ADFM-NextGen-Dark.css', 'Tema ativa ADFM-NextGen-Dark.css');
check(adfm_theme_saved_original_css() === 'pfSense-dark.css', 'Tema preserva webguicss original (pfSense-dark.css)');
$actLight = adfm_theme_activate('ADFM-NextGen-Light.css');
check($actLight['ok'] === true && adfm_theme_saved_original_css() === 'pfSense-dark.css', 'Troca Dark->Light mantém tema original salvo');
$restored = adfm_theme_restore_original();
check($restored['ok'] === true && adfm_theme_current_css() === 'pfSense-dark.css', 'Tema restaura webguicss original corretamente');

adfm_theme_register_menu();
$themeMenus = array_filter(config_get_path('installedpackages/menu', []), fn($m) => ($m['url'] ?? '') === '/adfm_theme_settings.php');
check(count($themeMenus) === 1, 'Menu Theme registrado');
adfm_theme_unregister_menu();
$themeMenusAfter = array_filter(config_get_path('installedpackages/menu', []), fn($m) => ($m['url'] ?? '') === '/adfm_theme_settings.php');
check(count($themeMenusAfter) === 0, 'Menu Theme removido no unregister');

// Preset de Dashboard estilo FortiOS (cards separados + Bandwidth por interface) e rollback
$GLOBALS['__mock_config']['widgets'] = ['sequence' => 'system_information:col1:open:0,traffic_graphs:col2:open:0'];
$GLOBALS['__mock_config']['system']['webgui']['dashboardcolumns'] = 2;

$presetRes = adfm_theme_apply_dashboard_preset([
    'columns' => 3,
    'include_sysinfo' => true,
    'include_cpu' => true,
    'include_memory' => true,
    'include_sdwan' => true,
    'bandwidth_interfaces' => ['wan', 'lan', 'opt1'],
]);
check($presetRes['ok'] === true && $presetRes['columns'] === 3, 'Preset Dashboard aplica 3 colunas');
check(str_contains($presetRes['sequence'], 'adfm_sysinfo:col1:open:0'), 'Preset inclui card System Information compacto');
check(str_contains($presetRes['sequence'], 'adfm_cpu:col2:open:0'), 'Preset inclui card CPU separado');
check(str_contains($presetRes['sequence'], 'adfm_memory:col3:open:0'), 'Preset inclui card Memory separado');
check(str_contains($presetRes['sequence'], 'adfm_bandwidth:col1:open:0') && str_contains($presetRes['sequence'], 'adfm_bandwidth:col2:open:1') && str_contains($presetRes['sequence'], 'adfm_bandwidth:col3:open:2'), 'Preset cria 3 cards Bandwidth independentes');
check((config_get_path('widgets/adfm_bandwidth-0/interface') === 'wan') && (config_get_path('widgets/adfm_bandwidth-1/interface') === 'lan') && (config_get_path('widgets/adfm_bandwidth-2/interface') === 'opt1'), 'Cada card Bandwidth salvo com sua própria interface');
check(adfm_theme_has_saved_dashboard() === true, 'Preset preserva layout anterior para rollback');

$restoredDash = adfm_theme_restore_dashboard();
check($restoredDash['ok'] === true && $restoredDash['sequence'] === 'system_information:col1:open:0,traffic_graphs:col2:open:0', 'Rollback restaura sequence original do Dashboard');
check((int)config_get_path('system/webgui/dashboardcolumns') === 2, 'Rollback restaura dashboardcolumns original');
check(config_get_path('widgets/adfm_bandwidth-0') === null, 'Rollback remove instâncias adfm_bandwidth-*');

/* =====================================================================
 * 6. Checksums SHA-256, extração limpa e validação dos pacotes .pkg
 * ===================================================================== */
foreach ([$repoDir . '/releases/v1.2.0', $repoDir . '/releases/latest/download'] as $releasePath) {
    if (is_dir($releasePath)) {
        $out = [];
        $code = 0;
        exec('cd ' . escapeshellarg($releasePath) . ' && sha256sum -c SHA256SUMS 2>&1', $out, $code);
        check($code === 0, 'sha256sum -c SHA256SUMS em ' . str_replace('/var/www/admixcentral/', '', $releasePath), implode('; ', array_slice($out, -5)));
    } else {
        check(false, 'Diretório de release existe: ' . $releasePath);
    }
}

$latestDownload = $repoDir . '/releases/latest/download';
if (is_dir($latestDownload)) {
    $tmpExtract = sys_get_temp_dir() . '/adfm-extract-' . bin2hex(random_bytes(4));
    mkdir($tmpExtract, 0755, true);
    $tarSuite = $latestDownload . '/pfSense-pkg-adfm-suite-1.2.0.tar.gz';
    $out = [];
    $code = 0;
    exec('tar -xzf ' . escapeshellarg($tarSuite) . ' -C ' . escapeshellarg($tmpExtract) . ' 2>&1', $out, $code);
    check($code === 0, 'Extração limpa do tarball suite', implode('; ', $out));
    check(file_exists($tmpExtract . '/usr/local/pkg/adfm_sdwan.inc'), 'Suite contém adfm_sdwan.inc');
    check(file_exists($tmpExtract . '/usr/local/www/adfm_sdwan_zones.php'), 'Suite contém adfm_sdwan_zones.php');
    check(file_exists($tmpExtract . '/usr/local/www/css/ADFM-NextGen-Dark.css'), 'Suite contém ADFM-NextGen-Dark.css');
    check(file_exists($tmpExtract . '/usr/local/www/css/ADFM-NextGen-Light.css'), 'Suite contém ADFM-NextGen-Light.css');
    check(file_exists($tmpExtract . '/usr/local/www/adfm_dashboard_api.php'), 'Suite contém adfm_dashboard_api.php');
    check(file_exists($tmpExtract . '/usr/local/www/widgets/widgets/adfm_sysinfo.widget.php'), 'Suite contém adfm_sysinfo.widget.php');
    check(file_exists($tmpExtract . '/usr/local/www/widgets/widgets/adfm_cpu.widget.php'), 'Suite contém adfm_cpu.widget.php');
    check(file_exists($tmpExtract . '/usr/local/www/widgets/widgets/adfm_memory.widget.php'), 'Suite contém adfm_memory.widget.php');
    check(file_exists($tmpExtract . '/usr/local/www/widgets/widgets/adfm_bandwidth.widget.php'), 'Suite contém adfm_bandwidth.widget.php');
    foreach (['adfm_cpu.widget.php', 'adfm_memory.widget.php', 'adfm_bandwidth.widget.php'] as $wf) {
        $src = file_get_contents($root . '/modules/theme-nextgen/files/usr/local/www/widgets/widgets/' . $wf);
        check(str_contains($src, 'fill=') && str_contains($src, 'stroke=') && !str_contains($src, 'preserveAspectRatio="none"'), "Widget {$wf} tem SVG autocontido (fill/stroke inline e sem distorção)");
    }
    exec('rm -rf ' . escapeshellarg($tmpExtract));

    // Validação estrutural completa dos 15 pacotes nativos FreeBSD (.pkg)
    $pyValidator = <<<'PY'
import hashlib, json, subprocess, sys, tarfile, tempfile
from pathlib import Path

base = Path(sys.argv[1])
expected_abi = {
    "2.7.2": 14,
    "2.8.1": 15,
    "2.9.2": 16,
    "24.11": 15,
    "25.07": 15,
}
keys = ["adfm-sdwan", "adfm-theme-nextgen", "adfm-suite"]
checked = 0
errors = []

for ver, fb_major in expected_abi.items():
    for key in keys:
        pkg_path = base / f"pfSense-{ver}-pkg-{key}.pkg"
        if not pkg_path.is_file():
            errors.append(f"ausente: {pkg_path.name}")
            continue

        magic = pkg_path.read_bytes()[:4].hex()
        if magic != "28b52ffd":
            errors.append(f"{pkg_path.name}: magic inválido {magic}")
            continue

        with tempfile.NamedTemporaryFile(suffix=".tar") as tmp_tar:
            subprocess.run(["zstd", "-q", "-d", "-f", str(pkg_path), "-o", tmp_tar.name], check=True)
            with tarfile.open(tmp_tar.name, "r:") as tf:
                members = tf.getmembers()
                names = [m.name for m in members]
                if len(names) < 3 or names[0] != "+COMPACT_MANIFEST" or names[1] != "+MANIFEST":
                    errors.append(f"{pkg_path.name}: ordem inválida {names[:3]}")
                    continue

                compact = json.loads(tf.extractfile("+COMPACT_MANIFEST").read().decode("utf-8"))
                full = json.loads(tf.extractfile("+MANIFEST").read().decode("utf-8"))

                want_abi = f"FreeBSD:{fb_major}:*"
                want_arch = f"freebsd:{fb_major}:*"
                if compact.get("abi") != want_abi or full.get("abi") != want_abi:
                    errors.append(f"{pkg_path.name}: abi != {want_abi}")
                if compact.get("arch") != want_arch or full.get("arch") != want_arch:
                    errors.append(f"{pkg_path.name}: arch != {want_arch}")

                payload_members = members[2:]
                total_size = 0
                for pm in payload_members:
                    if not pm.name.startswith("/usr/local/"):
                        errors.append(f"{pkg_path.name}: payload sem /usr/local/: {pm.name}")
                    content = tf.extractfile(pm).read()
                    total_size += len(content)
                    expected_hash = "1$" + hashlib.sha256(content).hexdigest()
                    if full.get("files", {}).get(pm.name) != expected_hash:
                        errors.append(f"{pkg_path.name}: hash divergente para {pm.name}")
                if full.get("flatsize") != total_size or compact.get("flatsize") != total_size:
                    errors.append(f"{pkg_path.name}: flatsize divergente")

                for script_name in ("post-install", "deinstall"):
                    script_body = full.get("scripts", {}).get(script_name, "")
                    if not script_body:
                        errors.append(f"{pkg_path.name}: script {script_name} ausente")
                        continue
                    with tempfile.NamedTemporaryFile("w", suffix=".sh") as sf:
                        sf.write(script_body)
                        sf.flush()
                        rc = subprocess.run(["sh", "-n", sf.name], capture_output=True)
                        if rc.returncode != 0:
                            errors.append(f"{pkg_path.name}: sh -n falhou em {script_name}: {rc.stderr.decode()}")

                checked += 1

if errors:
    print("\n".join(errors))
    sys.exit(1)
print(f"OK:{checked}")
PY;
    $out = [];
    $code = 0;
    exec('python3 -c ' . escapeshellarg($pyValidator) . ' ' . escapeshellarg($latestDownload) . ' 2>&1', $out, $code);
    check($code === 0 && trim(implode('', $out)) === 'OK:15', 'Todos os 15 pacotes .pkg válidos (zstd, manifestos, ABI 14/15/16, hashes 1$<sha256>, scripts sh -n)', implode('; ', $out));
}

echo "\n==> Resumo: {$passed} passaram, {$failed} falharam.\n";
exit($failed === 0 ? 0 : 1);
