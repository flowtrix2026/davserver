<?php $base = (FlowDAV\Transport::isHttps() ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? $tenant->host); ?>
<h1>Einstellungen</h1>
<section class="card">
  <h2>Konto</h2>
  <dl>
    <dt>Benutzer</dt><dd><?= e($user['username']) ?></dd>
    <dt>E-Mail</dt><dd><?= e($user['email']) ?></dd>
    <dt>Rolle</dt><dd><?= e(FlowDAV\Web\App::ROLES[$user['role']] ?? $user['role']) ?></dd>
  </dl>
</section>
<section class="card">
  <h2>Kalender und Kontakte verbinden</h2>
  <dl>
    <dt>Server-Adresse</dt><dd class="break"><?= e($base . '/dav.php/principals/' . $user['username'] . '/') ?></dd>
    <dt>Benutzer</dt><dd><?= e($user['username']) ?></dd>
  </dl>
</section>
<?php if ($mailbox): ?>
<section class="card">
  <h2>Mein E-Mail-Postfach (freiwillig)</h2>
  <?php if ($mailbox['saved'] && $mailbox['saved']['host'] === $mailbox['server']): ?><p class="notice">Verbunden: Deine Einladungen kommen von <?= e($user['email']) ?>.</p>
  <?php else: ?><p class="muted">Ohne Angabe kommen Einladungen von der Firmenadresse, Antworten gehen trotzdem an dich. Mit deinem Postfach steht <?= e($user['email']) ?> als Absender darin.</p><?php endif ?>
  <form method="post" action="<?= url('mailbox') ?>" class="grid">
    <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
    <label>Benutzername beim Mailanbieter<input name="user" maxlength="190" autocomplete="off" autocapitalize="none" value="<?= e($mailbox['saved']['user'] ?? $user['email']) ?>"></label>
    <label>Passwort deines Postfachs<input type="password" name="password" maxlength="200" autocomplete="new-password"></label>
    <div class="actions"><button class="primary" name="action" value="save">Prüfen und speichern</button><?php if ($mailbox['saved']): ?><button class="danger" name="action" value="remove">Entfernen</button><?php endif ?></div>
  </form>
  <p class="muted">Server: <?= e($mailbox['server']) ?>. Das Passwort wird verschlüsselt gespeichert. Gesendete Einladungen erscheinen je nach Anbieter nicht in deinem Ordner „Gesendet“.</p>
</section>
<?php endif ?>
<section class="card">
  <h2>Meine Daten</h2>
  <p class="muted">Lädt deine eigenen Kalender, Kontakte und Kontodaten als ZIP-Datei herunter.</p>
  <form method="post" action="<?= url('mydata') ?>" class="actions">
    <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
    <label>Dein Passwort<input type="password" name="current" required autocomplete="current-password"></label>
    <button>Daten herunterladen</button>
  </form>
</section>
<section class="card">
  <h2>Passwort ändern</h2>
  <form method="post" action="<?= url('password') ?>" class="grid">
    <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
    <label>Bisheriges Passwort<input type="password" name="current" required autocomplete="current-password"></label>
    <label>Neues Passwort (12 bis 72 Zeichen)<input type="password" name="new" required minlength="12" maxlength="72" autocomplete="new-password"></label>
    <label>Neues Passwort wiederholen<input type="password" name="repeat" required minlength="12" maxlength="72" autocomplete="new-password"></label>
    <label class="check"><input type="checkbox" name="revoke" value="1" checked> Auch alle App-Passwörter widerrufen (Geräte müssen neu verbunden werden)</label>
    <div><button class="primary">Ändern</button></div>
  </form>
</section>
<section class="card">
  <h2>App-Passwörter</h2>
  <p class="muted">Ein eigenes Passwort je Gerät oder Programm, einzeln widerrufbar. Mit 2FA melden sich Apps nur noch damit an.</p>
  <?php if ($newPassword): ?><p class="notice" role="status">Neues App-Passwort, nur jetzt sichtbar: <code class="secret"><?= e($newPassword) ?></code></p><?php endif ?>
  <?php foreach ($apps as $a): ?>
    <form method="post" action="<?= url('apppassword') ?>" class="actions row">
      <input type="hidden" name="csrf" value="<?= e($csrf) ?>"><input type="hidden" name="id" value="<?= e($a['id']) ?>">
      <span><?= e($a['label']) ?> <small>seit <?= e(date('d.m.Y', (int) $a['created'])) ?></small></span><button class="danger" name="action" value="revoke">Widerrufen</button>
    </form>
  <?php endforeach ?>
  <form method="post" action="<?= url('apppassword') ?>" class="grid">
    <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
    <label>Name, z. B. „iPhone“<input name="label" required maxlength="60"></label>
    <label>Dein Passwort<input type="password" name="current" required autocomplete="current-password"></label>
    <div><button name="action" value="create">App-Passwort erzeugen</button></div>
  </form>
</section>
<section class="card">
  <h2>Zweiter Faktor (2FA) für die Web-Anmeldung</h2>
  <form method="post" action="<?= url('twofactor') ?>" class="grid">
    <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
    <?php if ($twofactor): ?>
      <p>2FA ist <strong>aktiv</strong>.</p>
      <label>Dein Passwort<input type="password" name="current" required autocomplete="current-password"></label>
      <div><button class="danger" name="action" value="disable">Ausschalten</button></div>
    <?php else: ?>
      <p>Schlüssel in deiner Authenticator-App eintragen:<br><code class="secret"><?= e(trim(chunk_split($secret, 4, ' '))) ?></code></p>
      <label>6-stelliger Code<input name="code" required inputmode="numeric" maxlength="7"></label>
      <label>Dein Passwort<input type="password" name="current" required autocomplete="current-password"></label>
      <div><button class="primary" name="action" value="enable">Einschalten</button></div>
    <?php endif ?>
  </form>
</section>
