# FlowDAV

Schlanke, selbst betriebene Groupware für Kalender, Kontakte und Aufgaben (CalDAV/CardDAV) mit eigener Weboberfläche.
Aufgebaut auf [Baïkal](https://github.com/sabre-io/Baikal) und [sabre/dav](https://sabre.io/dav/).

**Stand: 0.1.0, frühe Version.** Es gab keine unabhängige Sicherheitsprüfung durch Dritte und keinen Angriffstest.
Benutzung auf eigene Verantwortung.

## Funktionen
- Kalender, Kontakte und Aufgaben, Synchronisation mit CalDAV-/CardDAV-Programmen
- Getrennte Mandanten je Domain, Benutzer und Rollen, gemeinsame Ordner
- Einladungen per E-Mail, Buchungslinks, „Wer hat Zeit?“, Räume
- Papierkorb, Zwei-Faktor-Anmeldung, App-Passwörter
- Verschlüsselte Sicherung per Cronjob, auf Wunsch per E-Mail

Mit welchen Programmen der Abgleich erprobt ist, ist noch nicht vollständig dokumentiert; bisher unter anderem eM Client.

## Voraussetzungen
PHP (entwickelt mit 8.5) und MariaDB/MySQL oder SQLite, ein Webserver mit HTTPS.

## Installationspaket bauen
Baïkal selbst liegt nicht in diesem Repository.

1. [Baïkal 0.13.1](https://github.com/sabre-io/Baikal/releases/tag/0.13.1) herunterladen und so entpacken, dass der Ordner
   `Baikal-0.13.1/baikal/` neben `flowdav/` liegt.
2. `python3 tools/build_release.py`
3. Das Paket liegt unter `dist/`. Weiter mit [docs/INSTALLATION_HOSTING.md](docs/INSTALLATION_HOSTING.md).

## Dank und Lizenz
FlowDAV gäbe es ohne Baïkal und sabre/dav nicht. Siehe [Herkunft und Lizenzen](docs/HERKUNFT_UND_LIZENZEN.md).
Lizenz: [GPL-3.0](LICENSE).
