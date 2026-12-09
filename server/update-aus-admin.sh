#!/usr/bin/env bash
# PicSelect – Update, ausgelöst über den Admin-Bereich (picselect-update.path ruft das auf)
#
# Die Datei DATA_PATH/update-request sagt, was zu tun ist (eine Zeile):
#   main            Hauptversion (Branch main) von GitHub installieren
#   test            Version zum Ausprobieren (Branch test) installieren; vorher wird die Datenbank extra gesichert
#   main restore    zurück zur Hauptversion und die Datenbank auf den Stand vor dem Umstieg zurücksetzen
#
# Den Stand merkt sich DATA_PATH/update-channel (channel, since, main_version, backup, schema).
# Protokoll: DATA_PATH/update.log, Status: DATA_PATH/update-status
set -uo pipefail
APP_DIR=/opt/picselect
ENV=$APP_DIR/.env
envget() { grep -E "^$1=" "$ENV" | tail -1 | cut -d= -f2-; }
DATA=$(envget DATA_PATH); DATA=${DATA:-/srv/picselect/data}
BACKUP=$(envget BACKUP_PATH); BACKUP=${BACKUP:-/srv/picselect/backup}
REQ=$DATA/update-request; LOG=$DATA/update.log; ST=$DATA/update-status; CH=$DATA/update-channel
DB=$DATA/picselect.sqlite
[[ -f "$REQ" ]] || exit 0
read -r MODE ARG < "$REQ" || true
rm -f "$REQ"
case "${MODE:-main}" in test) BRANCH=test ;; *) BRANCH=main ;; esac
chget() { [[ -f "$CH" ]] && grep -E "^$1=" "$CH" | tail -1 | cut -d= -f2-; }
schema() { [[ -f "$DB" ]] && sqlite3 "$DB" 'PRAGMA user_version' 2>/dev/null || echo 0; }

echo "laeuft $(date +%s)" > "$ST"; chown 33:33 "$ST" 2>/dev/null || true
REPO=$(envget KF_UPDATE_REPO); REPO=${REPO:-xploxxxxx/PicSelect}
{
  echo "Update gestartet: $(date '+%d.%m.%Y %H:%M:%S')"
  echo "Quelle: github.com/$REPO, Branch $BRANCH"
  if [[ $BRANCH == test && "$(chget channel)" != test ]]; then
    # Erster Wechsel auf eine Version zum Ausprobieren: Hauptversion und Datenbank merken, um zurückzukönnen
    mkdir -p "$BACKUP"
    SAVE="$BACKUP/vor-umstieg-$(date +%F_%H%M).sqlite"
    echo "==> Datenbank vor dem Umstieg sichern: $SAVE.gz"
    sqlite3 "$DB" ".backup '$SAVE'" && gzip -f "$SAVE"
    printf 'channel=main\nmain_version=%s\nbackup=%s\nschema=%s\n' "$(cat "$APP_DIR/VERSION" 2>/dev/null || echo ?)" "$SAVE.gz" "$(schema)" > "$CH.neu"
  fi
  KF_REPO="$REPO" KF_BRANCH="$BRANCH" KF_SRC_DIR=/root/picselect-src bash "$APP_DIR/install-von-github.sh" --update
} > "$LOG" 2>&1
rc=$?

if [[ $rc -eq 0 && $BRANCH == test ]]; then
  if [[ -f "$CH.neu" ]]; then sed 's/^channel=main$/channel=test/' "$CH.neu" > "$CH"; rm -f "$CH.neu"
  else sed -i 's/^channel=.*/channel=test/' "$CH"; fi
  grep -q '^since=' "$CH" || echo "since=$(date +%s)" >> "$CH"
elif [[ $rc -eq 0 ]]; then
  BK=$(chget backup)
  if [[ "${ARG:-}" == restore && -n "$BK" && -f "$BK" ]]; then
    {
      echo "==> Datenbank auf den Stand vor dem Umstieg zurücksetzen"
      AFTER="$BACKUP/nach-umstieg-$(date +%F_%H%M).sqlite"
      sqlite3 "$DB" ".backup '$AFTER'" && gzip -f "$AFTER" && echo "   Stand seit dem Umstieg aufgehoben: $AFTER.gz"
      cd "$APP_DIR" && docker compose stop web worker
      gunzip -c "$BK" > "$DB.neu" && rm -f "$DB-wal" "$DB-shm" && mv -f "$DB.neu" "$DB" && chown 33:33 "$DB"
      docker compose start web worker
      echo "   Zurückgesetzt aus $BK"
    } >> "$LOG" 2>&1 || rc=$?
  fi
  [[ $rc -eq 0 ]] && printf 'channel=main\nsince=%s\n' "$(date +%s)" > "$CH"
fi
rm -f "$CH.neu"
chown 33:33 "$CH" 2>/dev/null || true
if [[ $rc -eq 0 ]]; then echo "fertig $(date +%s)" > "$ST"; else echo "fehler $(date +%s)" > "$ST"; echo "Abbruch mit Fehlercode $rc" >> "$LOG"; fi
# Farbcodes aus dem Protokoll entfernen, damit es im Admin lesbar ist
sed -i 's/\x1b\[[0-9;]*m//g' "$LOG" 2>/dev/null || true
chown 33:33 "$LOG" "$ST" 2>/dev/null || true
