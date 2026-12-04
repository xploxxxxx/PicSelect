#!/usr/bin/env bash
# PicSelect – Datenbank sichern (läuft täglich über picselect-backup.timer)
# Fotos, Vorschauen und Syncthing-Ordner sichert die Proxmox-Sicherung der ganzen VM (siehe ANLEITUNG.md).
set -euo pipefail
ENV=/opt/picselect/.env
envget() { grep -E "^$1=" "$ENV" | tail -1 | cut -d= -f2-; }
DATA=$(envget DATA_PATH); DATA=${DATA:-/srv/picselect/data}
DST=$(envget BACKUP_PATH); DST=${DST:-/srv/picselect/backup}
KEEP=$(envget BACKUP_KEEP_DAYS); KEEP=${KEEP:-14}
mkdir -p "$DST"
FILE="$DST/picselect-$(date +%F_%H%M).sqlite"
sqlite3 "$DATA/picselect.sqlite" ".backup '$FILE'"
gzip -f "$FILE"
find "$DST" -name 'picselect-*.sqlite.gz' -mtime +"$KEEP" -delete
echo "Gesichert: $FILE.gz"
