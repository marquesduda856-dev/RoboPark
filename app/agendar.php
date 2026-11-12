<?php
require __DIR__ . '/dados.php';
exigirLogin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: agenda.php');
    exit;
}

function voltarDoAgendamento(string $destinoPadrao = 'agenda.php'): void
{
    $permitidas = ['agenda.php', 'labs.php', 'equip.php', 'meus_agendamentos.php', 'home.php'];
    $retorno = $_POST['retorno'] ?? '';
    header('Location: ' . (in_array($retorno, $permitidas, true) ? $retorno : $destinoPadrao));
    exit;
}

function recusar(string $mensagem): void
{
    avisar($mensagem, true);
    voltarDoAgendamento();
}

if (!podeAgendar()) {
    avisar('Seu perfil não pode criar agendamentos.', true);
    header('Location: agenda.php');
    exit;
}
if (!csrfValido($_POST['csrf'] ?? null)) {
    recusar('A página expirou. Abra o agendamento de novo e tente outra vez.');
}
if (!bancoDisponivel()) {
    recusar('Não foi possível falar com o banco de dados agora. O agendamento não foi feito.');
}

$turma   = trim((string)($_POST['turma'] ?? ''));
$labSlug = (string)($_POST['laboratorio'] ?? '');
$periodo = (string)($_POST['periodo'] ?? '');
$dias    = array_values(array_unique(array_filter(
    array_map('dataValida', (array)($_POST['dias'] ?? []))
)));
sort($dias);
$codigosPedidos = array_values(array_unique(array_map('strval', (array)($_POST['equipamentos'] ?? []))));

if ($turma === '' || mb_strlen($turma) > 40) recusar('Informe a turma (até 40 caracteres).');
if (!isset($labs[$labSlug]))                 recusar('Escolha um laboratório válido.');
if (!isset(PERIODOS[$periodo]))              recusar('Escolha um período válido.');
if (!$dias)                                  recusar('Marque pelo menos um dia da semana.');

$equipEscolhidos = [];
foreach ($codigosPedidos as $codigo) {
    $achado = null;
    foreach ($equipamentos as $eq) {
        if ($eq['codigo'] === $codigo) $achado = $eq;
    }
    if (!$achado) recusar('Equipamento inválido: ' . $codigo . '.');
    if ($achado['status'] === 'manutencao') {
        recusar($achado['nome'] . ' (' . $codigo . ') está em manutenção e não pode ser reservado.');
    }
    $equipEscolhidos[] = $codigo;
}

$hojeYmd = date('Y-m-d');
$agora   = (int)date('G') * 60 + (int)date('i');
$p       = PERIODOS[$periodo];
$nomeLab = $labs[$labSlug];

foreach ($dias as $dia) {
    $rotulo = rotuloDia($dia) . ' · ' . $p['rotulo'];

    if ((int)date('N', strtotime($dia)) > 5) {
        recusar('Só é possível agendar de segunda a sexta (' . rotuloDia($dia) . ').');
    }
    if ($dia < $hojeYmd || ($dia === $hojeYmd && $agora >= minutos($p['fim']))) {
        recusar('Esse horário já passou: ' . $rotulo . '.');
    }

    foreach (reservasDoDia($dia, $agendamentos, $agora) as $r) {
        if ($r['periodo'] !== $periodo) continue;

        if ($r['lab_slug'] === $labSlug) {
            recusar('Esse horário já está ocupado: ' . $nomeLab . ', ' . $rotulo
                  . ' (' . $r['turma'] . '). Escolha outro dia ou período.');
        }
        $emComum = array_values(array_intersect($r['equip'], $equipEscolhidos));
        if ($emComum) {
            recusar('O equipamento ' . implode(', ', $emComum) . ' já está reservado em ' . $rotulo
                  . ' (' . ($labs[$r['lab_slug']] ?? $r['lab_slug']) . ', ' . $r['turma'] . ').');
        }
    }
}

$novas = [];
foreach ($dias as $dia) {
    $novas[] = [
        'lab' => $labSlug, 'data' => $dia, 'periodo' => $periodo, 'turma' => $turma,
        'dono' => usuarioId(), 'resp' => usuarioResponsavel(), 'equip' => $equipEscolhidos,
    ];
}

try {
    $resultado = inserirReservas($novas);
} catch (Throwable $e) {
    error_log('LabSchedule: ' . $e->getMessage());
    recusar('Não foi possível salvar o agendamento. Tente de novo em instantes.');
}
if ($resultado === 'ocupado') {
    recusar('Esse horário acabou de ser reservado por outra pessoa. Escolha outro.');
}

$resumo = implode(', ', array_map('rotuloDia', $dias));
avisar('Agendado! ' . $nomeLab . ' · ' . $resumo . ' · ' . $p['rotulo'] . '. Veja em “Meus agendamentos”.');
header('Location: agenda.php?' . http_build_query(['lab' => $labSlug, 'data' => $dias[0]]));
exit;
