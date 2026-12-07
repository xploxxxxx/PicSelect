# Gemeinsamer Teil der Upload-Skripte (wird von den .command-Dateien eingebunden)
REPO=xploxxxxx/PicSelect
URL="${PS_URL:-https://github.com/$REPO.git}"
warte() { read "?Enter zum Beenden"; }
command -v git >/dev/null || { echo "git fehlt – bitte im Terminal 'xcode-select --install' ausführen."; warte; exit 1; }
anmelden() {
  if command -v gh >/dev/null; then
    gh auth status >/dev/null 2>&1 || gh auth login --hostname github.com --git-protocol https --web
    gh auth setup-git >/dev/null 2>&1 || true
  fi
}
paket_auspacken() {
  [[ -f picselect.bundle ]] || { echo "picselect.bundle fehlt in diesem Ordner."; warte; exit 1; }
  rm -rf PicSelect
  git clone -q picselect.bundle PicSelect
  cd PicSelect
  git checkout -q main
  git remote remove origin
  git remote add origin "$URL"
}
