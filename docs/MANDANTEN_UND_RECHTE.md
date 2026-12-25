# Mandanten und Rechte

- Ein Mandant = ein Hostname = eine eigene Datenbank. Zuordnung nur über die Liste in `config/flowdav.php`.
- Rollen: `superadmin`, `domainadmin` (beide nur **innerhalb** ihres Mandanten), `user`, `guest` (höchstens lesen).
  Eine mandantenübergreifende Verwaltung gibt es nicht.
- Persönliche Kalender und Adressbücher gehören dem Benutzer und sind nicht teilbar.
- Gemeinsame Ordner: je Ordner `lesen`, `schreiben` oder `verwalten`, für „alle Mitglieder“ oder einzelne Benutzer.
  Es gilt das höhere Recht. Keine Vererbung.
- Verwalten: Freigaben ändern. Anlegen, Umbenennen, Löschen nur durch Administratoren.
- Administratoren sehen alle gemeinsamen Ordner in der Verwaltung, brauchen für den Inhalt aber eine Freigabe
  (die sie sich selbst geben können).
- App-Passwörter: je Gerät, einzeln widerrufbar, nur für DAV. Mit aktivem 2FA gilt für DAV ausschließlich ein App-Passwort.
  Setzt ein Administrator ein Passwort neu, werden 2FA und App-Passwörter des Benutzers entfernt. Ein selbst geändertes
  Passwort lässt App-Passwörter bestehen.
- 2FA (TOTP) gilt für die Web-Anmeldung; der Schlüssel liegt im Klartext in der Datenbank.
- Öffentlicher Kalender-Link: nur gemeinsame Kalender, nur durch Administratoren, standardmäßig aus, nur Titel, Ort, Zeiten.

## Persönliche Freigaben (ab 24.12.2026)

Eigene Kalender und Adressbücher kann nur ihre Eigentümerin bzw. ihr Eigentümer teilen: an einzelne Personen
desselben Mandanten, mit „lesen“ oder „schreiben“. Gäste lesen höchstens und teilen nichts. Administratoren
haben über diesen Weg keinen Zugriff. Wird die Sammlung gelöscht, verfallen die Freigaben.
