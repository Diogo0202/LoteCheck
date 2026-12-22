#!/bin/sh
# Preserva o código de saída da operação e publica somente estado e tempos.
set -eu
umask 077

job="${1:?informe backup ou restore}"
shift
case "$job" in
  backup) script=/usr/local/bin/backup.sh ;;
  restore) script=/usr/local/bin/restore-test.sh ;;
  *) echo 'operação desconhecida' >&2; exit 2 ;;
esac

inicio=$(date +%s)
codigo=0
sh "$script" "$@" || codigo=$?
fim=$(date +%s)
sucesso=0
if [ "$codigo" -eq 0 ]; then
  sucesso=1
fi

if [ -n "${BACKUP_METRICS_DIR:-}" ]; then
  exec 9>"$BACKUP_METRICS_DIR/.$job.lock"
  flock -x 9
  destino="$BACKUP_METRICS_DIR/$job.prom"
  prefixo="lotecheck_$job"
  ultimo_sucesso=0
  if [ -f "$destino" ]; then
    ultimo_sucesso=$(awk -v chave="${prefixo}_last_success_timestamp_seconds" '$1 == chave && $2 ~ /^[0-9]+$/ { print $2; exit }' "$destino")
    ultimo_sucesso="${ultimo_sucesso:-0}"
  fi
  if [ "$sucesso" -eq 1 ] && [ "$fim" -gt "$ultimo_sucesso" ]; then
    ultimo_sucesso=$fim
  fi
  temp=$(mktemp "$BACKUP_METRICS_DIR/.$job.XXXXXXXX")
  trap 'rm -f "$temp"' EXIT
  {
    printf '%s_last_result %s\n' "$prefixo" "$sucesso"
    printf '%s_last_run_timestamp_seconds %s\n' "$prefixo" "$fim"
    printf '%s_last_success_timestamp_seconds %s\n' "$prefixo" "$ultimo_sucesso"
    printf '%s_duration_seconds %s\n' "$prefixo" "$((fim - inicio))"
  } > "$temp"
  chmod 644 "$temp"
  mv -f "$temp" "$destino"
fi

exit "$codigo"
