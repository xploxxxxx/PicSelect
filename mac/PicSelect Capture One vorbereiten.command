#!/bin/zsh
# PicSelect – bestellte Fotos in Capture One vorbereiten (Mac)
#
# Für den Ablauf „direkt in die Session fotografiert“:
#   1. Capture One mit der Session des Kunden öffnen und links den Ordner mit den Aufnahmen (z. B. Capture) anklicken,
#      sodass alle Bilder im Browser zu sehen sind.
#   2. Dieses Skript starten. Es nimmt das Bearbeitungspaket (ZIP oder entpackter Ordner aus dem Download-Ordner,
#      sonst Auswahl; mit Syncthing den Austausch-Ordner).
#   3. Für jedes bestellte Foto: je Fassung (13x18, 13x18 SW, 20x30 …) eine eigene Kopie (Variante), genau ein Stichwort „PS …“,
#      Farbe Rot, SW-Fassungen gleich in Schwarz-Weiß, Seitenverhältnis laut „PicSelect Seitenverhältnisse.txt“.
#   Das Original bleibt unverändert; in den Alben „PS …“ stehen nur Kopien. Keine Dateien werden kopiert oder gelöscht.
#   Bei einer Nachbestellung kommen nur die neuen Fassungen dazu.

set -u
setopt extendedglob
cd "${0:A:h}"
CONF="$HOME/.picselect"
[[ -f "$CONF" ]] && source "$CONF"
AUSTAUSCH=${AUSTAUSCH:-$HOME/PicSelect/Austausch}
dialog() { osascript -e "display dialog \"$1\" buttons {\"OK\"} default button 1 with title \"PicSelect\"" >/dev/null 2>&1 }

# --- Seitenverhältnisse (Textdatei neben dem Skript, beim ersten Mal anlegen) ---
VERH="PicSelect Seitenverhältnisse.txt"
if [[ ! -f "$VERH" ]]; then
  cat > "$VERH" <<'TXT'
# PicSelect – welches Seitenverhältnis in Capture One zu welchem Format gehört
# Links das Format wie im Stichwort „PS …“, rechts der Name des Seitenverhältnisses in Capture One
# (genau so geschrieben wie beim Zuschneiden in Capture One). „(ohne)“ = kein Zuschnitt.
13x18 = 13x18
13x18 SW = 13x18
20x30 = 20x30
30x40 = 30x40
16x Fotosticker = Sticker
Datei-Download = (ohne)
TXT
fi

# --- Bearbeitungspaket finden ---
BEARB=""
find_paket() {
  local d f
  # 1. Syncthing
  if [[ -d "$AUSTAUSCH/Bearbeitung" ]] && [[ -n "$(print -l "$AUSTAUSCH"/Bearbeitung/*/stichwoerter.csv(N))" ]]; then BEARB="$AUSTAUSCH/Bearbeitung"; return; fi
  # 2. neuestes Paket im Download-Ordner: ZIP oder schon entpackter Ordner (Safari entpackt selbst)
  local zip=$(print -l "$HOME"/Downloads/PicSelect-Bearbeitung_*.zip(N.om) | head -1)
  local dir=$(print -l "$HOME"/Downloads/*/stichwoerter.csv(N.om) | head -1)
  local pick=""
  if [[ -n "$zip" && ( -z "$dir" || "$zip" -nt "$dir" ) ]]; then pick="$zip"; elif [[ -n "$dir" ]]; then pick="${dir:h}"; fi
  if [[ -n "$pick" ]]; then
    local w=$(osascript -e "button returned of (display dialog \"Bearbeitungspaket verwenden?\n\n${pick:t}\" buttons {\"Abbrechen\", \"Anderes wählen\", \"OK\"} default button \"OK\" cancel button \"Abbrechen\" with title \"PicSelect\")" 2>/dev/null) || exit 0
    [[ "$w" == "Anderes wählen" ]] && pick=""
  fi
  if [[ -z "$pick" ]]; then
    pick=$(osascript -e 'POSIX path of (choose file with prompt "Bearbeitungspaket (ZIP) wählen – oder Abbrechen, um einen entpackten Ordner zu wählen" of type {"zip", "public.zip-archive"})' 2>/dev/null)
    [[ -z "$pick" ]] && pick=$(osascript -e 'POSIX path of (choose folder with prompt "Entpackten Ordner des Bearbeitungspakets wählen (mit stichwoerter.csv)")' 2>/dev/null)
    [[ -z "$pick" ]] && exit 0
    pick=${pick%/}
  fi
  if [[ "$pick" == *.zip ]]; then
    d="$HOME/PicSelect/Bearbeitungspakete/${${pick:t}:r}"
    mkdir -p "$d" && ditto -x -k "$pick" "$d" || { dialog "Das Bearbeitungspaket ließ sich nicht entpacken."; exit 1; }
    BEARB="$d"
  elif [[ -f "$pick/stichwoerter.csv" ]]; then
    BEARB="${pick:h}"; KUNDE="${pick:t}"
  else
    BEARB="$pick"
  fi
}
KUNDE=""
find_paket
if [[ -z "$KUNDE" ]]; then
  typeset -a KUNDEN
  for csv in "$BEARB"/*/stichwoerter.csv(N.om); do KUNDEN+=("${csv:h:t}"); done
  if (( ${#KUNDEN} == 0 )); then dialog "Im Bearbeitungspaket fehlt die Datei stichwoerter.csv (ab PicSelect 2.11)."; exit 1; fi
  if (( ${#KUNDEN} == 1 )); then KUNDE=${KUNDEN[1]}; else
    LISTE=$(printf '"%s",' "${KUNDEN[@]}"); LISTE=${LISTE%,}
    KUNDE=$(osascript -e "choose from list {$LISTE} with prompt \"Welcher Kunde?\" default items {\"${KUNDEN[1]}\"} with title \"PicSelect\"" 2>/dev/null)
    [[ -z "$KUNDE" || "$KUNDE" == "false" ]] && exit 0
  fi
fi
KW="$BEARB/$KUNDE/stichwoerter.csv"

# --- Capture One prüfen ---
SESSION=$(osascript -e 'tell application "Capture One" to get name of current document' 2>/dev/null)
if [[ -z "$SESSION" ]]; then dialog "Capture One ist nicht geöffnet oder keine Session offen. Bitte die Session des Kunden öffnen und den Ordner mit den Aufnahmen anklicken."; exit 1; fi
osascript -e "display dialog \"Kunde: $KUNDE\nSession: ${SESSION%.cosessiondb}\n\nIn Capture One muss links der Ordner mit den Aufnahmen gewählt sein, sodass alle Bilder zu sehen sind.\n\nVarianten jetzt anlegen?\" buttons {\"Abbrechen\", \"Anlegen\"} default button \"Anlegen\" cancel button \"Abbrechen\" with title \"PicSelect\"" >/dev/null 2>&1 || exit 0

# --- Daten für AppleScript aufbereiten ---
asq() { local s=$1; s=${s//\\/\\\\}; s=${s//\"/\\\"}; print -r -- "\"$s\"" }
JOBS=""
n=0
while IFS=';' read -r datei words || [[ -n "$datei" ]]; do
  n=$((n+1)); [[ $n -eq 1 ]] && continue
  words=${words%$'\r'}
  [[ -z "$datei" || -z "$words" ]] && continue
  stem=${datei:r}
  ws=""
  # Datei-Download zuerst (bleibt ohne Zuschnitt auf der ersten Variante), SW zuletzt
  for w in ${(s:,:)words}; do [[ "$w" == "PS Datei-Download" ]] && ws+="$(asq "$w"),"; done
  for w in ${(s:,:)words}; do [[ "$w" != "PS Datei-Download" && "$w" != *" SW" ]] && ws+="$(asq "$w"),"; done
  for w in ${(s:,:)words}; do [[ "$w" == *" SW" ]] && ws+="$(asq "$w"),"; done
  JOBS+="{$(asq "$stem"), {${ws%,}}},"
done < "$KW"
RAT=""
while IFS= read -r line || [[ -n "$line" ]]; do
  line=${line%$'\r'}
  [[ -z "${line// }" || "$line" == \#* || "$line" != *=* ]] && continue
  key=${${${line%%=*}##[[:space:]]#}%%[[:space:]]#}
  val=${${${line#*=}##[[:space:]]#}%%[[:space:]]#}
  [[ "$val" == "(ohne)" ]] && val=""
  RAT+="{$(asq "PS $key"), $(asq "$val")},"
done < "$VERH"

SCPT="$HOME/PicSelect/.c1-vorbereiten.applescript"
mkdir -p "${SCPT:h}"
cat > "$SCPT" <<'APPLESCRIPT'
-- PicSelect: Varianten in Capture One vorbereiten
-- psJobList: {{Bildname, {Stichwort, …}}, …}; psRatioList: {{Stichwort, Seitenverhältnis oder ""}, …}
on ratioFor(k, psRatioList)
	repeat with r in psRatioList
		if item 1 of r is k then return item 2 of r
	end repeat
	return missing value
end ratioFor

on psKeywords(v)
	tell application "Capture One"
		set out to {}
		repeat with kw in (every keyword of v)
			set n to name of kw
			if n starts with "PS " then set end of out to n
		end repeat
		return out
	end tell
end psKeywords

on runJobs(psJobList, psRatioList)
	set nImg to 0
	set nNew to 0
	set missingImgs to {}
	set noRatio to {}
	set errs to {}
	tell application "Capture One"
		set doc to current document
		repeat with j in psJobList
			set imgName to item 1 of j
			set wanted to item 2 of j
			set vs to (every variant of doc whose name is imgName)
			if (count of vs) is 0 then
				set end of missingImgs to imgName
			else
				set nImg to nImg + 1
				set base to item 1 of vs
				set img to parent image of base
				set allV to every variant of img
				-- schon vergebene Stichwörter (Nachbestellung) überspringen
				set have to {}
				set src to missing value
				repeat with vRef in allV
					set ks to my psKeywords(contents of vRef)
					if (count of ks) is 0 and src is missing value then set src to contents of vRef
					repeat with k in ks
						set end of have to (k as text)
					end repeat
				end repeat
				if src is missing value then set src to contents of (item 1 of allV)
				set todo to {}
				repeat with k in wanted
					if have does not contain (k as text) then set end of todo to (k as text)
				end repeat
				if (count of todo) > 0 then
					-- das Original (Variante ohne „PS …“) bleibt unberührt: jede Fassung bekommt eine eigene Kopie (Klon)
					set freeV to {}
					repeat (count of todo) times
						set nv to clone variant src
						set end of freeV to nv
						set nNew to nNew + 1
					end repeat
					repeat with i from 1 to count of todo
						set k to item i of todo
						set v to item i of freeV
						try
							delete (every keyword of v whose name starts with "PS ")
						end try
						tell v to make new keyword with properties {name:k}
						set color tag of v to 1
						if k ends with " SW" then
							try
								set black and white of adjustments of v to true
							on error e
								set end of errs to imgName & " SW: " & e
							end try
						end if
						set r to my ratioFor(k, psRatioList)
						if r is missing value then
							if noRatio does not contain k then set end of noRatio to k
						else if r is not "" then
							try
								set crop aspect ratio of v to r
							on error e
								set end of errs to imgName & " " & k & " → Seitenverhältnis „" & r & "“: " & e
							end try
						end if
					end repeat
				end if
			end if
		end repeat
	end tell
	set AppleScript's text item delimiters to ", "
	set t1 to missingImgs as text
	set t2 to noRatio as text
	set AppleScript's text item delimiters to " | "
	set t3 to errs as text
	return "BILDER=" & nImg & linefeed & "NEU=" & nNew & linefeed & "FEHLT=" & t1 & linefeed & "OHNEVERH=" & t2 & linefeed & "FEHLER=" & t3
end runJobs
APPLESCRIPT
print -r -- "runJobs({${JOBS%,}}, {${RAT%,}})" >> "$SCPT"

echo "Lege Varianten in Capture One an …"
OUT=$(osascript "$SCPT" 2>&1)
RC=$?
echo "$OUT"
if [[ $RC -ne 0 ]]; then dialog "Fehler in Capture One:\n\n${OUT//\"/'}"; exit 1; fi
get() { print -r -- "$OUT" | sed -n "s/^$1=//p" }
msg="$(get BILDER) bestellte Fotos vorbereitet, $(get NEU) Varianten neu angelegt.\nJede Fassung hat jetzt ein eigenes Stichwort „PS …“, Farbe Rot, SW-Fassungen sind schon schwarz-weiß."
[[ -n "$(get FEHLT)" ]] && msg="$msg\n\nNicht in der Session gefunden (Ordner mit den Aufnahmen gewählt?): $(get FEHLT)"
[[ -n "$(get OHNEVERH)" ]] && msg="$msg\n\nKein Seitenverhältnis eingetragen für: $(get OHNEVERH) – in „$VERH“ ergänzen."
[[ -n "$(get FEHLER)" ]] && msg="$msg\n\nHinweise: $(get FEHLER)"
dialog "${msg//\"/'}"
