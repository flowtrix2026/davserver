<div class="heading"><h1><?= e($contact['name']) ?></h1><div class="actions"><?php if ($canEdit): ?><a class="button on" href="<?= url('contact_edit', ['book' => $contact['book'], 'card' => $contact['uri']]) ?>">Bearbeiten</a><?php endif ?><a class="button" href="<?= url('contacts') ?>">Zurück zur Liste</a></div></div>
<section class="card">
  <dl>
    <dt>Adressbuch</dt><dd><?= e($contact['bookName']) ?></dd>
    <?php if ($contact['org']): ?><dt>Firma</dt><dd><?= e($contact['org']) ?></dd><?php endif ?>
    <?php if ($contact['title']): ?><dt>Position</dt><dd><?= e($contact['title']) ?></dd><?php endif ?>
    <?php foreach ($contact['emails'] as [$type, $value]): ?><dt>E-Mail</dt><dd><?= e($value) ?></dd><?php endforeach ?>
    <?php foreach ($contact['phones'] as [$type, $value]): ?><dt>Telefon</dt><dd><?= e($value) ?></dd><?php endforeach ?>
    <?php if ($contact['address']): ?><dt>Anschrift</dt><dd class="pre"><?= e($contact['address']) ?></dd><?php endif ?>
    <?php if ($contact['note']): ?><dt>Notiz</dt><dd class="pre"><?= e($contact['note']) ?></dd><?php endif ?>
  </dl>
</section>
