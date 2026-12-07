#!/bin/zsh
# PicSelect – die Test-Version auf GitHub zur Hauptversion machen (Branch test → main)
# Danach im Admin unter System → „Als Hauptversion übernehmen“.
set -e
cd "${0:A:h}"
source ./_gemeinsam.zsh
anmelden
rm -rf .freigabe; git init -q .freigabe; cd .freigabe
git remote add origin "$URL"
git fetch -q origin main test || { echo "Auf GitHub gibt es keine Test-Version (Branch test)."; warte; exit 1; }
MAIN=$(git show origin/main:VERSION); TEST=$(git show origin/test:VERSION)
echo "Hauptversion auf GitHub: $MAIN"
echo "Test-Version auf GitHub: $TEST"
if [[ $(git rev-parse origin/main) == $(git rev-parse origin/test) ]]; then
  echo; echo "Die Test-Version ist schon die Hauptversion."; cd ..; rm -rf .freigabe; warte; exit 0
fi
FORCE=""
if ! git merge-base --is-ancestor origin/main origin/test; then
  echo
  echo "Achtung: Die Test-Version baut nicht auf der aktuellen Hauptversion auf"
  echo "(auf main gibt es Änderungen, die in der Test-Version fehlen)."
  FORCE="--force"
fi
echo
read "antw?Test-Version $TEST jetzt zur Hauptversion machen? (j/n) "
if [[ "$antw" != [jJ]* ]]; then echo "Abgebrochen, nichts geändert."; cd ..; rm -rf .freigabe; warte; exit 0; fi
git push $FORCE -q origin origin/test:refs/heads/main
cd ..; rm -rf .freigabe
echo
echo "Fertig: $TEST ist jetzt die Hauptversion."
echo "Im Admin unter System auf „Als Hauptversion übernehmen“ klicken."
warte
