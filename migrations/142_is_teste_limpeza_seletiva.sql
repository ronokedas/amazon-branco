-- Aplicar SOMENTE via scripts/run_migration_142.php (idempotente).
-- Nao executar este .sql direto duas vezes: os ALTERs nao tem IF NOT EXISTS no MySQL 8.0.
-- Frente 5 / Prompt 14 (secao 3.13): marcador inequivoco de teste.
-- Adiciona is_teste em clientes e embarcacoes. O restante do escopo de
-- teste e derivado por linhagem (FKs) a partir dessas raizes, nunca por nome.
-- Nao ha bootstrap por nome: nenhum registro existente e marcado
-- automaticamente. A marcacao e feita por id, por pessoa autorizada, na
-- tela de Backup e Limpeza, ou na criacao via preenchimento rapido de
-- dados de teste (modules/embarcacoes).
ALTER TABLE clientes ADD COLUMN is_teste TINYINT(1) NOT NULL DEFAULT 0;
ALTER TABLE clientes ADD INDEX idx_clientes_is_teste (is_teste);
ALTER TABLE embarcacoes ADD COLUMN is_teste TINYINT(1) NOT NULL DEFAULT 0;
ALTER TABLE embarcacoes ADD INDEX idx_embarcacoes_is_teste (is_teste);
