
USE integrador;

-- 1. Criar a tabela caso ainda não exista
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

    status_confirmacao ENUM(
        'Pendente',
        'Confirmado',
        'Cancelado'
    ) NOT NULL DEFAULT 'Pendente',

    prazo_confirmacao DATETIME NULL,
    lembrete_enviado_em DATETIME NULL,
    confirmado_em DATETIME NULL,
    cancelado_em DATETIME NULL,
    cancelado_por VARCHAR(120) NULL,
    usuario_id INT UNSIGNED NULL,
    alunos_faixa VARCHAR(8) NULL,

    criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,

    -- NULL quando a reserva está Cancelada: assim o horário cancelado pode ser reservado de novo
    vaga_ativa TINYINT GENERATED ALWAYS AS (IF(status_confirmacao = 'Cancelado', NULL, 1)) STORED,

    UNIQUE KEY uq_lab_data_periodo_ativa (lab, data, periodo, vaga_ativa),
    INDEX idx_status_confirmacao (status_confirmacao),
    INDEX idx_prazo_confirmacao (prazo_confirmacao)
) ENGINE=InnoDB;


-- 2. Adicionar status_confirmacao se ainda não existir
SET @existe = (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = 'integrador'
      AND TABLE_NAME = 'agendamentos'
      AND COLUMN_NAME = 'status_confirmacao'
);

SET @sql = IF(
    @existe = 0,
    'ALTER TABLE agendamentos ADD COLUMN status_confirmacao ENUM("Pendente","Confirmado","Cancelado") NULL',
    'SELECT "status_confirmacao já existe" AS resultado'
);

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;


-- 3. Considerar os agendamentos antigos como confirmados
-- O id foi incluído para respeitar o Safe Update Mode
UPDATE agendamentos
SET status_confirmacao = 'Confirmado'
WHERE id > 0
  AND status_confirmacao IS NULL;

-- Definir o status inicial dos novos agendamentos
ALTER TABLE agendamentos
MODIFY COLUMN status_confirmacao
ENUM('Pendente', 'Confirmado', 'Cancelado')
NOT NULL DEFAULT 'Pendente';


-- 4. Adicionar os demais campos, se necessário

SET @campos = 'prazo_confirmacao,lembrete_enviado_em,confirmado_em,cancelado_em,cancelado_por,usuario_id';

-- prazo_confirmacao
SET @existe = (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = 'integrador'
    AND TABLE_NAME = 'agendamentos'
    AND COLUMN_NAME = 'prazo_confirmacao'
);

SET @sql = IF(@existe = 0,
    'ALTER TABLE agendamentos ADD COLUMN prazo_confirmacao DATETIME NULL',
    'SELECT "prazo_confirmacao já existe" AS resultado'
);

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;


-- lembrete_enviado_em
SET @existe = (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = 'integrador'
    AND TABLE_NAME = 'agendamentos'
    AND COLUMN_NAME = 'lembrete_enviado_em'
);

SET @sql = IF(@existe = 0,
    'ALTER TABLE agendamentos ADD COLUMN lembrete_enviado_em DATETIME NULL',
    'SELECT "lembrete_enviado_em já existe" AS resultado'
);

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;


-- confirmado_em
SET @existe = (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = 'integrador'
    AND TABLE_NAME = 'agendamentos'
    AND COLUMN_NAME = 'confirmado_em'
);

SET @sql = IF(@existe = 0,
    'ALTER TABLE agendamentos ADD COLUMN confirmado_em DATETIME NULL',
    'SELECT "confirmado_em já existe" AS resultado'
);

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;


-- cancelado_em
SET @existe = (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = 'integrador'
    AND TABLE_NAME = 'agendamentos'
    AND COLUMN_NAME = 'cancelado_em'
);

SET @sql = IF(@existe = 0,
    'ALTER TABLE agendamentos ADD COLUMN cancelado_em DATETIME NULL',
    'SELECT "cancelado_em já existe" AS resultado'
);

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;


-- cancelado_por
SET @existe = (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = 'integrador'
    AND TABLE_NAME = 'agendamentos'
    AND COLUMN_NAME = 'cancelado_por'
);

SET @sql = IF(@existe = 0,
    'ALTER TABLE agendamentos ADD COLUMN cancelado_por VARCHAR(120) NULL',
    'SELECT "cancelado_por já existe" AS resultado'
);

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;


-- usuario_id
SET @existe = (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = 'integrador'
    AND TABLE_NAME = 'agendamentos'
    AND COLUMN_NAME = 'usuario_id'
);

SET @sql = IF(@existe = 0,
    'ALTER TABLE agendamentos ADD COLUMN usuario_id INT UNSIGNED NULL',
    'SELECT "usuario_id já existe" AS resultado'
);

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;


-- 5. Criar índices somente se ainda não existirem

SET @existe = (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS
    WHERE TABLE_SCHEMA = 'integrador'
    AND TABLE_NAME = 'agendamentos'
    AND INDEX_NAME = 'idx_status_confirmacao'
);

SET @sql = IF(@existe = 0,
    'CREATE INDEX idx_status_confirmacao ON agendamentos(status_confirmacao)',
    'SELECT "Índice de status já existe" AS resultado'
);

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;


SET @existe = (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS
    WHERE TABLE_SCHEMA = 'integrador'
    AND TABLE_NAME = 'agendamentos'
    AND INDEX_NAME = 'idx_prazo_confirmacao'
);

SET @sql = IF(@existe = 0,
    'CREATE INDEX idx_prazo_confirmacao ON agendamentos(prazo_confirmacao)',
    'SELECT "Índice de prazo já existe" AS resultado'
);

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;


-- 6. Pedido de agendamento para 32+ alunos (o técnico aceita ou recusa em Chamados)
--    mais32 = 1: pedido de 32+ · justificativa: explicação · chamado_id: chamado que guarda o pedido

SET @existe = (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = 'integrador' AND TABLE_NAME = 'agendamentos' AND COLUMN_NAME = 'mais32'
);
SET @sql = IF(@existe = 0,
    'ALTER TABLE agendamentos ADD COLUMN mais32 TINYINT(1) NOT NULL DEFAULT 0',
    'SELECT "mais32 já existe" AS resultado'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @existe = (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = 'integrador' AND TABLE_NAME = 'agendamentos' AND COLUMN_NAME = 'justificativa'
);
SET @sql = IF(@existe = 0,
    'ALTER TABLE agendamentos ADD COLUMN justificativa VARCHAR(300) NULL',
    'SELECT "justificativa já existe" AS resultado'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @existe = (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = 'integrador' AND TABLE_NAME = 'agendamentos' AND COLUMN_NAME = 'chamado_id'
);
SET @sql = IF(@existe = 0,
    'ALTER TABLE agendamentos ADD COLUMN chamado_id INT UNSIGNED NULL',
    'SELECT "chamado_id já existe" AS resultado'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @existe = (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS
    WHERE TABLE_SCHEMA = 'integrador' AND TABLE_NAME = 'agendamentos' AND INDEX_NAME = 'idx_chamado'
);
SET @sql = IF(@existe = 0,
    'CREATE INDEX idx_chamado ON agendamentos(chamado_id)',
    'SELECT "Índice de chamado já existe" AS resultado'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- 7. 32+ aceito pelo técnico: o agendamento continua Pendente até o professor confirmar o uso
--    mais32_aceito_em: quando o técnico aceitou o pedido

SET @existe = (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = 'integrador' AND TABLE_NAME = 'agendamentos' AND COLUMN_NAME = 'mais32_aceito_em'
);
SET @sql = IF(@existe = 0,
    'ALTER TABLE agendamentos ADD COLUMN mais32_aceito_em DATETIME NULL',
    'SELECT "mais32_aceito_em já existe" AS resultado'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
