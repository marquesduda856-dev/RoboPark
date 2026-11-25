<?php
/* diario_dados.php - diário público: gravar, listar, categorias e visão pública. */

require_once __DIR__ . '/init.php';
require_once __DIR__ . '/reservas_banco.php';

/* gravar e listar */
// conexão com a tabela do diário pronta; null se o banco não respondeu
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
            turma VARCHAR(40) NULL,
            usuario_alvo INT UNSIGNED NULL,
            KEY idx_quando (quando)
        )");
        foreach (['turma' => 'VARCHAR(40) NULL', 'usuario_alvo' => 'INT UNSIGNED NULL'] as $coluna => $def) {   // bancos antigos
            $tem = $pdo->prepare('SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = \'diario\' AND COLUMN_NAME = ?');
            $tem->execute([$coluna]);
            if ((int)$tem->fetchColumn() === 0) $pdo->exec("ALTER TABLE diario ADD COLUMN `$coluna` $def");
        }
        $_SESSION['diario_tabela_ok'] = true;
        return $pdo;
    } catch (Throwable $e) {
        error_log('LabSchedule diário: ' . $e->getMessage());
        return null;
    }
}

// grava uma linha no diário ($turma e $alvoId definem quem enxerga a linha)
function registrarDiario(string $texto, ?string $autor = null, ?string $autorNome = null, ?string $turma = null, ?int $alvoId = null): bool
{
    $pdo = bancoDiario();
    if (!$pdo) return false;

    $autor     = $autor     ?? ($_SESSION['perfil'] ?? 'Sistema');
    $autorNome = $autorNome ?? ($autor === 'Sistema' ? '' : usuarioNome());

    try {
        $st = $pdo->prepare('INSERT INTO diario (quando, texto, autor, autor_nome, turma, usuario_alvo) VALUES (?, ?, ?, ?, ?, ?)');
        $st->execute([
            date('Y-m-d H:i:s'),
            mb_substr($texto, 0, 255),
            mb_substr($autor, 0, 20),
            mb_substr($autorNome, 0, 120),
            $turma !== null && $turma !== '' ? mb_substr($turma, 0, 40) : null,
            $alvoId !== null && $alvoId > 0 ? $alvoId : null,
        ]);
        return true;
    } catch (Throwable $e) {
        error_log('LabSchedule diário: ' . $e->getMessage());
        return false;
    }
}

// últimas linhas do diário, da mais nova para a mais antiga
function listarDiario(int $limite = 100): array
{
    $pdo = bancoDiario();
    if (!$pdo) return [];

    try {
        $limite = max(1, min($limite, 500));   // número inteiro e limitado, seguro para o SQL
        return $pdo->query("SELECT quando, texto, autor, autor_nome, turma, usuario_alvo FROM diario ORDER BY quando DESC, id DESC LIMIT {$limite}")->fetchAll();
    } catch (Throwable $e) {
        error_log('LabSchedule diário: ' . $e->getMessage());
        return [];
    }
}

/* categorias e visão pública do diário */

// categorias do filtro do diário (só o técnico usa o menu)
const CATEGORIAS_DIARIO = [
    'todos'        => 'Todos',
    'acessos'      => 'Acessos',
    'agendamentos' => 'Agendamentos',
    'checkin'      => 'Check-in / out',
    'suporte'      => 'Suporte',
    'plantoes'     => 'Plantões',
    'equipamentos' => 'Equipamentos',
    'bloqueios'    => 'Bloqueios',
    'contas'       => 'Contas',
];

// categoria de uma linha do diário ('acessos', 'agendamentos', ... ou 'outros')
function categoriaDiario(array $ev): string
{
    $t = (string)$ev['texto'];
    $comeca = fn (string ...$prefixos): bool => array_reduce($prefixos, fn ($ok, $p) => $ok || mb_strpos($t, $p) === 0, false);

    if ($t === 'Entrou no painel.')                                                       return 'acessos';
    if ($comeca('Iniciou o plantão', 'Encerrou o plantão', 'Plantão de '))                return 'plantoes';
    if ($comeca('Check-in feito', 'Check-out feito'))                                     return 'checkin';
    if ($comeca('Pediu suporte técnico', 'Técnico chamado', 'Divergência resolvida'))     return 'suporte';
    if ($comeca('Equipamento ', 'Problema relatado'))                                     return 'equipamentos';
    if ($comeca('Laboratório bloqueado', 'Laboratório liberado'))                         return 'bloqueios';
    if ($comeca('Nova conta', 'Conta ', 'Pedido de exclusão', 'Pedido de ajuda para entrar', 'Pedido de suporte da tela de login', 'Turma de ')) return 'contas';
    if ($comeca('Novo agendamento', 'Agendamento ', 'Período liberado', 'Horário alterado', 'Turma alterada')
        || $comeca('Lembrete enviado')
        || mb_strpos($t, 'ficou sem check-in') !== false)                                 return 'agendamentos';
    return 'outros';
}

// quem está olhando o diário (perfil, id e turma da sessão)
function leitorDiario(): array
{
    return [
        'perfil' => perfilAtual(),
        'uid'    => (int)($_SESSION['uid'] ?? 0),
        'turma'  => trim((string)($_SESSION['turma'] ?? '')),
    ];
}

// turma de um check-in/out (coluna ou, em linhas antigas, o texto)
function turmaDaLinhaDiario(array $ev): string
{
    if (!empty($ev['turma'])) return (string)$ev['turma'];
    return preg_match('/^Check-(?:in|out) feito(?: pelo técnico)?: (.+?) (?:no|saiu do) /u', (string)$ev['texto'], $m) ? $m[1] : '';
}

function eventoPublicoDiario(array $ev, ?array $leitor = null): bool
{
    // público (termos, item 8), mesmo se feito por técnico ou sistema; alguns registros só para quem é envolvido
    $leitor ??= leitorDiario();
    $perfil = (string)$leitor['perfil'];
    $texto  = (string)$ev['texto'];
    $cat    = categoriaDiario($ev);

    if (mb_strpos($texto, 'Lembrete enviado') === 0) {
        if ($perfil === 'Técnico') return true;
        if ($perfil !== 'Professor' || (int)$leitor['uid'] <= 0) return false;
        if (!empty($ev['usuario_alvo'])) return (int)$ev['usuario_alvo'] === (int)$leitor['uid'];
        return mb_strpos($texto, 'Lembrete enviado a ' . usuarioNome() . ':') === 0;   // linhas antigas, sem destinatário gravado
    }
    if (mb_strpos($texto, 'ficou sem check-in') !== false) return in_array($perfil, ['Professor', 'Técnico'], true);
    if ($cat === 'checkin' && $perfil === 'Aluno') {
        $turmaEvento = turmaDaLinhaDiario($ev);
        return $turmaEvento !== '' && $leitor['turma'] !== '' && mb_strtolower($turmaEvento) === mb_strtolower($leitor['turma']);
    }

    if (in_array($cat, ['acessos', 'plantoes', 'agendamentos', 'checkin', 'bloqueios'], true)) return true;
    return mb_strpos($texto, 'Pediu suporte técnico') === 0;   // só o assunto, nunca a descrição
}

function listarDiarioVisivel(bool $completo, string $categoria = 'todos', int $limite = 100): array
{
    $linhas = listarDiario(500);   // busca uma janela maior para o filtro ainda achar $limite linhas
    $saida  = [];
    $leitor = leitorDiario();
    foreach ($linhas as $ev) {
        if ($completo) {
            if ($categoria !== 'todos' && categoriaDiario($ev) !== $categoria) continue;
        } elseif (!eventoPublicoDiario($ev, $leitor)) {
            continue;
        }
        $saida[] = $ev;
        if (count($saida) >= $limite) break;
    }
    return $saida;
}
