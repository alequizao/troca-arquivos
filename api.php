<?php
/*
 * Troca de Arquivos · Desenvolvido por Alequizao <alequizao.dev@gmail.com>
 * https://github.com/alequizao · © 2026 Alequizao. Todos os direitos reservados.
 */
/**
 * Alequizão Drive — API JSON
 *
 * GET  ?action=list&path=...           lista arquivos/pastas
 * GET  ?action=session                 estado da sessão (usuário, csrf, versão)
 * POST action=login                    autentica
 * POST action=logout                   encerra sessão
 * POST action=upload                   upload múltiplo (campo files[])
 * POST action=delete                   exclui arquivo ou pasta vazia
 * POST action=rename                   renomeia arquivo/pasta
 * POST action=mkdir                    cria subpasta
 * POST action=share                    cria link de compartilhamento com expiração
 * POST action=unshare                  revoga um link
 * GET  ?action=shares                  lista links ativos
 */

require_once __DIR__ . '/auth.php';

$action = isset($_REQUEST['action']) ? $_REQUEST['action'] : '';
$method = $_SERVER['REQUEST_METHOD'];

/* ------------------------------------------------------------ públicas */

if ($action === 'login' && $method === 'POST') {
    $username = isset($_POST['username']) ? trim($_POST['username']) : '';
    $password = isset($_POST['password']) ? $_POST['password'] : '';
    if ($username === '' || $password === '') {
        jsonError('Informe usuário e senha.');
    }
    $result = attemptLogin($username, $password);
    if (is_array($result) && isset($result['error'])) {
        jsonError($result['error'], 429);
    }
    if (!$result) {
        jsonError('Usuário ou senha incorretos.', 401);
    }
    jsonResponse(['ok' => true, 'user' => $result, 'csrf' => csrfToken(), 'version' => APP_VERSION]);
}

if ($action === 'session') {
    jsonResponse([
        'ok' => true,
        'loggedIn' => isLoggedIn(),
        'user' => currentUser(),
        'csrf' => isLoggedIn() ? csrfToken() : null,
        'version' => APP_VERSION,
    ]);
}

if ($action === 'logout' && $method === 'POST') {
    doLogout();
    jsonResponse(['ok' => true]);
}

/* --------------------------------------------------- exigem autenticação */

requireLogin();

if ($action === 'list') {
    requirePermission('visualizar');
    $rel = isset($_GET['path']) ? $_GET['path'] : '';
    $dir = safePath($rel);
    if ($dir === null || !is_dir($dir)) {
        jsonError('Pasta inválida.', 404);
    }
    $relClean = trim(str_replace('\\', '/', $rel), '/');
    $items = [];
    foreach (array_diff(scandir($dir), ['.', '..']) as $name) {
        if ($name[0] === '.') {
            continue; // oculta .htaccess e afins
        }
        $full = $dir . '/' . $name;
        $isDir = is_dir($full);
        $items[] = [
            'name' => $name,
            'path' => ltrim($relClean . '/' . $name, '/'),
            'type' => $isDir ? 'dir' : 'file',
            'size' => $isDir ? null : filesize($full),
            'sizeHuman' => $isDir ? null : formatFileSize(filesize($full)),
            'mtime' => filemtime($full),
            'ext' => $isDir ? null : strtolower(pathinfo($name, PATHINFO_EXTENSION)),
        ];
    }
    jsonResponse(['ok' => true, 'path' => $relClean, 'items' => $items, 'version' => APP_VERSION]);
}

if ($action === 'recent') {
    requirePermission('visualizar');
    $limit = 30;
    $files = [];
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator(UPLOAD_DIR, FilesystemIterator::SKIP_DOTS)
    );
    $rootLen = strlen(UPLOAD_DIR) + 1;
    foreach ($it as $f) {
        if (!$f->isFile() || basename($f->getPathname())[0] === '.') {
            continue;
        }
        $files[] = [
            'name' => $f->getFilename(),
            'path' => str_replace('\\', '/', substr($f->getPathname(), $rootLen)),
            'type' => 'file',
            'size' => $f->getSize(),
            'sizeHuman' => formatFileSize($f->getSize()),
            'mtime' => $f->getMTime(),
            'ext' => strtolower($f->getExtension()),
        ];
    }
    usort($files, function ($a, $b) { return $b['mtime'] - $a['mtime']; });
    jsonResponse(['ok' => true, 'items' => array_slice($files, 0, $limit), 'version' => APP_VERSION]);
}

if ($action === 'shares') {
    requirePermission('visualizar');
    $shares = readJsonFile(SHARES_FILE, []);
    $now = time();
    $active = [];
    foreach ($shares as $token => $s) {
        if ($s['expires'] > $now) {
            $active[] = [
                'token' => $token,
                'file' => $s['file'],
                'expires' => $s['expires'],
                'createdBy' => isset($s['createdBy']) ? $s['createdBy'] : '',
            ];
        }
    }
    jsonResponse(['ok' => true, 'shares' => $active]);
}

/* --------------------------------------------- exigem CSRF (escrita) */

if ($method !== 'POST') {
    jsonError('Método não permitido.', 405);
}
requireCsrf();

if ($action === 'upload') {
    requirePermission('upload');
    if (empty($_FILES['files'])) {
        jsonError('Nenhum arquivo enviado.');
    }
    $rel = isset($_POST['path']) ? $_POST['path'] : '';
    $dir = safePath($rel);
    if ($dir === null || !is_dir($dir)) {
        jsonError('Pasta de destino inválida.', 404);
    }

    // normaliza a estrutura de $_FILES para lista
    $files = [];
    if (is_array($_FILES['files']['name'])) {
        $count = count($_FILES['files']['name']);
        for ($i = 0; $i < $count; $i++) {
            $files[] = [
                'name' => $_FILES['files']['name'][$i],
                'tmp_name' => $_FILES['files']['tmp_name'][$i],
                'size' => $_FILES['files']['size'][$i],
                'error' => $_FILES['files']['error'][$i],
            ];
        }
    } else {
        $files[] = $_FILES['files'];
    }

    if (count($files) > MAX_FILES_PER_REQUEST) {
        jsonError('Máximo de ' . MAX_FILES_PER_REQUEST . ' arquivos por envio.');
    }

    $saved = [];
    $errors = [];
    foreach ($files as $f) {
        $name = sanitizeName($f['name']);
        if ($name === null) {
            $errors[] = ['file' => (string)$f['name'], 'error' => 'Nome inválido.'];
            continue;
        }
        if ($f['error'] !== UPLOAD_ERR_OK) {
            $errors[] = ['file' => $name, 'error' => 'Falha no envio (código ' . $f['error'] . ').'];
            continue;
        }
        if ($f['size'] > MAX_FILE_SIZE) {
            $errors[] = ['file' => $name, 'error' => 'Arquivo maior que 1 GB.'];
            continue;
        }
        if (!extensionAllowed($name)) {
            $errors[] = ['file' => $name, 'error' => 'Tipo de arquivo não permitido.'];
            appLog("UPLOAD bloqueado (extensão): $name");
            continue;
        }
        // evita sobrescrever: acrescenta sufixo numérico
        $target = $dir . '/' . $name;
        $base = pathinfo($name, PATHINFO_FILENAME);
        $ext = pathinfo($name, PATHINFO_EXTENSION);
        $n = 1;
        while (file_exists($target)) {
            $target = $dir . '/' . $base . " ($n)" . ($ext ? '.' . $ext : '');
            $n++;
        }
        if (move_uploaded_file($f['tmp_name'], $target)) {
            @chmod($target, 0644);
            $saved[] = basename($target);
            appLog('UPLOAD ok: ' . ltrim($rel . '/' . basename($target), '/') . ' (' . formatFileSize($f['size']) . ')');
        } else {
            $errors[] = ['file' => $name, 'error' => 'Erro ao gravar no servidor.'];
        }
    }
    jsonResponse(['ok' => count($errors) === 0, 'saved' => $saved, 'errors' => $errors]);
}

if ($action === 'mkdir') {
    requirePermission('upload');
    $rel = isset($_POST['path']) ? $_POST['path'] : '';
    $name = sanitizeName(isset($_POST['name']) ? $_POST['name'] : '');
    if ($name === null || pathinfo($name, PATHINFO_EXTENSION) !== '' && in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), BLOCKED_EXTENSIONS, true)) {
        jsonError('Nome de pasta inválido.');
    }
    $parent = safePath($rel);
    if ($parent === null || !is_dir($parent)) {
        jsonError('Pasta de destino inválida.', 404);
    }
    $target = $parent . '/' . $name;
    if (file_exists($target)) {
        jsonError('Já existe um item com esse nome.');
    }
    if (!mkdir($target, 0755)) {
        jsonError('Erro ao criar a pasta.', 500);
    }
    appLog("MKDIR: " . ltrim($rel . '/' . $name, '/'));
    jsonResponse(['ok' => true, 'created' => $name]);
}

if ($action === 'delete') {
    requirePermission('delete');
    $rel = isset($_POST['target']) ? $_POST['target'] : '';
    $full = safePath($rel);
    if ($full === null || $full === UPLOAD_DIR || !file_exists($full)) {
        jsonError('Item não encontrado.', 404);
    }
    if (is_dir($full)) {
        $children = array_diff(scandir($full), ['.', '..']);
        if (count($children) > 0) {
            jsonError('A pasta não está vazia. Exclua o conteúdo primeiro.');
        }
        if (!rmdir($full)) {
            jsonError('Erro ao excluir a pasta.', 500);
        }
    } else {
        if (!unlink($full)) {
            jsonError('Erro ao excluir o arquivo.', 500);
        }
        // revoga compartilhamentos do arquivo excluído
        $shares = readJsonFile(SHARES_FILE, []);
        $relClean = trim(str_replace('\\', '/', $rel), '/');
        $changed = false;
        foreach ($shares as $token => $s) {
            if ($s['file'] === $relClean) {
                unset($shares[$token]);
                $changed = true;
            }
        }
        if ($changed) {
            writeJsonFile(SHARES_FILE, $shares);
        }
    }
    appLog("DELETE: $rel");
    jsonResponse(['ok' => true]);
}

if ($action === 'rename') {
    requirePermission('rename');
    $rel = isset($_POST['target']) ? $_POST['target'] : '';
    $newName = sanitizeName(isset($_POST['newName']) ? $_POST['newName'] : '');
    $full = safePath($rel);
    if ($full === null || $full === UPLOAD_DIR || !file_exists($full)) {
        jsonError('Item não encontrado.', 404);
    }
    if ($newName === null) {
        jsonError('Novo nome inválido.');
    }
    if (is_file($full) && !extensionAllowed($newName)) {
        jsonError('A nova extensão não é permitida.');
    }
    $target = dirname($full) . '/' . $newName;
    if (file_exists($target)) {
        jsonError('Já existe um item com esse nome.');
    }
    if (!rename($full, $target)) {
        jsonError('Erro ao renomear.', 500);
    }
    // atualiza compartilhamentos apontando para o caminho antigo
    $relClean = trim(str_replace('\\', '/', $rel), '/');
    $newRel = ltrim(dirname($relClean) === '.' ? $newName : dirname($relClean) . '/' . $newName, '/');
    $shares = readJsonFile(SHARES_FILE, []);
    $changed = false;
    foreach ($shares as $token => $s) {
        if ($s['file'] === $relClean) {
            $shares[$token]['file'] = $newRel;
            $changed = true;
        }
    }
    if ($changed) {
        writeJsonFile(SHARES_FILE, $shares);
    }
    appLog("RENAME: $relClean -> $newRel");
    jsonResponse(['ok' => true, 'newName' => $newName, 'newPath' => $newRel]);
}

if ($action === 'share') {
    requirePermission('download');
    $rel = isset($_POST['target']) ? $_POST['target'] : '';
    $duration = isset($_POST['duration']) ? $_POST['duration'] : '24h';
    $full = safePath($rel);
    if ($full === null || !is_file($full)) {
        jsonError('Arquivo não encontrado.', 404);
    }
    $durations = SHARE_DURATIONS;
    if (!isset($durations[$duration])) {
        jsonError('Duração inválida.');
    }
    $token = bin2hex(random_bytes(20));
    $shares = readJsonFile(SHARES_FILE, []);
    // purga expirados
    $now = time();
    foreach ($shares as $t => $s) {
        if ($s['expires'] <= $now) {
            unset($shares[$t]);
        }
    }
    $relClean = trim(str_replace('\\', '/', $rel), '/');
    $shares[$token] = [
        'file' => $relClean,
        'expires' => $now + $durations[$duration],
        'createdBy' => currentUser()['username'],
        'createdAt' => $now,
    ];
    writeJsonFile(SHARES_FILE, $shares);

    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $url = $scheme . '://' . $_SERVER['HTTP_HOST'] . dirname($_SERVER['SCRIPT_NAME']) . '/share.php?t=' . $token;
    appLog("SHARE criado: $relClean ($duration)");
    jsonResponse(['ok' => true, 'url' => $url, 'token' => $token, 'expires' => $shares[$token]['expires']]);
}

if ($action === 'passwd') {
    requireLogin();
    $current = isset($_POST['current']) ? (string)$_POST['current'] : '';
    $new = isset($_POST['new']) ? (string)$_POST['new'] : '';
    if (strlen($new) < 8) {
        jsonError('A nova senha deve ter pelo menos 8 caracteres.');
    }
    $me = currentUser()['username'];
    $data = readJsonFile(USERS_FILE, ['usuarios' => []]);
    foreach ($data['usuarios'] as $i => $u) {
        if ($u['username'] === $me) {
            if (empty($u['password_hash']) || !password_verify($current, $u['password_hash'])) {
                jsonError('Senha atual incorreta.', 403);
            }
            $data['usuarios'][$i]['password_hash'] = password_hash($new, PASSWORD_DEFAULT);
            writeJsonFile(USERS_FILE, $data);
            appLog("PASSWD alterada: $me");
            jsonResponse(['ok' => true]);
        }
    }
    jsonError('Usuário não encontrado.', 404);
}

if ($action === 'unshare') {
    requirePermission('download');
    $token = isset($_POST['token']) ? $_POST['token'] : '';
    $shares = readJsonFile(SHARES_FILE, []);
    if (!isset($shares[$token])) {
        jsonError('Link não encontrado.', 404);
    }
    $file = $shares[$token]['file'];
    unset($shares[$token]);
    writeJsonFile(SHARES_FILE, $shares);
    appLog("SHARE revogado: $file");
    jsonResponse(['ok' => true]);
}

jsonError('Ação desconhecida.', 404);
