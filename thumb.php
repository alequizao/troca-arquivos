<?php
/*
 * Troca de Arquivos · Desenvolvido por Alequizao <alequizao.dev@gmail.com>
 * https://github.com/alequizao · © 2026 Alequizao. Todos os direitos reservados.
 */
/**
 * ALEQUIZAO-DRIVE — miniaturas em cache
 * ?f=<caminho relativo>&s=<lado maior: 200|400|800>
 *
 * Gera (uma única vez) uma miniatura JPEG do arquivo de imagem e a guarda em
 * data/thumbs. Antes disso a grade carregava o ORIGINAL de cada foto
 * (3–4 MB por item), o que deixava o site pesado no desktop e inviável no 4G.
 */

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/lib_thumb.php';

if (!isLoggedIn() || !userCan('download')) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Acesso negado.';
    exit;
}

$rel = isset($_GET['f']) ? $_GET['f'] : '';
$size = isset($_GET['s']) ? (int)$_GET['s'] : 400;
if (!in_array($size, [200, 400, 800], true)) {
    $size = 400;
}

$full = safePath($rel);
if ($full === null || !is_file($full)) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Arquivo não encontrado.';
    exit;
}

$ext = strtolower(pathinfo($full, PATHINFO_EXTENSION));
if (!in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp'], true) || !extension_loaded('gd')) {
    // formato sem suporte a redimensionamento: devolve o original (inline)
    header('Location: download.php?f=' . rawurlencode($rel) . '&mode=inline', true, 302);
    exit;
}

$mtime = filemtime($full);
$cache = THUMB_DIR . '/' . sha1($rel) . '_' . $size . '_' . $mtime . '.jpg';
$etag = '"' . sha1($rel . $size . $mtime) . '"';

// gzipar JPEG só gasta CPU e não encolhe nada — e ainda faz o Apache
// reescrever o ETag como W/"...-gzip", quebrando a revalidação 304
if (function_exists('apache_setenv')) {
    @apache_setenv('no-gzip', '1');
}
@ini_set('zlib.output_compression', '0');

// 304 sem tocar no disco (o ETag pode voltar como W/"...-gzip": normalizamos)
if (isset($_SERVER['HTTP_IF_NONE_MATCH']) && etagBate($_SERVER['HTTP_IF_NONE_MATCH'], $etag)) {
    header('ETag: ' . $etag);
    header('Cache-Control: private, max-age=31536000, immutable');
    http_response_code(304);
    exit;
}

if (!is_file($cache) && !gerarThumb($full, $cache, $ext, $size)) {
    // falhou (arquivo corrompido, memória): cai para o original
    header('Location: download.php?f=' . rawurlencode($rel) . '&mode=inline', true, 302);
    exit;
}

header('Content-Type: image/jpeg');
header('Content-Length: ' . filesize($cache));
header('ETag: ' . $etag);
// a chave do cache contém o mtime: pode ser imutável e eterno no navegador
header('Cache-Control: private, max-age=31536000, immutable');
header('X-Content-Type-Options: nosniff');
readfile($cache);
exit;
