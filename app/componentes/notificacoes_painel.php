<?php
/* notificacoes_painel.php - HTML das listas do sino, usado pelo menu e pela atualização automática. */

require_once __DIR__ . '/../init.php';
require_once __DIR__ . '/../logica/notificacoes_dados.php';

// uma notificação (clicar nela marca como lida e abre o assunto)
function htmlNotificacaoItem(array $n, string $voltar): string
{
    ob_start(); ?>
    <li>
        <form method="post" action="notificacoes.php">
            <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
            <input type="hidden" name="acao" value="lida">
            <input type="hidden" name="id" value="<?= (int)$n['id'] ?>">
            <input type="hidden" name="voltar" value="<?= e($voltar) ?>">
            <button type="submit" class="notif-item <?= $n['lida_em'] === null ? 'nova' : '' ?>">
                <span class="notif-icone" aria-hidden="true"><?= ICONES_NOTIFICACAO[$n['tipo']] ?? '🔔' ?></span>
                <span class="notif-texto">
                    <strong><?= e($n['titulo']) ?></strong>
                    <span><?= e($n['mensagem']) ?></span>
                    <small><?= e(tempoRelativo($n['criada_em'])) ?></small>
                </span>
            </button>
        </form>
    </li>
    <?php return (string)ob_get_clean();
}

// conteúdo da aba "Não lidas"
function htmlNotificacoesNovas(array $lista, int $naoLidas, string $voltar): string
{
    if (!$lista) return '<p class="notif-vazio">Você está em dia: nenhuma notificação nova. 🎉</p>';
    ob_start(); ?>
    <form method="post" action="notificacoes.php" class="notif-todas">
        <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
        <input type="hidden" name="acao" value="todas">
        <input type="hidden" name="voltar" value="<?= e($voltar) ?>">
        <button type="submit" class="btn-secundario">Marcar todas como lidas (<?= $naoLidas ?>)</button>
    </form>
    <ul class="notif-lista">
        <?php foreach ($lista as $n) echo htmlNotificacaoItem($n, $voltar); ?>
    </ul>
    <?php return (string)ob_get_clean();
}

// conteúdo da aba "Lidas"
function htmlNotificacoesLidas(array $lista, string $voltar): string
{
    if (!$lista) return '<p class="notif-vazio">Nenhuma notificação lida.</p>';
    $html = '<ul class="notif-lista">';
    foreach ($lista as $n) $html .= htmlNotificacaoItem($n, $voltar);
    return $html . '</ul>';
}
