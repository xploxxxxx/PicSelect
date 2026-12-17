#!/usr/bin/env bash
# PicSelect – Medien-Platte (auf dem NAS) einbinden
#
# Die Fotos, fertigen Dateien, Vorschauen, Syncthing-Ordner und die Datenbank-Sicherungen liegen auf einer
# eigenen Platte. Die VM bekommt sie vom Proxmox-Host (Speicher auf dem NAS, z. B. NFS- oder iSCSI-Speicher in Proxmox).
# Die Datenbank selbst bleibt auf der Systemplatte der VM (schnell und sicher) und wird stündlich auf die Medien-Platte gesichert.
#
#   sudo bash /opt/picselect/server/medien-platte.sh            Platte suchen, einbinden, vorhandene Daten umziehen
#   sudo bash /opt/picselect/server/medien-platte.sh --yes      ohne Rückfrage (leere Platte wird formatiert)
#   sudo bash /opt/picselect/server/medien-platte.sh --device /dev/sdb
#
# Eine Platte wird nur formatiert, wenn sie komplett leer ist (keine Partitionen, kein Dateisystem).
# Das Skript kann gefahrlos mehrfach laufen.
set -euo pipefail
APP_DIR=/opt/picselect
ENV=$APP_DIR/.env
MNT=/srv/picselect/media
LABEL=picselect-media
YES=0; DEV=""
while [[ $# -gt 0 ]]; do
  case "$1" in
    --yes|-y) YES=1; shift ;;
    --device) DEV="$2"; shift 2 ;;
    *) echo "Unbekannte Option: $1" >&2; exit 1 ;;
  esac
done
[[ $EUID -eq 0 ]] || { echo "Bitte mit sudo starten." >&2; exit 1; }
say() { printf '\n\033[1;32m==> %s\033[0m\n' "$*"; }

# ---- Platte finden --------------------------------------------------------------------
if [[ -z "$DEV" ]]; then
  DEV=$(blkid -L "$LABEL" 2>/dev/null || true)
fi
if [[ -z "$DEV" ]]; then
  ROOTDISK=$(lsblk -no PKNAME "$(findmnt -no SOURCE /)" 2>/dev/null | head -1)
  while read -r name type; do
    [[ "$type" == disk ]] || continue
    [[ "$(basename "$name")" == "$ROOTDISK" ]] && continue
    [[ "$name" == /dev/sr* || "$name" == /dev/loop* ]] && continue
    # leer: keine Partitionen und kein Dateisystem
    if [[ $(lsblk -no NAME "$name" | wc -l) -eq 1 && -z "$(blkid -o value -s TYPE "$name" 2>/dev/null)" ]]; then DEV=$name; break; fi
  done < <(lsblk -dpno NAME,TYPE)
fi
if [[ -z "$DEV" ]]; then
  echo "Keine Medien-Platte gefunden – Fotos bleiben auf der Systemplatte."
  echo "Platte im Proxmox hinzufügen (Hardware → Hinzufügen → Festplatte, Speicher = NAS) und dieses Skript erneut starten."
  exit 0
fi

# ---- Formatieren (nur wenn leer) -------------------------------------------------------------
if [[ -z "$(blkid -o value -s TYPE "$DEV" 2>/dev/null)" ]]; then
  if [[ $(lsblk -no NAME "$DEV" | wc -l) -ne 1 ]]; then echo "$DEV hat Partitionen – bitte selbst prüfen, ich formatiere nichts." >&2; exit 1; fi
  SIZE=$(lsblk -dno SIZE "$DEV")
  if [[ $YES -ne 1 ]]; then
    read -r -p "Leere Platte $DEV ($SIZE) für PicSelect formatieren? (j/n) " a
    [[ "$a" == [jJ]* ]] || { echo "Abgebrochen."; exit 1; }
  fi
  say "Formatiere $DEV ($SIZE) als ext4 mit Namen $LABEL"
  mkfs.ext4 -q -L "$LABEL" "$DEV"
elif [[ "$(blkid -o value -s LABEL "$DEV" 2>/dev/null)" != "$LABEL" ]]; then
  echo "$DEV hat schon ein Dateisystem ohne den Namen $LABEL – ich verwende es nicht." >&2; exit 1
fi

# ---- Einbinden ------------------------------------------------------------------------
mkdir -p "$MNT"
if ! grep -q "LABEL=$LABEL" /etc/fstab; then
  echo "LABEL=$LABEL $MNT ext4 defaults,noatime,nofail,x-systemd.device-timeout=30s 0 2" >> /etc/fstab
  systemctl daemon-reload
fi
mountpoint -q "$MNT" || mount "$MNT"
touch "$MNT/.picselect-media"   # Markierung: die App prüft, ob die Platte da ist
say "Medien-Platte eingebunden: $MNT ($(df -h --output=size "$MNT" | tail -1 | tr -d ' '))"

# ---- Vorhandene Daten umziehen -------------------------------------------------------------
envget() { grep -E "^$1=" "$ENV" 2>/dev/null | tail -1 | cut -d= -f2-; }
envset() { if grep -qE "^$1=" "$ENV"; then sed -i "s#^$1=.*#$1=$2#" "$ENV"; else echo "$1=$2" >> "$ENV"; fi; }
if [[ -f "$ENV" ]]; then
  DATA=$(envget DATA_PATH); DATA=${DATA:-/srv/picselect/data}
  OLD_MEDIA=$(envget MEDIA_PATH); OLD_MEDIA=${OLD_MEDIA:-$DATA}
  OLD_SYNC=$(envget SYNC_PATH); OLD_SYNC=${OLD_SYNC:-/srv/picselect/sync}
  OLD_BACKUP=$(envget BACKUP_PATH); OLD_BACKUP=${OLD_BACKUP:-/srv/picselect/backup}
  moved=0
  move() { # move QUELLE ZIEL
    [[ -d "$1" && "$1" != "$2" ]] || return 0
    [[ -n "$(ls -A "$1" 2>/dev/null)" ]] || { rmdir "$1" 2>/dev/null || true; return 0; }
    if [[ $moved -eq 0 ]]; then say "Container anhalten und Daten auf die Medien-Platte umziehen"; (cd "$APP_DIR" && docker compose stop) >/dev/null 2>&1 || true; moved=1; fi
    mkdir -p "$2"; echo "   $1 → $2"
    rsync -a "$1"/ "$2"/ && rm -rf "$1"
  }
  for d in photos finals cache jobs; do move "$OLD_MEDIA/$d" "$MNT/$d"; done
  move "$OLD_SYNC" "$MNT/sync"
  move "$OLD_BACKUP" "$MNT/backup"
  envset MEDIA_PATH "$MNT"; envset SYNC_PATH "$MNT/sync"; envset BACKUP_PATH "$MNT/backup"; envset KF_MEDIA_REQUIRED 1
  mkdir -p "$MNT"/{photos,finals,cache,backup} "$MNT"/sync/{import,st-config} "$MNT"/sync/austausch/{Bearbeitung,Fertig}
  chown -R 33:33 "$MNT"/{photos,finals,cache} "$MNT/sync"
  chown 33:33 "$MNT" "$MNT/.picselect-media"
  if [[ $moved -eq 1 ]] || docker compose -f "$APP_DIR/docker-compose.yml" ps -q 2>/dev/null | grep -q .; then
    (cd "$APP_DIR" && docker compose up -d) >/dev/null && echo "   Container laufen wieder"
  fi
fi
echo "Fertig."
