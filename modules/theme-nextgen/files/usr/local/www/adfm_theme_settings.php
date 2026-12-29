<?php
/*
 * adfm_theme_settings.php
 *
 * Painel de ativação e restauração segura dos temas ADFM NextGen (Dark / Light).
 * Compatível com proteção CSRF nativa do pfSense (guiconfig.inc / csrf-magic).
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
            $savemsg = sprintf(gettext('Tema "%s" ativado com sucesso. Recarregue a página se necessário.'), htmlspecialchars($res['active'], ENT_QUOTES, 'UTF-8'));
        } else {
            $input_errors[] = $res['error'];
        }
    } elseif (isset($_POST['restore_original'])) {
        $res = adfm_theme_restore_original();
        if ($res['ok']) {
            $savemsg = sprintf(gettext('Tema original restaurado para "%s".'), htmlspecialchars($res['restored'], ENT_QUOTES, 'UTF-8'));
        }
    }
}

$themes = adfm_theme_available_themes();
$currentCss = adfm_theme_current_css();
$originalCss = adfm_theme_saved_original_css();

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
            <?=gettext('Tema ativo atualmente:')?> <code><?=htmlspecialchars($currentCss, ENT_QUOTES, 'UTF-8')?></code>
            &middot;
            <?=gettext('Tema original salvo para rollback:')?> <code><?=htmlspecialchars($originalCss, ENT_QUOTES, 'UTF-8')?></code>
        </p>
        <p class="text-muted">
            <?=gettext('Estes temas utilizam exclusivamente a descoberta nativa do pfSense (/usr/local/www/css/*.css), preservando todos os formulários, CSRF, menus e atualizações do sistema.')?>
        </p>

        <div class="row" style="margin-top: 16px;">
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
                        <div class="panel-body">
                            <div style="border-radius: 6px; padding: 12px; margin-bottom: 12px; background: <?=htmlspecialchars($info['swatch_bg'], ENT_QUOTES, 'UTF-8')?>; border: 1px solid #cbd5e1;">
                                <div style="height: 12px; border-radius: 3px; background: <?=htmlspecialchars($info['swatch_accent'], ENT_QUOTES, 'UTF-8')?>; margin-bottom: 8px; width: 100%;"></div>
                                <div style="display: flex; gap: 8px;">
                                    <div style="flex: 1; height: 36px; border-radius: 4px; background: <?=htmlspecialchars($info['swatch_card'], ENT_QUOTES, 'UTF-8')?>; border: 1px solid rgba(148,163,184,0.35);"></div>
                                    <div style="flex: 1; height: 36px; border-radius: 4px; background: <?=htmlspecialchars($info['swatch_card'], ENT_QUOTES, 'UTF-8')?>; border: 1px solid rgba(148,163,184,0.35);"></div>
                                </div>
                            </div>
                            <p><?=htmlspecialchars($info['description'], ENT_QUOTES, 'UTF-8')?></p>
                            <form method="post">
                                <input type="hidden" name="theme_file" value="<?=htmlspecialchars($cssFile, ENT_QUOTES, 'UTF-8')?>">
                                <button type="submit" name="activate_theme" value="1" class="btn btn-primary btn-sm" <?=($isActive ? 'disabled' : '')?>>
                                    <i class="fa fa-paint-brush"></i> <?=gettext('Ativar Tema')?>
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <hr>
        <form method="post" style="display: inline-block;">
            <button type="submit" name="restore_original" value="1" class="btn btn-default">
                <i class="fa fa-undo"></i> <?=gettext('Restaurar Tema Original do pfSense')?>
            </button>
        </form>
        <a href="/system.php" class="btn btn-link"><?=gettext('Abrir System > General Setup')?></a>
    </div>
</div>

<div class="panel panel-default">
    <div class="panel-heading">
        <h2 class="panel-title"><?=gettext('Prévia de Componentes Nativos')?></h2>
    </div>
    <div class="panel-body">
        <span class="label label-success">Online / SLA OK</span>
        <span class="label label-warning">Degradado</span>
        <span class="label label-danger">Violado / Offline</span>
        <span class="label label-info">Default Gateway</span>
        <div class="progress" style="margin-top: 12px; margin-bottom: 0;">
            <div class="progress-bar progress-bar-success" style="width: 78%;">78% Health Score</div>
        </div>
    </div>
</div>

<?php
include('foot.inc');
