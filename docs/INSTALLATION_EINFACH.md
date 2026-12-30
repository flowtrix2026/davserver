# FlowDAV installieren (einfacher Weg)

Sie brauchen kein Terminal, kein Python und keine zusätzlichen Downloads. Testen Sie zuerst mit Testdaten.

## Was Sie brauchen
- Webhosting mit **PHP 8.2 oder neuer** (pdo_mysql oder pdo_sqlite, mbstring, zlib)
- **HTTPS** (SSL-Zertifikat) für Ihre Adresse
- eine eigene (Sub-)Domain, z. B. kalender.ihre-firma.de
- eine leere MySQL-/MariaDB-Datenbank, oder SQLite (dann ohne Datenbank beim Hoster)

## 1. Vorbereiten
1. Beim Hoster die Subdomain anlegen und SSL einschalten.
2. PHP-Version auf 8.2 oder neuer stellen.
3. Für MySQL: leere Datenbank mit Benutzer anlegen und Name, Benutzer und Passwort notieren.

## 2. Hochladen
1. `flowdav-0.6.1-webhosting.zip` herunterladen.
2. Im Dateimanager in den Ordner der Subdomain laden, **eine Ebene über `public_html`**.
3. Dort entpacken. Danach liegen `public_html`, `config`, `src`, `vendor` und die anderen Ordner nebeneinander.
4. Liegt in `public_html` schon eine Platzhalterseite des Hosters (z. B. `default.php`), diese löschen.

Heißt Ihr Webordner anders als `public_html`, kommt der **Inhalt** von `public_html` aus der ZIP in Ihren Webordner,
alle anderen Ordner eine Ebene darüber.

## 3. Einrichten
1. Ihre Adresse mit `https://` im Browser öffnen. Es erscheint „FlowDAV einrichten“.
2. Die Datei `config/setup-schluessel.txt` im Dateimanager öffnen und den Schlüssel eintragen.
3. Firmenname, Datenbank und den ersten Administrator eintragen (Passwort mindestens 12 Zeichen).
4. „Einrichten“ und danach anmelden.

## 4. Danach
- **E-Mail:** unter „Organisation“ den SMTP-Zugang eintragen und eine Test-Mail senden.
- **Team:** unter „Benutzer“ anlegen, unter „Ordner“ gemeinsame Kalender und Adressbücher.
- **Handy und Programme:** unter „Geräte“ ein App-Passwort erzeugen. Serveradresse: `https://ihre-adresse/dav.php/`.

## 5. Sicherung einrichten (dringend empfohlen)
1. Datei `config/sicherung-schluessel.txt` anlegen, mit einem langen Zufallstext (mindestens 16 Zeichen).
   Bewahren Sie eine Kopie getrennt auf: Ohne ihn lässt sich die Sicherung nicht öffnen.
2. Einen Ordner `sicherungen` **neben** `public_html` anlegen.
3. Beim Hoster einen Cronjob anlegen, Pfade und Domain anpassen:

       /usr/bin/php /home/KONTO/domains/DOMAIN/bin/flowdav.php DOMAIN sicherung /home/KONTO/domains/DOMAIN/sicherungen

## 6. Erinnerungen und Abos (freiwillig)
Zweiter Cronjob, alle 15 Minuten:

    /usr/bin/php /home/KONTO/domains/DOMAIN/bin/flowdav.php DOMAIN zeitdienst

## Aktualisieren
1. Vorher sichern.
2. Die neue ZIP am selben Ort entpacken und Dateien überschreiben. Ihre Konfiguration und Daten sind nicht in der ZIP.
3. Meldet FlowDAV, dass die Datenbank aktualisiert werden muss, einmal per Cronjob oder Terminal ausführen:
   `php bin/flowdav.php DOMAIN aktualisieren`

## Hilfe
support@flowtrix.de, Betreff „FlowDAV“. Bitte keine Passwörter oder Kundendaten mitschicken.

FlowDAV ist eine frühe Version ohne unabhängige Sicherheitsprüfung, ohne Gewährleistung, Lizenz GPL-3.0.
Vielen Dank an die Menschen hinter Baïkal und sabre/dav, die das Fundament gebaut haben.
