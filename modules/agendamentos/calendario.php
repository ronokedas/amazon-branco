<?php
/**
 * Calendario mensal de vistorias por status REAL (Frente 4, Prompt 05).
 * A cor de cada agendamento vem de calendarioClassificar() - nunca aleatoria.
 * Amarelo = normal, vermelho = exigencia grave (A/S) que exige correcao e
 * reagendamento, verde = exigencia resolvida. Cada evento mostra rotulo e
 * icone junto da cor. Reagendamentos ficam em agendamentos_historico.
 */
require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/agenda_calendario.php';

verificar_sessao();
$cargo = getCargo();
exigirAcesso('agendamentos');

$usuario_id = $_SESSION['usuario_id'];
$mesParam = trim($_GET['mes'] ?? '');
if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $mesParam)) {
    $mesParam = date('Y-m');
}
$visoesValidas = ['mes', 'semana', 'dia'];
$visao = trim($_GET['visao'] ?? 'mes');
if (!in_array($visao, $visoesValidas, true)) {
    $visao = 'mes';
}
$dataParam = trim($_GET['data'] ?? '');
if (!preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/', $dataParam)) {
    $dataParam = ($visao === 'mes' ? $mesParam . '-01' : date('Y-m-d'));
}
try {
    $ancora = new DateTimeImmutable($dataParam);
} catch (Throwable $e) {
    $ancora = new DateTimeImmutable();
    $dataParam = $ancora->format('Y-m-d');
}
if ($visao === 'mes') {
    $ancora = new DateTimeImmutable($mesParam . '-01');
    $dataParam = $ancora->format('Y-m-d');
}
$filtro_vistoriador = trim($_GET['vistoriador'] ?? '');
$filtro_situacao = trim($_GET['situacao'] ?? '');
$situacoes = calendarioSituacoes();
if (!isset($situacoes[$filtro_situacao])) {
    $filtro_situacao = '';
}

$mesesPt = [1 => 'janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];
$diasSemanaPt = [0 => 'domingo', 1 => 'segunda-feira', 2 => 'terça-feira', 3 => 'quarta-feira', 4 => 'quinta-feira', 5 => 'sexta-feira', 6 => 'sábado'];
$primeiroDia = new DateTimeImmutable($mesParam . '-01');
if ($visao === 'mes') {
    // Grade completa: do domingo anterior ao dia 1 até o sábado posterior ao último dia.
    $inicioConsulta = $primeiroDia->modify('-' . (int)$primeiroDia->format('w') . ' days');
    $ultimoDiaMes = $primeiroDia->modify('last day of this month');
    $fimConsulta = $ultimoDiaMes->modify('+' . (6 - (int)$ultimoDiaMes->format('w')) . ' days');
    $tituloPeriodo = ucfirst($mesesPt[(int)$primeiroDia->format('n')]) . ' de ' . $primeiroDia->format('Y');
    $anterior = ['visao' => 'mes', 'mes' => $primeiroDia->modify('-1 month')->format('Y-m')];
    $seguinte = ['visao' => 'mes', 'mes' => $primeiroDia->modify('+1 month')->format('Y-m')];
} elseif ($visao === 'semana') {
    $inicioConsulta = $ancora->modify('-' . (int)$ancora->format('w') . ' days');
    $fimConsulta = $inicioConsulta->modify('+6 days');
    if ($inicioConsulta->format('Y-m') === $fimConsulta->format('Y-m')) {
        $tituloPeriodo = 'Semana de ' . (int)$inicioConsulta->format('j') . ' a ' . (int)$fimConsulta->format('j') . ' de ' . $mesesPt[(int)$fimConsulta->format('n')] . ' de ' . $fimConsulta->format('Y');
    } else {
        $tituloPeriodo = 'Semana de ' . (int)$inicioConsulta->format('j') . ' de ' . $mesesPt[(int)$inicioConsulta->format('n')] . ' a ' . (int)$fimConsulta->format('j') . ' de ' . $mesesPt[(int)$fimConsulta->format('n')] . ' de ' . $fimConsulta->format('Y');
    }
    $anterior = ['visao' => 'semana', 'data' => $ancora->modify('-7 days')->format('Y-m-d')];
    $seguinte = ['visao' => 'semana', 'data' => $ancora->modify('+7 days')->format('Y-m-d')];
} else {
    $inicioConsulta = $ancora;
    $fimConsulta = $ancora;
    $tituloPeriodo = ucfirst($diasSemanaPt[(int)$ancora->format('w')]) . ', ' . (int)$ancora->format('j') . ' de ' . $mesesPt[(int)$ancora->format('n')] . ' de ' . $ancora->format('Y');
    $anterior = ['visao' => 'dia', 'data' => $ancora->modify('-1 day')->format('Y-m-d')];
    $seguinte = ['visao' => 'dia', 'data' => $ancora->modify('+1 day')->format('Y-m-d')];
}
$tituloMes = $tituloPeriodo;
$inicioMes = $inicioConsulta->format('Y-m-d');
$fimMes = $fimConsulta->format('Y-m-d');

// Escopo por perfil: mesmo criterio da listagem de agendamentos.
$where = [];
$params = [':inicio' => $inicioMes, ':fim' => $fimMes];
$escopoVistIds = null;
if ($cargo === 'VISTORIADOR') {
    $uEmail = trim((string)($_SESSION['usuario_email'] ?? ''));
    $vistoriadorIds = array_values(array_filter([$usuario_id]));
    if ($uEmail !== '') {
        try {
            $stmtIds = $pdo->prepare('SELECT id FROM usuarios WHERE email = :mail');
            $stmtIds->execute([':mail' => $uEmail]);
            $idsEncontrados = $stmtIds->fetchAll(PDO::FETCH_COLUMN);
            if (!empty($idsEncontrados)) {
                $vistoriadorIds = array_values(array_unique(array_merge($vistoriadorIds, $idsEncontrados)));
            }
        } catch (Throwable $e) {
        }
    }
    $escopoVistIds = "'" . implode("','", array_map('addslashes', $vistoriadorIds)) . "'";
    $where[] = "(a.vistoriador_id IN ({$escopoVistIds}) OR a.vistoriador_id IS NULL)";
    $filtro_vistoriador = '';
}

if ($cargo === 'ANALISTA') {
    $uEmail = trim((string)($_SESSION['usuario_email'] ?? ''));
    $analistaIds = array_values(array_filter([$usuario_id]));
    if ($uEmail !== '') {
        try {
            $stmtIds = $pdo->prepare('SELECT id FROM usuarios WHERE email = :mail');
            $stmtIds->execute([':mail' => $uEmail]);
            $idsEncontrados = $stmtIds->fetchAll(PDO::FETCH_COLUMN);
            if (!empty($idsEncontrados)) {
                $analistaIds = array_values(array_unique(array_merge($analistaIds, $idsEncontrados)));
            }
        } catch (Throwable $e) {
        }
    }
    $escopoAnaIds = "'" . implode("','", array_map('addslashes', $analistaIds)) . "'";
    $where[] = "(a.analista_id IN ({$escopoAnaIds}) OR (a.analista_id IS NULL AND (a.tipo_vistoria LIKE '%Análise%' OR a.tipo_vistoria LIKE '%Analise%')))";
}
if ($filtro_vistoriador !== '' && $cargo !== 'VISTORIADOR') {
    $where[] = 'a.vistoriador_id = :vistoriador';
    $params[':vistoriador'] = $filtro_vistoriador;
}

$regra = calendarioRegra($pdo);
$eventos = [];
$semData = [];
$vistoriadores = [];
try {
    $vistoriadores = $pdo->query("SELECT id, nome FROM usuarios WHERE cargo = 'VISTORIADOR' AND ativo = 1 ORDER BY nome")->fetchAll(PDO::FETCH_ASSOC);
    $sqlBase = "SELECT a.id, a.data_vistoria, a.hora_vistoria, a.local, a.tipo_vistoria, a.status,
            c.nome AS cliente_nome, e.nome AS embarcacao_nome, u.nome AS vistoriador_nome,
            v.id AS vistoria_id, v.status AS vistoria_status, v.numero AS vistoria_numero,
            vr.tipo AS retorno_tipo, vr.status AS retorno_status,
            EXISTS(SELECT 1 FROM vistoria_exigencias ve WHERE ve.vistoria_id = v.id AND ve.antes_de_suspender = 1 AND ve.conforme = 'nao' AND ve.status_item <> 'cumprida') AS as_pendente,
            EXISTS(SELECT 1 FROM vistoria_exigencias ve WHERE ve.vistoria_id = v.id) AS tem_exigencias
        FROM agendamentos a
        LEFT JOIN vistorias v ON v.id = (
            SELECT v2.id FROM vistorias v2 WHERE v2.agendamento_id = a.id
            ORDER BY v2.criado_em DESC, v2.id DESC LIMIT 1
        )
        LEFT JOIN clientes c ON a.cliente_id = c.id
        LEFT JOIN embarcacoes e ON a.embarcacao_id = e.id
        LEFT JOIN usuarios u ON a.vistoriador_id = u.id
        LEFT JOIN vistoria_retornos vr ON vr.agendamento_id = a.id";
    $whereMes = array_merge($where, ["a.data_vistoria BETWEEN :inicio AND :fim", "a.status <> 'cancelado'"]);
    $stmt = $pdo->prepare($sqlBase . ' WHERE ' . implode(' AND ', $whereMes) . ' ORDER BY a.data_vistoria, a.hora_vistoria');
    $stmt->execute($params);
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $linha) {
        $linha['classificacao'] = calendarioClassificar($linha, $regra);
        if ($filtro_situacao === '' || $linha['classificacao']['situacao'] === $filtro_situacao) {
            $eventos[$linha['data_vistoria']][] = $linha;
        }
    }
    $whereSemData = array_merge($where, ["a.data_vistoria IS NULL", "a.status IN ('pendente','confirmado','em_andamento')"]);
    $paramsSemData = $params;
    unset($paramsSemData[':inicio'], $paramsSemData[':fim']);
    $stmtSemData = $pdo->prepare($sqlBase . ' WHERE ' . implode(' AND ', $whereSemData) . ' ORDER BY a.created_at DESC');
    $stmtSemData->execute($paramsSemData);
    foreach ($stmtSemData->fetchAll(PDO::FETCH_ASSOC) as $linha) {
        $linha['classificacao'] = calendarioClassificar($linha, $regra);
        if ($filtro_situacao === '' || $linha['classificacao']['situacao'] === $filtro_situacao) {
            $semData[] = $linha;
        }
    }
} catch (Throwable $e) {
    error_log('Erro ao carregar calendario: ' . $e->getMessage());
    $eventos = [];
    $semData = [];
}

$totalEventos = array_sum(array_map('count', $eventos));
$totaisSituacao = ['normal' => 0, 'critica' => 0, 'resolvida' => 0];
foreach ($eventos as $diaEventos) {
    foreach ($diaEventos as $ev) {
        $totaisSituacao[$ev['classificacao']['situacao']]++;
    }
}
$calUrl = function (array $novos = []) use ($mesParam, $visao, $dataParam, $filtro_vistoriador, $filtro_situacao): string {
    $q = ['visao' => $visao, 'mes' => $mesParam];
    if ($visao !== 'mes') $q['data'] = $dataParam;
    if ($filtro_vistoriador !== '') $q['vistoriador'] = $filtro_vistoriador;
    if ($filtro_situacao !== '') $q['situacao'] = $filtro_situacao;
    foreach ($novos as $k => $v) {
        if ($v === null || $v === '') unset($q[$k]);
        else $q[$k] = $v;
    }
    return APP_URL . 'agendamentos/calendario' . ($q ? '?' . http_build_query($q) : '');
};

$titulo_page = 'Calendário de Vistorias - Amazon Certificadora';
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
?>

<style>
.cal-page { max-width: none; width: 100%; margin: 0 auto; }
.cal-page h1 { font-size: 1.4rem; color: #0f172a; margin: 0; }
.cal-page .cal-subtitle { color: #475569; font-size: .9rem; margin: 4px 0 0; }
.cal-nav { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; margin: 18px 0 12px; }
.cal-nav a, .cal-nav button { display: inline-flex; align-items: center; gap: 6px; background: #fff; border: 1px solid #cbd5e1; color: #0f172a; border-radius: 8px; padding: 7px 12px; font-size: .85rem; font-weight: 700; text-decoration: none; cursor: pointer; }
.cal-nav a:hover { background: #f8fafc; }
.cal-nav .cal-mes-atual { font-size: 1.05rem; font-weight: 800; color: #0f172a; text-transform: capitalize; margin: 0 6px; }
.cal-filtros { display: flex; gap: 10px; flex-wrap: wrap; align-items: center; background: #fff; border: 1px solid #e2e8f0; border-radius: 10px; padding: 7px 12px; margin-bottom: 8px; }
.cal-filtros label { display: flex; flex-direction: row; align-items: center; gap: 6px; font-size: .8rem; font-weight: 700; color: #334155; }
.cal-filtros select, .cal-filtros input[type=month] { height: 30px; border: 1px solid #cbd5e1; border-radius: 7px; padding: 0 8px; font-size: .85rem; color: #0f172a; background: #fff; }
.cal-legenda { display: flex; gap: 8px; flex-wrap: wrap; margin-bottom: 8px; }
.cal-legenda .cal-chip { display: inline-flex; align-items: center; gap: 6px; border-radius: 999px; padding: 5px 11px; font-size: .8rem; font-weight: 700; border: 1px solid transparent; }
.cal-normal { background: #fbbf24; color: #78350f; border-color: #d97706; }
.cal-critica { background: #fee2e2; color: #991b1b; border-color: #dc2626; }
.cal-resolvida { background: #dcfce7; color: #065f46; border-color: #059669; }
.cal-toolbar { display: flex; align-items: center; gap: 12px; flex-wrap: wrap; margin: 4px 0 14px; }
.cal-semdata-chip { display: inline-flex; align-items: center; gap: 6px; background: #fff; border: 1px solid #cbd5e1; color: #0f172a; border-radius: 8px; padding: 7px 12px; font-size: .85rem; font-weight: 700; text-decoration: none; }
.cal-semdata-chip:hover { background: #f8fafc; }
.cal-semdata-chip strong { color: #b45309; }
.cal-toolbar-centro { display: flex; align-items: center; gap: 8px; margin: 0 auto; }
.cal-toolbar-centro .cal-mes-atual { font-size: 1.05rem; font-weight: 800; color: #0f172a; margin: 0 4px; }
.cal-seta { display: inline-flex; align-items: center; justify-content: center; width: 32px; height: 32px; background: #fff; border: 1px solid #cbd5e1; color: #0f172a; border-radius: 8px; text-decoration: none; }
.cal-seta:hover { background: #f8fafc; }
.cal-hoje { font-size: .82rem; font-weight: 700; color: #0f766e; text-decoration: none; padding: 6px 8px; }
.cal-view-switch { display: inline-flex; background: #fff; border: 1px solid #cbd5e1; border-radius: 8px; overflow: hidden; }
.cal-view-switch a { padding: 7px 14px; font-size: .85rem; font-weight: 700; color: #475569; text-decoration: none; }
.cal-view-switch a.active { background: #0f766e; color: #fff; }
.cal-view-switch a + a { border-left: 1px solid #cbd5e1; }
.cal-grid { display: grid; grid-template-columns: repeat(7, minmax(0, 1fr)); gap: 6px; }
.cal-dia-semana { text-align: center; font-size: .75rem; font-weight: 800; color: #475569; text-transform: uppercase; padding: 6px 0; }
.cal-dia { background: #fff; border: 1px solid #e2e8f0; border-radius: 8px; min-height: 102px; padding: 6px; display: flex; flex-direction: column; gap: 4px; }
.cal-dia--fora { background: #f8fafc; opacity: .65; }
.cal-dia--hoje { border: 2px solid #0f766e; }
.cal-dia-num { font-size: .8rem; font-weight: 800; color: #0f172a; text-align: right; }
.cal-dia--fora .cal-dia-num { color: #94a3b8; }
.cal-evento { display: block; border-radius: 6px; padding: 4px 6px; font-size: .72rem; line-height: 1.3; text-decoration: none; border: 1px solid transparent; border-left-width: 4px; }
.cal-evento:hover { filter: brightness(.97); }
.cal-evento strong { display: block; color: inherit; font-size: .74rem; text-transform: uppercase; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.cal-evento .cal-ev-meta { display: block; opacity: .9; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.cal-evento .cal-ev-resp { display: block; font-size: .68rem; opacity: .85; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.cal-evento .cal-ev-status { display: block; font-size: .66rem; font-weight: 700; opacity: .95; }
.cal-mais { font-size: .72rem; font-weight: 700; color: #0f766e; text-decoration: none; padding: 2px 4px; }
.cal-lista { background: #fff; border: 1px solid #e2e8f0; border-radius: 10px; margin-top: 18px; overflow-x: auto; }
.cal-lista table { width: 100%; border-collapse: collapse; font-size: .85rem; }
.cal-lista th, .cal-lista td { padding: 9px 10px; border-bottom: 1px solid #f1f5f9; text-align: left; color: #0f172a; vertical-align: top; }
.cal-lista th { background: #f8fafc; font-size: .75rem; text-transform: uppercase; color: #475569; }
.cal-lista h2 { font-size: 1rem; margin: 0; padding: 14px 14px 0; color: #0f172a; }
.cal-lista p { margin: 4px 14px 12px; color: #475569; font-size: .82rem; }
.cal-vazio { background: #fff; border: 1px dashed #cbd5e1; border-radius: 10px; padding: 22px; text-align: center; color: #475569; margin-top: 14px; }
.cal-regra { font-size: .78rem; color: #475569; margin-top: 14px; }
@media (max-width: 760px) { .cal-grid { grid-template-columns: repeat(7, minmax(86px, 1fr)); overflow-x: auto; } .cal-dia { min-height: 86px; } }
</style>

<main class="schedule-page cal-page">
    <header class="schedule-page-header">
        <div>
            <h1>Agendamentos</h1>
            <p>Organize as próximas vistorias e acompanhe cada compromisso.</p>
        </div>
        <?php if ($cargo !== 'VISTORIADOR'): ?>
            <a href="<?= APP_URL ?>agendamentos/form" class="schedule-new-button"><i class="fa-solid fa-plus"></i> Novo agendamento</a>
        <?php endif; ?>
    </header>

    <nav class="schedule-tabs" aria-label="Visualização de agendamentos">
        <a href="<?= APP_URL ?>agendamentos?visao=lista"><i class="fa-solid fa-list"></i> Lista</a>
        <a href="<?= APP_URL ?>agendamentos/calendario" class="active" aria-current="page"><i class="fa-solid fa-calendar-days"></i> Calendário</a>
    </nav>

    <div class="cal-toolbar">
        <a class="cal-semdata-chip" href="#sem-data" title="Ver agendamentos sem data definida"><i class="fa-regular fa-calendar-xmark"></i> Sem data definida (<strong><?= count($semData) ?> pendente<?= count($semData) === 1 ? '' : 's' ?></strong>) <i class="fa-solid fa-chevron-down"></i></a>
        <div class="cal-toolbar-centro">
            <a class="cal-seta" href="<?= h($calUrl($anterior)) ?>" aria-label="Período anterior"><i class="fa-solid fa-chevron-left"></i></a>
            <span class="cal-mes-atual"><?= h($tituloPeriodo) ?></span>
            <a class="cal-seta" href="<?= h($calUrl($seguinte)) ?>" aria-label="Próximo período"><i class="fa-solid fa-chevron-right"></i></a>
            <a class="cal-hoje" href="<?= h($calUrl(['visao' => $visao, 'mes' => date('Y-m'), 'data' => date('Y-m-d')])) ?>">Hoje</a>
        </div>
        <nav class="cal-view-switch" aria-label="Visão do calendário">
            <a href="<?= h($calUrl(['visao' => 'mes', 'data' => null])) ?>" class="<?= $visao === 'mes' ? 'active' : '' ?>" <?= $visao === 'mes' ? 'aria-current="page"' : '' ?>>Mês</a>
            <a href="<?= h($calUrl(['visao' => 'semana', 'data' => $dataParam])) ?>" class="<?= $visao === 'semana' ? 'active' : '' ?>" <?= $visao === 'semana' ? 'aria-current="page"' : '' ?>>Semana</a>
            <a href="<?= h($calUrl(['visao' => 'dia', 'data' => $dataParam])) ?>" class="<?= $visao === 'dia' ? 'active' : '' ?>" <?= $visao === 'dia' ? 'aria-current="page"' : '' ?>>Dia</a>
        </nav>
    </div>

    <form class="cal-filtros" method="get" action="<?= APP_URL ?>agendamentos/calendario">
        <input type="hidden" name="visao" value="<?= h($visao) ?>">
        <input type="hidden" name="mes" value="<?= h($mesParam) ?>">
        <?php if ($visao !== 'mes'): ?><input type="hidden" name="data" value="<?= h($dataParam) ?>"><?php endif; ?>
        <?php if ($cargo !== 'VISTORIADOR'): ?>
        <label>Vistoriador
            <select name="vistoriador">
                <option value="">Todos</option>
                <?php foreach ($vistoriadores as $vst): ?>
                <option value="<?= h($vst['id']) ?>" <?= $filtro_vistoriador === (string)$vst['id'] ? 'selected' : '' ?>><?= h($vst['nome']) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <?php endif; ?>
        <label>Situação
            <select name="situacao">
                <option value="">Todas</option>
                <?php foreach ($situacoes as $chave => $info): ?>
                <option value="<?= h($chave) ?>" <?= $filtro_situacao === $chave ? 'selected' : '' ?>><?= h($info['label']) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <button type="submit" class="cal-nav" style="margin:0;"><i class="fa-solid fa-filter"></i> Aplicar</button>
        <?php if ($filtro_vistoriador !== '' || $filtro_situacao !== ''): ?>
        <a href="<?= h($calUrl(['vistoriador' => null, 'situacao' => null])) ?>">Limpar filtros</a>
        <?php endif; ?>
    </form>

    <div class="cal-legenda" aria-label="Legenda de situações">
        <?php foreach ($situacoes as $chave => $info): ?>
        <span class="cal-chip <?= h($info['classe']) ?>"><i class="fa-solid <?= h($info['icone']) ?>"></i> <?= h($info['label']) ?> (<?= (int)$totaisSituacao[$chave] ?>)</span>
        <?php endforeach; ?>
        <span class="cal-chip" style="background:#fff;color:#475569;border-color:#cbd5e1;"><i class="fa-solid fa-circle-info"></i> <?= (int)$totalEventos ?> agendamento<?= $totalEventos === 1 ? '' : 's' ?> no período</span>
    </div>

    <?php
    $hojeIso = date('Y-m-d');
    $diasSemana = ['Dom', 'Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb'];
    $maxEventosCelula = $visao === 'semana' ? 3 : 2;
    $diaEventosDia = $eventos[$dataParam] ?? [];
    ?>
    <?php if ($visao === 'dia'): ?>
    <section class="cal-lista" aria-label="Agendamentos do dia" style="margin-top:0;">
        <h2><?= h($tituloPeriodo) ?></h2>
        <p><?= count($diaEventosDia) ?> agendamento<?= count($diaEventosDia) === 1 ? '' : 's' ?> neste dia — todos os compromissos, sem limite.</p>
        <?php if (empty($diaEventosDia)): ?>
        <p class="cal-vazio" style="border:0;">Nenhum agendamento neste dia.</p>
        <?php else: ?>
        <table>
            <thead><tr><th>Hora</th><th>Embarcação / Cliente</th><th>Tipo de vistoria</th><th>Vistoriador</th><th>Situação</th><th>Ação</th></tr></thead>
            <tbody>
            <?php foreach ($diaEventosDia as $ev): ?>
                <?php $cl = $ev['classificacao']; ?>
                <tr>
                    <td><strong><?= !empty($ev['hora_vistoria']) ? h(substr($ev['hora_vistoria'], 0, 5)) : 'Sem horário' ?></strong></td>
                    <td><strong><?= h($ev['embarcacao_nome'] ?: '—') ?></strong><br><small><?= h($ev['cliente_nome'] ?: '') ?></small></td>
                    <td><?= h($ev['tipo_vistoria'] ?: '—') ?></td>
                    <td><?= h($ev['vistoriador_nome'] ?: 'Sem Atribuir') ?></td>
                    <td><span class="cal-chip <?= h($cl['classe']) ?>"><i class="fa-solid <?= h($cl['icone']) ?>"></i> <?= h($cl['label']) ?></span><br><small><?= h($cl['motivo']) ?></small></td>
                    <td><a href="<?= APP_URL ?>vistorias/relatorio?agendamento_id=<?= urlencode($ev['id']) ?><?= !empty($ev['vistoria_id']) ? '&amp;vistoria_id=' . urlencode($ev['vistoria_id']) : '' ?>">Abrir relatório</a><?php if ($cargo !== 'VISTORIADOR' && $cargo !== 'ANALISTA'): ?> · <a href="<?= APP_URL ?>agendamentos/form?id=<?= urlencode($ev['id']) ?>">Editar</a><?php endif; ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </section>
    <?php else: ?>
    <div class="cal-grid" role="grid" aria-label="Calendário de <?= h($tituloPeriodo) ?>">
        <?php foreach ($diasSemana as $ds): ?><div class="cal-dia-semana"><?= $ds ?></div><?php endforeach; ?>
        <?php for ($d = clone $inicioConsulta; $d <= $fimConsulta; $d = $d->modify('+1 day')): ?>
            <?php
            $dataIso = $d->format('Y-m-d');
            $diaEventos = $eventos[$dataIso] ?? [];
            $ehHoje = $dataIso === $hojeIso;
            $foraMes = $visao === 'mes' && $d->format('Y-m') !== $mesParam;
            ?>
            <div class="cal-dia<?= $ehHoje ? ' cal-dia--hoje' : '' ?><?= $foraMes ? ' cal-dia--fora' : '' ?>" role="gridcell" aria-label="<?= (int)$d->format('j') ?> de <?= h($mesesPt[(int)$d->format('n')]) ?>, <?= count($diaEventos) ?> agendamento<?= count($diaEventos) === 1 ? '' : 's' ?>">
                <span class="cal-dia-num"><?= (int)$d->format('j') ?><?= $ehHoje ? ' • hoje' : '' ?></span>
                <?php foreach (array_slice($diaEventos, 0, $maxEventosCelula) as $ev): ?>
                    <?php $cl = $ev['classificacao']; ?>
                    <a class="cal-evento <?= h($cl['classe']) ?>" href="<?= APP_URL ?>vistorias/relatorio?agendamento_id=<?= urlencode($ev['id']) ?><?= !empty($ev['vistoria_id']) ? '&amp;vistoria_id=' . urlencode($ev['vistoria_id']) : '' ?>" title="<?= h($ev['embarcacao_nome'] ?: 'Embarcação não informada') ?> — <?= h($cl['label']) ?> — <?= h($cl['motivo']) ?>">
                        <strong><?= h($ev['embarcacao_nome'] ?: 'Embarcação não informada') ?></strong>
                        <span class="cal-ev-meta"><?= !empty($ev['hora_vistoria']) ? h(substr($ev['hora_vistoria'], 0, 5)) . ' · ' : '' ?><?= h($ev['tipo_vistoria'] ?: 'Vistoria') ?></span>
                        <span class="cal-ev-resp"><i class="fa-regular fa-user"></i> <?= h($ev['vistoriador_nome'] ?: 'Sem Atribuir') ?> · <i class="fa-solid <?= h($cl['icone']) ?>"></i> <?= h($cl['label']) ?></span>
                    </a>
                <?php endforeach; ?>
                <?php if (count($diaEventos) > $maxEventosCelula): ?>
                    <a class="cal-mais" href="<?= h($calUrl(['visao' => 'dia', 'data' => $dataIso])) ?>">+<?= count($diaEventos) - $maxEventosCelula ?> mais</a>
                <?php endif; ?>
            </div>
        <?php endfor; ?>
    </div>
    <?php endif; ?>

    <?php if ($totalEventos === 0): ?>
        <div class="cal-vazio"><i class="fa-regular fa-calendar-check"></i><br><strong>Nenhum agendamento neste período<?= $filtro_situacao !== '' ? ' com esta situação' : '' ?>.</strong><br>Ajuste o período ou os filtros, ou crie um novo agendamento.</div>
    <?php elseif ($visao !== 'dia'): ?>
    <section class="cal-lista" aria-label="Agendamentos do período em lista">
        <h2>Agendamentos de <?= h($tituloMes) ?></h2>
        <p>Lista completa do período — mesma informação do calendário, em formato de tabela.</p>
        <table>
            <thead><tr><th>Data</th><th>Embarcação / Cliente</th><th>Vistoriador</th><th>Situação</th><th>Ação</th></tr></thead>
            <tbody>
            <?php foreach ($eventos as $dataIso => $diaEventos): ?>
                <?php foreach ($diaEventos as $ev): ?>
                <?php $cl = $ev['classificacao']; ?>
                <tr>
                    <td><strong><?= h(formatarData($ev['data_vistoria'])) ?></strong><br><small><?= !empty($ev['hora_vistoria']) ? h(substr($ev['hora_vistoria'], 0, 5)) : 'Sem horário' ?></small></td>
                    <td><strong><?= h($ev['embarcacao_nome'] ?: '—') ?></strong><br><small><?= h($ev['cliente_nome'] ?: '') ?></small></td>
                    <td><?= h($ev['vistoriador_nome'] ?: 'Não definido') ?></td>
                    <td><span class="cal-chip <?= h($cl['classe']) ?>"><i class="fa-solid <?= h($cl['icone']) ?>"></i> <?= h($cl['label']) ?></span><br><small><?= h($cl['motivo']) ?></small></td>
                    <td><a href="<?= APP_URL ?>vistorias/relatorio?agendamento_id=<?= urlencode($ev['id']) ?><?= !empty($ev['vistoria_id']) ? '&amp;vistoria_id=' . urlencode($ev['vistoria_id']) : '' ?>">Abrir relatório</a><?php if ($cargo !== 'VISTORIADOR' && $cargo !== 'ANALISTA'): ?> · <a href="<?= APP_URL ?>agendamentos/form?id=<?= urlencode($ev['id']) ?>">Editar</a><?php endif; ?></td>
                </tr>
                <?php endforeach; ?>
            <?php endforeach; ?>
            </tbody>
        </table>
    </section>
    <?php endif; ?>

    <?php if (!empty($semData)): ?>
    <section class="cal-lista" id="sem-data" aria-label="Agendamentos sem data definida">
        <h2>Sem data definida (<?= count($semData) ?>)</h2>
        <p>Agendamentos pendentes que ainda não têm data de vistoria — não aparecem no calendário.</p>
        <table>
            <thead><tr><th>Embarcação / Cliente</th><th>Vistoriador</th><th>Situação</th><th>Ação</th></tr></thead>
            <tbody>
            <?php foreach ($semData as $ev): ?>
                <?php $cl = $ev['classificacao']; ?>
                <tr>
                    <td><strong><?= h($ev['embarcacao_nome'] ?: '—') ?></strong><br><small><?= h($ev['cliente_nome'] ?: '') ?></small></td>
                    <td><?= h($ev['vistoriador_nome'] ?: 'Não definido') ?></td>
                    <td><span class="cal-chip <?= h($cl['classe']) ?>"><i class="fa-solid <?= h($cl['icone']) ?>"></i> <?= h($cl['label']) ?></span><br><small><?= h($cl['motivo']) ?></small></td>
                    <td><a href="<?= APP_URL ?>agendamentos/form?id=<?= urlencode($ev['id']) ?>">Definir data</a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </section>
    <?php endif; ?>

    <p class="cal-regra"><i class="fa-solid fa-circle-info"></i> <strong>Regra da cor (configurável em configuracoes.calendario_regra_critica):</strong> vermelho = exigência grave A/S pendente, vistoria em retorno A/S/reprovada ou retorno de exigências pendente; verde = vistoria aprovada sem A/S pendente (com exigências registradas) ou retorno concluído; amarelo = normal. Não existe status “S” — a condição exata do vermelho segue pendente de confirmação com a operação.</p>
    <p><a href="<?= APP_URL ?>agendamentos?visao=lista">← Voltar para a lista de agendamentos</a></p>
</main>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
