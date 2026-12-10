<?php
/**
 * MODULO: EMBARCACOES
 * Arquivo: actions.php - Processar acoes (salvar, desativar)
 */

require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/dados_teste_embarcacoes.php';

// Exigir login e permissao do modulo
verificar_sessao();
$cargo = getCargo();
exigirAcesso('embarcacoes');

$action = $_GET['action'] ?? $_POST['action'] ?? '';

switch ($action) {

    // ==============================
    // SALVAR (CRIAR / EDITAR)
    // ==============================
    case 'salvar':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            setMensagem('error', 'Requisicao invalida.');
            redirecionar(APP_URL . 'embarcacoes');
        }

        // Verificar CSRF
        $csrf = $_POST['csrf_token'] ?? '';
        if (!verificarCSRF($csrf)) {
            setMensagem('error', 'Token de seguranca invalido.');
            redirecionar(APP_URL . 'embarcacoes');
        }

        $id = trim($_POST['id'] ?? '');
        $nome = trim($_POST['nome'] ?? '');
        $proprietario_id = trim($_POST['proprietario_id'] ?? '');
        $tipo_embarcacao_id = trim($_POST['tipo_embarcacao_id'] ?? '');
        $ano = trim($_POST['ano'] ?? '');
        $porto_inscricao = trim($_POST['porto_inscricao'] ?? '');
        $numero_inscricao = trim($_POST['numero_inscricao'] ?? '');
        $indicativo_chamada = trim($_POST['indicativo_chamada'] ?? '');
        $observacoes = trim($_POST['observacoes'] ?? '');

        // Tab Tecnicos
        $possui_propulsao = isset($_POST['possui_propulsao']) && $_POST['possui_propulsao'] !== '' ? (int)$_POST['possui_propulsao'] : null;
        $fabricante_motor = trim($_POST['fabricante_motor'] ?? '');
        $modelo_motor = trim($_POST['modelo_motor'] ?? '');
        $numero_motor = trim($_POST['numero_motor'] ?? '');
        $potencia_kw = trim($_POST['potencia_kw'] ?? '');
        $motoresNormalizados = embarcacaoNormalizarListaMotores(
            $_POST['motores'] ?? null,
            [
                'fabricante_motor' => $fabricante_motor,
                'modelo_motor' => $modelo_motor,
                'numero_motor' => $numero_motor,
                'potencia_kw' => $potencia_kw,
            ]
        );
        $material_casco = trim($_POST['material_casco'] ?? '');
        $tipo_navegacao = trim($_POST['tipo_navegacao'] ?? '');
        $area_navegacao = trim($_POST['area_navegacao'] ?? '');
        $tipo_servico = trim($_POST['tipo_servico'] ?? '');
        $autorizado_carga = isset($_POST['autorizado_carga']) && $_POST['autorizado_carga'] !== '' ? (int)$_POST['autorizado_carga'] : null;
        $numero_tripulantes = trim($_POST['numero_tripulantes'] ?? '');
        $numero_passageiros_n1 = trim($_POST['numero_passageiros_n1'] ?? '');
        $numero_passageiros_n2 = trim($_POST['numero_passageiros_n2'] ?? '');
        $obs_passageiros = trim($_POST['obs_passageiros'] ?? '');
        $acessibilidade = isset($_POST['acessibilidade']) && $_POST['acessibilidade'] !== '' ? (int)$_POST['acessibilidade'] : null;

        // Tab Dimensoes
        $comprimento_total = trim($_POST['comprimento_total'] ?? '');
        $comprimento_regra = trim($_POST['comprimento_regra'] ?? '');
        $contorno_co = trim($_POST['contorno_co'] ?? '');
        $comprimento_arqueacao_ca = trim($_POST['comprimento_arqueacao_ca'] ?? '');
        $pontal_arqueacao_h = trim($_POST['pontal_arqueacao_h'] ?? '');
        $pontal_arqueacao_hc = trim($_POST['pontal_arqueacao_hc'] ?? '');
        $pontal_arqueacao_hl = trim($_POST['pontal_arqueacao_hl'] ?? '');
        $data_batimento_quilha = trim($_POST['data_batimento_quilha'] ?? '');
        $calado_leve_av = trim($_POST['calado_leve_av'] ?? '');
        $calado_leve_ar = trim($_POST['calado_leve_ar'] ?? '');
        $calado_leve_med = trim($_POST['calado_leve_med'] ?? '');
        $calado_carregado_av = trim($_POST['calado_carregado_av'] ?? '');
        $calado_carregado_ar = trim($_POST['calado_carregado_ar'] ?? '');
        $calado_carregado_med = trim($_POST['calado_carregado_med'] ?? '');
        $deslocamento_leve = trim($_POST['deslocamento_leve'] ?? '');
        $deslocamento_carregado = trim($_POST['deslocamento_carregado'] ?? '');
        $comprimento_casco = trim($_POST['comprimento_casco'] ?? '');
        $comprimento_lpp = trim($_POST['comprimento_lpp'] ?? '');
        $pontal_moldado = trim($_POST['pontal_moldado'] ?? '');
        $boca_moldada = trim($_POST['boca_moldada'] ?? '');
        $boca_maxima = trim($_POST['boca_maxima'] ?? '');
        $arqueacao_bruta = trim($_POST['arqueacao_bruta'] ?? '');
        $arqueacao_liquida = trim($_POST['arqueacao_liquida'] ?? '');
        $metodo_arqueacao = trim($_POST['metodo_arqueacao'] ?? '');
        $cnarq_data_quilha = trim($_POST['cnarq_data_quilha'] ?? '');
        $cnarq_calado_moldado_m = trim($_POST['cnarq_calado_moldado_m'] ?? '');
        $cnarq_espacos_incluidos_ab = trim($_POST['cnarq_espacos_incluidos_ab'] ?? '');
        $cnarq_espacos_incluidos_al = trim($_POST['cnarq_espacos_incluidos_al'] ?? '');
        $cnarq_espacos_excluidos_m3 = trim($_POST['cnarq_espacos_excluidos_m3'] ?? '');
        $cnarq_data_local_arqueacao_original = trim($_POST['cnarq_data_local_arqueacao_original'] ?? '');
        $cnarq_data_local_ultima_rearqueacao = trim($_POST['cnarq_data_local_ultima_rearqueacao'] ?? '');
        $local_construcao = trim($_POST['local_construcao'] ?? '');
        $numero_casco = trim($_POST['numero_casco'] ?? '');
        $porte_bruto = trim($_POST['porte_bruto'] ?? '');
        $estaleiro_nome = trim($_POST['estaleiro_nome'] ?? '');
        $estaleiro_cpf_cnpj = trim($_POST['estaleiro_cpf_cnpj'] ?? '');
        $estaleiro_endereco = trim($_POST['estaleiro_endereco'] ?? '');
        $pasta_digital_url = trim($_POST['pasta_digital_url'] ?? '');

        // Tab Borda Livre
        $cnbl_tipo_embarcacao = trim($_POST['cnbl_tipo_embarcacao'] ?? '');
        $cnbl_area_navegacao = trim($_POST['cnbl_area_navegacao'] ?? '');
        $borda_livre_mm = trim($_POST['borda_livre_mm'] ?? '');
        $borda_livre_tipo = trim($_POST['borda_livre_tipo'] ?? '');
        $calado_maximo_m = trim($_POST['calado_maximo_m'] ?? '');
        $aresta_superior_linha_conves = trim($_POST['aresta_superior_linha_conves'] ?? '');
        $centro_disco_situado = trim($_POST['centro_disco_situado'] ?? '');
        $acrescimo_agua_salgada = trim($_POST['acrescimo_agua_salgada'] ?? '');
        $dist_linha_conves_bico_proa = trim($_POST['dist_linha_conves_bico_proa'] ?? '');
        $dist_linha_conves_abaixo_disco = trim($_POST['dist_linha_conves_abaixo_disco'] ?? '');
        $marca_linha_carga_area1 = trim($_POST['marca_linha_carga_area1'] ?? '');
        $marca_linha_carga_area2 = trim($_POST['marca_linha_carga_area2'] ?? '');

        // Validacoes
        $erros = [];
        $errosCampos = [];

        if (empty($nome)) {
            $erros[] = 'O nome da embarcação é obrigatório.';
            $errosCampos['nome'] = 'O nome da embarcação é obrigatório.';
        } elseif (strlen($nome) < 2) {
            $erros[] = 'O nome deve ter pelo menos 2 caracteres.';
            $errosCampos['nome'] = 'O nome deve ter pelo menos 2 caracteres.';
        }

        if ($possui_propulsao === null || !in_array($possui_propulsao, [0, 1], true)) {
            $msgProp = 'O campo "Possui Propulsão?" é obrigatório. Selecione SIM ou NÃO.';
            $erros[] = $msgProp;
            $errosCampos['possui_propulsao'] = $msgProp;
        }

        if (!empty($ano) && ($ano < 1900 || $ano > 2099)) {
            $erros[] = 'O ano deve estar entre 1900 e 2099.';
            $errosCampos['ano'] = 'O ano deve estar entre 1900 e 2099.';
        }

        // Pasta digital: apenas link (sem acoplar provedor). Valida formato e esquema.
        if ($pasta_digital_url !== '') {
            $esquemaPasta = strtolower((string)(parse_url($pasta_digital_url, PHP_URL_SCHEME) ?? ''));
            if (strlen($pasta_digital_url) > 1000 || filter_var($pasta_digital_url, FILTER_VALIDATE_URL) === false || !in_array($esquemaPasta, ['http', 'https'], true)) {
                $msgPasta = 'O link da pasta digital deve ser uma URL válida começando com http:// ou https://.';
                $erros[] = $msgPasta;
                $errosCampos['pasta_digital_url'] = $msgPasta;
            }
        }

        foreach ([
            'numero_tripulantes' => ['label' => 'tripulantes', 'val' => $numero_tripulantes],
            'numero_passageiros_n1' => ['label' => 'passageiros N1', 'val' => $numero_passageiros_n1],
            'numero_passageiros_n2' => ['label' => 'passageiros N2', 'val' => $numero_passageiros_n2],
        ] as $campoNome => $item) {
            $quantidade = $item['val'];
            if ($quantidade !== '' && (!ctype_digit($quantidade) || (int)$quantidade < 0)) {
                $msgErro = 'A quantidade de ' . $item['label'] . ' deve ser um número inteiro igual ou maior que zero.';
                $erros[] = $msgErro;
                $errosCampos[$campoNome] = $msgErro;
            }
        }

        foreach ([
            'comprimento_total' => ['label' => 'comprimento total', 'val' => $comprimento_total],
            'comprimento_casco' => ['label' => 'comprimento do casco', 'val' => $comprimento_casco],
            'comprimento_lpp' => ['label' => 'comprimento LPP', 'val' => $comprimento_lpp],
            'pontal_moldado' => ['label' => 'pontal moldado', 'val' => $pontal_moldado],
            'boca_moldada' => ['label' => 'boca moldada', 'val' => $boca_moldada],
            'boca_maxima' => ['label' => 'boca máxima', 'val' => $boca_maxima],
        ] as $campoNome => $item) {
            $medida = $item['val'];
            if ($medida !== '' && (!is_numeric($medida) || (float)$medida < 0)) {
                $msgErro = 'O campo ' . $item['label'] . ' deve conter um valor igual ou maior que zero.';
                $erros[] = $msgErro;
                $errosCampos[$campoNome] = $msgErro;
            }
        }

        // Se sem propulsão (0), limpa os campos de motor; caso contrário sincroniza Motor 1 e potência total
        if ($possui_propulsao === 0) {
            $motoresNormalizados = [];
            $fabricante_motor = '';
            $modelo_motor = '';
            $numero_motor = '';
            $potencia_kw = '';
        } elseif (!empty($motoresNormalizados)) {
            $primeiroMotor = $motoresNormalizados[0];
            $fabricante_motor = $primeiroMotor['fabricante'];
            $modelo_motor = $primeiroMotor['modelo'];
            $numero_motor = $primeiroMotor['numero'];
            $resumoMotores = embarcacaoFormatarMotoresResumo($motoresNormalizados);
            $potencia_kw = $resumoMotores['potencia_total'] !== '' ? $resumoMotores['potencia_total'] : $primeiroMotor['potencia_kw'];
        } else {
            $fabricante_motor = '';
            $modelo_motor = '';
            $numero_motor = '';
            $potencia_kw = '';
        }
        $isEdicao = !empty($id);

        if (!empty($erros)) {
            setMensagem('error', implode(' ', $erros), $errosCampos);
            $aba = trim($_POST['aba'] ?? '');
            $url = APP_URL . 'embarcacoes/form';
            if ($isEdicao) $url .= '?id=' . urlencode($id);
            if ($aba !== '') $url .= ($isEdicao ? '&' : '?') . 'aba=' . urlencode($aba);
            redirecionar($url);
        }

        // Recuperar o nome do tipo para manter a compatibilidade com a coluna string
        $tipo_embarcacao = null;
        if (!empty($tipo_embarcacao_id)) {
            $stmtTipo = $pdo->prepare("SELECT nome FROM tipos_embarcacao WHERE id = :id");
            $stmtTipo->execute([':id' => $tipo_embarcacao_id]);
            if ($rowTipo = $stmtTipo->fetch(PDO::FETCH_ASSOC)) {
                $tipo_embarcacao = $rowTipo['nome'];
            }
        }

        // Recuperar nome do proprietário se selecionado
        $proprietario_nome = null;
        if (!empty($proprietario_id)) {
            $stmtPropNome = $pdo->prepare("SELECT nome FROM clientes WHERE id = :id LIMIT 1");
            $stmtPropNome->execute([':id' => $proprietario_id]);
            $proprietario_nome = $stmtPropNome->fetchColumn() ?: null;
        }

        // Preparar dados
        $dados = [
            ':nome' => $nome,
            ':proprietario_id' => $proprietario_id ?: null,
            ':cliente_id' => $proprietario_id ?: null,
            ':proprietario' => $proprietario_nome,
            ':registro' => null,
            ':tipo_embarcacao_id' => $tipo_embarcacao_id ?: null,
            ':tipo_embarcacao' => $tipo_embarcacao,
            ':cnbl_tipo_embarcacao' => $cnbl_tipo_embarcacao ?: null,
            ':ano' => !empty($ano) ? (int)$ano : null,
            ':porto_inscricao' => $porto_inscricao ?: null,
            ':numero_inscricao' => $numero_inscricao ?: null,
            ':indicativo_chamada' => $indicativo_chamada ?: null,
            ':observacoes' => $observacoes ?: null,
            ':possui_propulsao' => $possui_propulsao,
            ':fabricante_motor' => $fabricante_motor ?: null,
            ':modelo_motor' => $modelo_motor ?: null,
            ':numero_motor' => $numero_motor ?: null,
            ':potencia_kw' => $potencia_kw ?: null,
            ':material_casco' => $material_casco ?: null,
            ':tipo_navegacao' => $tipo_navegacao ?: null,
            ':area_navegacao' => $area_navegacao ?: null,
            ':cnbl_area_navegacao' => $cnbl_area_navegacao ?: null,
            ':tipo_servico' => $tipo_servico ?: null,
            ':autorizado_carga' => $autorizado_carga,
            ':numero_tripulantes' => $numero_tripulantes !== '' ? (int)$numero_tripulantes : null,
            ':numero_passageiros_n1' => $numero_passageiros_n1 !== '' ? (int)$numero_passageiros_n1 : null,
            ':numero_passageiros_n2' => $numero_passageiros_n2 !== '' ? (int)$numero_passageiros_n2 : null,
            ':obs_passageiros' => $obs_passageiros ?: null,
            ':acessibilidade' => $acessibilidade,
            ':comprimento_total' => $comprimento_total !== '' ? (float)$comprimento_total : null,
            ':comprimento_casco' => $comprimento_casco !== '' ? (float)$comprimento_casco : null,
            ':comprimento_lpp' => $comprimento_lpp !== '' ? (float)$comprimento_lpp : null,
            ':pontal_moldado' => $pontal_moldado !== '' ? (float)$pontal_moldado : null,
            ':boca_moldada' => $boca_moldada !== '' ? (float)$boca_moldada : null,
            ':boca_maxima' => $boca_maxima !== '' ? (float)$boca_maxima : null,
            ':arqueacao_bruta' => $arqueacao_bruta ?: null,
            ':arqueacao_liquida' => $arqueacao_liquida !== '' ? (float)$arqueacao_liquida : null,
            ':metodo_arqueacao' => $metodo_arqueacao ?: null,
            ':cnarq_data_quilha' => $cnarq_data_quilha ?: null,
            ':cnarq_calado_moldado_m' => $cnarq_calado_moldado_m !== '' ? (float)$cnarq_calado_moldado_m : null,
            ':cnarq_espacos_incluidos_ab' => $cnarq_espacos_incluidos_ab ?: null,
            ':cnarq_espacos_incluidos_al' => $cnarq_espacos_incluidos_al ?: null,
            ':cnarq_espacos_excluidos_m3' => $cnarq_espacos_excluidos_m3 !== '' ? (float)$cnarq_espacos_excluidos_m3 : null,
            ':cnarq_data_local_arqueacao_original' => $cnarq_data_local_arqueacao_original ?: null,
            ':cnarq_data_local_ultima_rearqueacao' => $cnarq_data_local_ultima_rearqueacao ?: null,
            ':local_construcao' => $local_construcao ?: null,
            ':numero_casco' => $numero_casco ?: null,
            ':porte_bruto' => $porte_bruto !== '' ? (float)$porte_bruto : null,
            ':estaleiro_nome' => $estaleiro_nome ?: null,
            ':estaleiro_cpf_cnpj' => $estaleiro_cpf_cnpj ?: null,
            ':estaleiro_endereco' => $estaleiro_endereco ?: null,
            ':pasta_digital_url' => $pasta_digital_url ?: null,
            ':borda_livre_mm' => $borda_livre_mm !== '' ? (int)$borda_livre_mm : null,
            ':borda_livre_tipo' => $borda_livre_tipo ?: null,
            ':calado_maximo_m' => $calado_maximo_m !== '' ? (float)$calado_maximo_m : null,
            ':aresta_superior_linha_conves' => $aresta_superior_linha_conves ?: null,
            ':centro_disco_situado' => $centro_disco_situado ?: null,
            ':acrescimo_agua_salgada' => $acrescimo_agua_salgada ?: null,
            ':dist_linha_conves_bico_proa' => $dist_linha_conves_bico_proa ?: null,
            ':dist_linha_conves_abaixo_disco' => $dist_linha_conves_abaixo_disco ?: null,
            ':marca_linha_carga_area1' => $marca_linha_carga_area1 ?: null,
            ':marca_linha_carga_area2' => $marca_linha_carga_area2 ?: null,
            ':comprimento_regra' => $comprimento_regra !== '' ? (float)$comprimento_regra : null,
            ':contorno_co' => $contorno_co !== '' ? (float)$contorno_co : null,
            ':comprimento_arqueacao_ca' => $comprimento_arqueacao_ca !== '' ? (float)$comprimento_arqueacao_ca : null,
            ':pontal_arqueacao_h' => $pontal_arqueacao_h !== '' ? (float)$pontal_arqueacao_h : null,
            ':pontal_arqueacao_hc' => $pontal_arqueacao_hc !== '' ? (float)$pontal_arqueacao_hc : null,
            ':pontal_arqueacao_hl' => $pontal_arqueacao_hl !== '' ? (float)$pontal_arqueacao_hl : null,
            ':data_batimento_quilha' => !empty($data_batimento_quilha) ? $data_batimento_quilha : null,
            ':calado_leve_av' => $calado_leve_av !== '' ? (float)$calado_leve_av : null,
            ':calado_leve_ar' => $calado_leve_ar !== '' ? (float)$calado_leve_ar : null,
            ':calado_leve_med' => $calado_leve_med !== '' ? (float)$calado_leve_med : null,
            ':calado_carregado_av' => $calado_carregado_av !== '' ? (float)$calado_carregado_av : null,
            ':calado_carregado_ar' => $calado_carregado_ar !== '' ? (float)$calado_carregado_ar : null,
            ':calado_carregado_med' => $calado_carregado_med !== '' ? (float)$calado_carregado_med : null,
            ':deslocamento_leve' => $deslocamento_leve !== '' ? (float)$deslocamento_leve : null,
            ':deslocamento_carregado' => $deslocamento_carregado !== '' ? (float)$deslocamento_carregado : null,
        ];

        try {
            $pdo->beginTransaction();

            if ($isEdicao) {
                // Obter dados anteriores para auditoria
                $stmtAnt = $pdo->prepare("SELECT * FROM embarcacoes WHERE id = :id LIMIT 1");
                $stmtAnt->execute([':id' => $id]);
                $dadosAntigos = $stmtAnt->fetch(PDO::FETCH_ASSOC) ?: [];

                // Pasta digital: registra quem alterou o link e quando, so quando mudou.
                $pastaAntiga = isset($dadosAntigos['pasta_digital_url']) ? (string)$dadosAntigos['pasta_digital_url'] : '';
                $pastaNova = $pasta_digital_url;
                $pastaMudou = $pastaAntiga !== $pastaNova;
                if ($pastaMudou) {
                    $dados[':pasta_digital_atualizado_em'] = date('Y-m-d H:i:s');
                    $dados[':pasta_digital_atualizado_por'] = $_SESSION['usuario_id'] ?? null;
                } else {
                    $dados[':pasta_digital_atualizado_em'] = $dadosAntigos['pasta_digital_atualizado_em'] ?? null;
                    $dados[':pasta_digital_atualizado_por'] = $dadosAntigos['pasta_digital_atualizado_por'] ?? null;
                }

                // Atualizar
                $sql = "UPDATE embarcacoes SET 
                    nome = :nome, 
                    proprietario_id = :proprietario_id,
                    cliente_id = :cliente_id,
                    proprietario = :proprietario,
                    registro = :registro, 
                    tipo_embarcacao_id = :tipo_embarcacao_id,
                    tipo_embarcacao = :tipo_embarcacao, 
                    cnbl_tipo_embarcacao = :cnbl_tipo_embarcacao,
                    ano = :ano,
                    porto_inscricao = :porto_inscricao,
                    numero_inscricao = :numero_inscricao,
                    indicativo_chamada = :indicativo_chamada,
                    observacoes = :observacoes,
                    possui_propulsao = :possui_propulsao, 
                    fabricante_motor = :fabricante_motor,
                    modelo_motor = :modelo_motor,
                    numero_motor = :numero_motor,
                    potencia_kw = :potencia_kw, 
                    material_casco = :material_casco, 
                    tipo_navegacao = :tipo_navegacao, 
                    area_navegacao = :area_navegacao, 
                    cnbl_area_navegacao = :cnbl_area_navegacao,
                    tipo_servico = :tipo_servico, 
                    autorizado_carga = :autorizado_carga, 
                    numero_tripulantes = :numero_tripulantes, 
                    numero_passageiros_n1 = :numero_passageiros_n1, 
                    numero_passageiros_n2 = :numero_passageiros_n2, 
                    obs_passageiros = :obs_passageiros, 
                    acessibilidade = :acessibilidade, 
                    comprimento_total = :comprimento_total, 
                    comprimento_casco = :comprimento_casco, 
                    comprimento_lpp = :comprimento_lpp, 
                    pontal_moldado = :pontal_moldado, 
                    boca_moldada = :boca_moldada, 
                    boca_maxima = :boca_maxima, 
                    arqueacao_bruta = :arqueacao_bruta, 
                    arqueacao_liquida = :arqueacao_liquida, 
                    metodo_arqueacao = :metodo_arqueacao, 
                    cnarq_data_quilha = :cnarq_data_quilha,
                    cnarq_calado_moldado_m = :cnarq_calado_moldado_m,
                    cnarq_espacos_incluidos_ab = :cnarq_espacos_incluidos_ab,
                    cnarq_espacos_incluidos_al = :cnarq_espacos_incluidos_al,
                    cnarq_espacos_excluidos_m3 = :cnarq_espacos_excluidos_m3,
                    cnarq_data_local_arqueacao_original = :cnarq_data_local_arqueacao_original,
                    cnarq_data_local_ultima_rearqueacao = :cnarq_data_local_ultima_rearqueacao,
                    local_construcao = :local_construcao,
                    numero_casco = :numero_casco,
                    porte_bruto = :porte_bruto,
                    estaleiro_nome = :estaleiro_nome,
                    estaleiro_cpf_cnpj = :estaleiro_cpf_cnpj,
                    estaleiro_endereco = :estaleiro_endereco,
                    pasta_digital_url = :pasta_digital_url,
                    pasta_digital_atualizado_em = :pasta_digital_atualizado_em,
                    pasta_digital_atualizado_por = :pasta_digital_atualizado_por,
                    borda_livre_mm = :borda_livre_mm, 
                    borda_livre_tipo = :borda_livre_tipo, 
                    calado_maximo_m = :calado_maximo_m, 
                    aresta_superior_linha_conves = :aresta_superior_linha_conves, 
                    centro_disco_situado = :centro_disco_situado, 
                    acrescimo_agua_salgada = :acrescimo_agua_salgada, 
                    dist_linha_conves_bico_proa = :dist_linha_conves_bico_proa, 
                    dist_linha_conves_abaixo_disco = :dist_linha_conves_abaixo_disco, 
                    marca_linha_carga_area1 = :marca_linha_carga_area1, 
                    marca_linha_carga_area2 = :marca_linha_carga_area2,
                    comprimento_regra = :comprimento_regra,
                    contorno_co = :contorno_co,
                    comprimento_arqueacao_ca = :comprimento_arqueacao_ca,
                    pontal_arqueacao_h = :pontal_arqueacao_h,
                    pontal_arqueacao_hc = :pontal_arqueacao_hc,
                    pontal_arqueacao_hl = :pontal_arqueacao_hl,
                    data_batimento_quilha = :data_batimento_quilha,
                    calado_leve_av = :calado_leve_av,
                    calado_leve_ar = :calado_leve_ar,
                    calado_leve_med = :calado_leve_med,
                    calado_carregado_av = :calado_carregado_av,
                    calado_carregado_ar = :calado_carregado_ar,
                    calado_carregado_med = :calado_carregado_med,
                    deslocamento_leve = :deslocamento_leve,
                    deslocamento_carregado = :deslocamento_carregado
                WHERE id = :id";
                $stmt = $pdo->prepare($sql);
                $dados[':id'] = $id;
                $stmt->execute($dados);

                if ($pastaMudou) {
                    $stmtHist = $pdo->prepare("INSERT INTO embarcacao_pasta_digital_historico (id, embarcacao_id, url_anterior, url_nova, alterado_por) VALUES (:id, :embarcacao_id, :anterior, :nova, :por)");
                    $stmtHist->execute([
                        ':id' => gerarUUID(),
                        ':embarcacao_id' => $id,
                        ':anterior' => $pastaAntiga !== '' ? $pastaAntiga : null,
                        ':nova' => $pastaNova !== '' ? $pastaNova : null,
                        ':por' => $_SESSION['usuario_id'] ?? null,
                    ]);
                    log_atividade('PASTA_DIGITAL_ALTERADA', 'Embarcacao ' . $nome . ': link da pasta digital alterado.');
                }

                if (function_exists('sgqRegistrarAuditoriaCadastral')) {
                    sgqRegistrarAuditoriaCadastral($pdo, 'EMBARCACAO', $id, 'ALTERACAO', $dadosAntigos, $dados, $_POST['motivo_alteracao'] ?? 'Edição de cadastro técnico da embarcação');
                }

                // Persistir motores propulsores vinculados
                embarcacaoSalvarMotores($pdo, $id, $possui_propulsao, $motoresNormalizados);

                // Sincronizar vínculo na tabela clientes_embarcacoes sem desvincular as demais embarcações do cliente
                require_once __DIR__ . '/../../includes/cliente_vinculos.php';
                vincularEmbarcacaoAoCliente($pdo, $id, !empty($proprietario_id) ? $proprietario_id : null, $_SESSION['usuario_id'] ?? null);

                $pdo->commit();
                setMensagem('success', 'Embarcacao atualizada com sucesso!');
            } else {
                // Criar
                $novoId = gerarUUID();
                $sql = "INSERT INTO embarcacoes (
                    id, nome, proprietario_id, cliente_id, proprietario, registro, tipo_embarcacao_id, tipo_embarcacao, cnbl_tipo_embarcacao, ano, porto_inscricao, numero_inscricao, indicativo_chamada, observacoes, possui_propulsao, fabricante_motor, modelo_motor, numero_motor, potencia_kw, material_casco, tipo_navegacao, area_navegacao, cnbl_area_navegacao, tipo_servico, autorizado_carga, numero_tripulantes, numero_passageiros_n1, numero_passageiros_n2, obs_passageiros, acessibilidade, comprimento_total, comprimento_casco, comprimento_lpp, pontal_moldado, boca_moldada, boca_maxima, arqueacao_bruta, arqueacao_liquida, metodo_arqueacao, cnarq_data_quilha, cnarq_calado_moldado_m, cnarq_espacos_incluidos_ab, cnarq_espacos_incluidos_al, cnarq_espacos_excluidos_m3, cnarq_data_local_arqueacao_original, cnarq_data_local_ultima_rearqueacao, local_construcao, numero_casco, porte_bruto, estaleiro_nome, estaleiro_cpf_cnpj, estaleiro_endereco, pasta_digital_url, pasta_digital_atualizado_em, pasta_digital_atualizado_por, borda_livre_mm, borda_livre_tipo, calado_maximo_m, aresta_superior_linha_conves, centro_disco_situado, acrescimo_agua_salgada, dist_linha_conves_bico_proa, dist_linha_conves_abaixo_disco, marca_linha_carga_area1, marca_linha_carga_area2, comprimento_regra, contorno_co, comprimento_arqueacao_ca, pontal_arqueacao_h, pontal_arqueacao_hc, pontal_arqueacao_hl, data_batimento_quilha, calado_leve_av, calado_leve_ar, calado_leve_med, calado_carregado_av, calado_carregado_ar, calado_carregado_med, deslocamento_leve, deslocamento_carregado, is_teste, criado_por
                ) VALUES (
                    :id, :nome, :proprietario_id, :cliente_id, :proprietario, :registro, :tipo_embarcacao_id, :tipo_embarcacao, :cnbl_tipo_embarcacao, :ano, :porto_inscricao, :numero_inscricao, :indicativo_chamada, :observacoes, :possui_propulsao, :fabricante_motor, :modelo_motor, :numero_motor, :potencia_kw, :material_casco, :tipo_navegacao, :area_navegacao, :cnbl_area_navegacao, :tipo_servico, :autorizado_carga, :numero_tripulantes, :numero_passageiros_n1, :numero_passageiros_n2, :obs_passageiros, :acessibilidade, :comprimento_total, :comprimento_casco, :comprimento_lpp, :pontal_moldado, :boca_moldada, :boca_maxima, :arqueacao_bruta, :arqueacao_liquida, :metodo_arqueacao, :cnarq_data_quilha, :cnarq_calado_moldado_m, :cnarq_espacos_incluidos_ab, :cnarq_espacos_incluidos_al, :cnarq_espacos_excluidos_m3, :cnarq_data_local_arqueacao_original, :cnarq_data_local_ultima_rearqueacao, :local_construcao, :numero_casco, :porte_bruto, :estaleiro_nome, :estaleiro_cpf_cnpj, :estaleiro_endereco, :pasta_digital_url, :pasta_digital_atualizado_em, :pasta_digital_atualizado_por, :borda_livre_mm, :borda_livre_tipo, :calado_maximo_m, :aresta_superior_linha_conves, :centro_disco_situado, :acrescimo_agua_salgada, :dist_linha_conves_bico_proa, :dist_linha_conves_abaixo_disco, :marca_linha_carga_area1, :marca_linha_carga_area2, :comprimento_regra, :contorno_co, :comprimento_arqueacao_ca, :pontal_arqueacao_h, :pontal_arqueacao_hc, :pontal_arqueacao_hl, :data_batimento_quilha, :calado_leve_av, :calado_leve_ar, :calado_leve_med, :calado_carregado_av, :calado_carregado_ar, :calado_carregado_med, :deslocamento_leve, :deslocamento_carregado, :is_teste, :criado_por
                )";
                $stmt = $pdo->prepare($sql);
                $dados[':id'] = $novoId;
                $dados[':criado_por'] = $_SESSION['usuario_id'];
                // Origem de teste: so vale na criacao e com o modo de dados de teste ativo.
                $dados[':is_teste'] = (($_POST['origem_dados_teste'] ?? '') === '1' && dadosTesteEmbarcacoesAtivos($pdo)) ? 1 : 0;
                $dados[':pasta_digital_atualizado_em'] = $pasta_digital_url !== '' ? date('Y-m-d H:i:s') : null;
                $dados[':pasta_digital_atualizado_por'] = $pasta_digital_url !== '' ? ($_SESSION['usuario_id'] ?? null) : null;
                $stmt->execute($dados);

                if ($pasta_digital_url !== '') {
                    $stmtHist = $pdo->prepare("INSERT INTO embarcacao_pasta_digital_historico (id, embarcacao_id, url_anterior, url_nova, alterado_por) VALUES (:id, :embarcacao_id, :anterior, :nova, :por)");
                    $stmtHist->execute([
                        ':id' => gerarUUID(),
                        ':embarcacao_id' => $novoId,
                        ':anterior' => null,
                        ':nova' => $pasta_digital_url,
                        ':por' => $_SESSION['usuario_id'] ?? null,
                    ]);
                }

                if (function_exists('sgqRegistrarAuditoriaCadastral')) {
                    sgqRegistrarAuditoriaCadastral($pdo, 'EMBARCACAO', $novoId, 'CRIACAO', null, $dados, 'Cadastro inicial da embarcação');
                }

                // Persistir motores propulsores vinculados
                embarcacaoSalvarMotores($pdo, $novoId, $possui_propulsao, $motoresNormalizados);

                // Sincronizar vínculo na tabela clientes_embarcacoes sem desvincular as demais embarcações do cliente
                require_once __DIR__ . '/../../includes/cliente_vinculos.php';
                vincularEmbarcacaoAoCliente($pdo, $novoId, !empty($proprietario_id) ? $proprietario_id : null, $_SESSION['usuario_id'] ?? null);

                $pdo->commit();
                setMensagem('success', 'Embarcacao cadastrada com sucesso!');
            }
        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Erro ao salvar embarcacao: ' . $e->getMessage());
            setMensagem('error', 'Erro ao salvar embarcacao. Tente novamente.');
        }

        redirecionar(APP_URL . 'embarcacoes');
        break;

    // ==============================
    // DESATIVAR (SOFT DELETE)
    // ==============================
    case 'desativar':
        $id = $_GET['id'] ?? '';
        if (empty($id)) {
            setMensagem('error', 'ID invalido.');
            redirecionar(APP_URL . 'embarcacoes');
        }

        try {
            $stmt = $pdo->prepare("SELECT * FROM embarcacoes WHERE id = :id AND ativo = 1");
            $stmt->execute([':id' => $id]);
            $embarcacao = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$embarcacao) {
                setMensagem('error', 'Embarcacao nao encontrada ou ja desativada.');
                redirecionar(APP_URL . 'embarcacoes');
            }

            $stmt = $pdo->prepare("UPDATE embarcacoes SET ativo = 0 WHERE id = :id");
            $stmt->execute([':id' => $id]);

            if (function_exists('sgqRegistrarAuditoriaCadastral')) {
                sgqRegistrarAuditoriaCadastral($pdo, 'EMBARCACAO', $id, 'INATIVACAO', $embarcacao, null, 'Inativação de cadastro da embarcação');
            }

            setMensagem('success', 'Embarcacao "' . $embarcacao['nome'] . '" desativada com sucesso!');
        } catch (Exception $e) {
            error_log('Erro ao desativar embarcacao: ' . $e->getMessage());
            setMensagem('error', 'Erro ao desativar embarcacao.');
        }

        redirecionar(APP_URL . 'embarcacoes');
        break;

    default:
        setMensagem('error', 'Acao nao reconhecida.');
        redirecionar(APP_URL . 'embarcacoes');
}
