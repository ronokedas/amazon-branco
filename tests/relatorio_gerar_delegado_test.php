<?php
/**
 * Teste: permissao explicita 'relatorio_gerar' e geracao delegada de relatorio.
 *
 * Valida podeGerarRelatorio():
 * 1. Vistoriador atribuido com perfil explicito gera como AUTOR.
 * 2. Usuario nao atribuido com 'relatorio_gerar' explicita gera como DELEGADO.
 * 3. Usuario sem a permissao e negado.
 * 4. Agendamento sem vistoriador atribuido nega qualquer geracao.
 * 5. Relatorio de cumprimento (retorno A/S) nao aceita geracao delegada.
 * 6. Agendamento inexistente nega.
 * 7. Revogar 'relatorio_gerar' do autor bloqueia ate o autor.
 *
 * Nao toca em regras comerciais nem em calculos. Limpa todos os fixtures.
 */
require_once __DIR__ . '/../config.php';
ini_set('display_errors', '1');
error_reporting(E_ALL);
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

function assertGerar(bool $cond, string $msg): void {
    if (!$cond) throw new RuntimeException('FALHA: ' . $msg);
    echo "  [OK] {$msg}\n";
}

$sufixo = bin2hex(random_bytes(4));

$autorId = gerarUUID();
$delegadoId = gerarUUID();
$semPermId = gerarUUID();

$insUsuario = $pdo->prepare("INSERT INTO usuarios (id, nome, email, senha_hash, cargo, ativo) VALUES (:id, :nome, :email, 'hash', :cargo, 1)");
$insUsuario->execute([':id' => $autorId, ':nome' => 'Vistoriador Teste Gerar', ':email' => "vist-gerar-{$sufixo}@teste.com", ':cargo' => 'VISTORIADOR']);
$insUsuario->execute([':id' => $delegadoId, ':nome' => 'Delegado Teste Gerar', ':email' => "delegado-gerar-{$sufixo}@teste.com", ':cargo' => 'VENDEDOR']);
$insUsuario->execute([':id' => $semPermId, ':nome' => 'Sem Perm Teste Gerar', ':email' => "semperm-gerar-{$sufixo}@teste.com", ':cargo' => 'VENDEDOR']);

aplicarPermissoesPadraoUsuario($pdo, $autorId, 'VISTORIADOR');
aplicarPermissoesPadraoUsuario($pdo, $delegadoId, 'VENDEDOR');
aplicarPermissoesPadraoUsuario($pdo, $semPermId, 'VENDEDOR');
// Concessao explicita e auditavel ao delegado (o padrao de VENDEDOR nao inclui).
$pdo->prepare("UPDATE usuario_permissoes SET permitido = 1 WHERE usuario_id = :id AND permissao = 'relatorio_gerar'")->execute([':id' => $delegadoId]);

// Fixtures com nome "teste" (base local; nunca producao).
$clienteId = gerarUUID();
$docTeste = sprintf('%02d.%03d.%03d/%04d-%02d', mt_rand(10, 99), mt_rand(100, 999), mt_rand(100, 999), 1, mt_rand(10, 99));
$pdo->prepare("INSERT INTO clientes (id, nome, cpf_cnpj, email, telefone, status, criado_em) VALUES (?, 'Cliente teste relatorio gerar', ?, 'teste-relatorio-gerar@teste.com.br', '91988880000', 'ATIVO', NOW())")->execute([$clienteId, $docTeste]);

$embarcacaoId = gerarUUID();
$pdo->prepare("INSERT INTO embarcacoes (id, nome, cliente_id, tipo, area_navegacao, arqueacao_bruta, porte_bruto, ativo, criado_em) VALUES (?, 'Embarcacao teste relatorio gerar', ?, 'CARGA_GERAL', 'INTERIOR', 110.00, 250.00, 1, NOW())")->execute([$embarcacaoId, $clienteId]);

$insAg = $pdo->prepare("INSERT INTO agendamentos (id, embarcacao_id, cliente_id, vistoriador_id, relatorio_origem_id, tipo_vistoria, status, criado_por) VALUES (:id, :emb, :cli, :vist, :origem, 'Vistoria Flutuando', 'pendente', :criado)");
$agId = gerarUUID();
$insAg->execute([':id' => $agId, ':emb' => $embarcacaoId, ':cli' => $clienteId, ':vist' => $autorId, ':origem' => null, ':criado' => $autorId]);
$agSemVistId = gerarUUID();
$insAg->execute([':id' => $agSemVistId, ':emb' => $embarcacaoId, ':cli' => $clienteId, ':vist' => null, ':origem' => null, ':criado' => $autorId]);

// Origem para o agendamento de cumprimento (retorno A/S).
$vistoriaOrigemId = gerarUUID();
$pdo->prepare("INSERT INTO vistorias (id, numero, embarcacao_id, pessoa_id, agendamento_id, data_vistoria, status, criado_por) VALUES (?, ?, ?, ?, ?, CURDATE(), 'APROVADA', ?)")->execute([$vistoriaOrigemId, 'TESTE-REL-' . $sufixo, $embarcacaoId, $clienteId, $agId, $autorId]);
$agCumprId = gerarUUID();
$insAg->execute([':id' => $agCumprId, ':emb' => $embarcacaoId, ':cli' => $clienteId, ':vist' => $autorId, ':origem' => $vistoriaOrigemId, ':criado' => $autorId]);

echo "1. Autor (vistoriador atribuido) gera como AUTOR...\n";
$r = podeGerarRelatorio($pdo, $autorId, $agId);
assertGerar($r['permitido'] === true && $r['modo'] === 'AUTOR', 'Autor permitido com modo AUTOR');
assertGerar($r['vistoriador_id'] === $autorId, 'Autoria tecnica e o vistoriador atribuido');

echo "2. Delegado autorizado gera como DELEGADO...\n";
$r = podeGerarRelatorio($pdo, $delegadoId, $agId);
assertGerar($r['permitido'] === true && $r['modo'] === 'DELEGADO', 'Delegado com relatorio_gerar permitido com modo DELEGADO');
assertGerar($r['vistoriador_id'] === $autorId, 'Delegado nao vira autor: vistoriador_id continua o atribuido');

echo "3. Usuario sem permissao e negado...\n";
$r = podeGerarRelatorio($pdo, $semPermId, $agId);
assertGerar($r['permitido'] === false && $r['modo'] === null, 'Sem relatorio_gerar: negado');

echo "4. Agendamento sem vistoriador nega qualquer geracao...\n";
$r = podeGerarRelatorio($pdo, $delegadoId, $agSemVistId);
assertGerar($r['permitido'] === false, 'Sem vistoriador atribuido: negado ate para delegado');

echo "5. Cumprimento (retorno A/S) nao aceita geracao delegada...\n";
$r = podeGerarRelatorio($pdo, $delegadoId, $agCumprId);
assertGerar($r['permitido'] === false, 'Delegado nao gera relatorio de cumprimento');
$r = podeGerarRelatorio($pdo, $autorId, $agCumprId);
assertGerar($r['permitido'] === true && $r['modo'] === 'AUTOR', 'Autor continua podendo gerar o cumprimento');

echo "6. Agendamento inexistente nega...\n";
$r = podeGerarRelatorio($pdo, $autorId, gerarUUID());
assertGerar($r['permitido'] === false, 'Agendamento inexistente: negado');

echo "7. Revogar relatorio_gerar bloqueia ate o autor...\n";
$pdo->prepare("UPDATE usuario_permissoes SET permitido = 0 WHERE usuario_id = :id AND permissao = 'relatorio_gerar'")->execute([':id' => $autorId]);
$r = podeGerarRelatorio($pdo, $autorId, $agId);
assertGerar($r['permitido'] === false, 'Autor com permissao revogada: negado');
$pdo->prepare("UPDATE usuario_permissoes SET permitido = 1 WHERE usuario_id = :id AND permissao = 'relatorio_gerar'")->execute([':id' => $autorId]);

echo "8. temPermissaoUsuario reflete a matriz...\n";
assertGerar(temPermissaoUsuario($pdo, $autorId, 'relatorio_gerar') === true, 'Autor tem relatorio_gerar');
assertGerar(temPermissaoUsuario($pdo, $delegadoId, 'relatorio_gerar') === true, 'Delegado tem relatorio_gerar por concessao explicita');
assertGerar(temPermissaoUsuario($pdo, $semPermId, 'relatorio_gerar') === false, 'Sem permissao nao tem relatorio_gerar');

// Limpeza dos fixtures (ordem respeita as FKs).
$pdo->prepare("DELETE FROM agendamentos WHERE id IN (?, ?, ?)")->execute([$agId, $agSemVistId, $agCumprId]);
$pdo->prepare("DELETE FROM vistorias WHERE id = ?")->execute([$vistoriaOrigemId]);
$pdo->prepare("DELETE FROM embarcacoes WHERE id = ?")->execute([$embarcacaoId]);
$pdo->prepare("DELETE FROM clientes WHERE id = ?")->execute([$clienteId]);
$pdo->prepare("DELETE FROM usuarios WHERE id IN (?, ?, ?)")->execute([$autorId, $delegadoId, $semPermId]);

echo "\nTODOS OS TESTES DE GERACAO DELEGADA DE RELATORIO PASSARAM (100% OK)!\n";
