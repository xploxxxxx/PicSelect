#!/usr/bin/env bash
# PicSelect – Zustand auf einen Blick
#   sudo /opt/picselect/server/status.sh
cd /opt/picselect || exit 1
envget() { grep -E "^$1=" .env | tail -1 | cut -d= -f2-; }
DATA=$(envget DATA_PATH); DATA=${DATA:-/srv/picselect/data}
SYNC=$(envget SYNC_PATH); SYNC=${SYNC:-/srv/picselect/sync}
echo "== Container"; docker compose ps --format 'table {{.Service}}\t{{.State}}\t{{.Status}}'
echo; echo "== Hintergrunddienst"
HB=$(sqlite3 "$DATA/picselect.sqlite" "SELECT v FROM settings WHERE k='worker_heartbeat'" 2>/dev/null || echo 0)
if [[ -n "$HB" && $(( $(date +%s) - HB )) -lt 180 ]]; then echo "läuft (zuletzt $(date -d @"$HB" '+%H:%M:%S'))"; else echo "meldet sich nicht – docker compose logs worker"; fi
sqlite3 "$DATA/picselect.sqlite" "SELECT ts || '  ' || msg FROM worker_log ORDER BY id DESC LIMIT 5" 2>/dev/null | sed 's/^/  /'
echo; echo "== Syncthing-Geräte-ID"; ./server/syncthing-setup.sh --id 2>/dev/null || echo "nicht erreichbar"
echo; echo "== Speicher"; du -sh "$DATA" "$SYNC/import" "$SYNC/austausch" 2>/dev/null; df -h "$DATA" | tail -1
echo; echo "== Firewall"; nft list table inet picselect >/dev/null 2>&1 && echo "aktiv" || echo "NICHT aktiv"
