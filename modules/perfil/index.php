<?php
/**
 * MODULO: PERFIL DO USUÁRIO
 * Arquivo: index.php - Edição do próprio perfil e senha
 */

require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/assinaturas_usuarios.php';
require_once __DIR__ . '/../../includes/rh_licencas.php';

// Exigir login (qualquer usuário logado pode acessar)
verificar_sessao();

$usuario_id = $_SESSION['usuario_id'];

// Buscar dados do usuário logado
try {
    $stmt = $pdo->prepare("SELECT id, nome, email, cargo, ativo, criado_em, atualizado_em FROM usuarios WHERE id = :id LIMIT 1");
    $stmt->execute([':id' => $usuario_id]);
    $usuario = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$usuario) {
        setMensagem('error', 'Usuário não encontrado.');
        redirecionar(APP_URL . 'login?action=logout');
    }
} catch (Exception $e) {
    error_log('Erro ao buscar perfil: ' . $e->getMessage());
    setMensagem('error', 'Erro ao carregar dados do perfil.');
    redirecionar(APP_URL . 'dashboard');
}

$podeAssinar = in_array($usuario['cargo'], ['ADMIN', 'VISTORIADOR', 'ANALISTA', 'SECRETARIA'], true);
$responsavel = null;
if ($podeAssinar) {
    try {
        $stmtResp = $pdo->prepare("SELECT * FROM responsaveis_assinatura WHERE usuario_id = :uid LIMIT 1");
        $stmtResp->execute([':uid' => $usuario_id]);
        $responsavel = $stmtResp->fetch(PDO::FETCH_ASSOC) ?: null;
    } catch (Exception $e) {
        error_log('Erro ao buscar dados de assinatura do perfil: ' . $e->getMessage());
    }
}

// Processar atualização do perfil
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['atualizar_perfil'])) {
    $csrf = $_POST['csrf_token'] ?? '';
    if (!verificarCSRF($csrf)) {
        setMensagem('error', 'Token de segurança inválido. Tente novamente.');
        redirecionar(APP_URL . 'perfil');
    }

    $nome = trim($_POST['nome'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $senha_atual = $_POST['senha_atual'] ?? '';
    $nova_senha = $_POST['nova_senha'] ?? '';
    $confirma_senha = $_POST['confirma_senha'] ?? '';

    // Validações básicas
    if (empty($nome) || empty($email)) {
        setMensagem('error', 'Nome e email são obrigatórios.');
        redirecionar(APP_URL . 'perfil');
    }

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        setMensagem('error', 'Email inválido.');
        redirecionar(APP_URL . 'perfil');
    }

    // Se quiser alterar senha, precisa informar a senha atual
    if (!empty($nova_senha) || !empty($confirma_senha)) {
        if (empty($senha_atual)) {
            setMensagem('error', 'Informe a senha atual para alterar a senha.');
            redirecionar(APP_URL . 'perfil');
        }

        // Verificar senha atual
        $stmt = $pdo->prepare("SELECT senha_hash FROM usuarios WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => $usuario_id]);
        $hash_salvo = $stmt->fetchColumn();

        if (!password_verify($senha_atual, $hash_salvo)) {
            setMensagem('error', 'Senha atual incorreta.');
            redirecionar(APP_URL . 'perfil');
        }

        if (strlen($nova_senha) < 6) {
            setMensagem('error', 'A nova senha deve ter no mínimo 6 caracteres.');
            redirecionar(APP_URL . 'perfil');
        }

        if ($nova_senha !== $confirma_senha) {
            setMensagem('error', 'A confirmação da senha não confere.');
            redirecionar(APP_URL . 'perfil');
        }

        $senha_hash = password_hash($nova_senha, PASSWORD_DEFAULT);
    } else {
        $senha_hash = null;
    }

    // Atualizar dados
    try {
        $pdo->beginTransaction();

        if ($senha_hash) {
            $stmt = $pdo->prepare("UPDATE usuarios SET nome = :nome, email = :email, senha_hash = :senha, atualizado_em = NOW() WHERE id = :id");
            $stmt->execute([
                ':nome' => $nome,
                ':email' => $email,
                ':senha' => $senha_hash,
                ':id' => $usuario_id
            ]);
        } else {
            $stmt = $pdo->prepare("UPDATE usuarios SET nome = :nome, email = :email, atualizado_em = NOW() WHERE id = :id");
            $stmt->execute([
                ':nome' => $nome,
                ':email' => $email,
                ':id' => $usuario_id
            ]);
        }

        if ($podeAssinar) {
            $cargo_titulo = trim($_POST['cargo_titulo'] ?? '');
            $registro_profissional = trim($_POST['registro_profissional'] ?? '');
            $cpf_cnpj = trim($_POST['cpf_cnpj'] ?? '');

            $arquivoAssinatura = $_FILES['assinatura_imagem'] ?? [];
            $temArquivo = !empty($arquivoAssinatura['tmp_name']) && ($arquivoAssinatura['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
            $assinaturaBase64 = trim($_POST['assinatura_base64'] ?? '');
            $tmpSigFilePerfil = null;

            if (!$temArquivo && !empty($assinaturaBase64) && str_starts_with($assinaturaBase64, 'data:image')) {
                $rawBase64 = substr($assinaturaBase64, strpos($assinaturaBase64, ',') + 1);
                $decodedImg = base64_decode($rawBase64);
                if ($decodedImg !== false) {
                    $tmpSigFilePerfil = tempnam(sys_get_temp_dir(), 'perfil_sig_') . '.png';
                    file_put_contents($tmpSigFilePerfil, $decodedImg);
                    $arquivoAssinatura = [
                        'name' => 'assinatura_desenhada.png',
                        'type' => 'image/png',
                        'tmp_name' => $tmpSigFilePerfil,
                        'error' => UPLOAD_ERR_OK,
                        'size' => filesize($tmpSigFilePerfil),
                    ];
                    $temArquivo = true;
                }
            }

            // Validação mandante NORMAM: CPF é obrigatório para responsáveis e emissão de documentos oficiais
            if ($responsavel || $temArquivo || $cargo_titulo !== '' || $registro_profissional !== '' || $cpf_cnpj !== '') {
                if ($cpf_cnpj === '') {
                    throw new RuntimeException('O CPF do responsável é obrigatório pela NORMAM para validação, fé pública e assinatura de relatórios, ofícios e certificados.');
                }

                $digits = preg_replace('/\D+/', '', $cpf_cnpj);
                $validDoc = (strlen($digits) === 11 && validarCPF($digits)) || (strlen($digits) === 14 && validarCNPJ($digits));
                if (!$validDoc) {
                    throw new RuntimeException('CPF ou CNPJ inválido informado para o perfil de assinatura.');
                }

                if (strlen($digits) === 11) {
                    $cpf_cnpj = preg_replace('/(\d{3})(\d{3})(\d{3})(\d{2})/', '$1.$2.$3-$4', $digits);
                } else {
                    $cpf_cnpj = preg_replace('/(\d{2})(\d{3})(\d{3})(\d{4})(\d{2})/', '$1.$2.$3/$4-$5', $digits);
                }
            }

            if ($responsavel) {
                $respId = (int)$responsavel['id'];
                $image = $temArquivo ? salvarImagemAssinaturaResponsavel($arquivoAssinatura, $respId) : [];

                if (!empty($image['path'])) {
                    $stmtUpResp = $pdo->prepare("UPDATE responsaveis_assinatura 
                        SET nome_completo = :nome,
                            email = :email,
                            cargo_titulo = :cargo_titulo,
                            registro_profissional = :reg,
                            cpf_cnpj = :cpf,
                            assinatura_arquivo = :arq,
                            assinatura_hash = :hash,
                            assinatura_atualizada_em = NOW(),
                            ativo = 1
                        WHERE id = :id");
                    $stmtUpResp->execute([
                        ':nome' => $nome,
                        ':email' => $email,
                        ':cargo_titulo' => $cargo_titulo ?: ($responsavel['cargo_titulo'] ?: $usuario['cargo']),
                        ':reg' => $registro_profissional,
                        ':cpf' => $cpf_cnpj ?: null,
                        ':arq' => $image['path'],
                        ':hash' => $image['hash'],
                        ':id' => $respId
                    ]);
                } else {
                    $stmtUpResp = $pdo->prepare("UPDATE responsaveis_assinatura 
                        SET nome_completo = :nome,
                            email = :email,
                            cargo_titulo = :cargo_titulo,
                            registro_profissional = :reg,
                            cpf_cnpj = :cpf,
                            ativo = 1
                        WHERE id = :id");
                    $stmtUpResp->execute([
                        ':nome' => $nome,
                        ':email' => $email,
                        ':cargo_titulo' => $cargo_titulo ?: ($responsavel['cargo_titulo'] ?: $usuario['cargo']),
                        ':reg' => $registro_profissional,
                        ':cpf' => $cpf_cnpj ?: null,
                        ':id' => $respId
                    ]);
                }
            } elseif (!empty($cargo_titulo) || !empty($registro_profissional) || !empty($cpf_cnpj) || $temArquivo) {
                $stmtInsResp = $pdo->prepare("INSERT INTO responsaveis_assinatura 
                    (nome_completo, email, cpf_cnpj, usuario_id, cargo_titulo, registro_profissional, ativo)
                    VALUES (:nome, :email, :cpf, :uid, :cargo_titulo, :reg, 1)");
                $stmtInsResp->execute([
                    ':nome' => $nome,
                    ':email' => $email,
                    ':cpf' => $cpf_cnpj ?: null,
                    ':uid' => $usuario_id,
                    ':cargo_titulo' => $cargo_titulo ?: $usuario['cargo'],
                    ':reg' => $registro_profissional
                ]);
                $newRespId = (int)$pdo->lastInsertId();
                if ($temArquivo) {
                    $image = salvarImagemAssinaturaResponsavel($arquivoAssinatura, $newRespId);
                    if (!empty($image)) {
                        $pdo->prepare("UPDATE responsaveis_assinatura SET assinatura_arquivo = :arq, assinatura_hash = :hash, assinatura_atualizada_em = NOW() WHERE id = :id")
                            ->execute([':arq' => $image['path'], ':hash' => $image['hash'], ':id' => $newRespId]);
                    }
                }
                if ($tmpSigFilePerfil && file_exists($tmpSigFilePerfil)) {
                    @unlink($tmpSigFilePerfil);
                }
            }
        }

        $pdo->commit();

        // Atualizar sessão
        $_SESSION['usuario_nome'] = $nome;
        $_SESSION['usuario_email'] = $email;

        setMensagem('success', 'Perfil e credenciais de assinatura atualizados com sucesso!');
        redirecionar(APP_URL . 'perfil');
    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Erro ao atualizar perfil: ' . $e->getMessage());
        setMensagem('error', $e instanceof RuntimeException ? $e->getMessage() : 'Erro ao atualizar perfil. Tente novamente.');
        redirecionar(APP_URL . 'perfil');
    }
}

$csrf = gerarCSRF();
$titulo_page = 'Meu Perfil - ' . APP_NAME;
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
?>

<div class="conteudo-principal">
    <div class="card" style="max-width: 700px;">
        <div class="card-header">
            <h3 style="color: var(--accent); margin: 0;">
                <i class="fas fa-user-circle"></i> Meu Perfil
            </h3>
        </div>
        <div class="card-body">
            <form method="POST" action="" id="formPerfil" enctype="multipart/form-data" onsubmit="return validarFormulario('formPerfil')">
                <input type="hidden" name="csrf_token" value="<?php echo h($csrf); ?>">
                <input type="hidden" name="atualizar_perfil" value="1">

                <!-- Nome -->
                <div class="form-group">
                    <label for="nome">
                        <i class="fas fa-user"></i> Nome completo *
                    </label>
                    <input type="text" 
                           id="nome" 
                           name="nome" 
                           placeholder="Seu nome completo" 
                           required 
                           maxlength="150"
                           value="<?php echo h($usuario['nome']); ?>">
                </div>

                <!-- Email -->
                <div class="form-group">
                    <label for="email">
                        <i class="fas fa-envelope"></i> Email *
                    </label>
                    <input type="email" 
                           id="email" 
                           name="email" 
                           placeholder="seu@email.com" 
                           required 
                           maxlength="150"
                           value="<?php echo h($usuario['email']); ?>">
                </div>

                <hr style="border-color: var(--border); margin: 24px 0;">

                <!-- Senha atual (obrigatória para alterar senha) -->
                <div class="form-group">
                    <label for="senha_atual">
                        <i class="fas fa-lock"></i> Senha atual
                    </label>
                    <div class="password-input" style="position: relative;">
                        <input type="password" 
                               id="senha_atual" 
                               name="senha_atual" 
                               placeholder="Digite sua senha atual para alterá-la"
                               style="padding-right: 40px;">
                        <button type="button" 
                                class="toggle-senha" 
                                onclick="toggleSenha('senha_atual', 'icone-senha-atual')"
                                style="position: absolute; right: 10px; top: 50%; transform: translateY(-50%); background: none; border: none; color: var(--text-secondary); cursor: pointer;">
                            <i class="fas fa-eye" id="icone-senha-atual"></i>
                        </button>
                    </div>
                    <small class="text-muted">Preencha apenas se desejar alterar sua senha.</small>
                </div>

                <!-- Nova senha -->
                <div class="form-group">
                    <label for="nova_senha">
                        <i class="fas fa-key"></i> Nova senha
                    </label>
                    <div class="password-input" style="position: relative;">
                        <input type="password" 
                               id="nova_senha" 
                               name="nova_senha" 
                               placeholder="Mínimo 6 caracteres"
                               minlength="6"
                               style="padding-right: 40px;">
                        <button type="button" 
                                class="toggle-senha" 
                                onclick="toggleSenha('nova_senha', 'icone-nova-senha')"
                                style="position: absolute; right: 10px; top: 50%; transform: translateY(-50%); background: none; border: none; color: var(--text-secondary); cursor: pointer;">
                            <i class="fas fa-eye" id="icone-nova-senha"></i>
                        </button>
                    </div>
                </div>

                <!-- Confirmar nova senha -->
                <div class="form-group">
                    <label for="confirma_senha">
                        <i class="fas fa-check-double"></i> Confirmar nova senha
                    </label>
                    <div class="password-input" style="position: relative;">
                        <input type="password" 
                               id="confirma_senha" 
                               name="confirma_senha" 
                               placeholder="Repita a nova senha"
                               minlength="6"
                               style="padding-right: 40px;">
                        <button type="button" 
                                class="toggle-senha" 
                                onclick="toggleSenha('confirma_senha', 'icone-confirma-senha')"
                                style="position: absolute; right: 10px; top: 50%; transform: translateY(-50%); background: none; border: none; color: var(--text-secondary); cursor: pointer;">
                            <i class="fas fa-eye" id="icone-confirma-senha"></i>
                        </button>
                    </div>
                <?php if ($podeAssinar): ?>
                <hr style="border-color: var(--border); margin: 28px 0;">
                
                <div id="assinatura" style="scroll-margin-top: 80px;">
                    <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 8px;">
                        <h4 style="margin: 0; color: var(--accent); font-size: 15px; display: flex; align-items: center; gap: 8px;">
                            <i class="fas fa-signature"></i> Assinatura Manuscrita & Credenciais Técnicas
                        </h4>
                        <?php if (!empty($responsavel['assinatura_arquivo'])): ?>
                            <span class="badge badge-success" style="display: inline-flex; align-items: center; gap: 5px;">
                                <i class="fas fa-check-circle"></i> Assinatura Ativa
                            </span>
                        <?php else: ?>
                            <span class="badge badge-warning" style="display: inline-flex; align-items: center; gap: 5px;">
                                <i class="fas fa-clock"></i> Pendente de Cadastro
                            </span>
                        <?php endif; ?>
                    </div>
                    
                    <small class="text-muted" style="display: block; margin-bottom: 16px; line-height: 1.5;">
                        <i class="fas fa-info-circle"></i> <strong>Exigência NORMAM / DPC:</strong> Conforme normas da Autoridade Marítima, relatórios de vistoria, laudos periciais e certificados exigem a identificação profissional (CREA/CFT) e a rubrica/assinatura do responsável técnico habilitado.
                    </small>

                    <!-- Cargo / Título Profissional com Pills/Chips -->
                    <div class="form-group">
                        <label for="cargo_titulo">
                            <i class="fas fa-user-tie"></i> Cargo / Título Profissional no Documento *
                        </label>
                        <input type="text" 
                               id="cargo_titulo" 
                               name="cargo_titulo" 
                               placeholder="Ex: Secretária, Engenheiro Naval, Vistoriador Naval, Analista Técnico" 
                               maxlength="255"
                               value="<?php echo h($responsavel['cargo_titulo'] ?? ($usuario['cargo'] === 'SECRETARIA' ? 'Secretária' : ($usuario['cargo'] === 'VISTORIADOR' ? 'Vistoriador Naval' : ($usuario['cargo'] === 'ANALISTA' ? 'Analista Técnico de Projetos' : 'Responsável Técnico')))); ?>">
                        <small class="text-muted">Como sua qualificação técnica será impressa no rodapé e no termo de assinatura dos documentos e ofícios.</small>
                        <div style="display: flex; gap: 6px; flex-wrap: wrap; margin-top: 6px;">
                            <span style="font-size: 11px; color: var(--text-secondary); align-self: center;">Sugestões:</span>
                            <button type="button" class="btn btn-sm btn-outline-secondary" style="padding: 2px 8px; font-size: 11px;" onclick="document.getElementById('cargo_titulo').value='Secretária';">Secretária</button>
                            <button type="button" class="btn btn-sm btn-outline-secondary" style="padding: 2px 8px; font-size: 11px;" onclick="document.getElementById('cargo_titulo').value='Secretária Executiva';">Secretária Executiva</button>
                            <button type="button" class="btn btn-sm btn-outline-secondary" style="padding: 2px 8px; font-size: 11px;" onclick="document.getElementById('cargo_titulo').value='Engenheiro Naval';">Engenheiro Naval</button>
                            <button type="button" class="btn btn-sm btn-outline-secondary" style="padding: 2px 8px; font-size: 11px;" onclick="document.getElementById('cargo_titulo').value='Vistoriador Naval';">Vistoriador Naval</button>
                            <button type="button" class="btn btn-sm btn-outline-secondary" style="padding: 2px 8px; font-size: 11px;" onclick="document.getElementById('cargo_titulo').value='Analista Técnico de Projetos';">Analista Técnico</button>
                        </div>
                    </div>

                    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 14px;">
                        <!-- Registro Profissional -->
                        <div class="form-group">
                            <label for="registro_profissional">
                                <i class="fas fa-id-card"></i> Registro Profissional (CREA / CFT) <small class="text-muted" style="font-weight: normal;">(Opcional para Secretaria)</small>
                            </label>
                            <input type="text" 
                                   id="registro_profissional" 
                                   name="registro_profissional" 
                                   placeholder="Ex: CREA PA-12345/D ou deixe em branco" 
                                   maxlength="100"
                                   value="<?php echo h($responsavel['registro_profissional'] ?? ''); ?>">
                            <small class="text-muted">Número do conselho regional de classe ou matrícula técnica (se aplicável).</small>
                        </div>

                        <!-- CPF / CNPJ -->
                        <div class="form-group">
                            <label for="cpf_cnpj">
                                <i class="fas fa-fingerprint"></i> CPF do Responsável *
                            </label>
                            <?php
                            $cpfValorExibicao = $responsavel['cpf_cnpj'] ?? '';
                            $cpfDigitos = preg_replace('/\D/', '', (string)$cpfValorExibicao);
                            if (strlen($cpfDigitos) === 11) {
                                $cpfValorExibicao = preg_replace('/(\d{3})(\d{3})(\d{3})(\d{2})/', '$1.$2.$3-$4', $cpfDigitos);
                            } elseif (strlen($cpfDigitos) === 14) {
                                $cpfValorExibicao = preg_replace('/(\d{2})(\d{3})(\d{3})(\d{4})(\d{2})/', '$1.$2.$3/$4-$5', $cpfDigitos);
                            }
                            ?>
                            <input type="text" 
                                   id="cpf_cnpj" 
                                   name="cpf_cnpj" 
                                   placeholder="000.000.000-00" 
                                   maxlength="18"
                                   autocomplete="off"
                                   oninput="mascararCpfCnpj(this)"
                                   <?= $responsavel ? 'required' : '' ?>
                                   value="<?php echo h($cpfValorExibicao); ?>">
                            <small class="text-muted"><strong>Obrigatório (NORMAM):</strong> O CPF compõe o carimbo de fé pública e a validação de assinatura nos relatórios, ofícios e licenças.</small>
                        </div>
                    </div>

                    <!-- Abas de Cadastro de Assinatura: Upload ou Desenhar -->
                    <div style="margin-top: 14px; border: 1px solid var(--border); border-radius: 8px; padding: 14px; background: var(--bg-surface-2);">
                        <div style="display: flex; gap: 8px; margin-bottom: 12px; border-bottom: 1px solid var(--border); padding-bottom: 8px;">
                            <button type="button" id="btn-tab-upload" class="btn btn-sm btn-primary" onclick="trocarModoAssinaturaPerfil('upload')">
                                <i class="fas fa-upload"></i> Enviar Arquivo de Imagem
                            </button>
                            <button type="button" id="btn-tab-desenho" class="btn btn-sm btn-outline-secondary" onclick="trocarModoAssinaturaPerfil('desenho')">
                                <i class="fas fa-pen"></i> Desenhar Assinatura na Tela
                            </button>
                        </div>

                        <!-- Modo 1: Upload de Imagem -->
                        <div id="modo-upload-assinatura">
                            <div class="form-group" style="margin-bottom: 0;">
                                <label for="assinatura_imagem">
                                    <i class="fas fa-pen-nib"></i> Arquivo da Assinatura Manuscrita (PNG ou JPEG)
                                </label>
                                <input type="file" 
                                       id="assinatura_imagem" 
                                       name="assinatura_imagem" 
                                       accept="image/png,image/jpeg"
                                       onchange="previewAssinaturaInstantanea(this)"
                                       style="background: var(--bg-surface); border: 1px dashed var(--border); padding: 10px; border-radius: 6px; width: 100%;">
                                <small class="text-muted">
                                    Envie a imagem da sua assinatura com <strong>fundo transparente (PNG)</strong> ou papel branco bem iluminado (máx. 2 MB).<br>
                                    <strong class="text-primary">Dica para melhor legibilidade no PDF:</strong> Assine com <strong>caneta de ponta média ou grossa (0.7mm ou 1.0mm)</strong> azul ou preta em papel sulfite branco. Tire a foto bem de cima e recorte rente à assinatura. O sistema ajusta contraste, remoção de fundo e centralização automaticamente.
                                </small>
                            </div>
                        </div>

                        <!-- Modo 2: Desenho em Canvas -->
                        <div id="modo-desenho-assinatura" style="display: none;">
                            <input type="hidden" name="assinatura_base64" id="perfil_assinatura_base64" value="">
                            <label class="form-label" style="font-weight: 600; font-size: 13px;">
                                <i class="fas fa-signature text-accent"></i> Rubrique ou desenhe sua assinatura no quadro abaixo:
                            </label>
                            <div style="background: #ffffff; border: 2px dashed #0d4941; border-radius: 6px; text-align: center; padding: 4px;">
                                <canvas id="canvas-perfil-assinatura" width="550" height="150" style="width: 100%; max-width: 550px; height: 140px; touch-action: none; cursor: crosshair;"></canvas>
                            </div>
                            <div style="display: flex; justify-content: space-between; align-items: center; margin-top: 8px;">
                                <small class="text-muted"><i class="fas fa-info-circle"></i> Use o mouse ou a tela sensível ao toque do seu celular/tablet.</small>
                                <button type="button" class="btn btn-sm btn-outline-danger" onclick="limparCanvasPerfil()">
                                    <i class="fas fa-eraser"></i> Limpar Traçado
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Pré-visualização Instantânea da Nova Imagem Selecionada (ANTES de salvar) -->
                    <div id="box_preview_nova_assinatura" style="display: none; margin-top: 14px; padding: 14px; background: rgba(56, 189, 248, 0.08); border-radius: 8px; border: 1px solid rgba(56, 189, 248, 0.35); animation: fadeIn 0.2s ease;">
                        <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 8px;">
                            <strong style="font-size: 13px; color: var(--accent); display: flex; align-items: center; gap: 6px;">
                                <i class="fas fa-eye"></i> Pré-visualização da Nova Imagem (Antes de Salvar):
                            </strong>
                            <span class="badge badge-success" id="badge_preview_info" style="font-size: 11px;">
                                <i class="fas fa-check"></i> Imagem pronta para salvar
                            </span>
                        </div>
                        <div style="background: repeating-conic-gradient(#e5e7eb 0% 25%, #ffffff 0% 50%) 50% / 16px 16px; border-radius: 6px; padding: 14px; text-align: center; border: 1px dashed var(--accent);">
                            <img id="img_preview_nova_assinatura" src="" alt="Prévia da nova assinatura" style="max-height: 85px; max-width: 100%; object-fit: contain;">
                        </div>
                        <div style="display: flex; align-items: center; justify-content: space-between; margin-top: 8px; gap: 10px; flex-wrap: wrap;">
                            <small id="txt_preview_detalhes" class="text-muted" style="font-size: 11px;"></small>
                            <button type="button" class="btn btn-sm btn-outline-danger" style="padding: 2px 10px; font-size: 11px;" onclick="removerSelecaoAssinatura()">
                                <i class="fas fa-times"></i> Cancelar seleção
                            </button>
                        </div>
                    </div>

                    <!-- Pré-visualização da Assinatura Cadastrada -->
                    <?php if (!empty($responsavel['assinatura_arquivo'])): ?>
                        <div style="margin-top: 14px; padding: 14px; background: var(--bg-surface-2); border-radius: 8px; border: 1px solid var(--border);">
                            <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 8px;">
                                <strong style="font-size: 13px; color: var(--text-primary);"><i class="fas fa-stamp"></i> Assinatura Cadastrada no Sistema:</strong>
                                <span style="font-size: 11px; color: var(--text-secondary);">
                                    Atualizada em: <?php echo !empty($responsavel['assinatura_atualizada_em']) ? date('d/m/Y H:i', strtotime($responsavel['assinatura_atualizada_em'])) : '—'; ?>
                                </span>
                            </div>
                            <div style="background: repeating-conic-gradient(#e5e7eb 0% 25%, #ffffff 0% 50%) 50% / 16px 16px; border-radius: 6px; padding: 14px; text-align: center; border: 1px dashed var(--border);">
                                <img src="<?php echo APP_URL; ?>responsaveis_assinatura/assinatura?id=<?php echo (int)$responsavel['id']; ?>&t=<?php echo !empty($responsavel['assinatura_atualizada_em']) ? strtotime($responsavel['assinatura_atualizada_em']) : time(); ?>" 
                                     alt="Assinatura de <?php echo h($usuario['nome']); ?>" 
                                     style="max-height: 80px; max-width: 100%; object-fit: contain;">
                            </div>
                            <div style="margin-top: 8px; font-size: 11px; color: var(--text-secondary); font-family: monospace; word-break: break-all;">
                                <i class="fas fa-shield-halved"></i> Hash SHA-256: <?php echo h($responsavel['assinatura_hash'] ?? '—'); ?>
                            </div>
                            <small class="text-muted" style="display: block; margin-top: 6px;">
                                <em>Dica: Caso queira alterar ou recadastrar uma nova assinatura, basta selecionar outro arquivo acima e salvar.</em>
                            </small>
                        </div>
                    <?php endif; ?>
                </div>
                <?php endif; ?>

                <!-- Informações da conta -->
                <div style="background: var(--bg-surface-2); border-radius: 8px; padding: 14px 18px; margin-top: 20px; font-size: 13px; color: var(--text-secondary);">
                    <div style="display: flex; justify-content: space-between; margin-bottom: 6px;">
                        <span><i class="fas fa-user-tag"></i> Cargo:</span>
                        <strong style="color: var(--text-primary);"><?php echo h($usuario['cargo']); ?></strong>
                    </div>
                    <div style="display: flex; justify-content: space-between; margin-bottom: 6px;">
                        <span><i class="fas fa-calendar-plus"></i> Criado em:</span>
                        <strong style="color: var(--text-primary);"><?php echo formatarDataCompleta($usuario['criado_em']); ?></strong>
                    </div>
                    <div style="display: flex; justify-content: space-between;">
                        <span><i class="fas fa-calendar-check"></i> Atualizado:</span>
                        <strong style="color: var(--text-primary);"><?php echo formatarDataCompleta($usuario['atualizado_em']); ?></strong>
                    </div>
                </div>

                <!-- Botões -->
                <div class="d-flex gap-2" style="margin-top: 24px;">
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-save"></i> Salvar Alterações
                    </button>
                    <a href="<?php echo APP_URL; ?>dashboard" class="btn btn-secondary">
                        <i class="fas fa-arrow-left"></i> Voltar
                    </a>
                </div>
            </form>
        </div>
    </div>

    <?php
    // Minhas licenças profissionais (RH): alerta de vencida/próxima no próprio perfil.
    // Só alerta — licença vencida não bloqueia o usuário.
    $minhasLicencas = rhLicencasDoUsuario($pdo, $usuario_id);
    $resumoMinhasLic = rhLicencasResumo($pdo, $usuario_id);
    $alertasMinhasLic = (int)$resumoMinhasLic['vencidas'] + (int)$resumoMinhasLic['proximas'] + (int)$resumoMinhasLic['irregulares'];
    ?>
    <div class="card" style="max-width: 700px; margin-top: 18px;">
        <div class="card-header" style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;">
            <h3 style="color: var(--cor-destaque); margin: 0;"><i class="fas fa-id-badge"></i> Minhas Licenças Profissionais</h3>
            <?php if (podeAcessar('rh_licencas')): ?>
            <a href="<?= APP_URL ?>rh/licencas" class="btn btn-secondary btn-sm">Ver todas</a>
            <?php endif; ?>
        </div>
        <div class="card-body">
            <?php if (empty($minhasLicencas)): ?>
                <p style="color:#475569;margin:0;">Nenhuma licença profissional registrada para você. Procure o RH para cadastrar seus documentos (ex.: credencial, registro no conselho).</p>
            <?php else: ?>
                <?php if ($alertasMinhasLic > 0): ?>
                <div style="background:#fffbeb;border:1px solid #fde68a;border-left:4px solid #d97706;border-radius:8px;padding:10px 14px;margin-bottom:12px;font-size:.88rem;color:#78350f;">
                    <strong>Atenção:</strong> <?= (int)$resumoMinhasLic['vencidas'] ?> vencida(s), <?= (int)$resumoMinhasLic['proximas'] ?> próxima(s) do vencimento (<?= (int)$resumoMinhasLic['dias_alerta'] ?> dias) e <?= (int)$resumoMinhasLic['irregulares'] ?> irregular(es). Avise o RH para renovar.
                </div>
                <?php endif; ?>
                <?php foreach ($minhasLicencas as $licMinha): $sitMinha = $licMinha['_situacao']; ?>
                <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;padding:10px 0;border-bottom:1px solid var(--cor-borda);">
                    <div>
                        <strong style="color:#0f172a;"><?= h($licMinha['tipo_documento']) ?></strong>
                        <div style="font-size:.82rem;color:#475569;">
                            <?= h($licMinha['identificacao'] ?: '—') ?><?= !empty($licMinha['orgao_emissor']) ? ' · ' . h($licMinha['orgao_emissor']) : '' ?> ·
                            Validade: <?= !empty($licMinha['data_validade']) ? date('d/m/Y', strtotime($licMinha['data_validade'])) : 'Indeterminada' ?>
                        </div>
                    </div>
                    <span style="display:inline-flex;align-items:center;gap:5px;padding:4px 10px;border-radius:999px;font-size:.78rem;font-weight:700;background:<?= $sitMinha['badge_bg'] ?>;color:<?= $sitMinha['badge_color'] ?>;white-space:nowrap;"><?= h($sitMinha['label']) ?></span>
                </div>
                <?php endforeach; ?>
                <?php if ((int)$resumoMinhasLic['vencidas'] > 0 && podeAcessar('rh_licencas')): ?>
                <div style="margin-top:12px;"><a href="<?= APP_URL ?>rh/licencas?situacao=VENCIDO" class="btn btn-sm btn-secondary">Ver licenças vencidas</a></div>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
function previewAssinaturaInstantanea(input) {
    const box = document.getElementById('box_preview_nova_assinatura');
    const img = document.getElementById('img_preview_nova_assinatura');
    const detalhes = document.getElementById('txt_preview_detalhes');
    const badge = document.getElementById('badge_preview_info');
    
    if (!input.files || !input.files[0]) {
        if (box) box.style.display = 'none';
        return;
    }
    
    const file = input.files[0];
    
    // Validação rápida de tipo
    if (!file.type.match(/^image\/(png|jpeg|jpg)$/i)) {
        alert('Por favor, selecione uma imagem no formato PNG ou JPEG.');
        input.value = '';
        if (box) box.style.display = 'none';
        return;
    }
    
    // Validação de tamanho (máx 2 MB)
    if (file.size > 2 * 1024 * 1024) {
        alert('O arquivo selecionado tem ' + (file.size / (1024 * 1024)).toFixed(1) + ' MB. O limite máximo permitido é 2 MB.');
        input.value = '';
        if (box) box.style.display = 'none';
        return;
    }
    
    const reader = new FileReader();
    reader.onload = function(e) {
        img.src = e.target.result;
        box.style.display = 'block';
        const tamanhoKb = (file.size / 1024).toFixed(1);
        detalhes.innerHTML = '<i class="fas fa-file-image text-primary"></i> <strong>' + escapeHtml(file.name) + '</strong> (' + tamanhoKb + ' KB) — pronta para substituição.';
        badge.innerHTML = '<i class="fas fa-check"></i> Pronta para salvar';
        badge.className = 'badge badge-success';
        
        // Scroll suave até a pré-visualização
        box.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    };
    reader.readAsDataURL(file);
}

function removerSelecaoAssinatura() {
    const input = document.getElementById('assinatura_imagem');
    const box = document.getElementById('box_preview_nova_assinatura');
    const img = document.getElementById('img_preview_nova_assinatura');
    if (input) input.value = '';
    if (img) img.src = '';
    if (box) box.style.display = 'none';
}

function trocarModoAssinaturaPerfil(modo) {
    const btnUpload = document.getElementById('btn-tab-upload');
    const btnDesenho = document.getElementById('btn-tab-desenho');
    const secUpload = document.getElementById('modo-upload-assinatura');
    const secDesenho = document.getElementById('modo-desenho-assinatura');
    
    if (modo === 'desenho') {
        btnUpload.className = 'btn btn-sm btn-outline-secondary';
        btnDesenho.className = 'btn btn-sm btn-primary';
        secUpload.style.display = 'none';
        secDesenho.style.display = 'block';
        removerSelecaoAssinatura();
        inicializarCanvasPerfil();
    } else {
        btnUpload.className = 'btn btn-sm btn-primary';
        btnDesenho.className = 'btn btn-sm btn-outline-secondary';
        secUpload.style.display = 'block';
        secDesenho.style.display = 'none';
        limparCanvasPerfil();
    }
}

let canvasPerfilCtx = null;
let desenhandoPerfil = false;
let canvasPerfilInicializado = false;

function inicializarCanvasPerfil() {
    const canvas = document.getElementById('canvas-perfil-assinatura');
    if (!canvas || canvasPerfilInicializado) return;
    canvasPerfilInicializado = true;
    canvasPerfilCtx = canvas.getContext('2d');
    canvasPerfilCtx.strokeStyle = '#000000';
    canvasPerfilCtx.lineWidth = 2.5;
    canvasPerfilCtx.lineCap = 'round';
    canvasPerfilCtx.lineJoin = 'round';

    function getPos(e) {
        const rect = canvas.getBoundingClientRect();
        const clientX = e.touches ? e.touches[0].clientX : e.clientX;
        const clientY = e.touches ? e.touches[0].clientY : e.clientY;
        const scaleX = canvas.width / rect.width;
        const scaleY = canvas.height / rect.height;
        return {
            x: (clientX - rect.left) * scaleX,
            y: (clientY - rect.top) * scaleY
        };
    }

    function startDraw(e) {
        desenhandoPerfil = true;
        const pos = getPos(e);
        canvasPerfilCtx.beginPath();
        canvasPerfilCtx.moveTo(pos.x, pos.y);
        e.preventDefault();
    }

    function moveDraw(e) {
        if (!desenhandoPerfil) return;
        const pos = getPos(e);
        canvasPerfilCtx.lineTo(pos.x, pos.y);
        canvasPerfilCtx.stroke();
        e.preventDefault();
    }

    function endDraw(e) {
        if (!desenhandoPerfil) return;
        desenhandoPerfil = false;
        atualizarBase64CanvasPerfil();
    }

    canvas.addEventListener('mousedown', startDraw);
    canvas.addEventListener('mousemove', moveDraw);
    window.addEventListener('mouseup', endDraw);

    canvas.addEventListener('touchstart', startDraw, { passive: false });
    canvas.addEventListener('touchmove', moveDraw, { passive: false });
    window.addEventListener('touchend', endDraw);
}

function atualizarBase64CanvasPerfil() {
    const canvas = document.getElementById('canvas-perfil-assinatura');
    const input = document.getElementById('perfil_assinatura_base64');
    if (canvas && input) {
        input.value = canvas.toDataURL('image/png');
    }
}

function limparCanvasPerfil() {
    const canvas = document.getElementById('canvas-perfil-assinatura');
    const input = document.getElementById('perfil_assinatura_base64');
    if (canvas && canvasPerfilCtx) {
        canvasPerfilCtx.clearRect(0, 0, canvas.width, canvas.height);
    }
    if (input) input.value = '';
}

function escapeHtml(text) {
    if (!text) return '';
    const div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
}

document.addEventListener('DOMContentLoaded', function() {
    const el = document.getElementById('cpf_cnpj');
    if (el) {
        if (typeof window.mascararCpfCnpj === 'function') {
            window.mascararCpfCnpj(el);
        }
        el.addEventListener('input', function() {
            if (typeof window.mascararCpfCnpj === 'function') {
                window.mascararCpfCnpj(this);
            }
        });
        el.addEventListener('paste', function() {
            setTimeout(() => {
                if (typeof window.mascararCpfCnpj === 'function') {
                    window.mascararCpfCnpj(this);
                }
            }, 10);
        });
    }
});
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>