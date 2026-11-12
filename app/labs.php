<?php
require __DIR__ . '/dados.php';
exigirLogin();
$paginaAtual = 'labs';
$podeAgendar = podeAgendar();

$hojeYmd     = date('Y-m-d');
$agora       = (int)date('G') * 60 + (int)date('i');
$segundaYmd  = segundaDaSemana($hojeYmd);
$segundaProx = date('Y-m-d', strtotime('+7 day', strtotime($segundaYmd)));

$reservasSemana = reservasDaSemana($agendamentos, $segundaYmd,  $hojeYmd, $agora);
$reservasProx   = reservasDaSemana($agendamentos, $segundaProx, $hojeYmd, $agora);
$totalPeriodos  = 5 * count(PERIODOS);
$emUsoAgora     = labsEmUso();

$cartoes = [];
foreach ($labs as $slug => $nomeLab) {
    $periodosOcupados = [];
    $emUso = isset($emUsoAgora[$slug]);
    foreach ($reservasSemana as $r) {
        if ($r['lab_slug'] !== $slug) continue;
        $periodosOcupados[$r['data'] . '|' . $r['periodo']] = true;
    }
    $ocupacao = (int)round(count($periodosOcupados) / $totalPeriodos * 100);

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

    $equipLab = [];
    foreach ($equipamentos as $eq) {
        if ($eq['lab'] === $nomeLab) {
            $equipLab[] = $eq['nome'] . ($eq['status'] === 'manutencao' ? ' (manutenção)' : '');
        }
    }

    $cartoes[] = [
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
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Laboratórios — LabSchedule Academy</title>
    <link rel="stylesheet" href="css/fixos.css">
    <link rel="stylesheet" href="css/labs.css">
    <link rel="stylesheet" href="css/agendamento.css">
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

    <section class="cards">
        <?php foreach ($cartoes as $c): ?>
            <article class="card-lab">
                <div class="card-topo">
                    <h3><?= e($c['nome']) ?></h3>
                    <?php if ($c['emUso']): ?>
                        <span class="selo selo-em-uso">Em uso</span>
                    <?php else: ?>
                        <span class="selo selo-disponivel">Livre</span>
                    <?php endif; ?>
                </div>
                <?php ?>
                <p><?= e((int)$c['pessoas'] . ' pessoas · ' . $c['proximo'] . "\n"
                       . ($c['equip'] ? implode(', ', $c['equip']) : 'Sem equipamentos cadastrados')) ?></p>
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

<?php if ($podeAgendar) require __DIR__ . '/agendamento.php'; ?>
</body>
</html>
