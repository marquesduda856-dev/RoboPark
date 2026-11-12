<?php
require __DIR__ . '/dados.php';
exigirPermissao(podeVerMeusAgendamentos());
$paginaAtual = 'meus';

$meuId   = usuarioId();
$agoraTs = time();

function dataHora(int $ts): string
{
    return date('d/m', $ts) . ' às ' . date('H:i', $ts);
}

function dataCurta(string $ymd): string
{
    return DIAS_SEMANA[(int)date('w', strtotime($ymd))] . ', ' . date('d/m', strtotime($ymd));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $acao = $_POST['acao'] ?? '';
    $r    = null;

    if (!csrfValido($_POST['csrf'] ?? null)) {
        avisar('A página expirou. Tente de novo.', true);
    } elseif (!bancoDisponivel()) {
        avisar('Não foi possível falar com o banco de dados agora.', true);
    } elseif (!($r = reservaPorId((int)($_POST['id'] ?? 0))) || $r['dono'] !== $meuId) {
        avisar('Reserva não encontrada.', true);
    } else {
        $nomeLab = $labs[$r['lab_slug']] ?? $r['lab_slug'];
        $agora   = date('Y-m-d H:i:s', $agoraTs);
        $inicio  = tsReserva($r, 'inicio');
        $situacao = situacaoCheckin($r, $agoraTs);

        if ($acao === 'checkin') {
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
                    avisar('Check-in feito! O ' . $nomeLab . ' agora está “Em uso”.');
                } else {
                    avisar('Não foi possível fazer o check-in. Tente de novo.', true);
                }
            }
        } elseif ($acao === 'checkout') {
            if ($situacao !== 'feito') {
                avisar('Só dá para fazer check-out de uma reserva com check-in feito e ainda em uso.', true);
            } elseif (gravarCheckout($r['id'], $agora)) {
                avisar('Check-out feito. O ' . $nomeLab . ' está “Livre” de novo. Obrigado!');
            } else {
                avisar('Não foi possível fazer o check-out. Tente de novo.', true);
            }
        }
    }
    header('Location: meus_agendamentos.php');
    exit;
}

$ocupantes = labsEmUso();
$proximos  = [];
$historico = [];
foreach (reservasDoUsuario($meuId) as $r) {
    $situacao = situacaoCheckin($r, $agoraTs);
    if ($situacao === 'encerrado') {
        $historico[] = $r;
    } elseif ($situacao === 'feito') {
        $proximos[] = $r;
    } elseif (tsReserva($r, 'fim') < $agoraTs) {
        $historico[] = $r;
    } else {
        $proximos[] = $r;
    }
}
usort($proximos,  fn ($a, $b) => tsReserva($a, 'inicio') <=> tsReserva($b, 'inicio'));
usort($historico, fn ($a, $b) => tsReserva($b, 'inicio') <=> tsReserva($a, 'inicio'));

$disponiveisAgora = 0;
$emUsoAgora       = [];
foreach ($proximos as $r) {
    $situacao = situacaoCheckin($r, $agoraTs);
    $bloqueada = isset($ocupantes[$r['lab_slug']]) && $ocupantes[$r['lab_slug']]['id'] !== $r['id'];
    if ($situacao === 'janela' && !$bloqueada) $disponiveisAgora++;
    if ($situacao === 'feito') $emUsoAgora[] = $r;
}
$equipNomes = [];
foreach ($equipamentos as $eq) $equipNomes[$eq['codigo']] = $eq['nome'];
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Meus agendamentos — LabSchedule Academy</title>
    <link rel="stylesheet" href="css/fixos.css">
    <link rel="stylesheet" href="css/meus_agendamentos.css">
    <link rel="stylesheet" href="css/agendamento.css">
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

    <aside class="aviso aviso-regra" aria-label="Regras do check-in e do check-out">
        <strong>Como funcionam o check-in e o check-out</strong>
        <p>
            O <b>check-in</b> abre <b>10 minutos antes</b> do horário e vale até <b>15 minutos depois</b> do início.
            Antes disso ele não é feito. Se a turma anterior ainda estiver no laboratório, o check-in só libera
            depois do <b>check-out</b> dela.
            O <b>check-out</b> só aparece depois do check-in; se faltarem 10 minutos ou mais para o fim do seu horário,
            pedimos uma confirmação.
        </p>
    </aside>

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

                    $classe = $situacao === 'feito' ? 'confirmado' : ($situacao === 'tarde' ? 'liberada' : 'aguardando');
                    $equipTxt = implode(', ', array_map(fn ($c) => $equipNomes[$c] ?? $c, $r['equip']));
                ?>
                    <tr class="<?= $classe ?>">
                        <td class="data">
                            <time datetime="<?= e($r['data']) ?>"><?= e(dataCurta($r['data'])) ?></time>
                            <span class="horario"><?= e($r['inicio']) ?>–<?= e($r['fim']) ?></span>
                        </td>
                        <td><?= e($labs[$r['lab_slug']] ?? $r['lab_slug']) ?><?php if ($equipTxt !== ''): ?><small><?= e($equipTxt) ?></small><?php endif; ?></td>
                        <td><?= e($r['turma']) ?></td>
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
                            <?php if ($situacao === 'feito'): ?>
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
                            <?php if ($situacao === 'feito'): ?>
                                <form method="post" action="meus_agendamentos.php" data-checkout
                                      data-fim-ts="<?= (int)$fim ?>" data-fim-hora="<?= e($r['fim']) ?>">
                                    <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
                                    <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                                    <button type="submit" class="btn-primario" name="acao" value="checkout">Fazer check-out</button>
                                </form>
                            <?php elseif (!$bloqueada && ($situacao === 'janela' || ($situacao === 'cedo' && $hoje))): ?>
                                <form method="post" action="meus_agendamentos.php" data-checkin>
                                    <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
                                    <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                                    <button type="submit" class="btn-primario" name="acao" value="checkin">Fazer check-in</button>
                                </form>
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
                    $equipTxt = implode(', ', array_map(fn ($c) => $equipNomes[$c] ?? $c, $r['equip']));
                ?>
                    <tr class="<?= $usou ? '' : 'liberada' ?>">
                        <td class="data">
                            <time datetime="<?= e($r['data']) ?>"><?= e(dataCurta($r['data'])) ?></time>
                            <span class="horario"><?= e($r['inicio']) ?>–<?= e($r['fim']) ?></span>
                        </td>
                        <td><?= e($labs[$r['lab_slug']] ?? $r['lab_slug']) ?><?php if ($equipTxt !== ''): ?><small><?= e($equipTxt) ?></small><?php endif; ?></td>
                        <td><?= e($r['turma']) ?></td>
                        <td class="col-checkin">
                            <?php if ($usou): ?>
                                entrada às <?= e(date('H:i', strtotime($r['checkin_em']))) ?>
                                <small>saída às <?= e(date('H:i', strtotime($r['checkout_em']))) ?></small>
                            <?php else: ?>
                                check-in não feito
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($usou): ?>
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

<?php require __DIR__ . '/agendamento.php'; ?>

<script src="js/meus_agendamentos.js" defer></script>
</body>
</html>
