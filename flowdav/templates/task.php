<?php use FlowDAV\Web\TaskForm; $ro = $editable ? '' : ' disabled';
$keys = '<input type="hidden" name="csrf" value="' . e($csrf) . '"><input type="hidden" name="uri" value="' . e($uri) . '"><input type="hidden" name="etag" value="' . e($etag) . '">'; ?>
<div class="heading"><h1><?= e($title) ?></h1><a class="button" href="<?= url('tasks') ?>">Zurück</a></div>
<?php if ($problem): ?><p class="notice error" role="alert"><?= e($problem) ?></p><?php endif ?>
<?php if (!$editable): ?><p class="notice">Nur lesen.</p><?php endif ?>
<section class="card">
  <form method="post" action="<?= url('task') ?>" class="stack"><?= $keys ?>
    <?php if ($uri === ''): ?>
      <label>Liste<select name="cal"><?php foreach ($writable as $l): ?><option value="<?= e($l['key']) ?>"><?= e($l['name']) ?></option><?php endforeach ?></select></label>
    <?php else: ?><input type="hidden" name="cal" value="<?= e($list['key'] ?? '') ?>"><p class="muted">Liste: <?= e($list['name'] ?? '') ?></p><?php endif ?>
    <label>Titel<input name="title" required maxlength="200" value="<?= e($form['title']) ?>"<?= $ro ?>></label>
    <div class="grid">
      <label>Fällig am<input type="date" name="due" value="<?= e($form['due']) ?>"<?= $ro ?>></label>
      <label>Priorität<select name="priority"<?= $ro ?>><?php foreach (TaskForm::PRIORITY as $value => $label): ?><option value="<?= $value ?>"<?= $form['priority'] === $value ? ' selected' : '' ?>><?= $label ?></option><?php endforeach ?></select></label>
    </div>
    <label>Beschreibung<textarea name="description" rows="4" maxlength="5000"<?= $ro ?>><?= e($form['description']) ?></textarea></label>
    <?php if ($editable): ?><div class="actions"><button class="primary" name="action" value="save">Speichern</button></div><?php endif ?>
  </form>
</section>
<?php if ($editable && $uri !== ''): ?>
<details class="card"><summary>Aufgabe löschen</summary>
  <form method="post" action="<?= url('task') ?>"><?= $keys ?><input type="hidden" name="cal" value="<?= e($list['key']) ?>"><button class="danger" name="action" value="delete">Löschen (in den Papierkorb)</button></form>
</details>
<?php endif ?>
