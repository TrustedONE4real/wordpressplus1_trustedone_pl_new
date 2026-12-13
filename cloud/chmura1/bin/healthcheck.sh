#!/bin/sh
set -eu

BASE="/volume1/Web/chmura1"
DATA="$BASE/data/latest.json"
LOGDIR="$BASE/logs"

# Progi (możesz nadpisać w ENV)
MAX_AGE_MIN="${MAX_AGE_MIN:-90}"          # ile minut może mieć latest.json
MAX_LOG_BYTES="${MAX_LOG_BYTES:-2097152}" # 2 MiB

# Załaduj sekrety/ENV (jeśli są)
[ -f "$BASE/bin/load-env.sh" ] && . "$BASE/bin/load-env.sh" || true

fail=0

say_ok()   { printf "[OK]   %s\n" "$*"; }
say_fail() { printf "[FAIL] %s\n" "$*" >&2; fail=1; }

# 1) Świeżość latest.json
if [ ! -s "$DATA" ]; then
  say_fail "Brak lub pusty $DATA"
else
  # BusyBox: użyj find -mmin do oceny świeżości
  if find "$DATA" -mmin "-$MAX_AGE_MIN" | grep -q . ; then
    say_ok "latest.json świeży (<${MAX_AGE_MIN}min)"
  else
    say_fail "latest.json starszy niż ${MAX_AGE_MIN}min"
  fi
fi

# 2) Wielkość logów po rotacji (żaden nie powinien przekraczać MAX_LOG_BYTES)
if [ -d "$LOGDIR" ]; then
  too_big=0
  for f in "$LOGDIR"/*.log "$LOGDIR"/openai-*.raw.json; do
    [ -f "$f" ] || continue
    sz=$(wc -c < "$f" 2>/dev/null || echo 0)
    if [ "$sz" -gt "$MAX_LOG_BYTES" ]; then
      say_fail "Log za duży: $(basename "$f") = ${sz}B (limit ${MAX_LOG_BYTES}B)"
      too_big=1
    fi
  done
  [ "$too_big" -eq 0 ] && say_ok "Rozmiary logów < ${MAX_LOG_BYTES}B"
else
  say_fail "Brak katalogu logów: $LOGDIR"
fi

# 3) Status SSH (bez hasła), jeśli REMOTE_* skonfigurowane
if [ "${REMOTE_HOST:-}" ] && [ "${REMOTE_USER:-}" ] && [ "${REMOTE_PORT:-}" ]; then
  SSH_KEY_PATH="${SSH_KEY:-/volume1/cloud-config/id_ed25519}"
  SSH_OPTS="${SSH_OPTIONS:- -o StrictHostKeyChecking=accept-new}"
  if [ ! -f "$SSH_KEY_PATH" ]; then
    say_fail "Brak klucza SSH: $SSH_KEY_PATH"
  else
    chmod 600 "$SSH_KEY_PATH" 2>/dev/null || true
    if ssh -o BatchMode=yes -o ConnectTimeout=8 -i "$SSH_KEY_PATH" -p "$REMOTE_PORT" $SSH_OPTS \
         -l "$REMOTE_USER" "$REMOTE_HOST" 'echo OK' >/dev/null 2>&1; then
      say_ok "SSH OK (klucz, bez hasła) do ${REMOTE_USER}@${REMOTE_HOST}:${REMOTE_PORT}"
    else
      say_fail "SSH nie działa bez hasła do ${REMOTE_USER}@${REMOTE_HOST}:${REMOTE_PORT}"
    fi
  fi
else
  printf "[SKIP] SSH check pominięty (brak REMOTE_* w ENV)\n"
fi

exit "$fail"
