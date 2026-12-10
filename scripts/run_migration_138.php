<?php
/**
 * Aplica a migration 138: controle de Licenças Profissionais (RH / Equipe).
 * Seguro para reexecucao: CREATE TABLE IF NOT EXISTS + INSERT IGNORE e
 * registro em schema_migrations. As tabelas também são garantidas em
 * tempo de execução por rhLicencaGarantirTabela(); este runner apenas
 * aplica a DDL canônica, semeia as chaves de configuração e registra
 * a versão, para a VPS não depender do fallback.
 *
 * Execute manualmente no ambiente de destino APOS backup do banco:
 * php scripts/run_migration_138.php
 */
require_once __DIR__ . '/../config.php';

$versao = '138_rh_licencas.sql';

try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS schema_migrations (
        versao VARCHAR(255) PRIMARY KEY,
        executado_em DATETIME DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $stmtMigracao = $pdo->prepare('SELECT COUNT(*) FROM schema_migrations WHERE versao = :versao');
    $stmtMigracao->execute([':versao' => $versao]);
    if ((int)$stmtMigracao->fetchColumn() > 0) {
        echo "Migration 138 ja esta registrada. Nada a fazer.\n";
        exit(0);
    }

    $pdo->exec("CREATE TABLE IF NOT EXISTS rh_licencas (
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
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
    echo "Tabela rh_licencas verificada/criada.\n";

    $pdo->exec("CREATE TABLE IF NOT EXISTS rh_licencas_historico (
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
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
    echo "Tabela rh_licencas_historico verificada/criada.\n";

    $stmtCfg = $pdo->prepare("INSERT IGNORE INTO configuracoes (chave, valor) VALUES ('rh_licenca_dias_alerta', '30'), ('rh_licenca_politica_vencida', 'ALERTAR')");
    $stmtCfg->execute();
    echo $stmtCfg->rowCount() > 0 ? "Chaves rh_licenca_* criadas.\n" : "Chaves rh_licenca_* ja existiam (preservadas).\n";

    $stmtRegistro = $pdo->prepare('INSERT IGNORE INTO schema_migrations (versao) VALUES (:versao)');
    $stmtRegistro->execute([':versao' => $versao]);
    echo "Migration 138 aplicada e registrada com sucesso.\n";
} catch (Throwable $e) {
    error_log('Erro na migration 138: ' . $e->getMessage());
    fwrite(STDERR, 'Falha na migration 138: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}
