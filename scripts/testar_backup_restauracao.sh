#!/bin/bash
# Testa backup + restauracao em um MySQL temporario (Frente 5 / Prompt 14).
# Nunca toca no banco de producao: o dump e importado em um container
# MySQL descartavel (erp_restore_check) e comparado com a origem.
# Uso (no host Docker, Linux ou Git Bash): ./scripts/testar_backup_restauracao.sh
set -eu

cd "$(dirname "$0")/.." || exit 1

APP_CONTAINER="${APP_CONTAINER:-erp_app}"
DB_CONTAINER="${DB_CONTAINER:-erp_db}"
CHECK_CONTAINER="${CHECK_CONTAINER:-erp_restore_check}"
CHECK_DB="${CHECK_DB:-erp_restore_test}"
MYSQL_IMAGE="${MYSQL_IMAGE:-mysql:8.0}"

read_env_value() {
    [ -f .env ] || return 0
    value=$(grep -m1 "^${1}=" .env | cut -d= -f2-)
    value=${value#\"}; value=${value%\"}
    value=${value#\'}; value=${value%\'}
    printf '%s' "$value"
}

DB_USER="${DB_USER:-$(read_env_value DB_USER)}"; DB_USER="${DB_USER:-erp_user}"
DB_PASS="${DB_PASS:-$(read_env_value DB_PASS)}"; DB_PASS="${DB_PASS:-erp_pass_2026}"
DB_NAME="${DB_NAME:-$(read_env_value DB_NAME)}"; DB_NAME="${DB_NAME:-erp_sistema}"

# O backup gerado dentro do container cai no bind mount (storage/backups/),
# visivel no host em C:\sistema\storage\backups\. Sem docker cp.
DUMP_CONTAINER='/var/www/html/storage/backups/backup_restore_check.sql'
DUMP='/c/sistema/storage/backups/backup_restore_check.sql'
trap 'rm -f "$DUMP" "$DUMP.sha256"; docker rm -f "$CHECK_CONTAINER" >/dev/null 2>&1 || true' EXIT

echo "1) Gerando backup pelo mesmo caminho da tela (criarBackupSql via CLI)..."
# MSYS_NO_PATHCONV=1: sem ele o Git Bash converte o caminho /var/www/html/...
# do script PHP para um caminho Windows e o PHP nao encontra o arquivo
# ("Could not open input file").
MSYS_NO_PATHCONV=1 docker exec "$APP_CONTAINER" php /var/www/html/scripts/gerar_backup_cli.php "--saida=$DUMP_CONTAINER" || { echo 'FALHOU: gerar_backup_cli.php.'; exit 1; }
[ -s "$DUMP" ] || { echo 'FALHOU: backup vazio.'; exit 1; }
grep -q 'CREATE TABLE' "$DUMP" || { echo 'FALHOU: backup sem CREATE TABLE.'; exit 1; }
sha256sum "$DUMP"
echo "Backup OK: $(wc -c < "$DUMP") bytes."

echo "2) Subindo MySQL temporario ${CHECK_CONTAINER}..."
docker rm -f "$CHECK_CONTAINER" >/dev/null 2>&1 || true
docker run -d --rm --name "$CHECK_CONTAINER" -e MYSQL_ROOT_PASSWORD=restore_check -e MYSQL_DATABASE="$CHECK_DB" "$MYSQL_IMAGE" --default-time-zone=-03:00 >/dev/null
# mysqladmin ping sem credenciais responde ainda na fase de inicializacao
# (socket do servidor temporario do entrypoint), antes da senha do root
# existir: esperar ate autenticar de fato, senao o import falha com 1045.
for _ in $(seq 1 60); do
    docker exec -e MYSQL_PWD=restore_check "$CHECK_CONTAINER" mysql -u root -e 'SELECT 1;' >/dev/null 2>&1 && break
    sleep 2
done
docker exec -e MYSQL_PWD=restore_check "$CHECK_CONTAINER" mysql -u root -e 'SELECT 1;' >/dev/null 2>&1 || { echo 'FALHOU: MySQL temporario nao subiu.'; exit 1; }

echo '3) Importando o backup no banco temporario...'
docker exec -i -e MYSQL_PWD=restore_check "$CHECK_CONTAINER" mysql -u root "$CHECK_DB" < "$DUMP"

echo '4) Comparando contagens (origem x restaurado)...'
TABELAS='clientes embarcacoes propostas propostas_servicos vistorias protocolo_dossies analises_planos agendamentos ordens_servico usuarios configuracoes feedback_regras_comunicacao'
FALHAS=0
for tabela in $TABELAS; do
    origem=$(docker exec -e MYSQL_PWD="$DB_PASS" "$DB_CONTAINER" mysql -u "$DB_USER" -D "$DB_NAME" -N -e "SELECT COUNT(*) FROM \`${tabela}\`;" 2>/dev/null)
    restaurado=$(docker exec -e MYSQL_PWD=restore_check "$CHECK_CONTAINER" mysql -u root -D "$CHECK_DB" -N -e "SELECT COUNT(*) FROM \`${tabela}\`;" 2>/dev/null)
    if [ "$origem" = "$restaurado" ]; then
        echo "  OK ${tabela}: ${origem}"
    else
        echo "  DIVERGENTE ${tabela}: origem=${origem} restaurado=${restaurado}"
        FALHAS=$((FALHAS + 1))
    fi
done
tabelas_origem=$(docker exec -e MYSQL_PWD="$DB_PASS" "$DB_CONTAINER" mysql -u "$DB_USER" -D "$DB_NAME" -N -e 'SHOW TABLES;' 2>/dev/null | wc -l)
tabelas_restaurado=$(docker exec -e MYSQL_PWD=restore_check "$CHECK_CONTAINER" mysql -u root -D "$CHECK_DB" -N -e 'SHOW TABLES;' 2>/dev/null | wc -l)
echo "  Tabelas: origem=${tabelas_origem} restaurado=${tabelas_restaurado}"
[ "$tabelas_origem" = "$tabelas_restaurado" ] || FALHAS=$((FALHAS + 1))

if [ "$FALHAS" -gt 0 ]; then
    echo 'FALHOU: restauracao divergente.'
    exit 1
fi
echo 'PASS: backup criado, verificado e restaurado com contagens identicas.'
