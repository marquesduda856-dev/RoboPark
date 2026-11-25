<?php
/* login.php - entrar, criar conta, visitante e pedido de suporte (login, termos ou site). */

require __DIR__ . '/init.php';   // sessão e funções (não use exigirLogin() aqui)
require_once __DIR__ . '/logica/diario_dados.php';   // registrarDiario()
require_once __DIR__ . '/logica/usuarios.php';       // contas, turmas, limite de tentativas e pedidos de suporte (banco)
require_once __DIR__ . '/logica/notificacoes_dados.php';   // avisa os técnicos (sino)
require_once __DIR__ . '/logica/disponibilidade.php';       // horários livres de hoje (painel da esquerda)

/* perfis */
$rotulosPerfil = ['aluno' => 'Aluno', 'professor' => 'Professor', 'tecnico' => 'Técnico'];

function entrar(string $nome, string $perfil, string $turma = '', string $email = '', string $token = '', string $foto = '', int $uid = 0, bool $suspensa = false): void {
    session_regenerate_id(true);
    $_SESSION['nome']   = $nome;
    $_SESSION['perfil'] = $perfil;
    $_SESSION['turma']  = $turma;
    $_SESSION['email']  = $email;
    $_SESSION['token']  = $token;   // só professor/técnico (aparece em "Meu perfil")
    $_SESSION['foto']   = $foto;    // foto vinda do cadastro ou upload
    $_SESSION['uid']    = $uid;     // id na tabela usuarios (0 = visitante)
    $_SESSION['suspensa'] = $suspensa;   // conta suspensa: só vê o sino e a página para se explicar

    if ($_SESSION['suspensa']) { header('Location: conta_suspensa.php'); exit; }
    if ($perfil !== 'Visitante') registrarDiario('Entrou no painel.');   // Diário público
    header('Location: home.php');
    exit;
}

/* tratamento do formulário */
$aviso  = pegarAviso();   // ex.: "Senha alterada" vindo de redefinir_senha.php
$erro   = '';
$bloqueado   = false;   // 3 tentativas erradas: mostra "Solicitar suporte técnico"
$abrirAcesso = false;   // abre o painel de suporte ao carregar a página
$erroAcesso  = '';      // erro dentro do painel de suporte
$sa = [                 // valores do painel de suporte (para repopular em caso de erro)
    'tipo'     => in_array($_POST['tipo'] ?? '', array_keys(TIPOS_SOLICITACAO_ACESSO), true) ? $_POST['tipo'] : 'senha',
    'email'    => trim($_POST['sa_email'] ?? ''),
    'nome'     => trim($_POST['sa_nome'] ?? ''),
    'contato'  => trim($_POST['sa_contato'] ?? ''),
    'detalhes' => trim($_POST['sa_detalhes'] ?? ''),
];
$modo   = ($_POST['modo']   ?? 'login') === 'cadastro' ? 'cadastro' : 'login';
$perfil = in_array($_POST['perfil'] ?? '', ['aluno', 'professor', 'tecnico'], true) ? $_POST['perfil'] : 'aluno';
$v = [ // valores digitados (para repopular em caso de erro; senha nunca volta)
    'nome'      => trim($_POST['nome']      ?? ''),
    'email'     => trim($_POST['email']     ?? ''),
    'matricula' => trim($_POST['matricula'] ?? ''),
    'curso'     => strtoupper(trim($_POST['curso']    ?? '')),   // a, M, D ou C (veja logica/turmas.php)
    'semestre'  => trim($_POST['semestre']  ?? ''),                // 1 a 4
    'periodo'   => strtoupper(trim($_POST['periodo']  ?? '')),   // m, T ou N
    'token'     => trim($_POST['token']     ?? ''),
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $acao   = $_POST['acao'] ?? '';
    $senha  = $_POST['senha']  ?? '';
    $senha2 = $_POST['senha2'] ?? '';
    $staff  = $perfil !== 'aluno';
    $emailOk = filter_var($v['email'], FILTER_VALIDATE_EMAIL) !== false;

    if (!csrfValido($_POST['csrf'] ?? null)) {
        $erro = 'A página expirou. Atualize e tente de novo.';
    } elseif ($acao === 'visitante') {
        entrar('Visitante', 'Visitante');
    } elseif ($acao === 'solicitar_acesso') {
        /* pedido de suporte: vira um chamado para os técnicos (Chamados → assumir → resolvido) */
        $abrirAcesso = true;
        $bloqueado = true;   // se o pedido der erro, o botão para reabrir o painel continua na tela
        $tipo = TIPOS_SOLICITACAO_ACESSO[$sa['tipo']];
        $porNome = $tipo === 'E-mail';   // "esqueci meu e-mail": a conta é achada pelo nome completo
        $emailSaOk = filter_var($sa['email'], FILTER_VALIDATE_EMAIL) !== false && mb_strlen($sa['email']) <= 120;
        $recentes = array_filter($_SESSION['acesso_pedidos'] ?? [], fn ($t) => $t > time() - 3600);
        $ehLogin = in_array($tipo, TIPOS_SUPORTE_LOGIN, true);

        if ($porNome && (mb_strlen($sa['nome']) < 2 || mb_strlen($sa['nome']) > 100))             $erroAcesso = 'Informe o seu nome completo (como no cadastro).';
        elseif (!$porNome && $sa['email'] === '')                                                  $erroAcesso = 'Informe o e-mail da conta.';
        elseif (!$porNome && !$emailSaOk)                                                          $erroAcesso = 'Esse e-mail parece incompleto.';
        elseif (mb_strlen($sa['contato']) < 3 || mb_strlen($sa['contato']) > 120)                $erroAcesso = 'Diga como o técnico pode te encontrar (sala, turma, telefone ou outro e-mail).';
        elseif (!$ehLogin && mb_strlen($sa['detalhes']) < 10)                                    $erroAcesso = $tipo === 'Termos' ? 'Conte qual é a sua dúvida sobre os termos (mínimo 10 caracteres).' : 'Descreva o problema do site (mínimo 10 caracteres).';
        elseif (mb_strlen($sa['detalhes']) > 300)                                                $erroAcesso = 'Escreva no máximo 300 caracteres nos detalhes.';
        elseif (count($recentes) >= 3)                                                             $erroAcesso = 'Você já enviou pedidos demais. Aguarde um pouco ou procure um técnico pessoalmente.';
        elseif (!bancoDisponivel())                                                                $erroAcesso = 'Não consegui falar com o banco de dados agora. Tente de novo em instantes.';
        else {
            try {
                $conta = null;
                if ($porNome) {
                    $achadas = usuariosPorNome($sa['nome']);
                    if (count($achadas) === 1)     $conta = $achadas[0];
                    elseif (count($achadas) === 0) $erroAcesso = 'Não encontramos nenhuma conta com esse nome. Confira como você escreveu no cadastro.';
                    else                           $erroAcesso = 'Há mais de uma conta com esse nome. Procure um técnico pessoalmente.';
                } else {
                    $conta = usuarioPorEmail($sa['email']);
                    if (!$conta) $erroAcesso = 'Não existe nenhuma conta com esse e-mail. Confira se digitou certo.';
                }
                if ($conta) {
                    $sid = abrirChamadoLogin((int)$conta['id'], (string)$conta['nome'], (string)$conta['perfil'], ROTULOS_SOLICITACAO_ACESSO[$tipo],
                        limparTexto($sa['contato']), limparTexto($sa['detalhes']), $ehLogin, $ehLogin && loginBloqueado((string)$conta['email']));
                    if ($sid === 0)      $erroAcesso = 'Já existe um pedido em aberto para essa conta. Aguarde: um técnico vai entrar em contato.';
                    elseif ($sid < 0)    $erroAcesso = 'Essa conta já recebeu vários pedidos na última hora. Aguarde os técnicos responderem.';
                    else {
                        $_SESSION['acesso_pedidos'] = [...array_values($recentes), time()];
                        avisar('Pedido enviado! Os técnicos foram avisados e vão entrar em contato pelo que você informou.');
                        header('Location: login.php');
                        exit;
                    }
                }
            } catch (Throwable $e) {
                error_log('LabSchedule suporte de acesso: ' . $e->getMessage());
                $erroAcesso = 'Não foi possível enviar o pedido agora. Tente de novo em instantes.';
            }
        }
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
            $falhou = false;   // senha ou token errado: conta como tentativa
            $msgBloqueada = 'Conta bloqueada após ' . LOGIN_MAX_FALHAS . ' tentativas erradas. Um técnico precisa liberar: use “Solicitar suporte”.';
            try {
                if (loginBloqueado($v['email'])) {
                    $erro = $msgBloqueada;
                    $bloqueado = true;
                } else {
                    if ($staff && !tokenAcessoValido($rotulosPerfil[$perfil], $v['token'])) {
                        $erro = 'Esse token não bateu. Confere com a coordenação.';
                        $falhou = true;
                    } else {
                        $u = usuarioPorEmail($v['email']);
                        if (!$u || !password_verify($senha, $u['senha_hash'])) {
                            $erro = 'E-mail ou senha incorretos.';
                            $falhou = true;
                        } elseif ($u['perfil'] !== $rotulosPerfil[$perfil]) {
                            $erro = 'Essa conta é de ' . mb_strtolower($u['perfil']) . '. Escolha essa aba para entrar.';
                        }
                    }
                    if ($falhou) {
                        $r = registrarFalhaLogin($v['email']);
                        if ($r['bloqueada']) {
                            $erro = $msgBloqueada;
                            $bloqueado = true;
                        } else {
                            $erro .= ' Restam ' . $r['restantes'] . ($r['restantes'] === 1 ? ' tentativa.' : ' tentativas.');
                        }
                    }
                }
                if ($erro === '' && $u) {
                    if (!empty($u['suspensa_em']) && !empty($u['suspensa_ate']) && strtotime($u['suspensa_ate']) <= time() && liberarSuspensaoVencida((int)$u['id'])) {
                        $u['suspensa_em'] = null;   // o prazo da suspensão acabou
                    }
                    limparFalhasLogin($v['email']);
                    entrar($u['nome'], $u['perfil'], $u['turma'], $u['email'], $staff ? strtoupper($v['token']) : '', (string)($u['foto_perfil'] ?? ''), (int)$u['id'], !empty($u['suspensa_em']));
                }
            } catch (Throwable $e) {
                error_log('LabSchedule login: ' . $e->getMessage());
                $erro = 'Algo deu errado ao consultar o banco. Tente de novo.';
            }
        }
    } elseif ($acao === 'cadastrar') {
        if ($perfil === 'tecnico')                                       $erro = 'Contas de técnico são criadas pela coordenação.';
        elseif ($v['nome'] === '' || !$emailOk)                          $erro = 'Preenche nome e e-mail institucional, pode ser rapidinho.';
        elseif ($perfil === 'aluno' && $v['matricula'] === '')            $erro = 'Falta a matrícula.';
        elseif ($perfil === 'aluno' && !montarCodigoTurma((int)$v['semestre'], $v['periodo'], $v['curso'])) $erro = 'Escolha o curso, o semestre e o período da sua turma.';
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
                    $turma = garantirTurma(montarCodigoTurma((int)$v['semestre'], $v['periodo'], $v['curso']) ?? '');
                    if (!$turma) $erro = 'Não consegui registrar essa turma. Confira o curso, o semestre e o período.';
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

// campo de formulário com ícone (e botão de mostrar/ocultar senha)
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
// lista suspensa no mesmo visual dos outros campos
function campoSelect(string $nome, string $rotulo, string $icone, string $opcoes): void { ?>
    <div class="campo">
        <i aria-hidden="true"><?= $icone ?></i>
        <select id="f-<?= $nome ?>" name="<?= $nome ?>" aria-label="<?= htmlspecialchars($rotulo) ?>">
            <option value=""><?= htmlspecialchars($rotulo) ?>…</option>
            <?= $opcoes ?>
        </select>
    </div>
<?php }
?>
<!doctype html>
<html lang="pt-BR">
<head>
<?php require __DIR__ . '/componentes/icones.php'; ?>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>Entrar — LabSchedule Academy</title>
    <link rel="stylesheet" href="css/fixos.css">
    <link rel="stylesheet" href="css/login.css">
    <link rel="stylesheet" href="css/ajuda.css">
</head>
<body class="pagina-login" data-abrir-acesso="<?= $abrirAcesso ? '1' : '0' ?>">

<div class="login">

    <!-- painel esquerdo (marca) -->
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
            <p class="login-esq-sub">Veja em tempo real quais laboratórios estão livres e reserve o seu período, sem conflito de agenda.</p>
            <ul class="login-lista hm">
                <li><span>✓</span>Agenda por período, igual pra todo mundo</li>
                <li><span>✓</span>Divergências resolvidas em poucos toques</li>
                <li><span>✓</span>Quer só conferir a agenda? Entre como visitante</li>
                <li><span>✓</span>Seus dados protegidos pela LGPD</li>
            </ul>
        </div>

        <div class="login-disp hm" id="login-disp" aria-live="polite" aria-label="Horários disponíveis hoje">
            <?= renderDisponibilidade(resumoDisponibilidade()) ?>
        </div>

        <small class="login-copy">© 2026 LabSchedule Academy</small>
    </section>

    <!-- painel direito (formulário) -->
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
                <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">

                <div class="abas" role="tablist" aria-label="Tipo de acesso">
                    <button type="button" role="tab" data-aba="aluno">Aluno/Usuário</button>
                    <button type="button" role="tab" data-aba="professor">Professor</button>
                    <button type="button" role="tab" data-aba="tecnico" data-modo-so="login">Técnico</button>
                </div>

                <div class="login-campos">
                    <div data-modo-so="cadastro"><?php campo('nome', 'text', 'Seu nome completo', '👤', $v['nome']); ?></div>

                    <?php campo('email', 'email', 'voce@instituicao.edu.br', '✉', $v['email']); ?>

                    <div class="login-campos-aluno" data-modo-so="cadastro" data-perfil-so="aluno">
                        <?php campo('matricula', 'text', 'Matrícula', '🪪', $v['matricula']); ?>
                        <?php campoSelect('curso', 'Curso', '🎓', opcoesDoCampo('curso', $v['curso'])); ?>
                        <div class="login-2col">
                            <?php campoSelect('semestre', 'Semestre', '📘', opcoesDoCampo('semestre', $v['semestre'])); ?>
                            <?php campoSelect('periodo', 'Período', '🕒', opcoesDoCampo('periodo', $v['periodo'])); ?>
                        </div>
                        <p class="login-dica-turma">Sua turma será o código <strong>semestre + período + curso</strong>, por exemplo <strong>2MD</strong> (2º semestre, manhã, Desenvolvimento de Sistemas).</p>
                    </div>

                    <?php campo('senha', 'password', 'Digite sua senha', '🔒', '', true); ?>

                    <div data-modo-so="cadastro"><?php campo('senha2', 'password', 'Repita a senha', '🔒', '', true); ?></div>

                    <div data-perfil-so="staff"><?php campo('token', 'text', 'Token de acesso da coordenação', '🔑', $v['token']); ?></div>

                    <label class="login-aceite" data-modo-so="cadastro">
                        <input type="checkbox" name="aceite" value="1">
                        <span>Li e concordo com os <button type="button" class="link" data-abrir="dlg-termos">Termos de uso</button> e a <button type="button" class="link" data-abrir="dlg-privacidade">Política de privacidade</button> (LGPD, Lei 13.709/2018).</span>
                    </label>

                    <div class="login-links" data-modo-so="login">
                        <a class="link" id="btn-esqueci" href="esqueci_senha.php">Esqueci minha senha</a>
                        <span aria-hidden="true">·</span>
                        <button type="button" class="link" id="btn-suporte" data-abrir="dlg-acesso">Solicitar suporte</button>
                    </div>

                    <?php if ($erro): ?>
                        <p class="login-erro" role="alert"><?= htmlspecialchars($erro) ?></p>
                    <?php elseif ($aviso): ?>
                        <p class="<?= !empty($aviso['erro']) ? 'login-erro' : 'login-ok' ?>" role="status"><?= htmlspecialchars($aviso['msg']) ?></p>
                    <?php endif; ?>

                    <?php if ($bloqueado): ?>
                        <button type="button" class="btn-secundario login-btn-suporte" data-abrir="dlg-acesso">🛟 Solicitar suporte</button>
                    <?php endif; ?>

                    <button type="submit" name="acao" value="entrar" id="btn-principal" class="btn-primario login-btn-principal">Entrar</button>
                    <button type="submit" name="acao" value="visitante" class="btn-secundario login-btn-visitante">Só quero olhar (visitante)</button>
                    <p class="login-visitante-nota">Como visitante você só consulta (agenda, laboratórios, equipamentos e Diário) e concorda com os <button type="button" class="link" data-abrir="dlg-termos">Termos de uso</button>.</p>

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

<!-- modais compartilhados com as páginas internas -->
<?php require __DIR__ . '/componentes/modal_privacidade.php'; ?>
<?php $termosSuporte = ['alvo' => 'dlg-acesso', 'tipo' => 'termos']; ?>
<?php require __DIR__ . '/componentes/modal_termos.php'; ?>
<?php require __DIR__ . '/componentes/modal_ajuda_login.php'; ?>

<!-- solicitar suporte (login, termos ou site) -->
<dialog id="dlg-acesso" class="modal" aria-labelledby="dlg-acesso-titulo">
    <div class="cartao modal-conteudo">
        <header class="modal-cabecalho">
            <h2 id="dlg-acesso-titulo">Solicitar suporte</h2>
            <button type="button" class="modal-fechar" data-fechar aria-label="Fechar">✕</button>
        </header>
        <form method="post" action="login.php" id="form-acesso" class="acesso-form" novalidate>
            <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
            <input type="hidden" name="acao" value="solicitar_acesso">
            <p class="texto-suave">O pedido vira um chamado para os técnicos, que respondem pelo contato que você informar. O e-mail precisa ser de uma conta existente. Não escreva senhas nem o token.</p>

            <fieldset class="acesso-opcoes">
                <legend>Sobre o que é o pedido?</legend>
                <span class="acesso-grupo">Login</span>
                <?php foreach (['email', 'senha', 'token'] as $chave): ?>
                    <label><input type="radio" name="tipo" value="<?= $chave ?>" <?= $sa['tipo'] === $chave ? 'checked' : '' ?>> <?= e(ROTULOS_SOLICITACAO_ACESSO[TIPOS_SOLICITACAO_ACESSO[$chave]]) ?></label>
                <?php endforeach; ?>
                <span class="acesso-grupo">Termos de uso</span>
                <label><input type="radio" name="tipo" value="termos" <?= $sa['tipo'] === 'termos' ? 'checked' : '' ?>> <?= e(ROTULOS_SOLICITACAO_ACESSO['Termos']) ?></label>
                <span class="acesso-grupo">Site</span>
                <label><input type="radio" name="tipo" value="site" <?= $sa['tipo'] === 'site' ? 'checked' : '' ?>> <?= e(ROTULOS_SOLICITACAO_ACESSO['Site']) ?></label>
            </fieldset>

            <label class="acesso-campo" data-acesso-so="email">Seu nome completo (como no cadastro)
                <input type="text" name="sa_nome" maxlength="100" value="<?= e($sa['nome']) ?>" autocomplete="off">
            </label>
            <label class="acesso-campo" data-acesso-so="senha token termos site"><span data-acesso-rotulo>E-mail da conta</span>
                <input type="email" name="sa_email" maxlength="120" value="<?= e($sa['email'] !== '' ? $sa['email'] : ($_POST['email'] ?? '')) ?>" autocomplete="off">
            </label>
            <label class="acesso-campo">Como o técnico pode te encontrar?
                <input type="text" name="sa_contato" maxlength="120" value="<?= e($sa['contato']) ?>" placeholder="Sala, turma, telefone ou outro e-mail" autocomplete="off">
            </label>
            <label class="acesso-campo"><span data-acesso-detalhes>Detalhes (opcional)</span>
                <textarea name="sa_detalhes" rows="3" maxlength="300"><?= e($sa['detalhes']) ?></textarea>
            </label>

            <?php if ($erroAcesso): ?><p class="login-erro" role="alert"><?= e($erroAcesso) ?></p><?php endif; ?>

            <footer class="modal-rodape">
                <button type="button" class="btn-secundario" data-fechar>Cancelar</button>
                <button type="submit" class="btn-primario">Enviar pedido</button>
            </footer>
        </form>
    </div>
</dialog>

<script src="js/fixos.js" defer></script>
<script src="js/login.js" defer></script>
</body>
</html>