-- Migration 139: Pasta digital da embarcacao (Frente 3 - Prompts 08/09)
-- Somente o LINK da pasta + auditoria de alteracao. Nenhum provedor de
-- armazenamento e acoplado (Google Drive x servidor proprio e decisao
-- pendente com Neto). Nao ha migracao de arquivos nem novo local de guarda.
-- Aplicar via scripts/run_migration_139.php (idempotente: verifica
-- information_schema antes de cada ALTER e registra em schema_migrations).
-- NUNCA aplicar direto em producao sem backup previo do banco.
ALTER TABLE embarcacoes
    ADD COLUMN pasta_digital_url VARCHAR(1000) NULL DEFAULT NULL,
    ADD COLUMN pasta_digital_atualizado_em DATETIME NULL DEFAULT NULL,
    ADD COLUMN pasta_digital_atualizado_por CHAR(36) NULL DEFAULT NULL;

CREATE TABLE IF NOT EXISTS embarcacao_pasta_digital_historico (
    id CHAR(36) NOT NULL PRIMARY KEY,
    embarcacao_id CHAR(36) NOT NULL,
    url_anterior VARCHAR(1000) NULL DEFAULT NULL,
    url_nova VARCHAR(1000) NULL DEFAULT NULL,
    alterado_por CHAR(36) NULL DEFAULT NULL,
    alterado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_pasta_hist_embarcacao (embarcacao_id),
    INDEX idx_pasta_hist_alterado_em (alterado_em)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
