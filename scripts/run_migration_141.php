<?php
/**
 * Aplica a migration 141: Frente 2 - RH, licenças e permissões.
 * Apenas semeia permissões em usuario_permissoes (INSERT IGNORE com
 * SELECT); não cria tabelas. Reutiliza escritorios (077),
 * usuario_escritorios (078), usuario_permissoes e rh_licencas (138).
 * Seguro para reexecucao: INSERT IGNORE + PK (usuario_id, permissao)
 * preserva qualquer negação explícita já configurada (permitido=0).
 * Ordem importa: gerenciar=1 (quem já gerencia usuários) antes de
 * gerenciar=0 (vistoriadores/analistas sem gestão explícita).
 *
 * Execute manualmente no ambiente de destino APOS backup do banco:
 * php scripts/run_migration_141.php
 */
require_once __DIR__ . '/../config.php';

$versao = '141_rh_frente2_permissoes.sql';

try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS schema_migrations (
        versao VARCHAR(255) PRIMARY KEY,
        executado_em DATETIME DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $stmtMigracao = $pdo->prepare('SELECT COUNT(*) FROM schema_migrations WHERE versao = :versao');
    $stmtMigracao->execute([':versao' => $versao]);
    if ((int)$stmtMigracao->fetchColumn() > 0) {
        echo "Migration 141 ja esta registrada. Nada a fazer.\n";
        exit(0);
    }

    // Ver licenças (rh_licencas): vistoriadores e analistas veem as próprias.
    $n1 = $pdo->exec("INSERT IGNORE INTO usuario_permissoes (usuario_id, permissao, permitido)
        SELECT id, 'rh_licencas', 1 FROM usuarios WHERE cargo IN ('VISTORIADOR', 'ANALISTA') AND excluido_em IS NULL");
    echo "rh_licencas p/ vistoriadores/analistas: {$n1} linha(s).\n";

    // Ver licenças: quem já gerencia usuários também vê licenças (gestores RH).
    $n2 = $pdo->exec("INSERT IGNORE INTO usuario_permissoes (usuario_id, permissao, permitido)
        SELECT usuario_id, 'rh_licencas', 1 FROM usuario_permissoes WHERE permissao = 'usuarios' AND permitido = 1");
    echo "rh_licencas p/ gestores de usuarios: {$n2} linha(s).\n";

    // Gerenciar licenças: quem já gerencia usuários continua gerenciando.
    $n3 = $pdo->exec("INSERT IGNORE INTO usuario_permissoes (usuario_id, permissao, permitido)
        SELECT usuario_id, 'rh_licencas_gerenciar', 1 FROM usuario_permissoes WHERE permissao = 'usuarios' AND permitido = 1");
    echo "rh_licencas_gerenciar=1 p/ gestores de usuarios: {$n3} linha(s).\n";

    // Gerenciar licenças: vistoriadores/analistas sem gestão explícita ficam só com Ver.
    $n4 = $pdo->exec("INSERT IGNORE INTO usuario_permissoes (usuario_id, permissao, permitido)
        SELECT id, 'rh_licencas_gerenciar', 0 FROM usuarios WHERE cargo IN ('VISTORIADOR', 'ANALISTA') AND excluido_em IS NULL");
    echo "rh_licencas_gerenciar=0 p/ vistoriadores/analistas: {$n4} linha(s).\n";

    $stmtRegistro = $pdo->prepare('INSERT IGNORE INTO schema_migrations (versao) VALUES (:versao)');
    $stmtRegistro->execute([':versao' => $versao]);
    echo "Migration 141 aplicada e registrada com sucesso.\n";
} catch (Throwable $e) {
    error_log('Erro na migration 141: ' . $e->getMessage());
    fwrite(STDERR, 'Falha na migration 141: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}
