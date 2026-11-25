<?php
/* reservas_banco.php - acesso ao banco: reservas, check-in/out, manutenção e períodos liberados. */

require_once __DIR__ . '/turmas.php';
require_once __DIR__ . '/feriados.php';   // diaUtil(): fim de semana e feriado não aceitam reserva
require_once __DIR__ . '/../banco/migracao.php';

// confirmação do agendamento
const CONFIRMAR_ANTES_HORAS    = 24;   // prazo para confirmar = início - 24 h (se não confirmar, o sistema cancela)
const CANCELAR_ANTES_HORAS     = 24;   // o dono só cancela com 24 h ou mais de antecedência
const LEMBRETE_CONFIRMACAO_MIN = 10;   // o lembrete sai 10 min antes do prazo

function inicioDaReserva(string $data, string $periodo): int
{
    return strtotime($data . ' ' . (PERIODOS[$periodo]['inicio'] ?? '00:00'));
}

// até quando (timestamp) o dono pode confirmar
function prazoDeConfirmacao(string $data, string $periodo): int
{
    return inicioDaReserva($data, $periodo) - CONFIRMAR_ANTES_HORAS * 3600;
}

function exigeConfirmacao(string $data, string $periodo, string $dono): bool
{
    return $dono !== '' && time() < prazoDeConfirmacao($data, $periodo);
}

const MAIS32_JANELA_SEGUNDOS = 3600;   // 32+ dentro de 24 h: o técnico tem 1 h para responder/confirmar; com menos de 1 h para o início, o sistema recusa na hora

// a reserva nova nasce Pendente? ($n é um item de $novas; chaves opcionais: nasce_confirmado, tecnico_mais32)
function reservaNascePendente(array $n): bool
{
    $dono = (string)($n['dono'] ?? '');
    if ($dono === '') return false;
    if (!empty($n['nasce_confirmado'])) return false;   // técnico agendando: já nasce Confirmado
    if (!empty($n['tecnico_mais32'])) return true;      // técnico com 32+: sempre Pendente até ele confirmar o uso
    return exigeConfirmacao($n['data'], $n['periodo'], $dono);
}

// até quando o dono confirma. Técnico com 32+ dentro de 24 h: 1 h a partir de agora
function prazoDaReservaNova(array $n): int
{
    $normal = prazoDeConfirmacao($n['data'], $n['periodo']);
    if (!empty($n['tecnico_mais32']) && time() >= $normal) return min(inicioDaReserva($n['data'], $n['periodo']), time() + MAIS32_JANELA_SEGUNDOS);
    return $normal;
}

// ids dos técnicos que estavam de plantão em algum momento do intervalo [$de, $ate] (timestamps)
function tecnicosDePlantaoNoIntervalo(int $de, int $ate): array
{
    $pdo = bancoReservas();
    if (!$pdo) return [];
    try {
        $st = $pdo->prepare('SELECT DISTINCT usuario_id FROM plantoes WHERE entrada_em <= ? AND (saida_em IS NULL OR saida_em >= ?)');
        $st->execute([date('Y-m-d H:i:s', $ate), date('Y-m-d H:i:s', $de)]);
        return array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
    } catch (Throwable $e) {
        error_log('LabSchedule tecnicosDePlantaoNoIntervalo: ' . $e->getMessage());
        return [];
    }
}

// quem avisar quando algo ficou sem resposta: os técnicos de plantão no intervalo; se ninguém estava, todos os técnicos
function tecnicosParaAtencao(int $de, int $ate): array
{
    $ids = tecnicosDePlantaoNoIntervalo($de, $ate);
    if ($ids) return ['ids' => $ids, 'plantao' => true];
    return ['ids' => array_map('intval', idsPorPerfil('Técnico')), 'plantao' => false];
}

// tudo o que chega aos técnicos tem 1 h para ser respondido. Chamado ainda 'Aberto' (ninguém assumiu) depois disso gera um 2º aviso:
// advertência para quem estava de plantão (responder é o mínimo da função, mesmo atendendo outra ocorrência) e atenção para os demais técnicos
function avisarChamadosSemResposta(PDO $pdo): void
{
    $abertos = $pdo->query("SELECT c.id, c.assunto, c.tipo, c.criado_em, c.usuario_id, u.nome, u.perfil
                            FROM chamados_suporte c JOIN usuarios u ON u.id = c.usuario_id
                            WHERE c.status = 'Aberto' AND c.criado_em <= (NOW() - INTERVAL 1 HOUR)")->fetchAll();
    $jaAvisado = $pdo->prepare("SELECT 1 FROM notificacoes WHERE chave = ? LIMIT 1");
    $agora = time();
    foreach ($abertos as $c) {
        $chave = 'chamado-1h:' . $c['id'];
        $jaAvisado->execute([$chave]);
        if ($jaAvisado->fetchColumn()) continue;   // o 2º aviso sai uma vez só

        $criado   = strtotime($c['criado_em']);
        $acao     = match ($c['tipo']) {
            'mais32'    => 'Abra Chamados e aceite ou recuse o pedido.',
            'suspensao' => 'Abra Chamados e decida sobre a conta suspensa.',
            default     => 'Abra Chamados e clique em Assumir.',
        };
        $resumo   = 'Chamado #' . $c['id'] . ' (' . $c['assunto'] . ', de ' . $c['nome'] . ')';
        $plantao  = tecnicosDePlantaoNoIntervalo($criado, $criado + MAIS32_JANELA_SEGUNDOS);
        foreach (array_map('intval', idsPorPerfil('Técnico')) as $tid) {
            if ($tid === (int)$c['usuario_id']) continue;   // quem abriu não é cobrado pelo próprio pedido
            if (in_array($tid, $plantao, true)) {
                notificar($tid, 'advertencia', 'Advertência: pedido sem resposta em plantão',
                    $resumo . ' está há mais de 1 hora sem resposta. Quem está de plantão deve, no mínimo, responder às solicitações, mesmo atendendo outra ocorrência. ' . $acao,
                    'chamados.php', $chave);
            } else {
                notificar($tid, 'atencao', 'Atenção: pedido sem resposta há 1 h',
                    $resumo . ' continua sem resposta depois de 1 hora. ' . $acao, 'chamados.php', $chave);
            }
        }
    }
}

// trecho de SQL
const SQL_CODIGO_EQUIP = "COALESCE(e.patrimonio, CONCAT('EQP-', e.id))";

// conexão pronta (banco migrado); null se o banco não respondeu
function bancoReservas(): ?PDO
{
    static $tentou = false, $pdo = null;
    if ($tentou) return $pdo;
    $tentou = true;

    if (($_SESSION['banco_chave'] ?? '') !== chaveDoBanco()) {
        unset($_SESSION['banco_falhou_ate'], $_SESSION['banco_migracao_retry'], $_SESSION['banco_versao']);
        $_SESSION['banco_chave'] = chaveDoBanco();
    }

    if (($_SESSION['banco_falhou_ate'] ?? 0) > time()) return null;

    try {
        $pdo = database();
    } catch (Throwable $e) {
        error_log('LabSchedule: banco indisponível — ' . $e->getMessage());
        $_SESSION['banco_falhou_ate'] = time() + 60;
        return $pdo = null;
    }
    unset($_SESSION['banco_falhou_ate']);

    if (($_SESSION['banco_versao'] ?? 0) < BANCO_VERSAO && ($_SESSION['banco_migracao_retry'] ?? 0) <= time()) {
        try {
            if (garantirBanco($pdo)) {
                $_SESSION['banco_versao'] = BANCO_VERSAO;
                unset($_SESSION['banco_migracao_retry']);
            } else {
                $_SESSION['banco_migracao_retry'] = time() + 300;
            }
        } catch (Throwable $e) {
            error_log('LabSchedule migração: ' . $e->getMessage());
            $_SESSION['banco_migracao_retry'] = time() + 300;
        }
    }
    return $pdo;
}

function bancoDisponivel(): bool
{
    return bancoReservas() !== null;
}

// capacidade dos laboratórios e faixas de alunos (a faixa já conta faltas)
const CAPACIDADE_LAB = 32;
const FAIXAS_ALUNOS = ['1-8' => '1–8', '9-16' => '9–16', '17-24' => '17–24', '25-32' => '25–32'];
const FAIXA_MAIS_32 = '32+';   // acima da capacidade: vira um pedido (Pendente) que o técnico aceita ou recusa

const SQL_RESERVAS = "SELECT a.*, COALESCE((
        SELECT GROUP_CONCAT(COALESCE(e.patrimonio, CONCAT('EQP-', e.id)) ORDER BY e.id SEPARATOR ',')
        FROM agendamento_equipamentos ae JOIN equipamentos e ON e.id = ae.equipamento_id
        WHERE ae.agendamento_id = a.id), '') AS equip_csv
    FROM agendamentos a";

function normalizarReserva(array $linha): array
{
    $p = PERIODOS[$linha['periodo']];
    return [
        'id'          => (int)$linha['id'],
        'data'        => $linha['data'],
        'inicio'      => $p['inicio'],
        'fim'         => $p['fim'],
        'periodo'     => $linha['periodo'],
        'lab_slug'    => $linha['lab'],
        'turma'       => $linha['turma'],
        'resp'        => $linha['resp'],
        'dono'        => $linha['dono_email'],
        'equip'       => ($linha['equip_csv'] ?? '') === '' ? [] : explode(',', $linha['equip_csv']),
        'checkin'     => $linha['checkin_em'] !== null,
        'checkin_em'  => $linha['checkin_em'],
        'checkout_em' => $linha['checkout_em'],
        'conflito'    => false,
        'origem'      => 'banco',
        'alunos_faixa' => $linha['alunos_faixa'] ?? null,   // faixa de alunos informada no agendamento
        'mais32'      => !empty($linha['mais32']),                                   // pedido de 32+ (depende do técnico)
        'mais32_aceito' => !empty($linha['mais32_aceito_em']),                      // 32+ já aceito pelo técnico: falta o professor confirmar
        'justificativa' => $linha['justificativa'] ?? null,                         // explicação do pedido de 32+
        'chamado_id'  => isset($linha['chamado_id']) ? (int)$linha['chamado_id'] : null,   // chamado que guarda o pedido
        'usuario_id'  => isset($linha['usuario_id']) ? (int)$linha['usuario_id'] : null,   // id do dono (notificações)
        // confirmação: Pendente · Confirmado · Cancelado
        'confirmacao'   => $linha['status_confirmacao'] ?? 'Confirmado',
        'prazo'         => $linha['prazo_confirmacao'] ?? null,
        'lembrete_em'   => $linha['lembrete_enviado_em'] ?? null,
        'confirmado_em' => $linha['confirmado_em'] ?? null,
        'cancelado_em'  => $linha['cancelado_em'] ?? null,
        'cancelado_por' => $linha['cancelado_por'] ?? null,
        'dono_perfil'   => $linha['dono_perfil'] ?? null,   // só vem em todasReservasComDono(): Professor ou Técnico
        'dono_nome'     => $linha['dono_nome'] ?? null,
    ];
}

// reservas gravadas com data entre $de e $ate (AAAA-MM-DD, inclusive)
function reservasSalvas(string $de, string $ate): array
{
    $pdo = bancoReservas();
    if (!$pdo) return [];
    try {
        $st = $pdo->prepare(SQL_RESERVAS . " WHERE a.data BETWEEN ? AND ? AND a.status_confirmacao <> 'Cancelado' ORDER BY a.data, a.periodo");   // cancelada libera a vaga
        $st->execute([$de, $ate]);
        return array_map('normalizarReserva', $st->fetchAll());
    } catch (Throwable $e) {
        error_log('LabSchedule: ' . $e->getMessage());
        return [];
    }
}

// reserva pelo id
function reservaPorId(int $id, bool $comCanceladas = false): ?array
{
    $pdo = bancoReservas();
    if (!$pdo) return null;
    $st = $pdo->prepare(SQL_RESERVAS . ' WHERE a.id = ?');
    $st->execute([$id]);
    $linha = $st->fetch();
    if (!$linha || (!$comCanceladas && ($linha['status_confirmacao'] ?? '') === 'Cancelado')) return null;
    return normalizarReserva($linha);
}

function reservasDoUsuario(string $dono): array
{
    $pdo = bancoReservas();
    if (!$pdo || $dono === '') return [];
    try {
        $st = $pdo->prepare(SQL_RESERVAS . ' WHERE a.dono_email = ? ORDER BY a.data, a.periodo');
        $st->execute([$dono]);
        return array_map('normalizarReserva', $st->fetchAll());
    } catch (Throwable $e) {
        error_log('LabSchedule: ' . $e->getMessage());
        return [];
    }
}

function todasReservasComDono(string $desde): array
{
    $pdo = bancoReservas();
    if (!$pdo) return [];
    try {
        $sql = str_replace('FROM agendamentos a', ', u.perfil AS dono_perfil, u.nome AS dono_nome FROM agendamentos a LEFT JOIN usuarios u ON u.email = a.dono_email', SQL_RESERVAS)
             . " WHERE a.dono_email <> '' AND a.data >= ? ORDER BY a.data, a.periodo";
        $st = $pdo->prepare($sql);
        $st->execute([$desde]);
        return array_map('normalizarReserva', $st->fetchAll());
    } catch (Throwable $e) {
        error_log('LabSchedule todasReservasComDono: ' . $e->getMessage());
        return [];
    }
}

// troca a turma de uma reserva (só antes do check-out e se não estiver cancelada)
function mudarTurmaReserva(int $id, string $turma): bool
{
    $pdo = bancoReservas();
    if (!$pdo) return false;
    $st = $pdo->prepare("UPDATE agendamentos SET turma = ? WHERE id = ? AND checkout_em IS NULL AND status_confirmacao <> 'Cancelado'");
    $st->execute([mb_substr($turma, 0, 40), $id]);
    return $st->rowCount() === 1;
}

// laboratórios com alguém dentro
function labsEmUso(): array
{
    $pdo = bancoReservas();
    if (!$pdo) return [];
    try {
        $linhas = $pdo->query(SQL_RESERVAS . ' WHERE a.checkin_em IS NOT NULL AND a.checkout_em IS NULL ORDER BY a.checkin_em')->fetchAll();
    } catch (Throwable $e) {
        error_log('LabSchedule: ' . $e->getMessage());
        return [];
    }
    $mapa = [];
    foreach ($linhas as $l) {
        $mapa[$l['lab']] = normalizarReserva($l);
    }
    return $mapa;
}

function idsDosEquipamentos(PDO $pdo, array $codigos): array
{
    $codigos = array_values(array_unique(array_filter(array_map('strval', $codigos))));
    if (!$codigos) return [];
    $marcas = implode(',', array_fill(0, count($codigos), '?'));
    $st = $pdo->prepare('SELECT e.id, ' . SQL_CODIGO_EQUIP . " AS codigo FROM equipamentos e WHERE " . SQL_CODIGO_EQUIP . " IN ($marcas)");
    $st->execute($codigos);
    $mapa = [];
    foreach ($st->fetchAll() as $l) $mapa[$l['codigo']] = (int)$l['id'];
    return $mapa;
}

// id do usuário (tabela usuarios) pelo e-mail; null se não houver (ex.: reserva sem dono)
function usuarioIdPorEmail(PDO $pdo, string $email): ?int
{
    if ($email === '') return null;
    $st = $pdo->prepare('SELECT id FROM usuarios WHERE email = ?');
    $st->execute([$email]);
    $id = $st->fetchColumn();
    return $id === false ? null : (int)$id;
}

// troca os equipamentos de uma reserva pelos códigos informados
function gravarEquipamentosDaReserva(PDO $pdo, int $agendamentoId, array $codigos, array $mapaIds): void
{
    $pdo->prepare('DELETE FROM agendamento_equipamentos WHERE agendamento_id = ?')->execute([$agendamentoId]);
    $liga = $pdo->prepare('INSERT IGNORE INTO agendamento_equipamentos (agendamento_id, equipamento_id) VALUES (?, ?)');
    foreach ($codigos as $codigo) {
        if (isset($mapaIds[$codigo])) $liga->execute([$agendamentoId, $mapaIds[$codigo]]);
    }
}

// grava várias reservas de uma vez (tudo ou nada)
function inserirReservas(array $novas): ?string
{
    $pdo = bancoReservas();
    if (!$pdo) throw new RuntimeException('banco indisponível');

    $codigos = [];
    foreach ($novas as $n) {
        if (!diaUtil($n['data'])) return 'dia_fechado';   // fim de semana ou feriado
        if (labBloqueado($n['lab'], $n['data'], $n['periodo'])) return 'bloqueado';   // o técnico bloqueou esse laboratório nesse horário
        $codigos = array_merge($codigos, $n['equip']);
    }
    $mapaIds = idsDosEquipamentos($pdo, $codigos);

    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare("INSERT INTO agendamentos (lab, data, periodo, turma, dono_email, resp, usuario_id, status_confirmacao, prazo_confirmacao, confirmado_em, alunos_faixa, justificativa)
                             VALUES (?,?,?,?,?,?,?,?,?,?,?,?)");
        foreach ($novas as $n) {
            $pendente = reservaNascePendente($n);
            $st->execute([$n['lab'], $n['data'], $n['periodo'], $n['turma'], $n['dono'], $n['resp'],
                          usuarioIdPorEmail($pdo, (string)$n['dono']),
                          $pendente ? 'Pendente' : 'Confirmado',
                          $pendente ? date('Y-m-d H:i:s', prazoDaReservaNova($n)) : null,
                          $pendente ? null : date('Y-m-d H:i:s'),
                          $n['alunos_faixa'] ?? null,
                          $n['justificativa'] ?? null]);   // 32+ pedido por técnico: só registra o motivo
            $id = (int)$pdo->lastInsertId();
            gravarEquipamentosDaReserva($pdo, $id, $n['equip'], $mapaIds);
            if (($n['dono'] ?? '') !== '') {   // professor/técnico agendou: os alunos da turma ficam sabendo (laboratório, dia e horário)
                avisarTurmaAula((string)$n['turma'], 'agendada', $n['lab'], $n['data'], $n['periodo'], 'aula-ag:' . $id);
            }
        }
        $pdo->commit();
        return null;
    } catch (PDOException $e) {
        $pdo->rollBack();
        if ($e->getCode() === '23000') return 'ocupado';   // chave única: outro agendamento chegou antes
        throw $e;
    }
}

// grava o check-in (só se ainda não foi feito)
function gravarCheckin(int $id, string $quando): bool
{
    $pdo = bancoReservas();
    if (!$pdo) return false;
    $st = $pdo->prepare('UPDATE agendamentos SET checkin_em = ? WHERE id = ? AND checkin_em IS NULL');
    $st->execute([$quando, $id]);
    return $st->rowCount() === 1;
}

// grava o check-out (só se houve check-in e ainda não houve check-out)
function gravarCheckout(int $id, string $quando): bool
{
    $pdo = bancoReservas();
    if (!$pdo) return false;
    $st = $pdo->prepare('UPDATE agendamentos SET checkout_em = ? WHERE id = ? AND checkin_em IS NOT NULL AND checkout_em IS NULL');
    $st->execute([$quando, $id]);
    return $st->rowCount() === 1;
}

/* cancelar, mover e liberar */

// confirma uma reserva Pendente (só enquanto ela ainda está Pendente)
function confirmarReserva(int $id, string $quando): bool
{
    $pdo = bancoReservas();
    if (!$pdo) return false;
    $st = $pdo->prepare("UPDATE agendamentos SET status_confirmacao = 'Confirmado', confirmado_em = ? WHERE id = ? AND status_confirmacao = 'Pendente' AND (mais32 = 0 OR mais32_aceito_em IS NOT NULL)");   // pedido de 32+ só pode ser confirmado depois que o técnico aceitar
    $st->execute([$quando, $id]);
    if ($st->rowCount() !== 1) return false;
    if ($r = reservaPorId($id)) {   // confirmada: os alunos da turma ficam sabendo
        avisarTurmaAula((string)$r['turma'], 'agendada', $r['lab_slug'], $r['data'], $r['periodo'], 'aula-ag:' . $id);
    }
    return true;
}

// cancela uma reserva do banco (só se ainda não houve check-in)
function cancelarReserva(int $id, string $por = '', ?string $quando = null, ?string $motivoSistema = null): bool
{
    $pdo = bancoReservas();
    if (!$pdo) return false;
    $antes = $pdo->prepare('SELECT lab, data, periodo, turma, resp, usuario_id, status_confirmacao, mais32, chamado_id FROM agendamentos WHERE id = ?');
    $antes->execute([$id]);
    $antes = $antes->fetch() ?: null;

    $st = $pdo->prepare("UPDATE agendamentos SET status_confirmacao = 'Cancelado', cancelado_em = ?, cancelado_por = ?
                         WHERE id = ? AND checkin_em IS NULL AND status_confirmacao <> 'Cancelado'");
    $st->execute([$quando ?? date('Y-m-d H:i:s'), mb_substr($por, 0, 120), $id]);
    if ($st->rowCount() !== 1) return false;

    if ($antes) {
        $lab = nomeLabPorSlug($antes['lab']);
        $quandoTxt = quandoReserva($antes['data'], $antes['periodo']);
        $pedido32Pendente = !empty($antes['mais32']) && $antes['status_confirmacao'] === 'Pendente';   // a turma nem chegou a ser avisada
        if (!$pedido32Pendente) {
            avisarTurmaAula((string)$antes['turma'], 'cancelada', $antes['lab'], $antes['data'], $antes['periodo'], 'aula-cancel:' . $id);
        } elseif (!empty($antes['chamado_id'])) {
            fecharChamadoMais32SeVazio($pdo, (int)$antes['chamado_id'], 'Pedido cancelado antes da resposta do técnico.');
        }
        // o dono só é avisado se o cancelamento NÃO foi feito por ele mesmo
        if (!empty($antes['usuario_id']) && $por !== $antes['resp']) {
            $motivo = $por === 'Sistema' ? ($motivoSistema ?? 'Cancelado automaticamente: não foi confirmado até 24 h antes do horário.') : 'Cancelado por ' . $por . '.';
            notificar((int)$antes['usuario_id'], 'agendamento', 'Agendamento cancelado',
                $antes['turma'] . ' (' . $lab . ', ' . $quandoTxt . '). ' . $motivo . ' O horário voltou para a Agenda.', 'meus_agendamentos.php', 'cancel:' . $id);
        }
    }
    return true;
}

function moverReserva(int $id, string $lab, string $data, string $periodo, array $equip): ?string
{
    $pdo = bancoReservas();
    if (!$pdo) throw new RuntimeException('banco indisponível');
    if (!diaUtil($data)) return 'dia_fechado';   // destino em fim de semana ou feriado
    if (labBloqueado($lab, $data, $periodo)) return 'bloqueado';   // destino bloqueado pelo técnico
    $mapaIds = idsDosEquipamentos($pdo, $equip);

    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare('SELECT checkin_em, status_confirmacao, mais32, mais32_aceito_em FROM agendamentos WHERE id = ? FOR UPDATE');
        $st->execute([$id]);
        $linha = $st->fetch();
        if (!$linha || $linha['checkin_em'] !== null) {
            $pdo->rollBack();
            return 'indisponivel';
        }
        $pdo->prepare('UPDATE agendamentos SET lab = ?, data = ?, periodo = ? WHERE id = ?')->execute([$lab, $data, $periodo, $id]);
        $aceito32 = !empty($linha['mais32_aceito_em']);
        if (($linha['status_confirmacao'] ?? '') === 'Pendente' && (empty($linha['mais32']) || $aceito32)) {   // mudou de dia/horário: o prazo de confirmação muda junto (pedido de 32+ ainda sem aceite não tem prazo: o técnico decide)
            $prazo = prazoDeConfirmacao($data, $periodo);
            if ($aceito32) {   // 32+ aceito: o professor sempre confirma; se já passou das 24 h, tem até o início do horário
                $pdo->prepare('UPDATE agendamentos SET prazo_confirmacao = ?, lembrete_enviado_em = NULL WHERE id = ?')
                    ->execute([date('Y-m-d H:i:s', max($prazo, min(inicioDaReserva($data, $periodo), time() + 3600))), $id]);
            } elseif (time() >= $prazo) {   // já dentro das 24 h: não dá mais para pedir confirmação
                $pdo->prepare("UPDATE agendamentos SET status_confirmacao = 'Confirmado', confirmado_em = ?, lembrete_enviado_em = NULL WHERE id = ?")
                    ->execute([date('Y-m-d H:i:s'), $id]);
            } else {
                $pdo->prepare('UPDATE agendamentos SET prazo_confirmacao = ?, lembrete_enviado_em = NULL WHERE id = ?')
                    ->execute([date('Y-m-d H:i:s', $prazo), $id]);
            }
        }
        gravarEquipamentosDaReserva($pdo, $id, $equip, $mapaIds);
        $pdo->commit();
        return null;
    } catch (PDOException $e) {
        $pdo->rollBack();
        if ($e->getCode() === '23000') return 'ocupado';
        throw $e;
    }
}

/* pedido de agendamento para 32+ alunos: nasce Pendente e o técnico aceita (Aguardando check-in) ou recusa (Cancelado) */

// resumo curto para avisos e Diário: "3MD, Laboratório de Informática, manhã, 24/11, 25/11"
function resumoPedidoMais32(array $reservas): string
{
    if (!$reservas) return '';
    $p = $reservas[0];
    $datas = array_map(fn ($r) => date('d/m', strtotime($r['data'])), $reservas);
    return $p['turma'] . ', ' . nomeLabPorSlug($p['lab_slug']) . ', ' . mb_strtolower(PERIODOS[$p['periodo']]['rotulo'] ?? $p['periodo']) . ', ' . implode(', ', $datas);
}

// os dias (reservas) ligados a um chamado de 32+
function reservasDoPedidoMais32(int $chamadoId): array
{
    $pdo = bancoReservas();
    if (!$pdo || $chamadoId <= 0) return [];
    try {
        $st = $pdo->prepare(SQL_RESERVAS . ' WHERE a.chamado_id = ? AND a.mais32 = 1 ORDER BY a.data, a.periodo');
        $st->execute([$chamadoId]);
        return array_map('normalizarReserva', $st->fetchAll());
    } catch (Throwable $e) {
        error_log('LabSchedule reservasDoPedidoMais32: ' . $e->getMessage());
        return [];
    }
}

// cria o chamado e as reservas Pendentes de uma vez (tudo ou nada); os dias seguram o horário até o técnico responder
// devolve ['erro' => null|'bloqueado'|'ocupado'|'limite'|'dia_fechado', 'chamado' => id]
function solicitarAgendamentosMais32(array $novas, int $uid, string $nome, string $perfil, string $justificativa): array
{
    $pdo = bancoReservas();
    if (!$pdo) throw new RuntimeException('banco indisponível');

    // limite para evitar spam: 5 pedidos por hora por pessoa (o mesmo do suporte técnico)
    $recentes = $pdo->prepare('SELECT COUNT(*) FROM chamados_suporte WHERE usuario_id = ? AND criado_em > (NOW() - INTERVAL 1 HOUR)');
    $recentes->execute([$uid]);
    if ((int)$recentes->fetchColumn() >= 5) return ['erro' => 'limite', 'chamado' => 0];

    $codigos = [];
    foreach ($novas as $n) {
        if (!diaUtil($n['data'])) return ['erro' => 'dia_fechado', 'chamado' => 0];   // fim de semana ou feriado
        if (labBloqueado($n['lab'], $n['data'], $n['periodo'])) return ['erro' => 'bloqueado', 'chamado' => 0];
        $codigos = array_merge($codigos, $n['equip']);
    }
    $mapaIds = idsDosEquipamentos($pdo, $codigos);

    $primeira   = $novas[0];
    $datas      = array_map(fn ($n) => date('d/m', strtotime($n['data'])), $novas);
    $nomeLab    = nomeLabPorSlug($primeira['lab']);
    $periodoTxt = mb_strtolower(PERIODOS[$primeira['periodo']]['rotulo'] ?? $primeira['periodo']);
    $descricao  = mb_substr('Agendamento de ' . $primeira['turma'] . ' no ' . $nomeLab . ' (' . $periodoTxt . '; ' . implode(', ', $datas) . '). Motivo: ' . $justificativa, 0, 500);

    $pdo->beginTransaction();
    try {
        $pdo->prepare("INSERT INTO chamados_suporte (usuario_id, assunto, descricao, tipo) VALUES (?,?,?,'mais32')")
            ->execute([$uid, mb_substr(ASSUNTO_MAIS_ALUNOS, 0, 60), $descricao]);
        $chamadoId = (int)$pdo->lastInsertId();

        $st = $pdo->prepare("INSERT INTO agendamentos (lab, data, periodo, turma, dono_email, resp, usuario_id, status_confirmacao, prazo_confirmacao, alunos_faixa, mais32, justificativa, chamado_id)
                             VALUES (?,?,?,?,?,?,?,'Pendente',?,?,1,?,?)");
        foreach ($novas as $n) {
            // dentro de 24 h do início: o técnico tem 1 h para aceitar; senão o sistema cancela e avisa o plantão (veja processarConfirmacoes)
            $prazoResposta = time() >= prazoDeConfirmacao($n['data'], $n['periodo'])
                ? date('Y-m-d H:i:s', min(inicioDaReserva($n['data'], $n['periodo']), time() + MAIS32_JANELA_SEGUNDOS)) : null;
            $st->execute([$n['lab'], $n['data'], $n['periodo'], $n['turma'], $n['dono'], $n['resp'], $uid, $prazoResposta, FAIXA_MAIS_32, $justificativa, $chamadoId]);
            $id = (int)$pdo->lastInsertId();
            gravarEquipamentosDaReserva($pdo, $id, $n['equip'], $mapaIds);   // a turma só é avisada quando o técnico aceitar
        }
        $pdo->commit();
    } catch (PDOException $e) {
        $pdo->rollBack();
        if ($e->getCode() === '23000') return ['erro' => 'ocupado', 'chamado' => 0];   // outro agendamento chegou antes
        throw $e;
    }

    $resumo = mb_strlen($justificativa) > 120 ? mb_substr($justificativa, 0, 117) . '…' : $justificativa;
    notificarPerfil('Técnico', 'suporte', 'Pedido de agendamento para 32+ alunos',
        $nome . ' (' . $perfil . ') pediu ' . $primeira['turma'] . ' no ' . $nomeLab . ' (' . $periodoTxt . '; ' . implode(', ', $datas) . '). Motivo: ' . $resumo . ' Abra o chamado #' . $chamadoId . ' para aceitar ou recusar.',
        'chamados.php', 'chamado-novo:' . $chamadoId, $perfil === 'Técnico' ? $uid : null);
    notificar($uid, 'suporte', 'Pedido de 32+ alunos enviado',
        'Os técnicos foram avisados. Os dias ficam Pendentes até a resposta: se aceitarem, passam para “Aguardando check-in”; se recusarem, são cancelados.',
        'meus_agendamentos.php', 'chamado-enviado:' . $chamadoId);
    return ['erro' => null, 'chamado' => $chamadoId];
}

// dias do pedido que ainda esperam resposta do técnico (os já aceitos esperam o professor, não o técnico)
function diasPendentesDoPedidoMais32(int $chamadoId): array
{
    return array_values(array_filter(reservasDoPedidoMais32($chamadoId), fn ($r) => $r['confirmacao'] === 'Pendente' && empty($r['checkin_em']) && empty($r['mais32_aceito'])));
}

// o técnico aceita: os dias continuam Pendentes, agora com prazo para o professor confirmar que vai usar o laboratório
// (a turma só é avisada quando o professor confirmar)
function aceitarPedidoMais32(int $chamadoId, int $tecnicoId, string $tecnicoNome): array
{
    $pdo = bancoReservas();
    if (!$pdo) return ['ok' => false, 'msg' => 'O banco de dados está fora do ar.'];

    $pendentes = diasPendentesDoPedidoMais32($chamadoId);
    if (!$pendentes) return ['ok' => false, 'msg' => 'Esse pedido não tem mais dias pendentes (já foram cancelados ou decididos).'];
    foreach ($pendentes as $r) {
        if (labBloqueado($r['lab_slug'], $r['data'], $r['periodo'])) {
            return ['ok' => false, 'msg' => '🚧 O laboratório está bloqueado em ' . quandoReserva($r['data'], $r['periodo']) . '. Remova o bloqueio ou recuse o pedido.'];
        }
    }

    $agora = date('Y-m-d H:i:s');
    $up = $pdo->prepare("UPDATE agendamentos SET mais32_aceito_em = ?, prazo_confirmacao = ?, lembrete_enviado_em = NULL
                         WHERE id = ? AND status_confirmacao = 'Pendente' AND mais32 = 1 AND mais32_aceito_em IS NULL AND checkin_em IS NULL");
    $aceitos = [];
    foreach ($pendentes as $r) {
        // prazo normal (24 h antes); se já passou, o professor tem até 1 h a partir de agora ou até o início do horário, o que vier primeiro
        $prazo = max(prazoDeConfirmacao($r['data'], $r['periodo']), min(inicioDaReserva($r['data'], $r['periodo']), time() + 3600));
        $up->execute([$agora, date('Y-m-d H:i:s', $prazo), $r['id']]);
        if ($up->rowCount() !== 1) continue;
        $r['prazo'] = date('Y-m-d H:i:s', $prazo);
        $aceitos[] = $r;
    }
    if (!$aceitos) return ['ok' => false, 'msg' => 'Não foi possível aceitar: o pedido mudou. Recarregue a página.'];

    $resumo = resumoPedidoMais32($aceitos);
    if (!empty($aceitos[0]['usuario_id'])) {
        $ate = date('d/m', strtotime($aceitos[0]['prazo'])) . ' às ' . date('H:i', strtotime($aceitos[0]['prazo']));
        notificar((int)$aceitos[0]['usuario_id'], 'agendamento', 'Pedido de 32+ alunos aceito',
            $tecnicoNome . ' aceitou o seu pedido (' . $resumo . '). O agendamento continua Pendente: confirme em Meus agendamentos, até ' . $ate . ', que vai usar o laboratório, senão ele é cancelado.',
            'meus_agendamentos.php', 'mais32-aceito:' . $chamadoId);
    }
    resolverChamado($chamadoId, $tecnicoId, $tecnicoNome, 'Aceito por ' . $tecnicoNome . ': ' . count($aceitos) . ' dia(s) aceito(s); falta o professor confirmar o uso.');
    return ['ok' => true, 'n' => count($aceitos), 'resumo' => $resumo, 'msg' => ''];
}

// o técnico recusa: os dias Pendentes viram Cancelado, o horário volta para a Agenda e a pessoa é avisada
function recusarPedidoMais32(int $chamadoId, int $tecnicoId, string $tecnicoNome, string $motivo = ''): array
{
    $pdo = bancoReservas();
    if (!$pdo) return ['ok' => false, 'msg' => 'O banco de dados está fora do ar.'];

    $pendentes = diasPendentesDoPedidoMais32($chamadoId);
    if (!$pendentes) return ['ok' => false, 'msg' => 'Esse pedido não tem mais dias pendentes (já foram cancelados ou decididos).'];

    $up = $pdo->prepare("UPDATE agendamentos SET status_confirmacao = 'Cancelado', cancelado_em = ?, cancelado_por = ?
                         WHERE id = ? AND status_confirmacao = 'Pendente' AND mais32 = 1 AND mais32_aceito_em IS NULL AND checkin_em IS NULL");
    $recusados = [];
    foreach ($pendentes as $r) {
        // nunca depois do início do horário: assim a recusa não vira "falta de check-in" do professor
        $quando = date('Y-m-d H:i:s', min(time(), inicioDaReserva($r['data'], $r['periodo'])));
        $up->execute([$quando, mb_substr($tecnicoNome, 0, 120), $r['id']]);
        if ($up->rowCount() === 1) $recusados[] = $r;
    }
    if (!$recusados) return ['ok' => false, 'msg' => 'Não foi possível recusar: o pedido mudou. Recarregue a página.'];

    $motivo  = trim($motivo);
    $resumo  = resumoPedidoMais32($recusados);
    if (!empty($recusados[0]['usuario_id'])) {
        notificar((int)$recusados[0]['usuario_id'], 'agendamento', 'Pedido de 32+ alunos recusado',
            $tecnicoNome . ' recusou o seu pedido (' . $resumo . '). Os dias ficaram Cancelados e os horários voltaram para a Agenda.' . ($motivo !== '' ? ' Motivo: ' . $motivo : ''),
            'meus_agendamentos.php', 'mais32-recusado:' . $chamadoId);
    }
    resolverChamado($chamadoId, $tecnicoId, $tecnicoNome, 'Recusado por ' . $tecnicoNome . ': ' . count($recusados) . ' dia(s) cancelado(s).' . ($motivo !== '' ? ' Motivo: ' . $motivo : ''));
    return ['ok' => true, 'n' => count($recusados), 'resumo' => $resumo, 'msg' => ''];
}

// quando o pedido perde todos os dias pendentes por outro caminho (cancelamento, prazo), o chamado fecha sozinho
function fecharChamadoMais32SeVazio(PDO $pdo, int $chamadoId, string $solucao): void
{
    try {
        $st = $pdo->prepare("SELECT COUNT(*) FROM agendamentos WHERE chamado_id = ? AND mais32 = 1 AND mais32_aceito_em IS NULL AND status_confirmacao = 'Pendente'");
        $st->execute([$chamadoId]);
        if ((int)$st->fetchColumn() > 0) return;

        $up = $pdo->prepare("UPDATE chamados_suporte SET status = 'Resolvido', resolvido_em = NOW(), solucao = ? WHERE id = ? AND tipo = 'mais32' AND status <> 'Resolvido'");
        $up->execute([mb_substr($solucao, 0, 1000), $chamadoId]);
        if ($up->rowCount() === 1) {
            $pdo->prepare('DELETE FROM notificacoes WHERE chave IN (?, ?)')->execute(['chamado-novo:' . $chamadoId, 'chamado-enviado:' . $chamadoId]);
        }
    } catch (Throwable $e) {
        error_log('LabSchedule fecharChamadoMais32SeVazio: ' . $e->getMessage());
    }
}

function periodosLiberados(string $de, string $ate): array
{
    $pdo = bancoReservas();
    if (!$pdo) return [];
    try {
        $st = $pdo->prepare('SELECT lab, data, periodo FROM reservas_liberadas WHERE data BETWEEN ? AND ?');
        $st->execute([$de, $ate]);
        $mapa = [];
        foreach ($st->fetchAll() as $l) {
            $mapa[$l['lab'] . '|' . $l['data'] . '|' . $l['periodo']] = true;
        }
        return $mapa;
    } catch (Throwable $e) {
        error_log('LabSchedule: ' . $e->getMessage());
        return [];
    }
}

// libera (ou cancela) o horário fixo só naquele dia
function liberarPeriodo(string $lab, string $data, string $periodo, string $por): void
{
    $pdo = bancoReservas();
    if (!$pdo) throw new RuntimeException('banco indisponível');
    $pdo->prepare('INSERT IGNORE INTO reservas_liberadas (lab, data, periodo, por) VALUES (?,?,?,?)')
        ->execute([$lab, $data, $periodo, mb_substr($por, 0, 120)]);
}

// desfaz uma liberação (usado quando a gravação seguinte falha)
function desfazerLiberacao(string $lab, string $data, string $periodo): void
{
    $pdo = bancoReservas();
    if (!$pdo) return;
    $pdo->prepare('DELETE FROM reservas_liberadas WHERE lab = ? AND data = ? AND periodo = ?')->execute([$lab, $data, $periodo]);
}

// iDs dos equipamentos que estão em manutenção
function equipamentosEmManutencao(): array
{
    $pdo = bancoReservas();
    if (!$pdo) return [];
    try {
        return array_map('intval', $pdo->query("SELECT id FROM equipamentos WHERE status = 'manutencao'")->fetchAll(PDO::FETCH_COLUMN));
    } catch (Throwable $e) {
        error_log('LabSchedule: ' . $e->getMessage());
        return [];
    }
}

// motivo e data de cada manutenção em andamento
function descricoesManutencao(): array
{
    $pdo = bancoReservas();
    if (!$pdo) return [];
    try {
        $mapa = [];
        foreach ($pdo->query('SELECT equip_id, descricao, desde, usuario_id FROM equip_manutencao')->fetchAll() as $l) {
            $mapa[(int)$l['equip_id']] = ['descricao' => (string)($l['descricao'] ?? ''), 'desde' => $l['desde'], 'usuario_id' => (int)($l['usuario_id'] ?? 0)];
        }
        return $mapa;
    } catch (Throwable $e) {
        error_log('LabSchedule: ' . $e->getMessage());
        return [];
    }
}

// marca (ou desmarca) um equipamento em manutenção
function definirManutencao(int $equipId, bool $emManutencao, ?string $descricao = null, ?int $usuarioId = null): void
{
    $pdo = bancoReservas();
    if (!$pdo) throw new RuntimeException('banco indisponível');
    $usuarioId ??= ((int)($_SESSION['uid'] ?? 0)) ?: null;

    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare('UPDATE equipamentos SET status = ? WHERE id = ?');
        $st->execute([$emManutencao ? 'manutencao' : 'disponivel', $equipId]);
        if ($emManutencao) {
            $pdo->prepare('INSERT INTO equip_manutencao (equip_id, descricao, usuario_id) VALUES (?,?,?)
                           ON DUPLICATE KEY UPDATE descricao = VALUES(descricao), usuario_id = VALUES(usuario_id)')
                ->execute([$equipId, $descricao, $usuarioId]);
        } else {
            $pdo->prepare('DELETE FROM equip_manutencao WHERE equip_id = ?')->execute([$equipId]);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

/* confirmação dos agendamentos */

// linha do Diário público escrita pelo sistema (autor "Sistema")
function diarioDoSistema(PDO $pdo, string $texto, int $quando, ?int $alvoId = null): void
{
    try {
        $pdo->prepare("INSERT INTO diario (quando, texto, autor, autor_nome, usuario_alvo) VALUES (?, ?, 'Sistema', '', ?)")
            ->execute([date('Y-m-d H:i:s', $quando), mb_substr($texto, 0, 255), $alvoId > 0 ? $alvoId : null]);
    } catch (Throwable $e) {
        error_log('LabSchedule diário: ' . $e->getMessage());
    }
}

function processarConfirmacoes(): void
{
    static $feito = false;
    if ($feito) return;
    $feito = true;

    $pdo = bancoReservas();
    if (!$pdo) return;

    $periodos = ['m' => 'manhã', 't' => 'tarde', 'n' => 'noite'];
    try {
        $linhas = $pdo->query("SELECT a.id, a.data, a.periodo, a.turma, a.resp, a.usuario_id, a.prazo_confirmacao, a.lembrete_enviado_em,
                                      a.mais32, a.mais32_aceito_em, a.alunos_faixa,
                                      COALESCE(l.nome, a.lab) AS lab_nome
                               FROM agendamentos a LEFT JOIN laboratorios l ON l.slug = a.lab
                               WHERE a.status_confirmacao = 'Pendente'")->fetchAll();
        $agora = time();
        foreach ($linhas as $l) {
            if (empty($l['prazo_confirmacao'])) continue;
            if (!empty($l['mais32']) && empty($l['mais32_aceito_em'])) continue;   // pedido de 32+ que espera o técnico: tratado mais abaixo
            $prazo  = strtotime($l['prazo_confirmacao']);
            $quando = date('d/m', strtotime($l['data'])) . ' (' . ($periodos[$l['periodo']] ?? $l['periodo']) . ')';

            if ($agora >= $prazo) {
                // técnico com 32+ dentro de 24 h: o prazo era de 1 h (o normal seria início - 24 h)
                $tecnico32Curto = empty($l['mais32']) && ($l['alunos_faixa'] ?? '') === FAIXA_MAIS_32
                    && (inicioDaReserva($l['data'], $l['periodo']) - $prazo) < CONFIRMAR_ANTES_HORAS * 3600;
                $motivo = $tecnico32Curto ? 'Cancelado automaticamente: o agendamento para 32+ alunos não foi confirmado em até 1 h.' : null;
                if (cancelarReserva((int)$l['id'], 'Sistema', date('Y-m-d H:i:s', $prazo), $motivo)) {
                    diarioDoSistema($pdo, 'Agendamento cancelado pelo sistema por falta de confirmação: '
                        . $l['turma'] . ' no ' . $l['lab_nome'] . ', ' . $quando . '.', $agora);
                    if ($tecnico32Curto && !empty($l['usuario_id'])) {   // aviso de atenção ao técnico que não confirmou
                        notificar((int)$l['usuario_id'], 'atencao', 'Atenção: agendamento 32+ cancelado',
                            $l['turma'] . ' (' . $l['lab_nome'] . ', ' . $quando . ') foi cancelado porque você não confirmou o uso em até 1 h. Os alunos foram avisados do cancelamento.',
                            'meus_agendamentos.php', 'mais32-tec-expirou:' . $l['id']);
                    }
                }
            } elseif ($agora >= $prazo - LEMBRETE_CONFIRMACAO_MIN * 60 && $l['lembrete_enviado_em'] === null) {
                $st = $pdo->prepare('UPDATE agendamentos SET lembrete_enviado_em = ? WHERE id = ? AND lembrete_enviado_em IS NULL');
                $st->execute([date('Y-m-d H:i:s', $prazo - LEMBRETE_CONFIRMACAO_MIN * 60), (int)$l['id']]);
                if ($st->rowCount() === 1) {
                    diarioDoSistema($pdo, 'Lembrete enviado a ' . $l['resp'] . ': confirme em até ' . LEMBRETE_CONFIRMACAO_MIN
                        . ' minutos o agendamento de ' . $l['turma'] . ' no ' . $l['lab_nome'] . ', ' . $quando
                        . ', ou ele será cancelado.', $agora, !empty($l['usuario_id']) ? (int)$l['usuario_id'] : null);
                    if (!empty($l['usuario_id'])) {   // e o aviso no sino do dono
                        notificar((int)$l['usuario_id'], 'agendamento', 'Confirme seu agendamento',
                            'Confirme em até ' . LEMBRETE_CONFIRMACAO_MIN . ' minutos: ' . $l['turma'] . ' (' . $l['lab_nome'] . ', ' . $quando
                            . '). Senão ele será cancelado automaticamente.', 'meus_agendamentos.php', 'lembrete:' . $l['id']);
                    }
                }
            }
        }

        // pedido de 32+ sem resposta do técnico até o início do horário: o sistema cancela (e isso não conta como falta do professor)
        $pedidos = $pdo->query("SELECT a.id, a.data, a.periodo, a.turma, a.resp, a.usuario_id, a.chamado_id, a.prazo_confirmacao, COALESCE(l.nome, a.lab) AS lab_nome
                                FROM agendamentos a LEFT JOIN laboratorios l ON l.slug = a.lab
                                WHERE a.mais32 = 1 AND a.mais32_aceito_em IS NULL AND a.status_confirmacao = 'Pendente' AND a.checkin_em IS NULL")->fetchAll();
        foreach ($pedidos as $p) {
            $inicio = inicioDaReserva($p['data'], $p['periodo']);
            $limite = !empty($p['prazo_confirmacao']) ? min($inicio, strtotime($p['prazo_confirmacao'])) : $inicio;   // dentro de 24 h: 1 h para o técnico responder
            if ($agora < $limite) continue;
            $st = $pdo->prepare("UPDATE agendamentos SET status_confirmacao = 'Cancelado', cancelado_em = ?, cancelado_por = 'Sistema' WHERE id = ? AND status_confirmacao = 'Pendente'");
            $st->execute([date('Y-m-d H:i:s', $limite), (int)$p['id']]);   // nunca depois do início: não vira falta de check-in
            if ($st->rowCount() !== 1) continue;
            $quandoTxt = quandoReserva($p['data'], $p['periodo']);
            $janelaTxt = !empty($p['prazo_confirmacao']) ? 'em 1 hora' : 'até o início do horário';
            if (!empty($p['usuario_id'])) {
                notificar((int)$p['usuario_id'], 'agendamento', 'Pedido de 32+ alunos cancelado',
                    $p['turma'] . ' (' . $p['lab_nome'] . ', ' . $quandoTxt . '): nenhum técnico respondeu ' . $janelaTxt . ', então o sistema cancelou. Se ainda precisar, abra um pedido em Ajuda → Suporte técnico.',
                    'meus_agendamentos.php', 'mais32-expirou:' . $p['id']);
            }
            // atenção para os técnicos: só os que estavam de plantão na janela; sem plantão, todos
            $alvo = tecnicosParaAtencao($limite - MAIS32_JANELA_SEGUNDOS, $limite);
            foreach ($alvo['ids'] as $tid) {
                notificar($tid, $alvo['plantao'] ? 'advertencia' : 'atencao', $alvo['plantao'] ? 'Advertência: pedido de 32+ sem resposta' : 'Atenção: pedido de 32+ sem resposta',
                    ($alvo['plantao'] ? 'Você estava de plantão e o pedido ' : 'O pedido ') . 'de ' . ($p['resp'] ?: 'um professor') . ' (' . $p['turma'] . ', ' . $p['lab_nome'] . ', ' . $quandoTxt
                    . ') não foi atendido ' . $janelaTxt . ' e foi cancelado automaticamente. Quem está de plantão deve, no mínimo, responder às solicitações.',
                    'chamados.php', 'mais32-sem-resposta:' . $p['id']);
            }
            diarioDoSistema($pdo, 'Pedido de 32+ alunos cancelado pelo sistema (sem resposta do técnico): ' . $p['turma'] . ' no ' . $p['lab_nome'] . ', ' . $quandoTxt . '.', $agora, !empty($p['usuario_id']) ? (int)$p['usuario_id'] : null);
            if (!empty($p['chamado_id'])) fecharChamadoMais32SeVazio($pdo, (int)$p['chamado_id'], 'Nenhum técnico respondeu até o início do horário: pedido cancelado pelo sistema.');
        }
    } catch (Throwable $e) {
        error_log('LabSchedule confirmações: ' . $e->getMessage());
    }
    try {
        avisarChamadosSemResposta($pdo);
    } catch (Throwable $e) {
        error_log('LabSchedule chamados sem resposta: ' . $e->getMessage());
    }
    processarFaltasCheckin($pdo);
}

/* faltas de check-in: 3ª avisa, 4ª suspende */

const FALTAS_CHECKIN_AVISO     = 3;
const FALTAS_CHECKIN_SUSPENSAO = 4;

// falta: agendamento confirmado de professor sem check-in após 15 min de tolerância
function processarFaltasCheckin(PDO $pdo): void
{
    if (PHP_SAPI !== 'cli') {   // no máximo uma vez por minuto por sessão
        if (time() - (int)($_SESSION['faltas_checkin_ts'] ?? 0) < 60) return;
        $_SESSION['faltas_checkin_ts'] = time();
    }

    try {
        require_once __DIR__ . '/usuarios.php';   // suspenderConta()
        $agora = time();
        $tolerancia = (defined('TOLERANCIA_MIN') ? TOLERANCIA_MIN : 15) * 60;

        $st = $pdo->prepare("SELECT a.id, a.data, a.periodo, a.status_confirmacao, a.cancelado_em, u.id AS uid, u.nome, u.suspensa_em
            FROM agendamentos a
            JOIN usuarios u ON u.email = a.dono_email AND u.perfil = 'Professor'
            LEFT JOIN faltas_checkin f ON f.agendamento_id = a.id
            WHERE f.id IS NULL AND a.checkin_em IS NULL AND a.status_confirmacao IN ('Confirmado', 'Cancelado')
              AND a.data >= ? AND a.data <= ?");
        $st->execute([date('Y-m-d', strtotime('-45 days')), date('Y-m-d')]);

        $faltas = [];
        foreach ($st->fetchAll() as $l) {
            $limite = inicioDaReserva($l['data'], $l['periodo']) + $tolerancia;
            if ($l['status_confirmacao'] === 'Confirmado') {
                if ($agora < $limite) continue;   // ainda dá tempo de fazer o check-in
            } elseif (empty($l['cancelado_em']) || strtotime($l['cancelado_em']) < $limite) {
                continue;                          // cancelada a tempo (antes do fim da tolerância): não é falta
            }
            $l['_ts'] = $limite;
            $faltas[] = $l;
        }
        usort($faltas, fn ($a, $b) => $a['_ts'] <=> $b['_ts']);

        $insere  = $pdo->prepare('INSERT IGNORE INTO faltas_checkin (agendamento_id, usuario_id, registrada_em, penalizada_em) VALUES (?,?,?,?)');
        $conta   = $pdo->prepare('SELECT COUNT(*) FROM faltas_checkin WHERE usuario_id = ? AND penalizada_em IS NULL');
        $suspensos = [];   // quem já está (ou acabou de ficar) suspenso: as faltas dessa fase não acumulam para a próxima
        foreach ($faltas as $f) {
            $uid = (int)$f['uid'];
            $parado = !empty($f['suspensa_em']) || isset($suspensos[$uid]);
            $insere->execute([(int)$f['id'], $uid, date('Y-m-d H:i:s'), $parado ? date('Y-m-d H:i:s') : null]);
            if ($insere->rowCount() !== 1 || $parado) continue;   // outro processo já registrou, ou a conta está suspensa

            $conta->execute([$uid]);
            $total = (int)$conta->fetchColumn();

            if ($total === FALTAS_CHECKIN_AVISO) {
                notificar($uid, 'conta', 'Atenção: ' . FALTAS_CHECKIN_AVISO . ' agendamentos sem check-in',
                    'Você deixou ' . FALTAS_CHECKIN_AVISO . ' agendamentos sem check-in. Na ' . FALTAS_CHECKIN_SUSPENSAO . 'ª vez a sua conta será suspensa automaticamente (termos de uso). '
                    . 'Faça o check-in ao chegar ou cancele com ' . CANCELAR_ANTES_HORAS . ' h de antecedência.',
                    'meus_agendamentos.php', 'faltas-aviso:' . $uid . ':' . (int)$f['id']);
                diarioDoSistema($pdo, 'Conta com aviso automático: ' . $f['nome'] . ' (Professor), ' . FALTAS_CHECKIN_AVISO . ' agendamentos sem check-in.', $agora);
            } elseif ($total >= FALTAS_CHECKIN_SUSPENSAO) {
                $datas = $pdo->prepare('SELECT a.data FROM faltas_checkin fc JOIN agendamentos a ON a.id = fc.agendamento_id
                    WHERE fc.usuario_id = ? AND fc.penalizada_em IS NULL ORDER BY a.data');
                $datas->execute([$uid]);
                $lista = implode(', ', array_map(fn ($d) => date('d/m', strtotime($d)), $datas->fetchAll(PDO::FETCH_COLUMN)));
                $motivo = mb_substr('Suspensão automática: ' . $total . ' agendamentos sem check-in (' . $lista . ').', 0, 300);

                if (suspenderConta($uid, null, $motivo)) {
                    notificar($uid, 'conta', 'Sua conta foi suspensa',
                        'O sistema suspendeu a sua conta (termos de uso). Motivo: ' . $motivo . ' Você tem o direito de se manifestar: toque aqui e envie a sua explicação.',
                        'conta_suspensa.php', 'suspensao:' . time());
                    notificarPerfil('Técnico', 'conta', 'Conta suspensa automaticamente',
                        $f['nome'] . ' (Professor) chegou a ' . $total . ' agendamentos sem check-in e foi suspenso(a) pelo sistema. A explicação dele(a) chegará em Chamados.',
                        'gerenciar_perfis.php', 'suspensao-auto:' . $uid . ':' . time());
                    diarioDoSistema($pdo, 'Conta suspensa automaticamente: ' . $f['nome'] . ' (Professor), ' . $total . ' agendamentos sem check-in.', $agora);
                }
                $pdo->prepare('UPDATE faltas_checkin SET penalizada_em = ? WHERE usuario_id = ? AND penalizada_em IS NULL')
                    ->execute([date('Y-m-d H:i:s'), $uid]);   // este ciclo de faltas já virou suspensão
                $suspensos[$uid] = true;
            }
        }
    } catch (Throwable $e) {
        error_log('LabSchedule faltas de check-in: ' . $e->getMessage());
    }
}

function lembretesDeConfirmacao(string $dono): array
{
    $pdo = bancoReservas();
    if (!$pdo || $dono === '') return [];
    try {
        $st = $pdo->prepare("SELECT a.id, a.turma, a.prazo_confirmacao, COALESCE(l.nome, a.lab) AS lab_nome
                             FROM agendamentos a LEFT JOIN laboratorios l ON l.slug = a.lab
                             WHERE a.dono_email = ? AND a.status_confirmacao = 'Pendente' AND a.prazo_confirmacao IS NOT NULL
                             ORDER BY a.prazo_confirmacao");
        $st->execute([$dono]);
        $agora = time();
        $lista = [];
        foreach ($st->fetchAll() as $l) {
            $prazo = strtotime($l['prazo_confirmacao']);
            if ($agora >= $prazo - LEMBRETE_CONFIRMACAO_MIN * 60 && $agora < $prazo) {
                $lista[] = ['id' => (int)$l['id'], 'turma' => $l['turma'], 'lab_nome' => $l['lab_nome'],
                            'prazo_ts' => $prazo, 'restante_min' => max(1, (int)ceil(($prazo - $agora) / 60))];
            }
        }
        return $lista;
    } catch (Throwable $e) {
        error_log('LabSchedule: ' . $e->getMessage());
        return [];
    }
}

require_once __DIR__ . '/notificacoes_dados.php';   // notificar(): carregado no fim porque ele também usa este arquivo
require_once __DIR__ . '/bloqueios.php';   // labBloqueado(): carregado no fim porque ele também usa este arquivo
