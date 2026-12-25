<?php
// Zeitraster fuer Woche und Tag. Ohne Inline-Stile (CSP): Lage und Breite ueber feste Klassen (.s/.l/.m/.n).
$grid = [];
for ($day = $from; $day < $to; $day = $day->modify('+1 day')) {
    $key = $day->format('Y-m-d');
    $next = $day->modify('+1 day');
    $timed = [];
    $full = [];
    foreach ($days[$key] ?? [] as $event) {
        if ($event['allDay']) {
            $full[] = $event;
            continue;
        }
        $start = max($event['start'], $day);
        $end = min($event['end'] ?? $event['start'], $next);
        $first = min(95, intdiv((int) $start->format('H') * 60 + (int) $start->format('i'), 15));
        $last = $end >= $next ? 96 : (int) ceil(((int) $end->format('H') * 60 + (int) $end->format('i')) / 15);
        $timed[] = ['event' => $event, 'first' => $first, 'last' => max($first + 2, min(96, $last))];
    }
    usort($timed, static fn ($a, $b) => [$a['first'], -$a['last']] <=> [$b['first'], -$b['last']]);
    // Sich ueberschneidende Termine nebeneinander, hoechstens vier Spuren.
    $cluster = [];
    $lanes = [];
    $until = 0;
    $close = static function () use (&$cluster, &$lanes, &$timed): void {
        foreach ($cluster as $i) {
            $timed[$i]['of'] = min(4, count($lanes));
        }
        $cluster = $lanes = [];
    };
    foreach (array_keys($timed) as $i) {
        if ($timed[$i]['first'] >= $until) {
            $close();
        }
        for ($lane = 0; isset($lanes[$lane]) && $lanes[$lane] > $timed[$i]['first']; ++$lane);
        $lanes[$lane] = $timed[$i]['last'];
        $timed[$i]['lane'] = $lane % 4;
        $until = max($until, $timed[$i]['last']);
        $cluster[] = $i;
    }
    $close();
    $grid[$key] = ['date' => $day, 'timed' => $timed, 'full' => $full];
}
$chip = static function (array $event, string $extra, string $text): string {
    $drag = $event['writable'] ? ' draggable="true" data-cal="' . e($event['cal']) . '" data-uri="' . e($event['uri']) . '" data-etag="' . e($event['etag']) . '" data-rid="' . e($event['rid'] ?? '') . '"' : '';

    return '<a class="chip c' . (int) $event['color'] . $extra . '"' . $drag . ' href="' . eventLink($event) . '" title="' . e($event['title'] . ' · ' . $event['calendar'] . ' · ' . timeText($event)) . '">' . e($text) . '</a>';
};
$cols = count($grid) === 1 ? ' one' : '';
?>
<div class="card timegrid<?= $cols ?>" data-csrf="<?= e($csrf) ?>">
  <div class="tg-row tg-head"><span></span><?php foreach ($grid as $key => $g): ?><a class="dayname<?= $key === $today ? ' today' : '' ?>" href="<?= $nav('day', $g['date']) ?>"><?= e(weekday($g['date']) . ' ' . $g['date']->format('d.m.')) ?></a><?php endforeach ?></div>
  <div class="tg-row tg-full"><span class="muted">ganztags</span><?php foreach ($grid as $key => $g): ?><div class="tg-cell" data-day="<?= $key ?>"><?php foreach ($g['full'] as $event) { echo $chip($event, '', $event['title']); } ?></div><?php endforeach ?></div>
  <div class="tg-scroll" data-scroll>
    <div class="tg-row tg-body">
      <div class="tg-hours"><?php for ($h = 0; $h < 24; ++$h): ?><span class="s<?= $h * 4 + 1 ?> l4"><?= sprintf('%02d:00', $h) ?></span><?php endfor ?></div>
      <?php foreach ($grid as $key => $g): ?>
      <div class="tg-day" data-day="<?= $key ?>"<?php if ($canWrite): ?> data-new="<?= $key ?>"<?php endif ?>>
        <?php foreach ($g['timed'] as $t) {
            echo $chip($t['event'], ' slot s' . ($t['first'] + 1) . ' l' . ($t['last'] - $t['first']) . ' m' . $t['of'] . ' n' . $t['lane'], $t['event']['start']->format('H:i') . ' ' . $t['event']['title']);
        } ?>
      </div>
      <?php endforeach ?>
    </div>
  </div>
</div>
