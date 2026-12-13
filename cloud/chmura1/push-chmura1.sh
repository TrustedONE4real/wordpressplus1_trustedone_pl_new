#!/usr/bin/env bash
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
LOG_DIR="$ROOT_DIR/logs"
LOG_FILE="$LOG_DIR/push.log"

mkdir -p "$LOG_DIR"

REMOTE_USER="${REMOTE_USER:-}"
REMOTE_HOST="${REMOTE_HOST:-}"
REMOTE_PATH="${REMOTE_PATH:-}"
REMOTE_PORT="${REMOTE_PORT:-22}"
SSH_OPTIONS="${SSH_OPTIONS:-}"
SSH_KEY="${SSH_KEY:-}"

DATA_DIR="$ROOT_DIR/data"
HISTORY_DIR="$DATA_DIR/history"
REMOTE_HISTORY="${REMOTE_PATH%/}/history"

SSH_COMMAND=(ssh -p "$REMOTE_PORT")
if [[ -n "$SSH_KEY" ]]; then
  SSH_COMMAND+=(-i "$SSH_KEY")
fi
if [[ -n "$SSH_OPTIONS" ]]; then
  # shellcheck disable=SC2206
  EXTRA_OPTS=($SSH_OPTIONS)
  SSH_COMMAND+=("${EXTRA_OPTS[@]}")
fi
SSH_E="${SSH_COMMAND[*]}"

if [[ -z "$REMOTE_USER" || -z "$REMOTE_HOST" || -z "$REMOTE_PATH" ]]; then
  echo "[push-chmura1] REMOTE_USER/REMOTE_HOST/REMOTE_PATH must be set" | tee -a "$LOG_FILE" >&2
  exit 1
fi

timestamp() {
  date '+%F %T'
}

{
  printf '[%s] push start\n' "$(timestamp)"
  "${SSH_COMMAND[@]}" "${REMOTE_USER}@${REMOTE_HOST}" "mkdir -p '${REMOTE_HISTORY}'"
  rsync -avz --delete \
    "$DATA_DIR/latest.json" \
    "${REMOTE_USER}@${REMOTE_HOST}:${REMOTE_PATH}/" \
    -e "$SSH_E"
  if [[ -d "$HISTORY_DIR" ]]; then
    rsync -avz --ignore-existing \
      "$HISTORY_DIR/" \
      "${REMOTE_USER}@${REMOTE_HOST}:${REMOTE_HISTORY}/" \
      -e "$SSH_E"
  fi
  printf '[%s] push OK\n' "$(timestamp)"
} >> "$LOG_FILE" 2>&1
