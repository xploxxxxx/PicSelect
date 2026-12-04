#!/usr/bin/env bash
# PicSelect – auf eine neue Version aktualisieren
#   1. Neue Version (ZIP) auf die VM kopieren und entpacken, z. B. nach ~/picselect-neu
#   2. sudo bash ~/picselect-neu/server/update.sh
# Die .env, die Datenbank und alle Fotos bleiben erhalten. Vorher wird die Datenbank gesichert.
set -euo pipefail
SRC_DIR=$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)
APP_DIR=/opt/picselect
[[ $EUID -eq 0 ]] || { echo "Bitte mit sudo starten."; exit 1; }
[[ -f "$APP_DIR/.env" ]] || { echo "Keine Installation in $APP_DIR gefunden – bitte install.sh verwenden."; exit 1; }
echo "==> Datenbank sichern"
"$APP_DIR/server/backup.sh" || true
if [[ "$SRC_DIR" != "$APP_DIR" ]]; then
  echo "==> Neue Version nach $APP_DIR kopieren"
  rsync -a --delete --exclude '.env' --exclude 'nginx-fuer-den-proxy.conf' "$SRC_DIR"/ "$APP_DIR"/
  chmod +x "$APP_DIR"/server/*.sh
fi
cd "$APP_DIR"
echo "==> Container neu bauen und starten"
docker compose build --pull web
docker compose up -d
systemctl restart picselect-firewall.service || true
echo "==> Fertig. Die Datenbank wird beim ersten Aufruf automatisch angepasst."
docker compose ps
