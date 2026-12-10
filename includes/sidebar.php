<?php
/**
 * Menu lateral inteligente e executivo orientado pelas diretrizes navais NORMAM/DPC e permissões do usuário.
 */
$cargo = getCargo();
$request_uri = $_SERVER['REQUEST_URI'] ?? '/';
$path = rtrim((string)parse_url($request_uri, PHP_URL_PATH), '/');
$app_folder = '/' . basename(__DIR__ . '/..');
if (strpos($path, $app_folder) === 0) $path = substr($path, strlen($app_folder));
$pagina_atual = ltrim($path, '/') ?: 'dashboard';
if (!function_exists('isActive')) {
    function isActive($page, $pagina_atual) { return $pagina_atual === $page ? ' active' : ''; }
}
// Seções recolhíveis do menu (acordeão, plano menu recolhível 2026-12-10):
// qual seção contém a página atual. O servidor abre só essa seção (.open);
// sem item ativo na página (ex.: Dashboard), nenhuma abre pelo servidor e
// o JS abre a última seção aberta manualmente (localStorage), se houver.
// Reusa as mesmas condições de ativo já usadas por cada item abaixo.
$secOperacaoAtivo = strpos($pagina_atual, 'agendamentos') === 0
    || (strpos($pagina_atual, 'vistorias') === 0 && strpos($pagina_atual, 'vistorias/manual') !== 0)
    || strpos($pagina_atual, 'documentacao') === 0
    || $pagina_atual === 'documentos'
    || strpos($pagina_atual, 'certificados') === 0
    || strpos($pagina_atual, 'documentos-vencidos') === 0
    || $pagina_atual === 'minhas-assinaturas';
$secEngenhariaAtivo = (strpos($pagina_atual, 'protocolos') === 0 && strpos($pagina_atual, 'protocolos/manual') !== 0)
    || (strpos($pagina_atual, 'analises-planos') === 0 && strpos($pagina_atual, 'analises-planos/manual') !== 0);
$secCadastrosAtivo = strpos($pagina_atual, 'clientes') === 0
    || strpos($pagina_atual, 'armadores') === 0
    || strpos($pagina_atual, 'proprietarios') === 0
    || strpos($pagina_atual, 'despachantes') === 0
    || strpos($pagina_atual, 'embarcacoes') === 0;
$secComercialAtivo = strpos($pagina_atual, 'comercial') === 0 || strpos($pagina_atual, 'servicos') === 0;
$secFinanceiroAtivo = strpos($pagina_atual, 'financeiro') === 0;
$secComunicacaoAtivo = strpos($pagina_atual, 'gestao-acessos-portal') === 0
    || strpos($pagina_atual, 'portal-clientes') === 0
    || strpos($pagina_atual, 'emails') === 0
    || strpos($pagina_atual, 'feedback') === 0;
$secSgqAtivo = strpos($pagina_atual, 'sgq') === 0;
$secConfigAtivo = (strpos($pagina_atual, 'configuracoes') === 0 && strpos($pagina_atual, 'configuracoes/financeiro') !== 0)
    || strpos($pagina_atual, 'auditoria') === 0;
?>
<style>
/* Busca rápida no menu lateral */
.sidebar-search-wrap {
    position: relative;
    margin: 6px 12px 12px;
}
.sidebar-search-input {
    width: 100%;
    height: 34px;
    background: rgba(255, 255, 255, 0.04);
    border: 1px solid rgba(86, 224, 173, 0.18);
    border-radius: 9px;
    padding: 0 28px 0 32px;
    font-size: 0.8rem;
    color: var(--text-primary, #ffffff);
    outline: none;
    box-sizing: border-box;
    transition: all 0.2s ease;
}
.sidebar-search-input:focus {
    background: rgba(255, 255, 255, 0.07);
    border-color: #56e0ad;
    box-shadow: 0 0 10px rgba(86, 224, 173, 0.25);
}
.sidebar-search-input::placeholder {
    color: rgba(230, 237, 243, 0.42);
    font-size: 0.76rem;
}
.sidebar-search-icon {
    position: absolute;
    left: 11px;
    top: 50%;
    transform: translateY(-50%);
    font-size: 0.75rem;
    color: rgba(86, 224, 173, 0.65);
    pointer-events: none;
}
.sidebar-search-clear {
    position: absolute;
    right: 8px;
    top: 50%;
    transform: translateY(-50%);
    background: transparent;
    border: none;
    color: rgba(255, 255, 255, 0.45);
    cursor: pointer;
    font-size: 0.75rem;
    padding: 4px;
    display: none;
}
.sidebar-search-clear:hover {
    color: #ffffff;
}
.sidebar.collapsed .sidebar-search-wrap {
    display: none;
}
/* Selo oficial circular no topo (redesign global) */
.sidebar-brand-logo{width:120px!important;height:120px!important;object-fit:contain;background:transparent;padding:0;box-sizing:border-box;box-shadow:none}
.sidebar-brand-icon{width:44px!important;height:44px!important;object-fit:contain;background:transparent;padding:0;box-sizing:border-box;box-shadow:none}
.sidebar-logo-area{min-height:150px!important;padding:16px 12px!important}
.sidebar.collapsed .sidebar-logo-area{min-height:60px!important;padding:12px 6px!important}
.sidebar-logo-area .logo-title{justify-content:center}
</style>

<aside class="sidebar" id="sidebar">
    <div class="sidebar-logo-area">
        <a href="<?= APP_URL ?>dashboard" class="logo-title" aria-label="Amazon Certificadora - Início">
            <img src="<?= APP_URL ?>img/logo.png" alt="Amazon Certificadora" class="sidebar-brand-logo">
            <img src="<?= APP_URL ?>img/logo.png" alt="" class="sidebar-brand-icon" aria-hidden="true">
        </a>
        <button class="btn-sidebar-toggle" id="sidebar-toggle" title="Recolher / Expandir Menu"><i class="fa-solid fa-chevron-left"></i></button>
    </div>

    <!-- Campo de Busca Rápida no Menu (/) -->
    <div class="sidebar-search-wrap">
        <i class="fa-solid fa-magnifying-glass sidebar-search-icon"></i>
        <input type="text" class="sidebar-search-input" id="sidebarSearch" placeholder="Filtrar menu (/)..." autocomplete="off" spellcheck="false">
        <button type="button" class="sidebar-search-clear" id="sidebarSearchClear" aria-label="Limpar busca"><i class="fa-solid fa-xmark"></i></button>
    </div>

    <nav class="sidebar-nav" id="sidebarNav">
        <!-- 1. PAINEL PRINCIPAL -->
        <?php if (podeAcessar('dashboard')): ?>
            <a href="<?= APP_URL ?>dashboard" class="nav-item<?= isActive('dashboard',$pagina_atual) ?>" data-label="Dashboard">
                <i class="fa-solid fa-gauge-high"></i>
                <span class="nav-text">Dashboard</span>
            </a>
        <?php endif; ?>

        <!-- 2. OPERAÇÃO NAVAL -->
        <?php
        $temVistoriasGrupo = podeAcessar('agendamentos') || podeAcessar('vistorias') || podeAcessar('relatorios_aprovacao');
        $vistoriasGrupoAtivo = strpos($pagina_atual, 'agendamentos') === 0
            || (strpos($pagina_atual, 'vistorias') === 0 && strpos($pagina_atual, 'vistorias/manual') !== 0)
            || isActive('documentacao/aprovacao_relatorios', $pagina_atual) !== '';
        ?>
        <div class="nav-section<?= $secOperacaoAtivo ? ' open' : '' ?>" data-section="operacao">
            <button type="button" class="nav-section-header" aria-expanded="<?= $secOperacaoAtivo ? 'true' : 'false' ?>" aria-controls="nav-section-operacao">
                <span class="nav-section-title">OPERAÇÃO NAVAL</span>
                <i class="fa-solid fa-chevron-down nav-section-chevron" aria-hidden="true"></i>
            </button>
            <div class="nav-section-body" id="nav-section-operacao">
        <?php if ($temVistoriasGrupo): ?>
                
                    <?php if (podeAcessar('agendamentos')): ?>
                        <a href="<?= APP_URL ?>agendamentos/calendario" class="nav-item<?= strpos($pagina_atual,'agendamentos')===0 ? ' active' : '' ?>" data-label="Agendamentos"><i class="fa-solid fa-calendar-days"></i><span class="nav-text">Agendamentos</span></a>
                    <?php endif; ?>
                    <?php if (podeAcessar('vistorias')): ?>
                                            <a href="<?= APP_URL ?>vistorias" class="nav-item<?= (isActive('vistorias',$pagina_atual) || (strpos($pagina_atual,'vistorias')===0 && strpos($pagina_atual,'vistorias/manual')===false && strpos($pagina_atual,'vistorias/aprovacao')===false && strpos($pagina_atual,'documentacao/aprovacao_relatorios')===false)) ? ' active' : '' ?>" data-label="Vistorias Técnicas"><i class="fa-solid fa-clipboard-check"></i><span class="nav-text">Vistorias Técnicas</span></a>
                    <?php endif; ?>
                    <?php if (podeAcessar('relatorios_aprovacao')): ?>
                        <a href="<?= APP_URL ?>documentacao/aprovacao_relatorios" class="nav-item<?= isActive('documentacao/aprovacao_relatorios',$pagina_atual) ?>" data-label="Aprovação de Vistorias"><i class="fa-solid fa-check-double"></i><span class="nav-text">Aprovação de Vistorias</span></a>
                    <?php endif; ?>
        <?php endif; ?>
<!-- 2. OPERAÇÃO NAVAL (documentos e certificados) -->
        <?php
        $temModelosEstatutarios = podeAcessar('documentacao') || podeAcessar('doc_csn') || podeAcessar('doc_cnbl') || podeAcessar('doc_cnarq') || podeAcessar('doc_nar') || podeAcessar('doc_lp') || podeAcessar('doc_lc') || podeAcessar('doc_cht');
        $temDocumentosGrupo = podeAcessar('certificados') || podeAcessar('vencimentos_certificados') || podeAcessar('documentos_vencidos') || $temModelosEstatutarios;
        ?>
        
        <?php if (podeAcessar('documentos')): ?>
            <a href="<?= APP_URL ?>documentos" class="nav-item<?= isActive('documentos',$pagina_atual) ?>" data-label="Documentos">
                <i class="fa-solid fa-folder-open"></i>
                <span class="nav-text">Documentos</span>
            </a>
        <?php endif; ?>
        <?php if (podeAcessar('certificados')): ?>
            <a href="<?= APP_URL ?>certificados" class="nav-item<?= isActive('certificados',$pagina_atual) ?>" data-label="Certificados">
                <i class="fa-solid fa-award"></i>
                <span class="nav-text">Certificados</span>
            </a>
        <?php endif; ?>
        <?php if (podeAcessar('vencimentos_certificados')): ?>
            <a href="<?= APP_URL ?>certificados/vencimentos" class="nav-item<?= isActive('certificados/vencimentos',$pagina_atual) ?>" data-label="Vencimentos Navais">
                <i class="fa-solid fa-clock-rotate-left"></i>
                <span class="nav-text">Vencimentos Navais</span>
            </a>
        <?php endif; ?>
        <?php if (podeAcessar('documentos_vencidos')): ?>
            <a href="<?= APP_URL ?>documentos-vencidos" class="nav-item<?= (strpos($pagina_atual,'documentos-vencidos')===0) ? ' active' : '' ?>" data-label="Documentos Vencidos">
                <i class="fa-solid fa-triangle-exclamation" style="color: #f87171;"></i>
                <span class="nav-text">Documentos Vencidos</span>
            </a>
        <?php endif; ?>
        <?php if ($temModelosEstatutarios): ?>
            <div class="nav-group">
                <a href="#" class="nav-item<?= (strpos($pagina_atual,'documentacao')===0 && strpos($pagina_atual,'documentacao/aprovacao_relatorios')===false) ? ' active' : '' ?>" data-label="Modelos Estatutários" onclick="this.parentElement.querySelector('.nav-submenu').classList.toggle('open');this.querySelector('.nav-chevron')?.classList.toggle('rotated');return false;">
                    <i class="fa-solid fa-file-shield"></i>
                    <span class="nav-text">Modelos Estatutários</span>
                    <i class="fa-solid fa-chevron-down nav-chevron<?= (strpos($pagina_atual,'documentacao')===0 && strpos($pagina_atual,'documentacao/aprovacao_relatorios')===false) ? ' rotated' : '' ?>"></i>
                </a>
                <div class="nav-submenu<?= (strpos($pagina_atual,'documentacao')===0 && strpos($pagina_atual,'documentacao/aprovacao_relatorios')===false) ? ' open' : '' ?>">
                    <?php if (podeAcessar('doc_csn')): ?>
                        <a href="<?= APP_URL ?>documentacao/certificados" class="nav-item nav-subitem<?= isActive('documentacao/certificados',$pagina_atual) ?>">Certificados (CSN)</a>
                    <?php endif; ?>
                    <?php if (podeAcessar('doc_cnbl')): ?>
                        <a href="<?= APP_URL ?>documentacao/cnbl" class="nav-item nav-subitem<?= isActive('documentacao/cnbl',$pagina_atual) ?>">CNBL</a>
                    <?php endif; ?>
                    <?php if (podeAcessar('doc_cnarq')): ?>
                        <a href="<?= APP_URL ?>documentacao/cnarq" class="nav-item nav-subitem<?= isActive('documentacao/cnarq',$pagina_atual) ?>">CNARQ</a>
                    <?php endif; ?>
                    <?php if (podeAcessar('doc_nar')): ?>
                        <a href="<?= APP_URL ?>documentacao/nar" class="nav-item nav-subitem<?= (strpos($pagina_atual,'documentacao/nar')===0) ? ' active' : '' ?>">Notas de Arqueação (NAR)</a>
                    <?php endif; ?>
                    <?php if (podeAcessar('doc_lp')): ?>
                        <a href="<?= APP_URL ?>documentacao/lp" class="nav-item nav-subitem<?= isActive('documentacao/lp',$pagina_atual) ?>">LP</a>
                    <?php endif; ?>
                    <?php if (podeAcessar('doc_lc')): ?>
                        <a href="<?= APP_URL ?>documentacao/lc" class="nav-item nav-subitem<?= (strpos($pagina_atual,'documentacao/lc')===0) ? ' active' : '' ?>">Licenças (LC, LA, LR, LCEC)</a>
                    <?php endif; ?>
                    <?php if (podeAcessar('doc_cht')): ?>
                        <a href="<?= APP_URL ?>documentacao/cht" class="nav-item nav-subitem<?= isActive('documentacao/cht',$pagina_atual) ?>">CHT</a>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
        <a href="<?= APP_URL ?>minhas-assinaturas" class="nav-item<?= isActive('minhas-assinaturas',$pagina_atual) ?>" data-label="Minhas assinaturas">
            <i class="fa-solid fa-file-signature"></i>
            <span class="nav-text">Minhas assinaturas</span>
        </a>
            </div>
        </div>

        <!-- 3. ENGENHARIA & CAPITANIA -->
        <?php if (podeAcessar('protocolos_documentais') || podeAcessar('analise_planos') || podeAcessar('configuracoes_normam202')): ?>
        <div class="nav-section<?= $secEngenhariaAtivo ? ' open' : '' ?>" data-section="engenharia">
            <button type="button" class="nav-section-header" aria-expanded="<?= $secEngenhariaAtivo ? 'true' : 'false' ?>" aria-controls="nav-section-engenharia">
                <span class="nav-section-title">ENGENHARIA &amp; CAPITANIA</span>
                <i class="fa-solid fa-chevron-down nav-section-chevron" aria-hidden="true"></i>
            </button>
            <div class="nav-section-body" id="nav-section-engenharia">
            <?php if (podeAcessar('protocolos_documentais')): ?>
                <a href="<?= APP_URL ?>protocolos" class="nav-item<?= (strpos($pagina_atual,'protocolos')===0 && strpos($pagina_atual,'protocolos/configuracoes')!==0 && strpos($pagina_atual,'protocolos/manual')!==0)?' active':'' ?>" data-label="Protocolos documentais">
                    <i class="fa-solid fa-folder-tree"></i>
                    <span class="nav-text">Protocolos & Dossiês</span>
                </a>
                <?php if (in_array(getCargo(), ['ADMIN', 'SECRETARIA'], true)): ?>
                    <a href="<?= APP_URL ?>protocolos/configuracoes?aba=unidades" class="nav-item<?= strpos($pagina_atual,'protocolos/configuracoes')===0?' active':'' ?>" data-label="Capitanias e Órgãos">
                        <i class="fa-solid fa-building-flag"></i>
                        <span class="nav-text">Capitanias & Órgãos</span>
                    </a>
                <?php endif; ?>
            <?php endif; ?>
            <?php if (podeAcessar('analise_planos')): ?>
                <a href="<?= APP_URL ?>analises-planos" class="nav-item<?= ($pagina_atual === 'analises-planos' || (strpos($pagina_atual, 'analises-planos/') === 0 && strpos($pagina_atual, 'analises-planos/referencias') !== 0 && strpos($pagina_atual, 'analises-planos/manual') !== 0)) ? ' active' : '' ?>" data-label="Análise de Planos">
                    <i class="fa-solid fa-drafting-compass"></i>
                    <span class="nav-text">Análise de Planos</span>
                </a>
            <?php endif; ?>
            <?php if (podeAcessar('analise_planos') || podeAcessar('configuracoes_normam202')): ?>
                <a href="<?= APP_URL ?>analises-planos/referencias" class="nav-item<?= strpos($pagina_atual, 'analises-planos/referencias') === 0 ? ' active' : '' ?>" data-label="Banco NORMAM">
                    <i class="fa-solid fa-book-bookmark"></i>
                    <span class="nav-text">Banco NORMAM</span>
                </a>
            <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>

        <!-- 4. CADASTROS -->
        <?php if (podeAcessar('clientes') || podeAcessar('armadores') || podeAcessar('proprietarios') || podeAcessar('despachantes') || podeAcessar('embarcacoes')): ?>
        <div class="nav-section<?= $secCadastrosAtivo ? ' open' : '' ?>" data-section="cadastros">
            <button type="button" class="nav-section-header" aria-expanded="<?= $secCadastrosAtivo ? 'true' : 'false' ?>" aria-controls="nav-section-cadastros">
                <span class="nav-section-title">CADASTROS</span>
                <i class="fa-solid fa-chevron-down nav-section-chevron" aria-hidden="true"></i>
            </button>
            <div class="nav-section-body" id="nav-section-cadastros">
            <?php if (podeAcessar('clientes') || podeAcessar('armadores') || podeAcessar('proprietarios') || podeAcessar('despachantes')): ?>
                <a href="<?= APP_URL ?>clientes" class="nav-item<?= (strpos($pagina_atual,'clientes')===0 || strpos($pagina_atual,'armadores')===0 || strpos($pagina_atual,'proprietarios')===0 || strpos($pagina_atual,'despachantes')===0)?' active':'' ?>" data-label="Clientes e Armadores">
                    <i class="fa-solid fa-users-gear"></i>
                    <span class="nav-text">Clientes & Armadores</span>
                </a>
            <?php endif; ?>
            <?php if (podeAcessar('embarcacoes')): ?>
                <a href="<?= APP_URL ?>embarcacoes" class="nav-item<?= isActive('embarcacoes',$pagina_atual) ?>" data-label="Embarcações">
                    <i class="fa-solid fa-ship"></i>
                    <span class="nav-text">Embarcações</span>
                </a>
            <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>

        <!-- 5. COMERCIAL -->
        <?php if (podeAcessar('comercial') || podeAcessar('servicos')): ?>
        <div class="nav-section<?= $secComercialAtivo ? ' open' : '' ?>" data-section="comercial">
            <button type="button" class="nav-section-header" aria-expanded="<?= $secComercialAtivo ? 'true' : 'false' ?>" aria-controls="nav-section-comercial">
                <span class="nav-section-title">COMERCIAL</span>
                <i class="fa-solid fa-chevron-down nav-section-chevron" aria-hidden="true"></i>
            </button>
            <div class="nav-section-body" id="nav-section-comercial">
            <?php if (podeAcessar('comercial')): ?>
                <a href="<?= APP_URL ?>comercial" class="nav-item<?= isActive('comercial',$pagina_atual) ?>" data-label="Propostas">
                    <i class="fa-solid fa-file-invoice-dollar"></i>
                    <span class="nav-text">Propostas</span>
                </a>
            <?php endif; ?>
            <?php if (podeAcessar('servicos')): ?>
                <a href="<?= APP_URL ?>servicos" class="nav-item<?= (strpos($pagina_atual,'servicos')===0 || strpos($pagina_atual,'comercial/servicos')===0)?' active':'' ?>" data-label="Serviços">
                    <i class="fa-solid fa-list-check"></i>
                    <span class="nav-text">Serviços</span>
                </a>
            <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>

        <!-- 6. FINANCEIRO -->
        <?php if (podeAcessar('financeiro')): ?>
        <div class="nav-section<?= $secFinanceiroAtivo ? ' open' : '' ?>" data-section="financeiro">
            <button type="button" class="nav-section-header" aria-expanded="<?= $secFinanceiroAtivo ? 'true' : 'false' ?>" aria-controls="nav-section-financeiro">
                <span class="nav-section-title">FINANCEIRO</span>
                <i class="fa-solid fa-chevron-down nav-section-chevron" aria-hidden="true"></i>
            </button>
            <div class="nav-section-body" id="nav-section-financeiro">
            <a href="<?= APP_URL ?>financeiro" class="nav-item<?= (isActive('financeiro',$pagina_atual) && !isActive('financeiro/relatorios',$pagina_atual)) ?>" data-label="Lançamentos">
                <i class="fa-solid fa-coins"></i>
                <span class="nav-text">Lançamentos</span>
            </a>
            <a href="<?= APP_URL ?>financeiro/relatorios" class="nav-item<?= isActive('financeiro/relatorios',$pagina_atual) ?>" data-label="Relatórios financeiros">
                <i class="fa-solid fa-chart-line"></i>
                <span class="nav-text">Relatórios</span>
            </a>
            </div>
        </div>
        <?php endif; ?>

        <!-- 7. RH / EQUIPE & MANUAIS -->
        <?php
        $cargoSidebar = getCargo();
        $isAdminOuSecSidebar = in_array($cargoSidebar, ['ADMIN', 'SECRETARIA'], true);
        $podeVerFuncionarios = podeAcessar('usuarios');
        $podeVerLicencasRh = $isAdminOuSecSidebar || podeAcessar('usuarios') || temPerfil('VISTORIADOR') || temPerfil('ANALISTA');
        $podeVerFiliais = $isAdminOuSecSidebar || podeAcessar('configuracoes') || podeAcessar('rh_licencas');
        $podeVerManualVistoriador = $isAdminOuSecSidebar || temPerfil('VISTORIADOR');
        $podeVerManualAnalista = $isAdminOuSecSidebar || temPerfil('ANALISTA');
        $podeVerManualProtocolos = $isAdminOuSecSidebar || podeAcessar('protocolos_documentais');
        $temRhGrupo = $podeVerFuncionarios || $podeVerLicencasRh || $podeVerFiliais || $podeVerManualVistoriador || $podeVerManualAnalista || $podeVerManualProtocolos;
        $rhGrupoAtivo = strpos($pagina_atual, 'usuarios') === 0
            || strpos($pagina_atual, 'rh/') === 0
            || isActive('configuracoes/financeiro', $pagina_atual) !== ''
            || strpos($pagina_atual, 'vistorias/manual') === 0
            || strpos($pagina_atual, 'analises-planos/manual') === 0
            || strpos($pagina_atual, 'protocolos/manual') === 0;
        ?>
        <?php if ($temRhGrupo): ?>
        <div class="nav-section<?= $rhGrupoAtivo ? ' open' : '' ?>" data-section="rh">
            <button type="button" class="nav-section-header" aria-expanded="<?= $rhGrupoAtivo ? 'true' : 'false' ?>" aria-controls="nav-section-rh">
                <span class="nav-section-title">RH / EQUIPE</span>
                <i class="fa-solid fa-chevron-down nav-section-chevron" aria-hidden="true"></i>
            </button>
            <div class="nav-section-body" id="nav-section-rh">
            <div class="nav-group">
                <a href="#" class="nav-item<?= $rhGrupoAtivo ? ' active' : '' ?>" data-label="RH e Equipe" onclick="this.parentElement.querySelector('.nav-submenu').classList.toggle('open');this.querySelector('.nav-chevron')?.classList.toggle('rotated');return false;">
                    <i class="fa-solid fa-id-card-clip"></i>
                    <span class="nav-text">Equipe, Licenças & Manuais</span>
                    <i class="fa-solid fa-chevron-down nav-chevron<?= $rhGrupoAtivo ? ' rotated' : '' ?>"></i>
                </a>
                <div class="nav-submenu<?= $rhGrupoAtivo ? ' open' : '' ?>">
                    <?php if ($podeVerFuncionarios): ?>
                        <a href="<?= APP_URL ?>usuarios" class="nav-item nav-subitem<?= strpos($pagina_atual,'usuarios')===0 ? ' active' : '' ?>">Funcionários & Cargos</a>
                    <?php endif; ?>
                    <?php if ($podeVerLicencasRh): ?>
                        <a href="<?= APP_URL ?>rh/licencas" class="nav-item nav-subitem<?= strpos($pagina_atual,'rh/licencas')===0 ? ' active' : '' ?>">Licenças Profissionais</a>
                    <?php endif; ?>
                    <?php if ($podeVerFiliais): ?>
                        <a href="<?= APP_URL ?>rh/unidades" class="nav-item nav-subitem<?= strpos($pagina_atual,'rh/unidades')===0 ? ' active' : '' ?>">Unidades / Filiais</a>
                    <?php endif; ?>
                    <?php if ($podeVerManualVistoriador): ?>
                        <a href="<?= APP_URL ?>vistorias/manual" class="nav-item nav-subitem<?= strpos($pagina_atual,'vistorias/manual')===0 ? ' active' : '' ?>">Manual do Vistoriador</a>
                    <?php endif; ?>
                    <?php if ($podeVerManualAnalista): ?>
                        <a href="<?= APP_URL ?>analises-planos/manual" class="nav-item nav-subitem<?= strpos($pagina_atual,'analises-planos/manual')===0 ? ' active' : '' ?>">Manual do Analista</a>
                    <?php endif; ?>
                    <?php if ($podeVerManualProtocolos): ?>
                        <a href="<?= APP_URL ?>protocolos/manual" class="nav-item nav-subitem<?= strpos($pagina_atual,'protocolos/manual')===0 ? ' active' : '' ?>">Manual de Protocolos</a>
                    <?php endif; ?>
                </div>
            </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- 8. COMUNICAÇÃO & PORTAL -->
        <?php if (podeAcessar('gestao_acessos_portal') || podeAcessar('portal_clientes') || podeAcessar('emails')): ?>
        <div class="nav-section<?= $secComunicacaoAtivo ? ' open' : '' ?>" data-section="comunicacao">
            <button type="button" class="nav-section-header" aria-expanded="<?= $secComunicacaoAtivo ? 'true' : 'false' ?>" aria-controls="nav-section-comunicacao">
                <span class="nav-section-title">COMUNICAÇÃO &amp; PORTAL</span>
                <i class="fa-solid fa-chevron-down nav-section-chevron" aria-hidden="true"></i>
            </button>
            <div class="nav-section-body" id="nav-section-comunicacao">
            <?php if (podeAcessar('gestao_acessos_portal') || podeAcessar('portal_clientes')): ?>
                <a href="<?= APP_URL ?>gestao-acessos-portal" class="nav-item<?= (isActive('gestao-acessos-portal',$pagina_atual) || isActive('portal-clientes',$pagina_atual)) ?>" data-label="Gestão de Acessos ao Portal">
                    <i class="fa-solid fa-user-shield"></i>
                    <span class="nav-text">Acessos ao Portal</span>
                </a>
            <?php endif; ?>
            <?php if (podeAcessar('emails')): ?>
                <a href="<?= APP_URL ?>emails" class="nav-item<?= isActive('emails',$pagina_atual) ?>" data-label="E-mails">
                    <i class="fa-solid fa-paper-plane"></i>
                    <span class="nav-text">E-mails</span>
                </a>
            <?php endif; ?>
            <a href="<?= APP_URL ?>feedback" class="nav-item<?= strpos($pagina_atual,'feedback')===0?' active':'' ?>" data-label="Central de Feedback">
                <i class="fa-regular fa-comments"></i>
                <span class="nav-text">Feedback</span>
            </a>
            </div>
        </div>
        <?php else: ?>
            <a href="<?= APP_URL ?>feedback" class="nav-item<?= strpos($pagina_atual,'feedback')===0?' active':'' ?>" data-label="Central de Feedback">
                <i class="fa-regular fa-comments"></i>
                <span class="nav-text">Feedback</span>
            </a>
        <?php endif; ?>

        <?php if (podeAcessar('sgq')): ?>
            <!-- Auditoria ISO 9001 desacoplada do núcleo naval -->
        <div class="nav-section<?= $secSgqAtivo ? ' open' : '' ?>" data-section="qualidade">
            <button type="button" class="nav-section-header" aria-expanded="<?= $secSgqAtivo ? 'true' : 'false' ?>" aria-controls="nav-section-qualidade">
                <span class="nav-section-title">GESTÃO DA QUALIDADE</span>
                <i class="fa-solid fa-chevron-down nav-section-chevron" aria-hidden="true"></i>
            </button>
            <div class="nav-section-body" id="nav-section-qualidade">
            <div class="nav-group">
                <?php $sgqAtivo = strpos($pagina_atual, 'sgq') === 0; ?>
                <a href="#" class="nav-item<?= $sgqAtivo ? ' active' : '' ?>" data-label="Auditoria ISO 9001" onclick="this.parentElement.querySelector('.nav-submenu').classList.toggle('open');this.querySelector('.nav-chevron')?.classList.toggle('rotated');return false;">
                    <i class="fa-solid fa-stamp"></i>
                    <span class="nav-text">Auditoria ISO 9001</span>
                    <i class="fa-solid fa-chevron-down nav-chevron<?= $sgqAtivo ? ' rotated' : '' ?>"></i>
                </a>
                <div class="nav-submenu<?= $sgqAtivo ? ' open' : '' ?>">
                    <a href="<?= APP_URL ?>sgq/manual" class="nav-item nav-subitem<?= isActive('sgq/manual', $pagina_atual) ?>">Manual & Política SGQ</a>
                    <a href="<?= APP_URL ?>sgq/apresentacao" target="_blank" class="nav-item nav-subitem<?= isActive('sgq/apresentacao', $pagina_atual) ?>">Apresentação SGQ (PDF)</a>
                    <a href="<?= APP_URL ?>sgq/indicadores" class="nav-item nav-subitem<?= isActive('sgq/indicadores', $pagina_atual) ?>">Indicadores da Qualidade</a>
                    <a href="<?= APP_URL ?>sgq/nao-conformidades" class="nav-item nav-subitem<?= ($pagina_atual === 'sgq/nao-conformidades' && empty($_GET['origem'])) ? ' active' : '' ?>">Não Conformidades (RNC)</a>
                    <a href="<?= APP_URL ?>sgq/nao-conformidades?origem=RECLAMACAO_CLIENTE" class="nav-item nav-subitem<?= ($pagina_atual === 'sgq/nao-conformidades' && ($_GET['origem'] ?? '') === 'RECLAMACAO_CLIENTE') ? ' active' : '' ?>">Reclamações / Ouvidoria</a>
                    <a href="<?= APP_URL ?>sgq/riscos" class="nav-item nav-subitem<?= isActive('sgq/riscos', $pagina_atual) ?>">Gestão de Riscos (ISO 6.1)</a>
                    <a href="<?= APP_URL ?>sgq/auditoria" class="nav-item nav-subitem<?= isActive('sgq/auditoria', $pagina_atual) ?>">Trilha de Auditoria Cadastral</a>
                </div>
            </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- 9. ADMINISTRAÇÃO / CONFIGURAÇÕES -->
        <?php if (podeAcessar('configuracoes') || podeAcessar('usuarios') || podeAcessar('configuracoes_normam202') || temPerfil('ADMIN') || temPerfil('SECRETARIA') || podeAcessar('auditoria')): ?>
        <div class="nav-section<?= $secConfigAtivo ? ' open' : '' ?>" data-section="configuracoes">
            <button type="button" class="nav-section-header" aria-expanded="<?= $secConfigAtivo ? 'true' : 'false' ?>" aria-controls="nav-section-configuracoes">
                <span class="nav-section-title">CONFIGURAÇÕES</span>
                <i class="fa-solid fa-chevron-down nav-section-chevron" aria-hidden="true"></i>
            </button>
            <div class="nav-section-body" id="nav-section-configuracoes">
            <?php if (podeAcessar('configuracoes') || podeAcessar('usuarios')): ?>
                <a href="<?= APP_URL ?>configuracoes" class="nav-item<?= (strpos($pagina_atual,'configuracoes')===0 && strpos($pagina_atual,'configuracoes/normam202')!==0 && strpos($pagina_atual,'configuracoes/financeiro')!==0) ? ' active' : '' ?>" data-label="Configurações">
                    <i class="fa-solid fa-sliders"></i>
                    <span class="nav-text">Configurações</span>
                </a>
            <?php endif; ?>
            <?php if (temPerfil('ADMIN') || temPerfil('SECRETARIA') || podeAcessar('auditoria')): ?>
                <a href="<?= APP_URL ?>auditoria" class="nav-item<?= strpos($pagina_atual, 'auditoria') === 0 ? ' active' : '' ?>" data-label="Auditoria do Sistema">
                    <i class="fa-solid fa-clock-rotate-left"></i>
                    <span class="nav-text">Auditoria do Sistema</span>
                </a>
            <?php endif; ?>
            <?php if (podeAcessar('configuracoes_normam202')): ?>
                <a href="<?= APP_URL ?>configuracoes/normam202" class="nav-item<?= strpos($pagina_atual, 'configuracoes/normam202') === 0 ? ' active' : '' ?>" data-label="Exigências NORMAM-202">
                    <i class="fa-solid fa-list-check"></i>
                    <span class="nav-text">NORMAM-202</span>
                </a>
            <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>
    </nav>
    <div class="sidebar-footer"><a href="<?= APP_URL ?>login?action=logout" class="sidebar-logout" title="Sair do Sistema" data-label="Sair"><i class="fa-solid fa-right-from-bracket"></i><span class="nav-text">Sair</span></a></div>
</aside>
<div class="sidebar-overlay" id="sidebarOverlay" onclick="toggleSidebarMobile()"></div>

<script>
(function() {
    try {
        var nav = document.getElementById('sidebarNav') || document.querySelector('.sidebar-nav');
        var aside = document.getElementById('sidebar');
        if (!nav) return;

        // 0. Seções recolhíveis do menu (acordeão, plano menu recolhível 2026-12-10).
        // O servidor abre só a seção da página atual (classe .open).
        // Precedência ao carregar: (1) seção ativa do servidor vence;
        // (2) sem seção ativa (ex.: Dashboard), abre a última seção aberta
        // manualmente, salva só neste navegador (localStorage, chave
        // erp_sidebar_section). Ao navegar, a seção ativa vence de novo.
        // O <button> do cabeçalho já é acessível por teclado (Enter/Espaço
        // disparam click); aria-expanded é atualizado a cada alternância.
        var LS_SECTION_KEY = 'erp_sidebar_section';
        var sections = Array.from(nav.querySelectorAll('.nav-section'));
        var setSectionOpen = function(section, open) {
            section.classList.toggle('open', open);
            var btn = section.querySelector('.nav-section-header');
            if (btn) btn.setAttribute('aria-expanded', open ? 'true' : 'false');
        };
        var serverOpenSection = sections.find(function(s) { return s.classList.contains('open'); }) || null;
        if (!serverOpenSection) {
            try {
                var savedSection = localStorage.getItem(LS_SECTION_KEY);
                if (savedSection) {
                    var savedEl = sections.find(function(s) { return s.dataset.section === savedSection; });
                    if (savedEl) setSectionOpen(savedEl, true);
                }
            } catch (err) {}
        }
        // Submenus abertos no carregamento (estado do servidor), para
        // restaurar ao limpar a busca.
        var initialOpenSubmenus = new Set(Array.from(nav.querySelectorAll('.nav-submenu.open')));
        sections.forEach(function(sec) {
            var btn = sec.querySelector('.nav-section-header');
            if (!btn) return;
            btn.addEventListener('click', function() {
                var willOpen = !sec.classList.contains('open');
                sections.forEach(function(s) { setSectionOpen(s, false); });
                setSectionOpen(sec, willOpen);
                try {
                    if (willOpen) localStorage.setItem(LS_SECTION_KEY, sec.dataset.section);
                    else localStorage.removeItem(LS_SECTION_KEY);
                } catch (err) {}
            });
        });

        // 1. Restaurar posição de rolagem salva
        var savedNavScroll = sessionStorage.getItem('erp_sidebar_nav_scroll');
        if (savedNavScroll !== null) {
            nav.scrollTop = parseInt(savedNavScroll, 10);
            if (aside && sessionStorage.getItem('erp_sidebar_scroll')) {
                aside.scrollTop = parseInt(sessionStorage.getItem('erp_sidebar_scroll'), 10);
            }
        }

        // 2. Garantir que o item ativo (.active) esteja sempre visível na barra de rolagem
        var activeItem = nav.querySelector('.nav-item.active, .nav-subitem.active');
        if (activeItem) {
            var rect = activeItem.getBoundingClientRect();
            var navRect = nav.getBoundingClientRect();
            if (rect.top < navRect.top || rect.bottom > navRect.bottom) {
                activeItem.scrollIntoView({ block: 'nearest', inline: 'nearest', behavior: 'instant' });
            }
        }

        // 3. Salvar posição ao rolar ou clicar
        var savePos = function() {
            try {
                if (nav) sessionStorage.setItem('erp_sidebar_nav_scroll', nav.scrollTop);
                if (aside) sessionStorage.setItem('erp_sidebar_scroll', aside.scrollTop);
            } catch (err) {}
        };

        var scrollTimer;
        nav.addEventListener('scroll', function() {
            clearTimeout(scrollTimer);
            scrollTimer = setTimeout(savePos, 60);
        }, { passive: true });

        if (aside) {
            aside.addEventListener('scroll', function() {
                clearTimeout(scrollTimer);
                scrollTimer = setTimeout(savePos, 60);
            }, { passive: true });

            // Capturar clique em links da sidebar antes da navegação
            aside.addEventListener('click', function(e) {
                if (e.target.closest('a')) {
                    savePos();
                }
            }, { capture: true });
        }

        window.addEventListener('beforeunload', savePos);

        // 4. Mecanismo de Busca Inteligente em Tempo Real no Menu (Ctrl+K / /)
        var searchInput = document.getElementById('sidebarSearch');
        var searchClear = document.getElementById('sidebarSearchClear');
        if (searchInput) {
            function filtrarMenu() {
                var term = searchInput.value.toLowerCase().trim();
                if (searchClear) searchClear.style.display = term ? 'block' : 'none';

                var subItems = Array.from(document.querySelectorAll('#sidebarNav .nav-subitem'));
                var navGroups = Array.from(document.querySelectorAll('#sidebarNav .nav-group'));
                var navDirectItems = Array.from(document.querySelectorAll('#sidebarNav > .nav-item'));

                if (!term) {
                    // Restaurar exibição e estado padrão (seção ativa do
                    // servidor, ou a seção salva): limpa os estilos inline
                    // da busca e reabre só a seção padrão e os submenus que
                    // estavam abertos no carregamento.
                    document.querySelectorAll('#sidebarNav .nav-item, #sidebarNav .nav-subitem, #sidebarNav .nav-group, #sidebarNav .nav-section').forEach(function(el) {
                        el.style.display = '';
                    });
                    // Estado padrão atual: a seção ativa do servidor vence;
                    // sem ela (ex.: Dashboard), a seção salva neste momento.
                    var savedNow = null;
                    try { savedNow = localStorage.getItem(LS_SECTION_KEY); } catch (err) {}
                    sections.forEach(function(s) {
                        var shouldOpen = serverOpenSection ? s === serverOpenSection : (savedNow !== null && s.dataset.section === savedNow);
                        setSectionOpen(s, shouldOpen);
                    });
                    document.querySelectorAll('#sidebarNav .nav-submenu').forEach(function(sm) {
                        var wasOpen = initialOpenSubmenus.has(sm);
                        sm.classList.toggle('open', wasOpen);
                        var chev = sm.parentElement.querySelector('.nav-chevron');
                        if (chev) chev.classList.toggle('rotated', wasOpen);
                    });
                    return;
                }

                // A. Filtrar subitens
                subItems.forEach(function(sub) {
                    var text = (sub.textContent || '').toLowerCase();
                    var matches = text.indexOf(term) !== -1;
                    sub.style.display = matches ? 'flex' : 'none';
                });

                // B. Filtrar grupos colapsáveis
                navGroups.forEach(function(grp) {
                    var mainItem = grp.querySelector('.nav-item');
                    var mainText = (mainItem ? (mainItem.getAttribute('data-label') || mainItem.textContent) : '').toLowerCase();
                    var hasSubMatch = Array.from(grp.querySelectorAll('.nav-subitem')).some(function(s) {
                        return s.style.display !== 'none';
                    });

                    if (mainText.indexOf(term) !== -1 || hasSubMatch) {
                        grp.style.display = 'block';
                        if (mainItem) mainItem.style.display = 'flex';
                        var submenu = grp.querySelector('.nav-submenu');
                        if (submenu) submenu.classList.add('open');
                    } else {
                        grp.style.display = 'none';
                    }
                });

                // C. Filtrar itens diretos
                navDirectItems.forEach(function(item) {
                    var label = (item.getAttribute('data-label') || item.textContent || '').toLowerCase();
                    item.style.display = label.indexOf(term) !== -1 ? 'flex' : 'none';
                });

                // D. Filtrar itens dentro de cada seção: mostrar a seção e
                // abri-la só quando houver resultado nela. Se o título da
                // seção corresponder à busca, mostrar a seção inteira.
                sections.forEach(function(sec) {
                    var header = sec.querySelector('.nav-section-header');
                    var headerText = (header ? header.textContent : '').toLowerCase();
                    if (headerText.indexOf(term) !== -1) {
                        sec.querySelectorAll('.nav-group').forEach(function(g) { g.style.display = ''; });
                        sec.querySelectorAll('.nav-submenu').forEach(function(sm) { sm.classList.add('open'); });
                        sec.querySelectorAll('.nav-item, .nav-subitem').forEach(function(item) { item.style.display = ''; });
                        sec.style.display = '';
                        setSectionOpen(sec, true);
                        return;
                    }
                    var hasMatch = false;
                    Array.from(sec.querySelectorAll('.nav-item, .nav-subitem')).forEach(function(item) {
                        if (item.classList.contains('nav-subitem')) {
                            // Subitem já filtrado em (A); respeitar o resultado.
                            if (item.style.display !== 'none') hasMatch = true;
                        } else if (item.closest('.nav-group')) {
                            // Cabeçalho de grupo interno: visibilidade decidida em (B).
                            if (item.closest('.nav-group').style.display !== 'none') hasMatch = true;
                        } else {
                            var label = (item.getAttribute('data-label') || item.textContent || '').toLowerCase();
                            var matches = label.indexOf(term) !== -1;
                            item.style.display = matches ? 'flex' : 'none';
                            if (matches) hasMatch = true;
                        }
                    });
                    sec.style.display = hasMatch ? '' : 'none';
                    setSectionOpen(sec, hasMatch);
                });
            }

            searchInput.addEventListener('input', filtrarMenu);

            if (searchClear) {
                searchClear.addEventListener('click', function() {
                    searchInput.value = '';
                    filtrarMenu();
                    searchInput.focus();
                });
            }

            document.addEventListener('keydown', function(e) {
                if (e.key === '/' && document.activeElement.tagName !== 'INPUT' && document.activeElement.tagName !== 'TEXTAREA') {
                    e.preventDefault();
                    searchInput.focus();
                    searchInput.select();
                }
                if (e.key === 'Escape' && document.activeElement === searchInput) {
                    searchInput.value = '';
                    filtrarMenu();
                    searchInput.blur();
                }
            });
        }
    } catch (e) {}
})();
</script>
