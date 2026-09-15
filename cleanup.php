<?php
/*
 * Troca de Arquivos · Desenvolvido por Alequizao <alequizao.dev@gmail.com>
 * https://github.com/alequizao · © 2026 Alequizao. Todos os direitos reservados.
 */
/**
 * ALEQUIZAO-DRIVE — limpeza de arquivos antigos (somente CLI / cron)
 *
 * Uso:  php cleanup.php [dias] [--apagar]
 *   Sem --apagar roda em modo simulação (dry-run), apenas lista o que seria removido.
 *   Ex.: php cleanup.php 90 --apagar
 *
 * Cron sugerido (diário às 3h, retenção de 90 dias):
 *   0 3 * * * /www/server/php/74/bin/php /www/wwwroot/alequizao.com/troca/cleanup.php 90 --apagar
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    die('Somente via linha de comando.');
}

require_once __DIR__ . '/config.php';

$days = CLEANUP_RETENTION_DAYS;
$apply = false;
foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '--apagar') {
        $apply = true;
    } elseif (ctype_digit($arg)) {
        $days = (int)$arg;
    }
}

if ($days < 7) {
    die("Retenção mínima: 7 dias.\n");
}

$cutoff = time() - $days * 86400;
$removed = 0;
$bytes = 0;

$iterator = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator(UPLOAD_DIR, FilesystemIterator::SKIP_DOTS),
    RecursiveIteratorIterator::CHILD_FIRST
);

foreach ($iterator as $item) {
    $path = $item->getPathname();
    if (basename($path)[0] === '.') {
        continue; // preserva .htaccess
    }
    if ($item->isFile() && $item->getMTime() < $cutoff) {
        $size = $item->getSize();
        echo ($apply ? 'REMOVENDO ' : '[simulação] removeria ') . substr($path, strlen(UPLOAD_DIR) + 1)
            . ' (' . formatFileSize($size) . ', ' . date('d/m/Y', $item->getMTime()) . ")\n";
        if ($apply && @unlink($path)) {
            $removed++;
            $bytes += $size;
        }
    } elseif ($item->isDir() && $apply) {
        @rmdir($path); // remove só se ficou vazia
    }
}

// miniaturas órfãs: a chave do cache tem o mtime, então versões antigas de um
// arquivo (e thumbs de arquivos já apagados) ficariam para sempre no disco
if (is_dir(THUMB_DIR)) {
    $thumbCutoff = time() - 30 * 86400;
    $thumbsRemovidas = 0;
    foreach (glob(THUMB_DIR . '/*.jpg') as $t) {
        if (@fileatime($t) < $thumbCutoff || @filemtime($t) < $thumbCutoff) {
            echo ($apply ? 'REMOVENDO thumb ' : '[simulação] removeria thumb ') . basename($t) . "\n";
            if ($apply && @unlink($t)) {
                $thumbsRemovidas++;
            }
        }
    }
    if ($thumbsRemovidas) {
        echo "Miniaturas removidas: $thumbsRemovidas\n";
    }
}

$summary = sprintf(
    "%s: %d arquivo(s), %s liberados (retenção %d dias)%s",
    $apply ? 'CLEANUP executado' : 'CLEANUP simulação',
    $removed,
    formatFileSize($bytes),
    $days,
    $apply ? '' : ' — use --apagar para aplicar'
);
echo $summary . "\n";
if ($apply) {
    appLog($summary);
}
