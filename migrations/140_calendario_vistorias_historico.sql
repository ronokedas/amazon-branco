-- 140_calendario_vistorias_historico.sql
-- Frente 4 (Prompt 05): calendario por status real + historico de reagendamento.
-- NAO cria status literal "S": a condicao critica usa a exigencia A/S
-- (antes_de_suspender) ja existente no sistema. Regra configuravel em
-- configuracoes.calendario_regra_critica (JSON) - ver includes/agenda_calendario.php.
-- Seguro para reexecucao (IF NOT EXISTS / INSERT IGNORE).

CREATE TABLE IF NOT EXISTS agendamentos_historico (
    id CHAR(36) NOT NULL DEFAULT (UUID()),
    agendamento_id CHAR(36) NOT NULL,
    data_anterior DATE DEFAULT NULL,
    hora_anterior TIME DEFAULT NULL,
    data_nova DATE DEFAULT NULL,
    hora_nova TIME DEFAULT NULL,
    motivo VARCHAR(500) NOT NULL,
    alterado_por CHAR(36) DEFAULT NULL,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_hist_agendamento (agendamento_id, criado_em),
    CONSTRAINT fk_hist_agendamento FOREIGN KEY (agendamento_id) REFERENCES agendamentos (id) ON DELETE CASCADE,
    CONSTRAINT fk_hist_alterado_por FOREIGN KEY (alterado_por) REFERENCES usuarios (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
INSERT IGNORE INTO configuracoes (chave, valor, descricao) VALUES
('calendario_regra_critica', '{"critica":["exigencia_as_pendente","vistoria_retorno_as_ou_reprovada","retorno_exigencias_pendente"],"resolvida":["vistoria_aprovada_com_exigencias_resolvidas","retorno_concluido"],"observacao":"Regra pendente de confirmacao com a operacao (reuniao 07/12/2026, transcricao ambigua ~02:19 v3). Nao existe status literal S. Critica = exigencia A/S (antes_de_suspender=1, conforme=nao, status_item diferente de cumprida) pendente na vistoria mais recente, ou vistoria RETORNO_AS/REPROVADA, ou retorno de exigencias pendente de agendamento. Resolvida = vistoria APROVADA/APROVADA_COM_EXIGENCIAS sem A/S pendente e com exigencias ja registradas, ou retorno CONCLUIDO."}', 'Regra do calendario de vistorias (JSON): o que conta como situacao critica e resolvida. Amarelo = normal.');
