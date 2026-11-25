<?php
/* perfil_salvar.php - salva o Editar perfil (nome, e-mail, foto e turma do aluno). */

require __DIR__ . '/init.php';
require __DIR__ . '/logica/usuarios.php';   // garantirTurma(), atualizarPerfilProprio()
exigirLogin();

const FOTO_PASTA = 'uploads/avatars';   // só para apagar fotos antigas que ficaram em disco (as novas vão para o banco)
const FOTO_MAX   = 2 * 1024 * 1024;   // 2 MB

$voltar = $_POST['voltar'] ?? 'home.php';
if (!preg_match('/^[A-Za-z0-9_-]+\.php$/', $voltar)) {
    $voltar = 'home.php';
}

function terminar(string $destino, string $mensagem, bool $erro = false): void {
    avisar($mensagem, $erro);
    header('Location: ' . $destino);
    exit;
}

// apaga do disco uma foto antiga (só dentro de uploads/avatars)
function apagarArquivoDeFoto(string $foto): void {
    if ($foto !== '' && str_starts_with($foto, FOTO_PASTA . '/') && !str_contains($foto, '..')) {
        $caminho = __DIR__ . '/' . $foto;
        if (is_file($caminho)) {
            @unlink($caminho);
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrfValido($_POST['csrf'] ?? null)) {
    terminar($voltar, 'Não deu pra salvar. Recarregue a página e tente de novo.', true);
}
$uid = (int)($_SESSION['uid'] ?? 0);
if (perfilAtual() === 'Visitante' || $uid <= 0) {
    terminar($voltar, 'Visitantes não têm perfil para editar. Entre com uma conta.', true);
}

/* conta atual (do banco) */
try {
    $conta = usuarioPorId($uid);
} catch (Throwable $e) {
    error_log('LabSchedule perfil: ' . $e->getMessage());
    terminar($voltar, 'O banco de dados está fora do ar agora. Tente de novo em instantes.', true);
}
if (!$conta) {
    terminar('login.php', 'Sua conta não existe mais.', true);
}

/* nome, e-mail e turma */
$nome = trim(preg_replace('/\s+/u', ' ', $_POST['nome'] ?? ''));
if (mb_strlen($nome) < 2 || mb_strlen($nome) > 60) {
    terminar($voltar, 'O nome precisa ter entre 2 e 60 caracteres.', true);
}

$email = mb_strtolower(trim($_POST['email'] ?? ''));
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 120) {
    terminar($voltar, 'Informe um endereço de e-mail válido.', true);
}
try {
    if ($email !== mb_strtolower($conta['email']) && emailDeOutraConta($email, $uid)) {
        terminar($voltar, 'Esse e-mail já está em uso por outra conta.', true);
    }
} catch (Throwable $e) {
    error_log('LabSchedule perfil/email: ' . $e->getMessage());
    terminar($voltar, 'Não consegui conferir o e-mail agora. Tente de novo em instantes.', true);
}

$turma = (string)($_SESSION['turma'] ?? '');
$turmaNova = null;   // linha da tabela turmas, só quando o aluno trocou de turma
if (perfilAtual() === 'Aluno' && isset($_POST['curso'], $_POST['semestre'], $_POST['periodo'])) {
    $codigo = montarCodigoTurma((int)$_POST['semestre'], (string)$_POST['periodo'], (string)$_POST['curso']);
    if (!$codigo) {
        terminar($voltar, 'Escolha o curso, o semestre e o período da sua turma.', true);
    }
    if (strcasecmp($codigo, $turma) !== 0) {
        try {
            $turmaNova = garantirTurma($codigo);
        } catch (Throwable $e) {
            error_log('LabSchedule perfil/turma: ' . $e->getMessage());
        }
        if (!$turmaNova) {
            terminar($voltar, 'Não consegui salvar a nova turma agora. Tente de novo em instantes.', true);
        }
        $turma = $turmaNova['codigo_turma'];
    }
}

/* foto */
$arquivo = $_FILES['foto'] ?? null;
$extensao = null;
if ($arquivo && $arquivo['error'] !== UPLOAD_ERR_NO_FILE) {
    if ($arquivo['error'] !== UPLOAD_ERR_OK) {
        $limite = in_array($arquivo['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true);
        terminar($voltar, $limite ? 'A foto é grande demais (máximo 2 MB).' : 'Não consegui receber a foto. Tente de novo.', true);
    }
    if ($arquivo['size'] > FOTO_MAX) {
        terminar($voltar, 'A foto é grande demais (máximo 2 MB).', true);
    }
    $info = @getimagesize($arquivo['tmp_name']);
    $extensao = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$info['mime'] ?? ''] ?? null;
    if (!$extensao) {
        terminar($voltar, 'Use uma imagem JPG, PNG ou WEBP.', true);
    }
}

$fotoAntiga = (string)($conta['foto_perfil'] ?? '');
$campos = ['nome' => $nome, 'email' => $email];
if ($turmaNova) {
    $campos['turma_id'] = (int)$turmaNova['id'];
}

$foto = null;   // null = não mexe; false = remove; ['dados', 'tipo'] = foto nova
if ($extensao) {
    $bytes = file_get_contents($arquivo['tmp_name']);
    if ($bytes === false || $bytes === '') {
        terminar($voltar, 'Não consegui ler a foto. Tente de novo.', true);
    }
    $foto = ['dados' => $bytes, 'tipo' => $info['mime']];
} elseif (!empty($_POST['remover_foto'])) {
    $foto = false;
}

/* grava no banco */
try {
    $fotoSalva = atualizarPerfilProprio($uid, $campos, $conta['email'], $foto);
} catch (Throwable $e) {
    if ($e instanceof PDOException && $e->getCode() === '23000') {
        terminar($voltar, 'Esse e-mail já está em uso por outra conta.', true);
    }
    error_log('LabSchedule perfil: ' . $e->getMessage());
    terminar($voltar, 'Não consegui salvar o perfil agora. Tente de novo em instantes.', true);
}

// foto antiga que estava em disco (de antes da foto ir para o banco) sai de lá
if ($fotoSalva !== null) {
    apagarArquivoDeFoto($fotoAntiga);
}

if ($turmaNova) {
    notificar($uid, 'conta', 'Turma atualizada', 'Sua turma agora é ' . $turma . '. Você passa a receber os avisos das aulas dessa turma.');
}

// sessão igual ao banco (o init.php também refaz isso a cada página)
$_SESSION['nome']  = $nome;
$_SESSION['email'] = $email;
$_SESSION['turma'] = $turma;
if ($fotoSalva !== null) {
    $_SESSION['foto'] = $fotoSalva;
}

terminar($voltar, 'Perfil atualizado.');
