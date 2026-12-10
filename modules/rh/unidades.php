<?php
/**
 * MÓDULO: RH / EQUIPE — Unidades / Filiais (Frente 2, Prompt 06)
 * A unidade é a entidade configurável `escritorios` (migration 077): a mesma
 * tabela usada pelo Financeiro e pelo vínculo do funcionário. Não há lista
 * fixa no código e não há segundo cadastro: criar/editar/ativar continua em
 * Configurações > Financeiro; aqui o RH consulta as unidades e seus vínculos.
 */
require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/financeiro_escritorios.php';
require_once __DIR__ . '/../../includes/rh_licencas.php';

verificar_sessao();
if (!podeAcessar('rh_licencas') && !podeAcessar('configuracoes')) {
    setMensagem('error', 'Acesso negado às unidades.');
    redirecionar(APP_URL . 'dashboard');
}
$podeEditarUnidades = podeAcessar('configuracoes');
$escritorios = financeiroEscritorios($pdo, false);
$contagem = [];
try {
    $contagem = $pdo->query('SELECT escritorio_id, COUNT(*) total FROM usuario_escritorios GROUP BY escritorio_id')->fetchAll(PDO::FETCH_KEY_PAIR) ?: [];
} catch (Throwable $e) {}
$titulo_page = 'Unidades / Filiais - RH / Equipe';
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
?>
<div class="conteudo-principal">
    <div class="welcome-section" style="margin-bottom:18px;">
        <div style="display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap;width:100%;">
            <div>
                <h1><i class="fa-solid fa-building"></i> Unidades / Filiais</h1>
                <p style="margin:4px 0 0;color:#475569;">Matriz e filiais cadastradas (ex.: Belém, Manaus). Cada funcionário trabalha em uma ou mais unidades; a unidade principal fica no cadastro do funcionário.</p>
            </div>
            <?php if ($podeEditarUnidades): ?>
            <a href="<?= APP_URL ?>configuracoes/financeiro" class="btn btn-primary"><i class="fa-solid fa-plus"></i> Gerenciar unidades</a>
            <?php endif; ?>
        </div>
    </div>
    <div class="card" style="background:#ffffff;border:1px solid #e2e8f0;">
        <div class="card-body" style="padding:0;">
            <?php if (empty($escritorios)): ?>
                <div style="padding:32px;text-align:center;color:#475569;">Nenhuma unidade cadastrada.</div>
            <?php else: ?>
            <div class="table-responsive">
                <table class="table" style="margin:0;width:100%;">
                    <thead><tr style="background:#f8fafc;color:#0f172a;"><th>Unidade</th><th>Cidade / UF</th><th>Situação</th><th>Funcionários vinculados</th></tr></thead>
                    <tbody>
                    <?php foreach ($escritorios as $e): ?>
                        <tr>
                            <td><strong style="color:#0f172a;"><?= h($e['nome']) ?></strong></td>
                            <td><?= h($e['cidade'] . '/' . $e['uf']) ?></td>
                            <td><?= (int)$e['ativo'] === 1 ? '<span style="display:inline-flex;padding:4px 10px;border-radius:999px;font-size:.78rem;font-weight:700;background:#dcfce7;color:#166534;">Ativa</span>' : '<span style="display:inline-flex;padding:4px 10px;border-radius:999px;font-size:.78rem;font-weight:700;background:#fee2e2;color:#991b1b;">Inativa</span>' ?></td>
                            <td><?= (int)($contagem[$e['id']] ?? 0) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>
        </div>
    </div>
    <p style="margin-top:14px;font-size:.85rem;color:#475569;">A segmentação por unidade vale nas regras já confirmadas: o Financeiro restringe lançamentos e relatórios às unidades do usuário, e em RH — Licenças o gestor não-admin só vê funcionários das suas unidades. Criar, renomear ou desativar uma unidade é feito em Configurações &gt; Financeiro, pelo administrador.</p>
</div>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
