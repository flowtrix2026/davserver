<?php $guest = $user['role'] === 'guest'; ?>
<h1>Anleitung</h1>
<p class="muted">Tippe auf ein Thema, um es aufzuklappen.</p>
<details class="card" open><summary>Erste Schritte</summary>
  <ol>
    <li>Unter <a href="<?= url('settings') ?>">Einstellungen</a> dein Passwort ändern.</li>
    <li>Unter <a href="<?= url('devices') ?>">Geräte</a> Telefon und Programme verbinden.</li>
    <li>Wenn du möchtest, unter „Einstellungen“ den zweiten Faktor (2FA) einschalten.</li>
  </ol>
</details>
<details class="card"><summary>Termine</summary>
  <ul>
    <li><strong>Neu:</strong> „Kalender“ → „Neuer Termin“, oder Rechtsklick auf einen Tag.</li>
    <li><strong>Ändern oder löschen:</strong> Termin anklicken.</li>
    <li><strong>Verschieben:</strong> in der Monats- oder Wochenansicht mit der Maus auf einen anderen Tag ziehen. In einen anderen Kalender: Termin öffnen und oben den Kalender wählen.</li>
    <li><strong>Wiederholen:</strong> Art und Abstand wählen, dann entweder ein Enddatum oder eine Anzahl. Ohne beides läuft die Serie weiter.</li>
    <li><strong>Serie:</strong> Klickst du auf einen einzelnen Tag der Serie, änderst du nur diesen. „Ganze Serie bearbeiten“ ändert alle.</li>
    <li><strong>Erinnerungen</strong> meldet deine Kalender-App, nicht diese Webseite.</li>
    <?php if ($mail): ?><li><strong>Einladen:</strong> gespeicherten Termin öffnen, unten Adressen eintragen. Änderst oder löschst du den Termin hier, werden die Eingeladenen benachrichtigt (abwählbar). Änderungen aus Kalender-Apps schickst du beim Termin mit „Änderung an alle senden“.</li><?php endif ?>
    <li><strong>Import und Export:</strong> unten auf der Kalenderseite (ICS-Datei).</li>
  </ul>
</details>
<details class="card"><summary>Kontakte</summary>
  <ul>
    <li><strong>Neu:</strong> „Kontakte“ → „Neuer Kontakt“. Suchen über das Feld oben.</li>
    <li><strong>Geburtstag</strong> eintragen, dann steht er jedes Jahr im Kalender. Ausblenden: im Kalender auf „Geburtstage“ tippen.</li>
    <li><strong>Import:</strong> unten auf der Kontaktseite, als VCF- oder CSV-Datei. Bei CSV braucht die erste Zeile Überschriften wie Vorname, Nachname, Firma, E-Mail, Telefon, Mobil, Straße, PLZ, Ort.</li>
  </ul>
</details>
<details class="card"><summary>Aufgaben</summary>
  <p>„Aufgaben“ → „Neue Aufgabe“. Mit „Erledigt“ abhaken; über „Erledigte anzeigen“ findest du sie wieder.</p>
</details>
<?php if (!$guest): ?>
<details class="card"><summary>Eigene Kalender und Teilen</summary>
  <ul>
    <li>Unter <a href="<?= url('mine') ?>">Meine Kalender</a> legst du Kalender an und wählst Name und Farbe.</li>
    <li><strong>Teilen:</strong> Kollegin oder Kollegen wählen, „darf lesen“ oder „darf schreiben“, „Teilen“. Mit „Entziehen“ nimmst du das Recht zurück.</li>
    <li>Deine Kalender sieht sonst niemand, auch kein Administrator über die Oberfläche.</li>
    <li>Ein gelöschter Kalender liegt 30 Tage im Papierkorb. Seine Freigaben musst du danach neu vergeben.</li>
  </ul>
</details>
<?php endif ?>
<details class="card"><summary>Suche und Papierkorb</summary>
  <ul>
    <li><strong>Suchen:</strong> Feld oben in der Leiste, mindestens zwei Zeichen.</li>
    <?php if (!$guest): ?><li><a href="<?= url('trash') ?>">Papierkorb</a>: Gelöschtes 30 Tage lang wiederherstellen, auch wenn es vom Telefon aus gelöscht wurde. Aus gemeinsamen Ordnern sieht es, wer dort schreiben darf; ganze gemeinsame Ordner holen Administratoren zurück.</li>
    <li>Ein einzelner gelöschter Tag einer Terminserie lässt sich nicht zurückholen.</li><?php endif ?>
  </ul>
</details>
<?php if (!$guest): ?>
<details class="card"><summary>Planen und Buchen</summary>
  <ul>
    <li><a href="<?= url('availability') ?>">Wer hat Zeit?</a>: Tag, Dauer und Personen wählen; unten stehen gemeinsame freie Zeiten. Ein Klick legt den Termin an. Man sieht nur „belegt“, nie den Inhalt.</li>
    <li><a href="<?= url('resources') ?>">Räume</a>: „Buchen“ legt einen Termin im Kalender des Raums oder Fahrzeugs an. Alle Mitglieder dürfen dort auch Buchungen ändern und löschen.</li>
    <li><a href="<?= url('booking') ?>">Buchungslinks</a>: Link erzeugen und an Kunden schicken. Er wird nur einmal angezeigt. Werktags, ohne die eingestellten Feiertage.</li>
  </ul>
</details>
<?php endif ?>
<details class="card"><summary>Feiertage, Abos und Erinnerungen</summary>
  <ul>
    <li>Unter <a href="<?= url('extras') ?>">Feiertage &amp; Abos</a> dein Bundesland wählen.</li>
    <li>Fremde Kalender (Verein, Messe, Müllabfuhr) mit ihrer https- oder webcal-Adresse abonnieren. Sie sind nur hier sichtbar, nicht in deinen Apps.</li>
    <li>Erinnerungen per E-Mail einschalten. Dafür muss der Administrator E-Mail und den Zeitdienst eingerichtet haben.</li>
  </ul>
</details>
<details class="card"><summary>Gemeinsame Ordner</summary>
  <p>Unter <a href="<?= url('folders') ?>">Ordner</a> siehst du die gemeinsamen Kalender, Adressbücher und Aufgabenlisten und was du dort darfst.</p>
</details>
<details class="card"><summary>Passwort, 2FA und Geräte</summary>
  <ul>
    <li><strong>Meine Daten:</strong> unter „Einstellungen“ als ZIP herunterladen.</li>
    <li><strong>Eigenes Postfach:</strong> unter „Einstellungen“ das Passwort deines Postfachs hinterlegen, dann steht deine Adresse als Absender in Einladungen. Freiwillig.</li>
    <li><strong>App-Passwort:</strong> je Gerät eines. Bei Verlust unter „Einstellungen“ nur dieses widerrufen.</li>
    <li><strong>2FA:</strong> Danach fragt die Anmeldung zusätzlich nach dem Code; Programme melden sich nur noch mit App-Passwort an.</li>
    <li><strong>Passwort vergessen:</strong> <?= $mail ? 'auf der Anmeldeseite „Passwort vergessen?“ anklicken. Der Link gilt 30 Minuten.' : 'Bitte deinen Administrator, ein neues zu setzen.' ?></li>
    <li>Nach 10 falschen Anmeldungen 15 Minuten warten.</li>
  </ul>
</details>
<?php if ($isAdmin): ?>
<details class="card"><summary>Für Administratoren</summary>
  <ul>
    <li><a href="<?= url('users') ?>">Benutzer</a>: anlegen, deaktivieren, Passwort setzen. Setzt du ein Passwort neu, werden 2FA und App-Passwörter dieser Person entfernt.</li>
    <li><a href="<?= url('folders') ?>">Ordner</a>: gemeinsame Ordner anlegen und Rechte vergeben (für alle oder einzeln; es gilt das höhere Recht). Gäste können höchstens lesen.</li>
    <li>Öffentlicher Kalender-Link: unter „Ordner“ → „Freigaben“. Wer den Link kennt, sieht Titel, Ort und Zeiten.</li>
    <li><a href="<?= url('security') ?>">Sicherheit</a>: Protokoll der Vorgänge.</li>
    <li><a href="<?= url('organisation') ?>">Organisation</a>: eigenes Logo, Name und Farbe. Superadmins richten dort den E-Mail-Versand ein: ein SMTP-Zugang gilt für alle, Benutzer müssen nichts eintragen.</li>
    <li>Konto löschen: unter „Benutzer“. Eigene Kalender und Kontakte sind dann endgültig weg (nur noch in Sicherungen); Einträge in gemeinsamen Ordnern bleiben.</li>
    <li>Sicherung und Updates richtest du auf dem Server ein (Datei INSTALLATION.md).</li>
  </ul>
</details>
<?php endif ?>
<section class="card" id="danke">
  <h2>Danke</h2>
  <p>FlowDAV gäbe es nicht ohne die Menschen, die das Fundament gebaut und frei zur Verfügung gestellt haben.</p>
  <ul>
    <li><strong><a href="https://sabre.io/baikal/" rel="noopener noreferrer">Baïkal</a></strong>: begonnen von Jérôme Schneider (Net Gusto) und fruux, heute von Freiwilligen weiterentwickelt.</li>
    <li><strong><a href="https://sabre.io/" rel="noopener noreferrer">sabre/dav</a></strong> und die weiteren sabre-Bibliotheken: Evert Pot, Dominik Tobschall, Ivan Enderlin, Markus Staab und alle Mitwirkenden; Copyright unter anderem fruux GmbH.</li>
    <li><strong>Twig</strong>: Fabien Potencier, Armin Ronacher und das Twig-Team. Dazu die Projekte Symfony, PHP-FIG und Composer.</li>
  </ul>
  <p class="muted">FlowDAV ist ein eigenes Projekt von FlowTrix und wird von den Genannten weder betreut noch empfohlen. Die Lizenztexte liegen dem Installationspaket bei.</p>
</section>
