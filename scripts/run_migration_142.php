<?php
/**
 * Aplica a migration 142: marcador is_teste em clientes e embarcacoes.
 * Seguro para reexecucao: verifica colunas, indices e registro da migration.
 *
 * Execute manualmente no ambiente de destino apos backup do banco:
 * php scripts/run_migration_142.php
 */
require_once __DIR__ . '/../config.php';

$versao = '142_is_teste_limpeza_seletiva.sql';

function colunaExiste142(PDO $pdo, string $tabela, string $coluna): bool
{
    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = :tabela
          AND COLUMN_NAME = :coluna
    ");
    $stmt->execute([':tabela' => $tabela, ':coluna' => $coluna]);
    return (int)$stmt->fetchColumn() > 0;
}

function indiceExiste142(PDO $pdo, string $tabela, string $indice): bool
{
    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = :tabela
          AND INDEX_NAME = :indice
    ");
    $stmt->execute([':tabela' => $tabela, ':indice' => $indice]);
    return (int)$stmt->fetchColumn() > 0;
}

try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS schema_migrations (
        versao VARCHAR(255) PRIMARY KEY,
        executado_em DATETIME DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $stmtMigracao = $pdo->prepare('SELECT COUNT(*) FROM schema_migrations WHERE versao = :versao');
    $stmtMigracao->execute([':versao' => $versao]);
    if ((int)$stmtMigracao->fetchColumn() > 0) {
        echo "Migration 142 já está registrada. Nada a fazer.\n";
        exit(0);
    }

    foreach (['clientes', 'embarcacoes'] as $tabela) {
        if (!colunaExiste142($pdo, $tabela, 'is_teste')) {
            $pdo->exec("ALTER TABLE `{$tabela}` ADD COLUMN is_teste TINYINT(1) NOT NULL DEFAULT 0");
            echo "Coluna is_teste criada em {$tabela}.\n";
        } else {
            echo "Coluna is_teste já existe em {$tabela}.\n";
        }

        $indice = 'idx_' . $tabela . '_is_teste';
        if (!indiceExiste142($pdo, $tabela, $indice)) {
            $pdo->exec("ALTER TABLE `{$tabela}` ADD INDEX `{$indice}` (is_teste)");
            echo "Índice {$indice} criado.\n";
        } else {
            echo "Índice {$indice} já existe.\n";
        }
    }

    $stmtRegistro = $pdo->prepare('INSERT IGNORE INTO schema_migrations (versao) VALUES (:versao)');
    $stmtRegistro->execute([':versao' => $versao]);
    echo "Migration 142 aplicada e registrada com sucesso.\n";
} catch (Throwable $e) {
    error_log('Erro na migration 142: ' . $e->getMessage());
    fwrite(STDERR, 'Falha na migration 142: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}
