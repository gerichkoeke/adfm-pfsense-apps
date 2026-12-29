# Changelog — ADFM pfSense Apps

Todas as mudanças relevantes deste repositório são documentadas neste arquivo, seguindo [Semantic Versioning](https://semver.org/).

## [1.0.0] - 2026-12-29

### Adicionado
- **Workspace reutilizável (`pfsense-apps/`)**: estrutura base com `template-module/`, `Makefile`, scripts POSIX FreeBSD/pfSense e suíte de testes automatizados (`tests/verify_modules.php`).
- **Módulo 1 — ADFM SD-WAN (`pfSense-pkg-adfm-sdwan-1.0.0.tar.gz`)**:
  - Coleta em tempo real de latência (RTT), jitter (`stddev`) e perda de pacotes via `dpinger` / `/etc/inc/gwlb.inc` (`return_gateways_array()`, `return_gateways_status(true)`, `return_gateway_groups_array()`).
  - Perfis de SLA editáveis (latência, jitter, perda máxima) com classificação `OK`, `Degradado`, `Violado` e `Offline`, além de score de saúde `0..100`.
  - Gestão de Gateway Groups com assistente de Failover (Tier 1..5) e Load-Balancing (mesmo Tier + pesos) e edição segura de thresholds do `dpinger`.
  - Gestão de regras PBR (Policy-Based Routing) com preview de alteração e **trava obrigatória de confirmação explícita** (`$explicitConfirmation === true` + checkbox obrigatório na UI).
  - Endpoint JSON autenticado (`adfm_sdwan_api.php`) e widget nativo de Dashboard (`adfm_sdwan.widget.php`).
- **Módulo 2 — ADFM Theme NextGen (`pfSense-pkg-adfm-theme-nextgen-1.0.0.tar.gz`)**:
  - Temas `ADFM-NextGen-Dark.css` e `ADFM-NextGen-Light.css` inspirados em consoles comerciais Sophos/Fortinet.
  - Descoberta nativa via `glob("/usr/local/www/css/*.css")` sem modificar `head.inc` ou arquivos do núcleo.
  - Layout responsivo para telas pequenas (`@media (max-width: 991px)` e `(max-width: 767px)`), preservando 100% dos formulários, Bootstrap 3 e jQuery UI nativos.
  - Painel de controle (`System > ADFM NextGen Theme`) com prévia visual, proteção CSRF e botão **Restaurar Tema Original do pfSense**.
- **Scripts de operação segura e empacotamento nativo `.pkg`**:
  - `build_freebsd_pkg.py` (gera pacotes nativos FreeBSD `.pkg` em tar PAX + `zstd`, com `+COMPACT_MANIFEST`, `+MANIFEST` com `1$<sha256>` e scripts `post-install`/`deinstall` para `pkg-static add`).
  - `install.sh` (backup automático obrigatório de `/cf/conf/config.xml`, validação SHA-256 antes da extração, `--dry-run`, manifesto exato por módulo).
  - `uninstall.sh` (restauração automática do `webguicss` anterior, desregistro de menus, remoção exata pelos manifestos e restauração opcional de `config.xml`).
  - `validate-lab.sh` (checagem pós-instalação em laboratório: `php -l`, descoberta CSS, coleta SD-WAN JSON, menus XML e backup).
  - `build-packages.sh` (geração dos `.pkg`, `.tar.gz`, `SHA256SUMS` e portal estático HTML).
- **Repositório público**: publicado em `/var/www/admixcentral/public/pfsense-repo/` (`https://adfm.armazem.cloud/pfsense-repo/`), incluindo `releases/latest/download/` para links diretos `pkg-static add`.

### Versões Alvo Declaradas
- **pfSense CE**: `2.7.2` (`FreeBSD:14:*`), `2.8.x` / `2.8.1` (`FreeBSD:15:*`), `2.9.x` / `2.9.2` (`FreeBSD:16:*`)
- **pfSense Plus**: `24.11`, `25.x` / `25.07` (`FreeBSD:15:*`)
- **Base / PHP**: FreeBSD 14 / 15 / 16, PHP 8.2 / 8.3
