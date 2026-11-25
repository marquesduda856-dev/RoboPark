<?php
/* migracao.php - cria e atualiza as tabelas do banco (roda sozinha na primeira visita ou quando a versão sobe). */

require_once __DIR__ . '/seed.php';

const BANCO_VERSAO = 27;

function colunaExiste(PDO $pdo, string $tabela, string $coluna): bool
{
    $st = $pdo->prepare('SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?');
    $st->execute([$tabela, $coluna]);
    return (int)$st->fetchColumn() > 0;
}

function tabelaExiste(PDO $pdo, string $tabela): bool
{
    $st = $pdo->prepare('SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?');
    $st->execute([$tabela]);
    return (int)$st->fetchColumn() > 0;
}

function indiceExiste(PDO $pdo, string $tabela, string $indice): bool
{
    $st = $pdo->prepare('SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ?');
    $st->execute([$tabela, $indice]);
    return (int)$st->fetchColumn() > 0;
}

function restricaoExiste(PDO $pdo, string $tabela, string $nome): bool
{
    $st = $pdo->prepare('SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND CONSTRAINT_NAME = ?');
    $st->execute([$tabela, $nome]);
    return (int)$st->fetchColumn() > 0;
}

function garantirColuna(PDO $pdo, string $tabela, string $coluna, string $definicao): void
{
    if (!colunaExiste($pdo, $tabela, $coluna)) {
        $pdo->exec("ALTER TABLE `$tabela` ADD COLUMN `$coluna` $definicao");
    }
}

// cria o índice (comum ou único) se ainda não existir
function garantirIndice(PDO $pdo, string $tabela, string $indice, string $colunas, bool $unico = false): void
{
    if (!indiceExiste($pdo, $tabela, $indice)) {
        $pdo->exec('ALTER TABLE `' . $tabela . '` ADD ' . ($unico ? 'UNIQUE ' : '') . "INDEX `$indice` ($colunas)");
    }
}

function garantirChaveEstrangeira(PDO $pdo, string $tabela, string $nome, string $definicao): void
{
    if (!restricaoExiste($pdo, $tabela, $nome)) {
        $pdo->exec("ALTER TABLE `$tabela` ADD CONSTRAINT `$nome` $definicao");
    }
}

// deixa o banco na versão atual
function garantirBanco(PDO $pdo): bool
{
    $pdo->exec('CREATE TABLE IF NOT EXISTS schema_versao (
        id TINYINT UNSIGNED PRIMARY KEY,
        versao INT UNSIGNED NOT NULL
    ) ENGINE=InnoDB');
    $atual = (int)$pdo->query('SELECT versao FROM schema_versao WHERE id = 1')->fetchColumn();
    if ($atual >= BANCO_VERSAO) return true;

    $erros = 0;
    $passo = function (string $nome, callable $fazer) use (&$erros): void {
        try {
            $fazer();
        } catch (Throwable $e) {
            $erros++;
            $GLOBALS['migracao_erros'][] = "$nome: " . $e->getMessage();   // o diagnostico_banco.php mostra esta lista
            error_log("LabSchedule migração [$nome]: " . $e->getMessage());
        }
    };

    /* tabelas */
    $tabelas = [
        'turmas' => <<<'SQL'
CREATE TABLE IF NOT EXISTS turmas (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nome_curso VARCHAR(100) NOT NULL,
    codigo_turma VARCHAR(20) NOT NULL UNIQUE,
    turno ENUM('Manhã', 'Tarde', 'Noite') NOT NULL
) ENGINE=InnoDB
SQL,
        'usuarios' => <<<'SQL'
CREATE TABLE IF NOT EXISTS usuarios (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(100) NOT NULL,
    email VARCHAR(120) NOT NULL UNIQUE,
    senha_hash VARCHAR(255) NOT NULL,
    perfil ENUM('Aluno', 'Professor', 'Técnico') NOT NULL,
    matricula VARCHAR(30) NULL UNIQUE,
    turma_id INT UNSIGNED NULL,
    foto_perfil VARCHAR(255) NULL,
    suspensa_em DATETIME NULL,                 -- preenchida = conta suspensa (termos, item 11)
    suspensao_motivo VARCHAR(300) NULL,
    suspensa_por INT UNSIGNED NULL,
    suspensao_resposta VARCHAR(1000) NULL,     -- explicação enviada pela própria pessoa
    suspensao_resposta_em DATETIME NULL,
    suspensa_ate DATETIME NULL,                -- fim da suspensão mantida pela coordenação (NULL = aguardando decisão)
    criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_usuarios_turma (turma_id),
    CONSTRAINT fk_usuarios_turma FOREIGN KEY (turma_id) REFERENCES turmas(id)
        ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB
SQL,
        'responsaveis' => <<<'SQL'
CREATE TABLE IF NOT EXISTS responsaveis (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT UNSIGNED NOT NULL UNIQUE,
    telefone VARCHAR(20) NULL,
    criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_responsaveis_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
        ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB
SQL,
        'laboratorios' => <<<'SQL'
CREATE TABLE IF NOT EXISTS laboratorios (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    slug VARCHAR(30) NOT NULL UNIQUE,
    nome VARCHAR(100) NOT NULL,
    bloco VARCHAR(50) NOT NULL,
    capacidade INT UNSIGNED NOT NULL,
    especializacao ENUM('Química/Biologia', 'Eletrônica', 'TI', 'Smart Labs', 'Automação', 'Redes') NOT NULL
) ENGINE=InnoDB
SQL,
        'equipamentos' => <<<'SQL'
CREATE TABLE IF NOT EXISTS equipamentos (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    laboratorio_id INT UNSIGNED NOT NULL,
    nome VARCHAR(100) NOT NULL,
    patrimonio VARCHAR(50) NULL UNIQUE,
    quantidade INT UNSIGNED NOT NULL DEFAULT 1,
    status ENUM('disponivel', 'em-uso', 'manutencao') NOT NULL DEFAULT 'disponivel',
    CONSTRAINT fk_equipamentos_laboratorio FOREIGN KEY (laboratorio_id) REFERENCES laboratorios(id)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB
SQL,
        'agendamentos' => <<<'SQL'
CREATE TABLE IF NOT EXISTS agendamentos (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    lab VARCHAR(20) NOT NULL,
    data DATE NOT NULL,
    periodo CHAR(1) NOT NULL,
    turma VARCHAR(40) NOT NULL,
    dono_email VARCHAR(120) NOT NULL,
    resp VARCHAR(120) NOT NULL,
    equip VARCHAR(255) NOT NULL DEFAULT '',
    checkin_em DATETIME NULL,
    checkout_em DATETIME NULL,
    status_confirmacao ENUM('Pendente', 'Confirmado', 'Cancelado') NOT NULL DEFAULT 'Pendente',
    prazo_confirmacao DATETIME NULL,
    lembrete_enviado_em DATETIME NULL,
    confirmado_em DATETIME NULL,
    cancelado_em DATETIME NULL,
    cancelado_por VARCHAR(120) NULL,
    usuario_id INT UNSIGNED NULL,
    criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    vaga_ativa TINYINT GENERATED ALWAYS AS (IF(status_confirmacao = 'Cancelado', NULL, 1)) STORED,
    UNIQUE KEY uq_lab_data_periodo_ativa (lab, data, periodo, vaga_ativa),
    KEY idx_dono (dono_email),
    KEY idx_status_confirmacao (status_confirmacao),
    KEY idx_prazo_confirmacao (prazo_confirmacao)
) ENGINE=InnoDB
SQL,
        'agendamento_equipamentos' => <<<'SQL'
CREATE TABLE IF NOT EXISTS agendamento_equipamentos (
    agendamento_id INT UNSIGNED NOT NULL,
    equipamento_id INT UNSIGNED NOT NULL,
    quantidade INT UNSIGNED NOT NULL DEFAULT 1,
    PRIMARY KEY (agendamento_id, equipamento_id),
    CONSTRAINT fk_ae_agendamento FOREIGN KEY (agendamento_id) REFERENCES agendamentos(id)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_ae_equipamento FOREIGN KEY (equipamento_id) REFERENCES equipamentos(id)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB
SQL,
        'equip_manutencao' => <<<'SQL'
CREATE TABLE IF NOT EXISTS equip_manutencao (
    equip_id INT UNSIGNED NOT NULL PRIMARY KEY,
    desde TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    descricao TEXT NULL,
    usuario_id INT UNSIGNED NULL
) ENGINE=InnoDB
SQL,
        'diario_eventos' => <<<'SQL'
CREATE TABLE IF NOT EXISTS diario_eventos (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tipo_evento ENUM('login', 'checkin', 'checkout', 'aviso_checkin', 'agendamento_confirmado',
                     'agendamento_cancelado', 'manutencao_iniciada', 'manutencao_finalizada') NOT NULL,
    origem ENUM('usuario', 'sistema') NOT NULL,
    usuario_id INT UNSIGNED NULL,
    nome_usuario VARCHAR(100) NULL,
    perfil_usuario ENUM('Aluno', 'Professor', 'Técnico') NULL,
    destinatario_id INT UNSIGNED NULL,
    nome_destinatario VARCHAR(100) NULL,
    agendamento_id INT UNSIGNED NULL,
    laboratorio VARCHAR(100) NULL,
    turma VARCHAR(40) NULL,
    data_agendamento DATE NULL,
    periodo CHAR(1) NULL,
    equipamento_id INT UNSIGNED NULL,
    descricao TEXT NULL,
    criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_diario_data (criado_em),
    INDEX idx_diario_tipo (tipo_evento),
    INDEX idx_diario_usuario (usuario_id),
    INDEX idx_diario_agendamento (agendamento_id),
    CONSTRAINT fk_diario_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
        ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_diario_destinatario FOREIGN KEY (destinatario_id) REFERENCES usuarios(id)
        ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_diario_agendamento FOREIGN KEY (agendamento_id) REFERENCES agendamentos(id)
        ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_diario_equipamento FOREIGN KEY (equipamento_id) REFERENCES equipamentos(id)
        ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB
SQL,
        'reservas_liberadas' => <<<'SQL'
CREATE TABLE IF NOT EXISTS reservas_liberadas (
    lab VARCHAR(20) NOT NULL,
    data DATE NOT NULL,
    periodo CHAR(1) NOT NULL,
    por VARCHAR(120) NOT NULL DEFAULT '',
    em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (lab, data, periodo)
) ENGINE=InnoDB
SQL,
        'diario' => <<<'SQL'
CREATE TABLE IF NOT EXISTS diario (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    quando DATETIME NOT NULL,
    texto VARCHAR(255) NOT NULL,
    autor VARCHAR(20) NOT NULL,
    autor_nome VARCHAR(120) NOT NULL DEFAULT '',
    turma VARCHAR(40) NULL,
    usuario_alvo INT UNSIGNED NULL,
    KEY idx_quando (quando)
) ENGINE=InnoDB
SQL,
        'horarios_fixos' => <<<'SQL'
CREATE TABLE IF NOT EXISTS horarios_fixos (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    lab VARCHAR(30) NOT NULL,
    dia TINYINT UNSIGNED NOT NULL COMMENT '0 = segunda ... 4 = sexta',
    periodo CHAR(1) NOT NULL COMMENT 'm = manhã, t = tarde, n = noite',
    turma VARCHAR(40) NOT NULL,
    resp VARCHAR(120) NOT NULL,
    equip VARCHAR(255) NOT NULL DEFAULT '' COMMENT 'códigos (patrimônio) separados por vírgula',
    sem_checkin TINYINT(1) NOT NULL DEFAULT 0,
    UNIQUE KEY uq_horario (lab, dia, periodo),
    CONSTRAINT fk_horario_lab FOREIGN KEY (lab) REFERENCES laboratorios(slug)
        ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB
SQL,
        'tokens_acesso' => <<<'SQL'
CREATE TABLE IF NOT EXISTS tokens_acesso (
    perfil ENUM('Professor', 'Técnico') NOT NULL PRIMARY KEY,
    token_hash VARCHAR(255) NOT NULL,
    atualizado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB
SQL,
        'redefinicoes_senha' => <<<'SQL'
CREATE TABLE IF NOT EXISTS redefinicoes_senha (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT UNSIGNED NOT NULL,
    token_hash CHAR(64) NOT NULL,
    expira_em DATETIME NOT NULL,
    usado_em DATETIME NULL,
    criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE INDEX uq_redefinicao_token (token_hash),
    INDEX idx_redefinicao_usuario (usuario_id, criado_em),
    CONSTRAINT fk_redefinicao_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB
SQL,
        'notificacoes' => <<<'SQL'
CREATE TABLE IF NOT EXISTS notificacoes (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT UNSIGNED NOT NULL,
    tipo VARCHAR(30) NOT NULL,
    titulo VARCHAR(120) NOT NULL,
    mensagem VARCHAR(500) NOT NULL,
    link VARCHAR(120) NULL,
    chave VARCHAR(80) NULL,
    criada_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    lida_em DATETIME NULL,
    UNIQUE INDEX uq_notificacao_chave (usuario_id, chave),
    INDEX idx_notificacao_usuario (usuario_id, lida_em, criada_em),
    CONSTRAINT fk_notificacao_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB
SQL,
        // pedidos de ajuda do aluno ao professor: uma linha por professor avisado; a resposta volta para o aluno pelo sino
        'ajuda_professor' => <<<'SQL'
CREATE TABLE IF NOT EXISTS ajuda_professor (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    aluno_id INT UNSIGNED NOT NULL,
    professor_id INT UNSIGNED NOT NULL,
    turma VARCHAR(20) NOT NULL DEFAULT '',
    mensagem VARCHAR(300) NOT NULL,
    resposta VARCHAR(400) NULL,
    criada_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    respondida_em DATETIME NULL,
    INDEX idx_ajuda_professor (professor_id, respondida_em, criada_em),
    INDEX idx_ajuda_aluno (aluno_id, criada_em),
    CONSTRAINT fk_ajuda_aluno FOREIGN KEY (aluno_id) REFERENCES usuarios(id) ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_ajuda_professor FOREIGN KEY (professor_id) REFERENCES usuarios(id) ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB
SQL,
        // pedidos de suporte técnico feitos na Ajuda (os técnicos são avisados pelo sino)
        'chamados_suporte' => <<<'SQL'
CREATE TABLE IF NOT EXISTS chamados_suporte (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT UNSIGNED NOT NULL,
    assunto VARCHAR(60) NOT NULL,
    descricao VARCHAR(500) NOT NULL,
    status ENUM('Aberto', 'Em atendimento', 'Resolvido') NOT NULL DEFAULT 'Aberto',
    tecnico_id INT UNSIGNED NULL,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atendido_em DATETIME NULL,
    resolvido_em DATETIME NULL,
    solucao VARCHAR(1000) NULL,
    tipo VARCHAR(20) NOT NULL DEFAULT 'suporte',   -- 'suporte' (Ajuda) ou 'suspensao' (explicação de conta suspensa)
    INDEX idx_chamado_status (status, criado_em),
    INDEX idx_chamado_usuario (usuario_id),
    CONSTRAINT fk_chamado_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_chamado_tecnico FOREIGN KEY (tecnico_id) REFERENCES usuarios(id) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB
SQL,
        // problemas em equipamentos relatados pelos professores (os técnicos são avisados pelo sino)
        'problemas_equipamento' => <<<'SQL'
CREATE TABLE IF NOT EXISTS problemas_equipamento (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    equipamento_id INT UNSIGNED NOT NULL,
    usuario_id INT UNSIGNED NULL,
    descricao VARCHAR(200) NOT NULL,
    status ENUM('Aberto', 'Resolvido') NOT NULL DEFAULT 'Aberto',
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    resolvido_em DATETIME NULL,
    resolvido_por INT UNSIGNED NULL,
    INDEX idx_problema_status (status, criado_em),
    INDEX idx_problema_equip (equipamento_id),
    CONSTRAINT fk_problema_equip FOREIGN KEY (equipamento_id) REFERENCES equipamentos(id) ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_problema_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_problema_resolvido_por FOREIGN KEY (resolvido_por) REFERENCES usuarios(id) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB
SQL,
        // bloqueio de laboratório pelo técnico (período = NULL bloqueia o dia todo)
        'bloqueios_laboratorio' => <<<'SQL'
CREATE TABLE IF NOT EXISTS bloqueios_laboratorio (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    lab VARCHAR(30) NOT NULL,
    data_inicio DATE NOT NULL,
    data_fim DATE NOT NULL,
    periodo ENUM('m', 't', 'n') NULL,
    motivo VARCHAR(200) NOT NULL,
    criado_por INT UNSIGNED NULL,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_bloqueio_lab_data (lab, data_inicio, data_fim),
    CONSTRAINT fk_bloqueio_lab FOREIGN KEY (lab) REFERENCES laboratorios(slug) ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_bloqueio_usuario FOREIGN KEY (criado_por) REFERENCES usuarios(id) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB
SQL,
        // plantão do técnico ("bater o ponto"): quem está de plantão aparece no Diário e na Ajuda
        'plantoes' => <<<'SQL'
CREATE TABLE IF NOT EXISTS plantoes (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT UNSIGNED NOT NULL,
    entrada_em DATETIME NOT NULL,
    saida_em DATETIME NULL,
    encerrado_auto TINYINT(1) NOT NULL DEFAULT 0,
    saida_pendente_em DATETIME NULL,   -- aba do site fechada: encerra se não voltar dentro da tolerância (logica/plantao.php)
    -- 1 enquanto o plantão está aberto, NULL depois: o índice único abaixo impede dois plantões abertos para o mesmo técnico
    aberto TINYINT GENERATED ALWAYS AS (IF(saida_em IS NULL, 1, NULL)) STORED,
    UNIQUE KEY uq_plantao_aberto (usuario_id, aberto),
    INDEX idx_plantao_entrada (entrada_em),
    CONSTRAINT fk_plantao_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB
SQL,
        'exclusoes_tecnico' => <<<'SQL'
CREATE TABLE IF NOT EXISTS exclusoes_tecnico (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    alvo_id INT UNSIGNED NOT NULL,
    solicitante_id INT UNSIGNED NOT NULL,
    aprovador_id INT UNSIGNED NULL,
    status ENUM('Pendente', 'Aprovada', 'Cancelada') NOT NULL DEFAULT 'Pendente',
    solicitado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    resolvido_em DATETIME NULL,
    -- 1 enquanto o pedido está pendente, NULL depois: o índice único impede dois pedidos pendentes para o mesmo técnico
    pendente TINYINT GENERATED ALWAYS AS (IF(status = 'Pendente', 1, NULL)) STORED,
    UNIQUE KEY uq_exclusao_pendente (alvo_id, pendente),
    INDEX idx_exclusao_status (status, solicitado_em),
    CONSTRAINT fk_exclusao_alvo FOREIGN KEY (alvo_id) REFERENCES usuarios(id) ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_exclusao_solicitante FOREIGN KEY (solicitante_id) REFERENCES usuarios(id) ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_exclusao_aprovador FOREIGN KEY (aprovador_id) REFERENCES usuarios(id) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB
SQL,
        'login_tentativas' => <<<'SQL'
CREATE TABLE IF NOT EXISTS login_tentativas (
    email VARCHAR(120) NOT NULL PRIMARY KEY,
    falhas TINYINT UNSIGNED NOT NULL DEFAULT 0,
    ultima_falha_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    bloqueada_em DATETIME NULL,
    INDEX idx_login_bloqueadas (bloqueada_em)
) ENGINE=InnoDB
SQL,
        'solicitacoes_acesso' => <<<'SQL'
CREATE TABLE IF NOT EXISTS solicitacoes_acesso (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tipo ENUM('E-mail', 'Senha', 'Token', 'Termos', 'Site') NOT NULL,
    email VARCHAR(120) NULL,
    nome VARCHAR(100) NULL,
    contato VARCHAR(120) NOT NULL,
    detalhes VARCHAR(300) NULL,
    usuario_id INT UNSIGNED NULL,
    status ENUM('Aberta', 'Atendida') NOT NULL DEFAULT 'Aberta',
    atendido_por INT UNSIGNED NULL,
    criada_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atendida_em DATETIME NULL,
    INDEX idx_solicitacao_status (status, criada_em),
    CONSTRAINT fk_solicitacao_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_solicitacao_tecnico FOREIGN KEY (atendido_por) REFERENCES usuarios(id) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB
SQL,
        'usuario_fotos' => <<<'SQL'
CREATE TABLE IF NOT EXISTS usuario_fotos (
    usuario_id INT UNSIGNED NOT NULL PRIMARY KEY,
    tipo VARCHAR(40) NOT NULL,
    dados MEDIUMBLOB NOT NULL,
    atualizada_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_foto_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB
SQL,
        // suspensões e a decisão da coordenação (de onde sai a reincidência)
        'suspensoes_historico' => <<<'SQL'
CREATE TABLE IF NOT EXISTS suspensoes_historico (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT UNSIGNED NOT NULL,
    origem ENUM('Técnico', 'Sistema') NOT NULL DEFAULT 'Técnico',
    motivo VARCHAR(300) NOT NULL,
    iniciada_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    iniciada_por INT UNSIGNED NULL,
    decisao ENUM('Pendente', 'Reativada', 'Mantida') NOT NULL DEFAULT 'Pendente',
    dias SMALLINT UNSIGNED NULL,
    decidida_em DATETIME NULL,
    decidida_por INT UNSIGNED NULL,
    INDEX idx_suspensao_usuario (usuario_id, decisao),
    CONSTRAINT fk_suspensao_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_suspensao_iniciada FOREIGN KEY (iniciada_por) REFERENCES usuarios(id) ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_suspensao_decidida FOREIGN KEY (decidida_por) REFERENCES usuarios(id) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB
SQL,
        // agendamentos de professores sem check-in
        'faltas_checkin' => <<<'SQL'
CREATE TABLE IF NOT EXISTS faltas_checkin (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    agendamento_id INT UNSIGNED NOT NULL,
    usuario_id INT UNSIGNED NOT NULL,
    registrada_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    penalizada_em DATETIME NULL,
    UNIQUE KEY uq_falta_agendamento (agendamento_id),
    INDEX idx_falta_usuario (usuario_id, penalizada_em),
    CONSTRAINT fk_falta_agendamento FOREIGN KEY (agendamento_id) REFERENCES agendamentos(id) ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_falta_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB
SQL,
    ];
    $faltasJaExistia = tabelaExiste($pdo, 'faltas_checkin');
    foreach ($tabelas as $nome => $sql) {
        $passo("tabela $nome", fn () => $pdo->exec($sql));
    }
    if (!$faltasJaExistia) {   // a regra das 4 faltas vale daqui para a frente: o que já passou não conta
        $passo('faltas_checkin: histórico anterior', function () use ($pdo) {
            $st = $pdo->prepare("INSERT IGNORE INTO faltas_checkin (agendamento_id, usuario_id, registrada_em, penalizada_em)
                SELECT a.id, u.id, NOW(), NOW() FROM agendamentos a
                JOIN usuarios u ON u.email = a.dono_email AND u.perfil = 'Professor'
                WHERE a.checkin_em IS NULL AND a.data < ?");
            $st->execute([date('Y-m-d')]);
        });
    }

    /* bancos antigos */
    $passo('colunas usuarios', function () use ($pdo) {
        garantirColuna($pdo, 'usuarios', 'foto_perfil', 'VARCHAR(255) NULL');
        garantirColuna($pdo, 'usuarios', 'suspensa_em', 'DATETIME NULL');
        garantirColuna($pdo, 'usuarios', 'suspensao_motivo', 'VARCHAR(300) NULL');
        garantirColuna($pdo, 'usuarios', 'suspensa_por', 'INT UNSIGNED NULL');
        garantirColuna($pdo, 'usuarios', 'suspensao_resposta', 'VARCHAR(1000) NULL');
        garantirColuna($pdo, 'usuarios', 'suspensao_resposta_em', 'DATETIME NULL');
        garantirColuna($pdo, 'usuarios', 'suspensa_ate', 'DATETIME NULL');
    });
    $passo('colunas agendamentos', function () use ($pdo) {
        if (!colunaExiste($pdo, 'agendamentos', 'status_confirmacao')) {
            $pdo->exec("ALTER TABLE agendamentos ADD COLUMN status_confirmacao ENUM('Pendente','Confirmado','Cancelado') NULL");
            $pdo->exec("UPDATE agendamentos SET status_confirmacao = 'Confirmado' WHERE id > 0");
            $pdo->exec("ALTER TABLE agendamentos MODIFY COLUMN status_confirmacao ENUM('Pendente','Confirmado','Cancelado') NOT NULL DEFAULT 'Pendente'");
        }
        foreach ([
            'prazo_confirmacao'   => 'DATETIME NULL',
            'lembrete_enviado_em' => 'DATETIME NULL',
            'confirmado_em'       => 'DATETIME NULL',
            'cancelado_em'        => 'DATETIME NULL',
            'cancelado_por'       => 'VARCHAR(120) NULL',
            'usuario_id'          => 'INT UNSIGNED NULL',
            'alunos_faixa'        => 'VARCHAR(8) NULL',   // faixa de alunos do agendamento (1-8, 9-16, 17-24, 25-32 ou 32+)
            'mais32'              => 'TINYINT(1) NOT NULL DEFAULT 0',   // 1 = pedido para mais de 32 alunos (o técnico aceita ou recusa)
            'justificativa'       => 'VARCHAR(300) NULL',               // explicação do pedido de 32+
            'chamado_id'          => 'INT UNSIGNED NULL',               // chamado (chamados_suporte) que guarda o pedido de 32+
            'mais32_aceito_em'    => 'DATETIME NULL',                   // quando um técnico aceitou o pedido de 32+ (continua Pendente até o professor confirmar)
        ] as $coluna => $definicao) {
            garantirColuna($pdo, 'agendamentos', $coluna, $definicao);
        }
    });
    $passo('colunas chamados_suporte', function () use ($pdo) {
        garantirColuna($pdo, 'chamados_suporte', 'solucao', 'VARCHAR(1000) NULL');   // texto que o técnico escreve ao resolver
        garantirColuna($pdo, 'chamados_suporte', 'tipo', "VARCHAR(20) NOT NULL DEFAULT 'suporte'");
    });
    $passo('colunas plantoes', function () use ($pdo) {
        garantirColuna($pdo, 'plantoes', 'saida_pendente_em', 'DATETIME NULL');   // bancos que já tinham a tabela
    });
    $passo('colunas equip_manutencao', function () use ($pdo) {
        garantirColuna($pdo, 'equip_manutencao', 'descricao', 'TEXT NULL');
        garantirColuna($pdo, 'equip_manutencao', 'usuario_id', 'INT UNSIGNED NULL');
    });
    $passo('índices agendamentos', function () use ($pdo) {
        garantirColuna($pdo, 'agendamentos', 'vaga_ativa', "TINYINT GENERATED ALWAYS AS (IF(status_confirmacao = 'Cancelado', NULL, 1)) STORED");
        garantirIndice($pdo, 'agendamentos', 'uq_lab_data_periodo_ativa', 'lab, data, periodo, vaga_ativa', true);
        if (indiceExiste($pdo, 'agendamentos', 'uq_lab_data_periodo')) {
            $pdo->exec('ALTER TABLE agendamentos DROP INDEX uq_lab_data_periodo');   // o índice antigo não deixava reservar de novo um horário cancelado
        }
        garantirIndice($pdo, 'agendamentos', 'idx_dono', 'dono_email');
        garantirIndice($pdo, 'agendamentos', 'idx_status_confirmacao', 'status_confirmacao');
        garantirIndice($pdo, 'agendamentos', 'idx_prazo_confirmacao', 'prazo_confirmacao');
        garantirIndice($pdo, 'agendamentos', 'idx_chamado', 'chamado_id');
    });

    /* dados iniciais (seed) */
    $seed = seedDados();

    $passo('seed laboratorios', function () use ($pdo, $seed) {
        $st = $pdo->prepare('INSERT IGNORE INTO laboratorios (slug, nome, bloco, capacidade, especializacao) VALUES (?,?,?,?,?)');
        foreach ($seed['laboratorios'] as $slug => [$nome, $bloco, $capacidade, $espec]) {
            $st->execute([$slug, $nome, $bloco, $capacidade, $espec]);
        }
    });
    $passo('seed turmas', function () use ($pdo, $seed) {
        $st = $pdo->prepare('INSERT IGNORE INTO turmas (nome_curso, codigo_turma, turno) VALUES (?,?,?)');
        foreach ($seed['turmas'] as [$curso, $codigo, $turno]) {
            $st->execute([$curso, $codigo, $turno]);
        }
    });
    $passo('seed equipamentos', function () use ($pdo, $seed) {
        $achaLab = $pdo->prepare('SELECT id FROM laboratorios WHERE slug = ?');
        $insere  = $pdo->prepare('INSERT IGNORE INTO equipamentos (laboratorio_id, nome, patrimonio, quantidade, status) VALUES (?,?,?,1,?)');
        foreach ($seed['equipamentos'] as $codigo => [$nome, $slugLab, $status]) {   // a ordem define os ids 1, 2, 3
            $achaLab->execute([$slugLab]);
            $labId = $achaLab->fetchColumn();
            if ($labId !== false) $insere->execute([(int)$labId, $nome, $codigo, $status]);
        }
    });
    $passo('seed usuarios', function () use ($pdo, $seed) {
        $existe = $pdo->prepare('SELECT COUNT(*) FROM usuarios WHERE email = ?');
        $turma  = $pdo->prepare('SELECT id FROM turmas WHERE codigo_turma = ?');
        $insere = $pdo->prepare('INSERT INTO usuarios (nome, email, senha_hash, perfil, matricula, turma_id, foto_perfil) VALUES (?,?,?,?,?,?,?)');
        foreach ($seed['usuarios'] as [$nome, $email, $senha, $perfil, $matricula, $codigoTurma, $foto]) {   // $senha = hash
            $existe->execute([$email]);
            if ((int)$existe->fetchColumn() > 0) continue;
            $turmaId = null;
            if ($codigoTurma !== null) {
                $turma->execute([$codigoTurma]);
                $achou = $turma->fetchColumn();
                $turmaId = $achou === false ? null : (int)$achou;
            }
            $insere->execute([$nome, $email, $senha, $perfil, $matricula, $turmaId, null]);   // $senha já é o hash; a foto vai para o banco no passo 'fotos dos técnicos no banco'
        }
    });
    $passo('fotos dos técnicos no banco', function () use ($pdo, $seed) {
        // as fotos-semente podem estar em banco/fotos_tecnicos/ ou em img/tecnicos/ (a que existir)
        $pastas = [__DIR__ . '/fotos_tecnicos/', dirname(__DIR__) . '/img/tecnicos/'];
        $tipos = ['webp' => 'image/webp', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg'];
        $conta = $pdo->prepare('SELECT id, foto_perfil FROM usuarios WHERE email = ?');
        $tem   = $pdo->prepare('SELECT COUNT(*) FROM usuario_fotos WHERE usuario_id = ?');
        foreach ($seed['usuarios'] as [$nome, $email, $senha, $perfil, $matricula, $codigoTurma, $foto]) {
            if ($foto === '') continue;
            $arquivo = '';
            foreach ($pastas as $pasta) {
                if (is_file($pasta . basename($foto))) { $arquivo = $pasta . basename($foto); break; }
            }
            $ext = strtolower(pathinfo($arquivo, PATHINFO_EXTENSION));
            if ($arquivo === '' || !isset($tipos[$ext])) continue;
            $conta->execute([$email]);
            $u = $conta->fetch();
            if (!$u) continue;
            $tem->execute([(int)$u['id']]);
            if ((int)$tem->fetchColumn() > 0) continue;                                     // já tem foto no banco (inclusive uma enviada pela própria pessoa)
            $atual = (string)($u['foto_perfil'] ?? '');
            // sem linha em usuario_fotos, 'foto.php?...' é referência quebrada (banco copiado de outro PC): restaura.
            // Só não mexe se a pessoa apontou para outro tipo de caminho.
            if ($atual !== '' && !str_starts_with($atual, 'img/tecnicos/') && !str_starts_with($atual, 'foto.php?')) continue;
            $dados = (string)file_get_contents($arquivo);
            $ins = $pdo->prepare('INSERT INTO usuario_fotos (usuario_id, tipo, dados) VALUES (?, ?, ?)');
            $ins->bindValue(1, (int)$u['id'], PDO::PARAM_INT);
            $ins->bindValue(2, $tipos[$ext]);
            $ins->bindValue(3, $dados, PDO::PARAM_LOB);
            $ins->execute();
            $pdo->prepare('UPDATE usuarios SET foto_perfil = ? WHERE id = ?')
                ->execute(['foto.php?id=' . (int)$u['id'] . '&v=' . substr(sha1($dados), 0, 8), (int)$u['id']]);
        }
    });
    $passo('seed tokens_acesso', function () use ($pdo, $seed) {
        $st = $pdo->prepare('INSERT IGNORE INTO tokens_acesso (perfil, token_hash) VALUES (?, ?)');
        foreach ($seed['tokens'] as $perfil => $hash) {
            $st->execute([$perfil, $hash]);
        }
    });
    $passo('seed horarios_fixos', function () use ($pdo, $seed) {
        if ((int)$pdo->query('SELECT COUNT(*) FROM horarios_fixos')->fetchColumn() > 0) return;   // já tem: não mexe
        $st = $pdo->prepare('INSERT IGNORE INTO horarios_fixos (lab, dia, periodo, turma, resp, equip, sem_checkin) VALUES (?,?,?,?,?,?,?)');
        foreach ($seed['horarios_fixos'] as $h) {
            $st->execute([$h['lab'], $h['dia'], $h['periodo'], $h['turma'], $h['resp'], implode(',', $h['equip']), empty($h['checkin']) && array_key_exists('checkin', $h) ? 1 : 0]);
        }
    });

    $passo('laboratórios 1 e 2 (nomes formais)', function () use ($pdo) {
        $antigos = [
            'redes'       => ['Lab de Redes',          'Laboratório de Redes 1'],
            'eletronica'  => ['Lab de Eletrônica',     'Laboratório de Eletrônica 1'],
            'automacao'   => ['Lab de Automação',      'Laboratório de Automação 1'],
            'informatica' => ['Lab de Informática 2',  'Laboratório de Informática 1'],
        ];
        $st = $pdo->prepare('UPDATE laboratorios SET nome = ? WHERE slug = ? AND nome = ?');
        foreach ($antigos as $slug => [$velho, $novo]) $st->execute([$novo, $slug, $velho]);
    });
    $passo('equipamentos de cada tipo de laboratório', function () use ($pdo) {
        $pdo->exec("UPDATE equipamentos e
                    JOIN laboratorios de   ON de.id = e.laboratorio_id AND de.slug = 'informatica'
                    JOIN laboratorios para ON para.slug = 'automacao'
                    SET e.laboratorio_id = para.id
                    WHERE e.patrimonio = 'IMP-3D'");
        $pdo->exec("UPDATE horarios_fixos SET equip = '' WHERE lab = 'informatica' AND equip = 'OSC-02'");
    });

    $passo('professores reais nos horários fixos de exibição', function () use ($pdo) {
        $ficticios = ['Prof. Bruno Dias', 'Profa. Ana Souza', 'Profa. Renata Cardoso', 'Prof. Paulo Mendes', 'Prof. Marcos Tavares',
                      'Prof. André Nunes', 'Prof. Lucas Pereira', 'Profa. Beatriz Lima', 'Prof. Rafael Alves', 'Profa. Carla Dias', 'Prof. Henrique Souza'];
        $porTurma = [
            'ADS 2A' => 'Prof. William Reis',
            'ADS 3C' => 'Prof. William Reis',
            'Automação 3A' => 'Prof. Gustavo Paiva',
            'ELT 2A' => 'Prof. Rodrigo Alvarez',
            'ELT 3B' => 'Prof. Rodrigo Alvarez',
            'Eletrônica 1A' => 'Prof. Gustavo Paiva',
            'Eletrônica 2C' => 'Prof. Gustavo Paiva',
            'INF 1A' => 'Prof. Rodrigo Alvarez',
            'INF 2A' => 'Prof. Rodrigo Alvarez',
            'INF 3B' => 'Prof. Rodrigo Alvarez',
            'Mecatrônica 2B' => 'Prof. Gustavo Paiva',
            'Mecatrônica 3B' => 'Prof. Gustavo Paiva',
            'Projeto Integrador' => 'Prof. Rodrigo Alvarez',
            'Projeto Integrador B' => 'Prof. Rodrigo Alvarez',
            'Redes 3B' => 'Prof. William Reis',
            'SI 4A' => 'Prof. William Reis',
            'TADS 1A' => 'Prof. Rodrigo Alvarez'
        ];
        $marcas = implode(',', array_fill(0, count($ficticios), '?'));
        $st = $pdo->prepare("UPDATE horarios_fixos SET resp = ? WHERE turma = ? AND resp IN ($marcas)");
        foreach ($porTurma as $turma => $professor) $st->execute(array_merge([$professor, $turma], $ficticios));

    });

    $passo('turmas por curso, semestre e período', function () use ($pdo) {
        $horariosFixos = [
            'INF 1A' => '1MD',
            'ELT 3B' => '3TC',
            'INF 2A' => '2TD',
            'ELT 2A' => '2MD',
            'TADS 1A' => '3MD',
            'Projeto Integrador' => '4TD',
            'Projeto Integrador B' => '4NC',
            'INF 3B' => '4MD',
            'ADS 2A' => '2MC',
            'SI 4A' => '4TC',
            'Redes 3B' => '3MC',
            'ADS 3C' => '3TD',
            'Eletrônica 1A' => '1MA',
            'Mecatrônica 2B' => '2TM',
            'Eletrônica 2C' => '2NA',
            'Automação 3A' => '3MA',
            'Mecatrônica 3B' => '3TM'
        ];
        $st = $pdo->prepare('UPDATE horarios_fixos SET turma = ? WHERE turma = ?');
        foreach ($horariosFixos as $velha => $nova) $st->execute([$nova, $velha]);

        $pdo->exec("DELETE FROM turmas WHERE codigo_turma NOT REGEXP '^[1-4][MTN][AMDC]$'
                    AND id NOT IN (SELECT turma_id FROM usuarios WHERE turma_id IS NOT NULL)");
    });

    $passo('agenda com um horário por dia + novos professores', function () use ($pdo, $seed) {
        $chave = fn (array $h): string => implode('|', [$h['lab'], $h['dia'], $h['periodo'], $h['turma'], $h['resp']]);
        $doSeed = array_map($chave, $seed['horarios_fixos']);
        $doBanco = array_map($chave, $pdo->query('SELECT lab, dia, periodo, turma, resp FROM horarios_fixos')->fetchAll());
        sort($doSeed); sort($doBanco);
        if ($doSeed === $doBanco) return;
        $pdo->beginTransaction();
        try {
            $pdo->exec('DELETE FROM horarios_fixos');
            $ins = $pdo->prepare('INSERT INTO horarios_fixos (lab, dia, periodo, turma, resp, equip, sem_checkin) VALUES (?,?,?,?,?,?,?)');
            foreach ($seed['horarios_fixos'] as $h) {
                $ins->execute([$h['lab'], $h['dia'], $h['periodo'], $h['turma'], $h['resp'], implode(',', $h['equip']),
                               array_key_exists('checkin', $h) && empty($h['checkin']) ? 1 : 0]);
            }
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    });

    /* chaves estrangeiras */
    $passo('fk agendamentos', function () use ($pdo) {
        garantirChaveEstrangeira($pdo, 'agendamentos', 'fk_agendamentos_usuario',
            'FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON UPDATE CASCADE ON DELETE SET NULL');
        garantirChaveEstrangeira($pdo, 'agendamentos', 'fk_agendamentos_lab',
            'FOREIGN KEY (lab) REFERENCES laboratorios(slug) ON UPDATE CASCADE ON DELETE RESTRICT');
    });
    $passo('fk equip_manutencao', function () use ($pdo) {
        garantirChaveEstrangeira($pdo, 'equip_manutencao', 'fk_manutencao_equip',
            'FOREIGN KEY (equip_id) REFERENCES equipamentos(id) ON UPDATE CASCADE ON DELETE CASCADE');
        garantirChaveEstrangeira($pdo, 'equip_manutencao', 'fk_manutencao_usuario',
            'FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON UPDATE CASCADE ON DELETE SET NULL');
    });

    /* migração de dados de versões antigas */
    $passo('equipamentos das reservas', function () use ($pdo) {
        $achaId = $pdo->prepare('SELECT id FROM equipamentos WHERE patrimonio = ?');
        $liga   = $pdo->prepare('INSERT IGNORE INTO agendamento_equipamentos (agendamento_id, equipamento_id) VALUES (?, ?)');
        $linhas = $pdo->query("SELECT id, equip FROM agendamentos WHERE equip <> ''")->fetchAll();
        foreach ($linhas as $l) {
            foreach (array_filter(array_map('trim', explode(',', $l['equip']))) as $codigo) {
                $achaId->execute([$codigo]);
                $equipId = $achaId->fetchColumn();
                if ($equipId !== false) $liga->execute([(int)$l['id'], (int)$equipId]);
            }
            $pdo->prepare("UPDATE agendamentos SET equip = '' WHERE id = ?")->execute([(int)$l['id']]);
        }
    });
    $passo('manutenção', function () use ($pdo) {
        // equipamentos.status e equip_manutencao precisam concordar
        $pdo->exec("UPDATE equipamentos e JOIN equip_manutencao m ON m.equip_id = e.id SET e.status = 'manutencao' WHERE e.status <> 'manutencao'");
        $pdo->exec("INSERT IGNORE INTO equip_manutencao (equip_id) SELECT id FROM equipamentos WHERE status = 'manutencao'");
    });

    /* contas de demonstração (removidas: o acesso sem conta agora é o de visitante) */
    $passo('remover contas de demonstração', function () use ($pdo) {
        $emails = ['nicolas.bonetti@labschedule.edu.br', 'william.reis@labschedule.edu.br', 'tecnico@labschedule.edu.br'];
        $marcas = implode(',', array_fill(0, count($emails), '?'));
        $pdo->prepare("DELETE FROM agendamentos WHERE dono_email IN ($marcas)")->execute($emails);   // reservas de exemplo dessas contas
        $pdo->prepare("DELETE FROM usuarios WHERE email IN ($marcas)")->execute($emails);
    });

    /* pedidos de suporte da tela de login: além de e-mail/senha/token, termos e site */
    $passo('tipos de solicitacoes_acesso', function () use ($pdo) {
        $pdo->exec("ALTER TABLE solicitacoes_acesso MODIFY COLUMN tipo ENUM('E-mail', 'Senha', 'Token', 'Termos', 'Site') NOT NULL");
    });

    /* diário: turma e destinatário */
    $passo('diário: turma e destinatário', function () use ($pdo) {
        garantirColuna($pdo, 'diario', 'turma', 'VARCHAR(40) NULL');
        garantirColuna($pdo, 'diario', 'usuario_alvo', 'INT UNSIGNED NULL');
    });

    if ($erros === 0) {
        $pdo->prepare('INSERT INTO schema_versao (id, versao) VALUES (1, ?) ON DUPLICATE KEY UPDATE versao = VALUES(versao)')
            ->execute([BANCO_VERSAO]);
    }
    return $erros === 0;
}
