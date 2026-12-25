<h1>Suche</h1>
<form method="get" action="/" class="filters">
  <input type="hidden" name="p" value="search">
  <label>Termine, Aufgaben, Kontakte<input type="search" name="q" value="<?= e($q) ?>" required minlength="2" maxlength="80" autofocus></label>
  <button class="primary">Suchen</button>
</form>
<?php if (mb_strlen($q) < 2): ?><p class="muted">Bitte mindestens zwei Zeichen eingeben.</p><?php else: ?>
<section class="card">
  <h2>Termine (<?= count($events) ?>)</h2>
  <ul class="events"><?php foreach ($events as $ev): ?>
    <li class="event"><span class="dot c<?= (int) $ev['color'] ?>"></span>
      <span class="when"><?= e(weekday($ev['start']) . ', ' . $ev['start']->format('d.m.Y') . ($ev['allDay'] ? '' : ' ' . $ev['start']->format('H:i'))) ?></span>
      <span class="what"><a href="<?= url('event', ['cal' => $ev['cal'], 'uri' => $ev['uri']]) ?>"><?= e($ev['title']) ?></a><small><?= e(implode(' · ', array_filter([$ev['series'] ? 'Serie ab diesem Tag' : '', $ev['calendar'], $ev['location']]))) ?></small></span></li>
  <?php endforeach ?></ul>
</section>
<section class="card">
  <h2>Aufgaben (<?= count($tasks) ?>)</h2>
  <ul class="plain"><?php foreach ($tasks as $t): ?><li><a href="<?= url('task', ['cal' => $t['cal'], 'uri' => $t['uri']]) ?>"><?= e($t['title']) ?></a> <small><?= e($t['list']) ?><?= $t['done'] ? ' · erledigt' : '' ?></small></li><?php endforeach ?></ul>
</section>
<section class="card">
  <h2>Kontakte (<?= count($contacts) ?>)</h2>
  <ul class="plain"><?php foreach ($contacts as $c): ?><li><a href="<?= url('contacts', ['book' => $c['book'], 'card' => $c['uri']]) ?>"><?= e($c['name']) ?></a> <small><?= e(implode(' · ', array_filter([$c['org'], $c['bookName']]))) ?></small></li><?php endforeach ?></ul>
</section>
<p class="muted">Je Art höchstens <?= (int) $limit ?> Treffer.</p>
<?php endif ?>
