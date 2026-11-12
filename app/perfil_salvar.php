<?php
require __DIR__ . '/init.php';
exigirLogin();

const FOTO_PASTA = 'uploads/avatars';
const FOTO_MAX   = 2 * 1024 * 1024;

$voltar = $_POST['voltar'] ?? 'home.php';
if (!preg_match('/^[A-Za-z0-9_-]+\.php$/', $voltar)) {
    $voltar = 'home.php';
}

function terminar(string $destino, string $mensagem, bool $erro = false): void {
    avisar($mensagem, $erro);
    header('Location: ' . $destino);
    exit;
}

function apagarFotoAtual(): void {
    $foto = $_SESSION['foto'] ?? '';
    if ($foto !== '' && str_starts_with($foto, FOTO_PASTA . '/')) {
        $caminho = __DIR__ . '/' . $foto;
        if (is_file($caminho)) {
            @unlink($caminho);
        }
    }
    $_SESSION['foto'] = '';
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrfValido($_POST['csrf'] ?? null)) {
    terminar($voltar, 'Não deu pra salvar. Recarregue a página e tente de novo.', true);
}
if (perfilAtual() === 'Visitante') {
    terminar($voltar, 'Visitantes não têm perfil para editar. Entre com uma conta.', true);
}

$nome = trim(preg_replace('/\s+/u', ' ', $_POST['nome'] ?? ''));
if (mb_strlen($nome) < 2 || mb_strlen($nome) > 60) {
    terminar($voltar, 'O nome precisa ter entre 2 e 60 caracteres.', true);
}

$email = trim($_POST['email'] ?? '');
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    terminar($voltar, 'Informe um endereço de e-mail válido.', true);
}

$turma = $_SESSION['turma'] ?? '';
if (perfilAtual() === 'Aluno') {
    $turma = trim(preg_replace('/\s+/u', ' ', $_POST['turma'] ?? ''));
    if ($turma === '' || mb_strlen($turma) > 20) {
        terminar($voltar, 'Informe a turma (até 20 caracteres).', true);
    }
}

$novaFoto = null;
$arquivo  = $_FILES['foto'] ?? null;

if ($arquivo && $arquivo['error'] !== UPLOAD_ERR_NO_FILE) {
    if ($arquivo['error'] !== UPLOAD_ERR_OK) {
        $limite = in_array($arquivo['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true);
        terminar($voltar, $limite ? 'A foto é grande demais (máximo 2 MB).' : 'Não consegui receber a foto. Tente de novo.', true);
    }
    if ($arquivo['size'] > FOTO_MAX) {
        terminar($voltar, 'A foto é grande demais (máximo 2 MB).', true);
    }
    $info = @getimagesize($arquivo['tmp_name']);
    $ext  = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$info['mime'] ?? ''] ?? null;
    if (!$ext) {
        terminar($voltar, 'Use uma imagem JPG, PNG ou WEBP.', true);
    }
    $novaFoto = [$arquivo['tmp_name'], $ext];
}

if ($novaFoto) {
    $pasta = __DIR__ . '/' . FOTO_PASTA;
    if (!is_dir($pasta) && !mkdir($pasta, 0755, true)) {
        terminar($voltar, 'Não consegui criar a pasta das fotos.', true);
    }
    $arquivoFinal = bin2hex(random_bytes(12)) . '.' . $novaFoto[1];
    if (!move_uploaded_file($novaFoto[0], $pasta . '/' . $arquivoFinal)) {
        terminar($voltar, 'Não consegui salvar a foto. Tente de novo.', true);
    }
    apagarFotoAtual();
    $_SESSION['foto'] = FOTO_PASTA . '/' . $arquivoFinal;
} elseif (!empty($_POST['remover_foto'])) {
    apagarFotoAtual();
}

$_SESSION['nome']  = $nome;
$_SESSION['email'] = $email;
$_SESSION['turma'] = $turma;

terminar($voltar, 'Perfil atualizado.');