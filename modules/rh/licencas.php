<?php
/**
 * MÓDULO: RH / EQUIPE — Licenças e Documentos Profissionais
 */
require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/financeiro_escritorios.php';
require_once __DIR__ . '/../../includes/rh_licencas.php';

verificar_sessao();
rhLicencaGarantirTabela($pdo);

$usuarioId = (string)($_SESSION['usuario_id'] ?? '');
$cargo = getCargo();
$isAdminOuSec = in_array($cargo, ['ADMIN', 'SECRETARIA'], true);
// Gerenciar = criar/editar/renovar/configurar (matriz módulo/ação). Ver = próprias licenças.
$podeGerenciarTodos = $isAdminOuSec || podeExecutar('rh_licencas', 'gerenciar');

if (!podeAcessar('rh_licencas')) {
    setMensagem('error', 'Acesso negado às licenças profissionais.');
    redirecionar(APP_URL . 'dashboard');
}

$diasAlerta = rhLicencaDiasAlerta($pdo);
$politicaVencida = rhLicencaPoliticaVencida($pdo);
$filtroSituacao = trim((string)($_GET['situacao'] ?? 'todos'));
$filtroUsuario = $podeGerenciarTodos ? trim((string)($_GET['usuario_id'] ?? '')) : $usuarioId;
$busca = trim((string)($_GET['busca'] ?? ''));
// Segmentação por unidade (escritorios, tabela configurável — nunca lista fixa):
// ADMIN/SECRETARIA veem todas; gestor não-admin só vê funcionários das suas unidades.
$escritoriosFiltro = $isAdminOuSec ? financeiroEscritorios($pdo) : financeiroEscritoriosUsuario($pdo);
$meusEscritoriosIds = array_column($escritoriosFiltro, 'id');
$filtroEscritorio = ($podeGerenciarTodos && !$isAdminOuSec) || $isAdminOuSec ? trim((string)($_GET['escritorio_id'] ?? '')) : '';
if ($filtroEscritorio !== '' && !in_array($filtroEscritorio, array_column(financeiroEscritorios($pdo, false), 'id'), true)) $filtroEscritorio = '';
if ($filtroEscritorio !== '' && !$isAdminOuSec && !in_array($filtroEscritorio, $meusEscritoriosIds, true)) $filtroEscritorio = '';

$usuariosLista = [];
if ($podeGerenciarTodos) {
    $sqlU = "SELECT id, nome, cargo FROM usuarios WHERE excluido_em IS NULL AND ativo = 1";
    $paramsU = [];
    if (!$isAdminOuSec && $meusEscritoriosIds) {
        $phU = implode(',', array_fill(0, count($meusEscritoriosIds), '?'));
        $sqlU .= " AND (escritorio_id IN ($phU) OR EXISTS (SELECT 1 FROM usuario_escritorios ue WHERE ue.usuario_id = usuarios.id AND ue.escritorio_id IN ($phU)))";
        $paramsU = array_merge($meusEscritoriosIds, $meusEscritoriosIds);
    } elseif (!$isAdminOuSec) {
        $sqlU .= ' AND 1 = 0';
    }
    $sqlU .= ' ORDER BY nome ASC';
    $stmtU = $pdo->prepare($sqlU);
    $stmtU->execute($paramsU);
    $usuariosLista = $stmtU->fetchAll(PDO::FETCH_ASSOC);
}

$sql = "SELECT l.*, u.nome AS usuario_nome, u.cargo AS usuario_cargo, u.email AS usuario_email, (SELECT e.nome FROM escritorios e WHERE e.id = u.escritorio_id LIMIT 1) AS usuario_escritorio
        FROM rh_licencas l
        INNER JOIN usuarios u ON u.id = l.usuario_id AND u.excluido_em IS NULL";
$params = [];
$where = [];
if (!$podeGerenciarTodos) {
    $where[] = "l.usuario_id = :uid_fixo";
    $params[':uid_fixo'] = $usuarioId;
} elseif ($filtroUsuario !== '') {
    $where[] = "l.usuario_id = :uid";
    $params[':uid'] = $filtroUsuario;
}
if ($podeGerenciarTodos && !$isAdminOuSec) {
    if ($meusEscritoriosIds) {
        $phE = [];
        foreach ($meusEscritoriosIds as $iEsc => $eidEsc) { $phE[] = ':meu_esc' . $iEsc; $params[':meu_esc' . $iEsc] = $eidEsc; }
        $inE = implode(',', $phE);
        $where[] = "(u.escritorio_id IN ($inE) OR EXISTS (SELECT 1 FROM usuario_escritorios ue WHERE ue.usuario_id = u.id AND ue.escritorio_id IN ($inE)))";
    } else {
        $where[] = '1 = 0';
    }
}
if ($filtroEscritorio !== '') {
    $where[] = "(u.escritorio_id = :esc OR EXISTS (SELECT 1 FROM usuario_escritorios ue WHERE ue.usuario_id = u.id AND ue.escritorio_id = :esc))";
    $params[':esc'] = $filtroEscritorio;
}
if ($busca !== '') {
    $where[] = "(u.nome LIKE :busca OR l.tipo_documento LIKE :busca OR l.identificacao LIKE :busca OR l.orgao_emissor LIKE :busca)";
    $params[':busca'] = '%' . $busca . '%';
}
if ($where) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= ' ORDER BY CASE WHEN l.irregular = 1 THEN 0 WHEN l.data_validade IS NULL THEN 3 ELSE 1 END, l.data_validade ASC, u.nome ASC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$todasLicencas = $stmt->fetchAll(PDO::FETCH_ASSOC);

$kpis = ['todos' => 0, 'VENCIDO' => 0, 'PROXIMO_VENCIMENTO' => 0, 'IRREGULAR' => 0, 'VALIDO' => 0];
$licencasFiltradas = [];
foreach ($todasLicencas as $lic) {
    $sit = rhLicencaSituacao($lic, $diasAlerta);
    $lic['_situacao'] = $sit;
    $kpis['todos']++;
    $kpis[$sit['codigo']] = ($kpis[$sit['codigo']] ?? 0) + 1;
    if ($filtroSituacao === 'todos' || $filtroSituacao === $sit['codigo']) {
        $licencasFiltradas[] = $lic;
    }
}

$historicoPorLicenca = [];
if (!empty($licencasFiltradas)) {
    $idsLic = array_column($licencasFiltradas, 'id');
    $ph = implode(',', array_fill(0, count($idsLic), '?'));
    $stmtH = $pdo->prepare("SELECT h.*, u.nome AS executor_nome
                            FROM rh_licencas_historico h
                            LEFT JOIN usuarios u ON u.id = h.executado_por
                            WHERE h.licenca_id IN ($ph)
                            ORDER BY h.criado_em DESC");
    $stmtH->execute($idsLic);
    foreach ($stmtH->fetchAll(PDO::FETCH_ASSOC) as $hr) {
        $historicoPorLicenca[$hr['licenca_id']][] = $hr;
    }
}

$csrf = gerarCSRF();
$titulo_page = 'Licenças Profissionais - RH / Equipe';
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
?>

<div class="conteudo-principal">
    <div class="welcome-section" style="margin-bottom: 18px;">
        <div style="display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap;width:100%;">
            <div>
                <h1><i class="fa-solid fa-id-badge"></i> Licenças & Documentos Profissionais</h1>
                <p style="margin:4px 0 0;color:#475569;">Controle de validade, renovações e comprovações técnicas da equipe (Vistoriadores, Analistas e Responsáveis).</p>
            </div>
            <?php if ($podeGerenciarTodos): ?>
            <div style="display:flex;gap:10px;flex-wrap:wrap;">
                <button type="button" class="btn btn-primary" onclick="abrirModalNovaLicenca()">
                    <i class="fa-solid fa-plus"></i> Nova Licença / Documento
                </button>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- KPIs com Filtragem Instantânea -->
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(175px,1fr));gap:12px;margin-bottom:18px;">
        <?php
        $cardsKpi = [
            ['cod' => 'todos', 'titulo' => 'Total Registrado', 'valor' => $kpis['todos'], 'cor' => '#0f172a', 'bg' => '#ffffff', 'borda' => '#cbd5e1'],
            ['cod' => 'VENCIDO', 'titulo' => 'Vencidos', 'valor' => $kpis['VENCIDO'], 'cor' => '#991b1b', 'bg' => '#fef2f2', 'borda' => '#fecaca'],
            ['cod' => 'PROXIMO_VENCIMENTO', 'titulo' => 'Próx. Vencimento (' . $diasAlerta . 'd)', 'valor' => $kpis['PROXIMO_VENCIMENTO'], 'cor' => '#92400e', 'bg' => '#fffbeb', 'borda' => '#fde68a'],
            ['cod' => 'IRREGULAR', 'titulo' => 'Irregulares', 'valor' => $kpis['IRREGULAR'], 'cor' => '#991b1b', 'bg' => '#fff1f2', 'borda' => '#fecdd3'],
            ['cod' => 'VALIDO', 'titulo' => 'Válidos / Regulares', 'valor' => $kpis['VALIDO'], 'cor' => '#166534', 'bg' => '#f0fdf4', 'borda' => '#bbf7d0'],
        ];
        foreach ($cardsKpi as $ck):
            $ativo = ($filtroSituacao === $ck['cod']);
            $urlCard = APP_URL . 'rh/licencas?situacao=' . urlencode($ck['cod'])
                . ($filtroUsuario !== '' && $podeGerenciarTodos ? '&usuario_id=' . urlencode($filtroUsuario) : '')
                . ($filtroEscritorio !== '' ? '&escritorio_id=' . urlencode($filtroEscritorio) : '')
                . ($busca !== '' ? '&busca=' . urlencode($busca) : '');
        ?>
        <a href="<?= h($urlCard) ?>" style="text-decoration:none;background:<?= $ck['bg'] ?>;border:<?= $ativo ? '2px' : '1px' ?> solid <?= $ativo ? '#0f766e' : $ck['borda'] ?>;border-radius:12px;padding:14px 16px;display:block;box-shadow:0 1px 2px rgba(15,23,42,.04);">
            <div style="font-size:.78rem;font-weight:700;color:#475569;text-transform:uppercase;letter-spacing:.03em;"><?= h($ck['titulo']) ?></div>
            <div style="font-size:1.6rem;font-weight:800;color:<?= $ck['cor'] ?>;margin-top:4px;"><?= (int)$ck['valor'] ?></div>
        </a>
        <?php endforeach; ?>
    </div>

    <?php if ($podeGerenciarTodos): ?>
    <!-- Configuração de Alerta e Política -->
    <div class="card" style="margin-bottom:18px;background:#ffffff;border:1px solid #e2e8f0;">
        <div class="card-body" style="padding:14px 18px;">
            <form method="POST" action="<?= APP_URL ?>rh/licencas/actions?action=salvar_config" style="display:flex;align-items:flex-end;gap:14px;flex-wrap:wrap;">
                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                <div style="min-width:190px;">
                    <label for="rh_licenca_dias_alerta" style="font-size:.82rem;font-weight:700;color:#0f172a;display:block;margin-bottom:4px;">Antecedência do alerta (dias)</label>
                    <input type="number" id="rh_licenca_dias_alerta" name="rh_licenca_dias_alerta" min="1" max="365" value="<?= (int)$diasAlerta ?>" style="width:100%;padding:7px 10px;border:1px solid #cbd5e1;border-radius:8px;">
                </div>
                <div style="min-width:260px;flex:1;">
                    <label for="rh_licenca_politica_vencida" style="font-size:.82rem;font-weight:700;color:#0f172a;display:block;margin-bottom:4px;">Política quando houver licença vencida</label>
                    <select id="rh_licenca_politica_vencida" name="rh_licenca_politica_vencida" style="width:100%;padding:7px 10px;border:1px solid #cbd5e1;border-radius:8px;">
                        <option value="ALERTAR" <?= $politicaVencida === 'ALERTAR' ? 'selected' : '' ?>>Apenas alertar no painel e na agenda (Recomendado)</option>
                        <option value="BLOQUEAR_AGENDAMENTO" <?= $politicaVencida === 'BLOQUEAR_AGENDAMENTO' ? 'selected' : '' ?>>Exibir aviso impeditivo ao selecionar em novo agendamento</option>
                    </select>
                </div>
                <button type="submit" class="btn btn-secondary btn-sm" style="height:36px;">
                    <i class="fa-solid fa-floppy-disk"></i> Salvar Regras
                </button>
            </form>
        </div>
    </div>
    <?php endif; ?>

    <!-- Filtros e Listagem -->
    <div class="card" style="background:#ffffff;border:1px solid #e2e8f0;">
        <div class="card-header" style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;">
            <h3 style="margin:0;color:#0f172a;font-size:1rem;"><i class="fa-solid fa-list"></i> Registros de Licenças</h3>
            <form method="GET" action="<?= APP_URL ?>rh/licencas" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
                <input type="hidden" name="situacao" value="<?= h($filtroSituacao) ?>">
                <?php if ($podeGerenciarTodos): ?>
                <select name="usuario_id" onchange="this.form.submit()" style="padding:7px 10px;border:1px solid #cbd5e1;border-radius:8px;font-size:.86rem;">
                    <option value="">Todos os funcionários</option>
                    <?php foreach ($usuariosLista as $uItem): ?>
                        <option value="<?= h($uItem['id']) ?>" <?= $filtroUsuario === $uItem['id'] ? 'selected' : '' ?>>
                            <?= h($uItem['nome'] . ' (' . $uItem['cargo'] . ')') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <?php endif; ?>
                <?php if ($podeGerenciarTodos): ?>
                <select name="escritorio_id" onchange="this.form.submit()" style="padding:7px 10px;border:1px solid #cbd5e1;border-radius:8px;font-size:.86rem;">
                    <option value="">Todas as unidades</option>
                    <?php foreach ($escritoriosFiltro as $eItem): ?>
                        <option value="<?= h($eItem['id']) ?>" <?= $filtroEscritorio === $eItem['id'] ? 'selected' : '' ?>>
                            <?= h($eItem['nome'] . ' — ' . $eItem['cidade'] . '/' . $eItem['uf']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <?php endif; ?>
                <input type="text" name="busca" value="<?= h($busca) ?>" placeholder="Buscar documento, nº ou órgão..." style="padding:7px 10px;border:1px solid #cbd5e1;border-radius:8px;font-size:.86rem;min-width:210px;">
                <button type="submit" class="btn btn-primary btn-sm"><i class="fa-solid fa-magnifying-glass"></i> Filtrar</button>
            </form>
        </div>
        <div class="card-body" style="padding:0;">
            <?php if (empty($licencasFiltradas)): ?>
                <div style="padding:32px;text-align:center;color:#475569;">
                    <i class="fa-regular fa-folder-open" style="font-size:2rem;margin-bottom:8px;display:block;color:#64748b;"></i>
                    Nenhuma licença encontrada para os filtros selecionados.
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table" style="margin:0;width:100%;">
                        <thead>
                            <tr style="background:#f8fafc;color:#0f172a;">
                                <th>Funcionário</th>
                                <th>Documento / Tipo</th>
                                <th>Identificação / Órgão</th>
                                <th>Emissão / Validade</th>
                                <th>Situação</th>
                                <th>Comprovante</th>
                                <th style="text-align:right;">Ações</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($licencasFiltradas as $lic): $sit = $lic['_situacao']; $histList = $historicoPorLicenca[$lic['id']] ?? []; ?>
                            <tr>
                                <td>
                                    <strong style="color:#0f172a;"><?= h($lic['usuario_nome']) ?></strong>
                                    <div style="font-size:.78rem;color:#475569;"><?= h($lic['usuario_cargo']) ?></div>
                                    <div style="font-size:.78rem;color:#475569;"><?= h($lic['usuario_escritorio'] ?: 'Unidade não informada') ?></div>
                                </td>
                                <td>
                                    <strong style="color:#0f172a;"><?= h($lic['tipo_documento']) ?></strong>
                                    <?php if (!empty($lic['observacoes'])): ?>
                                        <div style="font-size:.78rem;color:#475569;"><?= h($lic['observacoes']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div style="color:#0f172a;font-weight:600;"><?= h($lic['identificacao'] ?: '—') ?></div>
                                    <div style="font-size:.78rem;color:#475569;"><?= h($lic['orgao_emissor'] ?: 'Órgão não informado') ?></div>
                                </td>
                                <td style="font-size:.85rem;color:#1e293b;">
                                    <div>Emissão: <?= !empty($lic['data_emissao']) ? date('d/m/Y', strtotime($lic['data_emissao'])) : '—' ?></div>
                                    <div>Validade: <strong><?= !empty($lic['data_validade']) ? date('d/m/Y', strtotime($lic['data_validade'])) : 'Indeterminada' ?></strong></div>
                                </td>
                                <td>
                                    <span style="display:inline-flex;align-items:center;gap:5px;padding:4px 10px;border-radius:999px;font-size:.78rem;font-weight:700;background:<?= $sit['badge_bg'] ?>;color:<?= $sit['badge_color'] ?>;">
                                        <i class="fa-solid <?= $sit['icon'] ?>"></i> <?= h($sit['label']) ?>
                                    </span>
                                </td>
                                <td style="font-size:.84rem;">
                                    <?php if (!empty($lic['arquivo_path'])): ?>
                                        <a href="<?= APP_URL ?>rh/licencas/arquivo?id=<?= urlencode($lic['id']) ?>" target="_blank" class="btn btn-sm btn-outline-primary">
                                            <i class="fa-solid fa-file-arrow-down"></i> Anexo
                                        </a>
                                    <?php endif; ?>
                                    <?php if (!empty($lic['link_comprobatorio'])): ?>
                                        <a href="<?= h($lic['link_comprobatorio']) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-outline-secondary">
                                            <i class="fa-solid fa-arrow-up-right-from-square"></i> Link
                                        </a>
                                    <?php endif; ?>
                                    <?php if (empty($lic['arquivo_path']) && empty($lic['link_comprobatorio'])): ?>
                                        <span style="color:#64748b;">Sem anexo</span>
                                    <?php endif; ?>
                                </td>
                                <td style="text-align:right;white-space:nowrap;">
                                    <?php if (!empty($histList)): ?>
                                        <button type="button" class="btn btn-sm btn-outline-secondary" onclick='abrirHistoricoLicenca(<?= json_encode($histList, JSON_HEX_APOS | JSON_HEX_QUOT) ?>, <?= json_encode($lic["tipo_documento"], JSON_HEX_APOS | JSON_HEX_QUOT) ?>)' title="Histórico de renovações">
                                            <i class="fa-solid fa-clock-rotate-left"></i> (<?= count($histList) ?>)
                                        </button>
                                    <?php endif; ?>
                                    <?php if ($podeGerenciarTodos): ?>
                                        <button type="button" class="btn btn-sm btn-success" onclick='abrirModalRenovarLicenca(<?= json_encode([
                                            "id" => $lic["id"],
                                            "usuario_id" => $lic["usuario_id"],
                                            "usuario_nome" => $lic["usuario_nome"],
                                            "tipo_documento" => $lic["tipo_documento"],
                                            "identificacao" => $lic["identificacao"],
                                            "orgao_emissor" => $lic["orgao_emissor"],
                                            "data_emissao" => $lic["data_emissao"],
                                            "data_validade" => $lic["data_validade"],
                                            "link_comprobatorio" => $lic["link_comprobatorio"],
                                            "observacoes" => $lic["observacoes"],
                                            "irregular" => (int)$lic["irregular"],
                                        ], JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'>
                                            <i class="fa-solid fa-rotate"></i> Renovar / Editar
                                        </button>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php if ($podeGerenciarTodos): ?>
<!-- Modal Cadastro / Renovação -->
<div id="modalLicencaRh" style="display:none;position:fixed;inset:0;background:rgba(15,23,42,.55);z-index:1060;align-items:center;justify-content:center;padding:16px;">
    <div style="background:#ffffff;color:#0f172a;border-radius:14px;max-width:640px;width:100%;max-height:92vh;overflow:auto;box-shadow:0 20px 50px rgba(0,0,0,.25);">
        <div style="padding:16px 20px;border-bottom:1px solid #e2e8f0;display:flex;justify-content:space-between;align-items:center;">
            <h3 id="modalLicencaTitulo" style="margin:0;color:#0f172a;font-size:1.05rem;">Nova Licença Profissional</h3>
            <button type="button" onclick="fecharModalLicenca()" style="background:none;border:none;font-size:1.25rem;cursor:pointer;color:#475569;">&times;</button>
        </div>
        <form method="POST" enctype="multipart/form-data" action="<?= APP_URL ?>rh/licencas/actions?action=salvar" style="padding:18px 20px;">
            <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
            <input type="hidden" name="id" id="lic_id" value="">
            <input type="hidden" name="modo_acao" id="lic_modo_acao" value="CRIACAO">

            <div class="form-group" style="margin-bottom:12px;">
                <label for="lic_usuario_id" style="font-weight:700;color:#0f172a;">Funcionário titular *</label>
                <select id="lic_usuario_id" name="usuario_id" required style="width:100%;padding:8px 10px;border:1px solid #cbd5e1;border-radius:8px;">
                    <option value="">Selecione...</option>
                    <?php foreach ($usuariosLista as $uItem): ?>
                        <option value="<?= h($uItem['id']) ?>"><?= h($uItem['nome'] . ' (' . $uItem['cargo'] . ')') ?></option>
                    <?php endforeach; ?>
                </select>
                <small class="text-muted">Selecione o vistoriador, analista ou colaborador titular do documento.</small>
            </div>

            <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-bottom:12px;">
                <div class="form-group">
                    <label for="lic_tipo_documento" style="font-weight:700;color:#0f172a;">Tipo do documento *</label>
                    <input type="text" id="lic_tipo_documento" name="tipo_documento" required list="listaTiposLicenca" placeholder="Ex: Credencial Marinha (DPC)" style="width:100%;padding:8px 10px;border:1px solid #cbd5e1;border-radius:8px;">
                    <datalist id="listaTiposLicenca">
                        <option value="Credencial Marinha (DPC)">
                        <option value="Registro CREA">
                        <option value="Registro CFT">
                        <option value="Certificado NR / Treinamento">
                        <option value="ASO / Atestado de Saúde">
                    </datalist>
                </div>
                <div class="form-group">
                    <label for="lic_identificacao" style="font-weight:700;color:#0f172a;">Número / Identificação</label>
                    <input type="text" id="lic_identificacao" name="identificacao" placeholder="Ex: DPC/CP-2026/045" style="width:100%;padding:8px 10px;border:1px solid #cbd5e1;border-radius:8px;">
                </div>
            </div>

            <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:12px;margin-bottom:12px;">
                <div class="form-group">
                    <label for="lic_orgao_emissor" style="font-weight:700;color:#0f172a;">Órgão emissor</label>
                    <input type="text" id="lic_orgao_emissor" name="orgao_emissor" placeholder="Ex: DPC / CREA-PA" style="width:100%;padding:8px 10px;border:1px solid #cbd5e1;border-radius:8px;">
                </div>
                <div class="form-group">
                    <label for="lic_data_emissao" style="font-weight:700;color:#0f172a;">Data de emissão</label>
                    <input type="date" id="lic_data_emissao" name="data_emissao" style="width:100%;padding:8px 10px;border:1px solid #cbd5e1;border-radius:8px;">
                </div>
                <div class="form-group">
                    <label for="lic_data_validade" style="font-weight:700;color:#0f172a;">Data de validade</label>
                    <input type="date" id="lic_data_validade" name="data_validade" style="width:100%;padding:8px 10px;border:1px solid #cbd5e1;border-radius:8px;">
                </div>
            </div>

            <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-bottom:12px;">
                <div class="form-group">
                    <label for="lic_arquivo" style="font-weight:700;color:#0f172a;">Arquivo comprobatório (PDF/Imagem)</label>
                    <input type="file" id="lic_arquivo" name="arquivo" accept=".pdf,.png,.jpg,.jpeg,.webp" style="width:100%;padding:6px;border:1px solid #cbd5e1;border-radius:8px;">
                    <small class="text-muted">Opcional. Máx 10 MB. Ao renovar, preserva o histórico.</small>
                </div>
                <div class="form-group">
                    <label for="lic_link" style="font-weight:700;color:#0f172a;">Link externo (opcional)</label>
                    <input type="url" id="lic_link" name="link_comprobatorio" placeholder="https://..." style="width:100%;padding:8px 10px;border:1px solid #cbd5e1;border-radius:8px;">
                </div>
            </div>

            <div class="form-group" style="margin-bottom:12px;">
                <label style="display:inline-flex;align-items:center;gap:8px;cursor:pointer;font-weight:700;color:#991b1b;">
                    <input type="checkbox" id="lic_irregular" name="irregular" value="1">
                    Marcar documento como Irregular / Suspenso
                </label>
            </div>

            <div class="form-group" style="margin-bottom:12px;">
                <label for="lic_observacoes" style="font-weight:700;color:#0f172a;">Observações</label>
                <textarea id="lic_observacoes" name="observacoes" rows="2" style="width:100%;padding:8px 10px;border:1px solid #cbd5e1;border-radius:8px;"></textarea>
            </div>

            <div class="form-group" id="wrap_motivo_licenca" style="display:none;margin-bottom:14px;">
                <label for="lic_motivo" style="font-weight:700;color:#0f172a;">Motivo da renovação / alteração *</label>
                <input type="text" id="lic_motivo" name="motivo" placeholder="Ex: Renovação anual protocolada e deferida" style="width:100%;padding:8px 10px;border:1px solid #cbd5e1;border-radius:8px;">
                <small class="text-muted">Registrado na trilha de histórico da licença.</small>
            </div>

            <div style="display:flex;justify-content:flex-end;gap:10px;">
                <button type="button" class="btn btn-secondary" onclick="fecharModalLicenca()">Cancelar</button>
                <button type="submit" class="btn btn-primary"><i class="fa-solid fa-save"></i> Salvar Licença</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<!-- Modal Histórico -->
<div id="modalHistoricoLicenca" style="display:none;position:fixed;inset:0;background:rgba(15,23,42,.55);z-index:1065;align-items:center;justify-content:center;padding:16px;">
    <div style="background:#ffffff;color:#0f172a;border-radius:14px;max-width:620px;width:100%;max-height:85vh;overflow:auto;box-shadow:0 20px 50px rgba(0,0,0,.25);">
        <div style="padding:16px 20px;border-bottom:1px solid #e2e8f0;display:flex;justify-content:space-between;align-items:center;">
            <h3 id="modalHistTitulo" style="margin:0;color:#0f172a;font-size:1.05rem;">Histórico da Licença</h3>
            <button type="button" onclick="document.getElementById('modalHistoricoLicenca').style.display='none'" style="background:none;border:none;font-size:1.25rem;cursor:pointer;color:#475569;">&times;</button>
        </div>
        <div id="modalHistCorpo" style="padding:16px 20px;"></div>
    </div>
</div>

<script>
function abrirModalNovaLicenca() {
    document.getElementById('modalLicencaTitulo').textContent = 'Nova Licença Profissional';
    document.getElementById('lic_id').value = '';
    document.getElementById('lic_modo_acao').value = 'CRIACAO';
    document.getElementById('lic_usuario_id').value = '';
    document.getElementById('lic_tipo_documento').value = '';
    document.getElementById('lic_identificacao').value = '';
    document.getElementById('lic_orgao_emissor').value = '';
    document.getElementById('lic_data_emissao').value = '';
    document.getElementById('lic_data_validade').value = '';
    document.getElementById('lic_link').value = '';
    document.getElementById('lic_observacoes').value = '';
    document.getElementById('lic_irregular').checked = false;
    document.getElementById('wrap_motivo_licenca').style.display = 'none';
    document.getElementById('lic_motivo').required = false;
    document.getElementById('modalLicencaRh').style.display = 'flex';
}
function abrirModalRenovarLicenca(lic) {
    document.getElementById('modalLicencaTitulo').textContent = 'Renovar / Editar Licença — ' + (lic.usuario_nome || '');
    document.getElementById('lic_id').value = lic.id || '';
    document.getElementById('lic_modo_acao').value = 'RENOVACAO';
    document.getElementById('lic_usuario_id').value = lic.usuario_id || '';
    document.getElementById('lic_tipo_documento').value = lic.tipo_documento || '';
    document.getElementById('lic_identificacao').value = lic.identificacao || '';
    document.getElementById('lic_orgao_emissor').value = lic.orgao_emissor || '';
    document.getElementById('lic_data_emissao').value = lic.data_emissao || '';
    document.getElementById('lic_data_validade').value = lic.data_validade || '';
    document.getElementById('lic_link').value = lic.link_comprobatorio || '';
    document.getElementById('lic_observacoes').value = lic.observacoes || '';
    document.getElementById('lic_irregular').checked = !!lic.irregular;
    document.getElementById('wrap_motivo_licenca').style.display = 'block';
    document.getElementById('lic_motivo').value = '';
    document.getElementById('lic_motivo').required = true;
    document.getElementById('modalLicencaRh').style.display = 'flex';
}
function fecharModalLicenca() {
    document.getElementById('modalLicencaRh').style.display = 'none';
}
function abrirHistoricoLicenca(lista, titulo) {
    document.getElementById('modalHistTitulo').textContent = 'Histórico — ' + titulo;
    const corpo = document.getElementById('modalHistCorpo');
    if (!lista || !lista.length) {
        corpo.innerHTML = '<p style="color:#475569;">Nenhum histórico registrado.</p>';
    } else {
        corpo.innerHTML = lista.map(function(item) {
            return '<div style="border-left:3px solid #0f766e;padding:8px 12px;margin-bottom:10px;background:#f8fafc;border-radius:6px;">'
                + '<div style="font-weight:700;color:#0f172a;font-size:.88rem;">' + (item.acao || '') + ' · ' + (item.criado_em || '') + '</div>'
                + '<div style="font-size:.82rem;color:#334155;margin-top:2px;">Validade: ' + (item.data_validade_anterior || '—') + ' → <strong>' + (item.data_validade_nova || '—') + '</strong></div>'
                + (item.motivo ? '<div style="font-size:.82rem;color:#475569;margin-top:3px;">Motivo: ' + item.motivo + '</div>' : '')
                + '<div style="font-size:.76rem;color:#64748b;margin-top:2px;">Por: ' + (item.executor_nome || 'Sistema') + '</div>'
                + '</div>';
        }).join('');
    }
    document.getElementById('modalHistoricoLicenca').style.display = 'flex';
}
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
