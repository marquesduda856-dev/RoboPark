
USE integrador;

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

    CONSTRAINT fk_usuarios_turma
        FOREIGN KEY (turma_id) REFERENCES turmas(id)
        ON UPDATE CASCADE
        ON DELETE SET NULL
) ENGINE=InnoDB;

SET @coluna_existe = (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = 'integrador'
      AND TABLE_NAME = 'usuarios'
      AND COLUMN_NAME = 'foto_perfil'
);

SET @comando = IF(
    @coluna_existe = 0,
    'ALTER TABLE usuarios ADD COLUMN foto_perfil VARCHAR(255) NULL',
    'SELECT "Coluna foto_perfil já existe" AS resultado'
);

PREPARE atualizar_usuarios FROM @comando;
EXECUTE atualizar_usuarios;
DEALLOCATE PREPARE atualizar_usuarios;

