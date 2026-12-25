# Sicherung und Wiederherstellung

```sh
php bin/flowdav.php <host> backup <datei>
php bin/flowdav.php <host> restore <datei> [--ersetzen]
```
- Je Mandant eine Datei: alle Baïkal- und FlowDAV-Tabellen in einem gemeinsamen Lesestand, gzip, mit Prüfsumme.
- `restore` prüft Prüfsumme und Zeilenzahlen und läuft in einer Transaktion. Ohne `--ersetzen` nur in eine leere Datenbank.
- **Nicht enthalten:** `config/flowdav.php` (getrennt sichern). Die Datei enthält Passwort-Hashes und 2FA-Schlüssel.
- Mit `FLOWDAV_BACKUP_KEY` (ab 16 Zeichen) wird sie verschlüsselt (AES-256-GCM); ohne die Variable nicht.
- `sicherung <ordner> [--tage=30]` legt datierte Dateien an und entfernt ältere desselben Mandanten; Zeitplan über Cron.
- Nicht eingebaut: externes Ziel und eigene Fehlermeldung (Status 1 für Cron).
- Die Datei wird im Arbeitsspeicher aufgebaut; bei sehr großen Beständen kann das PHP-Speicherlimit erreicht werden (nicht gemessen).

**Restore-Probe (empfohlen, vierteljährlich):** eigene Testinstanz mit leerer Datenbank, `restore`, anmelden, Stichproben
in Kalendern und Kontakten. Geprüft bisher: A14 im Testskript (SQLite, MariaDB) und A19c im Pakettest.
