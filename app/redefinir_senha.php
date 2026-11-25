<?php
/* redefinir_senha.php - abre pelo link do e-mail e grava a nova senha. */

require __DIR__ . '/init.php';
require_once __DIR__ . '/logica/usuarios.php';
require_once __DIR__ . '/componentes/recuperacao_layout.php';

$token    = (string)($_POST['token'] ?? $_GET['token'] ?? '');
$erro     = '';
$pedido   = null;
$bancoOk  = bancoDisponivel();

if ($bancoOk) {
    try {
        $pedido = redefinicaoPorToken($token);
    } catch (Throwable $e) {
        error_log('LabSchedule redefinir_senha: ' . $e->getMessage());
        $erro = 'Algo deu errado ao consultar o banco. Tente de novo.';
    }
}

if ($pedido && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $senha  = $_POST['senha']  ?? '';
    $senha2 = $_POST['senha2'] ?? '';
    if (!csrfValido($_POST['csrf'] ?? null)) {
        $erro = 'A página expirou. Atualize e tente de novo.';
    } elseif (mb_strlen($senha) < 8) {
        $erro = 'A senha precisa de pelo menos 8 caracteres.';
    } elseif ($senha !== $senha2) {
        $erro = 'As senhas não são iguais. Tenta de novo?';
    } else {
        try {
            concluirRedefinicaoSenha($pedido, $senha);
            avisar('Senha alterada! Entre com a nova senha.');
            header('Location: login.php');
            exit;
        } catch (Throwable $e) {
            error_log('LabSchedule redefinir_senha: ' . $e->getMessage());
            $erro = 'Não foi possível salvar a nova senha agora. Tente de novo.';
        }
    }
}

recuperacaoInicio('Nova senha', $pedido ? 'Escolha a nova senha de ' . $pedido['email'] . '.' : '');
?>
            <?php if (!$bancoOk): ?>
                <div class="login-campos"><p class="login-erro" role="alert">Não consegui falar com o banco de dados agora. Tente de novo em instantes.</p></div>
            <?php elseif (!$pedido): ?>
                <div class="login-campos">
                    <p class="login-erro" role="alert"><?= e($erro !== '' ? $erro : 'Esse link não é válido ou já expirou.') ?></p>
                    <a class="btn-primario login-btn-principal" href="esqueci_senha.php" style="text-align:center;text-decoration:none">Pedir um novo link</a>
                </div>
            <?php else: ?>
                <form method="post" action="redefinir_senha.php" novalidate>
                    <input type="hidden" name="csrf"  value="<?= e(csrfToken()) ?>">
                    <input type="hidden" name="token" value="<?= e($token) ?>">
                    <div class="login-campos">
                        <?php campoRecuperacao('senha',  'password', 'Nova senha (mín. 8 caracteres)', '🔒', '', true, 'autocomplete="new-password" required autofocus'); ?>
                        <?php campoRecuperacao('senha2', 'password', 'Repita a nova senha',            '🔒', '', true, 'autocomplete="new-password" required'); ?>
                        <?php if ($erro): ?><p class="login-erro" role="alert"><?= e($erro) ?></p><?php endif; ?>
                        <button type="submit" class="btn-primario login-btn-principal">Salvar nova senha</button>
                    </div>
                </form>
            <?php endif; ?>
<?php recuperacaoFim();
