<?php
/* logout.php - encerra a sessão e volta para o login. */

require __DIR__ . '/init.php';
require_once __DIR__ . '/logica/plantao.php';

// quem sai (ou perde a sessão) não fica de plantão
if (ehTecnico() && (int)($_SESSION['uid'] ?? 0) > 0) {
    try { encerrarPlantao((int)$_SESSION['uid']); } catch (Throwable $e) { error_log('LabSchedule logout/plantão: ' . $e->getMessage()); }
}

$_SESSION = [];
session_destroy();
header('Location: login.php');
exit;