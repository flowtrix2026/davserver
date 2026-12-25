<section class="card login">
  <h2>Neues Passwort</h2>
  <?php if ($token === ''): ?>
    <p class="notice error" role="alert">Der Link ist abgelaufen oder wurde schon benutzt.</p>
    <p><a href="<?= url('forgot') ?>">Neuen Link anfordern</a></p>
  <?php else: ?>
    <?php if ($error): ?><p class="notice error" role="alert"><?= e($error) ?></p><?php endif ?>
    <form method="post" action="<?= url('reset') ?>" class="stack">
      <input type="hidden" name="csrf" value="<?= e($csrf) ?>"><input type="hidden" name="t" value="<?= e($token) ?>">
      <label>Neues Passwort (mindestens 12 Zeichen)<input type="password" name="password" required minlength="12" maxlength="72" autocomplete="new-password"></label>
      <label>Wiederholen<input type="password" name="repeat" required minlength="12" maxlength="72" autocomplete="new-password"></label>
      <button class="primary">Speichern</button>
    </form>
  <?php endif ?>
</section>
