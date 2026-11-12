<?php
require_once __DIR__ . '/init.php';
require_once __DIR__ . '/reservas.php';

function pdoUsuarios(): PDO
{
    $pdo = bancoReservas();
    if (!$pdo) throw new RuntimeException('banco indisponível');
    return $pdo;
}

function limparTexto(string $texto): string
{
    return trim((string)preg_replace('/\s+/u', ' ', $texto));
}

function usuarioPorEmail(string $email): ?array
{
    $pdo = pdoUsuarios();
    $u = read($pdo, 'usuarios', 'email = ?', [mb_strtolower(trim($email))]);
    if (!$u) return null;
    $turma = $u['turma_id'] ? read($pdo, 'turmas', 'id = ?', [$u['turma_id']]) : false;
    $u['turma'] = $turma ? $turma['codigo_turma'] : '';
    return $u;
}

function usuarioPorMatricula(string $matricula): ?array
{
    $u = read(pdoUsuarios(), 'usuarios', 'matricula = ?', [trim($matricula)]);
    return $u ?: null;
}

function turmaPorCodigo(string $codigo): ?array
{
    $t = read(pdoUsuarios(), 'turmas', 'codigo_turma = ?', [limparTexto($codigo)]);
    return $t ?: null;
}

function listarTurmas(): array
{
    $lista = readAll(pdoUsuarios(), 'turmas');
    usort($lista, fn ($a, $b) => strcasecmp($a['codigo_turma'], $b['codigo_turma']));
    return $lista;
}

function criarUsuario(array $dados): int
{
    return (int)create(pdoUsuarios(), 'usuarios', [
        'nome'       => $dados['nome'],
        'email'      => mb_strtolower(trim($dados['email'])),
        'senha_hash' => password_hash($dados['senha'], PASSWORD_DEFAULT),
        'perfil'     => $dados['perfil'],
        'matricula'  => ($dados['matricula'] ?? '') !== '' ? trim($dados['matricula']) : null,
        'turma_id'   => $dados['turma_id'] ?? null,
    ]);
}

function atualizarUsuario(int $id, array $campos): int
{
    return update(pdoUsuarios(), 'usuarios', $campos, 'id = ?', [$id]);
}


function tokenAcessoValido(string $perfil, string $token): bool
{
    $token = strtoupper(trim($token));
    if ($token === '') return false;
    $linha = read(pdoUsuarios(), 'tokens_acesso', 'perfil = ?', [$perfil]);
    return $linha && password_verify($token, $linha['token_hash']);
}


const REDEFINICAO_VALIDADE_MIN = 30;
const REDEFINICAO_MAX_POR_HORA = 3;

function mostrarLinkRedefinicaoNaTela(): bool
{
    return (getenv('APP_ENV') ?: 'development') !== 'production';
}

function criarRedefinicaoSenha(string $email): ?array
{
    $u = usuarioPorEmail($email);
    if (!$u) return null;

    $pdo = pdoUsuarios();
    $recentes = $pdo->prepare('SELECT COUNT(*) FROM redefinicoes_senha WHERE usuario_id = ? AND criado_em > (NOW() - INTERVAL 1 HOUR)');
    $recentes->execute([$u['id']]);
    if ((int)$recentes->fetchColumn() >= REDEFINICAO_MAX_POR_HORA) return null;

    $pdo->prepare('DELETE FROM redefinicoes_senha WHERE usuario_id = ? AND usado_em IS NULL')->execute([$u['id']]);

    $token = bin2hex(random_bytes(32));
    $pdo->prepare('INSERT INTO redefinicoes_senha (usuario_id, token_hash, expira_em) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL ' . REDEFINICAO_VALIDADE_MIN . ' MINUTE))')
        ->execute([$u['id'], hash('sha256', $token)]);

    return ['token' => $token, 'usuario' => $u];
}

function redefinicaoPorToken(string $token): ?array
{
    if (!preg_match('/^[a-f0-9]{64}$/', $token)) return null;
    $st = pdoUsuarios()->prepare('SELECT r.id, r.usuario_id, u.nome, u.email FROM redefinicoes_senha r
        JOIN usuarios u ON u.id = r.usuario_id
        WHERE r.token_hash = ? AND r.usado_em IS NULL AND r.expira_em > NOW()');
    $st->execute([hash('sha256', $token)]);
    return $st->fetch() ?: null;
}

function concluirRedefinicaoSenha(array $redefinicao, string $novaSenha): void
{
    $pdo = pdoUsuarios();
    $pdo->beginTransaction();
    try {
        $pdo->prepare('UPDATE usuarios SET senha_hash = ? WHERE id = ?')
            ->execute([password_hash($novaSenha, PASSWORD_DEFAULT), $redefinicao['usuario_id']]);
        $pdo->prepare('DELETE FROM redefinicoes_senha WHERE usuario_id = ?')->execute([$redefinicao['usuario_id']]);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

function urlBaseApp(): string
{
    $fixa = getenv('APP_URL');
    if ($fixa) return rtrim($fixa, '/');
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
          || strtolower($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    $host = preg_match('/^[A-Za-z0-9.\-]+(:\d+)?$/', $_SERVER['HTTP_HOST'] ?? '') ? $_SERVER['HTTP_HOST'] : 'localhost';
    $pasta = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    return ($https ? 'https' : 'http') . '://' . $host . $pasta;
}

function enviarEmailRedefinicao(string $para, string $nome, string $link): bool
{
    $de = getenv('MAIL_FROM') ?: 'no-reply@labschedule.local';
    $assunto = '=?UTF-8?B?' . base64_encode('LabSchedule — redefinir sua senha') . '?=';
    $corpo = "Olá, $nome!\r\n\r\n"
           . "Recebemos um pedido para redefinir a senha da sua conta no LabSchedule.\r\n"
           . "Para escolher uma nova senha, abra o link abaixo (vale por " . REDEFINICAO_VALIDADE_MIN . " minutos e só pode ser usado uma vez):\r\n\r\n"
           . "$link\r\n\r\n"
           . "Se não foi você, ignore esta mensagem: sua senha continua a mesma.\r\n";
    $cabecalhos = "From: LabSchedule <$de>\r\nMIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit";
    return @mail($para, $assunto, $corpo, $cabecalhos);
}
