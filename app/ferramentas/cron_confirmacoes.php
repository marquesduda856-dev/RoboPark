<?php
/* cron_confirmacoes.php - rotina agendada: lembretes, cancelamento automático e avisos de aula. */

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }   // só pela linha de comando

require __DIR__ . '/../logica/agenda_dados.php';   // carrega o banco e já executa processarConfirmacoes()
processarConfirmacoes();
echo date('Y-m-d H:i:s') . " — confirmações processadas\n";
