<?php use FlowDAV\Web\App; ?>
<h1>Öffentliche Ordner</h1>
<p class="muted">Nur innerhalb von <?= e($tenant->name) ?> und nur nach Anmeldung sichtbar.</p>
<section class="card scroll">
  <?php if (!$folders): ?><p class="muted">Keine gemeinsamen Ordner.</p><?php else: ?>
  <table>
    <thead><tr><th>Name</th><th>Art</th><th>Dein Zugriff</th><th><span class="sr">Aktion</span></th></tr></thead>
    <tbody><?php foreach ($folders as $f): ?>
      <tr><td><?= e($f['name']) ?></td><td><?= e($f['kind']) ?></td><td><?= e(App::LEVEL_NAMES[$f['level']]) ?></td>
      <td><?php if ($f['manage']): ?><a class="button" href="<?= url('folder', ['type' => $f['type'], 'id' => $f['id']]) ?>">Freigaben</a><?php endif ?></td></tr>
    <?php endforeach ?></tbody>
  </table>
  <?php endif ?>
</section>
<?php if ($isAdmin): ?>
<section class="card">
  <h2>Ordner anlegen</h2>
  <form method="post" action="<?= url('folder') ?>" class="grid">
    <input type="hidden" name="csrf" value="<?= e($csrf) ?>"><input type="hidden" name="action" value="create">
    <label>Name<input name="name" required maxlength="80"></label>
    <label>Art<select name="kind"><option value="calendar">Kalender</option><option value="addressbook">Adressbuch</option><option value="tasks">Aufgabenliste</option></select></label>
    <div><button class="primary">Anlegen</button></div>
  </form>
</section>
<?php endif ?>
