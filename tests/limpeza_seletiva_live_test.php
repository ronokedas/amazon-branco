<?php
/**
 * Frente 5: teste vivo da limpeza seletiva (banco local, nunca a VPS).
 * Cria registros de teste com ids proprios, roda previa + execucao nos
 * dois modos e prova: documentos de teste somem, registros de teste
 * somem, clientes (de teste e real) sao sempre preservados. No fim, o
 * teste remove os proprios registros. Pula (exit 0) sem banco ou sem a
 * migration 139. Rodar dentro do container: php tests/limpeza_seletiva_live_test.php
 */

function assertVivo(bool $condicao, string $mensagem): void
{
    if (!$condicao) {
        throw new RuntimeException($mensagem);
    }
}

// Sonda o banco antes de carregar config.php (que morre sem conexao).
$host = getenv('DB_HOST') ?: 'localhost';
$nomeBanco = getenv('DB_NAME') ?: 'erp_sistema';
$usuarioBanco = getenv('DB_USER') ?: 'erp_user';
$senhaBanco = getenv('DB_PASS') ?: 'erp_pass_2026';
try {
    $sonda = new PDO(
        "mysql:host={$host};dbname={$nomeBanco};charset=utf8mb4", $usuarioBanco, $senhaBanco,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 3]
    );
    $sonda->query('SELECT 1');
} catch (Throwable $e) {
    echo "limpeza_seletiva_live_test: SKIP (sem banco local: {$e->getMessage()})\n";
    exit(0);
}

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/limpeza_testes.php';

try {
    $pdo->query('SELECT is_teste FROM clientes LIMIT 1');
    $pdo->query('SELECT is_teste FROM embarcacoes LIMIT 1');
} catch (Throwable $e) {
    echo "limpeza_seletiva_live_test: SKIP (migration 142 nao aplicada)\n";
    exit(0);
}

function contarVivo(PDO $pdo, string $sql, array $params = []): int
{
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return (int)$stmt->fetchColumn();
}

$sufixo = bin2hex(random_bytes(4));
$agora = date('Y-m-d H:i:s');
$hoje = date('Y-m-d');
$cliTeste = 'test-frente5-cli-' . $sufixo;
$embTeste = 'test-frente5-emb-' . $sufixo;
$cliReal = 'test-frente5-real-' . $sufixo;
$embReal = 'test-frente5-emb-real-' . $sufixo;
$propId = 'test-frente5-prop-' . $sufixo;
$propEmbId = 'test-frente5-pe-' . $sufixo;
$vistId = 'test-frente5-vist-' . $sufixo;
$artId = 'test-frente5-art-' . $sufixo;
$arquivoRel = 'storage/documentos_aprovados/frente5-teste-' . $sufixo . '.txt';
$arquivoAbs = BASE_PATH . '/' . $arquivoRel;
$vistoriaCriada = false;
$backupFalso = ['arquivo' => 'teste-backup-frente5.sql', 'sha256' => str_repeat('a', 64)];

function limparVivo(PDO $pdo, array $ids, string $arquivoAbs): void
{
    $pdo->prepare('DELETE FROM documento_artefatos WHERE id = :id')->execute([':id' => $ids['art']]);
    $pdo->prepare('DELETE FROM propostas_embarcacoes WHERE id = :id')->execute([':id' => $ids['pe']]);
    $pdo->prepare('DELETE FROM vistorias WHERE id = :id')->execute([':id' => $ids['vist']]);
    $pdo->prepare('DELETE FROM propostas WHERE id = :id')->execute([':id' => $ids['prop']]);
    $pdo->prepare('DELETE FROM embarcacoes WHERE id IN (:a, :b)')->execute([':a' => $ids['embTeste'], ':b' => $ids['embReal']]);
    $pdo->prepare('DELETE FROM clientes WHERE id IN (:a, :b)')->execute([':a' => $ids['cliTeste'], ':b' => $ids['cliReal']]);
    @unlink($arquivoAbs);
}

$ids = ['art' => $artId, 'pe' => $propEmbId, 'vist' => $vistId, 'prop' => $propId,
        'embTeste' => $embTeste, 'embReal' => $embReal, 'cliTeste' => $cliTeste, 'cliReal' => $cliReal];

try {
    $pdo->prepare("INSERT INTO clientes (id, nome, tipo_pessoa, perfil, status, ativo, is_teste, criado_em, atualizado_em) VALUES (?, 'Cliente Teste Frente5', 'PJ', 'armador', 'ATIVO', 1, 1, ?, ?)")
        ->execute([$cliTeste, $agora, $agora]);
    $pdo->prepare("INSERT INTO clientes (id, nome, tipo_pessoa, perfil, status, ativo, is_teste, criado_em, atualizado_em) VALUES (?, 'Cliente Real Controle Frente5', 'PJ', 'armador', 'ATIVO', 1, 0, ?, ?)")
        ->execute([$cliReal, $agora, $agora]);
    $pdo->prepare('INSERT INTO embarcacoes (id, nome, proprietario_id, cliente_id, ativo, is_teste, criado_em, atualizado_em) VALUES (?, ?, ?, ?, 1, ?, ?, ?)')
        ->execute([$embTeste, 'Embarcacao Teste Frente5', $cliTeste, $cliTeste, 1, $agora, $agora]);
    $pdo->prepare('INSERT INTO embarcacoes (id, nome, proprietario_id, cliente_id, ativo, is_teste, criado_em, atualizado_em) VALUES (?, ?, ?, ?, 1, ?, ?, ?)')
        ->execute([$embReal, 'Embarcacao Real Controle Frente5', $cliReal, $cliReal, 0, $agora, $agora]);
    $pdo->prepare("INSERT INTO propostas (id, numero, cliente_id, armador_id, status, valor_total, data_emissao, created_at, updated_at) VALUES (?, ?, ?, ?, 'rascunho', 0, ?, ?, ?)")
        ->execute([$propId, 'T-F5-' . $sufixo, $cliTeste, $cliTeste, $hoje, $agora, $agora]);
    $pdo->prepare('INSERT INTO propostas_embarcacoes (id, proposta_id, embarcacao_id) VALUES (:id, :prop, :emb)')
        ->execute([':id' => $propEmbId, ':prop' => $propId, ':emb' => $embTeste]);

    try {
        $pdo->prepare("INSERT INTO vistorias (id, numero, embarcacao_id, armador_id, status, data_vistoria, criado_em, atualizado_em) VALUES (?, ?, ?, ?, 'PENDENTE', ?, ?, ?)")
            ->execute([$vistId, 'T-F5-V' . $sufixo, $embTeste, $cliTeste, $hoje, $agora, $agora]);
        $vistoriaCriada = true;
    } catch (Throwable $e) {
        echo "Aviso: vistoria de teste nao criada ({$e->getMessage()}); segue sem ela.\n";
    }
    file_put_contents($arquivoAbs, 'artefato de teste Frente 5');
    $pdo->prepare("INSERT INTO documento_artefatos (id, documento_tipo, documento_id, versao, status_documento, caminho_arquivo, nome_arquivo, mime_type, tamanho_bytes, sha256, criado_em) VALUES (:id, 'proposta', :doc, 1, 'ativo', :caminho, :nome, 'text/plain', :bytes, :sha, :agora)")
        ->execute([':id' => $artId, ':doc' => $propId, ':caminho' => $arquivoRel, ':nome' => basename($arquivoRel), ':bytes' => filesize($arquivoAbs), ':sha' => hash_file('sha256', $arquivoAbs), ':agora' => $agora]);

    $logsAntes = contarVivo($pdo, "SELECT COUNT(*) FROM logs_atividade WHERE acao = 'limpeza_testes'");

    // Modo documentos: some o artefato e o arquivo; o resto fica.
    $raizes = limpezaTestesResolverRaizes($pdo, [$cliTeste], []);
    assertVivo(count($raizes['clientes']) === 1, 'Raiz cliente de teste nao resolvida.');
    assertVivo(in_array($embTeste, array_column($raizes['embarcacoes'], 'id'), true), 'Embarcacao de teste nao entrou por linhagem.');
    $previa = limpezaTestesPrevia($pdo, $raizes, 'documentos');
    assertVivo(($previa['contagens']['documento_artefatos'] ?? 0) === 1, 'Previa documentos nao contou o artefato.');
    assertVivo(!isset($previa['contagens']['propostas']) || $previa['contagens']['propostas'] === 0, 'Previa documentos incluiu propostas.');
    assertVivo($previa['clientes_preservados'] === 1, 'Previa nao contou o cliente preservado.');
    $resDocs = limpezaTestesExecutar($pdo, $raizes, 'documentos', $backupFalso, 'teste-vivo');
    assertVivo(contarVivo($pdo, 'SELECT COUNT(*) FROM documento_artefatos WHERE id = :id', [':id' => $artId]) === 0, 'Artefato de teste nao foi removido.');
    assertVivo(!is_file($arquivoAbs), 'Arquivo do artefato nao foi removido.');
    assertVivo(contarVivo($pdo, 'SELECT COUNT(*) FROM propostas WHERE id = :id', [':id' => $propId]) === 1, 'Proposta sumiu no modo documentos.');
    assertVivo(contarVivo($pdo, 'SELECT COUNT(*) FROM clientes WHERE id = :id', [':id' => $cliTeste]) === 1, 'Cliente de teste sumiu no modo documentos.');
    assertVivo(contarVivo($pdo, 'SELECT COUNT(*) FROM embarcacoes WHERE id = :id', [':id' => $embTeste]) === 1, 'Embarcacao de teste sumiu no modo documentos.');

    // Modo registros: somem proposta, vistoria e embarcacao; clientes ficam.
    $raizes2 = limpezaTestesResolverRaizes($pdo, [$cliTeste], []);
    $previa2 = limpezaTestesPrevia($pdo, $raizes2, 'registros');
    assertVivo(($previa2['contagens']['propostas'] ?? 0) === 1, 'Previa registros nao contou a proposta.');
    assertVivo(($previa2['contagens']['embarcacoes'] ?? 0) === 1, 'Previa registros nao contou a embarcacao.');
    if ($vistoriaCriada) {
        assertVivo(($previa2['contagens']['vistorias'] ?? 0) === 1, 'Previa registros nao contou a vistoria.');
    }
    $resRegs = limpezaTestesExecutar($pdo, $raizes2, 'registros', $backupFalso, 'teste-vivo');
    assertVivo(contarVivo($pdo, 'SELECT COUNT(*) FROM propostas WHERE id = :id', [':id' => $propId]) === 0, 'Proposta de teste nao foi removida.');
    assertVivo(contarVivo($pdo, 'SELECT COUNT(*) FROM propostas_embarcacoes WHERE id = :id', [':id' => $propEmbId]) === 0, 'Vinculo proposta-embarcacao nao foi removido.');
    if ($vistoriaCriada) {
        assertVivo(contarVivo($pdo, 'SELECT COUNT(*) FROM vistorias WHERE id = :id', [':id' => $vistId]) === 0, 'Vistoria de teste nao foi removida.');
    }
    assertVivo(contarVivo($pdo, 'SELECT COUNT(*) FROM embarcacoes WHERE id = :id', [':id' => $embTeste]) === 0, 'Embarcacao de teste nao foi removida.');
    assertVivo(contarVivo($pdo, 'SELECT COUNT(*) FROM clientes WHERE id = :id', [':id' => $cliTeste]) === 1, 'Cliente de teste foi excluido no modo registros.');
    assertVivo(contarVivo($pdo, 'SELECT COUNT(*) FROM clientes WHERE id = :id', [':id' => $cliReal]) === 1, 'Cliente real de controle foi afetado.');
    assertVivo(contarVivo($pdo, 'SELECT COUNT(*) FROM embarcacoes WHERE id = :id', [':id' => $embReal]) === 1, 'Embarcacao real de controle foi afetada.');
    assertVivo(contarVivo($pdo, "SELECT COUNT(*) FROM logs_atividade WHERE acao = 'limpeza_testes'") >= $logsAntes + 2, 'Auditoria da limpeza nao registrada (esperadas 2 execucoes).');

    echo "limpeza_seletiva_live_test: OK (documentos: {$resDocs['total_removido']} registro(s); registros: {$resRegs['total_removido']} registro(s); vistoria criada: " . ($vistoriaCriada ? 'sim' : 'nao') . ")\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'limpeza_seletiva_live_test: FALHOU: ' . $e->getMessage() . PHP_EOL);
    try {
        limparVivo($pdo, $ids, $arquivoAbs);
    } catch (Throwable $limpeza) {
        fwrite(STDERR, 'Falha ao limpar dados do teste: ' . $limpeza->getMessage() . PHP_EOL);
    }
    exit(1);
}

limparVivo($pdo, $ids, $arquivoAbs);
