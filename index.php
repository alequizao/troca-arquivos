<?php
/**
 * ALEQUIZAO-DRIVE — interface (v2)
 * Toda a lógica de dados fica em api.php; esta página é só o shell.
 */
require_once __DIR__ . '/auth.php';

$logged = isLoggedIn();
$user = currentUser();
?>
<!DOCTYPE html>
<html lang="pt-BR" class="scroll-smooth">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="<?php echo APP_NAME; ?> - Gerenciador de arquivos">
    <meta name="theme-color" content="#2563eb">
    <title><?php echo APP_NAME; ?></title>
    <link rel="icon" href="data:image/svg+xml,<svg xmlns=%22http://www.w3.org/2000/svg%22 viewBox=%220 0 100 100%22><text y=%22.9em%22 font-size=%2290%22>📁</text></svg>">
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdn.jsdelivr.net/npm/canvas-confetti@1.6.0/dist/confetti.browser.min.js"></script>
    <script>
        tailwind.config = { darkMode: 'class' };
    </script>
    <style>
        ::-webkit-scrollbar { width: 8px; height: 8px; }
        ::-webkit-scrollbar-track { background: #f1f1f1; }
        .dark ::-webkit-scrollbar-track { background: #374151; }
        ::-webkit-scrollbar-thumb { background: #999; border-radius: 4px; }
        .dark ::-webkit-scrollbar-thumb { background: #4b5563; }
        .modal-backdrop { background: rgba(0,0,0,.6); }
    </style>
</head>
<body class="bg-gray-100 dark:bg-gray-900 min-h-screen flex flex-col text-gray-800 dark:text-gray-100 transition-colors">

<header class="bg-gradient-to-r from-blue-600 to-blue-800 text-white shadow-md">
    <div class="container mx-auto px-4 py-4 flex items-center justify-between">
        <div class="flex items-center gap-2">
            <span class="text-2xl">📁</span>
            <span class="text-xl md:text-2xl font-bold tracking-wide"><?php echo APP_NAME; ?></span>
            <span class="text-xs bg-blue-900/50 rounded px-2 py-0.5 mt-1">v<?php echo APP_VERSION; ?></span>
        </div>
        <div class="flex items-center gap-2">
            <button id="darkModeToggle" title="Modo escuro" class="p-2 rounded-full hover:bg-blue-700 transition-colors">🌙</button>
            <?php if ($logged): ?>
            <span class="hidden md:inline text-sm opacity-90" id="userLabel"></span>
            <button id="passwdBtn" title="Trocar senha" class="p-2 rounded-full hover:bg-blue-700 transition-colors">🔑</button>
            <button id="logoutBtn" title="Sair" class="p-2 rounded-full hover:bg-blue-700 transition-colors">🚪</button>
            <?php endif; ?>
        </div>
    </div>
</header>

<main class="container mx-auto px-4 py-6 flex-grow w-full max-w-5xl">
    <div id="message" class="hidden p-3 rounded-lg mb-4 text-sm shadow"></div>

<?php if (!$logged): ?>
    <!-- ============================== LOGIN ============================== -->
    <div class="max-w-sm mx-auto mt-16 bg-white dark:bg-gray-800 rounded-xl shadow-lg p-8">
        <div class="text-center text-5xl mb-3">🔐</div>
        <h1 class="text-xl font-semibold text-center mb-6">Entrar no <?php echo APP_NAME; ?></h1>
        <form id="loginForm" class="space-y-4">
            <input type="text" id="loginUser" placeholder="Usuário" autocomplete="username" autocapitalize="none" autocorrect="off" spellcheck="false" required
                   class="w-full p-3 rounded-lg border border-gray-300 dark:border-gray-600 dark:bg-gray-700 focus:outline-none focus:ring-2 focus:ring-blue-500">
            <input type="password" id="loginPass" placeholder="Senha" autocomplete="current-password" required
                   class="w-full p-3 rounded-lg border border-gray-300 dark:border-gray-600 dark:bg-gray-700 focus:outline-none focus:ring-2 focus:ring-blue-500">
            <button type="submit" class="w-full bg-blue-600 hover:bg-blue-700 text-white font-medium py-3 rounded-lg transition-colors">Entrar</button>
        </form>
    </div>
<?php else: ?>
    <!-- ========================== GERENCIADOR ============================ -->
    <div class="bg-white dark:bg-gray-800 p-6 rounded-xl shadow-md mb-6">
        <div id="dropArea" class="border-2 border-dashed border-blue-300 dark:border-blue-700 rounded-lg p-8 text-center transition-colors hover:border-blue-500 cursor-pointer">
            <div class="text-4xl mb-2">☁️</div>
            <p class="text-gray-600 dark:text-gray-300">Arraste e solte arquivos aqui (vários de uma vez) ou</p>
            <input type="file" id="fileInput" class="hidden" multiple>
            <button id="chooseBtn" class="mt-3 bg-blue-600 hover:bg-blue-700 text-white px-6 py-2 rounded-lg transition-colors">Escolher Arquivos</button>
            <p class="text-xs text-gray-400 mt-2">Até 1 GB por arquivo · 20 arquivos por envio</p>
        </div>
        <div id="uploadQueue" class="mt-4 space-y-2"></div>
    </div>

    <!-- Barra de ferramentas -->
    <div class="flex flex-wrap items-center gap-2 mb-4">
        <nav id="breadcrumb" class="flex-grow flex items-center flex-wrap gap-1 text-sm bg-white dark:bg-gray-800 rounded-lg shadow px-3 py-2"></nav>
        <button id="newFolderBtn" class="bg-white dark:bg-gray-800 hover:bg-gray-50 dark:hover:bg-gray-700 shadow rounded-lg px-3 py-2 text-sm">📂 Nova pasta</button>
        <select id="sortSelect" class="bg-white dark:bg-gray-800 shadow rounded-lg px-3 py-2 text-sm border-0">
            <option value="name-asc">Nome A→Z</option>
            <option value="name-desc">Nome Z→A</option>
            <option value="date-desc" selected>Mais recentes</option>
            <option value="date-asc">Mais antigos</option>
            <option value="size-desc">Maiores</option>
            <option value="size-asc">Menores</option>
        </select>
    </div>

    <div class="flex flex-wrap items-center gap-2 mb-4">
        <input type="text" id="searchInput" placeholder="🔎 Buscar nesta pasta..."
               class="flex-grow p-2 rounded-lg border border-gray-300 dark:border-gray-600 dark:bg-gray-800 focus:outline-none focus:ring-2 focus:ring-blue-500">
        <div id="filterBar" class="flex gap-1 text-sm">
            <button data-filter="all" class="filter-btn bg-blue-600 text-white rounded-lg px-3 py-2">Todos</button>
            <button data-filter="image" class="filter-btn bg-white dark:bg-gray-800 shadow rounded-lg px-3 py-2">Imagens</button>
            <button data-filter="document" class="filter-btn bg-white dark:bg-gray-800 shadow rounded-lg px-3 py-2">Docs</button>
            <button data-filter="archive" class="filter-btn bg-white dark:bg-gray-800 shadow rounded-lg px-3 py-2">Zip</button>
            <button data-filter="media" class="filter-btn bg-white dark:bg-gray-800 shadow rounded-lg px-3 py-2">Mídia</button>
        </div>
    </div>

    <div id="fileList" class="space-y-2"></div>
    <div id="emptyState" class="hidden text-center py-12 text-gray-400">
        <div class="text-5xl mb-3">🗂️</div>
        <p class="text-lg">Nenhum arquivo nesta pasta</p>
    </div>

    <!-- Modal de preview -->
    <div id="previewModal" class="hidden fixed inset-0 z-50 modal-backdrop flex items-center justify-center p-4">
        <div class="bg-white dark:bg-gray-800 rounded-xl shadow-2xl max-w-4xl w-full max-h-[90vh] flex flex-col">
            <div class="flex items-center justify-between px-4 py-3 border-b border-gray-200 dark:border-gray-700">
                <span id="previewTitle" class="font-medium truncate"></span>
                <div class="flex items-center gap-1">
                    <span id="imgControls" class="hidden">
                        <button id="zoomOut" class="px-2 py-1 hover:bg-gray-100 dark:hover:bg-gray-700 rounded">➖</button>
                        <button id="zoomIn" class="px-2 py-1 hover:bg-gray-100 dark:hover:bg-gray-700 rounded">➕</button>
                        <button id="rotateBtn" class="px-2 py-1 hover:bg-gray-100 dark:hover:bg-gray-700 rounded">🔄</button>
                    </span>
                    <button id="closePreview" class="px-3 py-1 hover:bg-gray-100 dark:hover:bg-gray-700 rounded text-xl">✕</button>
                </div>
            </div>
            <div id="previewBody" class="overflow-auto p-4 flex-grow flex items-center justify-center min-h-[300px]"></div>
        </div>
    </div>

    <!-- Modal de compartilhamento -->
    <div id="shareModal" class="hidden fixed inset-0 z-50 modal-backdrop flex items-center justify-center p-4">
        <div class="bg-white dark:bg-gray-800 rounded-xl shadow-2xl max-w-md w-full p-6">
            <h3 class="font-semibold mb-1">🔗 Compartilhar arquivo</h3>
            <p id="shareFileName" class="text-sm text-gray-500 dark:text-gray-400 truncate mb-4"></p>
            <div id="shareStep1">
                <label class="text-sm">O link expira em:</label>
                <div class="grid grid-cols-4 gap-2 mt-2 mb-4">
                    <button data-dur="1h" class="dur-btn bg-gray-100 dark:bg-gray-700 rounded-lg py-2 text-sm hover:bg-blue-100">1 hora</button>
                    <button data-dur="24h" class="dur-btn bg-blue-600 text-white rounded-lg py-2 text-sm">24 horas</button>
                    <button data-dur="7d" class="dur-btn bg-gray-100 dark:bg-gray-700 rounded-lg py-2 text-sm hover:bg-blue-100">7 dias</button>
                    <button data-dur="30d" class="dur-btn bg-gray-100 dark:bg-gray-700 rounded-lg py-2 text-sm hover:bg-blue-100">30 dias</button>
                </div>
                <button id="shareCreate" class="w-full bg-blue-600 hover:bg-blue-700 text-white py-2 rounded-lg">Gerar link</button>
            </div>
            <div id="shareStep2" class="hidden">
                <input type="text" id="shareUrl" readonly class="w-full p-2 rounded-lg border border-gray-300 dark:border-gray-600 dark:bg-gray-700 text-sm mb-2">
                <p id="shareExpiry" class="text-xs text-gray-500 mb-3"></p>
                <button id="shareCopy" class="w-full bg-green-600 hover:bg-green-700 text-white py-2 rounded-lg">📋 Copiar link</button>
            </div>
            <button id="shareClose" class="w-full mt-2 text-sm text-gray-500 hover:text-gray-700 py-1">Fechar</button>
        </div>
    </div>

    <!-- Modal de troca de senha -->
    <div id="passwdModal" class="hidden fixed inset-0 z-50 modal-backdrop flex items-center justify-center p-4">
        <div class="bg-white dark:bg-gray-800 rounded-xl shadow-2xl max-w-sm w-full p-6">
            <h3 class="font-semibold mb-4">🔑 Trocar minha senha</h3>
            <form id="passwdForm" class="space-y-3">
                <input type="password" id="passwdCurrent" placeholder="Senha atual" required class="w-full p-2 rounded-lg border border-gray-300 dark:border-gray-600 dark:bg-gray-700">
                <input type="password" id="passwdNew" placeholder="Nova senha (mín. 8 caracteres)" minlength="8" required class="w-full p-2 rounded-lg border border-gray-300 dark:border-gray-600 dark:bg-gray-700">
                <button type="submit" class="w-full bg-blue-600 hover:bg-blue-700 text-white py-2 rounded-lg">Salvar</button>
            </form>
            <button id="passwdClose" class="w-full mt-2 text-sm text-gray-500 hover:text-gray-700 py-1">Cancelar</button>
        </div>
    </div>
<?php endif; ?>
</main>

<footer class="text-center text-xs text-gray-400 py-4">
    <?php echo APP_NAME; ?> v<?php echo APP_VERSION; ?> · PHP <?php echo PHP_VERSION; ?>
</footer>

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
