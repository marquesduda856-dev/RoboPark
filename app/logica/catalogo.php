<?php
/* catalogo.php - laboratórios, equipamentos e horários fixos lidos do banco. */

require_once __DIR__ . '/../banco/seed.php';
require_once __DIR__ . '/reservas_banco.php';

/* laboratórios */
// laboratórios
function catalogoLabs(): array
{
    $pdo = bancoReservas();
    if ($pdo) {
        try {
            $mapa = [];
            foreach ($pdo->query('SELECT slug, nome FROM laboratorios ORDER BY nome')->fetchAll() as $l) {
                $mapa[$l['slug']] = $l['nome'];
            }
            if ($mapa) return $mapa;
        } catch (Throwable $e) {
            error_log('LabSchedule catálogo: ' . $e->getMessage());
        }
    }
    return array_map(fn ($l) => $l[0], seedDados()['laboratorios']);
}

// capacidade de cada laboratório
function catalogoCapacidades(): array
{
    $pdo = bancoReservas();
    if ($pdo) {
        try {
            $mapa = [];
            foreach ($pdo->query('SELECT slug, capacidade FROM laboratorios')->fetchAll() as $l) {
                $mapa[$l['slug']] = (int)$l['capacidade'];
            }
            if ($mapa) return $mapa;
        } catch (Throwable $e) {
            error_log('LabSchedule catálogo: ' . $e->getMessage());
        }
    }
    return array_map(fn ($l) => $l[2], seedDados()['laboratorios']);
}

/* equipamentos */
// Equipamentos
function catalogoEquipamentos(): array
{
    $lista = [];
    $pdo = bancoReservas();
    if ($pdo) {
        try {
            $sql = 'SELECT e.id, e.nome, ' . SQL_CODIGO_EQUIP . ' AS codigo, l.nome AS lab, l.slug AS lab_slug, e.status
                    FROM equipamentos e JOIN laboratorios l ON l.id = e.laboratorio_id ORDER BY l.nome, e.id';
            foreach ($pdo->query($sql)->fetchAll() as $e) {
                $lista[] = ['id' => (int)$e['id'], 'nome' => $e['nome'], 'codigo' => $e['codigo'],
                            'lab' => $e['lab'], 'lab_slug' => $e['lab_slug'], 'status' => $e['status']];
            }
        } catch (Throwable $e) {
            error_log('LabSchedule catálogo: ' . $e->getMessage());
            $lista = [];
        }
    }
    if (!$lista) {   // banco fora do ar: dados iniciais
        $seed = seedDados();
        $id = 0;
        foreach ($seed['equipamentos'] as $codigo => [$nome, $slugLab, $status]) {
            $lista[] = ['id' => ++$id, 'nome' => $nome, 'codigo' => $codigo,
                        'lab' => $seed['laboratorios'][$slugLab][0] ?? $slugLab, 'lab_slug' => $slugLab, 'status' => $status];
        }
        return $lista;
    }

    // "Em uso" de verdade: equipamento de uma reserva com check-in feito e sem check-out
    $emUso = [];
    foreach (labsEmUso() as $reserva) {
        foreach ($reserva['equip'] as $codigo) $emUso[$codigo] = true;
    }
    foreach ($lista as $k => $eq) {
        if ($eq['status'] === 'disponivel' && isset($emUso[$eq['codigo']])) $lista[$k]['status'] = 'em-uso';
        if ($eq['status'] === 'em-uso' && !isset($emUso[$eq['codigo']])) $lista[$k]['status'] = 'disponivel';
    }
    return $lista;
}

/* horários fixos */
// horário fixo semanal
function catalogoHorariosFixos(): array
{
    $pdo = bancoReservas();
    if ($pdo) {
        try {
            $lista = [];
            foreach ($pdo->query('SELECT lab, dia, periodo, turma, resp, equip, sem_checkin FROM horarios_fixos ORDER BY id')->fetchAll() as $h) {
                $lista[] = [
                    'lab' => $h['lab'], 'dia' => (int)$h['dia'], 'periodo' => $h['periodo'],
                    'turma' => $h['turma'], 'resp' => $h['resp'],
                    'equip' => $h['equip'] === '' ? [] : array_map('trim', explode(',', $h['equip'])),
                    'checkin' => !(int)$h['sem_checkin'],
                ];
            }
            if ($lista) return $lista;
        } catch (Throwable $e) {
            error_log('LabSchedule catálogo: ' . $e->getMessage());
        }
    }
    return seedDados()['horarios_fixos'];
}
