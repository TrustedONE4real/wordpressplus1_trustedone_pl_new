#!/usr/bin/env bash
set -euo pipefail

trim() {
  local value="$1"
  value="${value#${value%%[![:space:]]*}}"
  value="${value%${value##*[![:space:]]}}"
  printf '%s' "$value"
}

FILE_PATH="${1:-/volume1/cloud-config/.env.local}"

if [[ ! -f "$FILE_PATH" ]]; then
  echo "[load-env] skip: $FILE_PATH not found" >&2
  exit 0
fi

while IFS= read -r line || [[ -n "$line" ]]; do
  [[ -z "$line" || "$line" =~ ^\s*# ]] && continue

  key="${line%%=*}"
  value="${line#*=}"

  key="$(trim "$key")"
  [[ -z "$key" ]] && continue

  value="$(trim "$value")"

  if [[ "$value" =~ ^\".*\"$ || "$value" =~ ^\'.*\'$ ]]; then
    value="${value:1:${#value}-2}"
  fi

  export "$key=$value"
done < "$FILE_PATH"
