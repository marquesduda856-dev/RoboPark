<?php
/* alterar_senha.php - o usuário troca a senha ou mantém a atual (aviso do sino e Meu perfil). */

require __DIR__ . '/init.php';
exigirLogin();
require_once __DIR__ . '/logica/usuarios.php';
require_once __DIR__ . '/logica/notificacoes_dados.php';
require_once __DIR__ . '/componentes/recuperacao_layout.php';

const SENHA_MAX_ERROS    = 5;   // erros da senha atual antes de travar
const SENHA_BLOQUEIO_MIN = 5;   // minutos de espera

/* estado da página */
$uid = (int)($_SESSION['uid'] ?? 0);
if ($uid <= 0 || perfilAtual() === 'Visitante') {
    avisar('Entre com uma conta para alterar a senha.', true);
    header('Location: login.php');
    exit;
}

$erro     = '';
$bancoOk  = bancoDisponivel();
$pendente = false;   // há o aviso "troque a sua senha" no sino

if ($bancoOk) {
    try { $pendente = temAvisoTrocarSenha($uid); }
    catch (Throwable $e) { error_log('LabSchedule alterar_senha: ' . $e->getMessage()); $bancoOk = false; }
}

/* ações: manter / trocar */
if ($bancoOk && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $acao = (string)($_POST['acao'] ?? '');

    if (!csrfValido($_POST['csrf'] ?? null)) {
        $erro = 'A página expirou. Atualize e tente de novo.';

    } elseif ($acao === 'manter') {
        // fica com a senha atual: o aviso sai do sino
        try {
            removerAvisoTrocarSenha($uid);
            avisar('Tudo certo: você continua com a sua senha atual. Para trocar depois, use Meu perfil → Alterar senha.');
            header('Location: home.php');
            exit;
        } catch (Throwable $e) {
            error_log('LabSchedule alterar_senha (manter): ' . $e->getMessage());
            $erro = 'Não foi possível concluir agora. Tente de novo.';
        }

    } elseif ($acao === 'trocar') {
        $atual  = (string)($_POST['atual']  ?? '');
        $senha  = (string)($_POST['senha']  ?? '');
        $senha2 = (string)($_POST['senha2'] ?? '');
        $espera = (int)($_SESSION['senha_bloqueio_ate'] ?? 0) - time();

        if ($espera > 0) {
            $erro = 'Muitas tentativas com a senha atual errada. Aguarde ' . (int)ceil($espera / 60) . ' min e tente de novo.';
        } else {
            try {
                $conta = usuarioPorId($uid);
                if (!$conta) {
                    avisar('Sua conta não existe mais.', true);
                    header('Location: login.php');
                    exit;
                }
                if (!password_verify($atual, $conta['senha_hash'])) {
                    $_SESSION['senha_erros'] = (int)($_SESSION['senha_erros'] ?? 0) + 1;
                    if ($_SESSION['senha_erros'] >= SENHA_MAX_ERROS) {
                        $_SESSION['senha_erros'] = 0;
                        $_SESSION['senha_bloqueio_ate'] = time() + SENHA_BLOQUEIO_MIN * 60;
                        $erro = 'Muitas tentativas com a senha atual errada. Aguarde ' . SENHA_BLOQUEIO_MIN . ' min e tente de novo.';
                    } else {
                        $erro = 'A senha atual não confere.';
                    }
                } elseif (mb_strlen($senha) < 8) {
                    $erro = 'A nova senha precisa de pelo menos 8 caracteres.';
                } elseif ($senha !== $senha2) {
                    $erro = 'As senhas novas não são iguais. Tenta de novo?';
                } elseif ($senha === $atual) {
                    $erro = 'A nova senha precisa ser diferente da atual. Se quiser ficar com ela, use “Manter a senha atual”.';
                } else {
                    alterarSenhaDoUsuario($uid, $senha);
                    $_SESSION['senha_erros'] = 0;
                    unset($_SESSION['senha_bloqueio_ate']);
                    avisar('Senha alterada com sucesso!');
                    header('Location: home.php');
                    exit;
                }
            } catch (Throwable $e) {
                error_log('LabSchedule alterar_senha: ' . $e->getMessage());
                $erro = 'Não foi possível salvar a nova senha agora. Tente de novo.';
            }
        }
    } else {
        $erro = 'Ação inválida.';
    }
}

/* tela */
$intro = $pendente
    ? 'Sua senha foi criada por outro técnico. Recomendamos criar uma só sua, mas você pode manter a atual se preferir.'
    : 'Informe a senha atual e escolha a nova.';

recuperacaoInicio('Alterar senha', $intro, 'Mantenha a sua conta segura.', 'Só você deve saber a sua senha. Troque quando quiser.');
?>
            <?php if (!$bancoOk): ?>
                <div class="login-campos"><p class="login-erro" role="alert">Não consegui falar com o banco de dados agora. Tente de novo em instantes.</p></div>
            <?php else: ?>
                <form method="post" action="alterar_senha.php" novalidate>
                    <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
                    <input type="hidden" name="acao" value="trocar">
                    <div class="login-campos">
                        <?php campoRecuperacao('atual',  'password', 'Senha atual',                      '🔑', '', true, 'autocomplete="current-password" required autofocus'); ?>
                        <?php campoRecuperacao('senha',  'password', 'Nova senha (mín. 8 caracteres)',   '🔒', '', true, 'autocomplete="new-password" required'); ?>
                        <?php campoRecuperacao('senha2', 'password', 'Repita a nova senha',              '🔒', '', true, 'autocomplete="new-password" required'); ?>
                        <?php if ($erro): ?><p class="login-erro" role="alert"><?= e($erro) ?></p><?php endif; ?>
                        <button type="submit" class="btn-primario login-btn-principal">Salvar nova senha</button>
                    </div>
                </form>

                <?php if ($pendente): ?>
                    <form method="post" action="alterar_senha.php">
                        <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
                        <input type="hidden" name="acao" value="manter">
                        <div class="login-campos" style="margin-top:12px">
                            <button type="submit" class="btn-secundario login-btn-principal">Manter a senha atual</button>
                        </div>
                    </form>
                <?php endif; ?>

                <p class="login-intro" style="margin:16px 0 0;font-size:.9rem">Esqueceu a senha atual? <a href="esqueci_senha.php">Receba um link por e-mail</a>.</p>
            <?php endif; ?>
<?php recuperacaoFim('home.php', '← Voltar para o início');
