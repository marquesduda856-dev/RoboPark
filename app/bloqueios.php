<?php
/* bloqueios.php - página em que o técnico bloqueia laboratórios por data e período. */

require __DIR__ . '/init.php';

if (!function_exists('ehTecnico')) {
    function ehTecnico(): bool { return perfilAtual() === 'Técnico'; }
}
exigirPermissao(ehTecnico());   // só técnico; os outros voltam para o início
require __DIR__ . '/logica/agenda_dados.php';
require_once __DIR__ . '/logica/diario_dados.php';

$hojeYmd = date('Y-m-d');
$uid     = (int)($_SESSION['uid'] ?? 0);

/* ações: criar / remover */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $responder = function (string $mensagem, bool $erro = false): void {
        avisar($mensagem, $erro);
        header('Location: bloqueios.php');
        exit;
    };
    if (!csrfValido($_POST['csrf'] ?? null)) $responder('Não deu pra concluir. Recarregue a página e tente de novo.', true);
    $acao = $_POST['acao'] ?? '';

    try {
        if ($acao === 'remover_todos') {   // grupo "todos os laboratórios": remove todos os bloqueios dele de uma vez
            $ids = array_values(array_filter(array_map('intval', explode(',', (string)($_POST['ids'] ?? ''))), fn ($i) => $i > 0));
            $primeiro = null;
            foreach ($ids as $i) { $removido = removerBloqueio($i, $uid, false); $primeiro ??= $removido; }
            if (!$primeiro) $responder('Esse bloqueio já não existe.', true);
            avisarLiberacaoDeTodos($ids[0], $primeiro, $uid);
            registrarDiario('Todos os laboratórios liberados (' . datasDoBloqueio($primeiro) . ', ' . mb_strtolower(rotuloDoBloqueio($primeiro['periodo'])) . ').');
            $responder('Bloqueio de todos os laboratórios removido. Eles já aceitam agendamentos de novo.');
        }
        if ($acao === 'remover') {
            $b = removerBloqueio((int)($_POST['id'] ?? 0), $uid);
            if (!$b) $responder('Esse bloqueio já não existe.', true);
            registrarDiario('Laboratório liberado: ' . ($labs[$b['lab']] ?? $b['lab']) . ' (' . datasDoBloqueio($b) . ', ' . mb_strtolower(rotuloDoBloqueio($b['periodo'])) . ').');
            $responder('Bloqueio removido. O laboratório já aceita agendamentos de novo.');
        }

        if ($acao === 'criar') {
            $lab     = (string)($_POST['laboratorio'] ?? '');
            $ini     = dataValida($_POST['inicio'] ?? null);
            $fim     = dataValida($_POST['fim'] ?? null) ?? $ini;
            $periodo = (string)($_POST['periodo'] ?? '');
            $motivo  = trim((string)preg_replace('/\s+/', ' ', (string)($_POST['motivo'] ?? '')));

            $todos = ($lab === BLOQUEIO_TODOS);
            if (!$todos && !isset($labs[$lab]))                       $responder('Escolha o laboratório (ou “Todos os laboratórios”).', true);
            if (!$ini || !$fim)                                       $responder('Informe a data (ou o período de datas) do bloqueio.', true);
            if ($ini < $hojeYmd)                                      $responder('A data inicial não pode ser anterior a hoje.', true);
            if ($fim < $ini)                                          $responder('A data final não pode ser anterior à inicial.', true);
            if ((strtotime($fim) - strtotime($ini)) / 86400 > 365)    $responder('O bloqueio pode ter no máximo 1 ano.', true);
            if ($periodo !== '' && !isset(PERIODOS[$periodo]))        $responder('Período inválido.', true);
            if (mb_strlen($motivo) < 5)                               $responder('Escreva o motivo do bloqueio (mínimo de 5 caracteres).', true);

            if ($todos) {
                $res = ['canceladas' => 0, 'turmas_avisadas' => 0];
                $primeiroId = 0;
                foreach (array_keys($labs) as $slug) {
                    $r = aplicarBloqueio($slug, $ini, $fim, $periodo === '' ? null : $periodo, $motivo, isset($_POST['cancelar']), $uid, usuarioNome(), false);
                    $primeiroId = $primeiroId ?: $r['id'];
                    $res['canceladas'] += $r['canceladas'];
                    $res['turmas_avisadas'] += $r['turmas_avisadas'];
                }
                avisarBloqueioDeTodos($primeiroId, $ini, $fim, $periodo === '' ? null : $periodo, $motivo, $uid);
                registrarDiario('Todos os laboratórios bloqueados (' . datasDoBloqueio(['data_inicio' => $ini, 'data_fim' => $fim]) . ', '
                    . mb_strtolower(rotuloDoBloqueio($periodo === '' ? null : $periodo)) . '). Motivo: ' . $motivo);
                $msg = 'Todos os laboratórios bloqueados.';
                if ($res['canceladas'] > 0) $msg .= ' ' . $res['canceladas'] . ' agendamento(s) cancelado(s) e os responsáveis foram avisados.';
                if ($res['turmas_avisadas'] > 0) $msg .= ' Alunos das turmas afetadas foram avisados.';
                $responder($msg);
            }
            $res = aplicarBloqueio($lab, $ini, $fim, $periodo === '' ? null : $periodo, $motivo, isset($_POST['cancelar']), $uid, usuarioNome());
            registrarDiario('Laboratório bloqueado: ' . $labs[$lab] . ' (' . datasDoBloqueio(['data_inicio' => $ini, 'data_fim' => $fim]) . ', '
                . mb_strtolower(rotuloDoBloqueio($periodo === '' ? null : $periodo)) . '). Motivo: ' . $motivo);
            $msg = $labs[$lab] . ' bloqueado.';
            if ($res['canceladas'] > 0) $msg .= ' ' . $res['canceladas'] . ' agendamento(s) cancelado(s) e os responsáveis foram avisados.';
            if ($res['turmas_avisadas'] > 0) $msg .= ' Alunos das turmas afetadas foram avisados.';
            $responder($msg);
        }
    } catch (Throwable $e) {
        error_log('LabSchedule bloqueios: ' . $e->getMessage());
        $responder('Não consegui salvar: o banco de dados está fora do ar.', true);
    }
    $responder('Ação inválida.', true);
}

$bancoOk   = bancoDisponivel();
$bloqueios = $bancoOk ? bloqueiosAtivos(true) : [];
$paginaAtual = 'bloqueios';
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<?php require __DIR__ . '/componentes/icones.php'; ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Bloqueio de laboratórios — LabSchedule Academy</title>
    <link rel="stylesheet" href="css/fixos.css">
    <link rel="stylesheet" href="css/equip.css">
    <link rel="stylesheet" href="css/bloqueios.css">
</head>
<body>
<?php require __DIR__ . '/nav.php'; ?>

<main class="conteudo">
    <div class="conteudo-cabecalho">
        <div>
            <h1>Bloqueio de laboratórios</h1>
            <p>Feriado, evento, obra ou prova? Bloqueie o laboratório: ninguém consegue agendar nesse horário e a Agenda mostra “Bloqueado”.</p>
        </div>
    </div>

    <?php if (!$bancoOk): ?>
        <p class="aviso-banco">O banco de dados está fora do ar: não dá para criar nem remover bloqueios agora.</p>
    <?php endif; ?>

    <section class="cartao">
        <h2>Novo bloqueio</h2>
        <form method="post" action="bloqueios.php" class="form-bloqueio">
            <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
            <input type="hidden" name="acao" value="criar">

            <label>Laboratório
                <select name="laboratorio" required>
                    <option value="">Selecione…</option>
                    <option value="<?= BLOQUEIO_TODOS ?>">Todos os laboratórios (férias, recesso)</option>
                    <?php foreach ($labs as $slug => $nomeLab): ?>
                        <option value="<?= e($slug) ?>"><?= e($nomeLab) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>De
                <input type="date" name="inicio" min="<?= e($hojeYmd) ?>" value="<?= e($hojeYmd) ?>" required>
            </label>
            <label>Até <small>(deixe igual para um dia só)</small>
                <input type="date" name="fim" min="<?= e($hojeYmd) ?>" value="<?= e($hojeYmd) ?>" required>
            </label>
            <label>Período
                <select name="periodo">
                    <option value="">Dia todo</option>
                    <?php foreach (PERIODOS as $chave => $p): ?>
                        <option value="<?= e($chave) ?>"><?= e(rotuloDoPeriodo($chave)) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="form-bloqueio-largo">Motivo
                <input type="text" name="motivo" minlength="5" maxlength="200" required placeholder="Ex.: Feriado, manutenção elétrica, prova externa…">
            </label>
            <label class="form-bloqueio-largo form-bloqueio-check">
                <input type="checkbox" name="cancelar" value="1" checked>
                Cancelar os agendamentos que já estão marcados nesse período e avisar os responsáveis e as turmas
            </label>
            <button type="submit" class="btn-primario" <?= $bancoOk ? '' : 'disabled' ?>>Bloquear laboratório</button>
        </form>
    </section>

    <section class="cartao">
        <h2>Bloqueios em vigor e futuros</h2>
        <?php if (!$bloqueios): ?>
            <p class="bloqueios-vazio">Nenhum laboratório bloqueado. 🎉</p>
        <?php else: ?>
            <div class="tabela-rolagem">
                <table class="tabela-equip">
                    <thead><tr><th>Laboratório</th><th>Quando</th><th>Motivo</th><th>Criado por</th><th></th></tr></thead>
                    <tbody>
                    <?php
                    // bloqueios iguais (datas, período, motivo e autor) que cobrem todos os laboratórios viram uma linha só
                    $grupos = [];
                    foreach ($bloqueios as $b) {
                        $grupos[$b['data_inicio'] . '|' . $b['data_fim'] . '|' . ($b['periodo'] ?? '') . '|' . $b['motivo'] . '|' . ($b['criado_por_nome'] ?? '')][] = $b;
                    }
                    $linhas = [];
                    foreach ($grupos as $g) {
                        if (count(array_unique(array_column($g, 'lab'))) === count($labs) && count($labs) > 1) {
                            $linhas[] = $g[0] + ['todos' => implode(',', array_column($g, 'id'))];
                        } else {
                            foreach ($g as $b) $linhas[] = $b;
                        }
                    }
                    usort($linhas, fn ($a, $b) => [$a['data_inicio'], isset($a['todos']) ? 0 : 1, $a['lab']] <=> [$b['data_inicio'], isset($b['todos']) ? 0 : 1, $b['lab']]);
                    foreach ($linhas as $b):
                        $agora_ = $b['data_inicio'] <= $hojeYmd && $b['data_fim'] >= $hojeYmd;
                        $nomeLinha = isset($b['todos']) ? 'Todos os laboratórios' : ($labs[$b['lab']] ?? $b['lab']); ?>
                        <tr>
                            <td><strong><?= e($nomeLinha) ?></strong></td>
                            <td>
                                <?= e(datasDoBloqueio($b)) ?><?= $agora_ ? ' <span class="selo selo-bloqueio-agora">em vigor</span>' : '' ?>
                                <small><?= e(rotuloDoBloqueio($b['periodo'])) ?></small>
                            </td>
                            <td class="bloqueio-motivo"><?= e($b['motivo']) ?></td>
                            <td><?= e($b['criado_por_nome'] ?? '—') ?></td>
                            <td>
                                <form method="post" action="bloqueios.php" data-confirmar="Remover o bloqueio de <?= e($nomeLinha) ?> (<?= e(datasDoBloqueio($b)) ?>)? <?= isset($b['todos']) ? 'Os laboratórios voltam' : 'O laboratório volta' ?> a aceitar agendamentos.">
                                    <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
                                    <?php if (isset($b['todos'])): ?>
                                        <input type="hidden" name="acao" value="remover_todos">
                                        <input type="hidden" name="ids" value="<?= e($b['todos']) ?>">
                                    <?php else: ?>
                                        <input type="hidden" name="acao" value="remover">
                                        <input type="hidden" name="id" value="<?= (int)$b['id'] ?>">
                                    <?php endif; ?>
                                    <button type="submit" class="btn-secundario">Remover</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <?php renderRodape(); ?>
</main>
<script src="js/bloqueios.js" defer></script>
</body>
</html>
