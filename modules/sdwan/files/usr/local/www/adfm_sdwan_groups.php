<?php
/*
 * adfm_sdwan_groups.php
 *
 * Gestão de Gateway Groups (Failover Tier 1..5 e Load-Balance mesmo Tier),
 * thresholds do dpinger e perfis SLA customizados.
 */

require_once('guiconfig.inc');
require_once('/usr/local/pkg/adfm_sdwan.inc');

$savemsg = '';
$input_errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['save_group'])) {
        $items = [];
        $tiers = is_array($_POST['gw_tier'] ?? null) ? $_POST['gw_tier'] : [];
        foreach ($tiers as $gwName => $tier) {
            if ($tier !== '' && $tier !== 'skip') {
                $items[] = [
                    'gateway' => (string)$gwName,
                    'tier' => (string)$tier,
                ];
            }
        }
        $res = adfm_sdwan_save_gateway_group([
            'name' => (string)($_POST['group_name'] ?? ''),
            'trigger' => (string)($_POST['trigger'] ?? 'downlosslatency'),
            'descr' => (string)($_POST['descr'] ?? ''),
            'items' => $items,
        ]);
        if ($res['ok']) {
            $savemsg = sprintf(gettext('Gateway Group "%s" salvo e aplicado com sucesso.'), htmlspecialchars($res['group']['name'], ENT_QUOTES, 'UTF-8'));
        } else {
            $input_errors[] = $res['error'];
        }
    } elseif (isset($_POST['save_thresholds'])) {
        $gwName = (string)($_POST['gateway_name'] ?? '');
        $res = adfm_sdwan_save_gateway_thresholds($gwName, [
            'latencylow' => $_POST['latencylow'] ?? '',
            'latencyhigh' => $_POST['latencyhigh'] ?? '',
            'losslow' => $_POST['losslow'] ?? '',
            'losshigh' => $_POST['losshigh'] ?? '',
            'interval' => $_POST['interval'] ?? '',
            'loss_interval' => $_POST['loss_interval'] ?? '',
            'weight' => $_POST['weight'] ?? '',
        ]);
        if ($res['ok']) {
            $savemsg = sprintf(gettext('Thresholds dpinger atualizados para "%s".'), htmlspecialchars($gwName, ENT_QUOTES, 'UTF-8'));
        } else {
            $input_errors[] = $res['error'];
        }
    } elseif (isset($_POST['save_sla_profile'])) {
        $res = adfm_sdwan_save_sla_profile([
            'id' => (string)($_POST['sla_id'] ?? ''),
            'name' => (string)($_POST['sla_name'] ?? ''),
            'max_latency_ms' => (float)($_POST['max_latency_ms'] ?? 0),
            'max_jitter_ms' => (float)($_POST['max_jitter_ms'] ?? 0),
            'max_loss_pct' => (float)($_POST['max_loss_pct'] ?? 0),
        ]);
        if ($res['ok']) {
            $savemsg = sprintf(gettext('Perfil SLA "%s" salvo.'), htmlspecialchars($res['profile']['name'], ENT_QUOTES, 'UTF-8'));
        } else {
            $input_errors[] = $res['error'];
        }
    }
}

$metrics = adfm_sdwan_collect_metrics();
$gateways = $metrics['gateways'];

$pgtitle = [gettext('Services'), gettext('ADFM SD-WAN'), gettext('Grupos & Failover')];
include('head.inc');

$tab_array = [];
$tab_array[] = [gettext('Visão Geral & SLA'), false, '/adfm_sdwan.php'];
$tab_array[] = [gettext('Zonas SD-WAN & VPN/MPLS'), false, '/adfm_sdwan_zones.php'];
$tab_array[] = [gettext('Grupos & Thresholds'), true, '/adfm_sdwan_groups.php'];
$tab_array[] = [gettext('Regras SD-WAN (PBR)'), false, '/adfm_sdwan_rules.php'];
display_top_tabs($tab_array);

if ($savemsg !== '') {
    print_info_box($savemsg, 'success');
}
if (!empty($input_errors)) {
    print_input_errors($input_errors);
}
?>

<div class="panel panel-default">
    <div class="panel-heading">
        <h2 class="panel-title"><?=gettext('Criar / Atualizar Gateway Group (Failover ou Balanceamento)')?></h2>
    </div>
    <div class="panel-body">
        <div class="btn-group" style="margin-bottom: 12px;">
            <button type="button" class="btn btn-default btn-sm" id="tpl-failover"><?=gettext('Modelo Failover (Tier 1, 2, 3...)')?></button>
            <button type="button" class="btn btn-default btn-sm" id="tpl-loadbalance"><?=gettext('Modelo Load-Balance (Todos Tier 1)')?></button>
        </div>
        <form method="post" class="form-horizontal">
            <div class="form-group">
                <label class="col-sm-2 control-label" for="group_name"><?=gettext('Nome do Grupo')?></label>
                <div class="col-sm-4">
                    <input type="text" name="group_name" id="group_name" class="form-control" placeholder="SDWAN_CORP_FAILOVER" maxlength="31" required>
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
                <label class="col-sm-2 control-label" for="descr"><?=gettext('Descrição')?></label>
                <div class="col-sm-10">
                    <input type="text" name="descr" id="descr" class="form-control" placeholder="Grupo SD-WAN gerenciado pelo ADFM">
                </div>
            </div>
            <div class="form-group">
                <label class="col-sm-2 control-label"><?=gettext('Prioridade dos Links')?></label>
                <div class="col-sm-10 table-responsive">
                    <table class="table table-striped table-condensed">
                        <thead>
                            <tr>
                                <th><?=gettext('Gateway')?></th>
                                <th><?=gettext('Interface')?></th>
                                <th><?=gettext('Peso')?></th>
                                <th><?=gettext('Tier')?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($gateways as $i => $gw): ?>
                                <tr>
                                    <td><strong><?=htmlspecialchars($gw['name'], ENT_QUOTES, 'UTF-8')?></strong></td>
                                    <td><?=htmlspecialchars($gw['friendly_interface'] ?: $gw['interface'], ENT_QUOTES, 'UTF-8')?></td>
                                    <td><?=(int)$gw['weight']?></td>
                                    <td>
                                        <select name="gw_tier[<?=htmlspecialchars($gw['name'], ENT_QUOTES, 'UTF-8')?>]" class="form-control input-sm sdwan-tier-select" data-index="<?=$i?>">
                                            <option value="never">Never</option>
                                            <option value="1" <?=($i === 0 ? 'selected' : '')?>>Tier 1 (Principal)</option>
                                            <option value="2" <?=($i === 1 ? 'selected' : '')?>>Tier 2 (Backup 1)</option>
                                            <option value="3">Tier 3 (Backup 2)</option>
                                            <option value="4">Tier 4</option>
                                            <option value="5">Tier 5</option>
                                        </select>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="form-group">
                <div class="col-sm-offset-2 col-sm-10">
                    <button type="submit" name="save_group" value="1" class="btn btn-primary">
                        <i class="fa fa-save"></i> <?=gettext('Salvar Gateway Group')?>
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

<div class="panel panel-default">
    <div class="panel-heading">
        <h2 class="panel-title"><?=gettext('Thresholds do dpinger e Peso de Balanceamento por Gateway')?></h2>
    </div>
    <div class="panel-body table-responsive">
        <table class="table table-striped table-condensed">
            <thead>
                <tr>
                    <th><?=gettext('Gateway')?></th>
                    <th>Latency Low/High (ms)</th>
                    <th>Loss Low/High (%)</th>
                    <th>Interval / Loss Int (ms)</th>
                    <th>Peso</th>
                    <th><?=gettext('Ação')?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($gateways as $gw): $th = $gw['thresholds']; ?>
                    <tr>
                        <form method="post">
                            <td>
                                <strong><?=htmlspecialchars($gw['name'], ENT_QUOTES, 'UTF-8')?></strong>
                                <input type="hidden" name="gateway_name" value="<?=htmlspecialchars($gw['name'], ENT_QUOTES, 'UTF-8')?>">
                            </td>
                            <td>
                                <input type="number" name="latencylow" value="<?=htmlspecialchars((string)$th['latencylow'], ENT_QUOTES, 'UTF-8')?>" class="form-control input-sm" style="width:70px;display:inline-block;" placeholder="200">
                                <input type="number" name="latencyhigh" value="<?=htmlspecialchars((string)$th['latencyhigh'], ENT_QUOTES, 'UTF-8')?>" class="form-control input-sm" style="width:70px;display:inline-block;" placeholder="500">
                            </td>
                            <td>
                                <input type="number" name="losslow" value="<?=htmlspecialchars((string)$th['losslow'], ENT_QUOTES, 'UTF-8')?>" class="form-control input-sm" style="width:65px;display:inline-block;" placeholder="10">
                                <input type="number" name="losshigh" value="<?=htmlspecialchars((string)$th['losshigh'], ENT_QUOTES, 'UTF-8')?>" class="form-control input-sm" style="width:65px;display:inline-block;" placeholder="20">
                            </td>
                            <td>
                                <input type="number" name="interval" value="<?=htmlspecialchars((string)$th['interval'], ENT_QUOTES, 'UTF-8')?>" class="form-control input-sm" style="width:75px;display:inline-block;" placeholder="500">
                                <input type="number" name="loss_interval" value="<?=htmlspecialchars((string)$th['loss_interval'], ENT_QUOTES, 'UTF-8')?>" class="form-control input-sm" style="width:75px;display:inline-block;" placeholder="2000">
                            </td>
                            <td>
                                <input type="number" name="weight" value="<?=(int)$gw['weight']?>" min="1" max="30" class="form-control input-sm" style="width:65px;">
                            </td>
                            <td>
                                <button type="submit" name="save_thresholds" value="1" class="btn btn-primary btn-xs">
                                    <i class="fa fa-check"></i> <?=gettext('Aplicar')?>
                                </button>
                            </td>
                        </form>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="panel panel-default">
    <div class="panel-heading">
        <h2 class="panel-title"><?=gettext('Perfis SLA Customizados')?></h2>
    </div>
    <div class="panel-body">
        <form method="post" class="form-inline">
            <input type="text" name="sla_id" class="form-control input-sm" placeholder="id (ex: erp_critico)" required style="margin-right:6px;">
            <input type="text" name="sla_name" class="form-control input-sm" placeholder="Nome do Perfil" required style="margin-right:6px;">
            <input type="number" step="0.1" name="max_latency_ms" class="form-control input-sm" placeholder="Max RTT ms" required style="width:110px;margin-right:6px;">
            <input type="number" step="0.1" name="max_jitter_ms" class="form-control input-sm" placeholder="Max Jitter ms" required style="width:115px;margin-right:6px;">
            <input type="number" step="0.1" name="max_loss_pct" class="form-control input-sm" placeholder="Max Perda %" required style="width:110px;margin-right:6px;">
            <button type="submit" name="save_sla_profile" value="1" class="btn btn-success btn-sm">
                <i class="fa fa-plus"></i> <?=gettext('Salvar Perfil SLA')?>
            </button>
        </form>
    </div>
</div>

<script type="text/javascript">
//<![CDATA[
document.getElementById('tpl-failover').addEventListener('click', function () {
    var selects = document.querySelectorAll('.sdwan-tier-select');
    for (var i = 0; i < selects.length; i++) {
        selects[i].value = String(Math.min(5, i + 1));
    }
});
document.getElementById('tpl-loadbalance').addEventListener('click', function () {
    var selects = document.querySelectorAll('.sdwan-tier-select');
    for (var i = 0; i < selects.length; i++) {
        selects[i].value = '1';
    }
});
//]]>
</script>

<?php
include('foot.inc');
