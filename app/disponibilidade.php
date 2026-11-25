<?php
/* disponibilidade.php - cartão "horários disponíveis" do login. */

require __DIR__ . '/init.php';
require_once __DIR__ . '/logica/disponibilidade.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
echo json_encode(['html' => renderDisponibilidade(resumoDisponibilidade())], JSON_UNESCAPED_UNICODE);
