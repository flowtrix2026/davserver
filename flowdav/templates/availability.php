<h1>Wer hat Zeit?</h1>
<p class="muted">Zeigt nur, wann jemand belegt ist, nicht womit. Berücksichtigt die eigenen Kalender jeder Person.</p>
<form method="get" action="/" class="card stack">
  <input type="hidden" name="p" value="availability">
  <div class="filters">
    <label>Tag<input type="date" name="d" value="<?= e($day->format('Y-m-d')) ?>"></label>
    <label>Dauer<select name="len"><?php foreach ([30, 60, 90, 120] as $m): ?><option value="<?= $m ?>"<?= $m === $len ? ' selected' : '' ?>><?= $m ?> Minuten</option><?php endforeach ?></select></label>
    <button class="primary">Anzeigen</button>
  </div>
  <div class="actions"><?php foreach ($members as $name => $label): ?><label class="check"><input type="checkbox" name="who[]" value="<?= e((string) $name) ?>"<?= in_array($name, $chosen, true) ? ' checked' : '' ?>> <?= e($label) ?></label><?php endforeach ?></div>
</form>
<section class="card scroll">
  <h2><?= e(weekday($day) . ', ' . $day->format('d.m.Y')) ?></h2>
  <table class="busy">
    <tr><th></th><?php foreach ($hours as $h): ?><th colspan="2"><?= $h ?></th><?php endforeach ?></tr>
    <?php foreach ($rows as $label => $cells): ?><tr><th><?= e($label) ?></th><?php foreach ($cells as $taken): ?><td<?= $taken ? ' class="taken"><span class="sr">belegt</span>' : '>' ?></td><?php endforeach ?></tr><?php endforeach ?>
  </table>
</section>
<section class="card">
  <h2>Gemeinsam frei (werktags 8 bis 18 Uhr, ab <?= e($day->format('d.m.')) ?>)</h2>
  <?php if (!$slots): ?><p class="muted">In den nächsten 14 Tagen gibt es kein gemeinsames Fenster.</p><?php endif ?>
  <ul class="plain"><?php foreach ($slots as $slot): ?><li><a href="<?= url('event', ['d' => $slot->format('Y-m-d'), 't' => $slot->format('H:i'), 'len' => $len]) ?>"><?= e(weekday($slot) . ', ' . $slot->format('d.m. H:i')) ?> Uhr</a></li><?php endforeach ?></ul>
</section>
