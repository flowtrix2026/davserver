<?php $canWrite = array_filter($books, static fn ($b) => $b['writable']); ?>
<div class="heading"><h1>Kontakte</h1><?php if ($canWrite): ?><a class="button on" href="<?= url('contact_edit', ['book' => $book]) ?>">Neuer Kontakt</a><?php endif ?></div>
<form method="get" action="/" class="filters">
  <input type="hidden" name="p" value="contacts">
  <label>Suche<input type="search" name="q" value="<?= e($search) ?>" placeholder="Name, E-Mail, Telefon"></label>
  <label>Adressbuch<select name="book">
    <option value="">Alle</option>
    <?php foreach ($books as $key => $b): ?><option value="<?= e((string) $key) ?>"<?= $book === (string) $key ? ' selected' : '' ?>><?= e($b['name']) ?><?= $b['shared'] ? ' (gemeinsam)' : '' ?></option><?php endforeach ?>
  </select></label>
  <button class="primary">Anzeigen</button>
</form>
<section class="card">
  <?php if (!$contacts): ?><p class="muted">Keine Kontakte gefunden.</p><?php else: ?>
  <ul class="people"><?php foreach ($contacts as $c): ?>
    <li><a href="<?= url('contacts', ['book' => $c['book'], 'card' => $c['uri']]) ?>">
      <span class="avatar" aria-hidden="true"><?= e(mb_strtoupper(mb_substr($c['name'], 0, 1))) ?></span>
      <span class="what"><?= e($c['name']) ?><small><?= e(implode(' · ', array_filter([$c['org'], $c['emails'][0][1] ?? '', $c['phones'][0][1] ?? '']))) ?></small></span>
      <span class="badge"><?= e($c['bookName']) ?></span>
    </a></li>
  <?php endforeach ?></ul>
  <?php endif ?>
  <p class="muted"><?= (int) $total ?> Kontakt<?= $total === 1 ? '' : 'e' ?><?php if ($pages > 1): ?> · Seite <?= (int) $current ?> von <?= (int) $pages ?>
    <?php if ($current > 1): ?> <a href="<?= url('contacts', ['book' => $book, 'q' => $search, 'page' => $current - 1]) ?>">zurück</a><?php endif ?>
    <?php if ($current < $pages): ?> <a href="<?= url('contacts', ['book' => $book, 'q' => $search, 'page' => $current + 1]) ?>">weiter</a><?php endif ?>
  <?php endif ?></p>
</section>
<details class="card">
  <summary>Import (VCF, CSV) und Export (VCF)</summary>
  <ul class="plain"><?php foreach ($books as $key => $b): ?><li><a href="<?= url('export', ['book' => (string) $key]) ?>">„<?= e($b['name']) ?>“ exportieren</a></li><?php endforeach ?></ul>
  <?php if ($canWrite): ?>
  <form method="post" action="<?= url('import') ?>" enctype="multipart/form-data" class="grid">
    <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
    <label>Ziel<select name="book"><?php foreach ($canWrite as $key => $b): ?><option value="<?= e((string) $key) ?>"><?= e($b['name']) ?></option><?php endforeach ?></select></label>
    <label>VCF- oder CSV-Datei<input type="file" name="file" accept=".vcf,.csv,text/vcard,text/csv" required></label>
    <div><button>Importieren</button></div>
  </form>
  <?php endif ?>
</details>
