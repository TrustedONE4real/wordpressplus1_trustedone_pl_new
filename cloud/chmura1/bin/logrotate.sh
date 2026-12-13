#!/bin/sh
set -eu

BASE="/volume1/Web/chmura1"
LOGDIR="$BASE/logs"

# progi i retencja
MAX_SIZE_BYTES=$((1024*1024))   # 1 MB
KEEP_LOGS=7                     # ile kopii zwykłych logów
KEEP_RAW=3                      # ile kopii raw JSON

rotate_file() {
  f="$1"; keep="$2"
  [ -f "$f" ] || return 0
  size=$(stat -c%s "$f" 2>/dev/null || stat -f%z "$f" 2>/dev/null || echo 0)
  if [ "$size" -ge "$MAX_SIZE_BYTES" ]; then
    ts=$(date +"%Y%m%d-%H%M%S")
    mv "$f" "$f.$ts"
    # kompresja, jeśli dostępne gzip/xz – nie wymagane
    if command -v gzip >/dev/null 2>&1; then gzip -f "$f.$ts"; fglob="$f."*".gz"; else fglob="$f."*; fi
    # zostaw tylko N najnowszych
    ls -1t $fglob 2>/dev/null | awk "NR>$keep" | xargs -r rm -f
    : > "$f"
  fi
}

# główne logi
rotate_file "$LOGDIR/pipeline.log" "$KEEP_LOGS"
rotate_file "$LOGDIR/errors.log"   "$KEEP_LOGS"
rotate_file "$LOGDIR/fetch.log"    "$KEEP_LOGS"
rotate_file "$LOGDIR/push.log"     "$KEEP_LOGS"

# surowe dumpy z OpenAI – mniejsza retencja
rotate_file "$LOGDIR/openai-classifier.raw.json"  "$KEEP_RAW"
rotate_file "$LOGDIR/openai-stage1.raw.json"      "$KEEP_RAW"
rotate_file "$LOGDIR/openai-stage2.raw.json"      "$KEEP_RAW"

exit 0
