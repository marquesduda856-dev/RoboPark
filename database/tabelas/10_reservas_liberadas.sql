USE integrador;

CREATE TABLE IF NOT EXISTS reservas_liberadas (
    lab VARCHAR(20) NOT NULL,
    data DATE NOT NULL,
    periodo CHAR(1) NOT NULL,
    por VARCHAR(120) NOT NULL DEFAULT '',
    em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (lab, data, periodo)
) ENGINE=InnoDB;