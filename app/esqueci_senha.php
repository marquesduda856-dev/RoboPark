<?php
/* esqueci_senha.php - pede o e-mail e envia o link para criar uma nova senha. */

require __DIR__ . '/init.php';
require_once __DIR__ . '/logica/usuarios.php';
require_once __DIR__ . '/componentes/recuperacao_layout.php';

$erro     = '';
$enviado  = false;
$linkTela = '';
$email    = trim($_POST['email'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrfValido($_POST['csrf'] ?? null)) {
        $erro = 'A página expirou. Atualize e tente de novo.';
    } elseif (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        $erro = 'Esse e-mail parece incompleto. Confere pra mim?';
    } elseif (!bancoDisponivel()) {
        $erro = 'Não consegui falar com o banco de dados agora. Tente de novo em instantes.';
    } else {
        try {
            $pedido = criarRedefinicaoSenha($email);
            if ($pedido) {
                $link   = urlBaseApp() . '/redefinir_senha.php?token=' . $pedido['token'];
                $enviou = enviarEmailRedefinicao($pedido['usuario']['email'], $pedido['usuario']['nome'], $link);
                if (!$enviou) {
                    require_once __DIR__ . '/logica/email.php';
                    error_log('LabSchedule: não consegui enviar o e-mail de redefinição (conta id ' . $pedido['usuario']['id'] . '): ' . ultimoErroEmail());
                    if (mostrarLinkRedefinicaoNaTela()) $linkTela = $link;
                }
            }
            $enviado = true;
        } catch (Throwable $e) {
            error_log('LabSchedule esqueci_senha: ' . $e->getMessage());
            $erro = 'Não foi possível processar o pedido agora. Tente de novo.';
        }
    }
}

recuperacaoInicio('Esqueci minha senha', 'Informe o e-mail da sua conta e enviaremos um link para criar uma nova senha.');
?>
            <?php if ($enviado): ?>
                <div class="login-campos">
                    <p class="login-ok" role="status">Se existir uma conta com esse e-mail, enviamos um link para redefinir a senha. Ele vale por <?= REDEFINICAO_VALIDADE_MIN ?> minutos. Confira também a caixa de spam.</p>
                    <?php if ($linkTela !== ''): ?>
                        <p class="login-aviso">
                            <strong>Modo local (o e-mail não pôde ser enviado — confira a configuração MAIL_* no README):</strong> use este link para continuar.<br>
                            <a href="<?= e($linkTela) ?>"><?= e($linkTela) ?></a>
                        </p>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <form method="post" action="esqueci_senha.php" novalidate>
                    <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
                    <div class="login-campos">
                        <?php campoRecuperacao('email', 'email', 'voce@instituicao.edu.br', '✉', $email, false, 'autocomplete="email" required autofocus'); ?>
                        <?php if ($erro): ?><p class="login-erro" role="alert"><?= e($erro) ?></p><?php endif; ?>
                        <button type="submit" class="btn-primario login-btn-principal">Enviar link</button>
                    </div>
                </form>
            <?php endif; ?>
<?php recuperacaoFim();
