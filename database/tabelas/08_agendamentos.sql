
USE integrador;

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

    criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,

    UNIQUE KEY uq_lab_data_periodo (lab, data, periodo),
    INDEX idx_status_confirmacao (status_confirmacao),
    INDEX idx_prazo_confirmacao (prazo_confirmacao)
) ENGINE=InnoDB;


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


UPDATE agendamentos
SET status_confirmacao = 'Confirmado'
WHERE id > 0
  AND status_confirmacao IS NULL;

ALTER TABLE agendamentos
MODIFY COLUMN status_confirmacao
ENUM('Pendente', 'Confirmado', 'Cancelado')
NOT NULL DEFAULT 'Pendente';


SET @campos = 'prazo_confirmacao,lembrete_enviado_em,confirmado_em,cancelado_em,cancelado_por,usuario_id';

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
