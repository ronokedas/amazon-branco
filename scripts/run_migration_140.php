<?php
/**
 * Aplica a migration 140: historico de reagendamento + regra do calendario.
 * Seguro para reexecucao: verifica tabela, chave de configuracao e registro.
 *
 * Execute manualmente no ambiente de destino apos backup do banco:
 * php scripts/run_migration_140.php
 */
require_once __DIR__ . '/../config.php';

$versao = '140_calendario_vistorias_historico.sql';

try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS schema_migrations (
        versao VARCHAR(255) PRIMARY KEY,
        executado_em DATETIME DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $stmtMigracao = $pdo->prepare('SELECT COUNT(*) FROM schema_migrations WHERE versao = :versao');
    $stmtMigracao->execute([':versao' => $versao]);
    if ((int)$stmtMigracao->fetchColumn() > 0) {
        echo "Migration 140 ja esta registrada. Nada a fazer.\n";
        exit(0);
    }

    $pdo->exec("CREATE TABLE IF NOT EXISTS agendamentos_historico (
        id CHAR(36) NOT NULL DEFAULT (UUID()),
        agendamento_id CHAR(36) NOT NULL,
        data_anterior DATE DEFAULT NULL,
        hora_anterior TIME DEFAULT NULL,
        data_nova DATE DEFAULT NULL,
        hora_nova TIME DEFAULT NULL,
        motivo VARCHAR(500) NOT NULL,
        alterado_por CHAR(36) DEFAULT NULL,
        criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        KEY idx_hist_agendamento (agendamento_id, criado_em),
        CONSTRAINT fk_hist_agendamento FOREIGN KEY (agendamento_id) REFERENCES agendamentos (id) ON DELETE CASCADE,
        CONSTRAINT fk_hist_alterado_por FOREIGN KEY (alterado_por) REFERENCES usuarios (id) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
    echo "Tabela agendamentos_historico verificada/criada.\n";

    $regra = json_encode([
        'critica' => ['exigencia_as_pendente', 'vistoria_retorno_as_ou_reprovada', 'retorno_exigencias_pendente'],
        'resolvida' => ['vistoria_aprovada_com_exigencias_resolvidas', 'retorno_concluido'],
        'observacao' => 'Regra pendente de confirmacao com a operacao (reuniao 07/12/2026, transcricao ambigua ~02:19 v3). Nao existe status literal S. Critica = exigencia A/S pendente na vistoria mais recente, ou vistoria RETORNO_AS/REPROVADA, ou retorno de exigencias pendente de agendamento. Resolvida = vistoria APROVADA/APROVADA_COM_EXIGENCIAS sem A/S pendente e com exigencias ja registradas, ou retorno CONCLUIDO.',
    ], JSON_UNESCAPED_UNICODE);
    $stmtCfg = $pdo->prepare("INSERT IGNORE INTO configuracoes (chave, valor, descricao) VALUES ('calendario_regra_critica', :valor, :descricao)");
    $stmtCfg->execute([
        ':valor' => $regra,
        ':descricao' => 'Regra do calendario de vistorias (JSON): o que conta como situacao critica e resolvida. Amarelo = normal.',
    ]);
    echo $stmtCfg->rowCount() > 0 ? "Chave calendario_regra_critica criada.\n" : "Chave calendario_regra_critica ja existia (preservada).\n";

    $stmtRegistro = $pdo->prepare('INSERT INTO schema_migrations (versao) VALUES (:versao)');
    $stmtRegistro->execute([':versao' => $versao]);
    echo "Migration 140 registrada.\n";
} catch (Throwable $e) {
    error_log('Erro na migration 140: ' . $e->getMessage());
    echo 'ERRO: ' . $e->getMessage() . "\n";
    exit(1);
}
