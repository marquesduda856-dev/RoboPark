<?php
/* agenda_dados.php - dados e regras compartilhados por agenda, labs, home e meus agendamentos. */

require_once __DIR__ . '/init.php';
require_once __DIR__ . '/turmas.php';
require_once __DIR__ . '/reservas_banco.php';   // reservas gravadas no banco, check-in/out, manutenção e períodos liberados
require_once __DIR__ . '/feriados.php';   // nomeFeriado(): feriados
require_once __DIR__ . '/catalogo.php';   // laboratórios, equipamentos e horários fixos (banco)
date_default_timezone_set('America/Sao_Paulo');

const CHECKIN_ANTES_MIN  = 10;   // o check-in abre 10 min antes do início
const TOLERANCIA_MIN     = 15;   // e vale até 15 min depois do início
const CHECKOUT_AVISO_MIN = 10;   // check-out com 10 min ou mais de sobra pede confirmação

const DIAS_SEMANA = ['dom', 'seg', 'ter', 'qua', 'qui', 'sex', 'sáb'];
const MESES = ['janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho',
               'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];

/* laboratórios, equipamentos e horário fixo */
$labs           = catalogoLabs();            // ['slug' => 'Nome do lab']
$capacidadeLabs = catalogoCapacidades();     // ['slug' => pessoas]
$equipamentos   = catalogoEquipamentos();    // usada pelos checkboxes do modal (modal_agendamento.php) e pela página Equip
$agendamentos   = catalogoHorariosFixos();   // horário que se repete toda semana (dia 0 = segunda ... 4 = sexta)
processarConfirmacoes();                     // lembrete de confirmação e cancelamento automático (reservas_banco.php)

$rotulos = [
    'confirmado' => 'Confirmado',
    'pendente'   => 'Pendente',          // reserva ainda não confirmada pelo dono
    'aguardando' => 'Aguardando check-in',   // o horário começou e o check-in ainda não foi feito (até 15 min)
    'liberavel'  => 'Liberável',
    'em-uso'     => 'Em uso',
    'concluido'  => 'Concluído',
];

/* funções auxiliares */
function minutos(string $hhmm): int
{
    [$h, $m] = explode(':', $hhmm);
    return (int)$h * 60 + (int)$m;
}

// devolve a data (AAAA-MM-DD) se for válida; senão null
function dataValida($valor): ?string
{
    if (!is_string($valor) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $valor, $m)) {
        return null;
    }
    return checkdate((int)$m[2], (int)$m[3], (int)$m[1]) ? $valor : null;
}

// segunda-feira (AAAA-MM-DD) da semana da data informada
function segundaDaSemana(string $ymd): string
{
    $ts = strtotime($ymd);
    return date('Y-m-d', strtotime('-' . ((int)date('N', $ts) - 1) . ' day', $ts));
}

function statusReserva(array $r, string $hoje, int $agora): string
{
    if (!empty($r['checkout_em'])) return 'concluido';   // saiu do laboratório
    if (!empty($r['checkin_em']))  return 'em-uso';      // check-in feito e ainda sem check-out
    if (($r['confirmacao'] ?? '') === 'Pendente') return 'pendente';   // o dono ainda não confirmou (confirmar até 24 h antes)
    if ($r['data'] < $hoje) return 'concluido';
    if ($r['data'] > $hoje) return 'confirmado';

    $ini = minutos($r['inicio']);
    if ($agora >= minutos($r['fim'])) return 'concluido';
    if ($agora < $ini)                return 'confirmado';
    if ($r['checkin'])                return 'em-uso';
    return ($agora - $ini <= TOLERANCIA_MIN) ? 'aguardando' : 'liberavel';
}

// marca 'conflito' nas reservas que disputam o mesmo equipamento ou o mesmo lab/período
function marcarDivergencias(array $reservas): array
{
    $total = count($reservas);
    for ($a = 0; $a < $total; $a++) {
        for ($b = $a + 1; $b < $total; $b++) {
            $x = $reservas[$a];
            $y = $reservas[$b];
            if ($x['data'] !== $y['data']) continue;

            $mesmoLabPeriodo = $x['lab_slug'] === $y['lab_slug'] && $x['periodo'] === $y['periodo'];
            $sobrepoe = minutos($x['inicio']) < minutos($y['fim']) && minutos($y['inicio']) < minutos($x['fim']);
            $mesmoEquip = $sobrepoe && count(array_intersect($x['equip'], $y['equip'])) > 0;

            if ($mesmoLabPeriodo || $mesmoEquip) {
                $reservas[$a]['conflito'] = true;
                $reservas[$b]['conflito'] = true;
            }
        }
    }
    return $reservas;
}

// reservas da semana que começa em $segundaYmd
function reservasDaSemana(array $agendamentos, string $segundaYmd, string $hojeYmd, int $agora): array
{
    $domingo   = date('Y-m-d', strtotime('+6 day', strtotime($segundaYmd)));
    $liberados = periodosLiberados($segundaYmd, $domingo);   // horários fixos liberados só nesse dia

    $reservas = [];
    foreach ($agendamentos as $ag) {
        $p    = PERIODOS[$ag['periodo']];
        $data = date('Y-m-d', strtotime('+' . $ag['dia'] . ' day', strtotime($segundaYmd)));
        if (isset($liberados[$ag['lab'] . '|' . $data . '|' . $ag['periodo']])) continue;
        if (nomeFeriado($data) !== null) continue;   // feriado: a turma fixa não tem aula, o horário fica indisponível
        $reservas[] = [
            'id'          => null,
            'data'        => $data,
            'inicio'      => $p['inicio'],
            'fim'         => $p['fim'],
            'periodo'     => $ag['periodo'],
            'lab_slug'    => $ag['lab'],
            'turma'       => $ag['turma'],
            'resp'        => $ag['resp'],
            'dono'        => '',
            'equip'       => $ag['equip'],
            'checkin'     => $ag['checkin'] ?? true,   // padrão: a turma fixa já está no laboratório
            'checkin_em'  => null,
            'checkout_em' => null,
            'conflito'    => false,
            'origem'      => 'fixo',
        ];
    }
    foreach (reservasSalvas($segundaYmd, $domingo) as $salva) {
        $reservas[] = $salva;
    }
    $reservas = marcarDivergencias($reservas);
    foreach ($reservas as $k => $r) {
        $reservas[$k]['status'] = statusReserva($r, $hojeYmd, $agora);
    }
    return $reservas;
}

// reservas (fixas + banco) de um único dia
function reservasDoDia(string $ymd, array $agendamentos, int $agora): array
{
    $todas = reservasDaSemana($agendamentos, segundaDaSemana($ymd), date('Y-m-d'), $agora);
    return array_values(array_filter($todas, fn ($r) => $r['data'] === $ymd));
}

function aulasDaTurma(string $codigoTurma, array $agendamentos, string $hojeYmd, int $agora): array
{
    $alvo = strtoupper(trim($codigoTurma));
    if ($alvo === '') return [];
    $segunda = segundaDaSemana($hojeYmd);
    $lista = [];
    foreach ([$segunda, date('Y-m-d', strtotime('+7 day', strtotime($segunda)))] as $inicioSemana) {
        foreach (reservasDaSemana($agendamentos, $inicioSemana, $hojeYmd, $agora) as $r) {
            if (strtoupper(trim((string)$r['turma'])) !== $alvo || $r['data'] < $hojeYmd) continue;
            $r['bloqueio'] = labBloqueado($r['lab_slug'], $r['data'], $r['periodo']);
            $lista[] = $r;
        }
    }
    usort($lista, fn ($a, $b) => [$a['data'], $a['inicio']] <=> [$b['data'], $b['inicio']]);
    return $lista;
}

// horário (timestamp) de início ou fim de uma reserva
function tsReserva(array $r, string $quando): int
{
    return strtotime($r['data'] . ' ' . $r[$quando]);
}

function situacaoCheckin(array $r, int $agoraTs): string
{
    if (!empty($r['checkout_em'])) return 'encerrado';
    if (!empty($r['checkin_em']))  return 'feito';
    $ini = tsReserva($r, 'inicio');
    if ($agoraTs < $ini - CHECKIN_ANTES_MIN * 60) return 'cedo';
    if ($agoraTs <= $ini + TOLERANCIA_MIN * 60)   return 'janela';
    return 'tarde';
}

// divergências a partir de hoje
function listarDivergencias(array $reservas, string $hojeYmd): array
{
    $lista = [];
    $total = count($reservas);
    for ($a = 0; $a < $total; $a++) {
        for ($b = $a + 1; $b < $total; $b++) {
            $x = $reservas[$a];
            $y = $reservas[$b];
            if ($x['data'] !== $y['data'] || $x['data'] < $hojeYmd) continue;
            $mesmoLab = $x['lab_slug'] === $y['lab_slug'] && $x['periodo'] === $y['periodo'];
            $sobrepoe = minutos($x['inicio']) < minutos($y['fim']) && minutos($y['inicio']) < minutos($x['fim']);
            $comuns   = $sobrepoe ? array_values(array_intersect($x['equip'], $y['equip'])) : [];
            if ($mesmoLab || $comuns) {
                $lista[] = [
                    'a' => $x['turma'], 'b' => $y['turma'], 'lab' => $x['lab_slug'],
                    'data' => $x['data'], 'periodo' => $x['periodo'],
                    'motivo' => $comuns ? 'equipamento ' . implode(', ', $comuns) : 'mesmo laboratório',
                ];
            }
        }
    }
    return $lista;
}

// "SEG 09" para uma data AAAA-MM-DD
function rotuloDia(string $ymd): string
{
    $ts = strtotime($ymd);
    return mb_strtoupper(DIAS_SEMANA[(int)date('w', $ts)]) . ' ' . date('d', $ts);
}

gerarNotificacoesAutomaticas($agendamentos, $labs);   // avisos por horário no sino (aula em 1 h, sem check-in, divergência)
