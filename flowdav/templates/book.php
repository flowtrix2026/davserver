<section class="card">
  <h1><?= e($link['title']) ?></h1>
  <p class="muted">bei <?= e($owner) ?> · <?= (int) $link['duration'] ?> Minuten</p>
  <?php if ($done): ?><p class="notice" role="status">Gebucht: <?= e($done) ?>. Vielen Dank.</p>
  <?php else: ?>
    <?php if ($error): ?><p class="notice error" role="alert"><?= e($error) ?></p><?php endif ?>
    <?php if (!$slots): ?><p>Zurzeit ist nichts frei.</p><?php else: ?>
    <form method="post" action="<?= url('book') ?>" class="stack">
      <input type="hidden" name="csrf" value="<?= e($csrf) ?>"><input type="hidden" name="t" value="<?= e($token) ?>">
      <?php if ($topics): ?><label>Worum geht es?<select name="topic" required><option value="">Bitte wählen</option><?php foreach ($topics as $o): ?><option value="<?= e($o) ?>"<?= $o === $topic ? ' selected' : '' ?>><?= e($o) ?></option><?php endforeach ?></select></label><?php endif ?>
      <label>Zeit<select name="slot" required><?php foreach ($slots as $s): ?><option value="<?= $s->getTimestamp() ?>"><?= e(weekday($s) . ', ' . $s->format('d.m. H:i')) ?> Uhr</option><?php endforeach ?></select></label>
      <label>Name<input name="name" required maxlength="80" value="<?= e($name) ?>"></label>
      <label>E-Mail<input type="email" name="email" required maxlength="254" value="<?= e($email) ?>"></label>
      <label>Nachricht (freiwillig)<textarea name="note" maxlength="500"><?= e($note) ?></textarea></label>
      <p class="muted">Name, E-Mail und Nachricht werden im Kalender von <?= e($owner) ?> gespeichert.</p>
      <div><button class="primary">Verbindlich buchen</button></div>
    </form>
    <?php endif ?>
  <?php endif ?>
</section>
<?php if ($legal['imp'] !== '' || $legal['dse'] !== ''): ?>
<section class="card">
  <?php foreach (['imp' => 'Impressum', 'dse' => 'Datenschutzerklärung'] as $key => $label): if ($legal[$key] === '') { continue; } ?>
    <?php if (preg_match('#^https://\S+$#D', $legal[$key])): ?><p><a href="<?= e($legal[$key]) ?>" target="_blank" rel="noopener noreferrer"><?= $label ?></a></p>
    <?php else: ?><details><summary><?= $label ?></summary><p><?= nl2br(e($legal[$key])) ?></p></details><?php endif ?>
  <?php endforeach ?>
</section>
<?php endif ?>
