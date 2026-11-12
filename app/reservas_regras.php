<?php
require_once __DIR__ . '/dados.php';
require_once __DIR__ . '/diario_dados.php';

function chaveReserva(array $r): string
{
    return $r['lab_slug'] . '|' . $r['data'] . '|' . $r['periodo'] . '|' . (int)($r['id'] ?? 0);
}

function acharReserva(array $semana, string $lab, string $data, string $periodo, int $id): ?array
{
    foreach ($semana as $r) {
        if ($r['lab_slug'] !== $lab || $r['data'] !== $data || $r['periodo'] !== $periodo) continue;
        if ($id > 0 ? (int)($r['id'] ?? 0) === $id : $r['origem'] === 'fixo') return $r;
    }
    return null;
}

function periodoJaPassou(string $data, string $periodo, string $hojeYmd, int $agora): bool
{
    return $data < $hojeYmd || ($data === $hojeYmd && $agora >= minutos(PERIODOS[$periodo]['fim']));
}

function conflitoEm(array $reservas, array $alvo, ?string $ignorarChave = null): ?array
{
    foreach ($reservas as $r) {
        if ($r['data'] !== $alvo['data'] || $r['periodo'] !== $alvo['periodo']) continue;
        if ($ignorarChave !== null && chaveReserva($r) === $ignorarChave) continue;
        if ($r['lab_slug'] === $alvo['lab'] || array_intersect($r['equip'], $alvo['equip'])) return $r;
    }
    return null;
}

function proximoPeriodoLivre(array $reservas, array $r, string $hojeYmd, int $agora): ?array
{
    $segunda = segundaDaSemana($r['data']);
    $achou = false;
    for ($d = 0; $d < 5; $d++) {
        $data = date('Y-m-d', strtotime("+$d day", strtotime($segunda)));
        foreach (array_keys(PERIODOS) as $p) {
            if (!$achou) {
                if ($data === $r['data'] && $p === $r['periodo']) $achou = true;
                continue;
            }
            if (periodoJaPassou($data, $p, $hojeYmd, $agora)) continue;
            $alvo = ['lab' => $r['lab_slug'], 'data' => $data, 'periodo' => $p, 'equip' => $r['equip']];
            if (!conflitoEm($reservas, $alvo)) return [$data, $p];
        }
    }
    return null;
}

function outroLabLivre(array $reservas, array $r, array $labs): ?string
{
    foreach ($labs as $slug => $nome) {
        if ($slug === $r['lab_slug']) continue;
        $alvo = ['lab' => $slug, 'data' => $r['data'], 'periodo' => $r['periodo'], 'equip' => $r['equip']];
        if (!conflitoEm($reservas, $alvo, chaveReserva($r))) return $slug;
    }
    return null;
}

function equipamentoAlternativo(array $reservas, array $r, string $codigo, array $equipamentos): ?string
{
    $familia = explode('-', $codigo)[0];
    foreach ($equipamentos as $eq) {
        $c = $eq['codigo'];
        if ($c === $codigo || explode('-', $c)[0] !== $familia || $eq['status'] === 'manutencao') continue;
        $alvo = ['lab' => '', 'data' => $r['data'], 'periodo' => $r['periodo'], 'equip' => [$c]];
        if (!conflitoEm($reservas, $alvo, chaveReserva($r))) return $c;
    }
    return null;
}

function reservouPrimeiro(array $x, array $y): bool
{
    $fx = $x['origem'] === 'fixo';
    $fy = $y['origem'] === 'fixo';
    if ($fx !== $fy) return $fx;
    if (!$fx) return (int)$x['id'] <= (int)$y['id'];
    return true;
}

function divergenciasDetalhadas(array $reservas, string $hojeYmd): array
{
    $lista = [];
    $total = count($reservas);
    for ($i = 0; $i < $total; $i++) {
        for ($j = $i + 1; $j < $total; $j++) {
            $x = $reservas[$i];
            $y = $reservas[$j];
            if ($x['data'] !== $y['data'] || $x['data'] < $hojeYmd) continue;
            $mesmoLab = $x['lab_slug'] === $y['lab_slug'] && $x['periodo'] === $y['periodo'];
            $sobrepoe = minutos($x['inicio']) < minutos($y['fim']) && minutos($y['inicio']) < minutos($x['fim']);
            $comuns   = $sobrepoe ? array_values(array_intersect($x['equip'], $y['equip'])) : [];
            if (!$mesmoLab && !$comuns) continue;

            [$a, $b] = reservouPrimeiro($x, $y) ? [$x, $y] : [$y, $x];
            $lista[] = [
                'k'            => chaveReserva($a) . '~' . chaveReserva($b),
                'a'            => $a,
                'b'            => $b,
                'data'         => $a['data'],
                'periodo'      => $a['periodo'],
                'lab'          => $a['lab_slug'],
                'lab_conflito' => $mesmoLab,
                'comuns'       => $comuns,
                'motivo'       => $mesmoLab ? 'mesmo laboratório' : 'equipamento ' . implode(', ', $comuns),
            ];
        }
    }
    return $lista;
}

function aplicarMudanca(array $r, array $mud): ?string
{
    $lab   = $mud['lab']     ?? $r['lab_slug'];
    $data  = $mud['data']    ?? $r['data'];
    $per   = $mud['periodo'] ?? $r['periodo'];
    $equip = $mud['equip']   ?? $r['equip'];

    if ($r['origem'] === 'banco') {
        return moverReserva((int)$r['id'], $lab, $data, $per, $equip);
    }

    liberarPeriodo($r['lab_slug'], $r['data'], $r['periodo'], usuarioNome());
    $res = inserirReservas([[
        'lab' => $lab, 'data' => $data, 'periodo' => $per,
        'turma' => $r['turma'], 'dono' => '', 'resp' => $r['resp'], 'equip' => $equip,
    ]]);
    if ($res !== null) desfazerLiberacao($r['lab_slug'], $r['data'], $r['periodo']);
    return $res;
}

function acoesDaReserva(array $r, int $agoraTs, array $ocupantes): array
{
    $s       = $r['status'];
    $banco   = $r['origem'] === 'banco';
    $meu     = $banco && ($r['dono'] ?? '') !== '' && $r['dono'] === usuarioId();
    $sit     = $banco ? situacaoCheckin($r, $agoraTs) : '';
    $ocup    = $ocupantes[$r['lab_slug']] ?? null;
    $bloqueado = $ocup && (int)$ocup['id'] !== (int)($r['id'] ?? 0) ? $ocup : null;

    return [
        'checkin'   => $meu && $sit === 'janela' && !$bloqueado,
        'aguardando'=> ($meu && $sit === 'janela' && $bloqueado) ? $bloqueado : null,
        'checkout'  => $meu && $sit === 'feito',
        'assumir'   => podeAgendar() && $s === 'liberavel',
        'liberar'   => ehGestor() && $s === 'liberavel',
        'cancelar'  => ehGestor() && in_array($s, ['confirmado', 'pendente', 'liberavel'], true),
    ];
}