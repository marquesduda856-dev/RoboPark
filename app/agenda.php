<?php
/* agenda.php - agenda do laboratório: grade semanal e calendário do mês. */

require_once __DIR__ . '/logica/agenda_dados.php';
require_once __DIR__ . '/logica/reservas_regras.php';   // podeCancelarReserva(): botão "Cancelar" dentro do horário
require_once __DIR__ . '/logica/avisos_checkin.php';   // avisos do sistema do dia
require_once __DIR__ . '/logica/feriados.php';         // nomeFeriado(): feriado = todos os horários indisponíveis
exigirLogin();

// link da própria página mantendo laboratório e dia
function urlAgenda(string $lab, string $data): string
{
    $q = ['lab' => $lab, 'data' => $data];
    if ($lab === '') unset($q['lab']);
    if ($data === date('Y-m-d')) unset($q['data']);
    return basename($_SERVER['SCRIPT_NAME']) . ($q ? '?' . http_build_query($q) : '');
}

/* estado da página */
$hojeYmd = date('Y-m-d');
$agora   = (int)date('G') * 60 + (int)date('i');
$dataSel = dataValida($_GET['data'] ?? null) ?? $hojeYmd;

$segundaYmd = segundaDaSemana($dataSel);
$dias = [];                                       // segunda a sexta da semana escolhida
foreach (range(0, 4) as $i) {
    $ts = strtotime("+$i day", strtotime($segundaYmd));
    $dias[] = [
        'data'  => date('Y-m-d', $ts),
        'sigla' => mb_strtoupper(DIAS_SEMANA[(int)date('w', $ts)]),
        'dia'   => date('d', $ts),
        'feriado' => nomeFeriado(date('Y-m-d', $ts)),   // null se for dia normal
    ];
}
$sexta = $dias[4]['data'];

$ehVisitante = (perfilAtual() === 'Visitante');       // visitante vê nomes abreviados (LGPD)
$podeAgendar = podeAgendar();                         // só Professor e Técnico agendam
$meuId       = usuarioId();                           // destaca "Meu agendamento" (reservas feitas por mim)

$pedido   = $_GET['lab'] ?? null;
$labAtivo = (is_string($pedido) && isset($labs[$pedido])) ? $pedido : (string)array_key_first($labs);
$nomeLabAtivo = $labs[$labAtivo];

/* reservas da semana */
$reservas = reservasDaSemana($agendamentos, $segundaYmd, $hojeYmd, $agora);
$bloqueiosSemana = bloqueiosEntre($segundaYmd, date('Y-m-d', strtotime('+6 day', strtotime($segundaYmd))));   // laboratórios bloqueados pelo técnico

// avisos do laboratório ativo no dia escolhido (visitante vê nomes abreviados)
$agoraTs = time();
$avisosDoDia = array_values(array_filter(
    avisosCheckin(array_filter($reservas, fn ($r) => $r['lab_slug'] === $labAtivo && $r['data'] === $dataSel), $agoraTs),
    fn ($a) => in_array($a['tipo'], ['sem-checkin', 'checkin', 'checkout'], true)   // lembretes e cancelamentos são do dono (Meus agendamentos)
));

/* grade do laboratório */
$grade = [];                                      // [data][periodo] => lista de reservas
foreach ($reservas as $r) {
    if ($r['lab_slug'] === $labAtivo) {
        $grade[$r['data']][$r['periodo']][] = $r;
    }
}

$celulas = [];
$indisponiveis = 0;   // períodos de feriado (não contam como livres nem ocupados)
$ocupados = 0;
$bloqueados = 0;
$pendentes = 0;
$livresFuturos = [];
foreach ($dias as $di => $d) {
    foreach (PERIODOS as $chave => $p) {
        if ($d['feriado']) {   // feriado: todos os horários do dia ficam INDISPONÍVEIS (vale mais que turma fixa ou bloqueio)
            $indisponiveis++;
            $celulas[$d['data']][$chave] = ['tipo' => 'feriado', 'feriado' => $d['feriado']];
            continue;
        }
        $lista = $grade[$d['data']][$chave] ?? [];
        $bloqueio = bloqueioDoHorario($bloqueiosSemana, $labAtivo, $d['data'], $chave);   // null se estiver liberado
        if (!$lista && $bloqueio) {
            $bloqueados++;
            $celulas[$d['data']][$chave] = ['tipo' => 'bloqueado', 'bloqueio' => $bloqueio];
            continue;
        }
        if ($lista) {
            $ocupados++;
            if (in_array($lista[0]['status'], ['pendente', 'aguardando'], true)) $pendentes++;
            $celulas[$d['data']][$chave] = [
                'tipo'     => 'reserva',
                'reserva'  => $lista[0],
                'extras'   => count($lista) - 1,
                'conflito' => in_array(true, array_column($lista, 'conflito'), true),
                'bloqueio' => $bloqueio,   // reserva que já existia dentro de um bloqueio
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
$totalPeriodos = count($dias) * count(PERIODOS) - $indisponiveis;   // feriados ficam fora da conta
$livres        = $totalPeriodos - $ocupados - $bloqueados;
$ocupacao      = $totalPeriodos > 0 ? (int)round($ocupados / $totalPeriodos * 100) : 0;

/* textos e calendário do mês */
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
$offsetMes   = (int)date('N', $tsPrimeiro) - 1;                       // 0 = o mês começa na segunda
$mesAnterior = date('Y-m-d', strtotime('-1 month', $tsPrimeiro));
$mesSeguinte = date('Y-m-d', strtotime('+1 month', $tsPrimeiro));
$mesRotulo   = ucfirst(MESES[(int)date('n', $tsPrimeiro) - 1]) . ' ' . date('Y', $tsPrimeiro);

$paginaAtual = 'agenda';
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<?php require __DIR__ . '/componentes/icones.php'; ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Agenda — LabSchedule Academy</title>
    <link rel="stylesheet" href="css/fixos.css?v=2">
    <link rel="stylesheet" href="css/agenda.css?v=2">
    <link rel="stylesheet" href="css/agendamento.css?v=4">
    <link rel="stylesheet" href="css/avisos.css">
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

        <!-- grade da semana -->
        <section class="cartao agenda-principal">

            <nav class="abas" aria-label="Escolher laboratório">
                <?php foreach ($labs as $slug => $nomeLab): ?>
                    <a class="aba <?= $slug === $labAtivo ? 'ativa' : '' ?>"
                       href="<?= htmlspecialchars(urlAgenda($slug, $dataSel)) ?>"
                       <?= $slug === $labAtivo ? 'aria-current="page"' : '' ?>><?= htmlspecialchars(preg_replace('/^(Laboratório|Lab) de /u', '', $nomeLab)) ?></a>
                <?php endforeach; ?>
            </nav>

            <div class="legenda" aria-label="Legenda">
                <span class="leg">Disponível</span>
                <span class="leg leg-confirmado">Confirmado</span>
                <span class="leg leg-pendente" title="Reservado, mas o responsável ainda não confirmou">Pendente</span>
                <span class="leg leg-minha">Meu agendamento</span>
                <span class="leg leg-feriado" title="Feriado: os laboratórios não abrem">Indisponível (feriado)</span>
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
                           <?= $d['data'] === $dataSel ? 'aria-current="date"' : '' ?>
                           <?= $d['feriado'] ? 'title="Feriado: ' . htmlspecialchars($d['feriado']) . '"' : '' ?>><?= $d['sigla'] ?> <?= $d['dia'] ?></a>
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
                                $cancelar = podeCancelarReserva($r, $agoraTs);   // técnico: qualquer uma · professor: só a própria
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
                                    <?php if (!empty($c['bloqueio'])): ?>
                                        <small class="rc-bloqueio">🚧 Laboratório bloqueado: <?= htmlspecialchars($c['bloqueio']['motivo']) ?></small>
                                    <?php endif; ?>
                                    <?php if ($cancelar['pode']): ?>
                                        <form method="post" action="reserva_acoes.php" class="rc-cancelar"
                                              data-confirmar="<?= htmlspecialchars('Cancelar o agendamento de ' . $r['turma'] . ' (' . $nomeLabAtivo . ', ' . rotuloDia($r['data']) . ' · ' . $p['rotulo'] . ')?' . ($cancelar['terceiro'] ? ' Ele foi feito por ' . $r['resp'] . ', que será avisado(a).' : '') . ' O horário volta a ficar disponível.') ?>">
                                            <input type="hidden" name="csrf" value="<?= htmlspecialchars(csrfToken()) ?>">
                                            <input type="hidden" name="acao" value="cancelar">
                                            <input type="hidden" name="volta" value="<?= htmlspecialchars(urlAgenda($labAtivo, $dataSel)) ?>">
                                            <input type="hidden" name="lab" value="<?= htmlspecialchars($r['lab_slug']) ?>">
                                            <input type="hidden" name="data" value="<?= htmlspecialchars($r['data']) ?>">
                                            <input type="hidden" name="periodo" value="<?= htmlspecialchars($r['periodo']) ?>">
                                            <input type="hidden" name="id" value="<?= (int)($r['id'] ?? 0) ?>">
                                            <button type="submit" class="rc-cancelar-btn"><?= $cancelar['terceiro'] ? 'Cancelar' : 'Cancelar' ?></button>
                                        </form>
                                    <?php elseif ($minha && $cancelar['motivo'] !== '' && in_array($r['status'], ['confirmado', 'pendente'], true)): ?>
                                        <small class="rc-sem-cancelar">Cancelar: só com 24 h ou mais de antecedência.</small>
                                    <?php endif; ?>
                                </div>

                            <?php elseif ($c['tipo'] === 'feriado'): ?>
                                <div class="slot slot-feriado" title="Feriado: <?= htmlspecialchars($c['feriado']) ?>">
                                    <strong>Indisponível</strong>
                                    <span>Feriado · <?= htmlspecialchars($c['feriado']) ?></span>
                                </div>

                            <?php elseif ($c['tipo'] === 'bloqueado'): ?>
                                <div class="slot slot-bloqueado" title="<?= htmlspecialchars($c['bloqueio']['motivo']) ?>">
                                    <strong>🚧 Bloqueado</strong>
                                    <span><?= htmlspecialchars($c['bloqueio']['motivo']) ?></span>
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

        <!-- coluna lateral -->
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
                             . ($ymd === $dataSel ? ' cal-sel' : '')
                             . (nomeFeriado($ymd) ? ' cal-feriado' : '');
                    ?>
                        <a class="<?= $cls ?>" href="<?= htmlspecialchars(urlAgenda($labAtivo, $ymd)) ?>"
                           <?= nomeFeriado($ymd) ? 'title="Feriado: ' . htmlspecialchars(nomeFeriado($ymd)) . '"' : '' ?>
                           <?= $ymd === $dataSel ? 'aria-current="date"' : '' ?>><?= $n ?></a>
                    <?php endfor; ?>
                </div>
            </section>

            <section class="cartao cartao-avisos" aria-labelledby="titulo-avisos">
                <h2 id="titulo-avisos">Avisos do dia <?= htmlspecialchars(date('d/m', strtotime($dataSel))) ?></h2>
                <p class="avisos-legenda"><?= htmlspecialchars($nomeLabAtivo) ?></p>
                <?php renderAvisos($avisosDoDia, $labs, $ehVisitante, 'Nenhum aviso neste dia.', $agoraTs); ?>
            </section>

            <section class="cartao resumo" aria-labelledby="titulo-resumo">
                <h2 id="titulo-resumo">Resumo da semana</h2>
                <p class="avisos-legenda"><?= htmlspecialchars($nomeLabAtivo) ?></p>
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
                <p class="avisos-legenda"><?= htmlspecialchars($nomeLabAtivo) ?></p>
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
<?php $segundaModal = $segundaYmd;   // os dias do modal são os da semana que está na tela?>
<?php require __DIR__ . '/componentes/modal_agendamento.php'; ?>
<?php endif; ?>
</body>
</html>