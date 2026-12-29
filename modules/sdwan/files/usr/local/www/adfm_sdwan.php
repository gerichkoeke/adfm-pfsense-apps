<?php
/*
 * adfm_sdwan.php
 *
 * Dashboard principal do módulo ADFM SD-WAN para pfSense.
 * Exibe telemetria de latência, jitter, perda, status SLA e grupos de gateways.
 */

require_once('guiconfig.inc');
require_once('/usr/local/pkg/adfm_sdwan.inc');

$savemsg = '';
$input_errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_active_profile'])) {
    $selectedProfile = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($_POST['active_sla_profile'] ?? ''));
    if ($selectedProfile !== '') {
        adfm_cfg_set(ADFM_SDWAN_CONFIG_PATH . '/active_sla_profile', $selectedProfile);
        if (function_exists('write_config')) {
            write_config("ADFM SD-WAN: perfil SLA ativo alterado para '{$selectedProfile}'.");
        }
        $savemsg = gettext('Perfil SLA ativo atualizado com sucesso.');
    }
}

$requestedProfile = isset($_GET['profile']) ? preg_replace('/[^a-zA-Z0-9_-]/', '', (string)$_GET['profile']) : null;
$metrics = adfm_sdwan_collect_metrics($requestedProfile ?: null);
$activeProfile = $metrics['active_profile'];
$summary = $metrics['summary'];

$pgtitle = [gettext('Services'), gettext('ADFM SD-WAN'), gettext('Visão Geral & SLA')];
include('head.inc');

$tab_array = [];
$tab_array[] = [gettext('Visão Geral & SLA'), true, '/adfm_sdwan.php'];
$tab_array[] = [gettext('Zonas SD-WAN & VPN/MPLS'), false, '/adfm_sdwan_zones.php'];
$tab_array[] = [gettext('Grupos & Thresholds'), false, '/adfm_sdwan_groups.php'];
$tab_array[] = [gettext('Regras SD-WAN (PBR)'), false, '/adfm_sdwan_rules.php'];
display_top_tabs($tab_array);

if ($savemsg !== '') {
    print_info_box($savemsg, 'success');
}
if (!empty($input_errors)) {
    print_input_errors($input_errors);
}

function adfm_sdwan_badge_class(string $slaStatus): string
{
    switch ($slaStatus) {
        case 'OK':
            return 'label-success';
        case 'Degradado':
            return 'label-warning';
        case 'Violado':
        case 'Offline':
            return 'label-danger';
        default:
            return 'label-default';
    }
}
?>

<div class="row" style="margin-bottom: 15px;">
    <div class="col-md-3 col-sm-6">
        <div class="panel panel-default">
            <div class="panel-body text-center">
                <div class="text-muted small"><?=gettext('LINKS / ZONAS SD-WAN')?></div>
                <div id="kpi-total" style="font-size: 26px; font-weight: 700;"><?=(int)$summary['total_gateways']?></div>
                <div class="small text-muted">
                    <span id="kpi-zones"><?=(int)($summary['total_zones'] ?? 0)?></span> zonas &middot;
                    <span id="kpi-vpn"><?=(int)($summary['vpn_gateways'] ?? 0)?></span> VPN &middot;
                    <span id="kpi-mpls"><?=(int)($summary['mpls_gateways'] ?? 0)?></span> MPLS &middot;
                    <span id="kpi-groups"><?=(int)$summary['total_groups']?></span> grupos
                </div>
            </div>
        </div>
    </div>
    <div class="col-md-3 col-sm-6">
        <div class="panel panel-success">
            <div class="panel-body text-center">
                <div class="text-muted small"><?=gettext('CONFORME SLA')?></div>
                <div id="kpi-ok" class="text-success" style="font-size: 26px; font-weight: 700;"><?=(int)$summary['ok']?></div>
                <div class="small text-muted"><?=htmlspecialchars($activeProfile['name'], ENT_QUOTES, 'UTF-8')?></div>
            </div>
        </div>
    </div>
    <div class="col-md-3 col-sm-6">
        <div class="panel panel-warning">
            <div class="panel-body text-center">
                <div class="text-muted small"><?=gettext('DEGRADADOS / VIOLADOS')?></div>
                <div style="font-size: 26px; font-weight: 700;">
                    <span id="kpi-degraded" class="text-warning"><?=(int)$summary['degraded']?></span> /
                    <span id="kpi-violated" class="text-danger"><?=(int)$summary['violated']?></span>
                </div>
                <div class="small text-muted">Offline: <span id="kpi-offline"><?=(int)$summary['offline']?></span></div>
            </div>
        </div>
    </div>
    <div class="col-md-3 col-sm-6">
        <div class="panel panel-info">
            <div class="panel-body text-center">
                <div class="text-muted small"><?=gettext('SCORE MÉDIO DE SAÚDE')?></div>
                <div id="kpi-score" style="font-size: 26px; font-weight: 700;"><?=(int)$summary['avg_health_score']?>%</div>
                <div class="small text-muted" id="kpi-updated"><?=htmlspecialchars($metrics['collected_at'], ENT_QUOTES, 'UTF-8')?></div>
            </div>
        </div>
    </div>
</div>

<div class="panel panel-default">
    <div class="panel-heading">
        <h2 class="panel-title"><?=gettext('Controles de Monitoramento e Perfil SLA')?></h2>
    </div>
    <div class="panel-body">
        <form method="post" class="form-inline">
            <div class="form-group" style="margin-right: 12px;">
                <label for="active_sla_profile" style="margin-right: 6px;"><?=gettext('Perfil SLA:')?></label>
                <select name="active_sla_profile" id="active_sla_profile" class="form-control input-sm">
                    <?php foreach ($metrics['sla_profiles'] as $profile): ?>
                        <option value="<?=htmlspecialchars($profile['id'], ENT_QUOTES, 'UTF-8')?>" <?=($profile['id'] === $activeProfile['id'] ? 'selected' : '')?>>
                            <?=htmlspecialchars($profile['name'], ENT_QUOTES, 'UTF-8')?>
                            (RTT &le; <?=htmlspecialchars((string)$profile['max_latency_ms'], ENT_QUOTES, 'UTF-8')?>ms,
                            Jitter &le; <?=htmlspecialchars((string)$profile['max_jitter_ms'], ENT_QUOTES, 'UTF-8')?>ms,
                            Perda &le; <?=htmlspecialchars((string)$profile['max_loss_pct'], ENT_QUOTES, 'UTF-8')?>%)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button type="submit" name="save_active_profile" value="1" class="btn btn-primary btn-sm">
                <i class="fa fa-save"></i> <?=gettext('Aplicar Perfil Padrão')?>
            </button>
            <div class="form-group pull-right">
                <label for="refresh_interval" style="margin-right: 6px;"><?=gettext('Atualização:')?></label>
                <select id="refresh_interval" class="form-control input-sm">
                    <option value="5000">5s</option>
                    <option value="10000" selected>10s</option>
                    <option value="0">Manual</option>
                </select>
                <button type="button" id="btn-refresh-now" class="btn btn-default btn-sm" style="margin-left: 6px;">
                    <i class="fa fa-refresh"></i> <?=gettext('Atualizar')?>
                </button>
            </div>
        </form>
    </div>
</div>

<div class="panel panel-default">
    <div class="panel-heading">
        <h2 class="panel-title"><?=gettext('Qualidade dos Links WAN (dpinger)')?></h2>
    </div>
    <div class="panel-body table-responsive">
        <table class="table table-striped table-hover table-condensed" id="sdwan-gateways-table">
            <thead>
                <tr>
                    <th><?=gettext('Gateway')?></th>
                    <th><?=gettext('Transporte')?></th>
                    <th><?=gettext('Interface')?></th>
                    <th><?=gettext('IP / Monitor')?></th>
                    <th><?=gettext('Latência (RTT)')?></th>
                    <th><?=gettext('Jitter (stddev)')?></th>
                    <th><?=gettext('Perda')?></th>
                    <th><?=gettext('Score')?></th>
                    <th><?=gettext('Status SLA')?></th>
                    <th><?=gettext('Observações')?></th>
                </tr>
            </thead>
            <tbody id="sdwan-gateways-tbody">
                <?php if (empty($metrics['gateways'])): ?>
                    <tr><td colspan="10" class="text-center text-muted"><?=gettext('Nenhum gateway encontrado no sistema.')?></td></tr>
                <?php else: ?>
                    <?php foreach ($metrics['gateways'] as $gw): ?>
                        <tr>
                            <td>
                                <strong><?=htmlspecialchars($gw['name'], ENT_QUOTES, 'UTF-8')?></strong>
                                <?php if ($gw['default']): ?>
                                    <span class="label label-info">Default</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="label <?=(($gw['is_vpn'] ?? false) ? 'label-primary' : (($gw['link_type'] ?? '') === 'mpls' ? 'label-warning' : 'label-default'))?>">
                                    <?=htmlspecialchars($gw['link_label'] ?? 'WAN Internet', ENT_QUOTES, 'UTF-8')?>
                                </span>
                            </td>
                            <td><?=htmlspecialchars($gw['friendly_interface'] ?: $gw['interface'], ENT_QUOTES, 'UTF-8')?></td>
                            <td>
                                <div><?=htmlspecialchars($gw['gateway_ip'] ?: '—', ENT_QUOTES, 'UTF-8')?></div>
                                <small class="text-muted">Mon: <?=htmlspecialchars($gw['monitor_ip'] ?: '—', ENT_QUOTES, 'UTF-8')?></small>
                            </td>
                            <td><?=($gw['delay_ms'] !== null ? number_format($gw['delay_ms'], 2) . ' ms' : '—')?></td>
                            <td><?=($gw['jitter_ms'] !== null ? number_format($gw['jitter_ms'], 2) . ' ms' : '—')?></td>
                            <td><?=($gw['loss_pct'] !== null ? number_format($gw['loss_pct'], 1) . '%' : '—')?></td>
                            <td><?=(int)$gw['health_score']?>%</td>
                            <td><span class="label <?=adfm_sdwan_badge_class($gw['sla_status'])?>"><?=htmlspecialchars($gw['sla_status'], ENT_QUOTES, 'UTF-8')?></span></td>
                            <td><?=htmlspecialchars(implode('; ', $gw['sla_reasons']) ?: 'Dentro dos limites SLA', ENT_QUOTES, 'UTF-8')?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php if (!empty($metrics['zones'])): ?>
<div class="panel panel-default">
    <div class="panel-heading">
        <h2 class="panel-title"><?=gettext('Zonas SD-WAN (Balanceamento Internet + MPLS + VPN)')?></h2>
    </div>
    <div class="panel-body" style="padding: 12px;">
        <div class="row">
            <?php foreach ($metrics['zones'] as $zone): ?>
                <div class="col-md-4 col-sm-6">
                    <div class="panel panel-default" style="margin-bottom: 10px;">
                        <div class="panel-heading">
                            <strong><?=htmlspecialchars($zone['name'], ENT_QUOTES, 'UTF-8')?></strong>
                            <span class="label <?=($zone['zone_status'] === 'Saudável' ? 'label-success' : ($zone['zone_status'] === 'Degradada' ? 'label-warning' : 'label-danger'))?> pull-right"><?=htmlspecialchars($zone['zone_status'], ENT_QUOTES, 'UTF-8')?></span>
                        </div>
                        <div class="panel-body" style="padding: 8px 12px;">
                            <div class="small text-muted"><?=htmlspecialchars($zone['zone_type'], ENT_QUOTES, 'UTF-8')?> &middot; <?=htmlspecialchars($zone['strategy'], ENT_QUOTES, 'UTF-8')?></div>
                            <div class="small">Membros: <strong><?=count($zone['members'])?></strong> &middot; Tier 1 ativos: <strong><?=(int)$zone['tier1_active']?></strong></div>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>
<?php endif; ?>

<div class="panel panel-default">
    <div class="panel-heading">
        <h2 class="panel-title"><?=gettext('Gateway Groups Configurados')?></h2>
    </div>
    <div class="panel-body table-responsive">
        <table class="table table-striped table-hover table-condensed">
            <thead>
                <tr>
                    <th><?=gettext('Nome')?></th>
                    <th><?=gettext('Gatilho (Trigger)')?></th>
                    <th><?=gettext('Membros (Gateway | Tier)')?></th>
                    <th><?=gettext('Descrição')?></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($metrics['gateway_groups'])): ?>
                    <tr><td colspan="4" class="text-center text-muted"><?=gettext('Nenhum Gateway Group configurado.')?> <a href="/adfm_sdwan_groups.php"><?=gettext('Criar agora')?></a></td></tr>
                <?php else: ?>
                    <?php foreach ($metrics['gateway_groups'] as $grp): ?>
                        <tr>
                            <td><strong><?=htmlspecialchars($grp['name'], ENT_QUOTES, 'UTF-8')?></strong></td>
                            <td><code><?=htmlspecialchars($grp['trigger'], ENT_QUOTES, 'UTF-8')?></code></td>
                            <td><?=htmlspecialchars(implode(', ', $grp['members']), ENT_QUOTES, 'UTF-8')?></td>
                            <td><?=htmlspecialchars($grp['descr'], ENT_QUOTES, 'UTF-8')?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<script type="text/javascript">
//<![CDATA[
(function () {
    var timer = null;

    function esc(text) {
        var div = document.createElement('div');
        div.textContent = (text === null || text === undefined) ? '' : String(text);
        return div.innerHTML;
    }

    function badgeClass(status) {
        if (status === 'OK') return 'label-success';
        if (status === 'Degradado') return 'label-warning';
        if (status === 'Violado' || status === 'Offline') return 'label-danger';
        return 'label-default';
    }

    function refreshMetrics() {
        var profile = document.getElementById('active_sla_profile').value;
        var xhr = new XMLHttpRequest();
        xhr.open('GET', '/adfm_sdwan_api.php?profile=' + encodeURIComponent(profile) + '&_t=' + Date.now(), true);
        xhr.onreadystatechange = function () {
            if (xhr.readyState !== 4 || xhr.status !== 200) return;
            try {
                var data = JSON.parse(xhr.responseText);
                document.getElementById('kpi-total').textContent = data.summary.total_gateways;
                document.getElementById('kpi-groups').textContent = data.summary.total_groups;
                if (document.getElementById('kpi-zones')) document.getElementById('kpi-zones').textContent = data.summary.total_zones || 0;
                if (document.getElementById('kpi-vpn')) document.getElementById('kpi-vpn').textContent = data.summary.vpn_gateways || 0;
                if (document.getElementById('kpi-mpls')) document.getElementById('kpi-mpls').textContent = data.summary.mpls_gateways || 0;
                document.getElementById('kpi-ok').textContent = data.summary.ok;
                document.getElementById('kpi-degraded').textContent = data.summary.degraded;
                document.getElementById('kpi-violated').textContent = data.summary.violated;
                document.getElementById('kpi-offline').textContent = data.summary.offline;
                document.getElementById('kpi-score').textContent = data.summary.avg_health_score + '%';
                document.getElementById('kpi-updated').textContent = data.collected_at;

                var tbody = document.getElementById('sdwan-gateways-tbody');
                if (!data.gateways || data.gateways.length === 0) {
                    tbody.innerHTML = '<tr><td colspan="10" class="text-center text-muted">Nenhum gateway encontrado no sistema.</td></tr>';
                    return;
                }
                var rows = '';
                for (var i = 0; i < data.gateways.length; i++) {
                    var gw = data.gateways[i];
                    var reasons = (gw.sla_reasons && gw.sla_reasons.length) ? gw.sla_reasons.join('; ') : 'Dentro dos limites SLA';
                    var linkCls = gw.is_vpn ? 'label-primary' : (gw.link_type === 'mpls' ? 'label-warning' : 'label-default');
                    rows += '<tr>'
                        + '<td><strong>' + esc(gw.name) + '</strong>' + (gw.default ? ' <span class="label label-info">Default</span>' : '') + '</td>'
                        + '<td><span class="label ' + linkCls + '">' + esc(gw.link_label || 'WAN Internet') + '</span></td>'
                        + '<td>' + esc(gw.friendly_interface || gw.interface) + '</td>'
                        + '<td><div>' + esc(gw.gateway_ip || '—') + '</div><small class="text-muted">Mon: ' + esc(gw.monitor_ip || '—') + '</small></td>'
                        + '<td>' + (gw.delay_ms !== null ? gw.delay_ms.toFixed(2) + ' ms' : '—') + '</td>'
                        + '<td>' + (gw.jitter_ms !== null ? gw.jitter_ms.toFixed(2) + ' ms' : '—') + '</td>'
                        + '<td>' + (gw.loss_pct !== null ? gw.loss_pct.toFixed(1) + '%' : '—') + '</td>'
                        + '<td>' + esc(gw.health_score) + '%</td>'
                        + '<td><span class="label ' + badgeClass(gw.sla_status) + '">' + esc(gw.sla_status) + '</span></td>'
                        + '<td>' + esc(reasons) + '</td>'
                        + '</tr>';
                }
                tbody.innerHTML = rows;
            } catch (e) {}
        };
        xhr.send(null);
    }

    function schedule() {
        if (timer) {
            clearInterval(timer);
            timer = null;
        }
        var ms = parseInt(document.getElementById('refresh_interval').value, 10);
        if (ms > 0) {
            timer = setInterval(refreshMetrics, ms);
        }
    }

    document.getElementById('refresh_interval').addEventListener('change', schedule);
    document.getElementById('btn-refresh-now').addEventListener('click', refreshMetrics);
    schedule();
})();
//]]>
</script>

<?php
include('foot.inc');
