<?php
/* meus_agendamentos.php - reservas do professor/técnico logado, com check-in e check-out. */

require __DIR__ . '/logica/agenda_dados.php';   // init.php + reservas do banco + equipamentos para o modal
require_once __DIR__ . '/logica/avisos_checkin.php';        // avisos do sistema (sem check-in, check-in e check-out)
require_once __DIR__ . '/logica/diario_dados.php';  // registrarDiario()
exigirPermissao(podeVerMeusAgendamentos());   // Visitante e Aluno voltam para o início
if (ehTecnico()) { header('Location: gerenciar_agendamentos.php'); exit; }   // técnico usa a página que lista os agendamentos de todos
$paginaAtual = 'meus';   // tem que bater com a chave do item no $itensMenu do nav.php

$meuId   = usuarioId();
$agoraTs = time();

// "09/11 às 13:00"
function dataHora(int $ts): string
{
    return date('d/m', $ts) . ' às ' . date('H:i', $ts);
}

// "seg, 09/11"
function dataCurta(string $ymd): string
{
    return DIAS_SEMANA[(int)date('w', strtotime($ymd))] . ', ' . date('d/m', strtotime($ymd));
}

/* ações */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $acao = $_POST['acao'] ?? '';
    $r    = null;

    if (!csrfValido($_POST['csrf'] ?? null)) {
        avisar('A página expirou. Tente de novo.', true);
    } elseif (!bancoDisponivel()) {
        avisar('Não foi possível falar com o banco de dados agora.', true);
    } elseif (!($r = reservaPorId((int)($_POST['id'] ?? 0), true)) || $r['dono'] !== $meuId) {
        avisar('Reserva não encontrada.', true);
    } else {
        $nomeLab = $labs[$r['lab_slug']] ?? $r['lab_slug'];
        $agora   = date('Y-m-d H:i:s', $agoraTs);
        $inicio  = tsReserva($r, 'inicio');
        $situacao = situacaoCheckin($r, $agoraTs);

        $quandoTxt = rotuloDia($r['data']) . ' · ' . PERIODOS[$r['periodo']]['rotulo'];
        $prazoTs   = !empty($r['prazo']) ? strtotime($r['prazo']) : prazoDeConfirmacao($r['data'], $r['periodo']);

        if (($r['confirmacao'] ?? '') === 'Cancelado') {
            avisar('Este agendamento já foi cancelado.', true);
        } elseif ($acao === 'confirmar') {
            if (!empty($r['mais32']) && empty($r['mais32_aceito'])) {
                avisar('Esse pedido para 32+ alunos depende da resposta de um técnico: você não precisa confirmar. Acompanhe o status aqui.', true);
            } elseif (($r['confirmacao'] ?? '') !== 'Pendente') {
                avisar('Este agendamento não está pendente.', true);
            } elseif ($agoraTs >= $prazoTs) {
                avisar('O prazo para confirmar terminou (24 horas antes do horário).', true);
            } elseif (confirmarReserva($r['id'], $agora)) {
                registrarDiario('Agendamento confirmado: ' . $r['turma'] . ' no ' . $nomeLab . ', ' . $quandoTxt . '.');
                avisar('Agendamento confirmado! Na Agenda ele agora aparece como “Confirmado”.');
            } else {
                avisar('Não foi possível confirmar. Tente de novo.', true);
            }
        } elseif ($acao === 'cancelar') {
            if (!empty($r['checkin_em'])) {
                avisar('Esse agendamento já teve check-in e não pode ser cancelado.', true);
            } elseif ($inicio - $agoraTs < CANCELAR_ANTES_HORAS * 3600) {
                avisar('Não é possível cancelar: faltam menos de 24 horas para o horário do agendamento.', true);
            } elseif (cancelarReserva($r['id'], usuarioNome())) {
                registrarDiario('Agendamento cancelado: ' . $r['turma'] . ' no ' . $nomeLab . ', ' . $quandoTxt . '. Horário liberado na Agenda.');
                avisar('Agendamento cancelado. O horário voltou a ficar disponível na Agenda.');
            } else {
                avisar('Não foi possível cancelar. Tente de novo.', true);
            }
        } elseif ($acao === 'checkin') {
            if ($situacao === 'cedo') {
                avisar('Ainda não está no horário do atendimento. O check-in abre ' . dataHora($inicio - CHECKIN_ANTES_MIN * 60)
                     . ' (10 minutos antes do início) e, por enquanto, não foi feito.', true);
            } elseif ($situacao === 'tarde') {
                avisar('O prazo de check-in terminou às ' . date('H:i', $inicio + TOLERANCIA_MIN * 60)
                     . ' (15 minutos depois do início). O check-in não foi feito.', true);
            } elseif ($situacao !== 'janela') {
                avisar('O check-in dessa reserva já foi feito.', true);
            } else {
                $ocupante = labsEmUso()[$r['lab_slug']] ?? null;
                if ($ocupante && $ocupante['id'] !== $r['id']) {
                    avisar($nomeLab . ' ainda está em uso por ' . $ocupante['resp'] . ' (' . $ocupante['turma']
                         . '). O check-in libera depois do check-out dessa pessoa.', true);
                } elseif (gravarCheckin($r['id'], $agora)) {
                    registrarDiario('Check-in feito: ' . $r['turma'] . ' no ' . $nomeLab . '.', null, null, (string)$r['turma']);
                    avisarTurmaAula((string)$r['turma'], 'iniciada', $r['lab_slug'], $r['data'], $r['periodo'], 'aula-checkin:' . $r['id']);   // alunos da turma: a aula começou
                    avisar('Check-in feito! O ' . $nomeLab . ' agora está “Em uso”.');
                } else {
                    avisar('Não foi possível fazer o check-in. Tente de novo.', true);
                }
            }
        } elseif ($acao === 'checkout') {
            if ($situacao !== 'feito') {
                avisar('Só dá para fazer check-out de uma reserva com check-in feito e ainda em uso.', true);
            } elseif (gravarCheckout($r['id'], $agora)) {
                registrarDiario('Check-out feito: ' . $r['turma'] . ' saiu do ' . $nomeLab . '.', null, null, (string)$r['turma']);
                avisar('Check-out feito. O ' . $nomeLab . ' está “Livre” de novo. Obrigado!');
            } else {
                avisar('Não foi possível fazer o check-out. Tente de novo.', true);
            }
        }
    }
    header('Location: meus_agendamentos.php');
    exit;
}

/* monta as listas */
$ocupantes = labsEmUso();   // [slug => reserva] de quem está com check-in e sem check-out
$proximos  = [];
$historico = [];
$minhas = reservasDoUsuario($meuId);
foreach ($minhas as $r) {
    if (($r['confirmacao'] ?? '') === 'Cancelado') { $historico[] = $r; continue; }   // cancelada: só no histórico
    $situacao = situacaoCheckin($r, $agoraTs);
    if ($situacao === 'encerrado') {
        $historico[] = $r;                                  // check-out feito
    } elseif ($situacao === 'feito') {
        $proximos[] = $r;                                   // em uso: fica aqui até o check-out
    } elseif (tsReserva($r, 'fim') < $agoraTs) {
        $historico[] = $r;                                  // o horário passou sem uso
    } else {
        $proximos[] = $r;
    }
}
usort($proximos,  fn ($a, $b) => tsReserva($a, 'inicio') <=> tsReserva($b, 'inicio'));
usort($historico, fn ($a, $b) => tsReserva($b, 'inicio') <=> tsReserva($a, 'inicio'));

$disponiveisAgora = 0;   // check-ins que podem ser feitos agora
$emUsoAgora       = [];  // reservas minhas com check-in feito
foreach ($proximos as $r) {
    $situacao = situacaoCheckin($r, $agoraTs);
    $bloqueada = isset($ocupantes[$r['lab_slug']]) && $ocupantes[$r['lab_slug']]['id'] !== $r['id'];
    if ($situacao === 'janela' && !$bloqueada) $disponiveisAgora++;
    if ($situacao === 'feito') $emUsoAgora[] = $r;
}
// avisos do sistema dos últimos 7 dias, só das minhas reservas
$avisos = array_slice(array_values(array_filter(
    avisosCheckin($minhas, $agoraTs),
    fn ($a) => $a['ts'] >= $agoraTs - 7 * 86400
)), 0, 12);
$pendentesConfirmar = array_values(array_filter($proximos, fn ($r) => ($r['confirmacao'] ?? '') === 'Pendente' && (empty($r['mais32']) || !empty($r['mais32_aceito']))));   // pedido de 32+ só aparece para confirmar depois que o técnico aceitar
$lembretes          = lembretesDeConfirmacao($meuId);   // faltam 10 min ou menos para o prazo
$equipNomes = [];
foreach ($equipamentos as $eq) $equipNomes[$eq['codigo']] = $eq['nome'];
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<?php require __DIR__ . '/componentes/icones.php'; ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Meus agendamentos — LabSchedule Academy</title>
    <link rel="stylesheet" href="css/fixos.css">
    <link rel="stylesheet" href="css/meus_agendamentos.css">
    <link rel="stylesheet" href="css/agendamento.css?v=4">
    <link rel="stylesheet" href="css/avisos.css">
</head>
<body>
<?php require __DIR__ . '/nav.php'; ?>

<main class="conteudo">

    <div class="conteudo-cabecalho">
        <div>
            <h1>Meus agendamentos</h1>
            <p>Seus próximos usos e o histórico. Faça o check-in ao chegar e o check-out ao sair.</p>
        </div>
        <button type="button" class="btn-primario" data-abrir="dlg-agendamento">+ Novo agendamento</button>
    </div>

    <?php if (!bancoDisponivel()): ?>
        <aside class="aviso aviso-liberada" role="alert">
            <span aria-hidden="true">⚠</span>
            <p><strong>Banco de dados fora do ar.</strong> Não foi possível carregar seus agendamentos agora.</p>
        </aside>
    <?php endif; ?>

    <!-- regras do check-in e do check-out (fixas) -->
    <aside class="aviso aviso-regra" aria-label="Regras do check-in e do check-out">
        <strong>Como funcionam o check-in e o check-out</strong>
        <p>
            O <b>check-in</b> abre <b>10 minutos antes</b> do horário e vale até <b>15 minutos depois</b> do início.
            Antes disso ele não é feito. Se a turma anterior ainda estiver no laboratório, o check-in só libera
            depois do <b>check-out</b> dela.
            O <b>check-out</b> só aparece depois do check-in; se faltarem 10 minutos ou mais para o fim do seu horário,
            pedimos uma confirmação.
        </p>
        <p>
            Todo agendamento novo nasce <b>Pendente</b>: <b>confirme</b> até <b>24 horas antes</b> do horário, senão o sistema
            cancela (10 minutos antes do prazo você recebe uma mensagem). Você só pode <b>cancelar</b> com <b>24 horas ou mais</b>
            de antecedência; cancelado, o horário volta a ficar disponível na Agenda.
        </p>
    </aside>

    <?php foreach ($lembretes as $lb): ?>
        <aside class="aviso aviso-liberada" role="alert">
            <span aria-hidden="true">⏰</span>
            <p>
                <strong>Confirme em até <?= (int)$lb['restante_min'] ?> min</strong> o agendamento de <?= e($lb['turma']) ?>
                (<?= e($lb['lab_nome']) ?>), senão ele será cancelado automaticamente.
            </p>
        </aside>
    <?php endforeach; ?>

    <?php if ($pendentesConfirmar && !$lembretes): ?>
        <aside class="aviso aviso-pendente" role="status">
            <span aria-hidden="true">📝</span>
            <p><strong><?= count($pendentesConfirmar) ?> agendamento(s) pendente(s) de confirmação.</strong> Confirme até 24 h antes do horário.</p>
        </aside>
    <?php endif; ?>

    <?php if ($disponiveisAgora > 0): ?>
        <aside class="aviso aviso-pendente" role="status">
            <span aria-hidden="true">⏰</span>
            <p><strong><?= (int)$disponiveisAgora ?> check-in(s) disponível(is) agora.</strong></p>
        </aside>
    <?php endif; ?>

    <?php foreach ($emUsoAgora as $r): ?>
        <aside class="aviso aviso-uso" role="status">
            <span aria-hidden="true">🔬</span>
            <p>
                <strong><?= e($labs[$r['lab_slug']] ?? $r['lab_slug']) ?> está em uso por você</strong>
                (<?= e($r['turma']) ?>, até <?= e($r['fim']) ?>). Faça o check-out ao sair.
            </p>
        </aside>
    <?php endforeach; ?>

    <section class="cartao cartao-avisos" aria-labelledby="titulo-avisos">
        <h2 id="titulo-avisos">Avisos do sistema</h2>
        <p class="avisos-legenda">Últimos 7 dias nos seus agendamentos: falta de check-in, check-ins e check-outs.</p>
        <?php renderAvisos($avisos, $labs, false, 'Nenhum aviso nos últimos 7 dias.', $agoraTs); ?>
    </section>

    <!-- abas: Próximos | Histórico (alternadas por js/meus_agendamentos.js) -->
    <div class="abas" role="tablist" aria-label="Meus agendamentos">
        <button type="button" class="aba ativa" role="tab" id="aba-proximos"
                aria-controls="painel-proximos" aria-selected="true" data-aba="proximos">
            Próximos <span class="aba-total"><?= count($proximos) ?></span>
        </button>
        <button type="button" class="aba" role="tab" id="aba-historico"
                aria-controls="painel-historico" aria-selected="false" data-aba="historico">
            Histórico <span class="aba-total"><?= count($historico) ?></span>
        </button>
    </div>

    <!-- próximos -->
    <section class="cartao" id="painel-proximos" role="tabpanel" aria-labelledby="aba-proximos">
        <div class="rolagem-tabela">
            <table class="tabela-meus">
                <thead>
                    <tr>
                        <th>Data e horário</th>
                        <th>Laboratório</th>
                        <th>Turma</th>
                        <th>Check-in</th>
                        <th>Status</th>
                        <th><span class="sr-only">Ação</span></th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($proximos as $r):
                    $situacao  = situacaoCheckin($r, $agoraTs);
                    $inicio    = tsReserva($r, 'inicio');
                    $fim       = tsReserva($r, 'fim');
                    $hoje      = $r['data'] === date('Y-m-d', $agoraTs);
                    $ocupante  = $ocupantes[$r['lab_slug']] ?? null;
                    $bloqueada = $hoje && $ocupante && $ocupante['id'] !== $r['id'] && in_array($situacao, ['cedo', 'janela'], true);
                    $abre      = $inicio - CHECKIN_ANTES_MIN * 60;
                    $limite    = $inicio + TOLERANCIA_MIN * 60;

                    $pendente  = ($r['confirmacao'] ?? '') === 'Pendente';
                    $emAnalise = $pendente && !empty($r['mais32']) && empty($r['mais32_aceito']);   // pedido de 32+: esperando o técnico aceitar ou recusar
                    $prazoTs   = $pendente && !$emAnalise ? (!empty($r['prazo']) ? strtotime($r['prazo']) : prazoDeConfirmacao($r['data'], $r['periodo'])) : 0;
                    $podeCancelar = empty($r['checkin_em']) && in_array($situacao, ['cedo', 'janela'], true)
                                    && ($inicio - $agoraTs) >= CANCELAR_ANTES_HORAS * 3600;
                    $semCancelar  = !$pendente && empty($r['checkin_em']) && in_array($situacao, ['cedo', 'janela'], true) && !$podeCancelar;
                    $classe = $pendente ? 'pendente' : ($situacao === 'feito' ? 'confirmado' : ($situacao === 'tarde' ? 'liberada' : 'aguardando'));
                    $equipTxt = implode(', ', array_map(fn ($c) => $equipNomes[$c] ?? $c, $r['equip']));
                ?>
                    <tr class="<?= $classe ?>">
                        <td class="data">
                            <time datetime="<?= e($r['data']) ?>"><?= e(dataCurta($r['data'])) ?></time>
                            <span class="horario"><?= e($r['inicio']) ?>–<?= e($r['fim']) ?></span>
                        </td>
                        <td><?= e($labs[$r['lab_slug']] ?? $r['lab_slug']) ?><?php if ($equipTxt !== ''): ?><small><?= e($equipTxt) ?></small><?php endif; ?></td>
                        <td><?= e($r['turma']) ?><?php if (!empty($r['alunos_faixa'])): ?><small><?= e(str_replace('-', '–', $r['alunos_faixa'])) ?> alunos</small><?php endif; ?></td>
                        <td class="col-checkin">
                            <?php if ($situacao === 'feito'): ?>
                                <span>feito às <?= e(date('H:i', strtotime($r['checkin_em']))) ?></span>
                            <?php elseif ($situacao === 'janela'): ?>
                                <span>aberto até <?= e(date('H:i', $limite)) ?></span>
                            <?php elseif ($situacao === 'cedo'): ?>
                                <span>abre <?= $hoje ? 'às ' . e(date('H:i', $abre)) : e(dataHora($abre)) ?></span>
                            <?php else: ?>
                                <span>não feito (prazo: <?= e(date('H:i', $limite)) ?>)</span>
                            <?php endif; ?>
                            <?php if ($bloqueada): ?>
                                <small>Aguardando check-out de <?= e($ocupante['resp']) ?></small>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($emAnalise): ?>
                                <span class="selo selo-pendente">Pendente</span>
                                <small>Aguardando a análise do técnico</small>
                            <?php elseif ($pendente): ?>
                                <span class="selo selo-pendente">Pendente</span>
                                <?php if (!empty($r['mais32_aceito'])): ?><small>Aceito pelo técnico</small><?php endif; ?>
                                <small>Confirme até <?= e(dataHora($prazoTs)) ?></small>
                            <?php elseif ($situacao === 'feito'): ?>
                                <span class="selo selo-em-uso">Em uso</span>
                            <?php elseif ($situacao === 'tarde'): ?>
                                <span class="selo selo-vaga-liberada">Check-in não feito</span>
                            <?php elseif ($bloqueada): ?>
                                <span class="selo selo-aguardando">Aguardando o laboratório</span>
                            <?php else: ?>
                                <span class="selo selo-aguardando">Aguardando check-in</span>
                            <?php endif; ?>
                        </td>
                        <td class="col-acao">
                            <div class="acoes-linha">
                            <?php if ($pendente && !$emAnalise): ?>
                                <form method="post" action="meus_agendamentos.php">
                                    <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
                                    <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                                    <button type="submit" class="btn-primario" name="acao" value="confirmar">Confirmar</button>
                                </form>
                            <?php endif; ?>
                            <?php if ($situacao === 'feito'): ?>
                                <form method="post" action="meus_agendamentos.php" data-checkout
                                      data-fim-ts="<?= (int)$fim ?>" data-fim-hora="<?= e($r['fim']) ?>">
                                    <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
                                    <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                                    <button type="submit" class="btn-primario" name="acao" value="checkout">Fazer check-out</button>
                                </form>
                            <?php elseif (!$pendente && !$bloqueada && ($situacao === 'janela' || ($situacao === 'cedo' && $hoje))): ?>
                                <form method="post" action="meus_agendamentos.php" data-checkin>
                                    <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
                                    <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                                    <button type="submit" class="btn-primario" name="acao" value="checkin">Fazer check-in</button>
                                </form>
                            <?php endif; ?>
                            <?php if ($podeCancelar): ?>
                                <form method="post" action="meus_agendamentos.php" data-cancelar
                                      data-resumo="<?= e($r['turma'] . ' (' . ($labs[$r['lab_slug']] ?? $r['lab_slug']) . ', ' . dataCurta($r['data']) . ' ' . $r['inicio'] . ')') ?>">
                                    <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
                                    <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                                    <button type="submit" class="btn-secundario" name="acao" value="cancelar">Cancelar</button>
                                </form>
                            <?php endif; ?>
                            </div>
                            <?php if ($semCancelar): ?>
                                <small class="sem-cancelar">Não é possível cancelar: faltam menos de 24 horas para o horário.</small>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>

                <?php if (!$proximos): ?>
                    <tr class="linha-vazia">
                        <td colspan="6">Você não tem agendamentos futuros. Reserve um horário na Agenda. ✨</td>
                    </tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

    <!-- histórico -->
    <section class="cartao" id="painel-historico" role="tabpanel" aria-labelledby="aba-historico" hidden>
        <div class="rolagem-tabela">
            <table class="tabela-meus">
                <thead>
                    <tr>
                        <th>Data e horário</th>
                        <th>Laboratório</th>
                        <th>Turma</th>
                        <th>Check-in / check-out</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($historico as $r):
                    $usou = !empty($r['checkout_em']);
                    $cancelado = ($r['confirmacao'] ?? '') === 'Cancelado';
                    $equipTxt = implode(', ', array_map(fn ($c) => $equipNomes[$c] ?? $c, $r['equip']));
                ?>
                    <tr class="<?= $usou ? '' : 'liberada' ?>">
                        <td class="data">
                            <time datetime="<?= e($r['data']) ?>"><?= e(dataCurta($r['data'])) ?></time>
                            <span class="horario"><?= e($r['inicio']) ?>–<?= e($r['fim']) ?></span>
                        </td>
                        <td><?= e($labs[$r['lab_slug']] ?? $r['lab_slug']) ?><?php if ($equipTxt !== ''): ?><small><?= e($equipTxt) ?></small><?php endif; ?></td>
                        <td><?= e($r['turma']) ?><?php if (!empty($r['alunos_faixa'])): ?><small><?= e(str_replace('-', '–', $r['alunos_faixa'])) ?> alunos</small><?php endif; ?></td>
                        <td class="col-checkin">
                            <?php if ($cancelado): ?>
                                —
                                <small>cancelado em <?= e(dataHora(strtotime($r['cancelado_em'] ?? 'now'))) ?> por <?= e(($r['cancelado_por'] ?? '') === 'Sistema' || ($r['cancelado_por'] ?? '') === '' ? (!empty($r['mais32']) && empty($r['mais32_aceito']) ? 'o sistema (sem resposta do técnico)' : 'o sistema (sem confirmação)') : $r['cancelado_por']) ?></small>
                            <?php elseif ($usou): ?>
                                entrada às <?= e(date('H:i', strtotime($r['checkin_em']))) ?>
                                <small>saída às <?= e(date('H:i', strtotime($r['checkout_em']))) ?></small>
                            <?php else: ?>
                                check-in não feito
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($cancelado): ?>
                                <span class="selo selo-cancelado">Cancelado</span>
                            <?php elseif ($usou): ?>
                                <span class="selo selo-usado">Concluído</span>
                            <?php else: ?>
                                <span class="selo selo-vaga-liberada">Não utilizado</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>

                <?php if (!$historico): ?>
                    <tr class="linha-vazia">
                        <td colspan="5">Ainda não há histórico por aqui.</td>
                    </tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

    <?php renderRodape(); ?>
</main>

<?php require __DIR__ . '/componentes/modal_agendamento.php'; ?>

<script src="js/meus_agendamentos.js" defer></script>
</body>
</html>
