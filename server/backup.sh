#!/usr/bin/env bash
# PicSelect – Datenbank sichern (stündlich über picselect-backup.timer, außerdem vor jedem Update)
# Ziel ist BACKUP_PATH, normalerweise auf der Medien-Platte vom NAS. Die Fotos liegen dort ohnehin.
# Aufbewahrung: die letzten 48 Stunden stündlich, danach je Tag eine Sicherung für BACKUP_KEEP_DAYS Tage.
set -euo pipefail
ENV=/opt/picselect/.env
envget() { grep -E "^$1=" "$ENV" | tail -1 | cut -d= -f2-; }
DATA=$(envget DATA_PATH); DATA=${DATA:-/srv/picselect/data}
DST=$(envget BACKUP_PATH); DST=${DST:-/srv/picselect/backup}
KEEP=$(envget BACKUP_KEEP_DAYS); KEEP=${KEEP:-30}
[[ -f "$DATA/picselect.sqlite" ]] || { echo "Noch keine Datenbank."; exit 0; }
mkdir -p "$DST"
FILE="$DST/picselect-$(date +%F_%H%M).sqlite"
sqlite3 "$DATA/picselect.sqlite" ".backup '$FILE'"
gzip -f "$FILE"
# Stündliche Sicherungen älter als 2 Tage löschen, außer der ersten des Tages
find "$DST" -maxdepth 1 -name 'picselect-*.sqlite.gz' -mmin +2880 -printf '%f\n' | sort \
  | awk -F'[-_.]' '{d=$2$3$4; if (seen[d]++) print}' | sed "s#^#$DST/#" | xargs -r rm -f
find "$DST" -name 'picselect-*.sqlite.gz' -mtime +"$KEEP" -delete
cp -f "$ENV" "$DST/env-sicherung" 2>/dev/null && chmod 600 "$DST/env-sicherung" || true
echo "Gesichert: $FILE.gz"
