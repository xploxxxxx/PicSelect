# PicSelect – Prüfliste

Zum Abhaken in dieser Reihenfolge. Der Abschnitt „Testlauf“ ist der wichtigste: ein kompletter Durchgang mit einem Probe-Kunden, bevor der erste echte Kindergarten kommt.

## A. Vor der Installation

- [ ] Proxmox-Version 8 oder 9 (`pveversion`)
- [ ] Freier Speicher für ca. 250 GB, Name des Speichers notiert (`pvesm status`)
- [ ] IP 10.2.0.10 auf vmbr1 frei (`ping 10.2.0.10` antwortet nicht), Gateway 10.2.0.1 erreichbar
- [ ] IP des nginx-Proxys im LAN notiert
- [ ] DNS: A-Record `galerie.lotharprokop.com` zeigt auf die feste IP (`dig galerie.lotharprokop.com`)
- [ ] Router: Port 22000 TCP und UDP kann auf die VM weitergeleitet werden
- [ ] SMTP-Zugangsdaten für die Absenderadresse vorhanden
- [ ] Am Mac: Syncthing installiert, Capture One aktuell

## B. Installation (Proxmox und VM)

- [ ] Installation von GitHub (`install-von-github.sh`) ohne Fehler durchgelaufen
- [ ] VM startet automatisch mit dem Host (Option „Beim Booten starten“ ist gesetzt)
- [ ] `sudo /opt/picselect/server/status.sh`: alle drei Container „running“, Hintergrunddienst „läuft“, Firewall „aktiv“
- [ ] Syncthing-Geräte-ID des Servers notiert
- [ ] `/opt/picselect/.env`: `KF_BASE_URL` (https!) und `KF_TRUSTED_PROXIES` stimmen

## C. Proxy, Zertifikat, Firewall

- [ ] nginx-Konfiguration eingespielt, `nginx -t` ok
- [ ] `certbot --nginx -d galerie.lotharprokop.com --redirect` erfolgreich
- [ ] `https://galerie.lotharprokop.com` lädt mit gültigem Zertifikat, `http://` leitet auf https um
- [ ] **Von außen nicht erreichbar**: `http://<feste IP>:8080` und `http://<VM-IP>:8080` von einem anderen Rechner → Zeitüberschreitung
- [ ] SSH auf die VM nur aus dem erlaubten Netz und nur mit Schlüssel
- [ ] `https://galerie.lotharprokop.com/app/` und `/config.php` → „Forbidden“
- [ ] Am Handy einen falschen Code eingeben → Fehlermeldung; nach mehr als 20 Fehlversuchen Sperre nur für dieses Handy, nicht für alle (prüft `KF_TRUSTED_PROXIES`)

## D. Admin-Bereich

- [ ] Admin-Zugang mit starkem Passwort angelegt
- [ ] Einstellungen: Studio-Name, **Galerie-Adresse (https)**, Kontakt, Datenschutz, AGB, Einwilligung, Wasserzeichen
- [ ] Automatik: E-Mail an, SMTP eingetragen, **Testmail angekommen** (auch nicht im Spam)
- [ ] Automatik: Erinnerungstage, Abläufe nach Bestellschluss, Gültigkeit der Download-Links
- [ ] Mailtexte gelesen und bei Bedarf angepasst
- [ ] Vorlagen & Produkte: Paketpreise, Inhalte (Laborcodes), Datei-Upgrade, Einzelprodukte (13x18, Datei, Abzug + Datei)
- [ ] Automatik-Seite zeigt Import-Ordner und Austausch-Ordner „bereit“

## E. Syncthing und Mac

- [ ] `mac-verbinden.sh` mit der Geräte-ID des Mac ausgeführt
- [ ] Am Mac: Server als Gerät hinzugefügt (Adresse `tcp://<feste IP>:22000`), Status „Verbunden“
- [ ] PicSelect Import → `~/PicSelect/Import`, Ordnertyp **Nur senden**
- [ ] PicSelect Austausch → `~/PicSelect/Austausch`, Senden & Empfangen
- [ ] Im Austausch-Ordner am Mac erscheinen `Bearbeitung` und `Fertig`
- [ ] Syncthing-Oberfläche am Server per SSH-Tunnel geöffnet und Passwort gesetzt
- [ ] Capture-One-Vorgaben „PicSelect Import“ (2500 px, Dateiname = Bildname, EXIF ja, GPS nein) und „PicSelect Fertig“ angelegt
- [ ] `PicSelect Bearbeitung holen.command` abgelegt und einmal per Rechtsklick → Öffnen gestartet

## F. Testlauf mit Probe-Kunde

- [ ] Kunde „Test“ mit Bestellschluss in einer Woche anlegen, zwei Gruppen
- [ ] In einer Gruppe einen Paketpreis ändern – andere Gruppe bleibt unverändert
- [ ] Karten erzeugen: je Paket 1–2 Karten, Druckbogen drucken (A6)
- [ ] Elternzettel (A5) drucken, QR-Code mit dem Handy scannen → Anmeldeseite öffnet sich in der Sprache des Handys
- [ ] Ein Kind auf Deutsch und eines in einer anderen Sprache (z. B. Türkisch) mit eigener E-Mail anmelden → Bestätigungsmails kommen in der jeweiligen Sprache
- [ ] Sprachumschalter: Arabisch wählen → Seite läuft von rechts nach links, nichts ragt am Handy über den Rand
- [ ] Übersicht → Anmeldestand: Anzahl je Gruppe eintragen, Balken und „x fehlen“ stimmen, auch in der Kundenliste
- [ ] Abgleichsliste drucken: je Gruppe eine Seite, leere Zeilen für fehlende Kinder
- [ ] Shooting-Liste: Karte für ein einzelnes Kind in A4 und alle Karten in A6 drucken, eine A4-Karte beim Probe-Shooting fotografieren → wird erkannt
- [ ] Gruppen- und Pause-Karte drucken
- [ ] Probe-Shooting (z. B. Kuscheltiere): Testbild, Gruppenkarte, Gruppenfoto, je Kinderkarte 3–5 Fotos, Pause-Karte, ein Bild
- [ ] Mit „PicSelect Import“ exportieren → unter Admin → Import erscheint der Auftrag, alle Karten erkannt
- [ ] Zuordnung stimmt (Kind, Gruppe, Anzahl), Fotos sind online
- [ ] Nach ca. 10 Minuten: das online angemeldete Kind bekommt „Fotos sind online“
- [ ] Am Handy: QR-Code einer Karte ohne Namen scannen → Eintragen → Galerie
- [ ] Herzen setzen, Großansicht, Paket füllen, Überhang (Upgrade-Empfehlung erscheint, wenn Einzelkauf teurer wäre)
- [ ] Warenkorb: Datei-Upgrade, „Noch ein Abzug“, Summe nachrechnen
- [ ] Bestellen → Bestätigungsmail an Eltern, Benachrichtigung an dich
- [ ] Geschwisterkind über „+ Geschwisterkind“ hinzufügen und gemeinsam bestellen
- [ ] Nachbestellung nach der ersten Bestellung (ohne Paket)
- [ ] Gruppenbild-Karte: nur Gruppenfoto, kein Einzelfoto, Bestellung möglich
- [ ] Erinnerung testen: Bestellschluss auf morgen setzen, ein Kind mit E-Mail ohne Bestellung → Erinnerung kommt zwischen 9 und 20 Uhr
- [ ] Bestellschluss auf gestern setzen → binnen 10 Minuten `Austausch/Bearbeitung/<Kunde>/bearbeitung.csv` am Mac, Mail an dich
- [ ] Galerie zeigt „Bestellfrist abgelaufen“, Bestellen nicht mehr möglich
- [ ] „PicSelect Bearbeitung holen“: richtige Originale in `~/Pictures/PicSelect Bearbeitung/Test/…`
- [ ] Bearbeitet mit „PicSelect Fertig“ exportieren → unter Bestellungen „x von x“ fertig
- [ ] `Austausch/Bearbeitung/<Kunde>/` enthält `bearbeitung.csv` und `stueckliste.csv`; die Stückzahlen stimmen mit den Bestellungen überein (auch „Fotoliste & Stückliste“ als PDF)
- [ ] Fertige Fotos ersetzen die Vorschauen in der Galerie; Download-Links gehen raus, sobald eine Bestellung komplett ist
- [ ] „Download-Bereich freigeben“: QR-Code der Karte führt zu den Dateien
- [ ] Download-Link-Mail kommt an, Einzel-Download und ZIP funktionieren am Handy und am PC
- [ ] Kassaliste und Kuvert-Zettel drucken (QR-Code des Download-Links auf dem Zettel scannbar)
- [ ] Bestellung als bezahlt markieren
- [ ] Probe-Kunde löschen

## G. Sicherung

- [ ] Proxmox-Backup-Job für die VM angelegt, erster Lauf erfolgreich
- [ ] `/srv/picselect/backup/` enthält die tägliche Datenbanksicherung
- [ ] Wiederherstellung einmal getestet (z. B. Sicherung als neue VM mit anderer ID starten, Netzwerk getrennt)

## H. Vor jedem Fototag

- [ ] Gruppen und Pakete des Kunden stimmen, Preise geprüft
- [ ] Bestellschluss gesetzt
- [ ] Elternzettel rechtzeitig vor dem Anmeldeschluss ausgeteilt, Abgleichsliste mit dem Kindergarten durchgegangen
- [ ] Anmeldestand vollständig (oder Karten ohne Namen für die fehlenden Kinder vorbereitet)
- [ ] QR-Karten aller angemeldeten Kinder aus der Shooting-Liste gedruckt, dazu Gruppenkarten, Pause-Karte, Shooting-Liste
- [ ] Kamera-Uhrzeit gestellt (bei zwei Kameras abgeglichen)
- [ ] Am Mac genug Platz, Syncthing läuft

## I. Nach jedem Auftrag

- [ ] Alle Bestellungen bezahlt bzw. Restbeträge geklärt
- [ ] Alle Download-Links verschickt (Bestellungen → Nach dem Bestellschluss)
- [ ] Nach Ablauf der Download-Links: Kunde im Admin löschen, Ordner in `~/PicSelect/Import` und `Austausch` aufräumen

## Neu in 2.0

- [ ] VM mit NAS-Platte: `df -h /srv/picselect/media` zeigt die NAS-Platte, Admin → System zeigt „eingebunden“ und die letzte Sicherung
- [ ] Admin → System → Aktualisieren: Update läuft durch, danach sind Kunden, Bestellungen und Fotos unverändert da
- [ ] Neuer Auftrag mit Gruppen und Kinderzahl: Gruppen, Soll-Zahlen und Karten ohne Paket entstehen
- [ ] Galerie bleibt offline, bis sie freigegeben wird; erst dann geht die Mail „Fotos sind online“ raus
- [ ] Eltern-Assistent: Lieblingsfotos → Paket füllen → übrige Fotos → Datei-Upgrade → Warenkorb; Preise stimmen mit der Preisliste
- [ ] Datei-Upgrade bei mehr Fotos als im Paket: Upgrade + je weiterem Foto; nie teurer als Einzeldateien; nichts doppelt
- [ ] Fragebogen: „Keine Bestellung“ wählbar, Kind steht in Shooting-Liste und auf der Karte als „nur Gruppenfoto“
- [ ] PDFs: QR-Karten, Gruppen-/Pause-Karten, Shooting-Liste, Abgleichsliste, Elternzettel, Fotoliste
- [ ] Preiskalkulation: Annahmen speichern, Grafik zeigt Prognose und echte Bestellungen

## Neu in 2.2

- [ ] Admin → System → Aktualisieren auf 2.2.0: Kunden, Bestellungen und Fotos unverändert da
- [ ] Einstellungen: Logo hochladen, Datenschutzerklärung und Impressum aus der Vorlage übernehmen und anpassen, Fristen (14 Tage / 6 Monate) prüfen
- [ ] Fußzeile der Galerie: Links Datenschutz und Impressum öffnen die Seiten
- [ ] Fragebogen: Häkchen Gruppenfoto weg → beim Kind „Gruppenfoto: nein“, Shooting-Liste und Karte zeigen „nicht aufs Gruppenfoto!“
- [ ] Fragebogen „Keine Bestellung“ mit Gruppenfoto-Häkchen → keine Bestellung entsteht; Kind steht in der Kassaliste unter „Gruppenbild (aus der Anmeldung)“ und in der Stückliste beim Gruppenbild
- [ ] Eltern: Lieblingsfotos → Paket wählen (Anmeldepaket vorgewählt, kleinere nicht wählbar, Empfehlung passt) → Paket füllen Produkt für Produkt → Gruppenfoto wählen
- [ ] Upgrade oben annehmen und wieder zurücknehmen → zurück auf das Anmeldepaket, nicht darunter
- [ ] Extras: alle Lieblingsfotos sichtbar, Format bei Paketfotos, 2× 13×18 für Oma dazunehmen, Datei-Upgrade → weitere Datei zum Upgrade-Preis
- [ ] Übersicht: Paket mit Vorschau, Dateiname, Format; Gruppenfoto; Datei-Upgrade; Einzeln; Gesamt inkl. MwSt.; leere Abschnitte „keine“
- [ ] Mit Dateien ohne E-Mail bestellen → Hinweis, E-Mail ist Pflicht
- [ ] Danke-Seite gleich aufgebaut wie die Übersicht; Gruppenfoto zählt nicht bei „Fotos“
- [ ] Bestätigungsmail (HTML) mit Logo, Bildern, Kontakt und Fußzeile an Eltern, Kopie an dich; auf dem Handy und in Outlook ansehen
- [ ] Warenkorb halb füllen, Browser schließen, Karte neu scannen → Auswahl ist noch da
- [ ] Fertige Dateien bei unbezahlter Bestellung → kein Download-Link; als bezahlt markieren → Link kommt
- [ ] Kind in andere Gruppe verschieben; Eltern-Ansicht ohne Code; „Als PDF“ in den Druckansichten
- [ ] Beim Kind: Auskunft als PDF, danach Probe-Kind vollständig löschen → Protokoll zeigt beide Aktionen
- [ ] Sprachumschalter: Arabisch und Türkisch durch alle 5 Schritte, nichts ragt über den Rand

## Neu in 2.2.1

- [ ] Beim Kind im Admin: Paketwahl zeigt alle Pakete der Gruppe, das gewählte ist vorgewählt, Ändern funktioniert
- [ ] Denselben Ordner zweimal importieren → beim zweiten Mal keine doppelten Fotos
- [ ] Admin → System zeigt Hauptversion und Version zum Ausprobieren auf GitHub
- [ ] „1 Neue Version zum Ausprobieren hochladen“ → im Admin „Version … ausprobieren“ → im Menü steht die Versionsnummer
- [ ] „Zurück zu Version …, Daten behalten“ → vorige Version läuft wieder, Daten unverändert
- [ ] Noch einmal ausprobieren, dann „Zurück zu Version …, Datenbank zurücksetzen“ → Stand von vor dem Umstieg, `nach-umstieg-….sqlite.gz` liegt im Sicherungsordner
- [ ] Noch einmal ausprobieren, dann „2 Ausprobierte Version freigeben“ → im Admin „Version … als Hauptversion übernehmen“
- [ ] Protokoll des Updates ohne Farbcodes wie „[1;32m“

## Neu in 2.2.2

- [ ] Neuer Auftrag: Häkchen „Gleich QR-Karten erzeugen“ ist zuerst aus
- [ ] Fragebogen mit Paket: keine Gruppenfoto-Frage. Mit „Keine Bestellung“: Ja/Nein ist Pflicht, ohne Antwort kommt ein Hinweis
- [ ] „Keine Bestellung“ + Nein → Shooting-Liste zeigt „gar nicht fotografieren“; Danke-Seite passt („Bestellen musst du nichts“)
- [ ] „Weiteres Kind anmelden“: Name, E-Mail, Telefon sind ausgefüllt
- [ ] Galerie freigeben ohne Gruppenfoto → Warnung und Rückfrage
- [ ] Bestellung ohne Gruppenfoto → Übersicht „Gruppenfoto · folgt“; nach dem Import des Gruppenfotos steht es in der Stückliste
- [ ] Browser-Import: Einzelfotos für ein Kind mit „Keine Bestellung“ → Warnung im Abschnitt
- [ ] Bestellungen → „Im Browser hochladen“: fertige JPGs werden zugeordnet, Liste zeigt „übernommen“ / „kein Foto mit diesem Namen“
- [ ] Rechtsklick auf Fotos in Extras und Übersicht ist gesperrt
- [ ] Admin am Handy: keine seitliche Verschiebung bei Bestellungen und System

## Neu in 2.2.3

- [ ] Admin → System: überall Versionsnummern statt „Test-Version“, bei jeder Version die Liste „Neu in Version …“
- [ ] Mac-Skripte „1 Neue Version zum Ausprobieren hochladen“ und „2 Ausprobierte Version freigeben“ zeigen Versionsnummer und Änderungen

## Neu in 2.2.4

- [ ] Zwei QR-Karten auf einem Bild (Server-Import und Import im Browser) → die folgenden Fotos sind in beiden Galerien
- [ ] Zwei Kinderkarten direkt hintereinander → Prüfliste „Geschwisterfoto?“, Knopf „Beiden Kindern zuordnen“ → Fotos in beiden Galerien
- [ ] Fragebogen „Keine Bestellung“ + Nein → nur das AGB-Häkchen, Einwilligung ausgeblendet; bei Ja wieder da
- [ ] Paket mit „Erst ab 3 Lieblingsfotos“ → nicht im Fragebogen und nicht auf dem Elternzettel; in der Galerie erst ab 3 Lieblingsfotos
- [ ] Paketwechsel Standard → Premium → Standard: „Paket füllen“ jedes Mal leer, Datei-Upgrade abgewählt, Lieblingsfotos und Extras bleiben
- [ ] Paket ohne „auch Gruppenfoto als Datei“: in den Extras beim Gruppenfoto keine Datei-Produkte
- [ ] Mit Häkchen: Extras, Übersicht und Bestellmail zeigen „+ Gruppenfoto als Datei“
- [ ] Vorlagen & Produkte: neuer Hinweistext
- [ ] Kunde → Stammdaten: kein Feld „Galerie online bis“, dafür „Galerie geht offline am …“
- [ ] Datenschutz-Vorlage: „Ihre Einwilligung bei der Anmeldung … fragen wir das Gruppenfoto eigens ab“

## Neu in 2.2.5

- [ ] Import im Browser am iPhone: Foto mit zwei Karten nebeneinander → „Geschwister: … + …“
- [ ] Neues Paket: beim Überhang steht der Standard als Zahl, darunter „Standard aus den Einstellungen“
- [ ] Fragebogen „Keine Bestellung“ + Nein: Knopf „Abmeldung senden“, Danke-Seite „wir haben es vermerkt“, Mail „Abmeldung: …“
- [ ] Paket füllen und Extras: Weiter-Knopf erst am Seitenende, unten in der Leiste der Pfeil „↓ Weiter“
- [ ] Extras: Produkt hinzufügen, Menge ändern, Datei-Upgrade – die Seite springt nicht

## Neu in 2.3.0

- [ ] Elternbereich am Handy: Kopfzeile mit Studio, Sprache und Warenkorb-Symbol (Zahl), Schritt-Leiste „Schritt x von 5“, schwebende Leiste unten
- [ ] Startseite, Fragebogen, Danke-Seite, Download-Bereich, Datenschutz und Impressum im gleichen Stil
- [ ] „Abmelden“ unten in der Fußzeile
- [ ] Vorlagen & Produkte: kein Feld „Standard-Aufpreis“ mehr; bei allen Paketen steht der bisherige Betrag beim Überhang
- [ ] Produkt „16x Fotosticker“: Häkchen „auch fürs Gruppenfoto“ ist aus; beim Gruppenfoto weder in den Extras noch bei „Gruppenfoto als“
- [ ] Gruppenfotos bleiben als Abzug bestellbar

## Neu in 2.4.0

- [ ] Admin → Einstellungen ganz unten: „PHP 8.5.x“
- [ ] Einstellungen → Übersetzungen: API-Schlüssel eintragen, „Speichern und testen“ → Beispiel „Foto 13×18“ in Englisch, Türkisch, Arabisch
- [ ] Neues Paket anlegen, eine Minute warten → unter „Übersetzungen ansehen“ 28 / 28; Galerie auf Türkisch zeigt den übersetzten Namen
- [ ] Eine Übersetzung von Hand ändern → „geprüft“; „Neu übersetzen“ lässt sie stehen
- [ ] Übersicht und Danke-Seite am Handy: Liste mit Bild, Name, Dateiname, Preis und Menge
- [ ] Bestellmail am Handy gut lesbar
- [ ] Fußzeile: ⓘ neben „Abmelden“ zeigt die Erklärung

## Neu in 2.5.0

- [ ] Vorlagen & Produkte: Reiter „Standard“ mit allen bisherigen Vorlagen und Preisen
- [ ] „Ganzes Set duplizieren“ → Name „Schule“, Häkchen bei Schule → Set Kindergarten hat Schule nicht mehr
- [ ] Im Set Schule einen Produktpreis ändern → im Set Standard bleibt der alte Preis
- [ ] Paket am Griff ⋮⋮ verschieben, Seite neu laden → Reihenfolge bleibt; dasselbe mit ↑ ↓ und bei den Produkten
- [ ] Paket und Produkt duplizieren → „(Kopie)“, inaktiv
- [ ] Neuer Auftrag mit Art Schule → Set Schule vorgeschlagen, Gruppen bekommen die Schul-Pakete
- [ ] Eltern der Schule sehen die Schul-Preise in den Extras, Eltern im Kindergarten die bisherigen
- [ ] Kunde → Gruppen & Pakete: Pakete verschieben und duplizieren

## Neu in 2.6.0

- [ ] Vorlagen & Produkte: SW-Produkt anlegen (z. B. „Foto 13×18 SW“, Laborcode 13x18, Dateizusatz `_SW`, „Vorschau in Schwarz-Weiß“); bei jedem Produkt steht der Export-Ordner
- [ ] Eltern-Ansicht: SW-Produkt im Paket bzw. in den Extras → Fotos schwarz-weiß, Etikett „SW“, auch in Übersicht, Danke-Seite und Mail
- [ ] Bestellungen → Bestellpositionen: Filter und Ansichten je Foto / je Produkt / je Kind, CSV
- [ ] Bearbeitungsliste neu schreiben: in Austausch/Fertig/<Kunde>/ gibt es die Ordner „Datei“ und je Produkt
- [ ] Capture One: ungeschnitten nach „Datei“, je Produkt zuschneiden und in den Produkt-Ordner (SW mit `[Image Name]_SW`)
- [ ] „Jetzt prüfen“: Zuschnitte vollständig, Seitenverhältnis ok, kein Hinweis
- [ ] „Labor-Ordner erstellen“: Austausch/Labor/<Kunde>/Labor/13x18/… eine Datei je Abzug, labor.csv stimmt mit der Stückliste überein
- [ ] Ordner in die Saal-Software ziehen, Anzahl vergleichen
- [ ] Kuvert-Zettel: ein A5-Zettel pro Kind, Druck auf A5 (C5-Kuvert)

## Neu in 2.7.0

Eltern-Ansicht (am besten am Handy):
- [ ] Galerie: Name, darunter klein Bestellschluss und Bezahlung – die Fotos beginnen weiter oben
- [ ] Herz tippen → sofort rot; Lightbox: wischen, Pfeile gut sichtbar, Seite dahinter scrollt nicht
- [ ] Paket wählen: gewähltes Paket mit Knopf „Mit … weiter →“, die anderen umrandet; Upgrade-Hinweis oben, ruhiger
- [ ] Paket füllen: die Platzleiste rückt nach, der nächste freie Platz steht vorne; „✓ Gewählt“ als grünes Etikett
- [ ] Extras: kein Produkt vorausgewählt, „+ Hinzufügen“ erst nach der Auswahl; Doppeltipp fügt nur eins hinzu
- [ ] Extras: nur SW gewählt → großes Bild SW; Farbe und SW → Bild halb Farbe, halb SW; am Handy Name links, Preis rechts, − 1 + darunter
- [ ] Extras: Hinweis „Ein anderes Foto dazunehmen? …“ mit Link zur Galerie
- [ ] Übersicht: „Verbindlich bestellen“ volle Breite, zeigt „Wird gesendet …“, zweimal tippen bestellt nur einmal
- [ ] Gruppenbild-Bestellung ohne Paket: kein „Paket: keines“ / „Datei-Upgrade: nein“ in Übersicht und Mail
- [ ] Arabisch: „13×18“ in der richtigen Reihenfolge; Türkisch durchgehend in der Sie-Form
- [ ] Abgelaufener Download-Link → Seite mit Erklärung, Telefon und E-Mail

Admin:
- [ ] Bestellungen: die Liste steht oben, „✓ bezahlt“ je Zeile, offener Betrag farbig
- [ ] Nach dem Bestellschluss: Schritt 3 „Bearbeitete Bilder hochladen“ – Datei-Download und Zuschnitte in einem Upload; Datei-Download zählt nur als Datei bestellte Fotos
- [ ] Schritt 4 „Labor-Ausgabe erstellen“ → Austausch/Labor-Ausgabe/<Kunde>/Labor-Ausgabe/…
- [ ] Galerie zeigt nach dem Upload weiter die Import-Vorschau
- [ ] Download-Zugänge: Filter, Link kopieren, erneut senden, verlängern, zuletzt heruntergeladen; auch in der Bestellung
- [ ] Übersicht: „% der Karten“ zählt Kinder, nicht Bestellungen; „1 Karte“ statt „1 Karten“
- [ ] Kassaliste/PDF in A4 ohne abgeschnittene Spalten
- [ ] Kunde löschen steht unten im roten Gefahrenbereich; Menü bricht bei 1280 px nicht um

## Neu in 2.7.1

- [ ] Bestellungen → Schritt 3 „Im Browser hochladen“: Kundenordner aus dem Finder auf die Fläche ziehen → alle Unterordner werden hochgeladen und sortiert
- [ ] Safari: „Ordner wählen“ → Kundenordner nur anklicken, „Hochladen“ → ganzer Ordner
- [ ] Am Ende „X von X übernommen“; bei Fehlern „Fehlgeschlagene nochmal“
- [ ] Import im Browser: Ordner hineinziehen

## Neu in 2.8.0

- [ ] Kunde → Übersicht: Karte „Bestellstand“ mit Balken, Ø-Werten und den Listen „Noch nicht bestellt“ / „Hat bestellt“; Startseite zeigt je Kunde den Balken
- [ ] Anmeldung mit „nur Gruppenfoto“: Hinweis „wird damit verbindlich bestellt“; Kind bekommt keine QR-Karte (Namenskarten, Shooting-Liste)
- [ ] Galerie freigeben: Liste „Gruppenbild-Kinder: war dabei?“ – ein Kind abwählen → nur die anderen bekommen die automatische Bestellung + Mail „Das Gruppenfoto ist bestellt“
- [ ] „Keine Bestellung“: keine Karte, zählt nicht im Bestellstand; beim Kind „Karte erstellen“ → Karte druckbar
- [ ] Datei-Upgrade im Premium-Paket mit nur 2 Fotos: Preis = 2 × Überhang-Preis (höchstens Upgrade-Preis)
- [ ] Einstellungen → „Bearbeitete Bilder prüfen“: Farbprofile und Mindestwerte; beim Produkt Farbprofil wählbar
- [ ] Upload mit zu kleinem Bild / ohne Profil → Hinweise bei Schritt 3, in der Labor-Ausgabe (LIESMICH) und im Upload-Protokoll
- [ ] Ordner „Foto 13x18“ (mit x) wird als „Foto 13×18“ erkannt
- [ ] Labor-Ausgabe: Ordner „Abzüge“, sortierliste.csv, Link „Sortierliste“ zum Drucken
- [ ] Gefahrenbereich: Warnung bei nicht heruntergeladenen Dateien und offenen Bestellungen
- [ ] Zwei Handys mit demselben Code: Bestellung auf dem einen → das andere zeigt einen leeren Warenkorb

## Neu in 2.9.0

- [ ] Kunde öffnen: eine Leiste mit 8 Schritten statt Reiter + Ablauf; Anmeldung hat Unterreiter „Anmeldungen | Kinder & Karten“, Fototag & Fotos „Import | Fotos“; am Handy wischbar
- [ ] Galerie freigeben: Liste „War dabei?“ im gelben Balken; ein Kind abwählen → keine Bestellung, Mail „war am Fototag nicht da“, kein Mitzählen im Bestellstand
- [ ] Beim Kind „War nicht da“ setzen und wieder aufheben; Galerie des Kindes zeigt den Hinweis
- [ ] Einstellungen → „Kind war nicht da“: Mail abschalten → keine Mail mehr
- [ ] Zwei Geräte: auf Gerät A die Übersicht öffnen, auf Gerät B den Warenkorb ändern, auf A bestellen → Hinweis „Warenkorb wurde inzwischen geändert“; nach Bestellung auf B zeigt A „Bereits bestellt: 26-…“
- [ ] Ordner „Foto 20 x 30“ wird erkannt; Ordner „Irgendwas“ wird bei Schritt 3 gemeldet und nicht übernommen
- [ ] Gruppen & Pakete / Kinder & Karten / QR-Karten: Kinder ohne Karte zählen nicht als Karten
- [ ] Kind in der Galerie Paket wählen (ohne Anmeldung) → Admin zeigt „In der Galerie gewählt … erst mit der Bestellung verbindlich“
- [ ] „Jetzt prüfen“ nach geändertem Mindest-dpi → Hinweise neu
- [ ] Labor-Ausgabe: LIESMICH ohne Datei-Download-Hinweise, „1 Abzug“; Sortierliste zeigt „16x Fotosticker“
- [ ] Türkisch: Knöpfe in Sie-Form; Arabisch: Übersichtszeilen rechtsbündig
- [ ] Paketseite nach der Bestellung: nur „Für … ist … bestellt.“

## Neu in 2.10.0

- [ ] Galerie mit 2 Gruppenfotos: ♥ beim Gruppenfoto möglich; Paket füllen → markiertes Gruppenfoto vorgewählt, Auswahlschritt entfällt
- [ ] Paket voll, dann in der Galerie ein Herz entfernen → dieser Platz ist leer, Assistent springt dorthin
- [ ] Paket voll, neues Herz → Paket bleibt fertig, Hinweis „Neues Lieblingsfoto – im Paket verwenden?“
- [ ] Übersicht/Mail: „Datei-Upgrade – Ja: 3 Fotos … (PL…, PL…, PL…)“
- [ ] Paket mit Überhang leer: Upgrade erscheint auch bei weniger Fotos (Anzahl × Dateipreis, höchstens Upgrade-Preis); Hinweis beim Speichern
- [ ] Deluxe mit „+ Datei“-Produkten: in den Extras wird für Paketfotos keine Datei mehr verrechnet
- [ ] Mail „Fotos sind online“, Erinnerung, Anmeldung, Dateien fertig: im neuen Aussehen mit Knopf
- [ ] Einstellungen → Mails an mich: Anmeldung aus → keine Mail bei neuer Anmeldung
- [ ] Paket mit Häkchen „Beliebteste Wahl“ → Abzeichen beim Paket wählen und im Fragebogen
- [ ] Galerie-Fußzeile → „Einwilligung widerrufen“ → Mail an dich, Vermerk beim Kind, Galerie zeigt nur noch den Hinweis, Shooting-Liste „nicht fotografieren“
- [ ] Browser-Upload mit unbekanntem Ordner → Zusammenfassung „x in unbekanntem oder nicht bestelltem Ordner“
- [ ] Labor-Ausgabe mit falschem Seitenverhältnis → LIESMICH „SEITENVERHÄLTNIS passt nicht“ statt „fehlten noch Zuschnitte“

## Neu in 2.10.1

- [ ] Fragebogen, Karte eintragen und Bestellung: Eltern-Vorname und -Nachname getrennt; nur einer ausgefüllt → Fehlermeldung
- [ ] QR-Karten einer Gruppe als PDF → Dateiname „QR-Karten – Gruppe … – A6 – Kunde – Datum.pdf“; einzelne Karte, Sonderkarten, Kuvert-Zettel ebenso
- [ ] „Einwilligung widerrufen“ → „Abbrechen“ führt zurück zur Galerie
- [ ] Hochladen mit fehlender Datei → Zeile rot mit fett gedruckten Dateinamen; vollständige Ordner grün

## Neu in 2.11.0

- [ ] Bearbeitungsliste schreiben → stichwoerter.csv im Austausch-Ordner; Mac-Skript legt XMP-Dateien an; Capture One → Bild → Metadaten laden → Alben „PS …“ gefüllt, Farbe Rot
- [ ] Mac-Skript erster Start: Zielordner wählen; zweiter Start: Dialog „OK / Anderer Zielordner“
- [ ] Einstellungen → Wasserzeichen: Stil A, B, D und Stärke umschalten → Vorschau ändert sich, Galerie-Vorschauen neu
- [ ] Stil D: Wabenmuster verschwindet beim Darüberfahren bzw. Antippen
- [ ] Häkchen „Code der Karte im Wasserzeichen“ → Code im Bild
- [ ] Sprachwahl mit Globus; Warenkorb: Dateiname klein unter der Zeile; Rundungen kantiger
- [ ] Admin-Startseite: Ampel Systemzustand
- [ ] Bestellschluss gestern, Fenster 7 Tage → Galerie „Nachbestellung noch bis …“, Bestellung möglich; mit Aufschlag → Zeile „Nachbestell-Aufschlag“ in Übersicht und Mail
- [ ] Ende des Fensters → Mail „Nachbestellungen“, Bearbeitungsliste neu, „Nachbestellung erstellen“
- [ ] Übergabe am Handy: Karte scannen → Bestellung mit Betrag → „Bezahlt“ → Zähler steigt, Download-Link geht raus; Kuvert-Zettel hat den kleinen QR

## Neu in 2.11.1

- [ ] Einstellungen weiter unten ändern → Speichern → Seite bleibt dort, Meldung „Gespeichert“ unten
- [ ] Bearbeitungspaket (ZIP) herunterladen → Mac-Skript nimmt es, XMP-Dateien und „_Fertig zum Hochladen“ mit Produkt-Ordnern vorhanden
- [ ] Elternbereich und Admin: keine runden Knöpfe, Rundung überall gleich
- [ ] Bestellschluss erreicht → Mail „Nachbestellung noch bis …“ an Eltern ohne Bestellung (Häkchen aus → keine Mail)
- [ ] Übergabe: Karte scannen → „Bezahlt“ → Stand ausgeliefert, Zähler „übergeben“ steigt
- [ ] Neue Version hochladen → Meldung „PicSelect Bearbeitung holen aktualisiert“

## Neu in 2.11.2

- [ ] „PicSelect Capture One vorbereiten“: Varianten je Fassung, ein Stichwort, Rot, SW, Seitenverhältnis; zweiter Lauf legt nichts doppelt an
- [ ] „PicSelect Bearbeitung holen“ mit von Safari entpacktem Ordner im Download-Ordner
- [ ] Neue Version hochladen → beide Arbeits-Skripte und _gemeinsam.zsh werden neben die Skripte gelegt bzw. aktualisiert

## Neu in 2.11.3

- [ ] Gerät auf dunkel → Elternbereich dunkel (Galerie, Paket, Extras, Übersicht, Fragebogen, Download-Bereich), Schrift gut lesbar
- [ ] Knopf neben der Sprachwahl: Automatisch → Hell → Dunkel, bleibt nach dem Neuladen
- [ ] Hinweise (grün/rot/orange), Warenkorb-Leiste unten, Eingabefelder im Dunkelmodus lesbar
- [ ] Admin bleibt hell

## Neu in 2.11.4

- [ ] Dunkelmodus: Geschwister-Schaltflächen lesbar, aktueller Schritt hellgrün, Übersicht-Zwischenüberschriften heller, „+ Hinzufügen“ sichtbar
- [ ] Kopfzeile am Handy: Sprachwahl, Darstellung, Warenkorb gleich hoch
- [ ] Übergabe am Handy: drei Kästchen ohne Umbruch, breiter Knopf „Suchen“
- [ ] „PicSelect Bearbeitung holen“ zweimal starten → „0 Dateien kopiert, x schon vorhanden“

## Neu in 2.11.5

- [ ] Kunde mit Fototag von–bis: Elternzettel, Aushang und Fragebogen zeigen „Fototag vom … bis …“
- [ ] „PicSelect ausgeben“: grüne Varianten werden mit dem passenden Rezept ausgegeben und blau
