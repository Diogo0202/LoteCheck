#!/bin/sh
set -eu
STAMP=$(date +%Y%m%d_%H%M%S)
pg_dump --format=custom --file="/backups/lotecheck_${STAMP}.dump"
find /backups -name 'lotecheck_*.dump' -mtime +14 -delete
