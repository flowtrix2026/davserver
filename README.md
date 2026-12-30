<p align="center">
  <img src="docs/img/banner.png" alt="FlowDAV: Kalender, Kontakte und Aufgaben auf deinem eigenen Server" width="100%">
</p>

<p align="center">
  <img src="https://img.shields.io/badge/Version-0.6.1-0c6e96" alt="Version 0.6.1">
  <img src="https://img.shields.io/badge/Lizenz-GPL--3.0-0c6e96" alt="Lizenz GPL-3.0">
  <img src="https://img.shields.io/badge/PHP-8.5-0c6e96" alt="PHP 8.5">
  <img src="https://img.shields.io/badge/CalDAV%20%7C%20CardDAV-0c6e96" alt="CalDAV und CardDAV">
</p>

<p align="center">
  <b>Schlanke Groupware zum Selbstbetreiben:</b> Kalender, Kontakte und Aufgaben mit eigener Weboberfläche.<br>
  Aufgebaut auf <a href="https://github.com/sabre-io/Baikal">Baïkal</a> und <a href="https://sabre.io/dav/">sabre/dav</a>.
</p>

<p align="center">
  <a href="#-einblicke">Einblicke</a> ·
  <a href="#-was-flowdav-kann">Funktionen</a> ·
  <a href="#-installation">Installation</a> ·
  <a href="#-dank-und-lizenz">Dank und Lizenz</a>
</p>

> **Frühe Version.** Es gab keine unabhängige Sicherheitsprüfung durch Dritte und keinen Angriffstest.
> Benutzung auf eigene Verantwortung.

## 📸 Einblicke

Alle Bilder zeigen eine Vorführ-Installation mit erfundenen Daten.

### Kalender: Monat, Woche, Tag und Liste
<img src="docs/img/kalender-monat.png" alt="Monatsansicht des Kalenders" width="100%">

<table>
  <tr>
    <td width="50%"><b>Wochenansicht</b><br><img src="docs/img/kalender-woche.png" alt="Wochenansicht mit farbigen Kalendern"></td>
    <td width="50%"><b>Dunkelmodus</b><br><img src="docs/img/dunkel.png" alt="Kalender im Dunkelmodus"></td>
  </tr>
  <tr>
    <td><b>Übersicht</b><br><img src="docs/img/uebersicht.png" alt="Übersicht mit nächsten Terminen und offenen Aufgaben"></td>
    <td><b>Wer hat Zeit?</b><br><img src="docs/img/wer-hat-zeit.png" alt="Belegung mehrerer Personen und gemeinsame freie Zeiten"></td>
  </tr>
  <tr>
    <td><b>Kontakte</b><br><img src="docs/img/kontakte.png" alt="Kontaktliste"></td>
    <td><b>Aufgaben</b><br><img src="docs/img/aufgaben.png" alt="Aufgabenliste mit Fälligkeit und Priorität"></td>
  </tr>
</table>

### Buchungsseite und Handy
<table>
  <tr>
    <td width="66%" valign="top"><b>Buchungslink:</b> Besucher wählen selbst eine freie Zeit, ohne Konto.<br><br><img src="docs/img/buchung.png" alt="Öffentliche Buchungsseite"></td>
    <td width="34%" valign="top"><b>Auf dem Handy</b><br><br><img src="docs/img/mobil.png" alt="Ansicht auf einem schmalen Bildschirm"></td>
  </tr>
</table>

## ✨ Was FlowDAV kann

| | |
|---|---|
| 📅 **Kalender** | Monat, Woche, Tag, Liste; Termine mit der Maus verschieben; Feiertage und Abos; Import und Export (ICS) |
| 👥 **Kontakte** | Adressbücher, Suche, Vorschläge beim Einladen, Geburtstagskalender |
| ✅ **Aufgaben** | Fälligkeit und Priorität |
| 🔄 **Abgleich** | CalDAV und CardDAV für E-Mail-Programme und Smartphones |
| ✉️ **Einladungen** | Versand per E-Mail |
| 🔗 **Buchungslinks** | eigene Überschrift und Betreff, Themen zur Auswahl für Besucher, Link je Eintrag zum Kopieren, Impressum und Datenschutz auf der Buchungsseite |
| 🕐 **Planung** | „Wer hat Zeit?“ und Räume |
| 🏢 **Mandanten** | getrennt je Domain, Benutzer, Rollen, gemeinsame Ordner |
| 🔐 **Anmeldung** | Zwei-Faktor-Anmeldung, App-Passwörter, Sperre nach Fehlversuchen |
| 💾 **Sicherung** | verschlüsselt per Cronjob, auf Wunsch per E-Mail; Papierkorb |

Mit welchen Programmen der Abgleich erprobt ist, ist noch nicht vollständig dokumentiert; bisher unter anderem eM Client.

## 🚀 Installation

**Voraussetzungen:** PHP 8.2 oder neuer (entwickelt mit 8.5), MariaDB/MySQL oder SQLite, ein Webserver mit HTTPS.

Baïkal selbst liegt nicht in diesem Repository.

1. [Baïkal 0.13.1](https://github.com/sabre-io/Baikal/releases/tag/0.13.1) herunterladen und so entpacken, dass der Ordner
   `Baikal-0.13.1/baikal/` neben `flowdav/` liegt.
2. Installationspaket bauen:
   ```bash
   python3 tools/build_release.py
   ```
3. Das Paket liegt unter `dist/`. Weiter mit der [Anleitung für Webhosting](docs/INSTALLATION_HOSTING.md).

**Mehr dazu:** [Sichern und Wiederherstellen](docs/BACKUP_RESTORE.md) ·
[Mandanten und Rechte](docs/MANDANTEN_UND_RECHTE.md) ·
[Datenbank umziehen](docs/DATENBANK_MIGRATION.md)

## 🙏 Dank und Lizenz

FlowDAV gäbe es ohne die Menschen hinter **Baïkal** und **sabre/dav** nicht.
Siehe [Herkunft und Lizenzen](docs/HERKUNFT_UND_LIZENZEN.md).

Copyright (C) 2026 FlowTrix · Lizenz: [GPL-3.0](LICENSE) · ohne jede Gewährleistung
