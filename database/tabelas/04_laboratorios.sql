
USE integrador;

CREATE TABLE IF NOT EXISTS laboratorios (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    slug VARCHAR(30) NOT NULL UNIQUE,
    nome VARCHAR(100) NOT NULL,
    bloco VARCHAR(50) NOT NULL,
    capacidade INT UNSIGNED NOT NULL,
    especializacao ENUM(
        'Química/Biologia',
        'Eletrônica',
        'TI',
        'Smart Labs',
        'Automação',
        'Redes'
    ) NOT NULL
) ENGINE=InnoDB;
