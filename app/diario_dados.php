<?php
require_once __DIR__ . '/init.php';
require_once __DIR__ . '/reservas.php';

function bancoDiario(): ?PDO
{
    $pdo = bancoReservas();
    if (!$pdo) return null;
    if (!empty($_SESSION['diario_tabela_ok'])) return $pdo;

    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS diario (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            quando DATETIME NOT NULL,
            texto VARCHAR(255) NOT NULL,
            autor VARCHAR(20) NOT NULL,
            autor_nome VARCHAR(120) NOT NULL DEFAULT '',
            KEY idx_quando (quando)
        )");
        $_SESSION['diario_tabela_ok'] = true;
        return $pdo;
    } catch (Throwable $e) {
        error_log('LabSchedule diário: ' . $e->getMessage());
        return null;
    }
}

function registrarDiario(string $texto, ?string $autor = null, ?string $autorNome = null): bool
{
    $pdo = bancoDiario();
    if (!$pdo) return false;

    $autor     = $autor     ?? ($_SESSION['perfil'] ?? 'Sistema');
    $autorNome = $autorNome ?? ($autor === 'Sistema' ? '' : usuarioNome());

    try {
        $st = $pdo->prepare('INSERT INTO diario (quando, texto, autor, autor_nome) VALUES (?, ?, ?, ?)');
        $st->execute([
            date('Y-m-d H:i:s'),
            mb_substr($texto, 0, 255),
            mb_substr($autor, 0, 20),
            mb_substr($autorNome, 0, 120),
        ]);
        return true;
    } catch (Throwable $e) {
        error_log('LabSchedule diário: ' . $e->getMessage());
        return false;
    }
}

function listarDiario(int $limite = 100): array
{
    $pdo = bancoDiario();
    if (!$pdo) return [];

    try {
        $limite = max(1, min($limite, 500));
        return $pdo->query("SELECT quando, texto, autor FROM diario ORDER BY quando DESC, id DESC LIMIT {$limite}")->fetchAll();
    } catch (Throwable $e) {
        error_log('LabSchedule diário: ' . $e->getMessage());
        return [];
    }
}