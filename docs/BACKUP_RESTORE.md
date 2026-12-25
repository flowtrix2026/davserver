# Sicherung und Wiederherstellung

```sh
php bin/flowdav.php <host> backup <datei>
php bin/flowdav.php <host> restore <datei> [--ersetzen]
```
- Je Mandant eine Datei: alle Baïkal- und FlowDAV-Tabellen in einem gemeinsamen Lesestand, gzip, mit Prüfsumme.
- `restore` prüft Prüfsumme und Zeilenzahlen und läuft in einer Transaktion. Ohne `--ersetzen` nur in eine leere Datenbank.
- **Nicht enthalten:** `config/flowdav.php` (getrennt sichern). Die Datei enthält Passwort-Hashes und 2FA-Schlüssel.
- Verschlüsselt (AES-256-GCM) wird sie mit einem Schlüssel ab 16 Zeichen aus `config/sicherung-schluessel.txt` oder
  `FLOWDAV_BACKUP_KEY` (hat Vorrang); ohne Schlüssel nicht. Auch `restore` liest beide.
- `sicherung <ordner> [--tage=30]` legt datierte Dateien an und entfernt ältere desselben Mandanten; Zeitplan über Cron.
- Nicht eingebaut: externes Ziel und eigene Fehlermeldung (Status 1 für Cron).
- Die Datei wird im Arbeitsspeicher aufgebaut; bei sehr großen Beständen kann das PHP-Speicherlimit erreicht werden (nicht gemessen).

**Restore-Probe (empfohlen, vierteljährlich):** eigene Testinstanz mit leerer Datenbank, `restore`, anmelden, Stichproben
in Kalendern und Kontakten. Geprüft bisher: A14 im Testskript (SQLite, MariaDB) und A19c im Pakettest.
