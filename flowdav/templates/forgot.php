<section class="card login">
  <h2>Passwort vergessen</h2>
  <?php if ($notice): ?><p class="notice" role="status"><?= e($notice) ?></p><?php endif ?>
  <form method="post" action="<?= url('forgot') ?>" class="stack">
    <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
    <label>Benutzername oder E-Mail-Adresse<input name="login" required maxlength="254" autocapitalize="none" autofocus></label>
    <button class="primary">Link anfordern</button>
  </form>
  <p><a href="<?= url('overview') ?>">Zur Anmeldung</a></p>
</section>
