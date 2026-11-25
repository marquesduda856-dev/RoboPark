<?php
/* init.php - ponto de partida de toda página (carrega logica/init.php). */

if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === 'init.php') { http_response_code(404); exit; }   // não é uma página

require_once __DIR__ . '/logica/init.php';
