<?php use FlowDAV\Web\EventForm; $ro = $editable ? '' : ' disabled'; ?>
<div class="heading"><h1><?= e($title) ?></h1><a class="button" href="<?= url('calendar', ['d' => $form['start_date']]) ?>">Zurück zum Kalender</a></div>
<?php if ($problem): ?><p class="notice error" role="alert"><?= e($problem) ?></p><?php endif ?>
<?php if ($rid !== ''): ?><p class="notice">Serientermin: Änderungen und Löschen betreffen <strong>nur diesen Termin</strong>. <a href="<?= url('event', ['cal' => $calendar['key'], 'uri' => $uri]) ?>">Ganze Serie bearbeiten</a></p>
<?php elseif ($form['series'] || ($uri !== '' && $form['repeat'] !== '')): ?><p class="notice">Ganze Serie: Änderungen und Löschen betreffen alle Termine. Angezeigt wird der erste.</p><?php endif ?>
<?php if (!$editable): ?><p class="notice">Nur lesen.</p><?php endif ?>
<section class="card">
  <form method="post" action="<?= url('event') ?>" class="stack">
    <input type="hidden" name="csrf" value="<?= e($csrf) ?>"><input type="hidden" name="uri" value="<?= e($uri) ?>"><input type="hidden" name="etag" value="<?= e($etag) ?>"><input type="hidden" name="rid" value="<?= e($rid) ?>">
    <?php if ($uri === ''): ?>
      <label>Kalender<select name="cal"><?php foreach ($writable as $c): ?><option value="<?= e($c['key']) ?>"<?= ($calendar['key'] ?? '') === $c['key'] ? ' selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach ?></select></label>
    <?php else: ?>
      <input type="hidden" name="cal" value="<?= e($calendar['key'] ?? '') ?>">
      <?php if ($editable && $rid === ''): ?>
        <label>Kalender<select name="target"><?php foreach ($writable as $c): ?><option value="<?= e($c['key']) ?>"<?= ($calendar['key'] ?? '') === $c['key'] ? ' selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach ?></select></label>
      <?php else: ?><p class="muted">Kalender: <?= e($calendar['name'] ?? '') ?></p><?php endif ?>
    <?php endif ?>
    <label>Titel<input name="title" required maxlength="200" value="<?= e($form['title']) ?>"<?= $ro ?>></label>
    <label class="check"><input type="checkbox" name="allday"<?= $form['allday'] ? ' checked' : '' ?><?= $ro ?>> Ganztägig (Uhrzeiten werden ignoriert)</label>
    <div class="grid two">
      <label>Beginn<input type="date" name="start_date" required value="<?= e($form['start_date']) ?>"<?= $ro ?>></label>
      <label>Uhrzeit<input type="time" name="start_time" value="<?= e($form['start_time']) ?>"<?= $ro ?>></label>
      <label>Ende<input type="date" name="end_date" required value="<?= e($form['end_date']) ?>"<?= $ro ?>></label>
      <label>Uhrzeit<input type="time" name="end_time" value="<?= e($form['end_time']) ?>"<?= $ro ?>></label>
    </div>
    <?php if ($rid === ''): ?>
      <div class="grid">
        <label>Wiederholen<select name="repeat"<?= $ro ?>><?php foreach (EventForm::REPEAT + ($form['repeat'] === 'keep' ? ['keep' => 'eigene Regel (unverändert)'] : []) as $value => $label): ?><option value="<?= $value ?>"<?= $form['repeat'] === $value ? ' selected' : '' ?>><?= $label ?></option><?php endforeach ?></select></label>
        <label>Abstand (alle …)<input type="number" name="interval" min="1" max="99" value="<?= e($form['interval']) ?>"<?= $ro ?>></label>
        <label>Ende am (leer = offen)<input type="date" name="until" value="<?= e($form['until']) ?>"<?= $ro ?>></label>
        <label>oder Anzahl Termine<input type="number" name="count" min="1" max="1000" value="<?= e($form['count']) ?>"<?= $ro ?>></label>
      </div>
    <?php else: foreach (['repeat', 'interval', 'until', 'count'] as $k): ?><input type="hidden" name="<?= $k ?>" value="<?= e($form[$k]) ?>"><?php endforeach; endif ?>
    <label>Erinnerung (meldet deine Kalender-App)<select name="reminder"<?= $ro ?>><?php foreach (EventForm::REMINDER + ($form['reminder'] === 'keep' ? ['keep' => 'vorhandene behalten'] : []) as $value => $label): ?><option value="<?= $value ?>"<?= $form['reminder'] === $value ? ' selected' : '' ?>><?= $label ?></option><?php endforeach ?></select></label>
    <label>Ort<input name="location" maxlength="200" value="<?= e($form['location']) ?>"<?= $ro ?>></label>
    <label>Beschreibung<textarea name="description" rows="4" maxlength="5000"<?= $ro ?>><?= e($form['description']) ?></textarea></label>
    <?php if ($uri === '' && $canInvite): ?>
      <div class="suggest">
        <label>Per E-Mail einladen (Name oder Adresse, mehrere mit Komma)<input name="invite" maxlength="1000" value="<?= e($invite) ?>" autocomplete="off" data-suggest></label>
      </div>
    <?php endif ?>
    <?php if ($editable): ?>
      <?php if ($invitees && $mail): ?><label class="check"><input type="checkbox" name="notify" checked> Eingeladene über Änderungen benachrichtigen</label><?php endif ?>
      <div class="actions"><button class="primary" name="action" value="save">Speichern</button></div>
    <?php endif ?>
  </form>
</section>
<?php if ($editable && $uri !== ''): ?>
<details class="card">
  <summary>Termin löschen</summary>
  <p class="muted"><?= $rid === '' ? 'Gelöschtes liegt 30 Tage im Papierkorb.' : 'Ein einzelner Serientermin lässt sich nicht zurückholen.' ?></p>
  <form method="post" action="<?= url('event') ?>">
    <input type="hidden" name="csrf" value="<?= e($csrf) ?>"><input type="hidden" name="cal" value="<?= e($calendar['key']) ?>"><input type="hidden" name="uri" value="<?= e($uri) ?>"><input type="hidden" name="etag" value="<?= e($etag) ?>"><input type="hidden" name="start_date" value="<?= e($form['start_date']) ?>"><input type="hidden" name="rid" value="<?= e($rid) ?>">
    <?php if ($invitees && $mail): ?><label class="check"><input type="checkbox" name="notify" checked> Eingeladene benachrichtigen</label><?php endif ?>
    <button class="danger" name="action" value="delete">Löschen</button>
  </form>
</details>
<?php endif ?>
<?php if ($uri !== '' && $rid === '' && $editable && $user['role'] !== 'guest' && ($invitees || $mail)): ?>
<section class="card">
  <h2>Eingeladene</h2>
  <?php $keys = '<input type="hidden" name="csrf" value="' . e($csrf) . '"><input type="hidden" name="cal" value="' . e($calendar['key'] ?? '') . '"><input type="hidden" name="uri" value="' . e($uri) . '">'; ?>
  <?php if ($changed): ?><p class="notice">Der Termin wurde seit der letzten Nachricht geändert.</p>
    <?php if ($mail && $editable): ?><form method="post" action="<?= url('invite') ?>"><?= $keys ?><button class="primary" name="action" value="resend">Änderung an alle senden</button></form><?php endif ?>
  <?php endif ?>
  <?php foreach ($invitees as $email): ?>
    <form method="post" action="<?= url('invite') ?>" class="actions row"><?= $keys ?><input type="hidden" name="email" value="<?= e($email) ?>">
      <span><?= e($email) ?> <span class="badge"><?= ['yes' => 'zugesagt', 'maybe' => 'vielleicht', 'no' => 'abgesagt'][$answers[$email] ?? ''] ?? 'offen' ?></span></span><?php if ($mail && $editable): ?><button class="danger" name="action" value="remove">Ausladen</button><?php endif ?></form>
  <?php endforeach ?>
  <?php if ($mail && $editable): ?>
  <form method="post" action="<?= url('invite') ?>" class="stack"><?= $keys ?>
    <div class="suggest"><label>Per E-Mail einladen (bis zu 10, Name oder Adresse, mit Komma getrennt)<input name="to" required maxlength="1000" autocomplete="off" data-suggest></label></div>
    <div><button name="action" value="invite">Einladung senden</button></div>
  </form>
  <p class="muted">Änderungen und Absagen aus dieser Oberfläche werden gemeldet, Änderungen aus Kalender-Apps erst, wenn du sie hier sendest. Wer über den Link in der E-Mail antwortet, steht hier als zugesagt oder abgesagt.</p>
  <?php endif ?>
</section>
<?php endif ?>
<?php if ($contacts): ?>
<datalist id="kontakte"><?php foreach ($contacts as [$email, $name]): ?><option value="<?= e($email) ?>"><?= e($name) ?></option><?php endforeach ?></datalist>
<?php endif ?>
