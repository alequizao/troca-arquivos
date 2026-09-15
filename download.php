<?php
/*
 * Troca de Arquivos · Desenvolvido por Alequizao <alequizao.dev@gmail.com>
 * https://github.com/alequizao · © 2026 Alequizao. Todos os direitos reservados.
 */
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

    // O PHP-FPM do painel NAO tem fileinfo/mime_content_type: sem isso o PDF
    // saia como application/octet-stream + nosniff e o iframe da previsualizacao
    // ficava em branco. Mapa por extensao primeiro; fileinfo so como reforco.
    $mapa = [
        'pdf' => 'application/pdf',
        'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif',
        'webp' => 'image/webp', 'bmp' => 'image/bmp', 'svg' => 'image/svg+xml', 'heic' => 'image/heic',
        'mp4' => 'video/mp4', 'm4v' => 'video/mp4', 'webm' => 'video/webm', 'mov' => 'video/quicktime',
        'mkv' => 'video/x-matroska', 'avi' => 'video/x-msvideo',
        'mp3' => 'audio/mpeg', 'm4a' => 'audio/mp4', 'aac' => 'audio/aac', 'ogg' => 'audio/ogg',
        'wav' => 'audio/wav', 'opus' => 'audio/ogg', 'flac' => 'audio/flac',
        'txt' => 'text/plain; charset=utf-8', 'md' => 'text/plain; charset=utf-8', 'log' => 'text/plain; charset=utf-8',
        'csv' => 'text/csv; charset=utf-8', 'json' => 'application/json; charset=utf-8', 'xml' => 'text/xml; charset=utf-8',
        'doc' => 'application/msword', 'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'xls' => 'application/vnd.ms-excel', 'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'ppt' => 'application/vnd.ms-powerpoint', 'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
        'odt' => 'application/vnd.oasis.opendocument.text', 'ods' => 'application/vnd.oasis.opendocument.spreadsheet',
        'odp' => 'application/vnd.oasis.opendocument.presentation', 'rtf' => 'application/rtf',
        'zip' => 'application/zip', 'rar' => 'application/vnd.rar', '7z' => 'application/x-7z-compressed',
        'apk' => 'application/vnd.android.package-archive',
    ];
    $ext = strtolower(pathinfo($full, PATHINFO_EXTENSION));
    $mime = isset($mapa[$ext]) ? $mapa[$ext] : 'application/octet-stream';
    if ($mime === 'application/octet-stream' && function_exists('mime_content_type')) {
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
