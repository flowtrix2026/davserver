<h1>Feiertage und Abos</h1>
<form method="post" action="<?= url('extras') ?>" class="card stack">
  <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
  <label>Feiertage im Kalender anzeigen<select name="holidays"><?php foreach ($states as $code => $label): ?><option value="<?= e($code) ?>"<?= $state === $code ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach ?></select></label>
  <label class="check"><input type="checkbox" name="remind"<?= $remind ? ' checked' : '' ?>> Erinnerungen meiner Termine zusätzlich per E-Mail<?= $mail ? '' : ' (E-Mail ist noch nicht eingerichtet)' ?></label>
  <div><button class="primary" name="action" value="prefs">Speichern</button></div>
</form>
<section class="card"><h2>Abonnierte Kalender (nur lesen)</h2>
  <?php foreach ($subs as $s): ?>
  <form method="post" action="<?= url('extras') ?>" class="actions row">
    <input type="hidden" name="csrf" value="<?= e($csrf) ?>"><input type="hidden" name="id" value="<?= (int) $s['id'] ?>">
    <span><strong><?= e($s['name']) ?></strong> <small class="muted"><?= $s['error'] !== '' ? e($s['error']) : 'Stand ' . e((new DateTimeImmutable('@' . $s['fetched']))->setTimezone($zone)->format('d.m. H:i')) ?></small></span>
    <button name="action" value="refresh">Aktualisieren</button><button class="danger" name="action" value="delete">Entfernen</button>
  </form>
  <?php endforeach ?>
  <form method="post" action="<?= url('extras') ?>" class="filters">
    <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
    <label>Name<input name="name" required maxlength="80"></label>
    <label>Adresse (https://… oder webcal://…)<input name="url" required maxlength="500" inputmode="url"></label>
    <button name="action" value="add">Abonnieren</button>
  </form>
  <p class="muted">Abos sind nur in dieser Oberfläche sichtbar, nicht in deinen Kalender-Apps.</p>
</section>
