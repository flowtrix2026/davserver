<?php use FlowDAV\Web\App;
$select = static function (string $current): string {
    $html = '<select name="level" aria-label="Recht">';
    foreach (App::LEVEL_NAMES as $value => $label) {
        $html .= '<option value="' . $value . '"' . ($value === $current ? ' selected' : '') . '>' . e($label) . '</option>';
    }

    return $html . '</select>';
};
$hidden = '<input type="hidden" name="csrf" value="' . e($csrf) . '"><input type="hidden" name="type" value="' . e($folder['type']) . '"><input type="hidden" name="id" value="' . (int) $folder['id'] . '">';
?>
<div class="heading"><h1><?= e($folder['name']) ?></h1><a class="button" href="<?= url('folders') ?>">Zurück</a></div>
<p class="muted"><?= e($folder['kind']) ?> · Wer hat Zugriff?</p>
<section class="card">
  <h2>Alle Mitglieder (ohne Gäste)</h2>
  <form method="post" action="<?= url('folder') ?>" class="actions"><?= $hidden ?><input type="hidden" name="action" value="share"><input type="hidden" name="grantee" value="*"><?= $select($access['everyone']) ?><button>Speichern</button></form>
</section>
<section class="card scroll">
  <h2>Einzelne Benutzer</h2>
  <table>
    <thead><tr><th>Benutzer</th><th>Wirksam</th><th>Direkt vergeben</th></tr></thead>
    <tbody><?php foreach ($access['users'] as $u): ?>
      <tr><td><?= e($u['username']) ?><?= $u['role'] === 'guest' ? ' <span class="badge">Gast</span>' : '' ?><?= (int) $u['active'] ? '' : ' <span class="badge off">deaktiviert</span>' ?></td>
      <td><?= e(App::LEVEL_NAMES[$u['effective']]) ?></td>
      <td><form method="post" action="<?= url('folder') ?>" class="actions"><?= $hidden ?><input type="hidden" name="action" value="share"><input type="hidden" name="grantee" value="<?= e($u['username']) ?>"><?= $select($u['direct']) ?><button>Speichern</button></form></td></tr>
    <?php endforeach ?></tbody>
  </table>
  <p class="muted">Es gilt das höhere Recht aus „alle Mitglieder“ und direkter Vergabe. Gäste können höchstens lesen.</p>
</section>
<?php if ($isAdmin && $folder['kind'] === 'Kalender'): ?>
<section class="card">
  <h2>Öffentlicher Kalender-Link (ohne Anmeldung)</h2>
  <p class="muted">Standardmäßig aus. Wer den Link kennt, liest Titel, Ort und Zeiten – keine Beschreibungen und Teilnehmer. Private Termine erscheinen als „Belegt“.</p>
  <?php if ($feedUrl): ?><p class="notice" role="status">Nur jetzt sichtbar: <code class="secret"><?= e($feedUrl) ?></code></p><?php endif ?>
  <form method="post" action="<?= url('folder') ?>" class="actions"><?= $hidden ?>
    <button name="action" value="feed"><?= $feed ? 'Neuen Link erzeugen' : 'Link erzeugen' ?></button>
    <?php if ($feed): ?><button class="danger" name="action" value="feed_off">Link abschalten</button><?php endif ?>
  </form>
</section>
<?php endif ?>
<?php if ($isAdmin): ?>
<details class="card"><summary>Umbenennen oder löschen</summary>
  <form method="post" action="<?= url('folder') ?>" class="grid"><?= $hidden ?><input type="hidden" name="action" value="rename">
    <label>Neuer Name<input name="name" required maxlength="80" value="<?= e($folder['name']) ?>"></label><div><button>Umbenennen</button></div></form>
  <p>Löschen entfernt den Ordner <strong>mit allen Einträgen</strong>. Er bleibt 30 Tage im Papierkorb; Freigaben gehen verloren.</p>
  <form method="post" action="<?= url('folder') ?>" class="grid"><?= $hidden ?><input type="hidden" name="action" value="delete">
    <label>Zur Bestätigung „<?= e($folder['name']) ?>“ eingeben<input name="confirm" required autocomplete="off"></label><div><button class="danger">Löschen</button></div></form>
</details>
<?php endif ?>
