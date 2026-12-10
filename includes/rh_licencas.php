<?php
/**
 * Helpers para controle de Licenças e Documentos Profissionais (RH / Equipe).
 */
require_once __DIR__ . '/financeiro_escritorios.php';

function rhLicencaGarantirTabela(PDO $pdo): void
{
    static $verificado = false;
    if ($verificado) {
        return;
    }
    $verificado = true;
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS rh_licencas (
            id CHAR(36) NOT NULL PRIMARY KEY,
            usuario_id CHAR(36) NOT NULL,
            tipo_documento VARCHAR(100) NOT NULL,
            identificacao VARCHAR(120) DEFAULT NULL,
            orgao_emissor VARCHAR(120) DEFAULT NULL,
            data_emissao DATE DEFAULT NULL,
            data_validade DATE DEFAULT NULL,
            arquivo_path VARCHAR(255) DEFAULT NULL,
            link_comprobatorio VARCHAR(500) DEFAULT NULL,
            observacoes TEXT DEFAULT NULL,
            irregular TINYINT(1) NOT NULL DEFAULT 0,
            criado_por CHAR(36) DEFAULT NULL,
            atualizado_por CHAR(36) DEFAULT NULL,
            criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            atualizado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_rh_licencas_usuario (usuario_id),
            INDEX idx_rh_licencas_validade (data_validade),
            INDEX idx_rh_licencas_irregular (irregular)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

        $pdo->exec("CREATE TABLE IF NOT EXISTS rh_licencas_historico (
            id CHAR(36) NOT NULL PRIMARY KEY,
            licenca_id CHAR(36) NOT NULL,
            usuario_id CHAR(36) NOT NULL,
            acao VARCHAR(40) NOT NULL,
            data_emissao_anterior DATE DEFAULT NULL,
            data_validade_anterior DATE DEFAULT NULL,
            data_emissao_nova DATE DEFAULT NULL,
            data_validade_nova DATE DEFAULT NULL,
            identificacao_anterior VARCHAR(120) DEFAULT NULL,
            identificacao_nova VARCHAR(120) DEFAULT NULL,
            motivo TEXT DEFAULT NULL,
            executado_por CHAR(36) DEFAULT NULL,
            criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_rh_lic_hist_licenca (licenca_id),
            INDEX idx_rh_lic_hist_usuario (usuario_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
    } catch (Throwable $e) {
        error_log('Erro ao garantir tabelas rh_licencas: ' . $e->getMessage());
    }
}

function rhLicencaDiasAlerta(PDO $pdo): int
{
    try {
        $stmt = $pdo->prepare("SELECT valor FROM configuracoes WHERE chave = 'rh_licenca_dias_alerta' LIMIT 1");
        $stmt->execute();
        $val = (int)$stmt->fetchColumn();
        return $val > 0 ? $val : 30;
    } catch (Throwable $e) {
        return 30;
    }
}

function rhLicencaPoliticaVencida(PDO $pdo): string
{
    try {
        $stmt = $pdo->prepare("SELECT valor FROM configuracoes WHERE chave = 'rh_licenca_politica_vencida' LIMIT 1");
        $stmt->execute();
        $val = strtoupper(trim((string)$stmt->fetchColumn()));
        return in_array($val, ['ALERTAR', 'BLOQUEAR_AGENDAMENTO'], true) ? $val : 'ALERTAR';
    } catch (Throwable $e) {
        return 'ALERTAR';
    }
}

function rhLicencaSituacao(array $licenca, int $diasAlerta = 30): array
{
    if (!empty($licenca['irregular'])) {
        return [
            'codigo' => 'IRREGULAR',
            'label' => 'Irregular',
            'badge_bg' => '#fee2e2',
            'badge_color' => '#991b1b',
            'icon' => 'fa-ban',
            'dias_restantes' => null,
        ];
    }

    $validade = trim((string)($licenca['data_validade'] ?? ''));
    if ($validade === '') {
        return [
            'codigo' => 'VALIDO',
            'label' => 'Sem vencimento',
            'badge_bg' => '#e0f2fe',
            'badge_color' => '#075985',
            'icon' => 'fa-circle-check',
            'dias_restantes' => null,
        ];
    }

    try {
        $hoje = new DateTimeImmutable('today');
        $dtVal = new DateTimeImmutable($validade);
        $diff = (int)$hoje->diff($dtVal)->format('%r%a');
    } catch (Throwable $e) {
        return [
            'codigo' => 'IRREGULAR',
            'label' => 'Data inválida',
            'badge_bg' => '#fee2e2',
            'badge_color' => '#991b1b',
            'icon' => 'fa-triangle-exclamation',
            'dias_restantes' => null,
        ];
    }

    if ($diff < 0) {
        return [
            'codigo' => 'VENCIDO',
            'label' => 'Vencido há ' . abs($diff) . 'd',
            'badge_bg' => '#fee2e2',
            'badge_color' => '#991b1b',
            'icon' => 'fa-triangle-exclamation',
            'dias_restantes' => $diff,
        ];
    }

    if ($diff <= $diasAlerta) {
        return [
            'codigo' => 'PROXIMO_VENCIMENTO',
            'label' => $diff === 0 ? 'Vence hoje' : 'Vence em ' . $diff . 'd',
            'badge_bg' => '#fef3c7',
            'badge_color' => '#92400e',
            'icon' => 'fa-clock',
            'dias_restantes' => $diff,
        ];
    }

    return [
        'codigo' => 'VALIDO',
        'label' => 'Válido',
        'badge_bg' => '#dcfce7',
        'badge_color' => '#166534',
        'icon' => 'fa-circle-check',
        'dias_restantes' => $diff,
    ];
}

function rhLicencasResumo(PDO $pdo, ?string $usuarioId = null): array
{
    rhLicencaGarantirTabela($pdo);
    $diasAlerta = rhLicencaDiasAlerta($pdo);
    $resumo = ['total' => 0, 'vencidas' => 0, 'proximas' => 0, 'irregulares' => 0, 'validas' => 0, 'dias_alerta' => $diasAlerta];

    try {
        $sql = "SELECT l.irregular, l.data_validade
                FROM rh_licencas l
                INNER JOIN usuarios u ON u.id = l.usuario_id AND u.excluido_em IS NULL AND u.ativo = 1";
        $params = [];
        if ($usuarioId !== null && $usuarioId !== '') {
            $sql .= " WHERE l.usuario_id = :uid";
            $params[':uid'] = $usuarioId;
        }
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $row) {
            $resumo['total']++;
            $sit = rhLicencaSituacao($row, $diasAlerta);
            if ($sit['codigo'] === 'VENCIDO') $resumo['vencidas']++;
            elseif ($sit['codigo'] === 'PROXIMO_VENCIMENTO') $resumo['proximas']++;
            elseif ($sit['codigo'] === 'IRREGULAR') $resumo['irregulares']++;
            else $resumo['validas']++;
        }
    } catch (Throwable $e) {
        error_log('Erro ao resumir licenças RH: ' . $e->getMessage());
    }

    return $resumo;
}

/** Lista as licenças de um usuário com a situação calculada (perfil/dashboard). */
function rhLicencasDoUsuario(PDO $pdo, string $usuarioId): array
{
    rhLicencaGarantirTabela($pdo);
    $diasAlerta = rhLicencaDiasAlerta($pdo);
    try {
        $stmt = $pdo->prepare("SELECT l.* FROM rh_licencas l WHERE l.usuario_id = :uid ORDER BY CASE WHEN l.irregular = 1 THEN 0 WHEN l.data_validade IS NULL THEN 3 ELSE 1 END, l.data_validade ASC");
        $stmt->execute([':uid' => $usuarioId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        foreach ($rows as &$r) {
            $r['_situacao'] = rhLicencaSituacao($r, $diasAlerta);
        }
        return $rows;
    } catch (Throwable $e) {
        error_log('Erro ao listar licenças do usuário RH: ' . $e->getMessage());
        return [];
    }
}

/**
 * O usuário logado pode ver licenças deste funcionário?
 * - As próprias licenças: sempre. ADMIN/SECRETARIA: todas.
 * - Gestor de licenças (podeExecutar gerenciar): só funcionários de unidade(s)
 *   em comum (escritorio principal ou vínculos em usuario_escritorios).
 * Licença vencida nunca bloqueia: esta função só limita a VISUALIZAÇÃO.
 */
function rhLicencaPodeVerUsuario(PDO $pdo, string $usuarioIdAlvo): bool
{
    $meuId = (string)($_SESSION['usuario_id'] ?? '');
    if ($usuarioIdAlvo !== '' && $usuarioIdAlvo === $meuId) return true;
    if (in_array(getCargo(), ['ADMIN', 'SECRETARIA'], true)) return true;
    if (!function_exists('podeExecutar') || !podeExecutar('rh_licencas', 'gerenciar')) return false;
    try {
        $meus = array_column(financeiroEscritoriosUsuario($pdo), 'id');
        if (!$meus) return false;
        $ph = implode(',', array_fill(0, count($meus), '?'));
        $stmt = $pdo->prepare("SELECT 1 FROM usuarios u WHERE u.id = ? AND u.excluido_em IS NULL AND (u.escritorio_id IN ($ph) OR EXISTS (SELECT 1 FROM usuario_escritorios ue WHERE ue.usuario_id = u.id AND ue.escritorio_id IN ($ph))) LIMIT 1");
        $stmt->execute(array_merge([$usuarioIdAlvo], $meus, $meus));
        return (bool)$stmt->fetchColumn();
    } catch (Throwable $e) {
        return false;
    }
}
