#!/bin/sh
#
# build-packages.sh — Empacota os módulos pfSense (.pkg FreeBSD e .tar.gz),
# gera SHA256SUMS e publica o repositório estático em public/pfsense-repo/.
#

set -eu

SCRIPT_DIR="$(CDPATH= cd -- "$(dirname -- "$0")" && pwd)"
APP_ROOT="$(CDPATH= cd -- "$SCRIPT_DIR/.." && pwd)"
VERSION="${VERSION:-1.0.2}"
PUBLISH_DIR="${PUBLISH_DIR:-/var/www/admixcentral/public/pfsense-repo}"
DIST_DIR="$APP_ROOT/dist"
SKIP_PUBLISH=0

for arg in "$@"; do
    case "$arg" in
        --skip-publish) SKIP_PUBLISH=1 ;;
        *) echo "ERRO: opção desconhecida: $arg" >&2; exit 1 ;;
    esac
done

calc_sha256_line() {
    file="$1"
    name="$(basename "$file")"
    if command -v sha256sum >/dev/null 2>&1; then
        sum="$(sha256sum "$file" | awk '{print $1}')"
    else
        sum="$(sha256 -q "$file")"
    fi
    printf "%s  %s\n" "$sum" "$name"
}

rm -rf "$DIST_DIR"
mkdir -p "$DIST_DIR/release" "$DIST_DIR/suite-stage"

SDWAN_TAR="$DIST_DIR/release/pfSense-pkg-adfm-sdwan-$VERSION.tar.gz"
THEME_TAR="$DIST_DIR/release/pfSense-pkg-adfm-theme-nextgen-$VERSION.tar.gz"
SUITE_TAR="$DIST_DIR/release/pfSense-pkg-adfm-suite-$VERSION.tar.gz"

echo "==> Empacotando SD-WAN v$VERSION (.tar.gz)..."
tar -czf "$SDWAN_TAR" -C "$APP_ROOT/modules/sdwan/files" .

echo "==> Empacotando Theme NextGen v$VERSION (.tar.gz)..."
tar -czf "$THEME_TAR" -C "$APP_ROOT/modules/theme-nextgen/files" .

echo "==> Empacotando Suite completa v$VERSION (.tar.gz)..."
cp -R "$APP_ROOT/modules/sdwan/files/." "$DIST_DIR/suite-stage/"
cp -R "$APP_ROOT/modules/theme-nextgen/files/." "$DIST_DIR/suite-stage/"
tar -czf "$SUITE_TAR" -C "$DIST_DIR/suite-stage" .

echo "==> Gerando pacotes nativos FreeBSD (.pkg) para pkg-static add..."
python3 "$SCRIPT_DIR/build_freebsd_pkg.py" --version "$VERSION" --out-dir "$DIST_DIR/release"

echo "==> Gerando SHA256SUMS (todos os .pkg e .tar.gz)..."
SUMS_FILE="$DIST_DIR/release/SHA256SUMS"
: > "$SUMS_FILE"
for f in $(ls -1 "$DIST_DIR/release"/*.pkg "$DIST_DIR/release"/*.tar.gz | sort); do
    calc_sha256_line "$f" >> "$SUMS_FILE"
done

cat "$SUMS_FILE"

if [ "$SKIP_PUBLISH" -eq 1 ]; then
    echo "==> Build finalizado em $DIST_DIR/release (--skip-publish ativo)."
    exit 0
fi

echo "==> Publicando em $PUBLISH_DIR..."
mkdir -p \
    "$PUBLISH_DIR/releases/v$VERSION" \
    "$PUBLISH_DIR/releases/download/v$VERSION" \
    "$PUBLISH_DIR/releases/latest" \
    "$PUBLISH_DIR/releases/latest/download"

# Limpa artefatos antigos das pastas de release para evitar arquivos órfãos
rm -f "$PUBLISH_DIR/releases/v$VERSION"/*.pkg "$PUBLISH_DIR/releases/v$VERSION"/*.tar.gz "$PUBLISH_DIR/releases/v$VERSION/SHA256SUMS"
rm -f "$PUBLISH_DIR/releases/download/v$VERSION"/*.pkg "$PUBLISH_DIR/releases/download/v$VERSION"/*.tar.gz "$PUBLISH_DIR/releases/download/v$VERSION/SHA256SUMS"
rm -f "$PUBLISH_DIR/releases/latest"/*.pkg "$PUBLISH_DIR/releases/latest"/*.tar.gz "$PUBLISH_DIR/releases/latest/SHA256SUMS"
rm -f "$PUBLISH_DIR/releases/latest/download"/*.pkg "$PUBLISH_DIR/releases/latest/download"/*.tar.gz "$PUBLISH_DIR/releases/latest/download/SHA256SUMS"

cp "$DIST_DIR/release"/*.pkg "$DIST_DIR/release"/*.tar.gz "$SUMS_FILE" "$PUBLISH_DIR/releases/v$VERSION/"
cp "$DIST_DIR/release"/*.pkg "$DIST_DIR/release"/*.tar.gz "$SUMS_FILE" "$PUBLISH_DIR/releases/download/v$VERSION/"
cp "$DIST_DIR/release"/*.pkg "$DIST_DIR/release"/*.tar.gz "$SUMS_FILE" "$PUBLISH_DIR/releases/latest/"
cp "$DIST_DIR/release"/*.pkg "$DIST_DIR/release"/*.tar.gz "$SUMS_FILE" "$PUBLISH_DIR/releases/latest/download/"
cp "$SUMS_FILE" "$PUBLISH_DIR/SHA256SUMS"
chmod 644 "$PUBLISH_DIR/releases/v$VERSION"/*.pkg "$PUBLISH_DIR/releases/v$VERSION"/*.tar.gz "$PUBLISH_DIR/releases/v$VERSION/SHA256SUMS"
chmod 644 "$PUBLISH_DIR/releases/download/v$VERSION"/*.pkg "$PUBLISH_DIR/releases/download/v$VERSION"/*.tar.gz "$PUBLISH_DIR/releases/download/v$VERSION/SHA256SUMS"
chmod 644 "$PUBLISH_DIR/releases/latest"/*.pkg "$PUBLISH_DIR/releases/latest"/*.tar.gz "$PUBLISH_DIR/releases/latest/SHA256SUMS"
chmod 644 "$PUBLISH_DIR/releases/latest/download"/*.pkg "$PUBLISH_DIR/releases/latest/download"/*.tar.gz "$PUBLISH_DIR/releases/latest/download/SHA256SUMS"
chmod 644 "$PUBLISH_DIR/SHA256SUMS"

cp "$APP_ROOT/scripts/install.sh" "$APP_ROOT/scripts/uninstall.sh" "$APP_ROOT/scripts/validate-lab.sh" "$PUBLISH_DIR/"
chmod 755 "$PUBLISH_DIR/install.sh" "$PUBLISH_DIR/uninstall.sh" "$PUBLISH_DIR/validate-lab.sh"
cp "$APP_ROOT/CHANGELOG.md" "$APP_ROOT/README.md" "$PUBLISH_DIR/"

get_hash() {
    awk -v f="$1" '$2==f{print $1}' "$SUMS_FILE" | head -n 1
}

SDWAN_TAR_HASH="$(get_hash "pfSense-pkg-adfm-sdwan-$VERSION.tar.gz")"
THEME_TAR_HASH="$(get_hash "pfSense-pkg-adfm-theme-nextgen-$VERSION.tar.gz")"
SUITE_TAR_HASH="$(get_hash "pfSense-pkg-adfm-suite-$VERSION.tar.gz")"
BUILD_DATE="$(date -u +%Y-%m-%dT%H:%M:%SZ)"

PKG_ROWS=""
for spec in \
    "2.7.2|pfSense CE 2.7.2|FreeBSD:14:*|pkg-static add" \
    "2.8.1|pfSense CE 2.8.x|FreeBSD:15:*|pkg-static add" \
    "2.9.2|pfSense CE 2.9.x|FreeBSD:16:*|pkg-static add" \
    "24.11|pfSense Plus 24.11|FreeBSD:15:*|pkg-static -C /dev/null add" \
    "25.07|pfSense Plus 25.x|FreeBSD:15:*|pkg-static -C /dev/null add"
do
    ver="$(echo "$spec" | cut -d'|' -f1)"
    label="$(echo "$spec" | cut -d'|' -f2)"
    abi="$(echo "$spec" | cut -d'|' -f3)"
    cmd_prefix="$(echo "$spec" | cut -d'|' -f4)"

    for key in adfm-sdwan adfm-theme-nextgen adfm-suite; do
        fname="pfSense-${ver}-pkg-${key}.pkg"
        h="$(get_hash "$fname")"
        url="https://github.com/gerichkoeke/adfm-pfsense-apps/releases/latest/download/${fname}"
        PKG_ROWS="${PKG_ROWS}
                <tr>
                    <td><strong>${label}</strong><br><span class=\"muted\">${abi}</span></td>
                    <td><code>${key}</code></td>
                    <td><a href=\"releases/latest/download/${fname}\">${fname}</a><br><span class=\"hash\">${h}</span></td>
                    <td><code>${cmd_prefix} ${url}</code></td>
                </tr>"
    done
done

cat > "$PUBLISH_DIR/index.html" <<EOF
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>ADFM pfSense Repository — v$VERSION</title>
    <style>
        body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; background: #0f172a; color: #e2e8f0; margin: 0; padding: 32px 16px; line-height: 1.55; }
        .wrap { max-width: 1200px; margin: 0 auto; }
        .card { background: #1e293b; border: 1px solid #334155; border-radius: 10px; padding: 20px 24px; margin-bottom: 18px; overflow-x: auto; }
        h1 { margin: 0 0 6px; font-size: 24px; color: #38bdf8; }
        h2 { margin: 0 0 12px; font-size: 16px; color: #f8fafc; }
        p.muted, span.muted { color: #94a3b8; font-size: 12px; }
        span.hash { color: #94a3b8; font-size: 11px; font-family: monospace; word-break: break-all; }
        table { width: 100%; border-collapse: collapse; font-size: 13px; }
        th, td { text-align: left; padding: 9px 10px; border-bottom: 1px solid #334155; vertical-align: top; }
        th { color: #94a3b8; font-size: 11px; text-transform: uppercase; letter-spacing: .04em; }
        a { color: #38bdf8; text-decoration: none; }
        a:hover { text-decoration: underline; }
        code, pre { background: #0b1120; border: 1px solid #334155; border-radius: 6px; color: #67e8f9; font-size: 12px; }
        code { padding: 2px 5px; word-break: break-all; }
        pre { padding: 12px; overflow-x: auto; }
        .badge { display: inline-block; padding: 2px 8px; border-radius: 999px; background: rgba(16,185,129,.18); color: #6ee7b7; border: 1px solid rgba(16,185,129,.45); font-size: 11px; font-weight: 600; }
    </style>
</head>
<body>
<div class="wrap">
    <div class="card">
        <h1>ADFM pfSense Package Repository <span class="badge">v$VERSION</span></h1>
        <p class="muted">Pacotes nativos FreeBSD (<code>.pkg</code> para <code>pkg-static add</code>) e arquivos <code>.tar.gz</code> aditivos, reversíveis e verificados por SHA-256.</p>
        <p class="muted"><strong>Versões alvo:</strong> pfSense CE 2.7.2 (FreeBSD 14) &bull; CE 2.8.x (FreeBSD 15) &bull; CE 2.9.x (FreeBSD 16) &bull; Plus 24.11 / 25.x (FreeBSD 15)</p>
        <p class="muted">Publicado em: $BUILD_DATE</p>
    </div>

    <div class="card">
        <h2>Instalação Direta via <code>pkg-static add</code> (padrão pfSense-pkg-RESTAPI)</h2>
        <table>
            <thead>
                <tr>
                    <th>Versão pfSense / ABI</th>
                    <th>Módulo</th>
                    <th>Pacote / SHA-256</th>
                    <th>Comando de Instalação</th>
                </tr>
            </thead>
            <tbody>$PKG_ROWS
            </tbody>
        </table>
    </div>

    <div class="card">
        <h2>Desinstalação Nativa (Rollback)</h2>
        <pre>pkg-static delete -y pfSense-pkg-adfm-sdwan
pkg-static delete -y pfSense-pkg-adfm-theme-nextgen
# ou se instalou a suite completa:
pkg-static delete -y pfSense-pkg-adfm-suite</pre>
    </div>

    <div class="card">
        <h2>Alternativa via Tarballs <code>.tar.gz</code> + Instalador SHA-256</h2>
        <table>
            <thead>
                <tr>
                    <th>Pacote</th>
                    <th>SHA-256</th>
                    <th>Download</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td><strong>pfSense-pkg-adfm-sdwan-$VERSION.tar.gz</strong></td>
                    <td><code>$SDWAN_TAR_HASH</code></td>
                    <td><a href="releases/latest/download/pfSense-pkg-adfm-sdwan-$VERSION.tar.gz">Baixar</a></td>
                </tr>
                <tr>
                    <td><strong>pfSense-pkg-adfm-theme-nextgen-$VERSION.tar.gz</strong></td>
                    <td><code>$THEME_TAR_HASH</code></td>
                    <td><a href="releases/latest/download/pfSense-pkg-adfm-theme-nextgen-$VERSION.tar.gz">Baixar</a></td>
                </tr>
                <tr>
                    <td><strong>pfSense-pkg-adfm-suite-$VERSION.tar.gz</strong></td>
                    <td><code>$SUITE_TAR_HASH</code></td>
                    <td><a href="releases/latest/download/pfSense-pkg-adfm-suite-$VERSION.tar.gz">Baixar</a></td>
                </tr>
            </tbody>
        </table>
        <pre>fetch -o /tmp/adfm-install.sh https://github.com/gerichkoeke/adfm-pfsense-apps/releases/latest/download/install.sh
sh /tmp/adfm-install.sh --module=all --dry-run
sh /tmp/adfm-install.sh --module=all --activate-theme=none</pre>
    </div>

    <div class="card">
        <h2>Arquivos do Repositório</h2>
        <p>
            <a href="SHA256SUMS">SHA256SUMS</a> &bull;
            <a href="install.sh">install.sh</a> &bull;
            <a href="uninstall.sh">uninstall.sh</a> &bull;
            <a href="validate-lab.sh">validate-lab.sh</a> &bull;
            <a href="CHANGELOG.md">CHANGELOG.md</a> &bull;
            <a href="README.md">README.md</a>
        </p>
    </div>
</div>
</body>
</html>
EOF

echo "==> Repositório publicado com sucesso em: $PUBLISH_DIR"
