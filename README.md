# PicSelect

Online-Galerie und Bestellsystem für Kindergarten- und Schulfotos (QR-Karten, Pakete, Bestell-Assistent, Stücklisten, Download-Links, Preiskalkulation, Update aus dem Admin), mit Syncthing-Anbindung an den Mac.

## Installation auf Proxmox

Am Proxmox-Host als root:

```
bash <(curl -fsSL https://raw.githubusercontent.com/xploxxxxx/PicSelect/main/install-von-github.sh)
```

Vorgaben: Bridge `vmbr1`, IP `10.2.0.10/24`, Gateway `10.2.0.1`. Alles Weitere in [ANLEITUNG.md](ANLEITUNG.md), Prüfpunkte in [PRUEFLISTE.md](PRUEFLISTE.md).

## Update

In der PicSelect-VM:

```
curl -fsSL https://raw.githubusercontent.com/xploxxxxx/PicSelect/main/install-von-github.sh | sudo bash -s -- --update
```
