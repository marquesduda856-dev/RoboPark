<?php

declare(strict_types=1);

/* database.php - conexão PDO com o MySQL (perfil mysql ou docker). */

/* configuração */
const PERFIS_BANCO = [
    'mysql'  => ['host' => '127.0.0.1', 'port' => '3306', 'database' => 'integrador', 'username' => 'root',       'password' => ''],
    'docker' => ['host' => '127.0.0.1', 'port' => '3309', 'database' => 'integrador', 'username' => 'integrador', 'password' => 'Senai123'],
];

// os perfis já com os ajustes do config.local.php
function perfisDoBanco(): array
{
    $local = is_file(__DIR__ . '/config.local.php') ? (require __DIR__ . '/config.local.php') : [];
    $perfis = PERFIS_BANCO;
    foreach ((array)($local['perfis'] ?? []) as $nome => $valores) {
        if (isset($perfis[$nome]) && is_array($valores)) $perfis[$nome] = array_merge($perfis[$nome], $valores);
    }
    return $perfis;
}

// configuração em uso (sem abrir conexão), com 'perfil' dizendo de onde ela veio
function configuracaoBanco(): array
{
    $local = is_file(__DIR__ . '/config.local.php') ? (require __DIR__ . '/config.local.php') : [];
    $env   = fn (string $nome): string => (string)(getenv($nome) ?: '');

    if ($env('DB_HOST') !== '') {
        return [
            'perfil'   => 'docker (dentro do container)',
            'host'     => $env('DB_HOST'),
            'port'     => $env('DB_PORT') ?: '3306',
            'database' => $env('DB_DATABASE') ?: 'integrador',
            'username' => $env('DB_USERNAME') ?: 'integrador',
            'password' => $env('DB_PASSWORD'),
        ];
    }

    // fora do Docker: perfil escolhido (DB_PERFIL > config.local.php > docker)
    $perfis = perfisDoBanco();
    $nome   = strtolower($env('DB_PERFIL') ?: (string)($local['perfil'] ?? ''));
    if (!isset($perfis[$nome])) {
        $base = isset($local['host']) ? array_merge($perfis['docker'], array_intersect_key($local, $perfis['docker'])) : $perfis['docker'];
        $nome = isset($local['host']) ? 'config.local.php (formato antigo)' : 'docker';
    } else {
        $base = $perfis[$nome];
    }

    return [
        'perfil'   => $nome,
        'host'     => $base['host'],
        'port'     => $env('DB_PORT')        ?: $base['port'],
        'database' => $env('DB_DATABASE')    ?: $base['database'],
        'username' => $env('DB_USERNAME')    ?: $base['username'],
        'password' => $env('DB_PASSWORD') !== '' ? $env('DB_PASSWORD') : $base['password'],
    ];
}

// chave curta do banco em uso ("127.0.0.1:3306/integrador")
function chaveDoBanco(): string
{
    $c = configuracaoBanco();
    return $c['host'] . ':' . $c['port'] . '/' . $c['database'];
}

// para o diagnóstico
function statusDosPerfis(): array
{
    $atual = configuracaoBanco();
    $lista = [];
    foreach (perfisDoBanco() as $nome => $p) {
        $socket = @fsockopen($p['host'], (int)$p['port'], $codigo, $mensagem, 1.0);
        if ($socket) fclose($socket);
        $lista[$nome] = [
            'config'   => $p,
            'ativo'    => $atual['perfil'] === $nome,
            'responde' => (bool)$socket,
        ];
    }
    return $lista;
}

/* conexão */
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
        PDO::ATTR_TIMEOUT => 2,   // não deixa a página esperando se o banco não responder
    ];
    $dsn = "mysql:host={$c['host']};port={$c['port']};dbname={$c['database']};charset=utf8mb4";

    try {
        $connection = new PDO($dsn, $c['username'], $c['password'], $opcoes);
    } catch (PDOException $e) {
        // 1049 = "Unknown database": conecta sem escolher o banco, cria e tenta de novo
        if ((int)($e->errorInfo[1] ?? 0) !== 1049 || !preg_match('/^[A-Za-z0-9_]+$/', $c['database'])) {
            throw $e;
        }
        $semBanco = new PDO("mysql:host={$c['host']};port={$c['port']};charset=utf8mb4", $c['username'], $c['password'], $opcoes);
        $semBanco->exec("CREATE DATABASE IF NOT EXISTS `{$c['database']}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $connection = new PDO($dsn, $c['username'], $c['password'], $opcoes);
    }

    return $connection;
}
