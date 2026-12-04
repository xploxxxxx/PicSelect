#!/usr/bin/env bash
# KitaFoto – direkt von GitHub installieren bzw. aktualisieren
#
# Auf dem Proxmox-Host als root (legt die VM an und installiert KitaFoto):
#   bash <(curl -fsSL https://raw.githubusercontent.com/GITHUB_REPO/main/install-von-github.sh)
#
# In der KitaFoto-VM (neue Version einspielen, Daten bleiben erhalten):
#   curl -fsSL https://raw.githubusercontent.com/GITHUB_REPO/main/install-von-github.sh | sudo bash -s -- --update
#
# Weitere Angaben für das Proxmox-Skript als Umgebungsvariablen, z. B.:
#   PROXY_IP=10.2.0.2 bash <(curl -fsSL …/install-von-github.sh)
set -euo pipefail
REPO=${KF_REPO:-GITHUB_REPO}
BRANCH=${KF_BRANCH:-main}
MODE=proxmox
[[ "${1:-}" == "--update" ]] && { MODE=update; shift; }

[[ $EUID -eq 0 ]] || { echo "Bitte als root bzw. mit sudo starten." >&2; exit 1; }
command -v curl >/dev/null && command -v tar >/dev/null || { echo "curl und tar werden gebraucht." >&2; exit 1; }

ZIEL=${KF_SRC_DIR:-/root/kitafoto-src}
TMP=$(mktemp -d)
trap 'rm -rf "$TMP"' EXIT
echo "==> KitaFoto von github.com/$REPO ($BRANCH) laden"
curl -fsSL "https://codeload.github.com/$REPO/tar.gz/refs/heads/$BRANCH" | tar -xz -C "$TMP"
SRC=$(find "$TMP" -mindepth 1 -maxdepth 1 -type d | head -1)
[[ -f "$SRC/server/install.sh" ]] || { echo "Download unvollständig." >&2; exit 1; }
rm -rf "$ZIEL"; mkdir -p "$(dirname "$ZIEL")"; mv "$SRC" "$ZIEL"
chmod +x "$ZIEL"/server/*.sh "$ZIEL"/proxmox/*.sh
echo "   Quellcode liegt in $ZIEL"

if [[ $MODE == update ]]; then
  exec bash "$ZIEL/server/update.sh"
else
  command -v qm >/dev/null || { echo "Das ist kein Proxmox-Host. In der VM bitte mit --update aufrufen." >&2; exit 1; }
  exec bash "$ZIEL/proxmox/kitafoto-vm-erstellen.sh" "$@"
fi
