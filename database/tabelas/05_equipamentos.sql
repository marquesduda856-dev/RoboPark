
USE integrador;

CREATE TABLE IF NOT EXISTS equipamentos (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    laboratorio_id INT UNSIGNED NOT NULL,
    nome VARCHAR(100) NOT NULL,
    patrimonio VARCHAR(50) NULL UNIQUE,
    quantidade INT UNSIGNED NOT NULL DEFAULT 1,
    status ENUM(
        'disponivel',
        'em-uso',
        'manutencao'
    ) NOT NULL DEFAULT 'disponivel',

    CONSTRAINT fk_equipamentos_laboratorio
        FOREIGN KEY (laboratorio_id)
        REFERENCES laboratorios(id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
) ENGINE=InnoDB;
