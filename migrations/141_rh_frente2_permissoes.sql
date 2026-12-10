-- Migration 141: Frente 2 - RH, licenças e permissões (matriz módulo/ação + unidades)
-- Não cria tabelas: reutiliza escritorios (077), usuario_escritorios (078),
-- usuario_permissoes e rh_licencas (138). Apenas semeia permissões.
-- INSERT IGNORE preserva qualquer negação explícita já configurada (permitido=0).
-- Ordem importa: gerenciar=1 (quem já gerencia usuários) antes de gerenciar=0.

-- Ver licenças (rh_licencas): vistoriadores e analistas veem as próprias.
INSERT IGNORE INTO usuario_permissoes (usuario_id, permissao, permitido)
SELECT id, 'rh_licencas', 1 FROM usuarios WHERE cargo IN ('VISTORIADOR', 'ANALISTA') AND excluido_em IS NULL;

-- Ver licenças: quem já gerencia usuários também vê licenças (gestores RH).
INSERT IGNORE INTO usuario_permissoes (usuario_id, permissao, permitido)
SELECT usuario_id, 'rh_licencas', 1 FROM usuario_permissoes WHERE permissao = 'usuarios' AND permitido = 1;

-- Gerenciar licenças (rh_licencas_gerenciar): quem já gerencia usuários continua gerenciando.
INSERT IGNORE INTO usuario_permissoes (usuario_id, permissao, permitido)
SELECT usuario_id, 'rh_licencas_gerenciar', 1 FROM usuario_permissoes WHERE permissao = 'usuarios' AND permitido = 1;

-- Gerenciar licenças: vistoriadores/analistas sem gestão explícita ficam só com Ver.
INSERT IGNORE INTO usuario_permissoes (usuario_id, permissao, permitido)
SELECT id, 'rh_licencas_gerenciar', 0 FROM usuarios WHERE cargo IN ('VISTORIADOR', 'ANALISTA') AND excluido_em IS NULL;
