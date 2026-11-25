<?php
/* bloqueios.php - regras e dados do bloqueio de laboratório. */

require_once __DIR__ . '/reservas_banco.php';
require_once __DIR__ . '/turmas.php';

/* consulta */
// Bloqueios que ainda valem (data final de hoje em diante), com cache durante a requisição
function bloqueiosAtivos(bool $recarregar = false): array
{
    static $cache = null;
    if ($recarregar) $cache = null;
    if ($cache !== null) return $cache;
    $cache = [];
    $pdo = bancoReservas();
    if (!$pdo) return $cache;
    try {
        $st = $pdo->prepare('SELECT b.id, b.lab, b.data_inicio, b.data_fim, b.periodo, b.motivo, b.criado_em, u.nome AS criado_por_nome
                             FROM bloqueios_laboratorio b LEFT JOIN usuarios u ON u.id = b.criado_por
                             WHERE b.data_fim >= ? ORDER BY b.data_inicio, b.lab');
        $st->execute([date('Y-m-d')]);
        $cache = $st->fetchAll();
    } catch (Throwable $e) {
        error_log('LabSchedule bloqueios: ' . $e->getMessage());
    }
    return $cache;
}

function bloqueiosEntre(string $inicioYmd, string $fimYmd): array
{
    $pdo = bancoReservas();
    if (!$pdo) return [];
    try {
        $st = $pdo->prepare('SELECT id, lab, data_inicio, data_fim, periodo, motivo FROM bloqueios_laboratorio
                             WHERE data_inicio <= ? AND data_fim >= ? ORDER BY data_inicio, lab');
        $st->execute([$fimYmd, $inicioYmd]);
        return $st->fetchAll();
    } catch (Throwable $e) {
        error_log('LabSchedule bloqueios: ' . $e->getMessage());
        return [];
    }
}

// o bloqueio (da lista) que cobre esse laboratório, dia e período; null se estiver liberado
function bloqueioDoHorario(array $bloqueios, string $lab, string $data, string $periodo): ?array
{
    foreach ($bloqueios as $b) {
        if ($b['lab'] !== $lab || $data < $b['data_inicio'] || $data > $b['data_fim']) continue;
        if ($b['periodo'] === null || $b['periodo'] === '' || $b['periodo'] === $periodo) return $b;
    }
    return null;
}

// atalho
function labBloqueado(string $lab, string $data, string $periodo): ?array
{
    return bloqueioDoHorario(bloqueiosAtivos(), $lab, $data, $periodo);
}

// "Dia todo" ou "Manhã (7:45–11:00)"
function rotuloDoBloqueio(?string $periodo): string
{
    return ($periodo === null || $periodo === '') ? 'Dia todo' : rotuloDoPeriodo($periodo);
}

// "20/11" ou "20/11 a 22/11"
function datasDoBloqueio(array $b): string
{
    $a = date('d/m', strtotime($b['data_inicio']));
    $z = date('d/m', strtotime($b['data_fim']));
    return $a === $z ? $a : $a . ' a ' . $z;
}

/* aplicar e remover */
// reservas gravadas no banco, ainda sem check-in, que caem dentro do bloqueio
function reservasNoBloqueio(string $lab, string $ini, string $fim, ?string $periodo): array
{
    $pdo = bancoReservas();
    if (!$pdo) return [];
    $sql = "SELECT id, data, periodo, turma FROM agendamentos
            WHERE lab = ? AND data BETWEEN ? AND ? AND status_confirmacao <> 'Cancelado' AND checkin_em IS NULL";
    $params = [$lab, $ini, $fim];
    if ($periodo !== null && $periodo !== '') { $sql .= ' AND periodo = ?'; $params[] = $periodo; }
    $st = $pdo->prepare($sql . ' ORDER BY data, periodo');
    $st->execute($params);
    return $st->fetchAll();
}

function aplicarBloqueio(string $lab, string $ini, string $fim, ?string $periodo, string $motivo, bool $cancelarExistentes, int $autorId, string $autorNome, bool $avisarGeral = true): array
{
    $pdo = bancoReservas();
    if (!$pdo) throw new RuntimeException('banco indisponível');
    $periodo = ($periodo === '' ? null : $periodo);

    $pdo->prepare('INSERT INTO bloqueios_laboratorio (lab, data_inicio, data_fim, periodo, motivo, criado_por) VALUES (?,?,?,?,?,?)')
        ->execute([$lab, $ini, $fim, $periodo, mb_substr($motivo, 0, 200), $autorId > 0 ? $autorId : null]);
    $id = (int)$pdo->lastInsertId();
    bloqueiosAtivos(true);

    $nomeLab = nomeLabPorSlug($lab);
    $quando  = datasDoBloqueio(['data_inicio' => $ini, 'data_fim' => $fim]) . ' · ' . mb_strtolower(rotuloDoBloqueio($periodo));

    // agendamentos que já existiam
    $canceladas = 0;
    if ($cancelarExistentes) {
        foreach (reservasNoBloqueio($lab, $ini, $fim, $periodo) as $r) {
            if (cancelarReserva((int)$r['id'], $autorNome . ' (bloqueio do laboratório)')) $canceladas++;
        }
    }

    // turmas dos horários fixos (exemplos que se repetem toda semana) que caem no bloqueio
    $turmasAvisadas = 0;
    {
        require_once __DIR__ . '/catalogo.php';
        $fixos = catalogoHorariosFixos();
        $dia = strtotime($ini);
        $limite = strtotime($fim);
        for ($n = 0; $dia <= $limite && $n < 400; $n++, $dia = strtotime('+1 day', $dia)) {
            $semana = (int)date('N', $dia) - 1;   // 0 = segunda ... 4 = sexta
            if ($semana > 4) continue;
            $data = date('Y-m-d', $dia);
            foreach ($fixos as $f) {
                if ($f['lab'] !== $lab || (int)$f['dia'] !== $semana) continue;
                if ($periodo !== null && $f['periodo'] !== $periodo) continue;
                $turmasAvisadas += notificarTurma((string)$f['turma'], 'aula', 'Aula afetada: laboratório bloqueado',
                    "Turma {$f['turma']}: o $nomeLab está bloqueado em " . quandoReserva($data, $f['periodo']) . ". Motivo: $motivo. Procure a coordenação.",
                    linkAgenda($lab, $data), 'bloqueio:' . $id . ':' . $data . ':' . $f['periodo']);
            }
        }
    }

    // professores e técnicos (no bloqueio de todos os laboratórios sai um aviso só: avisarBloqueioDeTodos)
    if ($avisarGeral) {
        $texto = "$nomeLab bloqueado ($quando). Motivo: $motivo.";
        notificarPerfil('Professor', 'agendamento', 'Laboratório bloqueado', $texto . ' Não dá para agendar nesse período.', 'agenda.php?lab=' . rawurlencode($lab), 'bloqueio:' . $id);
        notificarPerfil('Técnico', 'agendamento', 'Laboratório bloqueado', $texto, 'bloqueios.php', 'bloqueio:' . $id, $autorId > 0 ? $autorId : null);
    }

    return ['id' => $id, 'canceladas' => $canceladas, 'turmas_avisadas' => $turmasAvisadas];
}

// remove o bloqueio (o laboratório volta a aceitar agendamentos)
function removerBloqueio(int $id, int $autorId, bool $avisarGeral = true): ?array
{
    $pdo = bancoReservas();
    if (!$pdo) throw new RuntimeException('banco indisponível');
    $st = $pdo->prepare('SELECT id, lab, data_inicio, data_fim, periodo, motivo FROM bloqueios_laboratorio WHERE id = ?');
    $st->execute([$id]);
    $b = $st->fetch();
    if (!$b) return null;
    $pdo->prepare('DELETE FROM bloqueios_laboratorio WHERE id = ?')->execute([$id]);
    bloqueiosAtivos(true);

    if ($avisarGeral) {
        $texto = nomeLabPorSlug($b['lab']) . ' foi liberado de novo (' . datasDoBloqueio($b) . ' · ' . mb_strtolower(rotuloDoBloqueio($b['periodo'])) . ').';
        notificarPerfil('Professor', 'agendamento', 'Laboratório liberado', $texto . ' Já dá para agendar.', 'agenda.php?lab=' . rawurlencode($b['lab']), 'bloqueio-fim:' . $id);
        notificarPerfil('Técnico', 'agendamento', 'Laboratório liberado', $texto, 'bloqueios.php', 'bloqueio-fim:' . $id, $autorId > 0 ? $autorId : null);
    }
    return $b;
}

/* todos os laboratórios de uma vez (férias, recesso, feriadão) */
const BLOQUEIO_TODOS = '__todos__';

// um aviso só para professores e técnicos, em vez de um por laboratório
function avisarBloqueioDeTodos(int $idChave, string $ini, string $fim, ?string $periodo, string $motivo, int $autorId): void
{
    $quando = datasDoBloqueio(['data_inicio' => $ini, 'data_fim' => $fim]) . ' · ' . mb_strtolower(rotuloDoBloqueio($periodo));
    $texto  = "Todos os laboratórios bloqueados ($quando). Motivo: $motivo.";
    notificarPerfil('Professor', 'agendamento', 'Laboratórios bloqueados', $texto . ' Não dá para agendar nesse período.', 'agenda.php', 'bloqueio:' . $idChave);
    notificarPerfil('Técnico', 'agendamento', 'Laboratórios bloqueados', $texto, 'bloqueios.php', 'bloqueio:' . $idChave, $autorId > 0 ? $autorId : null);
}

function avisarLiberacaoDeTodos(int $idChave, array $b, int $autorId): void
{
    $texto = 'Todos os laboratórios foram liberados de novo (' . datasDoBloqueio($b) . ' · ' . mb_strtolower(rotuloDoBloqueio($b['periodo'])) . ').';
    notificarPerfil('Professor', 'agendamento', 'Laboratórios liberados', $texto . ' Já dá para agendar.', 'agenda.php', 'bloqueio-fim:' . $idChave);
    notificarPerfil('Técnico', 'agendamento', 'Laboratórios liberados', $texto, 'bloqueios.php', 'bloqueio-fim:' . $idChave, $autorId > 0 ? $autorId : null);
}
