<?php
/**
 * Frente 5 / Prompt 14: backup verificavel e limpeza seletiva de testes.
 *
 * O comportamento antigo (excluir TODOS os dados operacionais, incluindo
 * clientes reais, sem backup e sem auditoria) foi removido. Este teste
 * trava o novo contrato: clientes nunca sao excluidos, o escopo so aceita
 * registros marcados is_teste = 1 por id, o backup vem antes da execucao
 * e tudo e auditado. Teste estatico (nao toca no banco).
 */

function assertBackupLimpeza(bool $condicao, string $mensagem): void
{
    if (!$condicao) {
        throw new RuntimeException($mensagem);
    }
}

$actions = file_get_contents(__DIR__ . '/../modules/configuracoes/backup_actions.php');
$pagina = file_get_contents(__DIR__ . '/../modules/configuracoes/backup.php');
$limpeza = file_get_contents(__DIR__ . '/../includes/limpeza_testes.php');
$backupSql = file_get_contents(__DIR__ . '/../includes/backup_sql.php');
$migration = __DIR__ . '/../migrations/142_is_teste_limpeza_seletiva.sql';
$runner = __DIR__ . '/../scripts/run_migration_142.php';

assertBackupLimpeza($actions !== false, 'Nao foi possivel ler backup_actions.php.');
assertBackupLimpeza($pagina !== false, 'Nao foi possivel ler backup.php.');
assertBackupLimpeza($limpeza !== false, 'Nao foi possivel ler includes/limpeza_testes.php.');
assertBackupLimpeza($backupSql !== false, 'Nao foi possivel ler includes/backup_sql.php.');
assertBackupLimpeza(is_file($migration), 'Migration 142 nao encontrada.');
assertBackupLimpeza(is_file($runner), 'Runner da migration 142 nao encontrado.');

// 1. A acao de wipe total nao existe mais.
assertBackupLimpeza(
    strpos($actions, "\$action === 'limpar_dados'") === false,
    'A acao limpar_dados (wipe total) ainda existe.'
);
assertBackupLimpeza(
    strpos($actions, 'FOREIGN_KEY_CHECKS = 0') === false,
    'backup_actions ainda desliga FOREIGN_KEY_CHECKS.'
);
assertBackupLimpeza(
    strpos($actions, 'DELETE FROM') === false,
    'backup_actions ainda contem DELETE direto.'
);
assertBackupLimpeza(
    strpos($pagina, 'limpar_dados') === false,
    'A pagina de backup ainda referencia limpar_dados.'
);
assertBackupLimpeza(
    strpos($pagina, 'Excluir todos os dados operacionais') === false,
    'A pagina ainda oferece excluir todos os dados operacionais.'
);

// 2. Novas acoes seletivas existem e o backup vem antes da execucao.
foreach (['previa_limpeza_testes', 'executar_limpeza_testes', 'marcar_teste'] as $acao) {
    assertBackupLimpeza(
        str_contains($actions, "'" . $acao . "'"),
        "A acao {$acao} nao foi encontrada em backup_actions.php."
    );
}
$posExecucao = strpos($actions, "if (\$action === 'executar_limpeza_testes')");
assertBackupLimpeza($posExecucao !== false, 'Bloco executar_limpeza_testes nao encontrado.');
$blocoExecucao = substr($actions, (int)$posExecucao);
assertBackupLimpeza(
    strpos($blocoExecucao, 'criarBackupSql($pdo)') !== false
    && strpos($blocoExecucao, 'criarBackupSql($pdo)') < strpos($blocoExecucao, 'limpezaTestesExecutar('),
    'A execucao da limpeza nao cria backup antes de executar.'
);
assertBackupLimpeza(
    str_contains($pagina, 'Clientes nunca são excluídos'),
    'A pagina nao informa que clientes nunca sao excluidos.'
);
assertBackupLimpeza(
    str_contains($pagina, 'previa_limpeza_testes') && str_contains($pagina, 'executar_limpeza_testes'),
    'A pagina nao tem os formularios de previa e execucao seletiva.'
);

// 3. Backup verificavel: estrutura + checksum (criarBackupSql vive em backup_sql.php).
assertBackupLimpeza(
    str_contains($backupSql, "strpos(\$inicio, 'CREATE TABLE')"),
    'criarBackupSql nao verifica CREATE TABLE no dump.'
);
assertBackupLimpeza(
    str_contains($backupSql, "hash_file('sha256'") && str_contains($backupSql, '.sha256'),
    'criarBackupSql nao grava checksum sha256.'
);
// 3b. Colunas geradas: o dump do MariaDB inclui valores de colunas geradas
// e nao restaura no MySQL 8.0 (ERROR 3105). O backup precisa ignora-las no
// mysqldump e despeja-las via PDO sem as colunas geradas.
assertBackupLimpeza(
    str_contains($backupSql, 'GENERATION_EXPRESSION'),
    'criarBackupSql nao detecta colunas geradas no information_schema.'
);
assertBackupLimpeza(
    str_contains($backupSql, '--ignore-table=') && str_contains($backupSql, '--no-data'),
    'criarBackupSql nao isola as tabelas com colunas geradas do mysqldump.'
);
assertBackupLimpeza(
    str_contains($backupSql, 'backupSqlDumpDadosTabela'),
    'criarBackupSql nao despeja via PDO os dados das tabelas com colunas geradas.'
);
assertBackupLimpeza(
    str_contains($backupSql, "INSERT INTO `' . \$tabela . '` VALUES"),
    'criarBackupSql nao verifica a ausencia de INSERT posicional nas tabelas com colunas geradas.'
);
assertBackupLimpeza(
    is_file(__DIR__ . '/../scripts/gerar_backup_cli.php')
    && str_contains((string) file_get_contents(__DIR__ . '/../scripts/gerar_backup_cli.php'), 'criarBackupSql($pdo)'),
    'O CLI de backup (mesmo caminho da tela) nao existe ou nao usa criarBackupSql.'
);
assertBackupLimpeza(
    str_contains((string) file_get_contents(__DIR__ . '/../scripts/testar_backup_restauracao.sh'), 'gerar_backup_cli.php'),
    'O teste de restauracao nao usa o mesmo caminho de backup da tela.'
);
assertBackupLimpeza(
    str_contains($actions, "log_atividade('backup_restaurar'"),
    'A restauracao nao registra auditoria.'
);

// 4. Regras da limpeza seletiva no include.
assertBackupLimpeza(
    str_contains($limpeza, 'is_teste = 1'),
    'A limpeza nao exige is_teste = 1.'
);
assertBackupLimpeza(
    preg_match("/LIKE\s+'%TESTE%'/i", $limpeza) === 0,
    'A limpeza usa LIKE %TESTE% (nome como prova).'
);
assertBackupLimpeza(
    preg_match('/\bTRUNCATE\s+TABLE\b/i', $limpeza) === 0 && preg_match('/\bDROP\s+TABLE\b/i', $limpeza) === 0,
    'A limpeza contem TRUNCATE TABLE ou DROP TABLE.'
);
assertBackupLimpeza(
    str_contains($limpeza, "log_atividade('limpeza_testes'"),
    'A limpeza nao registra auditoria em logs_atividade.'
);
assertBackupLimpeza(
    str_contains($limpeza, 'Backup verificavel obrigatorio antes da limpeza'),
    'A execucao nao exige backup verificavel.'
);
assertBackupLimpeza(
    str_contains(file_get_contents($migration), 'is_teste'),
    'A migration 142 nao cria is_teste.'
);

echo "backup_limpeza_preservacao_test: OK\n";
