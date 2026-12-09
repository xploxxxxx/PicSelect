#!/bin/zsh
# PicSelect – Paket ohne Testphase direkt als Hauptversion hochladen (Branch main)
# Für Notfälle und für das erste Hochladen. Sonst lieber „1 Neue Version zum Ausprobieren hochladen“.
set -e
cd "${0:A:h}"
source ./_gemeinsam.zsh
anmelden
if command -v gh >/dev/null && ! gh repo view "$REPO" >/dev/null 2>&1; then
  echo "==> Repository $REPO anlegen"
  gh repo create "$REPO" --public --description "PicSelect – Online-Galerie und Bestellsystem für Kindergarten- und Schulfotos"
elif ! command -v gh >/dev/null && ! git ls-remote "$URL" >/dev/null 2>&1; then
  echo "Das Repository gibt es noch nicht. Im Browser öffnet sich die Seite zum Anlegen: Name PicSelect, Public, OHNE README → Create repository."
  open "https://github.com/new?name=PicSelect&visibility=public"
  read "?Wenn das Repository angelegt ist, Enter drücken … "
fi
paket_auspacken
V=$(cat VERSION)
echo "==> Version $V als Hauptversion hochladen"
echo "   Neu in Version $V:"
neu_in CHANGELOG.md "$V"
if ! git push -q -u origin main; then
  echo
  echo "GitHub hat einen anderen Stand als dieses Paket (z. B. weil vorher von Hand hochgeladen wurde)."
  read "antw?Den Stand auf GitHub durch dieses Paket ersetzen? (j/n) "
  if [[ "$antw" == [jJ]* ]]; then git push --force -q -u origin main
  else echo "Abgebrochen, auf GitHub wurde nichts geändert."; warte; exit 1; fi
fi
echo
echo "Fertig: $V ist die Hauptversion. Im Admin unter System → „Auf Version $V aktualisieren“."
warte
