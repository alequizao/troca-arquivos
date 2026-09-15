<?php
/*
 * Troca de Arquivos · Desenvolvido por Alequizao <alequizao.dev@gmail.com>
 * https://github.com/alequizao · © 2026 Alequizao. Todos os direitos reservados.
 */
/**
 * Alequizão Drive — autenticação, sessão e CSRF
 */

require_once __DIR__ . '/config.php';

if (session_status() === PHP_SESSION_NONE) {
    session_name('ALEQDRIVE');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
    ]);
    session_start();
}

function loadUsers() {
    $data = readJsonFile(USERS_FILE, ['usuarios' => []]);
    return isset($data['usuarios']) && is_array($data['usuarios']) ? $data['usuarios'] : [];
}

function findUser($username) {
    // tolerante a maiúsculas e espaços acidentais (teclado de celular)
    $needle = mb_strtolower(trim((string)$username));
    foreach (loadUsers() as $u) {
        if (isset($u['username']) && mb_strtolower($u['username']) === $needle) {
            return $u;
        }
    }
    return null;
}

/** Tenta autenticar; retorna o usuário (sem hash) ou null. Rate limit simples por sessão. */
function attemptLogin($username, $password) {
    // rate limit: máx. 10 tentativas por sessão a cada 10 minutos
    $now = time();
    if (!isset($_SESSION['login_attempts'])) {
        $_SESSION['login_attempts'] = [];
    }
    $_SESSION['login_attempts'] = array_values(array_filter(
        $_SESSION['login_attempts'],
        function ($t) use ($now) { return $t > $now - 600; }
    ));
    if (count($_SESSION['login_attempts']) >= 10) {
        appLog("LOGIN bloqueado por rate limit: $username");
        return ['error' => 'Muitas tentativas. Aguarde alguns minutos.'];
    }
    $_SESSION['login_attempts'][] = $now;

    $user = findUser($username);
    // aceita também senha com espaços acidentais nas pontas
    $password = (string)$password;
    $passOk = $user && !empty($user['password_hash']) && (
        password_verify($password, $user['password_hash'])
        || ($password !== trim($password) && password_verify(trim($password), $user['password_hash']))
    );
    if (!$passOk) {
        appLog("LOGIN falhou: $username");
        return null;
    }

    session_regenerate_id(true);
    unset($user['password_hash']);
    $_SESSION['user'] = $user;
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
    $_SESSION['login_attempts'] = [];
    appLog("LOGIN ok: $username");
    return $user;
}

function currentUser() {
    return isset($_SESSION['user']) ? $_SESSION['user'] : null;
}

function isLoggedIn() {
    return currentUser() !== null;
}

function userCan($perm) {
    $u = currentUser();
    if (!$u) {
        return false;
    }
    if (!empty($u['permissoes']['admin'])) {
        return true;
    }
    return !empty($u['permissoes'][$perm]);
}

function requireLogin() {
    if (!isLoggedIn()) {
        jsonError('Não autenticado.', 401);
    }
}

function requirePermission($perm) {
    requireLogin();
    if (!userCan($perm)) {
        jsonError('Sem permissão para esta ação.', 403);
    }
}

function csrfToken() {
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

/** Exige token CSRF válido (header X-CSRF-Token ou campo csrf) em ações de escrita. */
function requireCsrf() {
    $sent = '';
    if (isset($_SERVER['HTTP_X_CSRF_TOKEN'])) {
        $sent = $_SERVER['HTTP_X_CSRF_TOKEN'];
    } elseif (isset($_POST['csrf'])) {
        $sent = $_POST['csrf'];
    }
    if (empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], (string)$sent)) {
        jsonError('Token de segurança inválido. Recarregue a página.', 403);
    }
}

function doLogout() {
    $u = currentUser();
    appLog('LOGOUT: ' . ($u ? $u['username'] : '-'));
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}
