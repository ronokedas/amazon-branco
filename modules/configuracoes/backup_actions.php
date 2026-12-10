<?php
require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/limpeza_testes.php';
require_once __DIR__ . '/../../includes/backup_sql.php';

verificar_sessao();
exigirAcessoOuSub('configuracoes', 'configuracoes_backup');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    redirecionar(APP_URL . 'configuracoes/backup');
}

if (!verificarCSRF($_POST['csrf_token'] ?? '')) {
    setMensagem('error', 'Token de segurança inválido. Atualize a página e tente novamente.');
    redirecionar(APP_URL . 'configuracoes/backup');
}

$action = $_POST['action'] ?? '';

// criarBackupSql() agora vive em includes/backup_sql.php (mesmo contrato,
// com tratamento das tabelas com colunas geradas para o dump restaurar).

try {
    if ($action === 'baixar_sql') {
        $backup = criarBackupSql($pdo);
        $filepath = $backup['arquivo'];
        $filename = $backup['nome'];
        if (function_exists('log_atividade')) {
            log_atividade('backup_download', 'Backup SQL gerado: ' . $filename . ' (sha256 ' . $backup['sha256'] . ', ' . $backup['tamanho'] . ' bytes).', $_SESSION['usuario_id'] ?? null);
        }
        session_write_close();
        header('Content-Type: application/sql; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Content-Length: ' . filesize($filepath));
        header('Cache-Control: no-store, no-cache, must-revalidate');
        header('X-Content-Type-Options: nosniff');
        readfile($filepath);
        exit;
    }

    if ($action === 'importar_sql') {
        if (trim((string) ($_POST['confirmacao_importacao'] ?? '')) !== 'IMPORTAR') {
            throw new RuntimeException('Digite IMPORTAR para confirmar a restauração do banco.');
        }

        $upload = $_FILES['arquivo_sql'] ?? null;
        if (!$upload || !isset($upload['error']) || is_array($upload['error'])) {
            throw new RuntimeException('Selecione um arquivo SQL válido.');
        }

        if ($upload['error'] !== UPLOAD_ERR_OK) {
            $mensagensUpload = [
                UPLOAD_ERR_INI_SIZE => 'O arquivo excede o limite de 10 MB permitido pelo servidor.',
                UPLOAD_ERR_FORM_SIZE => 'O arquivo excede o tamanho permitido.',
                UPLOAD_ERR_PARTIAL => 'O envio do arquivo foi interrompido. Tente novamente.',
                UPLOAD_ERR_NO_FILE => 'Selecione o arquivo SQL que deseja importar.',
            ];
            throw new RuntimeException($mensagensUpload[$upload['error']] ?? 'Não foi possível receber o arquivo SQL.');
        }

        $nomeOriginal = (string) ($upload['name'] ?? '');
        $arquivoTemporario = (string) ($upload['tmp_name'] ?? '');
        $tamanho = (int) ($upload['size'] ?? 0);

        if (strtolower(pathinfo($nomeOriginal, PATHINFO_EXTENSION)) !== 'sql') {
            throw new RuntimeException('O arquivo precisa ter a extensão .sql.');
        }
        if ($tamanho <= 0 || $tamanho > 10 * 1024 * 1024 || !is_uploaded_file($arquivoTemporario)) {
            throw new RuntimeException('O arquivo SQL está vazio, é inválido ou excede o limite de 10 MB.');
        }

        $inicioArquivo = (string) file_get_contents($arquivoTemporario, false, null, 0, 8192);
        if ($inicioArquivo === '' || strpos($inicioArquivo, "\0") !== false) {
            throw new RuntimeException('O conteúdo enviado não parece ser um arquivo SQL válido.');
        }

        // Mantém uma cópia recuperável do estado anterior a cada restauração.
        $backupSeguranca = criarBackupSql($pdo);
        $errorFile = tempnam(sys_get_temp_dir(), 'import_error_');
        if ($errorFile === false) {
            throw new RuntimeException('Não foi possível preparar a importação.');
        }

        $command = sprintf(
            'MYSQL_PWD=%s mysql --ssl=FALSE --host=%s --user=%s --default-character-set=utf8mb4 %s < %s 2> %s',
            escapeshellarg(DB_PASS), escapeshellarg(DB_HOST), escapeshellarg(DB_USER),
            escapeshellarg(DB_NAME), escapeshellarg($arquivoTemporario), escapeshellarg($errorFile)
        );

        exec($command, $output, $exitCode);
        $error = trim((string) file_get_contents($errorFile));
        @unlink($errorFile);

        if ($exitCode !== 0) {
            error_log('Falha ao importar backup SQL: ' . $error);
            throw new RuntimeException('A importação falhou. O banco anterior foi preservado no backup de segurança ' . $backupSeguranca['nome'] . '.');
        }

        // Verificacao pos-restauracao: as tabelas essenciais precisam existir.
        $tabelasEssenciais = (int) $pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('clientes', 'usuarios', 'embarcacoes', 'propostas')")->fetchColumn();
        if ($tabelasEssenciais < 4) {
            throw new RuntimeException('A importação terminou, mas as tabelas essenciais não foram encontradas. Restaure o backup de segurança ' . $backupSeguranca['nome'] . '.');
        }
        if (function_exists('log_atividade')) {
            log_atividade('backup_restaurar', 'Banco restaurado a partir de upload SQL (' . $nomeOriginal . '). Backup de segurança: ' . $backupSeguranca['nome'] . ' (sha256 ' . $backupSeguranca['sha256'] . ').', $_SESSION['usuario_id'] ?? null);
        }

        setMensagem('success', 'Banco de dados restaurado com sucesso. Backup de segurança criado: ' . $backupSeguranca['nome'] . '.');
        redirecionar(APP_URL . 'configuracoes/backup');
    }

    // A acao antiga 'limpar_dados' (excluir TODOS os dados operacionais,
    // incluindo clientes reais, sem backup e sem auditoria) foi removida
    // na Frente 5: ela violava o Prompt 14. A limpeza agora e seletiva,
    // so de dados de teste marcados (is_teste = 1), com previa, backup
    // verificavel antes e auditoria. Clientes nunca sao excluidos.

    if ($action === 'marcar_teste') {
        $tipo = $_POST['tipo'] ?? '';
        $id = trim((string)($_POST['id'] ?? ''));
        $marcar = ($_POST['marcar'] ?? '1') === '1';
        if (!in_array($tipo, ['cliente', 'embarcacao'], true) || $id === '') {
            throw new RuntimeException('Informe um cliente ou embarcação válido para marcar como teste.');
        }
        $ok = limpezaTestesMarcar($pdo, $tipo, $id, $marcar, $_SESSION['usuario_id'] ?? null);
        setMensagem($ok ? 'success' : 'error', $ok
            ? 'Registro marcado como teste. Ele aparecerá na prévia da limpeza seletiva.'
            : 'Registro não encontrado ou já estava com essa marcação.');
        redirecionar(APP_URL . 'configuracoes/backup');
    }

    if ($action === 'previa_limpeza_testes') {
        $modo = $_POST['modo'] ?? '';
        $clienteIds = array_values(array_filter(array_map('strval', (array)($_POST['clientes'] ?? []))));
        $embarcacaoIds = array_values(array_filter(array_map('strval', (array)($_POST['embarcacoes'] ?? []))));
        if ($clienteIds === [] && $embarcacaoIds === []) {
            throw new RuntimeException('Selecione ao menos um cliente ou embarcação de teste para gerar a prévia.');
        }
        $raizes = limpezaTestesResolverRaizes($pdo, $clienteIds, $embarcacaoIds);
        if ($raizes['clientes'] === [] && $raizes['embarcacoes'] === []) {
            throw new RuntimeException('Nenhum id selecionado é um registro de teste marcado (is_teste = 1). Marque o registro como teste antes de gerar a prévia.');
        }
        $previa = limpezaTestesPrevia($pdo, $raizes, $modo);
        $_SESSION['limpeza_previa'] = [
            'modo' => $previa['modo'],
            'clientes' => array_column($raizes['clientes'], 'id'),
            'embarcacoes' => array_column($raizes['embarcacoes'], 'id'),
            'contagens' => $previa['contagens'],
            'total' => $previa['total'],
            'arquivos_total' => count($previa['arquivos']),
            'arquivos_externos' => count(array_filter($previa['arquivos'], static fn ($a) => $a['tipo'] === 'externo')),
            'clientes_preservados' => $previa['clientes_preservados'],
            'clientes_nomes' => array_column($raizes['clientes'], 'nome', 'id'),
            'embarcacoes_nomes' => array_column($raizes['embarcacoes'], 'nome', 'id'),
            'ignorados' => array_merge($raizes['clientes_ignorados'], $raizes['embarcacoes_ignoradas']),
        ];
        setMensagem('success', 'Prévia gerada. Confira o escopo exato antes de confirmar a limpeza.');
        redirecionar(APP_URL . 'configuracoes/backup');
    }

    if ($action === 'executar_limpeza_testes') {
        if (trim((string)($_POST['confirmacao'] ?? '')) !== 'LIMPAR') {
            throw new RuntimeException('Digite LIMPAR para confirmar a limpeza seletiva.');
        }
        $previaSessao = $_SESSION['limpeza_previa'] ?? null;
        if (!is_array($previaSessao) || ((($previaSessao['clientes'] ?? []) === []) && (($previaSessao['embarcacoes'] ?? []) === []))) {
            throw new RuntimeException('Gere a prévia da limpeza antes de executar. O escopo exato precisa ser exibido e confirmado.');
        }
        // O escopo executado vem da sessao (gerado na previa), nunca do POST.
        $raizes = limpezaTestesResolverRaizes($pdo, $previaSessao['clientes'], $previaSessao['embarcacoes']);
        if ($raizes['clientes'] === [] && $raizes['embarcacoes'] === []) {
            throw new RuntimeException('O escopo da prévia não é mais válido (registros desmarcados ou removidos). Gere a prévia novamente.');
        }
        $backup = criarBackupSql($pdo);
        $resultado = limpezaTestesExecutar($pdo, $raizes, $previaSessao['modo'], $backup, $_SESSION['usuario_id'] ?? null);
        unset($_SESSION['limpeza_previa']);
        setMensagem('success', 'Limpeza seletiva concluída: ' . $resultado['total_removido'] . ' registro(s) de teste removido(s), '
            . $resultado['arquivos']['removidos'] . ' arquivo(s) removido(s), '
            . $resultado['clientes_preservados'] . ' cliente(s) preservado(s). Backup: ' . $backup['nome'] . '.');
        redirecionar(APP_URL . 'configuracoes/backup');
    }
    throw new RuntimeException('Ação de backup inválida.');
} catch (Throwable $e) {
    error_log('Configuracoes de backup: ' . $e->getMessage());
    setMensagem('error', $e instanceof RuntimeException ? $e->getMessage() : 'Não foi possível concluir a operação.');
    redirecionar(APP_URL . 'configuracoes/backup');
}
