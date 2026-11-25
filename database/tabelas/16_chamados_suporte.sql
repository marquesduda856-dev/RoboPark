USE integrador;

-- Pedidos de suporte técnico feitos na Ajuda
CREATE TABLE IF NOT EXISTS chamados_suporte (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT UNSIGNED NOT NULL,
    assunto VARCHAR(60) NOT NULL,
    descricao VARCHAR(500) NOT NULL,
    status ENUM('Aberto', 'Em atendimento', 'Resolvido') NOT NULL DEFAULT 'Aberto',
    tecnico_id INT UNSIGNED NULL,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atendido_em DATETIME NULL,
    resolvido_em DATETIME NULL,
    tipo VARCHAR(20) NOT NULL DEFAULT 'suporte',
    solucao VARCHAR(1000) NULL,
    INDEX idx_chamado_status (status, criado_em),
    INDEX idx_chamado_usuario (usuario_id),
    CONSTRAINT fk_chamado_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_chamado_tecnico FOREIGN KEY (tecnico_id) REFERENCES usuarios(id) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB;

-- bancos antigos: o tipo diferencia pedido de suporte ('suporte') de explicação de conta suspensa ('suspensao')
SET @c = (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = 'integrador' AND TABLE_NAME = 'chamados_suporte' AND COLUMN_NAME = 'tipo');
SET @q = IF(@c = 0, 'ALTER TABLE chamados_suporte ADD COLUMN tipo VARCHAR(20) NOT NULL DEFAULT ''suporte''', 'SELECT 1');
PREPARE p FROM @q; EXECUTE p; DEALLOCATE PREPARE p;
