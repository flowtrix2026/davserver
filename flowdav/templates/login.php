<div class="hero">
<div>
  <h1>Termine und Kontakte, klar organisiert.</h1>
  <p class="muted">Kalender, Adressbücher und Aufgaben für dein Team – auf deinem eigenen Server, mit deinen gewohnten Apps.</p>
</div>
<section class="card login">
  <h2>Anmelden</h2>
  <p class="muted"><?= e($brand['name']) ?> · <?= e($tenant->host) ?></p>
  <?php if ($error): ?><p class="notice error" role="alert"><?= e($error) ?></p><?php endif ?>
  <form method="post" action="<?= url('login') ?>" class="stack">
    <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
    <label>Benutzer<input name="username" required autocomplete="username" autocapitalize="none" autofocus></label>
    <label>Passwort<input type="password" name="password" required autocomplete="current-password"></label>
    <label>Code aus der Authenticator-App (nur bei 2FA)<input name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="7"></label>
    <button class="primary">Anmelden</button>
  </form>
  <?php if ($mail): ?><p><a href="<?= url('forgot') ?>">Passwort vergessen?</a></p><?php endif ?>
</section>
</div>
