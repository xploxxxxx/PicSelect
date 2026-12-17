#!/bin/zsh
# PicSelect – bestellte Fotos zum Bearbeiten einsammeln (Mac)
#
# Doppelklick startet das Skript. Es
#   1. zeigt die Kunden, für die der Server eine Bearbeitungsliste in den Austausch-Ordner gelegt hat,
#   2. fragt nach dem Ordner mit deinen Aufnahmen (Capture-One-Session, RAW und/oder JPG),
#   3. kopiert jedes bestellte Foto genau einmal nach  <Zielordner>/<Kunde>/<Gruppe>/<Kind>/
#      (gesucht wird nach dem Dateinamen ohne Endung, also passt die RAW zum JPG-Export).
#      Den Zielordner wählst du beim ersten Start; er wird gemerkt und lässt sich bei jedem Start ändern.
#   4. legt neben jedes Original eine XMP-Datei mit Stichwörtern („PS 13x18“, „PS Datei-Download“ …) und
#      der Farbmarkierung Rot (zu bearbeiten). In Capture One: Bilder markieren → Bild → Metadaten laden.
# Danach bearbeiten und als JPG mit unverändertem Dateinamen exportieren:
#   ohne Zuschnitt (für den Datei-Download) nach  Austausch/Fertig/<Kunde>/Datei-Download/
#   je Produkt zugeschnitten nach  Austausch/Fertig/<Kunde>/<Produktname>/  (siehe zuschnitt.csv; SW mit _SW im Namen)
# Die Originale werden kopiert, nicht verschoben. Der Austausch-Ordner wird nicht verändert.

set -u
CONF="$HOME/.picselect"
ZIEL_GEMERKT=""
[[ -f "$CONF" ]] && grep -q '^ZIEL_BASIS=' "$CONF" && ZIEL_GEMERKT=1
[[ -f "$CONF" ]] && source "$CONF"
AUSTAUSCH=${AUSTAUSCH:-$HOME/PicSelect/Austausch}
ZIEL_BASIS=${ZIEL_BASIS:-$HOME/Pictures/PicSelect Bearbeitung}
ORIGINALE=${ORIGINALE:-$HOME/Pictures}

dialog()     { osascript -e "display dialog \"$1\" buttons {\"OK\"} default button 1 with title \"PicSelect\"" >/dev/null 2>&1 }
ask_folder() { osascript -e "POSIX path of (choose folder with prompt \"$1\" default location POSIX file \"$2\")" 2>/dev/null }
save_conf()  { print -r -- "AUSTAUSCH=${(q)AUSTAUSCH}"$'\n'"ZIEL_BASIS=${(q)ZIEL_BASIS}"$'\n'"ORIGINALE=${(q)ORIGINALE}" > "$CONF" }

# Woher kommt die Bearbeitungsliste? Syncthing-Ordner (Austausch) oder – ohne Syncthing – Bearbeitungspaket (ZIP) aus dem Admin
MODUS=""
NUR_KUNDE=""
if [[ -d "$AUSTAUSCH/Bearbeitung" ]] && [[ -n "$(print -l "$AUSTAUSCH"/Bearbeitung/*/bearbeitung.csv(N))" ]]; then
  MODUS=sync
else
  ZIP=$(print -l "$HOME"/Downloads/PicSelect-Bearbeitung_*.zip(N.om) | head -1)
  # Safari entpackt die ZIP-Datei oft selbst – dann liegt ein Ordner mit bearbeitung.csv im Download-Ordner
  DIRP=$(print -l "$HOME"/Downloads/*/bearbeitung.csv(N.om) | head -1)
  PICK=""
  if [[ -n "$ZIP" && ( -z "$DIRP" || "$ZIP" -nt "$DIRP" ) ]]; then PICK="$ZIP"; elif [[ -n "$DIRP" ]]; then PICK="${DIRP:h}"; fi
  if [[ -n "$PICK" ]]; then
    wahl=$(osascript -e "button returned of (display dialog \"Bearbeitungspaket verwenden?\n\n${PICK:t}\" buttons {\"Abbrechen\", \"Anderes wählen\", \"OK\"} default button \"OK\" cancel button \"Abbrechen\" with title \"PicSelect\")" 2>/dev/null) || exit 0
    [[ "$wahl" == "Anderes wählen" ]] && PICK=""
  fi
  if [[ -z "$PICK" ]]; then
    PICK=$(osascript -e 'POSIX path of (choose file with prompt "Bearbeitungspaket (ZIP) aus dem Admin wählen – oder Abbrechen, um einen entpackten Ordner zu wählen" of type {"zip", "public.zip-archive"})' 2>/dev/null)
    [[ -z "$PICK" ]] && PICK=$(osascript -e 'POSIX path of (choose folder with prompt "Entpackten Ordner des Bearbeitungspakets wählen (mit bearbeitung.csv) – oder Abbrechen, um den Syncthing-Ordner zu suchen")' 2>/dev/null)
    PICK=${PICK%/}
  fi
  if [[ "$PICK" == *.zip ]]; then
    MODUS=zip
    PAKET="$HOME/PicSelect/Bearbeitungspakete/${${PICK:t}:r}"
    mkdir -p "$PAKET" && ditto -x -k "$PICK" "$PAKET" || { dialog "Das Bearbeitungspaket ließ sich nicht entpacken."; exit 1; }
    BEARB="$PAKET"
  elif [[ -n "$PICK" && -f "$PICK/bearbeitung.csv" ]]; then
    MODUS=zip
    BEARB="${PICK:h}"; NUR_KUNDE="${PICK:t}"
  elif [[ -n "$PICK" && -n "$(print -l "$PICK"/*/bearbeitung.csv(N))" ]]; then
    MODUS=zip
    BEARB="$PICK"
  else
    AUSTAUSCH=$(ask_folder "Wo liegt der Syncthing-Ordner „PicSelect Austausch“?" "$HOME") || exit 1
    AUSTAUSCH=${AUSTAUSCH%/}
    [[ -d "$AUSTAUSCH/Bearbeitung" ]] || { dialog "In diesem Ordner gibt es keinen Unterordner „Bearbeitung“. Ist Syncthing eingerichtet?"; exit 1; }
    MODUS=sync
  fi
fi
[[ $MODUS == sync ]] && BEARB="$AUSTAUSCH/Bearbeitung"

# Kunden mit Bearbeitungsliste, neueste zuerst
typeset -a KUNDEN
if [[ -n "${NUR_KUNDE:-}" ]]; then
  KUNDEN=("$NUR_KUNDE")
else
  for csv in "$BEARB"/*/bearbeitung.csv(N.om); do
    KUNDEN+=("${csv:h:t}")
  done
fi
if (( ${#KUNDEN} == 0 )); then
  dialog "Noch keine Bearbeitungsliste vorhanden. Sie kommt automatisch nach dem Bestellschluss – oder im Admin beim Kunden: Bearbeitungspaket (ZIP) herunterladen."
  exit 0
fi
if (( ${#KUNDEN} == 1 )); then
  KUNDE=${KUNDEN[1]}
else
  LISTE=$(printf '"%s",' "${KUNDEN[@]}"); LISTE=${LISTE%,}
  KUNDE=$(osascript -e "choose from list {$LISTE} with prompt \"Für welchen Kunden die bestellten Fotos holen?\" default items {\"${KUNDEN[1]}\"} with title \"PicSelect\"" 2>/dev/null)
  [[ -z "$KUNDE" || "$KUNDE" == "false" ]] && exit 0
fi
CSV="$BEARB/$KUNDE/bearbeitung.csv"

# Zielordner: beim ersten Mal wählen, danach gemerkt – bei jedem Start änderbar
if [[ -z "$ZIEL_GEMERKT" || ! -d "$ZIEL_BASIS" ]]; then
  ZIEL_BASIS=$(ask_folder "Wohin sollen die Originale zum Bearbeiten kopiert werden? (wird gemerkt)" "$HOME") || exit 1
else
  wahl=$(osascript -e "button returned of (display dialog \"Die Originale kommen nach:\n\n$ZIEL_BASIS/$KUNDE\" buttons {\"Abbrechen\", \"Anderer Zielordner\", \"OK\"} default button \"OK\" cancel button \"Abbrechen\" with title \"PicSelect\")" 2>/dev/null) || exit 0
  if [[ "$wahl" == "Anderer Zielordner" ]]; then
    ZIEL_BASIS=$(ask_folder "Neuen Zielordner für die Originale wählen (wird gemerkt)" "$ZIEL_BASIS") || exit 1
  fi
fi
ZIEL_BASIS=${ZIEL_BASIS%/}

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

# Stichwörter je Foto (vom Server): Dateiname ohne Endung (klein) → „PS 13x18,PS Datei-Download“
typeset -A KW
KWCSV="$BEARB/$KUNDE/stichwoerter.csv"
if [[ -f "$KWCSV" ]]; then
  kl=0
  while IFS=';' read -r kdatei kwords || [[ -n "$kdatei" ]]; do
    kl=$((kl+1)); [[ $kl -eq 1 ]] && continue
    kwords=${kwords%$'\r'}
    [[ -z "$kdatei" || -z "$kwords" ]] && continue
    KW[${${kdatei:r}:l}]=$kwords
  done < "$KWCSV"
fi
xmlesc() { local s=$1; s=${s//&/&amp;}; s=${s//</&lt;}; s=${s//>/&gt;}; print -r -- "$s" }
# XMP neben das Original: Stichwörter (dc:subject) und Farbmarkierung Rot (xmp:Label) für Capture One
write_xmp() {
  local target=$1 words=$2 li="" w
  for w in ${(s:,:)words}; do li+="     <rdf:li>$(xmlesc "$w")</rdf:li>"$'\n'; done
  cat > "$target" <<XMP
<?xml version="1.0" encoding="UTF-8"?>
<x:xmpmeta xmlns:x="adobe:ns:meta/" x:xmptk="PicSelect">
 <rdf:RDF xmlns:rdf="http://www.w3.org/1999/02/22-rdf-syntax-ns#">
  <rdf:Description rdf:about=""
    xmlns:dc="http://purl.org/dc/elements/1.1/"
    xmlns:xmp="http://ns.adobe.com/xap/1.0/"
    xmp:Label="Red">
   <dc:subject>
    <rdf:Bag>
${li}    </rdf:Bag>
   </dc:subject>
  </rdf:Description>
 </rdf:RDF>
</x:xmpmeta>
XMP
}
xmps=0

copied=0; vorhanden=0; photos=0; missing=0; line=0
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
    if [[ -e "$dir/${src:t}" ]]; then
      vorhanden=$((vorhanden+1)) # schon da (z. B. zweiter Lauf) – wird nicht überschrieben
    else
      cp -p "$src" "$dir/${src:t}" && copied=$((copied+1))
    fi
  done
  if [[ -n "${KW[$key]:-}" ]]; then
    for src in ${(f)found}; do
      write_xmp "$dir/${${src:t}:r}.xmp" "${KW[$key]}" && xmps=$((xmps+1))
      break # eine XMP je Dateiname genügt (RAW und JPG teilen sie sich)
    done
  fi
  photos=$((photos+1))
done < "$CSV"

[[ $missing -eq 0 ]] && rm -f "$DST/fehlende-dateien.txt"
if [[ $MODUS == sync ]]; then
  FERTIG="$AUSTAUSCH/Fertig/$KUNDE"
  ZIEL_TXT="Austausch/Fertig/$KUNDE"
else
  # ohne Syncthing: Exportordner lokal anlegen, danach im Admin im Browser hochladen
  FERTIG="$DST/_Fertig zum Hochladen"
  ZIEL_TXT="$KUNDE/_Fertig zum Hochladen (danach im Admin beim Kunden im Browser hochladen)"
  mkdir -p "$FERTIG/Datei-Download"
  zl=0
  while IFS=';' read -r zordner rest || [[ -n "$zordner" ]]; do
    zl=$((zl+1)); [[ $zl -eq 1 || -z "$zordner" ]] && continue
    mkdir -p "$FERTIG/${zordner//\//x}"
  done < "$BEARB/$KUNDE/zuschnitt.csv"
fi
mkdir -p "$FERTIG"
msg="$photos bestellte Fotos eingesammelt ($copied Dateien kopiert$( (( vorhanden > 0 )) && print -n ", $vorhanden schon vorhanden"))."
[[ $missing -gt 0 ]] && msg="$msg $missing nicht gefunden – siehe fehlende-dateien.txt."
[[ $xmps -gt 0 ]] && msg="$msg\n\n$xmps XMP-Dateien mit Stichwörtern (PS …) und Farbe Rot angelegt. In Capture One alle Bilder markieren → Bild → Metadaten laden."
msg="$msg\n\nNach dem Bearbeiten als JPG mit unverändertem Dateinamen exportieren nach $ZIEL_TXT:\n• ohne Zuschnitt in den Ordner Datei-Download\n• je Produkt zugeschnitten in den Ordner mit dem Produktnamen (Liste: zuschnitt.csv)"
echo "${msg//\\n/$NL}"
dialog "$msg"
open "$DST"
open "$FERTIG"
[[ -f "$BEARB/$KUNDE/zuschnitt.csv" ]] && open "$BEARB/$KUNDE/zuschnitt.csv"
