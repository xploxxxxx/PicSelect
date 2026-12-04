#!/usr/bin/env bash
# KitaFoto – Syncthing im Container einrichten (wird von install.sh aufgerufen)
#   syncthing-setup.sh        Ordner „KitaFoto Import“ (nur empfangen) und „KitaFoto Austausch“ anlegen
#   syncthing-setup.sh --id   nur die Geräte-ID dieses Servers ausgeben
set -euo pipefail
cd /opt/kitafoto
st() { docker compose exec -T syncthing syncthing cli "$@"; }

# warten, bis Syncthing läuft
for i in $(seq 1 30); do
  if st show system >/dev/null 2>&1; then break; fi
  sleep 2
  [[ $i -eq 30 ]] && { echo "Syncthing antwortet nicht" >&2; exit 1; }
done

if [[ "${1:-}" == "--id" ]]; then
  st show system | grep -o '"myID": *"[^"]*"' | cut -d'"' -f4
  exit 0
fi

have() { st config folders list | grep -qx "$1"; }

if ! have kitafoto-import; then
  st config folders add --id kitafoto-import --label "KitaFoto Import" --path /var/syncthing/import
fi
st config folders kitafoto-import type set receiveonly
st config folders kitafoto-import ignore-perms set true

if ! have kitafoto-austausch; then
  st config folders add --id kitafoto-austausch --label "KitaFoto Austausch" --path /var/syncthing/austausch
fi
st config folders kitafoto-austausch ignore-perms set true
# gelöschte oder überschriebene Dateien 30 Tage im Papierkorb (.stversions) aufheben
st config folders kitafoto-austausch versioning type set trashcan
st config folders kitafoto-austausch versioning params set cleanoutDays 30

# Standardordner von Syncthing wird nicht gebraucht
if have default; then st config folders default delete; fi
echo "Syncthing-Ordner eingerichtet: KitaFoto Import (empfängt nur), KitaFoto Austausch (beide Richtungen)"
