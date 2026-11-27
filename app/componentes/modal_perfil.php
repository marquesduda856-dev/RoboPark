<?php
/* modal_perfil.php - modais de perfil: ver, editar, ampliar e trocar a foto. */

$fotoAtual   = usuarioFoto();   // '' se a imagem não existir no banco deste PC
$nomeAtual   = $_SESSION['nome']   ?? '';
$emailAtual  = $_SESSION['email']  ?? '';
$perfilAtual = $_SESSION['perfil'] ?? 'Visitante';
$turmaAtual  = $_SESSION['turma']  ?? '';
require_once __DIR__ . '/../logica/turmas.php';
$turmaInfo   = interpretarTurma($turmaAtual);   // null se a turma ainda estiver no formato antigo (ex.: ADS 3C)
$ehTecnico   = mb_strtolower($perfilAtual) === 'técnico' || mb_strtolower($perfilAtual) === 'tecnico';
?>

<!-- selo verificado -->
<?php function renderSeloVerificado(): void { ?>
    <svg class="selo-verificado-icon" viewBox="0 0 24 24" width="20" height="20" fill="none" title="Técnico Verificado">
        <path d="M10.5 1.5C11.3 0.5 12.7 0.5 13.5 1.5L14.7 2.9C15.2 3.5 16 3.8 16.7 3.7L18.6 3.4C19.7 3.3 20.7 4.3 20.6 5.4L20.3 7.3C20.2 8 20.5 8.8 21.1 9.3L22.5 10.5C23.5 11.3 23.5 12.7 22.5 13.5L21.1 14.7C20.5 15.2 20.2 16 20.3 16.7L20.6 18.6C20.7 19.7 19.7 20.7 18.6 20.6L16.7 20.3C16 20.2 15.2 20.5 14.7 21.1L13.5 22.5C12.7 23.5 11.3 23.5 10.5 22.5L9.3 21.1C8.8 20.5 8 20.2 7.3 20.3L5.4 20.6C4.3 20.7 3.3 19.7 3.4 18.6L3.7 16.7C3.8 16 3.5 15.2 2.9 14.7L1.5 13.5C0.5 12.7 0.5 11.3 1.5 10.5L2.9 9.3C3.5 8.8 3.8 8 3.7 7.3L3.4 5.4C3.3 4.3 4.3 3.3 5.4 3.4L7.3 3.7C8 3.8 8.8 3.5 9.3 2.9L10.5 1.5Z" fill="#38BDF8"/>
        <path d="M9 12L11 14L15 9" stroke="#04101E" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/>
    </svg>
<?php } ?>

<!-- modal 1: meu perfil -->
<dialog id="dlg-perfil" class="modal">
    <div class="cartao modal-conteudo perfil-modal-card">
        <header class="modal-cabecalho">
            <h2>Meu perfil</h2>
            <button type="button" class="modal-fechar" data-fechar="dlg-perfil" aria-label="Fechar">✕</button>
        </header>

        <div class="perfil-visualizar-box">
            <!-- foto -->
            <button type="button" class="avatar-ver-zoom" data-abrir="dlg-foto-zoom" title="Clique para expandir a foto">
                <?php if ($fotoAtual !== ''): ?>
                    <img src="<?= htmlspecialchars($fotoAtual) ?>" alt="">
                <?php else: ?>
                    <div class="avatar-placeholder-g">👤</div>
                <?php endif; ?>
                <span class="zoom-dica-overlay">🔍</span>
            </button>

            <div class="perfil-info-detalhes">
                <h3 class="perfil-nome-titulo">
                    <?= htmlspecialchars($nomeAtual) ?>
                    <?php if ($ehTecnico) renderSeloVerificado(); ?>
                </h3>
                <p class="perfil-email-texto"><?= htmlspecialchars($emailAtual) ?></p>

                <div class="perfil-tags-funcao">
                    <!-- tag -->
                    <span class="selo-funcao-badge <?= $ehTecnico ? 'tecnico-verificado' : '' ?>">
                        <?= htmlspecialchars($perfilAtual) ?>
                    </span>
                    <?php if ($turmaAtual !== ''): ?>
                        <span class="selo-turma-badge">Turma: <?= htmlspecialchars($turmaInfo['codigo'] ?? $turmaAtual) ?></span>
                    <?php endif; ?>
                </div>
                <?php if ($turmaInfo): ?>
                    <p class="perfil-turma-detalhe"><?= htmlspecialchars($turmaInfo['nome_curso']) ?> · <?= (int)$turmaInfo['semestre'] ?>º semestre · <?= htmlspecialchars($turmaInfo['turno']) ?> (<?= htmlspecialchars($turmaInfo['horario']) ?>)</p>
                <?php endif; ?>
            </div>
        </div>

        <footer class="modal-rodape">
            <button type="button" class="btn-secundario" data-fechar="dlg-perfil">Fechar</button>
            <?php if (perfilAtual() !== 'Visitante'): ?>
                <button type="button" class="btn-primario" data-fechar="dlg-perfil" data-abrir="dlg-perfil-editar">Editar perfil</button>
            <?php endif; ?>
        </footer>
    </div>
</dialog>

<!-- modal 2: editar perfil -->
<dialog id="dlg-perfil-editar" class="modal">
    <div class="cartao modal-conteudo perfil-modal-card">
        <header class="modal-cabecalho">
            <button type="button" class="btn-voltar-modal" data-fechar="dlg-perfil-editar" data-abrir="dlg-perfil" title="Voltar">←</button>
            <h2>Editar perfil</h2>
            <button type="button" class="modal-fechar" data-fechar="dlg-perfil-editar" aria-label="Fechar">✕</button>
        </header>

        <form method="post" action="perfil_salvar.php" enctype="multipart/form-data" class="form-perfil">
            <input type="hidden" name="csrf" value="<?= csrfToken() ?>">
            <input type="hidden" name="voltar" value="<?= htmlspecialchars($_SERVER['REQUEST_URI']) ?>">

            <!-- foto -->
            <div class="perfil-avatar-wrapper">
                <button type="button" class="btn-avatar-trocar" data-abrir="dlg-foto-perfil" title="Mudar foto de perfil">
                    <?php if ($fotoAtual !== ''): ?>
                        <img src="<?= htmlspecialchars($fotoAtual) ?>" alt="">
                    <?php else: ?>
                        <div class="avatar-placeholder-g">👤</div>
                    <?php endif; ?>
                    <span class="avatar-icone-badge" aria-hidden="true">📷</span>
                </button>
                <small class="dica-trocar-foto">Clique na foto para alterar</small>
            </div>

            <div class="form-grupo">
                <label for="f-nome">Nome completo</label>
                <input type="text" id="f-nome" name="nome" value="<?= htmlspecialchars($nomeAtual) ?>" required maxlength="60">
            </div>

            <div class="form-grupo">
                <label for="f-email">E-mail institucional</label>
                <input type="email" id="f-email" name="email" value="<?= htmlspecialchars($emailAtual) ?>" required maxlength="80">
            </div>

            <?php if (perfilAtual() === 'Aluno'): ?>
                <div class="form-grupo">
                    <label for="f-curso">Curso</label>
                    <select id="f-curso" name="curso" required>
                        <option value="">Selecione o curso…</option>
                        <?= opcoesDoCampo('curso', $turmaInfo['curso'] ?? '') ?>
                    </select>
                </div>
                <div class="form-grupo-2col">
                    <div class="form-grupo">
                        <label for="f-semestre">Semestre</label>
                        <select id="f-semestre" name="semestre" required>
                            <option value="">Semestre…</option>
                            <?= opcoesDoCampo('semestre', isset($turmaInfo['semestre']) ? (string)$turmaInfo['semestre'] : '') ?>
                        </select>
                    </div>
                    <div class="form-grupo">
                        <label for="f-periodo">Período</label>
                        <select id="f-periodo" name="periodo" required>
                            <option value="">Período…</option>
                            <?= opcoesDoCampo('periodo', $turmaInfo['periodo'] ?? '') ?>
                        </select>
                    </div>
                </div>
                <small class="dica-turma">
                    <?php if ($turmaAtual !== '' && !$turmaInfo): ?>
                        Sua turma atual (<?= htmlspecialchars($turmaAtual) ?>) está num formato antigo. Escolha o curso, o semestre e o período para atualizar.
                    <?php else: ?>
                        Errou a turma? Corrija aqui. O código é semestre + período + curso (ex.: 2MD).
                    <?php endif; ?>
                </small>
            <?php endif; ?>

            <div class="form-grupo form-grupo-senha">
                <label>Senha</label>
                <a class="btn-secundario btn-alterar-senha" href="alterar_senha.php">Alterar senha</a>
            </div>

            <footer class="modal-rodape">
                <button type="button" class="btn-secundario" data-fechar="dlg-perfil-editar">Cancelar</button>
                <button type="submit" class="btn-primario">Salvar alterações</button>
            </footer>
        </form>
    </div>
</dialog>

<!-- modal 3: zoom da foto -->
<dialog id="dlg-foto-zoom" class="modal">
    <div class="cartao modal-conteudo foto-zoom-card">
        <header class="modal-cabecalho">
            <h2>Foto do perfil</h2>
            <button type="button" class="modal-fechar" data-fechar="dlg-foto-zoom" aria-label="Fechar">✕</button>
        </header>

        <div class="foto-zoom-container">
            <?php if ($fotoAtual !== ''): ?>
                <img src="<?= htmlspecialchars($fotoAtual) ?>" alt="">
            <?php else: ?>
                <div class="avatar-placeholder-zoom">👤</div>
            <?php endif; ?>
        </div>

        <footer class="modal-rodape center-rodape">
            <button type="button" class="btn-secundario" data-fechar="dlg-foto-zoom">Fechar</button>
        </footer>
    </div>
</dialog>

<!-- modal 4: mudar a foto do perfil -->
<dialog id="dlg-foto-perfil" class="modal">
    <div class="cartao modal-conteudo perfil-modal-card">
        <header class="modal-cabecalho">
            <button type="button" class="btn-voltar-modal" data-fechar="dlg-foto-perfil" data-abrir="dlg-perfil-editar" title="Voltar">←</button>
            <h2>Mudar a foto do perfil</h2>
            <button type="button" class="modal-fechar" data-fechar="dlg-foto-perfil" aria-label="Fechar">✕</button>
        </header>

        <form method="post" action="perfil_salvar.php" enctype="multipart/form-data" class="form-foto-google">
            <input type="hidden" name="csrf" value="<?= csrfToken() ?>">
            <input type="hidden" name="nome" value="<?= htmlspecialchars($nomeAtual) ?>">
            <input type="hidden" name="email" value="<?= htmlspecialchars($emailAtual) ?>">
            <input type="hidden" name="voltar" value="<?= htmlspecialchars($_SERVER['REQUEST_URI']) ?>">

            <div class="foto-preview-google">
                <?php if ($fotoAtual !== ''): ?>
                    <img src="<?= htmlspecialchars($fotoAtual) ?>" alt="">
                <?php else: ?>
                    <div class="avatar-placeholder-xl">👤</div>
                <?php endif; ?>
            </div>

            <div class="opcoes-foto-pilha">
                <label for="input-foto-arquivo" class="opcao-foto-item">
                    <span class="opcao-icone">🖼️</span>
                    <span class="opcao-texto">Escolher arquivo do dispositivo</span>
                    <input type="file" id="input-foto-arquivo" name="foto" accept="image/jpeg,image/png,image/webp" hidden onchange="this.form.submit()">
                </label>

                <?php if ($fotoAtual !== ''): ?>
                    <button type="submit" name="remover_foto" value="1" class="opcao-foto-item opcao-remover">
                        <span class="opcao-icone">🗑️</span>
                        <span class="opcao-texto">Remover foto atual</span>
                    </button>
                <?php endif; ?>
            </div>
        </form>
    </div>
</dialog>