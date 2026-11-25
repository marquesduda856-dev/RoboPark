<?php
/* conta_suspensa.php - página de quem está com a conta suspensa: motivo e explicação. */

require __DIR__ . '/init.php';
exigirLogin();
require_once __DIR__ . '/logica/usuarios.php';
require_once __DIR__ . '/logica/diario_dados.php';
require_once __DIR__ . '/logica/notificacoes_dados.php';
require_once __DIR__ . '/componentes/notificacoes_painel.php';

$uid = (int)($_SESSION['uid'] ?? 0);
if ($uid <= 0) { header('Location: home.php'); exit; }

/* situação atual da conta, direto do banco */
$conta = null;
$bancoOk = bancoDisponivel();
if ($bancoOk) {
    try {
        $conta = usuarioPorId($uid);
        if ($conta && !empty($conta['suspensa_em']) && !empty($conta['suspensa_ate']) && strtotime($conta['suspensa_ate']) <= time() && liberarSuspensaoVencida($uid)) {
            $conta = usuarioPorId($uid);   // o prazo da suspensão acabou: o acesso voltou
        }
    }
    catch (Throwable $e) { error_log('LabSchedule conta_suspensa: ' . $e->getMessage()); $bancoOk = false; }
}
if ($conta && empty($conta['suspensa_em'])) {   // a coordenação reativou: volta ao normal
    $_SESSION['suspensa'] = false;
    header('Location: home.php');
    exit;
}

/* a pessoa se explica */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $responder = function (string $mensagem, bool $erro = false): void {
        avisar($mensagem, $erro);
        header('Location: conta_suspensa.php');
        exit;
    };
    if (!csrfValido($_POST['csrf'] ?? null)) $responder('Não deu pra concluir. Recarregue a página e tente de novo.', true);
    if (!$conta) $responder('Não consegui falar com o banco de dados agora. Tente de novo em instantes.', true);

    if (($_POST['acao'] ?? '') === 'explicar') {
        if (!empty($conta['suspensa_ate'])) $responder('A coordenação já decidiu sobre a sua suspensão. Aguarde o fim do prazo.', true);
        $texto = mb_substr(trim((string)preg_replace('/[ \t]+/u', ' ', str_replace("\r\n", "\n", (string)($_POST['explicacao'] ?? '')))), 0, SUSPENSAO_RESPOSTA_MAX);
        if (mb_strlen($texto) < SUSPENSAO_RESPOSTA_MIN) $responder('Escreva a sua explicação com pelo menos ' . SUSPENSAO_RESPOSTA_MIN . ' caracteres.', true);
        try {
            if (!registrarExplicacaoSuspensao($uid, $texto)) $responder('Sua conta não está mais suspensa. Recarregue a página.', true);
            abrirChamadoSuspensao($uid, $conta['nome'], $conta['perfil'], (string)($_SESSION['turma'] ?? ''), $texto);   // vira um chamado para os técnicos
        } catch (Throwable $e) {
            error_log('LabSchedule conta_suspensa: ' . $e->getMessage());
            $responder('Não consegui enviar agora. Tente de novo em instantes.', true);
        }
        $responder('Explicação enviada à coordenação. Você será avisado pelo sino quando houver uma decisão.');
    }
    $responder('Ação inválida.', true);
}

/* sino (mesmo painel do resto do site) */
$paginaVoltar  = 'conta_suspensa.php';
$notifNaoLidas = notificacoesDoUsuario($uid, 50, 'nao_lidas');
$notifLidas    = notificacoesDoUsuario($uid, 20, 'lidas');
$naoLidas      = contarNotificacoesNaoLidas($uid);
$aviso         = pegarAviso();
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<?php require __DIR__ . '/componentes/icones.php'; ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Conta suspensa — LabSchedule Academy</title>
    <link rel="stylesheet" href="css/fixos.css">
    <link rel="stylesheet" href="css/conta_suspensa.css">
</head>
<body>
<script src="js/tab.js"></script>
<script src="js/sessao.js"></script>

<header class="barra-topo suspensa-topo">
    <span class="suspensa-marca">
        <img src="img/LabSchedule/LabSchedule_semFundo.png" alt="">
        <strong>LabSchedule</strong>
    </span>
    <div class="topo-direita">
        <button class="btn-notificacao" type="button" data-abrir="dlg-notificacoes"
                aria-label="Notificações<?= $naoLidas ? ' (' . $naoLidas . ' não lidas)' : '' ?>">
            🔔 <span class="notif-badge" id="notif-badge" data-ativo="1" <?= $naoLidas ? '' : 'hidden' ?>><?= (int)$naoLidas ?></span>
        </button>
        <a class="btn-secundario suspensa-sair" href="logout.php">Sair</a>
    </div>
</header>

<?php if ($aviso): ?>
    <div class="aviso-flash <?= $aviso['erro'] ? 'erro' : '' ?>" role="status"><?= e($aviso['msg']) ?></div>
<?php endif; ?>

<main class="suspensa-conteudo">
    <section class="cartao suspensa-cartao">
        <h1>⏸ Sua conta está suspensa</h1>

        <?php if (!$conta): ?>
            <p class="aviso-banco">O banco de dados está fora do ar: não consegui carregar os detalhes agora. Tente de novo em instantes.</p>
        <?php else: ?>
            <p class="texto-suave">
                Olá, <strong><?= e($conta['nome']) ?></strong>. <?= $conta['suspensa_por'] === null ? 'O sistema suspendeu' : 'A coordenação suspendeu' ?> a sua conta em
                <?= e(date('d/m/Y \à\s H:i', strtotime($conta['suspensa_em']))) ?>, conforme o item 11 dos termos de uso.
                Enquanto isso, o acesso ao site fica bloqueado: só o sino 🔔 e esta página continuam disponíveis.
            </p>

            <div class="suspensa-motivo">
                <strong>Motivo informado</strong>
                <p><?= nl2br(e((string)$conta['suspensao_motivo'])) ?></p>
            </div>

            <?php if (!empty($conta['suspensa_ate'])): ?>
                <div class="suspensa-enviada">
                    <strong>A coordenação analisou a sua explicação e manteve a suspensão</strong>
                    <p>Seu acesso volta sozinho em <?= e(date('d/m/Y \à\s H:i', strtotime($conta['suspensa_ate']))) ?>. Em caso de reincidência, a próxima suspensão é de 30 dias e, em nova reincidência, a conta é excluída.</p>
                </div>
            <?php else: ?>
            <h2>Você tem o direito de se manifestar</h2>
            <p class="texto-suave">Conte o seu lado. A coordenação lê a sua explicação e decide se reativa a conta, se mantém a suspensão (7 dias; em reincidência, 30 dias) ou, em nova reincidência, se exclui a conta. O resultado chega pelo sino.</p>

            <?php if (!empty($conta['suspensao_resposta'])): ?>
                <div class="suspensa-enviada">
                    <strong>Sua última explicação (<?= e(date('d/m/Y H:i', strtotime($conta['suspensao_resposta_em']))) ?>)</strong>
                    <p><?= nl2br(e($conta['suspensao_resposta'])) ?></p>
                    <small>Se quiser acrescentar algo, envie de novo: a nova explicação substitui a anterior.</small>
                </div>
            <?php endif; ?>

            <form method="post" action="conta_suspensa.php" class="suspensa-form">
                <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
                <input type="hidden" name="acao" value="explicar">
                <label for="sus-explicacao"><?= !empty($conta['suspensao_resposta']) ? 'Nova explicação' : 'Sua explicação' ?></label>
                <textarea id="sus-explicacao" name="explicacao" required minlength="<?= SUSPENSAO_RESPOSTA_MIN ?>" maxlength="<?= SUSPENSAO_RESPOSTA_MAX ?>" rows="6"
                          placeholder="Explique o que aconteceu…"></textarea>
                <div class="suspensa-form-rodape">
                    <small class="texto-suave">Até <?= SUSPENSAO_RESPOSTA_MAX ?> caracteres.</small>
                    <button type="submit" class="btn-primario">Enviar explicação</button>
                </div>
            </form>
            <?php endif; ?>
        <?php endif; ?>
    </section>
</main>

<!-- modal: notificações (o sino continua funcionando) -->
<dialog id="dlg-notificacoes" class="modal" aria-labelledby="dlg-notificacoes-titulo">
    <div class="modal-corpo notif-corpo">
        <h2 id="dlg-notificacoes-titulo">Notificações</h2>

        <div class="abas notif-abas" role="tablist" aria-label="Notificações">
            <button type="button" class="aba ativa" role="tab" aria-selected="true" aria-controls="notif-painel-novas" data-notif-aba="novas">
                Não lidas <span class="aba-total" id="notif-aba-total"><?= (int)$naoLidas ?></span>
            </button>
            <button type="button" class="aba" role="tab" aria-selected="false" aria-controls="notif-painel-lidas" data-notif-aba="lidas">
                Lidas
            </button>
        </div>

        <div id="notif-painel-novas" role="tabpanel">
            <?= htmlNotificacoesNovas($notifNaoLidas, (int)$naoLidas, $paginaVoltar) ?>
        </div>
        <div id="notif-painel-lidas" role="tabpanel" hidden>
            <?= htmlNotificacoesLidas($notifLidas, $paginaVoltar) ?>
        </div>

        <div class="modal-acoes"><button type="button" class="btn-secundario" data-fechar>Fechar</button></div>
    </div>
</dialog>

<script src="js/notificacoes.js" defer></script>
<script src="js/fixos.js" defer></script>
</body>
</html>
