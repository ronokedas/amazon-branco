<?php
/**
 * Geracao de backup SQL restauravel (Frente 5 / Prompt 14).
 *
 * Problema encontrado: o cliente mysqldump instalado na imagem (MariaDB,
 * pacote default-mysql-client do Debian) gera INSERTs posicionais
 * (INSERT INTO t VALUES (...)) incluindo o valor de colunas geradas
 * (GENERATED ALWAYS). O servidor e MySQL 8.0, que recusa esses valores
 * (ERROR 3105), entao nenhum backup gerado pela tela restaurava.
 * Tabelas afetadas hoje: propostas_servicos.subtotal,
 * feedback_regras_comunicacao.chave_destino,
 * vistorias.relatorio_anterior_ativo_id.
 *
 * Conserto (sem trocar a imagem): o mysqldump principal ignora as tabelas
 * com colunas geradas (--ignore-table); o esquema delas vem de um segundo
 * mysqldump --no-data; os dados delas sao despejados via PDO com lista
 * explicita de colunas, sem as colunas geradas (o servidor as recalcula
 * na importacao). A lista de colunas geradas e consultada no
 * information_schema a cada backup, nao fixada em codigo.
 */

function backupSqlColunasGeradas(PDO $pdo): array
{
    $stmt = $pdo->query(
        "SELECT TABLE_NAME, COLUMN_NAME FROM information_schema.COLUMNS "
        . "WHERE TABLE_SCHEMA = DATABASE() "
        . "AND GENERATION_EXPRESSION IS NOT NULL AND GENERATION_EXPRESSION <> '' "
        . "ORDER BY TABLE_NAME, ORDINAL_POSITION"
    );
    $geradas = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $linha) {
        $geradas[(string) $linha['TABLE_NAME']][] = (string) $linha['COLUMN_NAME'];
    }
    return $geradas;
}

function backupSqlColunasDados(PDO $pdo, string $tabela): array
{
    $stmt = $pdo->prepare(
        "SELECT COLUMN_NAME FROM information_schema.COLUMNS "
        . "WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? "
        . "AND (GENERATION_EXPRESSION IS NULL OR GENERATION_EXPRESSION = '') "
        . "ORDER BY ORDINAL_POSITION"
    );
    $stmt->execute([$tabela]);
    return array_map('strval', $stmt->fetchAll(PDO::FETCH_COLUMN));
}

/** Despeja os dados de uma tabela com lista explicita de colunas. */
function backupSqlDumpDadosTabela(PDO $pdo, string $tabela): string
{
    $colunas = backupSqlColunasDados($pdo, $tabela);
    if ($colunas === []) {
        return '';
    }
    $listaColunas = implode(',', array_map(static fn ($c) => '`' . str_replace('`', '``', $c) . '`', $colunas));
    $sql = 'SELECT ' . $listaColunas . ' FROM `' . str_replace('`', '``', $tabela) . '`';
    $stmt = $pdo->query($sql);
    if ($stmt === false) {
        throw new RuntimeException('Nao foi possivel ler os dados da tabela ' . $tabela . ' para o backup.');
    }
    $saida = "\n--\n-- Dados da tabela `" . $tabela . "` (sem colunas geradas)\n--\n\n";
    $saida .= 'LOCK TABLES `' . str_replace('`', '``', $tabela) . '` WRITE;' . "\n";
    $lote = [];
    $descarregar = static function () use (&$lote, $tabela, $listaColunas): string {
        if ($lote === []) {
            return '';
        }
        $texto = 'INSERT INTO `' . str_replace('`', '``', $tabela) . '` (' . $listaColunas . ') VALUES ' . "\n"
            . implode(',\n', $lote) . ';' . "\n";
        $lote = [];
        return $texto;
    };
    while (($linha = $stmt->fetch(PDO::FETCH_NUM)) !== false) {
        $valores = [];
        foreach ($linha as $valor) {
            $valores[] = $valor === null ? 'NULL' : $pdo->quote((string) $valor);
        }
        $lote[] = '(' . implode(',', $valores) . ')';
        if (count($lote) >= 200) {
            $saida .= $descarregar();
        }
    }
    $saida .= $descarregar();
    $saida .= 'UNLOCK TABLES;' . "\n";
    return $saida;
}

/** Gera o backup SQL verificavel (mesmo contrato usado pela tela). */
function criarBackupSql(PDO $pdo): array
{
    $backupDir = BASE_PATH . '/storage/backups';
    if (!is_dir($backupDir) && !mkdir($backupDir, 0775, true) && !is_dir($backupDir)) {
        throw new RuntimeException('Nao foi possivel preparar a pasta de backups.');
    }

    $filename = 'backup_' . DB_NAME . '_' . date('Y-m-d_H-i-s') . '.sql';
    $filepath = $backupDir . '/' . $filename;
    $errorFile = tempnam(sys_get_temp_dir(), 'backup_error_');
    if ($errorFile === false) {
        throw new RuntimeException('Nao foi possivel preparar o processo de backup.');
    }

    $base = sprintf(
        'MYSQL_PWD=%s mysqldump --ssl=FALSE --no-tablespaces --host=%s --user=%s --single-transaction --quick --routines --triggers --events --default-character-set=utf8mb4',
        escapeshellarg(DB_PASS), escapeshellarg(DB_HOST), escapeshellarg(DB_USER)
    );

    // Tabelas com colunas geradas ficam fora do dump principal.
    $geradas = backupSqlColunasGeradas($pdo);
    $ignorar = '';
    foreach (array_keys($geradas) as $tabela) {
        $ignorar .= ' --ignore-table=' . escapeshellarg(DB_NAME . '.' . $tabela);
    }

    $command = $base . $ignorar . ' ' . escapeshellarg(DB_NAME) . ' > ' . escapeshellarg($filepath) . ' 2> ' . escapeshellarg($errorFile);
    exec($command, $output, $exitCode);
    $error = trim((string) file_get_contents($errorFile));
    @unlink($errorFile);

    if ($exitCode !== 0 || !is_file($filepath) || filesize($filepath) === 0) {
        @unlink($filepath);
        error_log('Falha ao gerar backup SQL: ' . $error);
        throw new RuntimeException('Nao foi possivel gerar o backup do banco de dados.');
    }

    if ($geradas !== []) {
        // Esquema das tabelas ignoradas + dados sem as colunas geradas.
        $tabelas = array_keys($geradas);
        $errorFile2 = tempnam(sys_get_temp_dir(), 'backup_error_');
        $commandEsquema = $base . ' --no-data ' . escapeshellarg(DB_NAME)
            . ' ' . implode(' ', array_map('escapeshellarg', $tabelas))
            . ' >> ' . escapeshellarg($filepath) . ' 2> ' . escapeshellarg($errorFile2 ?: '');
        exec($commandEsquema, $output2, $exitCode2);
        $error2 = $errorFile2 === false ? '' : trim((string) file_get_contents($errorFile2));
        if ($errorFile2 !== false) {
            @unlink($errorFile2);
        }
        if ($exitCode2 !== 0) {
            @unlink($filepath);
            error_log('Falha ao gerar esquema das tabelas com colunas geradas: ' . $error2);
            throw new RuntimeException('Nao foi possivel gerar o backup do banco de dados.');
        }
        foreach ($tabelas as $tabela) {
            file_put_contents($filepath, backupSqlDumpDadosTabela($pdo, $tabela), FILE_APPEND);
        }
        // Verificacao: nenhum INSERT posicional (VALUES sem lista de colunas)
        // pode restar para essas tabelas, senao a restauracao falha (ERROR 3105).
        $conteudo = (string) file_get_contents($filepath);
        foreach ($tabelas as $tabela) {
            if (strpos($conteudo, 'INSERT INTO `' . $tabela . '` VALUES') !== false) {
                @unlink($filepath);
                error_log('Backup SQL com INSERT posicional na tabela com coluna gerada: ' . $tabela);
                throw new RuntimeException('O backup gerado nao e restauravel (coluna gerada na tabela ' . $tabela . ') e foi descartado.');
            }
        }
    }

    // Backup verificavel: precisa conter a estrutura (CREATE TABLE) e ter checksum.
    $inicio = (string) file_get_contents($filepath, false, null, 0, 131072);
    if (strpos($inicio, 'CREATE TABLE') === false) {
        @unlink($filepath);
        error_log('Backup SQL sem CREATE TABLE: ' . $filename);
        throw new RuntimeException('O backup gerado nao contem a estrutura do banco e foi descartado.');
    }
    $sha256 = hash_file('sha256', $filepath);
    if ($sha256 === false) {
        @unlink($filepath);
        throw new RuntimeException('Nao foi possivel verificar o backup do banco de dados.');
    }
    @file_put_contents($filepath . '.sha256', $sha256 . '  ' . $filename . PHP_EOL);

    return ['arquivo' => $filepath, 'nome' => $filename, 'sha256' => $sha256, 'tamanho' => filesize($filepath)];
}
