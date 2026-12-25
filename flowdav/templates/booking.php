<h1>Buchungslinks</h1>
<p class="muted">Wer den Link kennt, sieht deine freien Zeiten (werktags) und kann eine buchen. Titel deiner Termine sieht niemand.</p>
<?php if ($newLink): ?><section class="card"><h2>Dein neuer Link</h2><p><code><?= e($newLink) ?></code></p><p class="muted">Er wird nur jetzt angezeigt. Bitte kopieren.</p></section><?php endif ?>
<?php foreach ($links as $l): ?>
<section class="card"><h2><?= e($l['title']) ?></h2>
  <p class="muted"><?= (int) $l['duration'] ?> Minuten · <?= (int) $l['hfrom'] ?> bis <?= (int) $l['hto'] ?> Uhr · <?= (int) $l['days'] ?> Tage im Voraus</p>
  <form method="post" action="<?= url('booking') ?>" class="stack">
    <input type="hidden" name="csrf" value="<?= e($csrf) ?>"><input type="hidden" name="id" value="<?= (int) $l['id'] ?>">
    <label>Überschrift und Betreff (der Link bleibt gleich)<input name="title" required maxlength="80" value="<?= e($l['title']) ?>"></label>
    <label>Themen zur Auswahl für Besucher (eines je Zeile, freiwillig)<textarea name="topics" rows="4" maxlength="700"><?= e(implode("\n", $l['topics'])) ?></textarea></label>
    <div><button name="action" value="rename">Speichern</button> <button class="danger" name="action" value="delete" formnovalidate>Link löschen</button></div>
  </form>
</section>
<?php endforeach ?>
<section class="card"><h2>Neuer Link</h2>
  <form method="post" action="<?= url('booking') ?>" class="stack">
    <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
    <label>Überschrift (sehen die Buchenden)<input name="title" required maxlength="80" value="Beratungsgespräch"></label>
    <label>Themen zur Auswahl für Besucher (eines je Zeile, freiwillig)<textarea name="topics" rows="4" maxlength="700" placeholder="Beratung&#10;Support&#10;Angebot"></textarea></label>
    <div class="filters">
      <label>Kalender<select name="cal"><?php foreach ($calendars as $c): ?><option value="<?= e($c['key']) ?>"><?= e($c['name']) ?></option><?php endforeach ?></select></label>
      <label>Dauer<select name="duration"><?php foreach ([15, 30, 45, 60, 90] as $m): ?><option value="<?= $m ?>"<?= $m === 30 ? ' selected' : '' ?>><?= $m ?> Minuten</option><?php endforeach ?></select></label>
      <label>Tage im Voraus<input type="number" name="days" min="1" max="60" value="14" required></label>
      <label>Von (Uhr)<input type="number" name="from" min="0" max="23" value="9" required></label>
      <label>Bis (Uhr)<input type="number" name="to" min="1" max="23" value="17" required></label>
    </div>
    <div><button class="primary" name="action" value="create">Link erzeugen</button></div>
  </form>
</section>
