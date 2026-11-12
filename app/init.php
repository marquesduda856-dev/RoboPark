<?php
if (defined('APP_INIT')) return;
define('APP_INIT', true);

define('APP_DEBUG', (getenv('APP_ENV') ?: 'development') !== 'production');
date_default_timezone_set('America/Sao_Paulo');
mb_internal_encoding('UTF-8');

error_reporting(E_ALL);
ini_set('display_errors', APP_DEBUG ? '1' : '0');

if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 0,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

require_once __DIR__ . '/banco/database.php';
require_once __DIR__ . '/banco/crud.php';

function e(?string $texto): string {
    return htmlspecialchars($texto ?? '', ENT_QUOTES, 'UTF-8');
}

function usuarioLogado(): bool {
    return isset($_SESSION['perfil']);
}

function perfilAtual(): string {
    return $_SESSION['perfil'] ?? '';
}

function ehGestor(): bool {
    return in_array(perfilAtual(), ['Professor', 'Técnico'], true);
}

function ehTecnico(): bool {
    return perfilAtual() === 'Técnico';
}

function exigirLogin(): void {
    if (!usuarioLogado()) {
        header('Location: login.php');
        exit;
    }
}

function exigirGestor(): void {
    exigirLogin();
    if (!ehGestor()) {
        http_response_code(403);
        exit('Acesso restrito a professores e técnicos.');
    }
}

function usuarioNome(): string {
    return $_SESSION['nome'] ?? 'Visitante';
}

function usuarioFoto(): string {
    $foto = $_SESSION['foto'] ?? '';
    return ($foto !== '' && is_file(__DIR__ . '/' . $foto)) ? $foto : '';
}

function avatarHtml(string $classe = 'avatar'): string {
    $foto = usuarioFoto();
    if ($foto !== '') {
        return '<img class="' . e($classe) . '" src="' . e($foto) . '" alt="">';
    }
    return '<span class="' . e($classe) . '" aria-hidden="true">'
         . e(mb_strtoupper(mb_substr(usuarioNome(), 0, 1))) . '</span>';
}

function csrfToken(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
    return $_SESSION['csrf'];
}

function csrfValido(?string $token): bool {
    return is_string($token) && isset($_SESSION['csrf']) && hash_equals($_SESSION['csrf'], $token);
}

function avisar(string $mensagem, bool $erro = false): void {
    $_SESSION['aviso'] = ['msg' => $mensagem, 'erro' => $erro];
}

function pegarAviso(): ?array {
    $aviso = $_SESSION['aviso'] ?? null;
    unset($_SESSION['aviso']);
    return $aviso;
}

if (!function_exists('podeAgendar')) {
    function podeAgendar(): bool {
        return usuarioLogado() && in_array(perfilAtual(), ['Professor', 'Técnico'], true);
    }
}

if (!function_exists('podeVerEquipamentos')) {
    function podeVerEquipamentos(): bool {
        return usuarioLogado() && in_array(perfilAtual(), ['Professor', 'Técnico'], true);
    }
}

if (!function_exists('podeVerMeusAgendamentos')) {
    function podeVerMeusAgendamentos(): bool {
        return usuarioLogado() && in_array(perfilAtual(), ['Professor', 'Técnico'], true);
    }
}

if (!function_exists('usuarioId')) {
    function usuarioId(): string {
        return strtolower($_SESSION['email'] ?? '');
    }
}

if (!function_exists('exigirPermissao')) {
    function exigirPermissao(bool|string|array|callable|null $regra = null): void {
        exigirLogin();

        $normalizar = fn (string $t): string => strtolower(strtr($t, ['é' => 'e', 'É' => 'E', 'á' => 'a', 'Á' => 'A']));
        $perfil = $normalizar(perfilAtual());

        if (is_bool($regra)) {
            $ok = $regra;
        } elseif (is_array($regra)) {
            $ok = in_array($perfil, array_map($normalizar, $regra), true);
        } elseif (is_string($regra) && is_callable($regra)) {
            $ok = (bool) $regra();
        } elseif (is_callable($regra)) {
            $ok = (bool) $regra();
        } elseif (is_string($regra) && in_array($normalizar($regra), ['aluno', 'professor', 'tecnico', 'visitante'], true)) {
            $ok = $perfil === $normalizar($regra);
        } elseif (is_string($regra) && $normalizar($regra) === 'gestor') {
            $ok = ehGestor();
        } else {
            $ok = $perfil !== 'visitante';
        }

        if (!$ok) {
            avisar('Você não tem permissão para acessar essa página.', true);
            header('Location: home.php');
            exit;
        }
    }
}