#!/bin/sh
#
# install.sh — Instalador seguro e reversível dos módulos ADFM para pfSense.
#
# Compatível com POSIX /bin/sh (FreeBSD 14/15 / pfSense CE 2.7.2+ e Plus 24.03+).
# Recursos de segurança:
#   - Backup automático obrigatório de /cf/conf/config.xml antes de qualquer alteração
#   - Verificação SHA-256 antes da extração
#   - Registro exato de arquivos em /var/db/adfm-pfsense/manifest-<modulo>.txt
#   - Modo simulação (--dry-run)
#   - NÃO altera nenhuma regra de firewall existente
#

set -eu

VERSION="1.0.1"
MODULE="all"
REPO_URL="https://github.com/gerichkoeke/adfm-pfsense-apps/releases/latest/download"
ACTIVATE_THEME="none"
DRY_RUN=0
SKIP_BACKUP=0
INSTALL_ROOT="/"
BACKUP_DIR="/var/backups/adfm-pfsense"
STATE_DIR="/var/db/adfm-pfsense"
CONFIG_FILE="/cf/conf/config.xml"

usage() {
    cat <<EOF
Uso: $0 [opções]

Opções:
  --module=all|sdwan|theme      Módulo a instalar (padrão: all)
  --repo-url=<url>              URL base do repositório (padrão: $REPO_URL)
  --version=<ver>               Versão do pacote (padrão: $VERSION)
  --activate-theme=dark|light|none
                                Ativar tema imediatamente após instalar (padrão: none)
  --dry-run                     Apenas simula e valida checksums sem modificar o sistema
  --skip-backup                 Ignora backup de config.xml (não recomendado em produção)
  -h, --help                    Exibe esta ajuda
EOF
}

for arg in "$@"; do
    case "$arg" in
        --module=*) MODULE="${arg#*=}" ;;
        --repo-url=*) REPO_URL="${arg#*=}" ;;
        --version=*) VERSION="${arg#*=}" ;;
        --activate-theme=*) ACTIVATE_THEME="${arg#*=}" ;;
        --dry-run) DRY_RUN=1 ;;
        --skip-backup) SKIP_BACKUP=1 ;;
        -h|--help) usage; exit 0 ;;
        *) echo "ERRO: opção desconhecida: $arg" >&2; usage; exit 1 ;;
    esac
done

case "$MODULE" in
    all|sdwan|theme) ;;
    *) echo "ERRO: --module deve ser all, sdwan ou theme." >&2; exit 1 ;;
esac

case "$ACTIVATE_THEME" in
    dark|light|none) ;;
    *) echo "ERRO: --activate-theme deve ser dark, light ou none." >&2; exit 1 ;;
esac

REPO_URL="${REPO_URL%/}"

resolve_asset_url() {
    asset_name="$1"
    case "$REPO_URL" in
        */download|*/releases/v*)
            echo "$REPO_URL/$asset_name"
            ;;
        *)
            echo "$REPO_URL/releases/v$VERSION/$asset_name"
            ;;
    esac
}

download_file() {
    url="$1"
    dest="$2"
    if command -v fetch >/dev/null 2>&1; then
        fetch -qo "$dest" "$url"
    elif command -v curl >/dev/null 2>&1; then
        curl -fsSL -o "$dest" "$url"
    else
        echo "ERRO: nem 'fetch' nem 'curl' estão disponíveis." >&2
        exit 1
    fi
}

calc_sha256() {
    file="$1"
    if command -v sha256sum >/dev/null 2>&1; then
        sha256sum "$file" | awk '{print $1}'
    elif command -v sha256 >/dev/null 2>&1; then
        sha256 -q "$file"
    else
        echo "ERRO: nem 'sha256sum' nem 'sha256' estão disponíveis." >&2
        exit 1
    fi
}

verify_checksum() {
    sums_file="$1"
    pkg_name="$2"
    pkg_path="$3"
    expected="$(awk -v f="$pkg_name" '$2 == f || $2 == "*"f {print $1}' "$sums_file" | head -n 1)"
    if [ -z "$expected" ]; then
        echo "ERRO: checksum SHA-256 não encontrado para $pkg_name em SHA256SUMS." >&2
        exit 1
    fi
    actual="$(calc_sha256 "$pkg_path")"
    if [ "$expected" != "$actual" ]; then
        echo "ERRO: falha na verificação SHA-256 de $pkg_name!" >&2
        echo "  Esperado: $expected" >&2
        echo "  Obtido:   $actual" >&2
        exit 1
    fi
    echo "[OK] SHA-256 verificado para $pkg_name ($actual)"
}

TMP_DIR="$(mktemp -d /tmp/adfm-install.XXXXXX)"
trap 'rm -rf "$TMP_DIR"' EXIT INT TERM

echo "==> ADFM pfSense Installer v$VERSION (module=$MODULE, dry_run=$DRY_RUN)"

# 1. Backup obrigatório do config.xml
STAMP="$(date -u +%Y%m%dT%H%M%SZ)"
BACKUP_FILE=""
if [ "$DRY_RUN" -eq 0 ] && [ "$SKIP_BACKUP" -eq 0 ]; then
    if [ -f "$CONFIG_FILE" ]; then
        mkdir -p "$BACKUP_DIR"
        BACKUP_FILE="$BACKUP_DIR/config.xml.$STAMP.bak"
        cp -p "$CONFIG_FILE" "$BACKUP_FILE"
        chmod 600 "$BACKUP_FILE"
        echo "[OK] Backup criado em: $BACKUP_FILE"
    else
        echo "ERRO: $CONFIG_FILE não encontrado. Abortando instalação por segurança (use --skip-backup apenas em testes isolados)." >&2
        exit 1
    fi
fi

# 2. Baixa SHA256SUMS
SUMS_URL="$(resolve_asset_url "SHA256SUMS")"
echo "==> Baixando $SUMS_URL"
download_file "$SUMS_URL" "$TMP_DIR/SHA256SUMS"

install_package() {
    mod_key="$1"
    pkg_file="$2"
    pkg_url="$(resolve_asset_url "$pkg_file")"
    pkg_dest="$TMP_DIR/$pkg_file"

    echo "==> Baixando $pkg_url"
    download_file "$pkg_url" "$pkg_dest"
    verify_checksum "$TMP_DIR/SHA256SUMS" "$pkg_file" "$pkg_dest"

    manifest_tmp="$TMP_DIR/manifest-$mod_key.txt"
    tar -tzf "$pkg_dest" | grep -v '/$' | sed 's|^\./||' > "$manifest_tmp"

    if [ "$DRY_RUN" -eq 1 ]; then
        echo "[DRY-RUN] Arquivos que seriam instalados para $mod_key:"
        cat "$manifest_tmp"
        return 0
    fi

    mkdir -p "$STATE_DIR"
    tar -xzf "$pkg_dest" -C "$INSTALL_ROOT"
    cp "$manifest_tmp" "$STATE_DIR/manifest-$mod_key.txt"
    echo "[OK] Módulo '$mod_key' extraído e manifesto salvo em $STATE_DIR/manifest-$mod_key.txt"
}

if [ "$MODULE" = "all" ] || [ "$MODULE" = "sdwan" ]; then
    install_package "sdwan" "pfSense-pkg-adfm-sdwan-$VERSION.tar.gz"
fi

if [ "$MODULE" = "all" ] || [ "$MODULE" = "theme" ]; then
    install_package "theme" "pfSense-pkg-adfm-theme-nextgen-$VERSION.tar.gz"
fi

if [ "$DRY_RUN" -eq 1 ]; then
    echo "==> [DRY-RUN] Simulação concluída sem alterações no sistema."
    exit 0
fi

# 3. Persiste estado para rollback
PREV_CSS="pfSense.css"
if command -v php >/dev/null 2>&1 && [ -f /etc/inc/config.inc ]; then
    PREV_CSS="$(php -r 'require_once("/etc/inc/config.inc"); $c = function_exists("config_get_path") ? config_get_path("system/webgui/webguicss", "pfSense.css") : "pfSense.css"; echo $c;' 2>/dev/null || echo "pfSense.css")"
fi

STATE_FILE="$STATE_DIR/state.env"
{
    echo "INSTALLED_VERSION=$VERSION"
    echo "INSTALLED_AT=$STAMP"
    echo "LAST_BACKUP=$BACKUP_FILE"
    if [ -f "$STATE_FILE" ] && grep -q '^PREVIOUS_WEBGUICSS=' "$STATE_FILE"; then
        grep '^PREVIOUS_WEBGUICSS=' "$STATE_FILE" | head -n 1
    else
        echo "PREVIOUS_WEBGUICSS=$PREV_CSS"
    fi
} > "$TMP_DIR/state.env"
mv "$TMP_DIR/state.env" "$STATE_FILE"
chmod 600 "$STATE_FILE"

# 4. Registra menus (e opcionalmente ativa tema)
if command -v php >/dev/null 2>&1 && [ -f /etc/inc/config.inc ]; then
    if [ "$MODULE" = "all" ] || [ "$MODULE" = "sdwan" ]; then
        php -r 'require_once("/etc/inc/config.inc"); require_once("/usr/local/pkg/adfm_sdwan.inc"); adfm_sdwan_register_menu();'
        echo "[OK] Menu Services > ADFM SD-WAN registrado."
    fi
    if [ "$MODULE" = "all" ] || [ "$MODULE" = "theme" ]; then
        php -r 'require_once("/etc/inc/config.inc"); require_once("/usr/local/pkg/adfm_theme.inc"); adfm_theme_register_menu();'
        echo "[OK] Menu System > ADFM NextGen Theme registrado."
        if [ "$ACTIVATE_THEME" = "dark" ]; then
            php -r 'require_once("/etc/inc/config.inc"); require_once("/usr/local/pkg/adfm_theme.inc"); adfm_theme_activate("ADFM-NextGen-Dark.css");'
            echo "[OK] Tema ADFM-NextGen-Dark.css ativado."
        elif [ "$ACTIVATE_THEME" = "light" ]; then
            php -r 'require_once("/etc/inc/config.inc"); require_once("/usr/local/pkg/adfm_theme.inc"); adfm_theme_activate("ADFM-NextGen-Light.css");'
            echo "[OK] Tema ADFM-NextGen-Light.css ativado."
        fi
    fi
fi

echo ""
echo "==> Instalação concluída com sucesso!"
echo "    Nenhuma regra de firewall existente foi alterada."
echo "    Backup de segurança: ${BACKUP_FILE:-não criado}"
echo "    Próximo passo recomendado: execute validate-lab.sh para validar a instalação."
