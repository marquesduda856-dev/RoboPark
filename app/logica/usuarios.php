<?php
/* usuarios.php - contas e turmas: cadastro, login, senha e pedidos de acesso. */

require_once __DIR__ . '/init.php';
require_once __DIR__ . '/reservas_banco.php';   // bancoReservas(): conexão com o banco já migrado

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

// conta pelo e-mail, já com a turma ('turma' = código, ex.: "ADS 3C", ou '')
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

// turma pelo código ("ADS 3C"; maiúsculas/minúsculas não importam)
function turmaPorCodigo(string $codigo): ?array
{
    $t = read(pdoUsuarios(), 'turmas', 'codigo_turma = ?', [limparTexto($codigo)]);
    return $t ?: null;
}

// turma pelo código (ex.: "2MD")
function garantirTurma(string $codigo): ?array
{
    $t = interpretarTurma($codigo);
    if (!$t) return null;
    $linha = turmaPorCodigo($t['codigo']);
    if ($linha) return $linha;
    create(pdoUsuarios(), 'turmas', ['nome_curso' => $t['nome_curso'], 'codigo_turma' => $t['codigo'], 'turno' => $t['turno']]);
    return turmaPorCodigo($t['codigo']);
}

// cria a conta e devolve o id
function criarUsuario(array $dados): int
{
    $id = (int)create(pdoUsuarios(), 'usuarios', [
        'nome'       => $dados['nome'],
        'email'      => mb_strtolower(trim($dados['email'])),
        'senha_hash' => password_hash($dados['senha'], PASSWORD_DEFAULT),
        'perfil'     => $dados['perfil'],
        'matricula'  => ($dados['matricula'] ?? '') !== '' ? trim($dados['matricula']) : null,
        'turma_id'   => $dados['turma_id'] ?? null,
    ]);

    // primeira notificação, de acordo com o tipo de usuário
    $boasVindas = [
        'Aluno'     => 'Veja a Agenda e os Labs para saber onde e quando a sua turma tem aula. O sino 🔔 avisa quando uma aula da sua turma é marcada, cancelada ou está para começar.',
        'Professor' => 'Agende laboratórios pela Agenda e confirme cada agendamento em Meus agendamentos (até 24 h antes do horário). O sino 🔔 avisa sobre confirmações, check-in, divergências e equipamentos.',
        'Técnico'   => 'Acompanhe os pedidos de suporte em Chamados e o status dos equipamentos em Equip. O sino 🔔 avisa quando alguém pede suporte ou marca um equipamento em manutenção.',
    ];
    notificar($id, 'conta', 'Bem-vindo(a) ao LabSchedule!', $boasVindas[$dados['perfil']] ?? 'O sino 🔔 mostra os avisos importantes para você.', 'home.php', 'boas-vindas');
    return $id;
}

// atualiza campos da conta (ex.: ['nome' => ..., 'turma_id' => ..., 'foto_perfil' => ...])
function atualizarUsuario(int $id, array $campos): int
{
    return update(pdoUsuarios(), 'usuarios', $campos, 'id = ?', [$id]);
}

/* troca de senha pelo próprio usuário (alterar_senha.php) */

// chave do aviso "troque a sua senha" do sino
const AVISO_TROCAR_SENHA = 'trocar-senha';

function temAvisoTrocarSenha(int $id): bool
{
    $st = pdoUsuarios()->prepare('SELECT COUNT(*) FROM notificacoes WHERE usuario_id = ? AND chave = ?');
    $st->execute([$id, AVISO_TROCAR_SENHA]);
    return (int)$st->fetchColumn() > 0;
}

function removerAvisoTrocarSenha(int $id): void
{
    pdoUsuarios()->prepare('DELETE FROM notificacoes WHERE usuario_id = ? AND chave = ?')->execute([$id, AVISO_TROCAR_SENHA]);
}

// grava a nova senha, invalida links de redefinição e tira o aviso do sino
function alterarSenhaDoUsuario(int $id, string $novaSenha): void
{
    $pdo = pdoUsuarios();
    $pdo->prepare('UPDATE usuarios SET senha_hash = ? WHERE id = ?')->execute([password_hash($novaSenha, PASSWORD_DEFAULT), $id]);
    $pdo->prepare('DELETE FROM redefinicoes_senha WHERE usuario_id = ?')->execute([$id]);
    removerAvisoTrocarSenha($id);
    notificar($id, 'conta', 'Senha alterada', 'A senha da sua conta foi alterada. Se não foi você, procure a coordenação.');
}


/* gerenciar perfis */

// os técnicos desenvolvedores do sistema: as contas de técnico que já vêm criadas (seed). Técnicos criados depois não entram.
function ehTecnicoDesenvolvedor(string $email): bool
{
    static $emails = null;
    if ($emails === null) {
        require_once __DIR__ . '/../banco/seed.php';
        $emails = [];
        foreach (seedDados()['usuarios'] as $conta) {
            if ($conta[3] === 'Técnico') $emails[] = mb_strtolower((string)$conta[1]);
        }
    }
    return in_array(mb_strtolower(trim($email)), $emails, true);
}

// todas as contas, com a turma ('turma' = código ou ''), em ordem alfabética
function listarUsuarios(): array
{
    return pdoUsuarios()->query('SELECT u.id, u.nome, u.email, u.perfil, u.matricula, u.foto_perfil, u.criado_em, u.turma_id,
            u.suspensa_em, u.suspensa_ate, u.suspensa_por, u.suspensao_motivo, u.suspensao_resposta, u.suspensao_resposta_em, sp.nome AS suspensa_por_nome,
            COALESCE(t.codigo_turma, \'\') AS turma
        FROM usuarios u LEFT JOIN turmas t ON t.id = u.turma_id
        LEFT JOIN usuarios sp ON sp.id = u.suspensa_por
        ORDER BY u.nome')->fetchAll();
}

// turmas que existem na tabela turmas
function listarTurmas(): array
{
    return pdoUsuarios()->query('SELECT id, codigo_turma, nome_curso, turno FROM turmas ORDER BY codigo_turma')->fetchAll();
}

function usuarioPorId(int $id): ?array
{
    $u = read(pdoUsuarios(), 'usuarios', 'id = ?', [$id]);
    return $u ?: null;
}

// o e-mail já pertence a alguma conta?
function emailEmUso(string $email): bool
{
    $st = pdoUsuarios()->prepare('SELECT COUNT(*) FROM usuarios WHERE email = ?');
    $st->execute([mb_strtolower(trim($email))]);
    return (int)$st->fetchColumn() > 0;
}

// apaga a conta
function excluirUsuario(int $id): int
{
    $pdo = pdoUsuarios();
    $conta = usuarioPorId($id);
    $apagadas = delete($pdo, 'usuarios', 'id = ?', [$id]);
    if ($conta) $pdo->prepare('DELETE FROM login_tentativas WHERE email = ?')->execute([mb_strtolower($conta['email'])]);
    return $apagadas;
}

function emailDeOutraConta(string $email, int $idAtual): bool
{
    $st = pdoUsuarios()->prepare('SELECT COUNT(*) FROM usuarios WHERE email = ? AND id <> ?');
    $st->execute([mb_strtolower(trim($email)), $idAtual]);
    return (int)$st->fetchColumn() > 0;
}

function atualizarPerfilProprio(int $id, array $campos, string $emailAntigo, array|false|null $foto = null): ?string
{
    $pdo = pdoUsuarios();
    $novaFoto = null;
    $pdo->beginTransaction();
    try {
        update($pdo, 'usuarios', $campos, 'id = ?', [$id]);
        if (isset($campos['email']) && $campos['email'] !== mb_strtolower($emailAntigo)) {
            $pdo->prepare('UPDATE agendamentos SET dono_email = ? WHERE dono_email = ?')->execute([$campos['email'], mb_strtolower($emailAntigo)]);
            $pdo->prepare('DELETE FROM login_tentativas WHERE email = ?')->execute([mb_strtolower($emailAntigo)]);
        }
        if ($foto === false) {
            $pdo->prepare('DELETE FROM usuario_fotos WHERE usuario_id = ?')->execute([$id]);
            $pdo->prepare("UPDATE usuarios SET foto_perfil = '' WHERE id = ?")->execute([$id]);   // '' = removida de propósito (NULL seria "nunca teve", e os técnicos fixos voltariam à foto de origem)
            $novaFoto = '';
        } elseif (is_array($foto)) {
            $st = $pdo->prepare('INSERT INTO usuario_fotos (usuario_id, tipo, dados) VALUES (?, ?, ?)
                ON DUPLICATE KEY UPDATE tipo = VALUES(tipo), dados = VALUES(dados)');
            $st->bindValue(1, $id, PDO::PARAM_INT);
            $st->bindValue(2, $foto['tipo']);
            $st->bindValue(3, $foto['dados'], PDO::PARAM_LOB);
            $st->execute();
            $novaFoto = 'foto.php?id=' . $id . '&v=' . substr(sha1($foto['dados']), 0, 8);
            $pdo->prepare('UPDATE usuarios SET foto_perfil = ? WHERE id = ?')->execute([$novaFoto, $id]);
        }
        $pdo->commit();
        return $novaFoto;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}


/* suspensão de conta (termos de uso, item 11) */

const SUSPENSAO_MOTIVO_MIN = 10;
const SUSPENSAO_MOTIVO_MAX = 300;     // cabe inteiro na notificação do sino (500 caracteres)
const SUSPENSAO_RESPOSTA_MIN = 10;
const SUSPENSAO_RESPOSTA_MAX = 1000;

// dias da suspensão mantida: 0 antes = 7, 1 antes = 30, 2 ou mais = exclusão
const SUSPENSAO_DIAS_POR_REINCIDENCIA = [0 => 7, 1 => 30];

// suspende aluno ou professor ($tecnicoId null = sistema) e guarda no histórico
function suspenderConta(int $id, ?int $tecnicoId, string $motivo): bool
{
    $pdo = pdoUsuarios();
    $agora = date('Y-m-d H:i:s');
    $pdo->beginTransaction();
    try {
        $ok = update($pdo, 'usuarios', [
            'suspensa_em'           => $agora,
            'suspensao_motivo'      => $motivo,
            'suspensa_por'          => $tecnicoId,
            'suspensa_ate'          => null,   // sem prazo até a coordenação decidir
            'suspensao_resposta'    => null,
            'suspensao_resposta_em' => null,
        ], "id = ? AND suspensa_em IS NULL AND perfil <> 'Técnico'", [$id]) > 0;
        if ($ok) {
            $pdo->prepare('INSERT INTO suspensoes_historico (usuario_id, origem, motivo, iniciada_em, iniciada_por) VALUES (?,?,?,?,?)')
                ->execute([$id, $tecnicoId === null ? 'Sistema' : 'Técnico', $motivo, $agora, $tecnicoId]);
        }
        $pdo->commit();
        return $ok;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

// devolve o acesso total; a decisão fica no histórico
function reativarConta(int $id, ?int $tecnicoId = null): bool
{
    $pdo = pdoUsuarios();
    $pdo->beginTransaction();
    try {
        $ok = update($pdo, 'usuarios', [
            'suspensa_em' => null, 'suspensao_motivo' => null, 'suspensa_por' => null, 'suspensa_ate' => null,
            'suspensao_resposta' => null, 'suspensao_resposta_em' => null,
        ], 'id = ? AND suspensa_em IS NOT NULL', [$id]) > 0;
        if ($ok) {
            $pdo->prepare("UPDATE suspensoes_historico SET decisao = 'Reativada', decidida_em = ?, decidida_por = ? WHERE usuario_id = ? AND decisao = 'Pendente'")
                ->execute([date('Y-m-d H:i:s'), $tecnicoId, $id]);
        }
        $pdo->commit();
        return $ok;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

// explicação da pessoa suspensa (vale a última, até a coordenação decidir)
function registrarExplicacaoSuspensao(int $id, string $texto): bool
{
    return update(pdoUsuarios(), 'usuarios', [
        'suspensao_resposta' => $texto, 'suspensao_resposta_em' => date('Y-m-d H:i:s'),
    ], 'id = ? AND suspensa_em IS NOT NULL AND suspensa_ate IS NULL', [$id]) > 0;
}

// quantas suspensões desta pessoa a coordenação já manteve (é a base da reincidência)
function suspensoesMantidas(int $id): int
{
    $st = pdoUsuarios()->prepare("SELECT COUNT(*) FROM suspensoes_historico WHERE usuario_id = ? AND decisao = 'Mantida'");
    $st->execute([$id]);
    return (int)$st->fetchColumn();
}

// o que "Manter suspensão" faria agora: mantidas, dias (7|30|null) e exclusão
function penalidadeSuspensao(int $id): array
{
    $n = suspensoesMantidas($id);
    $dias = SUSPENSAO_DIAS_POR_REINCIDENCIA[$n] ?? null;
    return ['mantidas' => $n, 'dias' => $dias, 'exclusao' => $dias === null];
}

// suspensões já mantidas, em texto curto para o chamado
function historicoSuspensoesMantidas(int $id): array
{
    $st = pdoUsuarios()->prepare("SELECT iniciada_em, dias FROM suspensoes_historico WHERE usuario_id = ? AND decisao = 'Mantida' ORDER BY id");
    $st->execute([$id]);
    return array_map(fn ($l) => date('d/m/Y', strtotime($l['iniciada_em'])) . ' (' . (int)$l['dias'] . ' dias)', $st->fetchAll());
}

// "Manter suspensão": aplica 7 ou 30 dias pela reincidência; na 3ª devolve exclusao = true
// devolve ['ok' => bool, 'exclusao' => bool, 'dias' => ?int, 'ate' => ?string]
function manterSuspensao(int $id, int $tecnicoId): array
{
    $falhou = ['ok' => false, 'exclusao' => false, 'dias' => null, 'ate' => null];
    $pdo = pdoUsuarios();
    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare('SELECT suspensa_em, suspensao_motivo, suspensa_por, suspensa_ate FROM usuarios WHERE id = ? FOR UPDATE');
        $st->execute([$id]);
        $c = $st->fetch();
        if (!$c || empty($c['suspensa_em']) || !empty($c['suspensa_ate'])) {   // não está suspensa, ou a suspensão já foi decidida
            $pdo->rollBack();
            return $falhou;
        }

        $pena = penalidadeSuspensao($id);
        if ($pena['exclusao']) {
            $pdo->rollBack();
            return ['ok' => false, 'exclusao' => true, 'dias' => null, 'ate' => null];
        }

        $agora = date('Y-m-d H:i:s');
        $dias  = (int)$pena['dias'];
        $ate   = date('Y-m-d H:i:s', strtotime('+' . $dias . ' days'));
        $pdo->prepare('UPDATE usuarios SET suspensa_ate = ? WHERE id = ?')->execute([$ate, $id]);

        $h = $pdo->prepare("SELECT id FROM suspensoes_historico WHERE usuario_id = ? AND decisao = 'Pendente' ORDER BY id DESC LIMIT 1");
        $h->execute([$id]);
        $hid = $h->fetchColumn();
        if ($hid !== false) {
            $pdo->prepare("UPDATE suspensoes_historico SET decisao = 'Mantida', dias = ?, decidida_em = ?, decidida_por = ? WHERE id = ?")
                ->execute([$dias, $agora, $tecnicoId, $hid]);
        } else {   // suspensão feita antes de existir o histórico: registra agora
            $pdo->prepare("INSERT INTO suspensoes_historico (usuario_id, origem, motivo, iniciada_em, iniciada_por, decisao, dias, decidida_em, decidida_por)
                VALUES (?, ?, ?, ?, ?, 'Mantida', ?, ?, ?)")
                ->execute([$id, $c['suspensa_por'] === null ? 'Sistema' : 'Técnico', (string)$c['suspensao_motivo'], $c['suspensa_em'], $c['suspensa_por'], $dias, $agora, $tecnicoId]);
        }
        $pdo->commit();
        return ['ok' => true, 'exclusao' => false, 'dias' => $dias, 'ate' => $ate];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

/* exclusão de técnico */

// pedidos pendentes, indexados pelo id do técnico visado
function pedidosExclusaoPendentes(): array
{
    $linhas = pdoUsuarios()->query("SELECT e.id, e.alvo_id, e.solicitante_id, e.solicitado_em, s.nome AS solicitante_nome
        FROM exclusoes_tecnico e JOIN usuarios s ON s.id = e.solicitante_id
        WHERE e.status = 'Pendente'")->fetchAll();
    $porAlvo = [];
    foreach ($linhas as $l) $porAlvo[(int)$l['alvo_id']] = $l;
    return $porAlvo;
}

// abre o pedido
function solicitarExclusaoTecnico(int $alvoId, int $solicitanteId): int
{
    try {
        return (int)create(pdoUsuarios(), 'exclusoes_tecnico', ['alvo_id' => $alvoId, 'solicitante_id' => $solicitanteId]);
    } catch (PDOException $e) {
        if ($e->getCode() === '23000') return 0;   // índice único: já tem pedido pendente
        throw $e;
    }
}

function cancelarExclusaoTecnico(int $alvoId): bool
{
    return update(pdoUsuarios(), 'exclusoes_tecnico', ['status' => 'Cancelada', 'resolvido_em' => date('Y-m-d H:i:s')],
        "alvo_id = ? AND status = 'Pendente'", [$alvoId]) > 0;
}

function aprovarExclusaoTecnico(int $alvoId, int $aprovadorId): bool
{
    $pdo = pdoUsuarios();
    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare("UPDATE exclusoes_tecnico SET status = 'Aprovada', aprovador_id = ?, resolvido_em = NOW()
            WHERE alvo_id = ? AND status = 'Pendente' AND solicitante_id <> ?");
        $st->execute([$aprovadorId, $alvoId, $aprovadorId]);
        if ($st->rowCount() !== 1) { $pdo->rollBack(); return false; }
        excluirUsuario($alvoId);
        $pdo->commit();
        return true;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}


/* token da coordenação */

// o token de cada perfil fica na tabela tokens_acesso, só como hash
function tokenAcessoValido(string $perfil, string $token): bool
{
    $token = strtoupper(trim($token));
    if ($token === '') return false;
    $linha = read(pdoUsuarios(), 'tokens_acesso', 'perfil = ?', [$perfil]);
    return $linha && password_verify($token, $linha['token_hash']);
}


/* "esqueci minha senha" */

const REDEFINICAO_VALIDADE_MIN = 30;   // minutos de validade do link
const REDEFINICAO_MAX_POR_HORA = 3;    // pedidos por conta por hora (evita spam de e-mails)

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

    // um link por vez: os anteriores deixam de valer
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

// grava a nova senha (só o hash) e encerra todos os pedidos dessa conta, numa transação só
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
    notificar((int)$redefinicao['usuario_id'], 'conta', 'Senha alterada', 'A senha da sua conta foi redefinida. Se não foi você, procure a coordenação.');
}

// endereço do site até a pasta do app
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

// envia o link de redefinição por e-mail (SMTP/Gmail, veja email.php)
function enviarEmailRedefinicao(string $para, string $nome, string $link): bool
{
    require_once __DIR__ . '/email.php';

    $min = REDEFINICAO_VALIDADE_MIN;
    $texto = "Olá, $nome!\r\n\r\n"
           . "Recebemos um pedido para redefinir a senha da sua conta no LabSchedule.\r\n"
           . "Para escolher uma nova senha, abra o link abaixo (vale por $min minutos e só pode ser usado uma vez):\r\n\r\n"
           . "$link\r\n\r\n"
           . "Se não foi você, ignore esta mensagem: sua senha continua a mesma.\r\n";

    $h = fn (string $t): string => htmlspecialchars($t, ENT_QUOTES, 'UTF-8');
    $html = '<!DOCTYPE html><html lang="pt-BR"><body style="margin:0;padding:24px;background:#f3f4f6;font-family:Arial,Helvetica,sans-serif;color:#111827">'
          . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0"><tr><td align="center">'
          . '<table role="presentation" width="480" cellspacing="0" cellpadding="0" style="max-width:480px;background:#ffffff;border-radius:12px;padding:28px">'
          . '<tr><td><h1 style="margin:0 0 12px;font-size:20px">LabSchedule</h1>'
          . '<p style="margin:0 0 12px">Olá, <strong>' . $h($nome) . '</strong>!</p>'
          . '<p style="margin:0 0 20px;line-height:1.5">Recebemos um pedido para redefinir a senha da sua conta. '
          . 'O link vale por <strong>' . $min . ' minutos</strong> e só pode ser usado uma vez.</p>'
          . '<p style="margin:0 0 20px"><a href="' . $h($link) . '" style="display:inline-block;background:#2563eb;color:#ffffff;text-decoration:none;font-weight:bold;padding:12px 20px;border-radius:8px">Criar nova senha</a></p>'
          . '<p style="margin:0 0 8px;font-size:13px;color:#4b5563">Se o botão não abrir, copie este endereço no navegador:</p>'
          . '<p style="margin:0 0 20px;font-size:13px;word-break:break-all"><a href="' . $h($link) . '" style="color:#2563eb">' . $h($link) . '</a></p>'
          . '<p style="margin:0;font-size:13px;color:#4b5563">Se não foi você, ignore esta mensagem: sua senha continua a mesma.</p>'
          . '</td></tr></table></td></tr></table></body></html>';

    return enviarEmail($para, $nome, 'LabSchedule — redefinir sua senha', $texto, $html);
}


/* limite de tentativas de login + pedidos de suporte para entrar */

const LOGIN_MAX_FALHAS = 3;    // tentativas erradas até bloquear
const LOGIN_JANELA_MIN = 30;   // as falhas "esfriam" se a pessoa ficar esse tempo sem errar (o bloqueio, não)

// pedidos de suporte da tela de login (sem conta)
const TIPOS_SOLICITACAO_ACESSO = ['email' => 'E-mail', 'senha' => 'Senha', 'token' => 'Token', 'termos' => 'Termos', 'site' => 'Site'];
const ROTULOS_SOLICITACAO_ACESSO = [
    'E-mail' => 'Esqueci meu e-mail', 'Senha' => 'Esqueci minha senha', 'Token' => 'Esqueci o token',
    'Termos' => 'Dúvida sobre os termos', 'Site' => 'Problema no site',
];
const TIPOS_SUPORTE_LOGIN = ['E-mail', 'Senha', 'Token'];   // os que têm a ver com entrar na conta

function chaveLogin(string $email): string
{
    return mb_substr(mb_strtolower(trim($email)), 0, 120);
}

function loginBloqueado(string $email): bool
{
    $st = pdoUsuarios()->prepare('SELECT COUNT(*) FROM login_tentativas WHERE email = ? AND bloqueada_em IS NOT NULL');
    $st->execute([chaveLogin($email)]);
    return (int)$st->fetchColumn() > 0;
}

// conta uma falha de login
function registrarFalhaLogin(string $email): array
{
    $pdo = pdoUsuarios();
    $chave = chaveLogin($email);
    $pdo->prepare('DELETE FROM login_tentativas WHERE bloqueada_em IS NULL AND ultima_falha_em < (NOW() - INTERVAL 1 DAY)')->execute();
    $pdo->beginTransaction();
    try {
        $pdo->prepare('INSERT IGNORE INTO login_tentativas (email, falhas, ultima_falha_em) VALUES (?, 0, NOW())')->execute([$chave]);
        $st = $pdo->prepare('SELECT falhas, bloqueada_em, (ultima_falha_em < (NOW() - INTERVAL ' . LOGIN_JANELA_MIN . ' MINUTE)) AS antiga
            FROM login_tentativas WHERE email = ? FOR UPDATE');
        $st->execute([$chave]);
        $l = $st->fetch();
        if ($l['bloqueada_em'] !== null) { $pdo->commit(); return ['restantes' => 0, 'bloqueada' => true]; }

        $falhas = $l['antiga'] ? 1 : (int)$l['falhas'] + 1;
        $bloqueia = $falhas >= LOGIN_MAX_FALHAS;
        $pdo->prepare('UPDATE login_tentativas SET falhas = ?, ultima_falha_em = NOW(), bloqueada_em = ' . ($bloqueia ? 'NOW()' : 'NULL') . ' WHERE email = ?')
            ->execute([$falhas, $chave]);
        $pdo->commit();
        return ['restantes' => max(0, LOGIN_MAX_FALHAS - $falhas), 'bloqueada' => $bloqueia];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

// login certo
function limparFalhasLogin(string $email): void
{
    pdoUsuarios()->prepare('DELETE FROM login_tentativas WHERE email = ? AND bloqueada_em IS NULL')->execute([chaveLogin($email)]);
}

// o técnico libera a conta
function liberarContaLogin(string $email): bool
{
    $st = pdoUsuarios()->prepare('DELETE FROM login_tentativas WHERE email = ?');
    $st->execute([chaveLogin($email)]);
    return $st->rowCount() > 0;
}

// e-mails bloqueados agora
function contasBloqueadas(): array
{
    $linhas = pdoUsuarios()->query('SELECT email, bloqueada_em FROM login_tentativas WHERE bloqueada_em IS NOT NULL')->fetchAll();
    return array_column($linhas, 'bloqueada_em', 'email');
}

// contas com esse nome completo (sem diferenciar maiúsculas); no máximo 2, só para saber se é único
function usuariosPorNome(string $nome): array
{
    $st = pdoUsuarios()->prepare('SELECT * FROM usuarios WHERE LOWER(nome) = ? LIMIT 2');
    $st->execute([mb_strtolower(limparTexto($nome))]);
    return $st->fetchAll();
}

// registra o pedido de ajuda feito na tela de login (modelo antigo: tabela solicitacoes_acesso; hoje o login abre chamados)
function criarSolicitacaoAcesso(string $tipo, string $email, string $nome, string $contato, string $detalhes): int
{
    $pdo = pdoUsuarios();
    $email = mb_strtolower(trim($email));
    if (in_array($tipo, TIPOS_SUPORTE_LOGIN, true)) {   // não repete o pedido de login que já está aberto (termos e site podem ser vários)
        $st = $pdo->prepare('SELECT COUNT(*) FROM solicitacoes_acesso WHERE status = \'Aberta\' AND tipo = ? AND ' . ($email !== '' ? 'email = ?' : 'nome = ?'));
        $st->execute([$tipo, $email !== '' ? $email : $nome]);
        if ((int)$st->fetchColumn() > 0) return 0;
    }

    $conta = $email !== '' ? usuarioPorEmail($email) : null;
    return (int)create($pdo, 'solicitacoes_acesso', [
        'tipo'       => $tipo,
        'email'      => $email !== '' ? $email : null,
        'nome'       => $nome !== '' ? $nome : null,
        'contato'    => $contato,
        'detalhes'   => $detalhes !== '' ? $detalhes : null,
        'usuario_id' => $conta ? (int)$conta['id'] : null,
    ]);
}

// pedidos em aberto (mais antigos primeiro), com a conta encontrada e se ela está bloqueada
function solicitacoesAcessoAbertas(): array
{
    return pdoUsuarios()->query("SELECT s.id, s.tipo, s.email, s.nome, s.contato, s.detalhes, s.usuario_id, s.criada_em,
            u.nome AS conta_nome, u.perfil AS conta_perfil, (lt.bloqueada_em IS NOT NULL) AS conta_bloqueada
        FROM solicitacoes_acesso s
        LEFT JOIN usuarios u ON u.id = s.usuario_id
        LEFT JOIN login_tentativas lt ON lt.email = u.email
        WHERE s.status = 'Aberta' ORDER BY s.criada_em")->fetchAll();
}

function solicitacaoAcessoPorId(int $id): ?array
{
    $s = read(pdoUsuarios(), 'solicitacoes_acesso', 'id = ?', [$id]);
    return $s ?: null;
}

// marca o pedido como atendido
function atenderSolicitacaoAcesso(int $id, int $tecnicoId): bool
{
    return update(pdoUsuarios(), 'solicitacoes_acesso',
        ['status' => 'Atendida', 'atendido_por' => $tecnicoId, 'atendida_em' => date('Y-m-d H:i:s')],
        "id = ? AND status = 'Aberta'", [$id]) > 0;
}
