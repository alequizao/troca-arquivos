<?php
/*
 * Troca de Arquivos · Desenvolvido por Alequizao <alequizao.dev@gmail.com>
 * https://github.com/alequizao · © 2026 Alequizao. Todos os direitos reservados.
 */
/**
 * ALEQUIZAO-DRIVE — geração de miniaturas (GD).
 * Separado de thumb.php para poder ser testado pela linha de comando.
 */

/* ------------------------------------------------------------------ */

/**
 * Compara If-None-Match com o nosso ETag ignorando o prefixo W/ e o sufixo
 * "-gzip" que o mod_deflate do Apache acrescenta.
 */
function etagBate($enviado, $nosso)
{
    $limpar = function ($e) {
        $e = trim($e);
        $e = preg_replace('/^W\//i', '', $e);
        $e = trim($e, '"');
        return preg_replace('/-gzip$/i', '', $e);
    };
    $nosso = $limpar($nosso);
    foreach (explode(',', (string)$enviado) as $cand) {
        if ($limpar($cand) === $nosso) {
            return true;
        }
    }
    return false;
}

function gerarThumb($full, $cache, $ext, $lado)
{
    @ini_set('memory_limit', '384M');

    $info = @getimagesize($full);
    if (!$info || $info[0] < 1 || $info[1] < 1) {
        return false;
    }
    list($w, $h) = $info;

    $src = null;
    switch ($ext) {
        case 'jpg':
        case 'jpeg': $src = @imagecreatefromjpeg($full); break;
        case 'png':  $src = @imagecreatefrompng($full); break;
        case 'gif':  $src = @imagecreatefromgif($full); break;
        case 'webp': $src = function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($full) : null; break;
        case 'bmp':  $src = function_exists('imagecreatefrombmp') ? @imagecreatefrombmp($full) : null; break;
    }
    if (!$src) {
        return false;
    }

    // nunca amplia: imagem menor que o alvo é apenas recomprimida
    $escala = min(1, $lado / max($w, $h));
    $nw = max(1, (int)round($w * $escala));
    $nh = max(1, (int)round($h * $escala));

    $dst = imagecreatetruecolor($nw, $nh);
    // PNG/GIF com transparência viram JPEG: fundo branco em vez de preto
    $branco = imagecolorallocate($dst, 255, 255, 255);
    imagefilledrectangle($dst, 0, 0, $nw, $nh, $branco);
    imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
    imagedestroy($src);

    // JPEG com orientação EXIF é girado para não sair deitado na grade
    if ($ext === 'jpg' || $ext === 'jpeg') {
        $dst = aplicarOrientacao($dst, $full);
    }

    if (!is_dir(dirname($cache))) {
        @mkdir(dirname($cache), 0755, true);
    }
    $tmp = $cache . '.tmp' . getmypid();
    $ok = imagejpeg($dst, $tmp, 78);
    imagedestroy($dst);
    if (!$ok) {
        @unlink($tmp);
        return false;
    }
    return rename($tmp, $cache);
}

function aplicarOrientacao($img, $full)
{
    if (!function_exists('exif_read_data') || !function_exists('imagerotate')) {
        return $img;
    }
    $exif = @exif_read_data($full);
    if (!$exif || empty($exif['Orientation'])) {
        return $img;
    }
    switch ((int)$exif['Orientation']) {
        case 3: $r = @imagerotate($img, 180, 0); break;
        case 6: $r = @imagerotate($img, -90, 0); break;
        case 8: $r = @imagerotate($img, 90, 0); break;
        default: return $img;
    }
    if ($r) {
        imagedestroy($img);
        return $r;
    }
    return $img;
}
