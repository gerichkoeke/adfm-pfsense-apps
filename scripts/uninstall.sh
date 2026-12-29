#!/bin/sh
#
# uninstall.sh — Desinstalador e rollback exato dos módulos ADFM para pfSense.
#
# Restaura o tema anterior (webguicss), desregistra menus e remove SOMENTE
# os arquivos listados nos manifestos gravados durante a instalação.
#

set -eu

MODULE="all"
RESTORE_CONFIG=""
ASSUME_YES=0
STATE_DIR="/var/db/adfm-pfsense"
CONFIG_FILE="/cf/conf/config.xml"

usage() {
    cat <<EOF
Uso: $0 [opções]

Opções:
  --module=all|sdwan|theme      Módulo a remover (padrão: all)
  --restore-config=<arquivo>    Restaura um backup específico de config.xml
  --yes                         Não solicita confirmação interativa
  -h, --help                    Exibe esta ajuda
EOF
}

for arg in "$@"; do
    case "$arg" in
        --module=*) MODULE="${arg#*=}" ;;
        --restore-config=*) RESTORE_CONFIG="${arg#*=}" ;;
        --yes) ASSUME_YES=1 ;;
        -h|--help) usage; exit 0 ;;
        *) echo "ERRO: opção desconhecida: $arg" >&2; usage; exit 1 ;;
    esac
done

case "$MODULE" in
    all|sdwan|theme) ;;
    *) echo "ERRO: --module deve ser all, sdwan ou theme." >&2; exit 1 ;;
esac

if [ "$ASSUME_YES" -eq 0 ]; then
    printf "Confirma a remoção do módulo '%s' e restauração do estado anterior? [s/N]: " "$MODULE"
    read -r answer
    case "$answer" in
        s|S|sim|SIM|y|Y|yes|YES) ;;
        *) echo "Operação cancelada."; exit 0 ;;
    esac
fi

PREV_CSS="pfSense.css"
if [ -f "$STATE_DIR/state.env" ]; then
    loaded_css="$(grep '^PREVIOUS_WEBGUICSS=' "$STATE_DIR/state.env" | head -n 1 | cut -d= -f2- || true)"
    if [ -n "$loaded_css" ]; then
        PREV_CSS="$loaded_css"
    fi
fi

# 1. Restaura tema original ANTES de apagar os CSS
if [ "$MODULE" = "all" ] || [ "$MODULE" = "theme" ]; then
    if command -v php >/dev/null 2>&1 && [ -f /etc/inc/config.inc ]; then
        if [ -f /usr/local/pkg/adfm_theme.inc ]; then
            php -r 'require_once("/etc/inc/config.inc"); require_once("/usr/local/pkg/adfm_theme.inc"); adfm_theme_restore_original(); adfm_theme_unregister_menu();' || true
        fi
        php -r '$prev = $argv[1]; require_once("/etc/inc/config.inc"); if (function_exists("config_set_path")) { $cur = config_get_path("system/webgui/webguicss", ""); if (strpos((string)$cur, "ADFM-NextGen-") === 0) { config_set_path("system/webgui/webguicss", $prev !== "" ? $prev : "pfSense.css"); write_config("ADFM uninstall: restaurado webguicss anterior."); } }' "$PREV_CSS" || true
        echo "[OK] Tema restaurado (webguicss) e menu removido."
    fi
fi

# 2. Remove menu SD-WAN
if [ "$MODULE" = "all" ] || [ "$MODULE" = "sdwan" ]; then
    if command -v php >/dev/null 2>&1 && [ -f /etc/inc/config.inc ] && [ -f /usr/local/pkg/adfm_sdwan.inc ]; then
        php -r 'require_once("/etc/inc/config.inc"); require_once("/usr/local/pkg/adfm_sdwan.inc"); adfm_sdwan_unregister_menu();' || true
        echo "[OK] Menu Services > ADFM SD-WAN removido."
    fi
fi

# 3. Remove SOMENTE arquivos listados nos manifestos
remove_by_manifest() {
    mod_key="$1"
    manifest="$STATE_DIR/manifest-$mod_key.txt"
    if [ ! -f "$manifest" ]; then
        echo "[INFO] Manifesto não encontrado para '$mod_key': $manifest"
        return 0
    fi
    while IFS= read -r rel_path; do
        [ -z "$rel_path" ] && continue
        case "$rel_path" in
            /*|*..*) echo "[AVISO] Caminho ignorado por segurança: $rel_path"; continue ;;
        esac
        target="/$rel_path"
        if [ -f "$target" ] || [ -L "$target" ]; then
            rm -f "$target"
            echo "[REMOVIDO] $target"
        fi
    done < "$manifest"
    rm -f "$manifest"
}

if [ "$MODULE" = "all" ] || [ "$MODULE" = "sdwan" ]; then
    remove_by_manifest "sdwan"
fi

if [ "$MODULE" = "all" ] || [ "$MODULE" = "theme" ]; then
    remove_by_manifest "theme"
fi

if [ "$MODULE" = "all" ] && [ -f "$STATE_DIR/state.env" ]; then
    rm -f "$STATE_DIR/state.env"
fi

# 4. Restaura config.xml opcional se solicitado
if [ -n "$RESTORE_CONFIG" ]; then
    if [ ! -f "$RESTORE_CONFIG" ]; then
        echo "ERRO: arquivo de backup não encontrado: $RESTORE_CONFIG" >&2
        exit 1
    fi
    cp -p "$RESTORE_CONFIG" "$CONFIG_FILE"
    rm -f /tmp/config.cache
    echo "[OK] config.xml restaurado a partir de: $RESTORE_CONFIG"
    if [ -x /etc/rc.reload_all ]; then
        echo "==> Executando /etc/rc.reload_all..."
        /etc/rc.reload_all
    fi
fi

echo ""
echo "==> Rollback/desinstalação concluída com sucesso."
