<?php use FlowDAV\Web\Library;
$token = '<input type="hidden" name="csrf" value="' . e($csrf) . '">';
$colors = static function (string $current): string {
    $html = '<select name="color" aria-label="Farbe">';
    foreach (Library::PALETTE as $hex => $label) {
        $html .= '<option value="' . $hex . '"' . ($hex === $current ? ' selected' : '') . '>' . $label . '</option>';
    }

    return $html . '</select>';
};
$levels = ['none' => 'nicht geteilt', 'read' => 'darf lesen', 'write' => 'darf schreiben']; ?>
<h1>Meine Kalender und Adressbücher</h1>
<section class="card">
  <h2>Neuer Kalender</h2>
  <form method="post" action="<?= url('mine') ?>" class="grid"><?= $token ?>
    <label>Name<input name="name" required maxlength="80"></label><label>Farbe<?= $colors('') ?></label>
    <div><button class="primary" name="action" value="create">Anlegen</button></div>
  </form>
</section>
<?php foreach ($items as $item): $keys = $token . '<input type="hidden" name="type" value="' . e($item['type']) . '"><input type="hidden" name="id" value="' . (int) $item['id'] . '">'; ?>
<section class="card">
  <h2><?= e($item['name']) ?> <span class="badge"><?= $item['type'] === 'calendar' ? 'Kalender' : 'Adressbuch' ?></span></h2>
  <?php if ($item['type'] === 'calendar'): ?>
  <form method="post" action="<?= url('mine') ?>" class="grid"><?= $keys ?>
    <label>Name<input name="name" required maxlength="80" value="<?= e($item['name']) ?>"></label><label>Farbe<?= $colors($item['hex']) ?></label>
    <div><button name="action" value="save">Speichern</button></div>
  </form>
  <?php endif ?>
  <?php foreach (array_filter($item['shares']) as $who => $level): ?>
  <form method="post" action="<?= url('mine') ?>" class="actions row"><?= $keys ?><input type="hidden" name="grantee" value="<?= e((string) $who) ?>"><input type="hidden" name="level" value="none">
    <span><?= e((string) $who) ?> <small><?= e($levels[$level] ?? $level) ?></small></span><button class="danger" name="action" value="share">Entziehen</button></form>
  <?php endforeach ?>
  <?php if ($colleagues): ?>
  <form method="post" action="<?= url('mine') ?>" class="grid"><?= $keys ?>
    <label>Teilen mit<select name="grantee"><?php foreach ($colleagues as $who): ?><option><?= e($who) ?></option><?php endforeach ?></select></label>
    <label>Recht<select name="level"><option value="read">darf lesen</option><option value="write">darf schreiben</option></select></label>
    <div><button name="action" value="share">Teilen</button></div>
  </form>
  <?php endif ?>
  <?php if ($item['type'] === 'calendar' && $item['uri'] !== 'default'): ?>
  <details><summary>Kalender löschen</summary>
    <form method="post" action="<?= url('mine') ?>" class="grid"><?= $keys ?>
      <label>Zur Bestätigung „<?= e($item['name']) ?>“ eingeben<input name="confirm" required autocomplete="off"></label>
      <div><button class="danger" name="action" value="delete">Mit allen Terminen löschen (30 Tage im Papierkorb)</button></div></form>
  </details>
  <?php endif ?>
</section>
<?php endforeach ?>
