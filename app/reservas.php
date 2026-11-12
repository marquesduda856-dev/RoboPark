<?php
require_once __DIR__ . '/banco/migracao.php';

const SQL_CODIGO_EQUIP = "COALESCE(e.patrimonio, CONCAT('EQP-', e.id))";

function bancoReservas(): ?PDO
{
    static $tentou = false, $pdo = null;
    if ($tentou) return $pdo;
    $tentou = true;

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
    ];
}

function reservasSalvas(string $de, string $ate): array
{
    $pdo = bancoReservas();
    if (!$pdo) return [];
    try {
        $st = $pdo->prepare(SQL_RESERVAS . ' WHERE a.data BETWEEN ? AND ? ORDER BY a.data, a.periodo');
        $st->execute([$de, $ate]);
        return array_map('normalizarReserva', $st->fetchAll());
    } catch (Throwable $e) {
        error_log('LabSchedule: ' . $e->getMessage());
        return [];
    }
}

function reservaPorId(int $id): ?array
{
    $pdo = bancoReservas();
    if (!$pdo) return null;
    $st = $pdo->prepare(SQL_RESERVAS . ' WHERE a.id = ?');
    $st->execute([$id]);
    $linha = $st->fetch();
    return $linha ? normalizarReserva($linha) : null;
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

function usuarioIdPorEmail(PDO $pdo, string $email): ?int
{
    if ($email === '') return null;
    $st = $pdo->prepare('SELECT id FROM usuarios WHERE email = ?');
    $st->execute([$email]);
    $id = $st->fetchColumn();
    return $id === false ? null : (int)$id;
}

function gravarEquipamentosDaReserva(PDO $pdo, int $agendamentoId, array $codigos, array $mapaIds): void
{
    $pdo->prepare('DELETE FROM agendamento_equipamentos WHERE agendamento_id = ?')->execute([$agendamentoId]);
    $liga = $pdo->prepare('INSERT IGNORE INTO agendamento_equipamentos (agendamento_id, equipamento_id) VALUES (?, ?)');
    foreach ($codigos as $codigo) {
        if (isset($mapaIds[$codigo])) $liga->execute([$agendamentoId, $mapaIds[$codigo]]);
    }
}

function inserirReservas(array $novas): ?string
{
    $pdo = bancoReservas();
    if (!$pdo) throw new RuntimeException('banco indisponível');

    $codigos = [];
    foreach ($novas as $n) $codigos = array_merge($codigos, $n['equip']);
    $mapaIds = idsDosEquipamentos($pdo, $codigos);

    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare("INSERT INTO agendamentos (lab, data, periodo, turma, dono_email, resp, usuario_id, status_confirmacao, confirmado_em)
                             VALUES (?,?,?,?,?,?,?, 'Confirmado', ?)");
        foreach ($novas as $n) {
            $st->execute([$n['lab'], $n['data'], $n['periodo'], $n['turma'], $n['dono'], $n['resp'],
                          usuarioIdPorEmail($pdo, (string)$n['dono']), date('Y-m-d H:i:s')]);
            $id = (int)$pdo->lastInsertId();
            gravarEquipamentosDaReserva($pdo, $id, $n['equip'], $mapaIds);
        }
        $pdo->commit();
        return null;
    } catch (PDOException $e) {
        $pdo->rollBack();
        if ($e->getCode() === '23000') return 'ocupado';
        throw $e;
    }
}

function gravarCheckin(int $id, string $quando): bool
{
    $pdo = bancoReservas();
    if (!$pdo) return false;
    $st = $pdo->prepare('UPDATE agendamentos SET checkin_em = ? WHERE id = ? AND checkin_em IS NULL');
    $st->execute([$quando, $id]);
    return $st->rowCount() === 1;
}

function gravarCheckout(int $id, string $quando): bool
{
    $pdo = bancoReservas();
    if (!$pdo) return false;
    $st = $pdo->prepare('UPDATE agendamentos SET checkout_em = ? WHERE id = ? AND checkin_em IS NOT NULL AND checkout_em IS NULL');
    $st->execute([$quando, $id]);
    return $st->rowCount() === 1;
}

function cancelarReserva(int $id): bool
{
    $pdo = bancoReservas();
    if (!$pdo) return false;
    $st = $pdo->prepare('DELETE FROM agendamentos WHERE id = ? AND checkin_em IS NULL');
    $st->execute([$id]);
    return $st->rowCount() === 1;
}

function moverReserva(int $id, string $lab, string $data, string $periodo, array $equip): ?string
{
    $pdo = bancoReservas();
    if (!$pdo) throw new RuntimeException('banco indisponível');
    $mapaIds = idsDosEquipamentos($pdo, $equip);

    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare('SELECT checkin_em FROM agendamentos WHERE id = ? FOR UPDATE');
        $st->execute([$id]);
        $linha = $st->fetch();
        if (!$linha || $linha['checkin_em'] !== null) {
            $pdo->rollBack();
            return 'indisponivel';
        }
        $pdo->prepare('UPDATE agendamentos SET lab = ?, data = ?, periodo = ? WHERE id = ?')->execute([$lab, $data, $periodo, $id]);
        gravarEquipamentosDaReserva($pdo, $id, $equip, $mapaIds);
        $pdo->commit();
        return null;
    } catch (PDOException $e) {
        $pdo->rollBack();
        if ($e->getCode() === '23000') return 'ocupado';
        throw $e;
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

function liberarPeriodo(string $lab, string $data, string $periodo, string $por): void
{
    $pdo = bancoReservas();
    if (!$pdo) throw new RuntimeException('banco indisponível');
    $pdo->prepare('INSERT IGNORE INTO reservas_liberadas (lab, data, periodo, por) VALUES (?,?,?,?)')
        ->execute([$lab, $data, $periodo, mb_substr($por, 0, 120)]);
}

function desfazerLiberacao(string $lab, string $data, string $periodo): void
{
    $pdo = bancoReservas();
    if (!$pdo) return;
    $pdo->prepare('DELETE FROM reservas_liberadas WHERE lab = ? AND data = ? AND periodo = ?')->execute([$lab, $data, $periodo]);
}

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
