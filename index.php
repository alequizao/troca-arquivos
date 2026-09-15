<?php
/*
 * Troca de Arquivos · Desenvolvido por Alequizao <alequizao.dev@gmail.com>
 * https://github.com/alequizao · © 2026 Alequizao. Todos os direitos reservados.
 */
/**
 * ALEQUIZAO-DRIVE — interface v2.1 (padrão Designi Alequizao, estilo Drive/app + PWA)
 * Toda a lógica de dados fica em api.php; esta página é só o shell.
 */
require_once __DIR__ . '/auth.php';

$logged = isLoggedIn();
$user = currentUser();
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="description" content="<?php echo APP_NAME; ?> - Gerenciador de arquivos">
    <meta name="theme-color" content="#2563EB">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <meta name="apple-mobile-web-app-title" content="<?php echo APP_NAME; ?>">
    <title><?php echo APP_NAME; ?></title>
    <link rel="manifest" href="manifest.webmanifest">
    <link rel="icon" type="image/png" sizes="32x32" href="assets/icons/favicon-32.png">
    <link rel="apple-touch-icon" href="assets/icons/apple-touch-icon.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <!-- Fonte não bloqueia o primeiro render (media=print + onload) e o CSS local
         já traz a fallback do sistema, então a tela aparece antes do Google responder -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700;800&display=swap"
          rel="stylesheet" media="print" onload="this.media='all'">
    <noscript><link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700;800&display=swap" rel="stylesheet"></noscript>
    <!-- Font Awesome hospedado localmente: ícones funcionam mesmo sem CDN/offline -->
    <link href="assets/vendor/fa/css/all.min.css?v=<?php echo APP_VERSION; ?>" rel="stylesheet">
    <link rel="stylesheet" href="assets/style.css?v=<?php echo APP_VERSION; ?>">
</head>
<body>
<div id="flash" class="flash"></div>

<?php if (!$logged): ?>
<!-- ============================== LOGIN (split-screen) ============================== -->
<div class="login-wrap">
    <div class="login-form-side">
        <div class="login-box">
            <div class="logo">
                <img src="assets/icons/icon-192.png" alt="<?php echo APP_NAME; ?>">
                <span><?php echo APP_NAME; ?></span>
            </div>
            <h1>Olá! 👋</h1>
            <p class="sub">Entre com a sua conta para acessar seus arquivos.</p>
            <form id="loginForm">
                <label for="loginUser">Usuário</label>
                <div class="campo">
                    <input type="text" id="loginUser" autocomplete="username" autocapitalize="none" autocorrect="off" spellcheck="false" required>
                </div>
                <label for="loginPass">Senha</label>
                <div class="campo">
                    <input type="password" id="loginPass" autocomplete="current-password" required>
                    <button type="button" class="toggle-pass" id="togglePass" title="Mostrar senha"><i class="fa-solid fa-eye"></i></button>
                </div>
                <button type="submit" class="btn-entrar" id="btnEntrar">Entrar</button>
            </form>
        </div>
    </div>
    <div class="login-hero">
        <img src="assets/icons/icon-512.png" alt="">
        <h2><?php echo APP_NAME; ?></h2>
        <p>Seus arquivos organizados, seguros e disponíveis em qualquer lugar.</p>
    </div>
</div>

<?php else: ?>
<!-- ============================== APP ============================== -->
<div class="app">
    <div id="sidebarOverlay" class="sidebar-overlay"></div>
    <aside class="sidebar" id="sidebar">
        <div class="brand">
            <img src="assets/icons/icon-192.png" alt="">
            <span><?php echo APP_NAME; ?></span>
        </div>
        <button class="btn-novo" id="btnNovo"><i class="fa-solid fa-plus"></i> Novo</button>
        <nav class="nav">
            <button id="navDrive" class="ativo"><i class="fa-solid fa-hard-drive"></i> Meu Drive</button>
            <button id="navRecentes"><i class="fa-solid fa-clock-rotate-left"></i> Recentes</button>
        </nav>
        <div class="rodape">
            <button id="btnPasswd"><i class="fa-solid fa-key"></i> Trocar senha</button>
            <button id="btnSair"><i class="fa-solid fa-right-from-bracket"></i> Sair</button>
            <div style="margin-top:8px">Versão: <?php echo APP_VERSION; ?></div>
        </div>
    </aside>

    <div class="principal">
        <header class="topbar">
            <button class="btn-menu" id="btnMenu"><i class="fa-solid fa-bars"></i></button>
            <div class="busca">
                <i class="fa-solid fa-magnifying-glass"></i>
                <input type="text" id="searchInput" placeholder="Buscar arquivos...">
            </div>
            <span class="ao-vivo" title="Atualização automática ativa"><span class="dot"></span><span class="txt">ao vivo</span></span>
            <div class="acoes">
                <button class="btn-icone" id="darkModeToggle" title="Modo escuro"><i class="fa-solid fa-moon"></i></button>
                <button class="avatar" id="avatar" title=""><?php echo mb_strtoupper(mb_substr($user['nome'] ?: $user['username'], 0, 1)); ?></button>
            </div>
        </header>

        <main class="conteudo">
            <div class="puxar" id="puxarInfo"><i class="fa-solid fa-arrows-rotate"></i> Atualizando...</div>
            <div class="ferramentas">
                <nav class="breadcrumb" id="breadcrumb"></nav>
                <select class="seletor" id="sortSelect" title="Ordenar">
                    <option value="date-desc" selected>Mais recentes</option>
                    <option value="date-asc">Mais antigos</option>
                    <option value="name-asc">Nome A→Z</option>
                    <option value="name-desc">Nome Z→A</option>
                    <option value="size-desc">Maiores</option>
                    <option value="size-asc">Menores</option>
                </select>
                <button class="pill" id="viewToggle" title="Alternar visualização"><i class="fa-solid fa-list"></i></button>
            </div>
            <div class="ferramentas">
                <div class="pills" id="filterBar">
                    <button data-filter="all" class="pill ativo">Todos</button>
                    <button data-filter="image" class="pill">Imagens</button>
                    <button data-filter="document" class="pill">Docs</button>
                    <button data-filter="archive" class="pill">Zip</button>
                    <button data-filter="media" class="pill">Mídia</button>
                </div>
            </div>

            <div id="fileArea" class="grade"></div>
            <div id="emptyState" class="vazio" style="display:none">
                <i class="fa-regular fa-folder-open"></i>
                <p>Nenhum arquivo aqui</p>
            </div>
        </main>
    </div>
</div>

<!-- menu Novo -->
<div class="menu-novo" id="menuNovo">
    <button id="menuUpload"><i class="fa-solid fa-arrow-up-from-bracket"></i> Enviar arquivos</button>
    <button id="menuFoto"><i class="fa-solid fa-camera"></i> Tirar foto</button>
    <button id="menuPasta"><i class="fa-solid fa-folder-plus"></i> Nova pasta</button>
</div>

<button class="fab" id="fab"><i class="fa-solid fa-plus"></i></button>
<input type="file" id="fileInput" multiple style="display:none">
<input type="file" id="cameraInput" accept="image/*" capture="environment" style="display:none">

<!-- barra inferior (mobile) -->
<nav class="bottom-nav" id="bottomNav">
    <button id="bnavDrive" class="ativo"><i class="fa-solid fa-hard-drive"></i> Meu Drive</button>
    <button id="bnavRecentes"><i class="fa-solid fa-clock-rotate-left"></i> Recentes</button>
    <button class="nav-fab" id="bnavNovo"><span><i class="fa-solid fa-plus"></i></span></button>
    <button id="bnavBuscar"><i class="fa-solid fa-magnifying-glass"></i> Buscar</button>
    <button id="bnavMenu"><i class="fa-solid fa-bars"></i> Menu</button>
</nav>

<!-- bottom sheet: ações do arquivo (mobile) -->
<div class="sheet" id="actionSheet">
    <div class="painel">
        <div class="alca"></div>
        <div class="cab-item">
            <i class="fa-regular fa-file" id="sheetIcone"></i>
            <div>
                <div class="titulo" id="sheetTitulo"></div>
                <div class="meta" id="sheetMeta"></div>
            </div>
        </div>
        <div id="sheetAcoes"></div>
    </div>
</div>

<!-- bottom sheet: menu geral (mobile) -->
<div class="sheet" id="menuSheet">
    <div class="painel">
        <div class="alca"></div>
        <div id="menuSheetAcoes"></div>
    </div>
</div>

<!-- overlay de arrastar -->
<div class="solta-overlay" id="soltaOverlay"><div class="aviso"><i class="fa-solid fa-cloud-arrow-up"></i> Solte os arquivos para enviar</div></div>

<!-- widget de uploads -->
<div class="widget-uploads" id="widgetUploads">
    <div class="cab"><span id="widgetTitulo">Enviando...</span><button id="widgetFechar"><i class="fa-solid fa-xmark"></i></button></div>
    <div class="itens" id="widgetItens"></div>
</div>

<!-- modal preview -->
<div class="modal" id="previewModal">
    <div class="caixa grande">
        <div class="preview-cab">
            <span class="titulo" id="previewTitle"></span>
            <div>
                <span id="imgControls" style="display:none">
                    <button class="btn-icone" id="zoomOut" title="Reduzir"><i class="fa-solid fa-magnifying-glass-minus"></i></button>
                    <button class="btn-icone" id="zoomIn" title="Ampliar"><i class="fa-solid fa-magnifying-glass-plus"></i></button>
                    <button class="btn-icone" id="rotateBtn" title="Girar"><i class="fa-solid fa-rotate-right"></i></button>
                </span>
                <button class="btn-icone" id="closePreview" title="Fechar"><i class="fa-solid fa-xmark"></i></button>
            </div>
        </div>
        <div class="preview-corpo" id="previewBody"></div>
    </div>
</div>

<!-- modal compartilhar -->
<div class="modal" id="shareModal">
    <div class="caixa">
        <h3><i class="fa-solid fa-link" style="color:var(--cor-primaria)"></i> Compartilhar arquivo</h3>
        <p class="subtitulo" id="shareFileName"></p>
        <div id="shareStep1">
            <div class="duracoes">
                <button data-dur="1h" class="pill">1 hora</button>
                <button data-dur="24h" class="pill ativo">24 horas</button>
                <button data-dur="7d" class="pill">7 dias</button>
                <button data-dur="30d" class="pill">30 dias</button>
            </div>
            <div class="botoes"><button class="btn btn-primario" id="shareCreate">Gerar link</button></div>
        </div>
        <div id="shareStep2" style="display:none">
            <input type="text" id="shareUrl" readonly>
            <p class="subtitulo" id="shareExpiry"></p>
            <div class="botoes"><button class="btn btn-primario" id="shareCopy"><i class="fa-solid fa-copy"></i> Copiar link</button></div>
        </div>
        <div class="botoes"><button class="btn btn-claro" id="shareClose" style="flex:1">Fechar</button></div>
    </div>
</div>

<!-- modal trocar senha -->
<div class="modal" id="passwdModal">
    <div class="caixa">
        <h3><i class="fa-solid fa-key" style="color:var(--cor-primaria)"></i> Trocar minha senha</h3>
        <p class="subtitulo">Mínimo de 8 caracteres.</p>
        <form id="passwdForm">
            <input type="password" id="passwdCurrent" placeholder="Senha atual" required>
            <input type="password" id="passwdNew" placeholder="Nova senha" minlength="8" required>
            <div class="botoes">
                <button type="submit" class="btn btn-escuro">Salvar</button>
                <button type="button" class="btn btn-claro" id="passwdClose">Cancelar</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<script>
window.DRIVE = {
    logged: <?php echo $logged ? 'true' : 'false'; ?>,
    csrf: <?php echo $logged ? json_encode(csrfToken()) : 'null'; ?>,
    user: <?php echo $logged ? json_encode($user, JSON_UNESCAPED_UNICODE) : 'null'; ?>,
    version: <?php echo json_encode(APP_VERSION); ?>
};
</script>
<script src="assets/app.js?v=<?php echo APP_VERSION; ?>"></script>
</body>
</html>
