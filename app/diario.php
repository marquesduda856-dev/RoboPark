<?php
require __DIR__ . '/init.php';
exigirLogin();
require __DIR__ . '/diario_dados.php';

$bancoOk = bancoDiario() !== null;
$eventos = $bancoOk ? listarDiario(100) : [];

function rotuloHora(string $quando): string
{
    $ts = strtotime($quando);
    return date('Y-m-d', $ts) === date('Y-m-d') ? date('H:i', $ts) : date('d/m H:i', $ts);
}

$paginaAtual = 'diario';
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Diário público — LabSchedule Academy</title>
    <link rel="stylesheet" href="css/fixos.css">
    <link rel="stylesheet" href="css/diario.css">
</head>
<body>
<?php require __DIR__ . '/nav.php'; ?>

<main class="conteudo">
    <div class="conteudo-cabecalho">
        <div>
            <h1>Diário público</h1>
            <p>Tudo que acontece fica aqui, com horário e quem fez. Transparência pros dois lados.</p>
        </div>
    </div>

    <?php if (!$bancoOk): ?>
        <p class="aviso-banco">O banco de dados está fora do ar: não foi possível carregar o diário agora.</p>
    <?php endif; ?>

    <section class="cartao">
        <?php if ($eventos): ?>
            <ul class="lista-diario">
                <?php foreach ($eventos as $ev): ?>
                    <li>
                        <span class="hora"><?= e(rotuloHora($ev['quando'])) ?></span>
                        <span><?= e($ev['texto']) ?></span>
                        <span class="autor">· <?= e($ev['autor']) ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php elseif ($bancoOk): ?>
            <p class="diario-vazio">Nada registrado ainda. As ações do sistema vão aparecer aqui.</p>
        <?php endif; ?>
    </section>

    <?php renderRodape(); ?>
</main>
</body>
</html>