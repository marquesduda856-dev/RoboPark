<?php
require_once __DIR__ . '/banco/seed.php';
require_once __DIR__ . '/reservas.php';

function catalogoLabs(): array
{
    $pdo = bancoReservas();
    if ($pdo) {
        try {
            $mapa = [];
            foreach ($pdo->query('SELECT slug, nome FROM laboratorios ORDER BY id')->fetchAll() as $l) {
                $mapa[$l['slug']] = $l['nome'];
            }
            if ($mapa) return $mapa;
        } catch (Throwable $e) {
            error_log('LabSchedule catálogo: ' . $e->getMessage());
        }
    }
    return array_map(fn ($l) => $l[0], seedDados()['laboratorios']);
}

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

function catalogoEquipamentos(): array
{
    $lista = [];
    $pdo = bancoReservas();
    if ($pdo) {
        try {
            $sql = 'SELECT e.id, e.nome, ' . SQL_CODIGO_EQUIP . ' AS codigo, l.nome AS lab, e.status
                    FROM equipamentos e JOIN laboratorios l ON l.id = e.laboratorio_id ORDER BY e.id';
            foreach ($pdo->query($sql)->fetchAll() as $e) {
                $lista[] = ['id' => (int)$e['id'], 'nome' => $e['nome'], 'codigo' => $e['codigo'],
                            'lab' => $e['lab'], 'status' => $e['status']];
            }
        } catch (Throwable $e) {
            error_log('LabSchedule catálogo: ' . $e->getMessage());
            $lista = [];
        }
    }
    if (!$lista) {
        $seed = seedDados();
        $id = 0;
        foreach ($seed['equipamentos'] as $codigo => [$nome, $slugLab, $status]) {
            $lista[] = ['id' => ++$id, 'nome' => $nome, 'codigo' => $codigo,
                        'lab' => $seed['laboratorios'][$slugLab][0] ?? $slugLab, 'status' => $status];
        }
        return $lista;
    }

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
