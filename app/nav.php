<?php
require_once __DIR__ . '/init.php';

$usuarioNome  = usuarioNome();
$usuarioPapel = $_SESSION['perfil'] ?? 'Visitante';
$usuarioEmail = $_SESSION['email']  ?? '';
$ehVisitante  = $usuarioPapel === 'Visitante';
$ehTecnico    = mb_strtolower($usuarioPapel) === 'técnico' || mb_strtolower($usuarioPapel) === 'tecnico';
$notificacoes = $notificacoes ?? 4;
$paginaAtual  = $paginaAtual  ?? '';

$itensMenu = [
    'inicio' => ['⌂',  'Início', 'home.php'],
    'agenda' => ['▦',  'Agenda', 'agenda.php'],
    'labs'   => ['⚗',  'Labs',   'labs.php'],
    'equip'  => ['⚙',  'Equip.', 'equip.php'],
    'diario' => ['☰',  'Diário', 'diario.php'],
    'meus'   => ['✓',  'Meus agendamentos', 'meus_agendamentos.php'],
];

if (!podeVerEquipamentos())      unset($itensMenu['equip']);
if (!podeVerMeusAgendamentos())  unset($itensMenu['meus']);

function renderRodape(): void { ?>
    <footer class="rodape">
        © 2026 LabSchedule Academy. Dados fictícios de demonstração.
        <button type="button" data-abrir="dlg-ajuda">Ajuda</button>
        <button type="button" data-abrir="dlg-privacidade">Política de privacidade</button>
    </footer>
<?php } ?>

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
                   placeholder="Buscar laboratórios, turmas, responsáveis..."
                   autocomplete="off" aria-label="Buscar no LabSchedule"
                   aria-controls="busca-resultados" aria-expanded="false">
        </label>
        <div class="busca-resultados" id="busca-resultados" role="listbox" aria-label="Resultados da pesquisa" hidden></div>
    </div>

    <div class="topo-direita">
        <button class="btn-notificacao" type="button" <?= !empty($temAvisos) ? 'data-abrir="dlg-avisos"' : '' ?>>🔔 <?= (int)$notificacoes ?></button>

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

            <div class="menu-usuario" id="menu-usuario" role="menu" hidden>
                <div class="menu-usuario-cab">
                    <button type="button" class="btn-avatar-menu" data-abrir="dlg-foto-zoom" title="Ver foto ampliada">
                        <?= avatarHtml('avatar avatar-g') ?>
                        <span class="avatar-menu-badge" aria-hidden="true">🔍</span>
                    </button>
                </div>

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

<?php require __DIR__ . '/privacidade.php'; ?>

<link rel="stylesheet" href="css/ajuda.css">
<?php require __DIR__ . '/ajuda.php'; ?>

<link rel="stylesheet" href="css/perfil.css">
<?php require __DIR__ . '/perfil.php'; ?>

<script src="js/fixos.js" defer></script>
<script src="js/busca.js" defer></script>