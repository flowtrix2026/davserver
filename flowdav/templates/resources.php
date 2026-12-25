<h1>Räume und Fahrzeuge</h1>
<p class="muted">Buchen heißt: einen Termin im Kalender der Ressource anlegen – hier oder in der Kalender-App. Überschneidungen werden abgelehnt.</p>
<?php if (!$items): ?><section class="card"><p class="muted">Noch nichts angelegt.</p></section><?php endif ?>
<?php foreach ($items as $item): ?>
<section class="card">
  <h2><?= e($item['name']) ?> <span class="badge"><?= e($kinds[$item['kind']] ?? $item['kind']) ?></span></h2>
  <?php if (!$item['busy']): ?><p class="muted">In den nächsten 7 Tagen frei.</p><?php else: ?>
  <ul class="plain"><?php foreach ($item['busy'] as [$a, $b]): ?><li><?= e(weekday($a) . ', ' . $a->format('d.m. H:i') . ' – ' . $b->format($a->format('Y-m-d') === $b->format('Y-m-d') ? 'H:i' : 'd.m. H:i')) ?> belegt</li><?php endforeach ?></ul>
  <?php endif ?>
  <?php if ($item['writable']): ?><p><a class="button" href="<?= url('event', ['to' => $item['key']]) ?>">Buchen</a></p><?php endif ?>
</section>
<?php endforeach ?>
<?php if ($isAdmin): ?>
<section class="card">
  <h2>Neue Ressource</h2>
  <form method="post" action="<?= url('resources') ?>" class="filters">
    <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
    <label>Name<input name="name" required maxlength="80"></label>
    <label>Art<select name="kind"><?php foreach ($kinds as $k => $label): ?><option value="<?= e($k) ?>"><?= e($label) ?></option><?php endforeach ?></select></label>
    <button class="primary">Anlegen</button>
  </form>
  <p class="muted">Löschen kannst du sie unter „Ordner“.</p>
</section>
<?php endif ?>
