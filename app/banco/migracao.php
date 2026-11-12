<?php
require_once __DIR__ . '/seed.php';

const BANCO_VERSAO = 3;

function colunaExiste(PDO $pdo, string $tabela, string $coluna): bool
{
    $st = $pdo->prepare('SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?');
    $st->execute([$tabela, $coluna]);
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
            $GLOBALS['migracao_erros'][] = "$nome: " . $e->getMessage();
            error_log("LabSchedule migração [$nome]: " . $e->getMessage());
        }
    };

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
    UNIQUE KEY uq_lab_data_periodo (lab, data, periodo),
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
    ];
    foreach ($tabelas as $nome => $sql) {
        $passo("tabela $nome", fn () => $pdo->exec($sql));
    }

    $passo('colunas usuarios', function () use ($pdo) {
        garantirColuna($pdo, 'usuarios', 'foto_perfil', 'VARCHAR(255) NULL');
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
        ] as $coluna => $definicao) {
            garantirColuna($pdo, 'agendamentos', $coluna, $definicao);
        }
    });
    $passo('colunas equip_manutencao', function () use ($pdo) {
        garantirColuna($pdo, 'equip_manutencao', 'descricao', 'TEXT NULL');
        garantirColuna($pdo, 'equip_manutencao', 'usuario_id', 'INT UNSIGNED NULL');
    });
    $passo('índices agendamentos', function () use ($pdo) {
        garantirIndice($pdo, 'agendamentos', 'uq_lab_data_periodo', 'lab, data, periodo', true);
        garantirIndice($pdo, 'agendamentos', 'idx_dono', 'dono_email');
        garantirIndice($pdo, 'agendamentos', 'idx_status_confirmacao', 'status_confirmacao');
        garantirIndice($pdo, 'agendamentos', 'idx_prazo_confirmacao', 'prazo_confirmacao');
    });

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
        foreach ($seed['equipamentos'] as $codigo => [$nome, $slugLab, $status]) {
            $achaLab->execute([$slugLab]);
            $labId = $achaLab->fetchColumn();
            if ($labId !== false) $insere->execute([(int)$labId, $nome, $codigo, $status]);
        }
    });
    $passo('seed usuarios', function () use ($pdo, $seed) {
        $existe = $pdo->prepare('SELECT COUNT(*) FROM usuarios WHERE email = ?');
        $turma  = $pdo->prepare('SELECT id FROM turmas WHERE codigo_turma = ?');
        $insere = $pdo->prepare('INSERT INTO usuarios (nome, email, senha_hash, perfil, matricula, turma_id, foto_perfil) VALUES (?,?,?,?,?,?,?)');
        foreach ($seed['usuarios'] as [$nome, $email, $senha, $perfil, $matricula, $codigoTurma, $foto]) {
            $existe->execute([$email]);
            if ((int)$existe->fetchColumn() > 0) continue;
            $turmaId = null;
            if ($codigoTurma !== null) {
                $turma->execute([$codigoTurma]);
                $achou = $turma->fetchColumn();
                $turmaId = $achou === false ? null : (int)$achou;
            }
            $insere->execute([$nome, $email, $senha, $perfil, $matricula, $turmaId, $foto !== '' ? $foto : null]);
        }
    });
    $passo('seed tokens_acesso', function () use ($pdo, $seed) {
        $st = $pdo->prepare('INSERT IGNORE INTO tokens_acesso (perfil, token_hash) VALUES (?, ?)');
        foreach ($seed['tokens'] as $perfil => $hash) {
            $st->execute([$perfil, $hash]);
        }
    });
    $passo('seed horarios_fixos', function () use ($pdo, $seed) {
        if ((int)$pdo->query('SELECT COUNT(*) FROM horarios_fixos')->fetchColumn() > 0) return;
        $st = $pdo->prepare('INSERT IGNORE INTO horarios_fixos (lab, dia, periodo, turma, resp, equip, sem_checkin) VALUES (?,?,?,?,?,?,?)');
        foreach ($seed['horarios_fixos'] as $h) {
            $st->execute([$h['lab'], $h['dia'], $h['periodo'], $h['turma'], $h['resp'], implode(',', $h['equip']), empty($h['checkin']) && array_key_exists('checkin', $h) ? 1 : 0]);
        }
    });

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
        $pdo->exec("UPDATE equipamentos e JOIN equip_manutencao m ON m.equip_id = e.id SET e.status = 'manutencao' WHERE e.status <> 'manutencao'");
        $pdo->exec("INSERT IGNORE INTO equip_manutencao (equip_id) SELECT id FROM equipamentos WHERE status = 'manutencao'");
    });

    $passo('exemplos de demonstração', function () use ($pdo) {
        $fuso = new DateTimeZone('America/Sao_Paulo');
        $diaUtil = function (int $n) use ($fuso): string {
            $d = new DateTime('today', $fuso);
            $sentido = $n < 0 ? '-1 day' : '+1 day';
            for ($resta = abs($n); $resta > 0;) {
                $d->modify($sentido);
                if ((int)$d->format('N') <= 5) $resta--;
            }
            return $d->format('Y-m-d');
        };
        $achaUsuario = $pdo->prepare('SELECT id FROM usuarios WHERE email = ?');
        $idDe = function (string $email) use ($achaUsuario): ?int {
            $achaUsuario->execute([$email]);
            $id = $achaUsuario->fetchColumn();
            return $id === false ? null : (int)$id;
        };

        if ((int)$pdo->query('SELECT COUNT(*) FROM agendamentos')->fetchColumn() === 0) {
            $andre = ['andre.nogueira@labschedule.edu.br', 'Prof. André Nogueira'];
            $carla = ['carla.mendes@labschedule.edu.br',   'Téc. Carla Mendes'];
            $exemplos = [
                ['automacao', $diaUtil(-1), 'n', 'Automação 3A', $andre, ['CLP-01'], '19:04:00', '21:52:00'],
                ['redes',     $diaUtil(-2), 'n', 'ADS 3C',       $andre, [],         null,       null],
                ['automacao', $diaUtil(2),  'n', 'Automação 3A', $andre, ['CLP-01'], null,       null],
                ['redes',     $diaUtil(3),  'n', 'Redes 3B',     $carla, [],         null,       null],
                ['redes',     $diaUtil(4),  'n', 'SI 4A',        $andre, ['SW-03'],  null,       null],
            ];
            $achaEquip = $pdo->prepare('SELECT id FROM equipamentos WHERE patrimonio = ?');
            $liga = $pdo->prepare('INSERT IGNORE INTO agendamento_equipamentos (agendamento_id, equipamento_id) VALUES (?, ?)');
            $insere = $pdo->prepare("INSERT INTO agendamentos (lab, data, periodo, turma, dono_email, resp, usuario_id, status_confirmacao, confirmado_em, checkin_em, checkout_em)
                                     VALUES (?,?,?,?,?,?,?, 'Confirmado', ?, ?, ?)");
            foreach ($exemplos as [$lab, $data, $periodo, $turma, [$email, $resp], $equip, $entrada, $saida]) {
                $insere->execute([$lab, $data, $periodo, $turma, $email, $resp, $idDe($email), date('Y-m-d H:i:s'),
                                  $entrada ? "$data $entrada" : null, $saida ? "$data $saida" : null]);
                $agendamentoId = (int)$pdo->lastInsertId();
                foreach ($equip as $codigo) {
                    $achaEquip->execute([$codigo]);
                    $equipId = $achaEquip->fetchColumn();
                    if ($equipId !== false) $liga->execute([$agendamentoId, (int)$equipId]);
                }
            }
        }

        if ((int)$pdo->query('SELECT COUNT(*) FROM diario')->fetchColumn() === 0) {
            $ontem = $diaUtil(-1);
            $antes = $diaUtil(-2);
            $lab = 'Lab de Automação';
            $linhas = [
                ["$antes 07:41:00", 'Entrou no painel.',                                          'Técnico',   'Carla Mendes'],
                ["$antes 13:20:00", 'Entrou no painel.',                                          'Aluno',     'Bia Santos'],
                ["$antes 19:15:00", 'Aviso enviado: ADS 3C no Lab de Redes passou de 15 min sem check-in.', 'Sistema', ''],
                ["$ontem 18:58:00", 'Entrou no painel.',                                          'Professor', 'André Nogueira'],
                ["$ontem 19:04:00", "Check-in feito: Automação 3A no $lab.",                      'Professor', 'André Nogueira'],
                ["$ontem 21:52:00", "Check-out feito: Automação 3A saiu do $lab.",                'Professor', 'André Nogueira'],
            ];
            $st = $pdo->prepare('INSERT INTO diario (quando, texto, autor, autor_nome) VALUES (?, ?, ?, ?)');
            foreach ($linhas as $l) $st->execute($l);
        }
    });

    if ($erros === 0) {
        $pdo->prepare('INSERT INTO schema_versao (id, versao) VALUES (1, ?) ON DUPLICATE KEY UPDATE versao = VALUES(versao)')
            ->execute([BANCO_VERSAO]);
    }
    return $erros === 0;
}
