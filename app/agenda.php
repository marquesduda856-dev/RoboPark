<?php
require_once __DIR__ . '/dados.php';
exigirLogin();

function urlAgenda(string $lab, string $data): string
{
    $q = ['lab' => $lab, 'data' => $data];
    if ($lab === '') unset($q['lab']);
    if ($data === date('Y-m-d')) unset($q['data']);
    return basename($_SERVER['SCRIPT_NAME']) . ($q ? '?' . http_build_query($q) : '');
}

$hojeYmd = date('Y-m-d');
$agora   = (int)date('G') * 60 + (int)date('i');
$dataSel = dataValida($_GET['data'] ?? null) ?? $hojeYmd;

$segundaYmd = segundaDaSemana($dataSel);
$dias = [];
foreach (range(0, 4) as $i) {
    $ts = strtotime("+$i day", strtotime($segundaYmd));
    $dias[] = [
        'data'  => date('Y-m-d', $ts),
        'sigla' => mb_strtoupper(DIAS_SEMANA[(int)date('w', $ts)]),
        'dia'   => date('d', $ts),
    ];
}
$sexta = $dias[4]['data'];

$ehVisitante = (perfilAtual() === 'Visitante');
$podeAgendar = podeAgendar();
$meuId       = usuarioId();

$pedido   = $_GET['lab'] ?? null;
$labAtivo = (is_string($pedido) && isset($labs[$pedido])) ? $pedido : (string)array_key_first($labs);
$nomeLabAtivo = $labs[$labAtivo];

$reservas = reservasDaSemana($agendamentos, $segundaYmd, $hojeYmd, $agora);

$grade = [];
foreach ($reservas as $r) {
    if ($r['lab_slug'] === $labAtivo) {
        $grade[$r['data']][$r['periodo']][] = $r;
    }
}

$celulas = [];
$ocupados = 0;
$pendentes = 0;
$livresFuturos = [];
foreach ($dias as $di => $d) {
    foreach (PERIODOS as $chave => $p) {
        $lista = $grade[$d['data']][$chave] ?? [];
        if ($lista) {
            $ocupados++;
            if ($lista[0]['status'] === 'pendente') $pendentes++;
            $celulas[$d['data']][$chave] = [
                'tipo'     => 'reserva',
                'reserva'  => $lista[0],
                'extras'   => count($lista) - 1,
                'conflito' => in_array(true, array_column($lista, 'conflito'), true),
            ];
            continue;
        }
        $encerrado = $d['data'] < $hojeYmd || ($d['data'] === $hojeYmd && $agora >= minutos($p['fim']));
        $celulas[$d['data']][$chave] = ['tipo' => $encerrado ? 'encerrado' : 'livre'];
        if (!$encerrado) {
            $livresFuturos[] = ['indice' => $di, 'dia' => $d, 'chave' => $chave, 'periodo' => $p];
        }
    }
}
$totalPeriodos = count($dias) * count(PERIODOS);
$livres        = $totalPeriodos - $ocupados;
$ocupacao      = (int)round($ocupados / $totalPeriodos * 100);

$tsSeg = strtotime($segundaYmd);
$tsSex = strtotime($sexta);
if (date('n Y', $tsSeg) === date('n Y', $tsSex)) {
    $semanaTexto = date('j', $tsSeg) . ' a ' . date('j', $tsSex)
                 . ' de ' . MESES[(int)date('n', $tsSex) - 1] . ' de ' . date('Y', $tsSex);
} else {
    $semanaTexto = date('j', $tsSeg) . ' de ' . MESES[(int)date('n', $tsSeg) - 1]
                 . ' a ' . date('j', $tsSex) . ' de ' . MESES[(int)date('n', $tsSex) - 1]
                 . ' de ' . date('Y', $tsSex);
}

$tsPrimeiro  = strtotime(date('Y-m-01', strtotime($dataSel)));
$diasNoMes   = (int)date('t', $tsPrimeiro);
$offsetMes   = (int)date('N', $tsPrimeiro) - 1;
$mesAnterior = date('Y-m-d', strtotime('-1 month', $tsPrimeiro));
$mesSeguinte = date('Y-m-d', strtotime('+1 month', $tsPrimeiro));
$mesRotulo   = ucfirst(MESES[(int)date('n', $tsPrimeiro) - 1]) . ' ' . date('Y', $tsPrimeiro);

$paginaAtual = 'agenda';
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Agenda — LabSchedule Academy</title>
    <link rel="stylesheet" href="css/fixos.css?v=2">
    <link rel="stylesheet" href="css/agenda.css?v=2">
    <link rel="stylesheet" href="css/agendamento.css?v=2">
</head>
<body>
<?php require __DIR__ . '/nav.php'; ?>

<main class="conteudo">

    <div class="conteudo-cabecalho">
        <div>
            <h1>Agenda do laboratório</h1>
            <p>Veja o que já está agendado e escolha um período disponível.</p>
        </div>
        <?php if ($podeAgendar): ?>
            <button type="button" class="btn-primario" data-abrir="dlg-agendamento">+ Novo agendamento</button>
        <?php endif; ?>
    </div>

    <div class="agenda-layout">

        <section class="cartao agenda-principal">

            <nav class="abas" aria-label="Escolher laboratório">
                <?php foreach ($labs as $slug => $nomeLab): ?>
                    <a class="aba <?= $slug === $labAtivo ? 'ativa' : '' ?>"
                       href="<?= htmlspecialchars(urlAgenda($slug, $dataSel)) ?>"
                       <?= $slug === $labAtivo ? 'aria-current="page"' : '' ?>><?= htmlspecialchars(preg_replace('/^Lab de /', '', $nomeLab)) ?></a>
                <?php endforeach; ?>
            </nav>

            <div class="legenda" aria-label="Legenda">
                <span class="leg">Disponível</span>
                <span class="leg leg-confirmado">Confirmado</span>
                <span class="leg leg-pendente">Pendente</span>
                <span class="leg leg-minha">Meu agendamento</span>
            </div>

            <div class="agenda-titulo">
                <h2><?= htmlspecialchars($nomeLabAtivo) ?></h2>
                <p>Semana de <?= htmlspecialchars($semanaTexto) ?> · períodos com horário</p>
            </div>

            <div class="semana-rolagem">
                <div class="semana">
                    <div></div>
                    <?php foreach ($dias as $d): ?>
                        <a class="semana-dia <?= $d['data'] === $dataSel ? 'sel' : '' ?>"
                           href="<?= htmlspecialchars(urlAgenda($labAtivo, $d['data'])) ?>"
                           <?= $d['data'] === $dataSel ? 'aria-current="date"' : '' ?>><?= $d['sigla'] ?> <?= $d['dia'] ?></a>
                    <?php endforeach; ?>

                    <?php foreach (PERIODOS as $chave => $p): ?>
                        <div class="semana-periodo">
                            <strong><?= htmlspecialchars($p['rotulo']) ?></strong>
                            <small><?= $p['inicio'] ?>–<?= $p['fim'] ?></small>
                        </div>

                        <?php foreach ($dias as $di => $d):
                            $c = $celulas[$d['data']][$chave];
                        ?>
                            <?php if ($c['tipo'] === 'reserva'):
                                $r = $c['reserva'];
                                $minha = ($r['dono'] ?? '') !== '' && $r['dono'] === $meuId;
                                $classe = 'slot slot-reserva rc-' . $r['status']
                                        . ($minha ? ' rc-minha' : '')
                                        . ($c['conflito'] ? ' rc-conflito' : '');
                            ?>
                                <div class="<?= $classe ?>">
                                    <strong class="rc-turma"><?= htmlspecialchars($r['turma']) ?></strong>
                                    <span class="rc-resp"><?= htmlspecialchars($ehVisitante ? nomeAbreviado($r['resp']) : $r['resp']) ?></span>
                                    <span class="rc-status">
                                        <?= $rotulos[$r['status']] ?>
                                        <?php if ($c['conflito']): ?> · ⚠ divergência<?php endif; ?>
                                        <?php if ($c['extras'] > 0): ?> · +<?= (int)$c['extras'] ?><?php endif; ?>
                                    </span>
                                </div>

                            <?php elseif ($c['tipo'] === 'livre' && $podeAgendar): ?>
                                <button type="button" class="slot slot-livre"
                                        data-abrir="dlg-agendamento" data-preencher
                                        data-lab="<?= htmlspecialchars($labAtivo) ?>"
                                        data-lab-nome="<?= htmlspecialchars($nomeLabAtivo) ?>"
                                        data-data="<?= htmlspecialchars($d['data']) ?>" data-periodo="<?= htmlspecialchars($chave) ?>">+ Disponível</button>

                            <?php elseif ($c['tipo'] === 'livre'): ?>
                                <div class="slot slot-livre">Disponível</div>

                            <?php else: ?>
                                <div class="slot slot-encerrado" aria-label="Período encerrado"></div>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    <?php endforeach; ?>
                </div>
            </div>
        </section>

        <aside class="agenda-lateral">

            <section class="cartao calendario" aria-label="Calendário">
                <div class="cal-titulo">
                    <a class="cal-nav" href="<?= htmlspecialchars(urlAgenda($labAtivo, $mesAnterior)) ?>" aria-label="Mês anterior">‹</a>
                    <strong class="disp"><?= htmlspecialchars($mesRotulo) ?></strong>
                    <a class="cal-nav" href="<?= htmlspecialchars(urlAgenda($labAtivo, $mesSeguinte)) ?>" aria-label="Próximo mês">›</a>
                </div>
                <div class="cal-grade">
                    <?php foreach (['S', 'T', 'Q', 'Q', 'S', 'S', 'D'] as $letra): ?>
                        <span class="cal-cab"><?= $letra ?></span>
                    <?php endforeach; ?>

                    <?php for ($vazio = 0; $vazio < $offsetMes; $vazio++): ?>
                        <span></span>
                    <?php endfor; ?>

                    <?php for ($n = 1; $n <= $diasNoMes; $n++):
                        $ymd = date('Y-m-', $tsPrimeiro) . sprintf('%02d', $n);
                        $cls = 'cal-dia'
                             . ($ymd >= $segundaYmd && $ymd <= $sexta ? ' cal-na-semana' : '')
                             . ($ymd === $dataSel ? ' cal-sel' : '');
                    ?>
                        <a class="<?= $cls ?>" href="<?= htmlspecialchars(urlAgenda($labAtivo, $ymd)) ?>"
                           <?= $ymd === $dataSel ? 'aria-current="date"' : '' ?>><?= $n ?></a>
                    <?php endfor; ?>
                </div>
            </section>

            <section class="cartao resumo" aria-labelledby="titulo-resumo">
                <h2 id="titulo-resumo">Resumo da semana</h2>
                <p class="resumo-linha">Ocupação do laboratório <strong><?= $ocupacao ?>%</strong></p>
                <div class="barra" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= $ocupacao ?>">
                    <i style="width: <?= $ocupacao ?>%"></i>
                </div>
                <div class="resumo-pilulas">
                    <span class="pilula pilula-ocupado"><b><?= $ocupados ?></b> Ocupados</span>
                    <span class="pilula pilula-livre"><b><?= $livres ?></b> Livres</span>
                    <span class="pilula pilula-pendente"><b><?= $pendentes ?></b> Pendentes</span>
                </div>
            </section>

            <section class="cartao livres" aria-labelledby="titulo-livres">
                <h2 id="titulo-livres">Próximos horários livres</h2>
                <ul class="livres-lista">
                    <?php foreach (array_slice($livresFuturos, 0, 4) as $f): ?>
                        <li class="livre-item">
                            <span>
                                <strong><?= $f['dia']['sigla'] ?> <?= $f['dia']['dia'] ?></strong>
                                <small><?= htmlspecialchars($f['periodo']['rotulo']) ?> · <?= $f['periodo']['inicio'] ?>–<?= $f['periodo']['fim'] ?></small>
                            </span>
                            <?php if ($podeAgendar): ?>
                                <button type="button" class="btn-secundario"
                                        data-abrir="dlg-agendamento" data-preencher
                                        data-lab="<?= htmlspecialchars($labAtivo) ?>"
                                        data-lab-nome="<?= htmlspecialchars($nomeLabAtivo) ?>"
                                        data-data="<?= htmlspecialchars($f['dia']['data']) ?>" data-periodo="<?= htmlspecialchars($f['chave']) ?>">Agendar</button>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                    <?php if (!$livresFuturos): ?>
                        <li class="livre-vazio">Sem períodos livres nesta semana.</li>
                    <?php endif; ?>
                </ul>
            </section>

        </aside>
    </div>

    <?php renderRodape(); ?>
</main>

<?php if ($podeAgendar): ?>
<?php $segundaModal = $segundaYmd; ?>
<?php require __DIR__ . '/agendamento.php'; ?>
<?php endif; ?>
</body>
</html>