<h1>Übersicht</h1>
<?php if ($isAdmin): ?>
  <p class="notice<?= $backupOld ? ' error' : ' muted' ?>"<?= $backupOld ? ' role="alert"' : '' ?>>
    <?= $backup ? 'Letzte Sicherung: ' . e((new DateTimeImmutable('@' . $backup))->setTimezone($zone)->format('d.m.Y H:i')) : 'Es ist noch keine Sicherung bekannt.' ?>
    <?= $backupOld ? ($backup ? ' Älter als 7 Tage – bitte den Sicherungs-Auftrag prüfen.' : ' Bitte die Sicherung einrichten (Datei INSTALLATION.md).') : '' ?></p>
<?php endif ?>
<div class="columns">
  <section class="card">
    <h2>Nächste 14 Tage</h2>
    <?php if (!$events): ?><p class="muted">Keine anstehenden Termine.</p><?php else: ?>
      <ul class="events"><?php foreach ($events as $event) { echo eventRow($event); } ?></ul>
    <?php endif ?>
    <p><a href="<?= url('calendar') ?>">Zum Kalender</a></p>
  </section>
  <section class="card">
    <h2>Offene Aufgaben</h2>
    <?php if (!$tasks): ?><p class="muted">Keine offenen Aufgaben.</p><?php else: ?>
      <ul class="plain"><?php foreach ($tasks as $t): ?>
        <li><a href="<?= url('task', ['cal' => $t['cal'], 'uri' => $t['uri']]) ?>"><?= e($t['title']) ?></a> <small><?= e($t['due'] ? 'fällig ' . date('d.m.Y', strtotime($t['due'])) : '') ?></small></li>
      <?php endforeach ?></ul>
    <?php endif ?>
    <p><a href="<?= url('tasks') ?>">Zu den Aufgaben</a></p>
  </section>
  <section class="card">
    <h2>Gemeinsame Ordner</h2>
    <?php if (!$shared): ?><p class="muted">Für dich ist nichts freigegeben.</p><?php else: ?>
      <ul class="plain"><?php foreach ($shared as [$kind, $name, $target]): ?>
        <li><a href="<?= url($target) ?>"><?= e($name) ?></a> <span class="badge"><?= e($kind) ?></span></li>
      <?php endforeach ?></ul>
    <?php endif ?>
  </section>
</div>
