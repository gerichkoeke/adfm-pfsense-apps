# ADFM pfSense Apps — Módulos SD-WAN e Tema Visual NextGen

Conjunto de módulos **aditivos, seguros e 100% reversíveis** para gestão de firewalls **pfSense** em produção, acompanhado de um workspace de desenvolvimento reutilizável (`pfsense-apps/`) e de um repositório público de distribuição com verificação **SHA-256**.

---

## 1. Versões Alvo Declaradas

| Plataforma | Versões suportadas | Base FreeBSD / ABI | PHP |
| --- | --- | --- | --- |
| **pfSense CE** | `2.7.2` | FreeBSD `14` (`FreeBSD:14:*`) | `8.2` |
| **pfSense CE** | `2.8.x` (pacote `2.8.1`) | FreeBSD `15` (`FreeBSD:15:*`) | `8.3` |
| **pfSense CE** | `2.9.x` (pacote `2.9.2`) | FreeBSD `16` (`FreeBSD:16:*`) | `8.3` |
| **pfSense Plus** | `24.11`, `25.x` (`25.07`) | FreeBSD `15` (`FreeBSD:15:*`) | `8.3` |

---

## 2. Decisão de Arquitetura (e justificativa)

Foi escolhida a abordagem de **arquivos nativos aditivos distribuídos em pacotes `.tar.gz` verificados por SHA-256**, em vez de:
- **Patch direto em arquivos do núcleo** (`head.inc`, `guiconfig.inc`, `gwlb.inc`): rejeitado porque qualquer atualização do pfSense sobrescreve ou quebra o sistema e dificulta rollback.
- **Repositório FreeBSD `pkg` não assinado**: rejeitado porque exigir repositório customizado com `pkg` sem assinatura PKI dedicada amplia a superfície de risco na cadeia de suprimentos e pode interferir no gerenciador oficial da Netgate.

**Vantagens da abordagem adotada:**
1. Zero alterações em arquivos do núcleo do pfSense.
2. Temas descobertos nativamente via `glob("/usr/local/www/css/*.css")` em `System > General Setup > Theme`.
3. Reaproveitamento integral de autenticação, CSRF, Bootstrap 3, jQuery UI, `dpinger` e `/etc/inc/gwlb.inc`.
4. Rollback determinístico guiado por manifesto exato em `/var/db/adfm-pfsense/manifest-<modulo>.txt`.

---

## 3. Estrutura do Workspace de Desenvolvimento (`pfsense-apps/`)

```text
pfsense-apps/
├── Makefile                        # Atalhos: lint, test, build, publish, clean
├── CHANGELOG.md                    # Histórico semântico de versões
├── README.md                       # Este guia completo em português
├── template-module/                # Esqueleto reutilizável para futuros módulos
│   ├── module.json
│   ├── pkg/+MANIFEST
│   ├── README.md
│   └── files/usr/local/{pkg,www}/
├── modules/
│   ├── sdwan/                      # Módulo 1 — SD-WAN & SLA
│   │   ├── module.json
│   │   ├── pkg/+MANIFEST
│   │   └── files/usr/local/
│   │       ├── pkg/adfm_sdwan.{inc,xml}
│   │       └── www/
│   │           ├── adfm_sdwan.php
│   │           ├── adfm_sdwan_groups.php
│   │           ├── adfm_sdwan_rules.php
│   │           ├── adfm_sdwan_api.php
│   │           └── widgets/widgets/adfm_sdwan.widget.php
│   └── theme-nextgen/              # Módulo 2 — Tema Visual Sophos/Fortinet
│       ├── module.json
│       ├── pkg/+MANIFEST
│       └── files/usr/local/
│           ├── pkg/adfm_theme.{inc,xml}
│           └── www/
│               ├── adfm_theme_settings.php
│               └── css/
│                   ├── ADFM-NextGen-Dark.css
│                   └── ADFM-NextGen-Light.css
├── scripts/
│   ├── build-packages.sh           # Gera .tar.gz, SHA256SUMS e portal HTML
│   ├── install.sh                  # Instalador POSIX com backup e SHA-256
│   ├── uninstall.sh                # Desinstalador / rollback exato
│   └── validate-lab.sh             # Checklist automatizado pós-instalação
└── tests/
    └── verify_modules.php          # Lint PHP, XML, JSON, CSS, unit tests e segurança
```

### Criando um novo módulo no futuro

```sh
cd /var/www/admixcentral/pfsense-apps
cp -R template-module modules/meu-modulo
# Edite module.json, pkg/+MANIFEST e os arquivos PHP/XML
make lint test publish
```

---

## 4. Repositório Público de Instalação

- **Repositório público GitHub (URL principal):** `https://github.com/gerichkoeke/adfm-pfsense-apps`
- **Espelho local opcional (Nginx):** `https://adfm.armazem.cloud/pfsense-repo/` (`/var/www/admixcentral/public/pfsense-repo/`)
- **Artefatos publicados:**
  - `releases/latest/download/pfSense-{2.7.2,2.8.1,2.9.2,24.11,25.07}-pkg-adfm-{sdwan,theme-nextgen,suite}.pkg`
  - `releases/v1.0.0/` e `releases/download/v1.0.0/` (mesmos pacotes `.pkg`, `.tar.gz` e `SHA256SUMS`)
  - `releases/v1.0.0/pfSense-pkg-adfm-sdwan-1.0.0.tar.gz`
  - `releases/v1.0.0/pfSense-pkg-adfm-theme-nextgen-1.0.0.tar.gz`
  - `releases/v1.0.0/pfSense-pkg-adfm-suite-1.0.0.tar.gz`
  - `releases/v1.0.0/SHA256SUMS` e `SHA256SUMS` na raiz
  - `install.sh`, `uninstall.sh`, `validate-lab.sh`
  - `CHANGELOG.md`, `README.md`, `index.html`

### Espelhamento opcional no GitHub Releases

Caso deseje publicar uma cópia em um repositório GitHub público:

```sh
git tag -a pfsense-apps-v1.0.0 -m "ADFM pfSense Modules v1.0.0"
git push origin pfsense-apps-v1.0.0
# Envie os 4 arquivos de pfsense-apps/dist/release/ via interface web do GitHub Releases
# (ou via gh release create pfsense-apps-v1.0.0 pfsense-apps/dist/release/*)
```

---

## 5. Checklist Obrigatório de Backup (`config.xml`) Antes da Instalação

Antes de instalar em **qualquer** firewall (mesmo em laboratório):

- [ ] Acesse **Diagnostics > Backup & Restore** na WebGUI do pfSense.
- [ ] Baixe o backup completo do `config.xml` (opcionalmente criptografado com senha).
- [ ] Confirme se os pacotes existentes (ex.: `pfSense-pkg-RESTAPI`, `zabbix-agent`, etc.) estão listados e atualizados.
- [ ] Se houver **HA / CARP**, documente qual nó é Primary e qual é Secondary e execute primeiro no laboratório ou nó de standby.
- [ ] Registre o tema atual em **System > General Setup > Theme** (ex.: `pfSense.css` ou `pfSense-dark.css`).
- [ ] Registre uma cópia em console/SSH:
  ```sh
  mkdir -p /var/backups/adfm-pfsense
  cp -p /cf/conf/config.xml /var/backups/adfm-pfsense/config.xml.manual-$(date +%Y%m%d%H%M).bak
  chmod 600 /var/backups/adfm-pfsense/config.xml.manual-*.bak
  ```

> **Nota:** o `install.sh` também realiza backup automático obrigatório em `/var/backups/adfm-pfsense/config.xml.<timestamp>.bak` antes de extrair qualquer arquivo.

---

## 6. Testes em Ambiente de Laboratório (Obrigatório Antes de Produção)

1. Provisione uma VM pfSense (CE 2.7.2/2.8.x/2.9.x ou Plus 24.x/25.x) com **2 interfaces WAN** (ou gateways simulados) e 1 LAN.
2. Execute primeiro o modo **dry-run** (não modifica o sistema):
   ```sh
   fetch -o /tmp/adfm-install.sh https://github.com/gerichkoeke/adfm-pfsense-apps/releases/latest/download/install.sh
   sh /tmp/adfm-install.sh --module=all --dry-run
   ```
3. Instale em laboratório sem ativar o tema automaticamente:
   ```sh
   sh /tmp/adfm-install.sh --module=all --activate-theme=none
   ```
4. Execute o validador automatizado:
   ```sh
   fetch -o /tmp/adfm-validate.sh https://github.com/gerichkoeke/adfm-pfsense-apps/releases/latest/download/validate-lab.sh
   sh /tmp/adfm-validate.sh
   ```
5. Valide manualmente na WebGUI:
   - **Módulo SD-WAN (`Services > ADFM SD-WAN`)**:
     - Confirme exibição de latência (RTT), jitter (`stddev`) e perda (`loss`) vindos do `dpinger`.
     - Alterne entre perfis SLA (*Voz / VoIP*, *ERP / Corporativo*, *Internet Geral*) e verifique atualização do status (`OK`, `Degradado`, `Violado`, `Offline`).
     - Em **Grupos & Failover**, crie um grupo de teste com `Tier 1` / `Tier 2` e confirme que aparece em `System > Routing > Gateway Groups`.
     - Em **Regras SD-WAN (PBR)**, confirme que o botão de aplicar permanece **bloqueado** enquanto a caixa de confirmação explícita não estiver marcada.
     - Adicione o widget **ADFM SD-WAN** ao Dashboard.
   - **Módulo Tema (`System > ADFM NextGen Theme`)**:
     - Ative `ADFM-NextGen-Dark.css` e teste formulários, tabelas, dropdowns e resolução mobile (`<= 767px`).
     - Ative `ADFM-NextGen-Light.css` e valide contraste e legibilidade.
     - Clique em **Restaurar Tema Original do pfSense** e confirme retorno imediato ao tema anterior.
6. Teste o **rollback completo** no laboratório:
   ```sh
   fetch -o /tmp/adfm-uninstall.sh https://github.com/gerichkoeke/adfm-pfsense-apps/releases/latest/download/uninstall.sh
   sh /tmp/adfm-uninstall.sh --module=all
   ```

---

## 7. Instalação e Rollback em Produção

### Instalação Direta via `pkg-static add` (padrão `pfSense-pkg-RESTAPI`)

Os pacotes nativos FreeBSD `.pkg` (tar PAX comprimido com `zstd`, `+COMPACT_MANIFEST`, `+MANIFEST` com `1$<sha256>` e scripts `post-install`/`deinstall`) estão publicados em `https://github.com/gerichkoeke/adfm-pfsense-apps/releases/latest/download/`:

#### pfSense CE `2.8.x` (FreeBSD 15)
```sh
pkg-static add https://github.com/gerichkoeke/adfm-pfsense-apps/releases/latest/download/pfSense-2.8.1-pkg-adfm-sdwan.pkg
pkg-static add https://github.com/gerichkoeke/adfm-pfsense-apps/releases/latest/download/pfSense-2.8.1-pkg-adfm-theme-nextgen.pkg
# ou suite completa:
pkg-static add https://github.com/gerichkoeke/adfm-pfsense-apps/releases/latest/download/pfSense-2.8.1-pkg-adfm-suite.pkg
```

#### pfSense CE `2.7.2` (FreeBSD 14)
```sh
pkg-static add https://github.com/gerichkoeke/adfm-pfsense-apps/releases/latest/download/pfSense-2.7.2-pkg-adfm-sdwan.pkg
pkg-static add https://github.com/gerichkoeke/adfm-pfsense-apps/releases/latest/download/pfSense-2.7.2-pkg-adfm-theme-nextgen.pkg
# ou suite completa:
pkg-static add https://github.com/gerichkoeke/adfm-pfsense-apps/releases/latest/download/pfSense-2.7.2-pkg-adfm-suite.pkg
```

#### pfSense CE `2.9.x` (FreeBSD 16)
```sh
pkg-static add https://github.com/gerichkoeke/adfm-pfsense-apps/releases/latest/download/pfSense-2.9.2-pkg-adfm-sdwan.pkg
pkg-static add https://github.com/gerichkoeke/adfm-pfsense-apps/releases/latest/download/pfSense-2.9.2-pkg-adfm-theme-nextgen.pkg
# ou suite completa:
pkg-static add https://github.com/gerichkoeke/adfm-pfsense-apps/releases/latest/download/pfSense-2.9.2-pkg-adfm-suite.pkg
```

#### pfSense Plus `24.11` / `25.x` (FreeBSD 15)
```sh
pkg-static -C /dev/null add https://github.com/gerichkoeke/adfm-pfsense-apps/releases/latest/download/pfSense-24.11-pkg-adfm-suite.pkg
pkg-static -C /dev/null add https://github.com/gerichkoeke/adfm-pfsense-apps/releases/latest/download/pfSense-25.07-pkg-adfm-suite.pkg
```

#### Desinstalação nativa (rollback completo)
O script `deinstall` restaura automaticamente o `webguicss` anterior e remove os menus; o `pkg-static delete` apaga todos os arquivos rastreados no `+MANIFEST`.
```sh
pkg-static delete -y pfSense-pkg-adfm-sdwan
pkg-static delete -y pfSense-pkg-adfm-theme-nextgen
# ou se instalou a suite:
pkg-static delete -y pfSense-pkg-adfm-suite
```

### Alternativa via Tarballs `.tar.gz` + `install.sh` (com `--dry-run` e SHA-256)

#### Instalação completa (ambos os módulos)
```sh
fetch -o /tmp/adfm-install.sh https://github.com/gerichkoeke/adfm-pfsense-apps/releases/latest/download/install.sh
sh /tmp/adfm-install.sh --module=all --activate-theme=none
```

### Instalação individual
```sh
# Somente SD-WAN
sh /tmp/adfm-install.sh --module=sdwan

# Somente Tema Visual (sem ativar automaticamente)
sh /tmp/adfm-install.sh --module=theme --activate-theme=none

# Somente Tema Visual ativando o modo escuro
sh /tmp/adfm-install.sh --module=theme --activate-theme=dark
```

### Rollback / Desinstalação
```sh
# Remover ambos os módulos e restaurar tema original
sh /tmp/adfm-uninstall.sh --module=all

# Remover apenas um módulo
sh /tmp/adfm-uninstall.sh --module=sdwan
sh /tmp/adfm-uninstall.sh --module=theme

# Remover e restaurar também um backup específico de config.xml
sh /tmp/adfm-uninstall.sh --module=all --restore-config=/var/backups/adfm-pfsense/config.xml.<TIMESTAMP>.bak
```

---

## 8. Riscos de Segurança e Limitações Conhecidas

1. **Execução com privilégio `root` na instalação**: o `install.sh` grava arquivos em `/usr/local/pkg` e `/usr/local/www`. Mitigação: sempre use HTTPS com certificado válido, valide o `SHA256SUMS` (executado automaticamente pelo instalador) e rode `--dry-run` antes.
2. **Sem assinatura GPG/ed25519 ainda**: os pacotes utilizam checksums **SHA-256** servidos sobre HTTPS. Recomenda-se espelhar os artefatos em repositório interno ou GitHub Releases com verificação de hash em auditoria antes de deploys em larga escala.
3. **Atualizações maiores do pfSense**: upgrades de versão (ex.: `2.7.2` → `2.8.x` ou `24.11` → `25.x`) podem remover arquivos extras em `/usr/local/www/` que não pertençam a pacotes oficiais do `pkg`. Basta reexecutar o `install.sh` após o upgrade se necessário; o `config.xml` permanece íntegro.
4. **Regras PBR e risco de perda de acesso**: embora `adfm_sdwan_apply_pbr_rule()` **exija confirmação explícita** e nunca altere regras automaticamente, direcionar tráfego de gerência ou VPN para um gateway inválido pode interromper sessões. Sempre mantenha regra `pass` específica de acesso administrativo acima de regras PBR genéricas.
5. **Temas CSS de terceiros**: o tema preserva 100% do DOM/Bootstrap 3 nativo, mas plugins externos que injetam CSS inline com `!important` ou cores fixas claras podem exigir ajustes pontuais.
6. **Alta disponibilidade (CARP/HA)**: os arquivos instalados em `/usr/local/` **não** são replicados automaticamente pelo XMLRPC sync; instale manualmente em cada nó do cluster (começando pelo nó standby) e mantenha a mesma versão em ambos.
7. **Sem credenciais expostas**: o endpoint `adfm_sdwan_api.php` exige sessão WebGUI autenticada via `guiconfig.inc` e retorna apenas métricas numéricas de gateways/SLA (sem senhas, chaves privadas, PSKs ou tokens).
