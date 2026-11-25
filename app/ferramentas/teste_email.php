<?php
/* teste_email.php - testa o envio de e-mail pela linha de comando. */

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

require __DIR__ . '/../logica/email.php';

$para = $argv[1] ?? '';
if (filter_var($para, FILTER_VALIDATE_EMAIL) === false) {
    fwrite(STDERR, "Uso: php ferramentas/teste_email.php destinatario@gmail.com\n");
    exit(1);
}

$c = configEmail();
echo "Servidor : {$c['host']}:{$c['porta']} (" . ($c['cripto'] ?: 'sem criptografia') . ")\n";
echo "Conta    : " . ($c['usuario'] ?: '(não configurada)') . "\n";
echo "Senha    : " . ($c['senha'] !== '' ? str_repeat('•', 4) . ' (' . strlen($c['senha']) . ' caracteres)' : '(não configurada)') . "\n";
echo "Remetente: {$c['de_nome']} <{$c['de']}>\n\n";

$ok = enviarEmail($para, '', 'LabSchedule — teste de e-mail', "Se você recebeu esta mensagem, o envio de e-mail do LabSchedule está funcionando.\n",
    '<p>Se você recebeu esta mensagem, o envio de e-mail do <strong>LabSchedule</strong> está funcionando. ✅</p>');

if ($ok) {
    echo "OK: o servidor aceitou a mensagem para $para. Confira a caixa de entrada (e o spam).\n";
    exit(0);
}
echo "FALHOU: " . ultimoErroEmail() . "\n";
exit(1);
