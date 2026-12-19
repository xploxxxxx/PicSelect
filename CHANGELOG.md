# Was ist neu in PicSelect

Je Version die Änderungen, die man sieht. Die neueste steht oben. Der Admin zeigt beim Update den Abschnitt der jeweiligen Version an.

## 2.13.0
- Preiskalkulation neu: Prognose je Paket statt fix Gruppenbild/Standard/Premium – das Deluxe Paket und jedes weitere Paket zählen mit ihrem eigenen Preis; oben wählst du das Vorlagen-Set, jeder Kunde wird mit den Paketen seines eigenen Sets verglichen
- Testkunden: neues Häkchen beim Kunden „Testkunde – zählt nicht in Statistik, Prognose und Erfahrung“; Kunden mit „TEST“ im Namen sind beim Update schon so markiert (abwählbar)
- Bestellquote wie auf der Startseite (ohne „Keine Bestellung“, „war nicht da“ und Widerrufe); „Keine Bestellung“ als eigene Kennzahl
- PicSelect lernt dazu: Nach dem Ende der Bestellphase merkt es sich von jedem Kunden nur die Quoten (Bestellquote, Anteil je Paket, Datei-Upgrade, Einzelkäufe je Besteller) und die damaligen Preise – keine Umsätze, keine Namen, auch nicht der Kundenname; bleibt erhalten, wenn der Kunde gelöscht wird. Die Annahmen starten mit den gelernten Werten („gelernt aus n Kunden“); Liste der Erfahrungen mit „ausschließen“ und Knopf „Erfahrung zurücksetzen“
- Neu „Preise durchspielen“ (aus der Umsatzsimulation Ried): erfundene Haushalte ohne Namen reagieren auf deine Preise – Szenarien, Preisempfindlichkeit, Sweetspot, Preiskurve, Raster für zwei Pakete, Paketmix und ein typischer Durchlauf, mit allen Paketen des Sets und der Kinderzahl, die du eingibst. Sobald Erfahrungen mit unterschiedlichen Preisen da sind, gibt es die Preisempfindlichkeit „Gelernt“. Nichts davon wird gespeichert

## 2.12.2
- Wasserzeichen: nur noch zwei Stile mit Namen – „Schriftzug“ (schräg über das ganze Bild, Abstände neu berechnet, nichts überlappt mehr) und „Wabenmuster“ (Text jetzt beim Logo). Der bisherige Stil D (Waben zum Wegtippen) fällt weg, wer ihn eingestellt hatte, bekommt das Wabenmuster
- Wasserzeichen-Logo nicht mehr mitten im Gesicht: Standard ist das untere Drittel, wählbar Mitte oder unten rechts; Schieberegler für Deckkraft (10–60 %, gilt auch fürs Logo) und Logo-Größe (20–60 % der Bildbreite) statt leicht/mittel/kräftig
- Einstellungen → Wasserzeichen: aktuelles Logo wird angezeigt (mit Dateiname und Datum), „Neues Logo wählen“ ersetzt es, „Logo ausblenden“ lässt es gespeichert, aber weg, „Logo löschen“ (mit Rückfrage) entfernt die Datei; Vorschau mit Porträt und Gruppenfoto ändert sich sofort beim Schieben
- Elternbereich: Querformate werden in den Kacheln nicht mehr beschnitten, sondern ganz gezeigt (Raster bleibt 4:5); Gruppenfotos in Querformat-Kacheln; ebenso bei Paket füllen, Extras, Übersicht und in der Bestellmail

## 2.12.1
- Aufträge, Kundenseite: Großansicht, Übersicht und Danke-Seite lagen unsichtbar über der Galerie und blockierten das Antippen – behoben (beim Testlauf gefunden)

## 2.12.0
- Neuer Bereich „Aufträge“ (Ersatz für picdrop): Unter Kunden gibt es jetzt zwei Reiter, „Kindergärten & Schulen“ (unverändert) und „Aufträge“ für Firmen, Architektur, Hochzeiten und Privatkunden. Aufbau Kunde → Auftrag → Tage/Sets → Bilder; ein neues Shooting ist ein neuer Auftrag beim selben Kunden. Anrede je Kunde (Sie oder Du)
- Vorschau-Ordner in den Browser ziehen wie beim Import: Unterordner werden zu Sets, „Tag 1“ mit Unterordnern ergibt Tag und Set. Die Bilder werden im Browser auf 2400 px verkleinert; 5 Sterne aus Capture One = Titelbild (sonst das erste Querformat), im Admin änderbar, mit wichtigster Stelle für den Zuschnitt
- Galerie für den Kunden: Reihen gleicher Höhe, Bilder unbeschnitten, Größe „Kompakt“ oder „Groß“; eckiges Häkchen zum Auswählen; im großen Bild Punkte mit Kommentar setzen oder hineinzeichnen; Ansicht nach Tagen oder Themen, „Nur Auswahl“; Übersicht mit Preis und „Auswahl verbindlich abschicken“; hell/dunkel wie im Elternbereich
- Preisanzeige je Auftrag: Aus, Stückpreis oder Pauschale mit Inklusivbildern (Firmen exkl. MwSt., Privat inkl. MwSt.)
- Nach dem Abschicken ist die Auswahl gesperrt; „Auswahl wieder öffnen“ – was schon abgeschickt ist, bleibt fest, Neues kommt als nächste Auswahl dazu. Retuscheliste mit allen Kommentaren und Zeichnungen, Dateiliste der Auswahl (.txt)
- Fertige Bilder: Ordner in den Browser ziehen (volle Größe, auch große TIFFs), der Kunde lädt sie unter demselben Link herunter (einzeln oder als ZIP), standardmäßig 1 Jahr
- Löschen: planen mit Hinweis-Mail an den Kunden, gelöscht wird nach der Frist (Standard 14 Tage), abbrechbar; „Sofort löschen“ ohne Mail für Tests
- Mails an den Kunden: Link zur Auswahl, Erinnerung, Auswahl erhalten, Bilder fertig, Hinweis vor dem Löschen – je mit Sie- und Du-Fassung auf einer eigenen Seite „Mailtexte für Aufträge“; die Mails an Eltern bleiben unberührt. Du bekommst eine Mail, sobald eine Auswahl da ist
- System: Wenn eine Version die Datenbank nur erweitert (wie diese), empfiehlt „Zurück“ jetzt „Daten behalten“; kamen seit dem Umstieg echte Anmeldungen oder Bestellungen dazu, warnt „Datenbank zurücksetzen“ deutlich

## 2.11.5
- Elternzettel, Aushang und Online-Fragebogen: Fototag über mehrere Tage als „Fototag vom 03.02. bis 06.02.2027“ (bisher am Elternzettel nur der erste Tag, am Aushang mit Bindestrich)
- Mac: neues Skript „PicSelect ausgeben“ – gibt grüne (fertige) Varianten mit dem passenden Exportrezept aus und stellt sie auf Blau; Zuordnung in „PicSelect Exportrezepte.txt“. Wird wie die anderen Mac-Skripte automatisch aktuell gehalten

## 2.11.4
- Dunkelmodus verfeinert (nur Farben): gewähltes Geschwisterkind gut lesbar, aktueller Schritt oben hervorgehoben, grüne Knöpfe mit mehr Kontrast, kleine grüne Beschriftungen heller, Zwischenüberschriften der Übersicht heller, „+ Hinzufügen“ ohne Auswahl sichtbar
- Kopfzeile im Elternbereich: Sprachwahl, Darstellung und Warenkorb einheitlich 44 px hoch
- Übergabe am Handy: Zähler als drei Kästchen (übergeben · kassiert · offen), Knopf „Suchen“ in voller Breite
- Admin: Schritte auf der Startseite ohne Lichtkranz, Kontrollkästchen im Markengrün
- Mac: „PicSelect Bearbeitung holen“ meldet beim zweiten Lauf richtig, wie viele Dateien kopiert und wie viele schon vorhanden waren

## 2.11.3
- Elternbereich mit Dunkelmodus: automatisch, wenn das Gerät auf dunkel steht; oben neben der Sprachwahl ein Knopf zum Umschalten Automatisch · Hell · Dunkel (wird im Browser gemerkt). Nur die Farben ändern sich, Knöpfe und Aufbau bleiben gleich; Admin, Mails und Druck bleiben hell

## 2.11.2
- Mac: neues Skript „PicSelect Capture One vorbereiten“ – arbeitet direkt in der Capture-One-Session, in die du fotografiert hast: je bestellter Fassung eine eigene Kopie (geklonte Variante mit deiner Bearbeitung), das Original bleibt unverändert, genau ein Stichwort „PS …“, Farbe Rot, SW-Fassungen gleich in Schwarz-Weiß, Seitenverhältnis laut „PicSelect Seitenverhältnisse.txt“; nichts wird kopiert, Nachbestellungen ergänzen nur
- Mac: „PicSelect Bearbeitung holen“ nimmt auch ein schon entpacktes Bearbeitungspaket (Safari entpackt ZIP-Dateien selbst)
- Mac: das Upload-Skript hält beide Arbeits-Skripte und den gemeinsamen Teil automatisch aktuell (alte Fassung in _alt)

## 2.11.1
- Admin: nach dem Speichern bleibt die Seite an derselben Stelle; die Meldung erscheint unten kurz eingeblendet
- Bearbeitung ohne Syncthing: beim Kunden „Bearbeitungspaket (ZIP)“ herunterladen – „PicSelect Bearbeitung holen“ nimmt das neueste Paket aus dem Download-Ordner, kopiert die Originale, legt die XMP-Dateien an und einen Ordner „_Fertig zum Hochladen“ mit den Produkt-Ordnern; danach im Browser hochladen
- Design: überall dieselbe Rundung (4 px) – auch Warenkorb, Herz, Pfeile, Mengenknöpfe, Schritte, Bilder und Mails; keine runden Knöpfe mehr (Elternbereich und Admin)
- Beim Bestellschluss eine Mail an Eltern ohne Bestellung: „Nachbestellung noch bis …“ (Einstellungen → Nachbestellung, abschaltbar)
- Übergabe: „Bezahlt“ heißt gleich übergeben (Stand „ausgeliefert“); oben „x von y übergeben · kassiert …“; schon vorher bezahlte Bestellungen mit Knopf „Übergeben“
- Mac: das Upload-Skript legt bei jeder neuen Version die aktuelle Fassung von „PicSelect Bearbeitung holen“ neben die Skripte (nur wenn geändert, alte Fassung in _alt)

## 2.11.0
Neu:
- Capture One: Der Server schreibt je Foto Stichwörter (stichwoerter.csv); „PicSelect Bearbeitung holen“ legt neben jedes Original eine XMP-Datei mit „PS 13x18“, „PS 13x18 SW“, „PS 16x Fotosticker“, „PS 20x30“, „PS 30x40“, „PS Datei-Download“ und Farbe Rot (zu bearbeiten). In Capture One: alle Bilder markieren → Bild → Metadaten laden – die intelligenten Alben der Vorlage „PicSelect“ füllen sich
- Mac-Skript: Zielordner für die Originale beim ersten Start wählen, wird gemerkt, bei jedem Start änderbar („Anderer Zielordner“)
- Wasserzeichen: drei Stile (A Schrift diagonal, B Wabenmuster mit Text in der Mitte, D leichte Schrift im Bild + Wabenmuster, das beim Darüberfahren bzw. Antippen verschwindet), Stärke leicht/mittel/kräftig und Vorschau in den Einstellungen
- Persönliches Wasserzeichen: auf Wunsch steht der Code der Karte im Wasserzeichen
- Nachbestell-Fenster nach dem Bestellschluss (Standard 7 Tage, einstellbar, mit optionalem Aufschlag – Standard 0 €). In der Galerie „Nachbestellung noch bis …“; am Ende des Fensters kommen die Nachbestellungen gesammelt in die Bearbeitung, du bekommst eine Mail und erstellst eine gemeinsame Labor-Ausgabe. Gilt für Bestellschlüsse ab dem Update
- Übergabe am Handy: Bestellungen → „Übergabe“ → Karte oder Kuvert-Zettel scannen → Betrag sehen → „Bezahlt“; der Download-Link geht gleich raus. Oben „x von y bezahlt · kassiert …“. Der Kuvert-Zettel hat dafür einen kleinen QR-Code
- Systemzustand auf der Startseite im Admin: Sicherung, Speicher, Hintergrunddienst, Austausch-Ordner, Mail als Ampel

Geändert:
- Sprachwahl mit Globus-Symbol
- Dateiname im Warenkorb und in der Übersicht klein unter der Zeile (z. B. unter „1× Foto 13×18“)
- Design kantiger: kleinere Rundungen überall
- Ehrlicher Hinweis bei den Wasserzeichen: Bildschirmfotos lassen sich im Browser nicht verhindern – das Wasserzeichen macht sie unbrauchbar

## 2.10.1
- Erziehungsberechtigte Person: Vorname und Nachname getrennt (Fragebogen, Karte eintragen, Bestellung) – wie beim Kind
- PDFs haben sprechende Dateinamen: was drin ist (Gruppe, Kind, Format, Druckbogen …), Kunde und Datum – nicht mehr alle „QR-Karten Kunde.pdf“; bei Auskunft und Sortierliste stimmt jetzt der Kundenname
- „Einwilligung widerrufen“: Knopf „Abbrechen“ zurück zur Galerie
- Bearbeitete Bilder: Stand je Ordner farbig – grün vollständig, rot fehlt (fehlende Dateien fett), orange Seitenverhältnis – nach dem Hochladen und bei Schritt 3

## 2.10.0
Neu:
- Gruppenfoto: gibt es mehrere, können die Eltern ihr Lieblings-Gruppenfoto mit ♥ markieren – es ist beim Paket füllen vorgewählt; bei genau einem markierten entfällt die Auswahl. Gruppenfoto-Herzen zählen nicht für Paket-Empfehlung und Upgrade-Hinweis
- Lieblingsfotos nachträglich ändern (alle Pakete): Herz entfernt → das Foto verschwindet aus dem Paket, nur diese Plätze werden leer; neues Herz → nichts geht verloren, Hinweis „Neues Lieblingsfoto – im Paket verwenden?“
- Datei-Upgrade zeigt die Dateinamen: „Ja: 3 Fotos aus dem Paket als Datei (PL76205, PL76207, PL76210)“ – Übersicht, Danke-Seite, Mail und Admin
- Alle Eltern-Mails im Aussehen der Bestellbestätigung (Logo, Überschrift, Knopf, Kontakt): Anmeldung, Abmeldung, Fotos online, Erinnerung, Dateien fertig, war nicht da – deine eigenen Mail-Texte bleiben
- Mails an dich einzeln abschaltbar (Einstellungen → Mails an mich): Bestellschluss, Kopie jeder Bestellung, Neue Anmeldung (Standard: aus)
- Abzeichen „Beliebteste Wahl“ je Paket (Häkchen beim Paket) – im Elternbereich und im Fragebogen
- Einwilligung widerrufen: Link in der Fußzeile der Galerie → kurzes Formular → Mail an dich und Vermerk beim Kind; gelöscht wird erst, wenn du „Vollständig löschen“ bestätigst. Danach keine Bestellung und keine Erinnerung mehr, in der Shooting-Liste „nicht fotografieren“

Geändert:
- Datei-Upgrade, eine Regel für alle Pakete: volles Paket = Upgrade-Preis; weniger Fotos = Anzahl × Überhang, höchstens der Upgrade-Preis; jedes weitere Foto + Überhang. Überhang leer oder 0 = normaler Preis der Datei – das Upgrade verschwindet nie mehr. Hinweis beim Speichern, wenn der Überhang fehlt; bestehende Pakete mit 0,00 € werden beim Update umgestellt (einmaliger Hinweis)

Behoben:
- Fotos, die im Paket schon als Datei dabei sind („Abzug + Datei“), werden in den Extras und beim Datei-Upgrade nicht noch einmal verrechnet; die E-Mail ist dann Pflicht
- Hochladen im Browser: Dateien aus unbekanntem oder nicht bestelltem Ordner werden in der Zusammenfassung getrennt gezählt
- LIESMICH der Labor-Ausgabe unterscheidet „Zuschnitt fehlt“ und „Seitenverhältnis passt nicht“ (mit Dateinamen)
- Erinnerung zählt nur Einzelfoto-Herzen

## 2.9.0
Neu:
- Eine Leiste statt Reiter und Schrittleiste: Übersicht · Gruppen & Pakete · Anmeldung · QR-Karten · Fototag & Fotos · Bestellungen · Bearbeiten & Labor · Dateien – jeder Schritt zeigt seinen echten Stand (früh erledigt = Haken mit Rand), am Handy wischbar; „Dateien“ ist fertig, wenn alle Links verschickt sind
- „War nicht da“ für alle Kinder: Liste „War dabei?“ direkt beim Knopf „Galerie freigeben“ (Gruppenfoto-Kinder vorab angehakt, Kinder mit Karte ohne Einzelfotos nicht angehakt); beim Kind auch von Hand setzen oder aufheben
- Kinder, die nicht da waren: keine Bestellung, keine Erinnerung, zählen in keiner Statistik, ehrlicher Text in der Galerie; Mail an die Eltern (abschaltbar unter Einstellungen); bekommt das Kind später doch Fotos, wird der Vermerk automatisch aufgehoben
- Erinnerungen und „Fotos online“-Mail nur an Kinder mit Karte und eigenen Fotos (nicht „nur Gruppenfoto“, „Keine Bestellung“ oder „war nicht da“)
- „Jetzt prüfen“ bei den fertigen Bildern berechnet die Hinweise zu Auflösung und Farbprofil neu (z. B. nach geänderten Einstellungen)

Behoben:
- „Galerie jetzt freigeben“ oben berücksichtigt die Liste „War dabei?“
- Zwei Geräte: wurde der Warenkorb inzwischen woanders geändert, kommt ein Hinweis statt einer Bestellung mit anderem Betrag; nach einer Bestellung am anderen Gerät steht „Bereits bestellt: 26-…“
- Ordner „Foto 20 x 30“ (mit Leerzeichen) wird erkannt; unbekannte Ordner werden gemeldet statt still als Datei-Download übernommen
- Türkisch: alle Knöpfe in der Sie-Form, „Wunschfoto“ einheitlich übersetzt; Arabisch: Zeilen mit lateinischem Produktnamen rechtsbündig, kein falscher Plural mehr
- Upgrade-Hinweis „mindestens …“ zählt nur die Lieblingsfotos, die nicht ins Paket passen
- Gruppen- und Pakettabellen zählen nur Kinder mit Karte; Gruppe löschen nur, wenn wirklich kein Kind drin ist
- Texte: Ablauf (Gruppenfoto-Kinder brauchen keine Karte), Paketwahl beim Kind (in der Galerie gewählt = erst mit Bestellung verbindlich), Hilfe zum Datei-Upgrade, Shooting-Liste nach „Karte erstellen“, Paketseite nach der Bestellung
- Reiter Anmeldung zeigt „ohne Paket“, wenn ohne Paket angemeldet wurde
- Kleinigkeiten: „1 Abzug“, „1 von 1 Bestellung“, Sortierliste behält „16x Fotosticker“, kein doppelter Doppelpunkt beim Datei-Upgrade in der Mail, „Paket ist fertig“ nur einmal, E-Mail-Hinweis am Handy unter dem E-Mail-Feld, LIESMICH im Labor-Ordner nur mit Labor-Hinweisen

## 2.8.0
Neu:
- Bestellstand beim Kunden: Balken wer bestellt hat (auch je Gruppe), Umsatz, Ø je Bestellung und je Kind, bezahlt/offen; Listen „Noch nicht bestellt“ (mit Stand: Galerie nicht geöffnet, Lieblingsfotos markiert, Warenkorb gefüllt, Erinnerung) und „Hat bestellt“; auf der Startseite je Kunde ein Balken mit Ø Bestellwert
- „Nur Gruppenfoto“: keine QR-Karte mehr; beim Freigeben der Galerie wird das Gruppenfoto automatisch bestellt (vorher Liste „war dabei?“), Mail an die Eltern, Preis aus der Anmeldung; im Fragebogen der Hinweis „wird damit verbindlich bestellt“
- „Keine Bestellung“: keine QR-Karte, zählt in keiner Statistik; Vermerk in der Shooting-Liste; beim Kind „Karte erstellen“, falls die Eltern doch bestellen wollen
- Datei-Upgrade mit weniger Fotos als im Paket: je Foto der Überhang-Preis, aber nie mehr als das ganze Upgrade
- Upload der bearbeiteten Bilder prüft Auflösung (Abzüge in dpi beim Format, Dateien in Pixel) und Farbprofil (Standard: Dateien sRGB, Labor Adobe RGB, je Produkt änderbar) – Hinweise bei Schritt 3 und in der Labor-Ausgabe
- Ordnernamen tolerant: „Foto 13x18 SW“ = „Foto 13×18 SW“ (x/×, Groß/klein, Leerzeichen); Hinweis beim Umbenennen eines Produkts mit offenen Bestellungen
- Labor-Ausgabe: Sortierliste je Format nach Dateiname (welcher Abzug in welches Kuvert), als CSV und zum Drucken; erster Ordner heißt „Abzüge“
- Kunde löschen: Warnung, wer seine Dateien noch nicht heruntergeladen hat und welche Bestellungen noch offen sind
- Übersicht, Danke-Seite und Bestellmail: jedes Produkt eines Pakets in eigener Zeile

Behoben:
- Vorschaubilder: eine alte Vorschau kann nicht mehr bei einem neuen Foto mit derselben Nummer erscheinen; verwaiste Vorschauen werden nachts aufgeräumt
- Warenkorb auf zwei Geräten wird abgeglichen – keine doppelte Bestellung mehr
- Upgrade-Hinweis „mindestens …“ rechnet mit dem günstigsten Einzelabzug
- Arabisch/Farsi: Mengen und Formate in der richtigen Reihenfolge, Lightbox blättert in Leserichtung
- Türkisch durchgehend in der Sie-Form, auch auf den Knöpfen
- Admin-Menü passt bei 1280 px; „Bearbeiten“ zählt alle zu bearbeitenden Fotos und Zuschnitte
- Anmeldestand je Gruppe und gesamt stimmen überein; Reiter Anmeldung zeigt das angemeldete Paket
- Kleinigkeiten: Platzleiste mit Randabstand, Texte beim Gruppenbild-Paket, „Ohne Paket weiter“ mit Hinweis, keine reine Datei, wenn sie schon dabei ist, Extras behalten die Auswahl beim Nachladen, Bestellnummer bricht im PDF nicht um, leerer Filter bei Download-Zugängen, zu lange Namen werden gemeldet statt abgeschnitten, „1 Foto“, kein „Datei-Upgrade: nein“ bei Nachbestellungen, Kontakt in der Mail „Dateien fertig“, Hinweis auf die Bestätigungsmail nach der Anmeldung

## 2.7.1
- Bearbeitete Bilder hochladen: Kundenordner aus dem Finder einfach auf die neue Ablagefläche ziehen – mit allen Unterordnern
- Safari: „Ordner wählen“ nimmt wieder den ganzen Ordner (vorher ging der Dialog nur bis zu den einzelnen Dateien)
- Hochladen schneller (3 Dateien gleichzeitig), bei einem Fehler automatisch neuer Versuch, danach „Fehlgeschlagene nochmal“
- Umlaute in Ordnernamen vom Mac werden richtig erkannt
- Import im Browser: ebenfalls Ordner hineinziehen

## 2.7.0
Eltern:
- Galerie: Bestellschluss und Bezahlung klein unter dem Namen, Fotos beginnen weiter oben; Herz reagiert sofort
- Lightbox: wischen, gut sichtbare Pfeile, Seite dahinter bleibt stehen, sanftes Einblenden
- Paket wählen: das gewählte Paket hat einen kräftigen Knopf „Mit … weiter →“; Upgrade-Hinweis ruhiger
- Paket füllen: die Plätze rücken nach, der nächste freie Platz steht vorne; „✓ Gewählt“ als Etikett
- Extras: kein Produkt vorausgewählt, Hinzufügen erst nach der Auswahl, kein doppeltes Hinzufügen; großes Bild SW bzw. halb Farbe / halb SW; am Handy übersichtliche Zeilen; Hinweis, wie man weitere Fotos dazunimmt
- Übersicht: „Verbindlich bestellen“ mit Ladeanzeige und gegen Doppelklick gesperrt; ohne Paket kein „Paket: keines“ / „Datei-Upgrade: nein“
- Produktnamen überall gleich, Einzahl richtig („1 Lieblingsfoto“), „€“ bricht nicht mehr allein um
- Arabisch/Farsi: Formate wie 13×18 richtig herum; Türkisch einheitlich in der Sie-Form
- Abgelaufener Download-Link: eigene Seite mit Erklärung und Kontakt; Mail mit klickbarer Telefonnummer und E-Mail
- Handy: größere Tippflächen, Notch, Code-Eingabe ohne Autokorrektur, Hauptknöpfe in voller Breite, bessere Kontraste
- Anmeldung: Längenbegrenzung der Felder, Danke-Seite am Handy lesbar

Admin:
- Ein Upload für alle bearbeiteten Bilder: Datei-Download und Zuschnitte gemeinsam, der Server verteilt sie
- „Labor-Ordner“ heißt jetzt „Labor-Ausgabe“ (Austausch/Labor-Ausgabe)
- Die Galerie behält die Import-Vorschau; fertige Dateien sind nur für den Download-Link
- Datei-Download zählt nur Fotos, die als Datei bestellt sind
- Neu: Download-Zugänge – je Bestellung Stand, gültig bis, zuletzt heruntergeladen, Link kopieren, erneut senden, verlängern (auch in der Bestellung)
- Bestellungen: Liste oben, „✓ bezahlt“ mit einem Klick, offener Betrag farbig
- „% der Karten“ zählt Kinder; Einzahl („1 Karte“, „1 Abzug“)
- PDFs und Drucke in A4 ohne abgeschnittene Spalten
- Kunde löschen im roten Gefahrenbereich unten; Menü bricht nicht mehr um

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
