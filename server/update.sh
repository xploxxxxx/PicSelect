#!/usr/bin/env bash
# PicSelect – auf eine neue Version aktualisieren
#   Am einfachsten im Admin-Bereich: Einstellungen → System & Update → „Jetzt aktualisieren“.
#   Von Hand in der VM:
#     curl -fsSL https://raw.githubusercontent.com/xploxxxxx/PicSelect/main/install-von-github.sh | sudo bash -s -- --update
#   oder mit einem entpackten Ordner:  sudo bash <ordner>/server/update.sh
#
# Was bleibt erhalten: die .env, die Datenbank (DATA_PATH), alle Fotos und Dateien (MEDIA_PATH),
# die Syncthing-Ordner und die Sicherungen. Ersetzt wird nur das Programm in /opt/picselect.
# Vorher wird die Datenbank gesichert.
set -euo pipefail
SRC_DIR=$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)
APP_DIR=/opt/picselect
[[ $EUID -eq 0 ]] || { echo "Bitte mit sudo starten."; exit 1; }
[[ -f "$APP_DIR/.env" ]] || { echo "Keine Installation in $APP_DIR gefunden – bitte install.sh verwenden."; exit 1; }
OLD=$(cat "$APP_DIR/VERSION" 2>/dev/null || echo "?"); NEW=$(cat "$SRC_DIR/VERSION" 2>/dev/null || echo "?")
echo "==> Update von Version $OLD auf $NEW"
echo "==> Datenbank sichern"
bash "$APP_DIR/server/backup.sh" || true
# install.sh übernimmt das neue Programm, lässt .env und alle Daten unverändert, baut die Container neu
# und richtet neue Dienste ein. Es kann gefahrlos mehrfach laufen.
bash "$SRC_DIR/server/install.sh" --yes
echo "==> Fertig: Version $NEW läuft. Die Datenbank wird beim ersten Aufruf automatisch angepasst."
