#!/bin/sh
# Teste de restauração: decifra um .dump.age, confere o sha256, restaura num banco descartável do
# postgres-test e compara contagens com o banco de origem. Sai com código != 0 em qualquer divergência.
#
# Uso (a partir da raiz do projeto):
#   docker compose run --rm --no-deps \
#     -v "<pasta-da-identidade>:/identity:ro" -e AGE_IDENTITY_FILE=/identity/chave.txt \
#     --entrypoint sh backup /usr/local/bin/restore-test.sh /backups/lotecheck_AAAAMMDD_HHMMSS.dump.age
set -eu
set -o pipefail
umask 077

ARQ="${1:?informe o caminho do .dump.age}"
: "${AGE_IDENTITY_FILE:?informe AGE_IDENTITY_FILE (arquivo com a chave privada age)}"
[ -r "$AGE_IDENTITY_FILE" ] || { echo "identidade age ilegível: $AGE_IDENTITY_FILE" >&2; exit 2; }

# Origem: PG* do serviço backup. Destino: postgres-test (descartável).
DEST_HOST="${RESTORE_HOST:-postgres-test}"
DEST_USER="${RESTORE_USER:-lotecheck_test}"
DEST_PASS="${RESTORE_PASSWORD:-lotecheck-test}"
DEST_DB="lotecheck_restore"
TMPDIR_R=$(mktemp -d)
FALHA=0

dest() { PGPASSWORD="$DEST_PASS" psql -h "$DEST_HOST" -U "$DEST_USER" -v ON_ERROR_STOP=1 -X -q -At "$@"; }
limpar() {
  dest -d postgres -c "DROP DATABASE IF EXISTS $DEST_DB WITH (FORCE)" >/dev/null 2>&1 || true
  rm -rf "$TMPDIR_R"
}
trap limpar EXIT

# 1. Integridade do arquivo cifrado.
SHA="${ARQ%.dump.age}.sha256"
[ -f "$SHA" ] || { echo "falta $SHA" >&2; exit 2; }
( cd "$(dirname "$ARQ")" && sha256sum -c "$(basename "$SHA")" ) || { echo "sha256 diverge" >&2; exit 1; }

# 2. Decifra e restaura.
age -d -i "$AGE_IDENTITY_FILE" -o "$TMPDIR_R/dump" "$ARQ"
dest -d postgres -c "DROP DATABASE IF EXISTS $DEST_DB WITH (FORCE)"
dest -d postgres -c "CREATE DATABASE $DEST_DB"
PGPASSWORD="$DEST_PASS" pg_restore -h "$DEST_HOST" -U "$DEST_USER" -d "$DEST_DB" \
  --no-owner --no-privileges --exit-on-error "$TMPDIR_R/dump"

# 3. Compara contagens com a origem.
for T in public.lotes_chamados public.itens_chamado public.outbox_events dw.fato_item_chamado; do
  ORIGEM=$(psql -v ON_ERROR_STOP=1 -X -q -At -c "SELECT count(*) FROM $T")
  RESTAURADO=$(dest -d "$DEST_DB" -c "SELECT count(*) FROM $T")
  if [ "$ORIGEM" = "$RESTAURADO" ]; then
    echo "OK    $T origem=$ORIGEM restaurado=$RESTAURADO"
  else
    echo "DIFF  $T origem=$ORIGEM restaurado=$RESTAURADO" >&2
    FALHA=1
  fi
done

[ "$FALHA" -eq 0 ] && echo "restauração verificada" || { echo "restauração DIVERGENTE" >&2; exit 1; }