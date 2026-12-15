#!/bin/sh
# Backup diário cifrado com age. Chave pública em BACKUP_AGE_RECIPIENT; a privada fica fora do servidor.
set -eu
# ash (busybox) suporta pipefail; sem ele uma falha do pg_dump passaria despercebida.
set -o pipefail
umask 077

: "${BACKUP_AGE_RECIPIENT:?BACKUP_AGE_RECIPIENT vazio: backup recusado (sem cifra não há backup)}"

STAMP=$(date +%Y%m%d_%H%M%S)
ARQ="lotecheck_${STAMP}.dump.age"
TMP="/backups/.${ARQ}.parcial"

cd /backups
trap 'rm -f "$TMP"' EXIT
pg_dump --format=custom | age -r "$BACKUP_AGE_RECIPIENT" > "$TMP"
mv "$TMP" "$ARQ"
sha256sum "$ARQ" > "${ARQ%.dump.age}.sha256"

find /backups -maxdepth 1 \( -name 'lotecheck_*.dump.age' -o -name 'lotecheck_*.sha256' \) -mtime +14 -delete
echo "backup ok: $ARQ"