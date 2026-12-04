#!/usr/bin/env bash
# KitaFoto – Datenbank sichern (läuft täglich über kitafoto-backup.timer)
# Fotos, Vorschauen und Syncthing-Ordner sichert die Proxmox-Sicherung der ganzen VM (siehe ANLEITUNG.md).
set -euo pipefail
ENV=/opt/kitafoto/.env
envget() { grep -E "^$1=" "$ENV" | tail -1 | cut -d= -f2-; }
DATA=$(envget DATA_PATH); DATA=${DATA:-/srv/kitafoto/data}
DST=$(envget BACKUP_PATH); DST=${DST:-/srv/kitafoto/backup}
KEEP=$(envget BACKUP_KEEP_DAYS); KEEP=${KEEP:-14}
mkdir -p "$DST"
FILE="$DST/kitafoto-$(date +%F_%H%M).sqlite"
sqlite3 "$DATA/kitafoto.sqlite" ".backup '$FILE'"
gzip -f "$FILE"
find "$DST" -name 'kitafoto-*.sqlite.gz' -mtime +"$KEEP" -delete
echo "Gesichert: $FILE.gz"
