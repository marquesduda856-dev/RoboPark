USE integrador;

-- Plantão do técnico (bater o ponto)
CREATE TABLE IF NOT EXISTS plantoes (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT UNSIGNED NOT NULL,
    entrada_em DATETIME NOT NULL,
    saida_em DATETIME NULL,
    encerrado_auto TINYINT(1) NOT NULL DEFAULT 0,
    saida_pendente_em DATETIME NULL, -- aba do site fechada: encerra se não voltar dentro de 25 s
    -- 1 enquanto o plantão está aberto, NULL depois: o índice único abaixo impede dois plantões abertos para o mesmo técnico
    aberto TINYINT GENERATED ALWAYS AS (IF(saida_em IS NULL, 1, NULL)) STORED,
    UNIQUE KEY uq_plantao_aberto (usuario_id, aberto),
    INDEX idx_plantao_entrada (entrada_em),
    CONSTRAINT fk_plantao_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB;
