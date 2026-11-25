<?php
/* reserva_acoes.php - recebe as ações de reserva: novo, check-in/out, cancelar, liberar, mover e outras. */

require __DIR__ . '/logica/reservas_regras.php';
exigirLogin();

$permitidas = ['home.php', 'agenda.php', 'meus_agendamentos.php', 'gerenciar_agendamentos.php'];
$volta = in_array($_POST['volta'] ?? '', $permitidas, true) ? $_POST['volta'] : 'home.php';
if (preg_match('/^agenda\.php(\?lab=[a-z0-9-]+(&data=\d{4}-\d{2}-\d{2})?|\?data=\d{4}-\d{2}-\d{2})?$/', (string)($_POST['volta'] ?? ''))) $volta = $_POST['volta'];

// guarda o aviso e volta para a página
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

/* novo agendamento (e pedido de 32+ alunos, que o técnico aceita ou recusa) */
if ($acao === 'novo' || $acao === 'novo_mais32') {
    $mais32 = ($acao === 'novo_mais32');
    $tecnicoMais32 = $mais32 && perfilAtual() === 'Técnico';   // técnico: 32+ sem aceite de outro técnico
    $turma = trim((string)($_POST['turma'] ?? ''));
    $lab   = (string)($_POST['laboratorio'] ?? '');
    $per   = (string)($_POST['periodo'] ?? '');
    $datas = array_values(array_unique(array_filter(array_map('dataValida', array_map('strval', (array)($_POST['datas'] ?? []))))));
    $eqs   = array_values(array_unique(array_map('strval', (array)($_POST['equipamentos'] ?? []))));
    sort($datas);

    $alunos = (string)($_POST['alunos'] ?? '');
    $justificativa = '';
    if ($mais32) {   // 32+: a quantidade vem travada e a explicação é obrigatória
        if ($alunos !== FAIXA_MAIS_32) terminar('O pedido para mais de ' . CAPACIDADE_LAB . ' alunos precisa da quantidade “32+”.', true, $volta);
        $justificativa = trim((string)preg_replace('/\s+/u', ' ', (string)($_POST['justificativa'] ?? '')));
        if (mb_strlen($justificativa) < 8)   terminar('Explique em poucas palavras por que você precisa de mais de ' . CAPACIDADE_LAB . ' alunos (mínimo 8 caracteres).', true, $volta);
        if (mb_strlen($justificativa) > 300) terminar('A justificativa passou de 300 caracteres. Resuma um pouco.', true, $volta);
    } elseif (!isset(FAIXAS_ALUNOS[$alunos])) {
        terminar('Informe quantos alunos vão usar o laboratório (escolha uma faixa). Para mais de ' . CAPACIDADE_LAB . ' alunos, use o botão “32+”.', true, $volta);
    }

    $turmaInfo = interpretarTurma($turma);   // código curso/semestre/período (ex.: 2MD)
    if (!$turmaInfo) terminar('Escolha a turma que vai usar o laboratório.', true, $volta);
    $turma = $turmaInfo['codigo'];
    if ($turmaInfo['periodo_chave'] !== $per) {   // o formulário só mostra turmas do período escolhido
        terminar('A turma ' . $turma . ' é do período da ' . mb_strtolower($turmaInfo['turno']) . '. Escolha o período correspondente ou outra turma.', true, $volta);
    }
    if (!isset($labs[$lab]) || !isset(PERIODOS[$per])) terminar('Escolhe o laboratório e o período.', true, $volta);
    if (!$datas) terminar('Marca pelo menos um dia (use “Outros dias” para abrir o calendário).', true, $volta);

    $livres = [];
    foreach ($equipamentos as $q) if ($q['status'] !== 'manutencao' && ($q['lab_slug'] ?? '') === $lab) $livres[] = $q['codigo'];   // só os do laboratório escolhido
    foreach ($eqs as $c) {
        if (!in_array($c, $livres, true)) terminar('Um dos equipamentos escolhidos está em manutenção, não existe ou não pertence a esse laboratório.', true, $volta);
    }

    $limite  = date('Y-m-d', strtotime('+' . ANTECEDENCIA_MAX_DIAS . ' day'));
    $semanas = [];   // reservas de cada semana escolhida, carregadas uma vez
    $novas   = [];
    foreach ($datas as $data) {
        $nomePeriodo = rotuloDia($data) . '/' . date('m', strtotime($data)) . ' · ' . PERIODOS[$per]['rotulo'];
        if ($data > $limite) terminar('Só dá para agendar até ' . date('d/m/Y', strtotime($limite)) . '. Escolha uma data mais próxima.', true, $volta);
        if ((int)date('N', strtotime($data)) > 5) terminar(rotuloDia($data) . '/' . date('m', strtotime($data)) . ' é fim de semana: os laboratórios não abrem.', true, $volta);
        if ($feriado = nomeFeriado($data)) terminar(rotuloDia($data) . '/' . date('m', strtotime($data)) . ' é feriado (' . $feriado . '): os laboratórios não abrem.', true, $volta);
        if (periodoJaPassou($data, $per, $hoje, $agora)) {
            terminar($nomePeriodo . ' já passou. Escolhe um período que ainda vem aí.', true, $volta);
        }
        if ($mais32 && inicioDaReserva($data, $per) - $agoraTs < MAIS32_JANELA_SEGUNDOS) {   // 32+ exige 1 h para preparar a sala: recusa imediata
            terminar('Pedido recusado automaticamente: faltam menos de 1 hora para ' . $nomePeriodo . ' e não há tempo suficiente para preparar a sala para mais de ' . CAPACIDADE_LAB . ' alunos. '
                . 'Se achar necessário, abra uma solicitação em Ajuda → Suporte técnico (assunto “Mais de 32 alunos”).', true, $volta);
        }
        if ($bloq = labBloqueado($lab, $data, $per)) {   // o técnico bloqueou esse laboratório
            terminar('🚧 O ' . $labs[$lab] . ' está bloqueado em ' . $nomePeriodo . ' (' . $bloq['motivo'] . '). Escolha outro laboratório ou período.', true, $volta);
        }
        $semana = $semanas[segundaDaSemana($data)] ??= reservasDaSemana($agendamentos, segundaDaSemana($data), $hoje, $agora);
        $alvo = ['lab' => $lab, 'data' => $data, 'periodo' => $per, 'equip' => $eqs];
        $outra = conflitoEm($semana, $alvo);
        if ($outra) {
            $ns = proximoPeriodoLivre($semana, ['lab_slug' => $lab, 'data' => $data, 'periodo' => $per, 'equip' => $eqs], $hoje, $agora);
            terminar('Eita, ' . $outra['turma'] . ' já tá em ' . $nomePeriodo . '. '
                . ($ns ? 'Tem vaga em ' . rotuloDia($ns[0]) . ' · ' . PERIODOS[$ns[1]]['rotulo'] . '.' : 'Sem janela essa semana, tenta outro lab.'), true, $volta);
        }
        foreach ($semana as $r) {   // a mesma turma não pode estar em dois lugares no mesmo horário
            if ($r['data'] === $data && $r['periodo'] === $per && strtoupper(trim((string)$r['turma'])) === $turma) {
                terminar('A turma ' . $turma . ' já está no ' . ($labs[$r['lab_slug']] ?? $r['lab_slug']) . ' em ' . $nomePeriodo . '. Escolha outra turma ou outro dia.', true, $volta);
            }
        }
        $novas[] = ['lab' => $lab, 'data' => $data, 'periodo' => $per, 'turma' => $turma,
                    'dono' => usuarioId(), 'resp' => usuarioNome(), 'equip' => $eqs, 'alunos_faixa' => $alunos,
                    'justificativa' => ($mais32 && $tecnicoMais32) ? $justificativa : null,
                    'tecnico_mais32'   => $tecnicoMais32,                                  // técnico com 32+: sempre Pendente até confirmar o uso
                    'nasce_confirmado' => perfilAtual() === 'Técnico' && !$mais32];        // técnico agendando (normal): já nasce Confirmado
    }

    // técnico com 32+: não precisa de aceite (não abre chamado); a justificativa fica registrada e o agendamento
    // segue o fluxo normal: Pendente até ele confirmar que vai usar o laboratório
    if ($mais32 && !$tecnicoMais32) {   // não grava como reserva normal: cria o pedido (Pendente) e o chamado para os técnicos
        $siglas32 = array_map(fn ($n) => date('d/m', strtotime($n['data'])), $novas);
        if (count($siglas32) > 6) $siglas32 = [...array_slice($siglas32, 0, 6), 'e mais ' . (count($siglas32) - 6)];
        $res = solicitarAgendamentosMais32($novas, (int)($_SESSION['uid'] ?? 0), usuarioNome(), perfilAtual(), $justificativa);
        if ($res['erro'] === 'limite')    terminar('Você já enviou vários pedidos na última hora. Aguarde os técnicos responderem.', true, $volta);
        if ($res['erro'] === 'dia_fechado') terminar('Um dos dias escolhidos é fim de semana ou feriado: os laboratórios não abrem.', true, $volta);
        if ($res['erro'] === 'bloqueado') terminar('🚧 Esse laboratório acabou de ser bloqueado pelo técnico. Escolha outro.', true, $volta);
        if ($res['erro'] === 'ocupado')   terminar('Esse período acabou de ser reservado por outra pessoa. Escolhe outro.', true, $volta);
        registrarDiario('Pediu agendamento para 32+ alunos: ' . $turma . ' no ' . $labs[$lab] . ', ' . PERIODOS[$per]['rotulo'] . ' (' . implode(', ', $siglas32) . '). Aguardando a análise do técnico.');   // só o fato: a justificativa fica no chamado
        $dentro24h = (bool)array_filter($novas, fn ($n) => time() >= prazoDeConfirmacao($n['data'], $n['periodo']));
        terminar('Pedido enviado! Os dias ficam PENDENTES até um técnico responder: se aceitar, você é avisado e precisa confirmar que vai usar o laboratório; se recusar, são cancelados.'
            . ($dentro24h ? ' Como falta menos de 24 h, um técnico tem 1 hora para aceitar; sem resposta, o pedido é cancelado automaticamente.' : ''), false, $volta);
    }

    $gravou = inserirReservas($novas);
    if ($gravou === 'dia_fechado') terminar('Um dos dias escolhidos é fim de semana ou feriado: os laboratórios não abrem.', true, $volta);
    if ($gravou === 'bloqueado') terminar('🚧 Esse laboratório acabou de ser bloqueado pelo técnico. Escolha outro.', true, $volta);
    if ($gravou === 'ocupado') {
        terminar('Esse período acabou de ser reservado por outra pessoa. Escolhe outro.', true, $volta);
    }
    $siglas = array_map(fn ($n) => date('d/m', strtotime($n['data'])), $novas);
    if (count($siglas) > 6) $siglas = [...array_slice($siglas, 0, 6), 'e mais ' . (count($siglas) - 6)];
    $pendentes = array_filter($novas, fn ($n) => reservaNascePendente($n));
    registrarDiario('Novo agendamento' . ($tecnicoMais32 ? ' para 32+ alunos' : '') . ': ' . $turma . ' no ' . $labs[$lab] . ', ' . PERIODOS[$per]['rotulo'] . ' (' . implode(', ', $siglas) . ').'
        . ($pendentes ? ' Pendente de confirmação.' : ''));
    if ($pendentes) {
        $curto = (bool)array_filter($pendentes, fn ($n) => prazoDaReservaNova($n) > prazoDeConfirmacao($n['data'], $n['periodo']));   // técnico 32+ dentro de 24 h: 1 hora
        if ($tecnicoMais32) {
            terminar('Agendamento para 32+ alunos feito e PENDENTE (não precisa de aceite). '
                . ($curto ? 'Como falta menos de 24 h, confirme em Meus agendamentos em até 1 hora que vai usar o laboratório, senão ele é cancelado automaticamente.'
                          : 'Confirme em Meus agendamentos que vai usar o laboratório, até 24 h antes do horário, senão ele é cancelado.'), false, $volta);
        }
        terminar('Agendamento feito e PENDENTE. Confirme em Meus agendamentos até 24 h antes do horário, senão ele é cancelado.', false, $volta);
    }
    if (perfilAtual() === 'Técnico') terminar('Agendamento feito e já CONFIRMADO. Os alunos da turma foram avisados.', false, $volta);
    terminar('Boa! Período garantido (como falta menos de 24 h, já ficou confirmado).', false, $volta);
}

/* ações sobre uma reserva */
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
        registrarDiario('Check-in feito: ' . $r['turma'] . ' no ' . $nomeLab . '.', null, null, (string)$r['turma']);
        terminar('Check-in feito. Bom lab!', false, $volta);
    }

    if ($acao === 'checkout') {
        if (!$meu || situacaoCheckin($r, $agoraTs) !== 'feito') {
            terminar('Só dá para fazer check-out de uma reserva sua, com check-in feito e ainda em uso.', true, $volta);
        }
        if (!gravarCheckout((int)$r['id'], date('Y-m-d H:i:s', $agoraTs))) terminar('Não foi possível fazer o check-out. Tente de novo.', true, $volta);
        registrarDiario('Check-out feito: ' . $r['turma'] . ' saiu do ' . $nomeLab . '.', null, null, (string)$r['turma']);
        terminar('Check-out feito. O ' . $nomeLab . ' está “Livre” de novo. Obrigado!', false, $volta);
    }

    if ($acao === 'cancelar' || $acao === 'liberar') {
        $perm = podeCancelarReserva($r, $agoraTs);
        if (!$perm['pode']) terminar($perm['motivo'], true, $volta);
        $permitido = $acao === 'cancelar' ? ['confirmado', 'pendente', 'aguardando', 'liberavel'] : ['liberavel'];
        if (!in_array($r['status'], $permitido, true)) terminar('Essa reserva não pode mais ser ' . ($acao === 'cancelar' ? 'cancelada' : 'liberada') . '.', true, $volta);

        if ($r['origem'] === 'banco') {
            if (!cancelarReserva((int)$r['id'], usuarioNome())) terminar('Não foi possível alterar essa reserva (ela já teve check-in).', true, $volta);
        } else {
            liberarPeriodo($lab, $data, $per, usuarioNome());
            avisarTurmaAula((string)$r['turma'], 'cancelada', $lab, $data, $per, 'aula-lib:' . $lab . ':' . $data . ':' . $per);   // horário fixo: sem dono, só a turma
        }
        if ($acao === 'cancelar') {
            registrarDiario('Agendamento cancelado' . ($perm['terceiro'] ? ' pelo técnico' : '') . ': ' . $r['turma'] . ' (' . $nomeLab . ', ' . $quando . ').'
                . ($perm['terceiro'] && ($r['resp'] ?? '') !== '' ? ' Responsável: ' . $r['resp'] . '.' : ''));
            terminar('Agendamento cancelado e registrado.', false, $volta);
        }
        registrarDiario('Período liberado: ' . $r['turma'] . ' (' . $nomeLab . '). Turma avisada.');
        terminar('Período liberado e turma avisada.', false, $volta);
    }

    if ($acao === 'assumir') {
        if ($r['status'] !== 'liberavel') terminar('Esse período não está liberável.', true, $volta);
        $turmaNova = trim((string)($_POST['turma'] ?? ''));
        $turmaNova = interpretarTurma($turmaNova)['codigo'] ?? '';
        if ($turmaNova === '') terminar('Escolha a turma que vai pegar esse período.', true, $volta);

        if ($r['origem'] === 'banco') {
            if (!cancelarReserva((int)$r['id'], usuarioNome())) terminar('Não foi possível liberar essa reserva.', true, $volta);
        } else {
            liberarPeriodo($lab, $data, $per, usuarioNome());
            avisarTurmaAula((string)$r['turma'], 'cancelada', $lab, $data, $per, 'aula-lib:' . $lab . ':' . $data . ':' . $per);
        }
        $res = inserirReservas([[
            'lab' => $lab, 'data' => $data, 'periodo' => $per, 'turma' => $turmaNova,
            'dono' => usuarioId(), 'resp' => usuarioNome(), 'equip' => [],
        ]]);
        if ($res !== null) {
            if ($r['origem'] === 'fixo') desfazerLiberacao($lab, $data, $per);
            terminar('Alguém pegou esse período antes de você.', true, $volta);
        }
        // quem pega a vaga já está no laboratório: o check-in é feito junto
        $novoId = (int)bancoReservas()->lastInsertId();
        if ($novoId > 0) gravarCheckin($novoId, date('Y-m-d H:i:s', $agoraTs));
        registrarDiario($r['turma'] . ' ficou sem check-in. Período liberado e a turma foi avisada. Vaga assumida por ' . $turmaNova . ' no ' . $nomeLab . '.');
        terminar('Vaga sua! A turma original foi avisada com gentileza.', false, $volta);
    }
}

/* mediação de divergências */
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
        notificarPerfil('Técnico', 'divergencia', 'Técnico chamado para mediar',
            usuarioNome() . ' pediu ajuda numa divergência: ' . $a['turma'] . ' × ' . $b['turma'] . ' (' . ($labs[$b['lab_slug']] ?? $b['lab_slug']) . ', ' . quandoReserva($b['data'], $b['periodo']) . ').',
            linkAgenda($b['lab_slug'], $b['data']), null, (int)($_SESSION['uid'] ?? 0));
        terminar('Técnico avisado. Resposta em até 30 min.', false, $volta);
    }

    if (!ehGestor()) terminar('Só professor(a) e técnico(a) decidem, mas você pode chamar o técnico.', true, $volta);
    if (!in_array($b['status'], ['confirmado', 'pendente', 'aguardando', 'liberavel'], true)) {
        terminar($b['turma'] . ' já está em uso ou foi concluída: não dá mais para mudar.', true, $volta);
    }

    if ($acao === 'mover') {
        $ns = proximoPeriodoLivre($semana, $b, $hoje, $agora);
        if (!$ns) terminar('Sem período livre na semana.', true, $volta);
        $res = aplicarMudanca($b, ['data' => $ns[0], 'periodo' => $ns[1]]);
        $texto = $b['turma'] . ' foi pra ' . rotuloDia($ns[0]) . ' · ' . PERIODOS[$ns[1]]['rotulo'] . '.';
    } elseif ($acao === 'lab') {
        $slug = $div['lab_conflito'] ? outroLabLivre($semana, $b, $labs, $equipamentos) : null;
        if (!$slug) terminar('Nenhum lab livre nesse período.', true, $volta);
        $res = aplicarMudanca($b, ['lab' => $slug, 'equip' => equipamentosEquivalentes($semana, $b, $slug, $equipamentos) ?? []]);
        $texto = $b['turma'] . ' foi pro ' . $labs[$slug] . '.';
    } else {   // equip
        $cod = $div['comuns'][0] ?? null;
        $alt = $cod ? equipamentoAlternativo($semana, $b, $cod, $equipamentos) : null;
        if (!$alt) terminar('Sem equipamento reserva livre.', true, $volta);
        $res = aplicarMudanca($b, ['equip' => array_map(fn ($x) => $x === $cod ? $alt : $x, $b['equip'])]);
        $texto = $b['turma'] . ' usa ' . $alt . ' no lugar de ' . $cod . '.';
    }

    if ($res === 'dia_fechado') terminar('Esse destino cai em fim de semana ou feriado: os laboratórios não abrem.', true, $volta);
    if ($res === 'ocupado')  terminar('Esse destino acabou de ser ocupado. Tenta de novo.', true, $volta);
    if ($res === 'bloqueado') terminar('🚧 Esse destino está bloqueado pelo técnico.', true, $volta);
    if ($res !== null)       terminar('Não foi possível mudar essa reserva agora.', true, $volta);
    avisarMudancaReserva($b, $texto, (int)($_SESSION['uid'] ?? 0));   // dono e alunos da turma que mudou
    registrarDiario('Divergência resolvida: ' . $texto);
    terminar('Resolvido! As duas turmas foram avisadas.', false, $volta);
}

terminar('Ação desconhecida.', true, $volta);

} catch (Throwable $e) {
    error_log('LabSchedule ações: ' . $e->getMessage());
    terminar('Algo deu errado ao gravar. Tente de novo em instantes.', true, $volta);
}