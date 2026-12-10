<?php
/**
 * MODULO: CONFIGURACOES
 * Arquivo: basicas.php - Matriz de permissões individuais por usuário e cargo
 * Acesso: exclusivo de administradores
 */

require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth.php';

verificar_sessao();
exigirAcesso('configuracoes');

// Catálogo organizado por categorias operacionais
$categoriasPermissoes = [
    'OPERACAO' => [
        'titulo' => 'Operação Naval & Técnica',
        'icone' => 'fa-solid fa-ship',
        'itens' => [
            'dashboard' => ['Dashboard', 'Visão geral e atalhos operacionais'],
            'vistorias' => ['Vistorias', 'Execução e consulta de ordens de vistoria'],
            'agendamentos' => ['Agendamentos & OS', 'Agenda e emissão de ordens de serviço'],
            'analise_planos' => ['Análise de Planos', 'Projetos navais, estabilidade e arqueação'],
            'relatorios_aprovacao' => ['Relatórios em Aprovação', 'Pareceres técnicos de vistorias pendentes'],
            'relatorio_gerar' => ['Gerar Relatório (numeração)', 'Criar e numerar o relatório técnico de vistoria; a autoria técnica permanece com o vistoriador atribuído'],
            'protocolos_documentais' => ['Protocolos Documentais', 'Dossiês, custódia e trâmite na Capitania'],
            'certificados' => ['Certificados (Módulo Geral)', 'Consulta geral e emissão de certificados navais'],
            'vencimentos_certificados' => ['Vencimentos Navais', 'Monitoramento e alerta de certificados a vencer'],
            'documentacao' => ['Documentação (Módulo Base)', 'Workspace de laudos, plantas e arquivos'],
        ]
    ],
    'DOCUMENTOS_SUB' => [
        'titulo' => 'Modelos Estatutários — Submódulos de Documentos',
        'icone' => 'fa-solid fa-file-shield',
        'itens' => [
            'doc_csn' => ['Certificados (CSN)', 'Certificados de Segurança da Navegação'],
            'doc_cnbl' => ['Certificado Nacional de Borda Livre (CNBL)', 'Linhas de carga e borda livre'],
            'doc_cnarq' => ['Certificado Nacional de Arqueação (CNARQ)', 'Certificados de arqueação oficial'],
            'doc_nar' => ['Notas de Arqueação (AM-NAR)', 'Emissão e cálculo de notas de arqueação'],
            'doc_lp' => ['Licença Provisória (LP)', 'Emissão de Licenças Provisórias'],
            'doc_lc' => ['Licenças Técnicas (LC, LA, LR, LCEC)', 'Licença de Construção, Alteração, Reclassificação e Constr. Já Construída'],
            'doc_cht' => ['Certificado de Habilitação Técnica (CHT)', 'Habilitação técnica naval'],
        ]
    ],
    'CADASTROS' => [
        'titulo' => 'Cadastros da Frota & Clientes',
        'icone' => 'fa-solid fa-folder-open',
        'itens' => [
            'embarcacoes' => ['Embarcações', 'Cadastro e dados técnicos das embarcações'],
            'clientes' => ['Clientes', 'Cadastro unificado de clientes'],
            'armadores' => ['Armadores', 'Cadastro de armadores e empresas de navegação'],
            'proprietarios' => ['Proprietários', 'Cadastro de proprietários e operadores'],
            'despachantes' => ['Despachantes', 'Cadastro de despachantes marítimos parceiros'],
        ]
    ],
    'COMERCIAL' => [
        'titulo' => 'Comercial & Financeiro',
        'icone' => 'fa-solid fa-file-invoice-dollar',
        'itens' => [
            'comercial' => ['Comercial / Propostas', 'Elaboração e envio de orçamentos e propostas'],
            'servicos' => ['Serviços & Catálogo', 'Tabelas de preços e catálogo de serviços'],
            'financeiro' => ['Financeiro', 'Lançamentos de contas a pagar e receber'],
            'emails' => ['E-mails', 'Central de disparos e histórico de mensagens'],
            'gestao_acessos_portal' => ['Gestão de Acessos ao Portal', 'Gestão administrativa de credenciais dos clientes externos'],
            'relatorios' => ['Relatórios Gerenciais', 'Consultas consolidadas e métricas do sistema'],
        ]
    ],
    'SISTEMA' => [
        'titulo' => 'Qualidade & Sistema',
        'icone' => 'fa-solid fa-sliders',
        'itens' => [
            'sgq' => ['Qualidade (SGQ)', 'Manual, RNCs, ouvidoria e auditoria ISO'],
            'usuarios' => ['Usuários & Equipe', 'Gestão de colaboradores e senhas'],
            'configuracoes' => ['Configurações Gerais (Completo)', 'Acesso total a todas as telas de configuração'],
            'responsaveis_assinatura' => ['Responsáveis por Assinatura', 'Credenciais para certificados navais'],
        ]
    ],
    'CONFIGURACOES_SUB' => [
        'titulo' => 'Configurações — Acesso Granular por Tela',
        'icone' => 'fa-solid fa-puzzle-piece',
        'itens' => [
            'configuracoes_normam202' => ['NORMAM-202 / Catálogo de Exigências', 'Consulta e gestão do catálogo de exigências normativas'],
            'configuracoes_basicas' => ['Permissões de Usuários', 'Controle de acesso e matriz de permissões'],
            'configuracoes_financeiro' => ['Config. Financeiro', 'Metas, escritórios e parâmetros financeiros'],
            'configuracoes_backup' => ['Backup & Limpeza', 'Backup do banco e limpeza de registros antigos'],
            'configuracoes_exportacoes' => ['Exportações de Documentos', 'Exportação em lote de certificados e documentos'],
        ]
    ]
];

// Lista linear de todas as permissões para validação e persistência
$permissoes = [];
foreach ($categoriasPermissoes as $cat) {
    foreach ($cat['itens'] as $chave => $dados) {
        $permissoes[$chave] = $dados;
    }
}

// Garantir que a tabela usuario_permissoes existe
try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS usuario_permissoes (
        usuario_id CHAR(36) NOT NULL,
        permissao VARCHAR(80) NOT NULL,
        permitido TINYINT(1) NOT NULL DEFAULT 0,
        atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (usuario_id, permissao),
        CONSTRAINT fk_usuario_permissoes_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
} catch (Throwable $e) {
    setMensagem('error', 'Não foi possível preparar o controle de permissões.');
    redirecionar(APP_URL . 'configuracoes');
}

// Auto-sync: garantir que novas permissões adicionadas ao catálogo existam para todos os usuários
try {
    $todosUsuarios = $pdo->query("SELECT id, cargo FROM usuarios WHERE cargo != 'ADMIN' AND excluido_em IS NULL")->fetchAll(PDO::FETCH_ASSOC);
    $todasChaves = array_keys($permissoes);
    $upsert = $pdo->prepare('INSERT IGNORE INTO usuario_permissoes (usuario_id, permissao, permitido) VALUES (:uid, :perm, :val)');
    foreach ($todosUsuarios as $usr) {
        $padrao = permissoesPadraoCargo($usr['cargo']);
        foreach ($todasChaves as $chave) {
            $upsert->execute([
                ':uid' => $usr['id'],
                ':perm' => $chave,
                ':val' => in_array($chave, $padrao, true) ? 1 : 0,
            ]);
        }
    }
} catch (Throwable $e) {
    // Silently continue — the sync is non-critical
}

// Processar formulário de atualização de permissões
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verificarCSRF($_POST['csrf_token'] ?? '')) {
        setMensagem('error', 'Token de segurança inválido.');
        redirecionar(APP_URL . 'configuracoes/basicas');
    }

    $selecionadas = $_POST['permissoes'] ?? [];

    try {
        $ids = $pdo->query("SELECT id FROM usuarios WHERE cargo != 'ADMIN' AND excluido_em IS NULL")->fetchAll(PDO::FETCH_COLUMN);
        $pdo->beginTransaction();

        $upsert = $pdo->prepare('INSERT INTO usuario_permissoes (usuario_id, permissao, permitido) 
            VALUES (:usuario_id, :permissao, :permitido) 
            ON DUPLICATE KEY UPDATE permitido = VALUES(permitido)');

        foreach ($ids as $id) {
            $permitidas = array_flip(array_filter($selecionadas[$id] ?? [], fn($chave) => isset($permissoes[$chave])));
            foreach (array_keys($permissoes) as $chave) {
                $upsert->execute([
                    ':usuario_id' => $id,
                    ':permissao'  => $chave,
                    ':permitido'  => isset($permitidas[$chave]) ? 1 : 0
                ]);
            }
        }

        // Invalida sessoes ativas dos usuarios com permissoes alteradas
        $pdo->exec("UPDATE usuarios SET versao_sessao = versao_sessao + 1 WHERE cargo != 'ADMIN' AND excluido_em IS NULL");

        $pdo->commit();
        setMensagem('success', 'Permissões de todos os funcionários atualizadas com sucesso!');
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('Erro ao salvar permissões: ' . $e->getMessage());
        setMensagem('error', 'Erro ao salvar permissões no banco de dados.');
    }

    redirecionar(APP_URL . 'configuracoes/basicas');
}

// Carregar usuários e permissões salvas
try {
    $usuarios = $pdo->query("SELECT id, nome, email, cargo, ativo FROM usuarios WHERE cargo != 'ADMIN' AND excluido_em IS NULL ORDER BY cargo, nome ASC")->fetchAll(PDO::FETCH_ASSOC);
    $linhas = $pdo->query('SELECT usuario_id, permissao, permitido FROM usuario_permissoes')->fetchAll(PDO::FETCH_ASSOC);
    
    $acessos = [];
    foreach ($linhas as $linha) {
        $acessos[$linha['usuario_id']][$linha['permissao']] = ((int)$linha['permitido'] === 1);
    }
} catch (Throwable $e) {
    $usuarios = [];
    $acessos = [];
}

$titulo_page = 'Permissões de Usuários - ERP Sistema';
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
?>

<div class="conteudo-principal">
    <!-- hscroll-D (2026-12-10): o cabeçalho do card é .card-header{display:flex} e a linha
         interna usa .flex-wrap (classe utilitária inexistente no CSS) — sem wrap real, o
         min-content da linha (~1040px) transbordava o card em 1366 e o botão
         "Selecionar Opções" era cortado pelo overflow:hidden do card. -->
    <style>
    .funcionario-header > .d-flex { flex-wrap: wrap; min-width: 0; }
    .funcionario-header > .d-flex > .d-flex { flex-wrap: wrap; min-width: 0; }
    </style>
    <div class="welcome-section" style="margin-bottom: 24px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 14px;">
        <div>
            <h1 style="margin: 0 0 6px;"><i class="fas fa-shield-halved text-accent"></i> Permissões de Acesso por Usuário</h1>
            <p style="margin: 0; color: var(--cor-texto-secundario);">
                Controle granular de acesso a módulos e telas operacionais para cada colaborador.
            </p>
        </div>
        <div style="display: flex; gap: 8px;">
            <a href="<?= APP_URL ?>configuracoes" class="btn btn-secondary">
                <i class="fas fa-arrow-left"></i> Voltar a Configurações
            </a>
            <a href="<?= APP_URL ?>usuarios/form" class="btn btn-primary">
                <i class="fas fa-user-plus"></i> Novo Funcionário
            </a>
        </div>
    </div>

    <!-- Caixa Didática de Orientações -->
    <div class="prot-helper-box info mb-4" style="background: rgba(13, 110, 253, 0.08); border-left: 4px solid #0d6efd; padding: 16px 20px; border-radius: 8px;">
        <div class="d-flex align-items-center gap-2 mb-1">
            <i class="fa-solid fa-circle-info text-primary fs-5"></i>
            <strong style="color: var(--cor-texto);">Regras de Segurança & Visibilidade do Sistema:</strong>
        </div>
        <ul style="margin: 8px 0 0; padding-left: 20px; font-size: 0.9rem; color: var(--cor-texto-secundario); line-height: 1.6;">
            <li><strong>Ocultação Real do Menu:</strong> Se um módulo estiver desmarcado, ele <em>não aparecerá</em> na barra lateral nem em qualquer atalho do funcionário.</li>
            <li><strong>Bloqueio Rígido por URL:</strong> Tentativas de acesso direto pela barra de endereços (ex.: digitar <code>/financeiro</code> ou <code>/sgq</code>) serão bloqueadas com redirecionamento e aviso de segurança.</li>
            <li><strong>Administradores:</strong> Possuem acesso total irrestrito a todos os módulos e não são listados nesta tela.</li>
            <li><strong>Agilidade em 1 Clique:</strong> Utilize o botão <code>⚡ Padrão [Cargo]</code> para preencher instantaneamente a dotação recomendada para aquela função.</li>
        </ul>
    </div>

    <!-- Filtro e Seletor de Colaboradores -->
    <div class="card mb-4" style="background: var(--bg-surface, #071f1b); border: 1px solid var(--border, rgba(255,255,255,0.1));">
        <div class="card-body" style="padding: 16px 20px;">
            <div class="row align-items-center g-3">
                <div class="col-md-5">
                    <label style="font-size: 0.82rem; color: var(--cor-texto-secundario); margin-bottom: 4px; display: block; font-weight: 600;">
                        <i class="fa-solid fa-user-gear text-accent"></i> Selecionar Funcionário para Editar:
                    </label>
                    <select id="select-colaborador" class="form-select" onchange="selecionarEExpandirColaborador(this.value)" style="background: rgba(255,255,255,0.05); color: var(--cor-texto); border: 1px solid var(--border, rgba(255,255,255,0.15));">
                        <option value="">-- Clique aqui para escolher um funcionário --</option>
                        <?php foreach ($usuarios as $u): ?>
                            <option value="<?= h($u['id']) ?>"><?= h($u['nome']) ?> (<?= h($u['cargo']) ?>) - <?= h($u['email']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4">
                    <label style="font-size: 0.82rem; color: var(--cor-texto-secundario); margin-bottom: 4px; display: block; font-weight: 600;">
                        <i class="fa-solid fa-magnifying-glass"></i> Filtrar por Nome, E-mail ou Cargo:
                    </label>
                    <div style="position: relative;">
                        <i class="fa-solid fa-magnifying-glass" style="position: absolute; left: 14px; top: 12px; color: var(--cor-texto-secundario);"></i>
                        <input type="text" id="filtro-colaborador" class="form-control" style="padding-left: 40px;" placeholder="Digite para filtrar..." onkeyup="filtrarFuncionarios(this.value)">
                    </div>
                </div>
                <div class="col-md-3 text-md-end pt-md-3">
                    <div class="btn-group btn-group-sm" role="group">
                        <button type="button" class="btn btn-outline-secondary" onclick="expandirTodos(true)" title="Expandir todos os funcionários">
                            <i class="fa-solid fa-folder-open"></i> Abrir Todos
                        </button>
                        <button type="button" class="btn btn-outline-secondary" onclick="expandirTodos(false)" title="Recolher todos os funcionários">
                            <i class="fa-solid fa-folder"></i> Recolher
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <form method="post" action="<?= APP_URL ?>configuracoes/basicas" id="form-permissoes">
        <input type="hidden" name="csrf_token" value="<?= h(gerarCSRF()) ?>">

        <?php if (!$usuarios): ?>
            <div class="card p-5 text-center text-muted">
                <i class="fa-solid fa-users-slash fa-3x mb-3 opacity-25"></i>
                <h4>Nenhum usuário operacional encontrado</h4>
                <p>Todos os usuários cadastrados atualmente são Administradores ou estão inativos.</p>
            </div>
        <?php endif; ?>

        <?php foreach ($usuarios as $usuario): ?>
            <?php
            $uId = $usuario['id'];
            $uCargo = $usuario['cargo'];
            $uAcessos = $acessos[$uId] ?? [];
            
            // Se o usuário ainda não tiver nenhuma linha na tabela, inicializa com o padrão recomendado
            if (empty($uAcessos)) {
                $padrao = permissoesPadraoCargo($uCargo);
                foreach ($padrao as $modPadrao) {
                    $uAcessos[$modPadrao] = true;
                }
            }

            $totalLiberados = count(array_filter($uAcessos));
            $buscaString = strtolower($usuario['nome'] . ' ' . $usuario['email'] . ' ' . $uCargo);
            ?>

            <section class="card mb-3 funcionario-card" id="card-<?= h($uId) ?>" data-busca="<?= h($buscaString) ?>" style="border: 1px solid var(--border, rgba(255,255,255,0.1)); border-radius: 12px; overflow: hidden; transition: border-color 0.2s, box-shadow 0.2s;">
                <!-- Cabeçalho do Colaborador (Clicável para expandir/recolher) -->
                <div class="card-header funcionario-header" onclick="toggleFuncionario('<?= h($uId) ?>', event)" style="background: rgba(255,255,255,0.03); padding: 14px 20px; cursor: pointer; border-bottom: 1px solid var(--border, rgba(255,255,255,0.08)); user-select: none;">
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-3">
                        <div class="d-flex align-items-center gap-3">
                            <div style="width: 42px; height: 42px; border-radius: 50%; background: rgba(86,224,173,0.15); color: var(--cor-destaque, #56e0ad); display: flex; align-items: center; justify-content: center; font-size: 1.1rem; font-weight: bold;">
                                <?= strtoupper(substr($usuario['nome'], 0, 1)) ?>
                            </div>
                            <div>
                                <h3 style="margin: 0; font-size: 1.1rem; color: var(--cor-texto); display: flex; align-items: center; gap: 8px;">
                                    <?= h($usuario['nome']) ?>
                                    <span class="badge" style="background: rgba(255,255,255,0.1); color: var(--cor-texto); font-weight: 600; font-size: 0.78rem;">
                                        <?= h($uCargo) ?>
                                    </span>
                                    <?php if (!$usuario['ativo']): ?>
                                        <span class="badge bg-danger" style="font-size: 0.72rem;">Inativo</span>
                                    <?php endif; ?>
                                </h3>
                                <small style="color: var(--cor-texto-secundario);"><?= h($usuario['email']) ?></small>
                            </div>
                        </div>

                        <!-- Ações Rápidas e Botão Selecionar -->
                        <div class="d-flex align-items-center gap-2 flex-wrap" onclick="event.stopPropagation()">
                            <span class="badge" id="count-<?= h($uId) ?>" style="background: rgba(86,224,173,0.15); color: var(--cor-destaque, #56e0ad); padding: 6px 12px; font-size: 0.85rem; border-radius: 6px;">
                                <?= $totalLiberados ?> liberados
                            </span>

                            <button type="button" class="btn btn-sm btn-outline-info" onclick="aplicarPadraoCargo('<?= h($uId) ?>', '<?= h($uCargo) ?>')" title="Aplica a configuração padrão recomendada para o cargo <?= h($uCargo) ?>">
                                <i class="fa-solid fa-bolt"></i> Padrão <?= h($uCargo) ?>
                            </button>

                            <button type="button" class="btn btn-sm btn-secondary" onclick="marcarTodos('<?= h($uId) ?>', true)" title="Marcar todos os módulos">
                                <i class="fa-solid fa-check-double"></i> Todos
                            </button>

                            <button type="button" class="btn btn-sm btn-secondary" onclick="marcarTodos('<?= h($uId) ?>', false)" title="Desmarcar todos os módulos">
                                <i class="fa-solid fa-xmark"></i> Limpar
                            </button>

                            <button type="button" class="btn btn-sm btn-primary ms-1" onclick="toggleFuncionario('<?= h($uId) ?>', event)" style="min-width: 150px; font-weight: 600;">
                                <span id="lbl-toggle-<?= h($uId) ?>"><i class="fa-solid fa-chevron-down me-1"></i> Selecionar Opções</span>
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Corpo de Permissões Agrupadas por Categoria (Oculto por padrão) -->
                <div class="card-body funcionario-body" id="body-<?= h($uId) ?>" style="padding: 20px; display: none;">
                    <div class="row g-4">
                        <?php foreach ($categoriasPermissoes as $catKey => $cat): ?>
                            <div class="col-lg-6">
                                <div style="background: rgba(255,255,255,0.015); border: 1px solid var(--border, rgba(255,255,255,0.06)); border-radius: 8px; padding: 14px;">
                                    <div class="d-flex align-items-center gap-2 mb-3 pb-2" style="border-bottom: 1px solid var(--border, rgba(255,255,255,0.06));">
                                        <i class="<?= h($cat['icone']) ?>" style="color: var(--cor-destaque, #56e0ad);"></i>
                                        <strong style="color: var(--cor-texto); font-size: 0.95rem;"><?= h($cat['titulo']) ?></strong>
                                    </div>

                                    <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(210px, 1fr)); gap: 8px;">
                                        <?php foreach ($cat['itens'] as $modChave => [$modNome, $modDesc]): ?>
                                            <?php $isMarcado = !empty($uAcessos[$modChave]); ?>
                                            <label class="prot-perm-label" style="display: flex; gap: 8px; padding: 8px 10px; border: 1px solid var(--border, rgba(255,255,255,0.08)); border-radius: 6px; cursor: pointer; align-items: flex-start; background: rgba(255,255,255,0.01); transition: background .15s;">
                                                <input type="checkbox" 
                                                       name="permissoes[<?= h($uId) ?>][]" 
                                                       value="<?= h($modChave) ?>" 
                                                       data-user="<?= h($uId) ?>"
                                                       <?= $isMarcado ? 'checked' : '' ?> 
                                                       onchange="atualizarContador('<?= h($uId) ?>')"
                                                       style="margin-top: 3px; transform: scale(1.1); cursor: pointer;">
                                                <span style="line-height: 1.3;">
                                                    <strong style="font-size: 0.88rem; color: var(--cor-texto);"><?= h($modNome) ?></strong>
                                                    <small style="display: block; color: var(--cor-texto-secundario); font-size: 0.74rem; margin-top: 2px;"><?= h($modDesc) ?></small>
                                                </span>
                                            </label>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </section>
        <?php endforeach; ?>

        <?php if ($usuarios): ?>
            <!-- Barra de Ações Fixa no Rodapé -->
            <div class="card p-3" style="position: sticky; bottom: 15px; z-index: 100; box-shadow: 0 10px 30px rgba(0,0,0,0.5); border: 1px solid var(--cor-destaque, #56e0ad); background: var(--bg-surface, #071f1b);">
                <div class="d-flex justify-content-between align-items-center flex-wrap gap-3">
                    <div>
                        <strong style="color: var(--cor-texto);"><i class="fa-solid fa-circle-check text-accent"></i> Salvar Matriz de Permissões</strong>
                        <div class="text-secondary small">As configurações passam a valer imediatamente para os funcionários ao navegar ou logar.</div>
                    </div>
                    <div class="d-flex gap-2">
                        <button class="btn btn-secondary" type="reset">
                            <i class="fa-solid fa-rotate-left"></i> Desfazer Alterações
                        </button>
                        <button class="btn btn-primary btn-lg" type="submit" style="min-width: 200px;">
                            <i class="fas fa-save"></i> Gravar Permissões
                        </button>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </form>
</div>

<script>
const padroesCargos = {
    'VISTORIADOR': [
        'dashboard', 'vistorias', 'agendamentos', 'embarcacoes', 'clientes', 'documentacao',
        'doc_csn', 'doc_cnbl', 'doc_cnarq', 'doc_nar', 'doc_lp', 'doc_lc', 'doc_cht',
        'configuracoes_normam202', 'vencimentos_certificados'
    ],
    'ANALISTA': [
        'dashboard', 'analise_planos', 'doc_nar', 'doc_lp', 'doc_lc', 'configuracoes_normam202'
    ],
    'VENDEDOR': [
        'dashboard', 'comercial', 'servicos', 'embarcacoes', 'clientes', 'armadores', 'proprietarios', 'despachantes', 'agendamentos', 'emails', 'vencimentos_certificados'
    ],
    'ADMIN': [
        'dashboard', 'vistorias', 'agendamentos', 'analise_planos', 'relatorios_aprovacao',
        'protocolos_documentais', 'certificados', 'vencimentos_certificados', 'documentacao',
        'doc_csn', 'doc_cnbl', 'doc_cnarq', 'doc_nar', 'doc_lp', 'doc_lc', 'doc_cht',
        'embarcacoes', 'clientes', 'armadores', 'proprietarios', 'despachantes',
        'comercial', 'servicos', 'financeiro', 'emails',
        'portal_clientes', 'gestao_acessos_portal', 'relatorios', 'sgq', 'usuarios', 'configuracoes', 'responsaveis_assinatura',
        'configuracoes_normam202', 'configuracoes_basicas', 'configuracoes_financeiro', 'configuracoes_backup', 'configuracoes_exportacoes'
    ]
};

function toggleFuncionario(usuarioId, event) {
    if (event) {
        event.stopPropagation();
    }
    const body = document.getElementById('body-' + usuarioId);
    const card = document.getElementById('card-' + usuarioId);
    const lbl = document.getElementById('lbl-toggle-' + usuarioId);

    if (!body) return;

    const estaAberto = body.style.display !== 'none';

    if (estaAberto) {
        body.style.display = 'none';
        if (card) {
            card.style.borderColor = 'var(--border, rgba(255,255,255,0.1))';
            card.style.boxShadow = 'none';
        }
        if (lbl) {
            lbl.innerHTML = '<i class="fa-solid fa-chevron-down me-1"></i> Selecionar Opções';
        }
    } else {
        body.style.display = 'block';
        if (card) {
            card.style.borderColor = 'var(--cor-destaque, #56e0ad)';
            card.style.boxShadow = '0 6px 20px rgba(86,224,173,0.12)';
        }
        if (lbl) {
            lbl.innerHTML = '<i class="fa-solid fa-chevron-up me-1"></i> Ocultar Opções';
        }
        // Atualizar o select do topo se diferente
        const sel = document.getElementById('select-colaborador');
        if (sel && sel.value !== usuarioId) {
            sel.value = usuarioId;
        }
    }
}

function selecionarEExpandirColaborador(usuarioId) {
    if (!usuarioId) return;
    // Recolher todos primeiro para manter limpo
    expandirTodos(false);
    // Expandir o selecionado
    toggleFuncionario(usuarioId);
    // Rolar suavemente até o elemento
    const card = document.getElementById('card-' + usuarioId);
    if (card) {
        card.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }
}

function expandirTodos(expandir) {
    document.querySelectorAll('.funcionario-card').forEach(card => {
        const id = card.id.replace('card-', '');
        const body = document.getElementById('body-' + id);
        if (body) {
            if (expandir) {
                if (body.style.display === 'none') toggleFuncionario(id);
            } else {
                if (body.style.display !== 'none') toggleFuncionario(id);
            }
        }
    });
}

function aplicarPadraoCargo(usuarioId, cargo) {
    const padrao = padroesCargos[cargo] || ['dashboard'];
    const checkboxes = document.querySelectorAll('input[data-user="' + usuarioId + '"]');
    checkboxes.forEach(cb => {
        cb.checked = padrao.includes(cb.value);
    });
    atualizarContador(usuarioId);
}

function marcarTodos(usuarioId, marcar) {
    const checkboxes = document.querySelectorAll('input[data-user="' + usuarioId + '"]');
    checkboxes.forEach(cb => {
        cb.checked = marcar;
    });
    atualizarContador(usuarioId);
}

function atualizarContador(usuarioId) {
    const marcados = document.querySelectorAll('input[data-user="' + usuarioId + '"]:checked').length;
    const badge = document.getElementById('count-' + usuarioId);
    if (badge) {
        badge.textContent = marcados + ' liberados';
    }
}

function filtrarFuncionarios(termo) {
    termo = (termo || '').toLowerCase().trim();
    document.querySelectorAll('.funcionario-card').forEach(card => {
        const busca = card.getAttribute('data-busca') || '';
        const id = card.id.replace('card-', '');
        if (!termo) {
            card.style.display = '';
        } else if (busca.includes(termo)) {
            card.style.display = '';
            // Auto expandir se houver busca ativa
            const body = document.getElementById('body-' + id);
            if (body && body.style.display === 'none') {
                toggleFuncionario(id);
            }
        } else {
            card.style.display = 'none';
        }
    });
}
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
