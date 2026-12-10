<?php
/**
 * MÓDULO: RH / EQUIPE — Ações de Licenças Profissionais
 */
require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/rh_licencas.php';

verificar_sessao();
rhLicencaGarantirTabela($pdo);

$cargo = getCargo();
$podeGerenciarTodos = in_array($cargo, ['ADMIN', 'SECRETARIA'], true) || podeExecutar('rh_licencas', 'gerenciar');
if (!$podeGerenciarTodos) {
    setMensagem('error', 'Acesso negado para gerenciar licenças.');
    redirecionar(APP_URL . 'rh/licencas');
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verificarCSRF($_POST['csrf_token'] ?? '')) {
    setMensagem('error', 'Requisição ou token CSRF inválido.');
    redirecionar(APP_URL . 'rh/licencas');
}

$action = $_GET['action'] ?? $_POST['action'] ?? '';
$executorId = (string)($_SESSION['usuario_id'] ?? '');

if ($action === 'salvar_config') {
    $diasAlerta = max(1, min(365, (int)($_POST['rh_licenca_dias_alerta'] ?? 30)));
    $politica = strtoupper(trim((string)($_POST['rh_licenca_politica_vencida'] ?? 'ALERTAR')));
    if (!in_array($politica, ['ALERTAR', 'BLOQUEAR_AGENDAMENTO'], true)) {
        $politica = 'ALERTAR';
    }

    $stmtCfg = $pdo->prepare("INSERT INTO configuracoes (chave, valor) VALUES (:k, :v) ON DUPLICATE KEY UPDATE valor = VALUES(valor)");
    $stmtCfg->execute([':k' => 'rh_licenca_dias_alerta', ':v' => (string)$diasAlerta]);
    $stmtCfg->execute([':k' => 'rh_licenca_politica_vencida', ':v' => $politica]);

    if (function_exists('registrarAuditoria')) {
        registrarAuditoria($pdo, 'RH_LICENCAS', 'CONFIGURAR', null, "Dias alerta: {$diasAlerta}; Política vencida: {$politica}");
    }
    setMensagem('success', 'Regras de alerta de licenças atualizadas.');
    redirecionar(APP_URL . 'rh/licencas');
}

if ($action === 'salvar') {
    $id = trim((string)($_POST['id'] ?? ''));
    $usuarioId = trim((string)($_POST['usuario_id'] ?? ''));
    $tipoDocumento = trim((string)($_POST['tipo_documento'] ?? ''));
    $identificacao = trim((string)($_POST['identificacao'] ?? '')) ?: null;
    $orgaoEmissor = trim((string)($_POST['orgao_emissor'] ?? '')) ?: null;
    $dataEmissao = trim((string)($_POST['data_emissao'] ?? '')) ?: null;
    $dataValidade = trim((string)($_POST['data_validade'] ?? '')) ?: null;
    $linkComprobatorio = trim((string)($_POST['link_comprobatorio'] ?? '')) ?: null;
    $observacoes = trim((string)($_POST['observacoes'] ?? '')) ?: null;
    $irregular = isset($_POST['irregular']) ? 1 : 0;
    $motivo = trim((string)($_POST['motivo'] ?? ''));

    if ($usuarioId === '' || $tipoDocumento === '') {
        setMensagem('error', 'Informe o funcionário e o tipo do documento.');
        redirecionar(APP_URL . 'rh/licencas');
    }

    if ($linkComprobatorio !== null && !filter_var($linkComprobatorio, FILTER_VALIDATE_URL)) {
        setMensagem('error', 'O link comprobatório deve ser uma URL válida (http:// ou https://).');
        redirecionar(APP_URL . 'rh/licencas');
    }

    // Gestor não-admin só opera licenças de funcionários das suas unidades.
    if (!in_array($cargo, ['ADMIN', 'SECRETARIA'], true) && !rhLicencaPodeVerUsuario($pdo, $usuarioId)) {
        setMensagem('error', 'Funcionário fora das suas unidades.');
        redirecionar(APP_URL . 'rh/licencas');
    }

    // Upload opcional
    $novoArquivoPath = null;
    if (!empty($_FILES['arquivo']['name']) && (int)($_FILES['arquivo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        $erroUpload = (int)($_FILES['arquivo']['error'] ?? UPLOAD_ERR_OK);
        if ($erroUpload !== UPLOAD_ERR_OK) {
            setMensagem('error', 'Erro no upload do arquivo comprobatório.');
            redirecionar(APP_URL . 'rh/licencas');
        }
        if ((int)$_FILES['arquivo']['size'] > 10 * 1024 * 1024) {
            setMensagem('error', 'Arquivo excede o limite de 10 MB.');
            redirecionar(APP_URL . 'rh/licencas');
        }
        $ext = strtolower(pathinfo((string)$_FILES['arquivo']['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, ['pdf', 'png', 'jpg', 'jpeg', 'webp'], true)) {
            setMensagem('error', 'Formato inválido. Aceitos: PDF, PNG, JPG, WEBP.');
            redirecionar(APP_URL . 'rh/licencas');
        }
        $dirDest = BASE_PATH . '/storage/private/rh_licencas';
        if (!is_dir($dirDest)) {
            @mkdir($dirDest, 0775, true);
        }
        $nomeArquivo = gerarUUID() . '.' . $ext;
        if (!move_uploaded_file($_FILES['arquivo']['tmp_name'], $dirDest . '/' . $nomeArquivo)) {
            setMensagem('error', 'Não foi possível salvar o arquivo comprobatório.');
            redirecionar(APP_URL . 'rh/licencas');
        }
        $novoArquivoPath = 'storage/private/rh_licencas/' . $nomeArquivo;
    }

    try {
        $pdo->beginTransaction();

        if ($id !== '') {
            $stmtOld = $pdo->prepare("SELECT * FROM rh_licencas WHERE id = :id FOR UPDATE");
            $stmtOld->execute([':id' => $id]);
            $antiga = $stmtOld->fetch(PDO::FETCH_ASSOC);
            if (!$antiga) {
                throw new RuntimeException('Licença não encontrada.');
            }
            if (!in_array($cargo, ['ADMIN', 'SECRETARIA'], true) && !rhLicencaPodeVerUsuario($pdo, (string)$antiga['usuario_id'])) {
                throw new RuntimeException('Licença fora das suas unidades.');
            }

            $arquivoFinal = $novoArquivoPath ?: $antiga['arquivo_path'];
            $stmtUpd = $pdo->prepare("UPDATE rh_licencas
                SET usuario_id = :uid, tipo_documento = :tipo, identificacao = :ident, orgao_emissor = :orgao,
                    data_emissao = :emissao, data_validade = :validade, arquivo_path = :arq,
                    link_comprobatorio = :link, observacoes = :obs, irregular = :irreg, atualizado_por = :exec
                WHERE id = :id");
            $stmtUpd->execute([
                ':uid' => $usuarioId,
                ':tipo' => $tipoDocumento,
                ':ident' => $identificacao,
                ':orgao' => $orgaoEmissor,
                ':emissao' => $dataEmissao,
                ':validade' => $dataValidade,
                ':arq' => $arquivoFinal,
                ':link' => $linkComprobatorio,
                ':obs' => $observacoes,
                ':irreg' => $irregular,
                ':exec' => $executorId,
                ':id' => $id,
            ]);

            $acaoHist = ($antiga['data_validade'] !== $dataValidade) ? 'RENOVACAO' : ($irregular ? 'IRREGULARIDADE' : 'EDICAO');
            $stmtHist = $pdo->prepare("INSERT INTO rh_licencas_historico
                (id, licenca_id, usuario_id, acao, data_emissao_anterior, data_validade_anterior, data_emissao_nova, data_validade_nova, identificacao_anterior, identificacao_nova, motivo, executado_por)
                VALUES (:id, :lic, :uid, :acao, :ea, :va, :en, :vn, :ia, :inova, :motivo, :exec)");
            $stmtHist->execute([
                ':id' => gerarUUID(),
                ':lic' => $id,
                ':uid' => $usuarioId,
                ':acao' => $acaoHist,
                ':ea' => $antiga['data_emissao'],
                ':va' => $antiga['data_validade'],
                ':en' => $dataEmissao,
                ':vn' => $dataValidade,
                ':ia' => $antiga['identificacao'],
                ':inova' => $identificacao,
                ':motivo' => $motivo ?: 'Atualização de licença profissional',
                ':exec' => $executorId,
            ]);

            if (function_exists('registrarAuditoria')) {
                registrarAuditoria($pdo, 'RH_LICENCAS', $acaoHist, $id, "Tipo: {$tipoDocumento}; Validade: " . ($dataValidade ?: 'N/A'));
            }
            setMensagem('success', 'Licença atualizada e histórico preservado com sucesso!');
        } else {
            $novoId = gerarUUID();
            $stmtIns = $pdo->prepare("INSERT INTO rh_licencas
                (id, usuario_id, tipo_documento, identificacao, orgao_emissor, data_emissao, data_validade, arquivo_path, link_comprobatorio, observacoes, irregular, criado_por, atualizado_por)
                VALUES (:id, :uid, :tipo, :ident, :orgao, :emissao, :validade, :arq, :link, :obs, :irreg, :exec, :exec2)");
            $stmtIns->execute([
                ':id' => $novoId,
                ':uid' => $usuarioId,
                ':tipo' => $tipoDocumento,
                ':ident' => $identificacao,
                ':orgao' => $orgaoEmissor,
                ':emissao' => $dataEmissao,
                ':validade' => $dataValidade,
                ':arq' => $novoArquivoPath,
                ':link' => $linkComprobatorio,
                ':obs' => $observacoes,
                ':irreg' => $irregular,
                ':exec' => $executorId,
                ':exec2' => $executorId,
            ]);

            $stmtHist = $pdo->prepare("INSERT INTO rh_licencas_historico
                (id, licenca_id, usuario_id, acao, data_emissao_nova, data_validade_nova, identificacao_nova, motivo, executado_por)
                VALUES (:id, :lic, :uid, 'CRIACAO', :en, :vn, :inova, 'Cadastro inicial da licença', :exec)");
            $stmtHist->execute([
                ':id' => gerarUUID(),
                ':lic' => $novoId,
                ':uid' => $usuarioId,
                ':en' => $dataEmissao,
                ':vn' => $dataValidade,
                ':inova' => $identificacao,
                ':exec' => $executorId,
            ]);

            if (function_exists('registrarAuditoria')) {
                registrarAuditoria($pdo, 'RH_LICENCAS', 'CRIACAO', $novoId, "Tipo: {$tipoDocumento}");
            }
            setMensagem('success', 'Licença profissional cadastrada com sucesso!');
        }

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('Erro ao salvar licença RH: ' . $e->getMessage());
        setMensagem('error', 'Erro ao salvar licença: ' . $e->getMessage());
    }

    redirecionar(APP_URL . 'rh/licencas');
}

redirecionar(APP_URL . 'rh/licencas');
