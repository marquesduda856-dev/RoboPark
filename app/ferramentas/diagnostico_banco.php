<?php
/* diagnostico_banco.php - testa a conexão e a migração do banco (só com APP_DEBUG ligado). */

require __DIR__ . '/../init.php';

if (!APP_DEBUG) { http_response_code(404); exit; }
header('Content-Type: text/plain; charset=utf-8');

// limpa a "memória de falha" da sessão, para o site tentar o banco de novo logo depois
unset($_SESSION['banco_falhou_ate'], $_SESSION['banco_migracao_retry'], $_SESSION['banco_versao']);

$c = configuracaoBanco();
echo "Perfil de banco em uso: {$c['perfil']}\n";
echo "Tentando conectar com:\n";
echo "  host: {$c['host']}   porta: {$c['port']}   banco: {$c['database']}\n";
echo "  usuário: {$c['username']}   senha: " . ($c['password'] === '' ? '(vazia)' : str_repeat('*', mb_strlen($c['password']))) . "\n";
echo '  arquivo banco/config.local.php: ' . (is_file(__DIR__ . '/../banco/config.local.php') ? 'existe' : 'NÃO existe (vale o perfil docker)') . "\n\n";

echo "Bancos deste computador (troque em app/banco/config.local.php → 'perfil'):\n";
foreach (statusDosPerfis() as $nome => $st) {
    $p = $st['config'];
    echo '  ' . ($st['ativo'] ? '→' : ' ') . ' ' . str_pad($nome, 7) . ' ' . $p['host'] . ':' . $p['port']
       . '  usuário ' . $p['username'] . ', senha ' . ($p['password'] === '' ? '(vazia)' : '***')
       . '  — ' . ($st['responde'] ? 'respondendo' : 'NINGUÉM respondendo nessa porta') . "\n";
}
echo "\n";

try {
    $pdo = database();
    echo 'Conexão OK. Banco: ' . $pdo->query('SELECT DATABASE()')->fetchColumn()
       . '  (MySQL ' . $pdo->query('SELECT VERSION()')->fetchColumn() . ")\n\n";
} catch (Throwable $e) {
    $codigo = (int)($e instanceof PDOException ? ($e->errorInfo[1] ?? 0) : 0);
    echo "FALHA NA CONEXÃO:\n" . $e->getMessage() . "\n\n";
    if ($codigo === 1045) {
        echo "→ Usuário ou senha incorretos para o perfil '{$c['perfil']}'. O 'mysql' é root sem senha (porta 3306); o 'docker' é integrador/Senai123 (porta 3309).\n"
           . "  Confira se o 'perfil' de app/banco/config.local.php é o do banco que você está rodando.\n";
    } elseif ($codigo === 2002 || str_contains($e->getMessage(), 'No connection could be made') || str_contains($e->getMessage(), 'Connection refused')) {
        echo "→ Ninguém respondeu nesse host/porta. Perfil 'mysql': ligue o MySQL do XAMPP (porta 3306).\n"
           . "  Perfil 'docker': suba o container (docker compose up -d); o PC enxerga o banco na porta 3309.\n"
           . "  Se o outro perfil da lista acima está \"respondendo\", troque o 'perfil' em app/banco/config.local.php.\n";
    } elseif ($codigo === 1044) {
        echo "→ Esse usuário não pode criar/usar o banco. Use o root ou crie o banco 'integrador' e dê permissão ao usuário.\n";
    } elseif (str_contains($e->getMessage(), 'could not find driver')) {
        echo "→ A extensão pdo_mysql está desligada no PHP. No php.ini do XAMPP, tire o ';' de 'extension=pdo_mysql' e reinicie o Apache.\n";
    }
    exit;
}

// roda a migração (cria tabelas e dados iniciais) e mostra o resultado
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
