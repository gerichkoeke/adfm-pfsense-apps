#!/bin/sh
#
# validate-lab.sh — Validação pós-instalação em ambiente de laboratório pfSense.
#
# Executa verificações somente leitura (não altera regras nem configurações).
#

set -eu

ERRORS=0
STATE_DIR="/var/db/adfm-pfsense"

ok() { echo "[OK]   $1"; }
warn() { echo "[AVISO] $1"; }
fail() { echo "[FALHA] $1"; ERRORS=$((ERRORS + 1)); }

echo "==> ADFM pfSense Lab Validator"
echo "    Data (UTC): $(date -u +%Y-%m-%dT%H:%M:%SZ)"

# 1. Backup existente
if [ -f "$STATE_DIR/state.env" ]; then
    last_bak="$(grep '^LAST_BACKUP=' "$STATE_DIR/state.env" | head -n 1 | cut -d= -f2- || true)"
    if [ -n "$last_bak" ] && [ -f "$last_bak" ]; then
        ok "Backup de config.xml encontrado: $last_bak"
    else
        warn "Nenhum backup recente registrado em state.env."
    fi
else
    warn "Arquivo de estado $STATE_DIR/state.env não encontrado."
fi

# 2. Sintaxe PHP dos arquivos instalados
for f in \
    /usr/local/pkg/adfm_sdwan.inc \
    /usr/local/www/adfm_sdwan.php \
    /usr/local/www/adfm_sdwan_groups.php \
    /usr/local/www/adfm_sdwan_rules.php \
    /usr/local/www/adfm_sdwan_api.php \
    /usr/local/www/widgets/widgets/adfm_sdwan.widget.php \
    /usr/local/pkg/adfm_theme.inc \
    /usr/local/www/adfm_theme_settings.php
do
    if [ -f "$f" ]; then
        if php -l "$f" >/dev/null 2>&1; then
            ok "Sintaxe PHP válida: $f"
        else
            fail "Erro de sintaxe PHP em: $f"
        fi
    fi
done

# 3. Descoberta nativa de temas CSS
for css in /usr/local/www/css/ADFM-NextGen-Dark.css /usr/local/www/css/ADFM-NextGen-Light.css; do
    if [ -f "$css" ]; then
        ok "Tema CSS presente e legível: $css"
    else
        warn "Tema CSS não instalado: $css"
    fi
done

if command -v php >/dev/null 2>&1 && [ -d /usr/local/www/css ]; then
    found="$(php -r '$files = glob("/usr/local/www/css/ADFM-NextGen-*.css"); echo count($files ?: []);')"
    if [ "$found" -ge 1 ]; then
        ok "Descoberta via glob(/usr/local/www/css/*.css) encontrou $found tema(s) ADFM."
    else
        warn "Nenhum tema ADFM encontrado via glob."
    fi
fi

# 4. Teste de coleta SD-WAN JSON
if [ -f /usr/local/pkg/adfm_sdwan.inc ] && command -v php >/dev/null 2>&1; then
    out="$(php -r 'if (file_exists("/etc/inc/config.inc")) require_once("/etc/inc/config.inc"); require_once("/usr/local/pkg/adfm_sdwan.inc"); $m = adfm_sdwan_collect_metrics(); echo json_encode(["ok" => isset($m["summary"]), "gateways" => $m["summary"]["total_gateways"] ?? 0, "groups" => $m["summary"]["total_groups"] ?? 0]);' 2>/dev/null || echo '')"
    if [ -n "$out" ]; then
        ok "Coleta adfm_sdwan_collect_metrics() OK: $out"
    else
        fail "Falha ao executar adfm_sdwan_collect_metrics()."
    fi
fi

# 5. Registro de menus em installedpackages/menu
if [ -f /etc/inc/config.inc ] && command -v php >/dev/null 2>&1; then
    menus="$(php -r 'require_once("/etc/inc/config.inc"); $m = function_exists("config_get_path") ? config_get_path("installedpackages/menu", []) : []; $urls = array_column(is_array($m) ? $m : [], "url"); echo implode(",", array_filter($urls, fn($u) => strpos($u, "/adfm_") === 0));' 2>/dev/null || echo '')"
    if [ -n "$menus" ]; then
        ok "Menus registrados em config.xml: $menus"
    else
        warn "Nenhum menu /adfm_* registrado em installedpackages/menu."
    fi
fi

echo ""
if [ "$ERRORS" -gt 0 ]; then
    echo "==> Validação finalizada com $ERRORS falha(s)."
    exit 1
fi
echo "==> Validação concluída sem falhas."
