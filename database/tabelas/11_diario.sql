
USE integrador;

CREATE TABLE IF NOT EXISTS diario (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    quando DATETIME NOT NULL,
    texto VARCHAR(255) NOT NULL,
    autor VARCHAR(20) NOT NULL,
    autor_nome VARCHAR(120) NOT NULL DEFAULT '',
    KEY idx_quando (quando)
) ENGINE=InnoDB;
