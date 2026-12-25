<div class="heading"><h1><?= e($title) ?></h1><a class="button" href="<?= url('contacts') ?>">Abbrechen</a></div>
<?php if ($problem): ?><p class="notice error" role="alert"><?= e($problem) ?></p><?php endif ?>
<section class="card">
  <form method="post" action="<?= url('contact_edit') ?>" class="stack">
    <input type="hidden" name="csrf" value="<?= e($csrf) ?>"><input type="hidden" name="uri" value="<?= e($uri) ?>"><input type="hidden" name="etag" value="<?= e($etag) ?>">
    <?php if ($uri === ''): ?>
      <label>Adressbuch<select name="book"><?php foreach ($writable as $key => $b): ?><option value="<?= e((string) $key) ?>"<?= $book === (string) $key ? ' selected' : '' ?>><?= e($b['name']) ?></option><?php endforeach ?></select></label>
    <?php else: ?><input type="hidden" name="book" value="<?= e($book) ?>"><?php endif ?>
    <div class="grid">
      <?php foreach (['given' => 'Vorname', 'family' => 'Nachname', 'org' => 'Firma', 'title' => 'Position'] as $name => $label): ?>
        <label><?= $label ?><input name="<?= $name ?>" maxlength="200" value="<?= e($form[$name]) ?>"></label>
      <?php endforeach ?>
    </div>
    <div class="grid">
      <?php foreach (['emails' => ['E-Mail', 'email'], 'phones' => ['Telefon', 'tel']] as $name => [$label, $type]):
          foreach ([...$form[$name], '', ''] as $i => $value): if ($value === '' && $i > count($form[$name]) + 1) { continue; } ?>
        <label><?= $label ?> <?= $i + 1 ?><input type="<?= $type ?>" name="<?= $name ?>[<?= $i ?>]" value="<?= e($value) ?>"></label>
      <?php endforeach; endforeach ?>
    </div>
    <div class="grid">
      <?php foreach (['street' => 'Straße', 'zip' => 'PLZ', 'city' => 'Ort', 'country' => 'Land'] as $name => $label): ?>
        <label><?= $label ?><input name="<?= $name ?>" maxlength="200" value="<?= e($form[$name]) ?>"></label>
      <?php endforeach ?>
    </div>
    <label>Geburtstag<input type="date" name="birthday" value="<?= e($form['birthday']) ?>"></label>
    <label>Notiz<textarea name="note" rows="4" maxlength="5000"><?= e($form['note']) ?></textarea></label>
    <div class="actions"><button class="primary" name="action" value="save">Speichern</button></div>
  </form>
</section>
<?php if ($uri !== ''): ?>
<details class="card">
  <summary>Kontakt löschen</summary>
  <form method="post" action="<?= url('contact_edit') ?>">
    <input type="hidden" name="csrf" value="<?= e($csrf) ?>"><input type="hidden" name="book" value="<?= e($book) ?>"><input type="hidden" name="uri" value="<?= e($uri) ?>"><input type="hidden" name="etag" value="<?= e($etag) ?>">
    <button class="danger" name="action" value="delete">Löschen (in den Papierkorb)</button>
  </form>
</details>
<?php endif ?>
