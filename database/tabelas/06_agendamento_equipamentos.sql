
USE integrador;

CREATE TABLE IF NOT EXISTS agendamento_equipamentos (
    agendamento_id INT UNSIGNED NOT NULL,
    equipamento_id INT UNSIGNED NOT NULL,
    quantidade INT UNSIGNED NOT NULL DEFAULT 1,

    PRIMARY KEY (agendamento_id, equipamento_id),

    CONSTRAINT fk_ae_agendamento
        FOREIGN KEY (agendamento_id)
        REFERENCES agendamentos(id)
        ON UPDATE CASCADE
        ON DELETE CASCADE,

    CONSTRAINT fk_ae_equipamento
        FOREIGN KEY (equipamento_id)
        REFERENCES equipamentos(id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
) ENGINE=InnoDB;
