<?php
/**
 * Frente 4 (Prompt 05) - Calendario de vistorias por status REAL.
 *
 * A cor do calendario e consequencia de um estado salvo no banco, nunca
 * aleatoria e nunca por escritorio/filial. Regra configuravel em
 * configuracoes.calendario_regra_critica (JSON, migration 140).
 *
 * - normal (amarelo/laranja): agendamento normal, sem exigencia grave.
 * - critica (vermelho): exigencia grave A/S pendente, vistoria em
 *   RETORNO_AS/REPROVADA, ou retorno de exigencias pendente.
 * - resolvida (verde): vistoria APROVADA/APROVADA_COM_EXIGENCIAS sem
 *   A/S pendente e com exigencias ja registradas, ou retorno CONCLUIDO.
 *
 * NAO existe status literal "S": a fala ambigua da reuniao (~02:19 v3)
 * nao virou regra. A condicao critica usa a exigencia A/S
 * (antes_de_suspender=1, conforme='nao', status_item <> 'cumprida'),
 * conceito ja existente no sistema ("A/S - Antes de suspender").
 * A confirmacao exata da regra com a operacao segue pendente.
 *
 * Toda situacao tem rotulo de texto e icone junto da cor (WCAG AA:
 * a informacao nunca depende so da percepcao cromatica).
 */

/** Rotulos, icones e classes CSS das tres situacoes do calendario. */
function calendarioSituacoes(): array
{
    return [
        'normal' => [
            'label' => 'Normal',
            'icone' => 'fa-calendar-check',
            'classe' => 'cal-normal',
        ],
        'critica' => [
            'label' => 'Exigência grave (A/S) — reagendar',
            'icone' => 'fa-triangle-exclamation',
            'classe' => 'cal-critica',
        ],
        'resolvida' => [
            'label' => 'Exigência resolvida',
            'icone' => 'fa-circle-check',
            'classe' => 'cal-resolvida',
        ],
    ];
}

/** Regra padrao quando a chave configuravel nao existe ou e invalida. */
function calendarioRegraPadrao(): array
{
    return [
        'critica' => ['exigencia_as_pendente', 'vistoria_retorno_as_ou_reprovada', 'retorno_exigencias_pendente'],
        'resolvida' => ['vistoria_aprovada_com_exigencias_resolvidas', 'retorno_concluido'],
    ];
}

/** Le a regra configuravel; em qualquer falha, usa o padrao. */
function calendarioRegra(PDO $pdo): array
{
    try {
        $stmt = $pdo->prepare('SELECT valor FROM configuracoes WHERE chave = :chave LIMIT 1');
        $stmt->execute([':chave' => 'calendario_regra_critica']);
        $valor = $stmt->fetchColumn();
        if (is_string($valor) && $valor !== '') {
            $regra = json_decode($valor, true);
            if (is_array($regra) && !empty($regra['critica']) && !empty($regra['resolvida'])) {
                return [
                    'critica' => array_values(array_map('strval', (array)$regra['critica'])),
                    'resolvida' => array_values(array_map('strval', (array)$regra['resolvida'])),
                ];
            }
        }
    } catch (Throwable $e) {
        error_log('Erro ao ler regra do calendario: ' . $e->getMessage());
    }
    return calendarioRegraPadrao();
}

/**
 * Classifica um agendamento a partir dos sinalizadores calculados em SQL.
 * $linha deve trazer: vistoria_status, retorno_tipo, retorno_status,
 * as_pendente (0/1), tem_exigencias (0/1).
 */
function calendarioClassificar(array $linha, array $regra): array
{
    $situacoes = calendarioSituacoes();
    $criticas = $regra['critica'] ?? [];
    $resolvidas = $regra['resolvida'] ?? [];
    $vistoriaStatus = strtoupper((string)($linha['vistoria_status'] ?? ''));
    $retornoTipo = strtoupper((string)($linha['retorno_tipo'] ?? ''));
    $retornoStatus = strtoupper((string)($linha['retorno_status'] ?? ''));
    $asPendente = !empty($linha['as_pendente']);
    $temExigencias = !empty($linha['tem_exigencias']);

    $ehCritica =
        (in_array('exigencia_as_pendente', $criticas, true) && $asPendente)
        || (in_array('vistoria_retorno_as_ou_reprovada', $criticas, true)
            && in_array($vistoriaStatus, ['RETORNO_AS', 'REPROVADA'], true))
        || (in_array('retorno_exigencias_pendente', $criticas, true)
            && $retornoTipo === 'EXIGENCIAS'
            && in_array($retornoStatus, ['PENDENTE_AGENDAMENTO', 'AGENDADO'], true));
    if ($ehCritica) {
        $motivo = $asPendente
            ? 'Exigência A/S pendente'
            : ($vistoriaStatus === 'RETORNO_AS'
                ? 'Retorno A/S necessário'
                : ($vistoriaStatus === 'REPROVADA'
                    ? 'Vistoria reprovada'
                    : 'Retorno de exigências pendente'));
        return array_merge($situacoes['critica'], ['situacao' => 'critica', 'motivo' => $motivo]);
    }

    $ehResolvida =
        (in_array('vistoria_aprovada_com_exigencias_resolvidas', $resolvidas, true)
            && in_array($vistoriaStatus, ['APROVADA', 'APROVADA_COM_EXIGENCIAS'], true)
            && !$asPendente && $temExigencias)
        || (in_array('retorno_concluido', $resolvidas, true) && $retornoStatus === 'CONCLUIDO');
    if ($ehResolvida) {
        return array_merge($situacoes['resolvida'], ['situacao' => 'resolvida', 'motivo' => 'Pendência resolvida']);
    }

    return array_merge($situacoes['normal'], ['situacao' => 'normal', 'motivo' => 'Agendamento normal']);
}

/**
 * Registra um reagendamento no historico (tabela agendamentos_historico).
 * So grava quando a data ou a hora realmente mudou. Devolve true se gravou.
 * Deve ser chamado dentro da mesma transacao da atualizacao do agendamento.
 */
function registrarHistoricoAgendamento(PDO $pdo, string $agendamentoId, ?string $dataAnterior, ?string $horaAnterior, ?string $dataNova, ?string $horaNova, string $motivo, ?string $usuarioId): bool
{
    $dataAnterior = $dataAnterior !== '' ? $dataAnterior : null;
    $horaAnterior = $horaAnterior !== '' ? substr((string)$horaAnterior, 0, 5) : null;
    $dataNova = $dataNova !== '' ? $dataNova : null;
    $horaNova = $horaNova !== '' ? substr((string)$horaNova, 0, 5) : null;
    if ($dataAnterior === $dataNova && $horaAnterior === $horaNova) {
        return false;
    }
    $stmt = $pdo->prepare('INSERT INTO agendamentos_historico
        (id, agendamento_id, data_anterior, hora_anterior, data_nova, hora_nova, motivo, alterado_por)
        VALUES (UUID(), :agendamento, :data_ant, :hora_ant, :data_nova, :hora_nova, :motivo, :usuario)');
    $stmt->execute([
        ':agendamento' => $agendamentoId,
        ':data_ant' => $dataAnterior,
        ':hora_ant' => $horaAnterior,
        ':data_nova' => $dataNova,
        ':hora_nova' => $horaNova,
        ':motivo' => mb_substr(trim($motivo), 0, 500),
        ':usuario' => $usuarioId ?: null,
    ]);
    return true;
}
