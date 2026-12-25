<h1>Neuerungen</h1>
<p class="muted">Was sich in FlowDAV geändert hat, das Neueste oben. Stand: Version 0.6.1 (noch in Erprobung).</p>
<section class="card">
  <h2>25.12.2026 – Sicherheit</h2>
  <ul>
    <li><strong>Abos:</strong> jeder abonnierte Kalender steht mit eigener Farbe über dem Kalender und lässt sich ein- und ausblenden.</li>
    <li><strong>Buchungslinks:</strong> jeder neue Link steht dauerhaft bei seinem Eintrag; Impressum und Datenschutzerklärung lassen sich für die Buchungsseite hinterlegen.</li>
    <li><strong>Buchungslinks:</strong> du kannst Themen vorgeben; Besucher wählen beim Buchen eines aus. Es steht im Betreff und im Kalendereintrag.</li>
    <li><strong>Passwort ändern:</strong> mit dem Haken werden alle App-Passwörter widerrufen; „Passwort vergessen“ tut das immer.</li>
    <li><strong>Zweiter Faktor:</strong> Ein- und Ausschalten beendet alle anderen Sitzungen.</li>
    <li><strong>Räume:</strong> auch Verschieben und Kopieren aus einer App kann sie nicht mehr doppelt belegen.</li>
    <?php if ($isAdmin): ?><li><strong>Sicherungsschlüssel:</strong> kann in der Datei <code>config/sicherung-schluessel.txt</code> stehen statt in der Cron-Zeile.</li><?php endif ?>
    <li>Fehlanmeldungen füllen das Protokoll nicht mehr unbegrenzt; gelöschte Namen verschwinden auch aus Freigabe-Einträgen.</li>
  </ul>
</section>
<section class="card">
  <h2>25.12.2026 – Einladen beim Anlegen</h2>
  <ul>
    <?php if ($isAdmin): ?><li><strong>Sicherung per E-Mail:</strong> der nächtliche Sicherungsauftrag kann die verschlüsselte Datei an eine Adresse schicken (siehe INSTALLATION.md, <code>--mail</code>).</li><?php endif ?>
    <li><strong>Sicherheit:</strong> strengere Sperren nach falschen Anmeldungen und 2FA-Codes; die Buchungsgrenze hält auch bei gleichzeitigen Anfragen.</li>
    <li><strong>Buchungslinks:</strong> die Überschrift lässt sich nachträglich ändern, ohne dass sich der Link ändert. Sie steht jetzt auch im Betreff der Bestätigungsmails.</li>
    <li><strong>Gleich mit einladen:</strong> beim neuen Termin Adressen eintragen; sobald du tippst, schlägt FlowDAV Kontakte aus deinem Adressbuch vor.</li>
  </ul>
</section>
<section class="card">
  <h2>25.12.2026 – Deine Daten und eure Firma</h2>
  <ul>
    <li><strong>Eigene Absenderadresse:</strong> wer mag, verbindet unter „Einstellungen“ sein Postfach; Einladungen kommen dann von der eigenen Adresse.</li>
    <li><strong>Meine Daten:</strong> unter „Einstellungen“ eigene Kalender und Kontakte als ZIP herunterladen.</li>
    <?php if ($isAdmin): ?><li><strong>Für Administratoren:</strong> Konten löschen, eigenes Logo, Name und Farbe unter „Organisation“; Superadmins richten dort auch den E-Mail-Versand ein.</li><?php endif ?>
  </ul>
</section>
<section class="card">
  <h2>25.12.2026 – Einladungen, Planen und Buchen</h2>
  <ul>
    <li><strong>Einladungen aus Kalender-Apps</strong> werden jetzt zugestellt, Kollegen bekommen den Termin direkt in den Kalender; Frei/Belegt-Abfrage funktioniert.</li>
    <li><strong>Zu- und Absagen</strong> über einen Link in der E-Mail; der Stand steht beim Termin.</li>
    <li><strong>Wer hat Zeit?</strong> Belegte Zeiten des Teams und gemeinsame freie Fenster.</li>
    <li><strong>Räume und Fahrzeuge</strong> buchen, ohne Doppelbelegung.</li>
    <li><strong>Buchungslinks:</strong> Kunden wählen selbst eine freie Zeit.</li>
    <li><strong>Feiertage</strong> je Bundesland, <strong>fremde Kalender abonnieren</strong> und <strong>Erinnerungen per E-Mail</strong>.</li>
    <?php if ($isAdmin): ?><li><strong>Für Administratoren:</strong> Ersteinrichtung im Browser; für Erinnerungen und Abos den Befehl „zeitdienst“ als Cron einrichten.</li><?php endif ?>
  </ul>
</section>
<section class="card">
  <h2>24.12.2026 – Papierkorb, Suche, Wochenansicht und Handy</h2>
  <ul>
    <li><strong>Papierkorb:</strong> gelöschte Termine, Kontakte, Aufgaben und Kalender 30 Tage lang zurückholen.</li>
    <li><strong>Suche</strong> oben in der Leiste: Termine, Aufgaben und Kontakte auf einmal, auch weit in Vergangenheit und Zukunft.</li>
    <li><strong>Woche und Tag</strong> als Zeitraster; am Computer lassen sich Termine zwischen den Tagen ziehen.</li>
    <li><strong>Geburtstage</strong> aus den Kontakten erscheinen im Kalender; neues Feld beim Kontakt.</li>
    <li><strong>Als App aufs Handy:</strong> eigenes Symbol auf dem Startbildschirm, Anleitung unter „Geräte“.</li>
    <li><strong>Einladungen:</strong> Eingeladene werden beim Termin angezeigt und bei Änderung oder Absage benachrichtigt<?= $mail ? '.' : ' – E-Mail ist in dieser Installation noch nicht eingerichtet.' ?></li>
    <?php if ($isAdmin): ?><li><strong>Für Administratoren:</strong> die Übersicht zeigt, wann zuletzt gesichert wurde.</li><?php endif ?>
  </ul>
</section>
<section class="card">
  <h2>24.12.2026 – Kalender, Teilen und E-Mail</h2>
  <ul>
    <li><strong>Wiederholungen</strong> mit Abstand (z. B. alle 2 Wochen), Enddatum oder Anzahl.</li>
    <li><strong>Termine verschieben:</strong> in einen anderen Kalender oder in der Monatsansicht mit der Maus auf einen anderen Tag.</li>
    <li><strong>Meine Kalender:</strong> eigene Kalender mit Farbe anlegen und mit Kollegen teilen, auch dein Adressbuch.</li>
    <li><strong>Geräte:</strong> App-Passwort erzeugen und Anleitungen zum Verbinden.</li>
    <li><strong>Kontakte</strong> lassen sich auch aus CSV-Dateien (Excel, Outlook) importieren.</li>
    <li><strong>„Passwort vergessen“ und Einladungen</strong> per E-Mail<?= $mail ? '.' : ' – in dieser Installation noch nicht eingerichtet.' ?></li>
  </ul>
</section>
<section class="card">
  <h2>24.12.2026 – Neues Aussehen und mehr Sicherheit</h2>
  <ul>
    <li>Gestaltung im FlowTrix-Stil, helles und dunkles Design.</li>
    <li>Einzelne Termine einer Serie ändern oder löschen, Erinnerungen.</li>
    <li>Zweiter Faktor (2FA) und App-Passwörter.</li>
    <li>Öffentlicher Nur-Lese-Link für gemeinsame Kalender, verschlüsselte Sicherung.</li>
  </ul>
</section>
