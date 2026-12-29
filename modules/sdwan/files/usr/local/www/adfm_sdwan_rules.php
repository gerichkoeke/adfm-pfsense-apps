<?php
/*
 * adfm_sdwan_rules.php
 *
 * Gestão de regras PBR (Policy-Based Routing) integradas ao pfSense.
 * EXIGE confirmação explícita do administrador antes de criar ou alterar qualquer regra.
 */

require_once('guiconfig.inc');
require_once('/usr/local/pkg/adfm_sdwan.inc');

$savemsg = '';
$input_errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['apply_pbr_rule'])) {
    $explicitConfirmation = isset($_POST['confirm_rule_change']) && (string)$_POST['confirm_rule_change'] === '1';
    $res = adfm_sdwan_apply_pbr_rule([
        'rule_index' => (string)($_POST['rule_index'] ?? ''),
        'interface' => (string)($_POST['interface'] ?? ''),
        'protocol' => (string)($_POST['protocol'] ?? 'any'),
        'source' => (string)($_POST['source'] ?? 'any'),
        'destination' => (string)($_POST['destination'] ?? 'any'),
        'dst_port' => (string)($_POST['dst_port'] ?? ''),
        'gateway' => (string)($_POST['gateway'] ?? ''),
        'descr' => (string)($_POST['descr'] ?? ''),
    ], $explicitConfirmation);

    if ($res['ok']) {
        $savemsg = gettext('Regra PBR aplicada com confirmação explícita do administrador.');
    } else {
        $input_errors[] = $res['error'];
    }
}

$metrics = adfm_sdwan_collect_metrics();
$pbrRules = adfm_sdwan_list_pbr_rules();
$staticRoutes = adfm_sdwan_list_static_routes();
$interfaces = function_exists('get_configured_interface_with_descr') ? get_configured_interface_with_descr() : [];

$pgtitle = [gettext('Services'), gettext('ADFM SD-WAN'), gettext('Regras SD-WAN (PBR)')];
include('head.inc');

$tab_array = [];
$tab_array[] = [gettext('Visão Geral & SLA'), false, '/adfm_sdwan.php'];
$tab_array[] = [gettext('Zonas SD-WAN & VPN/MPLS'), false, '/adfm_sdwan_zones.php'];
$tab_array[] = [gettext('Grupos & Thresholds'), false, '/adfm_sdwan_groups.php'];
$tab_array[] = [gettext('Regras SD-WAN (PBR)'), true, '/adfm_sdwan_rules.php'];
display_top_tabs($tab_array);

if ($savemsg !== '') {
    print_info_box($savemsg, 'success');
}
if (!empty($input_errors)) {
    print_input_errors($input_errors);
}
?>

<div class="alert alert-warning">
    <strong><?=gettext('Política de Segurança:')?></strong>
    <?=gettext('Nenhuma regra de firewall existente é alterada automaticamente pelo ADFM SD-WAN. Toda criação ou edição de regra PBR exige marcação da caixa de confirmação explícita abaixo.')?>
</div>

<div class="panel panel-default">
    <div class="panel-heading">
        <h2 class="panel-title"><?=gettext('Nova Regra de Roteamento por Política (PBR)')?></h2>
    </div>
    <div class="panel-body">
        <form method="post" class="form-horizontal" id="pbr-form">
            <div class="form-group">
                <label class="col-sm-2 control-label" for="pbr_interface"><?=gettext('Interface')?></label>
                <div class="col-sm-4">
                    <select name="interface" id="pbr_interface" class="form-control" required>
                        <?php foreach ($interfaces as $ifKey => $ifDescr): ?>
                            <option value="<?=htmlspecialchars((string)$ifKey, ENT_QUOTES, 'UTF-8')?>"><?=htmlspecialchars($ifDescr . " ({$ifKey})", ENT_QUOTES, 'UTF-8')?></option>
                        <?php endforeach; ?>
                        <?php if (empty($interfaces)): ?>
                            <option value="lan">LAN (lan)</option>
                        <?php endif; ?>
                    </select>
                </div>
                <label class="col-sm-2 control-label" for="pbr_gateway"><?=gettext('Gateway / Grupo')?></label>
                <div class="col-sm-4">
                    <select name="gateway" id="pbr_gateway" class="form-control" required>
                        <?php if (!empty($metrics['zones'])): ?>
                        <optgroup label="Zonas SD-WAN (Internet / MPLS / VPN)">
                            <?php foreach ($metrics['zones'] as $z): ?>
                                <option value="<?=htmlspecialchars($z['name'], ENT_QUOTES, 'UTF-8')?>"><?=htmlspecialchars($z['name'], ENT_QUOTES, 'UTF-8')?> (<?=htmlspecialchars($z['strategy'], ENT_QUOTES, 'UTF-8')?>)</option>
                            <?php endforeach; ?>
                        </optgroup>
                        <?php endif; ?>
                        <optgroup label="Gateway Groups">
                            <?php foreach ($metrics['gateway_groups'] as $grp): ?>
                                <option value="<?=htmlspecialchars($grp['name'], ENT_QUOTES, 'UTF-8')?>"><?=htmlspecialchars($grp['name'], ENT_QUOTES, 'UTF-8')?> (<?=htmlspecialchars($grp['trigger'], ENT_QUOTES, 'UTF-8')?>)</option>
                            <?php endforeach; ?>
                        </optgroup>
                        <optgroup label="Gateways">
                            <?php foreach ($metrics['gateways'] as $gw): ?>
                                <option value="<?=htmlspecialchars($gw['name'], ENT_QUOTES, 'UTF-8')?>"><?=htmlspecialchars($gw['name'], ENT_QUOTES, 'UTF-8')?></option>
                            <?php endforeach; ?>
                        </optgroup>
                    </select>
                </div>
            </div>
            <div class="form-group">
                <label class="col-sm-2 control-label" for="pbr_protocol"><?=gettext('Protocolo')?></label>
                <div class="col-sm-2">
                    <select name="protocol" id="pbr_protocol" class="form-control">
                        <option value="any">any</option>
                        <option value="tcp">TCP</option>
                        <option value="udp">UDP</option>
                        <option value="tcp/udp">TCP/UDP</option>
                        <option value="icmp">ICMP</option>
                    </select>
                </div>
                <label class="col-sm-1 control-label" for="pbr_source"><?=gettext('Origem')?></label>
                <div class="col-sm-3">
                    <input type="text" name="source" id="pbr_source" class="form-control" value="any" placeholder="any ou CIDR/alias">
                </div>
                <label class="col-sm-1 control-label" for="pbr_dest"><?=gettext('Destino')?></label>
                <div class="col-sm-3">
                    <input type="text" name="destination" id="pbr_dest" class="form-control" value="any" placeholder="any ou CIDR/alias">
                </div>
            </div>
            <div class="form-group">
                <label class="col-sm-2 control-label" for="pbr_port"><?=gettext('Porta Destino')?></label>
                <div class="col-sm-3">
                    <input type="text" name="dst_port" id="pbr_port" class="form-control" placeholder="Opcional (ex: 443 ou 5060)">
                </div>
                <label class="col-sm-1 control-label" for="pbr_descr"><?=gettext('Descrição')?></label>
                <div class="col-sm-6">
                    <input type="text" name="descr" id="pbr_descr" class="form-control" placeholder="Ex: Tráfego ERP via Failover SD-WAN">
                </div>
            </div>
            <div class="form-group">
                <div class="col-sm-offset-2 col-sm-10">
                    <div class="well well-sm" id="pbr-preview">
                        <strong><?=gettext('Preview da alteração:')?></strong>
                        <span id="pbr-preview-text">—</span>
                    </div>
                    <div class="checkbox">
                        <label>
                            <input type="checkbox" name="confirm_rule_change" id="confirm_rule_change" value="1" required>
                            <strong><?=gettext('Confirmo explicitamente que revisei esta regra PBR e autorizo sua gravação em config.xml e recarga do filtro (pf).')?></strong>
                        </label>
                    </div>
                </div>
            </div>
            <div class="form-group">
                <div class="col-sm-offset-2 col-sm-10">
                    <button type="submit" name="apply_pbr_rule" value="1" class="btn btn-warning" id="btn-apply-pbr" disabled>
                        <i class="fa fa-shield"></i> <?=gettext('Aplicar Regra PBR com Confirmação')?>
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

<div class="panel panel-default">
    <div class="panel-heading">
        <h2 class="panel-title"><?=gettext('Regras Existentes com Gateway / PBR')?></h2>
    </div>
    <div class="panel-body table-responsive">
        <table class="table table-striped table-hover table-condensed">
            <thead>
                <tr>
                    <th>#</th>
                    <th><?=gettext('Interface')?></th>
                    <th><?=gettext('Proto')?></th>
                    <th><?=gettext('Origem')?></th>
                    <th><?=gettext('Destino')?></th>
                    <th><?=gettext('Gateway / Grupo')?></th>
                    <th><?=gettext('Descrição')?></th>
                    <th><?=gettext('Origem Gestão')?></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($pbrRules)): ?>
                    <tr><td colspan="8" class="text-center text-muted"><?=gettext('Nenhuma regra PBR com gateway explícito encontrada.')?></td></tr>
                <?php else: ?>
                    <?php foreach ($pbrRules as $rule): ?>
                        <tr>
                            <td><?=(int)$rule['index']?></td>
                            <td><?=htmlspecialchars($rule['interface'], ENT_QUOTES, 'UTF-8')?></td>
                            <td><?=htmlspecialchars($rule['protocol'], ENT_QUOTES, 'UTF-8')?></td>
                            <td><?=htmlspecialchars($rule['source'], ENT_QUOTES, 'UTF-8')?></td>
                            <td><?=htmlspecialchars($rule['destination'], ENT_QUOTES, 'UTF-8')?><?=($rule['dst_port'] !== 'any' ? ':' . htmlspecialchars($rule['dst_port'], ENT_QUOTES, 'UTF-8') : '')?></td>
                            <td><code><?=htmlspecialchars($rule['gateway'], ENT_QUOTES, 'UTF-8')?></code></td>
                            <td><?=htmlspecialchars($rule['descr'], ENT_QUOTES, 'UTF-8')?></td>
                            <td>
                                <?php if ($rule['managed']): ?>
                                    <span class="label label-primary">ADFM SD-WAN</span>
                                <?php else: ?>
                                    <span class="label label-default">Nativa</span>
                                <?php endif; ?>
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
        <h2 class="panel-title"><?=gettext('Rotas Estáticas (MPLS / VPN / WAN — Somente Leitura)')?></h2>
    </div>
    <div class="panel-body table-responsive">
        <table class="table table-striped table-hover table-condensed">
            <thead>
                <tr>
                    <th><?=gettext('Rede Destino')?></th>
                    <th><?=gettext('Gateway')?></th>
                    <th><?=gettext('Descrição')?></th>
                    <th><?=gettext('Status')?></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($staticRoutes)): ?>
                    <tr><td colspan="4" class="text-center text-muted"><?=gettext('Nenhuma rota estática configurada.')?></td></tr>
                <?php else: ?>
                    <?php foreach ($staticRoutes as $sr): ?>
                        <tr>
                            <td><code><?=htmlspecialchars($sr['network'], ENT_QUOTES, 'UTF-8')?></code></td>
                            <td><?=htmlspecialchars($sr['gateway'], ENT_QUOTES, 'UTF-8')?></td>
                            <td><?=htmlspecialchars($sr['descr'], ENT_QUOTES, 'UTF-8')?></td>
                            <td><?=($sr['disabled'] ? '<span class="label label-default">Desabilitada</span>' : '<span class="label label-success">Ativa</span>')?></td>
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
    function updatePreview() {
        var iface = document.getElementById('pbr_interface').value;
        var gw = document.getElementById('pbr_gateway').value;
        var proto = document.getElementById('pbr_protocol').value;
        var src = document.getElementById('pbr_source').value || 'any';
        var dst = document.getElementById('pbr_dest').value || 'any';
        var port = document.getElementById('pbr_port').value;
        var portTxt = port ? ':' + port : '';
        document.getElementById('pbr-preview-text').textContent =
            'PASS [' + iface + '] ' + proto.toUpperCase() + ' ' + src + ' -> ' + dst + portTxt + ' via gateway ' + gw;
    }

    var checkbox = document.getElementById('confirm_rule_change');
    var btn = document.getElementById('btn-apply-pbr');
    checkbox.addEventListener('change', function () {
        btn.disabled = !checkbox.checked;
    });

    ['pbr_interface', 'pbr_gateway', 'pbr_protocol', 'pbr_source', 'pbr_dest', 'pbr_port'].forEach(function (id) {
        var el = document.getElementById(id);
        el.addEventListener('change', updatePreview);
        el.addEventListener('input', updatePreview);
    });
    updatePreview();
})();
//]]>
</script>

<?php
include('foot.inc');
