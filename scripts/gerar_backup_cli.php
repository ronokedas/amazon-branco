<?php
/**
 * Gera o backup SQL pelo mesmo caminho da tela (Frente 5 / Prompt 14).
 * Uso local/CLI apenas, para o teste de backup + restauracao:
 *   php scripts/gerar_backup_cli.php [--saida=caminho.sql]
 * Imprime "arquivo sha256 tamanho" e sai 0; em erro, imprime na STDERR e sai 1.
 * Nao e rota web: nao exige sessao.
 */
declare(strict_types=1);

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/backup_sql.php';

$saida = null;
foreach ($argv as $arg) {
    if (str_starts_with($arg, '--saida=')) {
        $saida = substr($arg, 8);
    }
}

try {
    $backup = criarBackupSql($pdo);
    if ($saida !== null && $saida !== '' && $saida !== $backup['arquivo']) {
        if (!copy($backup['arquivo'], $saida)) {
            throw new RuntimeException('Nao foi possivel copiar o backup para ' . $saida);
        }
        $sha = $backup['sha256'];
        @file_put_contents($saida . '.sha256', $sha . '  ' . basename($saida) . PHP_EOL);
        echo $saida . ' ' . $sha . ' ' . filesize($saida) . PHP_EOL;
    } else {
        echo $backup['arquivo'] . ' ' . $backup['sha256'] . ' ' . $backup['tamanho'] . PHP_EOL;
    }
} catch (Throwable $e) {
    fwrite(STDERR, 'FALHOU: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}
