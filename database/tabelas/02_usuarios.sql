
USE integrador;

-- Cria a tabela completa caso ainda não exista
CREATE TABLE IF NOT EXISTS usuarios (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(100) NOT NULL,
    email VARCHAR(120) NOT NULL UNIQUE,
    senha_hash VARCHAR(255) NOT NULL,
    perfil ENUM('Aluno', 'Professor', 'Técnico') NOT NULL,
    matricula VARCHAR(30) NULL UNIQUE,
    turma_id INT UNSIGNED NULL,
    foto_perfil VARCHAR(255) NULL,
    suspensa_em DATETIME NULL,
    suspensao_motivo VARCHAR(300) NULL,
    suspensa_por INT UNSIGNED NULL,
    suspensao_resposta VARCHAR(1000) NULL,
    suspensao_resposta_em DATETIME NULL,
    suspensa_ate DATETIME NULL,
    criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,

    INDEX idx_usuarios_turma (turma_id),

    CONSTRAINT fk_usuarios_turma
        FOREIGN KEY (turma_id) REFERENCES turmas(id)
        ON UPDATE CASCADE
        ON DELETE SET NULL
) ENGINE=InnoDB;

-- Verifica se a coluna foto_perfil já existe
SET @coluna_existe = (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = 'integrador'
      AND TABLE_NAME = 'usuarios'
      AND COLUMN_NAME = 'foto_perfil'
);

-- Se não existir, acrescenta automaticamente
SET @comando = IF(
    @coluna_existe = 0,
    'ALTER TABLE usuarios ADD COLUMN foto_perfil VARCHAR(255) NULL',
    'SELECT "Coluna foto_perfil já existe" AS resultado'
);

PREPARE atualizar_usuarios FROM @comando;
EXECUTE atualizar_usuarios;
DEALLOCATE PREPARE atualizar_usuarios;

-- Suspensão de conta (termos de uso, item 10): acrescenta as colunas em bancos antigos
SET @c = (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = 'integrador' AND TABLE_NAME = 'usuarios' AND COLUMN_NAME = 'suspensa_em');
SET @q = IF(@c = 0, 'ALTER TABLE usuarios ADD COLUMN suspensa_em DATETIME NULL', 'SELECT 1');
PREPARE p FROM @q; EXECUTE p; DEALLOCATE PREPARE p;
SET @c = (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = 'integrador' AND TABLE_NAME = 'usuarios' AND COLUMN_NAME = 'suspensao_motivo');
SET @q = IF(@c = 0, 'ALTER TABLE usuarios ADD COLUMN suspensao_motivo VARCHAR(300) NULL', 'SELECT 1');
PREPARE p FROM @q; EXECUTE p; DEALLOCATE PREPARE p;
SET @c = (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = 'integrador' AND TABLE_NAME = 'usuarios' AND COLUMN_NAME = 'suspensa_por');
SET @q = IF(@c = 0, 'ALTER TABLE usuarios ADD COLUMN suspensa_por INT UNSIGNED NULL', 'SELECT 1');
PREPARE p FROM @q; EXECUTE p; DEALLOCATE PREPARE p;
SET @c = (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = 'integrador' AND TABLE_NAME = 'usuarios' AND COLUMN_NAME = 'suspensao_resposta');
SET @q = IF(@c = 0, 'ALTER TABLE usuarios ADD COLUMN suspensao_resposta VARCHAR(1000) NULL', 'SELECT 1');
PREPARE p FROM @q; EXECUTE p; DEALLOCATE PREPARE p;
SET @c = (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = 'integrador' AND TABLE_NAME = 'usuarios' AND COLUMN_NAME = 'suspensao_resposta_em');
SET @q = IF(@c = 0, 'ALTER TABLE usuarios ADD COLUMN suspensao_resposta_em DATETIME NULL', 'SELECT 1');
PREPARE p FROM @q; EXECUTE p; DEALLOCATE PREPARE p;
SET @c = (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = 'integrador' AND TABLE_NAME = 'usuarios' AND COLUMN_NAME = 'suspensa_ate');
SET @q = IF(@c = 0, 'ALTER TABLE usuarios ADD COLUMN suspensa_ate DATETIME NULL', 'SELECT 1');
PREPARE p FROM @q; EXECUTE p; DEALLOCATE PREPARE p;
