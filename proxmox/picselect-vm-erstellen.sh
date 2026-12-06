#!/usr/bin/env bash
# PicSelect – VM auf dem Proxmox-Host anlegen und PicSelect darin installieren
#
# Auf dem Proxmox-Host als root, im entpackten PicSelect-Ordner:
#   bash proxmox/picselect-vm-erstellen.sh
# Das Skript fragt alles Nötige ab. Ohne Rückfragen geht es mit Umgebungsvariablen, z. B.:
#   PROXY_IP=10.2.0.2 bash proxmox/picselect-vm-erstellen.sh --yes
# Vorgaben: Bridge vmbr1, IP 10.2.0.10/24, Gateway 10.2.0.1 (mit BRIDGE=, VM_IP=, VM_GW= änderbar)
#
# Was passiert:
#   1. Debian-13-Cloud-Image herunterladen und prüfen (wird für spätere Läufe zwischengespeichert)
#   2. VM mit Cloud-Init anlegen (feste IP, SSH-Schlüssel, Benutzer „picselect“), Platte vergrößern, starten
#   3. PicSelect per SSH in die VM kopieren und server/install.sh ausführen
set -euo pipefail

BUNDLE_DIR=$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)
IMG_URL_DIR="https://cloud.debian.org/images/cloud/trixie/latest"
IMG_NAME="debian-13-genericcloud-amd64.qcow2"
IMG_CACHE="/var/lib/vz/template/cache"
YES=0
[[ "${1:-}" == "--yes" || "${1:-}" == "-y" ]] && YES=1

say()  { printf '\n\033[1;32m==> %s\033[0m\n' "$*"; }
warn() { printf '\033[1;33m!!  %s\033[0m\n' "$*" >&2; }
die()  { printf '\033[1;31mFehler: %s\033[0m\n' "$*" >&2; exit 1; }
ask() { # ask VAR "Frage" [Vorgabe]
  local var=$1 q=$2 def=${3:-} cur=${!1:-}
  [[ -n "$cur" ]] && return
  if [[ $YES -eq 1 ]]; then printf -v "$var" '%s' "$def"; return; fi
  read -r -p "$q${def:+ [$def]}: " cur
  printf -v "$var" '%s' "${cur:-$def}"
}

[[ $EUID -eq 0 ]] || die "Bitte als root auf dem Proxmox-Host starten."
command -v qm >/dev/null && command -v pvesh >/dev/null || die "qm/pvesh nicht gefunden – läuft das wirklich auf einem Proxmox-Host?"
[[ -f "$BUNDLE_DIR/server/install.sh" ]] || die "Bitte aus dem entpackten PicSelect-Ordner starten."

# ---- Angaben ----------------------------------------------------------------------
say "Angaben zur VM"
DEF_ID=$(pvesh get /cluster/nextid 2>/dev/null || echo 120)
ask VMID     "VM-ID" "$DEF_ID"
ask VM_NAME  "Name der VM" "picselect"
ask STORAGE  "Speicher für die Systemplatte (pvesm status)" "local-lvm"
ask DISK     "Größe der Systemplatte (System, Datenbank)" "32G"
ask MEDIA_STORAGE "Speicher auf dem NAS für Fotos und Sicherungen (pvesm status, leer = keine eigene Platte)" ""
ask MEDIA_SIZE "Größe der Medien-Platte auf dem NAS" "500G"
ask CORES    "CPU-Kerne" "4"
ask MEMORY   "Arbeitsspeicher in MB" "8192"
ask BRIDGE   "Netzwerk-Bridge" "vmbr1"
ask VLAN     "VLAN-Tag (leer = keiner)" ""
ask VM_IP    "Feste IP der VM mit Netzmaske" "10.2.0.10/24"
ask VM_GW    "Gateway" "10.2.0.1"
ask VM_DNS   "DNS-Server" "1.1.1.1"
echo
say "Angaben zu PicSelect"
ask DOMAIN   "Adresse der Galerie (ohne https://)" "galerie.lotharprokop.com"
ask PROXY_IP "IP des nginx-Reverse-Proxys, so wie die VM ihn sieht" ""
ask ADMIN_NET "Netz, aus dem SSH auf die VM erlaubt ist (CIDR, leer = überall, nur Schlüssel)" ""
ask SSH_PUB  "Öffentlicher SSH-Schlüssel für den Zugang (leer = neuen anlegen)" ""

[[ "$VMID" =~ ^[0-9]+$ ]] || die "VM-ID muss eine Zahl sein"
qm status "$VMID" >/dev/null 2>&1 && die "VM $VMID gibt es schon."
if ping -c 1 -W 1 "${VM_IP%/*}" >/dev/null 2>&1; then
  die "Die IP ${VM_IP%/*} antwortet schon – läuft die alte VM noch? (qm list, dann qm stop <ID> && qm destroy <ID> --purge)"
fi
[[ "$VM_IP" =~ ^[0-9.]+/[0-9]+$ ]] || die "IP bitte mit Netzmaske angeben, z. B. 192.168.1.50/24"
[[ -n "$VM_GW" ]] || die "Gateway fehlt"
[[ -n "$PROXY_IP" ]] || die "IP des Reverse-Proxys fehlt"
pvesm status 2>/dev/null | awk 'NR>1{print $1}' | grep -qx "$STORAGE" || die "Speicher „$STORAGE“ gibt es nicht (pvesm status)"
if [[ -n "$MEDIA_STORAGE" ]]; then
  pvesm status 2>/dev/null | awk 'NR>1{print $1}' | grep -qx "$MEDIA_STORAGE" || die "Speicher „$MEDIA_STORAGE“ gibt es nicht (pvesm status)"
  [[ "$MEDIA_SIZE" =~ ^[0-9]+G$ ]] || die "Größe der Medien-Platte bitte in G angeben, z. B. 500G"
fi
ip link show "$BRIDGE" >/dev/null 2>&1 || die "Bridge „$BRIDGE“ gibt es nicht"

# SSH-Schlüssel
if [[ -z "$SSH_PUB" ]]; then
  KEY=/root/.ssh/picselect_ed25519
  [[ -f $KEY ]] || ssh-keygen -q -t ed25519 -N "" -C "picselect@$(hostname)" -f "$KEY"
  SSH_PUB="$KEY.pub"
else
  KEY=${SSH_PUB%.pub}
fi
[[ -f "$SSH_PUB" ]] || die "SSH-Schlüssel $SSH_PUB nicht gefunden"
[[ -f "$KEY" ]] || die "Zum öffentlichen Schlüssel fehlt der private Schlüssel $KEY (wird für die Installation gebraucht)"

# ---- 1. Cloud-Image -----------------------------------------------------------------
say "Debian-13-Cloud-Image holen"
mkdir -p "$IMG_CACHE"
IMG="$IMG_CACHE/$IMG_NAME"
if [[ ! -f "$IMG" ]] || [[ $(find "$IMG" -mtime +30 2>/dev/null) ]]; then
  curl -fL --progress-bar -o "$IMG.part" "$IMG_URL_DIR/$IMG_NAME"
  mv "$IMG.part" "$IMG"
fi
if curl -fsSL "$IMG_URL_DIR/SHA512SUMS" -o /tmp/picselect-SHA512SUMS; then
  (cd "$IMG_CACHE" && grep " $IMG_NAME\$" /tmp/picselect-SHA512SUMS | sha512sum -c --quiet) || die "Prüfsumme des Images stimmt nicht – Datei $IMG löschen und erneut versuchen"
  echo "   Prüfsumme ok"
else
  warn "Prüfsummen konnten nicht geladen werden – Image ungeprüft"
fi

# ---- 2. VM anlegen ---------------------------------------------------------------------
say "VM $VMID ($VM_NAME) anlegen"
NET="virtio,bridge=$BRIDGE"
[[ -n "$VLAN" ]] && NET+=",tag=$VLAN"
qm create "$VMID" --name "$VM_NAME" --ostype l26 --machine q35 --cpu host --cores "$CORES" --memory "$MEMORY" --balloon 0 \
  --agent enabled=1 --scsihw virtio-scsi-single --net0 "$NET" --serial0 socket --vga serial0 --onboot 1 \
  --description "PicSelect – Galerie $DOMAIN"
qm set "$VMID" --scsi0 "$STORAGE:0,import-from=$IMG,discard=on,ssd=1,iothread=1" >/dev/null
qm resize "$VMID" scsi0 "$DISK" >/dev/null
if [[ -n "$MEDIA_STORAGE" ]]; then
  # Medien-Platte auf dem NAS: Fotos, fertige Dateien, Syncthing-Ordner, Datenbank-Sicherungen
  qm set "$VMID" --scsi1 "$MEDIA_STORAGE:${MEDIA_SIZE%G},discard=on,iothread=1" >/dev/null
  echo "   Medien-Platte ${MEDIA_SIZE} auf $MEDIA_STORAGE angelegt"
fi
qm set "$VMID" --ide2 "$STORAGE:cloudinit" --boot order=scsi0 >/dev/null
qm set "$VMID" --ciuser picselect --sshkeys "$SSH_PUB" --ipconfig0 "ip=$VM_IP,gw=$VM_GW" --nameserver "$VM_DNS" >/dev/null
qm set "$VMID" --ciupgrade 1 >/dev/null 2>&1 || true
qm start "$VMID"

# ---- 3. Installation in der VM ------------------------------------------------------------
IP=${VM_IP%/*}
KNOWN=/root/.ssh/known_hosts_picselect
# Eine neu angelegte VM hat einen neuen SSH-Hostschlüssel: alten Eintrag derselben IP entfernen,
# sonst verweigert ssh die Verbindung und das Skript wartet vergeblich.
[[ -f $KNOWN ]] && ssh-keygen -q -R "$IP" -f "$KNOWN" >/dev/null 2>&1 || true
rm -f "$KNOWN.old"
SSH=(ssh -i "$KEY" -o StrictHostKeyChecking=accept-new -o UserKnownHostsFile="$KNOWN" -o ConnectTimeout=5 -o BatchMode=yes "picselect@$IP")
say "Warten, bis die VM per SSH erreichbar ist ($IP) – beim ersten Start mit Updates bis zu 5 Minuten"
for i in $(seq 1 60); do
  if err=$("${SSH[@]}" true 2>&1); then break; fi
  (( i % 6 == 0 )) && printf '   noch nicht erreichbar: %s\n' "$(tail -n1 <<<"$err")"
  [[ $i -eq 60 ]] && die "VM nicht erreichbar ($(tail -n1 <<<"$err")). Konsole prüfen: qm terminal $VMID"
  sleep 5
done
"${SSH[@]}" "cloud-init status --wait >/dev/null 2>&1 || true"

say "PicSelect in die VM kopieren"
tar -C "$BUNDLE_DIR" --exclude='./proxmox' --exclude='./.env' -czf - . | "${SSH[@]}" "rm -rf ~/picselect-install && mkdir -p ~/picselect-install && tar -xzf - -C ~/picselect-install"

say "Installation starten"
ssh -t -i "$KEY" -o UserKnownHostsFile="$KNOWN" "picselect@$IP" \
  "sudo bash ~/picselect-install/server/install.sh --domain '$DOMAIN' --proxy-ip '$PROXY_IP' --admin-net '$ADMIN_NET' --yes"

cat <<INFO

VM $VMID läuft. Anmelden:  ssh -i $KEY picselect@$IP
Sicherung: In Proxmox unter Rechenzentrum → Backup einen täglichen Job für VM $VMID anlegen (siehe ANLEITUNG.md).
INFO
