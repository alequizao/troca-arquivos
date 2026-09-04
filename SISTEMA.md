# ALEQUIZAO-DRIVE — Gerenciador de Arquivos

**Versão do sistema:** 2.3.1 (constante `APP_VERSION` em `config.php`)
**Instâncias em produção:** `alequizao.com/troca` e `alequizao.com/alex` (mesmo código, dados independentes)
**Documentação atualizada em:** 10/07/2026

---

## 1. Visão Geral

O **ALEQUIZAO-DRIVE** é um gerenciador de arquivos web ("mini-drive") em **PHP 7.4+**, com autenticação por usuário, subpastas, upload múltiplo, pré-visualização, links de compartilhamento com expiração e trilha de logs. Não usa banco de dados: arquivos ficam em `uploads/` e os metadados (usuários, links) em JSON dentro de `data/`.

A v2.0.0 é uma **reescrita completa** da v1: o antigo `index.php` monolítico e sem login foi substituído por uma arquitetura separada em API JSON + interface, com correção das vulnerabilidades da versão anterior (RCE via upload de PHP, XSS armazenado, exclusão via GET sem CSRF, ausência de autenticação).

## 2. Stack Tecnológica

| Camada | Tecnologia |
|---|---|
| Backend | PHP 7.4 (FPM via Apache 2.4) — compatível com 8.x |
| Frontend | JavaScript vanilla (`assets/app.js`), renderização via DOM API (sem `innerHTML` com dados do usuário) |
| Estilo | Tailwind CSS via CDN, modo escuro persistido em `localStorage` |
| Armazenamento | Sistema de arquivos (`uploads/`) + JSON (`data/`) |
| Servidor | Apache 2.4.62 com `.htaccess` (AllowOverride All) |
| Controle de versão | git (branch `main`) — `uploads/`, `data/` e `logs/` fora do versionamento |
| Fuso horário | `America/Maceio` · Idioma: pt-BR |

## 3. Arquitetura de Arquivos

```
troca/  (idem em alex/)
├── config.php        # Constantes: APP_VERSION, limites, whitelist de extensões, helpers
├── auth.php          # Sessão, login (password_hash/bcrypt), permissões, CSRF
├── api.php           # API JSON: todas as operações de dados
├── download.php      # Serviço autenticado de arquivos (uploads/ é bloqueado no Apache)
├── share.php         # Download público via token com expiração
├── cleanup.php       # Limpeza por retenção (somente CLI/cron; dry-run por padrão)
├── index.php         # Interface (shell): tela de login ou gerenciador
├── assets/app.js     # Toda a lógica de frontend
├── .htaccess         # -Indexes, bloqueio de .git/.json/.log/.md/.db
├── uploads/          # Arquivos dos usuários (acesso HTTP negado; .htaccess próprio)
├── data/             # usuarios.json, shares.json, credenciais.txt (acesso HTTP negado)
└── logs/             # app.log — trilha de todas as operações (acesso HTTP negado)
```

## 4. Funcionalidades

- **Autenticação** por usuário e senha (hash bcrypt), com **permissões granulares**: `upload`, `delete`, `rename`, `download`, `visualizar`, `admin`. Rate limit de 10 tentativas de login por 10 minutos. Troca de senha pelo próprio usuário (🔑).
- **Upload múltiplo** (até 20 arquivos por envio, 1 GB cada) com drag & drop, barra de progresso por arquivo (percentual, velocidade, tempo restante) e colisão de nomes resolvida com sufixo `(n)`.
- **Whitelist de extensões** + blacklist reforçada (php, phtml, exe, sh, ...), inclusive em nomes com dupla extensão (`shell.jpg.php` é rejeitado).
- **Subpastas**: navegação com breadcrumb, criação de pastas, exclusão (apenas vazias).
- **Listagem** com miniaturas de imagens, busca em tempo real, filtros por categoria (imagens/docs/zip/mídia) e **ordenação** por nome, data ou tamanho.
- **Pré-visualização**: imagens (zoom e rotação), PDF, vídeo/áudio (com suporte a seek via HTTP Range), texto.
- **Compartilhamento**: link público por token (40 hex, `random_bytes`) com expiração de 1h/24h/7d/30d; revogável; links são removidos quando o arquivo é excluído e atualizados quando renomeado.
- **Logs**: toda operação (login, upload, exclusão, renomeação, share) registrada em `logs/app.log` com data, IP e usuário.
- **Limpeza automática** (opcional): `cleanup.php` remove arquivos mais antigos que N dias — roda em simulação por padrão, só apaga com `--apagar`.

## 5. API (api.php)

Todas as respostas são JSON. Ações de escrita exigem `POST` + header `X-CSRF-Token`.

| Ação | Método | Autenticação | Descrição |
|---|---|---|---|
| `login` | POST | — | Autentica; retorna usuário + token CSRF |
| `logout` | POST | sessão | Encerra a sessão |
| `session` | GET | — | Estado da sessão e versão |
| `list` | GET | `visualizar` | Lista arquivos/pastas de um caminho |
| `upload` | POST+CSRF | `upload` | Upload múltiplo (`files[]`, `path`) |
| `mkdir` | POST+CSRF | `upload` | Cria subpasta |
| `rename` | POST+CSRF | `rename` | Renomeia arquivo/pasta |
| `delete` | POST+CSRF | `delete` | Exclui arquivo/pasta vazia |
| `share` | POST+CSRF | `download` | Gera link com expiração |
| `unshare` | POST+CSRF | `download` | Revoga link |
| `shares` | GET | `visualizar` | Lista links ativos |
| `passwd` | POST+CSRF | sessão | Troca a própria senha |

Arquivos: `download.php?f=<caminho>&mode=inline|attach` (autenticado) · `share.php?t=<token>` (público).

## 6. Segurança

- `uploads/`, `data/` e `logs/` retornam **403** para qualquer acesso HTTP direto (`.htaccess` com `Require all denied`); arquivos só saem por `download.php` (com verificação de permissão) ou `share.php` (token válido).
- Upload de PHP/executáveis **impossível** por dupla barreira: whitelist/blacklist na aplicação + negação total do diretório no Apache.
- Anti **path traversal**: `safePath()` valida cada componente do caminho e confina ao `uploads/` via `realpath`.
- Anti **XSS**: API retorna JSON e o frontend renderiza tudo com `textContent`; `download.php` força `attachment` para conteúdos HTML/SVG/JS e envia `X-Content-Type-Options: nosniff`.
- Anti **CSRF**: token de 64 hex por sessão, obrigatório em toda escrita.
- Senhas com `password_hash()` (bcrypt); `session_regenerate_id()` no login; cookie `HttpOnly` + `SameSite=Lax`.
- `.git`, `*.json`, `*.log`, `*.md`, `*.db` bloqueados via `.htaccess` na raiz da aplicação.

## 7. Instâncias e Dados

| | `/troca` | `/alex` |
|---|---|---|
| Usuários | `admin` | `admin`, `admin2`, `user`, `visualizar`, `download`, `upload`, `editor` (migrados da v1) |
| Uploads preservados | ~202 MB (146 arquivos) | uploads da instância antiga mantidos |
| Credenciais iniciais | `data/credenciais.txt` | `data/credenciais.txt` |

O app **linkbio** (`/alex/linkbio`) é um sistema separado e foi mantido intacto.

## 8. Operação

- **Atualizar o código do `/alex`**: copiar os `.php`, `assets/app.js` e `.htaccess` de `/troca` (o git fica em `/troca`).
- **Limpeza por retenção** (opcional, não agendada): `php cleanup.php 90` (simulação) → `php cleanup.php 90 --apagar`. Cron sugerido no cabeçalho do arquivo.
- **Backups do código legado (v1)**: `/www/backups/troca-legado-20260710/` e `/www/backups/alex-legado-20260710/` (fora do webroot).
- **Logs**: `logs/app.log` em cada instância.

## 9. Histórico de Versões

### 2.2.2 — 10/07/2026
- Botões por arquivo no mobile: **Visualizar e Baixar sempre visíveis** na lista (sem precisar abrir o menu de três pontinhos); alvos de toque maiores; layout da linha reorganizado (nome em cima, tamanho/data e botões embaixo).

### 2.2.1 — 10/07/2026
- Correção dos ícones no mobile: Font Awesome passou a ser **hospedado localmente** (`assets/vendor/fa/`) em vez do CDN — os ícones carregam mesmo com dados móveis instáveis, bloqueadores de anúncio ou offline (fontes incluídas no precache do service worker).

### 2.2.0 — 10/07/2026
- **Versão mobile estilo app**: barra de navegação inferior fixa (Meu Drive · Recentes · botão central "+" · Buscar · Menu) com respeito à área segura do iPhone (`safe-area-inset`); ações do arquivo e menu geral em **bottom sheets** (painel que sobe de baixo, como no app do Drive); **puxar para atualizar**; **"Tirar foto"** no menu Novo (abre a câmera e envia direto); lista como visualização padrão no celular; filtros e breadcrumb com rolagem horizontal; modais ancorados na base da tela; grade de 2 colunas.
- Cache do service worker passa a acompanhar a versão do app (deve ser atualizado a cada release).

### 2.1.1 — 10/07/2026
- Garantia de exibição dos arquivos antigos: JSON da listagem tolera nomes com encoding inválido (`JSON_INVALID_UTF8_SUBSTITUTE`). Validado com os 146 arquivos legados do `/troca` e 175 do `/alex`, incluindo nomes com acentos, espaços duplos e parênteses.

### 2.1.0 — 10/07/2026
- **Novo visual estilo Google Drive / app**, seguindo o padrão Designi Alequizao: sidebar fixa (250px) com botão "+ Novo", topo com busca em pílula, grade de cards com miniaturas e menu de três pontos, alternância grade/lista, fonte Inter, Font Awesome 6, cores em variáveis CSS, dark mode, FAB no mobile e widget de uploads no canto (estilo Drive).
- **PWA instalável**: `manifest.webmanifest`, service worker (`sw.js`) com cache offline do shell, ícones de **pastinha** (192/512/maskable/apple-touch) gerados em `assets/icons/`. Instalável pelo "Adicionar à tela inicial" no celular.
- **Visão "Recentes"** na sidebar: lista os últimos 30 uploads de todas as pastas (API `action=recent`), mostrando em qual pasta cada arquivo está.
- **Tempo real**: a listagem se atualiza sozinha a cada 5s (pausa com aba oculta, refresh ao voltar, nunca por baixo de modal ou durante upload), com selo "● ao vivo".
- Login em split-screen com mostrar/ocultar senha.

### 2.0.3 — 10/07/2026
- Login tolerante a maiúsculas e espaços acidentais no usuário/senha (teclado de celular); `autocapitalize=none` no campo de usuário.

### 2.0.2 — 10/07/2026
- Senha do usuário `admin` definida como `admin` nas duas instâncias, a pedido do administrador. **Atenção:** credencial fraca em sistema exposto à internet; recomenda-se trocá-la (🔑) assim que possível.

### 2.0.1 — 10/07/2026
- `.htaccess` passa a bloquear também `*.db` e `*.sqlite` (protege o `bio.db` do linkbio em `/alex`).

### 2.0.0 — 10/07/2026
- Reescrita completa: API JSON + frontend separado, autenticação bcrypt com permissões, CSRF, whitelist de upload, bloqueio HTTP de `uploads/`/`data/`/`logs/`, subpastas, upload múltiplo, ordenação, compartilhamento com expiração, troca de senha, logs de auditoria, cleanup por retenção, git.
- Corrigidas as vulnerabilidades da v1: RCE (upload de .php executável), XSS armazenado no nome de arquivo, delete/rename via GET sem CSRF, ausência de login, exposição direta de `uploads/`.
- Segunda instância implantada em `/alex` com usuários migrados (senhas novas, fortes).
- Versões antigas arquivadas fora do webroot.

### 1.0.0 — até 10/07/2026
- Sistema de arquivo único (`index.php`) sem autenticação, uploads de qualquer formato, exclusão via GET. Variantes experimentais em `basico/`, `completo/`, `novo/`, `seguro/`, `upgrade/` (hoje arquivadas).

---

*Sempre que o sistema for alterado, atualize `APP_VERSION` em `config.php` e o histórico acima.*


## Changelog

- **2.3.1 (2026-09-04):** menu de três pontinhos dos arquivos não abria no desktop — o `.menu-ctx` ficava recortado pelo `overflow: hidden` + `content-visibility` do cartão. Agora `abrirMenuCtx()` move o menu para o `body` com `position: fixed` ao lado do botão (classe `.flutuante`), com flip para cima perto do rodapé e fechamento ao rolar/redimensionar.
