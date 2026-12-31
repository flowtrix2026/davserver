<p align="center">
  <img src="docs/img/banner.png" alt="FlowDAV: Kalender, Kontakte und Aufgaben auf deinem eigenen Server" width="100%">
</p>

<p align="center">
  <img src="https://img.shields.io/badge/Version-0.6.1-0c6e96" alt="Version 0.6.1">
  <img src="https://img.shields.io/badge/Lizenz-GPL--3.0-0c6e96" alt="Lizenz GPL-3.0">
  <img src="https://img.shields.io/badge/PHP-8.2%2B-0c6e96" alt="PHP 8.2 oder neuer">
  <img src="https://img.shields.io/badge/CalDAV%20%7C%20CardDAV-0c6e96" alt="CalDAV und CardDAV">
</p>

<h3 align="center">Eigene Daten, eigener Server: Kalender und Kontakte ohne US-Cloud</h3>

<p align="center">
  <b>FlowDAV ist eine schlanke Groupware zum Selbsthosten aus Deutschland:</b> Kalender, Kontakte und Aufgaben mit deutscher Weboberfläche.<br>
  Aufgebaut auf <a href="https://github.com/sabre-io/Baikal">Baïkal</a> und <a href="https://sabre.io/dav/">sabre/dav</a>.
</p>

<p align="center">
  🇬🇧 <i>Self-hosted calendar, contacts and tasks server (CalDAV/CardDAV) with a German web interface. Your data stays on your own server.</i>
</p>

<p align="center">
  <a href="#-ihre-daten-gehören-ihnen">Eigene Daten</a> ·
  <a href="#-einblicke">Einblicke</a> ·
  <a href="#-was-flowdav-kann">Funktionen</a> ·
  <a href="#-installation">Installation</a> ·
  <a href="#-dank-und-lizenz">Dank und Lizenz</a>
</p>

> **Frühe Version.** Es gab keine unabhängige Sicherheitsprüfung durch Dritte und keinen Angriffstest.
> Benutzung auf eigene Verantwortung: Für Schäden oder Datenverlust übernehmen wir keine Verantwortung, soweit das Gesetz das zulässt.
>
> **Sicherheitsupdates:** Werden Sicherheitslücken bekannt, auch in Baïkal oder sabre/dav, versuchen wir sie zeitnah in einer neuen Version zu schließen.
> Eine Garantie oder Frist gibt es nicht. Updates installieren sich nicht von selbst; neue Versionen stehen unter
> [Releases](https://github.com/flowtrix2026/flowdav/releases).

## 🇪🇺 Ihre Daten gehören Ihnen

Viele Firmen, Vereine und Familien wollen Termine und Adressen nicht mehr bei großen amerikanischen Diensten ablegen. Mit FlowDAV entscheiden Sie selbst, wo sie liegen:

- **Im eigenen Betrieb:** auf einem Server oder kleinen Rechner bei Ihnen, mit PHP und HTTPS.
- **Beim Hoster Ihrer Wahl:** zum Beispiel Webhosting in Deutschland oder einem anderen EU-Land.
- **Ohne Cloud-Konto:** Sie brauchen weder ein Abo noch ein Konto bei uns oder einem Dritten.
- **Ohne Mithören:** Keine Telemetrie und keine Werbung; die Weboberfläche lädt keine Inhalte von fremden Servern. Nach außen verbindet sich FlowDAV für den Mailserver und die Kalender-Abos, die Sie selbst eintragen.
- **Ohne Sackgasse:** offene Standards (CalDAV, CardDAV, ICS, VCF) und freier Quelltext. Ihre Daten können Sie jederzeit mitnehmen.

Wo die Daten am Ende liegen, hängt von Ihrem Server, Ihrem Hoster und Ihrem Mailanbieter ab. Als Betreiber sind Sie selbst für Sicherung, Updates und Datenschutz verantwortlich.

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

| Bereich | Funktionen |
|---|---|
| 🏠 **Übersicht** | Termine der nächsten 14 Tage, offene Aufgaben, gemeinsame Ordner, Stand der letzten Sicherung |
| 📅 **Kalender** | Monat, Woche, Tag, Liste; Farben und Ein-/Ausblenden; Termine mit der Maus verschieben; Rechtsklick für neuen Termin; Filter; Import und Export (ICS) |
| 🔁 **Termine** | Serientermine, einzelne Tage einer Serie ändern, Erinnerungen (Kalender-App oder E-Mail) |
| 🗂️ **Eigene Kalender** | selbst anlegen und mit Kollegen teilen (lesen oder schreiben) |
| 🎉 **Feiertage und Abos** | Feiertage je Bundesland, bis zu 5 abonnierte Kalender (nur lesen, nur in der Weboberfläche) |
| 👥 **Kontakte** | eigene und gemeinsame Adressbücher, Suche, Import aus VCF und CSV, Geburtstage im Kalender |
| ✅ **Aufgaben** | Fälligkeit und Priorität |
| 🔍 **Suche** | Termine, Aufgaben und Kontakte auf einmal |
| 🗑️ **Papierkorb** | 30 Tage lang wiederherstellen |
| ✉️ **Einladungen** | per E-Mail mit Zu- und Absage ohne Konto, Vorschläge aus dem Adressbuch, auf Wunsch eigene Absenderadresse |
| 🔗 **Buchungslinks** | bis zu 5 Links je Person, 15 bis 90 Minuten, Themenauswahl, eigener Betreff, Bestätigung per E-Mail, Impressum und Datenschutz |
| 🕐 **Planung** | „Wer hat Zeit?“ mit gemeinsamen freien Zeiten; Räume, Fahrzeuge und Geräte ohne Doppelbelegung |
| 📁 **Gemeinsame Ordner** | Rechte Lesen, Schreiben, Verwalten; öffentlicher Nur-Lese-Link für Kalender |
| 🏢 **Verwaltung** | mehrere Firmen je Installation (getrennt je Domain), Benutzer und Rollen, eigenes Logo und Farbe, E-Mail-Versand |
| 🔐 **Anmeldung** | Zwei-Faktor-Anmeldung, App-Passwörter, Sperre nach Fehlversuchen, Passwort zurücksetzen per E-Mail |
| 📋 **Protokoll** | Vorgänge für Administratoren nachvollziehbar |
| 💾 **Sicherung** | verschlüsselt per Cronjob, auf Wunsch per E-Mail; eigene Daten als ZIP herunterladen |
| 🔄 **Abgleich** | CalDAV und CardDAV für E-Mail-Programme und Smartphones |
| 📱 **Oberfläche** | hell und dunkel, für Handy angepasst, auf den Startbildschirm legbar, eingebaute Anleitung, keine Inhalte von fremden Servern |

E-Mail-Funktionen brauchen einen SMTP-Zugang; Erinnerungen und das Auffrischen der Abos zusätzlich einen Cronjob.

Mit welchen Programmen der Abgleich erprobt ist, ist noch nicht vollständig dokumentiert; bisher unter anderem eM Client.

## 🧱 Was FlowDAV dazubringt

Das Herzstück, den Abgleich über CalDAV und CardDAV, liefern **[sabre/dav](https://sabre.io/dav/)** (der Baukasten) und **[Baïkal](https://sabre.io/baikal/)** (der fertige Server darauf). Beide sind seit Jahren im Einsatz. FlowDAV baut darauf eine Oberfläche für den Arbeitsalltag.

| Funktion | sabre/dav | Baïkal 0.13.1 | FlowDAV |
|---|---|---|---|
| Wofür gedacht | Bibliothek für Entwickler | schlanker Kalender- und Kontaktserver | Groupware für Firmen |
| Abgleich per CalDAV und CardDAV | ✅ | ✅ | ✅ |
| Einladungen per E-Mail | ✅ | ✅ | ✅ mit Zu- und Absage im Browser |
| Kalender teilen | ✅ Grundlage | über geeignete Programme | ✅ auch im Browser, mit Gruppenrechten |
| Verwaltung im Browser | – | ✅ Benutzer, Kalender, Adressbücher | ✅ mit Rollen |
| Termine, Kontakte, Aufgaben im Browser nutzen | – | – | ✅ |
| Buchungslinks, „Wer hat Zeit?“, Räume | – | – | ✅ |
| Papierkorb und Suche | – | – | ✅ |
| Zwei-Faktor und App-Passwörter | – | – | ✅ |
| Eingebaute verschlüsselte Sicherung | – | – | ✅ |
| Mehrere Firmen getrennt | – | – | ✅ |
| Datenbank | MySQL, SQLite, PostgreSQL | MySQL, SQLite, PostgreSQL | MariaDB/MySQL, SQLite |
| Reife | langjährig | langjährig | frühe Version |

Wer nur abgleichen will, ist mit Baïkal allein gut bedient. FlowDAV ist ein eigenes Projekt und wird von den Machern von Baïkal und sabre/dav weder betreut noch empfohlen.

**Danke** an die Menschen hinter Baïkal und sabre/dav: Ohne ihre Arbeit gäbe es FlowDAV nicht. Wir freuen uns, wenn wir das gemeinsam unterstützen und weiterbringen können.

## 🚀 Installation

**Voraussetzungen:** PHP 8.2 oder neuer (entwickelt mit 8.5), MariaDB/MySQL oder SQLite, ein Webserver mit HTTPS.

**➡️ [ZIP herunterladen](https://github.com/flowtrix2026/flowdav/releases/latest)** (Datei `flowdav-0.6.1-webhosting.zip`). Alles Nötige ist drin.

1. ZIP in den Ordner Ihrer Domain laden, eine Ebene über `public_html`, und entpacken.
2. Adresse im Browser öffnen.
3. Schlüssel aus `config/setup-schluessel.txt` eintragen und das Formular ausfüllen.

📖 **[Ausführliche Installationsanleitung](docs/INSTALLATION_EINFACH.md)**

<details><summary>Für Entwickler: Paket selbst bauen</summary>

[Baïkal 0.13.1](https://github.com/sabre-io/Baikal/releases/tag/0.13.1) so entpacken, dass `Baikal-0.13.1/baikal/` neben `flowdav/` liegt, dann `python3 tools/build_release.py` ausführen.

</details>

**Mehr dazu:** [Sichern und Wiederherstellen](docs/BACKUP_RESTORE.md) ·
[Mandanten und Rechte](docs/MANDANTEN_UND_RECHTE.md) ·
[Datenbank umziehen](docs/DATENBANK_MIGRATION.md)

## 💬 Fragen und Anregungen

Schreiben Sie an [support@flowtrix.de](mailto:support@flowtrix.de?subject=FlowDAV) mit dem Betreff **FlowDAV**. Bitte keine Passwörter oder Kundendaten mitschicken.

## 🙏 Dank und Lizenz

**Vielen, vielen Dank** an die Menschen hinter **Baïkal** und **sabre/dav**: Ihr habt vorgearbeitet, und daraus durften wir FlowDAV machen. Ohne euch gäbe es das nicht.
Siehe [Herkunft und Lizenzen](docs/HERKUNFT_UND_LIZENZEN.md).

Copyright (C) 2026 FlowTrix · Lizenz: [GPL-3.0](LICENSE) · ohne jede Gewährleistung
