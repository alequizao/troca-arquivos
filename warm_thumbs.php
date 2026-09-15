<?php
/*
 * Troca de Arquivos · Desenvolvido por Alequizao <alequizao.dev@gmail.com>
 * https://github.com/alequizao · © 2026 Alequizao. Todos os direitos reservados.
 */
/**
 * ALEQUIZAO-DRIVE — pré-gera as miniaturas (somente CLI).
 * Uso: /www/server/php/74/bin/php warm_thumbs.php [200|400|800 ...]
 * Rodar depois de subir muitas fotos evita que o primeiro visitante pague o custo.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    die('Somente via linha de comando.');
}

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/lib_thumb.php';

$lados = array_values(array_filter(array_map('intval', array_slice($argv, 1))));
if (!$lados) {
    $lados = [200, 400, 800];
}

if (!is_dir(THUMB_DIR)) {
    @mkdir(THUMB_DIR, 0755, true);
}

$origem = 0;
$destino = 0;
$feitas = 0;
$falhas = 0;

$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(UPLOAD_DIR, FilesystemIterator::SKIP_DOTS));
foreach ($it as $f) {
    if (!$f->isFile()) {
        continue;
    }
    $ext = strtolower($f->getExtension());
    if (!in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp'], true)) {
        continue;
    }
    $full = $f->getPathname();
    $rel = substr($full, strlen(UPLOAD_DIR) + 1);
    $origem += $f->getSize();
    foreach ($lados as $lado) {
        $cache = THUMB_DIR . '/' . sha1($rel) . '_' . $lado . '_' . $f->getMTime() . '.jpg';
        if (!is_file($cache) && !gerarThumb($full, $cache, $ext, $lado)) {
            $falhas++;
            echo "FALHOU ($lado): $rel\n";
            continue;
        }
        $feitas++;
        if ($lado === $lados[0]) {
            $destino += filesize($cache);
        }
    }
}

printf(
    "Miniaturas geradas/ok: %d | falhas: %d\nOriginais: %s -> grade (%dpx): %s\n",
    $feitas,
    $falhas,
    formatFileSize($origem),
    $lados[0],
    formatFileSize($destino)
);
