#!/usr/bin/env bash
# PicSelect – Update, ausgelöst über den Knopf im Admin-Bereich (picselect-update.path ruft das auf)
# Holt die neueste Version von GitHub und spielt sie mit update.sh ein. Protokoll: DATA_PATH/update.log
set -uo pipefail
APP_DIR=/opt/picselect
ENV=$APP_DIR/.env
envget() { grep -E "^$1=" "$ENV" | tail -1 | cut -d= -f2-; }
DATA=$(envget DATA_PATH); DATA=${DATA:-/srv/picselect/data}
REQ=$DATA/update-request; LOG=$DATA/update.log; ST=$DATA/update-status
[[ -f "$REQ" ]] || exit 0
rm -f "$REQ"
echo "laeuft $(date +%s)" > "$ST"; chown 33:33 "$ST" 2>/dev/null || true
REPO=$(envget KF_UPDATE_REPO); REPO=${REPO:-xploxxxxx/PicSelect}
{
  echo "Update gestartet: $(date '+%d.%m.%Y %H:%M:%S')"
  echo "Quelle: github.com/$REPO"
  KF_REPO="$REPO" KF_SRC_DIR=/root/picselect-src bash "$APP_DIR/install-von-github.sh" --update
} > "$LOG" 2>&1
rc=$?
if [[ $rc -eq 0 ]]; then echo "fertig $(date +%s)" > "$ST"; else echo "fehler $(date +%s)" > "$ST"; echo "Abbruch mit Fehlercode $rc" >> "$LOG"; fi
chown 33:33 "$LOG" "$ST" 2>/dev/null || true
