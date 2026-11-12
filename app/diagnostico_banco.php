<?php
require __DIR__ . '/init.php';

if (!APP_DEBUG) { http_response_code(404); exit; }
header('Content-Type: text/plain; charset=utf-8');

unset($_SESSION['banco_falhou_ate'], $_SESSION['banco_migracao_retry'], $_SESSION['banco_versao']);

$c = configuracaoBanco();
echo "Tentando conectar com:\n";
echo "  host: {$c['host']}   porta: {$c['port']}   banco: {$c['database']}\n";
echo "  usuário: {$c['username']}   senha: " . ($c['password'] === '' ? '(vazia)' : str_repeat('*', mb_strlen($c['password']))) . "\n";
echo '  arquivo banco/config.local.php: ' . (is_file(__DIR__ . '/banco/config.local.php') ? 'existe' : 'NÃO existe') . "\n\n";

try {
    $pdo = database();
    echo 'Conexão OK. Banco: ' . $pdo->query('SELECT DATABASE()')->fetchColumn()
       . '  (MySQL ' . $pdo->query('SELECT VERSION()')->fetchColumn() . ")\n\n";
} catch (Throwable $e) {
    $codigo = (int)($e instanceof PDOException ? ($e->errorInfo[1] ?? 0) : 0);
    echo "FALHA NA CONEXÃO:\n" . $e->getMessage() . "\n\n";
    if ($codigo === 1045) {
        echo "→ Usuário ou senha incorretos. Ajuste 'username' e 'password' em app/banco/config.local.php.\n";
    } elseif ($codigo === 2002 || str_contains($e->getMessage(), 'No connection could be made') || str_contains($e->getMessage(), 'Connection refused')) {
        echo "→ Ninguém respondeu nesse host/porta. Confira se o container está rodando no Docker Desktop\n"
           . "  e se a porta do computador é a mesma de 'port' em config.local.php (você usa 3309).\n";
    } elseif ($codigo === 1044) {
        echo "→ Esse usuário não pode criar/usar o banco. Use o root ou crie o banco 'integrador' e dê permissão ao usuário.\n";
    } elseif (str_contains($e->getMessage(), 'could not find driver')) {
        echo "→ A extensão pdo_mysql está desligada no PHP. No php.ini do XAMPP, tire o ';' de 'extension=pdo_mysql' e reinicie o Apache.\n";
    }
    exit;
}

$GLOBALS['migracao_erros'] = [];
try {
    $ok = garantirBanco($pdo);
    echo $ok ? "Migração: OK (banco na versão " . BANCO_VERSAO . ").\n\n" : "Migração: terminou COM ERROS:\n";
    foreach ($GLOBALS['migracao_erros'] as $erro) echo "  - $erro\n";
    if (!$ok) echo "\n";
} catch (Throwable $e) {
    echo 'Migração: FALHOU — ' . $e->getMessage() . "\n\n";
}

$tabelas = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
echo 'Tabelas (' . count($tabelas) . "):\n";
foreach ($tabelas as $t) {
    $n = $pdo->query('SELECT COUNT(*) FROM `' . str_replace('`', '``', $t) . '`')->fetchColumn();
    echo "  - $t: $n linha(s)\n";
}
echo "\nSe tudo acima estiver certo, volte ao site e recarregue a página.\n";
