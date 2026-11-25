
USE integrador;

CREATE TABLE IF NOT EXISTS diario_eventos (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,

    tipo_evento ENUM(
        'login',
        'checkin',
        'checkout',
        'aviso_checkin',
        'agendamento_confirmado',
        'agendamento_cancelado',
        'manutencao_iniciada',
        'manutencao_finalizada'
    ) NOT NULL,

    origem ENUM('usuario', 'sistema') NOT NULL,

    -- Usuário que realizou a ação
    usuario_id INT UNSIGNED NULL,
    nome_usuario VARCHAR(100) NULL,
    perfil_usuario ENUM('Aluno', 'Professor', 'Técnico') NULL,

    -- Usuário que recebeu um aviso do sistema
    destinatario_id INT UNSIGNED NULL,
    nome_destinatario VARCHAR(100) NULL,

    -- Dados relacionados ao agendamento
    agendamento_id INT UNSIGNED NULL,
    laboratorio VARCHAR(100) NULL,
    turma VARCHAR(40) NULL,
    data_agendamento DATE NULL,
    periodo CHAR(1) NULL,

    -- Equipamento relacionado à manutenção
    equipamento_id INT UNSIGNED NULL,

    descricao TEXT NULL,

    criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,

    INDEX idx_diario_data (criado_em),
    INDEX idx_diario_tipo (tipo_evento),
    INDEX idx_diario_usuario (usuario_id),
    INDEX idx_diario_agendamento (agendamento_id),

    CONSTRAINT fk_diario_usuario
        FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
        ON UPDATE CASCADE
        ON DELETE SET NULL,

    CONSTRAINT fk_diario_destinatario
        FOREIGN KEY (destinatario_id) REFERENCES usuarios(id)
        ON UPDATE CASCADE
        ON DELETE SET NULL,

    CONSTRAINT fk_diario_agendamento
        FOREIGN KEY (agendamento_id) REFERENCES agendamentos(id)
        ON UPDATE CASCADE
        ON DELETE SET NULL,

    CONSTRAINT fk_diario_equipamento
        FOREIGN KEY (equipamento_id) REFERENCES equipamentos(id)
        ON UPDATE CASCADE
        ON DELETE SET NULL

) ENGINE=InnoDB;
