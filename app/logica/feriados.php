<?php
/* feriados.php - feriados nacionais e do estado de São Paulo e dias em que os laboratórios não abrem. */

const ANTECEDENCIA_MAX_DIAS = 60;   // até quantos dias à frente dá para agendar

// domingo de Páscoa do ano (timestamp)
function pascoa(int $ano): int
{
    $a = $ano % 19;
    $b = intdiv($ano, 100);
    $c = $ano % 100;
    $d = intdiv($b, 4);
    $e = $b % 4;
    $f = intdiv($b + 8, 25);
    $g = intdiv($b - $f + 1, 3);
    $h = (19 * $a + $b - $d - $g + 15) % 30;
    $i = intdiv($c, 4);
    $k = $c % 4;
    $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7;
    $m = intdiv($a + 11 * $h + 22 * $l, 451);
    $mes = intdiv($h + $l - 7 * $m + 114, 31);
    $dia = (($h + $l - 7 * $m + 114) % 31) + 1;
    return mktime(0, 0, 0, $mes, $dia, $ano);
}

// ['AAAA-MM-DD' => 'Nome'] dos feriados do ano
function feriadosDoAno(int $ano): array
{
    static $cache = [];
    if (isset($cache[$ano])) return $cache[$ano];

    $f = [
        "$ano-01-01" => 'Confraternização Universal',
        "$ano-04-21" => 'Tiradentes',
        "$ano-05-01" => 'Dia do Trabalho',
        "$ano-07-09" => 'Revolução Constitucionalista',
        "$ano-09-07" => 'Independência do Brasil',
        "$ano-10-12" => 'Nossa Senhora Aparecida',
        "$ano-11-02" => 'Finados',
        "$ano-11-15" => 'Proclamação da República',
        "$ano-11-20" => 'Consciência Negra',
        "$ano-12-25" => 'Natal',
    ];
    $p = pascoa($ano);
    $f[date('Y-m-d', strtotime('-2 day', $p))] = 'Sexta-feira Santa';   // Carnaval e Corpus Christi são só ponto facultativo no estado de SP: o técnico bloqueia em Bloqueios, se a escola fechar
    ksort($f);
    return $cache[$ano] = $f;
}

function nomeFeriado(string $ymd): ?string
{
    return feriadosDoAno((int)substr($ymd, 0, 4))[$ymd] ?? null;
}

// dia em que dá para agendar: segunda a sexta, fora feriados
function diaUtil(string $ymd): bool
{
    return (int)date('N', strtotime($ymd)) <= 5 && nomeFeriado($ymd) === null;
}

// por que os laboratórios não abrem no dia: nome do feriado, "Fim de semana" ou null se abrem
function motivoDiaFechado(string $ymd): ?string
{
    $feriado = nomeFeriado($ymd);
    if ($feriado !== null) return $feriado;
    return (int)date('N', strtotime($ymd)) > 5 ? 'Fim de semana' : null;
}

// feriados entre duas datas (para o calendário do modal)
function feriadosEntre(string $inicioYmd, string $fimYmd): array
{
    $todos = [];
    for ($ano = (int)substr($inicioYmd, 0, 4); $ano <= (int)substr($fimYmd, 0, 4); $ano++) $todos += feriadosDoAno($ano);
    return array_filter($todos, fn ($ymd) => $ymd >= $inicioYmd && $ymd <= $fimYmd, ARRAY_FILTER_USE_KEY);
}
