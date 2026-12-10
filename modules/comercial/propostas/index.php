<?php
/**
 * MÓDULO: COMERCIAL > PROPOSTAS
 * Arquivo: index.php - Listagem de propostas com filtros
 * Acesso: ADMIN (completo) | VISTORIADOR (apenas visualização)
 */

require_once __DIR__ . '/../../../config.php';
require_once __DIR__ . '/../../../includes/functions.php';
require_once __DIR__ . '/../../../includes/auth.php';

verificar_sessao();
$cargo = getCargo();
exigirAcesso('comercial');

// ============================================
// FILTROS
// ============================================
$filtro_status   = $_GET['status'] ?? 'todos';
$filtro_busca    = trim($_GET['busca'] ?? '');
$filtro_data_ini = $_GET['data_ini'] ?? '';
$filtro_data_fim = $_GET['data_fim'] ?? '';
$paginaAtual     = max(1, (int)($_GET['pagina'] ?? 1));
$porPagina       = (int)($_GET['por_pagina'] ?? 15);
if (!in_array($porPagina, [10, 15, 25, 50, 100], true)) {
    $porPagina = 15;
}

$propostaUrl = function(array $novos = []) use (&$filtro_status, &$filtro_busca, &$filtro_data_ini, &$filtro_data_fim, &$paginaAtual, &$porPagina): string {
    $params = [
        'status' => $filtro_status !== 'todos' ? $filtro_status : null,
        'busca' => $filtro_busca !== '' ? $filtro_busca : null,
        'data_ini' => $filtro_data_ini !== '' ? $filtro_data_ini : null,
        'data_fim' => $filtro_data_fim !== '' ? $filtro_data_fim : null,
        'por_pagina' => (int)$porPagina !== 15 ? (int)$porPagina : null,
        'pagina' => (int)$paginaAtual > 1 ? (int)$paginaAtual : null,
    ];
    foreach ($novos as $k => $v) {
        if ($v === null || $v === '' || ($k === 'pagina' && (int)$v <= 1) || ($k === 'por_pagina' && (int)$v === 15) || ($k === 'status' && $v === 'todos')) {
            unset($params[$k]);
        } else {
            $params[$k] = $v;
        }
    }
    $query = http_build_query($params);
    return APP_URL . 'comercial/propostas' . ($query ? '?' . $query : '');
};

$where = [];
$params = [];

if ($cargo === 'VENDEDOR') {
    $where[] = 'p.criado_por = :vendedor_id';
    $params[':vendedor_id'] = $_SESSION['usuario_id'];
}

if ($filtro_status !== 'todos') {
    $where[] = 'p.status = :status';
    $params[':status'] = $filtro_status;
}

if (!empty($filtro_busca)) {
    propostasAplicarFiltroBusca($where, $params, $filtro_busca);
}

if (!empty($filtro_data_ini)) {
    $where[] = 'p.data_emissao >= :data_ini';
    $params[':data_ini'] = $filtro_data_ini;
}

if (!empty($filtro_data_fim)) {
    $where[] = 'p.data_emissao <= :data_fim';
    $params[':data_fim'] = $filtro_data_fim;
}

$sqlWhere = '';
if (!empty($where)) {
    $sqlWhere = 'WHERE ' . implode(' AND ', $where);
}

// ============================================
// BUSCAR PROPOSTAS COM PAGINAÇÃO
// ============================================
$totalPropostas = 0;
$somaTotal = 0.0;
$totalPaginas = 1;
$offset = 0;
$registroInicio = 0;
$registroFim = 0;

try {
    // Total de registros e soma geral do filtro
    $sqlCount = "SELECT COUNT(*), COALESCE(SUM(p.valor_total), 0)
                 FROM propostas p
                 INNER JOIN clientes c ON c.id = p.cliente_id
                 {$sqlWhere}";
    $stmtCount = $pdo->prepare($sqlCount);
    $stmtCount->execute($params);
    $resCount = $stmtCount->fetch(PDO::FETCH_NUM);
    $totalPropostas = (int)($resCount[0] ?? 0);
    $somaTotal = (float)($resCount[1] ?? 0.0);

    $totalPaginas = max(1, (int)ceil($totalPropostas / $porPagina));
    if ($paginaAtual > $totalPaginas) {
        $paginaAtual = $totalPaginas;
    }
    $offset = ($paginaAtual - 1) * $porPagina;
    $registroInicio = $totalPropostas > 0 ? $offset + 1 : 0;
    $registroFim = min($offset + $porPagina, $totalPropostas);

    $sql = "SELECT p.*, c.nome AS cliente_nome, c.cpf_cnpj AS cliente_cpfcnpj,
                   c.email AS cliente_email
            FROM propostas p
            INNER JOIN clientes c ON c.id = p.cliente_id
            {$sqlWhere}
            ORDER BY p.created_at DESC
            LIMIT :limite OFFSET :offset";
    $stmt = $pdo->prepare($sql);
    foreach ($params as $k => $v) {
        $stmt->bindValue($k, $v);
    }
    $stmt->bindValue(':limite', $porPagina, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();
    $propostas = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Buscar embarcações de cada proposta
    $embarcacoesPorProposta = !empty($propostas)
        ? propostasBuscarEmbarcacoesMapa($pdo, array_column($propostas, 'id'))
        : [];
} catch (Exception $e) {
    error_log('Erro ao listar propostas: ' . $e->getMessage());
    $propostas = [];
    $embarcacoesPorProposta = [];
}

// Status com labels e cores
$statusConfig = [
    'rascunho'  => ['label' => 'Rascunho',  'cor' => 'secondary'],
    'enviada'   => ['label' => 'Enviada',   'cor' => 'info'],
    'aprovada'  => ['label' => 'Aprovada',  'cor' => 'success'],
    'assinada'  => ['label' => 'Assinada',  'cor' => 'success'],
    'recusada'  => ['label' => 'Recusada',  'cor' => 'danger'],
    'cancelada' => ['label' => 'Cancelada', 'cor' => 'warning'],
];

// Modo visualização de detalhe?
$visualizar = isset($_GET['visualizar']) && !empty($_GET['id']);
$propostaDetalhe = null;
$servicosDetalhe = [];

if ($visualizar) {
    $idDetalhe = $_GET['id'] ?? '';
    if (!empty($idDetalhe)) {
        // Buscar proposta
        $stmtDet = $pdo->prepare("
            SELECT p.*, c.nome AS cliente_nome, c.cpf_cnpj AS cliente_cpfcnpj,
                   c.telefone AS cliente_telefone, c.email AS cliente_email
            FROM propostas p
            INNER JOIN clientes c ON c.id = p.cliente_id
            WHERE p.id = :id
        ");
        $stmtDet->execute([':id' => $idDetalhe]);
        $propostaDetalhe = $stmtDet->fetch(PDO::FETCH_ASSOC);

        if ($propostaDetalhe) {
            // Buscar embarcações vinculadas diretamente ou via serviços
            $stmtEmbDet = $pdo->prepare("
                SELECT DISTINCT sub.id, sub.nome, sub.registro, sub.numero_inscricao, sub.tipo_embarcacao,
                       sub.comprimento_total, sub.boca_moldada, sub.pontal_moldado, sub.porto_inscricao
                FROM (
                    SELECT e.id, e.nome, e.registro, e.numero_inscricao, e.tipo_embarcacao,
                           e.comprimento_total, e.boca_moldada, e.pontal_moldado, e.porto_inscricao
                    FROM propostas_embarcacoes pe
                    INNER JOIN embarcacoes e ON e.id = pe.embarcacao_id
                    WHERE pe.proposta_id = :pid1
                    UNION
                    SELECT e2.id, e2.nome, e2.registro, e2.numero_inscricao, e2.tipo_embarcacao,
                           e2.comprimento_total, e2.boca_moldada, e2.pontal_moldado, e2.porto_inscricao
                    FROM propostas_servicos ps
                    INNER JOIN embarcacoes e2 ON e2.id = ps.embarcacao_id
                    WHERE ps.proposta_id = :pid2
                ) sub
                ORDER BY sub.nome ASC
            ");
            $stmtEmbDet->execute([':pid1' => $idDetalhe, ':pid2' => $idDetalhe]);
            $embarcacoesDetalhe = $stmtEmbDet->fetchAll(PDO::FETCH_ASSOC);

            $nomesEmbarcacoesDetalhe = [];
            foreach ($embarcacoesDetalhe as $emb) {
                $reg = !empty($emb['numero_inscricao']) ? $emb['numero_inscricao'] : ($emb['registro'] ?? '');
                $nomesEmbarcacoesDetalhe[] = $emb['nome'] . (!empty($reg) ? ' (' . $reg . ')' : '');
            }
            $embResumoTexto = !empty($nomesEmbarcacoesDetalhe) ? implode(', ', $nomesEmbarcacoesDetalhe) : 'Não informada';

            // Buscar serviços do detalhe
            $stmtServDet = $pdo->prepare("
                SELECT ps.*, s.nome AS servico_nome, e.nome AS embarcacao_nome, e.registro AS embarcacao_registro
                FROM propostas_servicos ps
                INNER JOIN servicos s ON s.id = ps.servico_id
                LEFT JOIN embarcacoes e ON e.id = ps.embarcacao_id
                WHERE ps.proposta_id = :pid
                ORDER BY ps.embarcacao_id, s.nome ASC
            ");
            $stmtServDet->execute([':pid' => $idDetalhe]);
            $servicosDetalhe = $stmtServDet->fetchAll(PDO::FETCH_ASSOC);
        }
    }
}

$titulo_page = 'Propostas - ERP Sistema';
require_once __DIR__ . '/../../../includes/header.php';
require_once __DIR__ . '/../../../includes/sidebar.php';
?>

<div class="conteudo-principal">

    <?php if ($visualizar && $propostaDetalhe): ?>
    <!-- ===== MODO VISUALIZAÇÃO DE DETALHE ===== -->
    <div class="welcome-section" style="margin-bottom: 20px;">
        <div>
            <h1><i class="fas fa-file-invoice text-success"></i> Proposta <?php echo h($propostaDetalhe['numero']); ?> &mdash; <?php echo h($propostaDetalhe['cliente_nome']); ?></h1>
            <p>
                <span class="badge badge-<?php echo $statusConfig[$propostaDetalhe['status']]['cor'] ?? 'secondary'; ?>">
                    <?php echo $statusConfig[$propostaDetalhe['status']]['label'] ?? $propostaDetalhe['status']; ?>
                </span>
                &middot; <i class="fas fa-ship" style="color: #087653;"></i> <strong>Embarcação:</strong> <span style="font-weight: 600; color: #087653;"><?php echo h($embResumoTexto); ?></span>
                &middot; Emitida em <?php echo date('d/m/Y', strtotime($propostaDetalhe['data_emissao'])); ?>
                &middot; Válida até <?php echo !empty($propostaDetalhe['data_validade']) ? date('d/m/Y', strtotime($propostaDetalhe['data_validade'])) : '-'; ?>
            </p>
        </div>
        <div style="display: flex; gap: 10px;">
            <?php
                $podeEditarDetalhe = in_array($cargo, ['ADMIN', 'SECRETARIA', 'VENDEDOR'], true)
                    && ($cargo === 'ADMIN' || $cargo === 'SECRETARIA' || ($propostaDetalhe['criado_por'] ?? '') === ($_SESSION['usuario_id'] ?? ''))
                    && ($propostaDetalhe['status'] ?? '') === 'rascunho'
                    && empty($propostaDetalhe['assinado']);
                $podeAprovarManualDetalhe = in_array($cargo, ['ADMIN', 'SECRETARIA', 'VENDEDOR'], true)
                    && empty($propostaDetalhe['assinado'])
                    && ($propostaDetalhe['status'] ?? '') !== 'assinada'
                    && !in_array(($propostaDetalhe['status'] ?? ''), ['cancelada', 'recusada'], true)
                    && ($cargo === 'ADMIN' || $cargo === 'SECRETARIA' || ($propostaDetalhe['criado_por'] ?? '') === ($_SESSION['usuario_id'] ?? ''));
            ?>
            <?php if ($podeEditarDetalhe): ?>
            <a href="<?php echo APP_URL; ?>comercial/nova?id=<?php echo urlencode($idDetalhe); ?>" class="btn btn-primary">
                <i class="fas fa-pen"></i> Editar
            </a>
            <?php endif; ?>
            <a href="<?php echo APP_URL; ?>comercial/pdf?id=<?php echo urlencode($idDetalhe); ?>" class="btn btn-primary" target="_blank">
                <i class="fas fa-file-pdf"></i> Gerar PDF
            </a>
            <?php if ($podeAprovarManualDetalhe): ?>
            <form method="POST" action="<?php echo APP_URL; ?>comercial/propostas/actions" style="display: inline;"
                  onsubmit="return confirm('Aceitar e marcar a proposta <?php echo h(addslashes($propostaDetalhe['numero'])); ?> como assinada manualmente? Ela seguirá para o fluxo de agendamento e financeiro.');">
                <input type="hidden" name="csrf_token" value="<?php echo gerarCSRF(); ?>">
                <input type="hidden" name="action" value="aprovar_assinatura_manual">
                <input type="hidden" name="id" value="<?php echo h($idDetalhe); ?>">
                <button type="submit" class="btn btn-success" title="Aceitar e Marcar como Assinada">
                    <i class="fas fa-circle-check"></i> Aceitar / Assinar Manualmente
                </button>
            </form>
            <?php endif; ?>
            <?php if (in_array($cargo, ['ADMIN', 'VENDEDOR']) && !empty($propostaDetalhe['cliente_email'])): ?>
            <form method="POST" action="<?php echo APP_URL; ?>comercial/propostas/actions" style="display: inline;"
                  onsubmit="return confirm('Enviar proposta <?php echo h(addslashes($propostaDetalhe['numero'])); ?> por e-mail para <?php echo h(addslashes($propostaDetalhe['cliente_email'])); ?>?')">
                <input type="hidden" name="csrf_token" value="<?php echo gerarCSRF(); ?>">
                <input type="hidden" name="action" value="enviar_proposta">
                <input type="hidden" name="id" value="<?php echo h($idDetalhe); ?>">
                <button type="submit" class="btn btn-success">
                    <i class="fas fa-envelope"></i> Enviar Proposta
                </button>
            </form>
            <?php elseif (in_array($cargo, ['ADMIN', 'VENDEDOR'])): ?>
            <button type="button" class="btn btn-secondary" disabled title="Cliente sem e-mail cadastrado">
                <i class="fas fa-envelope"></i> Sem e-mail
            </button>
            <?php endif; ?>
            <a href="<?php echo APP_URL; ?>comercial/propostas" class="btn btn-secondary">
                <i class="fas fa-arrow-left"></i> Voltar
            </a>
        </div>
    </div>

    <!-- Dados do Cliente -->
    <div class="card" style="margin-bottom: 20px;">
        <div class="card-header">
            <h3><i class="fas fa-user-tie"></i> Dados do Cliente</h3>
        </div>
        <div class="card-body" style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px; padding: 16px 20px;">
            <div>
                <small class="text-muted">Nome</small>
                <div style="font-weight: 600;"><?php echo h($propostaDetalhe['cliente_nome']); ?></div>
            </div>
            <div>
                <small class="text-muted">CPF/CNPJ</small>
                <div><?php echo h($propostaDetalhe['cliente_cpfcnpj'] ?? '-'); ?></div>
            </div>
            <div>
                <small class="text-muted">Telefone</small>
                <div><?php echo h($propostaDetalhe['cliente_telefone'] ?? '-'); ?></div>
            </div>
            <div>
                <small class="text-muted">Email</small>
                <div><?php echo h($propostaDetalhe['cliente_email'] ?? '-'); ?></div>
            </div>
        </div>
    </div>

    <!-- Dados da Embarcação (Identificação Náutica) -->
    <div class="card" style="margin-bottom: 20px;">
        <div class="card-header" style="display: flex; justify-content: space-between; align-items: center;">
            <h3 style="margin: 0;"><i class="fas fa-ship text-success"></i> <?php echo count($embarcacoesDetalhe) > 1 ? 'Embarcações Vinculadas' : 'Dados da Embarcação'; ?></h3>
            <?php if (!empty($embarcacoesDetalhe)): ?>
                <span class="badge badge-info"><?php echo count($embarcacoesDetalhe); ?> embarcação(ões)</span>
            <?php endif; ?>
        </div>
        <div class="card-body" style="padding: 16px 20px;">
            <?php if (empty($embarcacoesDetalhe)): ?>
                <div style="color: var(--cor-texto-secundario); padding: 8px 0;">
                    <i class="fas fa-info-circle"></i> Nenhuma embarcação vinculada diretamente a esta proposta.
                </div>
            <?php else: ?>
                <?php foreach ($embarcacoesDetalhe as $idx => $emb): ?>
                    <?php if ($idx > 0): ?><hr style="margin: 16px 0; border: 0; border-top: 1px dashed var(--cor-borda);"><?php endif; ?>
                    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 14px; align-items: start;">
                        <div>
                            <small class="text-muted" style="display: block; margin-bottom: 2px;">Nome da Embarcação</small>
                            <div style="font-weight: 700; font-size: 1.05rem; color: #087653;">
                                <a href="<?php echo APP_URL; ?>embarcacoes/ver?id=<?php echo urlencode($emb['id']); ?>" target="_blank" style="text-decoration: none; color: inherit;" title="Abrir cadastro da embarcação">
                                    <i class="fas fa-ship me-1"></i> <?php echo h($emb['nome']); ?> <i class="fas fa-external-link-alt" style="font-size: 0.75rem; vertical-align: middle;"></i>
                                </a>
                            </div>
                        </div>
                        <div>
                            <small class="text-muted" style="display: block; margin-bottom: 2px;">Inscrição / Registro Capitania</small>
                            <div style="font-weight: 600;"><?php echo h(!empty($emb['numero_inscricao']) ? $emb['numero_inscricao'] : ($emb['registro'] ?? '-')); ?></div>
                        </div>
                        <div>
                            <small class="text-muted" style="display: block; margin-bottom: 2px;">Tipo de Embarcação</small>
                            <div><?php echo h($emb['tipo_embarcacao'] ?? 'Não informado'); ?></div>
                        </div>
                        <div>
                            <small class="text-muted" style="display: block; margin-bottom: 2px;">Porto de Inscrição</small>
                            <div><?php echo h($emb['porto_inscricao'] ?? '-'); ?></div>
                        </div>
                        <?php if (!empty($emb['comprimento_total']) || !empty($emb['boca_moldada']) || !empty($emb['pontal_moldado'])): ?>
                        <div style="grid-column: 1 / -1; background: var(--bg-surface-2, #f8fafc); padding: 10px 14px; border-radius: 6px; border: 1px solid var(--border, #e2e8f0); display: flex; gap: 20px; flex-wrap: wrap; font-size: 0.88rem;">
                            <span><small class="text-muted">Comprimento:</small> <strong><?php echo number_format((float)$emb['comprimento_total'], 2, ',', '.'); ?> m</strong></span>
                            <span><small class="text-muted">Boca:</small> <strong><?php echo number_format((float)$emb['boca_moldada'], 2, ',', '.'); ?> m</strong></span>
                            <span><small class="text-muted">Pontal:</small> <strong><?php echo number_format((float)$emb['pontal_moldado'], 2, ',', '.'); ?> m</strong></span>
                        </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>

    <div class="card" style="margin-bottom: 20px;">
        <div class="card-header">
            <h3><i class="fas fa-user-check"></i> Responsável pelo fechamento da proposta</h3>
        </div>
        <div class="card-body" style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px; padding: 16px 20px;">
            <div>
                <small class="text-muted">Nome</small>
                <div style="font-weight: 600;"><?php echo h($propostaDetalhe['responsavel_fechamento_nome'] ?? '-'); ?></div>
            </div>
            <div>
                <small class="text-muted">Telefone</small>
                <div><?php echo h($propostaDetalhe['responsavel_fechamento_telefone'] ?? '-'); ?></div>
            </div>
        </div>
    </div>

    <!-- Serviços -->
    <div class="card" style="margin-bottom: 20px;">
        <div class="card-header">
            <h3><i class="fas fa-list-check"></i> Serviços Contratados</h3>
        </div>
        <div class="card-body" style="padding: 0;">
            <?php if (empty($servicosDetalhe)): ?>
                <div style="padding: 30px; text-align: center; color: var(--cor-texto-secundario);">
                    <i class="fas fa-info-circle"></i> Nenhum serviço vinculado.
                </div>
            <?php else: ?>
                <table style="width: 100%; border-collapse: collapse;">
                    <thead>
                        <tr style="background: var(--cor-sidebar); border-bottom: 2px solid var(--cor-borda);">
                            <th style="text-align: left; padding: 10px 15px;">Serviço</th>
                            <th style="text-align: center; padding: 10px 15px; width: 80px;">Qtd</th>
                            <th style="text-align: right; padding: 10px 15px; width: 120px;">Preço Unit.</th>
                            <th style="text-align: right; padding: 10px 15px; width: 120px;">Subtotal</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php 
                        $subtotalDetalhe = 0;
                        $ultimaEmb = '';
                        foreach ($servicosDetalhe as $sv): 
                            $preco = (float)$sv['preco_aplicado'];
                            $qtd = (int)$sv['quantidade'];
                            $sub = round($preco * $qtd, 2);
                            $subtotalDetalhe += $sub;
                            $embLabel = !empty($sv['embarcacao_nome']) ? $sv['embarcacao_nome'] . (!empty($sv['embarcacao_registro']) ? ' (' . $sv['embarcacao_registro'] . ')' : '') : '';
                        ?>
                            <?php if ($embLabel !== '' && $embLabel !== $ultimaEmb): $ultimaEmb = $embLabel; ?>
                            <tr style="background: rgba(46,204,113,0.05);">
                                <td colspan="4" style="padding: 8px 15px; font-weight: 600; color: var(--cor-destaque); font-size: 0.85rem;">
                                    <i class="fas fa-ship"></i> <?php echo h($embLabel); ?>
                                </td>
                            </tr>
                            <?php endif; ?>
                            <tr style="border-bottom: 1px solid var(--cor-borda);">
                                <td style="padding: 8px 15px;"><?php echo h($sv['servico_nome']); ?></td>
                                <td style="text-align: center; padding: 8px 15px;"><?php echo $qtd; ?></td>
                                <td style="text-align: right; padding: 8px 15px;">R$ <?php echo number_format($preco, 2, ',', '.'); ?></td>
                                <td style="text-align: right; padding: 8px 15px; font-weight: 600;">R$ <?php echo number_format($sub, 2, ',', '.'); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>

                <!-- Totais do detalhe -->
                <div style="padding: 16px 20px; background: var(--cor-sidebar); border-top: 2px solid var(--cor-borda);">
                    <?php
                    $descTipoDet = $propostaDetalhe['tipo_desconto'] ?? 'perc';
                    $descPercDet = (float)($propostaDetalhe['desconto_percentual'] ?? 0);
                    $descValDet = (float)($propostaDetalhe['desconto_valor'] ?? 0);
                    if ($descValDet <= 0 && $descPercDet > 0) {
                        $descValDet = round($subtotalDetalhe * ($descPercDet / 100), 2);
                    }
                    $totalDet = max(0, round($subtotalDetalhe - $descValDet, 2));
                    $parcDet = (int)$propostaDetalhe['parcelas'];
                    $valParcDet = ($parcDet > 0) ? round($totalDet / $parcDet, 2) : $totalDet;
                    ?>
                    <div style="display: flex; justify-content: space-between; margin-bottom: 6px;">
                        <span class="text-muted">Subtotal</span>
                        <span style="font-weight: 600;">R$ <?php echo number_format($subtotalDetalhe, 2, ',', '.'); ?></span>
                    </div>
                    <?php if ($descValDet > 0): ?>
                    <div style="display: flex; justify-content: space-between; margin-bottom: 6px;">
                        <span class="text-muted"><?php echo $descTipoDet === 'valor' ? 'Desconto' : 'Desconto (' . number_format($descPercDet, 2, ',', '.') . '%)'; ?></span>
                        <span style="font-weight: 600; color: var(--cor-erro);">- R$ <?php echo number_format($descValDet, 2, ',', '.'); ?></span>
                    </div>
                    <?php endif; ?>
                    <div style="display: flex; justify-content: space-between; padding-top: 8px; border-top: 1px solid var(--cor-borda);">
                        <span style="font-weight: 700; color: var(--cor-destaque);">TOTAL GERAL</span>
                        <span style="font-size: 1.3rem; font-weight: 700; color: var(--cor-destaque);">R$ <?php echo number_format($totalDet, 2, ',', '.'); ?></span>
                    </div>
                    <div style="margin-top: 8px; font-size: 0.85rem; color: var(--cor-texto-secundario);">
                        <?php echo $parcDet; ?>x de R$ <?php echo number_format($valParcDet, 2, ',', '.'); ?> &middot; Forma: <?php
                            $fpMap = ['a_vista' => 'À Vista', 'parcelado' => 'Parcelado', 'boleto' => 'Boleto', 'pix' => 'PIX'];
                            echo $fpMap[$propostaDetalhe['forma_pagamento']] ?? $propostaDetalhe['forma_pagamento'];
                        ?>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Observações -->
    <?php if (!empty($propostaDetalhe['observacoes'])): ?>
    <div class="card" style="margin-bottom: 20px;">
        <div class="card-header">
            <h3><i class="fas fa-sticky-note"></i> Observações</h3>
        </div>
        <div class="card-body" style="padding: 16px 20px;">
            <p style="white-space: pre-wrap; margin: 0;"><?php echo nl2br(h($propostaDetalhe['observacoes'])); ?></p>
        </div>
    </div>
    <?php endif; ?>

    <?php else: ?>
    <!-- ===== MODO LISTAGEM ===== -->
    <div class="welcome-section" style="margin-bottom: 20px;">
        <div>
            <h1><i class="fas fa-file-invoice"></i> Propostas</h1>
            <p>Gerencie as propostas comerciais do sistema.</p>
        </div>
        <div style="display: flex; gap: 10px;">
            <a href="<?php echo APP_URL; ?>comercial/nova" class="btn btn-primary">
                <i class="fas fa-plus"></i> Nova Proposta
            </a>
            <a href="<?php echo APP_URL; ?>comercial" class="btn btn-secondary">
                <i class="fas fa-chart-line"></i> Dashboard
            </a>
        </div>
    </div>

    <div class="tabela-container">
        <div class="tabela-header">
            <h3><i class="fas fa-list"></i> Todas as Propostas</h3>
        </div>

        <!-- Filtros -->
        <?php propostasRenderFiltrosBar($statusConfig, $filtro_busca, $filtro_status, $filtro_data_ini, $filtro_data_fim); ?>

        <div id="propostasListaContainer">
        <?php if (empty($propostas)): ?>
            <div class="tabela-vazia">
                <i class="fas fa-file-invoice"></i>
                <h3>Nenhuma proposta encontrada</h3>
                <p>
                    <?php if ($filtro_status !== 'todos' || !empty($filtro_busca)): ?>
                        Nenhum resultado para os filtros aplicados.
                    <?php else: ?>
                        Clique em "Nova Proposta" para criar a primeira proposta.
                    <?php endif; ?>
                </p>
                <?php if (in_array($cargo, ['ADMIN', 'SECRETARIA', 'VENDEDOR'])): ?>
                <a href="<?php echo APP_URL; ?>comercial/nova" class="btn btn-primary">
                    <i class="fas fa-plus"></i> Nova Proposta
                </a>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <table id="tabelaPropostas">
                <thead>
                    <tr>
                        <th>Número / Empresa</th>
                        <th>CPF / CNPJ</th>
                        <th>Embarcação(ões)</th>
                        <th>Valor Total</th>
                        <th>Parcelas</th>
                        <th>Status</th>
                        <th>Data</th>
                        <th style="width: 170px;">Ações</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($propostas as $p): ?>
                    <?php
                        $pid = $p['id'];
                        $embarcacoesLista = $embarcacoesPorProposta[$pid] ?? [];
                        $embNomes = !empty($embarcacoesLista) ? implode(', ', $embarcacoesLista) : '<em class="text-muted">N/I</em>';
                        $statusCfg = $statusConfig[$p['status']] ?? ['label' => $p['status'], 'cor' => 'secondary'];
                        $podeEditar = in_array($cargo, ['ADMIN', 'SECRETARIA', 'VENDEDOR'], true)
                            && ($cargo === 'ADMIN' || $cargo === 'SECRETARIA' || ($p['criado_por'] ?? '') === ($_SESSION['usuario_id'] ?? ''))
                            && ($p['status'] ?? '') === 'rascunho'
                            && empty($p['assinado']);
                        $podeAprovarManual = in_array($cargo, ['ADMIN', 'SECRETARIA', 'VENDEDOR'], true)
                            && ($cargo === 'ADMIN' || $cargo === 'SECRETARIA' || ($p['criado_por'] ?? '') === ($_SESSION['usuario_id'] ?? ''))
                            && empty($p['assinado'])
                            && ($p['status'] ?? '') !== 'assinada'
                            && !in_array(($p['status'] ?? ''), ['cancelada', 'recusada'], true);
                    ?>
                    <tr>
                        <td>
                            <strong style="font-family: monospace; font-size: 0.95rem; color: #087653;"><?php echo h($p['numero']); ?></strong>
                            <div style="font-weight: 600; font-size: 0.88rem; color: var(--cor-texto, #0f172a); margin-top: 2px;">
                                <?php echo h($p['cliente_nome']); ?>
                            </div>
                        </td>
                        <td>
                            <div style="font-weight: 600;"><?php echo h(!empty($p['cliente_cpfcnpj']) ? $p['cliente_cpfcnpj'] : '-'); ?></div>
                            <?php if (!empty($p['cliente_email'])): ?>
                                <small style="color: var(--cor-texto-secundario); display: block;"><?php echo h($p['cliente_email']); ?></small>
                            <?php endif; ?>
                        </td>
                        <td>
                            <span style="display: inline-flex; align-items: center; gap: 5px; font-weight: 600; color: #087653;">
                                <i class="fas fa-ship"></i> <?php echo $embNomes; ?>
                            </span>
                        </td>
                        <td>
                            <strong style="color: var(--cor-destaque);">R$ <?php echo number_format((float)$p['valor_total'], 2, ',', '.'); ?></strong>
                        </td>
                        <td class="text-center"><?php echo (int)$p['parcelas']; ?>x</td>
                        <td>
                            <span class="badge badge-<?php echo $statusCfg['cor']; ?>">
                                <?php echo $statusCfg['label']; ?>
                            </span>
                        </td>
                        <td><small><?php echo date('d/m/Y', strtotime($p['data_emissao'])); ?></small></td>
                        <td>
                            <div style="display: flex; gap: 4px; flex-wrap: wrap;">
                                <a href="<?php echo APP_URL; ?>comercial/propostas?id=<?php echo urlencode($pid); ?>&visualizar=1"
                                   class="btn btn-secondary btn-sm" title="Visualizar" style="padding: 4px 8px;">
                                    <i class="fas fa-eye"></i>
                                </a>
                                <?php if ($podeEditar): ?>
                                <a href="<?php echo APP_URL; ?>comercial/nova?id=<?php echo urlencode($pid); ?>"
                                   class="btn btn-primary btn-sm" title="Editar proposta" style="padding: 4px 8px;">
                                    <i class="fas fa-pen"></i>
                                </a>
                                <?php endif; ?>
                                <a href="<?php echo APP_URL; ?>comercial/pdf?id=<?php echo urlencode($pid); ?>"
                                   class="btn btn-primary btn-sm" title="Gerar PDF" target="_blank" style="padding: 4px 8px;">
                                    <i class="fas fa-file-pdf"></i>
                                </a>
                                <?php if (!empty($p['cliente_email'])): ?>
                                <form method="POST" action="<?php echo APP_URL; ?>comercial/propostas/actions" style="display: inline;"
                                      onsubmit="return confirm('Enviar proposta <?php echo h(addslashes($p['numero'])); ?> por e-mail para <?php echo h(addslashes($p['cliente_email'])); ?>?')">
                                    <input type="hidden" name="csrf_token" value="<?php echo gerarCSRF(); ?>">
                                    <input type="hidden" name="action" value="enviar_proposta">
                                    <input type="hidden" name="id" value="<?php echo h($p['id']); ?>">
                                    <button type="submit" class="btn btn-success btn-sm" title="Enviar por e-mail para <?php echo h($p['cliente_email']); ?>" style="padding: 4px 8px;">
                                        <i class="fas fa-envelope"></i>
                                    </button>
                                </form>
                                <?php else: ?>
                                <button type="button" class="btn btn-secondary btn-sm" disabled title="Cliente sem e-mail cadastrado" style="padding: 4px 8px;">
                                    <i class="fas fa-envelope"></i>
                                </button>
                                <?php endif; ?>
                                <?php if ($podeAprovarManual): ?>
                                <form method="POST" action="<?php echo APP_URL; ?>comercial/propostas/actions" style="display: inline;"
                                      onsubmit="return confirm('Aceitar e marcar a proposta <?php echo h(addslashes($p['numero'])); ?> como assinada manualmente? Ela seguirá para o fluxo de agendamento e financeiro.');">
                                    <input type="hidden" name="csrf_token" value="<?php echo gerarCSRF(); ?>">
                                    <input type="hidden" name="action" value="aprovar_assinatura_manual">
                                    <input type="hidden" name="id" value="<?php echo h($p['id']); ?>">
                                    <button type="submit" class="btn btn-success btn-sm" title="Aceitar / Assinar Manualmente" style="padding: 4px 8px;">
                                        <i class="fas fa-circle-check"></i>
                                    </button>
                                </form>
                                <?php endif; ?>
                                <?php if ($cargo === 'ADMIN' || $cargo === 'SECRETARIA'): ?>
                                    <?php if ($p['status'] === 'enviada' || $p['status'] === 'rascunho'): ?>
                                    <form method="POST" action="<?php echo APP_URL; ?>comercial/propostas/actions" style="display: inline;"
                                          onsubmit="return confirm('Marcar proposta <?php echo h(addslashes($p['numero'])); ?> como APROVADA?')">
                                        <input type="hidden" name="csrf_token" value="<?php echo gerarCSRF(); ?>">
                                        <input type="hidden" name="action" value="aprovar_proposta">
                                        <input type="hidden" name="id" value="<?php echo h($p['id']); ?>">
                                        <button type="submit" class="btn btn-success btn-sm" title="Aprovar Proposta" style="padding: 4px 8px;">
                                            <i class="fas fa-check"></i>
                                        </button>
                                    </form>
                                    <form method="POST" action="<?php echo APP_URL; ?>comercial/propostas/actions" style="display: inline;"
                                          onsubmit="return confirm('Marcar proposta <?php echo h(addslashes($p['numero'])); ?> como RECUSADA?')">
                                        <input type="hidden" name="csrf_token" value="<?php echo gerarCSRF(); ?>">
                                        <input type="hidden" name="action" value="recusar_proposta">
                                        <input type="hidden" name="id" value="<?php echo h($p['id']); ?>">
                                        <button type="submit" class="btn btn-danger btn-sm" title="Recusar Proposta" style="padding: 4px 8px;">
                                            <i class="fas fa-times"></i>
                                        </button>
                                    </form>
                                    <?php endif; ?>

                                    <?php if ($p['status'] === 'aprovada'): ?>
                                    <form method="POST" action="<?php echo APP_URL; ?>comercial/propostas/actions" style="display: inline;"
                                          onsubmit="return confirm('Cancelar proposta <?php echo h(addslashes($p['numero'])); ?>?')">
                                        <input type="hidden" name="csrf_token" value="<?php echo gerarCSRF(); ?>">
                                        <input type="hidden" name="action" value="cancelar_proposta">
                                        <input type="hidden" name="id" value="<?php echo h($p['id']); ?>">
                                        <button type="submit" class="btn btn-warning btn-sm" title="Cancelar Proposta" style="padding: 4px 8px;">
                                            <i class="fas fa-ban"></i>
                                        </button>
                                    </form>
                                    <?php endif; ?>

                                    <?php if ($p['status'] === 'recusada' || $p['status'] === 'cancelada'): ?>
                                    <form method="POST" action="<?php echo APP_URL; ?>comercial/propostas/actions" style="display: inline;"
                                          onsubmit="return confirm('Reabrir proposta <?php echo h(addslashes($p['numero'])); ?>?')">
                                        <input type="hidden" name="csrf_token" value="<?php echo gerarCSRF(); ?>">
                                        <input type="hidden" name="action" value="reabrir_proposta">
                                        <input type="hidden" name="id" value="<?php echo h($p['id']); ?>">
                                        <button type="submit" class="btn btn-primary btn-sm" title="Reabrir Proposta" style="padding: 4px 8px;">
                                            <i class="fas fa-undo"></i>
                                        </button>
                                    </form>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>

        <div class="card-footer" style="padding: 14px 20px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
            <div style="display: flex; align-items: center; gap: 14px; flex-wrap: wrap;">
                <small class="text-muted">
                    <i class="fas fa-info-circle"></i> 
                    Mostrando <strong><?php echo $registroInicio; ?></strong> a <strong><?php echo $registroFim; ?></strong> de <strong><?php echo $totalPropostas; ?></strong> proposta(s)
                </small>
                <small class="text-muted" style="border-left: 1px solid #cbd5e1; padding-left: 12px;">
                    <strong>Soma total do filtro:</strong> R$ <?php echo number_format($somaTotal, 2, ',', '.'); ?>
                </small>
                <div style="display: flex; align-items: center; gap: 6px;">
                    <label for="selectPorPagina" style="font-size: 0.82rem; color: #64748b; margin: 0;">Exibir:</label>
                    <select id="selectPorPagina" class="form-control form-control-sm" style="width: auto; height: 32px; padding: 2px 8px; font-size: 0.82rem; border-radius: 6px; border: 1px solid #cbd5e1;" onchange="window.location.href=this.value">
                        <?php foreach ([10, 15, 25, 50, 100] as $qtd): ?>
                            <option value="<?php echo h($propostaUrl(['por_pagina' => $qtd, 'pagina' => 1])); ?>" <?php echo $porPagina === $qtd ? 'selected' : ''; ?>>
                                <?php echo $qtd; ?> por pág.
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <?php if ($totalPaginas > 1): ?>
                <nav aria-label="Navegação de páginas de propostas">
                    <ul class="paginacao-propostas" style="display: flex; align-items: center; gap: 5px; margin: 0; padding: 0; list-style: none;">
                        <!-- Primeira página -->
                        <li class="paginacao-item <?php echo $paginaAtual <= 1 ? 'disabled' : ''; ?>">
                            <a class="paginacao-link" href="<?php echo $paginaAtual <= 1 ? 'javascript:void(0)' : h($propostaUrl(['pagina' => 1])); ?>" title="Primeira página">
                                <i class="fas fa-angles-left"></i>
                            </a>
                        </li>

                        <!-- Página anterior -->
                        <li class="paginacao-item <?php echo $paginaAtual <= 1 ? 'disabled' : ''; ?>">
                            <a class="paginacao-link" href="<?php echo $paginaAtual <= 1 ? 'javascript:void(0)' : h($propostaUrl(['pagina' => $paginaAtual - 1])); ?>" title="Página anterior">
                                <i class="fas fa-chevron-left"></i>
                            </a>
                        </li>

                        <!-- Janela de páginas -->
                        <?php
                        $janelaInicio = max(1, $paginaAtual - 2);
                        $janelaFim = min($totalPaginas, $paginaAtual + 2);

                        if ($janelaInicio > 1) {
                            echo '<li class="paginacao-item"><a class="paginacao-link" href="' . h($propostaUrl(['pagina' => 1])) . '">1</a></li>';
                            if ($janelaInicio > 2) {
                                echo '<li class="paginacao-ellipsis" style="padding: 0 4px; color: #94a3b8;">...</li>';
                            }
                        }

                        for ($p = $janelaInicio; $p <= $janelaFim; $p++) {
                            if ($p === $paginaAtual) {
                                echo '<li class="paginacao-item active"><span class="paginacao-link active-link" style="background: var(--cor-primaria, #0d9488); color: #ffffff; border-color: var(--cor-primaria, #0d9488); font-weight: 700;">' . $p . '</span></li>';
                            } else {
                                echo '<li class="paginacao-item"><a class="paginacao-link" href="' . h($propostaUrl(['pagina' => $p])) . '">' . $p . '</a></li>';
                            }
                        }

                        if ($janelaFim < $totalPaginas) {
                            if ($janelaFim < $totalPaginas - 1) {
                                echo '<li class="paginacao-ellipsis" style="padding: 0 4px; color: #94a3b8;">...</li>';
                            }
                            echo '<li class="paginacao-item"><a class="paginacao-link" href="' . h($propostaUrl(['pagina' => $totalPaginas])) . '">' . $totalPaginas . '</a></li>';
                        }
                        ?>

                        <!-- Próxima página -->
                        <li class="paginacao-item <?php echo $paginaAtual >= $totalPaginas ? 'disabled' : ''; ?>">
                            <a class="paginacao-link" href="<?php echo $paginaAtual >= $totalPaginas ? 'javascript:void(0)' : h($propostaUrl(['pagina' => $paginaAtual + 1])); ?>" title="Próxima página">
                                <i class="fas fa-chevron-right"></i>
                            </a>
                        </li>

                        <!-- Última página -->
                        <li class="paginacao-item <?php echo $paginaAtual >= $totalPaginas ? 'disabled' : ''; ?>">
                            <a class="paginacao-link" href="<?php echo $paginaAtual >= $totalPaginas ? 'javascript:void(0)' : h($propostaUrl(['pagina' => $totalPaginas])); ?>" title="Última página">
                                <i class="fas fa-angles-right"></i>
                            </a>
                        </li>
                    </ul>
                </nav>
            <?php endif; ?>
        </div>
        </div><!-- /propostasListaContainer -->
    </div>
    <?php endif; ?>

</div>

<style>
.paginacao-link {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 32px;
    height: 32px;
    padding: 0 8px;
    border-radius: 6px;
    border: 1px solid #e2e8f0;
    background: #ffffff;
    color: #334155;
    font-size: 0.84rem;
    font-weight: 600;
    text-decoration: none;
    transition: all 0.15s ease;
}
.paginacao-link:hover:not(.active-link):not(.disabled) {
    background: #f1f5f9;
    border-color: #cbd5e1;
    color: #0f172a;
}
.paginacao-item.disabled .paginacao-link {
    opacity: 0.45;
    cursor: not-allowed;
    background: #f8fafc;
}
</style>

<?php propostasRenderScriptFiltroAjax(APP_URL . 'comercial/propostas', $porPagina); ?>

<?php require_once __DIR__ . '/../../../includes/footer.php'; ?>
