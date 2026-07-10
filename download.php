<?php
/**
 * ALEQUIZAO-DRIVE — serviço autenticado de arquivos
 * ?f=<caminho relativo>&mode=inline|attach
 * (uploads/ é bloqueado para acesso direto; todo arquivo passa por aqui)
 */

require_once __DIR__ . '/auth.php';

if (!isLoggedIn() || !userCan('download')) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Acesso negado.';
    exit;
}

$rel = isset($_GET['f']) ? $_GET['f'] : '';
$mode = (isset($_GET['mode']) && $_GET['mode'] === 'inline') ? 'inline' : 'attachment';

$full = safePath($rel);
if ($full === null || !is_file($full)) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Arquivo não encontrado.';
    exit;
}

serveFile($full, $mode);

function serveFile($full, $disposition) {
    $name = basename($full);
    $size = filesize($full);

    $mime = 'application/octet-stream';
    if (function_exists('mime_content_type')) {
        $detected = @mime_content_type($full);
        if ($detected) {
            $mime = $detected;
        }
    }
    // nunca servir como HTML/JS executável no navegador
    if ($disposition === 'inline' && preg_match('#^(text/html|application/(x-)?javascript|image/svg)#i', $mime)) {
        $disposition = 'attachment';
    }

    header('Content-Type: ' . $mime);
    header('Content-Length: ' . $size);
    header("Content-Disposition: $disposition; filename=\"" . rawurlencode($name) . "\"; filename*=UTF-8''" . rawurlencode($name));
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, max-age=3600');

    // suporte a range (vídeo/áudio com seek)
    $start = 0;
    $end = $size - 1;
    if (isset($_SERVER['HTTP_RANGE']) && preg_match('/bytes=(\d*)-(\d*)/', $_SERVER['HTTP_RANGE'], $m)) {
        if ($m[1] !== '') {
            $start = (int)$m[1];
        }
        if ($m[2] !== '') {
            $end = min((int)$m[2], $size - 1);
        }
        if ($start <= $end) {
            http_response_code(206);
            header("Content-Range: bytes $start-$end/$size");
            header('Content-Length: ' . ($end - $start + 1));
        }
    }
    header('Accept-Ranges: bytes');

    $fp = fopen($full, 'rb');
    fseek($fp, $start);
    $remaining = $end - $start + 1;
    while ($remaining > 0 && !feof($fp)) {
        $chunk = fread($fp, min(1048576, $remaining));
        echo $chunk;
        $remaining -= strlen($chunk);
        flush();
    }
    fclose($fp);
    exit;
}
