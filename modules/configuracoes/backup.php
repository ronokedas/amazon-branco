<?php
require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth.php';

verificar_sessao();
exigirAcessoOuSub('configuracoes', 'configuracoes_backup');
require_once __DIR__ . '/../../includes/limpeza_testes.php';

$marcados = limpezaTestesListarMarcados($pdo);
$previaSessao = $_SESSION['limpeza_previa'] ?? null;

$titulo_page = 'Backup e Limpeza - ERP Sistema';
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
?>

<div class="conteudo-principal">
    <div class="welcome-section" style="margin-bottom:20px;">
        <div style="display:flex;align-items:center;justify-content:space-between;gap:20px;width:100%;flex-wrap:wrap;">
            <div>
                <h1><i class="fas fa-database"></i> Backup e Limpeza</h1>
                <p>Baixe, restaure ou limpe os dados do banco do sistema.</p>
            </div>
            <a href="<?= APP_URL ?>configuracoes" class="btn btn-secondary"><i class="fas fa-arrow-left"></i> Voltar</a>
        </div>
    </div>

    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(300px,1fr));gap:20px;align-items:start;">
        <div class="card">
            <div class="card-header">
                <h3 style="color:var(--cor-destaque);"><i class="fas fa-file-download"></i> Baixar banco de dados</h3>
            </div>
            <div class="card-body">
                <p style="color:var(--cor-texto-secundario);margin-bottom:12px;">
                    Gera um arquivo <strong>.sql</strong> completo, com estrutura e dados, pronto para ser restaurado quando necessário.
                </p>
                <p style="color:var(--cor-texto-secundario);font-size:.9rem;margin-bottom:22px;">
                    O download pode levar alguns segundos, dependendo do tamanho do banco.
                </p>
                <form method="POST" action="<?= APP_URL ?>configuracoes/backup_actions">
                    <input type="hidden" name="csrf_token" value="<?= h(gerarCSRF()) ?>">
                    <input type="hidden" name="action" value="baixar_sql">
                    <button type="submit" class="btn btn-success"><i class="fas fa-download"></i> Baixar backup SQL</button>
                </form>
            </div>
        </div>

        <div class="card" style="border:1px solid #f0ad4e;">
            <div class="card-header" style="background:rgba(240,173,78,.08);">
                <h3 style="color:#b26a00;"><i class="fas fa-file-import"></i> Restaurar banco de dados</h3>
            </div>
            <div class="card-body">
                <p style="margin-bottom:12px;">
                    Importe um arquivo <strong>.sql</strong> para restaurar a estrutura e os dados salvos anteriormente.
                </p>
                <p style="color:var(--cor-texto-secundario);font-size:.9rem;margin-bottom:18px;">
                    O banco atual será substituído. Antes da restauração, o sistema cria automaticamente um backup de segurança.
                </p>
                <form method="POST" enctype="multipart/form-data" action="<?= APP_URL ?>configuracoes/backup_actions" id="form-importar-sql">
                    <input type="hidden" name="csrf_token" value="<?= h(gerarCSRF()) ?>">
                    <input type="hidden" name="action" value="importar_sql">
                    <div class="form-group" style="margin-bottom:16px;">
                        <label for="arquivo-sql">Arquivo SQL <small style="color:var(--cor-texto-secundario);">(máximo 10 MB)</small></label>
                        <input type="file" id="arquivo-sql" name="arquivo_sql" accept=".sql,application/sql,text/plain" required
                               style="display:block;width:100%;margin-top:7px;padding:9px;border:1px solid var(--cor-borda);border-radius:6px;">
                    </div>
                    <div class="form-group" style="margin-bottom:18px;">
                        <label for="confirmacao-importacao">Digite <strong>IMPORTAR</strong> para confirmar</label>
                        <input type="text" id="confirmacao-importacao" name="confirmacao_importacao" autocomplete="off" required
                               placeholder="IMPORTAR" style="width:100%;padding:10px 14px;margin-top:6px;">
                    </div>
                    <button type="submit" class="btn btn-warning" id="btn-importar-sql" disabled>
                        <i class="fas fa-upload"></i> Importar e restaurar banco
                    </button>
                </form>
            </div>
        </div>

        <div class="card" style="border:1px solid #dc3545;">
            <div class="card-header" style="background:rgba(220,53,69,.08);">
                <h3 style="color:#dc3545;"><i class="fas fa-exclamation-triangle"></i> Limpar dados de teste</h3>
            </div>
            <div class="card-body">
                <p style="margin-bottom:12px;">
                    Remove <strong>somente registros marcados como teste</strong> (<code>is_teste = 1</code>), escolhidos por id. O nome nunca decide nada.
                </p>
                <p style="color:var(--cor-texto-secundario);font-size:.9rem;margin-bottom:12px;">
                    <strong>Clientes nunca são excluídos</strong> — nem os de teste. Antes de executar, o sistema mostra a prévia exata do escopo, exige confirmação e cria um backup verificável.
                </p>

                <h4 style="margin:16px 0 8px;">1. Marcar um registro como teste</h4>
                <form method="POST" action="<?= APP_URL ?>configuracoes/backup_actions" style="display:flex;gap:8px;flex-wrap:wrap;align-items:end;margin-bottom:8px;">
                    <input type="hidden" name="csrf_token" value="<?= h(gerarCSRF()) ?>">
                    <input type="hidden" name="action" value="marcar_teste">
                    <div class="form-group" style="margin:0;">
                        <label for="marcar-tipo">Tipo</label>
                        <select id="marcar-tipo" name="tipo" style="padding:9px;border:1px solid var(--cor-borda);border-radius:6px;">
                            <option value="cliente">Cliente</option>
                            <option value="embarcacao">Embarcação</option>
                        </select>
                    </div>
                    <div class="form-group" style="margin:0;flex:1;min-width:180px;">
                        <label for="marcar-id">ID do registro</label>
                        <input type="text" id="marcar-id" name="id" autocomplete="off" required placeholder="Ex.: 3362f51d-54af-471c-725e-cd4c39fea48" style="width:100%;padding:9px;border:1px solid var(--cor-borda);border-radius:6px;">
                    </div>
                    <button type="submit" class="btn btn-secondary">Marcar como teste</button>
                </form>
                <p style="color:var(--cor-texto-secundario);font-size:.85rem;margin-bottom:8px;">Embarcações criadas pelo preenchimento rápido de dados de teste já nascem marcadas. Para desmarcar, use a auditoria e peça ao administrador.</p>

                <h4 style="margin:16px 0 8px;">2. Escolher o escopo e gerar a prévia</h4>
                <form method="POST" action="<?= APP_URL ?>configuracoes/backup_actions" id="form-previa-limpeza">
                    <input type="hidden" name="csrf_token" value="<?= h(gerarCSRF()) ?>">
                    <input type="hidden" name="action" value="previa_limpeza_testes">
                    <div class="form-group" style="margin-bottom:12px;">
                        <label><input type="radio" name="modo" value="documentos" checked> Somente documentos de teste (preserva clientes, embarcações, propostas, vistorias e demais registros)</label><br>
                        <label><input type="radio" name="modo" value="registros"> Registros de teste (propostas, vistorias, protocolos, certificados e arquivos ligados; clientes sempre preservados)</label>
                    </div>
                    <div class="form-group" style="margin-bottom:12px;">
                        <label>Clientes de teste marcados</label>
                        <?php if (empty($marcados['clientes'])): ?>
                            <p style="color:var(--cor-texto-secundario);font-size:.9rem;">Nenhum cliente marcado como teste.</p>
                        <?php else: ?>
                            <?php foreach ($marcados['clientes'] as $cliente): ?>
                                <label style="display:block;font-weight:normal;"><input type="checkbox" name="clientes[]" value="<?= h($cliente['id']) ?>"> <?= h($cliente['nome']) ?> <small style="color:var(--cor-texto-secundario);">(<?= h(substr((string)$cliente['id'], 0, 8)) ?>…)</small></label>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                    <div class="form-group" style="margin-bottom:12px;">
                        <label>Embarcações de teste marcadas</label>
                        <?php if (empty($marcados['embarcacoes'])): ?>
                            <p style="color:var(--cor-texto-secundario);font-size:.9rem;">Nenhuma embarcação marcada como teste.</p>
                        <?php else: ?>
                            <?php foreach ($marcados['embarcacoes'] as $embarcacao): ?>
                                <label style="display:block;font-weight:normal;"><input type="checkbox" name="embarcacoes[]" value="<?= h($embarcacao['id']) ?>"> <?= h($embarcacao['nome']) ?> <small style="color:var(--cor-texto-secundario);">(<?= h(substr((string)$embarcacao['id'], 0, 8)) ?>…)</small></label>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                    <button type="submit" class="btn btn-warning"><i class="fas fa-search"></i> Gerar prévia do que será removido</button>
                </form>

                <?php if (is_array($previaSessao)): ?>
                <h4 style="margin:20px 0 8px;">3. Prévia — confira o escopo exato antes de confirmar</h4>
                <p style="margin-bottom:8px;">Modo: <strong><?= h($previaSessao['modo']) ?></strong> · Total de registros no escopo: <strong><?= (int)$previaSessao['total'] ?></strong> · Arquivos afetados: <strong><?= (int)$previaSessao['arquivos_total'] ?></strong><?php if (!empty($previaSessao['arquivos_externos'])): ?> (<?= (int)$previaSessao['arquivos_externos'] ?> externo(s), não removido(s))<?php endif; ?> · Clientes preservados: <strong><?= (int)$previaSessao['clientes_preservados'] ?></strong></p>
                <p style="color:var(--cor-texto-secundario);font-size:.9rem;margin-bottom:8px;">Clientes no escopo: <?= h(implode(', ', $previaSessao['clientes_nomes'])) ?> · Embarcações no escopo: <?= h(implode(', ', $previaSessao['embarcacoes_nomes'])) ?></p>
                <?php if (!empty($previaSessao['ignorados'])): ?>
                    <p style="color:#b26a00;font-size:.9rem;">Ids ignorados (não são teste ou não existem): <?= h(implode(', ', $previaSessao['ignorados'])) ?></p>
                <?php endif; ?>
                <table class="table" style="width:100%;font-size:.9rem;margin-bottom:12px;">
                    <thead><tr><th style="text-align:left;">Tabela</th><th style="text-align:right;">Registros que serão removidos</th></tr></thead>
                    <tbody>
                    <?php foreach ($previaSessao['contagens'] as $tabela => $total): ?>
                        <?php if ($total > 0): ?>
                        <tr><td><?= h($tabela) ?></td><td style="text-align:right;"><?= (int)$total ?></td></tr>
                        <?php endif; ?>
                    <?php endforeach; ?>
                    <?php if ($previaSessao['total'] === 0): ?>
                        <tr><td colspan="2">Nada a remover neste escopo.</td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
                <div style="padding:12px 14px;background:rgba(220,53,69,.08);border-radius:6px;color:#a71d2a;margin-bottom:18px;">
                    <i class="fas fa-shield-alt"></i> Antes de executar, o sistema cria um backup verificável do banco. Esta ação não pode ser desfeita, mas pode ser revertida restaurando o backup.
                </div>
                <form method="POST" action="<?= APP_URL ?>configuracoes/backup_actions" id="form-executar-limpeza">
                    <input type="hidden" name="csrf_token" value="<?= h(gerarCSRF()) ?>">
                    <input type="hidden" name="action" value="executar_limpeza_testes">
                    <div class="form-group" style="margin-bottom:18px;">
                        <label for="confirmacao-execucao-limpeza">Digite <strong>LIMPAR</strong> para confirmar</label>
                        <input type="text" id="confirmacao-execucao-limpeza" name="confirmacao" autocomplete="off" required
                               placeholder="LIMPAR" style="width:100%;padding:10px 14px;margin-top:6px;">
                    </div>
                    <button type="submit" class="btn btn-danger" id="btn-executar-limpeza" disabled>
                        <i class="fas fa-trash-alt"></i> Executar limpeza seletiva de testes
                    </button>
                </form>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    const input = document.getElementById('confirmacao-execucao-limpeza');
    const button = document.getElementById('btn-executar-limpeza');
    const form = document.getElementById('form-executar-limpeza');
    const importInput = document.getElementById('confirmacao-importacao');
    const importFile = document.getElementById('arquivo-sql');
    const importButton = document.getElementById('btn-importar-sql');
    const importForm = document.getElementById('form-importar-sql');

    if (input && button) {
        input.addEventListener('input', function () {
            button.disabled = input.value.trim() !== 'LIMPAR';
        });
    }

    if (form && input) {
        form.addEventListener('submit', function (event) {
            if (input.value.trim() !== 'LIMPAR' || !window.confirm('Confirma a limpeza seletiva dos dados de teste mostrados na prévia? Um backup verificável será criado antes da execução.')) {
                event.preventDefault();
            }
        });
    }

    function atualizarImportacao() {
        importButton.disabled = importInput.value.trim() !== 'IMPORTAR' || importFile.files.length !== 1;
    }

    importInput.addEventListener('input', atualizarImportacao);
    importFile.addEventListener('change', atualizarImportacao);

    importForm.addEventListener('submit', function (event) {
        if (importInput.value.trim() !== 'IMPORTAR' || importFile.files.length !== 1 ||
            !window.confirm('Confirma a substituição do banco atual pelos dados deste arquivo SQL?')) {
            event.preventDefault();
        }
    });
})();
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
