<?php
/**
 * MODULO: DOCUMENTOS (Central por embarcacao)
 * Arquivo: index.php - Area central de documentos gerados pelo sistema.
 *
 * Frente 3 (Prompts 08/09): lista pesquisavel de embarcacoes; ao abrir uma
 * embarcacao, lista todos os documentos vinculados a ela (certificados,
 * relatorios de vistoria, analises de planos, protocolos e demais documentos
 * emitidos), com tipo, numero, data, status, origem/vinculo e cliente.
 * Nao duplica arquivos nem cria documento orfao: cada linha apenas aponta
 * para o documento original, na sua rota canonica, com a permissao do
 * modulo de origem verificada antes de exibir o botao Abrir.
 *
 * A antiga funcao deste arquivo (proxy para autenticidade) continua
 * disponivel na rota 'autenticidade'; o link de validacao esta no rodape.
 */

require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth.php';

verificar_sessao();
exigirAcesso('documentos');

// ---------------------------------------------------------------------------
// Parametros
// ---------------------------------------------------------------------------
$embarcacaoId = trim($_GET['embarcacao_id'] ?? '');
$busca = trim($_GET['busca'] ?? '');
$tipoFiltro = trim($_GET['tipo'] ?? '');
$paginaAtual = max(1, (int)($_GET['pagina'] ?? 1));
$porPagina = (int)($_GET['por_pagina'] ?? 15);
if (!in_array($porPagina, [10, 15, 25, 50, 100], true)) {
    $porPagina = 15;
}

if ($embarcacaoId !== '' && !preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[1-5][a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/i', $embarcacaoId)) {
    setMensagem('error', 'Embarcacao invalida.');
    redirecionar(APP_URL . 'documentos');
}

// Rotas canonicas de abertura + permissao exigida por tipo de documento.
// O botao "Abrir" so aparece quando o usuario tem a permissao de origem;
// o roteador tambem bloqueia o acesso direto sem permissao.
$rotasDocumento = [
    'csn'      => ['rota' => 'documentacao/certificados/pdf', 'permissao' => 'doc_csn',   'rotulo' => 'Certificado CSN'],
    'cnbl'     => ['rota' => 'documentacao/cnbl/pdf',        'permissao' => 'doc_cnbl',  'rotulo' => 'Certificado CNBL'],
    'cnarq'    => ['rota' => 'documentacao/cnarq/pdf',       'permissao' => 'doc_cnarq', 'rotulo' => 'Certificado CNARQ'],
    'nar'      => ['rota' => 'documentacao/nar/pdf',         'permissao' => 'doc_nar',   'rotulo' => 'Nota de Arqueação (NAR)'],
    'lp'       => ['rota' => 'documentacao/lp/pdf',          'permissao' => 'doc_lp',    'rotulo' => 'Licença Provisória (LP)'],
    'lc'       => ['rota' => 'documentacao/lc/pdf',          'permissao' => 'doc_lc',    'rotulo' => 'Licença (LC/LA/LR/LCEC)'],
    'cht'      => ['rota' => 'documentacao/cht/pdf',         'permissao' => 'doc_cht',   'rotulo' => 'Certificado CHT'],
    'vistoria' => ['rota' => 'vistorias/relatorio_pdf',      'permissao' => 'vistorias', 'rotulo' => 'Relatório de Vistoria'],
    'protocolo'=> ['rota' => 'protocolos/pdf-dossie',        'permissao' => 'protocolos_documentais', 'rotulo' => 'Protocolo'],
    'analise'  => ['rota' => 'analises-planos/parecer-pdf',  'permissao' => 'analise_planos', 'rotulo' => 'Análise de Planos'],
];

$dataBR = static function ($data) {
    if (empty($data)) return '-';
    $ts = strtotime((string)$data);
    return $ts === false ? '-' : date('d/m/Y', $ts);
};

$classeStatus = static function ($status) {
    $s = mb_strtolower(trim((string)$status), 'UTF-8');
    if (in_array($s, ['emitido', 'assinado', 'aprovada', 'aprovado', 'encerrado', 'concluido', 'concluída', 'cumprida'], true)) return 'badge-doc-ok';
    if (in_array($s, ['cancelado', 'cancelada', 'reprovada', 'reprovado'], true)) return 'badge-doc-danger';
    if (in_array($s, ['rascunho', 'pendente', 'em_preparacao', 'aguardando_aprovacao', 'aguardando_agendamento', 'em_analise', 'em_analise_no_orgao', 'em_exigencia'], true)) return 'badge-doc-warn';
    return 'badge-doc-muted';
};

// ---------------------------------------------------------------------------
// Modo detalhe: carregar a embarcacao
// ---------------------------------------------------------------------------
$embarcacao = null;
if ($embarcacaoId !== '') {
    try {
        $stmtEmb = $pdo->prepare("
            SELECT e.*, c.nome AS cliente_nome
            FROM embarcacoes e
            LEFT JOIN clientes c ON c.id = e.cliente_id
            WHERE e.id = :id AND e.ativo = 1
            LIMIT 1
        ");
        $stmtEmb->execute([':id' => $embarcacaoId]);
        $embarcacao = $stmtEmb->fetch(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        error_log('Erro ao carregar embarcacao em Documentos: ' . $e->getMessage());
    }
    if (!$embarcacao) {
        setMensagem('error', 'Embarcacao nao encontrada.');
        redirecionar(APP_URL . 'documentos');
    }
}

// ---------------------------------------------------------------------------
// Modo detalhe: documentos vinculados (UNION das fontes oficiais)
// ---------------------------------------------------------------------------
$documentos = [];
$totalDocumentos = 0;
$totalPaginas = 1;
$offset = 0;
$registroInicio = 0;
$registroFim = 0;

if ($embarcacao !== null) {
    // Cada ramo devolve as mesmas colunas: tipo, numero, data_doc, status,
    // vinculo, cliente_nome, doc_id. O filtro por tipo restringe os ramos;
    // a busca filtra por numero ou cliente.
    // ATENCAO: PDO/MySQL com prepares nativos nao aceita o mesmo placeholder
    // nomeado duas vezes; por isso cada ramo usa :embN proprio e a busca usa
    // :busca_numN / :busca_cliN.
    $ramos = [];
    $iEmb = 0;

    $ramos['csn'] = "SELECT 'csn' AS tipo, t.numero, t.data_emissao AS data_doc, t.status,
            CONCAT(COALESCE(CONCAT('Vistoria ', v.numero), ''), IF(t.relatorio_numero IS NULL OR t.relatorio_numero = '', '', CONCAT(' · Relatório ', t.relatorio_numero))) AS vinculo,
            c.nome AS cliente_nome, t.id AS doc_id
        FROM certificados_csn t
        LEFT JOIN clientes c ON c.id = t.cliente_id
        LEFT JOIN vistorias v ON v.id = t.vistoria_id
        WHERE t.embarcacao_id = :emb" . (++$iEmb);
    $ramos['cnbl'] = "SELECT 'cnbl' AS tipo, t.numero, t.data_emissao AS data_doc, t.status,
            CONCAT(COALESCE(CONCAT('Vistoria ', v.numero), ''), IF(t.relatorio_numero IS NULL OR t.relatorio_numero = '', '', CONCAT(' · Relatório ', t.relatorio_numero))) AS vinculo,
            c.nome AS cliente_nome, t.id AS doc_id
        FROM certificados_cnbl t
        LEFT JOIN clientes c ON c.id = t.cliente_id
        LEFT JOIN vistorias v ON v.id = t.vistoria_id
        WHERE t.embarcacao_id = :emb" . (++$iEmb);
    $ramos['cnarq'] = "SELECT 'cnarq' AS tipo, t.numero, t.data_emissao AS data_doc, t.status,
            CONCAT(COALESCE(CONCAT('Vistoria ', v.numero), ''), IF(t.relatorio_numero IS NULL OR t.relatorio_numero = '', '', CONCAT(' · Relatório ', t.relatorio_numero))) AS vinculo,
            c.nome AS cliente_nome, t.id AS doc_id
        FROM certificados_cnarq t
        LEFT JOIN clientes c ON c.id = t.cliente_id
        LEFT JOIN vistorias v ON v.id = t.vistoria_id
        WHERE t.embarcacao_id = :emb" . (++$iEmb);
    $ramos['nar'] = "SELECT 'nar' AS tipo, t.numero, t.data_emissao AS data_doc, t.status,
            COALESCE(CONCAT('Análise ', a.numero), '') AS vinculo,
            c.nome AS cliente_nome, t.id AS doc_id
        FROM certificados_nar t
        LEFT JOIN clientes c ON c.id = t.cliente_id
        LEFT JOIN analises_planos a ON a.id = t.analise_id
        WHERE t.embarcacao_id = :emb" . (++$iEmb);
    $ramos['lp'] = "SELECT 'lp' AS tipo, t.numero_lp AS numero, t.data_emissao AS data_doc, t.status,
            COALESCE(CONCAT('Vistoria ', v.numero), '') AS vinculo,
            c.nome AS cliente_nome, t.id AS doc_id
        FROM certificados_lp t
        LEFT JOIN clientes c ON c.id = t.cliente_id
        LEFT JOIN vistorias v ON v.id = t.vistoria_id
        WHERE t.embarcacao_id = :emb" . (++$iEmb);
    $ramos['lc'] = "SELECT 'lc' AS tipo, t.numero_lc AS numero, t.data_emissao AS data_doc, t.status,
            CONCAT(COALESCE(CONCAT('Vistoria ', v.numero), ''), IF(t.relatorio_numero IS NULL OR t.relatorio_numero = '', '', CONCAT(' · Relatório ', t.relatorio_numero))) AS vinculo,
            c.nome AS cliente_nome, t.id AS doc_id
        FROM certificados_lc t
        LEFT JOIN clientes c ON c.id = t.cliente_id
        LEFT JOIN vistorias v ON v.id = t.vistoria_id
        WHERE t.embarcacao_id = :emb" . (++$iEmb);
    $ramos['cht'] = "SELECT 'cht' AS tipo, COALESCE(t.numero_certificado, t.numero_relatorio_ht) AS numero, t.data_emissao AS data_doc, t.status,
            COALESCE(CONCAT('Vistoria ', v.numero), '') AS vinculo,
            c.nome AS cliente_nome, t.id AS doc_id
        FROM certificados_cht t
        LEFT JOIN clientes c ON c.id = t.cliente_id
        LEFT JOIN vistorias v ON v.id = t.vistoria_id
        WHERE t.embarcacao_id = :emb" . (++$iEmb);
    $ramos['vistoria'] = "SELECT 'vistoria' AS tipo, t.numero, COALESCE(t.data_emissao, t.data_vistoria) AS data_doc, t.status,
            CONCAT('Vistoria de ', DATE_FORMAT(t.data_vistoria, '%d/%m/%Y')) AS vinculo,
            c.nome AS cliente_nome, t.id AS doc_id
        FROM vistorias t
        LEFT JOIN clientes c ON c.id = t.pessoa_id
        WHERE t.embarcacao_id = :emb" . (++$iEmb);
    $ramos['protocolo'] = "SELECT 'protocolo' AS tipo, t.numero, DATE(t.criado_em) AS data_doc, t.status,
            CONCAT(COALESCE(t.assunto, ''), IF(t.certificado_tipo IS NULL OR t.certificado_tipo = '', '', CONCAT(' · ', t.certificado_tipo))) AS vinculo,
            c.nome AS cliente_nome, t.id AS doc_id
        FROM protocolo_dossies t
        LEFT JOIN clientes c ON c.id = t.cliente_id
        WHERE t.embarcacao_id = :emb" . (++$iEmb);
    $ramos['analise'] = "SELECT 'analise' AS tipo, t.numero, DATE(t.criado_em) AS data_doc, t.status,
            CONCAT(COALESCE(t.tipo_processo, ''), IF(t.objeto IS NULL OR t.objeto = '', '', CONCAT(' · ', t.objeto))) AS vinculo,
            c.nome AS cliente_nome,
            (SELECT p.id FROM analise_planos_pareceres p WHERE p.analise_id = t.id ORDER BY p.versao DESC LIMIT 1) AS doc_id
        FROM analises_planos t
        LEFT JOIN clientes c ON c.id = t.solicitante_id
        WHERE t.embarcacao_id = :emb" . (++$iEmb);

    if ($tipoFiltro !== '' && isset($ramos[$tipoFiltro])) {
        $ramos = [$tipoFiltro => $ramos[$tipoFiltro]];
    }

    // Parametros :embN (um por ramo presente) + busca (dois por ramo).
    $paramsDocs = [];
    $n = 0;
    foreach ($ramos as $chave => $sql) {
        $n++;
        if (preg_match('/:emb(\d+)/', $sql, $m)) {
            $paramsDocs[':emb' . $m[1]] = $embarcacaoId;
        }
        if ($busca !== '') {
            $ramos[$chave] = "SELECT * FROM ({$sql}) AS r{$n} WHERE numero LIKE :busca_num{$n} OR cliente_nome LIKE :busca_cli{$n}";
            $paramsDocs[":busca_num{$n}"] = '%' . $busca . '%';
            $paramsDocs[":busca_cli{$n}"] = '%' . $busca . '%';
        }
    }

    $uniao = implode("\nUNION ALL\n", array_values($ramos));
    $sqlBase = "SELECT * FROM ({$uniao}) AS docs";

    try {
        $stmtCount = $pdo->prepare("SELECT COUNT(*) FROM ({$uniao}) AS docs_count");
        $stmtCount->execute($paramsDocs);
        $totalDocumentos = (int)$stmtCount->fetchColumn();

        $totalPaginas = max(1, (int)ceil($totalDocumentos / $porPagina));
        if ($paginaAtual > $totalPaginas) $paginaAtual = $totalPaginas;
        $offset = ($paginaAtual - 1) * $porPagina;
        $registroInicio = $totalDocumentos > 0 ? $offset + 1 : 0;
        $registroFim = min($offset + $porPagina, $totalDocumentos);

        $stmt = $pdo->prepare("{$sqlBase} ORDER BY data_doc DESC, numero ASC LIMIT :limite OFFSET :offset");
        foreach ($paramsDocs as $k => $v) $stmt->bindValue($k, $v);
        $stmt->bindValue(':limite', $porPagina, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();
        $documentos = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        error_log('Erro ao listar documentos da embarcacao: ' . $e->getMessage());
        $documentos = [];
    }
}

// ---------------------------------------------------------------------------
// Modo lista: embarcacoes pesquisaveis com contagem de documentos
// ---------------------------------------------------------------------------
$embarcacoes = [];
$totalEmbarcacoes = 0;
$totalPaginasLista = 1;
$offsetLista = 0;
$registroInicioLista = 0;
$registroFimLista = 0;

if ($embarcacao === null) {
    try {
        $params = [];
        $buscaFilter = '';
        if ($busca !== '') {
            $buscaFilter = " AND (e.nome LIKE :b1 OR e.numero_inscricao LIKE :b2 OR e.proprietario LIKE :b3 OR e.tipo_embarcacao LIKE :b4)";
            $params[':b1'] = '%' . $busca . '%';
            $params[':b2'] = '%' . $busca . '%';
            $params[':b3'] = '%' . $busca . '%';
            $params[':b4'] = '%' . $busca . '%';
        }

        $stmtCount = $pdo->prepare("SELECT COUNT(*) FROM embarcacoes e WHERE e.ativo = 1 {$buscaFilter}");
        foreach ($params as $k => $v) $stmtCount->bindValue($k, $v);
        $stmtCount->execute();
        $totalEmbarcacoes = (int)$stmtCount->fetchColumn();

        $totalPaginasLista = max(1, (int)ceil($totalEmbarcacoes / $porPagina));
        if ($paginaAtual > $totalPaginasLista) $paginaAtual = $totalPaginasLista;
        $offsetLista = ($paginaAtual - 1) * $porPagina;
        $registroInicioLista = $totalEmbarcacoes > 0 ? $offsetLista + 1 : 0;
        $registroFimLista = min($offsetLista + $porPagina, $totalEmbarcacoes);

        $sql = "SELECT e.id, e.nome, e.tipo_embarcacao, e.numero_inscricao, e.proprietario,
                    c.nome AS cliente_nome, e.pasta_digital_url,
                    (SELECT COUNT(*) FROM certificados_csn WHERE embarcacao_id = e.id)
                    + (SELECT COUNT(*) FROM certificados_cnbl WHERE embarcacao_id = e.id)
                    + (SELECT COUNT(*) FROM certificados_cnarq WHERE embarcacao_id = e.id)
                    + (SELECT COUNT(*) FROM certificados_nar WHERE embarcacao_id = e.id)
                    + (SELECT COUNT(*) FROM certificados_lp WHERE embarcacao_id = e.id)
                    + (SELECT COUNT(*) FROM certificados_lc WHERE embarcacao_id = e.id)
                    + (SELECT COUNT(*) FROM certificados_cht WHERE embarcacao_id = e.id)
                    + (SELECT COUNT(*) FROM vistorias WHERE embarcacao_id = e.id)
                    + (SELECT COUNT(*) FROM protocolo_dossies WHERE embarcacao_id = e.id)
                    + (SELECT COUNT(*) FROM analises_planos WHERE embarcacao_id = e.id) AS total_docs
                FROM embarcacoes e
                LEFT JOIN clientes c ON c.id = e.cliente_id
                WHERE e.ativo = 1 {$buscaFilter}
                ORDER BY e.nome ASC
                LIMIT :limite OFFSET :offset";
        $stmt = $pdo->prepare($sql);
        foreach ($params as $k => $v) $stmt->bindValue($k, $v);
        $stmt->bindValue(':limite', $porPagina, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offsetLista, PDO::PARAM_INT);
        $stmt->execute();
        $embarcacoes = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        error_log('Erro ao listar embarcacoes em Documentos: ' . $e->getMessage());
        $embarcacoes = [];
    }
}

$urlBase = function (array $novos = []) use ($embarcacaoId, $busca, $tipoFiltro, $paginaAtual, $porPagina): string {
    $params = [
        'embarcacao_id' => $embarcacaoId !== '' ? $embarcacaoId : null,
        'busca' => $busca !== '' ? $busca : null,
        'tipo' => $tipoFiltro !== '' ? $tipoFiltro : null,
        'por_pagina' => (int)$porPagina !== 15 ? (int)$porPagina : null,
        'pagina' => (int)$paginaAtual > 1 ? (int)$paginaAtual : null,
    ];
    foreach ($novos as $k => $v) {
        if ($v === null || $v === '' || ($k === 'pagina' && (int)$v <= 1) || ($k === 'por_pagina' && (int)$v === 15)) {
            unset($params[$k]);
        } else {
            $params[$k] = $v;
        }
    }
    $query = http_build_query($params);
    return APP_URL . 'documentos' . ($query ? '?' . $query : '');
};

$titulo_page = 'Documentos - ERP Sistema';
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
?>

<div class="conteudo-principal">
    <style>
        .badge-doc { display: inline-block; padding: 2px 8px; border-radius: 20px; font-size: 0.78rem; font-weight: 600; white-space: nowrap; }
        .badge-doc-ok { background: #dcfce7; color: #166534; }
        .badge-doc-danger { background: #fee2e2; color: #991b1b; }
        .badge-doc-warn { background: #fef3c7; color: #92400e; }
        .badge-doc-muted { background: #f1f5f9; color: #475569; }
        .paginacao-documentos { display: flex; align-items: center; gap: 5px; margin: 0; padding: 0; list-style: none; }
        .paginacao-link { display: inline-flex; align-items: center; justify-content: center; min-width: 32px; height: 32px; padding: 0 8px; border-radius: 6px; border: 1px solid #e2e8f0; background: #ffffff; color: #334155; font-size: 0.84rem; font-weight: 600; text-decoration: none; }
        .paginacao-link:hover:not(.active-link):not(.disabled) { background: #f1f5f9; border-color: #cbd5e1; color: #0f172a; }
        .paginacao-item.disabled .paginacao-link { opacity: 0.45; cursor: not-allowed; background: #f8fafc; }
    </style>

    <div class="tabela-container">
        <div class="tabela-header">
            <h3><i class="fas fa-folder-open"></i> Documentos</h3>
            <?php if ($embarcacao !== null): ?>
                <a href="<?= h($urlBase(['embarcacao_id' => '', 'tipo' => '', 'busca' => '', 'pagina' => 1])) ?>" class="btn btn-secondary btn-sm">
                    <i class="fas fa-arrow-left"></i> Todas as embarcações
                </a>
            <?php endif; ?>
        </div>

        <?php if ($embarcacao !== null): ?>
            <!-- Cabecalho da embarcacao + atalho da pasta digital -->
            <div style="margin: 15px 20px 0; padding: 14px 16px; border: 1px solid var(--cor-borda, #e2e8f0); border-radius: 10px; background: #f8fafc;">
                <div style="display: flex; gap: 16px; flex-wrap: wrap; align-items: flex-start; justify-content: space-between;">
                    <div>
                        <strong style="font-size: 1.05rem; color: #0f172a;"><?= h($embarcacao['nome']) ?></strong>
                        <div style="color: #475569; font-size: 0.88rem; margin-top: 4px;">
                            <?= h($embarcacao['tipo_embarcacao'] ?: ($embarcacao['tipo'] ?? '-')) ?>
                            <?php if (!empty($embarcacao['numero_inscricao'])): ?> · Inscrição <?= h($embarcacao['numero_inscricao']) ?><?php endif; ?>
                            <?php if (!empty($embarcacao['cliente_nome'])): ?> · Cliente: <?= h($embarcacao['cliente_nome']) ?><?php elseif (!empty($embarcacao['proprietario'])): ?> · Proprietário: <?= h($embarcacao['proprietario']) ?><?php endif; ?>
                        </div>
                        <small class="text-muted"><?= $totalDocumentos ?> documento(s) vinculado(s) a esta embarcação.</small>
                    </div>
                    <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                        <?php if (!empty($embarcacao['pasta_digital_url'])): ?>
                            <a href="<?= h($embarcacao['pasta_digital_url']) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-primary btn-sm">
                                <i class="fas fa-folder-open"></i> Abrir pasta digital
                            </a>
                        <?php endif; ?>
                        <?php if (podeAcessar('embarcacoes')): ?>
                            <a href="<?= APP_URL ?>embarcacoes/form?id=<?= urlencode($embarcacao['id']) ?>" class="btn btn-secondary btn-sm">
                                <i class="fas fa-edit"></i> Editar embarcação
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
                <?php if (empty($embarcacao['pasta_digital_url'])): ?>
                    <small class="text-muted" style="display: block; margin-top: 8px;">Nenhuma pasta digital vinculada. O link pode ser cadastrado na edição da embarcação.</small>
                <?php else: ?>
                    <small class="text-muted" style="display: block; margin-top: 8px;">A pasta digital abre no serviço de armazenamento da empresa. O acesso depende das permissões desse serviço; o login no ERP não concede acesso automático.</small>
                <?php endif; ?>
            </div>

            <!-- Filtros dos documentos -->
            <form method="get" action="<?= APP_URL ?>documentos" class="filtros" style="margin: 15px 20px; display: flex; gap: 10px; align-items: flex-end; flex-wrap: wrap;">
                <input type="hidden" name="embarcacao_id" value="<?= h($embarcacaoId) ?>">
                <?php if ($porPagina !== 15): ?>
                    <input type="hidden" name="por_pagina" value="<?= (int)$porPagina ?>">
                <?php endif; ?>
                <div class="form-group" style="margin-bottom: 0; flex: 1; min-width: 220px;">
                    <label for="buscaDocumento"><i class="fas fa-search"></i> Buscar documento</label>
                    <input type="search" name="busca" id="buscaDocumento" value="<?= h($busca) ?>" placeholder="Número, cliente ou tipo...">
                </div>
                <div class="form-group" style="margin-bottom: 0; min-width: 220px;">
                    <label for="filtroTipo">Tipo</label>
                    <select name="tipo" id="filtroTipo" class="form-control">
                        <option value="">Todos os tipos</option>
                        <?php foreach ($rotasDocumento as $chave => $meta): ?>
                            <option value="<?= h($chave) ?>" <?= $tipoFiltro === $chave ? 'selected' : '' ?>><?= h($meta['rotulo']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <button type="submit" class="btn btn-primary" style="height: 42px; display: inline-flex; align-items: center; gap: 6px; padding: 0 16px; border-radius: 6px; font-weight: 600;">
                    <i class="fas fa-filter"></i> Filtrar
                </button>
                <?php if ($busca !== '' || $tipoFiltro !== ''): ?>
                    <a href="<?= h($urlBase(['busca' => '', 'tipo' => '', 'pagina' => 1])) ?>" class="btn btn-secondary" style="height: 42px; display: inline-flex; align-items: center; gap: 6px; padding: 0 14px; border-radius: 6px;" title="Limpar filtros">
                        <i class="fas fa-times"></i> Limpar
                    </a>
                <?php endif; ?>
            </form>

            <?php if (empty($documentos)): ?>
                <div class="tabela-vazia">
                    <i class="fas fa-folder-open"></i>
                    <h3>Nenhum documento encontrado</h3>
                    <p><?= ($busca !== '' || $tipoFiltro !== '') ? 'Nenhum resultado para os filtros aplicados.' : 'Esta embarcação ainda não possui documentos vinculados no sistema.' ?></p>
                </div>
            <?php else: ?>
                <div class="table-responsive"><table id="tabelaDocumentos">
                    <thead>
                        <tr>
                            <th>Tipo</th>
                            <th>Número</th>
                            <th>Data</th>
                            <th>Status</th>
                            <th>Origem / Vínculo</th>
                            <th>Cliente</th>
                            <th style="width: 90px; text-align: center;">Abrir</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($documentos as $d): ?>
                        <?php
                            $meta = $rotasDocumento[$d['tipo']] ?? null;
                            $podeAbrir = false;
                            if ($meta !== null && !empty($d['doc_id'])) {
                                $podeAbrir = $d['tipo'] === 'vistoria'
                                    ? (podeAcessar('vistorias') || podeAcessar('analise_planos'))
                                    : podeAcessar($meta['permissao']);
                            }
                            $semPdf = $d['tipo'] === 'analise' && empty($d['doc_id']);
                        ?>
                        <tr>
                            <td><strong><?= h($meta['rotulo'] ?? $d['tipo']) ?></strong></td>
                            <td><?= h($d['numero'] ?: '-') ?></td>
                            <td><?= h($dataBR($d['data_doc'])) ?></td>
                            <td><span class="badge-doc <?= h($classeStatus($d['status'])) ?>"><?= h($d['status'] ?: '-') ?></span></td>
                            <td><?= h($d['vinculo'] !== '' ? $d['vinculo'] : '-') ?></td>
                            <td><?= h($d['cliente_nome'] ?: '-') ?></td>
                            <td style="text-align: center;">
                                <?php if ($podeAbrir && $meta !== null): ?>
                                    <a href="<?= APP_URL ?><?= h($meta['rota']) ?>?id=<?= urlencode($d['doc_id']) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-primary btn-sm btn-has-text" title="Abrir <?= h($meta['rotulo']) ?>">
                                        <i class="fas fa-file-pdf"></i> PDF
                                    </a>
                                <?php else: ?>
                                    <span class="text-muted" title="<?= $semPdf ? 'Ainda não há parecer (RAP) emitido para esta análise.' : 'Você não tem permissão para abrir este tipo de documento.' ?>">—</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table></div>
            <?php endif; ?>

            <div class="card-footer" style="padding: 14px 20px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
                <small class="text-muted">
                    <i class="fas fa-info-circle"></i>
                    Mostrando <strong><?= $registroInicio ?></strong> a <strong><?= $registroFim ?></strong> de <strong><?= $totalDocumentos ?></strong> documento(s)
                </small>
                <?php if ($totalPaginas > 1): ?>
                    <nav aria-label="Navegação de páginas de documentos">
                        <ul class="paginacao-documentos">
                            <li class="paginacao-item <?= $paginaAtual <= 1 ? 'disabled' : '' ?>">
                                <a class="paginacao-link" href="<?= $paginaAtual <= 1 ? 'javascript:void(0)' : h($urlBase(['pagina' => $paginaAtual - 1])) ?>" title="Página anterior"><i class="fas fa-chevron-left"></i></a>
                            </li>
                            <?php for ($p = max(1, $paginaAtual - 2); $p <= min($totalPaginas, $paginaAtual + 2); $p++): ?>
                                <?php if ($p === $paginaAtual): ?>
                                    <li class="paginacao-item active"><span class="paginacao-link active-link" style="background: var(--cor-primaria, #0d9488); color: #ffffff; border-color: var(--cor-primaria, #0d9488); font-weight: 700;"><?= $p ?></span></li>
                                <?php else: ?>
                                    <li class="paginacao-item"><a class="paginacao-link" href="<?= h($urlBase(['pagina' => $p])) ?>"><?= $p ?></a></li>
                                <?php endif; ?>
                            <?php endfor; ?>
                            <li class="paginacao-item <?= $paginaAtual >= $totalPaginas ? 'disabled' : '' ?>">
                                <a class="paginacao-link" href="<?= $paginaAtual >= $totalPaginas ? 'javascript:void(0)' : h($urlBase(['pagina' => $paginaAtual + 1])) ?>" title="Próxima página"><i class="fas fa-chevron-right"></i></a>
                            </li>
                        </ul>
                    </nav>
                <?php endif; ?>
            </div>

        <?php else: ?>
            <!-- Lista pesquisavel de embarcacoes -->
            <form method="get" action="<?= APP_URL ?>documentos" class="filtros" style="margin: 15px 20px; display: flex; gap: 10px; align-items: flex-end; flex-wrap: wrap;">
                <?php if ($porPagina !== 15): ?>
                    <input type="hidden" name="por_pagina" value="<?= (int)$porPagina ?>">
                <?php endif; ?>
                <div class="form-group" style="margin-bottom: 0; flex: 1; min-width: 240px;">
                    <label for="buscaEmbarcacaoDoc"><i class="fas fa-search"></i> Buscar embarcação</label>
                    <input type="search" name="busca" id="buscaEmbarcacaoDoc" value="<?= h($busca) ?>" placeholder="Nome, número de inscrição, proprietário ou tipo...">
                </div>
                <button type="submit" class="btn btn-primary" style="height: 42px; display: inline-flex; align-items: center; gap: 6px; padding: 0 16px; border-radius: 6px; font-weight: 600;">
                    <i class="fas fa-filter"></i> Filtrar
                </button>
                <?php if ($busca !== ''): ?>
                    <a href="<?= h($urlBase(['busca' => '', 'pagina' => 1])) ?>" class="btn btn-secondary" style="height: 42px; display: inline-flex; align-items: center; gap: 6px; padding: 0 14px; border-radius: 6px;" title="Limpar busca">
                        <i class="fas fa-times"></i> Limpar
                    </a>
                <?php endif; ?>
            </form>

            <?php if (empty($embarcacoes)): ?>
                <div class="tabela-vazia">
                    <i class="fas fa-ship"></i>
                    <h3>Nenhuma embarcação encontrada</h3>
                    <p><?= $busca !== '' ? 'Nenhum resultado para os termos pesquisados.' : 'Não há embarcações ativas cadastradas.' ?></p>
                </div>
            <?php else: ?>
                <div class="table-responsive"><table id="tabelaEmbarcacoesDocumentos">
                    <thead>
                        <tr>
                            <th>Embarcação</th>
                            <th>Inscrição</th>
                            <th>Proprietário / Cliente</th>
                            <th style="text-align: center;">Documentos</th>
                            <th style="text-align: center;">Pasta digital</th>
                            <th style="width: 110px; text-align: center;">Ações</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($embarcacoes as $e): ?>
                        <tr>
                            <td><strong><?= h($e['nome']) ?></strong><br><small class="text-muted"><?= h($e['tipo_embarcacao'] ?: '-') ?></small></td>
                            <td><?= h($e['numero_inscricao'] ?: '-') ?></td>
                            <td><?= h($e['cliente_nome'] ?: ($e['proprietario'] ?: '-')) ?></td>
                            <td style="text-align: center;"><strong><?= (int)$e['total_docs'] ?></strong></td>
                            <td style="text-align: center;">
                                <?php if (!empty($e['pasta_digital_url'])): ?>
                                    <a href="<?= h($e['pasta_digital_url']) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-secondary btn-sm" title="Abrir pasta digital">
                                        <i class="fas fa-folder-open"></i> Abrir
                                    </a>
                                <?php else: ?>
                                    <span class="text-muted">—</span>
                                <?php endif; ?>
                            </td>
                            <td style="text-align: center;">
                                <a href="<?= h($urlBase(['embarcacao_id' => $e['id'], 'busca' => '', 'tipo' => '', 'pagina' => 1])) ?>" class="btn btn-primary btn-sm btn-has-text" title="Ver documentos da embarcação">
                                    <i class="fas fa-folder-open"></i> Documentos
                                </a>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table></div>
            <?php endif; ?>

            <div class="card-footer" style="padding: 14px 20px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
                <small class="text-muted">
                    <i class="fas fa-info-circle"></i>
                    Mostrando <strong><?= $registroInicioLista ?></strong> a <strong><?= $registroFimLista ?></strong> de <strong><?= $totalEmbarcacoes ?></strong> embarcação(ões) ativa(s)
                </small>
                <?php if ($totalPaginasLista > 1): ?>
                    <nav aria-label="Navegação de páginas de embarcações">
                        <ul class="paginacao-documentos">
                            <li class="paginacao-item <?= $paginaAtual <= 1 ? 'disabled' : '' ?>">
                                <a class="paginacao-link" href="<?= $paginaAtual <= 1 ? 'javascript:void(0)' : h($urlBase(['pagina' => $paginaAtual - 1])) ?>" title="Página anterior"><i class="fas fa-chevron-left"></i></a>
                            </li>
                            <?php for ($p = max(1, $paginaAtual - 2); $p <= min($totalPaginasLista, $paginaAtual + 2); $p++): ?>
                                <?php if ($p === $paginaAtual): ?>
                                    <li class="paginacao-item active"><span class="paginacao-link active-link" style="background: var(--cor-primaria, #0d9488); color: #ffffff; border-color: var(--cor-primaria, #0d9488); font-weight: 700;"><?= $p ?></span></li>
                                <?php else: ?>
                                    <li class="paginacao-item"><a class="paginacao-link" href="<?= h($urlBase(['pagina' => $p])) ?>"><?= $p ?></a></li>
                                <?php endif; ?>
                            <?php endfor; ?>
                            <li class="paginacao-item <?= $paginaAtual >= $totalPaginasLista ? 'disabled' : '' ?>">
                                <a class="paginacao-link" href="<?= $paginaAtual >= $totalPaginasLista ? 'javascript:void(0)' : h($urlBase(['pagina' => $paginaAtual + 1])) ?>" title="Próxima página"><i class="fas fa-chevron-right"></i></a>
                            </li>
                        </ul>
                    </nav>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <div style="padding: 12px 20px; border-top: 1px solid var(--cor-borda, #e2e8f0);">
            <small class="text-muted">
                <i class="fas fa-shield-alt"></i>
                Para validar a autenticidade de um documento pelo código/hash, acesse
                <a href="<?= APP_URL ?>autenticidade">Autenticidade e Validação Documental</a>.
                Os documentos aqui listados são os originais do sistema; esta área não cria cópias.
            </small>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
