<?php
/* reservas_regras.php - regras das ações da tela inicial: divergências, próximo período livre e permissões. */

require_once __DIR__ . '/agenda_dados.php';          // init.php + reservas + regras de horário
require_once __DIR__ . '/diario_dados.php';   // registrarDiario()
require_once __DIR__ . '/feriados.php';       // diaUtil(), nomeFeriado()

/* reservas */
// identifica uma reserva (fixa ou do banco) de forma única
function chaveReserva(array $r): string
{
    return $r['lab_slug'] . '|' . $r['data'] . '|' . $r['periodo'] . '|' . (int)($r['id'] ?? 0);
}

// procura na lista da semana a reserva pelo lab/data/período (e id, se for do banco)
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

// alguma reserva da lista disputa esse lab/período ou algum desses equipamentos? $alvo:
function conflitoEm(array $reservas, array $alvo, ?string $ignorarChave = null): ?array
{
    foreach ($reservas as $r) {
        if ($r['data'] !== $alvo['data'] || $r['periodo'] !== $alvo['periodo']) continue;
        if ($ignorarChave !== null && chaveReserva($r) === $ignorarChave) continue;
        if ($r['lab_slug'] === $alvo['lab'] || array_intersect($r['equip'], $alvo['equip'])) return $r;
    }
    return null;
}

/* alternativas */
// próximo período livre da semana (depois do período da reserva)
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
            if (!diaUtil($data)) continue;                             // feriado
            if (labBloqueado($r['lab_slug'], $data, $p)) continue;   // laboratório bloqueado pelo técnico
            $alvo = ['lab' => $r['lab_slug'], 'data' => $data, 'periodo' => $p, 'equip' => $r['equip']];
            if (!conflitoEm($reservas, $alvo)) return [$data, $p];
        }
    }
    return null;
}

function tipoDoLab(string $nome): string
{
    return trim(preg_replace('/\s+\d+$/u', '', $nome));
}

function equipamentosEquivalentes(array $reservas, array $r, string $slugDestino, array $equipamentos): ?array
{
    $porCodigo = [];
    foreach ($equipamentos as $eq) $porCodigo[$eq['codigo']] = $eq;

    $escolhidos = [];
    foreach ($r['equip'] as $codigo) {
        if (($porCodigo[$codigo]['lab_slug'] ?? '') === $slugDestino) {   // já é do laboratório de destino
            $escolhidos[] = $codigo;
            continue;
        }
        $familia = explode('-', $codigo)[0];
        $achou = null;
        foreach ($equipamentos as $eq) {
            $c = $eq['codigo'];
            if (($eq['lab_slug'] ?? '') !== $slugDestino || explode('-', $c)[0] !== $familia) continue;
            if ($eq['status'] === 'manutencao' || in_array($c, $escolhidos, true)) continue;
            $alvo = ['lab' => '', 'data' => $r['data'], 'periodo' => $r['periodo'], 'equip' => [$c]];
            if (!conflitoEm($reservas, $alvo, chaveReserva($r))) { $achou = $c; break; }
        }
        if ($achou === null) return null;
        $escolhidos[] = $achou;
    }
    return $escolhidos;
}

// outro laboratório livre no mesmo dia e período (slug) ou null
function outroLabLivre(array $reservas, array $r, array $labs, array $equipamentos = []): ?string
{
    $tipo = tipoDoLab($labs[$r['lab_slug']] ?? '');
    $candidatos = [];
    foreach ($labs as $slug => $nome) {
        if ($slug === $r['lab_slug'] || labBloqueado($slug, $r['data'], $r['periodo'])) continue;   // pula o próprio e os bloqueados
        $candidatos[tipoDoLab($nome) === $tipo ? 0 : 1][] = $slug;   // 0 = mesmo tipo (vem primeiro)
    }
    foreach (array_merge($candidatos[0] ?? [], $candidatos[1] ?? []) as $slug) {
        $equip = $equipamentos ? equipamentosEquivalentes($reservas, $r, $slug, $equipamentos) : $r['equip'];
        if ($equip === null) continue;
        $alvo = ['lab' => $slug, 'data' => $r['data'], 'periodo' => $r['periodo'], 'equip' => $equip];
        if (!conflitoEm($reservas, $alvo, chaveReserva($r))) return $slug;
    }
    return null;
}

function equipamentoAlternativo(array $reservas, array $r, string $codigo, array $equipamentos): ?string
{
    $familia = explode('-', $codigo)[0];
    $labDoEquip = '';
    foreach ($equipamentos as $eq) if ($eq['codigo'] === $codigo) $labDoEquip = $eq['lab_slug'] ?? '';

    foreach ($equipamentos as $eq) {
        $c = $eq['codigo'];
        if ($c === $codigo || explode('-', $c)[0] !== $familia || $eq['status'] === 'manutencao') continue;
        if (($eq['lab_slug'] ?? '') !== $labDoEquip) continue;   // reserva tem que estar na mesma sala
        // lab '' nunca coincide: só o equipamento conta
        $alvo = ['lab' => '', 'data' => $r['data'], 'periodo' => $r['periodo'], 'equip' => [$c]];
        if (!conflitoEm($reservas, $alvo, chaveReserva($r))) return $c;
    }
    return null;
}

/* divergências */
// true se $x reservou antes de $y (as fixas vêm primeiro; entre as do banco, o menor id)
function reservouPrimeiro(array $x, array $y): bool
{
    $fx = $x['origem'] === 'fixo';
    $fy = $y['origem'] === 'fixo';
    if ($fx !== $fy) return $fx;
    if (!$fx) return (int)$x['id'] <= (int)$y['id'];
    return true;
}

// divergências a partir de hoje, com as duas reservas completas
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

/* ações da reserva */
// muda uma reserva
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

function podeCancelarReserva(array $r, int $agoraTs): array
{
    $negar = fn (string $motivo): array => ['pode' => false, 'motivo' => $motivo, 'terceiro' => false];

    if (!podeAgendar() || !ehGestor()) return $negar('Só professores e técnicos cancelam agendamentos.');
    if (!in_array($r['status'], ['confirmado', 'pendente', 'aguardando', 'liberavel'], true) || !empty($r['checkin_em'])) {
        return $negar('Esse agendamento já está em uso ou foi concluído.');
    }

    $meu = $r['origem'] === 'banco' && ($r['dono'] ?? '') !== '' && $r['dono'] === usuarioId();
    if (ehTecnico()) return ['pode' => true, 'motivo' => '', 'terceiro' => !$meu];

    if (!$meu) return $negar('Só o técnico cancela agendamentos de outras pessoas. Você pode cancelar apenas os seus.');
    if ($r['status'] !== 'liberavel' && tsReserva($r, 'inicio') - $agoraTs < CANCELAR_ANTES_HORAS * 3600) {
        return $negar('Não é possível cancelar: faltam menos de 24 horas para o horário.');
    }
    return ['pode' => true, 'motivo' => '', 'terceiro' => false];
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
        'liberar'   => $s === 'liberavel' && podeCancelarReserva($r, $agoraTs)['pode'],
        'cancelar'  => podeCancelarReserva($r, $agoraTs)['pode'],
    ];
}