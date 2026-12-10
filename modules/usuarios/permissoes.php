<?php
/**
 * MODULO: USUARIOS - Matriz de Permissões por módulo/ação (Frente 2, Prompt 11)
 * Colunas: Ver (consultar) e Gerenciar (criar/editar/excluir/configurar).
 * A validação é no servidor (podeExecutar/exigirAcao em includes/auth.php);
 * esta tela só edita os valores. ADMIN/SECRETARIA sempre têm acesso total.
 */
require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth.php';

verificar_sessao();
exigirAcesso('usuarios');

$rotulosModulos = [
    'dashboard' => 'Painel (Dashboard)', 'vistorias' => 'Vistorias Técnicas',
    'agendamentos' => 'Agendamentos', 'analise_planos' => 'Análise de Planos',
    'relatorios_aprovacao' => 'Aprovação de Vistorias',
    'protocolos_documentais' => 'Protocolos & Dossiês',
    'certificados' => 'Certificados', 'vencimentos_certificados' => 'Vencimentos de Certificados',
    'documentos_vencidos' => 'Documentos Vencidos', 'documentacao' => 'Documentação (geral)',
    'doc_csn' => 'Modelo CSN', 'doc_cnbl' => 'Modelo CNBL', 'doc_cnarq' => 'Modelo CNARQ',
    'doc_nar' => 'Notas de Arqueação (NAR)', 'doc_lp' => 'Modelo LP', 'doc_lc' => 'Modelo LC',
    'doc_cht' => 'Modelo CHT', 'clientes' => 'Clientes & Armadores',
    'embarcacoes' => 'Embarcações', 'armadores' => 'Armadores',
    'proprietarios' => 'Proprietários', 'despachantes' => 'Despachantes',
    'comercial' => 'Comercial / Propostas', 'servicos' => 'Serviços',
    'financeiro' => 'Financeiro', 'emails' => 'E-mails',
    'gestao_acessos_portal' => 'Gestão de Acessos ao Portal',
    'portal_clientes' => 'Portal do Cliente', 'relatorios' => 'Relatórios',
    'sgq' => 'Gestão da Qualidade (SGQ)', 'usuarios' => 'Usuários / Funcionários',
    'rh_licencas' => 'RH — Licenças Profissionais',
    'relatorio_gerar' => 'Gerar Relatório (numeração)', 'documentos' => 'Documentos (Central por embarcação)',
    'configuracoes' => 'Configurações (geral)',
    'configuracoes_email' => 'Configurações — E-mail',
    'configuracoes_normam202' => 'Configurações — NORMAM-202',
    'configuracoes_basicas' => 'Configurações — Básicas',
    'configuracoes_financeiro' => 'Configurações — Financeiro / Unidades',
    'configuracoes_backup' => 'Configurações — Backup',
    'configuracoes_exportacoes' => 'Configurações — Exportações',
    'responsaveis_assinatura' => 'Responsáveis por Assinatura',
];
$usuariosLista = $pdo->query("SELECT id, nome, cargo FROM usuarios WHERE excluido_em IS NULL AND ativo = 1 ORDER BY nome ASC")->fetchAll(PDO::FETCH_ASSOC);
$usuarioAlvoId = trim((string)($_GET['usuario_id'] ?? ''));
if ($usuarioAlvoId === '' && $usuariosLista) $usuarioAlvoId = (string)$usuariosLista[0]['id'];
$usuarioAlvo = null;
$permissoesAtuais = [];
if ($usuarioAlvoId !== '') {
    $stmt = $pdo->prepare('SELECT id, nome, email, cargo FROM usuarios WHERE id = :id AND excluido_em IS NULL LIMIT 1');
    $stmt->execute([':id' => $usuarioAlvoId]);
    $usuarioAlvo = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    if ($usuarioAlvo) {
        $stmtP = $pdo->prepare('SELECT permissao, permitido FROM usuario_permissoes WHERE usuario_id = :id');
        $stmtP->execute([':id' => $usuarioAlvoId]);
        foreach ($stmtP->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $permissoesAtuais[$row['permissao']] = (int)$row['permitido'] === 1;
        }
    }
}
$padraoCargo = $usuarioAlvo ? permissoesPadraoCargo((string)$usuarioAlvo['cargo']) : [];
$csrf = gerarCSRF();
$titulo_page = 'Matriz de Permissões - Usuários';
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
?>
<div class="conteudo-principal">
    <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:16px;">
        <div>
            <h1 style="margin:0;color:#0f172a;font-size:1.35rem;"><i class="fa-solid fa-table-cells-large"></i> Matriz de Permissões por Módulo / Ação</h1>
            <p style="margin:4px 0 0;color:#475569;">Marque <strong>Ver</strong> para consultar e <strong>Gerenciar</strong> para criar, editar, excluir e configurar. A validação é feita no servidor em cada ação — esconder o botão não basta.</p>
        </div>
        <a href="<?= APP_URL ?>usuarios" class="btn btn-secondary btn-sm"><i class="fas fa-arrow-left"></i> Voltar à Lista</a>
    </div>
    <?php if (!$usuarioAlvo): ?>
        <div class="card"><div class="card-body" style="padding:32px;text-align:center;color:#475569;">Nenhum usuário ativo encontrado.</div></div>
    <?php else: ?>
    <div class="card" style="margin-bottom:16px;">
        <div class="card-body" style="padding:14px 18px;">
            <form method="GET" action="<?= APP_URL ?>usuarios/permissoes" style="display:flex;gap:10px;align-items:flex-end;flex-wrap:wrap;">
                <div style="min-width:280px;flex:1;">
                    <label for="usuario_id" style="font-size:.82rem;font-weight:700;color:#0f172a;display:block;margin-bottom:4px;">Funcionário</label>
                    <select id="usuario_id" name="usuario_id" onchange="this.form.submit()" style="width:100%;padding:8px 10px;border:1px solid #cbd5e1;border-radius:8px;">
                        <?php foreach ($usuariosLista as $uItem): ?>
                            <option value="<?= h($uItem['id']) ?>" <?= $usuarioAlvoId === $uItem['id'] ? 'selected' : '' ?>><?= h($uItem['nome'] . ' (' . $uItem['cargo'] . ')') ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <span style="font-size:.85rem;color:#475569;">Cargo principal: <strong style="color:#0f172a;"><?= h($usuarioAlvo['cargo']) ?></strong> · <?= h($usuarioAlvo['email']) ?></span>
            </form>
            <small class="text-muted" style="display:block;margin-top:10px;">Sem marcação explícita em <strong>Gerenciar</strong>, vale a regra de compatibilidade: em RH — Licenças, quem gerencia Usuários gerencia as licenças; nos demais módulos, Gerenciar segue o Ver. ADMIN e SECRETARIA sempre têm acesso total, independente desta tela.</small>
        </div>
    </div>
    <form method="POST" action="<?= APP_URL ?>usuarios/actions?action=salvar_permissoes">
        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
        <input type="hidden" name="usuario_id" value="<?= h($usuarioAlvoId) ?>">
        <div class="card">
            <div class="table-responsive">
                <table class="table" style="margin:0;width:100%;">
                    <thead><tr style="background:#f8fafc;color:#0f172a;"><th>Módulo</th><th style="text-align:center;">Ver</th><th style="text-align:center;">Gerenciar</th></tr></thead>
                    <tbody>
                    <?php foreach (todasPermissoesSistema() as $modulo):
                        $verAtual = $permissoesAtuais[$modulo] ?? in_array($modulo, $padraoCargo, true);
                        $gerAtual = $permissoesAtuais[$modulo . '_gerenciar'] ?? false;
                    ?>
                        <tr>
                            <td><strong style="color:#0f172a;"><?= h($rotulosModulos[$modulo] ?? $modulo) ?></strong><div style="font-size:.78rem;color:#64748b;"><?= h($modulo) ?></div></td>
                            <td style="text-align:center;"><input type="checkbox" name="permissoes[<?= h($modulo) ?>][ver]" value="1" <?= $verAtual ? 'checked' : '' ?> style="width:18px;height:18px;cursor:pointer;"></td>
                            <td style="text-align:center;"><input type="checkbox" name="permissoes[<?= h($modulo) ?>][gerenciar]" value="1" <?= $gerAtual ? 'checked' : '' ?> style="width:18px;height:18px;cursor:pointer;"></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div class="card-body" style="display:flex;justify-content:flex-end;gap:10px;">
                <a href="<?= APP_URL ?>usuarios" class="btn btn-secondary">Cancelar</a>
                <button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk"></i> Salvar Matriz</button>
            </div>
        </div>
    </form>
    <?php endif; ?>
</div>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
