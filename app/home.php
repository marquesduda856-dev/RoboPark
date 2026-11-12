<?php
require __DIR__ . '/reservas_regras.php';
exigirLogin();

$paginaAtual = 'inicio';
$podeAgendar = podeAgendar();
$ehGestor    = ehGestor();
$meuId       = usuarioId();

$hojeYmd = date('Y-m-d');

$agoraSimulado = isset($_GET['minutos']) ? max(480, min(1320, (int)$_GET['minutos'])) : 480;

$reservasSemana = reservasDaSemana($agendamentos, segundaDaSemana($hojeYmd), $hojeYmd, $agoraSimulado);
$reservasHoje   = array_values(array_filter($reservasSemana, fn ($r) => $r['data'] === $hojeYmd));
$emUsoAgora     = labsEmUso();
$divergencias   = divergenciasDetalhadas($reservasSemana, $hojeYmd);
$liberaveis     = array_values(array_filter($reservasHoje, fn ($r) => ($r['status'] ?? '') === 'liberavel'));

$porLab = [];
foreach ($reservasHoje as $r) {
    $porLab[$r['lab_slug']][$r['periodo']][] = $r;
}

$horaFormatada = sprintf('%02d:%02d', intdiv($agoraSimulado, 60), $agoraSimulado % 60);
$primeiroNome  = explode(' ', trim(usuarioNome()))[0];
$csrf          = csrfToken();

$diasSemana = ['domingo', 'segunda-feira', 'terça-feira', 'quarta-feira', 'quinta-feira', 'sexta-feira', 'sábado'];
$meses      = [1 => 'janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];
$dataExtenso = $diasSemana[(int)date('w')] . ', ' . date('j') . ' de ' . $meses[(int)date('n')];

const LIMITES_PERIODO = ['m' => [480, 720], 't' => [780, 1080], 'n' => [1140, 1320]];
const CLASSE_PERIODO  = ['m' => 'manha', 't' => 'tarde', 'n' => 'noite'];

$pctAgora = round((($agoraSimulado - 480) / (1320 - 480)) * 100, 2);

function checkinFeito(array $r): bool {
    return !empty($r['checkin_feito'] ?? $r['checkin'] ?? $r['ci'] ?? false);
}

function estadoReserva(array $r, int $agora): string {
    [$ini, $fim] = LIMITES_PERIODO[$r['periodo']];
    if ($agora >= $fim) return 's-done';
    if ($agora < $ini)  return 's-soon';
    if (checkinFeito($r)) return 's-use';
    return $agora > $ini + 15 ? 's-ghost' : 's-wait';
}
?>
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#073b55">
    <title>Início — LabSchedule Academy</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,500;12..96,800&family=Instrument+Sans:wght@400;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="css/fixos.css">
    <link rel="stylesheet" href="css/painel.css">
</head>
<body>

<?php require __DIR__ . '/nav.php'; ?>

<main class="conteudo painel">

        <div class="card simbar">
            <span class="disp" id="clock"><?= $horaFormatada ?></span>
            <input type="range" id="sl" min="480" max="1320" step="5" value="<?= $agoraSimulado ?>" aria-label="Horário simulado de hoje">
            <span class="chip">simular hoje</span>
        </div>

        <div class="cabecalho">
            <div>
                <?php if ($ehGestor): ?>
                    <h1>Painel de hoje</h1>
                    <p><?= e($dataExtenso) ?></p>
                <?php else: ?>
                    <h1>Fala, <?= e($primeiroNome) ?>!</h1>
                    <p>Aqui todo mundo vê o mesmo horário.</p>
                <?php endif; ?>
            </div>
            <?php if ($podeAgendar): ?>
                <button type="button" class="btn btn-p" id="btn-novo-agendamento" data-abrir="dlg-agendamento">+ Novo agendamento</button>
            <?php endif; ?>
        </div>

        <section class="indicadores-uso" aria-label="Resumo de hoje">
            <?php if ($ehGestor): ?>
                <div class="card indicador">
                    <span class="indicador-valor indicador-valor-alerta"><?= count($divergencias) ?></span>
                    <span class="indicador-rotulo">divergências</span>
                </div>
                <div class="card indicador">
                    <span class="indicador-valor indicador-valor-aviso" id="cnt-liberaveis"><?= count($liberaveis) ?></span>
                    <span class="indicador-rotulo">liberáveis</span>
                </div>
            <?php else: ?>
                <div class="card indicador">
                    <span class="indicador-valor indicador-valor-primario"><?= count($reservasHoje) ?></span>
                    <span class="indicador-rotulo">agendamentos hoje</span>
                </div>
                <div class="card indicador">
                    <span class="indicador-valor indicador-valor-alerta"><?= count($divergencias) ?></span>
                    <span class="indicador-rotulo">divergências</span>
                </div>
            <?php endif; ?>
            <div class="card indicador">
                <span class="indicador-valor indicador-valor-primario" id="cnt-emuso"><?= count($emUsoAgora) ?>/<?= count($labs) ?></span>
                <span class="indicador-rotulo">labs em uso</span>
            </div>
        </section>

        <?php if ($ehGestor): ?>
        <section class="card secao" aria-labelledby="tit-precisa">
            <h2 id="tit-precisa">Precisa de você</h2>
            <?php if (!$divergencias && !$liberaveis): ?>
                <p class="vazio">Tudo certo por aqui.</p>
            <?php else: ?>
            <ul class="pendencias">
                <?php foreach ($divergencias as $d): ?>
                    <li class="pendencia">
                        <div>
                            <strong><?= e($d['a']['turma']) ?> × <?= e($d['b']['turma']) ?></strong>
                            <small><?= e(rotuloDia($d['data'])) ?> · <?= e(PERIODOS[$d['periodo']]['rotulo']) ?> · <?= e($labs[$d['lab']] ?? $d['lab']) ?></small>
                        </div>
                        <button type="button" class="btn btn-p" data-detalhe="tpl-div-<?= e(md5($d['k'])) ?>">Resolver</button>
                    </li>
                <?php endforeach; ?>

                <?php foreach ($liberaveis as $r): ?>
                    <li class="pendencia">
                        <div>
                            <strong><?= e($r['turma']) ?></strong>
                            <small><?= e($labs[$r['lab_slug']] ?? $r['lab_slug']) ?> · sem check-in há <?= max(15, $agoraSimulado - minutos(PERIODOS[$r['periodo']]['inicio'])) ?> min</small>
                        </div>
                        <form method="post" action="reserva_acoes.php">
                            <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                            <input type="hidden" name="acao" value="liberar">
                            <input type="hidden" name="id" value="<?= (int)($r['id'] ?? 0) ?>">
                            <button type="submit" class="btn btn-p">Liberar</button>
                        </form>
                    </li>
                <?php endforeach; ?>
            </ul>
            <?php endif; ?>
        </section>
        <?php endif; ?>

        <section class="card secao" aria-labelledby="tit-periodo">
            <h2 id="tit-periodo">Hoje por período</h2>
            <div class="rolagem">
                <div class="linha-tempo">
                    <div></div>
                    <div class="linha-tempo__eixo">
                        <span class="periodo periodo--manha"><b>Manhã</b> 08:00–12:00</span>
                        <span class="periodo periodo--tarde"><b>Tarde</b> 13:00–18:00</span>
                        <span class="periodo periodo--noite"><b>Noite</b> 19:00–22:00</span>
                    </div>

                    <?php $primeiro = true; foreach ($labs as $slug => $nomeLab):
                        $maxEmpilhadas = 1;
                        foreach (['m', 't', 'n'] as $k) $maxEmpilhadas = max($maxEmpilhadas, count($porLab[$slug][$k] ?? []));
                        $altura = 8 + $maxEmpilhadas * 32 + 4;
                    ?>
                        <div class="linha-tempo__lab">
                            <strong><?= e($nomeLab) ?></strong>
                            <small><?= isset($emUsoAgora[$slug]) ? 'Em uso agora' : 'Livre agora' ?></small>
                        </div>
                        <div class="linha-tempo__trilho<?= $primeiro ? ' linha-tempo__trilho--primeiro' : '' ?>"
                             data-lab="<?= e($slug) ?>"
                             style="--agora: <?= $pctAgora ?>%; min-height: <?= max(44, $altura) ?>px;">
                            <?php foreach (['m', 't', 'n'] as $chave): ?>
                                <span class="faixa faixa--<?= CLASSE_PERIODO[$chave] ?>" aria-hidden="true"></span>
                                <?php
                                $lista = $porLab[$slug][$chave] ?? [];
                                foreach ($lista as $i => $r):
                                    $conflito = !empty($r['conflito']) || count($lista) > 1;
                                    $idTpl = 'tpl-res-' . e($slug . '-' . $chave . '-' . $i);
                                ?>
                                    <button type="button"
                                            class="reserva reserva--<?= CLASSE_PERIODO[$chave] ?> <?= estadoReserva($r, $agoraSimulado) ?><?= $conflito ? ' cf' : '' ?>"
                                            style="top: <?= 4 + $i * 32 ?>px;"
                                            data-periodo-chave="<?= $chave ?>"
                                            data-checkin-feito="<?= checkinFeito($r) ? 1 : 0 ?>"
                                            data-detalhe="<?= $idTpl ?>"
                                            title="<?= e($r['turma']) ?>">
                                        <?= $conflito ? '⚠ ' : '' ?><?= e($r['turma']) ?>
                                    </button>
                                    <template id="<?= $idTpl ?>">
                                        <h2><?= e($r['turma']) ?></h2>
                                        <dl>
                                            <dt>Laboratório</dt><dd><?= e($nomeLab) ?></dd>
                                            <dt>Período</dt><dd><?= e(PERIODOS[$chave]['rotulo'] ?? $chave) ?></dd>
                                            <?php if (!empty($r['responsavel'])): ?>
                                                <dt>Responsável</dt><dd><?= e($r['responsavel']) ?></dd>
                                            <?php endif; ?>
                                            <dt>Check-in</dt><dd><?= checkinFeito($r) ? 'Feito' : 'Pendente' ?></dd>
                                            <?php if ($conflito): ?>
                                                <dt>Atenção</dt><dd>Conflito com outra reserva neste período</dd>
                                            <?php endif; ?>
                                        </dl>
                                    </template>
                                <?php endforeach; ?>
                            <?php endforeach; ?>
                            <span class="agora" aria-hidden="true"></span>
                        </div>
                    <?php $primeiro = false; endforeach; ?>
                </div>
            </div>
        </section>

        <?php renderRodape(); ?>
    </main>

<?php foreach ($divergencias as $d): ?>
    <template id="tpl-div-<?= e(md5($d['k'])) ?>">
        <h2>Resolver divergência</h2>
        <dl>
            <dt>Turmas</dt><dd><?= e($d['a']['turma']) ?> × <?= e($d['b']['turma']) ?></dd>
            <dt>Quando</dt><dd><?= e(rotuloDia($d['data'])) ?> · <?= e(PERIODOS[$d['periodo']]['rotulo']) ?></dd>
            <dt>Onde</dt><dd><?= e($labs[$d['lab']] ?? $d['lab']) ?></dd>
        </dl>
        <div class="dlg-acoes">
            <a class="btn btn-p" href="agenda.php">Abrir na agenda</a>
        </div>
    </template>
<?php endforeach; ?>

<dialog id="dlg-reserva" aria-label="Detalhes">
    <div id="dlg-reserva-corpo"></div>
    <form method="dialog" class="dlg-acoes">
        <button class="btn">Fechar</button>
    </form>
</dialog>

<script src="js/home.js" defer></script>
</body>
</html>