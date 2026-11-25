<?php
/**
 * config.local.php — qual banco ESTE computador usa. Copie este modelo para app/banco/config.local.php
 * (esse arquivo não vai para o Git nem para o outro PC: cada computador tem o seu).
 *
 * Escolha UMA linha em 'perfil':
 *
 *   'mysql'  → MySQL do próprio PC (XAMPP)       127.0.0.1 : 3306 · usuário root · SEM senha
 *   'docker' → banco do Docker (container "db")  127.0.0.1 : 3309 · usuário integrador · senha Senai123
 *              (precisa do Docker rodando: docker compose up -d; a porta 3309 vem do compose.override.yaml)
 *
 * Trocou de perfil? Abra app/ferramentas/diagnostico_banco.php uma vez: ele confere a conexão e cria/atualiza as tabelas no banco novo.
 *
 * Se um dos bancos usar outra senha/porta, ajuste em 'perfis' abaixo (só o que mudar).
 * Dentro do container Docker este arquivo é ignorado: o compose define DB_HOST, DB_PORT, DB_USERNAME e DB_PASSWORD.
 */
return [
    'perfil' => 'mysql',   // ← troque para 'docker' quando quiser usar o banco do Docker

    'perfis' => [
        'mysql' => [
            'host' => '127.0.0.1', 'port' => '3306', 'database' => 'integrador',
            'username' => 'root', 'password' => '',
        ],
        'docker' => [
            'host' => '127.0.0.1', 'port' => '3309', 'database' => 'integrador',
            'username' => 'integrador', 'password' => 'Senai123',   // a mesma DB_PASSWORD do .env
        ],
    ],
];
