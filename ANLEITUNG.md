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
     Labor/                                    Labor/         ← fertiger Labor-Auftrag
                                           Galerie + Admin (Apache/PHP, Port 8080)
 Eltern (Handy) ── https ──► nginx-Proxy ──►    Hintergrunddienst (Import, Mails, Labor, Downloads)
                                                 Datenbank, Vorschaubilder, fertige Dateien
```

In der VM laufen drei Docker-Container:

| Container | Aufgabe |
|---|---|
| `web` | Galerie für Eltern, Admin-Bereich, Downloads |
| `worker` | Hintergrunddienst: Import mit QR-Erkennung, Mails, Bestellschluss, Fertig-Ordner, Labor, Download-Links |
| `syncthing` | Ordnerabgleich mit dem Mac |

Daten liegen in der VM unter `/srv/picselect/` (`data` = Datenbank und Bilder, `sync` = Syncthing-Ordner, `backup` = tägliche Datenbanksicherung). Die App liegt unter `/opt/picselect/`.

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
4. **Vorlagen & Produkte**: Paket-Vorlagen (werden in neue Gruppen kopiert) und Einzelprodukte mit Preisen. Für den Überhang und „Noch ein Abzug“ werden die Produkte mit den Laborcodes `13x18`, `digital` und `13x18, digital` angeboten. Der Laborcode ist auch der Ordnername im Labor-Ordner.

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
- Skalierung: lange Kante **2500 px** (der Server braucht nur Vorschauen; spart Upload)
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

1. **Kunde anlegen** (Kunden → Neuen Kunden anlegen): Name, Art, Fototag, Bestellschluss.
2. **Gruppen & Pakete**: Gruppen anlegen, Pakete werden aus der Vorlage (oder einer anderen Gruppe) kopiert. Preise oder Inhalte je Gruppe anpassen.
3. **Anmeldung durch die Eltern**: Reiter Anmeldung → Anmeldung öffnen, Anmeldeschluss setzen, **Elternzettel zum Mitgeben (A5)** drucken. Jedes Kind nimmt einen Zettel mit nach Hause. Die Eltern scannen den QR-Code und melden ihr Kind selbst an: Name, Gruppe, Paket, AGB und Einwilligung. Wer eine E-Mail angibt, bekommt eine Bestätigung und später automatisch Bescheid, sobald die Fotos online sind. Der Aushang (A4) ist für die Garderobe.
4. **Abgleich mit dem Kindergarten**: In der Übersicht unter **Anmeldestand** je Gruppe die Anzahl der Kinder laut Kindergarten eintragen. Der Balken zeigt, wie viele schon angemeldet sind (grün = vollständig), auch in der Kundenliste. **Abgleichsliste drucken** gibt je Gruppe eine Seite mit allen angemeldeten Kindern, einer Spalte zum Abhaken und leeren Zeilen für fehlende Kinder. Die Gruppenleitung trägt dort ein, wer noch fehlt; diese Eltern bekommen noch einmal den Zettel.
5. **QR-Karten je Kind**: Reiter QR-Karten → **Shooting-Liste mit QR-Karten je Kind**. Dort gibt es oben die Karten aller angemeldeten Kinder, je Gruppe und in jeder Zeile die Karte für ein einzelnes Kind, jeweils in A7 (8 pro Blatt), A6 (4 pro Blatt) oder **A4 (eine große Karte pro Blatt)**. Dazu **Gruppen- und Pause-Karten**. Kinder, die nicht angemeldet sind, bekommen am Fototag eine Karte ohne Namen (QR-Karten → je Paket erzeugen); die Eltern tragen sich dann beim ersten Scannen ein.
6. **Fototag**: Jedem Kind seine Karte geben (Karte mit Namen aus der Shooting-Liste oder Karte ohne Namen). **Erst die Karte fotografieren, dann das Kind.** Vor dem Gruppenfoto die Gruppenkarte. Gruppenbild-Kinder bekommen nur ihre Karte. Nach der Pause-Karte wird nichts zugeordnet (Testbilder, Geschwisterfotos). Kamera-Uhrzeit vorher prüfen, bei zwei Kameras abgleichen.
7. **Export**: In Capture One alle Bilder des Tages mit „PicSelect Import“ exportieren. Syncthing lädt sie hoch. Ist der Ordner 90 Sekunden unverändert, sucht der Server die Karten und ordnet zu. Ohne Unklarheiten gehen die Fotos automatisch online, sonst steht unter **Import** eine Prüfliste mit Hinweisen (unbekannte Karte, Gruppenbild-Kind trotzdem fotografiert, viele Bilder vor der ersten Karte). Dort Ziel ändern und freigeben.
8. **Eltern** scannen die Karte, tragen sich bei Karten ohne Namen ein (Name, E-Mail, AGB), markieren Lieblingsfotos, füllen das Paket, entscheiden über den Überhang und bestellen. Erinnerungen vor dem Bestellschluss gehen automatisch an alle mit E-Mail, die noch nicht bestellt haben.
9. **Bestellschluss**: Der Server schreibt die Liste der bestellten Fotos nach `Austausch/Bearbeitung/<Kunde>/` und schickt dir eine Mail.
10. **Bearbeiten**: Am Mac „PicSelect Bearbeitung holen“ starten, Kunden wählen, Aufnahme-Ordner wählen. Die bestellten Originale landen nach Gruppe und Kind sortiert in `~/Pictures/PicSelect Bearbeitung/<Kunde>/`. Bearbeiten und mit „PicSelect Fertig“ exportieren.
11. **Automatisch danach**: Der Server übernimmt die fertigen Dateien, legt `Austausch/Labor/<Kunde>/` an (je Format ein Ordner, Dateiname `Bestellnr_MengeX_Datei.jpg`, dazu `labor.csv` und `LIESMICH.txt` mit Stückzahlen) und verschickt die Download-Links für bestellte Dateien. Den Stand siehst du beim Kunden unter **Bestellungen → Nach dem Bestellschluss**, dort lassen sich alle Schritte auch von Hand auslösen.
12. **Ausgabe**: Kassaliste je Gruppe und Kuvert-Zettel drucken (auf dem Zettel steht bei Bestellungen mit Dateien der Download-Link mit QR-Code). Bezahlte Bestellungen markieren.
13. **Abschluss**: Nach Ablauf der Download-Links den Kunden löschen (Übersicht → Kunden löschen). Die Ordner im Austausch-Ordner löschst du am Mac.

### Sprachen im Elternbereich

Anmeldung, Galerie, Warenkorb, Bestellung und Download-Seite gibt es in 29 Sprachen: Deutsch, Englisch, Türkisch, Bosnisch, Kroatisch, Serbisch, Rumänisch, Ungarisch, Polnisch, Slowakisch, Tschechisch, Slowenisch, Bulgarisch, Albanisch, Mazedonisch, Ukrainisch, Russisch, Arabisch, Persisch, Dari, Paschtu, Kurdisch (Kurmanci), Tschetschenisch, Somali, Italienisch, Spanisch, Französisch, Portugiesisch und Griechisch. Arabisch, Persisch, Dari und Paschtu werden von rechts nach links angezeigt.

- Die Sprache richtet sich zuerst nach dem Handy der Eltern und lässt sich oben rechts (🌐) jederzeit umstellen. Die Wahl wird beim Kind gespeichert.
- Mails an Eltern (Anmeldebestätigung, Fotos online, Erinnerung, Bestellbestätigung, Download-Link) gehen in dieser Sprache raus. Deine eigenen Mailtexte unter Automatik gelten für deutschsprachige Eltern, die anderen Sprachen bekommen die mitgelieferte Übersetzung.
- In der Anmeldeliste und beim Kind siehst du die Sprache der Eltern, in deinen Benachrichtigungen steht sie dabei.
- AGB, Einwilligung, Datenschutz und eigene Paketnamen bleiben so, wie du sie eingibst (deutsch). In anderen Sprachen steht ein Hinweis, dass die deutsche Fassung verbindlich ist. Die Standardnamen der Pakete und Produkte werden übersetzt, solange du sie nicht änderst.
- Die Übersetzungen liegen in `www/lang/<sprache>.php` und lassen sich dort direkt korrigieren. Sie sind maschinell erstellt: bitte von Muttersprachlern gegenlesen lassen, vor allem Tschetschenisch, Somali, Paschtu und Kurdisch.

## 8. Sicherung

- **Ganze VM**: In Proxmox unter *Rechenzentrum → Backup* einen täglichen Job für die PicSelect-VM anlegen (Modus „Snapshot“, Aufbewahrung z. B. 7 täglich, 4 wöchentlich), am besten auf einen Proxmox Backup Server oder ein NAS. Das sichert Datenbank, Fotos und Syncthing-Ordner.
- **Datenbank zusätzlich**: täglich um 03:15 in `/srv/picselect/backup/` (14 Tage). Von Hand: `sudo /opt/picselect/server/backup.sh`.
- **Wiederherstellen der Datenbank**: `cd /opt/picselect && sudo docker compose stop web worker`, dann die gewünschte Sicherung entpacken nach `/srv/picselect/data/picselect.sqlite` (Besitzer 33:33), `sudo docker compose start web worker`.
- Einmal eine Wiederherstellung testen, bevor die Saison beginnt.

## 9. Wartung

| Was | Befehl (auf der VM) |
|---|---|
| Zustand auf einen Blick | `sudo /opt/picselect/server/status.sh` |
| Protokoll Hintergrunddienst | `cd /opt/picselect && sudo docker compose logs -f worker` |
| Protokoll Galerie | `sudo docker compose logs -f web` |
| Neustart | `sudo docker compose restart` |
| Update auf neue Version | in der VM: `curl -fsSL https://raw.githubusercontent.com/xploxxxxx/PicSelect/main/install-von-github.sh \| sudo bash -s -- --update` |
| Einstellungen ändern | `sudo nano /opt/picselect/.env`, danach `sudo docker compose up -d` und `sudo systemctl restart picselect-firewall` |
| Debian-Updates | laufen automatisch (unattended-upgrades) |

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

- Die VM enthält Kinderfotos: eigene VM, Firewall, nur Schlüssel-Login, starke Passwörter, regelmäßige Updates.
- Eltern sehen nur Fotos ihres Kindes und das Gruppenfoto (Zugang über den Code der Karte). Vorschaubilder haben ein Wasserzeichen, Metadaten werden entfernt.
- Eine Gesichtserkennung gibt es bewusst nicht.
- Nach Abschluss eines Auftrags den Kunden löschen. Die Proxmox-Sicherungen enthalten die Daten noch bis zum Ablauf ihrer Aufbewahrung.
- AGB und Einwilligungstexte bitte rechtlich prüfen lassen.
