#!/usr/bin/env bash
# PicSelect – Mac mit dem Server verbinden (Syncthing)
#   sudo /opt/picselect/server/mac-verbinden.sh <GERÄTE-ID-DES-MAC> ["Name"]
# Die Geräte-ID steht in der Syncthing-App am Mac unter Aktionen → Kennung anzeigen.
# Danach am Mac die Einladung zu beiden Ordnern annehmen (siehe ANLEITUNG.md).
set -euo pipefail
ID=${1:-}; NAME=${2:-Mac}
[[ $EUID -eq 0 ]] || { echo "Bitte mit sudo starten."; exit 1; }
[[ "$ID" =~ ^[A-Z0-9]{7}(-[A-Z0-9]{7}){7}$ ]] || { echo "Bitte die Geräte-ID des Mac angeben (8 Blöcke à 7 Zeichen, mit Bindestrichen)."; exit 1; }
cd /opt/picselect
st() { docker compose exec -T syncthing syncthing cli "$@"; }
if ! st config devices list | grep -qx "$ID"; then
  st config devices add --device-id "$ID" --name "$NAME"
fi
for f in picselect-import picselect-austausch; do
  st config folders "$f" devices list 2>/dev/null | grep -qx "$ID" || st config folders "$f" devices add --device-id "$ID"
done
SERVER_ID=$(st show system | grep -o '"myID": *"[^"]*"' | cut -d'"' -f4)
cat <<INFO
Verbunden: „$NAME“ ist eingetragen und für beide Ordner freigegeben.

Jetzt am Mac in Syncthing:
  1. „Gerät hinzufügen“ → Geräte-ID des Servers:
       $SERVER_ID
     Adresse (unter „Erweitert“): tcp://<deine feste IP>:22000
  2. Die Einladungen zu „PicSelect Import“ und „PicSelect Austausch“ annehmen:
       PicSelect Import    → Ordner ~/PicSelect/Import,    Ordnertyp „Nur senden“
       PicSelect Austausch → Ordner ~/PicSelect/Austausch, Ordnertyp „Senden & Empfangen“
INFO
