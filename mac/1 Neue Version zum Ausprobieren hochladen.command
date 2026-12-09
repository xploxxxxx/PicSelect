#!/bin/zsh
# PicSelect – neues Paket zum AUSPROBIEREN auf GitHub hochladen (Branch „test“)
# Danach im Admin unter System → „Version … ausprobieren“. Die Hauptversion bleibt unverändert.
set -e
cd "${0:A:h}"
source ./_gemeinsam.zsh
anmelden
paket_auspacken
V=$(cat VERSION)
echo "==> Version $V zum Ausprobieren hochladen"
echo "   Neu in Version $V:"
neu_in CHANGELOG.md "$V"
git push --force -q origin main:refs/heads/test
echo
echo "Fertig: Version $V liegt zum Ausprobieren auf GitHub."
echo "Jetzt im Admin unter System auf „Version $V ausprobieren“ klicken."
warte
