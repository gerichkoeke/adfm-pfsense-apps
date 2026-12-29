<?php
/*
 * adfm_sdwan.inc
 *
 * Biblioteca de gestão SD-WAN aditiva para pfSense.
 * Integra-se às APIs nativas (/etc/inc/gwlb.inc, dpinger, Gateway Groups e PBR)
 * sem modificar arquivos do núcleo do pfSense.
 *
 * Versões alvo:
 *   - pfSense CE: 2.7.2, 2.8.x, 2.9.x
 *   - pfSense Plus: 24.03, 24.11, 25.x
 *   - FreeBSD 14/15, PHP 8.2/8.3
 */

if (!defined('ADFM_SDWAN_VERSION')) {
    define('ADFM_SDWAN_VERSION', '1.0.2');
}

if (!defined('ADFM_SDWAN_CONFIG_PATH')) {
    define('ADFM_SDWAN_CONFIG_PATH', 'installedpackages/adfm_sdwan/config/0');
}

/*
 * Wrappers de compatibilidade config_get_path / config_set_path / config_del_path
 * (pfSense 2.7.2+ com fallback para $config legado).
 */
if (!function_exists('adfm_cfg_get')) {
    function adfm_cfg_get(string $path, $default = null)
    {
        if (function_exists('config_get_path')) {
            return config_get_path($path, $default);
        }

        global $config;
        $trimmed = trim($path, '/');
        if ($trimmed === '') {
            return $config ?? $default;
        }
        $parts = explode('/', $trimmed);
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

if (!function_exists('adfm_cfg_del')) {
    function adfm_cfg_del(string $path): void
    {
        if (function_exists('config_del_path')) {
            config_del_path($path);
            return;
        }

        global $config;
        if (!is_array($config)) {
            return;
        }
        $parts = explode('/', trim($path, '/'));
        $last = array_pop($parts);
        $cursor = &$config;
        foreach ($parts as $part) {
            if (!isset($cursor[$part]) || !is_array($cursor[$part])) {
                return;
            }
            $cursor = &$cursor[$part];
        }
        unset($cursor[$last]);
    }
}

function adfm_sdwan_load_gwlb(): void
{
    if (!function_exists('return_gateways_array') && file_exists('/etc/inc/gwlb.inc')) {
        require_once('/etc/inc/gwlb.inc');
    }
}

function adfm_sdwan_default_sla_profiles(): array
{
    return [
        [
            'id' => 'voice_voip',
            'name' => 'Voz / VoIP',
            'max_latency_ms' => 50.0,
            'max_jitter_ms' => 15.0,
            'max_loss_pct' => 1.0,
            'warn_ratio' => 0.75,
        ],
        [
            'id' => 'corporate_erp',
            'name' => 'ERP / Corporativo',
            'max_latency_ms' => 120.0,
            'max_jitter_ms' => 30.0,
            'max_loss_pct' => 2.0,
            'warn_ratio' => 0.75,
        ],
        [
            'id' => 'internet_general',
            'name' => 'Internet Geral',
            'max_latency_ms' => 200.0,
            'max_jitter_ms' => 50.0,
            'max_loss_pct' => 5.0,
            'warn_ratio' => 0.75,
        ],
    ];
}

function adfm_sdwan_get_sla_profiles(): array
{
    $stored = adfm_cfg_get(ADFM_SDWAN_CONFIG_PATH . '/sla_profiles', null);
    if (!is_array($stored) || empty($stored)) {
        return adfm_sdwan_default_sla_profiles();
    }

    $normalized = [];
    foreach ($stored as $profile) {
        if (!is_array($profile) || empty($profile['id']) || empty($profile['name'])) {
            continue;
        }
        $normalized[] = [
            'id' => preg_replace('/[^a-zA-Z0-9_-]/', '', (string)$profile['id']),
            'name' => trim((string)$profile['name']),
            'max_latency_ms' => max(1.0, (float)($profile['max_latency_ms'] ?? 150.0)),
            'max_jitter_ms' => max(1.0, (float)($profile['max_jitter_ms'] ?? 30.0)),
            'max_loss_pct' => max(0.1, min(100.0, (float)($profile['max_loss_pct'] ?? 5.0))),
            'warn_ratio' => max(0.3, min(0.95, (float)($profile['warn_ratio'] ?? 0.75))),
        ];
    }

    return !empty($normalized) ? $normalized : adfm_sdwan_default_sla_profiles();
}

function adfm_sdwan_save_sla_profile(array $payload): array
{
    $id = preg_replace('/[^a-zA-Z0-9_-]/', '', strtolower(trim((string)($payload['id'] ?? ''))));
    $name = trim((string)($payload['name'] ?? ''));
    if ($id === '' || $name === '') {
        return ['ok' => false, 'error' => 'Identificador e nome do perfil SLA são obrigatórios.'];
    }

    $maxLatency = (float)($payload['max_latency_ms'] ?? 0);
    $maxJitter = (float)($payload['max_jitter_ms'] ?? 0);
    $maxLoss = (float)($payload['max_loss_pct'] ?? -1);
    $warnRatio = isset($payload['warn_ratio']) ? (float)$payload['warn_ratio'] : 0.75;

    if ($maxLatency <= 0 || $maxLatency > 5000) {
        return ['ok' => false, 'error' => 'Latência máxima deve estar entre 1 e 5000 ms.'];
    }
    if ($maxJitter <= 0 || $maxJitter > 2000) {
        return ['ok' => false, 'error' => 'Jitter máximo deve estar entre 1 e 2000 ms.'];
    }
    if ($maxLoss < 0 || $maxLoss > 100) {
        return ['ok' => false, 'error' => 'Perda máxima deve estar entre 0 e 100%.'];
    }

    $profiles = adfm_sdwan_get_sla_profiles();
    $updated = false;
    $entry = [
        'id' => $id,
        'name' => $name,
        'max_latency_ms' => round($maxLatency, 2),
        'max_jitter_ms' => round($maxJitter, 2),
        'max_loss_pct' => round($maxLoss, 2),
        'warn_ratio' => round(max(0.3, min(0.95, $warnRatio)), 2),
    ];

    foreach ($profiles as $idx => $existing) {
        if ($existing['id'] === $id) {
            $profiles[$idx] = $entry;
            $updated = true;
            break;
        }
    }
    if (!$updated) {
        $profiles[] = $entry;
    }

    adfm_cfg_set(ADFM_SDWAN_CONFIG_PATH . '/sla_profiles', array_values($profiles));
    if (function_exists('write_config')) {
        write_config("ADFM SD-WAN: perfil SLA '{$id}' salvo.");
    }

    return ['ok' => true, 'profile' => $entry, 'updated' => $updated];
}

function adfm_sdwan_parse_numeric_metric($raw): ?float
{
    if ($raw === null || $raw === '') {
        return null;
    }
    if (is_numeric($raw)) {
        return (float)$raw;
    }
    if (preg_match('/-?\d+(?:\.\d+)?/', (string)$raw, $matches)) {
        return (float)$matches[0];
    }
    return null;
}

function adfm_sdwan_evaluate_sla(?float $delayMs, ?float $jitterMs, ?float $lossPct, string $rawStatus, array $profile): array
{
    $statusLower = strtolower(trim($rawStatus));
    $offlineStatuses = ['down', 'offline', 'force_down'];
    if (in_array($statusLower, $offlineStatuses, true) || ($lossPct !== null && $lossPct >= 100.0)) {
        return [
            'sla_status' => 'Offline',
            'score' => 0,
            'reasons' => ['Gateway offline ou com 100% de perda.'],
        ];
    }

    if ($statusLower === 'pending' || ($delayMs === null && $jitterMs === null && $lossPct === null)) {
        return [
            'sla_status' => 'Degradado',
            'score' => 50,
            'reasons' => ['Aguardando amostras do dpinger.'],
        ];
    }

    $maxLat = (float)$profile['max_latency_ms'];
    $maxJit = (float)$profile['max_jitter_ms'];
    $maxLoss = (float)$profile['max_loss_pct'];
    $warnRatio = (float)($profile['warn_ratio'] ?? 0.75);

    $violated = [];
    $degraded = [];
    $score = 100.0;

    if ($delayMs !== null) {
        if ($delayMs > $maxLat) {
            $violated[] = sprintf('Latência %.1f ms > SLA %.1f ms', $delayMs, $maxLat);
            $score -= min(40.0, 20.0 + (($delayMs - $maxLat) / max($maxLat, 1.0)) * 20.0);
        } elseif ($delayMs >= $maxLat * $warnRatio) {
            $degraded[] = sprintf('Latência elevada (%.1f ms)', $delayMs);
            $score -= 12.0;
        }
    }

    if ($jitterMs !== null) {
        if ($jitterMs > $maxJit) {
            $violated[] = sprintf('Jitter %.1f ms > SLA %.1f ms', $jitterMs, $maxJit);
            $score -= min(25.0, 12.0 + (($jitterMs - $maxJit) / max($maxJit, 1.0)) * 13.0);
        } elseif ($jitterMs >= $maxJit * $warnRatio) {
            $degraded[] = sprintf('Jitter elevado (%.1f ms)', $jitterMs);
            $score -= 8.0;
        }
    }

    if ($lossPct !== null) {
        if ($lossPct > $maxLoss) {
            $violated[] = sprintf('Perda %.1f%% > SLA %.1f%%', $lossPct, $maxLoss);
            $score -= min(45.0, 20.0 + (($lossPct - $maxLoss) / max($maxLoss, 0.5)) * 25.0);
        } elseif ($lossPct >= $maxLoss * $warnRatio && $lossPct > 0.0) {
            $degraded[] = sprintf('Perda elevada (%.1f%%)', $lossPct);
            $score -= 10.0;
        }
    }

    if (in_array($statusLower, ['highloss', 'loss', 'highdelay', 'delay', 'delay+loss'], true) && empty($violated)) {
        $degraded[] = "Status dpinger: {$rawStatus}";
        $score -= 15.0;
    }

    $finalScore = (int)max(0, min(100, round($score)));
    if (!empty($violated)) {
        return ['sla_status' => 'Violado', 'score' => $finalScore, 'reasons' => $violated];
    }
    if (!empty($degraded)) {
        return ['sla_status' => 'Degradado', 'score' => $finalScore, 'reasons' => $degraded];
    }
    return ['sla_status' => 'OK', 'score' => $finalScore, 'reasons' => []];
}

function adfm_sdwan_get_active_profile(?string $profileId = null): array
{
    $profiles = adfm_sdwan_get_sla_profiles();
    $selectedId = $profileId ?: (string)adfm_cfg_get(ADFM_SDWAN_CONFIG_PATH . '/active_sla_profile', 'corporate_erp');
    foreach ($profiles as $profile) {
        if ($profile['id'] === $selectedId) {
            return $profile;
        }
    }
    return $profiles[0];
}

function adfm_sdwan_collect_metrics(?string $profileId = null): array
{
    adfm_sdwan_load_gwlb();

    $gatewaysRaw = function_exists('return_gateways_array') ? return_gateways_array(true, true) : [];
    $statusesRaw = function_exists('return_gateways_status') ? return_gateways_status(true) : [];
    $groupsRaw = function_exists('return_gateway_groups_array') ? return_gateway_groups_array() : [];
    $activeProfile = adfm_sdwan_get_active_profile($profileId);

    $gateways = [];
    $summary = [
        'total_gateways' => 0,
        'ok' => 0,
        'degraded' => 0,
        'violated' => 0,
        'offline' => 0,
        'avg_health_score' => 0,
        'total_groups' => is_array($groupsRaw) ? count($groupsRaw) : 0,
    ];

    $scoreSum = 0;

    if (is_array($gatewaysRaw)) {
        foreach ($gatewaysRaw as $gwKey => $gw) {
            if (!is_array($gw)) {
                continue;
            }
            $name = (string)($gw['name'] ?? $gwKey);
            $st = is_array($statusesRaw[$name] ?? null) ? $statusesRaw[$name] : (is_array($statusesRaw[$gwKey] ?? null) ? $statusesRaw[$gwKey] : []);

            $delayMs = adfm_sdwan_parse_numeric_metric($st['delay'] ?? null);
            $jitterMs = adfm_sdwan_parse_numeric_metric($st['stddev'] ?? null);
            $lossPct = adfm_sdwan_parse_numeric_metric($st['loss'] ?? null);
            $rawStatus = (string)($st['status'] ?? (!empty($gw['disabled']) ? 'force_down' : 'unknown'));
            $substatus = (string)($st['substatus'] ?? '');

            $eval = adfm_sdwan_evaluate_sla($delayMs, $jitterMs, $lossPct, $rawStatus, $activeProfile);

            $summary['total_gateways']++;
            $scoreSum += $eval['score'];
            switch ($eval['sla_status']) {
                case 'OK':
                    $summary['ok']++;
                    break;
                case 'Degradado':
                    $summary['degraded']++;
                    break;
                case 'Violado':
                    $summary['violated']++;
                    break;
                default:
                    $summary['offline']++;
                    break;
            }

            $gateways[] = [
                'name' => $name,
                'friendly_interface' => (string)($gw['friendlyiface'] ?? $gw['interface'] ?? ''),
                'interface' => (string)($gw['interface'] ?? ''),
                'gateway_ip' => (string)($gw['gateway'] ?? ''),
                'monitor_ip' => (string)($st['monitorip'] ?? $gw['monitor'] ?? ''),
                'source_ip' => (string)($st['srcip'] ?? ''),
                'ip_protocol' => (string)($gw['ipprotocol'] ?? 'inet'),
                'weight' => max(1, (int)($gw['weight'] ?? 1)),
                'default' => isset($gw['defaultgw']) && (bool)$gw['defaultgw'],
                'disabled' => isset($gw['disabled']) && (bool)$gw['disabled'],
                'monitor_disabled' => isset($gw['monitor_disable']) && (bool)$gw['monitor_disable'],
                'delay_ms' => $delayMs,
                'jitter_ms' => $jitterMs,
                'loss_pct' => $lossPct,
                'status' => $rawStatus,
                'substatus' => $substatus,
                'sla_status' => $eval['sla_status'],
                'health_score' => $eval['score'],
                'sla_reasons' => $eval['reasons'],
                'thresholds' => [
                    'latencylow' => $gw['latencylow'] ?? '',
                    'latencyhigh' => $gw['latencyhigh'] ?? '',
                    'losslow' => $gw['losslow'] ?? '',
                    'losshigh' => $gw['losshigh'] ?? '',
                    'interval' => $gw['interval'] ?? '',
                    'loss_interval' => $gw['loss_interval'] ?? '',
                ],
            ];
        }
    }

    if ($summary['total_gateways'] > 0) {
        $summary['avg_health_score'] = (int)round($scoreSum / $summary['total_gateways']);
    }

    $groups = [];
    if (is_array($groupsRaw)) {
        foreach ($groupsRaw as $groupName => $group) {
            if (!is_array($group)) {
                continue;
            }
            $groups[] = [
                'name' => (string)$groupName,
                'trigger' => (string)($group['trigger'] ?? 'down'),
                'descr' => (string)($group['descr'] ?? ''),
                'ip_protocol' => (string)($group['ipprotocol'] ?? 'inet'),
                'members' => is_array($group['item'] ?? null) ? array_values($group['item']) : [],
            ];
        }
    }

    return [
        'module' => 'adfm-sdwan',
        'version' => ADFM_SDWAN_VERSION,
        'collected_at' => gmdate('c'),
        'active_profile' => $activeProfile,
        'sla_profiles' => adfm_sdwan_get_sla_profiles(),
        'summary' => $summary,
        'gateways' => $gateways,
        'gateway_groups' => $groups,
    ];
}

function adfm_sdwan_save_gateway_group(array $payload): array
{
    $name = preg_replace('/[^a-zA-Z0-9_]/', '', trim((string)($payload['name'] ?? '')));
    if ($name === '' || strlen($name) > 31) {
        return ['ok' => false, 'error' => 'Nome do grupo inválido (máx. 31 caracteres, apenas letras, números e _).'];
    }

    $allowedTriggers = ['down', 'downloss', 'downlatency', 'downlosslatency'];
    $trigger = (string)($payload['trigger'] ?? 'down');
    if (!in_array($trigger, $allowedTriggers, true)) {
        $trigger = 'down';
    }

    $itemsInput = is_array($payload['items'] ?? null) ? $payload['items'] : [];
    $items = [];
    foreach ($itemsInput as $entry) {
        if (is_string($entry) && str_contains($entry, '|')) {
            [$gwName, $tier] = explode('|', $entry, 2);
        } elseif (is_array($entry)) {
            $gwName = (string)($entry['gateway'] ?? '');
            $tier = (string)($entry['tier'] ?? 'never');
        } else {
            continue;
        }
        $gwName = trim($gwName);
        $tier = trim($tier);
        if ($gwName === '') {
            continue;
        }
        if ($tier !== 'never' && (!ctype_digit($tier) || (int)$tier < 1 || (int)$tier > 5)) {
            continue;
        }
        $items[] = "{$gwName}|{$tier}";
    }

    if (empty($items)) {
        return ['ok' => false, 'error' => 'Selecione ao menos um gateway com Tier válido (1-5).'];
    }

    $groups = adfm_cfg_get('gateways/gateway_group', []);
    if (!is_array($groups)) {
        $groups = [];
    }

    $groupEntry = [
        'name' => $name,
        'item' => array_values($items),
        'trigger' => $trigger,
        'descr' => trim((string)($payload['descr'] ?? 'Gerenciado pelo ADFM SD-WAN')),
    ];

    $replaced = false;
    foreach ($groups as $idx => $existing) {
        if (is_array($existing) && (($existing['name'] ?? '') === $name)) {
            $groups[$idx] = $groupEntry;
            $replaced = true;
            break;
        }
    }
    if (!$replaced) {
        $groups[] = $groupEntry;
    }

    adfm_cfg_set('gateways/gateway_group', array_values($groups));
    if (function_exists('write_config')) {
        write_config("ADFM SD-WAN: gateway group '{$name}' atualizado.");
    }
    if (function_exists('filter_configure')) {
        filter_configure();
    }

    return ['ok' => true, 'group' => $groupEntry, 'updated' => $replaced];
}

function adfm_sdwan_save_gateway_thresholds(string $gwName, array $thresholds): array
{
    $gwName = trim($gwName);
    if ($gwName === '') {
        return ['ok' => false, 'error' => 'Nome do gateway é obrigatório.'];
    }

    $items = adfm_cfg_get('gateways/gateway_item', []);
    if (!is_array($items)) {
        return ['ok' => false, 'error' => 'Nenhum gateway configurado no sistema.'];
    }

    $targetIdx = null;
    foreach ($items as $idx => $gw) {
        if (is_array($gw) && (($gw['name'] ?? '') === $gwName)) {
            $targetIdx = $idx;
            break;
        }
    }
    if ($targetIdx === null) {
        return ['ok' => false, 'error' => "Gateway '{$gwName}' não encontrado."];
    }

    $allowedNumeric = [
        'latencylow' => [1, 5000],
        'latencyhigh' => [1, 10000],
        'losslow' => [0, 100],
        'losshigh' => [1, 100],
        'interval' => [100, 3600000],
        'loss_interval' => [100, 3600000],
        'weight' => [1, 30],
    ];

    foreach ($allowedNumeric as $field => [$min, $max]) {
        if (!array_key_exists($field, $thresholds) || $thresholds[$field] === '' || $thresholds[$field] === null) {
            continue;
        }
        $val = (int)$thresholds[$field];
        if ($val < $min || $val > $max) {
            return ['ok' => false, 'error' => "Valor inválido para '{$field}' (esperado {$min}..{$max})."];
        }
        $items[$targetIdx][$field] = (string)$val;
    }

    if (isset($items[$targetIdx]['latencylow'], $items[$targetIdx]['latencyhigh'])
        && (int)$items[$targetIdx]['latencylow'] >= (int)$items[$targetIdx]['latencyhigh']) {
        return ['ok' => false, 'error' => 'latencylow deve ser menor que latencyhigh.'];
    }
    if (isset($items[$targetIdx]['losslow'], $items[$targetIdx]['losshigh'])
        && (int)$items[$targetIdx]['losslow'] >= (int)$items[$targetIdx]['losshigh']) {
        return ['ok' => false, 'error' => 'losslow deve ser menor que losshigh.'];
    }

    adfm_cfg_set('gateways/gateway_item', array_values($items));
    if (function_exists('write_config')) {
        write_config("ADFM SD-WAN: thresholds dpinger do gateway '{$gwName}' atualizados.");
    }
    if (function_exists('setup_gateways_monitor')) {
        setup_gateways_monitor();
    }

    return ['ok' => true, 'gateway' => $gwName];
}

function adfm_sdwan_list_pbr_rules(): array
{
    $rules = adfm_cfg_get('filter/rule', []);
    if (!is_array($rules)) {
        return [];
    }

    $result = [];
    foreach ($rules as $idx => $rule) {
        if (!is_array($rule)) {
            continue;
        }
        $gateway = trim((string)($rule['gateway'] ?? ''));
        $isManaged = isset($rule['adfm_sdwan_managed']) && (string)$rule['adfm_sdwan_managed'] === '1';
        if ($gateway === '' && !$isManaged) {
            continue;
        }

        $result[] = [
            'index' => (int)$idx,
            'tracker' => (string)($rule['tracker'] ?? ''),
            'interface' => (string)($rule['interface'] ?? ''),
            'type' => (string)($rule['type'] ?? 'pass'),
            'protocol' => (string)($rule['protocol'] ?? 'any'),
            'source' => adfm_sdwan_format_rule_endpoint($rule['source'] ?? []),
            'destination' => adfm_sdwan_format_rule_endpoint($rule['destination'] ?? []),
            'dst_port' => (string)($rule['destination']['port'] ?? 'any'),
            'gateway' => $gateway,
            'descr' => (string)($rule['descr'] ?? ''),
            'disabled' => isset($rule['disabled']),
            'managed' => $isManaged,
        ];
    }

    return $result;
}

function adfm_sdwan_format_rule_endpoint($endpoint): string
{
    if (!is_array($endpoint)) {
        return 'any';
    }
    if (isset($endpoint['any'])) {
        return 'any';
    }
    if (!empty($endpoint['address'])) {
        return (string)$endpoint['address'];
    }
    if (!empty($endpoint['network'])) {
        return (string)$endpoint['network'];
    }
    return 'any';
}

/*
 * Aplica ou cria regra PBR (Policy-Based Routing).
 * REGRA DE SEGURANÇA INEGOCIÁVEL: recusa qualquer alteração quando
 * $explicitConfirmation !== true, sem invocar write_config() nem filter_configure().
 */
function adfm_sdwan_apply_pbr_rule(array $payload, bool $explicitConfirmation): array
{
    if ($explicitConfirmation !== true) {
        return [
            'ok' => false,
            'error' => 'Confirmação explícita do administrador é obrigatória antes de alterar regras de firewall.',
            'confirmation_required' => true,
        ];
    }

    $interface = preg_replace('/[^a-zA-Z0-9_]/', '', trim((string)($payload['interface'] ?? '')));
    $gateway = trim((string)($payload['gateway'] ?? ''));
    $descr = trim((string)($payload['descr'] ?? ''));
    $protocol = strtolower(trim((string)($payload['protocol'] ?? 'any')));
    $source = trim((string)($payload['source'] ?? 'any'));
    $destination = trim((string)($payload['destination'] ?? 'any'));
    $dstPort = trim((string)($payload['dst_port'] ?? ''));

    if ($interface === '' || $gateway === '') {
        return ['ok' => false, 'error' => 'Interface e Gateway/Grupo de Gateways são obrigatórios.'];
    }

    $allowedProtocols = ['any', 'tcp', 'udp', 'tcp/udp', 'icmp'];
    if (!in_array($protocol, $allowedProtocols, true)) {
        return ['ok' => false, 'error' => 'Protocolo inválido.'];
    }

    $rule = [
        'type' => 'pass',
        'interface' => $interface,
        'ipprotocol' => 'inet',
        'gateway' => $gateway,
        'descr' => $descr !== '' ? $descr : "ADFM SD-WAN PBR -> {$gateway}",
        'adfm_sdwan_managed' => '1',
        'source' => ($source === '' || strtolower($source) === 'any') ? ['any' => ''] : ['address' => $source],
        'destination' => ($destination === '' || strtolower($destination) === 'any') ? ['any' => ''] : ['address' => $destination],
    ];

    if ($protocol !== 'any') {
        $rule['protocol'] = $protocol;
    }
    if ($dstPort !== '' && in_array($protocol, ['tcp', 'udp', 'tcp/udp'], true)) {
        $rule['destination']['port'] = $dstPort;
    }

    $rules = adfm_cfg_get('filter/rule', []);
    if (!is_array($rules)) {
        $rules = [];
    }

    $mode = 'created';
    if (isset($payload['rule_index']) && $payload['rule_index'] !== '' && ctype_digit((string)$payload['rule_index'])) {
        $idx = (int)$payload['rule_index'];
        if (!isset($rules[$idx]) || !is_array($rules[$idx])) {
            return ['ok' => false, 'error' => "Regra de índice {$idx} não encontrada."];
        }
        $existing = $rules[$idx];
        $existing['gateway'] = $gateway;
        $existing['adfm_sdwan_managed'] = '1';
        if ($descr !== '') {
            $existing['descr'] = $descr;
        }
        $rules[$idx] = $existing;
        $rule = $existing;
        $mode = 'updated';
    } else {
        $rule['tracker'] = (string)time();
        array_unshift($rules, $rule);
    }

    adfm_cfg_set('filter/rule', array_values($rules));
    if (function_exists('write_config')) {
        write_config("ADFM SD-WAN: regra PBR ({$mode}) com confirmação explícita para gateway '{$gateway}'.");
    }
    if (function_exists('filter_configure')) {
        filter_configure();
    }

    return ['ok' => true, 'mode' => $mode, 'rule' => $rule];
}

function adfm_sdwan_register_menu(): void
{
    $menus = adfm_cfg_get('installedpackages/menu', []);
    if (!is_array($menus)) {
        $menus = [];
    }
    foreach ($menus as $menu) {
        if (is_array($menu) && (($menu['url'] ?? '') === '/adfm_sdwan.php')) {
            return;
        }
    }
    $menus[] = [
        'name' => 'ADFM SD-WAN',
        'tooltiptext' => 'Gestão de links WAN, SLA, failover, balanceamento e PBR',
        'section' => 'Services',
        'url' => '/adfm_sdwan.php',
    ];
    adfm_cfg_set('installedpackages/menu', array_values($menus));
    if (function_exists('write_config')) {
        write_config('ADFM SD-WAN: menu registrado em Services.');
    }
}

function adfm_sdwan_unregister_menu(): void
{
    $menus = adfm_cfg_get('installedpackages/menu', []);
    if (!is_array($menus)) {
        return;
    }
    $filtered = array_values(array_filter($menus, function ($menu) {
        return !(is_array($menu) && (($menu['url'] ?? '') === '/adfm_sdwan.php'));
    }));
    if (count($filtered) !== count($menus)) {
        adfm_cfg_set('installedpackages/menu', $filtered);
        if (function_exists('write_config')) {
            write_config('ADFM SD-WAN: menu removido.');
        }
    }
}
