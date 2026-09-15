<?php
/*
 * Troca de Arquivos · Desenvolvido por Alequizao <alequizao.dev@gmail.com>
 * https://github.com/alequizao · © 2026 Alequizao. Todos os direitos reservados.
 */
/**
 * Alequizão Drive — configuração central
 */

define('APP_NAME', 'ALEQUIZAO-DRIVE');
define('APP_VERSION', '2.3.1');

date_default_timezone_set('America/Maceio');

define('BASE_DIR', __DIR__);
define('UPLOAD_DIR', BASE_DIR . '/uploads');
define('DATA_DIR', BASE_DIR . '/data');
define('LOG_DIR', BASE_DIR . '/logs');
define('THUMB_DIR', DATA_DIR . '/thumbs');

define('USERS_FILE', DATA_DIR . '/usuarios.json');
define('SHARES_FILE', DATA_DIR . '/shares.json');
define('LOG_FILE', LOG_DIR . '/app.log');

// Upload
define('MAX_FILE_SIZE', 1073741824); // 1 GB por arquivo
define('MAX_FILES_PER_REQUEST', 20);

// Extensões permitidas (whitelist)
define('ALLOWED_EXTENSIONS', [
    // imagens
    'jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp', 'svg', 'tiff', 'tif', 'heic',
    // documentos
    'pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'odt', 'ods', 'odp',
    // texto / dados
    'txt', 'csv', 'md', 'log', 'xml', 'json', 'rtf',
    // compactados
    'zip', 'rar', '7z', 'tar', 'gz', 'bz2',
    // mídia
    'mp4', 'webm', 'mov', 'avi', 'mkv', 'mp3', 'wav', 'ogg', 'm4a', 'flac', 'aac',
    // outros comuns
    'psd', 'ai', 'eps', 'dwg', 'ret', 'rem',
]);

// Extensões que NUNCA podem ser aceitas, mesmo que entrem na whitelist por engano
define('BLOCKED_EXTENSIONS', [
    'php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'phar', 'pht',
    'cgi', 'pl', 'py', 'sh', 'bash', 'exe', 'dll', 'so', 'jsp', 'asp', 'aspx',
    'htaccess', 'htpasswd', 'ini', 'user.ini',
]);

// Compartilhamento: durações aceitas (segundos)
define('SHARE_DURATIONS', [
    '1h'  => 3600,
    '24h' => 86400,
    '7d'  => 604800,
    '30d' => 2592000,
]);

// Limpeza automática (cleanup.php): dias de retenção padrão
define('CLEANUP_RETENTION_DAYS', 90);

/* ---------------------------------------------------------------- helpers */

function appLog($message) {
    if (!is_dir(LOG_DIR)) {
        @mkdir(LOG_DIR, 0755, true);
    }
    $user = isset($_SESSION['user']) ? $_SESSION['user']['username'] : '-';
    $ip = isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : 'cli';
    $line = sprintf("[%s] [%s] [%s] %s\n", date('Y-m-d H:i:s'), $ip, $user, $message);
    @file_put_contents(LOG_FILE, $line, FILE_APPEND | LOCK_EX);
}

function jsonResponse($data, $status = 200) {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    // INVALID_UTF8_SUBSTITUTE: nome de arquivo antigo com encoding quebrado
    // não pode derrubar a listagem inteira
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function jsonError($message, $status = 400) {
    jsonResponse(['ok' => false, 'error' => $message], $status);
}

/** Lê um arquivo JSON com lock; retorna $default se não existir/inválido. */
function readJsonFile($path, $default = []) {
    if (!file_exists($path)) {
        return $default;
    }
    $raw = file_get_contents($path);
    $data = json_decode($raw, true);
    return is_array($data) ? $data : $default;
}

/** Grava JSON de forma atômica. */
function writeJsonFile($path, $data) {
    if (!is_dir(dirname($path))) {
        @mkdir(dirname($path), 0755, true);
    }
    $tmp = $path . '.tmp';
    file_put_contents($tmp, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX);
    return rename($tmp, $path);
}

/**
 * Resolve um caminho relativo dentro de UPLOAD_DIR de forma segura.
 * Retorna o caminho absoluto ou null se sair da raiz de uploads.
 */
function safePath($relative) {
    $relative = str_replace('\\', '/', (string)$relative);
    $relative = trim($relative, '/');
    if ($relative === '') {
        return UPLOAD_DIR;
    }
    // proíbe componentes "." e ".." e bytes nulos
    if (strpos($relative, "\0") !== false) {
        return null;
    }
    foreach (explode('/', $relative) as $part) {
        if ($part === '' || $part === '.' || $part === '..') {
            return null;
        }
    }
    $full = UPLOAD_DIR . '/' . $relative;
    // contenção via realpath do diretório pai (o alvo pode não existir ainda)
    $parent = realpath(dirname($full));
    $root = realpath(UPLOAD_DIR);
    if ($parent === false || $root === false) {
        return null;
    }
    if ($parent !== $root && strpos($parent . '/', $root . '/') !== 0) {
        return null;
    }
    return $full;
}

/** Sanitiza um nome de arquivo/pasta (sem caminho). */
function sanitizeName($name) {
    $name = basename(str_replace('\\', '/', (string)$name));
    $name = preg_replace('/[\x00-\x1F\x7F]/', '', $name); // controle
    $name = trim($name);
    if ($name === '' || $name === '.' || $name === '..') {
        return null;
    }
    if (strlen($name) > 200) {
        $ext = pathinfo($name, PATHINFO_EXTENSION);
        $name = substr(pathinfo($name, PATHINFO_FILENAME), 0, 180) . ($ext ? '.' . $ext : '');
    }
    // nomes iniciados por ponto (.htaccess etc.) não são permitidos
    if ($name[0] === '.') {
        return null;
    }
    return $name;
}

/** Valida a extensão contra whitelist + blacklist. Pastas não passam por aqui. */
function extensionAllowed($filename) {
    $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
    if ($ext === '') {
        return false;
    }
    if (in_array($ext, BLOCKED_EXTENSIONS, true)) {
        return false;
    }
    // bloqueia dupla extensão maliciosa: arquivo.php.jpg é ok, arquivo.jpg.php não chega aqui;
    // mas arquivo.phtml.txt seria aceito como txt — verificamos todas as partes
    $parts = explode('.', strtolower($filename));
    array_shift($parts); // remove o nome base
    foreach ($parts as $p) {
        if (in_array($p, BLOCKED_EXTENSIONS, true)) {
            return false;
        }
    }
    return in_array($ext, ALLOWED_EXTENSIONS, true);
}

function formatFileSize($bytes) {
    if ($bytes >= 1073741824) return number_format($bytes / 1073741824, 2, ',', '.') . ' GB';
    if ($bytes >= 1048576)    return number_format($bytes / 1048576, 2, ',', '.') . ' MB';
    if ($bytes >= 1024)       return number_format($bytes / 1024, 2, ',', '.') . ' KB';
    return $bytes . ' bytes';
}
