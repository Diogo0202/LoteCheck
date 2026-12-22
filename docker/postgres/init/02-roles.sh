#!/bin/sh
# Papéis de menor privilégio do LoteCheck (api, worker, backup). Idempotente.
# Roda sozinho em volume novo (entrypoint oficial do Postgres) e à mão no volume existente:
#   docker compose exec -T postgres sh /docker-entrypoint-initdb.d/02-roles.sh
# O dono do schema (POSTGRES_USER) continua sendo o único que roda migrations.
set -eu

: "${DB_API_USERNAME:?defina DB_API_USERNAME}" "${DB_API_PASSWORD:?defina DB_API_PASSWORD}"
: "${DB_WORKER_USERNAME:?defina DB_WORKER_USERNAME}" "${DB_WORKER_PASSWORD:?defina DB_WORKER_PASSWORD}"
: "${DB_BACKUP_USERNAME:?defina DB_BACKUP_USERNAME}" "${DB_BACKUP_PASSWORD:?defina DB_BACKUP_PASSWORD}"

OWNER="${POSTGRES_USER:?}"
DB="${POSTGRES_DB:-$OWNER}"

# Se o entrypoint ainda não abriu a rede, usa o socket local sem senha (trust local).
psql -v ON_ERROR_STOP=1 --username "$OWNER" --dbname "$DB" \
  -v owner="$OWNER" \
  -v api_u="$DB_API_USERNAME" -v api_p="$DB_API_PASSWORD" \
  -v wrk_u="$DB_WORKER_USERNAME" -v wrk_p="$DB_WORKER_PASSWORD" \
  -v bak_u="$DB_BACKUP_USERNAME" -v bak_p="$DB_BACKUP_PASSWORD" <<'SQL'
-- Cria o papel se faltar; sempre reaplica a senha (rotação) e as propriedades.
SELECT format('CREATE ROLE %I LOGIN', r) FROM unnest(ARRAY[:'api_u', :'wrk_u', :'bak_u']) AS r
WHERE NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = r)
\gexec
SELECT format('ALTER ROLE %I WITH LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE INHERIT PASSWORD %L', u, p)
FROM (VALUES (:'api_u', :'api_p'), (:'wrk_u', :'wrk_p'), (:'bak_u', :'bak_p')) AS t(u, p)
\gexec

-- Ninguém além do dono cria objetos.
REVOKE CREATE ON SCHEMA public FROM PUBLIC;
REVOKE CREATE ON SCHEMA dw FROM PUBLIC;
SELECT format('REVOKE ALL ON DATABASE %I FROM PUBLIC', current_database()) \gexec
SELECT format('GRANT CONNECT ON DATABASE %I TO %I, %I, %I', current_database(), :'api_u', :'wrk_u', :'bak_u') \gexec

-- API: DML em public, leitura em dw.
SELECT format('GRANT USAGE ON SCHEMA public, dw TO %I', :'api_u') \gexec
SELECT format('GRANT SELECT, INSERT, UPDATE, DELETE ON ALL TABLES IN SCHEMA public TO %I', :'api_u') \gexec
SELECT format('GRANT USAGE, SELECT ON ALL SEQUENCES IN SCHEMA public TO %I', :'api_u') \gexec
SELECT format('GRANT SELECT ON ALL TABLES IN SCHEMA dw TO %I', :'api_u') \gexec

-- Worker (outbox:relay + projeções): lê/atualiza outbox_events, lê dimensões de origem
-- (users só id e nome) e escreve em dw. Nenhum DELETE: as projeções só fazem upsert.
SELECT format('GRANT USAGE ON SCHEMA public, dw TO %I', :'wrk_u') \gexec
SELECT format('GRANT %s ON %s TO %I', privilegios, tabela, :'wrk_u')
FROM (VALUES
    ('SELECT, UPDATE', 'public.outbox_events'),
    ('SELECT', 'public.supervisores'),
    ('SELECT', 'public.catalogo_atividades'),
    ('SELECT', 'public.motivos_recusa'),
    ('SELECT (id, lote_id)', 'public.itens_chamado'),
    ('SELECT (id, codigo_id_chamado)', 'public.lotes_chamados'),
    ('SELECT (id, nome)', 'public.users')
) AS permissoes(privilegios, tabela)
WHERE to_regclass(tabela) IS NOT NULL
\gexec
SELECT format('GRANT SELECT, INSERT, UPDATE ON ALL TABLES IN SCHEMA dw TO %I', :'wrk_u') \gexec
SELECT format('GRANT USAGE, SELECT ON ALL SEQUENCES IN SCHEMA dw TO %I', :'wrk_u') \gexec

-- Backup: só leitura.
SELECT format('GRANT pg_read_all_data TO %I WITH INHERIT TRUE', :'bak_u') \gexec

-- Tabelas e sequences futuras criadas pelas migrations (dono = :owner).
SELECT format('ALTER DEFAULT PRIVILEGES FOR ROLE %I IN SCHEMA public GRANT SELECT, INSERT, UPDATE, DELETE ON TABLES TO %I', :'owner', :'api_u') \gexec
SELECT format('ALTER DEFAULT PRIVILEGES FOR ROLE %I IN SCHEMA public GRANT USAGE, SELECT ON SEQUENCES TO %I', :'owner', :'api_u') \gexec
SELECT format('ALTER DEFAULT PRIVILEGES FOR ROLE %I IN SCHEMA dw GRANT SELECT ON TABLES TO %I', :'owner', :'api_u') \gexec
SELECT format('ALTER DEFAULT PRIVILEGES FOR ROLE %I IN SCHEMA dw GRANT SELECT, INSERT, UPDATE ON TABLES TO %I', :'owner', :'wrk_u') \gexec
SELECT format('ALTER DEFAULT PRIVILEGES FOR ROLE %I IN SCHEMA dw GRANT USAGE, SELECT ON SEQUENCES TO %I', :'owner', :'wrk_u') \gexec
SQL
echo "02-roles: papéis api/worker/backup aplicados."
