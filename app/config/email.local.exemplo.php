<?php
/**
 * Configuração de e-mail SÓ deste computador (XAMPP etc.).
 * Copie este arquivo para config/email.local.php e preencha. O arquivo copiado NÃO vai para o Git.
 * No Docker/Coolify use as variáveis de ambiente MAIL_* no lugar (veja o README).
 */
return [
    'host'       => 'smtp.gmail.com',
    'port'       => 587,
    'encryption' => 'tls',
    'username'   => 'sua.conta.remetente@gmail.com',
    'password'   => 'abcd efgh ijkl mnop',   // SENHA DE APP de 16 letras (não é a senha normal do Gmail)
    'from_name'  => 'LabSchedule',
];
