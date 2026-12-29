#!/bin/sh
# Backup diário cifrado com age. Chave pública em BACKUP_AGE_RECIPIENT; a privada fica fora do servidor.
set -eu
# ash (busybox) suporta pipefail; sem ele uma falha do pg_dump passaria despercebida.
set -o pipefail
umask 077

: "${BACKUP_AGE_RECIPIENT:?BACKUP_AGE_RECIPIENT vazio: backup recusado (sem cifra não há backup)}"

STAMP=$(date +%Y%m%d_%H%M%S)
cd /backups
TEMP=$(mktemp -d /backups/.lotecheck.XXXXXXXX)
BASE="lotecheck_${STAMP}_${TEMP##*.}"
ARQ="$BASE.dump.age"
export BACKUP_DUMP_TEMP="$TEMP/$ARQ"
trap 'rm -f "$BACKUP_DUMP_TEMP" "$TEMP/$BASE.counts" "$TEMP/$BASE.sha256"; rmdir "$TEMP"' EXIT

psql -v ON_ERROR_STOP=1 -X -q -At > "$TEMP/$BASE.counts" <<'SQL'
BEGIN ISOLATION LEVEL REPEATABLE READ READ ONLY;
SELECT pg_export_snapshot() AS backup_snapshot \gset
\setenv BACKUP_PG_SNAPSHOT :backup_snapshot
\! set -eu; set -o pipefail; pg_dump --format=custom --snapshot="$BACKUP_PG_SNAPSHOT" | age -r "$BACKUP_AGE_RECIPIENT" > "$BACKUP_DUMP_TEMP"
\if :SHELL_ERROR
\quit
\endif
\i /usr/local/share/lotecheck/contagens.sql
COMMIT;
SQL

if [ ! -s "$BACKUP_DUMP_TEMP" ] || [ ! -s "$TEMP/$BASE.counts" ]; then
  echo 'backup incompleto' >&2
  exit 1
fi

( cd "$TEMP" && sha256sum "$ARQ" "$BASE.counts" > "$BASE.sha256" )
mv "$BACKUP_DUMP_TEMP" "$TEMP/$BASE.counts" "$TEMP/$BASE.sha256" /backups/

find /backups -maxdepth 1 \( -name 'lotecheck_*.dump.age' -o -name 'lotecheck_*.sha256' -o -name 'lotecheck_*.counts' \) -mtime +14 -delete
echo "backup ok: $ARQ"
