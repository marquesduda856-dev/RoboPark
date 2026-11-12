<?php
require __DIR__ . '/init.php';
require_once __DIR__ . '/diario_dados.php';
require_once __DIR__ . '/usuarios.php';

$demo = [
    'aluno' => ['email' => 'bia.santos@labschedule.edu.br', 'token' => '', 'senha' => 'lab2026-demo'],
];
$rotulosPerfil = ['aluno' => 'Aluno', 'professor' => 'Professor', 'tecnico' => 'Técnico'];

function entrar(string $nome, string $perfil, string $turma = '', string $email = '', string $token = '', string $foto = '', int $uid = 0): void {
    session_regenerate_id(true);
    $_SESSION['nome']   = $nome;
    $_SESSION['perfil'] = $perfil;
    $_SESSION['turma']  = $turma;
    $_SESSION['email']  = $email;
    $_SESSION['token']  = $token;
    $_SESSION['foto']   = $foto;
    $_SESSION['uid']    = $uid;

    if ($perfil !== 'Visitante') registrarDiario('Entrou no painel.');
    header('Location: home.php');
    exit;
}

$aviso  = pegarAviso();
$erro   = '';
$modo   = ($_POST['modo']   ?? 'login') === 'cadastro' ? 'cadastro' : 'login';
$perfil = in_array($_POST['perfil'] ?? '', ['aluno', 'professor', 'tecnico'], true) ? $_POST['perfil'] : 'aluno';
$v = [
    'nome'      => trim($_POST['nome']      ?? ''),
    'email'     => trim($_POST['email']     ?? ''),
    'matricula' => trim($_POST['matricula'] ?? ''),
    'turma'     => trim($_POST['turma']     ?? ''),
    'token'     => trim($_POST['token']     ?? ''),
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $acao   = $_POST['acao'] ?? '';
    $senha  = $_POST['senha']  ?? '';
    $senha2 = $_POST['senha2'] ?? '';
    $staff  = $perfil !== 'aluno';
    $emailOk = filter_var($v['email'], FILTER_VALIDATE_EMAIL) !== false;

    if ($acao === 'visitante') {
        entrar('Visitante', 'Visitante');
    } elseif ($acao === 'entrar') {
        if (!$emailOk) {
            $erro = 'Esse e-mail parece incompleto. Confere pra mim?';
        } elseif (mb_strlen($senha) < 8) {
            $erro = 'A senha precisa de pelo menos 8 caracteres.';
        } elseif ($staff && $v['token'] === '') {
            $erro = 'Esse token não bateu. Confere com a coordenação.';
        } elseif (!bancoDisponivel()) {
            $erro = 'Não consegui falar com o banco de dados agora. Tente de novo em instantes ou entre como visitante.';
        } else {
            $u = null;
            try {
                if ($staff && !tokenAcessoValido($rotulosPerfil[$perfil], $v['token'])) {
                    $erro = 'Esse token não bateu. Confere com a coordenação.';
                } else {
                    $u = usuarioPorEmail($v['email']);
                }
            } catch (Throwable $e) {
                error_log('LabSchedule login: ' . $e->getMessage());
                $erro = 'Algo deu errado ao consultar o banco. Tente de novo.';
            }
            if ($erro === '') {
                if (!$u || !password_verify($senha, $u['senha_hash'])) {
                    $erro = 'E-mail ou senha incorretos.';
                } elseif ($u['perfil'] !== $rotulosPerfil[$perfil]) {
                    $erro = 'Essa conta é de ' . mb_strtolower($u['perfil']) . '. Escolha essa aba para entrar.';
                } else {
                    entrar($u['nome'], $u['perfil'], $u['turma'], $u['email'], $staff ? strtoupper($v['token']) : '', (string)($u['foto_perfil'] ?? ''), (int)$u['id']);
                }
            }
        }
    } elseif ($acao === 'cadastrar') {
        if ($perfil === 'tecnico')                                       $erro = 'Contas de técnico são criadas pela coordenação.';
        elseif ($v['nome'] === '' || !$emailOk)                          $erro = 'Preenche nome e e-mail institucional, pode ser rapidinho.';
        elseif ($perfil === 'aluno' && ($v['matricula'] === '' || $v['turma'] === '')) $erro = 'Falta a matrícula e a turma.';
        elseif ($staff && $v['token'] === '')                            $erro = 'Esse token não bateu. Confere com a coordenação.';
        elseif (mb_strlen($senha) < 8)                                   $erro = 'A senha precisa de pelo menos 8 caracteres.';
        elseif ($senha !== $senha2)                                      $erro = 'As senhas não são iguais. Tenta de novo?';
        elseif (empty($_POST['aceite']))                                 $erro = 'Precisamos do seu aceite dos termos e da LGPD pra continuar.';
        elseif (!bancoDisponivel())                                      $erro = 'Não consegui falar com o banco de dados agora. Tente de novo em instantes.';
        else {
            try {
                $turma = null;
                if ($staff && !tokenAcessoValido($rotulosPerfil[$perfil], $v['token'])) $erro = 'Esse token não bateu. Confere com a coordenação.';
                if ($erro === '' && $perfil === 'aluno') {
                    $turma = turmaPorCodigo($v['turma']);
                    if (!$turma) $erro = 'Não achei essa turma. Escolha uma da lista ou fale com a coordenação.';
                }
                if ($erro === '' && usuarioPorEmail($v['email']))                                      $erro = 'Já existe uma conta com esse e-mail. Use “Entrar”.';
                if ($erro === '' && $perfil === 'aluno' && usuarioPorMatricula($v['matricula']))     $erro = 'Essa matrícula já está cadastrada.';

                if ($erro === '') {
                    $uid = criarUsuario([
                        'nome'      => mb_substr(limparTexto($v['nome']), 0, 100),
                        'email'     => $v['email'],
                        'senha'     => $senha,
                        'perfil'    => $rotulosPerfil[$perfil],
                        'matricula' => $perfil === 'aluno' ? $v['matricula'] : '',
                        'turma_id'  => $turma ? (int)$turma['id'] : null,
                    ]);
                    entrar(mb_substr(limparTexto($v['nome']), 0, 100), $rotulosPerfil[$perfil], $turma ? $turma['codigo_turma'] : '',
                           mb_strtolower($v['email']), $staff ? strtoupper($v['token']) : '', '', $uid);
                }
            } catch (PDOException $e) {
                error_log('LabSchedule cadastro: ' . $e->getMessage());
                $erro = $e->getCode() === '23000'
                    ? 'Esse e-mail ou matrícula já está cadastrado.'
                    : 'Não foi possível criar a conta agora. Tente de novo.';
            } catch (Throwable $e) {
                error_log('LabSchedule cadastro: ' . $e->getMessage());
                $erro = 'Não foi possível criar a conta agora. Tente de novo.';
            }
        }
    }
}

function campo(string $nome, string $tipo, string $placeholder, string $icone, string $valor = '', bool $olho = false, string $lista = ''): void { ?>
    <div class="campo">
        <i aria-hidden="true"><?= $icone ?></i>
        <input id="f-<?= $nome ?>" name="<?= $nome ?>" type="<?= $tipo ?>" placeholder="<?= $placeholder ?>"
               aria-label="<?= $placeholder ?>" autocomplete="off" value="<?= htmlspecialchars($valor) ?>"<?= $lista !== '' ? ' list="' . htmlspecialchars($lista) . '"' : '' ?>>
        <?php if ($olho): ?>
            <button type="button" data-olho="f-<?= $nome ?>" aria-label="Mostrar ou ocultar senha">👁</button>
        <?php endif; ?>
    </div>
<?php }
?>
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>Entrar — LabSchedule Academy</title>
    <link rel="stylesheet" href="css/fixos.css">
    <link rel="stylesheet" href="css/login.css">
    <link rel="stylesheet" href="css/ajuda.css">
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
            <h1 data-t-login="Reserve laboratórios com facilidade." data-t-cadastro="Crie sua conta e comece a agendar.">Reserve laboratórios com facilidade.</h1>
            <p class="login-esq-sub">Organize turmas, equipamentos e períodos em um só lugar, sem conflito de agenda.</p>
            <ul class="login-lista hm">
                <li><span>✓</span>Agenda por período, igual pra todo mundo</li>
                <li><span>✓</span>Divergências resolvidas em poucos toques</li>
                <li><span>✓</span>Seus dados protegidos pela LGPD</li>
            </ul>
        </div>

        <div class="login-amostra hm">
            <div>
                <b>Lab. Informática</b>
                <div>Manhã · 08:00–12:00 · Turma 2º ELT</div>
            </div>
            <span class="login-amostra-selo">Confirmado</span>
        </div>

        <small class="login-copy">© 2026 LabSchedule Academy</small>
    </section>

    <section class="login-dir">
        <div class="cartao login-cartao">
            <h2 data-t-login="Bem-vindo de volta" data-t-cadastro="Criar conta">Bem-vindo de volta</h2>
            <p class="texto-suave login-intro"
               data-t-login="Entre pra consultar a agenda e acompanhar seus agendamentos."
               data-t-cadastro="Cadastre-se pra consultar a agenda e acompanhar seus agendamentos.">Entre pra consultar a agenda e acompanhar seus agendamentos.</p>

            <form id="form-login" method="post" action="login.php" novalidate
                  data-modo="<?= $modo ?>" data-perfil="<?= $perfil ?>">
                <input type="hidden" name="modo" value="<?= $modo ?>">
                <input type="hidden" name="perfil" value="<?= $perfil ?>">

                <div class="abas" role="tablist" aria-label="Tipo de acesso">
                    <button type="button" role="tab" data-aba="aluno">Aluno/Usuário</button>
                    <button type="button" role="tab" data-aba="professor">Professor</button>
                    <button type="button" role="tab" data-aba="tecnico" data-modo-so="login">Técnico</button>
                </div>

                <div class="login-campos">
                    <div data-modo-so="cadastro"><?php campo('nome', 'text', 'Seu nome completo', '👤', $v['nome']); ?></div>

                    <?php campo('email', 'email', 'voce@instituicao.edu.br', '✉', $v['email']); ?>

                    <div class="login-2col" data-modo-so="cadastro" data-perfil-so="aluno">
                        <?php campo('matricula', 'text', 'Matrícula', '🪪', $v['matricula']); ?>
                        <?php campo('turma', 'text', 'Turma (ex.: ADS 3C)', '👥', $v['turma'], false, 'lista-turmas'); ?>
                    </div>

                    <?php campo('senha', 'password', 'Digite sua senha', '🔒', '', true); ?>

                    <div data-modo-so="cadastro"><?php campo('senha2', 'password', 'Repita a senha', '🔒', '', true); ?></div>

                    <div data-perfil-so="staff"><?php campo('token', 'text', 'Token de acesso da coordenação', '🔑', $v['token']); ?></div>

                    <label class="login-aceite" data-modo-so="cadastro">
                        <input type="checkbox" name="aceite" value="1">
                        <span>Li e concordo com os <button type="button" class="link" data-abrir="dlg-termos">Termos de uso</button> e a <button type="button" class="link" data-abrir="dlg-privacidade">Política de privacidade</button> (LGPD, Lei 13.709/2018).</span>
                    </label>

                    <div class="login-links" data-modo-so="login">
                        <button type="button" class="link" id="btn-demo">Usar conta de demonstração</button>
                        <a class="link" id="btn-esqueci" href="esqueci_senha.php">Esqueci minha senha</a>
                    </div>

                    <?php if ($erro): ?>
                        <p class="login-erro" role="alert"><?= htmlspecialchars($erro) ?></p>
                    <?php elseif ($aviso): ?>
                        <p class="<?= !empty($aviso['erro']) ? 'login-erro' : 'login-ok' ?>" role="status"><?= htmlspecialchars($aviso['msg']) ?></p>
                    <?php endif; ?>

                    <button type="submit" name="acao" value="entrar" id="btn-principal" class="btn-primario login-btn-principal">Entrar</button>
                    <button type="submit" name="acao" value="visitante" class="btn-secundario login-btn-visitante">Só quero olhar (visitante)</button>

                    <p class="login-troca">
                        <span data-t-login="Ainda não tem conta?" data-t-cadastro="Já tem uma conta?">Ainda não tem conta?</span>
                        <button type="button" class="link" id="btn-modo" data-t-login="Criar conta" data-t-cadastro="Entrar">Criar conta</button>
                    </p>
                </div>
            </form>
        </div>

        <div class="login-rodape">
            <button type="button" data-abrir="dlg-ajuda">Ajuda</button>
            <button type="button" data-abrir="dlg-termos">Termos de uso</button>
            <button type="button" data-abrir="dlg-privacidade">Política de privacidade</button>
        </div>
    </section>
</div>

<div id="toast" role="status" aria-live="polite"></div>

<?php require __DIR__ . '/privacidade.php'; ?>
<?php require __DIR__ . '/termos.php'; ?>
<?php require __DIR__ . '/ajuda.php'; ?>

<?php
$turmasLista = [];
try { if (bancoDisponivel()) $turmasLista = listarTurmas(); } catch (Throwable $e) { error_log('LabSchedule turmas: ' . $e->getMessage()); }
?>
<datalist id="lista-turmas">
    <?php foreach ($turmasLista as $t): ?><option value="<?= htmlspecialchars($t['codigo_turma']) ?>"><?= htmlspecialchars($t['nome_curso'] . ' · ' . $t['turno']) ?></option>
    <?php endforeach; ?>
</datalist>

<script>const DEMO = <?= json_encode($demo, JSON_UNESCAPED_UNICODE) ?>;</script>
<script src="js/fixos.js" defer></script>
<script src="js/login.js" defer></script>
</body>
</html>