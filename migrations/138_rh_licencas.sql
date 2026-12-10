-- Migration 138: Controle de Licenças Profissionais (RH / Equipe)
CREATE TABLE IF NOT EXISTS rh_licencas (
    id CHAR(36) NOT NULL PRIMARY KEY,
    usuario_id CHAR(36) NOT NULL,
    tipo_documento VARCHAR(100) NOT NULL,
    identificacao VARCHAR(120) DEFAULT NULL,
    orgao_emissor VARCHAR(120) DEFAULT NULL,
    data_emissao DATE DEFAULT NULL,
    data_validade DATE DEFAULT NULL,
    arquivo_path VARCHAR(255) DEFAULT NULL,
    link_comprobatorio VARCHAR(500) DEFAULT NULL,
    observacoes TEXT DEFAULT NULL,
    irregular TINYINT(1) NOT NULL DEFAULT 0,
    criado_por CHAR(36) DEFAULT NULL,
    atualizado_por CHAR(36) DEFAULT NULL,
    criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_rh_licencas_usuario (usuario_id),
    INDEX idx_rh_licencas_validade (data_validade),
    INDEX idx_rh_licencas_irregular (irregular)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS rh_licencas_historico (
    id CHAR(36) NOT NULL PRIMARY KEY,
    licenca_id CHAR(36) NOT NULL,
    usuario_id CHAR(36) NOT NULL,
    acao VARCHAR(40) NOT NULL,
    data_emissao_anterior DATE DEFAULT NULL,
    data_validade_anterior DATE DEFAULT NULL,
    data_emissao_nova DATE DEFAULT NULL,
    data_validade_nova DATE DEFAULT NULL,
    identificacao_anterior VARCHAR(120) DEFAULT NULL,
    identificacao_nova VARCHAR(120) DEFAULT NULL,
    motivo TEXT DEFAULT NULL,
    executado_por CHAR(36) DEFAULT NULL,
    criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_rh_lic_hist_licenca (licenca_id),
    INDEX idx_rh_lic_hist_usuario (usuario_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT IGNORE INTO configuracoes (chave, valor) VALUES
    ('rh_licenca_dias_alerta', '30'),
    ('rh_licenca_politica_vencida', 'ALERTAR');
