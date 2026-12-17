# PicSelect auf dem eigenen Server – Anleitung

Diese Anleitung führt dich von der leeren Proxmox-Umgebung bis zum ersten Kunden. Die Prüfliste zum Abhaken steht in `PRUEFLISTE.md`.

## Überblick

```
 Mac (Capture One)                         Proxmox-Server (VM „picselect“)
 ─────────────────                         ─────────────────────────────────────────────
 ~/PicSelect/Import      ── Syncthing ──►   Import            → Karten erkennen, Fotos zuordnen
 ~/PicSelect/Austausch   ◄─ Syncthing ──►   Austausch/
     Bearbeitung/                              Bearbeitung/   ← Liste der bestellten Fotos
     Fertig/                                   Fertig/        → bearbeitete Fotos vom Mac
     Labor-Ausgabe/                            Labor-Ausgabe/ ← Abzüge fürs Labor (Saal Digital)
                                           Galerie + Admin (Apache/PHP, Port 8080)
 Eltern (Handy) ── https ──► nginx-Proxy ──►    Hintergrunddienst (Import, Mails, Listen, Downloads)
                                                 Datenbank (lokal), Fotos auf der NAS-Platte
```

In der VM laufen drei Docker-Container:

| Container | Aufgabe |
|---|---|
| `web` | Galerie für Eltern, Admin-Bereich, Downloads |
| `worker` | Hintergrunddienst: Import mit QR-Erkennung, Mails, Bestellschluss, Fertig-Ordner, Download-Links |
| `syncthing` | Ordnerabgleich mit dem Mac |

Speicher:

- `/srv/picselect/data` (Systemplatte der VM): **Datenbank** und Sitzungen – klein und schnell.
- `/srv/picselect/media` (**eigene Platte vom NAS**, Name `picselect-media`): Fotos, fertige Dateien, Vorschauen, Syncthing-Ordner (`media/sync`) und die Datenbank-Sicherungen (`media/backup`, stündlich).
- Die App liegt unter `/opt/picselect/`. Ein Update tauscht nur die App aus; Datenbank, Einstellungen und Fotos bleiben.

**NAS-Platte einrichten**: Den NAS in Proxmox als Speicher einbinden (*Rechenzentrum → Speicher → Hinzufügen → NFS/SMB/iSCSI*). Das VM-Skript fragt nach diesem Speicher und legt dort eine zweite Platte an (Standard 500 GB). Bei einer bestehenden VM: *VM → Hardware → Hinzufügen → Festplatte*, Speicher = NAS, dann in der VM `sudo bash /opt/picselect/server/medien-platte.sh`. Das Skript formatiert nur eine **leere** Platte, bindet sie ein und zieht vorhandene Fotos um. Fehlt die Platte später (NAS aus), zeigt der Admin eine Warnung und Import/Übernahme pausieren, statt die Systemplatte vollzuschreiben.

---

## 1. Was du vorher brauchst

- Proxmox VE 8 oder 9, ein freier Speicher mit ca. **250 GB** (je Kindergarten rund 3–6 GB Import, dazu fertige Dateien)
- Eine **freie feste IP im LAN** für die VM, Gateway und DNS
- Den **nginx-Reverse-Proxy**, der schon für andere Seiten läuft, und dessen IP im LAN
- Eine **Subdomain**, z. B. `galerie.lotharprokop.com`, deren DNS-Eintrag (A-Record) auf deine feste IP zeigt
- Am Router/an der Firewall die Möglichkeit, **Port 22000 (TCP und UDP)** auf die VM weiterzuleiten (für Syncthing vom Mac aus)
- Ein **Mailkonto mit SMTP** für den Absender, z. B. `galerie@lotharprokop.com` (am besten bei dem Anbieter, der auch die Domain-Mails macht – dann stimmen SPF/DKIM)
- Am Mac: **Syncthing** (Download: syncthing.net, Mac-App „Syncthing for macOS“) und Capture One

## 2. VM anlegen und installieren (Proxmox-Host)

1. Am Proxmox-Host als root anmelden und PicSelect direkt von GitHub starten:
   ```
   ssh root@proxmox
   bash <(curl -fsSL https://raw.githubusercontent.com/xploxxxxx/PicSelect/main/install-von-github.sh)
   ```
   Das lädt den aktuellen Stand nach `/root/picselect-src` und startet `proxmox/picselect-vm-erstellen.sh`.
   (Alternativ das ZIP entpacken und im Ordner `bash proxmox/picselect-vm-erstellen.sh` starten.)
2. Die Fragen beantworten. Vorgaben sind schon passend eingetragen, Enter übernimmt sie:
   - Bridge `vmbr1`
   - feste IP `10.2.0.10/24`
   - Gateway `10.2.0.1`
   - Galerie-Adresse `galerie.lotharprokop.com`

   Außerdem gefragt werden VM-ID, Speicher (`pvesm status` zeigt die Namen), Plattengröße, Kerne, RAM, optional VLAN, DNS, die **IP des nginx-Proxys** und das Netz, aus dem SSH erlaubt sein soll (z. B. `10.2.0.0/24`).
3. Das Skript lädt das Debian-13-Cloud-Image (mit Prüfsumme), legt die VM an, startet sie, kopiert PicSelect hinein und führt dort `server/install.sh` aus. Das dauert beim ersten Mal 5–10 Minuten.
4. Am Ende stehen die **Syncthing-Geräte-ID des Servers** und der Pfad der ausgefüllten nginx-Konfiguration auf dem Bildschirm. Beides brauchst du gleich.

Empfohlene Größe: 4 Kerne, 8 GB RAM. Die QR-Erkennung braucht etwa 0,2 Sekunden je Bild; 2000 Bilder sind in rund 7 Minuten zugeordnet.

**Ohne das Proxmox-Skript** (z. B. eigene Debian-VM): PicSelect-Ordner in die VM kopieren und dort
```
sudo bash server/install.sh --domain galerie.lotharprokop.com --proxy-ip <IP des Proxys> --admin-net 10.2.0.0/24
```

Anmelden an der VM: `ssh -i /root/.ssh/picselect_ed25519 picselect@10.2.0.10` (vom Proxmox-Host aus; den Schlüssel kannst du auch an deinen Mac kopieren).

## 3. nginx und Zertifikat (Reverse Proxy)

1. Auf der VM liegt die ausgefüllte Datei `/opt/picselect/nginx-fuer-den-proxy.conf`. Inhalt auf den Proxy kopieren nach `/etc/nginx/sites-available/picselect.conf`.
2. Auf dem Proxy:
   ```
   ln -s /etc/nginx/sites-available/picselect.conf /etc/nginx/sites-enabled/
   nginx -t && systemctl reload nginx
   certbot --nginx -d galerie.lotharprokop.com --redirect
   ```
   certbot macht aus dem Eintrag automatisch HTTPS mit Umleitung. Hast du schon ein Zertifikat (z. B. Wildcard), trag es stattdessen von Hand ein (Hinweis steht oben in der Datei).
3. Wichtig: Der Proxy muss die Header `X-Forwarded-For` und `X-Forwarded-Proto` setzen (steht in der Datei). Die App vertraut ihnen nur von der IP, die in `/opt/picselect/.env` unter `KF_TRUSTED_PROXIES` steht.

Die Galerie-Ports der VM sind durch die Firewall nur für den Proxy offen. Von außen ist nur Port 22000 (Syncthing) direkt erreichbar.

## 4. Port für Syncthing weiterleiten

Am Router/an der Firewall vor deiner festen IP: **TCP 22000 und UDP 22000 → VM-IP**. Ohne Weiterleitung funktioniert Syncthing über öffentliche Relays auch, aber deutlich langsamer.

## 5. Erste Anmeldung im Admin-Bereich

1. `https://galerie.lotharprokop.com/admin.php` öffnen. Beim ersten Aufruf legst du Studio-Name, Galerie-Adresse (genau die https-Adresse, sie steht in den QR-Codes!) und den Admin-Zugang an. Starkes Passwort verwenden.
2. **Einstellungen**: Begrüßungstext, Kontakt (Fußzeile und Mails), Datenschutz-Hinweis, **AGB** (werden beim Eintragen über die Karte und im Fragebogen bestätigt), Einwilligungstext, Wasserzeichen (Text und/oder PNG-Logo).
3. **Automatik**:
   - „E-Mails verschicken“ einschalten, deine Adresse für Benachrichtigungen, Absendername, SMTP-Server, Port (587 + STARTTLS oder 465 + SSL/TLS), Benutzer, Passwort, Absenderadresse. Speichern und **Testmail** senden.
   - Erinnerungen (Standard: 7 und 1 Tag vor Bestellschluss), Abläufe nach dem Bestellschluss, Gültigkeit der Download-Links.
   - Mailtexte bei Bedarf anpassen (Platzhalter stehen dabei).
   - Oben siehst du, ob der Hintergrunddienst läuft und die Ordner bereit sind.
4. **Vorlagen & Produkte**: Paket-Vorlagen (werden in neue Gruppen kopiert) und Einzelprodukte mit Preisen. Für den Überhang und „Noch ein Abzug“ werden die Produkte mit den Laborcodes `13x18`, `digital` und `13x18, digital` angeboten. Der Laborcode erscheint in der Stückliste.

## 6. Mac einrichten

### Syncthing

1. Syncthing für macOS installieren und starten. Unter **Aktionen → Kennung anzeigen** steht die Geräte-ID des Mac.
2. Auf der VM:
   ```
   sudo /opt/picselect/server/mac-verbinden.sh <GERÄTE-ID-DES-MAC> "Mac Lothar"
   ```
3. Am Mac in Syncthing **„Entferntes Gerät hinzufügen“**: Geräte-ID des Servers eintragen, unter „Erweitert“ als Adresse `tcp://<deine feste IP>:22000`.
4. Kurz darauf bietet der Server zwei Ordner an. Annehmen und so einstellen:

   | Ordner | Pfad am Mac | Ordnertyp am Mac |
   |---|---|---|
   | PicSelect Import | `~/PicSelect/Import` | **Nur senden** |
   | PicSelect Austausch | `~/PicSelect/Austausch` | Senden & Empfangen |

   Der Server empfängt den Import nur; was du am Mac im Import-Ordner löschst, bleibt am Server. Im Austausch-Ordner werden gelöschte Dateien 30 Tage im Papierkorb (`.stversions`) aufgehoben.

Die Syncthing-Oberfläche des Servers erreichst du bei Bedarf per SSH-Tunnel: `ssh -L 8384:127.0.0.1:8384 picselect@<VM-IP>`, dann am Mac `http://localhost:8384` öffnen und beim ersten Mal ein Passwort setzen.

### Capture One: zwei Export-Vorgaben

**„PicSelect Import“** (für den Upload nach dem Fototag)
- Format JPEG, Qualität 85, ICC-Profil sRGB
- Skalierung: lange Kante **2000 px** – das ist zugleich die Vorschau in der Galerie (nur zur Auswahl, mit Wasserzeichen). Die Originale bleiben am Mac.
- Speicherort: `~/PicSelect/Import`, Unterordner z. B. mit Datum und Kunde („2026-10-15 Sonnenschein“)
- Dateiname: **[Bildname]** (unverändert! Darüber werden später RAW und fertige Datei zugeordnet)
- Metadaten: EXIF behalten (Aufnahmezeit für die Reihenfolge), GPS weglassen

**„PicSelect Fertig“** (für bearbeitete, bestellte Fotos)
- Format JPEG, Qualität 95, sRGB, volle Größe (oder lange Kante passend fürs größte Format)
- Speicherort: `~/PicSelect/Austausch/Fertig/<Kunden-Ordner>` (der Ordner wird vom Server angelegt)
- Dateiname: **[Bildname]**

### Mac-Skript

`mac/PicSelect Bearbeitung holen.command` z. B. in den Ordner `~/PicSelect` legen. Beim ersten Mal: Rechtsklick → Öffnen (Gatekeeper). Falls macOS es nicht ausführen will: im Terminal `chmod +x ~/PicSelect/"PicSelect Bearbeitung holen.command"`.

## 7. Ablauf je Kunde

1. **Neuer Auftrag** (Kunden → Neuer Auftrag): Name, Art, Fototag von–bis („bis“ optional), Bestellschluss und je Zeile eine Gruppe mit der Anzahl der Kinder (`Igelgruppe: 22`). Auf Wunsch (Häkchen, standardmäßig aus) entstehen gleich die QR-Karten ohne Paket (je Kind eine, plus Reserve). Das Paket einer solchen Karte steht fest, sobald sich die Eltern eintragen oder du es beim Kind zuweist. Oben bei jedem Kunden steht **eine Leiste** mit allen Schritten (Übersicht · Gruppen & Pakete · Anmeldung · QR-Karten · Fototag & Fotos · Bestellungen · Bearbeiten & Labor · Dateien). Sie ist zugleich Navigation und Stand: grüner Haken = erledigt, Haken mit Rand = schon früh erledigt, darunter die Zahlen dazu. Am Handy lässt sie sich wischen.
2. **Gruppen & Pakete**: Pakete werden aus der Vorlage (oder einer anderen Gruppe) kopiert. **Vorlagen-Sets** (Vorlagen & Produkte, Reiter oben): je Set eigene Paket-Vorlagen und eine eigene Preisliste der Produkte, z. B. „Kindergarten“ und „Schule“. Beim Set legst du fest, für welche Arten von Kunden es der Standard ist; beim neuen Auftrag wird es danach vorgeschlagen, beim Kunden lässt es sich unter Stammdaten ändern (gilt dann für die Preise und für neue Gruppen). Reihenfolge von Paketen und Produkten: am Griff ⋮⋮ ziehen oder mit ↑ ↓, sie wird sofort gespeichert. „Duplizieren“ legt eine inaktive Kopie an, „Ganzes Set duplizieren“ kopiert Vorlagen und Preise. Ein Paket besteht aus **Produkten mit Stückzahl** (z. B. 2× Foto 13×18 + 1× Fotosticker), dazu die Zahl der Wunschfotos, das Gruppenfoto, Beschreibung, Preis, **Datei-Upgrade** (Preis für alle Paketfotos) und der **Preis je weiterem Foto** als Datei. Beispiel: Paket mit 4 Fotos, bestellt werden 6 → Upgrade + 2 × Preis je weiterem Foto. Nie mehr als die Einzeldateien kosten würden, und schon gekaufte Dateien werden nie doppelt verrechnet. Den Überhang-Preis trägst du je Paket ein; leer heißt: jede weitere Datei kostet den normalen Preis der Datei. Bei „Gruppenfoto als“ und in den Extras beim Gruppenfoto erscheinen nur Produkte mit dem Häkchen **„auch fürs Gruppenfoto“** (Sticker haben es nicht). Das Gruppenfoto ist nur mit dem Häkchen **„auch Gruppenfoto als Datei“** beim Datei-Upgrade dabei; ohne Häkchen lässt es sich auch in den Extras nicht als Datei bestellen. Mit **„Erst ab … Lieblingsfotos“** erscheint ein Paket erst, wenn die Eltern so viele Lieblingsfotos markiert haben; in der Anmeldung kommt es dann nicht vor.
3. **Anmeldung durch die Eltern**: Reiter Anmeldung → Anmeldung öffnen, Anmeldeschluss setzen, **Elternzettel zum Mitgeben (A5)** drucken. Jedes Kind nimmt einen Zettel mit nach Hause. Die Eltern scannen den QR-Code und melden ihr Kind selbst an: Name, Gruppe, Paket, AGB und Einwilligung für die Galerie. Mit einem Paket ist das Kind automatisch beim Gruppenfoto dabei. Bei **„Keine Bestellung“** müssen die Eltern aktiv **Ja oder Nein** zum Gruppenfoto wählen, sonst geht es nicht weiter; bei „Nein“ kreuzen sie nur die AGB an (keine Einwilligung für die Galerie, weil das Kind gar nicht fotografiert wird), der Knopf heißt dann „Abmeldung senden“, die Mails haben den Betreff „Abmeldung: …“, und in der Shooting-Liste steht „gar nicht fotografieren“. Bei „Weiteres Kind anmelden“ sind Name, E-Mail und Telefon schon ausgefüllt. Diese Kinder bestellen nichts online, das Gruppenbild wird bei der Übergabe kassiert (Kassaliste). Wer eine E-Mail angibt, bekommt eine Bestätigung und später automatisch Bescheid, sobald die Fotos online sind. Der Aushang (A4) ist für die Garderobe.
4. **Abgleich mit dem Kindergarten**: In der Übersicht unter **Anmeldestand** je Gruppe die Anzahl der Kinder laut Kindergarten eintragen. Der Balken zeigt, wie viele schon angemeldet sind (grün = vollständig), auch in der Kundenliste. **Abgleichsliste drucken** gibt je Gruppe eine Seite mit allen angemeldeten Kindern, einer Spalte zum Abhaken und leeren Zeilen für fehlende Kinder. Die Gruppenleitung trägt dort ein, wer noch fehlt; diese Eltern bekommen noch einmal den Zettel.
5. **QR-Karten je Kind**: Reiter QR-Karten → **Shooting-Liste mit QR-Karten je Kind**. Dort gibt es oben die Karten aller angemeldeten Kinder, je Gruppe und in jeder Zeile die Karte für ein einzelnes Kind, jeweils in A7 (8 pro Blatt), A6 (4 pro Blatt) oder **A4 (eine große Karte pro Blatt)**. Dazu **Gruppen- und Pause-Karten**. Kinder, die nicht angemeldet sind, bekommen am Fototag eine Karte ohne Namen (QR-Karten → „ohne Paket“ oder je Paket erzeugen); die Eltern tragen sich beim ersten Scannen ein und wählen das Paket. Wurde ein angemeldetes Kind versehentlich mit einer Karte ohne Namen fotografiert: beim Kind dieser Karte **„Karte einem angemeldeten Kind zuordnen“** – die Fotos wandern um. Alle Druckansichten gibt es auch als **PDF**.
6. **Fototag**: Jedem Kind seine Karte geben (Karte mit Namen aus der Shooting-Liste oder Karte ohne Namen). **Erst die Karte fotografieren, dann das Kind.** Vor dem Gruppenfoto die Gruppenkarte. Kinder mit „nur Gruppenfoto“ oder „Keine Bestellung“ brauchen keine Karte. Nach der Pause-Karte wird nichts zugeordnet (Testbilder). **Geschwister**: beide Karten nebeneinander in ein Bild halten; die folgenden Fotos kommen in jede der beiden Galerien. Werden zwei Kinderkarten direkt hintereinander fotografiert, fragt die Prüfliste „Geschwisterfoto?“ mit dem Knopf **„Beiden Kindern zuordnen“** – automatisch geht da nichts. Kamera-Uhrzeit vorher prüfen, bei zwei Kameras abgleichen.
7. **Export**: In Capture One alle Bilder des Tages mit „PicSelect Import“ exportieren. Syncthing lädt sie hoch. Ist der Ordner 90 Sekunden unverändert, sucht der Server die Karten und ordnet zu. Ohne Unklarheiten werden die Fotos automatisch übernommen, sonst steht unter **Import** eine Prüfliste mit Hinweisen (unbekannte Karte, Gruppenbild-Kind trotzdem fotografiert, viele Bilder vor der ersten Karte, Geschwisterfoto?). Dort Ziel ändern und freigeben.
8. **Galerie freigeben**: Fotos prüfen, dann oben im gelben Balken die Liste **„War dabei?“** kontrollieren und **Galerie jetzt freigeben**. Wer fehlte, abhaken lassen bzw. abwählen – siehe „War nicht da“ unten. Fehlt in einer Gruppe noch das Gruppenfoto, warnt PicSelect vorher. Wer trotzdem schon bestellt, bekommt in der Übersicht „Gruppenfoto: folgt“; sobald das Gruppenfoto da ist, steht es automatisch in der Stückliste. Erst dann sehen Eltern die Fotos und bekommen die Mail „Fotos sind online“. Offline nehmen geht genauso. Wann die Galerie automatisch offline geht, steht bei den Stammdaten (Einstellungen → Tage nach Bestellschluss, gilt für alle Kunden).
9. **Eltern** scannen die Karte, tragen sich bei Karten ohne Namen ein (Name, E-Mail, AGB) und bestellen in 5 Schritten:
   1. **Lieblingsfotos** markieren.
   2. **Paket wählen**: Das Paket aus der Anmeldung ist die Untergrenze – ein größeres geht jederzeit (und lässt sich bis zum Anmeldepaket zurücknehmen), ein kleineres nicht. Empfohlen wird das kleinste Paket, in das alle Lieblingsfotos passen. Gruppenbild-Kinder sehen nur Gruppenpakete. Bei jedem Paketwechsel beginnt „Paket füllen“ leer; Lieblingsfotos und Extras bleiben, das Datei-Upgrade wird abgewählt.
   3. **Paket füllen**: Ein Assistent geht Produkt für Produkt durch („Produkt 2 von 5“), danach die Wahl des Gruppenfotos. Das Upgrade-Angebot steht nur oben und lässt sich rückgängig machen.
   Produkte mit **„Vorschau in Schwarz-Weiß“** (z. B. Foto 13×18 SW) sehen die Eltern beim Paket füllen, in den Extras, in der Übersicht, auf der Danke-Seite und in der Mail schwarz-weiß, mit Etikett „SW“ und dem Hinweis, dass die Ausarbeitung im Studio erfolgt.
   4. **Extras**: alle Lieblingsfotos in einer Tabelle, bei schon verwendeten steht das Format dabei. Zu jedem Foto beliebig viele Produkte (auch Abzüge für Oma und Opa) und das Datei-Upgrade. Mit Upgrade kostet jede weitere Datei nur den Upgrade-Preis. Auswählen geht ohne Neuladen, die Seite bleibt, wo sie ist. Beim Paket füllen und bei den Extras steht der Weiter-Knopf am Ende der Seite, so sehen die Eltern alle Lieblingsfotos.
   5. **Übersicht**: immer gleich aufgebaut – Paket mit Vorschau, Dateiname und Format, Gruppenfoto, Datei-Upgrade, Einzeln, Gesamt inkl. MwSt. –, dann **verbindlich bestellen**. Sind Dateien dabei, ist die E-Mail Pflicht.

   Der Warenkorb bleibt beim Kind gespeichert, auch wenn die Eltern später auf einem anderen Gerät weitermachen. Nach der Bestellung sind nur noch größere Pakete möglich; kleinere Korrekturen machst du im Admin. Rechtsklick, Ziehen und Speichern-Tastenkürzel sind bei allen Fotos gesperrt (Galerie, Paket füllen, Extras, Übersicht), bei Bildschirmfoto-Taste oder wenn die Seite in den Hintergrund geht, werden die Fotos unscharf – ein echter Schutz ist im Browser nicht möglich, deshalb sind die Vorschauen klein und mit Wasserzeichen. Erinnerungen vor dem Bestellschluss gehen automatisch an alle mit E-Mail, Karte und eigenen Fotos, die noch nicht bestellt haben (nicht an „nur Gruppenfoto“, „Keine Bestellung“ oder Kinder, die nicht da waren).
10. **Bestellschluss**: Der Server schreibt nach `Austausch/Bearbeitung/<Kunde>/` drei Listen – `bearbeitung.csv` (alle ausgewählten Fotos, jedes einmal), `stueckliste.csv` (welches Foto in welchem Produkt wie oft, Pakete aufgelöst) und `zuschnitt.csv` (welche Fotos je Produkt zuzuschneiden sind) – legt in `Austausch/Fertig/<Kunde>/` die Ordner **Datei-Download** und je bestelltem Produkt einen Ordner an und schickt dir eine Mail. Im Admin unter **Bestellungen → Bestellpositionen**: jede Zeile ein Foto in einem Produkt mit Stückzahl, Herkunft (Paket oder Extra), Set, Kind und Status, mit Filter und den Ansichten **je Foto** (was du bearbeitest), **je Produkt** (Zuschnittliste) und **je Kind** (fürs Kuvert), als CSV, PDF oder zum Drucken. Paket, Set und Ordner stehen so, wie bestellt wurde.
11. **Bearbeiten und zuschneiden**: Am Mac „PicSelect Bearbeitung holen“ starten, Kunden wählen, Aufnahme-Ordner wählen. Die bestellten Originale landen nach Gruppe und Kind sortiert in `~/Pictures/PicSelect Bearbeitung/<Kunde>/`, jedes nur einmal. In Capture One:
    - bearbeiten und **ungeschnitten** mit unverändertem Dateinamen nach `Austausch/Fertig/<Kunde>/Datei-Download/` exportieren (nur für den Download-Link der Eltern – die Galerie behält die Vorschau vom Import; ein Ordner „Datei“ aus 2.6.0 wird weiter erkannt);
    - je Produkt laut Zuschnittliste eine Variante zuschneiden und nach `Austausch/Fertig/<Kunde>/<Produktname>/` exportieren, z. B. `Foto 13×18/1234.jpg`. Der Ordner heißt wie das Produkt, ein „/“ im Namen wird zu „x“ (Abzug 13/18 → Abzug 13x18). Bei „Abzug + Datei“ gilt der Ordner des reinen Abzugs;
    - SW-Produkte mit Zusatz im Dateinamen exportieren: beim Produkt „Dateizusatz“ `_SW` eintragen, in Capture One als Ausgabe-Benennung `[Image Name]_SW` → `Foto 13×18 SW/1234_SW.jpg`.

    Jede Datei nur einmal je Produkt, die Stückzahl kommt aus den Bestellungen. **Ein Upload für alles:** Datei-Download und Zuschnitte kommen gemeinsam – per Syncthing oder beim Kunden unter Bestellungen → Nach dem Bestellschluss → Schritt 3 **„Bearbeitete Bilder hochladen“** → **„Im Browser hochladen“** den ganzen Kundenordner aus dem Finder auf die Ablagefläche ziehen (oder „Ordner wählen“: in Safari den Ordner nur anklicken, nicht öffnen, dann „Hochladen“). Der Server verteilt: was als Datei bestellt ist, geht in den Download-Link, die Zuschnitte in die Labor-Ausgabe. Unter Schritt 3 steht je Produkt, was fehlt, was nicht bestellt ist, wo das Seitenverhältnis nicht passt (z. B. „wie 10×15“) und wo der Zusatz `_SW` fehlt. Das Seitenverhältnis kommt aus dem Laborcode (13x18) oder aus dem Feld „Seitenverhältnis“ beim Produkt.
11a. **Labor-Ausgabe (Saal Digital)**: Sind alle Zuschnitte da, unter Nach dem Bestellschluss → Schritt 4 **„Labor-Ausgabe erstellen“**. Sie erscheint über Syncthing unter `Austausch/Labor-Ausgabe/<Kunde>/Abzüge/` (ohne Syncthing: „als ZIP herunterladen“): je **Labor-Format** (= Laborcode, z. B. 13x18) ein Ordner, **eine Datei je Abzug** (`1234_1von3.jpg`, `1234_2von3.jpg` …), Farbe und SW getrennt (`1234_SW_1von1.jpg`), dazu `labor.csv` mit den Summen und `sortierliste.csv` (je Format nach Dateiname, welcher Abzug in welches Kuvert – auch als „Sortierliste“ zum Drucken). In der Saal-Software das Format wählen, den Ordner hineinziehen und die Anzahl mit der Summe vergleichen. Was schon in einer Labor-Ausgabe war, kommt nicht noch einmal: Nachbestellungen landen in `Nachbestellung-1` usw.
12. **Automatisch danach**: Der Server übernimmt die fertigen Dateien (die Galerie behält die Vorschauen vom Import, die Dateien sind nur für den Download-Link) und verschickt die Download-Links, sobald alle Dateien einer Bestellung fertig sind **und die Bestellung als bezahlt markiert ist** (beim Markieren als bezahlt gehen fertige Links sofort raus). Unter „Nach dem Bestellschluss“ steht, wie viele noch auf die Zahlung warten. Mit **Download-Bereich freigeben** kommen Eltern außerdem über den QR-Code ihrer Karte zu den Dateien, auch wenn die Galerie schon zu ist. Den Stand siehst du beim Kunden unter **Bestellungen → Nach dem Bestellschluss**, dort lassen sich alle Schritte auch von Hand auslösen. Darunter zeigt **Download-Zugänge** je Bestellung mit Dateien den Stand (verschickt, wartet auf Zahlung oder Dateien, ohne E-Mail, abgelaufen), gültig bis und zuletzt heruntergeladen – mit Link kopieren, erneut senden und um 30 Tage verlängern; dasselbe steht bei jeder Bestellung.
13. **Ausgabe**: Kassaliste je Gruppe und Kuvert-Zettel drucken. **Kuvert-Zettel**: ein Zettel pro Kind auf einer eigenen A5-Seite (für C5-Kuverts; im Druckdialog A5 wählen), Nachbestellungen stehen auf demselben Zettel mit Gesamtbetrag; wahlweise „A4“ mit zwei Zetteln je Blatt zum Durchschneiden. Bei Bestellungen mit Dateien steht der Download-Link mit QR-Code darauf. Die Kassaliste hat je Gruppe einen Abschnitt **„Gruppenbild (aus der Anmeldung)“** mit Preis und Kästchen zum Abhaken; diese Kinder zählen auch in Fotoliste, Stückliste und allen CSV-Dateien beim Gruppenbild mit (Bestellnummer „Anmeldung“). Bezahlte Bestellungen markieren.
14. **Fristen (automatisch)**: 14 Tage nach dem Bestellschluss geht die Galerie offline, 6 Monate danach werden alle nicht bestellten Fotos gelöscht (einstellbar unter Einstellungen → Fristen; Schritte 6 und 7 der Ablauf-Leiste, „Jetzt löschen“ auch von Hand).
15. **Abschluss**: Nach Ablauf der Download-Links den Kunden löschen (Übersicht → Kunden löschen). Die Ordner im Austausch-Ordner löschst du am Mac.

### Kleine Helfer im Admin

- **Kind in andere Gruppe verschieben** (falsch angemeldet): unter **Kinder & Karten** direkt in der Spalte „Gruppe“ oder beim Kind. Das Kind bekommt das gleichnamige Paket der neuen Gruppe; ist schon bestellt, bleibt die Bestellung unverändert.
- **Eltern-Ansicht ohne Code**: beim Kind **„Eltern-Ansicht öffnen“** (oder ↗ neben dem Code in der Liste). Funktioniert auch, solange die Galerie noch offline ist. Bestellungen dort sind echte Bestellungen (z. B. für telefonische Bestellungen). „Ansicht beenden“ führt zurück in den Admin.
- **PDF**: Jede Druckansicht hat oben neben „Drucken“ den Knopf **„Als PDF“**.
- **Bestellbestätigung**: Nach dem Bestellen bekommen Eltern eine formatierte **HTML-Mail** in ihrer Sprache: Logo, Bestellnummer, Vorschaubilder, Übersicht wie auf der Danke-Seite, Kontaktdaten und Fußzeile mit Datenschutz und Impressum. Eine Kopie (deutsch) geht an die Admin-E-Mail. Bei der Bestellung im Admin: **Bestätigung ansehen** und **erneut senden**. Logo und Kontaktdaten unter **Einstellungen**.
- **Paket ändern**: Beim Kind lässt sich das Paket jederzeit auch nach unten korrigieren; das gilt dann als neue Untergrenze.

### Sprachen im Elternbereich

Anmeldung, Galerie, Warenkorb, Bestellung und Download-Seite gibt es in 29 Sprachen: Deutsch, Englisch, Türkisch, Bosnisch, Kroatisch, Serbisch, Rumänisch, Ungarisch, Polnisch, Slowakisch, Tschechisch, Slowenisch, Bulgarisch, Albanisch, Mazedonisch, Ukrainisch, Russisch, Arabisch, Persisch, Dari, Paschtu, Kurdisch (Kurmanci), Tschetschenisch, Somali, Italienisch, Spanisch, Französisch, Portugiesisch und Griechisch. Arabisch, Persisch, Dari und Paschtu werden von rechts nach links angezeigt.

- Die Sprache richtet sich zuerst nach dem Handy der Eltern und lässt sich oben rechts (🌐) jederzeit umstellen. Die Wahl wird beim Kind gespeichert.
- Mails an Eltern (Anmeldebestätigung, Fotos online, Erinnerung, Bestellbestätigung, Download-Link) gehen in dieser Sprache raus. Deine eigenen Mailtexte unter Automatik gelten für deutschsprachige Eltern, die anderen Sprachen bekommen die mitgelieferte Übersetzung.
- In der Anmeldeliste und beim Kind siehst du die Sprache der Eltern, in deinen Benachrichtigungen steht sie dabei.
- AGB und Datenschutzerklärung bleiben deutsch; in anderen Sprachen steht ein Hinweis, dass die deutsche Fassung verbindlich ist.
- **Eigene Texte automatisch übersetzen:** Unter Einstellungen → „Übersetzungen (Claude-Schnittstelle)“ den API-Schlüssel aus der Claude Console eintragen (console.anthropic.com → API Keys) und „Speichern und testen“. Danach übersetzt der Hintergrunddienst neue Paketnamen und -beschreibungen, Produkte, die Einwilligung, den Fußzeilen-Hinweis und den Zahlungshinweis innerhalb von etwa einer Minute in alle Sprachen. Bei Max-, Ultra- und Team-Abos ist monatliches API-Guthaben dabei (auf claude.ai unter Einstellungen → Abrechnung freischalten). Übertragen werden nur diese Texte, keine Namen von Kindern oder Eltern.
- Unter Einstellungen → „Übersetzungen ansehen und prüfen“ siehst du jeden Text mit allen Sprachen. Was du dort änderst, gilt als geprüft und wird beim Neu-Übersetzen nicht überschrieben. Ohne Schlüssel oder bei einem Fehler sehen Eltern den deutschen Text.
- Die Übersetzungen liegen in `www/lang/<sprache>.php` und lassen sich dort direkt korrigieren. Sie sind maschinell erstellt: bitte von Muttersprachlern gegenlesen lassen, vor allem Tschetschenisch, Somali, Paschtu und Kurdisch.

## 8. Sicherung

- **Ganze VM**: In Proxmox unter *Rechenzentrum → Backup* einen täglichen Job für die PicSelect-VM anlegen (Modus „Snapshot“, Aufbewahrung z. B. 7 täglich, 4 wöchentlich), am besten auf einen Proxmox Backup Server oder ein NAS. Das sichert Datenbank, Fotos und Syncthing-Ordner.
- **Datenbank zusätzlich**: stündlich auf die NAS-Platte nach `/srv/picselect/media/backup/` (48 Stunden stündlich, danach eine pro Tag für 30 Tage, einstellbar mit `BACKUP_KEEP_DAYS` in `.env`), außerdem vor jedem Update. Von Hand: `sudo /opt/picselect/server/backup.sh`. Stand siehst du im Admin unter **System**.
- **Wiederherstellen der Datenbank**: `cd /opt/picselect && sudo docker compose stop web worker`, dann die gewünschte Sicherung entpacken nach `/srv/picselect/data/picselect.sqlite` (Besitzer 33:33), `sudo docker compose start web worker`.
- Einmal eine Wiederherstellung testen, bevor die Saison beginnt.

## 9. Wartung

| Was | Befehl (auf der VM) |
|---|---|
| Zustand auf einen Blick | `sudo /opt/picselect/server/status.sh` |
| Protokoll Hintergrunddienst | `cd /opt/picselect && sudo docker compose logs -f worker` |
| Protokoll Galerie | `sudo docker compose logs -f web` |
| Neustart | `sudo docker compose restart` |
| Update auf neue Version | im Admin unter **System → Aktualisieren** (sichert vorher die Datenbank), neue Versionen ausprobieren siehe unten, oder in der VM: `curl -fsSL https://raw.githubusercontent.com/xploxxxxx/PicSelect/main/install-von-github.sh \| sudo bash -s -- --update` |
| Einstellungen ändern | `sudo nano /opt/picselect/.env`, danach `sudo docker compose up -d` und `sudo systemctl restart picselect-firewall` |
| Debian-Updates | laufen automatisch (unattended-upgrades) |

### Neue Versionen ausprobieren und zurückgehen

Eine neue Version heißt immer nach ihrer Nummer, zum Beispiel **Version 2.2.3**. Was darin geändert wurde, steht in `CHANGELOG.md`; der Admin und die Mac-Skripte zeigen es bei jeder Version an. Eine neue Version kommt zuerst **zum Ausprobieren** auf den Server. Gefällt sie dir, wird sie zur **Hauptversion**, sonst gehst du mit einem Klick zur vorigen Version zurück. Die Skripte liegen im Ordner `PicSelect-Upload` neben `picselect.bundle`:

| Skript | Wofür |
|---|---|
| `1 Neue Version zum Ausprobieren hochladen.command` | Paket zum Ausprobieren auf GitHub (Branch `test`), die Hauptversion bleibt unverändert |
| `2 Ausprobierte Version freigeben.command` | die ausprobierte Version auf GitHub zur Hauptversion machen (Branch `test` → `main`) |
| `3 Direkt als Hauptversion hochladen.command` | ohne Ausprobieren direkt als Hauptversion (Notfall, erstes Hochladen) |

Ablauf, am Beispiel Version 2.2.3:

1. Am Mac **„1 Neue Version zum Ausprobieren hochladen“** starten. Das Fenster zeigt „Neu in Version 2.5.0“.
2. Im Admin unter **System** steht „Version 2.2.3 ausprobieren“ mit der Liste der Änderungen. Klicken. Vorher wird die Datenbank extra gesichert (`vor-umstieg-….sqlite.gz` im Sicherungsordner). Solange Version 2.2.3 zum Ausprobieren läuft, steht im Menü neben System „2.2.3“. Eltern sehen in dieser Zeit Version 2.2.3.
3. **Gefällt sie dir:** am Mac **„2 Ausprobierte Version freigeben“**, danach im Admin **„Version 2.2.3 als Hauptversion übernehmen“**. Die Daten bleiben, wie sie sind.
4. **Gefällt sie dir nicht:** im Admin unter System eine der beiden Möglichkeiten:
   - **„Zurück zu Version 2.2.2, Datenbank zurücksetzen“**: vorige Version und Datenbank wie vor dem Umstieg. Bestellungen und Anmeldungen seit dem Umstieg gehen verloren; die Seite zeigt vorher, wie viele es sind. Der Stand seit dem Umstieg wird trotzdem als `nach-umstieg-….sqlite.gz` aufgehoben. Empfohlen, wenn die neue Version die Datenbank umgebaut hat – das zeigt die Seite an.
   - **„Zurück zu Version 2.2.2, Daten behalten“**: nur das Programm zurück, alle Daten bleiben.

Eine noch neuere Version lässt sich jederzeit darüber ausprobieren; der Stand vor dem ersten Umstieg bleibt für die Rückkehr gemerkt. Neue Versionen am besten nicht während einer laufenden Bestellfrist ausprobieren.

## 10. Fehlerbehebung

| Problem | Lösung |
|---|---|
| Admin zeigt „Hintergrunddienst meldet sich nicht“ | `sudo docker compose ps` und `logs worker` – meist hilft `sudo docker compose up -d` |
| Import startet nicht | Liegt der Ordner unter `/srv/picselect/sync/import/`? Syncthing am Mac fertig („Aktuell“)? Der Server wartet 90 Sekunden nach der letzten Änderung. |
| Karten werden nicht erkannt | Karte größer und schärfer fotografieren (A6 statt A7), kein Gegenlicht; zur Not im Import-Auftrag das Ziel von Hand wählen |
| Falsche Reihenfolge | Kamera-Uhrzeit prüfen; unter Automatik „Reihenfolge: Dateiname“ wählen; Ordner neu einlesen |
| Mails kommen nicht an | Automatik → Testmail; unter „Verschickte Mails“ steht der Fehler. SPF/DKIM der Absenderdomain prüfen. |
| Eltern landen im Spam | Absenderadresse der eigenen Domain mit SPF/DKIM verwenden, kein Freemail-Absender |
| Galerie zeigt http statt https in Links | `KF_BASE_URL` in `.env` prüfen und unter Einstellungen die Galerie-Adresse |
| „Zu viele Fehlversuche“ bei allen Eltern | `KF_TRUSTED_PROXIES` stimmt nicht – dann sieht die App nur die IP des Proxys |
| Fertige Dateien werden nicht übernommen | Dateiname muss dem Import entsprechen (ohne Endung), Ordner `Austausch/Fertig/<Kunden-Ordner>`; „Jetzt prüfen“ unter Bestellungen |

## 11. Datenschutz

- **Datenschutzerklärung und Impressum**: unter Einstellungen eintragen (mit Vorlage). Beide sind in jeder Fußzeile, im Fragebogen und in den Mails verlinkt (`?p=datenschutz`, `?p=impressum`).
- **Zustimmungen**: getrennt für Galerie und Gruppenfoto, dazu der Hinweis, dass die Fotos nicht für Werbung verwendet werden. Kinder ohne Gruppenfoto-Zustimmung stehen in der Shooting-Liste und auf der Karte mit „nicht aufs Gruppenfoto!“.
- **Auskunft**: beim Kind **Auskunft** (alle gespeicherten Daten, auch als PDF zum Weitergeben).
- **Vollständig löschen**: beim Kind, mit Eingabe von „LÖSCHEN“. Kind, Fotos, Dateien, Lieblingsfotos und Mail-Protokoll werden entfernt; Bestellungen bleiben für die Buchhaltung ohne Kind erhalten.
- **Protokoll**: Admin → System → Protokoll zeigt alle Aktionen im Admin (Anmeldung, Fehlversuche, Änderungen, Exporte, PDFs) mit Zeit und IP. Einträge werden nach 365 Tagen gelöscht.

- Die VM enthält Kinderfotos: eigene VM, Firewall, nur Schlüssel-Login, starke Passwörter, regelmäßige Updates.
- Eltern sehen nur Fotos ihres Kindes und das Gruppenfoto (Zugang über den Code der Karte). Vorschaubilder haben ein Wasserzeichen, Metadaten werden entfernt.
- Eine Gesichtserkennung gibt es bewusst nicht.
- Nach Abschluss eines Auftrags den Kunden löschen. Die Proxmox-Sicherungen enthalten die Daten noch bis zum Ablauf ihrer Aufbewahrung.
- AGB und Einwilligungstexte bitte rechtlich prüfen lassen.

## Nur Gruppenfoto und Keine Bestellung (ab 2.8)

- **Nur Gruppenfoto:** Diese Kinder bekommen keine QR-Karte. Beim Freigeben der Galerie zeigt PicSelect die Liste „Gruppenbild-Kinder: war dabei?“ – wer fehlte, abwählen. Für alle anderen wird das Gruppenfoto automatisch bestellt (Preis aus der Anmeldung), die Eltern bekommen eine Mail. Kommt das Gruppenfoto erst nach der Freigabe dazu, legt der Hintergrunddienst die Bestellungen danach an.
- **Keine Bestellung:** keine Karte, zählt nicht im Bestellstand. Will jemand doch bestellen: beim Kind „Karte erstellen“.
- **Bestellstand:** Gezählt werden nur Kinder mit Karte.

## Prüfung der bearbeiteten Bilder (ab 2.8)

Beim Hochladen prüft PicSelect Auflösung (Abzüge: dpi beim Druckformat, Standard mind. 250 dpi; Dateien: mind. 3000 px an der langen Seite) und das eingebettete Farbprofil (Standard: Dateien sRGB, Labor Adobe RGB; je Produkt änderbar unter Vorlagen & Produkte). Hinweise stehen bei Schritt 3 und in der LIESMICH der Labor-Ausgabe. Ordnernamen werden tolerant erkannt (x/×, Groß-/Kleinschreibung, Leerzeichen).

## War nicht da (ab 2.9)

- Beim Freigeben der Galerie steht im gelben Balken die Liste **„War dabei?“**: Kinder mit „nur Gruppenfoto“ sind vorab angehakt, Kinder mit Karte ohne eigene Einzelfotos nicht (vermutlich nicht da). Wer nicht angehakt ist, gilt als **„war nicht da“**.
- Diese Kinder bekommen keine Bestellung und keine Erinnerung und zählen in keiner Statistik. In der Galerie steht ein ehrlicher Hinweis. Die Eltern bekommen einmal die Mail „Dein Kind war am Fototag nicht da …“ (abschaltbar unter Einstellungen → „Kind war nicht da“).
- Beim Kind lässt sich „War nicht da“ auch von Hand setzen oder aufheben. Bekommt das Kind später doch Fotos (Import oder Upload), wird der Vermerk automatisch aufgehoben.
- **Jetzt prüfen** bei Schritt 3 berechnet die Hinweise zu Auflösung und Farbprofil für alle schon hochgeladenen Bilder neu, z. B. nach geänderten Einstellungen.

## Neu in 2.10

- **Gruppenfoto auswählen:** Bei mehreren Gruppenfotos markieren die Eltern ihr Lieblings-Gruppenfoto mit ♥, es ist beim Paket füllen vorgewählt.
- **Lieblingsfotos ändern:** Ein abgewähltes Lieblingsfoto verschwindet aus dem Paket (nur diese Plätze werden leer). Neue Lieblingsfotos lassen sich über einen Hinweis ins Paket tauschen.
- **Datei-Upgrade:** Eine Regel für alle Pakete – volles Paket = Upgrade-Preis, weniger Fotos = Anzahl × Überhang (höchstens Upgrade-Preis), jedes weitere Foto + Überhang. Überhang leer oder 0 = normaler Preis der Datei. Fotos mit „Abzug + Datei“ im Paket zählen überall als „Datei schon dabei“.
- **Abzeichen „Beliebteste Wahl“:** Häkchen beim Paket (Vorlage und Gruppe).
- **Mails:** Alle Eltern-Mails sehen aus wie die Bestellbestätigung. Unter Einstellungen → „Mails an mich“ schaltest du Bestellschluss, Bestellkopie und Anmeldungen einzeln ein oder aus.
- **Widerruf:** In der Galerie-Fußzeile steht „Einwilligung widerrufen“. Du bekommst eine Mail, beim Kind steht der Vermerk. Mit „Vollständig löschen“ beim Kind löschst du die Daten; „Vermerk aufheben“, falls es ein Versehen war. In der Shooting-Liste steht dann „nicht fotografieren“.

## Neu in 2.11

- **Capture One mit Stichwörtern:** „PicSelect Bearbeitung holen“ legt neben jedes kopierte Original eine XMP-Datei mit den Stichwörtern (z. B. „PS 13x18“, „PS 13x18 SW“, „PS Datei-Download“) und der Farbe Rot. Session aus der Vorlage „PicSelect“ anlegen, die Originale hinzufügen, alle Bilder markieren → **Bild → Metadaten laden**. Die intelligenten Alben „PS …“ zeigen dann je Produkt die Fotos. „Auto Sync Sidecar XMP“ bleibt auf „Ohne“ – deine anderen Sessions ändern sich nicht.
- **Zielordner am Mac:** Beim ersten Start wählst du, wohin die Originale kopiert werden (z. B. unter Arbeit). Danach fragt das Skript kurz: „OK“ oder „Anderer Zielordner“.
- **Wasserzeichen:** Einstellungen → Wasserzeichen: Stil A, B oder D, Stärke und Vorschau. Häkchen „Code der Karte im Wasserzeichen“ für ein persönliches Wasserzeichen. Bildschirmfotos lassen sich nicht verhindern – das Wasserzeichen macht sie unbrauchbar.
- **Nachbestell-Fenster:** Einstellungen → Fristen: Tage nach dem Bestellschluss (0 = aus) und Aufschlag (0 € = keiner). Die Galerie zeigt „Nachbestellung noch bis …“. Am Ende des Fensters schreibt der Server die Bearbeitungsliste neu und schickt dir eine Mail; dann bearbeiten und „Nachbestellung erstellen“ – eine Labor-Ausgabe für alle Nachbestellungen. Kunden mit Bestellschluss vor dem Update bleiben geschlossen.
- **Übergabe:** Im Kunden unter Bestellungen → „Übergabe (Handy, QR scannen)“. Am Handy im Admin angemeldet die Seite öffnen, Kamera erlauben, Karte oder Kuvert-Zettel (kleiner QR rechts oben) scannen. Betrag prüfen, „Bezahlt“ tippen – fertige Dateien gehen sofort per Link raus. Ohne Kamera den Code eintippen.
- **Systemzustand:** Die Startseite im Admin zeigt eine Ampel für Sicherung, Speicher, Hintergrunddienst, Austausch-Ordner und Mail; Details unter System.

## Neu in 2.11.1

- **Ohne Syncthing bearbeiten:** Beim Kunden unter Bestellungen → Nach dem Bestellschluss, Schritt 2: **Bearbeitungspaket (ZIP)**. Dann am Mac „PicSelect Bearbeitung holen“ starten – es nimmt das neueste Paket aus dem Download-Ordner. Neben den Originalen liegen die XMP-Dateien, dazu der Ordner „_Fertig zum Hochladen“ mit „Datei-Download“ und je Produkt einem Ordner. Dorthin exportieren und den ganzen Ordner im Admin im Browser hochladen. Ist Syncthing eingerichtet, nimmt das Skript automatisch den Austausch-Ordner.
- **Speichern im Admin:** Die Seite bleibt an der Stelle; die Meldung erscheint unten.
- **Übergabe:** „Bezahlt“ setzt die Bestellung gleich auf „ausgeliefert“. Oben siehst du, wie viele Kuverts schon übergeben sind.
- **Hinweis-Mail Nachbestellung:** Einstellungen → Nachbestellung, Häkchen „Mail an Eltern ohne Bestellung“.
- **Mac-Skript aktuell:** Das Upload-Skript legt „PicSelect Bearbeitung holen“ neben die Skripte, wenn es eine neue Fassung gibt (alte in _alt).

## Neu in 2.11.2 – Capture One vorbereiten

Ablauf je Kunde, wenn du direkt in eine Session aus der Vorlage „PicSelect“ fotografierst:

1. Nach dem Bestellschluss beim Kunden **Bearbeitungspaket (ZIP)** herunterladen (Safari darf es entpacken).
2. Capture One mit der Session öffnen und links den Ordner mit den Aufnahmen (Capture) wählen, sodass alle Bilder zu sehen sind.
3. **„PicSelect Capture One vorbereiten“** starten, Paket und Session bestätigen.
4. Ergebnis: je bestellter Fassung eine Kopie (Variante) mit genau einem Stichwort „PS …“, Farbe Rot, SW-Fassungen schwarz-weiß, Zuschnittrahmen im passenden Seitenverhältnis. Die Alben „PS …“ zeigen nur Kopien, das Original bleibt unverändert. Datei-Download bekommt kein Seitenverhältnis (dein eigener Ausschnitt bleibt).
5. Bearbeiten, Ausschnitt schieben, exportieren: Farbe mit `[Bildname]`, SW mit `[Bildname]_SW` in den Ordner des Produkts.

**Seitenverhältnisse:** In „PicSelect Seitenverhältnisse.txt“ neben den Skripten steht je Format der Name des Seitenverhältnisses in Capture One (genau so geschrieben wie beim Zuschneiden), „(ohne)“ = kein Zuschnitt. Ändern mit TextEdit, gilt beim nächsten Start.

**Nachbestellung:** Skript mit dem neuen Paket noch einmal starten – es ergänzt nur fehlende Fassungen, nichts wird doppelt angelegt.

Ohne eigene Session (Originale woanders) gibt es weiterhin „PicSelect Bearbeitung holen“: kopiert die Originale und legt XMP-Dateien an (Bild → Metadaten laden).

## Neu in 2.11.3

- **Dunkelmodus im Elternbereich:** Steht das Handy oder der Computer der Eltern auf dunkel, erscheint die Galerie dunkel. Oben neben der Sprachwahl schalten die Eltern um: Automatisch → Hell → Dunkel (gemerkt auf diesem Gerät). Nur die Farben ändern sich. Admin, Mails und Ausdrucke bleiben hell.

## Neu in 2.11.5 – Ausgeben aus Capture One

Farbablauf: Rot = zu bearbeiten → Grün = fertig (setzt du) → Blau = ausgegeben.
1. Fertige Varianten auf Grün stellen, links den Ordner mit den Aufnahmen wählen.
2. **„PicSelect ausgeben“** starten: zeigt, was ausgegeben wird, dann „Ausgeben“. Jede Variante geht mit genau dem Rezept zu ihrem Stichwort in die Warteschlange und wird blau.
3. Zuordnung Stichwort → Rezept in „PicSelect Exportrezepte.txt“ neben den Skripten. Speicherort, Unterordner und Dateiname bestimmt das Rezept (z. B. Sitzung Standard Output, Unterordner = Produktname, SW mit `[Bildname]_SW`).
4. Danach die Produktordner im Admin im Browser hochladen.
