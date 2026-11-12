<?php

declare(strict_types=1);

function configuracaoBanco(): array
{
    $local = is_file(__DIR__ . '/config.local.php') ? (require __DIR__ . '/config.local.php') : [];
    $noDocker = getenv('DB_HOST') !== false && getenv('DB_HOST') !== '';

    return [
        'host'     => getenv('DB_HOST') ?: ($local['host'] ?? '127.0.0.1'),
        'port'     => getenv('DB_PORT') ?: ($local['port'] ?? ($noDocker ? '3306' : '3309')),
        'database' => getenv('DB_DATABASE') ?: ($local['database'] ?? 'integrador'),
        'username' => getenv('DB_USERNAME') ?: ($local['username'] ?? 'integrador'),
        'password' => getenv('DB_PASSWORD') ?: ($local['password'] ?? 'Senai123'),
    ];
}

function database(): PDO
{
    static $connection = null;

    if ($connection instanceof PDO) {
        return $connection;
    }

    $c = configuracaoBanco();
    $opcoes = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_TIMEOUT => 2,
    ];
    $dsn = "mysql:host={$c['host']};port={$c['port']};dbname={$c['database']};charset=utf8mb4";

    try {
        $connection = new PDO($dsn, $c['username'], $c['password'], $opcoes);
    } catch (PDOException $e) {
        if ((int)($e->errorInfo[1] ?? 0) !== 1049 || !preg_match('/^[A-Za-z0-9_]+$/', $c['database'])) {
            throw $e;
        }
        $semBanco = new PDO("mysql:host={$c['host']};port={$c['port']};charset=utf8mb4", $c['username'], $c['password'], $opcoes);
        $semBanco->exec("CREATE DATABASE IF NOT EXISTS `{$c['database']}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $connection = new PDO($dsn, $c['username'], $c['password'], $opcoes);
    }

    return $connection;
}
