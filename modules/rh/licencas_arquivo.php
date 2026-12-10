<?php
/**
 * Download autorizado de arquivo comprobatório de licença profissional.
 */
require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/rh_licencas.php';

verificar_sessao();
rhLicencaGarantirTabela($pdo);

$id = trim((string)($_GET['id'] ?? ''));
if ($id === '') {
    http_response_code(400);
    exit('Documento não informado.');
}

$stmt = $pdo->prepare("SELECT usuario_id, arquivo_path FROM rh_licencas WHERE id = :id LIMIT 1");
$stmt->execute([':id' => $id]);
$lic = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$lic || empty($lic['arquivo_path'])) {
    http_response_code(404);
    exit('Arquivo não encontrado.');
}

if (!rhLicencaPodeVerUsuario($pdo, (string)$lic['usuario_id'])) {
    http_response_code(403);
    exit('Acesso negado.');
}

$caminhoReal = realpath(BASE_PATH . '/' . ltrim($lic['arquivo_path'], '/'));
$dirBasePermitido = realpath(BASE_PATH . '/storage/private/rh_licencas');
if (!$caminhoReal || !$dirBasePermitido || strpos($caminhoReal, $dirBasePermitido) !== 0 || !is_file($caminhoReal)) {
    http_response_code(404);
    exit('Arquivo indisponível.');
}

$mime = mime_content_type($caminhoReal) ?: 'application/octet-stream';
header('Content-Type: ' . $mime);
header('Content-Disposition: inline; filename="' . basename($caminhoReal) . '"');
header('Content-Length: ' . filesize($caminhoReal));
header('X-Content-Type-Options: nosniff');
readfile($caminhoReal);
exit;
