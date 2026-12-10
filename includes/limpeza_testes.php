<?php
/**
 * Limpeza seletiva de dados de teste — Frente 5 (Prompt 14, secao 3.13).
 *
 * Regras fixas (nao flexibilizar por parametro):
 *  1. So entra no escopo o registro com is_teste = 1 selecionado por id,
 *     ou derivado dele por linhagem de FK. O nome NUNCA decide nada:
 *     um nome com TESTE (ex.: "bateste12") nao prova nada, e um teste
 *     com nome neutro continua sendo teste pelo marcador.
 *  2. Clientes NUNCA sao excluidos por esta rotina, nem os de teste.
 *     A limpeza de documentos preserva clientes; a de registros tambem.
 *  3. Nenhum DELETE sem WHERE; nenhum TRUNCATE/DROP; tudo em transacao
 *     com ordem de exclusao compativel com as FKs (filhos antes dos pais).
 *  4. Backup verificavel obrigatorio antes da execucao; auditoria em
 *     logs_atividade (usuario, data, escopo, backup e resultado).
 *  5. Arquivos so sao removidos se o caminho resolvido ficar dentro de
 *     diretorios permitidos (storage/, temp_pdf/) ou for chave MinIO
 *     registrada em linha do escopo. O resto e listado, nao removido.
 */

if (!function_exists('campoStorageS3') && is_file(__DIR__ . '/campo_storage.php')) {
    require_once __DIR__ . '/campo_storage.php';
}

const LIMPEZA_TESTES_MODO_DOCUMENTOS = 'documentos';
const LIMPEZA_TESTES_MODO_REGISTROS = 'registros';
const LIMPEZA_TESTES_CERTIFICADOS = [
    'certificados_cht', 'certificados_cnarq', 'certificados_cnbl',
    'certificados_csn', 'certificados_lc', 'certificados_lp', 'certificados_nar',
];

/** Monta "IN (?,?,?)" (ou "IN (NULL)" quando vazio: nao casa nada). */
function limpezaTestesIn(array $ids): array
{
    $ids = array_values(array_unique(array_map('strval', $ids)));
    if ($ids === []) {
        return ['sql' => 'IN (NULL)', 'params' => []];
    }
    return ['sql' => 'IN (' . implode(',', array_fill(0, count($ids), '?')) . ')', 'params' => $ids];
}

/** Busca uma coluna de ids (strings unicas, sem vazios). */
function limpezaTestesBuscarIds(PDO $pdo, string $sql, array $params = []): array
{
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $ids = array_values(array_unique(array_filter(
        array_map('strval', $stmt->fetchAll(PDO::FETCH_COLUMN)),
        static fn ($id) => $id !== ''
    )));
    sort($ids);
    return $ids;
}

/** DELETE com WHERE por ids; retorna linhas afetadas. Tabela sempre interna. */
function limpezaTestesExcluir(PDO $pdo, string $tabela, string $where, array $params = []): int
{
    $tabelaSegura = '`' . str_replace('`', '``', $tabela) . '`';
    $stmt = $pdo->prepare("DELETE FROM {$tabelaSegura} WHERE {$where}");
    $stmt->execute($params);
    return $stmt->rowCount();
}

/**
 * Resolve as raizes do escopo a partir dos ids pedidos.
 * So aceita id que existe E tem is_teste = 1. O resto vai para
 * *_ignorados e nao entra no escopo (nunca por inferencia de nome).
 * Embarcacoes de um cliente de teste entram por linhagem, mesmo com
 * is_teste = 0: o cliente de teste so tem dados de teste.
 */
function limpezaTestesResolverRaizes(PDO $pdo, array $clienteIds, array $embarcacaoIds): array
{
    $pedidosCli = array_values(array_unique(array_filter(array_map('strval', $clienteIds), static fn ($id) => $id !== '')));
    $pedidosEmb = array_values(array_unique(array_filter(array_map('strval', $embarcacaoIds), static fn ($id) => $id !== '')));

    $clientes = [];
    $clientesIgnorados = $pedidosCli;
    if ($pedidosCli !== []) {
        $in = limpezaTestesIn($pedidosCli);
        $stmt = $pdo->prepare("SELECT id, nome FROM clientes WHERE is_teste = 1 AND id {$in['sql']} ORDER BY nome");
        $stmt->execute($in['params']);
        $clientes = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $clientesIgnorados = array_values(array_diff($pedidosCli, array_column($clientes, 'id')));
    }

    $embarcacoes = [];
    $embarcacoesIgnoradas = $pedidosEmb;
    if ($pedidosEmb !== []) {
        $in = limpezaTestesIn($pedidosEmb);
        $stmt = $pdo->prepare("SELECT id, nome FROM embarcacoes WHERE is_teste = 1 AND id {$in['sql']} ORDER BY nome");
        $stmt->execute($in['params']);
        $embarcacoes = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $embarcacoesIgnoradas = array_values(array_diff($pedidosEmb, array_column($embarcacoes, 'id')));
    }

    if ($clientes !== []) {
        $in = limpezaTestesIn(array_column($clientes, 'id'));
        $stmt = $pdo->prepare(
            "SELECT id, nome FROM embarcacoes WHERE cliente_id {$in['sql']} OR proprietario_id {$in['sql']} ORDER BY nome"
        );
        $stmt->execute(array_merge($in['params'], $in['params']));
        $vistos = array_column($embarcacoes, 'id');
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $linha) {
            if (!in_array($linha['id'], $vistos, true)) {
                $embarcacoes[] = $linha;
                $vistos[] = $linha['id'];
            }
        }
    }

    return [
        'clientes' => $clientes,
        'embarcacoes' => $embarcacoes,
        'clientes_ignorados' => $clientesIgnorados,
        'embarcacoes_ignoradas' => $embarcacoesIgnoradas,
    ];
}

/**
 * Deriva todos os ids do escopo por linhagem de FK a partir das raizes.
 * Nada aqui usa nome, status ou data: so vinculos por id.
 */
function limpezaTestesEscopoIds(PDO $pdo, array $raizes): array
{
    $c = array_column($raizes['clientes'], 'id');
    $e = array_column($raizes['embarcacoes'], 'id');
    $ids = [
        'clientes' => $c, 'embarcacoes' => $e, 'propostas' => [],
        'propostas_embarcacoes' => [], 'propostas_servicos' => [],
        'agendamentos' => [], 'ordens_servico' => [], 'vistorias' => [],
        'analises_planos' => [], 'protocolo_dossies' => [],
        'financeiro_lancamentos' => [], 'contratos' => [],
        'documento_artefatos' => [], 'vistoria_anexos' => [],
        'analise_planos_arquivos' => [], 'protocolo_comprovantes' => [],
        'financeiro_comprovantes' => [],
    ];
    foreach (LIMPEZA_TESTES_CERTIFICADOS as $tabela) {
        $ids[$tabela] = [];
    }
    if ($c === [] && $e === []) {
        return $ids;
    }

    $inC = limpezaTestesIn($c);
    $inE = limpezaTestesIn($e);
    $ids['propostas'] = limpezaTestesBuscarIds($pdo,
        "SELECT id FROM propostas WHERE cliente_id {$inC['sql']} OR armador_id {$inC['sql']} "
        . "OR id IN (SELECT proposta_id FROM propostas_embarcacoes WHERE embarcacao_id {$inE['sql']})",
        array_merge($inC['params'], $inC['params'], $inE['params']));
    $inP = limpezaTestesIn($ids['propostas']);
    $ids['propostas_embarcacoes'] = limpezaTestesBuscarIds($pdo,
        "SELECT id FROM propostas_embarcacoes WHERE proposta_id {$inP['sql']} OR embarcacao_id {$inE['sql']}",
        array_merge($inP['params'], $inE['params']));
    $ids['propostas_servicos'] = limpezaTestesBuscarIds($pdo,
        "SELECT id FROM propostas_servicos WHERE proposta_id {$inP['sql']} OR embarcacao_id {$inE['sql']}",
        array_merge($inP['params'], $inE['params']));
    $ids['agendamentos'] = limpezaTestesBuscarIds($pdo,
        "SELECT id FROM agendamentos WHERE cliente_id {$inC['sql']} OR armador_id {$inC['sql']} "
        . "OR embarcacao_id {$inE['sql']} OR proposta_id {$inP['sql']}",
        array_merge($inC['params'], $inC['params'], $inE['params'], $inP['params']));
    $inAg = limpezaTestesIn($ids['agendamentos']);
    $ids['ordens_servico'] = limpezaTestesBuscarIds($pdo,
        "SELECT id FROM ordens_servico WHERE agendamento_id {$inAg['sql']} OR proposta_id {$inP['sql']} "
        . "OR embarcacao_id {$inE['sql']} OR cliente_id {$inC['sql']}",
        array_merge($inAg['params'], $inP['params'], $inE['params'], $inC['params']));
    $ids['vistorias'] = limpezaTestesBuscarIds($pdo,
        "SELECT id FROM vistorias WHERE embarcacao_id {$inE['sql']} OR armador_id {$inC['sql']} OR agendamento_id {$inAg['sql']}",
        array_merge($inE['params'], $inC['params'], $inAg['params']));
    $ids['analises_planos'] = limpezaTestesBuscarIds($pdo,
        "SELECT id FROM analises_planos WHERE embarcacao_id {$inE['sql']} OR proposta_id {$inP['sql']} OR solicitante_id {$inC['sql']}",
        array_merge($inE['params'], $inP['params'], $inC['params']));
    return $ids;
}

/** Complemento do escopo: dossies, certificados, financeiro e filhos. */
function limpezaTestesEscopoIdsCompletos(PDO $pdo, array $raizes): array
{
    $ids = limpezaTestesEscopoIds($pdo, $raizes);
    if ($ids['clientes'] === [] && $ids['embarcacoes'] === []) {
        return $ids;
    }
    $inC = limpezaTestesIn($ids['clientes']);
    $inE = limpezaTestesIn($ids['embarcacoes']);
    $inP = limpezaTestesIn($ids['propostas']);
    $inAg = limpezaTestesIn($ids['agendamentos']);
    $inOs = limpezaTestesIn($ids['ordens_servico']);
    $inV = limpezaTestesIn($ids['vistorias']);
    $inAn = limpezaTestesIn($ids['analises_planos']);

    foreach (['analise_planos_agenda_historico', 'analise_planos_exigencias', 'analise_planos_historico',
              'analise_planos_itens', 'analise_planos_pareceres', 'analise_planos_submissoes'] as $tabela) {
        $ids[$tabela] = limpezaTestesBuscarIds($pdo,
            "SELECT id FROM `{$tabela}` WHERE analise_id {$inAn['sql']}", $inAn['params']);
    }
    $inSub = limpezaTestesIn($ids['analise_planos_submissoes']);
    $inItens = limpezaTestesIn($ids['analise_planos_itens']);
    $ids['analise_planos_arquivos'] = limpezaTestesBuscarIds($pdo,
        "SELECT id FROM analise_planos_arquivos WHERE submissao_id {$inSub['sql']} OR item_id {$inItens['sql']}",
        array_merge($inSub['params'], $inItens['params']));
    $ids['vistoria_checklist_respostas'] = limpezaTestesBuscarIds($pdo,
        "SELECT id FROM vistoria_checklist_respostas WHERE vistoria_id {$inV['sql']}", $inV['params']);
    $ids['vistoria_exigencias'] = limpezaTestesBuscarIds($pdo,
        "SELECT id FROM vistoria_exigencias WHERE vistoria_id {$inV['sql']}", $inV['params']);
    $inVEx = limpezaTestesIn($ids['vistoria_exigencias']);
    $ids['analise_planos_relatorio_exigencias'] = limpezaTestesBuscarIds($pdo,
        "SELECT id FROM analise_planos_relatorio_exigencias WHERE relatorio_id {$inV['sql']} "
        . "OR exigencia_id {$inVEx['sql']} OR submissao_id {$inSub['sql']}",
        array_merge($inV['params'], $inVEx['params'], $inSub['params']));
    $ids['vistoria_anexos'] = limpezaTestesBuscarIds($pdo,
        "SELECT id FROM vistoria_anexos WHERE vistoria_id {$inV['sql']}", $inV['params']);
    $ids['vistoria_retornos'] = limpezaTestesBuscarIds($pdo,
        "SELECT id FROM vistoria_retornos WHERE relatorio_origem_id {$inV['sql']} "
        . "OR relatorio_resultado_id {$inV['sql']} OR agendamento_id {$inAg['sql']}",
        array_merge($inV['params'], $inV['params'], $inAg['params']));
    // vistoria_mobile_sync nao tem coluna id: a chave da linha e operacao_id.
    $ids['vistoria_mobile_sync'] = limpezaTestesBuscarIds($pdo,
        "SELECT operacao_id FROM vistoria_mobile_sync WHERE vistoria_id {$inV['sql']}", $inV['params']);
    $ids['protocolo_dossies'] = limpezaTestesBuscarIds($pdo,
        "SELECT id FROM protocolo_dossies WHERE cliente_id {$inC['sql']} OR embarcacao_id {$inE['sql']} "
        . "OR proposta_id {$inP['sql']} OR analise_id {$inAn['sql']} OR vistoria_id {$inV['sql']}",
        array_merge($inC['params'], $inE['params'], $inP['params'], $inAn['params'], $inV['params']));
    return $ids;
}

/** Segunda parte do escopo completo: protocolos, certificados, financeiro. */
function limpezaTestesEscopoIdsFinais(PDO $pdo, array $ids): array
{
    $inC = limpezaTestesIn($ids['clientes']);
    $inE = limpezaTestesIn($ids['embarcacoes']);
    $inP = limpezaTestesIn($ids['propostas']);
    $inV = limpezaTestesIn($ids['vistorias']);
    $inAn = limpezaTestesIn($ids['analises_planos']);
    $inOs = limpezaTestesIn($ids['ordens_servico']);
    $inD = limpezaTestesIn($ids['protocolo_dossies']);
    $ids['protocolo_movimentacoes'] = limpezaTestesBuscarIds($pdo,
        "SELECT id FROM protocolo_movimentacoes WHERE dossie_id {$inD['sql']}", $inD['params']);
    $inMov = limpezaTestesIn($ids['protocolo_movimentacoes']);
    // auditoria e comprovantes ligam ao dossie e/ou a movimentacao; itens so a movimentacao.
    foreach (['protocolo_auditoria', 'protocolo_comprovantes'] as $tabela) {
        $ids[$tabela] = limpezaTestesBuscarIds($pdo,
            "SELECT id FROM `{$tabela}` WHERE dossie_id {$inD['sql']} OR movimentacao_id {$inMov['sql']}",
            array_merge($inD['params'], $inMov['params']));
    }
    $ids['protocolo_movimentacao_itens'] = limpezaTestesBuscarIds($pdo,
        "SELECT id FROM protocolo_movimentacao_itens WHERE movimentacao_id {$inMov['sql']}", $inMov['params']);
    $ids['protocolo_aceites'] = limpezaTestesBuscarIds($pdo,
        "SELECT id FROM protocolo_aceites WHERE movimentacao_id {$inMov['sql']}", $inMov['params']);
    $ids['documento_artefatos'] = limpezaTestesBuscarIds($pdo,
        "SELECT id FROM documento_artefatos WHERE documento_id {$inP['sql']} OR documento_id {$inV['sql']} "
        . "OR documento_id {$inD['sql']} OR documento_id {$inAn['sql']} OR ordem_servico_id {$inOs['sql']}",
        array_merge($inP['params'], $inV['params'], $inD['params'], $inAn['params'], $inOs['params']));
    $todosCertificados = [];
    foreach (LIMPEZA_TESTES_CERTIFICADOS as $tabela) {
        // certificados_nar nao tem vistoria_id (liga por analise_id).
        $temVistoria = $tabela !== 'certificados_nar';
        $whereVistoria = $temVistoria ? " OR vistoria_id {$inV['sql']}" : '';
        $paramsVistoria = $temVistoria ? $inV['params'] : [];
        $extra = in_array($tabela, ['certificados_lc', 'certificados_nar'], true)
            ? " OR analise_id {$inAn['sql']}" : '';
        $paramsExtra = in_array($tabela, ['certificados_lc', 'certificados_nar'], true) ? $inAn['params'] : [];
        $ids[$tabela] = limpezaTestesBuscarIds($pdo,
            "SELECT id FROM `{$tabela}` WHERE cliente_id {$inC['sql']} OR embarcacao_id {$inE['sql']}{$whereVistoria}{$extra}",
            array_merge($inC['params'], $inE['params'], $paramsVistoria, $paramsExtra));
        $todosCertificados = array_merge($todosCertificados, $ids[$tabela]);
    }
    $inCert = limpezaTestesIn($todosCertificados);
    foreach (['cert_convalidacoes', 'csn_convalidacoes'] as $tabela) {
        $ids[$tabela] = limpezaTestesBuscarIds($pdo,
            "SELECT id FROM `{$tabela}` WHERE certificado_id {$inCert['sql']}", $inCert['params']);
    }
    $ids['financeiro_lancamentos'] = limpezaTestesBuscarIds($pdo,
        "SELECT id FROM financeiro_lancamentos WHERE cliente_id {$inC['sql']} OR proposta_id {$inP['sql']}",
        array_merge($inC['params'], $inP['params']));
    $inFin = limpezaTestesIn($ids['financeiro_lancamentos']);
    foreach (['financeiro_comprovantes', 'financeiro_historico_baixas'] as $tabela) {
        $ids[$tabela] = limpezaTestesBuscarIds($pdo,
            "SELECT id FROM `{$tabela}` WHERE lancamento_id {$inFin['sql']}", $inFin['params']);
    }
    $ids['contratos'] = limpezaTestesBuscarIds($pdo,
        "SELECT id FROM contratos WHERE proposta_id {$inP['sql']}", $inP['params']);
    $ids['embarcacoes_motores'] = limpezaTestesBuscarIds($pdo,
        "SELECT id FROM embarcacoes_motores WHERE embarcacao_id {$inE['sql']}", $inE['params']);
    $ids['clientes_embarcacoes'] = limpezaTestesBuscarIds($pdo,
        "SELECT id FROM clientes_embarcacoes WHERE embarcacao_id {$inE['sql']}", $inE['params']);
    return $ids;
}

/** Lista id+valor de uma coluna de arquivo das linhas do escopo. */
function limpezaTestesBuscarArquivos(PDO $pdo, string $tabela, string $coluna, array $ids): array
{
    if ($ids === []) {
        return [];
    }
    $in = limpezaTestesIn($ids);
    $colunaSegura = '`' . str_replace('`', '``', $coluna) . '`';
    $tabelaSegura = '`' . str_replace('`', '``', $tabela) . '`';
    $stmt = $pdo->prepare("SELECT id, {$colunaSegura} AS valor FROM {$tabelaSegura} WHERE id {$in['sql']}");
    $stmt->execute($in['params']);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Coleta os arquivos ligados ao escopo. Fonte 'minio' = chave de objeto
 * (vistoria/anexos/fotos); fonte 'local' = caminho no disco do app.
 * URL externa nunca e removida: entra como 'externo'.
 */
function limpezaTestesArquivos(PDO $pdo, array $ids, string $modo): array
{
    $arquivos = [];
    $adicionar = static function (string $origem, string $id, $valor, string $fonte) use (&$arquivos): void {
        $valor = trim((string)$valor);
        if ($valor === '') {
            return;
        }
        $item = ['origem' => $origem, 'id' => $id, 'ref' => $valor];
        if ($fonte === 'minio') {
            if (str_starts_with($valor, 'local:')) {
                $item['tipo'] = 'local';
                $item['caminho'] = 'storage/private/' . substr($valor, 6);
            } elseif (str_starts_with($valor, 'http://') || str_starts_with($valor, 'https://')) {
                $item['tipo'] = 'externo';
                $item['caminho'] = $valor;
            } else {
                $item['tipo'] = 'minio';
                $item['caminho'] = $valor;
            }
        } else {
            $item['tipo'] = 'local';
            $item['caminho'] = $valor;
        }
        $arquivos[] = $item;
    };
    foreach (limpezaTestesBuscarArquivos($pdo, 'documento_artefatos', 'caminho_arquivo', $ids['documento_artefatos'] ?? []) as $linha) {
        $adicionar('documento_artefatos', (string)$linha['id'], $linha['valor'], 'local');
    }
    foreach (limpezaTestesBuscarArquivos($pdo, 'vistoria_anexos', 'chave_arquivo', $ids['vistoria_anexos'] ?? []) as $linha) {
        $adicionar('vistoria_anexos', (string)$linha['id'], $linha['valor'], 'minio');
    }
    foreach (limpezaTestesBuscarArquivos($pdo, 'analise_planos_arquivos', 'chave_arquivo', $ids['analise_planos_arquivos'] ?? []) as $linha) {
        $adicionar('analise_planos_arquivos', (string)$linha['id'], $linha['valor'], 'minio');
    }
    foreach (limpezaTestesBuscarArquivos($pdo, 'protocolo_comprovantes', 'caminho', $ids['protocolo_comprovantes'] ?? []) as $linha) {
        $adicionar('protocolo_comprovantes', (string)$linha['id'], $linha['valor'], 'local');
    }
    foreach (limpezaTestesBuscarArquivos($pdo, 'financeiro_comprovantes', 'caminho', $ids['financeiro_comprovantes'] ?? []) as $linha) {
        $adicionar('financeiro_comprovantes', (string)$linha['id'], $linha['valor'], 'local');
    }
    if ($modo === LIMPEZA_TESTES_MODO_REGISTROS) {
        foreach (LIMPEZA_TESTES_CERTIFICADOS as $tabela) {
            foreach (limpezaTestesBuscarArquivos($pdo, $tabela, 'caminho_arquivo_pdf', $ids[$tabela] ?? []) as $linha) {
                $adicionar($tabela, (string)$linha['id'], $linha['valor'], 'local');
            }
        }
        foreach (limpezaTestesBuscarArquivos($pdo, 'embarcacoes', 'foto_chave', $ids['embarcacoes'] ?? []) as $linha) {
            $adicionar('embarcacoes', (string)$linha['id'], $linha['valor'], 'minio');
        }
        foreach (limpezaTestesBuscarArquivos($pdo, 'protocolo_movimentacoes', 'pdf_caminho', $ids['protocolo_movimentacoes'] ?? []) as $linha) {
            $adicionar('protocolo_movimentacoes', (string)$linha['id'], $linha['valor'], 'local');
        }
        foreach (limpezaTestesBuscarArquivos($pdo, 'analise_planos_pareceres', 'caminho_pdf_final', $ids['analise_planos_pareceres'] ?? []) as $linha) {
            $adicionar('analise_planos_pareceres', (string)$linha['id'], $linha['valor'], 'local');
        }
        foreach (limpezaTestesBuscarArquivos($pdo, 'contratos', 'caminho_arquivo_pdf', $ids['contratos'] ?? []) as $linha) {
            $adicionar('contratos', (string)$linha['id'], $linha['valor'], 'local');
        }
    }
    return $arquivos;
}

/**
 * Remove os arquivos coletados, depois do commit no banco.
 * Local: so dentro de storage/ ou temp_pdf/ (realpath). MinIO: deleteObject.
 * Falha de arquivo nao desfaz o banco: fica registrada na auditoria.
 */
function limpezaTestesRemoverArquivos(array $arquivos): array
{
    $base = defined('BASE_PATH') ? BASE_PATH : dirname(__DIR__);
    $permitidos = [];
    foreach (['storage', 'temp_pdf'] as $dir) {
        $real = realpath($base . '/' . $dir);
        if ($real !== false) {
            $permitidos[] = $real;
        }
    }
    $removidos = 0;
    $falhas = [];
    $ignorados = 0;
    foreach ($arquivos as $arq) {
        if (($arq['tipo'] ?? '') === 'externo') {
            $ignorados++;
            continue;
        }
        if (($arq['tipo'] ?? '') === 'minio') {
            try {
                if (!function_exists('campoStorageS3')) {
                    throw new RuntimeException('Cliente S3/MinIO indisponivel.');
                }
                $s3 = campoStorageS3();
                if (!$s3) {
                    throw new RuntimeException('Cliente S3/MinIO indisponivel.');
                }
                $s3->deleteObject(['Bucket' => campoStorageBucket(), 'Key' => $arq['caminho']]);
                $removidos++;
            } catch (Throwable $e) {
                $falhas[] = $arq['origem'] . ':' . $arq['id'] . ' (MinIO: ' . $e->getMessage() . ')';
            }
            continue;
        }
        $caminho = (string)($arq['caminho'] ?? '');
        $absoluto = str_starts_with($caminho, '/') || (bool)preg_match('/^[A-Za-z]:[\\\\\/]/', $caminho)
            ? $caminho : $base . '/' . ltrim($caminho, '/');
        $real = realpath($absoluto);
        if ($real === false || !is_file($real)) {
            $falhas[] = $arq['origem'] . ':' . $arq['id'] . ' (arquivo nao encontrado: ' . $caminho . ')';
            continue;
        }
        $dentro = false;
        foreach ($permitidos as $raiz) {
            if ($real === $raiz || str_starts_with($real, $raiz . DIRECTORY_SEPARATOR)) {
                $dentro = true;
                break;
            }
        }
        if (!$dentro) {
            $falhas[] = $arq['origem'] . ':' . $arq['id'] . ' (fora dos diretorios permitidos: ' . $caminho . ')';
            continue;
        }
        if (@unlink($real)) {
            $removidos++;
        } else {
            $falhas[] = $arq['origem'] . ':' . $arq['id'] . ' (falha ao remover: ' . $caminho . ')';
        }
    }
    return ['removidos' => $removidos, 'falhas' => $falhas, 'ignorados' => $ignorados];
}

/** Previa exata do escopo: ambiente, raizes, contagens, arquivos. */
function limpezaTestesPrevia(PDO $pdo, array $raizes, string $modo): array
{
    $modo = $modo === LIMPEZA_TESTES_MODO_REGISTROS ? LIMPEZA_TESTES_MODO_REGISTROS : LIMPEZA_TESTES_MODO_DOCUMENTOS;
    $ids = limpezaTestesEscopoIdsFinais($pdo, limpezaTestesEscopoIdsCompletos($pdo, $raizes));
    if ($modo === LIMPEZA_TESTES_MODO_DOCUMENTOS) {
        $tabelas = ['documento_artefatos', 'vistoria_anexos', 'analise_planos_arquivos', 'protocolo_comprovantes', 'financeiro_comprovantes'];
    } else {
        $tabelas = array_merge(
            ['embarcacoes', 'propostas', 'propostas_embarcacoes', 'propostas_servicos', 'agendamentos',
             'ordens_servico', 'vistorias', 'vistoria_anexos', 'vistoria_checklist_respostas',
             'vistoria_exigencias', 'vistoria_retornos', 'vistoria_mobile_sync', 'analises_planos',
             'analise_planos_agenda_historico', 'analise_planos_exigencias', 'analise_planos_historico',
             'analise_planos_itens', 'analise_planos_pareceres', 'analise_planos_submissoes',
             'analise_planos_arquivos', 'analise_planos_relatorio_exigencias', 'protocolo_dossies',
             'protocolo_movimentacoes', 'protocolo_comprovantes', 'protocolo_auditoria',
             'protocolo_movimentacao_itens', 'protocolo_aceites'],
            LIMPEZA_TESTES_CERTIFICADOS,
            ['cert_convalidacoes', 'csn_convalidacoes', 'documento_artefatos', 'financeiro_lancamentos',
             'financeiro_comprovantes', 'financeiro_historico_baixas', 'contratos',
             'embarcacoes_motores', 'clientes_embarcacoes']
        );
    }
    $contagens = [];
    foreach ($tabelas as $tabela) {
        $contagens[$tabela] = count($ids[$tabela] ?? []);
    }
    return [
        'ambiente' => defined('DB_NAME') ? DB_NAME : '',
        'modo' => $modo,
        'raizes' => $raizes,
        'ids' => $ids,
        'contagens' => $contagens,
        'total' => array_sum($contagens),
        'arquivos' => limpezaTestesArquivos($pdo, $ids, $modo),
        'clientes_preservados' => count($raizes['clientes']),
    ];
}

/** Lista raizes marcadas como teste (para a tela de previa). */
function limpezaTestesListarMarcados(PDO $pdo): array
{
    $clientes = $pdo->query("SELECT id, nome FROM clientes WHERE is_teste = 1 ORDER BY nome LIMIT 500")->fetchAll(PDO::FETCH_ASSOC);
    $embarcacoes = $pdo->query("SELECT id, nome FROM embarcacoes WHERE is_teste = 1 ORDER BY nome LIMIT 500")->fetchAll(PDO::FETCH_ASSOC);
    return ['clientes' => $clientes, 'embarcacoes' => $embarcacoes];
}

/**
 * Executa a limpeza. Exige backup verificavel (arquivo + sha256).
 * Banco em transacao; arquivos depois do commit; auditoria no fim.
 * Retorna o resultado para exibir e auditar. Nunca exclui clientes.
 */
function limpezaTestesExecutar(PDO $pdo, array $raizes, string $modo, array $backup, ?string $usuarioId): array
{
    if (empty($backup['arquivo']) || empty($backup['sha256'])) {
        throw new RuntimeException('Backup verificavel obrigatorio antes da limpeza.');
    }
    $previa = limpezaTestesPrevia($pdo, $raizes, $modo);
    $ids = $previa['ids'];
    $removidos = [];
    $pdo->beginTransaction();
    try {
        $excluir = static function (string $tabela, string $coluna = 'id') use ($pdo, $ids, &$removidos): void {
            $lista = $ids[$tabela] ?? [];
            if ($lista === []) {
                $removidos[$tabela] = 0;
                return;
            }
            $in = limpezaTestesIn($lista);
            $removidos[$tabela] = limpezaTestesExcluir($pdo, $tabela, "{$coluna} {$in['sql']}", $in['params']);
        };
        if ($previa['modo'] === LIMPEZA_TESTES_MODO_DOCUMENTOS) {
            foreach (['documento_artefatos', 'vistoria_anexos', 'analise_planos_arquivos', 'protocolo_comprovantes', 'financeiro_comprovantes'] as $tabela) {
                $excluir($tabela);
            }
        } else {
            // Ordem FK-segura: filhos antes dos pais. Clientes fora da lista.
            $ordem = [
                'analise_planos_relatorio_exigencias', 'analise_planos_arquivos',
                'analise_planos_agenda_historico', 'analise_planos_exigencias', 'analise_planos_historico',
                'analise_planos_itens', 'analise_planos_pareceres', 'analise_planos_submissoes',
                'cert_convalidacoes', 'csn_convalidacoes',
                'certificados_cht', 'certificados_cnarq', 'certificados_cnbl', 'certificados_csn',
                'certificados_lc', 'certificados_lp', 'certificados_nar',
                'protocolo_aceites', 'protocolo_movimentacao_itens', 'protocolo_auditoria',
                'protocolo_comprovantes', 'protocolo_movimentacoes', 'protocolo_dossies',
                'documento_artefatos',
                'vistoria_anexos', 'vistoria_checklist_respostas', 'vistoria_exigencias',
                'vistoria_retornos', 'vistoria_mobile_sync', 'vistorias',
                'ordens_servico', 'agendamentos', 'analises_planos',
                'financeiro_comprovantes', 'financeiro_historico_baixas', 'financeiro_lancamentos',
                'contratos', 'propostas_servicos', 'propostas_embarcacoes', 'propostas',
                'embarcacoes_motores', 'clientes_embarcacoes', 'embarcacoes',
            ];
            foreach ($ordem as $tabela) {
                $excluir($tabela, $tabela === 'vistoria_mobile_sync' ? 'operacao_id' : 'id');
            }
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
    $arquivos = limpezaTestesRemoverArquivos($previa['arquivos']);
    $total = array_sum($removidos);
    $resumo = sprintf(
        'Limpeza seletiva de testes (%s) em %s: %d registro(s) removido(s), %d arquivo(s) removido(s), %d falha(s) de arquivo, %d cliente(s) preservado(s). Backup: %s (sha256 %s). Raizes: %d cliente(s), %d embarcacao(oes).',
        $previa['modo'], $previa['ambiente'], $total, $arquivos['removidos'], count($arquivos['falhas']),
        $previa['clientes_preservados'], (string)($backup['arquivo'] ?? ''), (string)($backup['sha256'] ?? ''),
        count($raizes['clientes']), count($raizes['embarcacoes'])
    );
    if (!empty($arquivos['falhas'])) {
        $resumo .= ' Falhas de arquivo: ' . implode(' | ', array_slice($arquivos['falhas'], 0, 10));
    }
    if (function_exists('log_atividade')) {
        log_atividade('limpeza_testes', $resumo, $usuarioId);
    }
    return [
        'modo' => $previa['modo'],
        'removidos' => $removidos,
        'total_removido' => $total,
        'arquivos' => $arquivos,
        'backup' => $backup,
        'clientes_preservados' => $previa['clientes_preservados'],
        'resumo' => $resumo,
    ];
}

/** Marca (ou desmarca) um cliente/embarcacao como teste, por id explicito. */
function limpezaTestesMarcar(PDO $pdo, string $tipo, string $id, bool $marcar, ?string $usuarioId): bool
{
    $tabela = $tipo === 'cliente' ? 'clientes' : ($tipo === 'embarcacao' ? 'embarcacoes' : '');
    if ($tabela === '' || $id === '') {
        return false;
    }
    $stmt = $pdo->prepare("UPDATE `{$tabela}` SET is_teste = :valor WHERE id = :id");
    $stmt->execute([':valor' => $marcar ? 1 : 0, ':id' => $id]);
    $alterado = $stmt->rowCount() > 0;
    if ($alterado && function_exists('log_atividade')) {
        log_atividade('limpeza_testes_marcar', ($marcar ? 'Marcado como teste: ' : 'Desmarcado como teste: ') . $tabela . ' ' . $id, $usuarioId);
    }
    return $alterado;
}
