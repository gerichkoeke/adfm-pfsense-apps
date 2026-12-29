<?php
/*
 * adfm_sdwan.widget.php
 *
 * Widget nativo de Dashboard do pfSense para acompanhamento rápido de SD-WAN / SLA.
 */

require_once('guiconfig.inc');
require_once('/usr/local/pkg/adfm_sdwan.inc');

$metrics = adfm_sdwan_collect_metrics();
$summary = $metrics['summary'];
?>
<div class="table-responsive">
    <table class="table table-striped table-hover table-condensed">
        <thead>
            <tr>
                <th><?=gettext('Gateway')?></th>
                <th><?=gettext('RTT')?></th>
                <th><?=gettext('Jitter')?></th>
                <th><?=gettext('Perda')?></th>
                <th><?=gettext('SLA')?></th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($metrics['gateways'])): ?>
                <tr><td colspan="5" class="text-center text-muted"><?=gettext('Nenhum gateway monitorado.')?></td></tr>
            <?php else: ?>
                <?php foreach ($metrics['gateways'] as $gw): ?>
                    <?php
                        $cls = 'label-default';
                        if ($gw['sla_status'] === 'OK') $cls = 'label-success';
                        elseif ($gw['sla_status'] === 'Degradado') $cls = 'label-warning';
                        elseif ($gw['sla_status'] === 'Violado' || $gw['sla_status'] === 'Offline') $cls = 'label-danger';
                    ?>
                    <tr>
                        <td>
                            <strong><?=htmlspecialchars($gw['name'], ENT_QUOTES, 'UTF-8')?></strong>
                            <span class="label <?=(($gw['is_vpn'] ?? false) ? 'label-primary' : (($gw['link_type'] ?? '') === 'mpls' ? 'label-warning' : 'label-default'))?>" style="font-size:9px;"><?=htmlspecialchars($gw['link_type'] === 'ipsec_vti' ? 'VTI' : ($gw['link_type'] === 'openvpn' ? 'OVPN' : ($gw['link_type'] === 'wireguard' ? 'WG' : ($gw['link_type'] === 'mpls' ? 'MPLS' : 'WAN'))), ENT_QUOTES, 'UTF-8')?></span>
                        </td>
                        <td><?=($gw['delay_ms'] !== null ? number_format($gw['delay_ms'], 1) . 'ms' : '—')?></td>
                        <td><?=($gw['jitter_ms'] !== null ? number_format($gw['jitter_ms'], 1) . 'ms' : '—')?></td>
                        <td><?=($gw['loss_pct'] !== null ? number_format($gw['loss_pct'], 1) . '%' : '—')?></td>
                        <td><span class="label <?=$cls?>"><?=htmlspecialchars($gw['sla_status'], ENT_QUOTES, 'UTF-8')?></span></td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
    <div class="text-right" style="padding: 6px 8px;">
        <small class="text-muted">Zonas: <strong><?=(int)($summary['total_zones'] ?? 0)?></strong> &middot; Score médio: <strong><?=(int)$summary['avg_health_score']?>%</strong> &middot; </small>
        <a href="/adfm_sdwan.php" class="small"><?=gettext('Abrir ADFM SD-WAN')?> &rarr;</a>
    </div>
</div>
