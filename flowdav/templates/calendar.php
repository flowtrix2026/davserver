<?php
$step = ['month' => 'month', 'list' => 'month', 'week' => 'week', 'day' => 'day'][$view];
$prev = $step === 'month' ? $date->modify('first day of previous month') : $date->modify("-1 $step");
$next = $step === 'month' ? $date->modify('first day of next month') : $date->modify("+1 $step");
$nav = static fn (string $v, ?\DateTimeInterface $d = null, array $more = []) => url('calendar', ['v' => $v, 'd' => $d?->format('Y-m-d'), 'q' => $search] + $more);
$canWrite = array_filter($calendars, static fn ($c) => $c['writable']);
$heading = match ($view) {
    'day' => weekday($date) . ', ' . $date->format('d.m.Y'),
    'week' => 'KW ' . $date->format('W') . ' · ' . $from->format('d.m.') . '–' . $to->modify('-1 day')->format('d.m.Y'),
    default => monthName($date),
};
?>
<div class="heading">
  <h1><?= e($heading) ?></h1>
  <div class="actions">
    <?php if ($canWrite): ?><a class="button on" href="<?= url('event', ['d' => $date->format('Y-m-d')]) ?>">Neuer Termin</a><?php endif ?>
    <a class="button" href="<?= $nav($view, $prev) ?>" aria-label="Zurück">‹</a>
    <a class="button" href="<?= $nav($view) ?>">Heute</a>
    <a class="button" href="<?= $nav($view, $next) ?>" aria-label="Weiter">›</a>
    <?php foreach (['month' => 'Monat', 'week' => 'Woche', 'day' => 'Tag', 'list' => 'Liste'] as $v => $label): ?>
      <a class="button<?= $view === $v ? ' on' : '' ?>" href="<?= $nav($v, $date) ?>"><?= $label ?></a>
    <?php endforeach ?>
  </div>
</div>
<?php if ($errors): ?><p class="notice error"><?= (int) $errors ?> Einträge konnten nicht gelesen werden.</p><?php endif ?>
<ul class="legend" aria-label="Kalender ein- oder ausblenden"><?php foreach ($calendars as $c): $off = in_array($c['key'], $hidden, true); ?>
  <li><a class="<?= $off ? 'off' : '' ?>" href="<?= $nav($view, $date, ['toggle' => $c['key']]) ?>"><span class="dot c<?= (int) $c['color'] ?>"></span><?= e($c['name']) ?><span class="sr"><?= $off ? ' (ausgeblendet)' : '' ?></span></a>
  <?php if ($c['shared']): ?> <span class="badge">gemeinsam<?= $c['writable'] ? '' : ', nur lesen' ?></span><?php endif ?></li>
<?php endforeach; ?>
<?php foreach ($subscriptions as $s): $off = in_array($s['key'], $hidden, true); ?>
  <li><a class="<?= $off ? 'off' : '' ?>" href="<?= $nav($view, $date, ['toggle' => $s['key']]) ?>"><span class="dot c<?= $s['color'] ?>"></span><?= e($s['name']) ?><span class="sr"><?= $off ? ' (ausgeblendet)' : '' ?></span></a> <span class="badge">Abo, nur lesen</span></li>
<?php endforeach; $off = in_array('_birthdays', $hidden, true); ?>
  <li><a class="<?= $off ? 'off' : '' ?>" href="<?= $nav($view, $date, ['toggle' => '_birthdays']) ?>"><span class="dot c6"></span>Geburtstage<span class="sr"><?= $off ? ' (ausgeblendet)' : '' ?></span></a></li></ul>
<?php if ($canWrite && $view !== 'list'): ?><p class="muted hint">Rechtsklick auf <?= $view === 'list' ? 'die Terminliste' : 'einen Tag' ?> legt einen neuen Termin an.<?= $view === 'month' ? ' Termine lassen sich mit der Maus auf einen anderen Tag ziehen.' : '' ?></p><?php endif ?>
<form method="get" action="/" class="filters">
  <input type="hidden" name="p" value="calendar"><input type="hidden" name="v" value="<?= e($view) ?>"><input type="hidden" name="d" value="<?= e($date->format('Y-m-d')) ?>">
  <label>Termine filtern<input type="search" name="q" value="<?= e($search) ?>" placeholder="Titel oder Ort"></label>
  <button>Filtern</button>
</form>
<?php if ($view === 'month'): ?>
<div class="month card" data-csrf="<?= e($csrf) ?>">
  <?php foreach (['Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa', 'So'] as $name): ?><div class="dayname"><?= $name ?></div><?php endforeach ?>
  <?php for ($day = $from; $day < $to; $day = $day->modify('+1 day')): $key = $day->format('Y-m-d'); ?>
    <div class="day<?= $day->format('m') !== $date->format('m') ? ' outside' : '' ?><?= $key === $today ? ' today' : '' ?>"<?php if ($canWrite): ?> data-new="<?= $key ?>"<?php endif ?> data-day="<?= $key ?>">
      <a class="num" href="<?= $nav('day', $day) ?>"><?= $day->format('j') ?></a>
      <?php foreach ($days[$key] ?? [] as $event): ?>
        <a class="chip c<?= (int) $event['color'] ?>"<?php if ($event['writable']): ?> draggable="true" data-cal="<?= e($event['cal']) ?>" data-uri="<?= e($event['uri']) ?>" data-etag="<?= e($event['etag']) ?>" data-rid="<?= e($event['rid'] ?? '') ?>"<?php endif ?> href="<?= eventLink($event) ?>" title="<?= e($event['title'] . ' · ' . $event['calendar'] . ' · ' . timeText($event)) ?>"><?= $event['allDay'] ? '' : e($event['start']->format('H:i')) . ' ' ?><?= e($event['title']) ?></a>
      <?php endforeach ?>
    </div>
  <?php endfor ?>
</div>
<?php endif ?>
<?php if ($view === 'week' || $view === 'day') { require __DIR__ . '/timegrid.php'; } ?>
<section class="card agenda<?= $view === 'list' ? '' : ' mobile-only' ?>"<?php if ($canWrite): ?> data-new="<?= $date->format('Y-m-d') ?>"<?php endif ?>>
  <?php $list = [];
  foreach ($days as $key => $items) {
      if ($view === 'week' || $view === 'day' || str_starts_with($key, $date->format('Y-m'))) {
          foreach ($items as $event) { $list[spl_object_id($event['start'])] = $event; }
      }
  }
  if (!$list): ?><p class="muted">Keine Termine in diesem Zeitraum.</p><?php else: ?>
    <ul class="events"><?php foreach ($list as $event) { echo eventRow($event); } ?></ul>
  <?php endif ?>
</section>
<details class="card">
  <summary>Import und Export (ICS)</summary>
  <ul class="plain"><?php foreach ($calendars as $c): ?><li><a href="<?= url('export', ['cal' => $c['key']]) ?>">„<?= e($c['name']) ?>“ exportieren</a></li><?php endforeach ?></ul>
  <?php if ($canWrite): ?>
  <form method="post" action="<?= url('import') ?>" enctype="multipart/form-data" class="grid">
    <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
    <label>Ziel<select name="cal"><?php foreach ($canWrite as $c): ?><option value="<?= e($c['key']) ?>"><?= e($c['name']) ?></option><?php endforeach ?></select></label>
    <label>ICS-Datei<input type="file" name="file" accept=".ics,text/calendar" required></label>
    <div><button>Importieren</button></div>
  </form>
  <?php endif ?>
</details>
