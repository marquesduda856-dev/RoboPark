<?php
/* notificacoes_dados.php - notificações do sino, pedidos de suporte e ajuda ao professor. */

require_once __DIR__ . '/reservas_banco.php';
require_once __DIR__ . '/turmas.php';

// ícone de cada tipo de aviso no painel do sino
const ICONES_NOTIFICACAO = [
    'suporte'     => '🛠️',
    'ajuda'       => '💬',
    'equipamento' => '⚙️',
    'agendamento' => '📅',
    'aula'        => '🎓',
    'divergencia' => '⚠️',
    'atencao'     => '🚨',
    'advertencia' => '⛔',
    'conta'       => '🔒',
    'sistema'     => '🔔',
];

// assuntos aceitos no pedido de suporte (mesma lista do formulário da Ajuda)
const ASSUNTO_MAIS_ALUNOS = 'Mais de 32 alunos';   // pedido de turma acima da capacidade do laboratório (32)

const ASSUNTOS_SUPORTE = [
    'Problema com o site',
    'Problema com agendamento',
    'Problema com equipamento',
    'Problema com computador',
    ASSUNTO_MAIS_ALUNOS,
    'Outro',
];

const DICAS_SUPORTE = [
    'Problema com o site'        => 'Diga em qual página aconteceu, o que você clicou e a mensagem de erro (se apareceu alguma). Ajuda também informar o navegador, como Chrome ou Edge.',
    'Problema com agendamento'   => 'Informe o laboratório, a data, o período e a turma do agendamento.',
    'Problema com equipamento'   => 'Informe o laboratório e o nome ou código (patrimônio) do equipamento. Professores também podem relatar direto na página Equip.',
    'Problema com computador'    => 'Informe o laboratório, o número do computador ou da bancada e o que acontece (não liga, trava, sem internet...).',
    ASSUNTO_MAIS_ALUNOS          => 'Informe a quantidade de alunos e explique por que a turma precisa passar de 32: cada laboratório comporta até 32 alunos, então os técnicos precisam entender o motivo antes de liberar.',
    'Outro'                      => 'Explique com o máximo de detalhe o que você precisa, para o técnico entender sem precisar perguntar.',
];

/* criar notificações */

// cria uma notificação para um usuário
function notificar(int $usuarioId, string $tipo, string $titulo, string $mensagem, ?string $link = null, ?string $chave = null): bool
{
    $pdo = bancoReservas();
    if (!$pdo || $usuarioId <= 0) return false;
    try {
        $st = $pdo->prepare('INSERT IGNORE INTO notificacoes (usuario_id, tipo, titulo, mensagem, link, chave) VALUES (?,?,?,?,?,?)');
        $st->execute([
            $usuarioId,
            mb_substr($tipo, 0, 30),
            mb_substr($titulo, 0, 120),
            mb_substr($mensagem, 0, 500),
            $link,
            $chave !== null ? mb_substr($chave, 0, 80) : null,
        ]);
        return $st->rowCount() === 1;
    } catch (Throwable $e) {
        error_log('LabSchedule notificar: ' . $e->getMessage());
        return false;
    }
}

// ids dos usuários de um perfil
function idsPorPerfil(string $perfil): array
{
    $pdo = bancoReservas();
    if (!$pdo) return [];
    try {
        $st = $pdo->prepare('SELECT id FROM usuarios WHERE perfil = ?');
        $st->execute([$perfil]);
        return array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
    } catch (Throwable $e) {
        error_log('LabSchedule idsPorPerfil: ' . $e->getMessage());
        return [];
    }
}

function notificarPerfil(string $perfil, string $tipo, string $titulo, string $mensagem, ?string $link = null, ?string $chave = null, ?int $exceto = null): int
{
    $enviadas = 0;
    foreach (idsPorPerfil($perfil) as $id) {
        if ($exceto !== null && $id === $exceto) continue;
        if (notificar($id, $tipo, $titulo, $mensagem, $link, $chave)) $enviadas++;
    }
    return $enviadas;
}

function notificarTurma(string $codigoTurma, string $tipo, string $titulo, string $mensagem, ?string $link = null, ?string $chave = null): int
{
    $pdo = bancoReservas();
    $codigoTurma = trim($codigoTurma);
    if (!$pdo || $codigoTurma === '') return 0;
    try {
        $st = $pdo->prepare("SELECT u.id FROM usuarios u JOIN turmas t ON t.id = u.turma_id WHERE t.codigo_turma = ? AND u.perfil = 'Aluno'");
        $st->execute([$codigoTurma]);
        $enviadas = 0;
        foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $id) {
            if (notificar((int)$id, $tipo, $titulo, $mensagem, $link, $chave)) $enviadas++;
        }
        return $enviadas;
    } catch (Throwable $e) {
        error_log('LabSchedule notificarTurma: ' . $e->getMessage());
        return 0;
    }
}

/* textos auxiliares */

// nome do laboratório pelo slug (com cache); se não achar, devolve o próprio slug
function nomeLabPorSlug(string $slug): string
{
    static $cache = [];
    if (isset($cache[$slug])) return $cache[$slug];
    $pdo = bancoReservas();
    $nome = $slug;
    if ($pdo) {
        try {
            $st = $pdo->prepare('SELECT nome FROM laboratorios WHERE slug = ?');
            $st->execute([$slug]);
            $nome = (string)($st->fetchColumn() ?: $slug);
        } catch (Throwable $e) {
            error_log('LabSchedule nomeLabPorSlug: ' . $e->getMessage());
        }
    }
    return $cache[$slug] = $nome;
}

// "seg 09/11 · manhã (7:45–11:00)"
function quandoReserva(string $data, string $periodo): string
{
    $dias = ['dom', 'seg', 'ter', 'qua', 'qui', 'sex', 'sáb'];
    $ts = strtotime($data);
    $nome = mb_strtolower(PERIODOS[$periodo]['rotulo'] ?? $periodo);
    return $dias[(int)date('w', $ts)] . ' ' . date('d/m', $ts) . ' · ' . $nome . ' (' . horarioDoPeriodo($periodo) . ')';
}

// endereço da Agenda já no laboratório e no dia certos
function linkAgenda(string $labSlug, string $data): string
{
    return 'agenda.php?lab=' . rawurlencode($labSlug) . '&data=' . rawurlencode($data);
}

// "agora", "há 5 min", "hoje 14:05", "ontem 14:05" ou "12/11 14:05"
function tempoRelativo(string $quando, ?int $agoraTs = null): string
{
    $agoraTs ??= time();
    $ts = strtotime($quando);
    if (!$ts) return '';
    $dif = $agoraTs - $ts;
    if ($dif < 60)   return 'agora';
    if ($dif < 3600) return 'há ' . (int)floor($dif / 60) . ' min';
    $hora = date('H:i', $ts);
    if (date('Y-m-d', $ts) === date('Y-m-d', $agoraTs)) return 'hoje ' . $hora;
    if (date('Y-m-d', $ts) === date('Y-m-d', $agoraTs - 86400)) return 'ontem ' . $hora;
    return date('d/m', $ts) . ' ' . $hora;
}

/* ler e marcar como lida */

const SQL_SEM_AVISOS_RESOLVIDOS = " AND NOT EXISTS (
        SELECT 1 FROM chamados_suporte c
        WHERE c.status = 'Resolvido'
          AND n.chave IN (CONCAT('chamado-novo:', c.id), CONCAT('chamado-enviado:', c.id), CONCAT('chamado-assumido:', c.id), CONCAT('chamado-resolvido:', c.id)))
    AND NOT EXISTS (
        SELECT 1 FROM problemas_equipamento p
        WHERE p.status = 'Resolvido'
          AND n.chave IN (CONCAT('equip-problema:', p.id), CONCAT('equip-enviado:', p.id)))";

// notificações de um usuário, da mais nova para a mais antiga
function notificacoesDoUsuario(int $uid, int $limite = 30, string $situacao = 'todas'): array
{
    $pdo = bancoReservas();
    if (!$pdo || $uid <= 0) return [];
    $filtro = match ($situacao) {
        'nao_lidas' => ' AND n.lida_em IS NULL',
        'lidas'     => ' AND n.lida_em IS NOT NULL',
        default     => '',
    };
    try {
        $st = $pdo->prepare('SELECT n.id, n.tipo, n.titulo, n.mensagem, n.link, n.criada_em, n.lida_em FROM notificacoes n
                             WHERE n.usuario_id = ?' . $filtro . SQL_SEM_AVISOS_RESOLVIDOS . ' ORDER BY n.criada_em DESC, n.id DESC LIMIT ' . max(1, min(100, $limite)));
        $st->execute([$uid]);
        return $st->fetchAll();
    } catch (Throwable $e) {
        error_log('LabSchedule notificacoesDoUsuario: ' . $e->getMessage());
        return [];
    }
}

function contarNotificacoesNaoLidas(int $uid): int
{
    $pdo = bancoReservas();
    if (!$pdo || $uid <= 0) return 0;
    try {
        $st = $pdo->prepare('SELECT COUNT(*) FROM notificacoes n WHERE n.usuario_id = ? AND n.lida_em IS NULL' . SQL_SEM_AVISOS_RESOLVIDOS);
        $st->execute([$uid]);
        return (int)$st->fetchColumn();
    } catch (Throwable $e) {
        error_log('LabSchedule contarNotificacoesNaoLidas: ' . $e->getMessage());
        return 0;
    }
}

function marcarNotificacaoLida(int $uid, int $id): ?array
{
    $pdo = bancoReservas();
    if (!$pdo || $uid <= 0) return null;
    try {
        $st = $pdo->prepare('SELECT id, link FROM notificacoes WHERE id = ? AND usuario_id = ?');
        $st->execute([$id, $uid]);
        $linha = $st->fetch();
        if (!$linha) return null;
        $pdo->prepare('UPDATE notificacoes SET lida_em = NOW() WHERE id = ? AND usuario_id = ? AND lida_em IS NULL')->execute([$id, $uid]);
        return $linha;
    } catch (Throwable $e) {
        error_log('LabSchedule marcarNotificacaoLida: ' . $e->getMessage());
        return null;
    }
}

function marcarTodasNotificacoesLidas(int $uid): int
{
    $pdo = bancoReservas();
    if (!$pdo || $uid <= 0) return 0;
    try {
        $st = $pdo->prepare('UPDATE notificacoes SET lida_em = NOW() WHERE usuario_id = ? AND lida_em IS NULL');
        $st->execute([$uid]);
        return $st->rowCount();
    } catch (Throwable $e) {
        error_log('LabSchedule marcarTodasNotificacoesLidas: ' . $e->getMessage());
        return 0;
    }
}

/* avisos sobre aulas e reservas */

// avisa os alunos da turma (e só eles) sobre uma aula
function avisarTurmaAula(string $turma, string $acao, string $labSlug, string $data, string $periodo, string $chave, string $detalhe = ''): int
{
    $lab = nomeLabPorSlug($labSlug);
    $quando = quandoReserva($data, $periodo);
    [$titulo, $texto] = match ($acao) {
        'agendada'  => ['Aula agendada para a sua turma', "Turma $turma: $lab, $quando."],
        'iniciada'  => ['Sua aula começou', "A aula da turma $turma começou: $lab, $quando."],
        'cancelada' => ['Aula cancelada', "A aula da turma $turma ($lab, $quando) foi cancelada."],
        default     => ['Aula alterada', "Turma $turma: " . ($detalhe !== '' ? $detalhe : "mudança na aula de $quando ($lab).")],
    };
    return notificarTurma($turma, 'aula', $titulo, $texto, linkAgenda($labSlug, $data), $chave);
}

// uma reserva de outra pessoa foi mexida (divergência resolvida, liberada...)
function avisarMudancaReserva(array $r, string $texto, ?int $autorId = null): void
{
    $lab = nomeLabPorSlug($r['lab_slug']);
    $quando = quandoReserva($r['data'], $r['periodo']);
    $dono = (int)($r['usuario_id'] ?? 0);
    if ($dono > 0 && $dono !== $autorId) {
        notificar($dono, 'agendamento', 'Seu agendamento foi alterado', "{$r['turma']} ($lab, $quando): $texto", linkAgenda($r['lab_slug'], $r['data']));
    }
    notificarTurma($r['turma'], 'aula', 'Aula alterada', "Turma {$r['turma']} ($lab, $quando): $texto", linkAgenda($r['lab_slug'], $r['data']));
}

/* pedido de ajuda do aluno ao professor da turma */

// Professores que agendaram laboratório para a turma
function professoresDaTurma(string $turma): array
{
    $pdo = bancoReservas();
    $turma = trim($turma);
    if (!$pdo || $turma === '') return [];
    $sql = "SELECT DISTINCT u.id, u.nome
            FROM agendamentos a
            JOIN usuarios u ON u.id = a.usuario_id OR (a.usuario_id IS NULL AND u.email = a.dono_email)
            WHERE a.turma = ? AND u.perfil = 'Professor' AND a.status_confirmacao <> 'Cancelado'
              AND a.data BETWEEN %s AND %s
            ORDER BY u.nome";
    try {
        foreach ([['CURDATE()', 'CURDATE() + INTERVAL 14 DAY'], ['CURDATE() - INTERVAL 30 DAY', 'CURDATE() - INTERVAL 1 DAY']] as [$de, $ate]) {
            $st = $pdo->prepare(sprintf($sql, $de, $ate));
            $st->execute([$turma]);
            $lista = $st->fetchAll();
            if ($lista) return array_map(fn ($l) => ['id' => (int)$l['id'], 'nome' => (string)$l['nome']], $lista);
        }
    } catch (Throwable $e) {
        error_log('LabSchedule professoresDaTurma: ' . $e->getMessage());
    }
    return [];
}

// Todos os professores com conta (o aluno escolhe a quem pedir ajuda); os da turma vêm primeiro e marcados
function professoresParaAjuda(string $turma): array
{
    $pdo = bancoReservas();
    if (!$pdo) return [];
    $daTurma = array_column(professoresDaTurma($turma), 'id');
    try {
        $linhas = $pdo->query("SELECT id, nome FROM usuarios WHERE perfil = 'Professor' ORDER BY nome")->fetchAll();
    } catch (Throwable $e) {
        error_log('LabSchedule professoresParaAjuda: ' . $e->getMessage());
        return [];
    }
    $lista = array_map(fn ($l) => ['id' => (int)$l['id'], 'nome' => (string)$l['nome'], 'da_turma' => in_array((int)$l['id'], $daTurma, true)], $linhas);
    usort($lista, fn ($a, $b) => [!$a['da_turma'], $a['nome']] <=> [!$b['da_turma'], $b['nome']]);
    return $lista;
}

function contarAjudasProfessorRecentes(int $uid): int
{
    $pdo = bancoReservas();
    if (!$pdo || $uid <= 0) return 0;
    try {
        $st = $pdo->prepare("SELECT COUNT(*) FROM notificacoes WHERE usuario_id = ? AND chave LIKE 'ajuda-enviada:%' AND criada_em > (NOW() - INTERVAL 1 HOUR)");
        $st->execute([$uid]);
        return (int)$st->fetchColumn();
    } catch (Throwable $e) {
        error_log('LabSchedule contarAjudasProfessorRecentes: ' . $e->getMessage());
        return 0;
    }
}

// $idsEscolhidos: professores marcados pelo aluno (null = só os que agendaram a turma, como antes)
function pedirAjudaProfessor(int $uid, string $nome, string $turma, string $mensagem, ?array $idsEscolhidos = null): array
{
    if ($idsEscolhidos === null) {
        $profs = professoresDaTurma($turma);
    } else {
        $validos = array_column(professoresParaAjuda($turma), null, 'id');   // só ids de professores de verdade
        $profs = [];
        foreach (array_unique(array_map('intval', $idsEscolhidos)) as $id) {
            if (isset($validos[$id])) $profs[] = ['id' => $id, 'nome' => $validos[$id]['nome']];
        }
    }
    if (!$profs) return [];
    $pdo = bancoReservas();
    if (!$pdo) throw new RuntimeException('banco indisponível');
    $agora = time();
    $resumo = mb_strlen($mensagem) > 300 ? mb_substr($mensagem, 0, 297) . '…' : $mensagem;
    $ins = $pdo->prepare('INSERT INTO ajuda_professor (aluno_id, professor_id, turma, mensagem) VALUES (?,?,?,?)');
    foreach ($profs as $p) {
        $ins->execute([$uid, $p['id'], mb_substr($turma, 0, 20), $resumo]);
        $pedidoId = (int)$pdo->lastInsertId();
        // o aviso do professor abre a tela onde ele responde
        notificar($p['id'], 'ajuda', 'Pedido de ajuda de aluno', "$nome (turma $turma): $resumo", 'ajuda_professor.php?id=' . $pedidoId, 'ajuda-prof:' . $pedidoId);
    }
    $nomes = array_column($profs, 'nome');
    notificar($uid, 'ajuda', 'Mensagem enviada ao professor', 'Avisamos ' . implode(', ', $nomes) . ' pelo sino 🔔. A resposta chega aqui e fica em “Dúvidas”. Para urgências, fale com o professor pessoalmente.', 'ajuda_professor.php', "ajuda-enviada:$uid:$agora");
    return $nomes;
}

/* resposta do professor ao pedido de ajuda */

const RESPOSTA_AJUDA_MIN = 2;
const RESPOSTA_AJUDA_MAX = 400;   // mesmo limite da coluna ajuda_professor.resposta

// pedidos recebidos por um professor: sem resposta primeiro, depois os respondidos
function ajudasDoProfessor(int $professorId, int $limite = 100): array
{
    $pdo = bancoReservas();
    if (!$pdo || $professorId <= 0) return [];
    try {
        $st = $pdo->prepare('SELECT a.*, u.nome AS aluno_nome FROM ajuda_professor a JOIN usuarios u ON u.id = a.aluno_id
                             WHERE a.professor_id = ?
                             ORDER BY (a.respondida_em IS NOT NULL), COALESCE(a.respondida_em, a.criada_em) DESC, a.id DESC LIMIT ' . max(1, min(300, $limite)));
        $st->execute([$professorId]);
        return $st->fetchAll();
    } catch (Throwable $e) {
        error_log('LabSchedule ajudasDoProfessor: ' . $e->getMessage());
        return [];
    }
}

// pedidos que um aluno mandou, com a resposta de cada professor
function ajudasDoAluno(int $alunoId, int $limite = 100): array
{
    $pdo = bancoReservas();
    if (!$pdo || $alunoId <= 0) return [];
    try {
        $st = $pdo->prepare('SELECT a.*, p.nome AS professor_nome FROM ajuda_professor a JOIN usuarios p ON p.id = a.professor_id
                             WHERE a.aluno_id = ? ORDER BY a.criada_em DESC, a.id DESC LIMIT ' . max(1, min(300, $limite)));
        $st->execute([$alunoId]);
        return $st->fetchAll();
    } catch (Throwable $e) {
        error_log('LabSchedule ajudasDoAluno: ' . $e->getMessage());
        return [];
    }
}

function contarAjudasSemResposta(int $professorId): int
{
    $pdo = bancoReservas();
    if (!$pdo || $professorId <= 0) return 0;
    try {
        $st = $pdo->prepare('SELECT COUNT(*) FROM ajuda_professor WHERE professor_id = ? AND respondida_em IS NULL');
        $st->execute([$professorId]);
        return (int)$st->fetchColumn();
    } catch (Throwable $e) {
        return 0;   // tabela ainda não criada: o menu não mostra número
    }
}

// o professor responde um pedido dele (só uma vez); o aluno é avisado pelo sino
function responderAjudaProfessor(int $pedidoId, int $professorId, string $professorNome, string $resposta): bool
{
    $pdo = bancoReservas();
    if (!$pdo || $pedidoId <= 0 || $professorId <= 0) return false;

    $st = $pdo->prepare('UPDATE ajuda_professor SET resposta = ?, respondida_em = NOW() WHERE id = ? AND professor_id = ? AND respondida_em IS NULL');
    $st->execute([mb_substr($resposta, 0, RESPOSTA_AJUDA_MAX), $pedidoId, $professorId]);
    if ($st->rowCount() !== 1) return false;

    $st = $pdo->prepare('SELECT aluno_id FROM ajuda_professor WHERE id = ?');
    $st->execute([$pedidoId]);
    $alunoId = (int)$st->fetchColumn();
    if ($alunoId > 0) {
        $texto = $professorNome . ' respondeu: ' . $resposta;
        if (mb_strlen($texto) > 500) $texto = mb_substr($texto, 0, 497) . '…';
        notificar($alunoId, 'ajuda', 'O professor respondeu à sua dúvida', $texto, 'ajuda_professor.php?id=' . $pedidoId, 'ajuda-resposta:' . $pedidoId);
    }
    try {   // o aviso do pedido já foi atendido: sai das não lidas do professor
        $pdo->prepare('UPDATE notificacoes SET lida_em = NOW() WHERE usuario_id = ? AND chave = ? AND lida_em IS NULL')
            ->execute([$professorId, 'ajuda-prof:' . $pedidoId]);
    } catch (Throwable $e) {
        error_log('LabSchedule responderAjudaProfessor (aviso): ' . $e->getMessage());
    }
    return true;
}

/* pedidos de suporte técnico */

function solicitarSuporte(int $uid, string $nome, string $perfil, string $turma, string $assunto, string $descricao): int
{
    $pdo = bancoReservas();
    if (!$pdo) throw new RuntimeException('banco indisponível');

    $pdo->prepare('INSERT INTO chamados_suporte (usuario_id, assunto, descricao) VALUES (?,?,?)')
        ->execute([$uid, mb_substr($assunto, 0, 60), mb_substr($descricao, 0, 500)]);
    $id = (int)$pdo->lastInsertId();

    $quem = $nome . ' (' . $perfil . ($turma !== '' ? ', ' . $turma : '') . ')';
    $resumo = mb_strlen($descricao) > 160 ? mb_substr($descricao, 0, 157) . '…' : $descricao;
    notificarPerfil('Técnico', 'suporte', 'Novo pedido de suporte técnico', "$quem — $assunto: $resumo", 'chamados.php', 'chamado-novo:' . $id, $perfil === 'Técnico' ? $uid : null);
    $avisados = $perfil === 'Técnico' ? 'Os outros técnicos foram avisados' : 'Os técnicos foram avisados';
    notificar($uid, 'suporte', 'Pedido de suporte enviado', "$avisados ($assunto). Você receberá um aviso quando alguém assumir o seu pedido.", null, 'chamado-enviado:' . $id);
    return $id;
}

// pedido de suporte feito na tela de login (sem sessão): abre um chamado em nome da conta e avisa os técnicos.
// Retorna o id do chamado, 0 se já há um igual em aberto (só nos pedidos de login) ou -1 se a conta passou do limite por hora.
function abrirChamadoLogin(int $uid, string $nome, string $perfil, string $rotulo, string $contato, string $detalhes, bool $unicoAberto, bool $contaBloqueada): int
{
    $pdo = bancoReservas();
    if (!$pdo) throw new RuntimeException('banco indisponível');

    $assunto = mb_substr('Tela de login — ' . $rotulo, 0, 60);
    if ($unicoAberto) {
        $st = $pdo->prepare("SELECT COUNT(*) FROM chamados_suporte WHERE usuario_id = ? AND assunto = ? AND tipo = 'suporte' AND status <> 'Resolvido'");
        $st->execute([$uid, $assunto]);
        if ((int)$st->fetchColumn() > 0) return 0;
    }
    $st = $pdo->prepare("SELECT COUNT(*) FROM chamados_suporte WHERE usuario_id = ? AND tipo = 'suporte' AND criado_em > (NOW() - INTERVAL 1 HOUR)");
    $st->execute([$uid]);
    if ((int)$st->fetchColumn() >= 5) return -1;

    $descricao = ($contaBloqueada ? 'Conta bloqueada por tentativas erradas (libere em Gerenciar perfis). ' : '')
               . 'Contato: ' . $contato . '.' . ($detalhes !== '' ? ' Detalhes: ' . $detalhes : '');
    $pdo->prepare('INSERT INTO chamados_suporte (usuario_id, assunto, descricao) VALUES (?,?,?)')
        ->execute([$uid, $assunto, mb_substr($descricao, 0, 500)]);
    $id = (int)$pdo->lastInsertId();

    $resumo = mb_strlen($descricao) > 160 ? mb_substr($descricao, 0, 157) . '…' : $descricao;
    notificarPerfil('Técnico', 'suporte', 'Novo pedido de suporte (tela de login)', "$nome ($perfil) — $rotulo: $resumo", 'chamados.php', 'chamado-novo:' . $id);
    return $id;
}

// a pessoa suspensa envia a explicação: vira chamado para os técnicos decidirem
function abrirChamadoSuspensao(int $uid, string $nome, string $perfil, string $turma, string $explicacao): int
{
    $pdo = bancoReservas();
    if (!$pdo) throw new RuntimeException('banco indisponível');

    $resumo = mb_substr($explicacao, 0, 500);   // a explicação inteira fica em usuarios.suspensao_resposta
    $st = $pdo->prepare("SELECT id FROM chamados_suporte WHERE usuario_id = ? AND tipo = 'suspensao' AND status <> 'Resolvido' ORDER BY id DESC LIMIT 1");
    $st->execute([$uid]);
    $id = (int)$st->fetchColumn();
    if ($id > 0) {
        $pdo->prepare('UPDATE chamados_suporte SET descricao = ? WHERE id = ?')->execute([$resumo, $id]);
    } else {
        $pdo->prepare("INSERT INTO chamados_suporte (usuario_id, assunto, descricao, tipo) VALUES (?, ?, ?, 'suspensao')")
            ->execute([$uid, 'Suspensão de conta', $resumo]);
        $id = (int)$pdo->lastInsertId();
    }

    $quem = $nome . ' (' . $perfil . ($turma !== '' ? ', ' . $turma : '') . ')';
    notificarPerfil('Técnico', 'suporte', 'Suspensão: explicação recebida',
        "$quem enviou a explicação sobre a suspensão. Abra o chamado #$id para reativar a conta, manter a suspensão ou excluí-la.",
        'chamados.php', 'suspensao-resposta:' . $id . ':' . time());
    return $id;
}

// fecha o chamado de suspensão em aberto de uma conta
function encerrarChamadosSuspensao(int $uid, int $tecnicoId, string $tecnicoNome, string $solucao): int
{
    $pdo = bancoReservas();
    if (!$pdo) return 0;
    $st = $pdo->prepare("SELECT id FROM chamados_suporte WHERE usuario_id = ? AND tipo = 'suspensao' AND status <> 'Resolvido'");
    $st->execute([$uid]);
    $fechados = 0;
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $cid) {
        if (resolverChamado((int)$cid, $tecnicoId, $tecnicoNome, $solucao)) $fechados++;
    }
    return $fechados;
}

function chamadoPorId(int $id): ?array
{
    $pdo = bancoReservas();
    if (!$pdo) return null;
    $st = $pdo->prepare('SELECT * FROM chamados_suporte WHERE id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

const SQL_CHAMADOS = "SELECT c.*, u.nome AS solicitante, u.perfil AS solicitante_perfil, t.codigo_turma AS solicitante_turma, tec.nome AS tecnico_nome,
                    u.suspensa_em AS conta_suspensa_em, u.suspensa_ate AS conta_suspensa_ate, u.suspensao_motivo AS conta_motivo,
                    u.suspensao_resposta AS conta_resposta, sp.nome AS conta_suspensa_por_nome
             FROM chamados_suporte c
             JOIN usuarios u ON u.id = c.usuario_id
             LEFT JOIN turmas t ON t.id = u.turma_id
             LEFT JOIN usuarios tec ON tec.id = c.tecnico_id
             LEFT JOIN usuarios sp ON sp.id = u.suspensa_por";

// Chamados para a tela do técnico
function listarChamados(): array
{
    $pdo = bancoReservas();
    if (!$pdo) return [];
    return $pdo->query(SQL_CHAMADOS . " WHERE c.status <> 'Resolvido' ORDER BY FIELD(c.status, 'Aberto', 'Em atendimento'), c.criado_em")->fetchAll();
}

function listarChamadosResolvidos(int $limite = 100): array
{
    $pdo = bancoReservas();
    if (!$pdo) return [];
    return $pdo->query(SQL_CHAMADOS . " WHERE c.status = 'Resolvido' ORDER BY c.resolvido_em DESC, c.id DESC LIMIT " . max(1, min(500, $limite)))->fetchAll();
}

function contarChamadosAbertos(): int
{
    $pdo = bancoReservas();
    if (!$pdo) return 0;
    try {
        return (int)$pdo->query("SELECT COUNT(*) FROM chamados_suporte WHERE status = 'Aberto'")->fetchColumn();
    } catch (Throwable $e) {
        error_log('LabSchedule contarChamadosAbertos: ' . $e->getMessage());
        return 0;
    }
}

// "Impressão digital" do estado dos chamados
function chamadosVersao(): string
{
    $pdo = bancoReservas();
    if (!$pdo) return '';
    try {
        $l = $pdo->query("SELECT COUNT(*) AS total, COALESCE(MAX(id), 0) AS ultimo,
                                 COALESCE(SUM(status = 'Em atendimento'), 0) AS atend, COALESCE(SUM(status = 'Resolvido'), 0) AS resolv,
                                 COALESCE(MAX(atendido_em), '') AS t_atend, COALESCE(MAX(resolvido_em), '') AS t_resolv,
                                 COALESCE(SUM(CRC32(descricao)), 0) AS desc_hash
                          FROM chamados_suporte")->fetch();
        return md5(implode('|', $l));
    } catch (Throwable $e) {
        error_log('LabSchedule chamadosVersao: ' . $e->getMessage());
        return '';
    }
}

// o técnico assume um chamado Aberto
function assumirChamado(int $id, int $tecnicoId, string $tecnicoNome): bool
{
    $pdo = bancoReservas();
    if (!$pdo) return false;
    $st = $pdo->prepare("UPDATE chamados_suporte SET status = 'Em atendimento', tecnico_id = ?, atendido_em = NOW() WHERE id = ? AND status = 'Aberto'");
    $st->execute([$tecnicoId, $id]);
    if ($st->rowCount() !== 1) return false;

    $c = chamadoPorId($id);
    if ($c) {
        notificar((int)$c['usuario_id'], 'suporte', 'Seu pedido de suporte foi assumido', "$tecnicoNome está cuidando do seu pedido ({$c['assunto']}).", null, 'chamado-assumido:' . $id);
        notificarPerfil('Técnico', 'suporte', 'Pedido de suporte assumido', "$tecnicoNome assumiu o pedido #$id ({$c['assunto']}).", 'chamados.php', 'chamado-assumido:' . $id, $tecnicoId);
    }
    return true;
}

// o técnico marca o chamado como resolvido e escreve a solução (fica guardada no chamado)
function resolverChamado(int $id, int $tecnicoId, string $tecnicoNome, string $solucao): bool
{
    $pdo = bancoReservas();
    if (!$pdo) return false;
    $st = $pdo->prepare("UPDATE chamados_suporte SET status = 'Resolvido', tecnico_id = COALESCE(tecnico_id, ?), resolvido_em = NOW(), solucao = ? WHERE id = ? AND status <> 'Resolvido'");
    $st->execute([$tecnicoId, mb_substr(trim($solucao), 0, 1000), $id]);
    if ($st->rowCount() !== 1) return false;

    try {
        $pdo->prepare('DELETE FROM notificacoes WHERE chave IN (?, ?, ?, ?)')
            ->execute(['chamado-novo:' . $id, 'chamado-enviado:' . $id, 'chamado-assumido:' . $id, 'chamado-resolvido:' . $id]);
        $pdo->prepare('DELETE FROM notificacoes WHERE chave LIKE ?')->execute(['suspensao-resposta:' . $id . ':%']);   // avisos de explicação de conta suspensa
    } catch (Throwable $e) {
        error_log('LabSchedule resolverChamado (limpar avisos): ' . $e->getMessage());
    }
    return true;
}

/* problemas em equipamentos */

function relatarProblemaEquipamento(array $equip, int $uid, string $nomeRelator, string $descricao): int
{
    $pdo = bancoReservas();
    if (!$pdo) throw new RuntimeException('banco indisponível');

    $pdo->prepare('INSERT INTO problemas_equipamento (equipamento_id, usuario_id, descricao) VALUES (?,?,?)')
        ->execute([(int)$equip['id'], $uid > 0 ? $uid : null, mb_substr($descricao, 0, 200)]);
    $id = (int)$pdo->lastInsertId();

    $nomeEq = $equip['nome'] . ' (' . $equip['codigo'] . ')';
    notificarPerfil('Técnico', 'equipamento', 'Problema relatado em equipamento',
        "$nomeEq — {$equip['lab']}: $descricao (relatado por $nomeRelator)", 'equip.php', 'equip-problema:' . $id, $uid ?: null);
    if ($uid > 0) {
        notificar($uid, 'equipamento', 'Relato enviado', "Os técnicos foram avisados sobre $nomeEq. Você receberá um aviso quando o problema for resolvido.", null, 'equip-enviado:' . $id);
    }
    return $id;
}

// problemas ainda abertos, agrupados por equipamento
function problemasAbertosPorEquipamento(): array
{
    $pdo = bancoReservas();
    if (!$pdo) return [];
    try {
        $mapa = [];
        $linhas = $pdo->query("SELECT p.id, p.equipamento_id, p.descricao, p.criado_em, u.nome AS relator
                               FROM problemas_equipamento p LEFT JOIN usuarios u ON u.id = p.usuario_id
                               WHERE p.status = 'Aberto' ORDER BY p.criado_em")->fetchAll();
        foreach ($linhas as $l) {
            $mapa[(int)$l['equipamento_id']][] = $l;
        }
        return $mapa;
    } catch (Throwable $e) {
        error_log('LabSchedule problemasAbertosPorEquipamento: ' . $e->getMessage());
        return [];
    }
}

// o técnico dá um problema como resolvido
function resolverProblemaEquipamento(int $problemaId, int $tecnicoId, string $tecnicoNome): bool
{
    $pdo = bancoReservas();
    if (!$pdo || $problemaId <= 0) return false;

    $st = $pdo->prepare("SELECT p.usuario_id, e.nome, COALESCE(e.patrimonio, CONCAT('EQP-', e.id)) AS codigo
                         FROM problemas_equipamento p JOIN equipamentos e ON e.id = p.equipamento_id
                         WHERE p.id = ? AND p.status = 'Aberto'");
    $st->execute([$problemaId]);
    $p = $st->fetch();
    if (!$p) return false;

    $up = $pdo->prepare("UPDATE problemas_equipamento SET status = 'Resolvido', resolvido_em = NOW(), resolvido_por = ? WHERE id = ? AND status = 'Aberto'");
    $up->execute([$tecnicoId > 0 ? $tecnicoId : null, $problemaId]);
    if ($up->rowCount() !== 1) return false;

    try {   // os avisos "novo" e "enviado" saem do sino de todo mundo
        $pdo->prepare('DELETE FROM notificacoes WHERE chave IN (?, ?)')->execute(['equip-problema:' . $problemaId, 'equip-enviado:' . $problemaId]);
    } catch (Throwable $e) {
        error_log('LabSchedule resolverProblemaEquipamento (limpar avisos): ' . $e->getMessage());
    }
    if ((int)$p['usuario_id'] > 0) {
        notificar((int)$p['usuario_id'], 'equipamento', 'Problema no equipamento resolvido',
            "$tecnicoNome deu como resolvido o problema que você relatou em {$p['nome']} ({$p['codigo']}).", 'equip.php', 'equip-resolvido:' . $problemaId);
    }
    return true;
}

function resolverProblemasDoEquipamento(int $equipId, int $tecnicoId, string $tecnicoNome): int
{
    $pdo = bancoReservas();
    if (!$pdo) return 0;
    $st = $pdo->prepare("SELECT id FROM problemas_equipamento WHERE equipamento_id = ? AND status = 'Aberto'");
    $st->execute([$equipId]);
    $feitos = 0;
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $pid) {
        if (resolverProblemaEquipamento((int)$pid, $tecnicoId, $tecnicoNome)) $feitos++;
    }
    return $feitos;
}

/* avisos automáticos (por horário) */

function gerarNotificacoesAutomaticas(array $agendamentos, array $labs): void
{
    static $feito = false;
    if ($feito) return;
    $feito = true;

    if (PHP_SAPI !== 'cli') {
        if (time() - (int)($_SESSION['notif_auto_ts'] ?? 0) < 60) return;
        $_SESSION['notif_auto_ts'] = time();
    }
    $pdo = bancoReservas();
    if (!$pdo) return;

    try {
        $hoje = date('Y-m-d');
        $min  = (int)date('G') * 60 + (int)date('i');
        $semana = reservasDaSemana($agendamentos, segundaDaSemana($hoje), $hoje, $min);

        $conflitos = 0;
        foreach ($semana as $r) {
            $donoId = (int)($r['usuario_id'] ?? 0);
            $nomeLab = $labs[$r['lab_slug']] ?? $r['lab_slug'];
            $quando  = quandoReserva($r['data'], $r['periodo']);
            $link    = linkAgenda($r['lab_slug'], $r['data']);
            $idRes   = $r['id'] !== null ? (string)$r['id'] : 'fixo:' . $r['lab_slug'] . ':' . $r['data'] . ':' . $r['periodo'];

            // divergência: a reserva disputa laboratório ou equipamento com outra
            if (!empty($r['conflito']) && $r['data'] >= $hoje && in_array($r['status'], ['confirmado', 'pendente', 'aguardando', 'liberavel'], true)) {
                $conflitos++;
                if ($donoId > 0) {
                    notificar($donoId, 'divergencia', 'Divergência na agenda',
                        "{$r['turma']} ($nomeLab, $quando) disputa laboratório ou equipamento com outra reserva. Resolva na Agenda.", $link, 'div:' . $idRes);
                }
            }

            if ($r['data'] !== $hoje) continue;
            $inicio = minutos($r['inicio']);

            // a aula começa em até 1 hora
            if ($r['status'] === 'confirmado' && $min >= $inicio - 60 && $min < $inicio) {
                notificarTurma($r['turma'], 'aula', 'Sua aula começa em breve',
                    "Turma {$r['turma']}: $nomeLab às {$r['inicio']}.", $link, 'aula1h:' . $idRes);
                if ($donoId > 0) {
                    $abre = date('H:i', strtotime($r['data'] . ' ' . $r['inicio']) - CHECKIN_ANTES_MIN * 60);
                    notificar($donoId, 'agendamento', 'Sua reserva começa em breve',
                        "{$r['turma']} ($nomeLab) começa às {$r['inicio']}. O check-in abre às $abre.", 'meus_agendamentos.php', 'aula1h:' . $idRes);
                }
            }

            // 15 minutos sem check-in
            if ($donoId > 0 && $r['status'] === 'liberavel') {
                notificar($donoId, 'agendamento', 'Sem check-in',
                    "Passaram " . TOLERANCIA_MIN . " min do início de {$r['turma']} ($nomeLab) e o check-in não foi feito. O horário pode ser liberado para outra turma.",
                    'meus_agendamentos.php', 'semcheckin:' . $idRes);
            }
        }

        if ($conflitos > 0) {
            notificarPerfil('Técnico', 'divergencia', 'Divergências na agenda',
                "Há $conflitos reserva(s) em divergência nesta semana. Veja na Agenda e resolva.", 'agenda.php',
                'divsem:' . segundaDaSemana($hoje) . ':' . $conflitos);
        }

        if (random_int(1, 50) === 1) {   // limpeza: avisos com mais de 90 dias
            $pdo->exec('DELETE FROM notificacoes WHERE criada_em < (NOW() - INTERVAL 90 DAY)');
        }
    } catch (Throwable $e) {
        error_log('LabSchedule notificações automáticas: ' . $e->getMessage());
    }
}
