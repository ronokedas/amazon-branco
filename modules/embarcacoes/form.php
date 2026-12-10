<?php
/**
 * MODULO: EMBARCACOES
 * Arquivo: form.php - Formulario para criar / editar embarcacao
 */

require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/dados_teste_embarcacoes.php';

// Exigir login e permissao do modulo
verificar_sessao();
$cargo = getCargo();
exigirAcesso('embarcacoes');

// Buscar tipos de embarcacao
$tipos_embarcacao = [];
try {
    $stmt = $pdo->query("SELECT id, nome FROM tipos_embarcacao WHERE ativo = 1 ORDER BY nome ASC");
    $tipos_embarcacao = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    error_log('Erro ao buscar tipos de embarcacao: ' . $e->getMessage());
}

$dadosTesteAtivos = dadosTesteEmbarcacoesAtivos($pdo);
$perfisTeste = $dadosTesteAtivos ? perfisDadosTesteEmbarcacoes($tipos_embarcacao) : [];

// Buscar embarcacao se for edicao
$id = $_GET['id'] ?? '';
$embarcacao = null;
$isEdicao = false;

if (!empty($id)) {
    $isEdicao = true;
    try {
        $stmt = $pdo->prepare("SELECT * FROM embarcacoes WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => $id]);
        $embarcacao = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$embarcacao) {
            setMensagem('error', 'Embarcacao nao encontrada.');
            redirecionar(APP_URL . 'embarcacoes');
        }
    } catch (Exception $e) {
        error_log('Erro ao buscar embarcacao: ' . $e->getMessage());
        setMensagem('error', 'Erro ao carregar dados da embarcacao.');
        redirecionar(APP_URL . 'embarcacoes');
    }
}

// Pasta digital: nome de quem alterou o link pela ultima vez (auditoria).
$pastaDigitalAlteradoPorNome = '';
if ($isEdicao && !empty($embarcacao['pasta_digital_atualizado_por'])) {
    try {
        $stmtPasta = $pdo->prepare("SELECT nome FROM usuarios WHERE id = :id LIMIT 1");
        $stmtPasta->execute([':id' => $embarcacao['pasta_digital_atualizado_por']]);
        $pastaDigitalAlteradoPorNome = (string)($stmtPasta->fetchColumn() ?: '');
    } catch (Exception $e) {
        // Colunas da migration 139 ainda nao aplicadas: ignora a auditoria.
    }
}

// Preservar valores de envio anterior caso tenha ocorrido erro de validação
$valoresPreservados = $_SESSION['mensagem']['valores'] ?? [];
if (!empty($valoresPreservados)) {
    if (!$embarcacao) {
        $embarcacao = $valoresPreservados;
    } else {
        $embarcacao = array_merge($embarcacao, $valoresPreservados);
    }
}

// Carregar lista de motores propulsores (com fallback transparente para campos legados ou erros de validação)
$motoresEmbarcacao = [];
if (!empty($valoresPreservados['motores']) && is_array($valoresPreservados['motores'])) {
    $motoresEmbarcacao = embarcacaoNormalizarListaMotores($valoresPreservados['motores'], $embarcacao);
} elseif ($isEdicao && !empty($embarcacao['id'])) {
    $motoresEmbarcacao = embarcacaoBuscarMotores($pdo, (string)$embarcacao['id'], $embarcacao);
} elseif (!empty($embarcacao)) {
    $motoresEmbarcacao = embarcacaoNormalizarListaMotores(null, $embarcacao);
}
if (empty($motoresEmbarcacao)) {
    $motoresEmbarcacao = [[
        'ordem' => 1,
        'posicao' => '',
        'fabricante' => '',
        'modelo' => '',
        'numero' => '',
        'potencia_kw' => '',
    ]];
}

// Buscar clientes (proprietarios e armadores) ativos para vinculo direto
$clientesProprietarios = [];
try {
    $stmtCli = $pdo->query("SELECT id, nome, perfil, cpf_cnpj FROM clientes WHERE (status = 'ATIVO' OR status IS NULL) AND (ativo = 1 OR ativo IS NULL) AND excluido_em IS NULL ORDER BY criado_em DESC, nome ASC");
    $clientesProprietarios = $stmtCli->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    error_log('Erro ao buscar clientes no form de embarcacao: ' . $e->getMessage());
}

$clienteVinculadoId = $embarcacao['proprietario_id'] ?? $embarcacao['cliente_id'] ?? '';
if (empty($clienteVinculadoId) && !empty($embarcacao['id'])) {
    try {
        $stmtCe = $pdo->prepare("SELECT cliente_id FROM clientes_embarcacoes WHERE embarcacao_id = :emb_id AND status = 'ATIVO' ORDER BY vinculado_em DESC LIMIT 1");
        $stmtCe->execute([':emb_id' => $embarcacao['id']]);
        $clienteVinculadoId = $stmtCe->fetchColumn() ?: '';
    } catch (Exception $e) {
        // ignore
    }
}

// Gerar CSRF token
$csrf = gerarCSRF();

$titulo_page = ($isEdicao ? 'Editar' : 'Nova') . ' Embarcacao - ERP Sistema';
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';

function renderSelectOptions($optionsList, $currentValue) {
    $found = false;
    $html = '<option value="">-- Selecione --</option>';
    foreach ($optionsList as $opt) {
        $selected = '';
        if ((string)$currentValue === (string)$opt) {
            $selected = 'selected';
            $found = true;
        }
        $html .= '<option value="' . h($opt) . '" ' . $selected . '>' . h($opt) . '</option>';
    }
    if (!empty($currentValue) && !$found) {
        $html .= '<option value="' . h($currentValue) . '" selected>' . h($currentValue) . ' (Personalizado)</option>';
    }
    return $html;
}

$portos_inscricao = [
    'Rio de Janeiro - RJ', 'Santos - SP', 'Itajaí - SC', 'Paranaguá - PR', 
    'Manaus - AM', 'Belém - PA', 'Salvador - BA', 'Vitória - ES', 'Rio Grande - RS',
    'São Francisco do Sul - SC', 'Recife - PE', 'Maceió - AL', 'Santarém - PA',
    'São Luís - MA', 'Fortaleza - CE', 'Natal - RN', 'João Pessoa - PB', 'Macaé - RJ',
    'Porto Alegre - RS', 'Angra dos Reis - RJ'
];
$materiais_casco = ['Aço', 'Alumínio', 'Fibra de Vidro', 'Madeira', 'Borracha / Inflável', 'Misto', 'Ferrocimento'];
$tipos_navegacao = ['Mar Aberto', 'Interior', 'Apoio Marítimo', 'Apoio Portuário'];
$areas_navegacao = ['Área 1', 'Área 2', 'Área 3', 'Navegação Costeira', 'Longo Curso', 'Cabotagem'];
$tipos_servico = ['Esporte e Recreio', 'Transporte de Passageiros', 'Transporte de Carga', 'Pesca', 'Apoio Marítimo', 'Apoio Portuário', 'Serviços Governamentais', 'Pesquisa / Científica', 'Turismo', 'Praticagem', 'Empurra'];
$metodos_arqueacao = ['Regra I', 'Regra II', 'Convenção Internacional 1969', 'Isento'];
$tipos_borda_livre = ['Tipo A', 'Tipo B', 'Tipo B-60', 'Tipo B-100', 'Especial', 'N/A'];
$marcas_linha_carga = ['T', 'V', 'I', 'IAN', 'AD', 'ADT'];
?>

<style>
.tabs-nav {
    display: flex;
    list-style: none;
    padding: 0;
    margin: 0 0 20px 0;
    border-bottom: 2px solid var(--cor-borda);
    overflow-x: auto;
}
.tab-item {
    padding: 10px 20px;
    cursor: pointer;
    border-bottom: 2px solid transparent;
    margin-bottom: -2px;
    font-weight: 500;
    color: var(--cor-texto-secundario);
    white-space: nowrap;
    position: relative;
    transition: all 0.2s ease;
}
.tab-item.active {
    color: #fff !important;
    background: #087b5c !important;
    border-radius: 6px 6px 0 0;
    border-bottom-color: #087b5c !important;
}
.tab-item:hover:not(.active) {
    color: var(--cor-texto);
    background: rgba(0,0,0,0.02);
}
.required-star {
    color: #c0392b;
    font-weight: bold;
    margin-left: 2px;
}
.tab-error-badge {
    display: none;
    background: #c0392b;
    color: #fff;
    font-size: 0.72rem;
    font-weight: bold;
    padding: 2px 7px;
    border-radius: 10px;
    margin-left: 6px;
    line-height: 1.2;
    vertical-align: middle;
}
.tab-item.has-error .tab-error-badge {
    display: inline-block;
}
/* Aba inativa com erro: fundo sutilmente rosado e texto avermelhado legível */
.tab-item:not(.active).has-error {
    border-color: #e74c3c !important;
    color: #c0392b !important;
    background: #fff5f5 !important;
}
.tab-item:not(.active).has-error .required-star {
    color: #c0392b;
}
.tab-item:not(.active).has-error .tab-error-badge {
    background: #c0392b;
    color: #fff;
}
/* Aba ativa com erro: NUNCA usa fundo vermelho sólido, mantém verde oficial do tema com texto branco */
.tab-item.active.has-error {
    color: #fff !important;
    background: #087b5c !important;
    border-bottom: 3px solid #ff7675 !important;
}
.tab-item.active .required-star {
    color: #ffeaa7;
}
.tab-item.active.has-error .tab-error-badge {
    background: #ffffff;
    color: #c0392b;
    font-weight: 700;
    box-shadow: 0 1px 3px rgba(0, 0, 0, 0.25);
}
.field-invalid {
    border-color: #e74c3c !important;
    box-shadow: 0 0 0 2px rgba(231, 76, 60, 0.2) !important;
}
.mensagem-erro, .field-error {
    color: #c0392b;
    font-size: 0.8rem;
    margin-top: 4px;
    display: block;
    font-weight: 500;
}
.tab-pane {
    display: none;
}
.tab-pane.active {
    display: block;
}
.test-data-panel {
    margin-bottom: 22px;
    padding: 16px;
    border: 1px dashed #d99b1d;
    border-radius: 10px;
    background: #fff9e8;
}
.test-data-controls {
    display: grid;
    grid-template-columns: minmax(220px, 1fr) auto;
    gap: 12px;
    align-items: end;
}
.test-data-controls .form-group { margin: 0; }
.motores-panel {
    border: 1px solid var(--cor-borda, #d8e2de);
    border-radius: 12px;
    padding: 16px 18px;
    margin: 6px 0 20px;
    background: rgba(9, 155, 112, 0.03);
    transition: opacity 0.2s ease;
}
.motores-panel.is-disabled {
    opacity: 0.72;
    background: rgba(148, 163, 184, 0.06);
}
.motores-panel__header {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 12px;
    flex-wrap: wrap;
    margin-bottom: 14px;
}
.motores-panel__title {
    margin: 0 0 4px;
    font-size: 1rem;
    font-weight: 700;
    color: var(--cor-texto, #0f172a);
    display: flex;
    align-items: center;
    gap: 8px;
}
.motores-panel__actions {
    display: flex;
    align-items: center;
    gap: 10px;
    flex-wrap: wrap;
}
.motores-total-pill {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 5px 11px;
    border-radius: 999px;
    font-size: 0.8rem;
    font-weight: 700;
    background: rgba(9, 155, 112, 0.12);
    color: #047857;
    border: 1px solid rgba(9, 155, 112, 0.24);
}
.motor-card {
    background: var(--cor-superficie, #ffffff);
    border: 1px solid var(--cor-borda, #cbd5e1);
    border-radius: 10px;
    padding: 14px 16px;
    margin-bottom: 12px;
    box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04);
}
.motor-card__header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 10px;
    flex-wrap: wrap;
    padding-bottom: 10px;
    margin-bottom: 12px;
    border-bottom: 1px solid var(--cor-borda, #e2e8f0);
}
.motor-card__badge {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 4px 11px;
    border-radius: 999px;
    font-size: 0.82rem;
    font-weight: 700;
    background: #047857;
    color: #ffffff;
}
.motor-posicao-chips {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    flex-wrap: wrap;
}
.motor-chip {
    border: 1px solid var(--cor-borda, #cbd5e1);
    background: var(--cor-fundo, #f8fafc);
    color: var(--cor-texto-secundario, #475569);
    border-radius: 999px;
    padding: 3px 9px;
    font-size: 0.74rem;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.15s ease;
}
.motor-chip:hover,
.motor-chip.is-active {
    border-color: var(--cor-destaque);
    background: rgba(9, 155, 112, 0.12);
    color: #047857;
}
.btn-remover-motor {
    border: 1px solid #fecaca;
    background: #fef2f2;
    color: #b91c1c;
    border-radius: 6px;
    padding: 4px 10px;
    font-size: 0.78rem;
    font-weight: 600;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 5px;
    transition: all 0.15s ease;
}
.btn-remover-motor:hover {
    background: #fee2e2;
    border-color: #f87171;
}
.motores-resumo-footer {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    flex-wrap: wrap;
    margin-top: 6px;
    padding-top: 10px;
    border-top: 1px dashed var(--cor-borda, #cbd5e1);
}
.aviso-sem-propulsao {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 12px 14px;
    border-radius: 8px;
    background: rgba(100, 116, 139, 0.08);
    border: 1px solid rgba(100, 116, 139, 0.22);
    color: var(--cor-texto-secundario, #475569);
    font-size: 0.86rem;
}
@media (max-width: 767px) {
    .tabs-nav {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 8px;
        overflow: visible;
        border-bottom: 0;
    }
    .tab-item {
        display: flex;
        align-items: center;
        justify-content: center;
        min-height: 52px;
        padding: 8px 10px;
        margin: 0;
        white-space: normal;
        text-align: center;
        line-height: 1.25;
        border: 1px solid var(--cor-borda);
        border-radius: 10px;
    }
    .tab-item.active { border-radius: 10px; }
    .test-data-controls { grid-template-columns: 1fr; }
    .test-data-controls .btn { width: 100%; }
}
/* === Cadastro de Embarcações — aparência conforme referência (CADASTROEMBARCACAO) === */
.emb-sec-title { margin: 22px 0 12px; font-size: 1.02rem; color: #047857; display: flex; align-items: center; gap: 8px; font-weight: 700; }
.emb-sec-title:first-child { margin-top: 0; }
.emb-sec-hr { border: 0; border-top: 1px solid var(--cor-borda); margin: 0 0 16px; }
.emb-info-box { margin-bottom: 18px; padding: 12px 16px; background: rgba(9, 155, 112, 0.05); border: 1px solid rgba(9, 155, 112, 0.2); border-radius: 8px; font-size: 0.88rem; color: var(--cor-texto); }
.emb-info-box i { color: var(--cor-destaque); margin-right: 6px; }
.emb-resumo { border: 1px solid var(--cor-borda); border-radius: 10px; padding: 14px 16px; background: #f8fafc; }
.emb-resumo__titulo { display: block; font-weight: 700; font-size: 0.9rem; color: var(--cor-texto); margin-bottom: 10px; }
.emb-resumo__linha { display: flex; justify-content: space-between; gap: 12px; padding: 5px 0; border-top: 1px solid #e2e8f0; font-size: 0.88rem; }
.emb-resumo__linha:first-of-type { border-top: 0; }
.emb-resumo__linha span:first-child { color: var(--cor-texto-secundario); }
.emb-resumo__linha b { color: var(--cor-texto); font-weight: 700; white-space: nowrap; }
.emb-resumo__chips { display: flex; gap: 8px; margin-top: 10px; flex-wrap: wrap; }
.emb-chip { display: inline-flex; align-items: center; gap: 5px; padding: 4px 10px; border-radius: 999px; font-size: 0.8rem; font-weight: 700; background: rgba(9, 155, 112, 0.1); color: #047857; border: 1px solid rgba(9, 155, 112, 0.25); }
.emb-resumo-input { background: #fff; color: var(--cor-texto); } /* editável: sincroniza nos dois sentidos com Características Principais */
.motor-card--adicionado { border-style: dashed; border-width: 2px; background: #fbfdff; }
.motor-adicionado-tag { font-size: 0.72rem; font-weight: 600; color: var(--cor-texto-secundario); }
@media (max-width: 767px) { .emb-resumo__linha { flex-direction: column; gap: 2px; } }
</style>

<div class="conteudo-principal">
    <div class="card" style="max-width: 1080px; margin: 0 auto;">
        <div class="card-header" style="display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap;">
            <h3 style="color: var(--cor-destaque); margin: 0;">
                <i class="fas <?php echo $isEdicao ? 'fa-edit' : 'fa-plus-circle'; ?>"></i>
                <?php echo $isEdicao ? 'Editar Embarcação' : 'Nova Embarcação'; ?>
            </h3>
            <?php if ($isEdicao && podeAcessar('documentos')): ?>
                <a href="<?php echo APP_URL; ?>documentos?embarcacao_id=<?php echo urlencode($embarcacao['id']); ?>" class="btn btn-primary btn-sm" title="Ver todos os documentos desta embarcação">
                    <i class="fas fa-folder-open"></i> Documentos
                </a>
            <?php endif; ?>
        </div>
        <div class="card-body">
            <!-- Banner de Alerta SGQ ISO 9001:2015 & NORMAM -->
            <div style="display: flex; align-items: flex-start; gap: 14px; margin-bottom: 22px; padding: 14px 18px; border-radius: 8px; background: rgba(9, 155, 112, 0.08); border-left: 4px solid var(--cor-destaque);">
                <i class="fas fa-certificate" style="font-size: 1.5rem; color: var(--cor-destaque); margin-top: 3px;"></i>
                <div>
                    <strong style="color: #047857; font-size: 0.96rem; display: block; margin-bottom: 4px;">
                        Padrão de Qualidade ISO 9001:2015 & NORMAM
                    </strong>
                    <span style="font-size: 0.88rem; color: var(--cor-texto-secundario); line-height: 1.45; display: block;">
                        Para garantir que a embarcação fique imediatamente apta para emissão de propostas comerciais, agendamentos, vistorias e certificados, todos os campos com <strong style="color: #c0392b;">*</strong> são de preenchimento obrigatório pelo Sistema de Gestão da Qualidade (incluindo dimensões principais, propulsão e arqueação).
                    </span>
                </div>
            </div>

            <form method="POST"
                  action="<?php echo APP_URL; ?>embarcacoes/actions?action=salvar" 
                  id="formEmbarcacao"
                  autocomplete="off"
                  novalidate
                  onsubmit="return validarFormularioEmbarcacao(event)">
                
                <input type="hidden" name="csrf_token" value="<?php echo h($csrf); ?>">
                <input type="hidden" name="_submission_token" value="<?php echo h(bin2hex(random_bytes(24))); ?>">
                <input type="hidden" name="id" value="<?php echo h($embarcacao['id'] ?? ''); ?>">
                <input type="hidden" name="origem_dados_teste" id="origem_dados_teste" value="0">
                <input type="hidden" name="aba" id="input_aba_ativa_emb" value="<?php echo h($_GET['aba'] ?? 'tab-gerais'); ?>">

                <?php if ($dadosTesteAtivos && !$isEdicao): ?>
                <section class="test-data-panel" aria-labelledby="titulo-preenchimento-teste">
                    <strong id="titulo-preenchimento-teste" style="display:block;margin-bottom:5px;color:#755000;">
                        <i class="fas fa-flask"></i> Preenchimento rápido para testes
                    </strong>
                    <p style="margin:0 0 13px;color:#6b5a2b;font-size:.92rem;">
                        Selecione um modelo fictício. Os dados serão colocados no formulário, mas o cadastro só será criado quando você clicar em “Criar Embarcação”.
                    </p>
                    <div class="test-data-controls">
                        <div class="form-group">
                            <label for="perfil_dados_teste">Modelo de embarcação</label>
                            <select id="perfil_dados_teste">
                                <option value="">-- Escolha um modelo --</option>
                                <?php foreach ($perfisTeste as $chavePerfil => $perfil): ?>
                                <option value="<?php echo h($chavePerfil); ?>">
                                    <?php echo h($perfil['label'] . ' — ' . $perfil['description']); ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <button type="button" class="btn btn-warning" id="btn-preencher-dados-teste">
                            <i class="fas fa-magic"></i> Preencher formulário
                        </button>
                    </div>
                    <small id="status-dados-teste" style="display:block;margin-top:10px;color:#496b2f;" role="status" aria-live="polite"></small>
                </section>
                <?php endif; ?>

                <ul class="tabs-nav" id="embarcacoesTabs">
                    <li class="tab-item active" data-tab="tab-gerais" onclick="openTab('tab-gerais', this)">
                        Dados Gerais <span class="required-star">*</span>
                        <span class="tab-error-badge"></span>
                    </li>
                    <li class="tab-item" data-tab="tab-principais" onclick="openTab('tab-principais', this)">
                        Características Principais
                        <span class="tab-error-badge"></span>
                    </li>
                    <li class="tab-item" data-tab="tab-propulsao" onclick="openTab('tab-propulsao', this)">
                        Propulsão
                        <span class="tab-error-badge"></span>
                    </li>
                    <li class="tab-item" data-tab="tab-arqueacao" onclick="openTab('tab-arqueacao', this)">
                        Requisitos de Arqueação
                        <span class="tab-error-badge"></span>
                    </li>
                    <li class="tab-item" data-tab="tab-engenharia" onclick="openTab('tab-engenharia', this)">
                        <i class="fas fa-drafting-compass"></i> Engenharia Naval (NORMAM-202)
                        <span class="tab-error-badge"></span>
                    </li>
                    <li class="tab-item" data-tab="tab-bordalivre" onclick="openTab('tab-bordalivre', this)">
                        Linha de Carga (CNBL)
                        <span class="tab-error-badge"></span>
                    </li>
                </ul>

                <!-- TAB: DADOS GERAIS -->
                <div id="tab-gerais" class="tab-pane active">
                    <?php if ($isEdicao): ?>
                    <div style="display:flex;align-items:center;gap:14px;margin-bottom:18px;padding:12px;border:1px solid var(--cor-borda);border-radius:10px;background:rgba(9,155,112,.05)">
                        <img src="<?= h($embarcacao['foto_url'] ?: APP_URL . 'assets/img/portal-hero-ship.png') ?>" alt="Foto oficial da embarcação" style="width:104px;height:78px;object-fit:cover;border-radius:9px;border:1px solid var(--cor-borda)">
                        <span><strong style="display:block">Foto oficial da embarcação</strong><small class="text-muted"><?= $embarcacao['foto_url'] ? 'Capturada durante a vistoria técnica.' : 'Ainda não capturada. O vistoriador poderá adicionar durante a vistoria.' ?></small></span>
                    </div>
                    <?php endif; ?>
                    <div class="grid-2">
                        <div class="form-group">
                            <label for="nome"><i class="fas fa-ship"></i> Nome da embarcação *</label>
                            <input type="text" id="nome" name="nome" required maxlength="150" value="<?php echo h($embarcacao['nome'] ?? ''); ?>" placeholder="Ex: FB AMAZON I">
                        </div>
                        <div class="form-group">
                            <label for="proprietario_id"><i class="fas fa-user-tie"></i> Proprietário / Armador Responsável</label>
                            <select id="proprietario_id" name="proprietario_id" class="form-control">
                                <option value="">-- Selecione o Proprietário / Armador (opcional) --</option>
                                <?php foreach ($clientesProprietarios as $cp): ?>
                                    <?php 
                                        $cpPerfil = match($cp['perfil'] ?? 'proprietario') {
                                            'armador' => 'Armador',
                                            'despachante' => 'Despachante',
                                            default => 'Proprietário'
                                        };
                                        $selected = ((string)$clienteVinculadoId === (string)$cp['id']) ? 'selected' : '';
                                    ?>
                                    <option value="<?php echo h($cp['id']); ?>" <?php echo $selected; ?>>
                                        <?php echo h($cp['nome']); ?> (<?php echo h($cpPerfil); ?><?php echo !empty($cp['cpf_cnpj']) ? ' - ' . h($cp['cpf_cnpj']) : ''; ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <small class="text-muted"><i class="fas fa-info-circle"></i> Vincula diretamente a embarcação ao cliente para elaboração de propostas e vistorias.</small>
                        </div>
                    </div>

                    <div class="grid-2">
                        <div class="form-group">
                            <label for="tipo_embarcacao_id"><i class="fas fa-tags"></i> Tipo de Embarcação</label>
                            <select id="tipo_embarcacao_id" name="tipo_embarcacao_id">
                                <option value="">-- Selecione o Tipo (opcional) --</option>
                                <?php foreach ($tipos_embarcacao as $t): ?>
                                    <option value="<?php echo h($t['id']); ?>" <?php echo (isset($embarcacao['tipo_embarcacao_id']) && $embarcacao['tipo_embarcacao_id'] == $t['id']) ? 'selected' : ''; ?>>
                                        <?php echo h($t['nome']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="tipo_servico"><i class="fas fa-briefcase"></i> Tipo de Serviço</label>
                            <select id="tipo_servico" name="tipo_servico">
                                <?php echo renderSelectOptions($tipos_servico, $embarcacao['tipo_servico'] ?? ''); ?>
                            </select>
                            <small class="text-muted">Ex.: Transporte de Cargas, Pesca, Turismo.</small>
                        </div>
                    </div>

                    <div class="grid-2">
                        <div class="form-group">
                            <label for="tipo_navegacao"><i class="fas fa-compass"></i> Tipo de Navegação</label>
                            <select id="tipo_navegacao" name="tipo_navegacao">
                                <?php echo renderSelectOptions($tipos_navegacao, $embarcacao['tipo_navegacao'] ?? ''); ?>
                            </select>
                            <small class="text-muted">Ex.: Navegação Interior, Mar Aberto.</small>
                        </div>
                        <div class="form-group">
                            <label for="area_navegacao"><i class="fas fa-map"></i> Área de Navegação</label>
                            <select id="area_navegacao" name="area_navegacao">
                                <?php echo renderSelectOptions($areas_navegacao, $embarcacao['area_navegacao'] ?? ''); ?>
                            </select>
                        </div>
                    </div>

                    <div class="grid-2">
                        <div class="form-group">
                            <label for="porto_inscricao"><i class="fas fa-anchor"></i> Porto de Inscrição</label>
                            <select id="porto_inscricao" name="porto_inscricao">
                                <?php echo renderSelectOptions($portos_inscricao, $embarcacao['porto_inscricao'] ?? ''); ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="material_casco"><i class="fas fa-layer-group"></i> Material do Casco</label>
                            <select id="material_casco" name="material_casco">
                                <?php echo renderSelectOptions($materiais_casco, $embarcacao['material_casco'] ?? ''); ?>
                            </select>
                            <small class="text-muted">Selecione o material do casco.</small>
                        </div>
                    </div>

                    <div class="grid-2">
                        <div class="form-group">
                            <label for="ano"><i class="fas fa-calendar"></i> Ano de Construção</label>
                            <input type="number" id="ano" name="ano" min="1900" max="2099" placeholder="Ex.: 2000" value="<?php echo h($embarcacao['ano'] ?? ''); ?>">
                        </div>
                        <div class="form-group">
                            <label for="numero_inscricao"><i class="fas fa-id-card"></i> Número de Inscrição</label>
                            <input type="text" id="numero_inscricao" name="numero_inscricao" maxlength="80" autocomplete="new-password" aria-autocomplete="none" autocapitalize="characters" spellcheck="false" data-lpignore="true" data-1p-ignore placeholder="Ex.: 000000-0" value="<?php echo h($embarcacao['numero_inscricao'] ?? ''); ?>">
                        </div>
                    </div>

                    <div class="grid-2">
                        <div class="form-group">
                            <label for="indicativo_chamada"><i class="fas fa-satellite-dish"></i> Indicativo de Chamada</label>
                            <input type="text" id="indicativo_chamada" name="indicativo_chamada" maxlength="80" placeholder="Ex.: PY1234" value="<?php echo h($embarcacao['indicativo_chamada'] ?? ''); ?>">
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label for="observacoes"><i class="fas fa-sticky-note"></i> Observacoes</label>
                        <textarea id="observacoes" name="observacoes" rows="3" placeholder="Ex.: Embarcação em operação regular; anotações da vistoria."><?php echo h($embarcacao['observacoes'] ?? ''); ?></textarea>
                    </div>

                    <div class="form-group" style="border: 1px solid var(--cor-borda); border-radius: 10px; padding: 14px; background: rgba(9,155,112,.04);">
                        <label for="pasta_digital_url"><i class="fas fa-folder-open"></i> Pasta digital da embarcação</label>
                        <div style="display: flex; gap: 8px; align-items: stretch;">
                            <input type="url" id="pasta_digital_url" name="pasta_digital_url" maxlength="1000" value="<?php echo h($embarcacao['pasta_digital_url'] ?? ''); ?>" placeholder="https://drive.google.com/drive/folders/... ou endereço do servidor" style="flex: 1;">
                            <?php if (!empty($embarcacao['pasta_digital_url'])): ?>
                                <a href="<?php echo h($embarcacao['pasta_digital_url']); ?>" target="_blank" rel="noopener noreferrer" class="btn btn-primary" style="display: inline-flex; align-items: center; gap: 6px; white-space: nowrap;">
                                    <i class="fas fa-external-link-alt"></i> Abrir pasta
                                </a>
                            <?php endif; ?>
                        </div>
                        <small class="text-muted">Link da pasta onde ficam projetos, desenhos, fotos e documentos digitalizados desta embarcação. O acesso à pasta depende das permissões do serviço de armazenamento; o login no ERP não concede acesso automático. A escolha entre Google Drive e armazenamento próprio ainda está pendente — por enquanto, apenas o link é guardado, sem migração de arquivos.</small>
                        <?php if (!empty($embarcacao['pasta_digital_atualizado_em'])): ?>
                            <small class="text-muted" style="display: block; margin-top: 6px;"><i class="fas fa-history"></i> Última alteração do link: <?= h($pastaDigitalAlteradoPorNome ?: 'usuário') ?> em <?= h(date('d/m/Y H:i', strtotime($embarcacao['pasta_digital_atualizado_em']))) ?>.</small>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- TAB: PROPULSÃO -->
                <div id="tab-propulsao" class="tab-pane">
                    <h3 class="emb-sec-title"><i class="fas fa-cogs"></i> Características de Propulsão</h3>
                    <hr class="emb-sec-hr">
                    <div class="grid-2">
                        <div class="form-group">
                            <label for="possui_propulsao" style="font-weight:bold; color:var(--cor-destaque);">
                                <i class="fas fa-cogs"></i> Possui Propulsão? <span style="color:var(--cor-perigo, #dc2626); font-weight:bold;">*</span>
                            </label>
                            <?php 
                            $propVal = (isset($embarcacao['possui_propulsao']) && $embarcacao['possui_propulsao'] !== null && $embarcacao['possui_propulsao'] !== '') 
                                ? (int)$embarcacao['possui_propulsao'] 
                                : null;
                            ?>
                            <select id="possui_propulsao" name="possui_propulsao" required>
                                <option value="">-- Selecione se possui propulsão * --</option>
                                <option value="1" <?php echo ($propVal === 1) ? 'selected' : ''; ?>>SIM (Com propulsão)</option>
                                <option value="0" <?php echo ($propVal === 0) ? 'selected' : ''; ?>>NÃO (Sem propulsão - Balsa/Flutuante)</option>
                            </select>
                            <small class="text-muted">Campo obrigatório. Define validade de certificados (NORMAM-201/202) e aplicação de pacotes comerciais (Balsa R$ 7.525 vs Propulsada R$ 8.200).</small>
                        </div>
                    </div>

                    <?php
                    $posicoesChips = ['Principal', 'Boreste (BE)', 'Bombordo (BB)', 'Central'];
                    $renderMotorCard = static function ($idx, array $motorDados, bool $isTemplate = false) use ($posicoesChips): void {
                        $idxStr = (string)$idx;
                        $ordemVisual = $isTemplate ? '1' : (string)((int)$idx + 1);
                        $idPrefix = ($idxStr === '0' && !$isTemplate) ? '' : '_' . $idxStr;
                        $idFab = 'fabricante_motor' . $idPrefix;
                        $idMod = 'modelo_motor' . $idPrefix;
                        $idNum = 'numero_motor' . $idPrefix;
                        $idPot = 'potencia_kw' . $idPrefix;
                        $idPos = 'posicao_motor' . $idPrefix;
                        $posAtual = trim((string)($motorDados['posicao'] ?? ''));
                    ?>
                        <div class="motor-card" data-motor-index="<?php echo h($idxStr); ?>">
                            <div class="motor-card__header">
                                <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
                                    <span class="motor-card__badge">
                                        <i class="fas fa-cog"></i> Motor <span class="motor-ordem"><?php echo h($ordemVisual); ?></span><span class="motor-adicionado-tag" style="display:none;"> (Adicionado)</span>
                                    </span>
                                    <div class="motor-posicao-chips" title="Atalhos rápidos de posição do motor a bordo">
                                        <?php foreach ($posicoesChips as $chip): ?>
                                            <button type="button"
                                                    class="motor-chip<?php echo ($posAtual === $chip) ? ' is-active' : ''; ?>"
                                                    onclick="preencherPosicaoMotor(this, '<?php echo h($chip); ?>')">
                                                <?php echo h($chip); ?>
                                            </button>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                                <button type="button"
                                        class="btn-remover-motor"
                                        onclick="removerMotorEmbarcacao(this)"
                                        title="Remover este motor da embarcação">
                                    <i class="fas fa-trash-alt"></i> Remover
                                </button>
                            </div>

                            <div class="grid-2">
                                <div class="form-group">
                                    <label for="<?php echo h($idFab); ?>"><i class="fas fa-industry"></i> Fabricante do Motor</label>
                                    <input type="text"
                                           id="<?php echo h($idFab); ?>"
                                           class="motor-input-fabricante"
                                           name="motores[<?php echo h($idxStr); ?>][fabricante]"
                                           maxlength="300"
                                           autocomplete="off"
                                           placeholder="Ex.: Caterpillar, Scania, Cummins, MWM"
                                           value="<?php echo h($motorDados['fabricante'] ?? ''); ?>">
                                    <small class="text-muted">Marca fabricante do motor.</small>
                                </div>
                                <div class="form-group">
                                    <label for="<?php echo h($idMod); ?>"><i class="fas fa-cog"></i> Modelo do Motor</label>
                                    <input type="text"
                                           id="<?php echo h($idMod); ?>"
                                           class="motor-input-modelo"
                                           name="motores[<?php echo h($idxStr); ?>][modelo]"
                                           maxlength="150"
                                           autocomplete="off"
                                           placeholder="Ex.: C18 ACERT, DS11, 6CTA"
                                           value="<?php echo h($motorDados['modelo'] ?? ''); ?>">
                                    <small class="text-muted">Modelo técnico de fábrica.</small>
                                </div>
                            </div>

                            <div class="form-group">
                                <label for="<?php echo h($idPos); ?>"><i class="fas fa-arrows-alt-h"></i> Posição / Bordo (Opcional)</label>
                                <input type="text"
                                       id="<?php echo h($idPos); ?>"
                                       class="motor-input-posicao"
                                       name="motores[<?php echo h($idxStr); ?>][posicao]"
                                       maxlength="60"
                                       autocomplete="off"
                                       placeholder="Ex.: Boreste (BE), Bombordo (BB)"
                                       oninput="atualizarResumoMotores(); sincronizarChipsPosicao(this);"
                                       value="<?php echo h($posAtual); ?>">
                                <small class="text-muted">Diferencia os motores em embarcações multimotoras.</small>
                            </div>

                            <div class="grid-2" style="margin-bottom:0;">
                                <div class="form-group" style="margin-bottom:0;">
                                    <label for="<?php echo h($idNum); ?>"><i class="fas fa-hashtag"></i> Número do Motor</label>
                                    <input type="text"
                                           id="<?php echo h($idNum); ?>"
                                           class="motor-input-numero"
                                           name="motores[<?php echo h($idxStr); ?>][numero]"
                                           maxlength="100"
                                           autocomplete="new-password"
                                           aria-autocomplete="none"
                                           autocapitalize="characters"
                                           spellcheck="false"
                                           data-lpignore="true"
                                           data-1p-ignore
                                           placeholder="Ex.: SC-998877"
                                           value="<?php echo h($motorDados['numero'] ?? ''); ?>">
                                    <small class="text-muted">Número de série gravado na plaqueta/bloco.</small>
                                </div>
                                <div class="form-group" style="margin-bottom:0;">
                                    <label for="<?php echo h($idPot); ?>"><i class="fas fa-bolt"></i> Potência (kW / HP)</label>
                                    <input type="text"
                                           id="<?php echo h($idPot); ?>"
                                           class="motor-input-potencia"
                                           name="motores[<?php echo h($idxStr); ?>][potencia_kw]"
                                           maxlength="50"
                                           autocomplete="off"
                                           inputmode="decimal"
                                           placeholder="Ex.: 450 kW (611 HP)"
                                           oninput="atualizarResumoMotores()"
                                           value="<?php echo h($motorDados['potencia_kw'] ?? ''); ?>">
                                    <small class="text-muted">Potência individual deste motor para cálculo do CSN.</small>
                                </div>
                            </div>
                        </div>
                    <?php
                    };
                    ?>

                    <section id="secao_motores_embarcacao" class="motores-panel">
                        <div class="motores-panel__header">
                            <div>
                                <h4 class="motores-panel__title">
                                    <i class="fas fa-cogs" style="color:var(--cor-destaque);"></i> Motores Propulsores (MCP)
                                </h4>
                                <small class="text-muted" id="ajuda_propulsao" style="display:block;">
                                    Para embarcações com propulsão, cadastre todos os motores instalados; a potência total será consolidada automaticamente no CSN.
                                </small>
                            </div>
                            <div class="motores-panel__actions">
                                <span id="badge_resumo_motores" class="motores-total-pill">1 motor</span>
                                <button type="button" id="btn_adicionar_motor_topo" class="btn btn-primary btn-sm" onclick="adicionarMotorEmbarcacao()">
                                    <i class="fas fa-plus"></i> Adicionar Motor
                                </button>
                                <button type="button" id="btn_adicionar_motor_topo2" class="btn btn-secondary btn-sm" onclick="adicionarMotorEmbarcacao()">
                                    <i class="fas fa-plus-circle"></i> Adicionar Outro Motor
                                </button>
                            </div>
                        </div>

                        <div id="aviso_sem_propulsao" class="aviso-sem-propulsao" style="display:none;">
                            <i class="fas fa-ship" style="font-size:1.1rem; color:#64748b;"></i>
                            <span><strong>Embarcação sem propulsão (Balsa / Chata / Flutuante):</strong> os dados de motor não se aplicam e serão apresentados como "Embarcação sem Propulsão" no CSN.</span>
                        </div>

                        <div id="lista_motores_container">
                            <?php foreach ($motoresEmbarcacao as $idxMotor => $motorDados): ?>
                                <?php $renderMotorCard($idxMotor, $motorDados, false); ?>
                            <?php endforeach; ?>
                        </div>

                        <div id="rodape_motores_acao" class="motores-resumo-footer">
                            <small id="resumo_potencia_total_texto" style="font-weight:600; color:var(--cor-texto-secundario);"></small>
                            <button type="button" id="btn_adicionar_motor_rodape" class="btn btn-secondary btn-sm" onclick="adicionarMotorEmbarcacao()">
                                <i class="fas fa-plus-circle"></i> Adicionar Novo Motor
                            </button>
                        </div>

                        <template id="template_motor_card">
                            <?php $renderMotorCard('__IDX__', ['posicao' => '', 'fabricante' => '', 'modelo' => '', 'numero' => '', 'potencia_kw' => ''], true); ?>
                        </template>
                    </section>

                </div>

                <!-- TAB: CARACTERÍSTICAS PRINCIPAIS -->
                <div id="tab-principais" class="tab-pane">
                    <h3 class="emb-sec-title"><i class="fas fa-ruler-combined"></i> Dimensionamento Técnico e Arqueação</h3>
                    <hr class="emb-sec-hr">
                    <div class="emb-info-box">
                        <i class="fas fa-ruler-combined"></i>
                        <strong>Dimensionamento Técnico e Arqueação:</strong>
                        Preencha as medidas e arqueação da embarcação quando disponíveis (podem ser completadas posteriormente na edição).
                    </div>

                    <div class="grid-2">
                        <div class="form-group">
                            <label for="comprimento_total">Comprimento Total (m)</label>
                            <input type="number" step="0.01" min="0" id="comprimento_total" name="comprimento_total" placeholder="Ex.: 75,00" value="<?php echo h($embarcacao['comprimento_total'] ?? ''); ?>">
                            <small class="text-muted">Medida de comprimento principal.</small>
                        </div>
                        <div class="form-group">
                            <label for="comprimento_casco">Comprimento Casco (m)</label>
                            <input type="number" step="0.01" min="0" id="comprimento_casco" name="comprimento_casco" placeholder="Ex.: 75,00" value="<?php echo h($embarcacao['comprimento_casco'] ?? ''); ?>">
                            <small class="text-muted">Pode suprir a ausência do C. Total.</small>
                        </div>
                    </div>

                    <div class="grid-2">
                        <div class="form-group">
                            <label for="boca_moldada">Boca Moldada (m)</label>
                            <input type="number" step="0.01" min="0" id="boca_moldada" name="boca_moldada" placeholder="Ex.: 21,00" value="<?php echo h($embarcacao['boca_moldada'] ?? ''); ?>">
                            <small class="text-muted">Medida de largura principal.</small>
                        </div>
                        <div class="form-group">
                            <label for="porte_bruto">Porte Bruto (t)</label>
                            <input type="number" step="0.01" id="porte_bruto" name="porte_bruto" placeholder="Ex.: 1.500" value="<?php echo h($embarcacao['porte_bruto'] ?? ''); ?>">
                            <small class="text-muted">Capacidade de carga / deadweight em toneladas.</small>
                        </div>
                    </div>

                    <div class="grid-2">
                        <div class="form-group">
                            <label for="pontal_moldado">Pontal Moldado (m)</label>
                            <input type="number" step="0.01" min="0" id="pontal_moldado" name="pontal_moldado" placeholder="Ex.: 2,50" value="<?php echo h($embarcacao['pontal_moldado'] ?? ''); ?>">
                        </div>
                        <div class="form-group">
                            <label for="boca_maxima">Boca Máxima (m)</label>
                            <input type="number" step="0.01" min="0" id="boca_maxima" name="boca_maxima" placeholder="Ex.: 21,00" value="<?php echo h($embarcacao['boca_maxima'] ?? ''); ?>">
                            <small class="text-muted">Pode suprir a ausência da Boca Moldada.</small>
                        </div>
                    </div>

                    <div class="grid-2">
                        <div class="form-group">
                            <label for="comprimento_lpp">Comprimento LPP (m)</label>
                            <input type="number" step="0.01" min="0" id="comprimento_lpp" name="comprimento_lpp" placeholder="Ex.: 72,50" value="<?php echo h($embarcacao['comprimento_lpp'] ?? ''); ?>">
                        </div>
                        <div class="form-group">
                            <label for="metodo_arqueacao">Método de Arqueação</label>
                            <select id="metodo_arqueacao" name="metodo_arqueacao">
                                <?php echo renderSelectOptions($metodos_arqueacao, $embarcacao['metodo_arqueacao'] ?? ''); ?>
                            </select>
                        </div>
                    </div>

                    <div class="grid-2">
                        <div class="form-group">
                            <label for="arqueacao_bruta">Arqueação Bruta (AB)</label>
                            <input type="text" id="arqueacao_bruta" name="arqueacao_bruta" maxlength="50" placeholder="Ex.: 350" value="<?php echo h($embarcacao['arqueacao_bruta'] ?? ''); ?>">
                            <small class="text-muted">Pode ser preenchido posteriormente na edição.</small>
                        </div>
                        <div class="form-group">
                            <label for="arqueacao_liquida">Arqueação Líquida (AL)</label>
                            <input type="number" step="0.01" id="arqueacao_liquida" name="arqueacao_liquida" placeholder="Ex.: 200,00" value="<?php echo h($embarcacao['arqueacao_liquida'] ?? ''); ?>">
                        </div>
                    </div>

                    <hr>
                    <h3 class="emb-sec-title"><i class="fas fa-box"></i> Capacidade e Operação</h3>
                    <hr class="emb-sec-hr">
                    <div class="grid-2">
                        <div class="form-group">
                            <label for="autorizado_carga"><i class="fas fa-box"></i> Autorizado Transporte de Carga?</label>
                            <select id="autorizado_carga" name="autorizado_carga">
                                <option value="">-- Selecione --</option>
                                <option value="1" <?php echo (isset($embarcacao['autorizado_carga']) && $embarcacao['autorizado_carga'] == 1) ? 'selected' : ''; ?>>SIM</option>
                                <option value="0" <?php echo (isset($embarcacao['autorizado_carga']) && $embarcacao['autorizado_carga'] == '0') ? 'selected' : ''; ?>>NÃO</option>
                            </select>
                        </div>
                    </div>

                    <div class="grid-3">
                        <div class="form-group">
                            <label for="numero_tripulantes">Qtd Tripulantes</label>
                            <input type="number" id="numero_tripulantes" name="numero_tripulantes" min="0" placeholder="Ex.: 12" value="<?php echo h($embarcacao['numero_tripulantes'] ?? ''); ?>">
                        </div>
                        <div class="form-group">
                            <label for="numero_passageiros_n1">Passageiros N1</label>
                            <input type="number" id="numero_passageiros_n1" name="numero_passageiros_n1" min="0" placeholder="Ex.: 100" value="<?php echo h($embarcacao['numero_passageiros_n1'] ?? ''); ?>">
                        </div>
                        <div class="form-group">
                            <label for="numero_passageiros_n2">Passageiros N2</label>
                            <input type="number" id="numero_passageiros_n2" name="numero_passageiros_n2" min="0" placeholder="Ex.: 50" value="<?php echo h($embarcacao['numero_passageiros_n2'] ?? ''); ?>">
                        </div>
                    </div>

                    <div class="grid-2">
                        <div class="form-group">
                            <label for="obs_passageiros">Obs Passageiros</label>
                            <input type="text" id="obs_passageiros" name="obs_passageiros" maxlength="100" placeholder="Ex.: Passageiros em convés aberto" value="<?php echo h($embarcacao['obs_passageiros'] ?? ''); ?>">
                        </div>
                        <div class="form-group">
                            <label for="acessibilidade">Acessibilidade?</label>
                            <select id="acessibilidade" name="acessibilidade">
                                <option value="">-- Selecione --</option>
                                <option value="1" <?php echo (isset($embarcacao['acessibilidade']) && $embarcacao['acessibilidade'] == 1) ? 'selected' : ''; ?>>SIM</option>
                                <option value="0" <?php echo (isset($embarcacao['acessibilidade']) && $embarcacao['acessibilidade'] == '0') ? 'selected' : ''; ?>>NÃO</option>
                            </select>
                        </div>
                    </div>

                    <h3 class="emb-sec-title"><i class="fas fa-hard-hat"></i> Construção e Estaleiro</h3>
                    <hr class="emb-sec-hr">
                    <div class="alert alert-info" style="margin: 16px 0;">
                        <strong>Dados de construção usados nas licenças LP e LC.</strong>
                        Eles serão reaproveitados automaticamente ao emitir esses documentos.
                    </div>

                    <div class="grid-2">
                        <div class="form-group">
                            <label for="numero_casco">Número do Casco</label>
                            <input type="text" id="numero_casco" name="numero_casco" maxlength="100" placeholder="Ex.: 12345" value="<?php echo h($embarcacao['numero_casco'] ?? ''); ?>">
                        </div>
                        <div class="form-group">
                            <label for="local_construcao">Local de Construção</label>
                            <input type="text" id="local_construcao" name="local_construcao" maxlength="200" placeholder="Ex.: Belém - PA" value="<?php echo h($embarcacao['local_construcao'] ?? ''); ?>">
                        </div>
                    </div>

                    <div class="grid-2">
                        <div class="form-group">
                            <label for="estaleiro_nome">Estaleiro / Construtor</label>
                            <input type="text" id="estaleiro_nome" name="estaleiro_nome" maxlength="200" placeholder="Ex.: Estaleiro Amazon" value="<?php echo h($embarcacao['estaleiro_nome'] ?? ''); ?>">
                        </div>
                        <div class="form-group">
                            <label for="estaleiro_cpf_cnpj">CPF/CNPJ do Estaleiro</label>
                            <input type="text" id="estaleiro_cpf_cnpj" name="estaleiro_cpf_cnpj" maxlength="20" placeholder="Ex.: 00.000.000/0001-00" value="<?php echo h($embarcacao['estaleiro_cpf_cnpj'] ?? ''); ?>">
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="estaleiro_endereco">Endereço do Estaleiro / Construtor</label>
                        <textarea id="estaleiro_endereco" name="estaleiro_endereco" rows="2" placeholder="Ex.: Av. Arthur Bernardes, 1000 — Belém - PA"><?php echo h($embarcacao['estaleiro_endereco'] ?? ''); ?></textarea>
                    </div>

                </div>

                <!-- TAB: REQUISITOS DE ARQUEAÇÃO -->
                <div id="tab-arqueacao" class="tab-pane">
                    <div class="emb-info-box">
                        <i class="fas fa-ruler-combined"></i>
                        <strong>Dimensionamento Técnico e Arqueação:</strong>
                        Preencha as medidas e arqueação da embarcação quando disponíveis (podem ser completadas posteriormente na edição). CT, Pontal, Boca e LPP podem ser editados aqui mesmo — o valor sincroniza com Características Principais. Os demais valores em cinza são um resumo sincronizado com as outras abas.
                    </div>

                    <h3 class="emb-sec-title"><i class="fas fa-ship"></i> 1 - Características do Casco</h3>
                    <hr class="emb-sec-hr">
                    <div class="grid-2">
                        <div class="form-group">
                            <label for="resumo_comprimento_total">Comprimento Total (CT)</label>
                            <input type="text" id="resumo_comprimento_total" class="emb-resumo-input" inputmode="decimal" placeholder="Ex.: 71,00 m" oninput="sincronizarResumoParaOrigem(this)">
                            <small class="text-muted">Editável aqui — sincroniza com Características Principais.</small>
                        </div>
                        <div class="form-group">
                            <label for="resumo_pontal_moldado">Pontal Moldado (P)</label>
                            <input type="text" id="resumo_pontal_moldado" class="emb-resumo-input" inputmode="decimal" placeholder="Ex.: 2,20 m" oninput="sincronizarResumoParaOrigem(this)">
                            <small class="text-muted">Editável aqui — sincroniza com Características Principais.</small>
                        </div>
                    </div>

                    <div class="grid-2">
                        <div class="form-group">
                            <label for="comprimento_regra">Comprimento de Regra (L)</label>
                            <input type="number" step="0.001" min="0" id="comprimento_regra" name="comprimento_regra" placeholder="Ex.: 66,72 m" value="<?php echo h($embarcacao['comprimento_regra'] ?? ''); ?>">
                            <small class="text-muted">Divisor legal da DPC: &lt; 24 m (Anexo 7-B págs 1 e 2) ou &ge; 24 m (págs 3 e 4).</small>
                        </div>
                        <div class="form-group">
                            <label for="resumo_boca_moldada">Boca Moldada (B)</label>
                            <input type="text" id="resumo_boca_moldada" class="emb-resumo-input" inputmode="decimal" placeholder="Ex.: 12,50 m" oninput="sincronizarResumoParaOrigem(this)">
                            <small class="text-muted">Editável aqui — sincroniza com Características Principais.</small>
                        </div>
                    </div>

                    <div class="grid-2">
                        <div class="form-group">
                            <label for="resumo_comprimento_lpp">Comprimento entre Perpendiculares (LPP)</label>
                            <input type="text" id="resumo_comprimento_lpp" class="emb-resumo-input" inputmode="decimal" placeholder="Ex.: 69,50 m" oninput="sincronizarResumoParaOrigem(this)">
                            <small class="text-muted">Editável aqui — sincroniza com Características Principais.</small>
                        </div>
                        <div class="form-group">
                            <label for="cnarq_calado_moldado_m">Calado Moldado (H)</label>
                            <input type="number" step="0.001" id="cnarq_calado_moldado_m" name="cnarq_calado_moldado_m" placeholder="Ex.: 1,765 m" value="<?php echo h($embarcacao['cnarq_calado_moldado_m'] ?? ''); ?>">
                        </div>
                    </div>

                    <div class="grid-2">
                        <div class="form-group">
                            <label for="comprimento_arqueacao_ca">Comprimento de Arqueação (Ca)</label>
                            <input type="number" step="0.001" min="0" id="comprimento_arqueacao_ca" name="comprimento_arqueacao_ca" placeholder="Ex.: 66,72 m" value="<?php echo h($embarcacao['comprimento_arqueacao_ca'] ?? ''); ?>">
                            <small class="text-muted">Extensão entre os limites do convés para cálculo do volume V1.</small>
                        </div>
                        <div class="form-group">
                            <label for="cnarq_data_quilha">Batimento de Quilha</label>
                            <input type="text" id="cnarq_data_quilha" name="cnarq_data_quilha" maxlength="50" placeholder="Ex: 2020 ou 09/02/2026" value="<?php echo h($embarcacao['cnarq_data_quilha'] ?? ''); ?>">
                        </div>
                    </div>

                    <div class="grid-2">
                        <div class="emb-resumo">
                            <strong class="emb-resumo__titulo">Calado Leve</strong>
                            <div class="emb-resumo__linha"><span>Avante (AV)</span><b id="resumo_calado_leve_av">—</b></div>
                            <div class="emb-resumo__linha"><span>A Ré (AR)</span><b id="resumo_calado_leve_ar">—</b></div>
                            <div class="emb-resumo__linha"><span>Médio</span><b id="resumo_calado_leve_med">—</b></div>
                        </div>
                        <div class="emb-resumo">
                            <strong class="emb-resumo__titulo">Calado Carregado</strong>
                            <div class="emb-resumo__linha"><span>Avante (AV)</span><b id="resumo_calado_carregado_av">—</b></div>
                            <div class="emb-resumo__linha"><span>A Ré (AR)</span><b id="resumo_calado_carregado_ar">—</b></div>
                            <div class="emb-resumo__linha"><span>Médio</span><b id="resumo_calado_carregado_med">—</b></div>
                        </div>
                    </div>

                    <h3 class="emb-sec-title"><i class="fas fa-calculator"></i> 2 - Características Calculadas</h3>
                    <hr class="emb-sec-hr">
                    <div class="grid-2">
                        <div class="emb-resumo">
                            <strong class="emb-resumo__titulo">Deslocamentos</strong>
                            <div class="emb-resumo__linha"><span>Carregado</span><b id="resumo_deslocamento_carregado">—</b></div>
                            <div class="emb-resumo__linha"><span>Leve</span><b id="resumo_deslocamento_leve">—</b></div>
                            <div class="emb-resumo__linha"><span>Porte Bruto</span><b id="resumo_porte_bruto">—</b></div>
                        </div>
                        <div class="emb-resumo">
                            <strong class="emb-resumo__titulo">Volumes e Espaços</strong>
                            <div class="emb-resumo__linha"><span>Espaços Excluídos</span><b id="resumo_espacos_excluidos">—</b></div>
                            <div class="emb-resumo__chips">
                                <span class="emb-chip">AB = <b id="resumo_ab">—</b></span>
                                <span class="emb-chip">AL = <b id="resumo_al">—</b></span>
                            </div>
                            <small class="text-muted" style="display:block;margin-top:8px;">Volumes V e Vc são apurados na emissão do CNARQ a partir dos espaços informados abaixo — o cadastro não calcula esses volumes.</small>
                        </div>
                    </div>

                    <div class="alert alert-info" style="margin: 16px 0;">
                        <strong>Campos usados no PDF oficial do CNARQ.</strong>
                        Preencha estes dados para o Certificado Nacional de Arqueação sair completo.
                    </div>

                    <div class="grid-2">
                        <div class="form-group">
                            <label for="cnarq_espacos_incluidos_ab">Espaços incluídos na Arqueação Bruta</label>
                            <textarea id="cnarq_espacos_incluidos_ab" name="cnarq_espacos_incluidos_ab" rows="4" placeholder="Um por linha: Nome do espaço | Local | Comp."><?php echo h($embarcacao['cnarq_espacos_incluidos_ab'] ?? ''); ?></textarea>
                            <small class="text-muted">Exemplo: Porão de carga | Proa | 12,50</small>
                        </div>
                        <div class="form-group">
                            <label for="cnarq_espacos_incluidos_al">Espaços incluídos na Arqueação Líquida</label>
                            <textarea id="cnarq_espacos_incluidos_al" name="cnarq_espacos_incluidos_al" rows="4" placeholder="Um por linha: Nome do espaço | Local | Comp."><?php echo h($embarcacao['cnarq_espacos_incluidos_al'] ?? ''); ?></textarea>
                            <small class="text-muted">Pode ficar vazio se não houver discriminação.</small>
                        </div>
                    </div>

                    <div class="grid-2">
                        <div class="form-group">
                            <label for="cnarq_espacos_excluidos_m3">Espaços excluídos (m³)</label>
                            <input type="number" step="0.01" id="cnarq_espacos_excluidos_m3" name="cnarq_espacos_excluidos_m3" placeholder="Ex.: 0,00" value="<?php echo h($embarcacao['cnarq_espacos_excluidos_m3'] ?? ''); ?>">
                        </div>
                    </div>

                    <h3 class="emb-sec-title"><i class="fas fa-file-contract"></i> 3 - Arqueação</h3>
                    <hr class="emb-sec-hr">
                    <div class="grid-2">
                        <div class="form-group">
                            <label for="cnarq_data_local_arqueacao_original">Arqueação Original — Local e Data</label>
                            <input type="text" id="cnarq_data_local_arqueacao_original" name="cnarq_data_local_arqueacao_original" maxlength="200" placeholder="Ex.: BELÉM - PA, 05/08/2026" value="<?php echo h($embarcacao['cnarq_data_local_arqueacao_original'] ?? ''); ?>">
                        </div>
                        <div class="form-group">
                            <label for="cnarq_data_local_ultima_rearqueacao">Última Arqueação — Local e Data</label>
                            <input type="text" id="cnarq_data_local_ultima_rearqueacao" name="cnarq_data_local_ultima_rearqueacao" maxlength="200" placeholder="Ex.: BELÉM - PA, 05/08/2026" value="<?php echo h($embarcacao['cnarq_data_local_ultima_rearqueacao'] ?? ''); ?>">
                        </div>
                    </div>
                </div>

                <!-- TAB: ENGENHARIA NAVAL & ARQUEAÇÃO (NORMAM-202) -->
                <div id="tab-engenharia" class="tab-pane">
                    <div style="margin-bottom: 20px; padding: 14px 18px; background: rgba(9, 155, 112, 0.08); border: 1px solid rgba(9, 155, 112, 0.3); border-radius: 8px; font-size: 0.9rem; color: var(--cor-texto);">
                        <div style="display:flex; align-items:center; gap:10px; margin-bottom: 6px;">
                            <i class="fas fa-drafting-compass fa-lg" style="color: var(--cor-destaque);"></i>
                            <strong style="font-size: 1rem;">Engenharia Naval & Parâmetros NORMAM-202 (Anexo 7-B):</strong>
                        </div>
                        Estes parâmetros alimentam automaticamente a emissão oficial de <strong>Notas de Arqueação (NAR)</strong>, <strong>Licenças de Construção/Alteração (LC/LA)</strong> e <strong>Relatórios de Análise de Planos (RAP)</strong>.
                        O valor do Comprimento de Regra (<em>L</em>) define se a embarcação adota o modelo oficial para <strong>L &lt; 24 m</strong> ou <strong>L &ge; 24 m</strong>.
                    </div>

                    <h4 style="margin: 15px 0 10px 0; font-size: 0.95rem; color: var(--cor-destaque); display:flex; align-items:center; gap:8px;">
                        <i class="fas fa-ruler"></i> Parâmetros Oficiais de Arqueação (Anexo 7-B DPC)
                    </h4>

                    <div class="grid-2">
                        <div class="form-group">
                            <label for="contorno_co">Contorno a Meia-Nau — Co (m)</label>
                            <input type="number" step="0.001" min="0" id="contorno_co" name="contorno_co" placeholder="Ex.: 12,500" value="<?php echo h($embarcacao['contorno_co'] ?? ''); ?>">
                            <small class="text-muted">Contorno da seção a meia-nau da borda ao bojo (utilizado na Tabela 7-F).</small>
                        </div>
                        <div class="form-group">
                            <label for="pontal_arqueacao_h">Pontal de Arqueação — H (m)</label>
                            <input type="number" step="0.001" min="0" id="pontal_arqueacao_h" name="pontal_arqueacao_h" placeholder="Ex.: 2,500 m" value="<?php echo h($embarcacao['pontal_arqueacao_h'] ?? ''); ?>">
                            <small class="text-muted">Distância vertical na meia-nau da quilha à linha do convés de arqueação.</small>
                        </div>
                    </div>

                    <div class="grid-2">
                        <div class="form-group">
                            <label for="pontal_arqueacao_hc">Pontal com Casaria — Hc (m)</label>
                            <input type="number" step="0.001" min="0" id="pontal_arqueacao_hc" name="pontal_arqueacao_hc" placeholder="Ex.: 3,000 m" value="<?php echo h($embarcacao['pontal_arqueacao_hc'] ?? ''); ?>">
                            <small class="text-muted">Altura total considerando as superestruturas/casarias.</small>
                        </div>
                        <div class="form-group">
                            <label for="pontal_arqueacao_hl">Pontal sem Casaria — Hl (m)</label>
                            <input type="number" step="0.001" min="0" id="pontal_arqueacao_hl" name="pontal_arqueacao_hl" placeholder="Ex.: 2,500 m" value="<?php echo h($embarcacao['pontal_arqueacao_hl'] ?? ''); ?>">
                            <small class="text-muted">Altura do pontal livre sem superestruturas.</small>
                        </div>
                    </div>

                    <h4 style="margin: 20px 0 10px 0; font-size: 0.95rem; color: var(--cor-destaque); display:flex; align-items:center; gap:8px;">
                        <i class="fas fa-ship"></i> Deslocamentos e Batimento de Quilha
                    </h4>

                    <div class="grid-3">
                        <div class="form-group">
                            <label for="data_batimento_quilha">Data de Batimento de Quilha</label>
                            <input type="date" id="data_batimento_quilha" name="data_batimento_quilha" value="<?php echo h($embarcacao['data_batimento_quilha'] ?? ''); ?>">
                            <small class="text-muted">Data oficial exigida para embarcações L &ge; 24 m.</small>
                        </div>
                        <div class="form-group">
                            <label for="deslocamento_leve">Deslocamento Leve — Dl (t)</label>
                            <input type="number" step="0.001" min="0" id="deslocamento_leve" name="deslocamento_leve" placeholder="Ex.: 238,211 t" value="<?php echo h($embarcacao['deslocamento_leve'] ?? ''); ?>">
                            <small class="text-muted">Peso do navio vazio em toneladas métricas.</small>
                        </div>
                        <div class="form-group">
                            <label for="deslocamento_carregado">Deslocamento Carregado — Dc (t)</label>
                            <input type="number" step="0.001" min="0" id="deslocamento_carregado" name="deslocamento_carregado" placeholder="Ex.: 1.268,211 t" value="<?php echo h($embarcacao['deslocamento_carregado'] ?? ''); ?>">
                            <small class="text-muted">Peso com carga máxima na linha d'água de projeto.</small>
                        </div>
                    </div>

                    <h4 style="margin: 20px 0 10px 0; font-size: 0.95rem; color: var(--cor-destaque); display:flex; align-items:center; gap:8px;">
                        <i class="fas fa-water"></i> Quadro Oficial de Calados (Anexo 7-B — L &ge; 24 m)
                    </h4>
                    <div class="alert alert-secondary" style="font-size:0.85rem; margin-bottom:12px; padding:8px 12px;">
                        <i class="fas fa-info-circle"></i> O preenchimento dos calados Avante (AV) e A Ré (AR) calcula o Calado Médio automaticamente.
                    </div>

                    <div class="grid-2">
                        <div style="border: 1px solid var(--cor-borda); border-radius: 8px; padding: 12px; background: rgba(0,0,0,0.02);">
                            <strong style="display:block; margin-bottom: 8px; color: var(--cor-texto);">Calado na Condição Leve (m)</strong>
                            <div class="grid-3">
                                <div class="form-group">
                                    <label for="calado_leve_av"><small>Avante (AV)</small></label>
                                    <input type="number" step="0.001" min="0" id="calado_leve_av" name="calado_leve_av" placeholder="Ex.: 0,400 m" value="<?php echo h($embarcacao['calado_leve_av'] ?? ''); ?>" oninput="calcularCaladoMedio('leve')">
                                </div>
                                <div class="form-group">
                                    <label for="calado_leve_ar"><small>A Ré (AR)</small></label>
                                    <input type="number" step="0.001" min="0" id="calado_leve_ar" name="calado_leve_ar" placeholder="Ex.: 0,400 m" value="<?php echo h($embarcacao['calado_leve_ar'] ?? ''); ?>" oninput="calcularCaladoMedio('leve')">
                                </div>
                                <div class="form-group">
                                    <label for="calado_leve_med"><small>Médio</small></label>
                                    <input type="number" step="0.001" min="0" id="calado_leve_med" name="calado_leve_med" placeholder="Ex.: 0,400 m" value="<?php echo h($embarcacao['calado_leve_med'] ?? ''); ?>">
                                </div>
                            </div>
                        </div>

                        <div style="border: 1px solid var(--cor-borda); border-radius: 8px; padding: 12px; background: rgba(0,0,0,0.02);">
                            <strong style="display:block; margin-bottom: 8px; color: var(--cor-texto);">Calado na Condição Carregada (m)</strong>
                            <div class="grid-3">
                                <div class="form-group">
                                    <label for="calado_carregado_av"><small>Avante (AV)</small></label>
                                    <input type="number" step="0.001" min="0" id="calado_carregado_av" name="calado_carregado_av" placeholder="Ex.: 1,766 m" value="<?php echo h($embarcacao['calado_carregado_av'] ?? ''); ?>" oninput="calcularCaladoMedio('carregado')">
                                </div>
                                <div class="form-group">
                                    <label for="calado_carregado_ar"><small>A Ré (AR)</small></label>
                                    <input type="number" step="0.001" min="0" id="calado_carregado_ar" name="calado_carregado_ar" placeholder="Ex.: 1,765 m" value="<?php echo h($embarcacao['calado_carregado_ar'] ?? ''); ?>" oninput="calcularCaladoMedio('carregado')">
                                </div>
                                <div class="form-group">
                                    <label for="calado_carregado_med"><small>Médio</small></label>
                                    <input type="number" step="0.001" min="0" id="calado_carregado_med" name="calado_carregado_med" placeholder="Ex.: 1,765 m" value="<?php echo h($embarcacao['calado_carregado_med'] ?? ''); ?>">
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- TAB: BORDA LIVRE -->
                <div id="tab-bordalivre" class="tab-pane">
                    <div class="alert alert-info" style="margin-bottom: 16px;">
                        <strong>Campos usados no PDF oficial do CNBL.</strong>
                        Estes campos alimentam diretamente o Certificado Nacional de Borda Livre.
                    </div>

                    <div class="grid-2">
                        <div class="form-group">
                            <label for="cnbl_tipo_embarcacao">Tipo de Embarcação no CNBL (A/B/C/D/E)</label>
                            <select id="cnbl_tipo_embarcacao" name="cnbl_tipo_embarcacao">
                                <?php echo renderSelectOptions(['A', 'B', 'C', 'D', 'E'], $embarcacao['cnbl_tipo_embarcacao'] ?? ''); ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="cnbl_area_navegacao">Área de Navegação Interior no CNBL</label>
                            <select id="cnbl_area_navegacao" name="cnbl_area_navegacao">
                                <?php echo renderSelectOptions(['Área 1', 'Área 2'], $embarcacao['cnbl_area_navegacao'] ?? ''); ?>
                            </select>
                        </div>
                    </div>

                    <hr>
                    <div class="grid-2">
                        <div class="form-group">
                            <label for="borda_livre_mm">Borda Livre cadastrada (auxiliar)</label>
                            <input type="number" id="borda_livre_mm" name="borda_livre_mm" placeholder="Ex.: 300" value="<?php echo h($embarcacao['borda_livre_mm'] ?? ''); ?>">
                        </div>
                        <div class="form-group">
                            <label for="borda_livre_tipo">Tipo de Borda Livre (auxiliar)</label>
                            <select id="borda_livre_tipo" name="borda_livre_tipo">
                                <?php echo renderSelectOptions($tipos_borda_livre, $embarcacao['borda_livre_tipo'] ?? ''); ?>
                            </select>
                        </div>
                    </div>

                    <div class="grid-2">
                        <div class="form-group">
                            <label for="calado_maximo_m">Calado Máximo (auxiliar)</label>
                            <input type="number" step="0.01" id="calado_maximo_m" name="calado_maximo_m" placeholder="Ex.: 2,500 m" value="<?php echo h($embarcacao['calado_maximo_m'] ?? ''); ?>">
                        </div>
                        <div class="form-group">
                            <label for="aresta_superior_linha_conves">Aresta Superior da Linha do Convés (mm)</label>
                            <input type="text" inputmode="numeric" id="aresta_superior_linha_conves" name="aresta_superior_linha_conves" maxlength="50" placeholder="Ex.: 120 mm" value="<?php echo h($embarcacao['aresta_superior_linha_conves'] ?? ''); ?>">
                        </div>
                    </div>

                    <div class="grid-2">
                        <div class="form-group">
                            <label for="centro_disco_situado">Distância até Centro do Disco (mm)</label>
                            <input type="text" inputmode="numeric" id="centro_disco_situado" name="centro_disco_situado" maxlength="50" placeholder="Ex.: 450 mm" value="<?php echo h($embarcacao['centro_disco_situado'] ?? ''); ?>">
                        </div>
                        <div class="form-group">
                            <label for="acrescimo_agua_salgada">Acréscimo para Água Salgada (mm)</label>
                            <input type="text" inputmode="numeric" id="acrescimo_agua_salgada" name="acrescimo_agua_salgada" maxlength="50" placeholder="Ex.: 50 mm" value="<?php echo h($embarcacao['acrescimo_agua_salgada'] ?? ''); ?>">
                        </div>
                    </div>

                    <div class="grid-2">
                        <div class="form-group">
                            <label for="dist_linha_conves_bico_proa">Centro do Disco até Bico de Proa (mm)</label>
                            <input type="text" inputmode="numeric" id="dist_linha_conves_bico_proa" name="dist_linha_conves_bico_proa" maxlength="50" placeholder="Ex.: 1.200 mm" value="<?php echo h($embarcacao['dist_linha_conves_bico_proa'] ?? ''); ?>">
                        </div>
                        <div class="form-group">
                            <label for="dist_linha_conves_abaixo_disco">Linha do Convés abaixo do Disco (auxiliar)</label>
                            <input type="text" inputmode="numeric" id="dist_linha_conves_abaixo_disco" name="dist_linha_conves_abaixo_disco" maxlength="50" placeholder="Ex.: 100 mm" value="<?php echo h($embarcacao['dist_linha_conves_abaixo_disco'] ?? ''); ?>">
                        </div>
                    </div>

                    <div class="grid-2">
                        <div class="form-group">
                            <label for="marca_linha_carga_area1">Dist. até Marca Linha Área 1 (mm)</label>
                            <input type="text" inputmode="numeric" id="marca_linha_carga_area1" name="marca_linha_carga_area1" placeholder="Ex.: 200 mm" value="<?php echo h($embarcacao['marca_linha_carga_area1'] ?? ''); ?>">
                        </div>
                        <div class="form-group">
                            <label for="marca_linha_carga_area2">Dist. até Marca Linha Área 2 (mm)</label>
                            <input type="text" inputmode="numeric" id="marca_linha_carga_area2" name="marca_linha_carga_area2" placeholder="Ex.: 200 mm" value="<?php echo h($embarcacao['marca_linha_carga_area2'] ?? ''); ?>">
                        </div>
                    </div>
                </div>

                <?php if ($isEdicao): ?>
                <!-- Info de data -->
                <div class="grid-2" style="margin-top: 20px; border-top: 1px solid var(--cor-borda); padding-top: 15px;">
                    <div class="form-group">
                        <label class="text-muted" style="font-size: 0.8rem;">
                            <i class="fas fa-calendar-plus"></i> Criado em: <?php echo formatarDataCompleta($embarcacao['criado_em'] ?? ''); ?>
                        </label>
                    </div>
                    <div class="form-group">
                        <label class="text-muted" style="font-size: 0.8rem;">
                            <i class="fas fa-calendar-check"></i> Atualizado: <?php echo formatarDataCompleta($embarcacao['atualizado_em'] ?? ''); ?>
                        </label>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Botoes -->
                <div class="d-flex gap-2" style="margin-top: 20px;">
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-save"></i> <?php echo $isEdicao ? 'Atualizar' : 'Criar Embarcação'; ?>
                    </button>
                    <a href="<?php echo APP_URL; ?>embarcacoes" class="btn btn-secondary">
                        <i class="fas fa-arrow-left"></i> Voltar
                    </a>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function calcularCaladoMedio(tipo) {
    const av = parseFloat(document.getElementById('calado_' + tipo + '_av')?.value) || 0;
    const ar = parseFloat(document.getElementById('calado_' + tipo + '_ar')?.value) || 0;
    const medInput = document.getElementById('calado_' + tipo + '_med');
    if (medInput && (av > 0 || ar > 0)) {
        medInput.value = ((av + ar) / 2).toFixed(3);
    }
    atualizarResumoArqueacao();
}

// Resumo da aba Requisitos de Arqueação: espelha os valores das outras abas (somente leitura;
// os campos de origem continuam sendo a única fonte de verdade e o único lugar de edição).
function atualizarResumoArqueacao() {
    const v = id => { const el = document.getElementById(id); return el ? (el.value || '').trim() : ''; };
    const txt = (id, valor, casas, unidade) => {
        const el = document.getElementById(id);
        if (!el) return;
        if (!valor) { el.textContent = '—'; return; }
        const n = parseFloat(String(valor).replace(',', '.'));
        el.textContent = isNaN(n) ? '—' : n.toLocaleString('pt-BR', { minimumFractionDigits: casas, maximumFractionDigits: casas }) + (unidade ? ' ' + unidade : '');
    };
    const txtTrim = (id, valor) => {
        const el = document.getElementById(id);
        if (!el) return;
        if (!valor) { el.textContent = '—'; return; }
        const n = parseFloat(String(valor).replace(',', '.'));
        el.textContent = isNaN(n) ? '—' : n.toLocaleString('pt-BR', { minimumFractionDigits: 0, maximumFractionDigits: 2 });
    };
    const inp = (id, valor, casas, unidade) => {
        const el = document.getElementById(id);
        if (!el) return;
        if (!valor) { el.value = ''; return; }
        const n = parseFloat(String(valor).replace(',', '.'));
        el.value = isNaN(n) ? valor : n.toLocaleString('pt-BR', { minimumFractionDigits: casas, maximumFractionDigits: casas }) + (unidade ? ' ' + unidade : '');
    };

    inp('resumo_comprimento_total', v('comprimento_total'), 2, 'm');
    inp('resumo_pontal_moldado', v('pontal_moldado'), 2, 'm');
    inp('resumo_boca_moldada', v('boca_moldada'), 2, 'm');
    inp('resumo_comprimento_lpp', v('comprimento_lpp'), 2, 'm');

    txt('resumo_calado_leve_av', v('calado_leve_av'), 3, 'm');
    txt('resumo_calado_leve_ar', v('calado_leve_ar'), 3, 'm');
    txt('resumo_calado_leve_med', v('calado_leve_med'), 3, 'm');
    txt('resumo_calado_carregado_av', v('calado_carregado_av'), 3, 'm');
    txt('resumo_calado_carregado_ar', v('calado_carregado_ar'), 3, 'm');
    txt('resumo_calado_carregado_med', v('calado_carregado_med'), 3, 'm');

    txt('resumo_deslocamento_carregado', v('deslocamento_carregado'), 3, 't');
    txt('resumo_deslocamento_leve', v('deslocamento_leve'), 3, 't');
    txt('resumo_porte_bruto', v('porte_bruto'), 3, 't');
    txt('resumo_espacos_excluidos', v('cnarq_espacos_excluidos_m3'), 2, 'm³');
    txtTrim('resumo_ab', v('arqueacao_bruta'));
    txtTrim('resumo_al', v('arqueacao_liquida'));
}

// Sincronização reversa: digitar CT/P/B/LPP na aba Arqueação atualiza o campo
// de origem em Características Principais (única fonte de verdade no POST).
// O listener global de 'input' ignora esses 4 campos (ver abaixo), para não
// apagar o que o usuário está digitando; a reformatação acontece no 'change'/blur.
function sincronizarResumoParaOrigem(el) {
    if (!el) return;
    const mapa = { resumo_comprimento_total: 'comprimento_total', resumo_pontal_moldado: 'pontal_moldado', resumo_boca_moldada: 'boca_moldada', resumo_comprimento_lpp: 'comprimento_lpp' };
    const origem = document.getElementById(mapa[el.id] || '');
    if (!origem) return;
    let t = (el.value || '').replace(/[^\d,.\-]/g, '').trim();
    if (!t) { origem.value = ''; return; }
    const n = t.indexOf(',') >= 0 ? parseFloat(t.replace(/\./g, '').replace(',', '.')) : parseFloat(t);
    if (!isNaN(n)) origem.value = String(n);
}

function openTab(tabId, element) {
    // Esconder todos os painéis
    document.querySelectorAll('.tab-pane').forEach(el => {
        el.classList.remove('active');
    });
    // Remover classe ativa das abas
    document.querySelectorAll('.tab-item').forEach(el => {
        el.classList.remove('active');
    });
    
    // Mostrar painel selecionado
    const targetPane = document.getElementById(tabId);
    if (targetPane) targetPane.classList.add('active');

    // Adicionar classe ativa na aba correspondente
    if (!element) {
        element = document.querySelector(`.tab-item[data-tab="${tabId}"]`) ||
                  document.querySelector(`.tab-item[onclick*="${tabId}"]`);
    }
    if (element) element.classList.add('active');

    const inp = document.getElementById('input_aba_ativa_emb');
    if (inp) inp.value = tabId;

    try {
        sessionStorage.setItem('erp_aba_embarcacao', tabId);
    } catch (e) {}

    const url = new URL(window.location);
    url.searchParams.set('aba', tabId);
    window.history.replaceState({}, '', url);
}

document.addEventListener('DOMContentLoaded', function() {
    const urlParams = new URLSearchParams(window.location.search);
    let targetAba = urlParams.get('aba');
    if (!targetAba) {
        try {
            targetAba = sessionStorage.getItem('erp_aba_embarcacao');
        } catch (e) {}
    }
    if (targetAba && document.getElementById(targetAba)) {
        openTab(targetAba);
    }
    atualizarResumoArqueacao();
});

// Resumo da aba Requisitos de Arqueação: sincroniza ao digitar em qualquer campo do formulário
const formEmbarcacaoResumo = document.getElementById('formEmbarcacao');
if (formEmbarcacaoResumo) {
    formEmbarcacaoResumo.addEventListener('input', function (e) { if (e.target && e.target.id && e.target.id.indexOf('resumo_') === 0 && e.target.classList.contains('emb-resumo-input')) return; atualizarResumoArqueacao(); });
    formEmbarcacaoResumo.addEventListener('change', atualizarResumoArqueacao);
}

function sincronizarChipsPosicao(input) {
    const card = input ? input.closest('.motor-card') : null;
    if (!card) return;
    const valorAtual = (input.value || '').trim();
    card.querySelectorAll('.motor-chip').forEach(chip => {
        chip.classList.toggle('is-active', chip.textContent.trim() === valorAtual);
    });
}

function preencherPosicaoMotor(btn, valor) {
    const card = btn ? btn.closest('.motor-card') : null;
    if (!card) return;
    const input = card.querySelector('.motor-input-posicao');
    if (!input || input.disabled) return;
    input.value = valor;
    sincronizarChipsPosicao(input);
    atualizarResumoMotores();
}

function reorganizarIndicesMotores() {
    const container = document.getElementById('lista_motores_container');
    if (!container) return;
    const cards = Array.from(container.querySelectorAll('.motor-card'));
    const total = cards.length;
    const mapaCampos = [
        ['motor-input-fabricante', 'fabricante', 'fabricante_motor'],
        ['motor-input-modelo', 'modelo', 'modelo_motor'],
        ['motor-input-posicao', 'posicao', 'posicao_motor'],
        ['motor-input-numero', 'numero', 'numero_motor'],
        ['motor-input-potencia', 'potencia_kw', 'potencia_kw'],
    ];

    cards.forEach((card, idx) => {
        card.setAttribute('data-motor-index', String(idx));
        const ordemEl = card.querySelector('.motor-ordem');
        if (ordemEl) ordemEl.textContent = String(idx + 1);

        // Referência 2: motores além do primeiro aparecem com borda tracejada e selo "(Adicionado)"
        card.classList.toggle('motor-card--adicionado', idx > 0);
        const tagAdicionado = card.querySelector('.motor-adicionado-tag');
        if (tagAdicionado) tagAdicionado.style.display = idx > 0 ? 'inline' : 'none';

        mapaCampos.forEach(([cls, campoNome, baseId]) => {
            const input = card.querySelector('.' + cls);
            if (!input) return;
            input.name = `motores[${idx}][${campoNome}]`;
            const novoId = idx === 0 ? baseId : `${baseId}_${idx}`;
            input.id = novoId;
            const grp = input.closest('.form-group');
            const lbl = grp ? grp.querySelector('label') : null;
            if (lbl) lbl.setAttribute('for', novoId);
        });

        const btnRem = card.querySelector('.btn-remover-motor');
        if (btnRem) {
            btnRem.style.display = total > 1 ? 'inline-flex' : 'none';
        }
    });
}

function calcularPotenciaTotalMotoresJS(potencias) {
    const validas = potencias.map(p => (p || '').trim()).filter(Boolean);
    if (validas.length === 0) return '';
    if (validas.length === 1) return validas[0];

    const fmtNum = v => {
        if (Math.abs(v - Math.round(v)) < 0.0001) return String(Math.round(v));
        return v.toFixed(2).replace(/\.?0+$/, '');
    };

    let somaKw = 0;
    let todosTemKw = true;
    let teveUnidadeKw = false;

    let somaAlt = 0;
    let todosTemAlt = true;
    let unidadeAlt = null;

    validas.forEach(p => {
        const mKw = p.match(/(\d+(?:[.,]\d+)?)\s*kW\b/i);
        const mBare = !mKw && /^\d+(?:[.,]\d+)?$/.test(p);
        if (mKw) {
            somaKw += parseFloat(mKw[1].replace(',', '.'));
            teveUnidadeKw = true;
        } else if (mBare) {
            somaKw += parseFloat(p.replace(',', '.'));
        } else {
            todosTemKw = false;
        }

        const mAlt = p.match(/(\d+(?:[.,]\d+)?)\s*(HP|CV)\b/i);
        if (mAlt) {
            const u = mAlt[2].toUpperCase();
            if (unidadeAlt === null) unidadeAlt = u;
            else if (unidadeAlt !== u) todosTemAlt = false;
            somaAlt += parseFloat(mAlt[1].replace(',', '.'));
        } else {
            todosTemAlt = false;
        }
    });

    if (todosTemKw) {
        const kwTexto = fmtNum(somaKw) + (teveUnidadeKw ? ' kW' : '');
        if (todosTemAlt && unidadeAlt) {
            return kwTexto + ' / ' + fmtNum(somaAlt) + ' ' + unidadeAlt;
        }
        return kwTexto;
    }
    if (todosTemAlt && unidadeAlt) {
        return fmtNum(somaAlt) + ' ' + unidadeAlt;
    }
    return validas.join(' + ');
}

function atualizarResumoMotores() {
    const container = document.getElementById('lista_motores_container');
    const badge = document.getElementById('badge_resumo_motores');
    const footerTexto = document.getElementById('resumo_potencia_total_texto');
    const possuiPropulsao = document.getElementById('possui_propulsao');
    if (!container) return;

    const semPropulsao = possuiPropulsao && possuiPropulsao.value === '0';
    const cards = Array.from(container.querySelectorAll('.motor-card'));
    const qtd = cards.length;

    if (semPropulsao) {
        if (badge) badge.textContent = 'Sem propulsão';
        if (footerTexto) footerTexto.textContent = '';
        return;
    }

    const potencias = cards.map(c => (c.querySelector('.motor-input-potencia')?.value || '').trim());
    const totalPotencia = calcularPotenciaTotalMotoresJS(potencias);
    const rotuloQtd = qtd === 1 ? '1 motor' : `${qtd} motores`;

    if (badge) {
        badge.textContent = totalPotencia ? `${rotuloQtd} · Total: ${totalPotencia}` : rotuloQtd;
    }
    if (footerTexto) {
        footerTexto.textContent = totalPotencia
            ? `Potência Propulsiva Total estimada para o CSN: ${totalPotencia} (${rotuloQtd})`
            : `Total configurado: ${rotuloQtd} (preencha a potência individual para cálculo automático do CSN)`;
    }
}

function adicionarMotorEmbarcacao() {
    const possuiPropulsao = document.getElementById('possui_propulsao');
    if (possuiPropulsao && possuiPropulsao.value === '0') {
        if (typeof mostrarMensagem === 'function') {
            mostrarMensagem('warning', 'Altere "Possui Propulsão?" para SIM antes de incluir motores.');
        }
        possuiPropulsao.focus();
        return;
    }

    const container = document.getElementById('lista_motores_container');
    const tpl = document.getElementById('template_motor_card');
    if (!container || !tpl) return;

    const nextIdx = container.querySelectorAll('.motor-card').length;
    const wrapper = document.createElement('div');
    wrapper.innerHTML = tpl.innerHTML.replace(/__IDX__/g, String(nextIdx)).trim();
    const novoCard = wrapper.firstElementChild;
    if (!novoCard) return;

    container.appendChild(novoCard);
    reorganizarIndicesMotores();
    atualizarCamposPropulsao();

    const primeiroCampo = novoCard.querySelector('.motor-input-fabricante');
    if (primeiroCampo) {
        setTimeout(() => {
            primeiroCampo.focus({ preventScroll: true });
            novoCard.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        }, 40);
    }
}

function removerMotorEmbarcacao(btn) {
    const container = document.getElementById('lista_motores_container');
    if (!container) return;
    const cards = container.querySelectorAll('.motor-card');
    if (cards.length <= 1) return;

    const card = btn.closest('.motor-card');
    if (card) {
        card.remove();
        reorganizarIndicesMotores();
        atualizarResumoMotores();
    }
}

function atualizarCamposPropulsao() {
    const possuiPropulsao = document.getElementById('possui_propulsao');
    const secao = document.getElementById('secao_motores_embarcacao');
    const container = document.getElementById('lista_motores_container');
    const avisoSem = document.getElementById('aviso_sem_propulsao');
    const rodape = document.getElementById('rodape_motores_acao');
    const btnTopo = document.getElementById('btn_adicionar_motor_topo');
    const btnTopo2 = document.getElementById('btn_adicionar_motor_topo2');
    const btnRodape = document.getElementById('btn_adicionar_motor_rodape');
    if (!possuiPropulsao || !container) return;

    const comPropulsao = possuiPropulsao.value === '1';
    const semPropulsao = possuiPropulsao.value === '0';

    if (secao) secao.classList.toggle('is-disabled', semPropulsao);
    if (avisoSem) avisoSem.style.display = semPropulsao ? 'flex' : 'none';
    if (container) container.style.display = semPropulsao ? 'none' : 'block';
    if (rodape) rodape.style.display = semPropulsao ? 'none' : 'flex';
    if (btnTopo) {
        btnTopo.disabled = semPropulsao;
        btnTopo.style.display = semPropulsao ? 'none' : 'inline-flex';
    }
    if (btnTopo2) {
        btnTopo2.disabled = semPropulsao;
        btnTopo2.style.display = semPropulsao ? 'none' : 'inline-flex';
    }
    if (btnRodape) btnRodape.disabled = semPropulsao;

    container.querySelectorAll('input').forEach(campo => {
        campo.required = false;
        campo.disabled = semPropulsao;
        campo.toggleAttribute('disabled', semPropulsao);
        campo.readOnly = false;
        campo.setAttribute('aria-disabled', semPropulsao ? 'true' : 'false');

        if (semPropulsao) {
            campo.classList.remove('field-invalid');
            campo.style.borderColor = '';
            if (campo.nextElementSibling && (campo.nextElementSibling.classList.contains('mensagem-erro') || campo.nextElementSibling.classList.contains('field-error'))) {
                campo.nextElementSibling.remove();
            }
        }
    });

    const ajuda = document.getElementById('ajuda_propulsao');
    if (ajuda) {
        ajuda.textContent = semPropulsao
            ? 'Embarcação sem propulsão: os dados do motor não se aplicam e serão apresentados assim no CSN.'
            : (comPropulsao
                ? 'Para embarcações com propulsão, cadastre todos os motores instalados (1 ou mais). Fabricante, modelo, número e potência alimentam o CSN.'
                : 'Selecione se a embarcação possui propulsão. Caso possua, cadastre os motores abaixo.');
    }

    reorganizarIndicesMotores();
    atualizarResumoMotores();
}

function agendarAtualizacaoCamposPropulsao() {
    atualizarCamposPropulsao();
    setTimeout(atualizarCamposPropulsao, 0);
}

const campoPossuiPropulsao = document.getElementById('possui_propulsao');
if (campoPossuiPropulsao) {
    ['change', 'input', 'click'].forEach(evento => {
        campoPossuiPropulsao.addEventListener(evento, agendarAtualizacaoCamposPropulsao);
    });
}
atualizarCamposPropulsao();

function validarFormularioEmbarcacao(event) {
    const form = document.getElementById('formEmbarcacao');
    if (!form) return true;

    atualizarCamposPropulsao();

    // Limpar mensagens e estados anteriores
    form.querySelectorAll('.mensagem-erro, .field-error').forEach(el => el.remove());
    form.querySelectorAll('.field-invalid').forEach(el => {
        el.classList.remove('field-invalid');
        el.style.borderColor = '';
    });
    document.querySelectorAll('.tab-item').forEach(item => {
        item.classList.remove('has-error');
        const badge = item.querySelector('.tab-error-badge');
        if (badge) badge.style.display = 'none';
    });

    let valido = true;
    let primeiroInvalido = null;
    const errosPorAba = {};

    function registrarErro(campo, mensagem) {
        if (!campo) return;
        valido = false;
        campo.classList.add('field-invalid');
        campo.style.borderColor = '#e74c3c';

        if (!campo.nextElementSibling || (!campo.nextElementSibling.classList.contains('mensagem-erro') && !campo.nextElementSibling.classList.contains('field-error'))) {
            const span = document.createElement('span');
            span.className = 'mensagem-erro';
            span.textContent = mensagem;
            campo.parentElement.appendChild(span);
        }

        const tabPane = campo.closest('.tab-pane');
        if (tabPane) {
            errosPorAba[tabPane.id] = (errosPorAba[tabPane.id] || 0) + 1;
        }

        if (!primeiroInvalido) {
            primeiroInvalido = campo;
        }
    }

    // 1. Nome da embarcação (obrigatório, min 2 caracteres)
    const campoNome = document.getElementById('nome');
    if (campoNome) {
        const valNome = (campoNome.value || '').trim();
        if (!valNome) {
            registrarErro(campoNome, 'O nome da embarcação é obrigatório.');
        } else if (valNome.length < 2) {
            registrarErro(campoNome, 'O nome deve ter pelo menos 2 caracteres.');
        }
    }

    // 3. Demais campos com atributo required ativo
    form.querySelectorAll('[required]').forEach(campo => {
        if (campo.disabled || campo.id === 'nome') {
            return;
        }
        if (!(campo.value || '').trim()) {
            registrarErro(campo, 'Este campo é obrigatório.');
        }
    });

    // 4. Validação de ano
    const campoAno = document.getElementById('ano');
    if (campoAno && campoAno.value) {
        const anoVal = parseInt(campoAno.value, 10);
        if (isNaN(anoVal) || anoVal < 1900 || anoVal > 2099) {
            registrarErro(campoAno, 'O ano deve estar entre 1900 e 2099.');
        }
    }

    // 5. Atualizar badges de erro nas abas
    Object.keys(errosPorAba).forEach(tabId => {
        const tabItem = document.querySelector(`.tab-item[data-tab="${tabId}"]`) ||
                        document.querySelector(`.tab-item[onclick*="${tabId}"]`);
        if (tabItem) {
            tabItem.classList.add('has-error');
            const badge = tabItem.querySelector('.tab-error-badge');
            if (badge) {
                badge.textContent = errosPorAba[tabId];
                badge.style.display = 'inline-block';
            }
        }
    });

    if (!valido && primeiroInvalido) {
        if (event && event.preventDefault) {
            event.preventDefault();
        }

        const tabPaneInvalido = primeiroInvalido.closest('.tab-pane');
        let nomeAba = 'na aba indicada';
        if (tabPaneInvalido) {
            openTab(tabPaneInvalido.id);
            const tabItem = document.querySelector(`.tab-item[data-tab="${tabPaneInvalido.id}"]`) ||
                            document.querySelector(`.tab-item[onclick*="${tabPaneInvalido.id}"]`);
            if (tabItem) {
                // Obter texto do primeiro nó de texto da aba
                nomeAba = '"' + tabItem.childNodes[0].textContent.trim() + '"';
            }
        }

        if (typeof mostrarMensagem === 'function') {
            mostrarMensagem('error', 'Por favor, preencha os campos obrigatórios destacados ' + (nomeAba ? 'na aba ' + nomeAba : '') + '.');
        }

        setTimeout(() => {
            primeiroInvalido.focus({ preventScroll: true });
            primeiroInvalido.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }, 80);

        return false;
    }

    return true;
}

// Limpeza de erros em tempo real
const formEl = document.getElementById('formEmbarcacao');
if (formEl) {
    formEl.addEventListener('input', function(e) {
        const target = e.target;
        if (target.classList.contains('field-invalid') && (target.value || '').trim()) {
            target.classList.remove('field-invalid');
            target.style.borderColor = '';
            if (target.nextElementSibling && (target.nextElementSibling.classList.contains('mensagem-erro') || target.nextElementSibling.classList.contains('field-error'))) {
                target.nextElementSibling.remove();
            }
            const tabPane = target.closest('.tab-pane');
            if (tabPane) {
                const restantes = tabPane.querySelectorAll('.field-invalid').length;
                const tabItem = document.querySelector(`.tab-item[data-tab="${tabPane.id}"]`) ||
                                document.querySelector(`.tab-item[onclick*="${tabPane.id}"]`);
                if (tabItem) {
                    const badge = tabItem.querySelector('.tab-error-badge');
                    if (restantes > 0) {
                        if (badge) badge.textContent = restantes;
                    } else {
                        tabItem.classList.remove('has-error');
                        if (badge) badge.style.display = 'none';
                    }
                }
            }
        }
    });

    formEl.addEventListener('change', function(e) {
        const target = e.target;
        if (target.classList.contains('field-invalid') && (target.value || '').trim()) {
            target.classList.remove('field-invalid');
            target.style.borderColor = '';
            if (target.nextElementSibling && (target.nextElementSibling.classList.contains('mensagem-erro') || target.nextElementSibling.classList.contains('field-error'))) {
                target.nextElementSibling.remove();
            }
            const tabPane = target.closest('.tab-pane');
            if (tabPane) {
                const restantes = tabPane.querySelectorAll('.field-invalid').length;
                const tabItem = document.querySelector(`.tab-item[data-tab="${tabPane.id}"]`) ||
                                document.querySelector(`.tab-item[onclick*="${tabPane.id}"]`);
                if (tabItem) {
                    const badge = tabItem.querySelector('.tab-error-badge');
                    if (restantes > 0) {
                        if (badge) badge.textContent = restantes;
                    } else {
                        tabItem.classList.remove('has-error');
                        if (badge) badge.style.display = 'none';
                    }
                }
            }
        }
    });
}

<?php if ($dadosTesteAtivos && !$isEdicao): ?>
const perfisDadosTeste = <?php echo json_encode($perfisTeste, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;

function preencherFormularioComDadosTeste() {
    const seletor = document.getElementById('perfil_dados_teste');
    const perfil = perfisDadosTeste[seletor.value];
    const status = document.getElementById('status-dados-teste');

    if (!perfil) {
        status.textContent = 'Escolha um dos três modelos antes de preencher.';
        seletor.focus();
        return;
    }

    // Marca a origem: o servidor grava is_teste = 1 no cadastro criado.
    const origemTeste = document.getElementById('origem_dados_teste');
    if (origemTeste) origemTeste.value = '1';

    // Limpar mensagens e estados de erro anteriores
    const form = document.getElementById('formEmbarcacao');
    form.querySelectorAll('.field-invalid').forEach(el => {
        el.classList.remove('field-invalid');
        el.style.borderColor = '';
    });
    form.querySelectorAll('.mensagem-erro, .field-error').forEach(el => el.remove());
    document.querySelectorAll('.tab-item').forEach(el => {
        el.classList.remove('has-error');
        const badge = el.querySelector('.tab-error-badge');
        if (badge) badge.style.display = 'none';
    });

    const sufixo = new Date().toISOString().replace(/\D/g, '').slice(2, 14);
    const dados = {
        ...perfil.dados,
        nome: `${perfil.dados.nome} ${sufixo.slice(-6)}`,
        numero_inscricao: `TESTE${sufixo}`,
        indicativo_chamada: `T${sufixo.slice(-7)}`,
        numero_motor: perfil.dados.numero_motor ? `MOT-${sufixo}` : '',
        numero_casco: `CASCO-${sufixo}`,
    };

    // Remover motores extras para reaplicar o perfil com segurança
    const containerMotores = document.getElementById('lista_motores_container');
    if (containerMotores) {
        const cardsMotores = containerMotores.querySelectorAll('.motor-card');
        cardsMotores.forEach((card, idx) => {
            if (idx > 0) card.remove();
        });
        reorganizarIndicesMotores();
    }

    Object.entries(dados).forEach(([nome, valor]) => {
        const campo = form.elements.namedItem(nome) || document.getElementById(nome);
        if (!campo) return;
        campo.disabled = false;
        campo.value = valor;
        campo.dispatchEvent(new Event('input', { bubbles: true }));
        campo.dispatchEvent(new Event('change', { bubbles: true }));
    });

    atualizarCamposPropulsao();
    openTab('tab-gerais', document.querySelector('[onclick*="tab-gerais"]'));
    status.textContent = `${perfil.label} preenchida com dados fictícios. Revise ou clique em “Criar Embarcação”.`;
    document.getElementById('nome').focus();
}

document.getElementById('btn-preencher-dados-teste')
    .addEventListener('click', preencherFormularioComDadosTeste);
<?php endif; ?>
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
