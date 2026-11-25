USE integrador;

-- Pedidos para excluir uma conta de técnico (um técnico pede, OUTRO aprova)
CREATE TABLE IF NOT EXISTS exclusoes_tecnico (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    alvo_id INT UNSIGNED NOT NULL,
    solicitante_id INT UNSIGNED NOT NULL,
    aprovador_id INT UNSIGNED NULL,
    status ENUM('Pendente', 'Aprovada', 'Cancelada') NOT NULL DEFAULT 'Pendente',
    solicitado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    resolvido_em DATETIME NULL,
    -- 1 enquanto o pedido está pendente, NULL depois: o índice único impede dois pedidos pendentes para o mesmo técnico
    pendente TINYINT GENERATED ALWAYS AS (IF(status = 'Pendente', 1, NULL)) STORED,
    UNIQUE KEY uq_exclusao_pendente (alvo_id, pendente),
    INDEX idx_exclusao_status (status, solicitado_em),
    CONSTRAINT fk_exclusao_alvo FOREIGN KEY (alvo_id) REFERENCES usuarios(id) ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_exclusao_solicitante FOREIGN KEY (solicitante_id) REFERENCES usuarios(id) ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_exclusao_aprovador FOREIGN KEY (aprovador_id) REFERENCES usuarios(id) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB;
