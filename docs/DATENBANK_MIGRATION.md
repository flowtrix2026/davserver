# Datenbank und Übernahme aus Baïkal

FlowDAV nutzt das unveränderte Baïkal-Schema (0.13.1) und ergänzt nur `fd_users`, `fd_acl`, `fd_audit`,
`fd_login_fail` sowie den Principal `principals/_domain`. Bestehende Tabellen werden nicht geändert.

Ablauf und Befehle: `INSTALLATION_HOSTING.md`, Abschnitt 7. Rückweg: `restore vorher.fdbackup --ersetzen`; die leeren
`fd_`-Tabellen bleiben stehen und stören Baïkal nicht.

Geprüft mit einer Kopie der SQLite-Testdaten aus Phase 1 (2 Benutzer). **Nicht geprüft:** MySQL-Baïkal im Bestand,
große Datenmengen, andere Baïkal-Versionen, Rückbetrieb mit laufendem Baïkal.
