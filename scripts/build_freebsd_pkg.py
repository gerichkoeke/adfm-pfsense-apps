#!/usr/bin/env python3
"""
build_freebsd_pkg.py — Gera pacotes nativos FreeBSD (.pkg) compatíveis com
`pkg-static add <URL>.pkg` no pfSense CE e Plus.

Estrutura gerada (validada contra pfSense-2.8.1-pkg-RESTAPI.pkg e 2.9.2):
  - Arquivo tar (PAX) comprimido com zstd (magic bytes 28b52ffd)
  - Entradas em ordem exata:
      1. +COMPACT_MANIFEST
      2. +MANIFEST
      3. Payloads com '/' inicial (ex.: /usr/local/pkg/adfm_sdwan.inc)
"""

import argparse
import hashlib
import io
import json
import os
import subprocess
import sys
import tarfile
import tempfile
from pathlib import Path
from typing import Dict, List, Tuple

TARGET_MATRIX: List[Tuple[str, int, str]] = [
    ("2.7.2", 14, "pfSense CE 2.7.2"),
    ("2.8.1", 15, "pfSense CE 2.8.x"),
    ("2.9.2", 16, "pfSense CE 2.9.x"),
    ("24.11", 15, "pfSense Plus 24.11"),
    ("25.07", 15, "pfSense Plus 25.x"),
]


def build_post_install_script(has_sdwan: bool, has_theme: bool, version: str) -> str:
    lines = [
        "#!/bin/sh",
        "# ADFM post-install: backup obrigatório de config.xml e registro de menus.",
        "# Não altera regras de firewall existentes e não ativa temas à força.",
        'STAMP="$(date -u +%Y%m%dT%H%M%SZ)"',
        'BACKUP_DIR="/var/backups/adfm-pfsense"',
        'STATE_DIR="/var/db/adfm-pfsense"',
        'CONFIG_FILE="/cf/conf/config.xml"',
        "",
        'if [ -f "${CONFIG_FILE}" ]; then',
        '    mkdir -p "${BACKUP_DIR}"',
        '    cp -p "${CONFIG_FILE}" "${BACKUP_DIR}/config.xml.${STAMP}.bak"',
        '    chmod 600 "${BACKUP_DIR}/config.xml.${STAMP}.bak"',
        '    echo "[ADFM] Backup salvo em ${BACKUP_DIR}/config.xml.${STAMP}.bak"',
        "fi",
        "",
        'mkdir -p "${STATE_DIR}"',
        'chmod 700 "${STATE_DIR}"',
    ]

    if has_theme:
        lines.extend([
            'STATE_FILE="${STATE_DIR}/state.env"',
            'PREV_CSS="pfSense.css"',
            'if [ -x /usr/local/bin/php ] && [ -f /etc/inc/config.inc ]; then',
            '    PREV_CSS="$(/usr/local/bin/php -r \'require_once("/etc/inc/config.inc"); $c = function_exists("config_get_path") ? config_get_path("system/webgui/webguicss", "pfSense.css") : "pfSense.css"; echo $c;\' 2>/dev/null || echo "pfSense.css")"',
            "fi",
            'if [ ! -f "${STATE_FILE}" ] || ! grep -q \'^PREVIOUS_WEBGUICSS=\' "${STATE_FILE}"; then',
            '    echo "PREVIOUS_WEBGUICSS=${PREV_CSS}" >> "${STATE_FILE}"',
            f'    echo "INSTALLED_VERSION={version}" >> "${{STATE_FILE}}"',
            '    chmod 600 "${STATE_FILE}"',
            "fi",
        ])

    if has_sdwan:
        lines.extend([
            'if [ -x /usr/local/bin/php ] && [ -f /etc/inc/config.inc ] && [ -f /usr/local/pkg/adfm_sdwan.inc ]; then',
            '    /usr/local/bin/php -r \'require_once("/etc/inc/config.inc"); require_once("/usr/local/pkg/adfm_sdwan.inc"); adfm_sdwan_register_menu();\'',
            '    echo "[ADFM] Menu Services > ADFM SD-WAN registrado."',
            "fi",
        ])

    if has_theme:
        lines.extend([
            'if [ -x /usr/local/bin/php ] && [ -f /etc/inc/config.inc ] && [ -f /usr/local/pkg/adfm_theme.inc ]; then',
            '    /usr/local/bin/php -r \'require_once("/etc/inc/config.inc"); require_once("/usr/local/pkg/adfm_theme.inc"); adfm_theme_register_menu();\'',
            '    echo "[ADFM] Menu System > ADFM NextGen Theme registrado."',
            "fi",
        ])

    lines.append("exit 0")
    return "\n".join(lines)


def build_deinstall_script(has_sdwan: bool, has_theme: bool) -> str:
    lines = [
        "#!/bin/sh",
        "# ADFM deinstall: restaura tema original e remove menus registrados.",
        'if [ "${2}" = "DEINSTALL" ]; then',
        '    STATE_DIR="/var/db/adfm-pfsense"',
        '    PREV_CSS="pfSense.css"',
        '    if [ -f "${STATE_DIR}/state.env" ]; then',
        '        LOADED_CSS="$(grep \'^PREVIOUS_WEBGUICSS=\' "${STATE_DIR}/state.env" | head -n 1 | cut -d= -f2- || true)"',
        '        if [ -n "${LOADED_CSS}" ]; then',
        '            PREV_CSS="${LOADED_CSS}"',
        "        fi",
        "    fi",
    ]

    if has_theme:
        lines.extend([
            '    if [ -x /usr/local/bin/php ] && [ -f /etc/inc/config.inc ]; then',
            '        if [ -f /usr/local/pkg/adfm_theme.inc ]; then',
            '            /usr/local/bin/php -r \'require_once("/etc/inc/config.inc"); require_once("/usr/local/pkg/adfm_theme.inc"); adfm_theme_restore_original(); adfm_theme_restore_dashboard(); adfm_theme_unregister_menu();\' || true',
            "        fi",
            '        /usr/local/bin/php -r \'$prev = $argv[1]; require_once("/etc/inc/config.inc"); if (function_exists("config_set_path")) { $cur = (string)config_get_path("system/webgui/webguicss", ""); if (strpos($cur, "ADFM-NextGen-") === 0) { config_set_path("system/webgui/webguicss", $prev !== "" ? $prev : "pfSense.css"); write_config("ADFM pkg-static delete: restaurado webguicss anterior."); } }\' "${PREV_CSS}" || true',
            '        echo "[ADFM] Tema restaurado e menu removido."',
            "    fi",
        ])

    if has_sdwan:
        lines.extend([
            '    if [ -x /usr/local/bin/php ] && [ -f /etc/inc/config.inc ] && [ -f /usr/local/pkg/adfm_sdwan.inc ]; then',
            '        /usr/local/bin/php -r \'require_once("/etc/inc/config.inc"); require_once("/usr/local/pkg/adfm_sdwan.inc"); adfm_sdwan_unregister_menu();\' || true',
            '        echo "[ADFM] Menu Services > ADFM SD-WAN removido."',
            "    fi",
        ])

    lines.extend([
        "fi",
        "exit 0",
    ])
    return "\n".join(lines)


def collect_payload_files(source_dirs: List[Path]) -> List[Tuple[str, bytes]]:
    file_map: Dict[str, bytes] = {}
    for src_root in source_dirs:
        if not src_root.is_dir():
            raise FileNotFoundError(f"Diretório de origem não encontrado: {src_root}")
        for path in sorted(src_root.rglob("*")):
            if not path.is_file():
                continue
            rel = path.relative_to(src_root).as_posix()
            pkg_path = "/" + rel.lstrip("/")
            file_map[pkg_path] = path.read_bytes()
    return sorted(file_map.items(), key=lambda kv: kv[0])


def add_bytes_to_tar(tf: tarfile.TarFile, name: str, data: bytes, mode: int = 0o644) -> None:
    info = tarfile.TarInfo(name=name)
    info.size = len(data)
    info.mode = mode
    info.uid = 0
    info.gid = 0
    info.uname = "root"
    info.gname = "wheel"
    info.mtime = 0
    tf.addfile(info, io.BytesIO(data))


def create_pkg(
    output_path: Path,
    name: str,
    origin: str,
    version: str,
    comment: str,
    desc: str,
    categories: List[str],
    freebsd_major: int,
    payloads: List[Tuple[str, bytes]],
    has_sdwan: bool,
    has_theme: bool,
) -> None:
    flatsize = sum(len(content) for _, content in payloads)
    files_manifest: Dict[str, str] = {}
    for pkg_path, content in payloads:
        digest = hashlib.sha256(content).hexdigest()
        files_manifest[pkg_path] = f"1${digest}"

    compact = {
        "name": name,
        "origin": origin,
        "version": version,
        "comment": comment,
        "maintainer": "engineering@adfm.local",
        "www": "https://github.com/gerichkoeke/adfm-pfsense-apps",
        "abi": f"FreeBSD:{freebsd_major}:*",
        "arch": f"freebsd:{freebsd_major}:*",
        "prefix": "/usr/local",
        "flatsize": flatsize,
        "licenselogic": "single",
        "licenses": ["BSD2CLAUSE"],
        "desc": desc,
        "categories": categories,
    }

    full = dict(compact)
    full["files"] = files_manifest
    full["scripts"] = {
        "post-install": build_post_install_script(has_sdwan, has_theme, version),
        "deinstall": build_deinstall_script(has_sdwan, has_theme),
    }

    compact_bytes = json.dumps(compact, separators=(",", ":"), ensure_ascii=False).encode("utf-8")
    full_bytes = json.dumps(full, separators=(",", ":"), ensure_ascii=False).encode("utf-8")

    with tempfile.NamedTemporaryFile(suffix=".tar", delete=False) as tmp_tar:
        tmp_tar_path = Path(tmp_tar.name)

    try:
        with tarfile.open(tmp_tar_path, mode="w", format=tarfile.PAX_FORMAT) as tf:
            add_bytes_to_tar(tf, "+COMPACT_MANIFEST", compact_bytes, mode=0o644)
            add_bytes_to_tar(tf, "+MANIFEST", full_bytes, mode=0o644)
            for pkg_path, content in payloads:
                add_bytes_to_tar(tf, pkg_path, content, mode=0o644)

        output_path.parent.mkdir(parents=True, exist_ok=True)
        subprocess.run(
            ["zstd", "-q", "-19", "-f", str(tmp_tar_path), "-o", str(output_path)],
            check=True,
        )
        os.chmod(output_path, 0o644)
    finally:
        if tmp_tar_path.exists():
            tmp_tar_path.unlink()


def main() -> int:
    parser = argparse.ArgumentParser(description="Gera pacotes FreeBSD .pkg para pfSense.")
    parser.add_argument("--version", default="1.1.0", help="Versão dos pacotes (padrão: 1.1.0)")
    parser.add_argument("--out-dir", required=True, help="Diretório de saída para os arquivos .pkg")
    args = parser.parse_args()

    app_root = Path(__file__).resolve().parent.parent
    out_dir = Path(args.out_dir).resolve()
    out_dir.mkdir(parents=True, exist_ok=True)

    sdwan_dir = app_root / "modules" / "sdwan" / "files"
    theme_dir = app_root / "modules" / "theme-nextgen" / "files"

    package_defs = [
        {
            "key": "adfm-sdwan",
            "name": "pfSense-pkg-adfm-sdwan",
            "origin": "net/pfSense-pkg-adfm-sdwan",
            "comment": "ADFM SD-WAN management module for pfSense",
            "desc": "Additive multi-WAN quality monitoring (latency, jitter, packet loss), SLA profiles, failover/load-balance Gateway Groups, and explicit-confirmation PBR rules.",
            "categories": ["net", "sysutils"],
            "sources": [sdwan_dir],
            "has_sdwan": True,
            "has_theme": False,
        },
        {
            "key": "adfm-theme-nextgen",
            "name": "pfSense-pkg-adfm-theme-nextgen",
            "origin": "www/pfSense-pkg-adfm-theme-nextgen",
            "comment": "ADFM NextGen visual themes (Dark & Light) for pfSense",
            "desc": "Sophos/Fortinet-inspired responsive Dark and Light CSS themes using pfSense native theme auto-discovery without modifying core files.",
            "categories": ["www", "sysutils"],
            "sources": [theme_dir],
            "has_sdwan": False,
            "has_theme": True,
        },
        {
            "key": "adfm-suite",
            "name": "pfSense-pkg-adfm-suite",
            "origin": "sysutils/pfSense-pkg-adfm-suite",
            "comment": "ADFM complete suite (SD-WAN + NextGen Theme) for pfSense",
            "desc": "Combined additive and reversible ADFM management suite containing both the SD-WAN module and NextGen visual themes (Dark & Light).",
            "categories": ["net", "www", "sysutils"],
            "sources": [sdwan_dir, theme_dir],
            "has_sdwan": True,
            "has_theme": True,
        },
    ]

    generated = 0
    for pf_ver, fb_major, label in TARGET_MATRIX:
        for spec in package_defs:
            filename = f"pfSense-{pf_ver}-pkg-{spec['key']}.pkg"
            payloads = collect_payload_files(spec["sources"])
            create_pkg(
                output_path=out_dir / filename,
                name=spec["name"],
                origin=spec["origin"],
                version=args.version,
                comment=spec["comment"],
                desc=spec["desc"],
                categories=spec["categories"],
                freebsd_major=fb_major,
                payloads=payloads,
                has_sdwan=spec["has_sdwan"],
                has_theme=spec["has_theme"],
            )
            generated += 1
            print(f"[PKG] {filename} ({label}, FreeBSD:{fb_major}:*)")

    print(f"==> {generated} pacote(s) .pkg gerado(s) em {out_dir}")
    return 0


if __name__ == "__main__":
    sys.exit(main())
