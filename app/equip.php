<?php
/* equip.php - equipamentos por laboratório: professor relata problema, técnico marca manutenção. */

require __DIR__ . '/init.php';

if (!function_exists('ehTecnico')) {
    function ehTecnico(): bool { return perfilAtual() === 'Técnico'; }
}

exigirPermissao(podeVerEquipamentos());   // Professor, Técnico e Visitante (só consulta); aluno volta para o início
require __DIR__ . '/logica/agenda_dados.php';      // traz $equipamentos (já com a manutenção do banco) e reservas_banco.php
require_once __DIR__ . '/logica/diario_dados.php';   // registrarDiario()

/* ações */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $responder = function (string $mensagem, bool $erro = false): void {
        avisar($mensagem, $erro);
        $areaVolta = (string) ($_POST['area'] ?? '');
        header('Location: equip.php' . (preg_match('/^[a-z0-9-]+$/', $areaVolta) ? '?area=' . $areaVolta : ''));
        exit;
    };

    if (!csrfValido($_POST['csrf'] ?? null)) {
        $responder('Não deu pra concluir. Recarregue a página e tente de novo.', true);
    }

    $id   = (int) ($_POST['id'] ?? 0);
    $acao = $_POST['acao'] ?? '';
    $ator = (int) ($_SESSION['uid'] ?? 0);

    if (!in_array($acao, ['relatar', 'manutencao', 'operar', 'resolver_problema'], true)) {
        $responder('Ação inválida.', true);
    }

    if ($acao === 'resolver_problema') {
        if (!ehTecnico()) $responder('Só o técnico pode dar um problema como resolvido.', true);
        try {
            $ok = resolverProblemaEquipamento((int) ($_POST['problema_id'] ?? 0), $ator, usuarioNome());
        } catch (Throwable $e) {
            error_log('LabSchedule: ' . $e->getMessage());
            $responder('Não consegui salvar: o banco de dados está fora do ar.', true);
        }
        $responder($ok ? 'Problema dado como resolvido.' : 'Esse problema já estava resolvido.', !$ok);
    }

    $alvo = null;
    foreach ($equipamentos as $eq) {
        if ((int) $eq['id'] === $id) { $alvo = $eq; break; }
    }
    if ($alvo === null) {
        $responder('Equipamento inválido.', true);
    }
    $nomeEq = $alvo['nome'] . ' (' . $alvo['codigo'] . ')';

    /* professor: relata o problema */
    if ($acao === 'relatar') {
        if (perfilAtual() !== 'Professor') {
            $responder('Só professores relatam problemas; o técnico marca a manutenção direto.', true);
        }
        if ($alvo['status'] === 'manutencao') {
            $responder($alvo['nome'] . ' já está em manutenção: os técnicos já sabem.', true);
        }
        $descricao = trim(preg_replace('/\s+/u', ' ', (string) ($_POST['descricao'] ?? '')));
        if (mb_strlen($descricao) < 10) {
            $responder('Explique o que está acontecendo com o equipamento (pelo menos 10 caracteres).', true);
        }
        $descricao = mb_substr($descricao, 0, 200);
        try {
            relatarProblemaEquipamento($alvo, $ator, usuarioNome(), $descricao);
        } catch (Throwable $e) {
            error_log('LabSchedule: ' . $e->getMessage());
            $responder('Não consegui enviar o relato: o banco de dados está fora do ar.', true);
        }
        registrarDiario('Problema relatado em ' . $nomeEq . '.');
        $responder('Relato enviado! Os técnicos foram avisados pelo sino 🔔.');
    }

    /* a partir daqui: só o técnico */
    if (!ehTecnico()) {
        $responder('Só o técnico marca manutenção ou devolve o equipamento ao uso. Professores podem usar “Relatar problema”.', true);
    }

    $descricao = '';
    if ($acao === 'manutencao') {
        if ($alvo['status'] === 'manutencao') {
            $responder($alvo['nome'] . ' já está em manutenção.', true);
        }
        $descricao = trim(preg_replace('/\s+/u', ' ', (string) ($_POST['descricao'] ?? '')));
        if (mb_strlen($descricao) < 10) {
            $responder('Faça um breve relato do que aconteceu com o equipamento (pelo menos 10 caracteres).', true);
        }
        $descricao = mb_substr($descricao, 0, 200);
    } elseif ($alvo['status'] !== 'manutencao') {
        $responder($alvo['nome'] . ' não está em manutenção.', true);
    }

    try {
        definirManutencao($id, $acao === 'manutencao', $acao === 'manutencao' ? $descricao : null);   // grava no banco (reservas_banco.php)
        if ($acao === 'operar') {
            resolverProblemasDoEquipamento($id, $ator, usuarioNome());   // consertado: os relatos dele saem do sino
        }
    } catch (Throwable $e) {
        error_log('LabSchedule: ' . $e->getMessage());
        $responder('Não consegui salvar: o banco de dados está fora do ar.', true);
    }

    if ($acao === 'manutencao') {
        notificarPerfil('Técnico', 'equipamento', 'Equipamento em manutenção',
            $nomeEq . ' — ' . $alvo['lab'] . ': ' . $descricao . ' (marcado por ' . usuarioNome() . ')', 'equip.php', null, $ator);
        notificarPerfil('Professor', 'equipamento', 'Equipamento indisponível',
            $nomeEq . ' — ' . $alvo['lab'] . ' está em manutenção e não pode ser reservado até o técnico liberar.', 'equip.php', null, $ator);
    } else {
        $txt = $nomeEq . ' — ' . $alvo['lab'] . ' voltou a operar (liberado por ' . usuarioNome() . ').';
        notificarPerfil('Técnico', 'equipamento', 'Equipamento voltou a operar', $txt, 'equip.php', null, $ator);
        notificarPerfil('Professor', 'equipamento', 'Equipamento voltou a operar', $txt, 'equip.php', null, $ator);
    }

    registrarDiario($acao === 'manutencao'
        ? 'Equipamento em manutenção: ' . $alvo['nome'] . ' (' . $alvo['codigo'] . '). Motivo: ' . $descricao
        : 'Equipamento voltou a operar: ' . $alvo['nome'] . ' (' . $alvo['codigo'] . ').');

    $responder($acao === 'manutencao'
        ? $alvo['nome'] . ' foi marcado em manutenção.'
        : $alvo['nome'] . ' voltou a operar.');
}

$rotulosEquip = ['disponivel' => 'Disponível', 'em-uso' => 'Em uso', 'manutencao' => 'Manutenção'];
$bancoOk = bancoDisponivel();
$motivos = descricoesManutencao();   // [equip_id => ['descricao','desde']]
$problemas = problemasAbertosPorEquipamento();   // [equip_id => [['id','descricao','relator',...], ...]]

$ehVisitante = perfilAtual() === 'Visitante';   // vê só o status, com nomes abreviados
$paginaAtual = 'equip';
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<?php require __DIR__ . '/componentes/icones.php'; ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Equipamentos — LabSchedule Academy</title>
    <link rel="stylesheet" href="css/fixos.css">
    <link rel="stylesheet" href="css/equip.css">
    <link rel="stylesheet" href="css/agendamento.css?v=4">
    <script src="js/equip.js" defer></script>
</head>
<body>
<?php require __DIR__ . '/nav.php'; ?>

<main class="conteudo">
    <div class="conteudo-cabecalho">
        <div>
            <h1>Equipamentos</h1>
            <p><?php if (ehTecnico()): ?>Status e disponibilidade.<?php elseif ($ehVisitante): ?>O que temos nos laboratórios e como cada equipamento está agora, inclusive os que estão em manutenção.<?php else: ?>Viu algo errado num equipamento? Use “Relatar problema” e os técnicos são avisados.<?php endif; ?></p>
        </div>
        <?php if (podeAgendar()): ?><button type="button" class="btn-primario" data-abrir="dlg-agendamento">+ Novo agendamento</button>
        <?php elseif ($ehVisitante): ?><a class="btn-primario" href="logout.php">Entrar para agendar</a><?php endif; ?>
    </div>

    <?php if (ehGestor() && !$bancoOk): ?>
        <p class="aviso-banco">O banco de dados está fora do ar: por enquanto não dá para alterar o status dos equipamentos.</p>
    <?php endif; ?>

    <?php
        // agrupa por área (Automação, Eletrônica, Informática, Redes) e, dentro dela, por sala (1, 2)
        $areas = [];
        foreach ($equipamentos as $eq) {
            $slugArea = preg_replace('/-\d+$/', '', (string) $eq['lab_slug']);
            $nomeArea = preg_replace('/\s+\d+$/u', '', preg_replace('/^(Laboratório|Lab) de /u', '', (string) $eq['lab']));
            $sala     = preg_match('/(\d+)\s*$/u', (string) $eq['lab'], $mSala) ? 'Sala ' . $mSala[1] : (string) $eq['lab'];
            $areas[$slugArea]['nome'] = $nomeArea;
            $areas[$slugArea]['salas'][$eq['lab_slug']]['nome'] = $sala;
            $areas[$slugArea]['salas'][$eq['lab_slug']]['itens'][] = $eq;
        }
        $pedidoArea = $_GET['area'] ?? null;
        $areaAtiva  = (is_string($pedidoArea) && isset($areas[$pedidoArea])) ? $pedidoArea : (string) array_key_first($areas);
        $porLab     = $areas[$areaAtiva]['salas'] ?? [];
    ?>
    <nav class="abas abas-equip" aria-label="Escolher área">
        <?php foreach ($areas as $slugArea => $area):
            $totalManut = 0;
            foreach ($area['salas'] as $sl) $totalManut += count(array_filter($sl['itens'], fn ($i) => $i['status'] === 'manutencao')); ?>
            <a class="aba <?= $slugArea === $areaAtiva ? 'ativa' : '' ?>"
               href="equip.php?area=<?= e($slugArea) ?>"
               <?= $slugArea === $areaAtiva ? 'aria-current="page"' : '' ?>><?= e($area['nome']) ?><?php if ($totalManut): ?> <span class="aba-alerta" title="<?= $totalManut ?> em manutenção">⚠ <?= $totalManut ?></span><?php endif; ?></a>
        <?php endforeach; ?>
    </nav>
    <?php foreach ($porLab as $grupo):
        $emManutencao = count(array_filter($grupo['itens'], fn ($i) => $i['status'] === 'manutencao')); ?>
    <section class="cartao grupo-lab">
        <h2 class="grupo-lab-titulo">
            <?= e($grupo['nome']) ?>
            <small><?= count($grupo['itens']) ?> equipamento<?= count($grupo['itens']) === 1 ? '' : 's' ?><?= $emManutencao ? ' · ' . $emManutencao . ' em manutenção' : '' ?></small>
        </h2>
        <table class="tabela-equip">
            <thead>
                <tr>
                    <th>Equipamento</th><th>Código</th><th>Status</th>
                    <?php if (ehGestor()): ?><th></th><?php endif; ?>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($grupo['itens'] as $eq): ?>
                <?php $naManutencao = $eq['status'] === 'manutencao'; ?>
                <tr id="equip-<?= (int) $eq['id'] ?>">
                    <td><?= e($eq['nome']) ?></td>
                    <td><?= e($eq['codigo']) ?></td>
                    <td>
                        <span class="selo selo-<?= e($eq['status']) ?>"><?= e($rotulosEquip[$eq['status']] ?? $eq['status']) ?></span>
                        <?php if ($naManutencao && !empty($motivos[(int) $eq['id']]['descricao'])): ?>
                            <small class="motivo-manutencao"><?= e($motivos[(int) $eq['id']]['descricao']) ?></small>
                        <?php endif; ?>
                        <?php foreach ($problemas[(int) $eq['id']] ?? [] as $pb): ?>
                            <div class="problema-relatado">
                                <small>⚠ Problema relatado<?= !empty($pb['relator']) ? ' por ' . e($ehVisitante ? nomeAbreviado($pb['relator']) : $pb['relator']) : '' ?>: <?= e($pb['descricao']) ?></small>
                                <?php if (ehTecnico()): ?>
                                    <form method="post" action="equip.php">
                                        <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
                                        <input type="hidden" name="acao" value="resolver_problema">
                                        <input type="hidden" name="area" value="<?= e($areaAtiva) ?>">
                                        <input type="hidden" name="problema_id" value="<?= (int) $pb['id'] ?>">
                                        <button class="btn-secundario btn-pequeno" <?= $bancoOk ? '' : 'disabled' ?>>Problema resolvido</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </td>
                    <?php if (ehGestor()): ?>
                        <td>
                            <?php if (!$naManutencao && !ehTecnico()): ?>
                                <button type="button" class="btn-secundario" data-abrir="dlg-problema"
                                        data-equip-id="<?= (int) $eq['id'] ?>"
                                        data-equip-nome="<?= e($eq['nome'] . ' (' . $eq['codigo'] . ')') ?>"
                                        <?= $bancoOk ? '' : 'disabled' ?>>Relatar problema</button>
                            <?php elseif (!$naManutencao): ?>
                                <button type="button" class="btn-secundario" data-abrir="dlg-manutencao"
                                        data-equip-id="<?= (int) $eq['id'] ?>"
                                        data-equip-nome="<?= e($eq['nome'] . ' (' . $eq['codigo'] . ')') ?>"
                                        <?= $bancoOk ? '' : 'disabled' ?>>Marcar manutenção</button>
                            <?php elseif (ehTecnico()): ?>
                                <form method="post" action="equip.php">
                                    <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
                                    <input type="hidden" name="id" value="<?= (int) $eq['id'] ?>">
                                    <input type="hidden" name="area" value="<?= e($areaAtiva) ?>">
                                    <button class="btn-secundario" name="acao" value="operar" <?= $bancoOk ? '' : 'disabled' ?>>Voltar a operar</button>
                                </form>
                            <?php endif; ?>
                        </td>
                    <?php endif; ?>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </section>
    <?php endforeach; ?>

    <?php renderRodape(); ?>
</main>

<?php if (perfilAtual() === 'Professor'): ?>
<dialog id="dlg-problema" class="modal" aria-labelledby="dlg-problema-titulo">
    <div class="modal-corpo">
        <h2 id="dlg-problema-titulo">Relatar problema</h2>
        <p class="form-subtitulo">Equipamento: <strong id="problema-nome"></strong></p>

        <form class="form-agendamento" method="post" action="equip.php">
            <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
            <input type="hidden" name="acao" value="relatar">
            <input type="hidden" name="area" value="<?= e($areaAtiva) ?>">
            <input type="hidden" name="id" id="problema-id" value="">

            <label>O que está acontecendo com o equipamento?
                <textarea name="descricao" rows="3" minlength="10" maxlength="200" required
                          placeholder="Ex.: o osciloscópio não liga, a tela está piscando…"></textarea>
            </label>

            <button type="submit" class="btn-primario">Enviar aos técnicos</button>
        </form>

        <div class="modal-acoes"><button type="button" class="btn-secundario" data-fechar>Cancelar</button></div>
    </div>
</dialog>
<?php endif; ?>

<?php if (ehTecnico()): ?>
<dialog id="dlg-manutencao" class="modal" aria-labelledby="dlg-manutencao-titulo">
    <div class="modal-corpo">
        <h2 id="dlg-manutencao-titulo">Marcar manutenção</h2>
        <p class="form-subtitulo">Equipamento: <strong id="manutencao-nome"></strong></p>

        <form class="form-agendamento" method="post" action="equip.php">
            <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
            <input type="hidden" name="acao" value="manutencao">
            <input type="hidden" name="area" value="<?= e($areaAtiva) ?>">
            <input type="hidden" name="id" id="manutencao-id" value="">

            <label>Relato: o que aconteceu com o equipamento?
                <textarea name="descricao" rows="3" minlength="10" maxlength="200" required
                          placeholder="Ex.: tela não liga, cabo de rede danificado…"></textarea>
            </label>

            <button type="submit" class="btn-primario">Marcar em manutenção</button>
        </form>

        <div class="modal-acoes"><button type="button" class="btn-secundario" data-fechar>Cancelar</button></div>
    </div>
</dialog>
<?php endif; ?>

<?php if (podeAgendar()) require __DIR__ . '/componentes/modal_agendamento.php'; ?>
</body>
</html>