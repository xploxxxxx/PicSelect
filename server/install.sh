#!/usr/bin/env bash
# PicSelect – Installation in der VM (Debian 12/13)
#
# Aufruf (als root bzw. mit sudo), im entpackten PicSelect-Ordner:
#   sudo bash server/install.sh --domain galerie.lotharprokop.com --proxy-ip 192.168.1.10 [--admin-net 192.168.1.0/24] [--yes]
#
# Was passiert:
#   1. Docker, nftables, sqlite3, qemu-guest-agent und automatische Sicherheitsupdates installieren
#   2. App nach /opt/picselect kopieren, .env anlegen (bestehende .env bleibt)
#   3. Container bauen und starten (Galerie, Hintergrunddienst, Syncthing)
#   4. Syncthing-Ordner „PicSelect Import“ und „PicSelect Austausch“ anlegen
#   5. Firewall (nur nginx darf auf die Galerie, Syncthing-Port offen), stündliche Datenbanksicherung,
#      Update-Dienst für den Knopf im Admin-Bereich
# Gibt es eine zweite, leere Platte (vom Proxmox-Skript auf dem NAS-Speicher angelegt), kommen Fotos,
# Syncthing-Ordner und Sicherungen dorthin (server/medien-platte.sh).
# Das Skript kann gefahrlos mehrfach laufen.
set -euo pipefail

APP_DIR=/opt/picselect
SRC_DIR=$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)
DOMAIN=""; PROXY_IP=""; ADMIN_NET=""; WEB_PORT=8080; YES=0

say()  { printf '\n\033[1;32m==> %s\033[0m\n' "$*"; }
warn() { printf '\033[1;33m!!  %s\033[0m\n' "$*" >&2; }
die()  { printf '\033[1;31mFehler: %s\033[0m\n' "$*" >&2; exit 1; }

while [[ $# -gt 0 ]]; do
  case "$1" in
    --domain) DOMAIN="$2"; shift 2 ;;
    --proxy-ip) PROXY_IP="$2"; shift 2 ;;
    --admin-net) ADMIN_NET="$2"; shift 2 ;;
    --port) WEB_PORT="$2"; shift 2 ;;
    --yes|-y) YES=1; shift ;;
    -h|--help) sed -n '2,15p' "$0"; exit 0 ;;
    *) die "Unbekannte Option: $1" ;;
  esac
done

[[ $EUID -eq 0 ]] || die "Bitte mit sudo bzw. als root starten."
[[ -f /etc/debian_version ]] || die "Dieses Skript ist für Debian gedacht."
[[ -f "$SRC_DIR/docker-compose.yml" && -d "$SRC_DIR/www" ]] || die "Bitte aus dem entpackten PicSelect-Ordner starten (docker-compose.yml fehlt)."

ask() { # ask VAR "Frage" [Vorgabe]
  local var=$1 q=$2 def=${3:-} cur=${!1:-}
  [[ -n "$cur" ]] && return
  if [[ $YES -eq 1 || ! -t 0 ]]; then printf -v "$var" '%s' "$def"; return; fi
  read -r -p "$q${def:+ [$def]}: " cur
  printf -v "$var" '%s' "${cur:-$def}"
}

if [[ ! -f "$APP_DIR/.env" ]]; then
  ask DOMAIN "Adresse der Galerie (ohne https://), z. B. galerie.lotharprokop.com"
  ask PROXY_IP "IP-Adresse des nginx-Reverse-Proxys (so wie die VM ihn sieht)"
  ask ADMIN_NET "Netz, aus dem SSH erlaubt ist (CIDR, leer = von überall, nur mit Schlüssel)" ""
  [[ -n "$DOMAIN" ]] || die "--domain fehlt"
  [[ -n "$PROXY_IP" ]] || die "--proxy-ip fehlt"
  DOMAIN=${DOMAIN#https://}; DOMAIN=${DOMAIN#http://}; DOMAIN=${DOMAIN%/}
fi

# ---- 1. Pakete ---------------------------------------------------------------------
say "Pakete installieren"
export DEBIAN_FRONTEND=noninteractive
apt-get update -q
apt-get install -y -q ca-certificates curl gnupg nftables sqlite3 qemu-guest-agent unattended-upgrades rsync >/dev/null
systemctl enable --now qemu-guest-agent >/dev/null 2>&1 || true
if ! command -v docker >/dev/null || ! docker compose version >/dev/null 2>&1; then
  say "Docker installieren (offizielles Docker-Repository)"
  . /etc/os-release
  install -m 0755 -d /etc/apt/keyrings
  curl -fsSL https://download.docker.com/linux/debian/gpg -o /etc/apt/keyrings/docker.asc
  chmod a+r /etc/apt/keyrings/docker.asc
  echo "deb [arch=$(dpkg --print-architecture) signed-by=/etc/apt/keyrings/docker.asc] https://download.docker.com/linux/debian ${VERSION_CODENAME} stable" \
    > /etc/apt/sources.list.d/docker.list
  apt-get update -q
  apt-get install -y -q docker-ce docker-ce-cli containerd.io docker-buildx-plugin docker-compose-plugin >/dev/null
fi
systemctl enable --now docker >/dev/null
# automatische Sicherheitsupdates
echo 'APT::Periodic::Update-Package-Lists "1";
APT::Periodic::Unattended-Upgrade "1";' > /etc/apt/apt.conf.d/20auto-upgrades

# ---- 2. App und .env -----------------------------------------------------------------
say "App nach $APP_DIR kopieren"
mkdir -p "$APP_DIR"
if [[ "$SRC_DIR" != "$APP_DIR" ]]; then
  rsync -a --delete --exclude '.env' --exclude 'backup/' "$SRC_DIR"/ "$APP_DIR"/
fi
chmod +x "$APP_DIR"/server/*.sh
if [[ ! -f "$APP_DIR/.env" ]]; then
  sed -e "s#^KF_BASE_URL=.*#KF_BASE_URL=https://${DOMAIN}#" \
      -e "s#^KF_TRUSTED_PROXIES=.*#KF_TRUSTED_PROXIES=${PROXY_IP}#" \
      -e "s#^FW_ADMIN_NET=.*#FW_ADMIN_NET=${ADMIN_NET}#" \
      -e "s#^WEB_PORT=.*#WEB_PORT=${WEB_PORT}#" \
      "$APP_DIR/.env.example" > "$APP_DIR/.env"
  echo "   .env angelegt"
else
  echo "   bestehende .env bleibt unverändert"
fi
chmod 600 "$APP_DIR/.env"
envget() { grep -E "^$1=" "$APP_DIR/.env" | tail -1 | cut -d= -f2-; }
DATA_PATH=$(envget DATA_PATH); SYNC_PATH=$(envget SYNC_PATH); BACKUP_PATH=$(envget BACKUP_PATH)
DATA_PATH=${DATA_PATH:-/srv/picselect/data}; SYNC_PATH=${SYNC_PATH:-/srv/picselect/sync}; BACKUP_PATH=${BACKUP_PATH:-/srv/picselect/backup}

say "Medien-Platte (NAS) suchen"
bash "$APP_DIR/server/medien-platte.sh" --yes || warn "Medien-Platte konnte nicht eingebunden werden – Fotos bleiben vorerst auf der Systemplatte."
DATA_PATH=$(envget DATA_PATH); SYNC_PATH=$(envget SYNC_PATH); BACKUP_PATH=$(envget BACKUP_PATH); MEDIA_PATH=$(envget MEDIA_PATH)
DATA_PATH=${DATA_PATH:-/srv/picselect/data}; SYNC_PATH=${SYNC_PATH:-/srv/picselect/sync}; BACKUP_PATH=${BACKUP_PATH:-/srv/picselect/backup}; MEDIA_PATH=${MEDIA_PATH:-$DATA_PATH}

say "Ordner anlegen"
mkdir -p "$DATA_PATH" "$MEDIA_PATH" "$SYNC_PATH"/{import,st-config} "$SYNC_PATH"/austausch/{Bearbeitung,Fertig} "$BACKUP_PATH"
chown -R 33:33 "$DATA_PATH" "$SYNC_PATH"   # 33 = www-data in den Containern
chown 33:33 "$MEDIA_PATH"
chmod 750 "$DATA_PATH"

# ---- 3. Container ----------------------------------------------------------------------
say "Container bauen und starten (dauert beim ersten Mal ein paar Minuten)"
cd "$APP_DIR"
docker compose build --pull web
docker compose up -d

# ---- 4. Syncthing ---------------------------------------------------------------------
say "Syncthing einrichten"
"$APP_DIR/server/syncthing-setup.sh" || warn "Syncthing konnte nicht automatisch eingerichtet werden – siehe ANLEITUNG.md, Abschnitt Syncthing (Weboberfläche über SSH-Tunnel)."

# ---- 5. Firewall und Sicherung ------------------------------------------------------------
say "Firewall einrichten"
cat > /etc/systemd/system/picselect-firewall.service <<UNIT
[Unit]
Description=PicSelect Firewall (nftables)
Wants=network-pre.target
Before=network-pre.target

[Service]
Type=oneshot
RemainAfterExit=yes
ExecStart=$APP_DIR/server/firewall.sh

[Install]
WantedBy=multi-user.target
UNIT
systemctl daemon-reload
systemctl enable --now picselect-firewall.service >/dev/null && echo "   aktiv" || warn "Firewall konnte nicht gestartet werden (läuft die VM als LXC-Container?)"

say "Stündliche Datenbanksicherung einrichten (auf die Medien-Platte)"
cat > /etc/systemd/system/picselect-backup.service <<UNIT
[Unit]
Description=PicSelect Datenbanksicherung

[Service]
Type=oneshot
ExecStart=$APP_DIR/server/backup.sh
UNIT
cat > /etc/systemd/system/picselect-backup.timer <<UNIT
[Unit]
Description=PicSelect Datenbanksicherung stündlich

[Timer]
OnCalendar=*-*-* *:17:00
Persistent=true

[Install]
WantedBy=timers.target
UNIT
systemctl daemon-reload
systemctl enable --now picselect-backup.timer >/dev/null

say "Update-Dienst für den Admin-Bereich einrichten"
# Der Knopf „Update“ im Admin legt eine Datei an; dieser Dienst sieht das und spielt die neue Version von GitHub ein.
cat > /etc/systemd/system/picselect-update.path <<UNIT
[Unit]
Description=PicSelect Update auf Anforderung aus dem Admin-Bereich

[Path]
PathExists=$DATA_PATH/update-request
Unit=picselect-update.service

[Install]
WantedBy=multi-user.target
UNIT
cat > /etc/systemd/system/picselect-update.service <<UNIT
[Unit]
Description=PicSelect Update von GitHub

[Service]
Type=oneshot
ExecStart=$APP_DIR/server/update-aus-admin.sh
UNIT
systemctl daemon-reload
systemctl enable --now picselect-update.path >/dev/null

# nginx-Konfiguration für den Reverse Proxy ausfüllen
VM_IP=$(ip -4 route get 1.1.1.1 2>/dev/null | awk '{for(i=1;i<=NF;i++) if($i=="src") print $(i+1)}')
BASE=$(envget KF_BASE_URL); HOST=${BASE#https://}; HOST=${HOST#http://}; HOST=${HOST%%/*}
sed -e "s#galerie.example.at#${HOST}#g" -e "s#VM_IP:8080#${VM_IP}:$(envget WEB_PORT)#g" "$APP_DIR/nginx/picselect.conf" > "$APP_DIR/nginx-fuer-den-proxy.conf"

# ---- Zusammenfassung --------------------------------------------------------------------
sleep 3
ID=$("$APP_DIR/server/syncthing-setup.sh" --id 2>/dev/null || true)
cat <<INFO

────────────────────────────────────────────────────────────────────────
 PicSelect läuft.

 Galerie in der VM:   http://${VM_IP}:$(envget WEB_PORT)  (von außen nur über nginx)
 Öffentlich:          ${BASE}
 nginx-Konfiguration: $APP_DIR/nginx-fuer-den-proxy.conf  → auf den Proxy kopieren
 Syncthing-Geräte-ID dieses Servers:
   ${ID:-(noch nicht verfügbar – später mit: sudo $APP_DIR/server/status.sh)}

 Nächste Schritte (Details in ANLEITUNG.md):
  1. nginx-Konfiguration auf dem Proxy einspielen, Zertifikat holen
  2. Am Router/Firewall Port 22000 (TCP und UDP) auf diese VM weiterleiten
  3. Am Mac Syncthing installieren, dann hier verbinden:
       sudo $APP_DIR/server/mac-verbinden.sh <GERÄTE-ID-DES-MAC>
  4. ${BASE}/admin.php öffnen und den Admin-Zugang anlegen
────────────────────────────────────────────────────────────────────────
INFO
