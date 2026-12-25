<h1>Geräte einrichten</h1>
<?php if (!$https): ?><p class="notice error">Diese Seite läuft ohne HTTPS. Telefone und viele Programme verbinden sich so nicht.</p><?php endif ?>
<section class="card">
  <h2>1. App-Passwort erzeugen</h2>
  <p class="muted">Je Gerät ein eigenes. Verlierst du das Gerät, widerrufst du nur dieses unter „Einstellungen“.</p>
  <?php if ($newPassword): ?><p class="notice" role="status">Nur jetzt sichtbar: <code class="secret"><?= e($newPassword) ?></code></p><?php endif ?>
  <form method="post" action="<?= url('apppassword') ?>" class="grid">
    <input type="hidden" name="csrf" value="<?= e($csrf) ?>"><input type="hidden" name="back" value="devices">
    <label>Gerätename<input name="label" required maxlength="60" placeholder="z. B. iPhone"></label>
    <label>Dein Passwort<input type="password" name="current" required autocomplete="current-password"></label>
    <div><button class="primary" name="action" value="create">Erzeugen</button></div>
  </form>
</section>
<section class="card">
  <h2>2. Gerät verbinden</h2>
  <dl>
    <dt>Server</dt><dd><?= e($host) ?></dd>
    <dt>Benutzer</dt><dd><?= e($user['username']) ?></dd>
    <dt>Adresse</dt><dd><?= e($server . '/dav.php/principals/' . $user['username'] . '/') ?></dd>
    <dt>Passwort</dt><dd>das App-Passwort von oben</dd>
  </dl>
</section>
<section class="card">
  <h2>FlowDAV als App aufs Handy</h2>
  <p><strong>iPhone:</strong> diese Seite in Safari öffnen → Teilen → „Zum Home-Bildschirm“.<br><strong>Android:</strong> in Chrome öffnen → Menü → „App installieren“ oder „Zum Startbildschirm hinzufügen“.</p>
  <p class="muted">Ohne Internetverbindung funktioniert die App nicht; Termine offline zeigt dir die Kalender-App deines Telefons.</p>
</section>
<section class="card">
  <h2>Anleitungen</h2>
  <details><summary>iPhone und iPad</summary><p>Einstellungen → Apps → Kalender → Kalender-Accounts → Account hinzufügen → Andere → CalDAV-Account. Server, Benutzer, App-Passwort eintragen. Für Kontakte dasselbe unter Apps → Kontakte als CardDAV-Account.</p></details>
  <details><summary>Mac</summary><p>Systemeinstellungen → Internetaccounts → Account hinzufügen → Anderen Account → CalDAV bzw. CardDAV, Accounttyp „Erweitert“, Serverpfad <code>/dav.php/principals/<?= e($user['username']) ?>/</code>.</p></details>
  <details><summary>Android (DAVx⁵)</summary><p>DAVx⁵ installieren → Konto hinzufügen → Mit URL und Benutzername anmelden → Adresse, Benutzer, App-Passwort. Danach Kalender und Adressbücher auswählen.</p></details>
  <details><summary>eM Client</summary><p>Konto hinzufügen → CalDAV bzw. CardDAV → als Adresse <code><?= e($server) ?>/dav.php/</code>.</p></details>
  <details><summary>Thunderbird</summary><p>Kalender → Neuer Kalender → Im Netzwerk → Adresse und Benutzer. Adressbuch → Neues Adressbuch → CardDAV-Adressbuch.</p></details>
  <p class="muted">Die Bezeichnungen der Menüs können je nach Version abweichen; mit echten Geräten ist diese Anleitung noch nicht geprüft.</p>
</section>
