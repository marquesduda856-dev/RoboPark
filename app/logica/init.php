<?php
/* init.php - sessão, permissões, CSRF e funções usadas por todas as páginas. */

if (defined('APP_INIT')) return;   // evita rodar duas vezes se for incluído de novo
define('APP_INIT', true);

/* configuração geral */
define('APP_DEBUG', (getenv('APP_ENV') ?: 'development') !== 'production');
date_default_timezone_set('America/Sao_Paulo');
mb_internal_encoding('UTF-8');

error_reporting(E_ALL);
ini_set('display_errors', APP_DEBUG ? '1' : '0');

/* uma sessão por aba */
define('TAB_ID', (function (): string {
    if (PHP_SAPI === 'cli') return '';
    $t = (string)($_GET['t'] ?? $_POST['t'] ?? '');
    if (preg_match('/^[a-z0-9]{8,32}$/', $t)) return $t;

    $destino = $_SERVER['HTTP_SEC_FETCH_DEST'] ?? '';
    $ehNavegacao = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET'
        && ($destino === 'document' || ($destino === '' && str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'text/html')
                                         && empty($_SERVER['HTTP_X_REQUESTED_WITH'])));
    if ($ehNavegacao) {
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: no-store');
        echo '<!doctype html><meta charset="utf-8"><title>Carregando…</title>'
           . '<script>(function(){var k="labschedule_tab",t=null;try{t=sessionStorage.getItem(k)}catch(e){}'
           . 'if(!t||!/^[a-z0-9]{8,32}$/.test(t)){var a=new Uint8Array(8);(window.crypto||window.msCrypto).getRandomValues(a);'
           . 't="";for(var i=0;i<a.length;i++)t+=("0"+a[i].toString(16)).slice(-2);try{sessionStorage.setItem(k,t)}catch(e){}}'
           . 'var u=new URL(location.href);u.searchParams.set("t",t);location.replace(u.toString())})()</script>'
           . '<noscript>Ative o JavaScript para usar o LabSchedule.</noscript>';
        exit;
    }
    return '';   // sem código (requisição que não é de página): usa a sessão padrão
})());

if (TAB_ID !== '' && session_status() === PHP_SESSION_NONE) {
    session_name('LS' . TAB_ID);

    // redirecionamentos (header Location) levam o código da aba junto
    header_register_callback(function () {
        foreach (headers_list() as $h) {
            if (stripos($h, 'Location:') !== 0) continue;
            $loc = trim(substr($h, 9));
            if ($loc === '' || preg_match('~^([a-z][a-z0-9+.-]*:|//)~i', $loc) || preg_match('/[?&]t=/', $loc)) continue;
            $frag = '';
            if (($i = strpos($loc, '#')) !== false) { $frag = substr($loc, $i); $loc = substr($loc, 0, $i); }
            $loc .= (str_contains($loc, '?') ? '&' : '?') . 't=' . TAB_ID . $frag;
            header_remove('Location');
            header('Location: ' . $loc, true, http_response_code() ?: 302);
            break;
        }
    });

    // links, formulários e fotos do HTML levam o código da aba (só em respostas HTML)
    ob_start(function (string $html) {
        foreach (headers_list() as $h) {
            if (stripos($h, 'Content-Type:') === 0 && stripos($h, 'text/html') === false) return $html;
        }
        if ($html === '') return $html;
        $t = TAB_ID;
        $html = preg_replace_callback(
            '~\b(href|action|src)=(["\'])((?!https?:|//|\#|mailto:|tel:|javascript:|data:)[^"\']*?\.php(?:\?[^"\'\#]*)?)(\#[^"\']*)?\2~i',
            function ($m) use ($t) {
                $url = $m[3];
                if (preg_match('/[?&;](amp;)?t=/', $url)) return $m[0];
                $url .= (str_contains($url, '?') ? '&amp;' : '?') . 't=' . $t;
                return $m[1] . '=' . $m[2] . $url . ($m[4] ?? '') . $m[2];
            }, $html) ?? $html;
        $html = preg_replace_callback('~<form\b[^>]*>~i', function ($m) use ($t) {
            if (preg_match('~method\s*=\s*["\']?dialog~i', $m[0])) return $m[0];
            return $m[0] . '<input type="hidden" name="t" value="' . $t . '">';
        }, $html) ?? $html;
        return $html;
    });
}

/* sessão */
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 0,          // cookie de sessão: some ao fechar o navegador
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

/* banco de dados */
require_once __DIR__ . '/../banco/database.php';   // database(): conexão PDO
require_once __DIR__ . '/../banco/crud.php';       // create(), read(), readAll(), update(), delete()

/* funções de ajuda */

// escapa texto para imprimir no HTML com segurança
function e(?string $texto): string {
    return htmlspecialchars($texto ?? '', ENT_QUOTES, 'UTF-8');
}

// "Maria da Silva" -> "M. D. S." (mantém Prof., Profa., Téc.); visitantes veem assim
function nomeAbreviado(string $nome): string
{
    $partes = preg_split('/\s+/', trim($nome));
    $titulo = in_array($partes[0], ['Prof.', 'Profa.', 'Téc.'], true) ? array_shift($partes) : '';
    $iniciais = array_map(fn ($p) => mb_strtoupper(mb_substr($p, 0, 1)) . '.', $partes);
    return trim($titulo . ' ' . implode(' ', $iniciais));
}

// há alguém na sessão? (inclui o visitante)
function usuarioLogado(): bool {
    return isset($_SESSION['perfil']);
}

// 'Aluno', 'Professor', 'Técnico', 'Visitante' ou ''
function perfilAtual(): string {
    return $_SESSION['perfil'] ?? '';
}

// Professor e técnico podem cancelar, liberar e resolver divergências
function ehGestor(): bool {
    return in_array(perfilAtual(), ['Professor', 'Técnico'], true);
}

// só o técnico altera o status dos equipamentos (manutenção)
function ehTecnico(): bool {
    return perfilAtual() === 'Técnico';
}

function exigirLogin(): void {
    if (!usuarioLogado()) {
        header('Location: login.php');
        exit;
    }
}

// só professor/técnico; os demais veem uma mensagem de acesso restrito
function exigirGestor(): void {
    exigirLogin();
    if (!ehGestor()) {
        http_response_code(403);
        exit('Acesso restrito a professores e técnicos.');
    }
}

/* dados do usuário na sessão */

function usuarioNome(): string {
    return $_SESSION['nome'] ?? 'Visitante';
}

// caminho da foto de perfil (relativo a app/) ou '' se não houver
function usuarioFoto(): string {
    $foto = $_SESSION['foto'] ?? '';
    if ($foto !== '' && str_starts_with($foto, 'foto.php?')) {               // foto guardada no banco (veja foto.php)
        require_once __DIR__ . '/fotos_semente.php';
        return garantirFotoNoBanco((int)($_SESSION['uid'] ?? 0)) ? $foto : '';   // sem imagem no banco: mostra a inicial, não a imagem quebrada
    }
    return ($foto !== '' && is_file(dirname(__DIR__) . '/' . $foto)) ? $foto : '';
}

// avatar
function avatarHtml(string $classe = 'avatar'): string {
    $foto = usuarioFoto();
    if ($foto !== '') {
        return '<img class="' . e($classe) . '" src="' . e($foto) . '" alt="" data-inicial="' . e(mb_strtoupper(mb_substr(usuarioNome(), 0, 1))) . '">';
    }
    return '<span class="' . e($classe) . '" aria-hidden="true">'
         . e(mb_strtoupper(mb_substr(usuarioNome(), 0, 1))) . '</span>';
}

/* proteção de formulários (CSRF) */

function csrfToken(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
    return $_SESSION['csrf'];
}

function csrfValido(?string $token): bool {
    return is_string($token) && isset($_SESSION['csrf']) && hash_equals($_SESSION['csrf'], $token);
}

/* avisos de uma vez só */

function avisar(string $mensagem, bool $erro = false): void {
    $_SESSION['aviso'] = ['msg' => $mensagem, 'erro' => $erro];
}

function pegarAviso(): ?array {
    $aviso = $_SESSION['aviso'] ?? null;
    unset($_SESSION['aviso']);
    return $aviso;
}

/* permissões por perfil */

// Agendar (botões "+ Novo agendamento", "+ Disponível", "Agendar" e as ações de reserva):
if (!function_exists('podeAgendar')) {
    function podeAgendar(): bool {
        return usuarioLogado() && in_array(perfilAtual(), ['Professor', 'Técnico'], true);
    }
}

// página Equip (o visitante só consulta o status real; quem age nela são Professor e Técnico)
if (!function_exists('podeVerEquipamentos')) {
    function podeVerEquipamentos(): bool {
        return usuarioLogado() && in_array(perfilAtual(), ['Professor', 'Técnico', 'Visitante'], true);
    }
}

// página Meus agendamentos (e o item do menu)
if (!function_exists('podeVerMeusAgendamentos')) {
    function podeVerMeusAgendamentos(): bool {
        return usuarioLogado() && in_array(perfilAtual(), ['Professor', 'Técnico'], true);
    }
}

/* usadas por agenda.php e meus_agendamentos.php */

// identificador de quem está logado
if (!function_exists('usuarioId')) {
    function usuarioId(): string {
        return strtolower($_SESSION['email'] ?? '');
    }
}

if (!function_exists('exigirPermissao')) {
    function exigirPermissao(bool|string|array|callable|null $regra = null): void {
        exigirLogin();

        $normalizar = fn (string $t): string => strtolower(strtr($t, ['é' => 'e', 'É' => 'E', 'á' => 'a', 'Á' => 'A']));
        $perfil = $normalizar(perfilAtual());   // aluno, professor, tecnico, visitante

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
            $ok = $perfil !== 'visitante';   // sem regra específica: basta ter conta
        }

        if (!$ok) {
            avisar('Você não tem permissão para acessar essa página.', true);
            header('Location: home.php');
            exit;
        }
    }
}


/* conta suspensa (termos, item 11): só o sino e a página de explicação */

// a sessão atual é de uma conta suspensa?
function contaSuspensa(): bool {
    return !empty($_SESSION['suspensa']);
}

// qualquer página fora da lista abaixo leva a conta suspensa para conta_suspensa.php
function restringirContaSuspensa(): void
{
    $pagina = basename($_SERVER['SCRIPT_NAME'] ?? '');
    if (in_array($pagina, ['conta_suspensa.php', 'notificacoes.php', 'logout.php', 'login.php', 'disponibilidade.php'], true)) return;

    if (in_array($pagina, ['busca.php'], true)) {   // chamadas em segundo plano: respondem 403 em vez de redirecionar
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['erro' => 'conta_suspensa']);
        exit;
    }
    header('Location: conta_suspensa.php');
    exit;
}

// fim do prazo da suspensão: devolve o acesso e avisa a pessoa
function liberarSuspensaoVencida(int $uid): bool
{
    try {
        $pdo = database();
        $st = $pdo->prepare('UPDATE usuarios SET suspensa_em = NULL, suspensao_motivo = NULL, suspensa_por = NULL, suspensa_ate = NULL,
                suspensao_resposta = NULL, suspensao_resposta_em = NULL
            WHERE id = ? AND suspensa_em IS NOT NULL AND suspensa_ate IS NOT NULL AND suspensa_ate <= ?');
        $st->execute([$uid, date('Y-m-d H:i:s')]);
        if ($st->rowCount() !== 1) return false;

        $pdo->prepare('INSERT IGNORE INTO notificacoes (usuario_id, tipo, titulo, mensagem, link, chave) VALUES (?,?,?,?,?,?)')
            ->execute([$uid, 'conta', 'Suspensão encerrada',
                'O prazo da sua suspensão terminou e você já pode usar o LabSchedule normalmente. Lembre-se: a reincidência leva a uma suspensão mais longa e, depois, à exclusão da conta.',
                'home.php', 'suspensao-fim:' . $uid . ':' . time()]);
        return true;
    } catch (Throwable $e) {
        error_log('LabSchedule suspensão vencida: ' . $e->getMessage());
        return false;
    }
}

/* a conta da sessão ainda existe? */

function validarSessaoNoBanco(): void
{
    $uid = (int)($_SESSION['uid'] ?? 0);
    if ($uid <= 0 || ($_SESSION['banco_falhou_ate'] ?? 0) > time()) return;

    try {
        $st = database()->prepare('SELECT u.nome, u.email, u.perfil, u.foto_perfil, u.suspensa_em, u.suspensa_ate, COALESCE(t.codigo_turma, \'\') AS turma
            FROM usuarios u LEFT JOIN turmas t ON t.id = u.turma_id WHERE u.id = ?');
        $st->execute([$uid]);
        $conta = $st->fetch();
    } catch (Throwable $e) {
        error_log('LabSchedule sessão: ' . $e->getMessage());
        return;
    }

    if ($conta && !empty($conta['suspensa_em']) && !empty($conta['suspensa_ate']) && strtotime($conta['suspensa_ate']) <= time()) {
        if (liberarSuspensaoVencida($uid)) $conta['suspensa_em'] = null;   // o prazo acabou: o acesso volta sozinho
    }

    if ($conta && $conta['perfil'] === ($_SESSION['perfil'] ?? '')) {
        $_SESSION['nome']  = $conta['nome'];
        $_SESSION['email'] = $conta['email'];
        $_SESSION['turma'] = $conta['turma'];
        $_SESSION['foto']  = (string)($conta['foto_perfil'] ?? '');
        $_SESSION['suspensa'] = !empty($conta['suspensa_em']);
        if ($_SESSION['suspensa']) restringirContaSuspensa();
        return;
    }

    // conta excluída ou com outro perfil: encerra a sessão
    $_SESSION = [];
    session_regenerate_id(true);
    $pagina = basename($_SERVER['SCRIPT_NAME'] ?? '');
    if (in_array($pagina, ['notificacoes.php', 'busca.php'], true)) {   // chamadas em segundo plano: respondem 401 em vez de redirecionar
        http_response_code(401);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['erro' => 'sessao_encerrada']);
        exit;
    }
    avisar('Sua conta não existe mais ou foi alterada. Entre de novo.', true);
    if ($pagina !== 'login.php') {
        header('Location: login.php');
        exit;
    }
}
validarSessaoNoBanco();
