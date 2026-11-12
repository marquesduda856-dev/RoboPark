<?php

function campoRecuperacao(string $nome, string $tipo, string $placeholder, string $icone, string $valor = '', bool $olho = false, string $extra = ''): void { ?>
    <div class="campo">
        <i aria-hidden="true"><?= $icone ?></i>
        <input id="f-<?= e($nome) ?>" name="<?= e($nome) ?>" type="<?= e($tipo) ?>" placeholder="<?= e($placeholder) ?>"
               aria-label="<?= e($placeholder) ?>" value="<?= e($valor) ?>" <?= $extra ?>>
        <?php if ($olho): ?>
            <button type="button" data-olho="f-<?= e($nome) ?>" aria-label="Mostrar ou ocultar senha">👁</button>
        <?php endif; ?>
    </div>
<?php }

function recuperacaoInicio(string $titulo, string $intro = ''): void {
    header('Cache-Control: no-store');
    header('Referrer-Policy: no-referrer');
    ?>
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="referrer" content="no-referrer">
    <title><?= e($titulo) ?> — LabSchedule Academy</title>
    <link rel="stylesheet" href="css/fixos.css">
    <link rel="stylesheet" href="css/login.css">
</head>
<body class="pagina-login">
<div class="login">
    <section class="login-esq">
        <div class="login-marca">
            <img src="img/LabSchedule/LabSchedule_semFundo.png" alt="Logo LabSchedule Academy">
            <div>
                <strong>LabSchedule</strong>
                <small>ACADEMY</small>
            </div>
        </div>
        <div>
            <h1>Recupere o acesso à sua conta.</h1>
            <p class="login-esq-sub">É rápido: você recebe um link por e-mail e escolhe uma nova senha.</p>
        </div>
        <small class="login-copy">© 2026 LabSchedule Academy</small>
    </section>

    <section class="login-dir">
        <div class="cartao login-cartao">
            <h2><?= e($titulo) ?></h2>
            <?php if ($intro !== ''): ?><p class="login-intro"><?= e($intro) ?></p><?php endif; ?>
<?php }

function recuperacaoFim(): void { ?>
        </div>
        <div class="login-rodape">
            <a href="login.php">← Voltar para o login</a>
        </div>
    </section>
</div>
<script>
document.querySelectorAll('[data-olho]').forEach(function (b) {
    b.addEventListener('click', function () {
        var i = document.getElementById(b.dataset.olho);
        i.type = i.type === 'password' ? 'text' : 'password';
    });
});
</script>
</body>
</html>
<?php }
