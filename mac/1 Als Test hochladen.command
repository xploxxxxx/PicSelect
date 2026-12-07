#!/bin/zsh
# PicSelect – neues Paket als TEST-Version auf GitHub hochladen (Branch „test“)
# Danach im Admin unter System → „Test-Version … ausprobieren“. Die Hauptversion bleibt unverändert.
set -e
cd "${0:A:h}"
source ./_gemeinsam.zsh
anmelden
paket_auspacken
V=$(cat VERSION)
echo "==> Version $V als Test-Version hochladen (Branch test)"
git push --force -q origin main:refs/heads/test
echo
echo "Fertig: Test-Version $V liegt auf GitHub (https://github.com/$REPO/tree/test)."
echo "Jetzt im Admin unter System auf „Test-Version $V ausprobieren“ klicken."
warte
