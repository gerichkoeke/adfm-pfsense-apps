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
    define('ADFM_SDWAN_VERSION', '1.2.0');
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
            'id' => 'overlay_vpn',
            'name' => 'Overlay VPN / MPLS',
            'max_latency_ms' => 90.0,
            'max_jitter_ms' => 25.0,
            'max_loss_pct' => 1.5,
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

function adfm_sdwan_classify_link(array $gw): array
{
    $iface = strtolower((string)($gw['interface'] ?? ''));
    $friendly = strtolower((string)($gw['friendlyiface'] ?? $gw['friendly_interface'] ?? ''));
    $nameUpper = strtoupper((string)($gw['name'] ?? ''));
    $descrUpper = strtoupper((string)($gw['descr'] ?? ''));
    $blob = "{$nameUpper} {$descrUpper} " . strtoupper($friendly);

    if (str_starts_with($iface, 'ipsec') || str_contains($blob, 'VTI') || str_contains($blob, 'IPSEC')) {
        return ['link_type' => 'ipsec_vti', 'link_label' => 'IPsec VTI', 'is_vpn' => true];
    }
    if (str_starts_with($iface, 'ovpnc') || str_starts_with($iface, 'ovpns') || str_contains($blob, 'OPENVPN') || str_contains($blob, 'OVPN')) {
        return ['link_type' => 'openvpn', 'link_label' => 'OpenVPN', 'is_vpn' => true];
    }
    if (str_starts_with($iface, 'tun_wg') || str_contains($blob, 'WIREGUARD') || preg_match('/(^|[^A-Z0-9])WG([^A-Z0-9]|$)/', $blob)) {
        return ['link_type' => 'wireguard', 'link_label' => 'WireGuard', 'is_vpn' => true];
    }
    if (preg_match('/(^|[^A-Z0-9])(MPLS|L2L|P2P|DEDICADO|MATRIZ|DC)([^A-Z0-9]|$)/', $blob)) {
        return ['link_type' => 'mpls', 'link_label' => 'MPLS', 'is_vpn' => false];
    }
    return ['link_type' => 'wan', 'link_label' => 'WAN Internet', 'is_vpn' => false];
}

function adfm_sdwan_discover_vpn_tunnels(): array
{
    $interfaces = adfm_cfg_get('interfaces', []);
    if (!is_array($interfaces)) {
        $interfaces = [];
    }
    $ifaceByReal = [];
    foreach ($interfaces as $ifKey => $ifCfg) {
        if (!is_array($ifCfg) || empty($ifCfg['if'])) {
            continue;
        }
        $ifaceByReal[(string)$ifCfg['if']] = (string)$ifKey;
    }

    $gwItems = adfm_cfg_get('gateways/gateway_item', []);
    $gwByIface = [];
    if (is_array($gwItems)) {
        foreach ($gwItems as $gw) {
            if (!is_array($gw) || empty($gw['interface']) || empty($gw['name'])) {
                continue;
            }
            $gwByIface[(string)$gw['interface']] = (string)$gw['name'];
        }
    }

    $tunnels = [];

    // 1. IPsec (Phase 1 + Phase 2) — NUNCA incluir pre-shared-key, cert ou segredos
    $p1List = adfm_cfg_get('ipsec/phase1', []);
    $p2List = adfm_cfg_get('ipsec/phase2', []);
    $p2ByIke = [];
    if (is_array($p2List)) {
        foreach ($p2List as $p2) {
            if (!is_array($p2)) {
                continue;
            }
            $ikeid = (string)($p2['ikeid'] ?? '');
            $p2ByIke[$ikeid][] = $p2;
        }
    }

    if (is_array($p1List)) {
        foreach ($p1List as $p1) {
            if (!is_array($p1)) {
                continue;
            }
            $ikeid = (string)($p1['ikeid'] ?? '');
            $descr = (string)($p1['descr'] ?? "IPsec IKE {$ikeid}");
            $remoteGw = (string)($p1['remote-gateway'] ?? '');
            $disabled = isset($p1['disabled']);
            $p2s = $p2ByIke[$ikeid] ?? [];

            $isVti = false;
            foreach ($p2s as $p2) {
                if (strtolower((string)($p2['mode'] ?? '')) === 'vti') {
                    $isVti = true;
                    break;
                }
            }

            $expectedReal = "ipsec{$ikeid}000";
            $assignedIf = $ifaceByReal[$expectedReal] ?? '';
            $gatewayName = $assignedIf !== '' ? ($gwByIface[$assignedIf] ?? '') : '';
            $ready = ($isVti && $assignedIf !== '' && $gatewayName !== '' && !$disabled);

            $note = 'Pronto para Zonas SD-WAN.';
            if ($disabled) {
                $note = 'Túnel desabilitado.';
            } elseif (!$isVti) {
                $note = 'Policy-Based (tunnel): converta a Phase 2 para Routed (VTI) para balancear em Zonas SD-WAN.';
            } elseif ($assignedIf === '') {
                $note = "Atribua a interface {$expectedReal} em Interfaces > Assignments.";
            } elseif ($gatewayName === '') {
                $note = "Crie/ative um gateway monitorado na interface {$assignedIf}.";
            }

            $tunnels[] = [
                'type' => 'ipsec',
                'type_label' => $isVti ? 'IPsec VTI' : 'IPsec Policy-Based',
                'id' => "ipsec-{$ikeid}",
                'descr' => $descr,
                'remote' => $remoteGw,
                'real_interface' => $isVti ? $expectedReal : "enc0",
                'assigned_interface' => $assignedIf,
                'gateway' => $gatewayName,
                'disabled' => $disabled,
                'sdwan_ready' => $ready,
                'readiness_note' => $note,
            ];
        }
    }

    // 2. OpenVPN (clients e servers) — NUNCA incluir tls/cert/auth_pass
    foreach (['openvpn-client' => 'ovpnc', 'openvpn-server' => 'ovpns'] as $cfgKey => $prefix) {
        $list = adfm_cfg_get("openvpn/{$cfgKey}", []);
        if (!is_array($list)) {
            continue;
        }
        foreach ($list as $ovpn) {
            if (!is_array($ovpn)) {
                continue;
            }
            $vpnid = (string)($ovpn['vpnid'] ?? '');
            $realIf = "{$prefix}{$vpnid}";
            $assignedIf = $ifaceByReal[$realIf] ?? '';
            $gatewayName = $assignedIf !== '' ? ($gwByIface[$assignedIf] ?? '') : '';
            $disabled = isset($ovpn['disable']) || isset($ovpn['disabled']);
            $ready = ($assignedIf !== '' && $gatewayName !== '' && !$disabled);

            $note = 'Pronto para Zonas SD-WAN.';
            if ($disabled) {
                $note = 'Túnel OpenVPN desabilitado.';
            } elseif ($assignedIf === '') {
                $note = "Atribua a interface {$realIf} em Interfaces > Assignments.";
            } elseif ($gatewayName === '') {
                $note = "Crie um gateway monitorado na interface {$assignedIf}.";
            }

            $tunnels[] = [
                'type' => 'openvpn',
                'type_label' => $prefix === 'ovpnc' ? 'OpenVPN Client' : 'OpenVPN Server',
                'id' => $realIf,
                'descr' => (string)($ovpn['description'] ?? strtoupper($realIf)),
                'remote' => (string)($ovpn['server_addr'] ?? ($ovpn['local_port'] ?? '')),
                'real_interface' => $realIf,
                'assigned_interface' => $assignedIf,
                'gateway' => $gatewayName,
                'disabled' => $disabled,
                'sdwan_ready' => $ready,
                'readiness_note' => $note,
            ];
        }
    }

    // 3. WireGuard — NUNCA incluir privatekey/presharedkey
    $wgList = adfm_cfg_get('installedpackages/wireguard/tunnels/item', []);
    if (is_array($wgList)) {
        foreach ($wgList as $wg) {
            if (!is_array($wg)) {
                continue;
            }
            $realIf = (string)($wg['name'] ?? '');
            if ($realIf === '') {
                continue;
            }
            $assignedIf = $ifaceByReal[$realIf] ?? '';
            $gatewayName = $assignedIf !== '' ? ($gwByIface[$assignedIf] ?? '') : '';
            $disabled = isset($wg['enabled']) && strtolower((string)$wg['enabled']) === 'no';
            $ready = ($assignedIf !== '' && $gatewayName !== '' && !$disabled);

            $note = 'Pronto para Zonas SD-WAN.';
            if ($disabled) {
                $note = 'Túnel WireGuard desabilitado.';
            } elseif ($assignedIf === '') {
                $note = "Atribua a interface {$realIf} em Interfaces > Assignments.";
            } elseif ($gatewayName === '') {
                $note = "Crie um gateway monitorado na interface {$assignedIf}.";
            }

            $tunnels[] = [
                'type' => 'wireguard',
                'type_label' => 'WireGuard',
                'id' => $realIf,
                'descr' => (string)($wg['descr'] ?? $realIf),
                'remote' => '',
                'real_interface' => $realIf,
                'assigned_interface' => $assignedIf,
                'gateway' => $gatewayName,
                'disabled' => $disabled,
                'sdwan_ready' => $ready,
                'readiness_note' => $note,
            ];
        }
    }

    return $tunnels;
}

function adfm_sdwan_get_zones(): array
{
    $zones = adfm_cfg_get(ADFM_SDWAN_CONFIG_PATH . '/zones', []);
    if (!is_array($zones)) {
        return [];
    }
    return array_values(array_filter($zones, fn($z) => is_array($z) && !empty($z['name'])));
}

function adfm_sdwan_save_zone(array $payload): array
{
    $name = preg_replace('/[^a-zA-Z0-9_]/', '', trim((string)($payload['name'] ?? '')));
    if ($name === '' || strlen($name) > 31) {
        return ['ok' => false, 'error' => 'Nome da zona inválido (máx. 31 caracteres, apenas letras, números e _).'];
    }

    $allowedTypes = ['internet', 'vpn_overlay', 'mpls', 'hybrid'];
    $zoneType = (string)($payload['zone_type'] ?? 'hybrid');
    if (!in_array($zoneType, $allowedTypes, true)) {
        $zoneType = 'hybrid';
    }

    $allowedStrategies = ['load_balance', 'failover', 'hybrid'];
    $strategy = (string)($payload['strategy'] ?? 'hybrid');
    if (!in_array($strategy, $allowedStrategies, true)) {
        $strategy = 'hybrid';
    }

    $allowedTriggers = ['down', 'downloss', 'downlatency', 'downlosslatency'];
    $trigger = (string)($payload['trigger'] ?? 'downlosslatency');
    if (!in_array($trigger, $allowedTriggers, true)) {
        $trigger = 'downlosslatency';
    }

    $slaProfile = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($payload['sla_profile'] ?? 'overlay_vpn'));
    $descr = trim((string)($payload['descr'] ?? "Zona SD-WAN ({$zoneType})"));

    $rawMembers = is_array($payload['members'] ?? null) ? $payload['members'] : [];
    $members = [];
    $gwGroupItems = [];
    $weightUpdates = [];

    foreach ($rawMembers as $m) {
        if (!is_array($m)) {
            continue;
        }
        $gwName = trim((string)($m['gateway'] ?? ''));
        $tier = trim((string)($m['tier'] ?? 'never'));
        $weight = max(1, min(30, (int)($m['weight'] ?? 1)));

        if ($gwName === '' || $tier === 'never' || $tier === '') {
            continue;
        }
        if (!ctype_digit($tier) || (int)$tier < 1 || (int)$tier > 5) {
            continue;
        }

        if ($strategy === 'load_balance') {
            $tier = '1';
        }

        $members[] = [
            'gateway' => $gwName,
            'tier' => (int)$tier,
            'weight' => $weight,
        ];
        $gwGroupItems[] = "{$gwName}|{$tier}";
        $weightUpdates[$gwName] = $weight;
    }

    if (empty($members)) {
        return ['ok' => false, 'error' => 'Selecione ao menos um gateway/túnel com Tier válido (1-5) para compor a Zona SD-WAN.'];
    }

    // 1. Atualiza pesos em gateways/gateway_item se algum mudou
    $gwItems = adfm_cfg_get('gateways/gateway_item', []);
    $weightsChanged = false;
    if (is_array($gwItems)) {
        foreach ($gwItems as $idx => $gw) {
            if (!is_array($gw)) {
                continue;
            }
            $gName = (string)($gw['name'] ?? '');
            if (isset($weightUpdates[$gName])) {
                $newW = (string)$weightUpdates[$gName];
                if ((string)($gw['weight'] ?? '1') !== $newW) {
                    $gwItems[$idx]['weight'] = $newW;
                    $weightsChanged = true;
                }
            }
        }
        if ($weightsChanged) {
            adfm_cfg_set('gateways/gateway_item', array_values($gwItems));
        }
    }

    // 2. Sincroniza Gateway Group nativo de mesmo nome (sem alterar regras de firewall!)
    $groups = adfm_cfg_get('gateways/gateway_group', []);
    if (!is_array($groups)) {
        $groups = [];
    }
    $groupEntry = [
        'name' => $name,
        'item' => array_values($gwGroupItems),
        'trigger' => $trigger,
        'descr' => $descr,
    ];
    $groupUpdated = false;
    foreach ($groups as $idx => $existing) {
        if (is_array($existing) && (($existing['name'] ?? '') === $name)) {
            $groups[$idx] = $groupEntry;
            $groupUpdated = true;
            break;
        }
    }
    if (!$groupUpdated) {
        $groups[] = $groupEntry;
    }
    adfm_cfg_set('gateways/gateway_group', array_values($groups));

    // 3. Salva metadados da Zona SD-WAN
    $zones = adfm_sdwan_get_zones();
    $zoneEntry = [
        'name' => $name,
        'zone_type' => $zoneType,
        'strategy' => $strategy,
        'trigger' => $trigger,
        'sla_profile' => $slaProfile !== '' ? $slaProfile : 'overlay_vpn',
        'descr' => $descr,
        'members' => $members,
        'updated_at' => gmdate('c'),
    ];
    $zoneUpdated = false;
    foreach ($zones as $idx => $z) {
        if (($z['name'] ?? '') === $name) {
            $zones[$idx] = $zoneEntry;
            $zoneUpdated = true;
            break;
        }
    }
    if (!$zoneUpdated) {
        $zones[] = $zoneEntry;
    }
    adfm_cfg_set(ADFM_SDWAN_CONFIG_PATH . '/zones', array_values($zones));

    if (function_exists('write_config')) {
        write_config("ADFM SD-WAN: zona '{$name}' salva ({$strategy}, " . count($members) . " membro(s)).");
    }
    if ($weightsChanged && function_exists('setup_gateways_monitor')) {
        setup_gateways_monitor();
    }
    if (function_exists('filter_configure')) {
        filter_configure();
    }

    return ['ok' => true, 'zone' => $zoneEntry, 'updated' => $zoneUpdated];
}

function adfm_sdwan_delete_zone(string $name, bool $deleteGatewayGroup = false): array
{
    $name = trim($name);
    if ($name === '') {
        return ['ok' => false, 'error' => 'Nome da zona é obrigatório.'];
    }

    if ($deleteGatewayGroup) {
        $rules = adfm_cfg_get('filter/rule', []);
        if (is_array($rules)) {
            foreach ($rules as $rule) {
                if (is_array($rule) && (($rule['gateway'] ?? '') === $name)) {
                    return [
                        'ok' => false,
                        'error' => "Não é possível remover o Gateway Group '{$name}' pois existem regras de firewall referenciando-o.",
                        'in_use' => true,
                    ];
                }
            }
        }
        $groups = adfm_cfg_get('gateways/gateway_group', []);
        if (is_array($groups)) {
            $filteredGroups = array_values(array_filter($groups, fn($g) => !(is_array($g) && (($g['name'] ?? '') === $name))));
            adfm_cfg_set('gateways/gateway_group', $filteredGroups);
        }
    }

    $zones = adfm_sdwan_get_zones();
    $filteredZones = array_values(array_filter($zones, fn($z) => ($z['name'] ?? '') !== $name));
    if (count($filteredZones) === count($zones)) {
        return ['ok' => false, 'error' => "Zona '{$name}' não encontrada."];
    }

    adfm_cfg_set(ADFM_SDWAN_CONFIG_PATH . '/zones', $filteredZones);
    if (function_exists('write_config')) {
        write_config("ADFM SD-WAN: zona '{$name}' removida.");
    }
    if ($deleteGatewayGroup && function_exists('filter_configure')) {
        filter_configure();
    }

    return ['ok' => true, 'deleted' => $name, 'deleted_gateway_group' => $deleteGatewayGroup];
}

function adfm_sdwan_list_static_routes(): array
{
    $routes = adfm_cfg_get('staticroutes/route', []);
    if (!is_array($routes)) {
        return [];
    }
    $out = [];
    foreach ($routes as $r) {
        if (!is_array($r)) {
            continue;
        }
        $out[] = [
            'network' => (string)($r['network'] ?? ''),
            'gateway' => (string)($r['gateway'] ?? ''),
            'descr' => (string)($r['descr'] ?? ''),
            'disabled' => isset($r['disabled']),
        ];
    }
    return $out;
}

function adfm_sdwan_collect_metrics(?string $profileId = null): array
{
    adfm_sdwan_load_gwlb();

    $gatewaysRaw = function_exists('return_gateways_array') ? return_gateways_array(true, true) : [];
    $statusesRaw = function_exists('return_gateways_status') ? return_gateways_status(true) : [];
    $groupsRaw = function_exists('return_gateway_groups_array') ? return_gateway_groups_array() : [];
    $activeProfile = adfm_sdwan_get_active_profile($profileId);

    $gateways = [];
    $gwByName = [];
    $summary = [
        'total_gateways' => 0,
        'ok' => 0,
        'degraded' => 0,
        'violated' => 0,
        'offline' => 0,
        'avg_health_score' => 0,
        'total_groups' => is_array($groupsRaw) ? count($groupsRaw) : 0,
        'total_zones' => 0,
        'vpn_gateways' => 0,
        'mpls_gateways' => 0,
        'wan_gateways' => 0,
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
            $linkClass = adfm_sdwan_classify_link($gw);

            $summary['total_gateways']++;
            if ($linkClass['is_vpn']) {
                $summary['vpn_gateways']++;
            } elseif ($linkClass['link_type'] === 'mpls') {
                $summary['mpls_gateways']++;
            } else {
                $summary['wan_gateways']++;
            }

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

            $gwEntry = [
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
                'link_type' => $linkClass['link_type'],
                'link_label' => $linkClass['link_label'],
                'is_vpn' => $linkClass['is_vpn'],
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
            $gateways[] = $gwEntry;
            $gwByName[$name] = $gwEntry;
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

    // Enriquecer Zonas SD-WAN com saúde em tempo real
    $zonesRaw = adfm_sdwan_get_zones();
    $zones = [];
    foreach ($zonesRaw as $zone) {
        $counts = ['ok' => 0, 'degraded' => 0, 'violated' => 0, 'offline' => 0];
        $tier1Active = 0;
        $enrichedMembers = [];

        foreach (($zone['members'] ?? []) as $m) {
            $gName = (string)($m['gateway'] ?? '');
            $info = $gwByName[$gName] ?? null;
            $slaStatus = $info ? $info['sla_status'] : 'Offline';
            switch ($slaStatus) {
                case 'OK':
                    $counts['ok']++;
                    if ((int)($m['tier'] ?? 1) === 1) {
                        $tier1Active++;
                    }
                    break;
                case 'Degradado':
                    $counts['degraded']++;
                    if ((int)($m['tier'] ?? 1) === 1) {
                        $tier1Active++;
                    }
                    break;
                case 'Violado':
                    $counts['violated']++;
                    break;
                default:
                    $counts['offline']++;
                    break;
            }
            $enrichedMembers[] = [
                'gateway' => $gName,
                'tier' => (int)($m['tier'] ?? 1),
                'weight' => (int)($m['weight'] ?? 1),
                'link_label' => $info['link_label'] ?? 'Link',
                'is_vpn' => (bool)($info['is_vpn'] ?? false),
                'sla_status' => $slaStatus,
            ];
        }

        $totalMembers = count($enrichedMembers);
        if ($totalMembers > 0 && ($counts['ok'] === $totalMembers)) {
            $zoneStatus = 'Saudável';
        } elseif ($counts['ok'] + $counts['degraded'] > 0) {
            $zoneStatus = 'Degradada';
        } else {
            $zoneStatus = 'Crítica';
        }

        $zones[] = [
            'name' => (string)$zone['name'],
            'zone_type' => (string)($zone['zone_type'] ?? 'hybrid'),
            'strategy' => (string)($zone['strategy'] ?? 'hybrid'),
            'trigger' => (string)($zone['trigger'] ?? 'downlosslatency'),
            'sla_profile' => (string)($zone['sla_profile'] ?? 'overlay_vpn'),
            'descr' => (string)($zone['descr'] ?? ''),
            'zone_status' => $zoneStatus,
            'tier1_active' => $tier1Active,
            'counts' => $counts,
            'members' => $enrichedMembers,
        ];
    }
    $summary['total_zones'] = count($zones);

    return [
        'module' => 'adfm-sdwan',
        'version' => ADFM_SDWAN_VERSION,
        'collected_at' => gmdate('c'),
        'active_profile' => $activeProfile,
        'sla_profiles' => adfm_sdwan_get_sla_profiles(),
        'summary' => $summary,
        'gateways' => $gateways,
        'gateway_groups' => $groups,
        'zones' => $zones,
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
