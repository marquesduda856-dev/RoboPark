
USE integrador;

-- Token da coordenação por perfil (só o hash). Criada e preenchida pela migração (app/banco/migracao.php).
CREATE TABLE IF NOT EXISTS tokens_acesso (
    perfil ENUM('Professor', 'Técnico') NOT NULL PRIMARY KEY,
    token_hash VARCHAR(255) NOT NULL,
    atualizado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;
