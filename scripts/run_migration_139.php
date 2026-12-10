<?php
/**
 * Aplica a migration 139: pasta digital da embarcacao (Frente 3).
 * Seguro para reexecucao: verifica colunas e tabela antes de criar e
 * registra a versao em schema_migrations.
 *
 * Execute manualmente no ambiente de destino APOS backup do banco:
 * php scripts/run_migration_139.php
 *
 * NAO executar em producao sem a decisao formal da empresa sobre o
 * provedor da pasta digital — esta migration so cria o campo de LINK e
 * a tabela de auditoria; nao migra arquivos nem acopla provedor.
 */
require_once __DIR__ . '/../config.php';

$versao = '139_pasta_digital_embarcacao.sql';

try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS schema_migrations (
        versao VARCHAR(255) PRIMARY KEY,
        executado_em DATETIME DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $stmtMigracao = $pdo->prepare('SELECT COUNT(*) FROM schema_migrations WHERE versao = :versao');
    $stmtMigracao->execute([':versao' => $versao]);
    if ((int)$stmtMigracao->fetchColumn() > 0) {
        echo "Migration 139 ja esta registrada. Nada a fazer.\n";
        exit(0);
    }

    $colunas = [
        'pasta_digital_url' => "VARCHAR(1000) NULL DEFAULT NULL",
        'pasta_digital_atualizado_em' => "DATETIME NULL DEFAULT NULL",
        'pasta_digital_atualizado_por' => "CHAR(36) NULL DEFAULT NULL",
    ];

    foreach ($colunas as $nome => $definicao) {
        $stmtColuna = $pdo->prepare("
            SELECT COUNT(*)
            FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = 'embarcacoes'
              AND COLUMN_NAME = :coluna
        ");
        $stmtColuna->execute([':coluna' => $nome]);
        if ((int)$stmtColuna->fetchColumn() === 0) {
            $pdo->exec("ALTER TABLE embarcacoes ADD COLUMN {$nome} {$definicao}");
            echo "Coluna {$nome} criada.\n";
        } else {
            echo "Coluna {$nome} ja existe.\n";
        }
    }

    $pdo->exec("CREATE TABLE IF NOT EXISTS embarcacao_pasta_digital_historico (
        id CHAR(36) NOT NULL PRIMARY KEY,
        embarcacao_id CHAR(36) NOT NULL,
        url_anterior VARCHAR(1000) NULL DEFAULT NULL,
        url_nova VARCHAR(1000) NULL DEFAULT NULL,
        alterado_por CHAR(36) NULL DEFAULT NULL,
        alterado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_pasta_hist_embarcacao (embarcacao_id),
        INDEX idx_pasta_hist_alterado_em (alterado_em)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
    echo "Tabela embarcacao_pasta_digital_historico verificada.\n";

    $stmtRegistro = $pdo->prepare('INSERT IGNORE INTO schema_migrations (versao) VALUES (:versao)');
    $stmtRegistro->execute([':versao' => $versao]);
    echo "Migration 139 aplicada e registrada com sucesso.\n";
} catch (Throwable $e) {
    error_log('Erro na migration 139: ' . $e->getMessage());
    fwrite(STDERR, 'Falha na migration 139: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}
