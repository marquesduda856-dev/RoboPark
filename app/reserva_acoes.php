<?php
require __DIR__ . '/reservas_regras.php';
exigirLogin();

$permitidas = ['home.php', 'agenda.php', 'meus_agendamentos.php'];
$volta = in_array($_POST['volta'] ?? '', $permitidas, true) ? $_POST['volta'] : 'home.php';

function terminar(string $msg, bool $erro, string $volta): void
{
    avisar($msg, $erro);
    header('Location: ' . $volta);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header('Location: home.php'); exit; }
if (!csrfValido($_POST['csrf'] ?? null))   terminar('A página expirou. Tente de novo.', true, $volta);
if (!podeAgendar())                        terminar('Entra com a sua conta pra agir. Olhar é liberado pra todo mundo.', true, $volta);
if (!bancoDisponivel())                    terminar('Não foi possível falar com o banco de dados agora.', true, $volta);

$acao    = (string)($_POST['acao'] ?? '');
$hoje    = date('Y-m-d');
$agoraTs = time();
$agora   = (int)date('G') * 60 + (int)date('i');

try {

if ($acao === 'novo') {
    $turma = trim((string)($_POST['turma'] ?? ''));
    $lab   = (string)($_POST['laboratorio'] ?? '');
    $per   = (string)($_POST['periodo'] ?? '');
    $dias  = array_values(array_unique(array_map('intval', (array)($_POST['dias'] ?? []))));
    $eqs   = array_values(array_unique(array_map('strval', (array)($_POST['equipamentos'] ?? []))));
    $dias  = array_values(array_filter($dias, fn ($d) => $d >= 0 && $d <= 4));
    sort($dias);

    if ($turma === '' || mb_strlen($turma) > 40) terminar('Dá um nome pra turma, pode ser curtinho.', true, $volta);
    if (!isset($labs[$lab]) || !isset(PERIODOS[$per])) terminar('Escolhe o laboratório e o período.', true, $volta);
    if (!$dias) terminar('Marca pelo menos um dia da semana.', true, $volta);

    $livres = [];
    foreach ($equipamentos as $q) if ($q['status'] !== 'manutencao') $livres[] = $q['codigo'];
    foreach ($eqs as $c) {
        if (!in_array($c, $livres, true)) terminar('Um dos equipamentos escolhidos está em manutenção ou não existe.', true, $volta);
    }

    $segunda = segundaDaSemana($hoje);
    $semana  = reservasDaSemana($agendamentos, $segunda, $hoje, $agora);
    $novas   = [];
    foreach ($dias as $d) {
        $data = date('Y-m-d', strtotime("+$d day", strtotime($segunda)));
        $nomePeriodo = rotuloDia($data) . ' · ' . PERIODOS[$per]['rotulo'];
        if (periodoJaPassou($data, $per, $hoje, $agora)) {
            terminar($nomePeriodo . ' já passou. Escolhe um período que ainda vem aí.', true, $volta);
        }
        $alvo = ['lab' => $lab, 'data' => $data, 'periodo' => $per, 'equip' => $eqs];
        $outra = conflitoEm($semana, $alvo);
        if ($outra) {
            $ns = proximoPeriodoLivre($semana, ['lab_slug' => $lab, 'data' => $data, 'periodo' => $per, 'equip' => $eqs], $hoje, $agora);
            terminar('Eita, ' . $outra['turma'] . ' já tá em ' . $nomePeriodo . '. '
                . ($ns ? 'Tem vaga em ' . rotuloDia($ns[0]) . ' · ' . PERIODOS[$ns[1]]['rotulo'] . '.' : 'Sem janela essa semana, tenta outro lab.'), true, $volta);
        }
        $novas[] = ['lab' => $lab, 'data' => $data, 'periodo' => $per, 'turma' => $turma,
                    'dono' => usuarioId(), 'resp' => usuarioNome(), 'equip' => $eqs];
    }

    if (inserirReservas($novas) === 'ocupado') {
        terminar('Esse período acabou de ser reservado por outra pessoa. Escolhe outro.', true, $volta);
    }
    $siglas = array_map(fn ($n) => mb_strtoupper(DIAS_SEMANA[(int)date('w', strtotime($n['data']))]), $novas);
    registrarDiario('Novo agendamento: ' . $turma . ' no ' . $labs[$lab] . ', ' . PERIODOS[$per]['rotulo'] . ' (' . implode(', ', $siglas) . ').');
    terminar('Boa! Período garantido.', false, $volta);
}

if (in_array($acao, ['checkin', 'checkout', 'cancelar', 'liberar', 'assumir'], true)) {
    $data = dataValida($_POST['data'] ?? null);
    $lab  = (string)($_POST['lab'] ?? '');
    $per  = (string)($_POST['periodo'] ?? '');
    if (!$data || !isset($labs[$lab]) || !isset(PERIODOS[$per])) terminar('Reserva não encontrada.', true, $volta);

    $semana = reservasDaSemana($agendamentos, segundaDaSemana($data), $hoje, $agora);
    $r = acharReserva($semana, $lab, $data, $per, (int)($_POST['id'] ?? 0));
    if (!$r) terminar('Reserva não encontrada. Talvez alguém já tenha mexido nela.', true, $volta);

    $nomeLab = $labs[$lab];
    $quando  = rotuloDia($data) . ' ' . PERIODOS[$per]['rotulo'];
    $meu     = $r['origem'] === 'banco' && ($r['dono'] ?? '') !== '' && $r['dono'] === usuarioId();

    if ($acao === 'checkin') {
        if (!$meu) terminar('Só quem fez a reserva pode fazer o check-in.', true, $volta);
        $sit    = situacaoCheckin($r, $agoraTs);
        $inicio = tsReserva($r, 'inicio');
        if ($sit === 'cedo') {
            terminar('Ainda não está no horário. O check-in abre às ' . date('H:i', $inicio - CHECKIN_ANTES_MIN * 60) . ' (10 minutos antes do início).', true, $volta);
        }
        if ($sit === 'tarde') {
            terminar('O prazo de check-in terminou às ' . date('H:i', $inicio + TOLERANCIA_MIN * 60) . ' (15 minutos depois do início).', true, $volta);
        }
        if ($sit !== 'janela') terminar('O check-in dessa reserva já foi feito.', true, $volta);
        $ocupante = labsEmUso()[$lab] ?? null;
        if ($ocupante && (int)$ocupante['id'] !== (int)$r['id']) {
            terminar($nomeLab . ' ainda está em uso por ' . $ocupante['resp'] . '. O check-in libera depois do check-out dessa pessoa.', true, $volta);
        }
        if (!gravarCheckin((int)$r['id'], date('Y-m-d H:i:s', $agoraTs))) terminar('Não foi possível fazer o check-in. Tente de novo.', true, $volta);
        registrarDiario('Check-in feito: ' . $r['turma'] . ' no ' . $nomeLab . '.');
        terminar('Check-in feito. Bom lab!', false, $volta);
    }

    if ($acao === 'checkout') {
        if (!$meu || situacaoCheckin($r, $agoraTs) !== 'feito') {
            terminar('Só dá para fazer check-out de uma reserva sua, com check-in feito e ainda em uso.', true, $volta);
        }
        if (!gravarCheckout((int)$r['id'], date('Y-m-d H:i:s', $agoraTs))) terminar('Não foi possível fazer o check-out. Tente de novo.', true, $volta);
        registrarDiario('Check-out feito: ' . $r['turma'] . ' saiu do ' . $nomeLab . '.');
        terminar('Check-out feito. O ' . $nomeLab . ' está “Livre” de novo. Obrigado!', false, $volta);
    }

    if ($acao === 'cancelar' || $acao === 'liberar') {
        if (!ehGestor()) terminar('Só professor(a) e técnico(a) podem fazer isso.', true, $volta);
        $permitido = $acao === 'cancelar' ? ['confirmado', 'pendente', 'liberavel'] : ['liberavel'];
        if (!in_array($r['status'], $permitido, true)) terminar('Essa reserva não pode mais ser ' . ($acao === 'cancelar' ? 'cancelada' : 'liberada') . '.', true, $volta);

        if ($r['origem'] === 'banco') {
            if (!cancelarReserva((int)$r['id'])) terminar('Não foi possível alterar essa reserva (ela já teve check-in).', true, $volta);
        } else {
            liberarPeriodo($lab, $data, $per, usuarioNome());
        }
        if ($acao === 'cancelar') {
            registrarDiario('Agendamento cancelado: ' . $r['turma'] . ' (' . $nomeLab . ', ' . $quando . ').');
            terminar('Agendamento cancelado e registrado.', false, $volta);
        }
        registrarDiario('Período liberado: ' . $r['turma'] . ' (' . $nomeLab . '). Turma avisada.');
        terminar('Período liberado e turma avisada.', false, $volta);
    }

    if ($acao === 'assumir') {
        if ($r['status'] !== 'liberavel') terminar('Esse período não está liberável.', true, $volta);
        $turmaNova = trim((string)($_POST['turma'] ?? ''));
        if ($turmaNova === '' || mb_strlen($turmaNova) > 40) terminar('Informa a sua turma pra pegar esse período.', true, $volta);

        if ($r['origem'] === 'banco') {
            if (!cancelarReserva((int)$r['id'])) terminar('Não foi possível liberar essa reserva.', true, $volta);
        } else {
            liberarPeriodo($lab, $data, $per, usuarioNome());
        }
        $res = inserirReservas([[
            'lab' => $lab, 'data' => $data, 'periodo' => $per, 'turma' => $turmaNova,
            'dono' => usuarioId(), 'resp' => usuarioNome(), 'equip' => [],
        ]]);
        if ($res !== null) {
            if ($r['origem'] === 'fixo') desfazerLiberacao($lab, $data, $per);
            terminar('Alguém pegou esse período antes de você.', true, $volta);
        }
        $novoId = (int)bancoReservas()->lastInsertId();
        if ($novoId > 0) gravarCheckin($novoId, date('Y-m-d H:i:s', $agoraTs));
        registrarDiario($r['turma'] . ' ficou sem check-in. Período liberado e a turma foi avisada. Vaga assumida por ' . $turmaNova . ' no ' . $nomeLab . '.');
        terminar('Vaga sua! A turma original foi avisada com gentileza.', false, $volta);
    }
}

if (in_array($acao, ['mover', 'lab', 'equip', 'chamar'], true)) {
    $k      = (string)($_POST['k'] ?? '');
    $semana = reservasDaSemana($agendamentos, segundaDaSemana($hoje), $hoje, $agora);
    $div    = null;
    foreach (divergenciasDetalhadas($semana, $hoje) as $d) {
        if ($d['k'] === $k) { $div = $d; break; }
    }
    if (!$div) terminar('Essa divergência já foi resolvida. ✨', false, $volta);

    $a = $div['a'];
    $b = $div['b'];

    if ($acao === 'chamar') {
        registrarDiario('Técnico chamado pra mediar uma divergência: ' . $a['turma'] . ' × ' . $b['turma'] . '.');
        terminar('Técnico avisado. Resposta em até 30 min.', false, $volta);
    }

    if (!ehGestor()) terminar('Só professor(a) e técnico(a) decidem, mas você pode chamar o técnico.', true, $volta);
    if (!in_array($b['status'], ['confirmado', 'pendente', 'liberavel'], true)) {
        terminar($b['turma'] . ' já está em uso ou foi concluída: não dá mais para mudar.', true, $volta);
    }

    if ($acao === 'mover') {
        $ns = proximoPeriodoLivre($semana, $b, $hoje, $agora);
        if (!$ns) terminar('Sem período livre na semana.', true, $volta);
        $res = aplicarMudanca($b, ['data' => $ns[0], 'periodo' => $ns[1]]);
        $texto = $b['turma'] . ' foi pra ' . rotuloDia($ns[0]) . ' · ' . PERIODOS[$ns[1]]['rotulo'] . '.';
    } elseif ($acao === 'lab') {
        $slug = $div['lab_conflito'] ? outroLabLivre($semana, $b, $labs) : null;
        if (!$slug) terminar('Nenhum lab livre nesse período.', true, $volta);
        $res = aplicarMudanca($b, ['lab' => $slug]);
        $texto = $b['turma'] . ' foi pro ' . $labs[$slug] . '.';
    } else {
        $cod = $div['comuns'][0] ?? null;
        $alt = $cod ? equipamentoAlternativo($semana, $b, $cod, $equipamentos) : null;
        if (!$alt) terminar('Sem equipamento reserva livre.', true, $volta);
        $res = aplicarMudanca($b, ['equip' => array_map(fn ($x) => $x === $cod ? $alt : $x, $b['equip'])]);
        $texto = $b['turma'] . ' usa ' . $alt . ' no lugar de ' . $cod . '.';
    }

    if ($res === 'ocupado')  terminar('Esse destino acabou de ser ocupado. Tenta de novo.', true, $volta);
    if ($res !== null)       terminar('Não foi possível mudar essa reserva agora.', true, $volta);
    registrarDiario('Divergência resolvida: ' . $texto);
    terminar('Resolvido! As duas turmas foram avisadas.', false, $volta);
}

terminar('Ação desconhecida.', true, $volta);

} catch (Throwable $e) {
    error_log('LabSchedule ações: ' . $e->getMessage());
    terminar('Algo deu errado ao gravar. Tente de novo em instantes.', true, $volta);
}