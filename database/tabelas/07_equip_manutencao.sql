
USE integrador;

-- Cria a tabela completa caso ainda não exista
CREATE TABLE IF NOT EXISTS equip_manutencao (
    equip_id INT UNSIGNED NOT NULL PRIMARY KEY,
    desde TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    descricao TEXT NULL,
    usuario_id INT UNSIGNED NULL
) ENGINE=InnoDB;

-- Verifica se a coluna descricao já existe
SET @existe_descricao = (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = 'integrador'
      AND TABLE_NAME = 'equip_manutencao'
      AND COLUMN_NAME = 'descricao'
);

SET @sql_descricao = IF(
    @existe_descricao = 0,
    'ALTER TABLE equip_manutencao ADD COLUMN descricao TEXT NULL',
    'SELECT "Coluna descricao já existe" AS resultado'
);

PREPARE stmt_descricao FROM @sql_descricao;
EXECUTE stmt_descricao;
DEALLOCATE PREPARE stmt_descricao;

-- Verifica se a coluna usuario_id já existe
SET @existe_usuario = (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = 'integrador'
      AND TABLE_NAME = 'equip_manutencao'
      AND COLUMN_NAME = 'usuario_id'
);

SET @sql_usuario = IF(
    @existe_usuario = 0,
    'ALTER TABLE equip_manutencao ADD COLUMN usuario_id INT UNSIGNED NULL',
    'SELECT "Coluna usuario_id já existe" AS resultado'
);

PREPARE stmt_usuario FROM @sql_usuario;
EXECUTE stmt_usuario;
DEALLOCATE PREPARE stmt_usuario;
