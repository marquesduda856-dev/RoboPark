<?php
require __DIR__ . '/init.php';

if (!function_exists('ehTecnico')) {
    function ehTecnico(): bool { return perfilAtual() === 'Técnico'; }
}

exigirPermissao(podeVerEquipamentos());
require __DIR__ . '/dados.php';
require_once __DIR__ . '/diario_dados.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $responder = function (string $mensagem, bool $erro = false): void {
        avisar($mensagem, $erro);
        header('Location: equip.php');
        exit;
    };

    if (!ehTecnico()) {
        http_response_code(403);
        $responder('Só o técnico pode alterar o status dos equipamentos.', true);
    }
    if (!csrfValido($_POST['csrf'] ?? null)) {
        $responder('Não deu pra concluir. Recarregue a página e tente de novo.', true);
    }

    $id   = (int) ($_POST['id'] ?? 0);
    $acao = $_POST['acao'] ?? '';

    $alvo = null;
    foreach ($equipamentos as $eq) {
        if ((int) $eq['id'] === $id) { $alvo = $eq; break; }
    }
    if ($alvo === null || !in_array($acao, ['manutencao', 'operar'], true)) {
        $responder('Equipamento ou ação inválidos.', true);
    }

    try {
        definirManutencao($id, $acao === 'manutencao');
    } catch (Throwable $e) {
        error_log('LabSchedule: ' . $e->getMessage());
        $responder('Não consegui salvar: o banco de dados está fora do ar.', true);
    }

    registrarDiario(($acao === 'manutencao' ? 'Equipamento em manutenção: ' : 'Equipamento voltou a operar: ')
        . $alvo['nome'] . ' (' . $alvo['codigo'] . ').');

    $responder($acao === 'manutencao'
        ? $alvo['nome'] . ' foi marcado em manutenção.'
        : $alvo['nome'] . ' voltou a operar.');
}

$rotulosEquip = ['disponivel' => 'Disponível', 'em-uso' => 'Em uso', 'manutencao' => 'Manutenção'];
$bancoOk = bancoDisponivel();

$paginaAtual = 'equip';
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Equipamentos — LabSchedule Academy</title>
    <link rel="stylesheet" href="css/fixos.css">
    <link rel="stylesheet" href="css/equip.css">
    <link rel="stylesheet" href="css/agendamento.css">
</head>
<body>
<?php require __DIR__ . '/nav.php'; ?>

<main class="conteudo">
    <div class="conteudo-cabecalho">
        <div>
            <h1>Equipamentos</h1>
            <p><?= ehGestor() ? 'Status e disponibilidade.' : 'Confere o que tá livre antes de reservar.' ?></p>
        </div>
        <button type="button" class="btn-primario" data-abrir="dlg-agendamento">+ Novo agendamento</button>
    </div>

    <?php if (ehTecnico() && !$bancoOk): ?>
        <p class="aviso-banco">O banco de dados está fora do ar: por enquanto não dá para alterar o status dos equipamentos.</p>
    <?php endif; ?>

    <section class="cartao">
        <table class="tabela-equip">
            <thead>
                <tr>
                    <th>Equipamento</th><th>Código</th><th>Laboratório</th><th>Status</th>
                    <?php if (ehTecnico()): ?><th></th><?php endif; ?>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($equipamentos as $eq): ?>
                <?php $naManutencao = $eq['status'] === 'manutencao'; ?>
                <tr>
                    <td><?= e($eq['nome']) ?></td>
                    <td><?= e($eq['codigo']) ?></td>
                    <td><?= e($eq['lab']) ?></td>
                    <td><span class="selo selo-<?= e($eq['status']) ?>"><?= e($rotulosEquip[$eq['status']] ?? $eq['status']) ?></span></td>
                    <?php if (ehTecnico()): ?>
                        <td>
                            <form method="post" action="equip.php">
                                <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
                                <input type="hidden" name="id" value="<?= (int) $eq['id'] ?>">
                                <button class="btn-secundario" name="acao" value="<?= $naManutencao ? 'operar' : 'manutencao' ?>"
                                        <?= $bancoOk ? '' : 'disabled' ?>>
                                    <?= $naManutencao ? 'Voltar a operar' : 'Marcar manutenção' ?>
                                </button>
                            </form>
                        </td>
                    <?php endif; ?>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </section>

    <?php renderRodape(); ?>
</main>

<?php require __DIR__ . '/agendamento.php'; ?>
</body>
</html>