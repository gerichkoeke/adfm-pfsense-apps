# Changelog — ADFM pfSense Apps

Todas as mudanças relevantes deste repositório são documentadas neste arquivo, seguindo [Semantic Versioning](https://semver.org/).

## [1.2.0] - 2026-12-29

### Adicionado (Zonas SD-WAN, VPN Overlay & MPLS estilo FortiGate)
- **Zonas SD-WAN (`adfm_sdwan_zones.php`)**: permite agrupar e balancear múltiplos túneis **VPN** (`IPsec VTI`, `OpenVPN`, `WireGuard`) combinados com links de **Internet WAN** e **MPLS** usando estratégias `load_balance` (Tier 1 com pesos), `failover` (Tier 1→5) ou `hybrid` (ex.: MPLS + VPN em Tier 1, Backup em Tier 2).
- **Sincronização automática segura**: salvar uma Zona atualiza pesos em `gateways/gateway_item` e sincroniza um `Gateway Group` nativo de mesmo nome em `gateways/gateway_group` sem alterar regras de firewall existentes.
- **Exclusão protegida**: `adfm_sdwan_delete_zone()` recusa remover o `Gateway Group` nativo caso existam regras de firewall referenciando-o.
- **Descoberta automática de túneis VPN (`adfm_sdwan_discover_vpn_tunnels`)**: diagnostica prontidão SD-WAN de túneis IPsec (`VTI` vs `Policy-Based`), OpenVPN e WireGuard, sem jamais expor PSKs, certificados ou chaves privadas.
- **Classificação de transporte & Rotas Estáticas**: gateways automaticamente etiquetados (`WAN Internet`, `MPLS`, `IPsec VTI`, `OpenVPN`, `WireGuard`), novo perfil SLA padrão `Overlay VPN / MPLS`, cards de saúde das Zonas no dashboard principal e tabela somente leitura de rotas estáticas em `Regras SD-WAN (PBR)`.

## [1.1.1] - 2026-12-29

### Corrigido (Gráficos SVG Autocontidos)
- Widgets `CPU`, `Memory`, `Bandwidth` e `System Information` agora incluem atributos `fill=` e `stroke=` diretamente no SVG e um bloco `<style id="adfm-widgets-inline-css">` injetado uma única vez — eliminando preenchimento preto padrão e linhas de grade invisíveis mesmo quando o navegador tem CSS antigo em cache ou usa o tema nativo do pfSense.
- Alterado `preserveAspectRatio` de `none` para `xMidYMid meet` (`viewBox="0 0 420 150"` / `0 0 420 165`), mantendo textos dos eixos nítidos e sem distorção.

## [1.1.0] - 2026-12-29

### Adicionado (Widgets Modulares Estilo FortiOS 7.4)
- **Endpoint autenticado `adfm_dashboard_api.php`**: coleta em tempo real (somente leitura, sem credenciais) de CPU, memória, states do `pf`, uptime e contadores `inbytes`/`outbytes` de todas as interfaces configuradas (incluindo `enc0` IPsec quando ativo).
- **Widget `System Information (ADFM)`**: card compacto com apenas 7 linhas essenciais (`Hostname`, `Device ID`, `Firmware`, `Mode`, `System time`, `Uptime` e `WAN IP`).
- **Widget `CPU` (separado)**: gráfico SVG em tempo real (janela 60s, linha azul) com `Current usage %` e `Load`.
- **Widget `Memory` (separado)**: gráfico SVG âmbar em tempo real estilo FortiOS com `Current usage %` e `States`.
- **Widget `Bandwidth` multi-instância por interface (`adfm_bandwidth_allow_multiple_widget_copies = true`)**: permite escolher **quais interfaces ganham card individual** (gráfico bidirecional SVG Inbound azul / Outbound âmbar), configurável tanto pela chave inglesa do próprio card quanto em lote no painel `System > ADFM NextGen Theme`.
- **Preset de Dashboard em 1 clique com rollback**: `Aplicar Dashboard Estilo FortiOS` (2/3/4 colunas + seleção de cards e interfaces) e `Restaurar Dashboard Original`, além de restauração automática no `deinstall` do `.pkg`.

## [1.0.2] - 2026-12-29

### Redesign Estilo FortiOS 7.4 (Sidebar Fixa + Cards Planos)
- `ADFM-NextGen-Light.css` e `ADFM-NextGen-Dark.css` redesenhados via CSS puro para transformar `#topmenu` em **sidebar vertical fixa cinza-carvão à esquerda (`224px`)** com submenus acordeão embutidos e destaque azul FortiOS (`#2374bc` / `#2b82d4`) em desktop (`>= 992px`).
- Barra superior fina (`header.header`, `46px`) estendida de ponta a ponta sobre o conteúdo principal, com breadcrumb limpo e botões `+`/`?` discretos.
- Cards `.panel` planos com bordas finas (`border-radius: 3px`, sem sombra pesada), alinhamento do `.footer` (`left: 224px`) e retorno automático ao navbar colapsável em telas `<= 991px`.
- Tela de login preservada no `/css/login.css` nativo para manter zero alterações no núcleo do pfSense e rollback 100% limpo.

## [1.0.1] - 2026-12-29

### Corrigido e Aprimorado (Temas NextGen Dark / Light no pfSense 2.9.2)
- `ADFM-NextGen-Dark.css` agora importa `@import url("/css/pfSense-dark.css");` em vez de `pfSense.css`, eliminando fundos claros residuais e textos pretos invisíveis nos gráficos D3/NVD3 (`Traffic Graphs` WAN/LAN/IPsec).
- Cabeçalho `.header` unificado como card único com borda lateral cyan/blue (`breadcrumb` transparente), eliminando a faixa clara `#E0E0E0` abaixo de `Status / Dashboard`.
- Abas internas `.nav-tabs` (ex.: IPsec `Overview | Tunnels | Mobile`) estilizadas sem fundo branco nem borda vermelha `#B71C1C`.
- Ícones de contexto (`+` / `?`) e controles dos cabeçalhos de widgets (`.widget-heading-icon`) refinados e discretos.
- Barra superior `#topmenu` unificada com borda inferior fina de destaque (`2px`) e container amplo em desktop (`width: 96%; max-width: 1680px`).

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
