<?php
/*
 * adfm_sdwan_zones.php
 *
 * Gestão de Zonas SD-WAN estilo FortiGate para pfSense:
 *   - Combina múltiplos túneis VPN (IPsec VTI, OpenVPN, WireGuard), links de Internet WAN e MPLS
 *   - Suporta Balanceamento com Pesos (Tier 1), Failover (Tier 1..5) e Híbrido
 *   - Sincroniza automaticamente com Gateway Group nativo (sem alterar regras de firewall)
 *   - Inventário somente leitura de túneis VPN mostrando prontidão SD-WAN (zero segredos)
 */

require_once('guiconfig.inc');
require_once('/usr/local/pkg/adfm_sdwan.inc');

$savemsg = '';
$input_errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['save_zone'])) {
        $tiers = is_array($_POST['member_tier'] ?? null) ? $_POST['member_tier'] : [];
        $weights = is_array($_POST['member_weight'] ?? null) ? $_POST['member_weight'] : [];
        $members = [];
        foreach ($tiers as $gwName => $tier) {
            if ($tier !== '' && $tier !== 'never') {
                $members[] = [
                    'gateway' => (string)$gwName,
                    'tier' => (string)$tier,
                    'weight' => (int)($weights[$gwName] ?? 1),
                ];
            }
        }
        $res = adfm_sdwan_save_zone([
            'name' => (string)($_POST['zone_name'] ?? ''),
            'zone_type' => (string)($_POST['zone_type'] ?? 'hybrid'),
            'strategy' => (string)($_POST['strategy'] ?? 'hybrid'),
            'trigger' => (string)($_POST['trigger'] ?? 'downlosslatency'),
            'sla_profile' => (string)($_POST['sla_profile'] ?? 'overlay_vpn'),
            'descr' => (string)($_POST['descr'] ?? ''),
            'members' => $members,
        ]);
        if ($res['ok']) {
            $savemsg = sprintf(
                gettext('Zona SD-WAN "%s" salva e sincronizada com Gateway Group nativo (nenhuma regra de firewall foi alterada).'),
                htmlspecialchars($res['zone']['name'], ENT_QUOTES, 'UTF-8')
            );
        } else {
            $input_errors[] = $res['error'];
        }
    } elseif (isset($_POST['delete_zone'])) {
        $zoneName = (string)($_POST['zone_name'] ?? '');
        $delGroup = isset($_POST['delete_gw_group']) && (string)$_POST['delete_gw_group'] === '1';
        $res = adfm_sdwan_delete_zone($zoneName, $delGroup);
        if ($res['ok']) {
            $savemsg = sprintf(gettext('Zona SD-WAN "%s" removida.'), htmlspecialchars($zoneName, ENT_QUOTES, 'UTF-8'));
        } else {
            $input_errors[] = $res['error'];
        }
    }
}

$metrics = adfm_sdwan_collect_metrics();
$gateways = $metrics['gateways'];
$zones = $metrics['zones'] ?? [];
$vpnTunnels = adfm_sdwan_discover_vpn_tunnels();

$pgtitle = [gettext('Services'), gettext('ADFM SD-WAN'), gettext('Zonas SD-WAN & VPN/MPLS')];
include('head.inc');

$tab_array = [];
$tab_array[] = [gettext('Visão Geral & SLA'), false, '/adfm_sdwan.php'];
$tab_array[] = [gettext('Zonas SD-WAN & VPN/MPLS'), true, '/adfm_sdwan_zones.php'];
$tab_array[] = [gettext('Grupos & Thresholds'), false, '/adfm_sdwan_groups.php'];
$tab_array[] = [gettext('Regras SD-WAN (PBR)'), false, '/adfm_sdwan_rules.php'];
display_top_tabs($tab_array);

if ($savemsg !== '') {
    print_info_box($savemsg, 'success');
}
if (!empty($input_errors)) {
    print_input_errors($input_errors);
}

function adfm_link_badge_class(string $linkType): string
{
    switch ($linkType) {
        case 'ipsec_vti':
            return 'label-primary';
        case 'openvpn':
        case 'wireguard':
            return 'label-info';
        case 'mpls':
            return 'label-warning';
        default:
            return 'label-default';
    }
}

function adfm_zone_status_class(string $status): string
{
    if ($status === 'Saudável') return 'label-success';
    if ($status === 'Degradada') return 'label-warning';
    return 'label-danger';
}
?>

<div class="alert alert-info">
    <strong><?=gettext('Como funciona (estilo FortiGate SD-WAN):')?></strong>
    <?=gettext('Agrupe links de Internet WAN, MPLS e túneis VPN roteáveis (IPsec VTI, OpenVPN, WireGuard) dentro de uma mesma Zona SD-WAN. Ao salvar, o módulo sincroniza automaticamente os pesos e um Gateway Group nativo de mesmo nome — pronto para ser usado em rotas ou regras PBR (sempre com confirmação explícita).')?>
</div>

<div class="panel panel-default">
    <div class="panel-heading">
        <h2 class="panel-title"><?=gettext('Criar / Atualizar Zona SD-WAN')?></h2>
    </div>
    <div class="panel-body">
        <div class="btn-group" style="margin-bottom: 12px;">
            <button type="button" class="btn btn-default btn-sm" id="preset-balance"><?=gettext('Balancear Todos (Tier 1 + Pesos)')?></button>
            <button type="button" class="btn btn-default btn-sm" id="preset-failover"><?=gettext('Failover Sequencial (Tier 1 → 5)')?></button>
            <button type="button" class="btn btn-default btn-sm" id="preset-hybrid"><?=gettext('Híbrido MPLS/VPN (MPLS+VPN T1, Backup T2)')?></button>
        </div>

        <form method="post" class="form-horizontal">
            <div class="form-group">
                <label class="col-sm-2 control-label" for="zone_name"><?=gettext('Nome da Zona')?></label>
                <div class="col-sm-4">
                    <input type="text" name="zone_name" id="zone_name" class="form-control" placeholder="SDWAN_MATRIZ_OVERLAY" maxlength="31" required>
                </div>
                <label class="col-sm-2 control-label" for="zone_type"><?=gettext('Tipo de Zona')?></label>
                <div class="col-sm-4">
                    <select name="zone_type" id="zone_type" class="form-control">
                        <option value="hybrid" selected><?=gettext('Híbrida (Internet + MPLS + VPN)')?></option>
                        <option value="vpn_overlay"><?=gettext('VPN Overlay (IPsec VTI / OpenVPN / WG)')?></option>
                        <option value="mpls"><?=gettext('MPLS / Link Dedicado')?></option>
                        <option value="internet"><?=gettext('Internet Multi-WAN')?></option>
                    </select>
                </div>
            </div>
            <div class="form-group">
                <label class="col-sm-2 control-label" for="strategy"><?=gettext('Estratégia')?></label>
                <div class="col-sm-4">
                    <select name="strategy" id="strategy" class="form-control">
                        <option value="load_balance"><?=gettext('Balanceamento com Pesos (todos Tier 1)')?></option>
                        <option value="hybrid" selected><?=gettext('Híbrida (balancear mesmo Tier + failover)')?></option>
                        <option value="failover"><?=gettext('Failover por Prioridade (Tier 1 → 5)')?></option>
                    </select>
                </div>
                <label class="col-sm-2 control-label" for="trigger"><?=gettext('Gatilho (Trigger)')?></label>
                <div class="col-sm-4">
                    <select name="trigger" id="trigger" class="form-control">
                        <option value="down"><?=gettext('Member Down')?></option>
                        <option value="downloss"><?=gettext('Packet Loss')?></option>
                        <option value="downlatency"><?=gettext('High Latency')?></option>
                        <option value="downlosslatency" selected><?=gettext('Packet Loss or High Latency')?></option>
                    </select>
                </div>
            </div>
            <div class="form-group">
                <label class="col-sm-2 control-label" for="sla_profile"><?=gettext('Perfil SLA')?></label>
                <div class="col-sm-4">
                    <select name="sla_profile" id="sla_profile" class="form-control">
                        <?php foreach ($metrics['sla_profiles'] as $p): ?>
                            <option value="<?=htmlspecialchars($p['id'], ENT_QUOTES, 'UTF-8')?>" <?=($p['id'] === 'overlay_vpn' ? 'selected' : '')?>>
                                <?=htmlspecialchars($p['name'], ENT_QUOTES, 'UTF-8')?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <label class="col-sm-2 control-label" for="descr"><?=gettext('Descrição')?></label>
                <div class="col-sm-4">
                    <input type="text" name="descr" id="descr" class="form-control" placeholder="Ex: Balanceamento Túneis DC + MPLS">
                </div>
            </div>

            <div class="form-group">
                <label class="col-sm-2 control-label"><?=gettext('Membros (WAN / MPLS / VPN)')?></label>
                <div class="col-sm-10 table-responsive">
                    <table class="table table-striped table-condensed">
                        <thead>
                            <tr>
                                <th><?=gettext('Gateway / Túnel')?></th>
                                <th><?=gettext('Transporte')?></th>
                                <th><?=gettext('Interface')?></th>
                                <th><?=gettext('Tier')?></th>
                                <th><?=gettext('Peso (1–30)')?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($gateways)): ?>
                                <tr><td colspan="5" class="text-center text-muted"><?=gettext('Nenhum gateway encontrado no sistema.')?></td></tr>
                            <?php else: ?>
                                <?php foreach ($gateways as $idx => $gw): ?>
                                    <tr>
                                        <td><strong><?=htmlspecialchars($gw['name'], ENT_QUOTES, 'UTF-8')?></strong></td>
                                        <td><span class="label <?=adfm_link_badge_class($gw['link_type'] ?? 'wan')?>"><?=htmlspecialchars($gw['link_label'] ?? 'WAN Internet', ENT_QUOTES, 'UTF-8')?></span></td>
                                        <td><?=htmlspecialchars($gw['friendly_interface'] ?: $gw['interface'], ENT_QUOTES, 'UTF-8')?></td>
                                        <td>
                                            <select name="member_tier[<?=htmlspecialchars($gw['name'], ENT_QUOTES, 'UTF-8')?>]" class="form-control input-sm zone-tier-select" data-index="<?=$idx?>" data-type="<?=htmlspecialchars($gw['link_type'] ?? 'wan', ENT_QUOTES, 'UTF-8')?>">
                                                <option value="never">Não incluir</option>
                                                <option value="1" <?=($idx < 2 ? 'selected' : '')?>>Tier 1 (Principal / Balancear)</option>
                                                <option value="2">Tier 2 (Backup 1)</option>
                                                <option value="3">Tier 3 (Backup 2)</option>
                                                <option value="4">Tier 4</option>
                                                <option value="5">Tier 5</option>
                                            </select>
                                        </td>
                                        <td>
                                            <input type="number" name="member_weight[<?=htmlspecialchars($gw['name'], ENT_QUOTES, 'UTF-8')?>]" value="<?=(int)$gw['weight']?>" min="1" max="30" class="form-control input-sm" style="width:70px;">
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="form-group">
                <div class="col-sm-offset-2 col-sm-10">
                    <button type="submit" name="save_zone" value="1" class="btn btn-primary">
                        <i class="fa fa-sitemap"></i> <?=gettext('Salvar Zona SD-WAN')?>
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

<div class="panel panel-default">
    <div class="panel-heading">
        <h2 class="panel-title"><?=gettext('Zonas SD-WAN Configuradas')?></h2>
    </div>
    <div class="panel-body table-responsive">
        <table class="table table-striped table-hover table-condensed">
            <thead>
                <tr>
                    <th><?=gettext('Zona')?></th>
                    <th><?=gettext('Tipo')?></th>
                    <th><?=gettext('Estratégia / Trigger')?></th>
                    <th><?=gettext('Membros (Tier | Peso | Tipo | SLA)')?></th>
                    <th><?=gettext('Saúde')?></th>
                    <th><?=gettext('Ações')?></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($zones)): ?>
                    <tr><td colspan="6" class="text-center text-muted"><?=gettext('Nenhuma Zona SD-WAN cadastrada ainda.')?></td></tr>
                <?php else: ?>
                    <?php foreach ($zones as $z): ?>
                        <tr>
                            <td>
                                <strong><?=htmlspecialchars($z['name'], ENT_QUOTES, 'UTF-8')?></strong>
                                <?php if (!empty($z['descr'])): ?>
                                    <div class="small text-muted"><?=htmlspecialchars($z['descr'], ENT_QUOTES, 'UTF-8')?></div>
                                <?php endif; ?>
                            </td>
                            <td><code><?=htmlspecialchars($z['zone_type'], ENT_QUOTES, 'UTF-8')?></code></td>
                            <td>
                                <?=htmlspecialchars($z['strategy'], ENT_QUOTES, 'UTF-8')?>
                                <div class="small text-muted">Trigger: <code><?=htmlspecialchars($z['trigger'], ENT_QUOTES, 'UTF-8')?></code></div>
                            </td>
                            <td>
                                <?php foreach ($z['members'] as $m): ?>
                                    <div class="small">
                                        <strong><?=htmlspecialchars($m['gateway'], ENT_QUOTES, 'UTF-8')?></strong>
                                        &middot; T<?=(int)$m['tier']?> &middot; Peso <?=(int)$m['weight']?>
                                        <span class="label label-default"><?=htmlspecialchars($m['link_label'], ENT_QUOTES, 'UTF-8')?></span>
                                        <span class="label <?=($m['sla_status'] === 'OK' ? 'label-success' : ($m['sla_status'] === 'Degradado' ? 'label-warning' : 'label-danger'))?>"><?=htmlspecialchars($m['sla_status'], ENT_QUOTES, 'UTF-8')?></span>
                                    </div>
                                <?php endforeach; ?>
                            </td>
                            <td>
                                <span class="label <?=adfm_zone_status_class($z['zone_status'])?>"><?=htmlspecialchars($z['zone_status'], ENT_QUOTES, 'UTF-8')?></span>
                                <div class="small text-muted">T1 ativos: <?=(int)$z['tier1_active']?></div>
                            </td>
                            <td>
                                <form method="post" onsubmit="return confirm('Remover a Zona SD-WAN <?=htmlspecialchars($z['name'], ENT_QUOTES, 'UTF-8')?>?');">
                                    <input type="hidden" name="zone_name" value="<?=htmlspecialchars($z['name'], ENT_QUOTES, 'UTF-8')?>">
                                    <label class="small" style="display:block;font-weight:normal;">
                                        <input type="checkbox" name="delete_gw_group" value="1"> Apagar grupo nativo
                                    </label>
                                    <button type="submit" name="delete_zone" value="1" class="btn btn-danger btn-xs">
                                        <i class="fa fa-trash"></i> Remover
                                    </button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="panel panel-default">
    <div class="panel-heading">
        <h2 class="panel-title"><?=gettext('Inventário de Túneis VPN (Prontidão para Zonas SD-WAN)')?></h2>
    </div>
    <div class="panel-body table-responsive">
        <table class="table table-striped table-hover table-condensed">
            <thead>
                <tr>
                    <th><?=gettext('Tipo')?></th>
                    <th><?=gettext('Descrição')?></th>
                    <th><?=gettext('Remoto')?></th>
                    <th><?=gettext('Interface Real / Atribuída')?></th>
                    <th><?=gettext('Gateway')?></th>
                    <th><?=gettext('Pronto SD-WAN?')?></th>
                    <th><?=gettext('Diagnóstico / Próximo Passo')?></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($vpnTunnels)): ?>
                    <tr><td colspan="7" class="text-center text-muted"><?=gettext('Nenhum túnel IPsec, OpenVPN ou WireGuard encontrado.')?></td></tr>
                <?php else: ?>
                    <?php foreach ($vpnTunnels as $t): ?>
                        <tr>
                            <td><span class="label <?=($t['sdwan_ready'] ? 'label-primary' : 'label-default')?>"><?=htmlspecialchars($t['type_label'], ENT_QUOTES, 'UTF-8')?></span></td>
                            <td><strong><?=htmlspecialchars($t['descr'], ENT_QUOTES, 'UTF-8')?></strong></td>
                            <td><?=htmlspecialchars($t['remote'] ?: '—', ENT_QUOTES, 'UTF-8')?></td>
                            <td>
                                <code><?=htmlspecialchars($t['real_interface'], ENT_QUOTES, 'UTF-8')?></code>
                                <?=($t['assigned_interface'] !== '' ? ' &rarr; <strong>' . htmlspecialchars($t['assigned_interface'], ENT_QUOTES, 'UTF-8') . '</strong>' : '')?>
                            </td>
                            <td><?=htmlspecialchars($t['gateway'] ?: '—', ENT_QUOTES, 'UTF-8')?></td>
                            <td>
                                <?php if ($t['sdwan_ready']): ?>
                                    <span class="label label-success">Pronto</span>
                                <?php else: ?>
                                    <span class="label label-warning">Pendente</span>
                                <?php endif; ?>
                            </td>
                            <td class="small"><?=htmlspecialchars($t['readiness_note'], ENT_QUOTES, 'UTF-8')?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<script type="text/javascript">
//<![CDATA[
document.getElementById('preset-balance').addEventListener('click', function () {
    document.getElementById('strategy').value = 'load_balance';
    var selects = document.querySelectorAll('.zone-tier-select');
    for (var i = 0; i < selects.length; i++) {
        selects[i].value = '1';
    }
});
document.getElementById('preset-failover').addEventListener('click', function () {
    document.getElementById('strategy').value = 'failover';
    var selects = document.querySelectorAll('.zone-tier-select');
    for (var i = 0; i < selects.length; i++) {
        selects[i].value = String(Math.min(5, i + 1));
    }
});
document.getElementById('preset-hybrid').addEventListener('click', function () {
    document.getElementById('strategy').value = 'hybrid';
    var selects = document.querySelectorAll('.zone-tier-select');
    for (var i = 0; i < selects.length; i++) {
        var t = selects[i].getAttribute('data-type');
        selects[i].value = (t === 'mpls' || t === 'ipsec_vti' || t === 'openvpn' || t === 'wireguard') ? '1' : '2';
    }
});
//]]>
</script>

<?php
include('foot.inc');
