<?php
/* foto.php - entrega a foto de perfil guardada no banco. */

require __DIR__ . '/init.php';
require_once __DIR__ . '/logica/fotos_semente.php';

if (!usuarioLogado()) {
    http_response_code(403);
    exit;
}
$id = (int)($_GET['id'] ?? 0);
session_write_close();   // libera a sessão: várias fotos carregam em paralelo na mesma página

try {
    if ($id > 0) garantirFotoNoBanco($id);   // técnico com a imagem ausente neste PC: devolve a foto de origem
    $st = database()->prepare('SELECT tipo, dados FROM usuario_fotos WHERE usuario_id = ?');
    $st->execute([$id]);
    $foto = $id > 0 ? $st->fetch() : false;
} catch (Throwable $e) {
    error_log('LabSchedule foto: ' . $e->getMessage());
    $foto = false;
}
if (!$foto && $id > 0) $foto = fotoSementeDoUsuario($id) ?: false;   // banco sem a imagem (ou sem a tabela): entrega a foto de origem direto do arquivo
if (!$foto || !in_array($foto['tipo'], ['image/jpeg', 'image/png', 'image/webp'], true)) {
    http_response_code(404);
    exit;
}

header('Content-Type: ' . $foto['tipo']);
header('Content-Length: ' . strlen($foto['dados']));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, max-age=604800');
echo $foto['dados'];
