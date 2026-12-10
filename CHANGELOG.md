# Was ist neu in PicSelect

Je Version die Änderungen, die man sieht. Die neueste steht oben. Der Admin zeigt beim Update den Abschnitt der jeweiligen Version an.

## 2.6.2
- Bestellpositionen: PDF funktioniert wieder
- CSV der Ansicht „Je Foto“: je Produkt eine Überschrift, darunter die Fotos dieses Produkts, dann das nächste Produkt (Reihenfolge wie Vorlagen & Produkte)
- Ordner „Datei“ heißt jetzt „Datei-Download“ (fertig bearbeitet für den Datei-Download, ohne Zuschnitt); ein vorhandener Ordner „Datei“ wird weiter erkannt

## 2.6.1
- Bestellpositionen: „CSV dieser Ansicht“ – die CSV hat genau die gewählte Ansicht und die gesetzten Filter; je Produkt als Blöcke mit Summen, je Foto eine Zeile pro Foto, je Kind ein Block pro Kind
- Produkte erscheinen überall in der Reihenfolge von Vorlagen & Produkte (Zuschnittliste, CSV, zuschnitt.csv, Stückliste), „Datei“ zuletzt

## 2.6.0
- Bestellpositionen: jede Zeile ein Foto in einem Produkt mit Stückzahl, mit Filter (Gruppe, Produkt, Herkunft, Set, Status, Suche) und drei Ansichten: je Foto (Bearbeiten), je Produkt (Zuschnittliste), je Kind (Kuvert); als CSV, PDF oder zum Drucken
- Paket, Set und Export-Ordner werden beim Bestellen fest gespeichert – spätere Änderungen an Vorlagen ändern alte Bestellungen nicht
- Zuschnitt in Capture One: je Produkt ein Ordner mit dem Produktnamen („/“ wird zu „x“), ungeschnittene Fotos in „Datei“; Upload per Syncthing oder Ordner-Upload im Browser
- Kontrolle der Zuschnitte: was fehlt, was zu viel ist, falsches Seitenverhältnis, fehlender Zusatz wie _SW
- Labor-Ordner für Saal Digital: je Labor-Format ein Ordner, eine Datei je Abzug (1234_1von3.jpg …) plus labor.csv; Nachbestellungen in eigenem Ordner; Download auch als ZIP
- Produkte: Seitenverhältnis, Dateizusatz (z. B. _SW) und „Vorschau in Schwarz-Weiß“
- Eltern sehen SW-Produkte schwarz-weiß (Paket füllen, Extras, Übersicht, Danke-Seite, Bestellmail) mit Etikett „SW“
- Kuvert-Zettel: ein Zettel pro Kind auf einer eigenen A5-Seite (für C5-Kuverts), Nachbestellungen auf demselben Zettel; wahlweise zwei Zettel je A4-Blatt

## 2.5.0
- Vorlagen-Sets (z. B. Kindergarten, Schule): je Set eigene Paket-Vorlagen und eigene Produktpreise; neue Kunden bekommen das Set ihrer Art
- Pakete und Produkte per Ziehen (oder ↑ ↓) sortieren, Reihenfolge wird sofort gespeichert
- Duplizieren von Paketen, Produkten und ganzen Sets

## 2.4.3
- Übersetzungen: feste JSON-Antwortform (structured outputs) statt Werkzeug-Aufruf – funktioniert mit Claude Sonnet 5.5 und Opus 5.5

## 2.4.2
- Übersetzungen: Antwort der Claude-Schnittstelle kommt jetzt immer als gültiges JSON (Werkzeug-Aufruf); lange Texte wie die Einwilligung werden in mehreren Durchgängen übersetzt; ein schwieriger Text hält die anderen nicht mehr auf

## 2.4.1
- Neubau mit PHP 8.5 repariert (OPcache ist dort fest eingebaut)

## 2.4.0
- PHP 8.5 (aktuell 8.5.13) auf Debian 13
- Eigene Pakete, Produkte, Einwilligung und Zahlungshinweis werden über die Claude-Schnittstelle automatisch in alle Sprachen übersetzt (API-Schlüssel unter Einstellungen), prüfen und ändern unter „Übersetzungen“
- Übersicht und Danke-Seite am Handy als Liste statt enger Tabelle; Bestellmail ebenso schmal
- „Abmelden“ mit Erklärung (ⓘ)

## 2.3.0
- Neues Design im ganzen Elternbereich: ruhigere Flächen, größere Überschriften, Schritt-Leiste „Schritt 2 von 5“, Warenkorb als Symbol, schwebende Leiste unten, Plätze beim Paket füllen zum Wischen
- „Abmelden“ steht jetzt klein in der Fußzeile
- Überhang-Preis nur noch je Paket; die Einstellung „Standard-Aufpreis“ ist weg (bisheriger Betrag wurde bei allen Paketen eingetragen)
- Produkte mit Häkchen „auch fürs Gruppenfoto“: Sticker gibt es nicht mehr als Gruppenfoto

## 2.2.5
- Zwei QR-Karten auf einem Bild werden jetzt zuverlässig erkannt, auch beim Import im Browser am iPhone
- Paket: Standard-Aufpreis je weiteres Foto steht als Zahl im Feld
- Fragebogen „Keine Bestellung“ + Nein: Knopf „Abmeldung senden“, passende Danke-Seite und Mail „Abmeldung: …“
- Paket füllen und Extras: Weiter-Knopf am Seitenende, unten nur noch der Stand mit Pfeil
- Extras: Auswählen ohne Springen und ohne Neuladen

## 2.2.4
- Geschwister: mehrere QR-Karten auf einem Bild – die folgenden Fotos kommen in jede Galerie
- Zwei Kinderkarten direkt hintereinander: Prüfliste fragt „Geschwisterfoto?“ mit Knopf „Beiden Kindern zuordnen“
- Fragebogen: „Keine Bestellung“ und Nein zum Gruppenfoto – nur noch die AGB ankreuzen
- Pakete können erst ab einer Mindestzahl Lieblingsfotos erscheinen (nicht in der Anmeldung)
- Paketwechsel im Warenkorb: „Paket füllen“ beginnt leer, Datei-Upgrade wird abgewählt
- Gruppenfoto als Datei nur mit Häkchen „auch Gruppenfoto als Datei“, dann auch so angezeigt
- Feld „Galerie online bis“ entfernt; beim Kunden steht, wann die Galerie offline geht
- Neuer Hinweistext auf „Vorlagen & Produkte“, Datenschutz-Vorlage angepasst

## 2.2.3
- Neue Versionen heißen überall nach ihrer Nummer, mit der Liste, was geändert wurde
- Admin → System zeigt bei jeder Version „Was ist neu“
- Mac-Skripte umbenannt: „1 Neue Version zum Ausprobieren hochladen“, „2 Ausprobierte Version freigeben“

## 2.2.2
- Fragebogen: Gruppenfoto-Frage nur bei „Keine Bestellung“, dann Ja/Nein Pflicht
- Weiteres Kind anmelden: Elterndaten schon ausgefüllt
- Warnung beim Freigeben, wenn ein Gruppenfoto fehlt; Bestellungen zeigen „Gruppenfoto folgt“
- Fertige Dateien im Browser hochladen
- Kopierschutz auch in Extras und Übersicht
- Neuer Auftrag: QR-Karten-Häkchen standardmäßig aus

## 2.2.1
- Neue Versionen zuerst ausprobieren, danach als Hauptversion übernehmen oder zurück
- Fehler behoben: Paketauswahl beim Kind war leer, doppelte Fotos beim Import

## 2.2.0
- Bestellung in 5 Schritten, HTML-Bestätigung mit Logo
- Datenschutz, Impressum, Fristen, Protokoll, Auskunft und Löschen
- Download-Links erst nach „bezahlt“
