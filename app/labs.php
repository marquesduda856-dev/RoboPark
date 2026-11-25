<?php
/* labs.php - laboratórios: um cartão por lab com status, capacidade e equipamentos. */

require __DIR__ . '/logica/agenda_dados.php';   // init.php + dados e regras compartilhados com a agenda
exigirLogin();
header('Cache-Control: no-store, no-cache, must-revalidate');   // voltar/avançar no navegador não mostra uma versão velha dos selos
$paginaAtual = 'labs';   // marca "Labs" como ativo no menu
$podeAgendar = podeAgendar();

/* semana atual e a próxima */
$hojeYmd     = date('Y-m-d');
$feriadoHoje  = nomeFeriado($hojeYmd);        // nome do feriado de hoje (ou null)
$fechadoHoje  = motivoDiaFechado($hojeYmd);   // feriado ou fim de semana: os laboratórios não abrem (todos os horários indisponíveis)
$agora       = (int)date('G') * 60 + (int)date('i');
$segundaYmd  = segundaDaSemana($hojeYmd);
$segundaProx = date('Y-m-d', strtotime('+7 day', strtotime($segundaYmd)));

$reservasSemana = reservasDaSemana($agendamentos, $segundaYmd,  $hojeYmd, $agora);
$reservasProx   = reservasDaSemana($agendamentos, $segundaProx, $hojeYmd, $agora);
$diasAbertos    = 0;   // segunda a sexta desta semana, fora feriados (mesma conta da Agenda)
for ($i = 0; $i < 5; $i++) if (nomeFeriado(date('Y-m-d', strtotime("+$i day", strtotime($segundaYmd)))) === null) $diasAbertos++;
$totalPeriodos  = max(1, $diasAbertos) * count(PERIODOS);   // dias abertos × manhã/tarde/noite
$emUsoAgora     = labsEmUso();           // [slug => reserva] com check-in feito e sem check-out
$bloqueiosHoje  = bloqueiosEntre($hojeYmd, $hojeYmd);   // laboratórios bloqueados pelo técnico hoje
$bloqueiosProx  = bloqueiosEntre(date('Y-m-d', strtotime('+1 day')), date('Y-m-d', strtotime('+7 day')));   // e nos próximos 7 dias

// período em andamento agora (manhã/tarde/noite); null entre um período e outro
$periodoAgora = null;
foreach (PERIODOS as $chavePer => $infoPer) {
    if ($agora >= minutos($infoPer['inicio']) && $agora < minutos($infoPer['fim'])) { $periodoAgora = $chavePer; break; }
}

/* números de cada laboratório */
$cartoes = [];
foreach ($labs as $slug => $nomeLab) {
    $periodosOcupados = [];
    $emUso = isset($emUsoAgora[$slug]);                 // check-in feito e ainda sem check-out
    $quemUsa = $emUso ? $emUsoAgora[$slug] : null;
    $aguardando = null;                                 // reservada para agora, esperando o check-in (tolerância de 15 min)
    foreach ($reservasSemana as $r) {
        if ($r['lab_slug'] !== $slug) continue;
        $periodosOcupados[$r['data'] . '|' . $r['periodo']] = true;
        if ($r['data'] !== $hojeYmd) continue;
        // mesma regra da Agenda: aula fixa em andamento ou reserva com check-in = "em-uso"
        if (($r['status'] ?? '') === 'em-uso' && !$emUso) { $emUso = true; $quemUsa = $r; }
        if (($r['status'] ?? '') === 'aguardando')        { $aguardando = $r; }
    }
    $ocupacao = (int)round(count($periodosOcupados) / $totalPeriodos * 100);

    // próximo agendamento: o primeiro que ainda não começou (nesta semana ou na seguinte)
    $proximo = null;
    foreach (array_merge($reservasSemana, $reservasProx) as $r) {
        if ($r['lab_slug'] !== $slug) continue;
        $futuro = $r['data'] > $hojeYmd || ($r['data'] === $hojeYmd && minutos($r['inicio']) > $agora);
        if (!$futuro) continue;
        if ($proximo === null || [$r['data'], $r['inicio']] < [$proximo['data'], $proximo['inicio']]) {
            $proximo = $r;
        }
    }
    $textoProximo = 'sem próximos agendamentos';
    if ($proximo !== null) {
        $ts = strtotime($proximo['data']);
        $textoProximo = 'próximo: ' . mb_strtoupper(DIAS_SEMANA[(int)date('w', $ts)]) . ' ' . date('d', $ts)
                      . ' · ' . PERIODOS[$proximo['periodo']]['rotulo'];
    }

    // equipamentos do laboratório (os que estão em manutenção aparecem sinalizados)
    $equipLab = [];
    foreach ($equipamentos as $eq) {
        if ($eq['lab'] === $nomeLab) {
            $equipLab[] = $eq['nome'] . ($eq['status'] === 'manutencao' ? ' (manutenção)' : '');
        }
    }

    $bloqHoje = null;       // qualquer bloqueio de hoje (para o aviso)
    $fechadoAgora = false;  // vale para o horário de agora
    foreach ($bloqueiosHoje as $b) {
        if ($b['lab'] !== $slug) continue;
        $diaTodo = ($b['periodo'] === null || $b['periodo'] === '');
        if ($diaTodo || $b['periodo'] === $periodoAgora) { $fechadoAgora = true; $bloqHoje = $b; break; }
        $bloqHoje ??= $b;
    }
    $bloqProximo = null;    // se não há nada hoje: o próximo bloqueio dos próximos 7 dias
    if ($bloqHoje === null) {
        foreach ($bloqueiosProx as $b) { if ($b['lab'] === $slug) { $bloqProximo = $b; break; } }
    }

    $cartoes[] = [
        'bloqueio'  => $bloqHoje,
        'fechado'   => $fechadoAgora,
        'proxBloq'  => $bloqProximo,
        'usaAgora'  => $quemUsa,
        'aguarda'   => $aguardando,
        'nome'      => $nomeLab,
        'slug'      => $slug,
        'pessoas'   => $capacidadeLabs[$slug] ?? 0,
        'emUso'     => $emUso,
        'ocupacao'  => $ocupacao,
        'proximo'   => $textoProximo,
        'equip'     => $equipLab,
    ];
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<?php require __DIR__ . '/componentes/icones.php'; ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Laboratórios — LabSchedule Academy</title>
    <link rel="stylesheet" href="css/fixos.css">
    <link rel="stylesheet" href="css/labs.css">
    <link rel="stylesheet" href="css/agendamento.css?v=4">
    <script src="js/labs.js" defer></script>
</head>
<body>
<?php require __DIR__ . '/nav.php'; ?>

<main class="conteudo">
    <div class="conteudo-cabecalho">
        <div>
            <h1>Laboratórios</h1>
            <p>Onde a mágica acontece.</p>
        </div>
        <?php if ($podeAgendar): ?>
            <button type="button" class="btn-primario" data-abrir="dlg-agendamento">+ Novo agendamento</button>
        <?php endif; ?>
    </div>

    <section class="cards" id="cards-labs" aria-live="polite">
        <?php foreach ($cartoes as $c): ?>
            <article class="card-lab">
                <div class="card-topo">
                    <h3><?= e($c['nome']) ?></h3>
                    <?php if ($fechadoHoje): ?>
                        <span class="selo selo-fechado" title="<?= $feriadoHoje !== null ? 'Feriado: ' . e($feriadoHoje) : 'Fim de semana: o laboratório não abre' ?>">Indisponível (<?= $feriadoHoje !== null ? 'feriado' : 'fim de semana' ?>)</span>
                    <?php elseif ($c['fechado']): ?>
                        <span class="selo selo-fechado">Fechado</span>
                    <?php elseif ($c['emUso']): ?>
                        <span class="selo selo-em-uso">Em uso</span>
                    <?php else: ?>
                        <span class="selo selo-disponivel">Livre</span>
                    <?php endif; ?>
                </div>
                <?php // "\n" vira quebra de linha no card (white-space: pre-line no CSS)?>
                <p><?= e((int)$c['pessoas'] . ' pessoas · ' . $c['proximo'] . "\n"
                       . ($c['equip'] ? implode(', ', $c['equip']) : 'Sem equipamentos cadastrados')) ?></p>
                <?php if ($c['emUso'] && $c['usaAgora']): ?>
                    <p class="card-uso">● Em uso agora: <?= e($c['usaAgora']['turma']) ?> · <?= e($c['usaAgora']['resp']) ?></p>
                <?php elseif ($c['aguarda']): ?>
                    <p class="card-aguardando">⏳ Reservado agora por <?= e($c['aguarda']['turma']) ?>: aguardando check-in</p>
                <?php endif; ?>
                <?php if ($c['bloqueio']): ?>
                    <p class="card-bloqueio">🚧 <?= $c['fechado'] ? 'Fechado' : 'Fechará' ?> · <?= e(rotuloDoBloqueio($c['bloqueio']['periodo'])) ?>: <?= e($c['bloqueio']['motivo']) ?></p>
                <?php elseif ($c['proxBloq']): ?>
                    <p class="card-bloqueio">🚧 Fechado em <?= e(datasDoBloqueio($c['proxBloq'])) ?> · <?= e(rotuloDoBloqueio($c['proxBloq']['periodo'])) ?>: <?= e($c['proxBloq']['motivo']) ?></p>
                <?php endif; ?>
                <div class="barra-ocupacao" role="progressbar" aria-label="Ocupação da semana"
                     aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= (int)$c['ocupacao'] ?>">
                    <span class="barra" style="--p:<?= (int)$c['ocupacao'] ?>%"></span>
                </div>
                <p><?= (int)$c['ocupacao'] ?>% da semana reservado</p>
                <a class="btn" href="agenda.php?lab=<?= e($c['slug']) ?>">Ver agenda</a>
            </article>
        <?php endforeach; ?>
    </section>

    <?php renderRodape(); ?>
</main>

<?php if ($podeAgendar) require __DIR__ . '/componentes/modal_agendamento.php'; ?>
</body>
</html>
