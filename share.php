<?php
/*
 * Troca de Arquivos · Desenvolvido por Alequizao <alequizao.dev@gmail.com>
 * https://github.com/alequizao · © 2026 Alequizao. Todos os direitos reservados.
 */
/**
 * ALEQUIZAO-DRIVE — download público via link compartilhado com expiração
 * ?t=<token>
 */

require_once __DIR__ . '/config.php';

$token = isset($_GET['t']) ? (string)$_GET['t'] : '';

if (!preg_match('/^[a-f0-9]{40}$/', $token)) {
    fail('Link inválido.');
}

$shares = readJsonFile(SHARES_FILE, []);

if (!isset($shares[$token])) {
    fail('Link inválido ou revogado.');
}

$share = $shares[$token];

if ($share['expires'] <= time()) {
    // purga o expirado
    unset($shares[$token]);
    writeJsonFile(SHARES_FILE, $shares);
    fail('Este link expirou.');
}

$full = safePath($share['file']);
if ($full === null || !is_file($full)) {
    fail('O arquivo não está mais disponível.');
}

appLog('SHARE download: ' . $share['file']);

$name = basename($full);
$size = filesize($full);
$mime = 'application/octet-stream';
if (function_exists('mime_content_type')) {
    $detected = @mime_content_type($full);
    if ($detected && !preg_match('#^(text/html|application/(x-)?javascript|image/svg)#i', $detected)) {
        $mime = $detected;
    }
}

header('Content-Type: ' . $mime);
header('Content-Length: ' . $size);
header("Content-Disposition: attachment; filename=\"" . rawurlencode($name) . "\"; filename*=UTF-8''" . rawurlencode($name));
header('X-Content-Type-Options: nosniff');
readfile($full);
exit;

function fail($message) {
    http_response_code(410);
    header('Content-Type: text/html; charset=utf-8');
    $msg = htmlspecialchars($message, ENT_QUOTES, 'UTF-8');
    echo "<!DOCTYPE html><html lang='pt-BR'><head><meta charset='utf-8'><meta name='viewport' content='width=device-width,initial-scale=1'><title>" . APP_NAME . "</title></head>";
    echo "<body style='font-family:system-ui,sans-serif;display:flex;align-items:center;justify-content:center;min-height:100vh;background:#f3f4f6;margin:0'>";
    echo "<div style='background:#fff;padding:40px;border-radius:12px;box-shadow:0 4px 12px rgba(0,0,0,.08);text-align:center;max-width:400px'>";
    echo "<div style='font-size:48px'>🔗</div><h1 style='font-size:20px;color:#1f2937'>" . APP_NAME . "</h1>";
    echo "<p style='color:#6b7280'>$msg</p></div></body></html>";
    exit;
}
