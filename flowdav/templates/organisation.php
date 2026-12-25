<h1>Organisation</h1>
<section class="card">
  <dl>
    <dt>Name</dt><dd><?= e($brand['name']) ?></dd>
    <dt>Domain</dt><dd><?= e($tenant->host) ?></dd>
    <dt>Benutzer</dt><dd><?= (int) $active ?> aktiv von <?= (int) $total ?></dd>
  </dl>
  <p class="muted">Domains werden in der Serverkonfiguration angelegt, nicht hier.</p>
</section>
<section class="card">
  <h2>Aussehen</h2>
  <form method="post" action="<?= url('organisation') ?>" enctype="multipart/form-data" class="stack">
    <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
    <label>Firmenname in der Oberfläche<input name="name" maxlength="60" value="<?= e($name) ?>" placeholder="<?= e($tenant->name) ?>"></label>
    <label class="check"><input type="checkbox" name="owncolor"<?= $customColor ? ' checked' : '' ?>> Eigene Farbe verwenden</label>
    <label>Farbe<input type="color" name="color" value="<?= e($color) ?>"></label>
    <label>Logo (PNG, JPEG oder WebP, bis 200 KB)<input type="file" name="logo" accept="image/png,image/jpeg,image/webp"></label>
    <?php if ($brand['logo']): ?><label class="check"><input type="checkbox" name="nologo"> Logo entfernen</label><?php endif ?>
    <div><button class="primary" name="action" value="brand">Speichern</button></div>
  </form>
</section>
<?php if ($user['role'] === 'superadmin'): ?>
<section class="card">
  <h2>E-Mail-Versand</h2>
  <?php if ($fromFile): ?><p class="notice">Zurzeit gilt die Einstellung aus der Konfigurationsdatei. Was du hier speicherst, hat Vorrang.</p><?php endif ?>
  <?php if ($keyMissing): ?><p class="notice error" role="alert">Das gespeicherte Passwort lässt sich nicht lesen (Schlüsseldatei fehlt). Bitte neu eingeben.</p><?php endif ?>
  <p class="muted">Die Zugangsdaten bekommst du von deinem Mailanbieter. Das Passwort wird verschlüsselt gespeichert und nie wieder angezeigt.</p>
  <form method="post" action="<?= url('organisation') ?>" class="stack">
    <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
    <div class="filters">
      <label>SMTP-Server<input name="host" required maxlength="190" value="<?= e($smtp['host'] ?? '') ?>" autocapitalize="none"></label>
      <label>Port<input type="number" name="port" required value="<?= (int) ($smtp['port'] ?? 465) ?>"></label>
      <label>Verschlüsselung<select name="security"><?php foreach (['tls' => 'SSL/TLS', 'starttls' => 'STARTTLS'] as $k => $label): ?><option value="<?= $k ?>"<?= ($smtp['security'] ?? 'tls') === $k ? ' selected' : '' ?>><?= $label ?></option><?php endforeach ?></select></label>
    </div>
    <label>Benutzername<input name="user" maxlength="190" value="<?= e($smtp['user'] ?? '') ?>" autocomplete="off" autocapitalize="none"></label>
    <label>Passwort<?= ($smtp['password'] ?? '') !== '' ? ' (leer lassen = unverändert)' : '' ?><input type="password" name="password" maxlength="200" autocomplete="new-password"></label>
    <label>Absender-Adresse<input type="email" name="from" required maxlength="254" value="<?= e($smtp['from'] ?? '') ?>"></label>
    <label>Adresse dieser Installation (für Links in E-Mails)<input name="url" required maxlength="200" value="<?= e($smtp['url'] ?? 'https://' . $tenant->host) ?>"></label>
    <label>Dein FlowDAV-Passwort zur Bestätigung<input type="password" name="current" required autocomplete="current-password"></label>
    <div class="actions"><button class="primary" name="action" value="mail">Speichern</button><?php if ($smtp): ?><button class="danger" name="action" value="mailoff" formnovalidate>Entfernen</button><?php endif ?></div>
  </form>
  <?php if ($mail): ?><form method="post" action="<?= url('organisation') ?>"><input type="hidden" name="csrf" value="<?= e($csrf) ?>"><button name="action" value="mailtest">Test-Mail an mich senden</button></form><?php endif ?>
</section>
<?php endif ?>
