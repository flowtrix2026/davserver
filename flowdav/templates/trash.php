<h1>Papierkorb</h1>
<p class="muted">Gelöschtes bleibt <?= (int) $days ?> Tage erhalten und lässt sich zurückholen.</p>
<section class="card">
  <?php if (!$items): ?><p class="muted">Der Papierkorb ist leer.</p><?php else: ?>
  <ul class="plain"><?php foreach ($items as $key => $item): ?>
    <li class="event">
      <span class="what"><?= e($item['title']) ?>
        <small><?= $item['whole'] ? ($item['type'] === 'calendar' ? 'Ganzer Kalender' : 'Ganzes Adressbuch') . ' · ' . count($item['ids']) . ' Einträge' : e($item['collection']) ?>
          · gelöscht am <?= e((new DateTimeImmutable('@' . $item['ts']))->setTimezone($zone)->format('d.m.Y H:i')) ?> von <?= e($item['actor']) ?></small></span>
      <span class="spacer"></span>
      <form method="post" action="<?= url('trash') ?>" class="actions">
        <input type="hidden" name="csrf" value="<?= e($csrf) ?>"><input type="hidden" name="key" value="<?= e((string) $key) ?>">
        <button name="action" value="restore">Wiederherstellen</button><button class="danger" name="action" value="discard">Endgültig löschen</button>
      </form>
    </li>
  <?php endforeach ?></ul>
  <?php endif ?>
</section>
