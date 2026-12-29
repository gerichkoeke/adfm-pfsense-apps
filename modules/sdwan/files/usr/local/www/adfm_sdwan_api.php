<?php
/*
 * adfm_sdwan_api.php
 *
 * Endpoint JSON autenticado (requer sessão WebGUI pfSense via guiconfig.inc)
 * para atualização em tempo real das métricas SD-WAN / dpinger.
 * NÃO expõe credenciais, chaves privadas ou tokens.
 */

require_once('guiconfig.inc');
require_once('/usr/local/pkg/adfm_sdwan.inc');

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

$profileId = isset($_GET['profile']) ? preg_replace('/[^a-zA-Z0-9_-]/', '', (string)$_GET['profile']) : null;
$metrics = adfm_sdwan_collect_metrics($profileId ?: null);

echo json_encode($metrics, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
