<?php
require_once __DIR__ . '/init.php';
require_once __DIR__ . '/reservas.php';
require_once __DIR__ . '/catalogo.php';
date_default_timezone_set('America/Sao_Paulo');

const CHECKIN_ANTES_MIN  = 10;
const TOLERANCIA_MIN     = 15;
const CHECKOUT_AVISO_MIN = 10;

const PERIODOS = [
    'm' => ['rotulo' => 'Manhã', 'inicio' => '08:00', 'fim' => '12:00'],
    't' => ['rotulo' => 'Tarde', 'inicio' => '13:00', 'fim' => '18:00'],
    'n' => ['rotulo' => 'Noite', 'inicio' => '19:00', 'fim' => '22:00'],
];
const DIAS_SEMANA = ['dom', 'seg', 'ter', 'qua', 'qui', 'sex', 'sáb'];
const MESES = ['janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho',
               'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];

$labs           = catalogoLabs();
$capacidadeLabs = catalogoCapacidades();
$equipamentos   = catalogoEquipamentos();
$agendamentos   = catalogoHorariosFixos();

$rotulos = [
    'confirmado' => 'Confirmado',
    'pendente'   => 'Pendente',
    'liberavel'  => 'Liberável',
    'em-uso'     => 'Em uso',
    'concluido'  => 'Concluído',
];

function minutos(string $hhmm): int
{
    [$h, $m] = explode(':', $hhmm);
    return (int)$h * 60 + (int)$m;
}

function dataValida($valor): ?string
{
    if (!is_string($valor) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $valor, $m)) {
        return null;
    }
    return checkdate((int)$m[2], (int)$m[3], (int)$m[1]) ? $valor : null;
}

function segundaDaSemana(string $ymd): string
{
    $ts = strtotime($ymd);
    return date('Y-m-d', strtotime('-' . ((int)date('N', $ts) - 1) . ' day', $ts));
}

function statusReserva(array $r, string $hoje, int $agora): string
{
    if (!empty($r['checkout_em'])) return 'concluido';
    if (!empty($r['checkin_em']))  return 'em-uso';
    if ($r['data'] < $hoje) return 'concluido';
    if ($r['data'] > $hoje) return 'confirmado';

    $ini = minutos($r['inicio']);
    if ($agora >= minutos($r['fim'])) return 'concluido';
    if ($agora < $ini)                return 'confirmado';
    if ($r['checkin'])                return 'em-uso';
    return ($agora - $ini <= TOLERANCIA_MIN) ? 'pendente' : 'liberavel';
}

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

function nomeAbreviado(string $nome): string
{
    $partes = preg_split('/\s+/', trim($nome));
    $titulo = in_array($partes[0], ['Prof.', 'Profa.', 'Téc.'], true) ? array_shift($partes) : '';
    $iniciais = array_map(fn ($p) => mb_strtoupper(mb_substr($p, 0, 1)) . '.', $partes);
    return trim($titulo . ' ' . implode(' ', $iniciais));
}

function reservasDaSemana(array $agendamentos, string $segundaYmd, string $hojeYmd, int $agora): array
{
    $domingo   = date('Y-m-d', strtotime('+6 day', strtotime($segundaYmd)));
    $liberados = periodosLiberados($segundaYmd, $domingo);

    $reservas = [];
    foreach ($agendamentos as $ag) {
        $p    = PERIODOS[$ag['periodo']];
        $data = date('Y-m-d', strtotime('+' . $ag['dia'] . ' day', strtotime($segundaYmd)));
        if (isset($liberados[$ag['lab'] . '|' . $data . '|' . $ag['periodo']])) continue;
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
            'checkin'     => $ag['checkin'] ?? true,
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

function reservasDoDia(string $ymd, array $agendamentos, int $agora): array
{
    $todas = reservasDaSemana($agendamentos, segundaDaSemana($ymd), date('Y-m-d'), $agora);
    return array_values(array_filter($todas, fn ($r) => $r['data'] === $ymd));
}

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

function rotuloDia(string $ymd): string
{
    $ts = strtotime($ymd);
    return mb_strtoupper(DIAS_SEMANA[(int)date('w', $ts)]) . ' ' . date('d', $ts);
}