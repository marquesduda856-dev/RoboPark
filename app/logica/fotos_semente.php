<?php
/* fotos_semente.php - fotos de origem dos técnicos fixos (banco/fotos_tecnicos/ ou img/tecnicos/).
   Quando o projeto é copiado entre computadores, a conta aponta para 'foto.php?id=…', mas a imagem (tabela usuario_fotos)
   fica só no banco de quem a gravou; e bancos antigos podem ter a conta sem foto nenhuma. Aqui a foto de origem é achada
   pelo e-mail da conta, restaurada no banco e, se nem isso for possível, entregue direto do arquivo. */

require_once __DIR__ . '/../banco/seed.php';

const FOTO_TIPOS_SEMENTE = ['webp' => 'image/webp', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg'];

// caminho do arquivo da foto de origem de uma conta (pelo e-mail) ou null
function fotoSementeArquivoPorEmail(string $email): ?string
{
    static $cache = [];
    $email = mb_strtolower(trim($email));
    if ($email === '') return null;
    if (array_key_exists($email, $cache)) return $cache[$email];

    $pastas = [__DIR__ . '/../banco/fotos_tecnicos/', __DIR__ . '/../img/tecnicos/'];
    foreach (seedDados()['usuarios'] as $conta) {
        if (mb_strtolower((string)$conta[1]) !== $email || (string)$conta[6] === '') continue;
        foreach ($pastas as $pasta) {
            $arquivo = $pasta . basename((string)$conta[6]);
            $ext = strtolower(pathinfo($arquivo, PATHINFO_EXTENSION));
            if (is_file($arquivo) && isset(FOTO_TIPOS_SEMENTE[$ext])) return $cache[$email] = $arquivo;
        }
    }
    return $cache[$email] = null;
}

// ['tipo' => ..., 'dados' => ...] da foto de origem de um usuário (pelo id) ou null
function fotoSementeDoUsuario(int $uid): ?array
{
    if ($uid <= 0) return null;
    try {
        $st = database()->prepare('SELECT email FROM usuarios WHERE id = ?');
        $st->execute([$uid]);
        $arquivo = fotoSementeArquivoPorEmail((string)$st->fetchColumn());
    } catch (Throwable $e) {
        error_log('LabSchedule foto-semente (conta): ' . $e->getMessage());
        return null;
    }
    if ($arquivo === null) return null;
    $dados = @file_get_contents($arquivo);
    if ($dados === false || $dados === '') return null;
    return ['tipo' => FOTO_TIPOS_SEMENTE[strtolower(pathinfo($arquivo, PATHINFO_EXTENSION))], 'dados' => $dados];
}

// true se o usuário tem foto no banco (restaurando a foto-semente, se for técnico com foto de origem)
function garantirFotoNoBanco(int $uid): bool
{
    static $cache = [];
    if ($uid <= 0) return false;
    if (isset($cache[$uid])) return $cache[$uid];

    try {
        $pdo = database();
        $tem = $pdo->prepare('SELECT COUNT(*) FROM usuario_fotos WHERE usuario_id = ?');
        $tem->execute([$uid]);
        if ((int)$tem->fetchColumn() > 0) return $cache[$uid] = true;

        $foto = fotoSementeDoUsuario($uid);
        if (!$foto) return $cache[$uid] = false;

        $ins = $pdo->prepare('INSERT IGNORE INTO usuario_fotos (usuario_id, tipo, dados) VALUES (?, ?, ?)');
        $ins->bindValue(1, $uid, PDO::PARAM_INT);
        $ins->bindValue(2, $foto['tipo']);
        $ins->bindValue(3, $foto['dados'], PDO::PARAM_LOB);
        $ins->execute();
        $pdo->prepare('UPDATE usuarios SET foto_perfil = ? WHERE id = ?')
            ->execute(['foto.php?id=' . $uid . '&v=' . substr(sha1($foto['dados']), 0, 8), $uid]);
        return $cache[$uid] = true;
    } catch (Throwable $e) {
        error_log('LabSchedule foto-semente: ' . $e->getMessage());
    }
    return $cache[$uid] = false;
}

// endereço da foto de uma conta da lista (linha de usuarios com id, email e foto_perfil) ou '' se não tem
// (conta sem foto registrada mas com foto de origem, como os técnicos fixos, aponta para foto.php, que restaura/entrega a imagem)
function fotoUrlDoUsuario(array $u): string
{
    $atual = (string)($u['foto_perfil'] ?? '');
    if (str_starts_with($atual, 'foto.php?')) return $atual;
    if ($atual !== '' && !str_contains($atual, '..') && is_file(__DIR__ . '/../' . $atual)) return $atual;
    // '' = a pessoa removeu a foto de propósito; NULL ou caminho que não existe mais = nunca teve / ficou quebrado
    if ($atual === '' && array_key_exists('foto_perfil', $u) && $u['foto_perfil'] !== null) return '';
    return fotoSementeArquivoPorEmail((string)($u['email'] ?? '')) !== null ? 'foto.php?id=' . (int)$u['id'] : '';
}
