<?php $canWrite = array_filter($lists, static fn ($l) => $l['writable']); ?>
<div class="heading"><h1>Aufgaben</h1><div class="actions">
  <?php if ($canWrite): ?><a class="button on" href="<?= url('task') ?>">Neue Aufgabe</a><?php endif ?>
  <a class="button" href="<?= url('tasks', ['done' => $showDone ? null : '1']) ?>"><?= $showDone ? 'Erledigte ausblenden' : 'Erledigte anzeigen' ?></a>
</div></div>
<section class="card">
  <?php if (!$tasks): ?><p class="muted">Keine <?= $showDone ? '' : 'offenen ' ?>Aufgaben.</p><?php else: ?>
  <ul class="events"><?php foreach ($tasks as $t): ?>
    <li class="event">
      <?php if ($t['writable'] && !$t['series']): ?>
      <form method="post" action="<?= url('task') ?>">
        <input type="hidden" name="csrf" value="<?= e($csrf) ?>"><input type="hidden" name="cal" value="<?= e($t['cal']) ?>"><input type="hidden" name="uri" value="<?= e($t['uri']) ?>"><input type="hidden" name="etag" value="<?= e($t['etag']) ?>">
        <button name="action" value="<?= $t['done'] ? 'reopen' : 'done' ?>"><?= $t['done'] ? 'Wieder öffnen' : 'Erledigt' ?></button>
      </form>
      <?php endif ?>
      <span class="what"><a href="<?= url('task', ['cal' => $t['cal'], 'uri' => $t['uri']]) ?>"<?= $t['done'] ? ' class="done"' : '' ?>><?= e($t['title']) ?></a>
        <small><span class="dot c<?= (int) $t['color'] ?>"></span><?= e($t['list']) ?><?php if ($t['due']): ?> · <span class="<?= !$t['done'] && $t['due'] < $today ? 'overdue' : '' ?>">fällig <?= e(date('d.m.Y', strtotime($t['due']))) ?></span><?php endif ?><?= $t['priority'] ? ' · Priorität ' . e(FlowDAV\Web\TaskForm::PRIORITY[$t['priority']]) : '' ?></small></span>
    </li>
  <?php endforeach ?></ul>
  <?php endif ?>
</section>
