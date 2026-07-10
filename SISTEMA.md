# Alequizão Drive — Gerenciador de Arquivos

**Versão do sistema:** 1.0.0 (definida em `novo/config.php` via constante `APP_VERSION`)
**Versão em produção:** `index.php` (raiz), última atualização em 31/10/2025
**Documentação gerada em:** 10/07/2026

---

## 1. Visão Geral

O **Alequizão Drive** é um gerenciador de arquivos web ("mini-drive") escrito em **PHP**, hospedado em `alequizao.com/troca/`. Ele permite enviar, listar, buscar, visualizar, renomear, baixar e excluir arquivos diretamente pelo navegador, sem banco de dados — todo o armazenamento é feito no sistema de arquivos, no diretório `uploads/`.

O sistema é uma aplicação de **arquivo único** (`index.php`): o mesmo script atende tanto a interface HTML quanto as requisições AJAX (upload, listagem, exclusão e renomeação).

## 2. Stack Tecnológica

| Camada | Tecnologia |
|---|---|
| Backend | PHP 8.3.6 (script único, sem framework) |
| Frontend | HTML5 + JavaScript vanilla (sem build) |
| Estilo | Tailwind CSS via CDN (`cdn.tailwindcss.com`), tema com paleta azul (`primary`) |
| Extras | canvas-confetti 1.6.0 (animação de confete ao concluir upload) |
| Armazenamento | Sistema de arquivos (`uploads/`) — **sem banco de dados** |
| Fuso horário | `America/Maceio` (Maceió, Alagoas) |
| Idioma | Português do Brasil (`lang="pt-BR"`) |

## 3. Funcionalidades

### Upload
- Área de **arrastar e soltar** (drag & drop) ou seleção via botão.
- Limite de tamanho: **1 GB por arquivo** (`1073741824` bytes).
- **Sem restrição de formato** na versão de produção — qualquer extensão é aceita.
- Barra de progresso avançada com: percentual, **velocidade de upload** (KB/s), **tempo restante estimado** e animação de carregamento.
- Confete (canvas-confetti) disparado ao concluir o envio com sucesso.

### Listagem de arquivos
- Carregada via AJAX (`index.php?action=list`), renderizada como cards.
- **Miniaturas** para imagens; ícones SVG coloridos por tipo (PDF vermelho, Word azul, Excel verde, PowerPoint laranja, compactados amarelo, genérico cinza).
- Exibe nome e tamanho formatado (bytes / KB / MB / GB).
- **Filtros por categoria** (imagem, documento, compactado, outros) e **busca por nome** em tempo real.

### Pré-visualização (preview)
Modal de visualização com suporte a:
- **Imagens**: jpg, jpeg, png, gif, webp, bmp, svg, tiff — com controles de **zoom (+/−/reset)** e **rotação (esquerda/direita)**.
- **Documentos**: pdf, doc, docx, xls, xlsx, ppt, pptx (via visualizador de PDF/embed).
- **Texto/código**: txt, md, html, css, js, json, xml, csv, log, ini, conf, sql, php.
- **Vídeo**: mp4, webm, ogg, mov, avi, wmv, flv, mkv, 3gp.
- **Áudio**: mp3, wav, ogg, flac, aac, m4a, wma.
- Fallback por **MIME type** (`mime_content_type`) para extensões não reconhecidas.

### Gerenciamento
- **Download** direto do arquivo.
- **Renomear** arquivo (com validação de existência do destino).
- **Excluir** arquivo (com confirmação no frontend).

### Interface
- **Modo escuro** (dark mode) com toggle no cabeçalho, persistido em `localStorage`.
- Layout responsivo (mobile-friendly, meta viewport, PWA-like com `apple-mobile-web-app-capable`).
- Scrollbar customizada e seleção de texto desabilitada (`user-select: none`).
- Cabeçalho em gradiente azul com link para `tevion.com.br/troca/`.

## 4. API interna (endpoints do `index.php`)

| Ação | Método/Parâmetros | Descrição |
|---|---|---|
| Upload | `POST` com campo `file` | Salva o arquivo em `uploads/`; responde "Upload feito!" ou "Erro no upload" |
| Listar | `GET ?action=list` | Retorna o HTML dos cards de arquivos |
| Excluir | `GET ?delete=<nome>` | Remove o arquivo via `unlink()` |
| Renomear | `GET ?rename=<antigo>&newname=<novo>` | Renomeia via `rename()` |

Todos os nomes de arquivo passam por `basename()` para evitar path traversal.

## 5. Estrutura de Diretórios

```
troca/
├── index.php                        # ★ Versão em PRODUÇÃO (1.273 linhas)
├── index2.php                       # Variante enxuta/alternativa
├── index_antigo.php                 # Versão legada (mai/2025)
├── index-ANTIGO-ULTIMO-QUE-USEI.php # Backup da última versão legada usada
├── backup.json                      # Backup de código: variante com navegação por PASTAS (?path=)
├── uploads/                         # Armazenamento dos arquivos (146 arquivos, ~202 MB)
├── basico/                          # Variante básica (index.php, perfeito.php)
├── completo/                        # Variante completa
├── novo/                            # Variante estruturada: config.php + upload.php + logs/
├── seguro/                          # Variante com LOGIN e permissões (usuarios.json)
└── upgrade/                         # Variante de upgrade (index.php, index2.php)
```

### Variantes do sistema

- **`seguro/`** — versão com **autenticação por sessão**: login/senha armazenados em `usuarios.json` (padrão inicial `admin`/`admin`), com permissões granulares por usuário (upload, delete, rename, download, visualizar, admin).
- **`novo/`** — versão mais estruturada, com arquivo de configuração central (`config.php`) que declara `APP_VERSION = 1.0.0`, e onde há **restrição de extensões** (jpg, png, gif, webp, pdf, zip, rar, txt, doc, docx), validação de MIME type, limite de 10 uploads por requisição, timeout de 5 min, configurações de CSRF (1h), rate limit (100 req/60s), cache e logging em `logs/app.log` e `logs/error.log`.
- **`backup.json`** — guarda o código de uma variante com **navegação por subpastas** (parâmetro `?path=`), não presente na versão de produção.
- **`basico/`, `completo/`, `upgrade/`** — iterações anteriores/alternativas da mesma aplicação.

## 6. Fluxo de Funcionamento

1. Ao carregar, o PHP garante que `uploads/` existe e tem permissão de escrita (cria com `0777` se necessário).
2. O navegador renderiza a interface e o JavaScript chama `?action=list` para popular a lista.
3. Uploads são feitos via `XMLHttpRequest` com evento `progress` para atualizar a barra em tempo real.
4. Após cada operação (upload, exclusão, renomeação), a lista é recarregada via AJAX, sem refresh da página.

## 7. Requisitos de Ambiente

- **PHP ≥ 8.x** (produção atual: 8.3.6) com extensão `fileinfo` habilitada (para `mime_content_type`).
- Servidor web (Nginx/Apache) com permissão de escrita em `uploads/`.
- `upload_max_filesize` e `post_max_size` do PHP configurados para ≥ 1 GB para aproveitar o limite da aplicação.
- Acesso à internet no cliente (Tailwind e confetti são carregados via CDN).

## 8. Observações de Segurança (versão de produção)

> A versão em produção (`index.php` da raiz) prioriza simplicidade. Pontos a considerar:

- **Sem autenticação** — qualquer visitante pode enviar, renomear e excluir arquivos (a variante `seguro/` resolve isso).
- **Sem restrição de tipo de arquivo** — inclusive `.php` pode ser enviado para `uploads/`; recomenda-se bloquear execução de PHP nesse diretório no servidor web.
- Exclusão e renomeação via **GET sem token CSRF**.
- Mitigação existente: `basename()` em todos os nomes de arquivo impede path traversal, e há limite de 1 GB por upload.
- As proteções mais completas (CSRF, rate limit, whitelist de extensões/MIME, logs) já estão implementadas/configuradas na variante `novo/`.

---

*Documento gerado automaticamente a partir da análise do código-fonte em 10/07/2026.*
