#!/bin/zsh
# PicSelect – die ausprobierte Version auf GitHub zur Hauptversion machen (Branch test → main)
# Danach im Admin unter System → „Version … als Hauptversion übernehmen“.
set -e
cd "${0:A:h}"
source ./_gemeinsam.zsh
anmelden
rm -rf .freigabe; git init -q .freigabe; cd .freigabe
git remote add origin "$URL"
git fetch -q origin main test || { echo "Auf GitHub liegt keine Version zum Ausprobieren."; warte; exit 1; }
MAIN=$(git show origin/main:VERSION); TEST=$(git show origin/test:VERSION)
echo "Hauptversion jetzt:     Version $MAIN"
echo "Zum Ausprobieren:       Version $TEST"
git show origin/test:CHANGELOG.md > ../.changelog 2>/dev/null || true
echo "   Neu in Version $TEST:"; neu_in ../.changelog "$TEST"; rm -f ../.changelog
if [[ $(git rev-parse origin/main) == $(git rev-parse origin/test) ]]; then
  echo; echo "Version $TEST ist schon die Hauptversion."; cd ..; rm -rf .freigabe; warte; exit 0
fi
FORCE=""
if ! git merge-base --is-ancestor origin/main origin/test; then
  echo
  echo "Achtung: Version $TEST baut nicht auf Version $MAIN auf"
  echo "(in Version $MAIN gibt es Änderungen, die in Version $TEST fehlen)."
  FORCE="--force"
fi
echo
read "antw?Version $TEST jetzt zur Hauptversion machen (statt Version $MAIN)? (j/n) "
if [[ "$antw" != [jJ]* ]]; then echo "Abgebrochen, nichts geändert."; cd ..; rm -rf .freigabe; warte; exit 0; fi
git push $FORCE -q origin origin/test:refs/heads/main
cd ..; rm -rf .freigabe
echo
echo "Fertig: Version $TEST ist jetzt die Hauptversion."
echo "Im Admin unter System auf „Version $TEST als Hauptversion übernehmen“ klicken."
warte
