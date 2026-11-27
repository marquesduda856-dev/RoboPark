<?php
/* menu_lateral.php - menu lateral e barra superior (busca, sino e menu do usuário). */

require_once __DIR__ . '/../init.php';
require_once __DIR__ . '/../logica/reservas_banco.php';
require_once __DIR__ . '/../logica/notificacoes_dados.php';
require_once __DIR__ . '/notificacoes_painel.php';   // HTML das listas do sino
require_once __DIR__ . '/../logica/plantao.php';   // plantão do técnico (bater o ponto)
processarConfirmacoes();   // lembrete de confirmação e cancelamento automático (roda uma vez por página)

$usuarioNome  = usuarioNome();
$usuarioPapel = $_SESSION['perfil'] ?? 'Visitante';
$usuarioEmail = $_SESSION['email']  ?? '';
$ehVisitante  = $usuarioPapel === 'Visitante';
$ehTecnico    = mb_strtolower($usuarioPapel) === 'técnico' || mb_strtolower($usuarioPapel) === 'tecnico';
$uidAtual           = (int)($_SESSION['uid'] ?? 0);
$notifNaoLidas      = $uidAtual > 0 ? notificacoesDoUsuario($uidAtual, 50, 'nao_lidas') : [];   // sino: aba "Não lidas"
$notifLidas         = $uidAtual > 0 ? notificacoesDoUsuario($uidAtual, 20, 'lidas') : [];       // sino: aba "Lidas" (só as mais recentes)
$naoLidas           = $uidAtual > 0 ? contarNotificacoesNaoLidas($uidAtual) : 0;
if ($ehTecnico && $uidAtual > 0) plantaoRetomar($uidAtual);   // abriu uma página: não era o fim do plantão
$tecnicosDePlantao  = tecnicosDePlantao();   // quem está de plantão agora (Diário e Ajuda mostram)
$meuPlantao         = ($ehTecnico && $uidAtual > 0) ? plantaoAberto($uidAtual) : null;
$paginaVoltar       = basename($_SERVER['SCRIPT_NAME'] ?? 'home.php') . (($_SERVER['QUERY_STRING'] ?? '') !== '' ? '?' . $_SERVER['QUERY_STRING'] : '');
if (!preg_match('/^[A-Za-z0-9_]+\.php(\?[A-Za-z0-9_=&.%+\-]*)?$/', $paginaVoltar)) $paginaVoltar = 'home.php';
$lembretesConfirmacao = podeAgendar() ? lembretesDeConfirmacao(usuarioId()) : [];
// $paginaAtual, $itensMenu e $chamadosAbertos vêm do nav.php

function renderRodape(): void { ?>
    <footer class="rodape">
        © 2026 LabSchedule Academy.
        <button type="button" data-abrir="dlg-ajuda">Ajuda</button>
        <button type="button" data-abrir="dlg-privacidade">Política de privacidade</button>
    </footer>
<?php } ?>

<!-- sessão da aba -->
<script src="js/tab.js"></script>
<script src="js/sessao.js"></script>

<aside class="nav-lateral">
    <a class="nav-marca" href="index.php">
        <img src="img/LabSchedule/LabSchedule_semFundo.png" alt="LabSchedule">
        <div>
            <strong>LabSchedule</strong>
            <small>ACADEMY</small>
        </div>
    </a>

    <ul class="nav-menu">
        <?php foreach ($itensMenu as $chave => [$icone, $rotulo, $link]): ?>
            <li>
                <a href="<?= $link ?>" class="<?= $chave === $paginaAtual ? 'ativo' : '' ?>">
                    <span><?= $icone ?></span> <?= $rotulo ?>
                    <?php if ($chave === 'chamados' && $chamadosAbertos > 0): ?><span class="menu-badge" title="Pedidos de suporte esperando um técnico"><?= (int) $chamadosAbertos ?></span><?php endif; ?>
                    <?php if ($chave === 'duvidas' && ($duvidasPendentes ?? 0) > 0): ?><span class="menu-badge" title="Dúvidas de alunos esperando a sua resposta"><?= (int) $duvidasPendentes ?></span><?php endif; ?>
                </a>
            </li>
        <?php endforeach; ?>
    </ul>

    <div class="nav-rodape">
        Tecnologia a serviço do seu aprendizado.
        <button type="button" data-abrir="dlg-ajuda">Ajuda</button>
        <button type="button" data-abrir="dlg-privacidade">Privacidade e LGPD</button>
    </div>
</aside>

<header class="barra-topo">
    <div class="busca-container">
        <label class="busca" for="busca-global">
            <span aria-hidden="true">🔍</span>
            <input type="search" id="busca-global"
                   placeholder="Buscar laboratórios, equipamentos, turmas, responsáveis..."
                   autocomplete="off" aria-label="Buscar no LabSchedule"
                   aria-controls="busca-resultados" aria-expanded="false">
        </label>
        <div class="busca-resultados" id="busca-resultados" role="listbox" aria-label="Resultados da pesquisa" hidden></div>
    </div>

    <div class="topo-direita">
        <?php if ($ehVisitante): ?>
            <!-- visitante não tem notificações: no lugar do sino, o caminho para entrar ou criar conta -->
            <a class="btn-entrar" href="logout.php">Entrar ou criar conta</a>
        <?php else: ?>
        <button class="btn-notificacao" type="button" data-abrir="dlg-notificacoes"
                aria-label="Notificações<?= $naoLidas ? ' (' . $naoLidas . ' não lidas)' : '' ?>">
            🔔 <span class="notif-badge" id="notif-badge" <?= $uidAtual > 0 ? 'data-ativo="1"' : '' ?> <?= $naoLidas ? '' : 'hidden' ?>><?= (int)$naoLidas ?></span>
        </button>
        <?php endif; ?>

        <!-- botão do usuário + menu suspenso -->
        <div class="usuario-wrap">
            <button type="button" class="usuario usuario-btn" id="btn-usuario"
                    aria-haspopup="menu" aria-expanded="false" aria-controls="menu-usuario">
                <?= avatarHtml() ?>
                <span class="usuario-info">
                    <strong>
                        <?= e($usuarioNome) ?>
                        <?php if ($ehTecnico): ?>
                            <svg class="selo-mini-inline" viewBox="0 0 24 24" width="14" height="14" fill="none"><path d="M10.5 1.5C11.3 0.5 12.7 0.5 13.5 1.5L14.7 2.9C15.2 3.5 16 3.8 16.7 3.7L18.6 3.4C19.7 3.3 20.7 4.3 20.6 5.4L20.3 7.3C20.2 8 20.5 8.8 21.1 9.3L22.5 10.5C23.5 11.3 23.5 12.7 22.5 13.5L21.1 14.7C20.5 15.2 20.2 16 20.3 16.7L20.6 18.6C20.7 19.7 19.7 20.7 18.6 20.6L16.7 20.3C16 20.2 15.2 20.5 14.7 21.1L13.5 22.5C12.7 23.5 11.3 23.5 10.5 22.5L9.3 21.1C8.8 20.5 8 20.2 7.3 20.3L5.4 20.6C4.3 20.7 3.3 19.7 3.4 18.6L3.7 16.7C3.8 16 3.5 15.2 2.9 14.7L1.5 13.5C0.5 12.7 0.5 11.3 1.5 10.5L2.9 9.3C3.5 8.8 3.8 8 3.7 7.3L3.4 5.4C3.3 4.3 4.3 3.3 5.4 3.4L7.3 3.7C8 3.8 8.8 3.5 9.3 2.9L10.5 1.5Z" fill="#38BDF8"/><path d="M9 12L11 14L15 9" stroke="#04101E" stroke-width="2.5" stroke-linecap="round"/></svg>
                        <?php endif; ?>
                    </strong>
                    <small><?= e($usuarioPapel) ?></small>
                </span>
                <span class="usuario-seta" aria-hidden="true">▾</span>
            </button>

            <!-- menu suspenso -->
            <div class="menu-usuario" id="menu-usuario" role="menu" hidden>
                <div class="menu-usuario-cab">
                    <button type="button" class="btn-avatar-menu" data-abrir="dlg-foto-zoom" title="Ver foto ampliada">
                        <?= avatarHtml('avatar avatar-g') ?>
                        <span class="avatar-menu-badge" aria-hidden="true">🔍</span>
                    </button>
                </div>

                <?php if ($ehTecnico && $uidAtual > 0): ?>
                    <form method="post" action="plantao.php" class="form-plantao-menu" data-plantao="<?= $meuPlantao ? 'sair' : 'entrar' ?>">
                        <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
                        <input type="hidden" name="voltar" value="<?= e($paginaVoltar) ?>">
                        <button type="submit" name="acao" value="<?= $meuPlantao ? 'sair' : 'entrar' ?>"
                                class="btn-plantao-menu <?= $meuPlantao ? 'finalizar' : 'iniciar' ?>">
                            <span class="plantao-ponto" aria-hidden="true"></span>
                            <?= $meuPlantao ? 'Finalizar plantão' : 'Iniciar plantão' ?>
                        </button>
                        <?php if ($meuPlantao): ?>
                            <small class="plantao-desde">De plantão desde <?= e(date('H:i', strtotime($meuPlantao['entrada_em']))) ?></small>
                        <?php endif; ?>
                    </form>
                <?php endif; ?>

                <button type="button" role="menuitem" data-abrir="dlg-perfil">
                    <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                    Meu perfil
                </button>
                <?php if (!$ehVisitante): ?>
                    <button type="button" role="menuitem" data-abrir="dlg-perfil-editar">
                        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/><path d="M17 11l4-4-2-2-4 4v2h2z"/></svg>
                        Editar perfil
                    </button>
                <?php endif; ?>
                <?php if ($ehTecnico): ?>
                    <a role="menuitem" href="gerenciar_perfis.php">
                        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                        Gerenciar perfis
                    </a>
                <?php endif; ?>
                <a role="menuitem" class="menu-sair" href="logout.php">
                    <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
                    <?= $ehVisitante ? 'Entrar ou criar conta' : 'Sair' ?>
                </a>
            </div>
        </div>
    </div>
</header>

<?php if ($aviso = pegarAviso()): ?>
    <div class="aviso-flash <?= $aviso['erro'] ? 'erro' : '' ?>" role="status"><?= e($aviso['msg']) ?></div>
<?php endif; ?>

<?php foreach ($lembretesConfirmacao as $lembrete): ?>
    <aside class="aviso-lembrete" role="alert">
        <strong>⏰ Confirme em até <?= (int) $lembrete['restante_min'] ?> min</strong>
        <span>o agendamento de <?= e($lembrete['turma']) ?> (<?= e($lembrete['lab_nome']) ?>), ou ele será cancelado.</span>
        <a href="meus_agendamentos.php">Confirmar agora</a>
    </aside>
<?php endforeach; ?>

<?php if (!$ehVisitante): ?>
<!-- modal: notificações -->
<dialog id="dlg-notificacoes" class="modal" aria-labelledby="dlg-notificacoes-titulo">
    <div class="modal-corpo notif-corpo">
        <h2 id="dlg-notificacoes-titulo">Notificações</h2>

        <?php if ($uidAtual <= 0): ?>
            <p class="notif-vazio">Entre na sua conta para receber avisos sobre agendamentos, aulas, equipamentos e suporte.</p>
        <?php else: ?>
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
        <?php endif; ?>

        <div class="modal-acoes"><button type="button" class="btn-secundario" data-fechar>Fechar</button></div>
    </div>
</dialog>
<?php endif; ?>
<script src="js/notificacoes.js" defer></script>
<?php if ($ehTecnico): ?><script src="js/plantao.js" defer></script><?php endif; ?>

<?php require __DIR__ . '/modal_privacidade.php'; ?>

<link rel="stylesheet" href="css/ajuda.css">
<?php require __DIR__ . '/modal_ajuda.php'; ?>

<link rel="stylesheet" href="css/perfil.css?v=<?= @filemtime(__DIR__ . '/../css/perfil.css') ?>">
<?php require __DIR__ . '/modal_perfil.php'; ?>

<script src="js/fixos.js" defer></script>
<script src="js/busca.js" defer></script>