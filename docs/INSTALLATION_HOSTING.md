# Installation auf Webhosting (z. B. Hostinger)

**Stand 0.1.0:** Einrichtung und erste Anmeldung am 25.12.2026 bei Hostinger erfolgreich (Subdomain, MySQL).
Kalender-Apps, Cron, E-Mail-Versand und Sicherung sind dort noch nicht erprobt. Zuerst mit Testdaten installieren.

### Erprobter Weg bei Hostinger
ZIP in den Ordner der Subdomain (eine Ebene **über** `public_html`) laden und entpacken. Den **Inhalt** von `public/`
(auch `.htaccess`) nach `public_html`; `bin`, `config`, `db`, `src`, `templates`, `vendor` **neben** `public_html`.
Der Hinweis `DO_NOT_UPLOAD_HERE` ist dafür ohne Bedeutung. Datenbank-Server in der Einrichtung: `localhost`.

## 1. Voraussetzungen prüfen
- PHP 8.2 oder neuer mit `pdo_mysql`, `mbstring`, `zlib`; MySQL oder MariaDB.
- HTTPS für die Subdomain. Ohne HTTPS lehnt FlowDAV die Anmeldung ab.
- Der DocumentRoot der Subdomain muss auf den Ordner `public/` zeigen können.
- Zugriff auf die Kommandozeile (SSH) für die Einrichtung.

## 2. Dateien hochladen
ZIP prüfen (`shasum -a 256 -c flowdav-0.1.0.zip.sha256`), **außerhalb** von `public_html` entpacken,
DocumentRoot der Subdomain auf `…/flowdav/public` setzen. Geht das im Tarif nicht, nicht weiter installieren.

## 3. Datenbank und Konfiguration

**Einfacher Weg (ohne Terminal):** Leere Datenbank beim Hoster anlegen und die Adresse der Installation im Browser öffnen. Es erscheint die Einrichtung. Sie verlangt den Schlüssel aus der Datei `config/setup-schluessel.txt` (im Dateimanager des Hosters öffnen). Danach sind die Schritte 3 und 4 erledigt; E-Mail (`mail`) ergänzt du in `config/flowdav.php`. Nur über HTTPS; nach der Einrichtung ist die Seite nicht mehr erreichbar.

**Von Hand:**
Je Mandant eine eigene Datenbank mit eigenem Benutzer anlegen. Dann:

```sh
cp config/flowdav.example.php config/flowdav.php
chmod 600 config/flowdav.php
```
Host, Name und Zugangsdaten eintragen. Die Datei nie weitergeben oder einchecken.

**E-Mail (optional):** Für „Passwort vergessen“ und Einladungen beim Mandanten `url` (feste Adresse dieser Installation)
und `mail` (SMTP-Server, Port, `tls` oder `starttls`, Benutzer, Passwort, Absender) eintragen, siehe Beispieldatei.
Ohne diese Angaben sind beide Funktionen ausgeblendet. Benutzer brauchen eine gültige E-Mail-Adresse.
Danach einmal „Passwort vergessen“ und eine Einladung an die eigene Adresse testen.

## 4. Ersten Administrator anlegen
```sh
php bin/flowdav.php dav.kunde-muster.de setup <benutzer> <email>
```
Das Passwort wird abgefragt (12–72 Zeichen). Weitere Benutzer danach in der Oberfläche.

## 5. Prüfen
| Prüfung | Erwartet |
|---|---|
| `https://…/` | Anmeldeseite, Anmeldung klappt |
| `https://…/.well-known/caldav` | Weiterleitung auf `/dav.php/` |
| Kalender-App mit Server `https://…/dav.php/` | Anmeldung klappt (sonst reicht der Hoster `Authorization` nicht durch) |
| `https://…/config/flowdav.php`, `/src/`, `/db/`, `/.git/` | nicht gefunden bzw. gesperrt |
| App: Termin und Kontakt anlegen, ändern, löschen | erscheint im Browser |

## 6. Sicherung

Administratoren sehen auf der Übersicht, wann zuletzt gesichert wurde (Warnung nach 7 Tagen). Die Sicherung mit Aufbewahrung räumt auch den Papierkorb auf (älter als 30 Tage).
```sh
php bin/flowdav.php dav.kunde-muster.de backup ~/sicherungen/kunde-$(date +%F).fdbackup
```
Zurückspielen mit `restore <datei> [--ersetzen]`. Die Datei enthält **alle Daten und Passwort-Hashes,
unverschlüsselt**, solange kein Schlüssel eingerichtet ist; außerhalb des Webordners aufbewahren.
`config/flowdav.php` getrennt sichern.

**Verschlüsselung:** im Ordner `config/` die Datei `sicherung-schluessel.txt` anlegen, mit genau einer Zeile: ein
zufälliger Schlüssel mit mindestens 16 (besser 32) Zeichen. Den Schlüssel zusätzlich getrennt aufbewahren, etwa im
Passwortprogramm; ohne ihn ist die Sicherung verloren. Die Datei gilt für alle Mandanten dieser Installation und ist in
keiner Sicherung enthalten. Alternativ geht die Umgebungsvariable `FLOWDAV_BACKUP_KEY` (sie hat Vorrang).

Cronjob mit Datum und Aufbewahrung:
```sh
php bin/flowdav.php dav.kunde-muster.de sicherung ~/sicherungen --tage=30
```
Bei einem Fehler endet der Befehl mit Status 1; ob der Hoster dann eine Mail schickt, dort einstellen.

Mit `--mail=adresse` wird die Datei zusätzlich verschickt (nur verschlüsselt, bis 15 MB, über den unter „Organisation“
eingerichteten Versand). Cronjob bei Hostinger (höchstens 255 Zeichen; `--tage=30` ist die Vorgabe):
```sh
/usr/bin/php /home/<konto>/domains/<domain>/bin/flowdav.php <domain> sicherung /home/<konto>/domains/<domain>/sicherungen --mail=<adresse>
```
Wer den Schlüssel bisher mit `env FLOWDAV_BACKUP_KEY=…` in der Zeile hatte: Schlüsseldatei anlegen, dann die Zeile
durch die obige ersetzen.

**Nach einem Update der Dateien** je Mandant einmal: `php bin/flowdav.php <host> aktualisieren`.

## Zeitdienst (Erinnerungen und Abos)

Für E-Mail-Erinnerungen und das Auffrischen abonnierter Kalender alle 5 bis 15 Minuten als Cron ausführen:

```
php /pfad/zu/flowdav/bin/flowdav.php dav.kunde-muster.de zeitdienst
```

Abos brauchen die PHP-Erweiterung `curl`.

## E-Mail und Schlüsseldatei

Den E-Mail-Versand richtet ein Superadmin unter „Organisation“ ein (ein SMTP-Zugang für die ganze Firma). Das Passwort wird verschlüsselt gespeichert; der Schlüssel liegt in `config/flowdav-geheim.key`. Diese Datei **getrennt sichern** – sie steckt nicht in der Datenbank-Sicherung. Fehlt sie, das SMTP-Passwort neu eingeben. Der Ordner `config` muss dafür beschreibbar sein.

Benutzer können unter „Einstellungen“ freiwillig ihr eigenes Postfach auf demselben SMTP-Server verbinden (nur Benutzername und Passwort); Einladungen tragen dann ihre Adresse als Absender.

Daten eines Kontos für den Betreiber exportieren: `php bin/flowdav.php <host> export <benutzer> <datei.zip>` (braucht die PHP-Erweiterung `zip`).

## 7. Bestehendes Baïkal übernehmen
Nur mit einer **Kopie** der Datenbank beginnen.
1. `… backup vorher.fdbackup` (funktioniert auch auf der reinen Baïkal-Datenbank).
2. `… uebernehmen --probelauf`, dann `… uebernehmen`.
3. Die alten Passwörter lassen sich nicht übertragen. Die angezeigten neuen Passwörter sicher weitergeben;
   jeder Benutzer ändert seines unter „Einstellungen“ und trägt es in seinen Apps neu ein.
4. Übernommene Benutzer sind normale Benutzer; Administrator mit `setup` geht dann nicht mehr. Deshalb **vor**
   der Übernahme `setup` mit einem neuen Benutzernamen ausführen.

Die Server-Adresse der Apps ändert sich von `…/dav.php/` nur, wenn sich Domain oder Pfad ändern.
