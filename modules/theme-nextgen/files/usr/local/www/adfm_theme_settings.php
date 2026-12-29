<?php
/*
 * adfm_theme_settings.php
 *
 * Painel de ativação/restauração dos temas ADFM NextGen (Light & Dark) e
 * construtor do Dashboard estilo FortiOS 7.4 com cards separados:
 * System Information compacto, CPU, Memory e Bandwidth por interface selecionada.
 */

require_once('guiconfig.inc');
require_once('/usr/local/pkg/adfm_theme.inc');

$savemsg = '';
$input_errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['activate_theme'])) {
        $themeFile = (string)($_POST['theme_file'] ?? '');
        $res = adfm_theme_activate($themeFile);
        if ($res['ok']) {
            $savemsg = sprintf(gettext('Tema "%s" ativado com sucesso. Faça Ctrl+Shift+R para recarregar o CSS.'), htmlspecialchars($res['active'], ENT_QUOTES, 'UTF-8'));
        } else {
            $input_errors[] = $res['error'];
        }
    } elseif (isset($_POST['restore_original'])) {
        $res = adfm_theme_restore_original();
        if ($res['ok']) {
            $savemsg = sprintf(gettext('Tema original restaurado para "%s".'), htmlspecialchars($res['restored'], ENT_QUOTES, 'UTF-8'));
        }
    } elseif (isset($_POST['apply_dashboard_preset'])) {
        $bwIfs = isset($_POST['bandwidth_interfaces']) && is_array($_POST['bandwidth_interfaces'])
            ? $_POST['bandwidth_interfaces']
            : [];
        $res = adfm_theme_apply_dashboard_preset([
            'columns' => (int)($_POST['dashboard_columns'] ?? 3),
            'include_sysinfo' => isset($_POST['include_sysinfo']),
            'include_cpu' => isset($_POST['include_cpu']),
            'include_memory' => isset($_POST['include_memory']),
            'include_sdwan' => isset($_POST['include_sdwan']),
            'bandwidth_interfaces' => $bwIfs,
        ]);
        if ($res['ok']) {
            $savemsg = sprintf(
                gettext('Dashboard estilo FortiOS aplicado (%d colunas, %d card(s) de Bandwidth).'),
                (int)$res['columns'],
                count($res['bandwidth_interfaces'])
            ) . ' <a href="/"><strong>' . gettext('Abrir Dashboard') . ' &rarr;</strong></a>';
        }
    } elseif (isset($_POST['restore_dashboard'])) {
        $res = adfm_theme_restore_dashboard();
        if ($res['ok']) {
            $savemsg = gettext('Layout original do Dashboard restaurado com sucesso.');
        }
    }
}

$themes = adfm_theme_available_themes();
$currentCss = adfm_theme_current_css();
$originalCss = adfm_theme_saved_original_css();
$availableIfs = adfm_theme_list_interfaces();
$hasSdwan = file_exists('/usr/local/www/widgets/widgets/adfm_sdwan.widget.php');
$hasSavedDash = adfm_theme_has_saved_dashboard();

$pgtitle = [gettext('System'), gettext('ADFM NextGen Theme')];
include('head.inc');

if ($savemsg !== '') {
    print_info_box($savemsg, 'success');
}
if (!empty($input_errors)) {
    print_input_errors($input_errors);
}
?>

<div class="panel panel-default">
    <div class="panel-heading">
        <h2 class="panel-title"><?=gettext('Gerenciador de Temas Visuais ADFM NextGen')?></h2>
    </div>
    <div class="panel-body">
        <p>
            <?=gettext('Tema ativo:')?> <code><?=htmlspecialchars($currentCss, ENT_QUOTES, 'UTF-8')?></code>
            &middot;
            <?=gettext('Original salvo para rollback:')?> <code><?=htmlspecialchars($originalCss, ENT_QUOTES, 'UTF-8')?></code>
        </p>

        <div class="row" style="margin-top: 14px;">
            <?php foreach ($themes as $cssFile => $info): $isActive = ($currentCss === $cssFile); ?>
                <div class="col-md-6">
                    <div class="panel <?=($isActive ? 'panel-primary' : 'panel-default')?>">
                        <div class="panel-heading">
                            <h3 class="panel-title">
                                <?=htmlspecialchars($info['label'], ENT_QUOTES, 'UTF-8')?>
                                <?php if ($isActive): ?>
                                    <span class="label label-success pull-right"><?=gettext('Ativo')?></span>
                                <?php endif; ?>
                            </h3>
                        </div>
                        <div class="panel-body" style="padding: 14px;">
                            <div style="border-radius: 4px; padding: 10px; margin-bottom: 10px; background: <?=htmlspecialchars($info['swatch_bg'], ENT_QUOTES, 'UTF-8')?>; border: 1px solid #cbd5e1; display: flex; gap: 8px;">
                                <div style="width: 34px; border-radius: 3px; background: <?=htmlspecialchars($info['swatch_accent'], ENT_QUOTES, 'UTF-8')?>;"></div>
                                <div style="flex: 1; display: flex; gap: 6px;">
                                    <div style="flex: 1; height: 40px; border-radius: 3px; background: <?=htmlspecialchars($info['swatch_card'], ENT_QUOTES, 'UTF-8')?>; border: 1px solid rgba(148,163,184,0.4);"></div>
                                    <div style="flex: 1; height: 40px; border-radius: 3px; background: <?=htmlspecialchars($info['swatch_card'], ENT_QUOTES, 'UTF-8')?>; border: 1px solid rgba(148,163,184,0.4);"></div>
                                </div>
                            </div>
                            <p><?=htmlspecialchars($info['description'], ENT_QUOTES, 'UTF-8')?></p>
                            <form method="post">
                                <input type="hidden" name="theme_file" value="<?=htmlspecialchars($cssFile, ENT_QUOTES, 'UTF-8')?>">
                                <button type="submit" name="activate_theme" value="1" class="btn btn-primary btn-sm" <?=($isActive ? 'disabled' : '')?>>
                                    <i class="fa-solid fa-paint-brush"></i> <?=gettext('Ativar Tema')?>
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <hr>
        <form method="post" style="display: inline-block;">
            <button type="submit" name="restore_original" value="1" class="btn btn-default btn-sm">
                <i class="fa-solid fa-undo"></i> <?=gettext('Restaurar Tema Original do pfSense')?>
            </button>
        </form>
        <a href="/system.php" class="btn btn-link btn-sm"><?=gettext('Abrir System > General Setup')?></a>
    </div>
</div>

<div class="panel panel-default">
    <div class="panel-heading">
        <h2 class="panel-title"><?=gettext('Dashboard Estilo FortiOS (Cards Separados de CPU, Memória e Bandwidth)')?></h2>
    </div>
    <div class="panel-body" style="padding: 16px;">
        <p class="text-muted">
            <?=gettext('Crie em 1 clique um Dashboard enxuto com System Information compacto, gráficos separados de CPU e Memória e 1 card individual de Bandwidth para cada interface que você marcar abaixo. Você também pode adicionar/editar cards depois pelo botão "+" ou pela chave inglesa de cada card.')?>
        </p>

        <form method="post" class="form-horizontal">
            <div class="form-group">
                <label class="col-sm-3 control-label" for="dashboard_columns"><?=gettext('Colunas no Dashboard')?></label>
                <div class="col-sm-3">
                    <select name="dashboard_columns" id="dashboard_columns" class="form-control input-sm">
                        <option value="2">2 colunas</option>
                        <option value="3" selected>3 colunas (Recomendado)</option>
                        <option value="4">4 colunas</option>
                    </select>
                </div>
            </div>

            <div class="form-group">
                <label class="col-sm-3 control-label"><?=gettext('Cards do Sistema')?></label>
                <div class="col-sm-9">
                    <div class="checkbox">
                        <label><input type="checkbox" name="include_sysinfo" value="1" checked> <strong>System Information (ADFM)</strong> — 7 linhas compactas (Hostname, Device ID, Firmware, Mode, Time, Uptime, WAN IP)</label>
                    </div>
                    <div class="checkbox">
                        <label><input type="checkbox" name="include_cpu" value="1" checked> <strong>CPU</strong> — card separado com gráfico SVG de uso em tempo real</label>
                    </div>
                    <div class="checkbox">
                        <label><input type="checkbox" name="include_memory" value="1" checked> <strong>Memory</strong> — card separado com gráfico SVG âmbar em tempo real + States</label>
                    </div>
                    <?php if ($hasSdwan): ?>
                        <div class="checkbox">
                            <label><input type="checkbox" name="include_sdwan" value="1" checked> <strong>ADFM SD-WAN</strong> — monitoramento SLA dos gateways</label>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="form-group">
                <label class="col-sm-3 control-label"><?=gettext('Gráficos Bandwidth por Interface')?></label>
                <div class="col-sm-9">
                    <p class="help-block" style="margin-top: 0;"><?=gettext('Marque quais interfaces devem ganhar seu próprio card de gráfico individual:')?></p>
                    <?php if (empty($availableIfs)): ?>
                        <p class="text-muted"><?=gettext('Nenhuma interface encontrada.')?></p>
                    <?php else: ?>
                        <div class="row">
                            <?php foreach ($availableIfs as $ifKey => $ifLabel): ?>
                                <?php $defaultChecked = ($ifKey === 'wan' || $ifKey === 'lan'); ?>
                                <div class="col-sm-4 col-xs-6">
                                    <div class="checkbox" style="margin-top: 2px; margin-bottom: 4px;">
                                        <label>
                                            <input type="checkbox" name="bandwidth_interfaces[]" value="<?=htmlspecialchars((string)$ifKey, ENT_QUOTES, 'UTF-8')?>" <?=($defaultChecked ? 'checked' : '')?>>
                                            <strong><?=htmlspecialchars((string)$ifLabel, ENT_QUOTES, 'UTF-8')?></strong>
                                            <span class="text-muted small">(<?=htmlspecialchars((string)$ifKey, ENT_QUOTES, 'UTF-8')?>)</span>
                                        </label>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="form-group" style="border-bottom: 0; padding-bottom: 0;">
                <div class="col-sm-offset-3 col-sm-9">
                    <button type="submit" name="apply_dashboard_preset" value="1" class="btn btn-primary btn-sm">
                        <i class="fa-solid fa-table-columns"></i> <?=gettext('Aplicar Dashboard Estilo FortiOS')?>
                    </button>
                    <button type="submit" name="restore_dashboard" value="1" class="btn btn-default btn-sm" style="margin-left: 6px;">
                        <i class="fa-solid fa-undo"></i> <?=($hasSavedDash ? gettext('Restaurar Dashboard Original') : gettext('Remover Cards ADFM do Dashboard'))?>
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

<?php
include('foot.inc');
