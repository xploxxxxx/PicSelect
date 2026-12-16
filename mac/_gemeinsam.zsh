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
  skript_aktualisieren
}
# „PicSelect Bearbeitung holen“ neben die Upload-Skripte legen, wenn es sich geändert hat (alte Fassung nach _alt)
skript_aktualisieren() {
  local neu="mac/PicSelect Bearbeitung holen.command" alt="../PicSelect Bearbeitung holen.command"
  [[ -f "$neu" ]] || return 0
  if [[ ! -f "$alt" ]]; then
    cp "$neu" "$alt"; chmod +x "$alt"
    echo "   „PicSelect Bearbeitung holen“ neben die Skripte gelegt."
  elif ! cmp -s "$neu" "$alt"; then
    mkdir -p ../_alt
    cp -p "$alt" "../_alt/PicSelect Bearbeitung holen $(date +%Y-%m-%d_%H%M).command"
    cp "$neu" "$alt"; chmod +x "$alt"
    echo "   „PicSelect Bearbeitung holen“ aktualisiert (alte Fassung in _alt)."
  fi
}
# „Was ist neu“ einer Version aus CHANGELOG.md zeigen (Datei als $1, Version als $2)
neu_in() {
  [[ -f "$1" ]] || return 0
  awk -v v="$2" '$0 ~ "^## "v"[[:space:]]*$" {on=1; next} /^## / {on=0} on && /^- / {print "   " $0}' "$1"
}
