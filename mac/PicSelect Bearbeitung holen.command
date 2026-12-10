#!/bin/zsh
# PicSelect – bestellte Fotos zum Bearbeiten einsammeln (Mac)
#
# Doppelklick startet das Skript. Es
#   1. zeigt die Kunden, für die der Server eine Bearbeitungsliste in den Austausch-Ordner gelegt hat,
#   2. fragt nach dem Ordner mit deinen Aufnahmen (Capture-One-Session, RAW und/oder JPG),
#   3. kopiert jedes bestellte Foto genau einmal nach  ~/Pictures/PicSelect Bearbeitung/<Kunde>/<Gruppe>/<Kind>/
#      (gesucht wird nach dem Dateinamen ohne Endung, also passt die RAW zum JPG-Export).
# Danach bearbeiten und als JPG mit unverändertem Dateinamen exportieren:
#   ohne Zuschnitt (für den Datei-Download) nach  Austausch/Fertig/<Kunde>/Datei-Download/
#   je Produkt zugeschnitten nach  Austausch/Fertig/<Kunde>/<Produktname>/  (siehe zuschnitt.csv; SW mit _SW im Namen)
# Die Originale werden kopiert, nicht verschoben. Der Austausch-Ordner wird nicht verändert.

set -u
CONF="$HOME/.picselect"
[[ -f "$CONF" ]] && source "$CONF"
AUSTAUSCH=${AUSTAUSCH:-$HOME/PicSelect/Austausch}
ZIEL_BASIS=${ZIEL_BASIS:-$HOME/Pictures/PicSelect Bearbeitung}
ORIGINALE=${ORIGINALE:-$HOME/Pictures}

dialog()     { osascript -e "display dialog \"$1\" buttons {\"OK\"} default button 1 with title \"PicSelect\"" >/dev/null 2>&1 }
ask_folder() { osascript -e "POSIX path of (choose folder with prompt \"$1\" default location POSIX file \"$2\")" 2>/dev/null }
save_conf()  { print -r -- "AUSTAUSCH=${(q)AUSTAUSCH}"$'\n'"ZIEL_BASIS=${(q)ZIEL_BASIS}"$'\n'"ORIGINALE=${(q)ORIGINALE}" > "$CONF" }

if [[ ! -d "$AUSTAUSCH/Bearbeitung" ]]; then
  AUSTAUSCH=$(ask_folder "Wo liegt der Syncthing-Ordner „PicSelect Austausch“?" "$HOME") || exit 1
  AUSTAUSCH=${AUSTAUSCH%/}
  [[ -d "$AUSTAUSCH/Bearbeitung" ]] || { dialog "In diesem Ordner gibt es keinen Unterordner „Bearbeitung“. Ist Syncthing eingerichtet?"; exit 1; }
fi

# Kunden mit Bearbeitungsliste, neueste zuerst
typeset -a KUNDEN
for csv in "$AUSTAUSCH"/Bearbeitung/*/bearbeitung.csv(N.om); do
  KUNDEN+=("${csv:h:t}")
done
if (( ${#KUNDEN} == 0 )); then
  dialog "Noch keine Bearbeitungsliste vorhanden. Sie kommt automatisch nach dem Bestellschluss (oder im Admin unter Bestellungen → Bearbeitungsliste)."
  exit 0
fi
LISTE=$(printf '"%s",' "${KUNDEN[@]}"); LISTE=${LISTE%,}
KUNDE=$(osascript -e "choose from list {$LISTE} with prompt \"Für welchen Kunden die bestellten Fotos holen?\" default items {\"${KUNDEN[1]}\"} with title \"PicSelect\"" 2>/dev/null)
[[ -z "$KUNDE" || "$KUNDE" == "false" ]] && exit 0
CSV="$AUSTAUSCH/Bearbeitung/$KUNDE/bearbeitung.csv"

SRC=$(ask_folder "Ordner mit den Aufnahmen (Capture-One-Session, RAW/JPG) auswählen" "$ORIGINALE") || exit 1
SRC=${SRC%/}; ORIGINALE=$SRC
DST="$ZIEL_BASIS/$KUNDE"
mkdir -p "$DST"
save_conf

echo "Indexiere Aufnahmen in $SRC …"
NL=$'\n'
typeset -A INDEX   # Dateiname ohne Endung (klein) → Pfade, durch Zeilenumbruch getrennt
n=0
while IFS= read -r -d '' f; do
  name=${f:t}
  [[ $name == .* ]] && continue
  case ${name:e:l} in
    jpg|jpeg|tif|tiff|png|psd|dng|cr2|cr3|nef|arw|raf|orf|rw2|iiq|3fr|fff|pef|srw|x3f|heic|eip) ;;
    *) continue ;;
  esac
  key=${${name:r}:l}
  if [[ -n "${INDEX[$key]:-}" ]]; then INDEX[$key]="${INDEX[$key]}${NL}$f"; else INDEX[$key]=$f; fi
  n=$((n+1))
done < <(find "$SRC" -type f -not -path '*/CaptureOne/*' -not -path '*/Cache/*' -print0)
echo "$n Dateien gefunden."

safe() { print -r -- "$1" | tr '/:\\' '---' | tr -s ' ' '_' }

copied=0; photos=0; missing=0; line=0
: > "$DST/fehlende-dateien.txt"
while IFS=';' read -r grp kind code art datei rest || [[ -n "$grp$datei" ]]; do
  line=$((line+1))
  [[ $line -eq 1 ]] && continue
  datei=${datei%$'\r'}
  [[ -z "$datei" ]] && continue
  key=${${datei:r}:l}
  found=${INDEX[$key]:-}
  if [[ -z "$found" ]]; then
    echo "$grp;$kind;$datei" >> "$DST/fehlende-dateien.txt"
    missing=$((missing+1)); continue
  fi
  [[ -z "$grp" ]] && grp="Ohne_Gruppe"
  if [[ "$art" == "Gruppenfoto" ]]; then
    dir="$DST/$(safe "$grp")/_Gruppenfoto"
  else
    dir="$DST/$(safe "$grp")/$(safe "$kind")"
  fi
  mkdir -p "$dir"
  for src in ${(f)found}; do
    cp -pn "$src" "$dir/${src:t}" && copied=$((copied+1))
  done
  photos=$((photos+1))
done < "$CSV"

[[ $missing -eq 0 ]] && rm -f "$DST/fehlende-dateien.txt"
FERTIG="$AUSTAUSCH/Fertig/$KUNDE"
mkdir -p "$FERTIG"
msg="$photos bestellte Fotos eingesammelt ($copied Dateien kopiert)."
[[ $missing -gt 0 ]] && msg="$msg $missing nicht gefunden – siehe fehlende-dateien.txt."
msg="$msg\n\nNach dem Bearbeiten als JPG mit unverändertem Dateinamen exportieren:\n• ohne Zuschnitt (Datei-Download) nach Austausch/Fertig/$KUNDE/Datei-Download\n• je Produkt zugeschnitten in den Ordner mit dem Produktnamen (Liste: zuschnitt.csv)"
echo "${msg//\\n/$NL}"
dialog "$msg"
open "$DST"
open "$FERTIG"
[[ -f "$AUSTAUSCH/Bearbeitung/$KUNDE/zuschnitt.csv" ]] && open "$AUSTAUSCH/Bearbeitung/$KUNDE/zuschnitt.csv"
