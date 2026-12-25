<section class="card">
  <h1><?= e($form['title']) ?></h1>
  <p><?= e((new DateTimeImmutable($form['start_date']))->format('d.m.Y') . ($form['allday'] ? ' (ganztägig)' : ', ' . $form['start_time'] . ' Uhr')) ?><?= $form['location'] !== '' ? ' · ' . e($form['location']) : '' ?></p>
  <?php if ($answer !== ''): ?><p class="notice" role="status">Deine Antwort: <?= ['yes' => 'Ich komme.', 'maybe' => 'Vielleicht.', 'no' => 'Ich komme nicht.'][$answer] ?></p><?php endif ?>
  <form method="post" action="<?= url('rsvp') ?>" class="actions">
    <input type="hidden" name="csrf" value="<?= e($csrf) ?>"><input type="hidden" name="t" value="<?= e($token) ?>">
    <button class="primary" name="answer" value="yes">Zusagen</button><button name="answer" value="maybe">Vielleicht</button><button class="danger" name="answer" value="no">Absagen</button>
  </form>
</section>
