#!/bin/sh
# Teste de restauração: decifra um .dump.age, confere o sha256, restaura num banco descartável do
# postgres-test e compara com as contagens registradas no snapshot do backup.
#
# Uso (a partir da raiz do projeto):
#   docker compose run --rm --no-deps \
#     -v "<pasta-da-identidade>:/identity:ro" -e AGE_IDENTITY_FILE=/identity/chave.txt \
#     --entrypoint sh backup /usr/local/bin/monitorar.sh restore /backups/lotecheck_AAAAMMDD_HHMMSS.dump.age
set -eu
set -o pipefail
umask 077

ARQ="${1:?informe o caminho do .dump.age}"
: "${AGE_IDENTITY_FILE:?informe AGE_IDENTITY_FILE (arquivo com a chave privada age)}"
[ -r "$AGE_IDENTITY_FILE" ] || { echo "identidade age ilegível: $AGE_IDENTITY_FILE" >&2; exit 2; }

DEST_HOST="${RESTORE_HOST:-postgres-test}"
DEST_USER="${RESTORE_USER:-lotecheck_test}"
DEST_PASS="${RESTORE_PASSWORD:-lotecheck-test}"
TMPDIR_R=$(mktemp -d)
SUFIXO=$(od -An -N8 -tx1 /dev/urandom | tr -d '[:space:]')
DEST_DB="lotecheck_restore_$SUFIXO"
CRIADO=0

dest() { PGPASSWORD="$DEST_PASS" psql -h "$DEST_HOST" -U "$DEST_USER" -v ON_ERROR_STOP=1 -X -q -At "$@"; }
limpar() {
  if [ "$CRIADO" -eq 1 ]; then
    dest -d postgres -c "DROP DATABASE $DEST_DB WITH (FORCE)" >/dev/null || true
  fi
  rm -f "$TMPDIR_R/dump" "$TMPDIR_R/counts"
  rmdir "$TMPDIR_R"
}
trap limpar EXIT

SHA="${ARQ%.dump.age}.sha256"
CONTAGENS="${ARQ%.dump.age}.counts"
[ -f "$SHA" ] || { echo "falta $SHA" >&2; exit 2; }
(
  cd "$(dirname "$ARQ")"
  if [ -f "$(basename "$CONTAGENS")" ]; then
    sha256sum "$(basename "$ARQ")" "$(basename "$CONTAGENS")"
  else
    sha256sum "$(basename "$ARQ")"
  fi
) | cmp -s - "$SHA" || { echo 'sha256 diverge' >&2; exit 1; }

age -d -i "$AGE_IDENTITY_FILE" -o "$TMPDIR_R/dump" "$ARQ"
dest -d postgres -c "CREATE DATABASE $DEST_DB"
CRIADO=1
PGPASSWORD="$DEST_PASS" pg_restore -h "$DEST_HOST" -U "$DEST_USER" -d "$DEST_DB" \
  --no-owner --no-privileges --exit-on-error "$TMPDIR_R/dump"

dest -d "$DEST_DB" -f /usr/local/share/lotecheck/contagens.sql > "$TMPDIR_R/counts"
if [ -f "$CONTAGENS" ]; then
  cmp -s "$CONTAGENS" "$TMPDIR_R/counts" || { echo 'contagens divergem do backup' >&2; exit 1; }
  echo 'restauração verificada com as contagens do snapshot'
else
  echo 'arquivo legado restaurado e tabelas verificadas'
fi
