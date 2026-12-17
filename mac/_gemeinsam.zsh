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
# Arbeits-Skripte („PicSelect Bearbeitung holen“, „PicSelect Capture One vorbereiten“) und diesen gemeinsamen Teil neben die Upload-Skripte legen,
# wenn sie neu sind oder sich geändert haben (alte Fassung nach _alt). Deine „PicSelect Seitenverhältnisse.txt“ bleibt unberührt.
skript_aktualisieren() {
  local f neu alt
  for f in "PicSelect Bearbeitung holen.command" "PicSelect Capture One vorbereiten.command" "PicSelect ausgeben.command" "_gemeinsam.zsh"; do
    neu="mac/$f"; alt="../$f"
    [[ -f "$neu" ]] || continue
    if [[ ! -f "$alt" ]]; then
      cp "$neu" "$alt"; chmod +x "$alt"
      echo "   „${f:r}“ neben die Skripte gelegt."
    elif ! cmp -s "$neu" "$alt"; then
      mkdir -p ../_alt
      cp -p "$alt" "../_alt/${f:r} $(date +%Y-%m-%d_%H%M).${f:e}"
      cp "$neu" "$alt"; chmod +x "$alt"
      echo "   „${f:r}“ aktualisiert (alte Fassung in _alt)."
    fi
  done
}
# „Was ist neu“ einer Version aus CHANGELOG.md zeigen (Datei als $1, Version als $2)
neu_in() {
  [[ -f "$1" ]] || return 0
  awk -v v="$2" '$0 ~ "^## "v"[[:space:]]*$" {on=1; next} /^## / {on=0} on && /^- / {print "   " $0}' "$1"
}
