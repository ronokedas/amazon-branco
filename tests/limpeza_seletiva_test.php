<?php
/**
 * Frente 5 / Prompt 14: limpeza seletiva de dados de teste.
 * Teste estatico das travas da rotina (nao toca no banco). O teste vivo
 * com registros reais esta em limpeza_seletiva_live_test.php.
 */

function assertLimpezaSeletiva(bool $condicao, string $mensagem): void
{
    if (!$condicao) {
        throw new RuntimeException($mensagem);
    }
}

$codigo = file_get_contents(__DIR__ . '/../includes/limpeza_testes.php');
$actions = file_get_contents(__DIR__ . '/../modules/configuracoes/backup_actions.php');
$embActions = file_get_contents(__DIR__ . '/../modules/embarcacoes/actions.php');
$embForm = file_get_contents(__DIR__ . '/../modules/embarcacoes/form.php');

assertLimpezaSeletiva($codigo !== false, 'Nao foi possivel ler includes/limpeza_testes.php.');
assertLimpezaSeletiva($actions !== false, 'Nao foi possivel ler backup_actions.php.');
assertLimpezaSeletiva($embActions !== false, 'Nao foi possivel ler embarcacoes/actions.php.');
assertLimpezaSeletiva($embForm !== false, 'Nao foi possivel ler embarcacoes/form.php.');

// 1. Escopo so por marcador + linhagem, nunca por nome.
assertLimpezaSeletiva(
    str_contains($codigo, 'WHERE is_teste = 1'),
    'O resolvedor de raizes nao exige is_teste = 1.'
);
assertLimpezaSeletiva(
    preg_match("/LIKE\s+'%TESTE%'/i", $codigo) === 0
    && preg_match('/str_contains\([^)]*TESTE/i', $codigo) === 0,
    'A limpeza usa o nome com TESTE como criterio.'
);
foreach (['cliente_id', 'embarcacao_id', 'proposta_id', 'vistoria_id', 'analise_id', 'dossie_id'] as $coluna) {
    assertLimpezaSeletiva(
        str_contains($codigo, $coluna),
        "A derivacao por linhagem nao usa {$coluna}."
    );
}

// 2. Clientes fora da ordem de exclusao; nenhum DELETE sem WHERE.
$posOrdem = strpos($codigo, "\$ordem = [");
assertLimpezaSeletiva($posOrdem !== false, 'Ordem de exclusao nao encontrada.');
$ordem = substr($codigo, (int)$posOrdem, (int)strpos($codigo, '];', (int)$posOrdem) - (int)$posOrdem);
assertLimpezaSeletiva(
    strpos($ordem, "'clientes'") === false && strpos($ordem, "'usuarios'") === false
    && strpos($ordem, "'configuracoes'") === false && strpos($ordem, "'logs_atividade'") === false,
    'A ordem de exclusao inclui tabela que nunca pode ser excluida.'
);
assertLimpezaSeletiva(
    preg_match('/DELETE FROM[^W]*;/', $codigo) === 0,
    'Existe DELETE sem WHERE na rotina.'
);

// 3. Modos, backup obrigatorio, transacao e auditoria.
assertLimpezaSeletiva(
    str_contains($codigo, 'LIMPEZA_TESTES_MODO_DOCUMENTOS')
    && str_contains($codigo, 'LIMPEZA_TESTES_MODO_REGISTROS'),
    'Os modos documentos/registros nao existem.'
);
assertLimpezaSeletiva(
    str_contains($codigo, 'beginTransaction') && str_contains($codigo, 'rollBack'),
    'A execucao nao usa transacao com rollback.'
);
assertLimpezaSeletiva(
    str_contains($codigo, "empty(\$backup['arquivo'])"),
    'A execucao nao exige backup antes de limpar.'
);
assertLimpezaSeletiva(
    str_contains($codigo, "log_atividade('limpeza_testes'"),
    'A execucao nao audita em logs_atividade.'
);
assertLimpezaSeletiva(
    str_contains($codigo, 'clientes_preservados'),
    'O resultado nao informa clientes preservados.'
);

// 4. Arquivos restritos a diretorios permitidos e MinIO do escopo.
assertLimpezaSeletiva(
    str_contains($codigo, 'fora dos diretorios permitidos'),
    'A remocao de arquivos nao trava fora dos diretorios permitidos.'
);
assertLimpezaSeletiva(
    str_contains($codigo, 'deleteObject'),
    'A remocao de objetos MinIO nao existe.'
);
assertLimpezaSeletiva(
    str_contains($codigo, "'externo'") && str_contains($codigo, 'ignorados'),
    'URL externa nao e tratada como nao removivel.'
);

// 5. Marcacao de teste na origem (preenchimento rapido) e na tela.
assertLimpezaSeletiva(
    str_contains($embForm, 'origem_dados_teste'),
    'O formulario de embarcacao nao marca a origem de dados de teste.'
);
assertLimpezaSeletiva(
    str_contains($embActions, ':is_teste') && str_contains($embActions, 'dadosTesteEmbarcacoesAtivos'),
    'O salvar de embarcacao nao grava is_teste na criacao por dados de teste.'
);
assertLimpezaSeletiva(
    str_contains($actions, "'marcar_teste'"),
    'A acao marcar_teste nao existe.'
);

// 6. Tabelas sem coluna id usam a chave propria (vistoria_mobile_sync).
assertLimpezaSeletiva(
    strpos($codigo, 'SELECT id FROM vistoria_mobile_sync') === false,
    'O escopo busca id em vistoria_mobile_sync, que nao tem essa coluna.'
);
assertLimpezaSeletiva(
    str_contains($codigo, 'operacao_id'),
    'A chave operacao_id de vistoria_mobile_sync nao e tratada.'
);
assertLimpezaSeletiva(
    str_contains($codigo, "certificados_nar") && str_contains($codigo, 'temVistoria'),
    'O caso certificados_nar (sem vistoria_id) nao e tratado.'
);

echo "limpeza_seletiva_test: OK\n";
