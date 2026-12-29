# Template de Módulo para pfSense (`template-module`)

Este diretório serve como ponto de partida reutilizável para criar novos módulos ADFM compatíveis com **pfSense CE 2.7.2 / 2.8.x / 2.9.x** e **pfSense Plus 24.03 / 24.11 / 25.x** (FreeBSD 14/15, PHP 8.2/8.3).

## Estrutura

```text
template-module/
├── module.json                         # Metadados do módulo, versões alvo e lista de arquivos
├── pkg/+MANIFEST                       # Manifesto de referência FreeBSD pkg
├── README.md                           # Documentação específica do módulo
└── files/
    └── usr/local/
        ├── pkg/
        │   ├── adfm_example.inc        # Funções de domínio e helpers compatíveis com 2.7.2+
        │   └── adfm_example.xml        # Definição de menu/pacote nativa
        └── www/
            └── adfm_example.php        # Página WebGUI usando layout Bootstrap nativo
```

## Como criar um novo módulo

1. Copie `template-module/` para `modules/<nome-do-modulo>/`.
2. Renomeie `adfm_example.*` para `adfm_<nome>.*` e atualize `module.json`, `pkg/+MANIFEST` e os arquivos XML/PHP.
3. Use sempre os wrappers `adfm_cfg_get`, `adfm_cfg_set` e `adfm_cfg_del` em vez de acessar `$config` diretamente.
4. Nunca altere arquivos do núcleo do pfSense (`/etc/inc/`, `/usr/local/www/head.inc`, `/usr/local/www/guiconfig.inc`).
5. Nunca modifique regras de firewall ou configurações críticas sem confirmação explícita do administrador (`POST` + CSRF + checkbox de confirmação).
6. Nunca exponha credenciais, senhas, chaves privadas ou tokens em JSON, HTML ou logs.
7. Execute `make lint test build` na raiz de `pfsense-apps/` para validar e gerar o tarball com SHA-256.
