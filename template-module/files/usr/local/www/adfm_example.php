<?php
/*
 * adfm_example.php
 *
 * Página WebGUI de referência para novos módulos ADFM no pfSense.
 */

require_once('guiconfig.inc');
require_once('/usr/local/pkg/adfm_example.inc');

$pgtitle = [gettext('Services'), gettext('ADFM Example')];
$status = adfm_example_status();

include('head.inc');
?>
<div class="panel panel-default">
    <div class="panel-heading">
        <h2 class="panel-title"><?=gettext('ADFM Example Module')?></h2>
    </div>
    <div class="panel-body">
        <p><?=gettext('Este é um módulo de referência aditivo e reversível. Nenhum arquivo do núcleo do pfSense foi modificado.')?></p>
        <table class="table table-striped table-hover">
            <tbody>
                <tr>
                    <th><?=gettext('Módulo')?></th>
                    <td><?=htmlspecialchars($status['module'], ENT_QUOTES, 'UTF-8')?></td>
                </tr>
                <tr>
                    <th><?=gettext('Versão')?></th>
                    <td><?=htmlspecialchars($status['version'], ENT_QUOTES, 'UTF-8')?></td>
                </tr>
                <tr>
                    <th><?=gettext('Host')?></th>
                    <td><?=htmlspecialchars($status['hostname'] . '.' . $status['domain'], ENT_QUOTES, 'UTF-8')?></td>
                </tr>
                <tr>
                    <th><?=gettext('PHP')?></th>
                    <td><?=htmlspecialchars($status['php_version'], ENT_QUOTES, 'UTF-8')?></td>
                </tr>
            </tbody>
        </table>
    </div>
</div>
<?php
include('foot.inc');
