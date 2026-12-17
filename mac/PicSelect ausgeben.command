#!/bin/zsh
# PicSelect – fertig bearbeitete Fotos aus Capture One ausgeben (Mac)
#
# Farbablauf: Rot = zu bearbeiten → Grün = fertig (setzt du) → Blau = ausgegeben (setzt dieses Skript).
#   1. Capture One mit der Session des Kunden öffnen und links den Ordner mit den Aufnahmen (z. B. Capture) wählen.
#   2. Dieses Skript starten. Es sucht alle grünen Varianten mit einem Stichwort „PS …“ und gibt jede mit dem
#      passenden Exportrezept aus (laut „PicSelect Exportrezepte.txt“). Speicherort und Dateiname bestimmt dein Rezept.
#   3. Ausgegebene Varianten werden blau – beim nächsten Start wird nichts doppelt ausgegeben.
# Es wird nur das eine passende Rezept verwendet, egal welche Rezepte in Capture One angehakt sind.

set -u
setopt extendedglob
cd "${0:A:h}"
dialog() { osascript -e "display dialog \"$1\" buttons {\"OK\"} default button 1 with title \"PicSelect\"" >/dev/null 2>&1 }

REZ="PicSelect Exportrezepte.txt"
if [[ ! -f "$REZ" ]]; then
  cat > "$REZ" <<'TXT'
# PicSelect – welches Exportrezept in Capture One zu welchem Format gehört
# Links das Format wie im Stichwort „PS …“, rechts der Name des Exportrezepts (genau so geschrieben wie in Capture One).
13x18 = 13x18_adobe
13x18 SW = 13x18_SW_adobe
20x30 = 20x30_adobe
30x40 = 30x40_adobe
16x Fotosticker = Sticker
10x15 = 10x15_adobe
Datei-Download = Datei-Download
TXT
fi

SESSION=$(osascript -e 'tell application "Capture One" to get name of current document' 2>/dev/null)
if [[ -z "$SESSION" ]]; then dialog "Capture One ist nicht geöffnet oder keine Session offen."; exit 1; fi

asq() { local s=$1; s=${s//\\/\\\\}; s=${s//\"/\\\"}; print -r -- "\"$s\"" }
MAP=""
while IFS= read -r line || [[ -n "$line" ]]; do
  line=${line%$'\r'}
  [[ -z "${line// }" || "$line" == \#* || "$line" != *=* ]] && continue
  key=${${${line%%=*}##[[:space:]]#}%%[[:space:]]#}
  val=${${${line#*=}##[[:space:]]#}%%[[:space:]]#}
  MAP+="{$(asq "PS $key"), $(asq "$val")},"
done < "$REZ"

SCPT="$HOME/PicSelect/.c1-ausgeben.applescript"
mkdir -p "${SCPT:h}"
cat > "$SCPT" <<'APPLESCRIPT'
-- PicSelect: grüne Varianten mit „PS …“ ausgeben. psDoIt false = nur zählen
on recipeFor(k, psMap)
	repeat with r in psMap
		if item 1 of r is k then return item 2 of r
	end repeat
	return missing value
end recipeFor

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

on runOut(psMap, psDoIt)
	set psCounts to {}
	set psOk to 0
	set noKw to 0
	set multiKw to {}
	set noRecipe to {}
	set errs to {}
	set haveRecipes to {}
	tell application "Capture One"
		set doc to current document
		try
			set haveRecipes to name of every recipe of doc
		end try
		set greens to (every variant of doc whose color tag is 4)
		repeat with vRef in greens
			set v to contents of vRef
			set ks to my psKeywords(v)
			if (count of ks) is 0 then
				set noKw to noKw + 1
			else if (count of ks) > 1 then
				set end of multiKw to (name of v)
			else
				set k to item 1 of ks
				set rn to my recipeFor(k, psMap)
				if rn is missing value or rn is "" then
					if noRecipe does not contain k then set end of noRecipe to k
				else if (count of haveRecipes) > 0 and haveRecipes does not contain rn then
					if noRecipe does not contain (k & " → " & rn) then set end of noRecipe to (k & " → " & rn)
				else
					if psDoIt then
						set res to ""
						try
							set res to (process v recipe rn) as text
						on error e
							set res to "ERROR " & e
						end try
						if res starts with "ERROR" then
							set end of errs to (name of v) & ": " & res
						else
							set color tag of v to 5
							set psOk to psOk + 1
						end if
					else
						set psOk to psOk + 1
					end if
					set found to false
					repeat with c in psCounts
						if item 1 of c is k then
							set item 2 of c to (item 2 of c) + 1
							set found to true
						end if
					end repeat
					if not found then set end of psCounts to {k, 1}
				end if
			end if
		end repeat
	end tell
	set lines_ to {}
	repeat with c in psCounts
		set end of lines_ to ((item 2 of c) as text) & "× " & (item 1 of c)
	end repeat
	set AppleScript's text item delimiters to ", "
	set t0 to lines_ as text
	set t1 to multiKw as text
	set t2 to noRecipe as text
	set AppleScript's text item delimiters to " | "
	set t3 to errs as text
	return "ANZAHL=" & psOk & linefeed & "JE=" & t0 & linefeed & "OHNEKW=" & noKw & linefeed & "MEHRERE=" & t1 & linefeed & "OHNEREZEPT=" & t2 & linefeed & "FEHLER=" & t3
end runOut
APPLESCRIPT
cp "$SCPT" "$SCPT.zaehlen"
print -r -- "runOut({${MAP%,}}, false)" >> "$SCPT.zaehlen"
print -r -- "runOut({${MAP%,}}, true)" >> "$SCPT"

get() { print -r -- "$1" | sed -n "s/^$2=//p" }
OUT=$(osascript "$SCPT.zaehlen" 2>&1) || { dialog "Fehler in Capture One:\n\n${OUT//\"/'}"; exit 1; }
N=$(get "$OUT" ANZAHL)
info=""
[[ -n "$(get "$OUT" MEHRERE)" ]] && info="$info\n\nMehrere Stichwörter an einer Variante (bitte „Capture One vorbereiten“ verwenden): $(get "$OUT" MEHRERE)"
[[ -n "$(get "$OUT" OHNEREZEPT)" ]] && info="$info\n\nKein passendes Exportrezept: $(get "$OUT" OHNEREZEPT) – in „$REZ“ bzw. Capture One prüfen."
[[ "$(get "$OUT" OHNEKW)" != "0" ]] && info="$info\n\n$(get "$OUT" OHNEKW) grüne Varianten ohne Stichwort „PS …“ werden übersprungen."
if [[ "$N" == "0" ]]; then
  dialog "Keine grünen Varianten zum Ausgeben gefunden (Session: ${SESSION%.cosessiondb}).\n\nFertige Fotos auf Grün stellen und links den Ordner mit den Aufnahmen wählen.${info//\"/'}"
  exit 0
fi
osascript -e "display dialog \"Session: ${SESSION%.cosessiondb}\n\nAusgeben: $(get "$OUT" JE)${info//\"/'}\n\nJetzt ausgeben?\" buttons {\"Abbrechen\", \"Ausgeben\"} default button \"Ausgeben\" cancel button \"Abbrechen\" with title \"PicSelect\"" >/dev/null 2>&1 || exit 0

OUT=$(osascript "$SCPT" 2>&1) || { dialog "Fehler in Capture One:\n\n${OUT//\"/'}"; exit 1; }
echo "$OUT"
msg="$(get "$OUT" ANZAHL) Varianten an Capture One zur Ausgabe übergeben ($(get "$OUT" JE)) und auf Blau gestellt.\nCapture One gibt sie jetzt im Hintergrund aus (Warteschlange unter Ausgabe)."
[[ -n "$(get "$OUT" FEHLER)" ]] && msg="$msg\n\nNicht ausgegeben: $(get "$OUT" FEHLER)"
dialog "${msg//\"/'}"
